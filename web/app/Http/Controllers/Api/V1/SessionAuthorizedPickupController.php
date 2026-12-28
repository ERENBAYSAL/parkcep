<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StaffPermission;
use App\Http\Controllers\Controller;
use App\Models\AuthorizedPickup;
use App\Models\ParkingLot;
use App\Models\ParkingSession;
use App\Services\HandoverService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Cikis sirasinda personele: bu aracin sahibinin tanimladigi gecerli teslim yetkilileri. */
class SessionAuthorizedPickupController extends Controller
{
    public function __construct(private HandoverService $handover) {}

    public function index(Request $request, ParkingLot $parkingLot, int $session): JsonResponse
    {
        $user = $request->user();

        abort_unless(
            $user->canAccessParkingLot($parkingLot) && $user->hasStaffPermission(StaffPermission::VehicleEntryExit),
            403,
            'Bu islem icin yetkiniz yok.'
        );

        $model = ParkingSession::where('parking_lot_id', $parkingLot->id)->findOrFail($session);

        return response()->json([
            'data' => $this->handover->authorizedPickupsFor($model)->map(fn (AuthorizedPickup $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'phone' => $p->phone,
                'relation' => $p->relation,
                'valid_until' => $p->valid_until?->toIso8601String(),
            ])->values(),
        ]);
    }
}
