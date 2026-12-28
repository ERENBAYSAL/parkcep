<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TwoFactorService
{
    public const RECOVERY_CODE_COUNT = 8;

    /** Yeni gizli anahtar uretir; kullanici ilk kodu onaylayana kadar 2FA etkin sayilmaz. */
    public function beginSetup(User $user): array
    {
        $secret = Totp::generateSecret();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_counter' => null,
        ])->save();

        return [
            'secret' => $secret,
            'otpauth_uri' => Totp::uri($secret, $user->email, (string) config('app.name')),
        ];
    }

    /** Kod dogruysa 2FA'yi etkinlestirir ve kurtarma kodlarini (yalnizca bu seferlik acik halde) doner. */
    public function confirmSetup(User $user, string $code): ?array
    {
        if ($user->two_factor_secret === null || $user->hasTwoFactorEnabled()) {
            return null;
        }

        $counter = Totp::verify($user->two_factor_secret, $code, now()->timestamp);

        if ($counter === null) {
            return null;
        }

        $plain = $this->newRecoveryCodes();

        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_last_counter' => $counter,
            'two_factor_recovery_codes' => array_map(fn (string $c) => hash('sha256', $c), $plain),
        ])->save();

        return $plain;
    }

    /** Dogru ve daha once kullanilmamis kodu kabul eder; kullanimi atomik olarak kaydeder. */
    public function verifyCode(User $user, string $code): bool
    {
        if (! $user->hasTwoFactorEnabled()) {
            return false;
        }

        $counter = Totp::verify(
            $user->two_factor_secret,
            $code,
            now()->timestamp,
            afterCounter: $user->two_factor_last_counter,
        );

        if ($counter === null) {
            return false;
        }

        $updated = DB::table('users')
            ->where('id', $user->id)
            ->where(function ($query) use ($counter) {
                $query->whereNull('two_factor_last_counter')
                    ->orWhere('two_factor_last_counter', '<', $counter);
            })
            ->update(['two_factor_last_counter' => $counter]);

        return $updated === 1;
    }

    public function consumeRecoveryCode(User $user, string $code): bool
    {
        if (! $user->hasTwoFactorEnabled()) {
            return false;
        }

        return DB::transaction(function () use ($user, $code) {
            $fresh = User::query()->lockForUpdate()->find($user->id);

            if ($fresh === null) {
                return false;
            }

            $hash = hash('sha256', Str::lower(trim($code)));
            $codes = $fresh->two_factor_recovery_codes ?? [];

            foreach ($codes as $index => $stored) {
                if (hash_equals($stored, $hash)) {
                    unset($codes[$index]);
                    $fresh->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

                    return true;
                }
            }

            return false;
        });
    }

    /** Eski kodlari gecersiz kilar, yenilerini (yalnizca bu seferlik acik halde) doner. */
    public function regenerateRecoveryCodes(User $user): array
    {
        $plain = $this->newRecoveryCodes();

        $user->forceFill([
            'two_factor_recovery_codes' => array_map(fn (string $c) => hash('sha256', $c), $plain),
        ])->save();

        return $plain;
    }

    /** 2FA'yi tamamen kaldirir; hesap bir sonraki giriste kurulumu bastan yapar. */
    public function reset(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_counter' => null,
        ])->save();
    }

    private function newRecoveryCodes(): array
    {
        $plain = [];

        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $plain[] = Str::lower(Str::random(5)).'-'.Str::lower(Str::random(5));
        }

        return $plain;
    }
}
