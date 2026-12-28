<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SessionStatus;
use App\Enums\StaffPermission;
use App\Http\Controllers\Controller;
use App\Http\Resources\ParkingLotResource;
use App\Models\ParkingLot;
use App\Models\ParkingSession;
use App\Models\ParkingSpot;
use App\Services\OccupancyService;
use App\Services\PlateNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Park yeri plani: otopark, kapasite ve her park yeri icin turetilmis durum ("rezerve" dahil) tek yanitta.
 * Dolu yerdeki arac plakasi yalnizca giris-cikis veya odeme izni olanlara gosterilir.
 */
class ParkingLotPlanController extends Controller
{
    public function __invoke(Request $request, ParkingLot $parkingLot, OccupancyService $occupancy): JsonResponse
    {
        $user = $request->user();

        abort_unless($user->canAccessParkingLot($parkingLot), 403, 'Bu otoparka erisim yetkiniz yok.');

        $states = $occupancy->spotStates($parkingLot->id);

        $seesVehicles = $user->hasStaffPermission(StaffPermission::VehicleEntryExit)
            || $user->hasStaffPermission(StaffPermission::RecordPayment);

        $inside = $seesVehicles
            ? ParkingSession::where('parking_lot_id', $parkingLot->id)
                ->where('status', SessionStatus::Active->value)
                ->get()
                ->keyBy('parking_spot_id')
            : collect();

        $spots = $parkingLot->spots()->withExists(['reservations', 'sessions', 'subscriptions'])->orderBy('code')->get()->map(function (ParkingSpot $spot) use ($states, $inside) {
            $session = $inside->get($spot->id);

            return [
                'id' => $spot->id,
                'code' => $spot->code,
                'status' => $spot->status->value,
                'display_status' => $states[$spot->id] ?? $spot->status->value,
                // Gecmis kaydi olan yer silinemez; arayuz silme dugmesini gostermez.
                'has_history' => $spot->reservations_exists || $spot->sessions_exists || $spot->subscriptions_exists,
                'grid_row' => $spot->grid_row,
                'grid_col' => $spot->grid_col,
                'vehicle' => $session === null ? null : [
                    'plate' => $session->plate,
                    'plate_formatted' => PlateNormalizer::format($session->plate),
                    'entry_at' => $session->entry_at->toIso8601String(),
                ],
            ];
        })->values();

        return response()->json([
            'lot' => (new ParkingLotResource($parkingLot))->resolve($request),
            'capacity' => $occupancy->forLot($parkingLot->id),
            'spots' => $spots,
            'can_edit' => $user->hasStaffPermission(StaffPermission::EditSpots),
            'can_manage' => $user->isBusinessAdmin(),
        ]);
    }
}
