<?php

namespace App\Services;

use App\Enums\ParkingSpotStatus;
use App\Enums\ReservationMode;
use App\Enums\ReservationStatus;
use App\Models\AuditLog;
use App\Models\LotClosure;
use App\Models\ParkingLot;
use App\Models\ParkingSpot;
use App\Models\Reservation;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rezervasyon suresi uzatma. Uzatilan aralik (eski bitis -> yeni bitis) park yerindeki diger
 * rezervasyonlar, sabit yer abonelikleri, gecici kapanislar, calisma saatleri ve ayni aracin baska rezervasyonlariyla karsilastirilir.
 *
 * Kilit sirasi ReservationService::hold ile ayni: arac -> park yeri -> otopark, ardindan rezervasyon satiri.
 * Boylece uzatma ile es zamanli rezervasyon/kapanis olusturma sirayla islenir.
 *
 * Ek ucret yalnizca TAHMINIDIR (baglayici degil): kesin ucret cikista gercek sureye gore hesaplanir.
 */
class ReservationExtensionService
{
    public const MIN_STEP_MINUTES = 15;

    public const MAX_EXTRA_MINUTES = 10080;

    public const MAX_TOTAL_MINUTES_FIXED = 10080;

    public function __construct(
        private ReservationService $reservations,
        private TariffService $tariffs,
        private WorkingHoursService $hours,
    ) {}

    /**
     * @return array{reservation: Reservation, conflict: ?array, extension: ?array}
     */
    public function extend(User $actor, Reservation $reservation, int $extraMinutes): array
    {
        $result = DB::transaction(function () use ($reservation, $extraMinutes) {
            // Islemin ilk ifadeleri kilitli okuma: sonraki okumalar kilit alindiktan sonraki en guncel veriyi gorur.
            Vehicle::withTrashed()->whereKey($reservation->vehicle_id)->lockForUpdate()->first();
            $spot = ParkingSpot::withoutGlobalScopes()->whereKey($reservation->parking_spot_id)->lockForUpdate()->first();
            $lot = ParkingLot::withoutGlobalScopes()->whereKey($reservation->parking_lot_id)->lockForUpdate()->first();
            $fresh = Reservation::withoutGlobalScopes()->lockForUpdate()->find($reservation->id);

            if ($fresh === null || ! in_array($fresh->status, [ReservationStatus::Confirmed, ReservationStatus::InProgress], true)) {
                throw $this->fail('Yalnizca onayli veya devam eden rezervasyon uzatilabilir.', 'not_extendable', 409);
            }

            $lot->load('business');

            if (! $this->reservations->isBookable($lot)) {
                throw $this->fail('Otopark su an rezervasyona kapali; uzatilamaz.', 'lot_unavailable', 409);
            }

            if ($spot === null || $spot->status === ParkingSpotStatus::OutOfService) {
                throw $this->fail('Park yeri hizmet disi; uzatilamaz.', 'spot_unavailable', 409);
            }

            $oldEnd = $fresh->ends_at->copy();
            $newEnd = $oldEnd->copy()->addMinutes($extraMinutes);

            if ($newEnd->lte(now())) {
                throw ValidationException::withMessages([
                    'extra_minutes' => ['Uzatma sonrasi bitis zamani gecmiste kalamaz.'],
                ]);
            }

            $this->assertDurationRules($lot, $fresh, $extraMinutes, $newEnd);

            $conflict = $this->findConflict($fresh, $spot, $lot, $oldEnd, $newEnd);

            if ($conflict !== null) {
                return ['reservation' => $fresh, 'conflict' => $conflict, 'extension' => null, 'extra' => $extraMinutes];
            }

            $previous = $this->tariffs->estimate($lot->id, $fresh->starts_at, $oldEnd);

            $fresh->forceFill(['ends_at' => $newEnd])->save();

            $updated = $this->tariffs->estimate($lot->id, $fresh->starts_at, $newEnd);

            $additional = null;

            if ($previous !== null && $updated !== null) {
                $diff = max(0, $updated['amount_kurus'] - $previous['amount_kurus']);

                $additional = [
                    'amount_kurus' => $diff,
                    'formatted' => Money::format($diff),
                    'currency' => Money::CURRENCY,
                    'binding' => false,
                    'previous_total_kurus' => $previous['amount_kurus'],
                    'new_total_kurus' => $updated['amount_kurus'],
                ];
            }

            return [
                'reservation' => $fresh,
                'conflict' => null,
                'extra' => $extraMinutes,
                'extension' => [
                    'extra_minutes' => $extraMinutes,
                    'previous_ends_at' => $oldEnd->toIso8601String(),
                    'new_ends_at' => $newEnd->toIso8601String(),
                    'additional_estimated_fee' => $additional,
                ],
            ];
        });

        $subject = $result['reservation'];

        if ($result['conflict'] !== null) {
            AuditLog::record('reservation.extension_rejected', $subject, [
                'reason' => $result['conflict']['reason'],
                'extra_minutes' => $result['extra'],
                'max_extra_minutes' => $result['conflict']['max_extra_minutes'],
                'requested_by_role' => $actor->role->value,
            ], $subject->business_id, $actor);

            // Musteri uzatmasi reddedilirse isletme tarafi (yonetici ve yetkili personel) uyarilir.
            if ($actor->isCustomer()) {
                app(NotificationService::class)->extensionRejected(
                    $subject,
                    $result['extra'],
                    $result['conflict']['max_extra_minutes'],
                    $result['conflict']['reason'],
                );
            }
        } else {
            AuditLog::record('reservation.extended', $subject, [
                'extra_minutes' => $result['extra'],
                'previous_ends_at' => $result['extension']['previous_ends_at'],
                'new_ends_at' => $result['extension']['new_ends_at'],
                'additional_estimated_kurus' => $result['extension']['additional_estimated_fee']['amount_kurus'] ?? null,
                'requested_by_role' => $actor->role->value,
            ], $subject->business_id, $actor);
        }

        return [
            'reservation' => $subject,
            'conflict' => $result['conflict'],
            'extension' => $result['extension'],
        ];
    }

    private function assertDurationRules(ParkingLot $lot, Reservation $reservation, int $extra, CarbonInterface $newEnd): void
    {
        $total = intdiv($newEnd->getTimestamp() - $reservation->starts_at->getTimestamp(), 60);

        if ($lot->reservation_mode === ReservationMode::Fixed) {
            $allowed = $lot->fixed_durations ?? [];

            if (! in_array($extra, $allowed, true)) {
                throw ValidationException::withMessages([
                    'extra_minutes' => ['Uzatma su seceneklerden biri olmali (dakika): '.implode(', ', $allowed).'.'],
                ]);
            }

            if ($total > self::MAX_TOTAL_MINUTES_FIXED) {
                throw ValidationException::withMessages([
                    'extra_minutes' => ['Toplam sure en fazla '.self::MAX_TOTAL_MINUTES_FIXED.' dakika olabilir.'],
                ]);
            }

            return;
        }

        if ($total > $lot->max_duration_minutes) {
            throw ValidationException::withMessages([
                'extra_minutes' => ['Toplam sure en fazla '.$lot->max_duration_minutes.' dakika olabilir.'],
            ]);
        }
    }

    private function findConflict(
        Reservation $fresh,
        ParkingSpot $spot,
        ParkingLot $lot,
        CarbonInterface $oldEnd,
        CarbonInterface $newEnd,
    ): ?array {
        $spotConflicts = $this->reservations->overlapping(
            $this->reservations->blocking()->where('parking_spot_id', $spot->id)->where('id', '!=', $fresh->id),
            $oldEnd,
            $newEnd,
        )->with(['user', 'parkingSpot'])->orderBy('starts_at')->limit(20)->get();

        $subscriptionBlock = Subscription::blockingFixedSpots($lot->id, $oldEnd, $newEnd)
            ->where('parking_spot_id', $spot->id)
            ->orderBy('starts_at')
            ->first();

        $closure = LotClosure::withoutGlobalScopes()
            ->where('parking_lot_id', $lot->id)
            ->whereNull('cancelled_at')
            ->where('starts_at', '<', $newEnd)
            ->where('ends_at', '>', $oldEnd)
            ->orderBy('starts_at')
            ->first();

        // Uzatilan kisim (eski bitis -> yeni bitis) otoparkin acik oldugu aralikta kalmali.
        $outsideHours = ! $this->hours->isOpenDuring($lot, $oldEnd, $newEnd);

        $vehicleBusy = $this->reservations->overlapping(
            $this->reservations->blocking()->where('vehicle_id', $fresh->vehicle_id)->where('id', '!=', $fresh->id),
            $oldEnd,
            $newEnd,
        )->exists();

        if ($spotConflicts->isNotEmpty()) {
            $reason = 'spot_reserved';
        } elseif ($subscriptionBlock !== null) {
            $reason = 'spot_subscription';
        } elseif ($closure !== null) {
            $reason = 'lot_closed';
        } elseif ($outsideHours) {
            $reason = 'outside_hours';
        } elseif ($vehicleBusy) {
            $reason = 'vehicle_busy';
        } else {
            return null;
        }

        return [
            'reason' => $reason,
            'max_extra_minutes' => $this->maxExtraMinutes($fresh, $spot, $lot, $oldEnd),
            'reservations' => $reason === 'spot_reserved' ? $spotConflicts : null,
            'closure' => $reason === 'lot_closed' ? $closure : null,
        ];
    }

    /** Eski bitisten itibaren, ilk engelin basladigi ana kadar kac dakika uzatilabilecegi. */
    private function maxExtraMinutes(Reservation $fresh, ParkingSpot $spot, ParkingLot $lot, CarbonInterface $oldEnd): int
    {
        $limits = [];

        $nextOnSpot = $this->reservations->blocking()
            ->where('parking_spot_id', $spot->id)
            ->where('id', '!=', $fresh->id)
            ->where('ends_at', '>', $oldEnd)
            ->orderBy('starts_at')
            ->first();

        if ($nextOnSpot !== null) {
            $limits[] = $nextOnSpot->starts_at->getTimestamp();
        }

        $nextSubscription = Subscription::withoutGlobalScopes()
            ->where('parking_spot_id', $spot->id)
            ->whereNull('cancelled_at')
            ->where('ends_at', '>', $oldEnd)
            ->orderBy('starts_at')
            ->first();

        if ($nextSubscription !== null) {
            $limits[] = $nextSubscription->starts_at->getTimestamp();
        }

        $nextClosure = LotClosure::withoutGlobalScopes()
            ->where('parking_lot_id', $lot->id)
            ->whereNull('cancelled_at')
            ->where('ends_at', '>', $oldEnd)
            ->orderBy('starts_at')
            ->first();

        if ($nextClosure !== null) {
            $limits[] = $nextClosure->starts_at->getTimestamp();
        }

        // Calisma saatleri: kesintisiz acik kalinan son an (7/24 otoparkta sinir yok).
        $openUntil = $this->hours->openUntil($lot, $oldEnd);

        if ($openUntil !== null) {
            $limits[] = $openUntil->getTimestamp();
        }

        $nextOwn = $this->reservations->blocking()
            ->where('vehicle_id', $fresh->vehicle_id)
            ->where('id', '!=', $fresh->id)
            ->where('ends_at', '>', $oldEnd)
            ->orderBy('starts_at')
            ->first();

        if ($nextOwn !== null) {
            $limits[] = $nextOwn->starts_at->getTimestamp();
        }

        if ($limits === []) {
            return 0;
        }

        return max(0, intdiv(min($limits) - $oldEnd->getTimestamp(), 60));
    }

    private function fail(string $message, string $code, int $status): HttpResponseException
    {
        return new HttpResponseException(response()->json(['message' => $message, 'code' => $code], $status));
    }
}
