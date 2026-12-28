<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AccountGate;
use App\Services\TokenIssuer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function login(Request $request, TokenIssuer $tokens): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::where('email', $data['email'])->first();

        // Kullanici yoksa da hash kontrolu yapilir: yanit suresiyle hesap varligi anlasilmasin.
        $hash = $user?->password ?? Hash::make(Str::random(32));
        $passwordOk = Hash::check($data['password'], $hash);

        if ($user === null || ! $passwordOk) {
            return response()->json(['message' => 'E-posta veya parola hatali.'], 401);
        }

        $reason = AccountGate::denialReason($user);

        if ($reason !== null) {
            return response()->json(['message' => $reason], 403);
        }

        // Yoneticiler parolayla tam token alamaz; ikinci adim zorunludur.
        if ($user->requiresTwoFactor()) {
            return response()->json($tokens->challenge($user));
        }

        return response()->json($tokens->full($user, $data['device_name'] ?? 'mobile'));
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => new UserResource($request->user()->load('business')),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        AuditLog::record('auth.logout', $request->user());

        return response()->json(['message' => 'Cikis yapildi.']);
    }
}
