<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ParkingLotResource;
use App\Models\AuditLog;
use App\Models\ParkingLot;
use Illuminate\Http\Request;

/** Rezervasyonsuz arac kabulunu acip kapatir. Iceride olan araclarin cikisini etkilemez. */
class WalkInSettingsController extends Controller
{
    public function __invoke(Request $request, ParkingLot $parkingLot): ParkingLotResource
    {
        $user = $request->user();

        abort_unless($user->isBusinessAdmin() && $user->canAccessParkingLot($parkingLot), 403, 'Bu islem icin yetkiniz yok.');

        $data = $request->validate([
            'allow_walk_ins' => ['required', 'boolean'],
        ]);

        $before = (bool) $parkingLot->allow_walk_ins;
        $parkingLot->forceFill(['allow_walk_ins' => (bool) $data['allow_walk_ins']])->save();

        if ($before !== (bool) $parkingLot->allow_walk_ins) {
            AuditLog::record('parking_lot.walk_in_setting_changed', $parkingLot, [
                'from' => $before,
                'to' => (bool) $parkingLot->allow_walk_ins,
            ]);
        }

        return new ParkingLotResource($parkingLot);
    }
}
