<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackup;
use Illuminate\Console\Command;
use Throwable;

class BackupDatabase extends Command
{
    protected $signature = 'park:backup
        {--keep=14 : Saklanacak son yedek sayısı}
        {--dry-run : Hiçbir şey yazmadan çalışacak komutu göster}';

    protected $description = 'Veritabanının sıkıştırılmış, doğrulanmış yedeğini alır (storage/app/backups).';

    public function handle(DatabaseBackup $backup): int
    {
        $keep = max(1, (int) $this->option('keep'));

        if ($this->option('dry-run')) {
            try {
                $command = $backup->dumpCommand($backup->connection(), $backup->binary('mysqldump'));
            } catch (Throwable $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }

            $this->line('MYSQL_PWD=*** (ortam değişkeni; komut satırında görünmez)');
            $this->line(implode(' ', array_map('escapeshellarg', $command)));
            $this->line('Hedef klasör: '.$backup->directory().' · saklanacak yedek: '.$keep);

            return self::SUCCESS;
        }

        try {
            $result = $backup->backup();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (! $backup->verify($result['path'])) {
            $this->error('Yedek doğrulanamadı (dosya eksik görünüyor): '.$result['path']);

            return self::FAILURE;
        }

        $deleted = $backup->retain($keep);

        $this->info(sprintf('Yedek alındı ve doğrulandı: %s (%s)', $result['path'], $this->size($result['bytes'])));

        if ($deleted !== []) {
            $this->line(count($deleted).' eski yedek silindi (son '.$keep.' yedek saklanıyor).');
        }

        return self::SUCCESS;
    }

    private function size(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1).' MB' : max(1, (int) round($bytes / 1024)).' KB';
    }
}
