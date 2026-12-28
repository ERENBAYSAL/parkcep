<?php

namespace App\Observers;

use App\Enums\SessionStatus;
use App\Models\ParkingSession;
use App\Services\NotificationService;

/** Cikis ucreti hesaplandiginda (checkout) musteriye bildirim uretir. */
class ParkingSessionObserver
{
    public function updated(ParkingSession $session): void
    {
        if ($session->wasChanged('checkout_at')
            && $session->checkout_at !== null
            && $session->status === SessionStatus::Active) {
            app(NotificationService::class)->sessionFee($session);
        }
    }
}
