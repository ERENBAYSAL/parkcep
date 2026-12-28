<?php

namespace App\Observers;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Services\NotificationService;

/**
 * Rezervasyon durum ve sure degisikliklerinde musteriye bildirim uretir.
 * Servis katmani bildirimlerden habersizdir; bildirim hatalari NotificationService icinde yutulur.
 */
class ReservationObserver
{
    public function updated(Reservation $reservation): void
    {
        $notifications = app(NotificationService::class);

        if ($reservation->wasChanged('status')) {
            match ($reservation->status) {
                ReservationStatus::Confirmed => $notifications->reservationConfirmed($reservation),
                // Onaylanmamis kilidi birakmak iptal bildirimi uretmez.
                ReservationStatus::Cancelled => $this->previousStatus($reservation) === ReservationStatus::Confirmed
                    ? $notifications->reservationCancelled(
                        $reservation,
                        (int) $reservation->cancelled_by_id !== (int) $reservation->user_id
                    )
                    : null,
                ReservationStatus::NoShow => $notifications->reservationNoShow($reservation),
                default => null,
            };

            return;
        }

        if ($reservation->wasChanged('ends_at')
            && in_array($reservation->status, [ReservationStatus::Confirmed, ReservationStatus::InProgress], true)) {
            $notifications->reservationExtended($reservation);
        }
    }

    private function previousStatus(Reservation $reservation): ?ReservationStatus
    {
        $original = $reservation->getOriginal('status');

        return $original instanceof ReservationStatus ? $original : ReservationStatus::tryFrom((string) $original);
    }
}
