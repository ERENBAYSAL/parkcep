<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StaffPermission;
use App\Http\Controllers\Api\V1\Concerns\RespondsToExtension;
use App\Http\Controllers\Controller;
use App\Models\ParkingLot;
use App\Models\Reservation;
use App\Services\ReservationExtensionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Personel/yonetici uzatmasi: "vehicle_entry_exit" izni ve otoparka atama gerekir. */
class ParkingLotReservationExtensionController extends Controller
{
    use RespondsToExtension;

    public function __invoke(Request $request, ParkingLot $parkingLot, int $reservation): JsonResponse
    {
        $user = $request->user();

        abort_unless(
            $user->canAccessParkingLot($parkingLot) && $user->hasStaffPermission(StaffPermission::VehicleEntryExit),
            403,
            'Rezervasyon uzatma yetkiniz yok.'
        );

        $model = Reservation::where('parking_lot_id', $parkingLot->id)->findOrFail($reservation);

        $data = $request->validate([
            'extra_minutes' => [
                'required', 'integer',
                'min:'.ReservationExtensionService::MIN_STEP_MINUTES,
                'max:'.ReservationExtensionService::MAX_EXTRA_MINUTES,
            ],
        ]);

        return $this->extensionResponse($request, $model, (int) $data['extra_minutes']);
    }
}
