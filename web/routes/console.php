<?php

use Illuminate\Support\Facades\Schedule;

// Gec kalma (no-show) ve kilit temizligi. Yerelde: php artisan schedule:work
Schedule::command('park:process-reservations')->everyMinute()->withoutOverlapping();

// Rezervasyon hatirlatmasi ve abonelik uyarilari.
Schedule::command('park:send-notifications')->everyFiveMinutes()->withoutOverlapping();

// Suresi dolmus kodlar ve belirtecler.
Schedule::command('park:prune')->dailyAt('03:10')->timezone('Europe/Istanbul');

// Gunluk veritabani yedegi: son 14 yedek saklanir (storage/app/backups).
Schedule::command('park:backup')->dailyAt('03:30')->timezone('Europe/Istanbul')->withoutOverlapping();
