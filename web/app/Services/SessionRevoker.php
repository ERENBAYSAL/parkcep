<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Bir kullanicinin mobil token'larini ve web oturumlarini kapatir (istenirse birini disarida birakir). */
class SessionRevoker
{
    public function revokeAll(User $user, ?string $exceptSessionId = null, ?int $exceptTokenId = null): void
    {
        $user->tokens()
            ->when($exceptTokenId !== null, fn ($query) => $query->where('id', '!=', $exceptTokenId))
            ->delete();

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')
                ->where('user_id', $user->id)
                ->when($exceptSessionId !== null, fn ($query) => $query->where('id', '!=', $exceptSessionId))
                ->delete();
        }
    }
}
