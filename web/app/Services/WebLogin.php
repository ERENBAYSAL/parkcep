<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** Tarayici oturumu acma: yalnizca tum kontroller (parola, hesap durumu, 2FA) gectikten sonra cagrilir. */
class WebLogin
{
    public function complete(Request $request, User $user, array $meta = []): void
    {
        Auth::guard('web')->login($user);

        // Oturum sabitleme saldirilarina karsi kimlik degisince oturum kimligi yenilenir.
        $request->session()->regenerate();
        $request->session()->forget('pending_login');

        AuditLog::record('auth.login', $user, ['channel' => 'web'] + $meta, $user->business_id, $user);

        app(LoginDeviceTracker::class)->record($user, 'web', null, $request);
    }

    /**
     * Giristen once istenen sayfaya doner. Sayfa bu role kapaliysa (ayni tarayicida baska rolden kalan adres)
     * 403 yerine gosterge paneli acilir.
     */
    public function redirect(Request $request, User $user): RedirectResponse
    {
        $path = parse_url((string) $request->session()->get('url.intended'), PHP_URL_PATH) ?: '/';

        if (! $this->mayOpen($user, $path)) {
            $request->session()->forget('url.intended');
        }

        return redirect()->intended(route('dashboard'));
    }

    private function mayOpen(User $user, string $path): bool
    {
        if (Str::is(['/', '/dashboard', '/notifications', '/account'], $path)) {
            return true;
        }

        return match ($user->role) {
            UserRole::Customer => Str::is(['/my/*', '/feedback'], $path),
            UserRole::PlatformAdmin => Str::is('/platform/*', $path),
            default => ! Str::is(['/my/*', '/platform/*'], $path),
        };
    }
}
