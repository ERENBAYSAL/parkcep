<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SubscriptionModel;
use App\Http\Controllers\Controller;
use App\Http\Resources\ParkingLotResource;
use App\Models\AuditLog;
use App\Models\ParkingLot;
use App\Models\Subscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Otoparkin abonelik modeli: genel kullanim, sabit yer ya da null (abonelik satilmaz).
 * Bitmemis aktif abonelik varken model degistirilemez.
 */
class SubscriptionSettingsController extends Controller
{
    public function __invoke(Request $request, ParkingLot $parkingLot): JsonResponse|ParkingLotResource
    {
        $user = $request->user();

        abort_unless($user->isBusinessAdmin() && $user->canAccessParkingLot($parkingLot), 403, 'Bu islem icin yetkiniz yok.');

        $data = $request->validate([
            'subscription_model' => ['present', 'nullable', Rule::enum(SubscriptionModel::class)],
        ]);

        $new = $data['subscription_model'] !== null ? SubscriptionModel::from($data['subscription_model']) : null;
        $old = $parkingLot->subscription_model;

        if ($new !== $old) {
            $hasLive = Subscription::withoutGlobalScopes()
                ->where('parking_lot_id', $parkingLot->id)
                ->whereNull('cancelled_at')
                ->where('ends_at', '>', now())
                ->exists();

            if ($hasLive) {
                return response()->json([
                    'message' => 'Bitmemis abonelikler varken abonelik modeli degistirilemez. Once abonelikleri iptal edin veya bitmelerini bekleyin.',
                    'code' => 'subscriptions_exist',
                ], 409);
            }

            $parkingLot->forceFill(['subscription_model' => $new])->save();

            AuditLog::record('parking_lot.subscription_model_changed', $parkingLot, [
                'from' => $old?->value,
                'to' => $new?->value,
            ]);
        }

        return new ParkingLotResource($parkingLot);
    }
}
