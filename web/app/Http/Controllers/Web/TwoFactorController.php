<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AccountGate;
use App\Services\Totp;
use App\Services\TwoFactorService;
use App\Services\WebLogin;
use App\Support\WebMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Iki asamali dogrulama. Parolasi dogrulanmis ama henuz oturum acmamis yonetici, oturumda
 * "pending_login" durumunda bekler (10 dakika, 5 hatali deneme). Tam oturum yalnizca burada acilir.
 */
class TwoFactorController extends Controller
{
    private const MAX_FAILURES = 5;

    private const TTL_SECONDS = 600;

    public function __construct(private TwoFactorService $mfa, private WebLogin $login) {}

    public function show(Request $request): mixed
    {
        $user = $this->pendingUser($request);

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        if (! $user->hasTwoFactorEnabled()) {
            return redirect()->route('two-factor.setup');
        }

        return view('auth.two-factor');
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        if (! $user->hasTwoFactorEnabled()) {
            return redirect()->route('two-factor.setup');
        }

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:16'],
            'recovery_code' => ['nullable', 'string', 'max:32'],
        ]);

        $code = trim((string) ($data['code'] ?? ''));
        $recovery = trim((string) ($data['recovery_code'] ?? ''));

        if ($code === '' && $recovery === '') {
            return back()->withErrors(['code' => 'Doğrulama kodunu girin.']);
        }

        $ok = $code !== ''
            ? $this->mfa->verifyCode($user, $code)
            : $this->mfa->consumeRecoveryCode($user, $recovery);

        if (! $ok) {
            return $this->failed($request, $user);
        }

        $this->login->complete($request, $user, ['mfa' => true, 'recovery_code_used' => $code === '']);

        return $this->login->redirect($request, $user);
    }

    public function setup(Request $request): mixed
    {
        $user = $this->pendingUser($request);

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        if ($user->hasTwoFactorEnabled()) {
            return redirect()->route('two-factor');
        }

        // Onaylanmamis bir anahtar varsa yeniden kullanilir: sayfa yenilenince QR kod degismez.
        $secret = $user->two_factor_secret ?? $this->mfa->beginSetup($user)['secret'];

        return response()
            ->view('auth.two-factor-setup', [
                'secret' => $secret,
                'uri' => Totp::uri($secret, $user->email, (string) config('app.name')),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function confirm(Request $request): mixed
    {
        $user = $this->pendingUser($request);

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'max:16'],
        ]);

        $codes = $this->mfa->confirmSetup($user, $data['code']);

        if ($codes === null) {
            return $this->failed($request, $user);
        }

        AuditLog::record('auth.mfa_enabled', $user, ['channel' => 'web'], $user->business_id, $user);

        $this->login->complete($request, $user, ['mfa' => true]);

        // Kurtarma kodlari oturuma veya veritabanina yazilmaz; yalnizca bu yanitta bir kez gosterilir.
        return response()
            ->view('auth.recovery-codes', ['codes' => $codes])
            ->header('Cache-Control', 'no-store, private');
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget('pending_login');

        return redirect()->route('login');
    }

    /** Bekleyen giris yoksa (veya suresi/hesap durumu bozulmussa) giris sayfasina yonlendirir. */
    private function pendingUser(Request $request): User|RedirectResponse
    {
        if (Auth::guard('web')->check()) {
            return redirect()->route('dashboard');
        }

        $pending = $request->session()->get('pending_login');

        if (! is_array($pending)) {
            return redirect()->route('login');
        }

        $user = now()->timestamp - (int) ($pending['at'] ?? 0) > self::TTL_SECONDS
            ? null
            : User::find($pending['user_id'] ?? 0);

        if ($user === null || AccountGate::denialReason($user) !== null) {
            $request->session()->forget('pending_login');

            return redirect()->route('login')->withErrors(['email' => WebMessages::SESSION_EXPIRED]);
        }

        return $user;
    }

    private function failed(Request $request, User $user): RedirectResponse
    {
        $pending = (array) $request->session()->get('pending_login');
        $pending['failures'] = (int) ($pending['failures'] ?? 0) + 1;

        AuditLog::record('auth.mfa_failed', $user, [
            'attempt' => $pending['failures'],
            'channel' => 'web',
        ], $user->business_id, $user);

        if ($pending['failures'] >= self::MAX_FAILURES) {
            $request->session()->forget('pending_login');

            return redirect()->route('login')->withErrors(['email' => WebMessages::TOO_MANY_CODES]);
        }

        $request->session()->put('pending_login', $pending);

        return back()->withErrors(['code' => 'Doğrulama kodu hatalı.']);
    }
}
