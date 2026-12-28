<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** Geliştirme kolaylığı: e-posta bağlantısını beklemeden bir hesabın e-postasını doğrulanmış sayar. */
class VerifyEmail extends Command
{
    protected $signature = 'park:verify-email {email : Doğrulanacak hesabın e-postası}';

    protected $description = 'Geliştirme ortamında bir hesabın e-postasını doğrulanmış olarak işaretler.';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('Bu komut canlı ortamda çalıştırılmaz.');

            return self::FAILURE;
        }

        $user = User::withoutGlobalScopes()->where('email', Str::lower($this->argument('email')))->first();

        if ($user === null) {
            $this->error('Bu e-postaya ait hesap bulunamadı.');

            return self::FAILURE;
        }

        if ($user->email_verified_at !== null) {
            $this->info('E-posta zaten doğrulanmış.');

            return self::SUCCESS;
        }

        $user->forceFill(['email_verified_at' => now()])->save();

        $this->info("{$user->email} doğrulanmış olarak işaretlendi.");

        return self::SUCCESS;
    }
}
