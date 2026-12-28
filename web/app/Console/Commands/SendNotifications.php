<?php

namespace App\Console\Commands;

use App\Services\NotificationScheduler;
use Illuminate\Console\Command;

class SendNotifications extends Command
{
    protected $signature = 'park:send-notifications';

    protected $description = 'Rezervasyon hatirlatmalarini ve abonelik uyarilarini gonderir.';

    public function handle(NotificationScheduler $scheduler): int
    {
        $reminders = $scheduler->sendReminders();
        $subscriptions = $scheduler->sendSubscriptionNotices();

        $this->info(
            "Hatirlatma: {$reminders}, abonelik yaklasiyor: {$subscriptions['expiring']}, abonelik bitti: {$subscriptions['expired']}"
        );

        return self::SUCCESS;
    }
}
