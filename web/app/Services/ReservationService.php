<?php

namespace App\Services;

use App\Enums\ParkingLotStatus;
use App\Enums\ParkingSpotStatus;
use App\Enums\ReservationMode;
use App\Enums\ReservationStatus;
use App\Models\AuditLog;
use App\Models\LotClosure;
use App\Models\ParkingLot;
use App\Models\ParkingSession;
use App\Models\ParkingSpot;
use App\Models\Reservation;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Rezervasyon is kurallarinin tek merkezi. Cakisma kontrolu, kilit ve iptal kurallari yalnizca burada uygulanir.
 *
 * Cakisma korumasi: hold sirasinda ilgili arac, park yeri ve otopark satirlari veritabaninda
 * kilitlenir (SELECT ... FOR UPDATE), her zaman bu sirayla: arac -> park yeri -> otopark.
 * Ayni yer icin es zamanli iki istek sirayla islenir; ikincisi birincinin kaydini gorur ve reddedilir.
 * Otopark satiri kilidi, es zamanli gecici kapanis, calisma saati degisikligi veya abonelik olusturmayla yarismayi onler.
 *
 * Sabit yer abonelikleri: atanan park yeri abonelik doneminde rezervasyona kapalidir.
 * Calisma saatleri: rezervasyon araligi, otoparkin acik oldugu TEK bir araliga tamamen sigmalidir.
 */
class ReservationService
{
    public const HOLD_MINUTES = 5;

    /** Icinde arac duran yer, bu sure icinde baslayacak yeni rezervasyonlara kapalidir. */
    public const OCCUPIED_BUFFER_MINUTES = 120;

    public function __construct(private WorkingHoursService $hours, private BlockedPlateService $blockedPlates) {}

    /** Istekteki tarih alanlarini UTC ve dakika hassasiyetine cevirir. */
    public static function parseInterval(array $data): array
    {
        $start = Carbon::parse($data['starts_at'])->setTimezone('UTC')->startOfMinute();
        $end = Carbon::parse($data['ends_at'])->setTimezone('UTC')->startOfMinute();

        return [$start, $end];
    }

    public function isBookable(ParkingLot $lot): bool
    {
        return $lot->status === ParkingLotStatus::Active && $lot->business?->isActive() === true;
    }

    public function isLotClosed(int $lotId, CarbonInterface $start, CarbonInterface $end): bool
    {
        return LotClosure::withoutGlobalScopes()
            ->where('parking_lot_id', $lotId)
            ->whereNull('cancelled_at')
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start)
            ->exists();
    }

    /** Aralik calisma saatleri disinda mi? 7/24 otoparklarda her zaman false. */
    public function outsideHours(ParkingLot $lot, CarbonInterface $start, CarbonInterface $end): bool
    {
        return ! $this->hours->isOpenDuring($lot, $start, $end);
    }

    public function validateInterval(ParkingLot $lot, CarbonInterface $start, CarbonInterface $end): void
    {
        if ($end->lte($start)) {
            throw ValidationException::withMessages(['ends_at' => ['Bitis zamani baslangictan sonra olmali.']]);
        }

        if ($start->lt(now()->startOfMinute())) {
            throw ValidationException::withMessages(['starts_at' => ['Baslangic zamani gecmiste olamaz.']]);
        }

        if ($start->gt(now()->addDays($lot->max_advance_days))) {
            throw ValidationException::withMessages([
                'starts_at' => ['En fazla '.$lot->max_advance_days.' gun sonrasina rezervasyon yapilabilir.'],
            ]);
        }

        $minutes = (int) $start->diffInMinutes($end);

        if ($lot->reservation_mode === ReservationMode::Fixed) {
            $allowed = $lot->fixed_durations ?? [];

            if (! in_array($minutes, $allowed, true)) {
                throw ValidationException::withMessages([
                    'ends_at' => ['Sure su seceneklerden biri olmali (dakika): '.implode(', ', $allowed).'.'],
                ]);
            }

            return;
        }

        if ($minutes < $lot->min_duration_minutes) {
            throw ValidationException::withMessages([
                'ends_at' => ['Sure en az '.$lot->min_duration_minutes.' dakika olmali.'],
            ]);
        }

        if ($minutes > $lot->max_duration_minutes) {
            throw ValidationException::withMessages([
                'ends_at' => ['Sure en fazla '.$lot->max_duration_minutes.' dakika olabilir.'],
            ]);
        }
    }

    /** Park yerini bloke eden rezervasyonlar: onayli, devam eden ve suresi dolmamis kilitler. */
    public function blocking(): Builder
    {
        return Reservation::withoutGlobalScopes()->where(function (Builder $query) {
            $query->whereIn('status', [
                ReservationStatus::Confirmed->value,
                ReservationStatus::InProgress->value,
            ])->orWhere(function (Builder $held) {
                $held->where('status', ReservationStatus::Held->value)
                    ->where('hold_expires_at', '>', now());
            });
        });
    }

    /**
     * Su an icinde arac duran ve yakinda baslayacak bir rezervasyona verilemeyecek yerler.
     * Aracin suresi dolmamis rezervasyonu istenen baslangictan once bitiyorsa yer bosalacak kabul edilir.
     */
    private function occupiedSpots(int $lotId, CarbonInterface $start): Collection
    {
        if ($start->gte(now()->addMinutes(self::OCCUPIED_BUFFER_MINUTES))) {
            return collect();
        }

        return ParkingSession::withoutGlobalScopes()
            ->where('parking_lot_id', $lotId)
            ->whereNotNull('active_spot_id')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('reservations')
                ->whereColumn('reservations.id', 'parking_sessions.reservation_id')
                ->where('reservations.ends_at', '>', now())
                ->where('reservations.ends_at', '<=', $start))
            ->pluck('active_spot_id');
    }

    /** Arka arkaya rezervasyonlar (bitis = baslangic) cakisma sayilmaz. */
    public function overlapping(Builder $query, CarbonInterface $start, CarbonInterface $end): Builder
    {
        return $query->where('starts_at', '<', $end)->where('ends_at', '>', $start);
    }

    /**
     * current_status: park yerinin su anki durumu. available: secilen aralikta rezerve edilebilir mi.
     * Ikisi ayri kavramlardir. Otopark o aralikta kapaliysa (gecici kapanis veya calisma saatleri disi)
     * ya da yer bir sabit yer aboneligine atanmissa hicbir yer musait degildir.
     */
    public function availability(ParkingLot $lot, CarbonInterface $start, CarbonInterface $end): array
    {
        $closed = $this->isLotClosed($lot->id, $start, $end) || $this->outsideHours($lot, $start, $end);

        $taken = $this->overlapping($this->blocking()->where('parking_lot_id', $lot->id), $start, $end)
            ->pluck('parking_spot_id')
            ->flip();

        $subscribed = Subscription::blockingFixedSpots($lot->id, $start, $end)
            ->pluck('parking_spot_id')
            ->flip();

        $occupied = $this->occupiedSpots($lot->id, $start)->flip();

        return ParkingSpot::withoutGlobalScopes()
            ->where('parking_lot_id', $lot->id)
            ->orderBy('code')
            ->get()
            ->map(fn (ParkingSpot $spot) => [
                'id' => $spot->id,
                'code' => $spot->code,
                'grid_row' => $spot->grid_row,
                'grid_col' => $spot->grid_col,
                'current_status' => $spot->status->value,
                'available' => ! $closed
                    && $spot->status !== ParkingSpotStatus::OutOfService
                    && ! $taken->has($spot->id)
                    && ! $occupied->has($spot->id)
                    && ! $subscribed->has($spot->id),
            ])
            ->all();
    }

    public function hold(
        User $user,
        ParkingLot $lot,
        int $spotId,
        int $vehicleId,
        CarbonInterface $start,
        CarbonInterface $end,
    ): Reservation {
        if (! $this->isBookable($lot)) {
            throw ValidationException::withMessages(['parking_lot_id' => ['Otopark su an rezervasyona kapali.']]);
        }

        $this->validateInterval($lot, $start, $end);

        return DB::transaction(function () use ($user, $lot, $spotId, $vehicleId, $start, $end) {
            // Islemin ilk ifadesi kilitli okuma olmali: en guncel kayitlari gorur.
            $vehicle = Vehicle::where('user_id', $user->id)->whereKey($vehicleId)->lockForUpdate()->first();

            if ($vehicle === null) {
                throw ValidationException::withMessages(['vehicle_id' => ['Arac bulunamadi.']]);
            }

            $spot = ParkingSpot::withoutGlobalScopes()
                ->where('parking_lot_id', $lot->id)
                ->whereKey($spotId)
                ->lockForUpdate()
                ->first();

            if ($spot === null) {
                throw ValidationException::withMessages(['parking_spot_id' => ['Park yeri bulunamadi.']]);
            }

            // Gecici kapanis, calisma saati degisikligi ve abonelik olusturma ile yarismayi onlemek icin otopark satiri kilitlenir.
            $lockedLot = ParkingLot::withoutGlobalScopes()->whereKey($lot->id)->lockForUpdate()->first() ?? $lot;

            // Kilitsiz okumalar kilitlerden sonra gelir: once yapilan okuma eski goruntuyu sabitler, cakisan rezervasyon gorulmez.
            $this->blockedPlates->assertReservable($lot, $vehicle->plate);

            if ($spot->status === ParkingSpotStatus::OutOfService) {
                throw ValidationException::withMessages(['parking_spot_id' => ['Park yeri hizmet disi.']]);
            }

            if ($this->isLotClosed($lot->id, $start, $end)) {
                throw $this->failure('Otopark secilen aralikta gecici olarak kapali.', 'lot_closed', 409);
            }

            if ($this->outsideHours($lockedLot, $start, $end)) {
                throw $this->failure('Otopark secilen aralikta calisma saatleri disinda.', 'outside_hours', 409);
            }

            if ($this->overlapping($this->blocking()->where('vehicle_id', $vehicle->id), $start, $end)->exists()) {
                throw ValidationException::withMessages([
                    'vehicle_id' => ['Bu aracin secilen aralikta baska bir rezervasyonu var.'],
                ]);
            }

            if ($this->overlapping($this->blocking()->where('parking_spot_id', $spot->id), $start, $end)->exists()) {
                throw $this->failure(
                    'Secilen park yeri bu aralikta musait degil.',
                    'spot_unavailable',
                    409
                );
            }

            if ($this->occupiedSpots($lot->id, $start)->contains($spot->id)) {
                throw $this->failure('Secilen park yerinde su an bir arac var.', 'spot_unavailable', 409);
            }

            $assignedToSubscriber = Subscription::blockingFixedSpots($lot->id, $start, $end)
                ->where('parking_spot_id', $spot->id)
                ->exists();

            if ($assignedToSubscriber) {
                throw $this->failure(
                    'Secilen park yeri bu aralikta bir aboneye ayrilmis.',
                    'spot_unavailable',
                    409
                );
            }

            $reservation = new Reservation;
            $reservation->forceFill([
                'business_id' => $lot->business_id,
                'parking_lot_id' => $lot->id,
                'parking_spot_id' => $spot->id,
                'user_id' => $user->id,
                'vehicle_id' => $vehicle->id,
                'plate' => $vehicle->plate,
                'starts_at' => $start,
                'ends_at' => $end,
                'status' => ReservationStatus::Held,
                'hold_expires_at' => now()->addMinutes(self::HOLD_MINUTES),
            ])->save();

            return $reservation;
        });
    }

    public function confirm(User $user, Reservation $reservation): Reservation
    {
        $newlyConfirmed = false;

        $result = DB::transaction(function () use ($reservation, &$newlyConfirmed) {
            // Hold ile ayni kilit mantigi: once park yeri, sonra rezervasyon satiri.
            $spot = ParkingSpot::withoutGlobalScopes()->whereKey($reservation->parking_spot_id)->lockForUpdate()->first();
            $fresh = Reservation::withoutGlobalScopes()->lockForUpdate()->find($reservation->id);

            if ($fresh->status === ReservationStatus::Confirmed) {
                return $fresh; // tekrar onay zararsiz
            }

            if ($fresh->status === ReservationStatus::Expired) {
                return null;
            }

            if ($fresh->status !== ReservationStatus::Held) {
                throw $this->failure('Bu rezervasyon onaylanamaz.', 'not_confirmable', 409);
            }

            if ($fresh->hold_expires_at === null || $fresh->hold_expires_at->lte(now())) {
                $fresh->forceFill(['status' => ReservationStatus::Expired])->save();

                return null;
            }

            $lot = ParkingLot::withoutGlobalScopes()->find($fresh->parking_lot_id);

            $this->blockedPlates->assertReservable($lot, $fresh->plate);

            if ($spot === null || $spot->status === ParkingSpotStatus::OutOfService || ! $this->isBookable($lot)) {
                throw $this->failure('Park yeri veya otopark su an rezervasyona uygun degil.', 'spot_unavailable', 409);
            }

            if ($this->isLotClosed($lot->id, $fresh->starts_at, $fresh->ends_at)) {
                throw $this->failure('Otopark secilen aralikta gecici olarak kapali.', 'lot_closed', 409);
            }

            // Kilit ile onay arasinda calisma saatleri degismis olabilir.
            if ($this->outsideHours($lot, $fresh->starts_at, $fresh->ends_at)) {
                throw $this->failure('Otopark secilen aralikta calisma saatleri disinda.', 'outside_hours', 409);
            }

            $token = QrCodeService::newToken();

            $fresh->forceFill([
                'status' => ReservationStatus::Confirmed,
                'hold_expires_at' => null,
                'qr_token' => $token,
                'qr_token_hash' => QrCodeService::hashToken($token),
            ])->save();

            $newlyConfirmed = true;

            return $fresh;
        });

        if ($result === null) {
            throw $this->failure(
                'Rezervasyon icin ayrilan sure doldu. Lutfen park yerini yeniden secin.',
                'hold_expired',
                422
            );
        }

        if ($newlyConfirmed) {
            AuditLog::record('reservation.confirmed', $result, [
                'parking_spot_id' => $result->parking_spot_id,
                'starts_at' => $result->starts_at->toIso8601String(),
                'ends_at' => $result->ends_at->toIso8601String(),
            ], $result->business_id, $user);
        }

        return $result;
    }

    public function cancel(User $user, Reservation $reservation, ?string $reason): Reservation
    {
        $was = null;

        $result = DB::transaction(function () use ($user, $reservation, $reason, &$was) {
            $fresh = Reservation::withoutGlobalScopes()->lockForUpdate()->find($reservation->id);
            $was = $fresh->status;

            if ($fresh->status === ReservationStatus::Confirmed) {
                $lot = ParkingLot::withoutGlobalScopes()->find($fresh->parking_lot_id);
                $deadline = $fresh->starts_at->copy()->subMinutes($lot->cancellation_cutoff_minutes);

                if (now()->gt($deadline)) {
                    throw new HttpResponseException(response()->json([
                        'message' => 'Iptal suresi gecti: bu rezervasyon baslangictan en az '
                            .$lot->cancellation_cutoff_minutes.' dakika once iptal edilebilir.',
                        'code' => 'cancellation_window_closed',
                        'cancel_deadline' => $deadline->toIso8601String(),
                    ], 422));
                }
            } elseif ($fresh->status !== ReservationStatus::Held) {
                throw $this->failure('Bu rezervasyon iptal edilemez.', 'not_cancellable', 409);
            }

            $fresh->forceFill([
                'status' => ReservationStatus::Cancelled,
                'hold_expires_at' => null,
                'cancelled_at' => now(),
                'cancelled_by_id' => $user->id,
                'cancel_reason' => $reason !== null && $reason !== '' ? Str::limit($reason, 255, '') : null,
            ])->save();

            return $fresh;
        });

        AuditLog::record('reservation.cancelled', $result, [
            'was' => $was->value,
            'minutes_before_start' => (int) now()->diffInMinutes($result->starts_at, false),
        ], $result->business_id, $user);

        return $result;
    }

    /**
     * Isletme yoneticisi iptali: musteri iptal siniri uygulanmaz (kapanis ve hizmet disi
     * cakismalarini cozmek icin), ancak gerekce zorunludur ve denetim kaydina yazilir.
     */
    public function cancelByBusiness(User $admin, Reservation $reservation, string $reason): Reservation
    {
        $was = null;

        $result = DB::transaction(function () use ($admin, $reservation, $reason, &$was) {
            $fresh = Reservation::withoutGlobalScopes()->lockForUpdate()->find($reservation->id);
            $was = $fresh->status;

            if (! in_array($fresh->status, [ReservationStatus::Held, ReservationStatus::Confirmed], true)) {
                throw $this->failure('Bu rezervasyon iptal edilemez.', 'not_cancellable', 409);
            }

            $fresh->forceFill([
                'status' => ReservationStatus::Cancelled,
                'hold_expires_at' => null,
                'cancelled_at' => now(),
                'cancelled_by_id' => $admin->id,
                'cancel_reason' => Str::limit($reason, 255, ''),
            ])->save();

            return $fresh;
        });

        AuditLog::record('reservation.cancelled_by_business', $result, [
            'was' => $was->value,
            'reason' => Str::limit($reason, 255, ''),
            'minutes_before_start' => (int) now()->diffInMinutes($result->starts_at, false),
        ], $result->business_id, $admin);

        return $result;
    }

    private function failure(string $message, string $code, int $status): HttpResponseException
    {
        return new HttpResponseException(response()->json(['message' => $message, 'code' => $code], $status));
    }
}
