<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Models\AuditLog;
use App\Models\ParkingLot;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;

/**
 * Zamana bagli rezervasyon gecisleri: suresi dolan kilitler ve gec kalma (no-show).
 * Komut her dakika calisir; satir kilitleriyle giris-cikis akisiyla yarismaz.
 */
class ReservationLifecycleService
{
    private const BATCH = 200;

    /** Suresi dolan onaysiz kilitleri "expired" yapar. Sorgularda zaten yok sayilirlar; bu yalnizca kayit duzenidir. */
    public function expireHolds(): int
    {
        return Reservation::withoutGlobalScopes()
            ->where('status', ReservationStatus::Held->value)
            ->where('hold_expires_at', '<=', now())
            ->update(['status' => ReservationStatus::Expired->value]);
    }

    /** Toleransi (otoparkin grace_minutes degeri) dolmus ve girisi yapilmamis onayli rezervasyonlari no-show yapar. */
    public function markNoShows(): int
    {
        $count = 0;
        $lastId = 0;

        do {
            $ids = DB::table('reservations')
                ->join('parking_lots', 'parking_lots.id', '=', 'reservations.parking_lot_id')
                ->where('reservations.status', ReservationStatus::Confirmed->value)
                ->where('reservations.id', '>', $lastId)
                ->whereRaw(
                    'reservations.starts_at < DATE_SUB(?, INTERVAL parking_lots.grace_minutes MINUTE)',
                    [now()->format('Y-m-d H:i:s')]
                )
                ->orderBy('reservations.id')
                ->limit(self::BATCH)
                ->pluck('reservations.id');

            foreach ($ids as $id) {
                $lastId = (int) $id;

                if ($this->markNoShow((int) $id)) {
                    $count++;
                }
            }
        } while ($ids->count() === self::BATCH);

        return $count;
    }

    private function markNoShow(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            // Satir kilitlenip durum yeniden kontrol edilir: ayni anda giris yapildiysa no-show uygulanmaz.
            $reservation = Reservation::withoutGlobalScopes()->lockForUpdate()->find($id);

            if ($reservation === null || $reservation->status !== ReservationStatus::Confirmed) {
                return false;
            }

            $lot = ParkingLot::withoutGlobalScopes()->find($reservation->parking_lot_id);

            if ($reservation->starts_at->copy()->addMinutes($lot->grace_minutes)->gt(now())) {
                return false;
            }

            $reservation->forceFill([
                'status' => ReservationStatus::NoShow,
                'no_show_at' => now(),
                'no_show_reason' => 'grace_period_expired',
            ])->save();

            AuditLog::record('reservation.no_show', $reservation, [
                'reason' => 'grace_period_expired',
                'parking_lot_id' => $lot->id,
                'parking_lot' => $lot->name,
                'grace_minutes' => $lot->grace_minutes,
                'starts_at' => $reservation->starts_at->toIso8601String(),
            ], $reservation->business_id);

            return true;
        });
    }
}
