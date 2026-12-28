<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ParkingLotResource;
use App\Http\Resources\SubscriptionRefundResource;
use App\Models\AuditLog;
use App\Models\ParkingLot;
use App\Models\Subscription;
use App\Models\SubscriptionRefund;
use App\Services\SubscriptionRefundService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Abonelik iade kurali, iade kayitlari ve iadenin tamamlandi olarak isaretlenmesi (yalnizca isletme yoneticisi). */
class SubscriptionRefundController extends Controller
{
    public function __construct(private SubscriptionRefundService $refunds) {}

    public function settings(Request $request, ParkingLot $parkingLot): JsonResponse
    {
        $this->authorizeAdmin($request, $parkingLot);

        $data = $request->validate([
            'mode' => ['required', Rule::in(SubscriptionRefundService::MODES)],
            'percent' => ['required', 'integer', 'min:0', 'max:100'],
        ]);

        $before = $this->refunds->settingsFor($parkingLot);

        $parkingLot->forceFill([
            'subscription_refund_mode' => $data['mode'],
            'subscription_refund_percent' => (int) $data['percent'],
        ])->save();

        AuditLog::record('parking_lot.refund_settings_updated', $parkingLot, [
            'before' => $before,
            'after' => ['mode' => $data['mode'], 'percent' => (int) $data['percent']],
        ], $parkingLot->business_id, $request->user());

        return (new ParkingLotResource($parkingLot->fresh()))->response();
    }

    public function index(Request $request, ParkingLot $parkingLot): AnonymousResourceCollection
    {
        $this->authorizeAdmin($request, $parkingLot);

        $data = $request->validate([
            'status' => ['sometimes', 'nullable', Rule::in([
                SubscriptionRefund::STATUS_PENDING,
                SubscriptionRefund::STATUS_COMPLETED,
                SubscriptionRefund::STATUS_NOT_ELIGIBLE,
            ])],
        ]);

        $refunds = SubscriptionRefund::where('parking_lot_id', $parkingLot->id)
            ->with(['subscription.user:id,name', 'completedBy:id,name'])
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('id')
            ->paginate(50);

        return SubscriptionRefundResource::collection($refunds);
    }

    /** Iptal etmeden once: kuralin bu an icin vereceigi iade ve kesinti. */
    public function preview(Request $request, ParkingLot $parkingLot, int $subscription): JsonResponse
    {
        $this->authorizeAdmin($request, $parkingLot);

        $model = Subscription::where('parking_lot_id', $parkingLot->id)->findOrFail($subscription);

        if ($model->cancelled_at !== null) {
            throw new HttpResponseException(response()->json([
                'message' => 'Abonelik zaten iptal edilmis.',
                'code' => 'already_cancelled',
            ], 409));
        }

        if ($model->ends_at->lte(now())) {
            throw new HttpResponseException(response()->json([
                'message' => 'Sona ermis abonelik iptal edilemez.',
                'code' => 'subscription_expired',
            ], 409));
        }

        $calc = $this->refunds->compute($model, $parkingLot, now());

        return response()->json(['data' => $this->refunds->present($calc)]);
    }

    public function complete(Request $request, ParkingLot $parkingLot, int $refund): JsonResponse
    {
        $this->authorizeAdmin($request, $parkingLot);

        $data = $request->validate([
            'method' => ['required', Rule::in(['cash', 'card'])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $model = SubscriptionRefund::where('parking_lot_id', $parkingLot->id)->findOrFail($refund);

        $updated = $this->refunds->complete($request->user(), $model, $data['method'], $data['note'] ?? null);

        return (new SubscriptionRefundResource($updated->load(['subscription.user:id,name', 'completedBy:id,name'])))->response();
    }

    private function authorizeAdmin(Request $request, ParkingLot $parkingLot): void
    {
        $user = $request->user();

        abort_unless($user->isBusinessAdmin() && $user->canAccessParkingLot($parkingLot), 403, 'Bu islem icin yetkiniz yok.');
    }
}
