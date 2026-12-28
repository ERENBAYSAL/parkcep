<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\StaffPermission;
use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentResource;
use App\Models\ParkingLot;
use App\Models\ParkingSession;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Odeme kayitlari: yonetici ve "record_payment" izni olan, otoparka atanmis personel. */
class PaymentController extends Controller
{
    public function __construct(private PaymentService $payments) {}

    /** Iptal edilenler dahil tum gecmis. */
    public function index(Request $request, ParkingLot $parkingLot, int $session): AnonymousResourceCollection
    {
        $this->authorizeRead($request, $parkingLot);

        $model = $this->findSession($parkingLot, $session);

        return PaymentResource::collection(
            Payment::where('parking_session_id', $model->id)->with('createdBy:id,name')->orderBy('id')->get()
        );
    }

    public function store(Request $request, ParkingLot $parkingLot, int $session): JsonResponse
    {
        $this->authorizePay($request, $parkingLot);

        $model = $this->findSession($parkingLot, $session);

        $data = $request->validate([
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'status' => ['sometimes', Rule::in(['paid', 'pending'])],
        ]);

        $payment = $this->payments->create(
            $request->user(),
            $model,
            PaymentMethod::from($data['method']),
            PaymentStatus::from($data['status'] ?? 'paid'),
        );

        return (new PaymentResource($payment->load('createdBy:id,name')))->response()->setStatusCode(201);
    }

    public function update(Request $request, ParkingLot $parkingLot, int $payment): PaymentResource
    {
        $this->authorizePay($request, $parkingLot);

        $model = $this->findPayment($parkingLot, $payment);

        $data = $request->validate([
            'method' => ['required', Rule::enum(PaymentMethod::class)],
        ]);

        return new PaymentResource(
            $this->payments->updatePending($request->user(), $model, PaymentMethod::from($data['method']))
                ->load('createdBy:id,name')
        );
    }

    public function markPaid(Request $request, ParkingLot $parkingLot, int $payment): PaymentResource
    {
        $this->authorizePay($request, $parkingLot);

        $model = $this->findPayment($parkingLot, $payment);

        return new PaymentResource(
            $this->payments->markPaid($request->user(), $model)->load('createdBy:id,name')
        );
    }

    public function cancel(Request $request, ParkingLot $parkingLot, int $payment): PaymentResource
    {
        $this->authorizePay($request, $parkingLot);

        $model = $this->findPayment($parkingLot, $payment);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        return new PaymentResource(
            $this->payments->cancel($request->user(), $model, $data['reason'])->load('createdBy:id,name')
        );
    }

    private function findSession(ParkingLot $parkingLot, int $id): ParkingSession
    {
        return ParkingSession::where('parking_lot_id', $parkingLot->id)->findOrFail($id);
    }

    private function findPayment(ParkingLot $parkingLot, int $id): Payment
    {
        return Payment::where('parking_lot_id', $parkingLot->id)->findOrFail($id);
    }

    private function authorizeRead(Request $request, ParkingLot $parkingLot): void
    {
        $user = $request->user();

        abort_unless(
            $user->canAccessParkingLot($parkingLot)
                && ($user->hasStaffPermission(StaffPermission::RecordPayment)
                    || $user->hasStaffPermission(StaffPermission::VehicleEntryExit)),
            403,
            'Bu otoparkin odeme kayitlarini gorme yetkiniz yok.'
        );
    }

    private function authorizePay(Request $request, ParkingLot $parkingLot): void
    {
        $user = $request->user();

        abort_unless(
            $user->canAccessParkingLot($parkingLot) && $user->hasStaffPermission(StaffPermission::RecordPayment),
            403,
            'Odeme kaydi olusturma yetkiniz yok.'
        );
    }
}
