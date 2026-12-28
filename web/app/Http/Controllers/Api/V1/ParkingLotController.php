<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ParkingLotStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ParkingLotResource;
use App\Models\AuditLog;
use App\Models\ParkingLot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ParkingLotController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $query = ParkingLot::query()->orderBy('name');

        // Isletme izolasyonunu TenantScope saglar; personel ek olarak yalnizca atandigi otoparklari gorur.
        if ($user->isStaff()) {
            $query->whereIn('id', $user->assignedParkingLots()->pluck('parking_lots.id')->all());
        }

        return ParkingLotResource::collection($query->paginate(50));
    }

    public function show(Request $request, ParkingLot $parkingLot): ParkingLotResource
    {
        abort_unless($request->user()->canAccessParkingLot($parkingLot), 403, 'Bu otoparka erisim yetkiniz yok.');

        return new ParkingLotResource($parkingLot);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:150',
                Rule::unique('parking_lots', 'name')->where('business_id', $user->business_id),
            ],
            'address' => ['nullable', 'string', 'max:500'],
            'status' => ['sometimes', Rule::enum(ParkingLotStatus::class)],
        ]);

        $lot = ParkingLot::create([
            'name' => $data['name'],
            'address' => $data['address'] ?? null,
            'status' => $data['status'] ?? ParkingLotStatus::Active->value,
        ]);

        AuditLog::record('parking_lot.created', $lot);

        return (new ParkingLotResource($lot))->response()->setStatusCode(201);
    }

    public function update(Request $request, ParkingLot $parkingLot): ParkingLotResource
    {
        $user = $request->user();

        abort_unless($user->canAccessParkingLot($parkingLot), 403, 'Bu otoparka erisim yetkiniz yok.');

        $data = $request->validate([
            'name' => [
                'sometimes', 'required', 'string', 'max:150',
                Rule::unique('parking_lots', 'name')
                    ->where('business_id', $user->business_id)
                    ->ignore($parkingLot->id),
            ],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'status' => ['sometimes', Rule::enum(ParkingLotStatus::class)],
        ]);

        $parkingLot->fill($data)->save();

        $changed = array_values(array_diff(array_keys($parkingLot->getChanges()), ['updated_at']));
        AuditLog::record('parking_lot.updated', $parkingLot, ['fields' => $changed]);

        return new ParkingLotResource($parkingLot);
    }
}
