<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackup;
use Illuminate\Console\Command;
use Throwable;

class RestoreDatabase extends Command
{
    protected $signature = 'park:restore
        {file : Yedek dosyası (tam yol veya backups klasöründeki ad)}
        {--database= : Canlı veritabanı yerine başka bir (önceden oluşturulmuş) veritabanına yükle}
        {--force : Onay sormadan çalıştır}
        {--no-safety-backup : Geri yüklemeden önce güvenlik yedeği alma}';

    protected $description = 'Bir yedeği veritabanına geri yükler. DİKKAT: hedef veritabanındaki tablolar yedekteki hâlleriyle değiştirilir.';

    public function handle(DatabaseBackup $backup): int
    {
        $given = (string) $this->argument('file');
        $path = is_file($given) ? $given : $backup->directory().'/'.basename($given);

        if (! is_file($path)) {
            $this->error('Yedek dosyası bulunamadı: '.$given);

            return self::FAILURE;
        }

        if (! $backup->verify($path)) {
            $this->error('Yedek dosyası bozuk veya eksik; geri yükleme yapılmadı.');

            return self::FAILURE;
        }

        try {
            $target = $backup->connection($this->option('database') ?: null)['database'];
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (app()->isProduction() && ! $this->option('force')) {
            $this->error('Canlı ortamda geri yükleme için --force gerekir.');

            return self::FAILURE;
        }

        if (! $this->option('force')) {
            $answer = $this->ask("Devam etmek için veritabanı adını yazın ({$target})");

            if ($answer !== $target) {
                $this->error('İptal edildi: veritabanı adı eşleşmedi.');

                return self::FAILURE;
            }
        }

        try {
            // Canlı veritabanının üzerine yazılıyorsa önce güvenlik yedeği alınır.
            if (! $this->option('database') && ! $this->option('no-safety-backup')) {
                $safety = $backup->backup();
                $this->line('Güvenlik yedeği: '.$safety['path']);
            }

            $backup->restore($path, $this->option('database') ?: null);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Geri yüklendi: {$path} → {$target}");

        return self::SUCCESS;
    }
}
