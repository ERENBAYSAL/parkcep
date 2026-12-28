<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** E-postasi dogrulanmamis hesabin (ornegin rezervasyon gibi) korunan islemlere erismesini engeller. */
class RequireVerifiedEmail
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->email_verified_at === null) {
            return response()->json([
                'message' => 'Bu islem icin e-posta adresinizi dogrulamaniz gerekir.',
                'code' => 'email_not_verified',
            ], 403);
        }

        return $next($request);
    }
}
