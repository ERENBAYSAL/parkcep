<?php

namespace App\Services;

use App\Enums\ParkingLotStatus;
use App\Enums\ParkingSpotStatus;
use App\Enums\ReservationStatus;
use App\Models\AuditLog;
use App\Models\ParkingLot;
use App\Models\ParkingSession;
use App\Models\ParkingSpot;
use App\Models\Reservation;
use App\Models\Subscription;
use App\Models\Tariff;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;

/** Arac girisinin kosullari: otopark acik mi, tarife var mi, yer ve plaka uygun mu. */
class EntryRules
{
    public function __construct(
        private ReservationService $reservations,
        private TariffService $tariffs,
        private WorkingHoursService $hours,
        private BlockedPlateService $blockedPlates,
    ) {}

    public function spotReservedSoon(ParkingSpot $spot): bool
    {
        return $this->reservations->blocking()
            ->where('parking_spot_id', $spot->id)
            ->where('starts_at', '<', now()->addMinutes(ParkingSessionService::WALK_IN_BUFFER_MINUTES))
            ->where('ends_at', '>', now())
            ->exists();
    }

    public function spotAssignedToSubscriber(ParkingLot $lot, ParkingSpot $spot): bool
    {
        return Subscription::blockingFixedSpots($lot->id, now(), now()->addMinutes(ParkingSessionService::WALK_IN_BUFFER_MINUTES))
            ->where('parking_spot_id', $spot->id)
            ->exists();
    }

    public function assertLotOpen(ParkingLot $lot): void
    {
        if ($lot->status !== ParkingLotStatus::Active) {
            throw $this->fail('Otopark aktif degil.', 'lot_inactive', 409);
        }

        if ($this->reservations->isLotClosed($lot->id, now(), now()->addMinute())) {
            throw $this->fail('Otopark su an gecici olarak kapali.', 'lot_closed', 409);
        }

        $this->hours->assertOpenNow($lot);
    }

    public function requireTariff(ParkingLot $lot): Tariff
    {
        $tariff = $this->tariffs->effectiveAt($lot->id, now());

        if ($tariff === null) {
            throw $this->fail('Tarife tanimli olmadan giris yapilamaz.', 'tariff_missing', 409);
        }

        return $tariff;
    }

    public function assertSpotFree(ParkingSpot $spot, string $message): void
    {
        $occupied = $spot->status === ParkingSpotStatus::Occupied
            || ParkingSession::withoutGlobalScopes()->where('active_spot_id', $spot->id)->exists();

        if ($occupied) {
            throw $this->fail($message, 'spot_occupied', 409);
        }
    }

    public function assertPlateAllowed(ParkingLot $lot, string $plate): void
    {
        $this->blockedPlates->assertEntryAllowed($lot, $plate);
    }

    public function assertPlateFree(ParkingLot $lot, string $plate): void
    {
        $inside = ParkingSession::withoutGlobalScopes()
            ->where('business_id', $lot->business_id)
            ->where('active_plate', $plate)
            ->exists();

        if ($inside) {
            throw $this->fail('Bu plakali arac zaten iceride.', 'vehicle_already_inside', 409);
        }
    }

    /**
     * Rezervasyon saati gelmis aracin rezervasyonsuz alinmasi, rezervasyonun bos yere no-show olmasina yol acar.
     * Plaka sahibi olmayan biri de o plakayla rezervasyon yapabilir: gorevli rezervasyonun bu kisiye ait olmadigini
     * bildirirse ($disowned) giris engellenmez, durum denetim kaydina yazilir.
     */
    public function assertNoOwnReservation(ParkingLot $lot, string $plate, bool $disowned = false): void
    {
        $reservation = Reservation::withoutGlobalScopes()
            ->where('parking_lot_id', $lot->id)
            ->where('plate', $plate)
            ->where('status', ReservationStatus::Confirmed->value)
            ->where('starts_at', '<=', now()->addMinutes(QrCodeService::EARLY_ENTRY_MINUTES))
            ->where('starts_at', '>=', now()->subMinutes($lot->grace_minutes))
            ->first();

        if ($reservation === null) {
            return;
        }

        if (! $disowned) {
            throw $this->fail(
                'Bu plakanin gecerli bir rezervasyonu var; QR kod ile giris yapin.',
                'has_reservation',
                409
            );
        }

        AuditLog::record('reservation.disowned_at_gate', $reservation, ['plate' => $plate], $lot->business_id);
    }

    /** Es zamanli isteklerde veritabani benzersiz indeksi devreye girerse temiz bir hata doner. */
    public function guarded(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (QueryException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }

            throw $this->fail('Arac veya park yeri baska bir islemde kullaniliyor.', 'concurrent_entry', 409);
        }
    }

    private function fail(string $message, string $code, int $status, array $extra = []): HttpResponseException
    {
        return new HttpResponseException(response()->json(['message' => $message, 'code' => $code] + $extra, $status));
    }
}
