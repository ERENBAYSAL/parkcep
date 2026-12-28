<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AccountMailer;
use App\Services\OneTimeTokenService;
use App\Services\SecurityMailer;
use App\Services\SessionRevoker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

class PasswordResetController extends Controller
{
    private const GENERIC_MESSAGE = 'E-posta adresi kayitliysa parola sifirlama baglantisi gonderildi.';

    public function forgot(Request $request, AccountMailer $mailer): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $user = User::where('email', $data['email'])->first();

        // Hesabin var olup olmadigi yanittan anlasilmaz.
        if ($user !== null && $user->is_active) {
            $mailer->sendPasswordReset($user);
        }

        return response()->json(['message' => self::GENERIC_MESSAGE]);
    }

    public function reset(Request $request, OneTimeTokenService $tokens, SessionRevoker $revoker): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:128'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $user = DB::transaction(function () use ($data, $tokens, $revoker) {
            $user = $tokens->consume($data['email'], OneTimeTokenService::PASSWORD_RESET, $data['token']);

            if ($user === null) {
                return null;
            }

            $user->password = $data['password'];
            $user->save();

            // Parola degisince hesabin tum acik oturumlari (mobil ve web) kapanir.
            $revoker->revokeAll($user);

            return $user;
        });

        if ($user === null) {
            return response()->json(['message' => 'Sifirlama baglantisi gecersiz veya suresi dolmus.'], 422);
        }

        AuditLog::record('account.password_reset', $user, [], $user->business_id, $user);

        app(SecurityMailer::class)->passwordChanged($user, true);

        return response()->json(['message' => 'Parola guncellendi. Yeni parolanizla giris yapabilirsiniz.']);
    }
}
