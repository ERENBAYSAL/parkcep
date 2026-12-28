<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * E-posta dogrulama ve parola sifirlama icin sureli, tek kullanimlik baglanti kodlari.
 * Duz kod saklanmaz, yalnizca SHA-256 ozeti saklanir.
 */
class OneTimeTokenService
{
    public const EMAIL_VERIFICATION = 'email_verification';

    public const PASSWORD_RESET = 'password_reset';

    private const TTL_MINUTES = [
        self::EMAIL_VERIFICATION => 1440,
        self::PASSWORD_RESET => 60,
    ];

    public static function ttlMinutes(string $purpose): int
    {
        return self::TTL_MINUTES[$purpose];
    }

    /** Yeni kod uretir; ayni amacla verilmis kullanilmamis eski kodlari gecersiz kilar. */
    public function issue(User $user, string $purpose): string
    {
        DB::table('one_time_tokens')
            ->where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->delete();

        $plain = Str::random(48);

        DB::table('one_time_tokens')->insert([
            'user_id' => $user->id,
            'purpose' => $purpose,
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addMinutes(self::ttlMinutes($purpose)),
            'created_at' => now(),
        ]);

        return $plain;
    }

    /** Kod gecerliyse kullanildi olarak isaretler ve kullaniciyi doner; aksi halde null. */
    public function consume(string $email, string $purpose, string $plain): ?User
    {
        return DB::transaction(function () use ($email, $purpose, $plain) {
            $user = User::where('email', $email)->first();

            if ($user === null || ! $user->is_active) {
                return null;
            }

            $row = DB::table('one_time_tokens')
                ->where('user_id', $user->id)
                ->where('purpose', $purpose)
                ->where('token_hash', hash('sha256', $plain))
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                return null;
            }

            DB::table('one_time_tokens')->where('id', $row->id)->update(['used_at' => now()]);

            return $user;
        });
    }
}
