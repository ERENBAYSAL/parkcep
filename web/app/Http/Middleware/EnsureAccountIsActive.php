<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\AccountGate;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            $reason = AccountGate::denialReason($user);

            if ($reason !== null) {
                return response()->json(['message' => $reason], 403);
            }
        }

        return $next($request);
    }
}
