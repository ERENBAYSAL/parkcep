<?php

namespace App\Services;

use App\Models\Subscription;
use Illuminate\Support\Facades\DB;

/**
 * Doluluk sayilari. Kapasite ucu, doluluk raporu ve park yeri plani AYNI hesabi kullanir.
 *
 * Bir yer "rezerve" sayilir: durumu "available" iken (a) onumuzdeki WALK_IN_BUFFER_MINUTES icinde canli
 * bir rezervasyonu/kilidi varsa veya (b) su an gecerli bir sabit yer aboneligine atanmissa.
 * Ham durumu "reserved" olanlar da rezervedir. usable = toplam - hizmet disi.
 */
class OccupancyService
{
    private const STATUSES = ['available', 'reserved', 'occupied', 'out_of_service'];

    public function __construct(private ReservationService $reservations) {}

    /**
     * @param  int[]  $lotIds
     * @return array<int, array{total:int, available:int, reserved:int, occupied:int, out_of_service:int, usable:int}>
     */
    public function forLots(array $lotIds): array
    {
        $result = [];

        foreach ($lotIds as $id) {
            $result[(int) $id] = ['total' => 0, 'available' => 0, 'reserved' => 0, 'occupied' => 0, 'out_of_service' => 0, 'usable' => 0];
        }

        if ($result === []) {
            return $result;
        }

        foreach ($this->classify(array_keys($result)) as [$lot, , $state]) {
            $result[$lot]['total']++;
            $result[$lot][$state]++;
        }

        foreach ($result as &$counts) {
            $counts['usable'] = $counts['total'] - $counts['out_of_service'];
        }

        unset($counts);

        return $result;
    }

    public function forLot(int $lotId): array
    {
        return $this->forLots([$lotId])[$lotId];
    }

    /** @return array<int, string> park yeri id => durum */
    public function spotStates(int $lotId): array
    {
        $states = [];

        foreach ($this->classify([$lotId]) as [, $spot, $state]) {
            $states[$spot] = $state;
        }

        return $states;
    }

    /** @return array<int, array{0:int, 1:int, 2:string}> [otopark id, park yeri id, durum] */
    private function classify(array $lotIds): array
    {
        $reservedSoon = $this->reservations->blocking()
            ->whereIn('parking_lot_id', $lotIds)
            ->where('starts_at', '<', now()->addMinutes(ParkingSessionService::WALK_IN_BUFFER_MINUTES))
            ->where('ends_at', '>', now())
            ->pluck('parking_spot_id')
            ->flip();

        $subscribed = Subscription::withoutGlobalScopes()
            ->whereIn('parking_lot_id', $lotIds)
            ->whereNotNull('parking_spot_id')
            ->whereNull('cancelled_at')
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>', now())
            ->pluck('parking_spot_id')
            ->flip();

        $rows = [];

        DB::table('parking_spots')
            ->whereIn('parking_lot_id', $lotIds)
            ->get(['id', 'parking_lot_id', 'status'])
            ->each(function ($spot) use (&$rows, $reservedSoon, $subscribed) {
                $status = in_array($spot->status, self::STATUSES, true) ? $spot->status : 'available';

                if ($status === 'available' && ($reservedSoon->has($spot->id) || $subscribed->has($spot->id))) {
                    $status = 'reserved';
                }

                $rows[] = [(int) $spot->parking_lot_id, (int) $spot->id, $status];
            });

        return $rows;
    }
}
