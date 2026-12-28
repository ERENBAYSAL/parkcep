<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use App\Services\ActivationService;
use App\Services\SecurityMailer;
use App\Services\SessionRevoker;
use App\Services\TwoFactorService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Platform yoneticisi, bir isletmenin YONETICI hesaplarinin erisimini duzeltir (telefon kaybi, kayip aktivasyon kodu).
 * Yalnizca ad, e-posta ve hesap durumu gorulur; isletmenin hicbir operasyon verisi bu uclardan gecmez.
 */
class BusinessAdminController extends Controller
{
    public function index(Business $business): JsonResponse
    {
        $admins = $this->admins($business)->orderBy('name')->orderBy('id')->get();

        return response()->json(['data' => $admins->map(fn (User $user) => $this->present($user))->values()]);
    }

    /** Hesabin 2FA'si kaldirilir; acik oturumlar ve token'lar kapanir. Yonetici bir sonraki giriste kurulumu yeniden yapar. */
    public function resetTwoFactor(
        Request $request,
        Business $business,
        int $admin,
        TwoFactorService $mfa,
        SessionRevoker $revoker,
    ): JsonResponse {
        $target = $this->admins($business)->findOrFail($admin);

        DB::transaction(function () use ($request, $business, $target, $mfa, $revoker) {
            $mfa->reset($target);
            $revoker->revokeAll($target);

            AuditLog::record('user.two_factor_reset', $target, ['by_role' => 'platform_admin'], $business->id, $request->user());
        });

        app(SecurityMailer::class)->twoFactorReset($target);

        return response()->json([
            'message' => 'İki aşamalı doğrulama sıfırlandı. Yönetici bir sonraki girişte yeniden kurulum yapacak.',
            'admin' => $this->present($target->fresh()),
        ]);
    }

    /** Yalnizca henuz aktive olmamis yonetici icin; onceki kullanilmamis kod gecersiz olur. */
    public function reissueActivation(
        Request $request,
        Business $business,
        int $admin,
        ActivationService $activation,
    ): JsonResponse {
        $target = $this->admins($business)->findOrFail($admin);

        if ($target->activated_at !== null) {
            return response()->json([
                'message' => 'Hesap zaten aktive edilmiş.',
                'code' => 'already_activated',
            ], 422);
        }

        $code = $activation->issue($target);

        AuditLog::record('user.activation_reissued', $target, ['by_role' => 'platform_admin'], $business->id, $request->user());

        return response()->json([
            'activation_code' => $code,
            'activation_expires_in_hours' => ActivationService::TTL_HOURS,
            'admin' => $this->present($target),
        ]);
    }

    private function admins(Business $business): Builder
    {
        return User::query()
            ->where('business_id', $business->id)
            ->where('role', UserRole::BusinessAdmin->value);
    }

    private function present(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => (bool) $user->is_active,
            'activated' => $user->activated_at !== null,
            'two_factor_enabled' => $user->hasTwoFactorEnabled(),
        ];
    }
}
