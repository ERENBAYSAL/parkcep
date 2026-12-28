<?php

namespace App\Http\Resources;

use App\Models\Subscription;
use App\Services\PlateNormalizer;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Subscription */
class SubscriptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isCustomer = (bool) $request->user()?->isCustomer();

        return [
            'id' => $this->id,
            'status' => $this->currentStatus(),
            'expiring_soon' => $this->isExpiringSoon(),
            'period' => $this->period->value,
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'plate' => $this->plate,
            'plate_formatted' => PlateNormalizer::format($this->plate),
            'price_kurus' => (int) $this->price_kurus,
            'formatted' => Money::format((int) $this->price_kurus),
            'currency' => Money::CURRENCY,
            'payment_method' => $this->payment_method->value,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'parking_lot' => $this->whenLoaded('parkingLot', fn () => [
                'id' => $this->parkingLot->id,
                'name' => $this->parkingLot->name,
            ]),
            'parking_spot' => $this->whenLoaded('parkingSpot', fn () => $this->parkingSpot
                ? ['id' => $this->parkingSpot->id, 'code' => $this->parkingSpot->code]
                : null),
            // Isletme tarafina yalnizca ad gosterilir; e-posta paylasilmaz.
            'customer' => $this->when(
                ! $isCustomer && $this->relationLoaded('user'),
                fn () => ['id' => $this->user->id, 'name' => $this->user->name]
            ),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancel_reason' => $this->when(! $isCustomer, fn () => $this->cancel_reason),
        ];
    }
}
