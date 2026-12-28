<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ParkingLot;
use App\Services\OccupancyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Kapasite ozeti: yonetici ve atanmis personel. Doluluk raporuyla ayni hesap (OccupancyService). */
class CapacityController extends Controller
{
    public function __invoke(Request $request, ParkingLot $parkingLot, OccupancyService $occupancy): JsonResponse
    {
        abort_unless($request->user()->canAccessParkingLot($parkingLot), 403, 'Bu otoparka erisim yetkiniz yok.');

        $c = $occupancy->forLot($parkingLot->id);

        return response()->json([
            'parking_lot_id' => $parkingLot->id,
            'total_capacity' => $c['total'],
            'counts' => [
                'available' => $c['available'],
                'reserved' => $c['reserved'],
                'occupied' => $c['occupied'],
                'out_of_service' => $c['out_of_service'],
            ],
            'usable_capacity' => $c['usable'],
        ]);
    }
}
