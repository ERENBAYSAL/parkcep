<?php

namespace App\Observers;

use App\Models\Payment;
use App\Services\NotificationService;

/** Odeme kaydi olusturuldugunda musteriye bildirim uretir. */
class PaymentObserver
{
    public function created(Payment $payment): void
    {
        app(NotificationService::class)->paymentCreated($payment);
    }
}
