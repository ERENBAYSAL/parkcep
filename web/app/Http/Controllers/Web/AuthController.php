<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AccountGate;
use App\Services\WebLogin;
use App\Support\WebMessages;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(private WebLogin $login) {}

    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $user = User::where('email', $data['email'])->first();

        // Kullanici yoksa da hash kontrolu yapilir: yanit suresiyle hesap varligi anlasilmasin.
        $hash = $user?->password ?? Hash::make(Str::random(32));
        $passwordOk = Hash::check($data['password'], $hash);

        if ($user === null || ! $passwordOk) {
            return $this->fail($request, WebMessages::BAD_CREDENTIALS);
        }

        $reason = AccountGate::denialReason($user);

        if ($reason !== null) {
            return $this->fail($request, WebMessages::forReason($reason));
        }

        // Yoneticiler parolayla tam oturum acamaz; ikinci adim zorunludur.
        if ($user->requiresTwoFactor()) {
            $request->session()->regenerate();
            $request->session()->put('pending_login', [
                'user_id' => $user->id,
                'at' => now()->timestamp,
                'failures' => 0,
            ]);

            return redirect()->route($user->hasTwoFactorEnabled() ? 'two-factor' : 'two-factor.setup');
        }

        $this->login->complete($request, $user);

        return $this->login->redirect($request, $user);
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user !== null) {
            AuditLog::record('auth.logout', $user, ['channel' => 'web'], $user->business_id, $user);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function fail(Request $request, string $message): RedirectResponse
    {
        return back()->withInput($request->only('email'))->withErrors(['email' => $message]);
    }
}
