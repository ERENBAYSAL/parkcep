<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AccountMailer;
use App\Services\TokenIssuer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class RegisterController extends Controller
{
    public function __invoke(Request $request, AccountMailer $mailer, TokenIssuer $tokens): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = new User([
            'name' => $data['name'],
            'email' => Str::lower($data['email']),
            'password' => $data['password'],
        ]);

        // Rol istekten ASLA alinmaz: kendi kendine kayit yalnizca musteri olusturur.
        $user->forceFill([
            'role' => UserRole::Customer,
            'is_active' => true,
        ])->save();

        AuditLog::record('customer.registered', $user, [], null, $user);

        $mailer->sendVerification($user);

        // Web sayfasindan kayit: oturum cerezle acilir; mobil icin uretilen belirtec burada gereksizdir.
        if (($data['device_name'] ?? null) === 'web') {
            return response()->json(['message' => 'Hesap olusturuldu. E-posta dogrulama baglantisi gonderildi.'], 201);
        }

        return response()->json($tokens->full($user, $data['device_name'] ?? 'mobile'), 201);
    }
}
