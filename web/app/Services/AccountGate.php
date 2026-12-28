<?php

namespace App\Services;

use App\Enums\BusinessStatus;
use App\Models\User;

/**
 * Bir hesabin sisteme girip girememesine dair tek karar noktasi.
 * Hem giriste hem de her kimlikli istekte (middleware) kullanilir.
 */
class AccountGate
{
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
