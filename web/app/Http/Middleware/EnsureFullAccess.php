<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Iki asamali dogrulamasi bitmemis (yalnizca "mfa:*" yetkili) token'larin
 * normal uclara erismesini engeller.
 */
class EnsureFullAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();

        if ($token !== null
            && ! $token->can('*')
            && ($token->can('mfa:verify') || $token->can('mfa:setup'))) {
            return response()->json(['message' => 'Iki asamali dogrulama tamamlanmadi.'], 403);
        }

        return $next($request);
    }
}
