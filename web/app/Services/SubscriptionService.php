<?php

namespace App\Services;

use App\Enums\ParkingSpotStatus;
use App\Enums\PaymentMethod;
use App\Enums\SubscriptionModel;
use App\Enums\SubscriptionPeriod;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\ParkingLot;
use App\Models\ParkingSpot;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Abonelik satisi, iptali ve aktif abonelik sorgusu.
 *
 * Kilit sirasi ReservationService::hold ile ayni: arac -> park yeri -> otopark. Cakisma kontrolleri
 * kilitler alindiktan SONRA yapilir; ayni plaka/yer icin es zamanli iki satis sirayla islenir.
 */
class SubscriptionService
{
    public const MAX_START_DAYS_AHEAD = 90;

    public function __construct(
        private ReservationService $reservations,
        private TariffService $tariffs,
        private BlockedPlateService $blockedPlates,
    ) {}

    /** Verilen plakanin su an gecerli (baslamis, bitmemis, iptal edilmemis) aboneligi. */
    public function activeFor(int $lotId, string $plate, bool $lock = false): ?Subscription
    {
        $query = Subscription::withoutGlobalScopes()
            ->where('parking_lot_id', $lotId)
            ->where('plate', $plate)
            ->whereNull('cancelled_at')
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>', now())
            ->orderBy('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    /**
     * @param  array{customer_email: string, plate: string, period: string, payment_method: string, starts_at?: ?string, spot_id?: ?int}  $input
     */
    public function create(User $admin, ParkingLot $lot, array $input): Subscription
    {
        $lot->loadMissing('business');

        if ($lot->subscription_model === null) {
            throw $this->fail('Bu otopark abonelik satisi yapmiyor.', 'subscriptions_disabled', 409);
        }

        if (! $this->reservations->isBookable($lot)) {
            throw $this->fail('Otopark veya isletme su an aktif degil.', 'lot_unavailable', 409);
        }

        $period = SubscriptionPeriod::from($input['period']);
        $method = PaymentMethod::from($input['payment_method']);
        $plate = $input['plate'];

        $start = ! empty($input['starts_at'])
            ? Carbon::parse($input['starts_at'])->setTimezone('UTC')->startOfMinute()
            : now()->startOfMinute();

        if ($start->lt(now()->startOfMinute())) {
            throw ValidationException::withMessages(['starts_at' => ['Baslangic zamani gecmiste olamaz.']]);
        }

        if ($start->gt(now()->addDays(self::MAX_START_DAYS_AHEAD))) {
            throw ValidationException::withMessages([
                'starts_at' => ['Abonelik en fazla '.self::MAX_START_DAYS_AHEAD.' gun sonrasina baslatilabilir.'],
            ]);
        }

        $end = $period->endFrom($start);

        $customer = User::query()
            ->where('email', Str::lower(trim($input['customer_email'])))
            ->where('role', UserRole::Customer->value)
            ->where('is_active', true)
            ->first();

        if ($customer === null) {
            throw ValidationException::withMessages([
                'customer_email' => ['Bu e-posta ile kayitli aktif bir musteri bulunamadi.'],
            ]);
        }

        $vehicle = Vehicle::where('user_id', $customer->id)->where('plate', $plate)->first();

        if ($vehicle === null) {
            throw ValidationException::withMessages([
                'plate' => ['Bu plaka musterinin kayitli araclari arasinda degil.'],
            ]);
        }

        $this->blockedPlates->assertSubscribable($lot, $plate);

        $fixed = $lot->subscription_model === SubscriptionModel::FixedSpot;
        $spotId = $input['spot_id'] ?? null;

        if ($fixed && $spotId === null) {
            throw ValidationException::withMessages(['spot_id' => ['Sabit yer aboneliginde park yeri secilmelidir.']]);
        }

        if (! $fixed && $spotId !== null) {
            throw ValidationException::withMessages(['spot_id' => ['Genel kullanim aboneliginde park yeri atanmaz.']]);
        }

        $tariff = $this->tariffs->effectiveAt($lot->id, $start);

        if ($tariff === null) {
            throw $this->fail('Tarife tanimli olmadan abonelik satilamaz.', 'tariff_missing', 409);
        }

        $price = $tariff->{$period->priceColumn()};

        if ($price === null) {
            throw ValidationException::withMessages([
                'period' => ['Bu donem icin tarifede abonelik fiyati tanimli degil.'],
            ]);
        }

        return DB::transaction(function () use ($admin, $lot, $vehicle, $spotId, $fixed, $plate, $period, $method, $start, $end, $tariff, $price, $customer) {
            // Islemin ilk ifadeleri kilitli okuma. Kilit sirasi: arac -> park yeri -> otopark.
            $lockedVehicle = Vehicle::whereKey($vehicle->id)->lockForUpdate()->first();

            if ($lockedVehicle === null) {
                throw ValidationException::withMessages(['plate' => ['Arac bulunamadi.']]);
            }

            $spot = null;

            if ($fixed) {
                $spot = ParkingSpot::withoutGlobalScopes()
                    ->where('parking_lot_id', $lot->id)
                    ->whereKey((int) $spotId)
                    ->lockForUpdate()
                    ->first();

                if ($spot === null) {
                    throw ValidationException::withMessages(['spot_id' => ['Park yeri bulunamadi.']]);
                }
            }

            ParkingLot::withoutGlobalScopes()->whereKey($lot->id)->lockForUpdate()->first();

            $plateBusy = Subscription::withoutGlobalScopes()
                ->where('parking_lot_id', $lot->id)
                ->where('plate', $plate)
                ->whereNull('cancelled_at')
                ->where('starts_at', '<', $end)
                ->where('ends_at', '>', $start)
                ->exists();

            if ($plateBusy) {
                throw ValidationException::withMessages([
                    'plate' => ['Bu plakanin bu otoparkta ayni donemde baska bir aboneligi var.'],
                ]);
            }

            if ($spot !== null) {
                if ($spot->status === ParkingSpotStatus::OutOfService) {
                    throw $this->fail('Park yeri hizmet disi; abonelige atanamaz.', 'spot_unavailable', 409);
                }

                $taken = Subscription::blockingFixedSpots($lot->id, $start, $end)
                    ->where('parking_spot_id', $spot->id)
                    ->exists();

                if ($taken) {
                    throw $this->fail('Park yeri bu donemde baska bir aboneye atanmis.', 'spot_taken', 409);
                }

                $reservations = $this->reservations->overlapping(
                    $this->reservations->blocking()->where('parking_spot_id', $spot->id),
                    $start,
                    $end,
                )->count();

                if ($reservations > 0) {
                    throw $this->fail(
                        'Park yerinin bu donemde rezervasyonlari var; abonelige atanamaz.',
                        'spot_has_reservations',
                        409,
                        ['affected_reservations' => $reservations]
                    );
                }
            }

            $subscription = new Subscription;
            $subscription->forceFill([
                'business_id' => $lot->business_id,
                'parking_lot_id' => $lot->id,
                'user_id' => $customer->id,
                'vehicle_id' => $vehicle->id,
                'parking_spot_id' => $spot?->id,
                'tariff_id' => $tariff->id,
                'plate' => $plate,
                'period' => $period,
                'starts_at' => $start,
                'ends_at' => $end,
                'price_kurus' => $price,
                'payment_method' => $method,
                'paid_at' => now(),
                'created_by_id' => $admin->id,
            ])->save();

            AuditLog::record('subscription.created', $subscription, [
                'parking_lot_id' => $lot->id,
                'customer_id' => $customer->id,
                'plate' => $plate,
                'period' => $period->value,
                'starts_at' => $start->toIso8601String(),
                'ends_at' => $end->toIso8601String(),
                'price_kurus' => $price,
                'payment_method' => $method->value,
                'parking_spot_id' => $spot?->id,
                'tariff_id' => $tariff->id,
            ], $lot->business_id, $admin);

            return $subscription;
        });
    }

    /**
     * Iptal: kayit silinmez. Arac iceriyse kapsam iptal aninda biter (ParkingSessionService bunu hesaba katar).
     * Iade, otoparkin iade kuralina gore kaydedilir (SubscriptionRefundService); gercek para hareketi yapilmaz.
     */
    public function cancel(User $admin, Subscription $subscription, string $reason): Subscription
    {
        return DB::transaction(function () use ($admin, $subscription, $reason) {
            $fresh = Subscription::withoutGlobalScopes()->lockForUpdate()->find($subscription->id);

            if ($fresh->cancelled_at !== null) {
                throw $this->fail('Abonelik zaten iptal edilmis.', 'already_cancelled', 409);
            }

            if ($fresh->ends_at->lte(now())) {
                throw $this->fail('Sona ermis abonelik iptal edilemez.', 'subscription_expired', 409);
            }

            $wasActive = $fresh->starts_at->lte(now());

            $fresh->forceFill([
                'cancelled_at' => now(),
                'cancelled_by_id' => $admin->id,
                'cancel_reason' => Str::limit($reason, 255, ''),
            ])->save();

            // Otoparkin iade kuralina gore iade karari ayni islemde kaydedilir.
            $refund = app(SubscriptionRefundService::class)->recordForCancellation($fresh, $admin);

            AuditLog::record('subscription.cancelled', $fresh, [
                'parking_lot_id' => $fresh->parking_lot_id,
                'plate' => $fresh->plate,
                'was_active' => $wasActive,
                'refund_kurus' => (int) $refund->refund_kurus,
                'retained_kurus' => (int) $refund->retained_kurus,
                'price_kurus' => (int) $fresh->price_kurus,
                'reason' => Str::limit($reason, 255, ''),
            ], $fresh->business_id, $admin);

            return $fresh;
        });
    }

    private function fail(string $message, string $code, int $status, array $extra = []): HttpResponseException
    {
        return new HttpResponseException(response()->json(['message' => $message, 'code' => $code] + $extra, $status));
    }
}
