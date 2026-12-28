<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PaymentMethod;
use App\Enums\StaffPermission;
use App\Enums\SubscriptionPeriod;
use App\Http\Controllers\Controller;
use App\Http\Resources\SubscriptionRefundResource;
use App\Http\Resources\SubscriptionResource;
use App\Models\ParkingLot;
use App\Models\Subscription;
use App\Models\SubscriptionRefund;
use App\Services\PlateNormalizer;
use App\Services\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Abonelik yonetimi: liste, satis ve iptal yalnizca isletme yoneticisi.
 * Plaka ile aktif abonelik sorgusu: giris-cikis yetkisi olan, otoparka atanmis personel de yapabilir.
 */
class SubscriptionController extends Controller
{
    private const STATUSES = ['active', 'upcoming', 'expired', 'cancelled', 'expiring_soon'];

    public function __construct(private SubscriptionService $subscriptions) {}

    public function index(Request $request, ParkingLot $parkingLot): AnonymousResourceCollection
    {
        $this->authorizeAdmin($request, $parkingLot);

        if ($request->filled('plate')) {
            $request->merge(['plate' => PlateNormalizer::normalize($request->input('plate'))]);
        }

        $data = $request->validate([
            'status' => ['sometimes', Rule::in(self::STATUSES)],
            'plate' => ['sometimes', 'nullable', 'string', 'regex:'.PlateNormalizer::PATTERN],
        ]);

        $query = Subscription::where('parking_lot_id', $parkingLot->id)
            ->with(['user:id,name', 'parkingSpot', 'parkingLot:id,name'])
            ->orderByDesc('starts_at')
            ->orderByDesc('id');

        if (isset($data['status'])) {
            $query->withStatus($data['status']);
        }

        if (! empty($data['plate'])) {
            $query->where('plate', $data['plate']);
        }

        return SubscriptionResource::collection($query->paginate(50));
    }

    public function store(Request $request, ParkingLot $parkingLot): JsonResponse
    {
        $this->authorizeAdmin($request, $parkingLot);

        $request->merge(['plate' => PlateNormalizer::normalize($request->input('plate'))]);

        $data = $request->validate([
            'customer_email' => ['required', 'string', 'email', 'max:255'],
            'plate' => ['required', 'string', 'regex:'.PlateNormalizer::PATTERN],
            'period' => ['required', Rule::enum(SubscriptionPeriod::class)],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'spot_id' => ['sometimes', 'nullable', 'integer'],
        ], [
            'plate.regex' => 'Gecerli bir Turkiye plakasi girin (ornek: 34 ABC 123).',
        ]);

        $subscription = $this->subscriptions->create($request->user(), $parkingLot, $data);

        return (new SubscriptionResource(
            $subscription->load(['user:id,name', 'parkingSpot', 'parkingLot:id,name'])
        ))->response()->setStatusCode(201);
    }

    public function cancel(Request $request, ParkingLot $parkingLot, int $subscription): SubscriptionResource
    {
        $this->authorizeAdmin($request, $parkingLot);

        $model = Subscription::where('parking_lot_id', $parkingLot->id)->findOrFail($subscription);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $cancelled = $this->subscriptions->cancel($request->user(), $model, $data['reason']);

        $refund = SubscriptionRefund::withoutGlobalScopes()->where('subscription_id', $cancelled->id)->first();

        return (new SubscriptionResource($cancelled->load(['user:id,name', 'parkingSpot', 'parkingLot:id,name'])))
            ->additional([
                'refund' => $refund === null ? null : (new SubscriptionRefundResource($refund))->resolve($request),
            ]);
    }

    /** Giris kapisi icin: plakanin su an gecerli aboneligi (yoksa data: null). */
    public function lookup(Request $request, ParkingLot $parkingLot): JsonResponse
    {
        $user = $request->user();

        abort_unless(
            $user->canAccessParkingLot($parkingLot) && $user->hasStaffPermission(StaffPermission::VehicleEntryExit),
            403,
            'Abonelik sorgulama yetkiniz yok.'
        );

        $request->merge(['plate' => PlateNormalizer::normalize($request->input('plate'))]);

        $data = $request->validate([
            'plate' => ['required', 'string', 'regex:'.PlateNormalizer::PATTERN],
        ], [
            'plate.regex' => 'Gecerli bir Turkiye plakasi girin (ornek: 34 ABC 123).',
        ]);

        $subscription = $this->subscriptions->activeFor($parkingLot->id, $data['plate']);

        return response()->json([
            'data' => $subscription !== null
                ? (new SubscriptionResource(
                    $subscription->load(['user:id,name', 'parkingSpot', 'parkingLot:id,name'])
                ))->resolve($request)
                : null,
        ]);
    }

    private function authorizeAdmin(Request $request, ParkingLot $parkingLot): void
    {
        $user = $request->user();

        abort_unless(
            $user->isBusinessAdmin() && $user->canAccessParkingLot($parkingLot),
            403,
            'Abonelik yonetimi icin yetkiniz yok.'
        );
    }
}
