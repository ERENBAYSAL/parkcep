<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Http\Resources\CustomerLotResource;
use App\Models\ParkingLot;
use App\Services\ReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LotController extends Controller
{
    public function __construct(private ReservationService $reservations) {}

    /** Yalnizca aktif isletmelerin aktif otoparklari. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        $search = isset($data['search']) ? addcslashes($data['search'], '%_\\') : null;

        $lots = ParkingLot::query()
            ->where('status', 'active')
            ->whereHas('business', fn ($query) => $query->where('status', 'active'))
            ->with('business:id,name')
            ->when($search, fn ($query, $term) => $query->where(
                fn ($inner) => $inner->where('name', 'like', '%'.$term.'%')->orWhere('address', 'like', '%'.$term.'%')
            ))
            ->orderBy('name')
            ->paginate(20);

        return CustomerLotResource::collection($lots);
    }

    public function availability(Request $request, ParkingLot $parkingLot): JsonResponse
    {
        abort_unless($this->reservations->isBookable($parkingLot), 404);

        $data = $request->validate([
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date'],
        ]);

        [$start, $end] = ReservationService::parseInterval($data);
        $this->reservations->validateInterval($parkingLot, $start, $end);

        $spots = $this->reservations->availability($parkingLot, $start, $end);

        return response()->json([
            'parking_lot_id' => $parkingLot->id,
            'starts_at' => $start->toIso8601String(),
            'ends_at' => $end->toIso8601String(),
            'lot_closed' => $this->reservations->isLotClosed($parkingLot->id, $start, $end),
            'outside_hours' => $this->reservations->outsideHours($parkingLot, $start, $end),
            'total_spots' => count($spots),
            'available_spots' => count(array_filter($spots, fn (array $spot) => $spot['available'])),
            'spots' => $spots,
        ]);
    }
}
