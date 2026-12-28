<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\SecurityMailer;
use App\Services\SessionRevoker;
use App\Services\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/** Oturumdaki kullanicinin kendi hesap guvenligi: parola degistirme ve kurtarma kodlarini yenileme. */
class AccountSecurityController extends Controller
{
    public function changePassword(Request $request, SessionRevoker $revoker): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ], [
            'current_password.required' => 'Mevcut parolanızı girin.',
        ]);

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => ['Mevcut parola hatalı.']]);
        }

        if (Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => ['Yeni parola mevcut parolayla aynı olamaz.']]);
        }

        $user->password = $data['password'];
        $user->save();

        // Parola degisince diger tum oturumlar ve token'lar kapanir; kullanilan oturum acik kalir.
        $token = $user->currentAccessToken();

        $revoker->revokeAll(
            $user,
            $request->hasSession() ? $request->session()->getId() : null,
            $token instanceof PersonalAccessToken ? (int) $token->id : null,
        );

        AuditLog::record('account.password_changed', $user, [], $user->business_id, $user);

        app(SecurityMailer::class)->passwordChanged($user);

        return response()->json(['message' => 'Parola güncellendi. Diğer oturumlarınız kapatıldı.']);
    }

    public function regenerateRecoveryCodes(Request $request, TwoFactorService $mfa): JsonResponse
    {
        $user = $request->user();

        if (! $user->hasTwoFactorEnabled()) {
            return response()->json([
                'message' => 'Bu hesapta iki aşamalı doğrulama etkin değil.',
                'code' => 'two_factor_disabled',
            ], 409);
        }

        $data = $request->validate([
            'password' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:16'],
        ], [
            'password.required' => 'Parolanızı girin.',
            'code.required' => 'Doğrulama kodunu girin.',
        ]);

        if (! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => ['Parola hatalı.']]);
        }

        if (! $mfa->verifyCode($user, $data['code'])) {
            throw ValidationException::withMessages(['code' => ['Doğrulama kodu hatalı.']]);
        }

        $codes = $mfa->regenerateRecoveryCodes($user);

        AuditLog::record('auth.recovery_codes_regenerated', $user, [], $user->business_id, $user);

        return response()
            ->json(['recovery_codes' => $codes])
            ->header('Cache-Control', 'no-store, private');
    }
}
