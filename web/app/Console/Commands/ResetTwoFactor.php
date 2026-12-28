<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\SessionRevoker;
use App\Services\TwoFactorService;
use Illuminate\Console\Command;

/** Telefonunu kaybeden yoneticinin (ozellikle tek platform yoneticisinin) iki asamali dogrulamasini sifirlar. */
class ResetTwoFactor extends Command
{
    protected $signature = 'park:reset-two-factor {email : Hesabın e-postası} {--force : Onay sormadan uygula}';

    protected $description = 'Bir hesabın iki aşamalı doğrulamasını sıfırlar; hesap bir sonraki girişte yeniden kurulum yapar.';

    public function handle(TwoFactorService $mfa, SessionRevoker $revoker): int
    {
        $user = User::where('email', (string) $this->argument('email'))->first();

        if ($user === null) {
            $this->error('Bu e-posta ile kayıtlı hesap bulunamadı.');

            return self::FAILURE;
        }

        if (! $user->requiresTwoFactor()) {
            $this->error('Bu hesap için iki aşamalı doğrulama zorunlu değil; sıfırlanacak bir şey yok.');

            return self::FAILURE;
        }

        if ($user->two_factor_secret === null) {
            $this->info('Bu hesapta iki aşamalı doğrulama zaten kurulu değil.');

            return self::SUCCESS;
        }

        $question = "{$user->email} hesabının iki aşamalı doğrulaması sıfırlansın mı?";

        if (! $this->option('force') && ! $this->confirm($question, false)) {
            $this->line('İptal edildi; hiçbir şey değişmedi.');

            return self::SUCCESS;
        }

        $mfa->reset($user);
        $revoker->revokeAll($user);

        AuditLog::record('user.two_factor_reset', $user, ['by' => 'cli'], $user->business_id);

        $this->info('İki aşamalı doğrulama sıfırlandı; açık oturumlar kapatıldı. Hesap bir sonraki girişte kurulumu yeniden yapacak.');

        return self::SUCCESS;
    }
}
