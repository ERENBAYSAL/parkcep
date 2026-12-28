<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\AccountMailer;
use App\Services\OneTimeTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    public function verify(Request $request, OneTimeTokenService $tokens): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:128'],
        ]);

        $user = $tokens->consume($data['email'], OneTimeTokenService::EMAIL_VERIFICATION, $data['token']);

        if ($user === null) {
            return response()->json(['message' => 'Dogrulama baglantisi gecersiz veya suresi dolmus.'], 422);
        }

        if ($user->email_verified_at === null) {
            $user->email_verified_at = now();
            $user->save();
        }

        AuditLog::record('account.email_verified', $user, [], $user->business_id, $user);

        return response()->json(['message' => 'E-posta adresi dogrulandi.']);
    }

    public function resend(Request $request, AccountMailer $mailer): JsonResponse
    {
        $user = $request->user();

        if ($user->email_verified_at !== null) {
            return response()->json(['message' => 'E-posta adresi zaten dogrulanmis.'], 422);
        }

        $mailer->sendVerification($user);

        return response()->json(['message' => 'Dogrulama e-postasi gonderildi.']);
    }
}
