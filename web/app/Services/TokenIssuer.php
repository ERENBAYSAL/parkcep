<?php

namespace App\Services;

use App\Http\Resources\UserResource;
use App\Models\AuditLog;
use App\Models\User;

class TokenIssuer
{
    public const TOKEN_DAYS = 30;

    public const CHALLENGE_MINUTES = 10;

    public const CHALLENGE_NAME = 'mfa-challenge';

    /** Tam yetkili oturum token'i. */
    public function full(User $user, string $device, array $auditMeta = []): array
    {
        $expiresAt = now()->addDays(self::TOKEN_DAYS);
        $token = $user->createToken($device, ['*'], $expiresAt);

        AuditLog::record('auth.login', $user, ['device' => $device] + $auditMeta, $user->business_id, $user);

        app(LoginDeviceTracker::class)->record($user, 'api', $device);

        return [
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => new UserResource($user->load('business')),
        ];
    }

    /**
     * Parola dogrulandi ama ikinci adim bitmedi: yalnizca MFA uclarinda gecen kisa omurlu token.
     * Kurulu 2FA varsa 'mfa:verify', yoksa 'mfa:setup' yetkisi verilir.
     */
    public function challenge(User $user): array
    {
        $user->tokens()->where('name', self::CHALLENGE_NAME)->delete();

        $enrolled = $user->hasTwoFactorEnabled();
        $expiresAt = now()->addMinutes(self::CHALLENGE_MINUTES);
        $token = $user->createToken(
            self::CHALLENGE_NAME,
            [$enrolled ? 'mfa:verify' : 'mfa:setup'],
            $expiresAt,
        );

        return [
            ($enrolled ? 'mfa_required' : 'mfa_setup_required') => true,
            'mfa_token' => $token->plainTextToken,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }
}
