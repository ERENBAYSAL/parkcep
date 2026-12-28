<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Gec kalma (no-show) ve kilit temizligi. Yerelde: php artisan schedule:work
Schedule::command('park:process-reservations')->everyMinute()->withoutOverlapping();

// Rezervasyon hatirlatmasi ve abonelik uyarilari.
Schedule::command('park:send-notifications')->everyFiveMinutes()->withoutOverlapping();
