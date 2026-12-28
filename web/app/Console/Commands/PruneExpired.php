<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Süresi dolmuş tek kullanımlık kodları, aktivasyon kodlarını ve erişim belirteçlerini siler. */
class PruneExpired extends Command
{
    protected $signature = 'park:prune {--days=7 : Süresi dolduktan sonra beklenecek gün}';

    protected $description = 'Süresi dolmuş kodları ve oturum belirteçlerini temizler.';

    public function handle(): int
    {
        $before = now()->subDays(max(0, (int) $this->option('days')));

        foreach (['one_time_tokens', 'account_activations', 'personal_access_tokens'] as $table) {
            $this->line($table.': '.DB::table($table)->where('expires_at', '<', $before)->delete());
        }

        return self::SUCCESS;
    }
}
