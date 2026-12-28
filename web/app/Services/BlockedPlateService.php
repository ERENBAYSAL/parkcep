<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BlockedPlate;
use App\Models\ParkingLot;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * İstenmeyen plakalar.
 *
 *  - Liste işletmeye aittir ve bütün otoparklarında geçerlidir; başka işletmeyi etkilemez.
 *  - Listedeki plaka içeri alınmaz, yeni rezervasyon yapamaz, ona abonelik satılmaz.
 *  - İçerideki aracın çıkışı hiçbir zaman engellenmez.
 *  - Gerekçe yalnızca işletme çalışanlarına gösterilir; müşteriye genel bir mesaj döner.
 */
class BlockedPlateService
{
    /** Kapıda art arda yapılan sorgular bu süre içinde tek geliş sayılır. */
    public const SEEN_WINDOW_MINUTES = 10;

    public function find(int $businessId, string $plate): ?BlockedPlate
    {
        return BlockedPlate::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->where('plate', $plate)
            ->first();
    }

    public function assertEntryAllowed(ParkingLot $lot, string $plate): void
    {
        $blocked = $this->find($lot->business_id, $plate);

        if ($blocked !== null) {
            $this->seen($blocked, $lot);

            throw $this->fail('Bu plaka istenmeyen plakalar listesinde; araç içeri alınamaz.');
        }
    }

    public function assertSubscribable(ParkingLot $lot, string $plate): void
    {
        if ($this->find($lot->business_id, $plate) !== null) {
            throw $this->fail('Bu plaka istenmeyen plakalar listesinde; abonelik satılamaz.');
        }
    }

    public function assertReservable(ParkingLot $lot, string $plate): void
    {
        if ($this->find($lot->business_id, $plate) !== null) {
            throw $this->fail('Bu araçla bu otoparkta rezervasyon yapılamıyor. Bilgi için otoparkla görüşün.');
        }
    }

    /** Araç kapıya geldi: son geliş ve denetim kaydı yazılır. */
    public function seen(BlockedPlate $blocked, ParkingLot $lot): void
    {
        if ($blocked->last_seen_lot_id === $lot->id
            && $blocked->last_seen_at?->gt(now()->subMinutes(self::SEEN_WINDOW_MINUTES))) {
            return;
        }

        $blocked->forceFill(['last_seen_at' => now(), 'last_seen_lot_id' => $lot->id])->save();

        AuditLog::record('blocked_plate.seen', $blocked, [
            'plate' => $blocked->plate,
            'parking_lot_id' => $lot->id,
        ], $lot->business_id);
    }

    private function fail(string $message): HttpResponseException
    {
        return new HttpResponseException(response()->json(['message' => $message, 'code' => 'plate_blocked'], 409));
    }
}
