<?php

namespace App\Console\Commands;

use App\Services\ReservationLifecycleService;
use Illuminate\Console\Command;

class ProcessReservations extends Command
{
    protected $signature = 'park:process-reservations';

    protected $description = 'Suresi dolan kilitleri temizler ve toleransi dolan rezervasyonlari no-show yapar.';

    public function handle(ReservationLifecycleService $lifecycle): int
    {
        $expired = $lifecycle->expireHolds();
        $noShows = $lifecycle->markNoShows();

        $this->info("Suresi dolan kilit: {$expired}, no-show: {$noShows}");

        return self::SUCCESS;
    }
}
