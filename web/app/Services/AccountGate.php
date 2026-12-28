<?php

namespace App\Services;

use App\Enums\BusinessStatus;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Bir hesabin sisteme girip girememesine dair tek karar noktasi.
 * Hem giriste hem de her kimlikli istekte (middleware) kullanilir.
 */
class AccountGate
{
    /**
     * Parola denetimi. Hesap yoksa da ayni maliyette tek bir hash kontrolu yapilir; boylece yanit suresinden
     * e-postanin kayitli olup olmadigi anlasilmaz. Bos hash bir kez uretilip onbellekte tutulur.
     */
    public static function passwordMatches(?User $user, string $password): bool
    {
        $decoy = Cache::rememberForever(
            'login:decoy-hash:'.config('hashing.bcrypt.rounds', 12),
            fn () => Hash::make(Str::random(32)),
        );

        return Hash::check($password, $user?->password ?? $decoy) && $user !== null;
    }

    public static function denialReason(User $user): ?string
    {
        if (! $user->is_active) {
            return 'Hesap devre disi.';
        }

        if ($user->role->isBusinessScoped()) {
            $business = $user->business;

            if ($business?->status === BusinessStatus::Pending) {
                return 'Isletme basvurusu onay bekliyor.';
            }

            if ($business?->status === BusinessStatus::Rejected) {
                return 'Isletme basvurusu onaylanmadi.';
            }

            if ($business === null || ! $business->isActive()) {
                return 'Isletme hesabi devre disi.';
            }

            if ($user->activated_at === null) {
                return 'Hesap henuz aktive edilmemis.';
            }
        }

        return null;
    }
}
