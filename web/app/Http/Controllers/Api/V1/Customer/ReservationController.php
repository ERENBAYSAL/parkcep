<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReservationResource;
use App\Models\ParkingLot;
use App\Models\Reservation;
use App\Services\ReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Musteri rezervasyonlari. Her sorgu user_id ile sinirlidir: musteri baska musterinin kaydini goremez.
 */
class ReservationController extends Controller
{
    private const LISTED = ['confirmed', 'in_progress', 'completed', 'cancelled', 'no_show'];

    public function __construct(private ReservationService $reservations) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(self::LISTED)],
        ]);

        $query = Reservation::where('user_id', $request->user()->id)
            ->whereNotIn('status', [ReservationStatus::Held->value, ReservationStatus::Expired->value])
            ->with(['parkingLot', 'parkingSpot'])
            ->orderByDesc('starts_at');

        if (isset($data['status'])) {
            $query->where('status', $data['status']);
        }

        return ReservationResource::collection($query->paginate(20));
    }

    public function show(Request $request, int $reservation): ReservationResource
    {
        return new ReservationResource($this->findOwned($request, $reservation));
    }

    public function hold(Request $request): JsonResponse
    {
        $data = $request->validate([
            'parking_lot_id' => ['required', 'integer'],
            'parking_spot_id' => ['required', 'integer'],
            'vehicle_id' => ['required', 'integer'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date'],
        ]);

        $lot = ParkingLot::find($data['parking_lot_id']);

        if ($lot === null) {
            throw ValidationException::withMessages(['parking_lot_id' => ['Otopark su an rezervasyona kapali.']]);
        }

        [$start, $end] = ReservationService::parseInterval($data);

        $reservation = $this->reservations->hold(
            $request->user(),
            $lot,
            (int) $data['parking_spot_id'],
            (int) $data['vehicle_id'],
            $start,
            $end,
        );

        return (new ReservationResource($reservation->load(['parkingLot', 'parkingSpot'])))
            ->response()
            ->setStatusCode(201);
    }

    public function confirm(Request $request, int $reservation): ReservationResource
    {
        $model = $this->findOwned($request, $reservation);

        $confirmed = $this->reservations->confirm($request->user(), $model);

        return new ReservationResource($confirmed->load(['parkingLot', 'parkingSpot']));
    }

    public function cancel(Request $request, int $reservation): ReservationResource
    {
        $model = $this->findOwned($request, $reservation);

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $cancelled = $this->reservations->cancel($request->user(), $model, $data['reason'] ?? null);

        return new ReservationResource($cancelled->load(['parkingLot', 'parkingSpot']));
    }

    private function findOwned(Request $request, int $id): Reservation
    {
        return Reservation::where('user_id', $request->user()->id)
            ->with(['parkingLot', 'parkingSpot'])
            ->findOrFail($id);
    }
}
