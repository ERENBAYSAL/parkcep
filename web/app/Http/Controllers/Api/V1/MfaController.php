<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\TokenIssuer;
use App\Services\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\PersonalAccessToken;

class MfaController extends Controller
{
    private const MAX_FAILURES = 5;

    public function setup(Request $request, TwoFactorService $mfa): JsonResponse
    {
        $user = $this->challengeUser($request, 'mfa:setup');

        abort_if($user->hasTwoFactorEnabled(), 409, 'Iki asamali dogrulama zaten etkin.');

        return response()->json($mfa->beginSetup($user));
    }

    public function confirm(Request $request, TwoFactorService $mfa, TokenIssuer $tokens): JsonResponse
    {
        $user = $this->challengeUser($request, 'mfa:setup');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:16'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $recoveryCodes = $mfa->confirmSetup($user, $data['code']);

        if ($recoveryCodes === null) {
            return $this->failure($request, $user);
        }

        $request->user()->currentAccessToken()->delete();

        AuditLog::record('auth.mfa_enabled', $user, [], $user->business_id, $user);

        return response()->json(
            $tokens->full($user, $data['device_name'] ?? 'mobile', ['mfa' => true])
            + ['recovery_codes' => $recoveryCodes]
        );
    }

    public function verify(Request $request, TwoFactorService $mfa, TokenIssuer $tokens): JsonResponse
    {
        $user = $this->challengeUser($request, 'mfa:verify');

        $data = $request->validate([
            'code' => ['required_without:recovery_code', 'nullable', 'string', 'max:16'],
            'recovery_code' => ['required_without:code', 'nullable', 'string', 'max:32'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $ok = ! empty($data['code'])
            ? $mfa->verifyCode($user, $data['code'])
            : $mfa->consumeRecoveryCode($user, (string) $data['recovery_code']);

        if (! $ok) {
            return $this->failure($request, $user);
        }

        $request->user()->currentAccessToken()->delete();

        return response()->json(
            $tokens->full($user, $data['device_name'] ?? 'mobile', [
                'mfa' => true,
                'recovery_code_used' => empty($data['code']),
            ])
        );
    }

    /** Yalnizca ilgili yetkiye sahip, gercek bir "mfa-challenge" token'i kabul edilir (tam token degil). */
    private function challengeUser(Request $request, string $ability): User
    {
        $token = $request->user()->currentAccessToken();

        abort_unless(
            $token instanceof PersonalAccessToken
                && $token->name === TokenIssuer::CHALLENGE_NAME
                && $token->abilities === [$ability],
            403,
            'Gecersiz dogrulama oturumu.'
        );

        return $request->user();
    }

    private function failure(Request $request, User $user): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        $key = 'mfa_failures:'.$token->id;

        Cache::add($key, 0, now()->addMinutes(TokenIssuer::CHALLENGE_MINUTES + 5));
        $count = (int) Cache::increment($key);

        AuditLog::record('auth.mfa_failed', $user, ['attempt' => $count], $user->business_id, $user);

        if ($count >= self::MAX_FAILURES) {
            $token->delete();
            Cache::forget($key);

            return response()->json(['message' => 'Cok fazla hatali deneme. Yeniden giris yapin.'], 401);
        }

        return response()->json(['message' => 'Dogrulama kodu hatali.'], 422);
    }
}
