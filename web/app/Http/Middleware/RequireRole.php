<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Kullanim: RequireRole::class.':business_admin,staff' */
class RequireRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $allowed = array_map(fn (string $role) => UserRole::from($role), $roles);
        $user = $request->user();

        if (! $user instanceof User || ! in_array($user->role, $allowed, true)) {
            return response()->json(['message' => 'Bu islem icin yetkiniz yok.'], 403);
        }

        return $next($request);
    }
}
