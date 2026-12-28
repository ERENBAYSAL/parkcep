<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\ActivationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class ActivationController extends Controller
{
    public function __invoke(Request $request, ActivationService $activation): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:128'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $user = $activation->activate($data['email'], $data['token'], $data['password']);

        if ($user === null) {
            return response()->json(['message' => 'Aktivasyon kodu gecersiz veya suresi dolmus.'], 422);
        }

        AuditLog::record('account.activated', $user, [], $user->business_id, $user);

        return response()->json(['message' => 'Hesap aktive edildi. Simdi giris yapabilirsiniz.']);
    }
}
