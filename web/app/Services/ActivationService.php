<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sureli, tek kullanimlik aktivasyon kodlari. Duz kod saklanmaz, yalnizca SHA-256 ozeti saklanir.
 */
class ActivationService
{
    public const TTL_HOURS = 72;

    /** Yeni kod uretir, kullanicinin onceki kullanilmamis kodlarini gecersiz kilar. */
    public function issue(User $user): string
    {
        DB::table('account_activations')
            ->where('user_id', $user->id)
            ->whereNull('used_at')
            ->delete();

        $plain = Str::random(48);

        DB::table('account_activations')->insert([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addHours(self::TTL_HOURS),
            'created_at' => now(),
        ]);

        return $plain;
    }

    /** Kod gecerliyse parolayi belirler ve hesabi aktive eder; aksi halde null doner. */
    public function activate(string $email, string $plain, string $password): ?User
    {
        return DB::transaction(function () use ($email, $plain, $password) {
            $user = User::where('email', $email)->first();

            if ($user === null || ! $user->is_active) {
                return null;
            }

            $row = DB::table('account_activations')
                ->where('user_id', $user->id)
                ->where('token_hash', hash('sha256', $plain))
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                return null;
            }

            DB::table('account_activations')->where('id', $row->id)->update(['used_at' => now()]);

            $user->password = $password;
            $user->activated_at = now();
            $user->email_verified_at ??= now();
            $user->save();

            return $user;
        });
    }
}
