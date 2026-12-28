<?php

namespace App\Http\Middleware;

use App\Enums\StaffPermission;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kullanim: 'web.can:vehicle_entry_exit,record_payment' (listedeki izinlerden biri yeterli).
 * Isletme yoneticisi dogal olarak tum izinlere sahiptir. Yetkisiz kullanici 403 sayfasi gorur.
 */
class RequireWebPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        $granted = $user !== null && collect($permissions)->contains(
            fn (string $permission) => $user->hasStaffPermission(StaffPermission::from($permission))
        );

        abort_unless($granted, 403);

        return $next($request);
    }
}
