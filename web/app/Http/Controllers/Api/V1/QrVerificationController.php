<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ReservationStatus;
use App\Enums\StaffPermission;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReservationResource;
use App\Models\AuditLog;
use App\Models\ParkingLot;
use App\Models\Reservation;
use App\Services\PlateNormalizer;
use App\Services\QrCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Giris kapisi: QR dogrulama ve plaka ile arama.
 * Yonetici ve atanmis personel; personel icin "qr_verify" veya "vehicle_entry_exit" izni gerekir.
 */
class QrVerificationController extends Controller
{
    public function __construct(private QrCodeService $qr) {}

    /** Gecerli de gecersiz de 200 doner; sonuc "valid" ve "reason" alanlarindadir. */
    public function verify(Request $request, ParkingLot $parkingLot): JsonResponse
    {
        $this->authorizeScan($request, $parkingLot);

        $request->merge(['plate' => PlateNormalizer::normalize($request->input('plate'))]);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:100'],
            'plate' => ['nullable', 'string', 'regex:'.PlateNormalizer::PATTERN],
        ], [
            'plate.regex' => 'Gecerli bir Turkiye plakasi girin (ornek: 34 ABC 123).',
        ]);

        $plate = ($data['plate'] ?? '') !== '' ? $data['plate'] : null;

        $result = $this->qr->verify($parkingLot, $data['code'], $plate);
        $reservation = $result['reservation'];

        // QR kodun kendisi hicbir zaman loglanmaz.
        AuditLog::record(
            $result['valid'] ? 'qr.verified' : 'qr.verify_failed',
            $reservation ?? $parkingLot,
            ['reason' => $result['reason'], 'parking_lot_id' => $parkingLot->id],
            $parkingLot->business_id,
        );

        $body = [
            'valid' => $result['valid'],
            'reason' => $result['reason'],
            'message' => $result['message'],
        ];

        if (isset($result['valid_from'])) {
            $body['valid_from'] = $result['valid_from'];
        }

        if ($reservation !== null && $result['expose']) {
            $body['reservation'] = (new ReservationResource(
                $reservation->loadMissing(['parkingLot', 'parkingSpot', 'user'])
            ))->resolve($request);
        }

        return response()->json($body);
    }

    /** Plakanin tam eslesmesiyle, bu otoparkta su an gecerli veya 24 saat icinde baslayacak rezervasyonlar. */
    public function lookup(Request $request, ParkingLot $parkingLot): AnonymousResourceCollection
    {
        $this->authorizeScan($request, $parkingLot);

        $request->merge(['plate' => PlateNormalizer::normalize($request->input('plate'))]);

        $data = $request->validate([
            'plate' => ['required', 'string', 'regex:'.PlateNormalizer::PATTERN],
        ], [
            'plate.regex' => 'Gecerli bir Turkiye plakasi girin (ornek: 34 ABC 123).',
        ]);

        $reservations = Reservation::where('parking_lot_id', $parkingLot->id)
            ->where('plate', $data['plate'])
            ->whereIn('status', [ReservationStatus::Confirmed->value, ReservationStatus::InProgress->value])
            ->where('ends_at', '>', now())
            ->where('starts_at', '<=', now()->addDay())
            ->with(['parkingLot', 'parkingSpot', 'user', 'vehicle'])
            ->orderBy('starts_at')
            ->get();

        return ReservationResource::collection($reservations);
    }

    private function authorizeScan(Request $request, ParkingLot $parkingLot): void
    {
        $user = $request->user();

        abort_unless(
            $user->canAccessParkingLot($parkingLot)
                && ($user->hasStaffPermission(StaffPermission::QrVerify)
                    || $user->hasStaffPermission(StaffPermission::VehicleEntryExit)),
            403,
            'QR dogrulama yetkiniz yok.'
        );
    }
}
