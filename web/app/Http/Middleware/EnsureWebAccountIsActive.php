<?php

namespace App\Http\Middleware;

use App\Services\AccountGate;
use App\Support\WebMessages;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Web oturumunda her istekte hesap durumu yeniden kontrol edilir: hesap veya isletme sonradan
 * devre disi birakilirsa kullanici bir sonraki sayfada oturumdan atilir. Musteriler webde oturum tutamaz.
 */
class EnsureWebAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $reason = AccountGate::denialReason($user);

        if ($reason === null) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors([
            'email' => $reason !== null ? WebMessages::forReason($reason) : WebMessages::CUSTOMER_ON_WEB,
        ]);
    }
}
