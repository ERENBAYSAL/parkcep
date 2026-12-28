<?php

namespace App\Http\Resources;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Services\PlateNormalizer;
use App\Services\QrCodeService;
use App\Services\TariffService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Reservation */
class ReservationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isCustomer = (bool) $request->user()?->isCustomer();
        $showQr = $isCustomer
            && $this->status === ReservationStatus::Confirmed
            && $this->qr_token !== null;
        $showEstimate = $isCustomer
            && in_array($this->status, [ReservationStatus::Held, ReservationStatus::Confirmed], true);

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'hold_expires_at' => $this->when(
                $this->status === ReservationStatus::Held,
                fn () => $this->hold_expires_at?->toIso8601String()
            ),
            'parking_lot' => $this->whenLoaded('parkingLot', fn () => [
                'id' => $this->parkingLot->id,
                'name' => $this->parkingLot->name,
            ]),
            'parking_spot' => $this->whenLoaded('parkingSpot', fn () => [
                'id' => $this->parkingSpot->id,
                'code' => $this->parkingSpot->code,
            ]),
            'vehicle' => [
                'id' => $this->vehicle_id,
                'plate' => $this->plate,
                'plate_formatted' => PlateNormalizer::format($this->plate),
                $this->mergeWhen($this->relationLoaded('vehicle') && $this->vehicle !== null, fn () => [
                    'brand' => $this->vehicle->brand,
                    'model' => $this->vehicle->model,
                    'color' => $this->vehicle->color,
                ]),
            ],
            // Isletme tarafina yalnizca ad gosterilir; e-posta ve iletisim bilgisi paylasilmaz.
            'customer' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ]),
            // Tahmini ucret baglayici degildir; tarife yoksa null.
            'estimated_fee' => $this->when(
                $showEstimate,
                fn () => app(TariffService::class)->estimate($this->parking_lot_id, $this->starts_at, $this->ends_at)
            ),
            // QR kod yalnizca rezervasyonun sahibi olan musteriye ve yalnizca onayli rezervasyonda gosterilir.
            'qr_code' => $this->when($showQr, fn () => QrCodeService::PREFIX.$this->qr_token),
            'qr_valid_from' => $this->when($showQr, fn () => $this->qrValidFrom()->toIso8601String()),
            'qr_valid_until' => $this->when($showQr, fn () => $this->qrValidUntil()?->toIso8601String()),
            // Kapida: girisin acik oldugu aralik.
            'entry_from' => $this->when(
                ! $isCustomer && $this->status === ReservationStatus::Confirmed,
                fn () => $this->qrValidFrom()->toIso8601String()
            ),
            'entry_until' => $this->when(
                ! $isCustomer && $this->status === ReservationStatus::Confirmed && $this->relationLoaded('parkingLot'),
                fn () => $this->qrValidUntil()?->toIso8601String()
            ),
            'can_cancel' => $this->when($isCustomer, fn () => $this->isCancellableByCustomer()),
            'cancel_deadline' => $this->when($isCustomer, fn () => $this->cancellationDeadline()?->toIso8601String()),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'no_show_at' => $this->when(
                $this->status === ReservationStatus::NoShow,
                fn () => $this->no_show_at?->toIso8601String()
            ),
        ];
    }
}
