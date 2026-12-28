<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ParkingLotResource;
use App\Models\AuditLog;
use App\Models\ParkingLot;
use App\Services\HandoverService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Otoparkin teslim guvenligi modu (yalnizca isletme yoneticisi). */
class HandoverSettingsController extends Controller
{
    public function update(Request $request, ParkingLot $parkingLot, HandoverService $handover): JsonResponse
    {
        $user = $request->user();

        abort_unless($user->isBusinessAdmin() && $user->canAccessParkingLot($parkingLot), 403, 'Bu islem icin yetkiniz yok.');

        $data = $request->validate(['mode' => ['required', Rule::in(HandoverService::MODES)]]);

        $before = $handover->modeOf($parkingLot);

        $parkingLot->forceFill(['handover_mode' => $data['mode']])->save();

        AuditLog::record('parking_lot.handover_settings_updated', $parkingLot, [
            'before' => $before,
            'after' => $data['mode'],
        ], $parkingLot->business_id, $user);

        return (new ParkingLotResource($parkingLot->fresh()))->response();
    }
}
