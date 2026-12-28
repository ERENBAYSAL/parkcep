<?php

namespace App\Http\Resources;

use App\Enums\PaymentStatus;
use App\Enums\SessionStatus;
use App\Models\ParkingSession;
use App\Services\CampaignService;
use App\Services\PlateNormalizer;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ParkingSession */
class ParkingSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $completed = $this->status === SessionStatus::Completed;

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'plate' => $this->plate,
            'plate_formatted' => PlateNormalizer::format($this->plate),
            'parking_spot' => $this->whenLoaded('parkingSpot', fn () => [
                'id' => $this->parkingSpot->id,
                'code' => $this->parkingSpot->code,
            ]),
            'reservation_id' => $this->reservation_id,
            'subscription_id' => $this->subscription_id,
            'subscription_covered_until' => $this->when(
                $this->subscription_id !== null,
                fn () => $this->subscription_covered_until?->toIso8601String()
            ),
            'tariff_id' => $this->tariff_id,
            'vehicle' => [
                'brand' => $this->vehicle_brand,
                'model' => $this->vehicle_model,
                'color' => $this->vehicle_color,
            ],
            'has_pickup_code' => $this->pickup_code_hash !== null,
            'drop_off' => ['name' => $this->drop_off_name, 'phone' => $this->drop_off_phone],
            'handover' => $this->when($completed, fn () => [
                'type' => $this->handover_type,
                'name' => $this->pickup_name,
                'phone' => $this->pickup_phone,
                'relation' => $this->pickup_relation,
                'reason' => $this->handover_reason,
                'id_checked' => $this->handover_id_checked,
            ]),
            'entry_at' => $this->entry_at->toIso8601String(),
            'exit_at' => $this->exit_at?->toIso8601String(),
            'duration_minutes' => $this->when($completed, fn () => intdiv((int) $this->duration_seconds, 60)),
            'fee' => $this->when($completed, fn () => [
                'fee_kurus' => (int) $this->fee_kurus,
                'formatted' => Money::format((int) $this->fee_kurus),
                'currency' => Money::CURRENCY,
                'billed_until' => $this->billed_until?->toIso8601String(),
                'campaign' => CampaignService::present($this->fee_breakdown),
            ]),
            'checkout' => $this->when(! $completed && $this->checkout_at !== null, fn () => [
                'fee_kurus' => (int) $this->checkout_fee_kurus,
                'formatted' => Money::format((int) $this->checkout_fee_kurus),
                'currency' => Money::CURRENCY,
                'calculated_at' => $this->checkout_at->toIso8601String(),
                'expires_at' => $this->checkoutExpiresAt()->toIso8601String(),
                'valid' => $this->checkoutQuoteValid(),
                'campaign' => CampaignService::present($this->checkout_breakdown),
            ]),
            'payment' => $this->whenLoaded('payments', fn () => $this->activePayment($request)),
        ];
    }

    private function activePayment(Request $request): ?array
    {
        $active = $this->payments->first(
            fn ($payment) => in_array($payment->status, [PaymentStatus::Pending, PaymentStatus::Paid], true)
        );

        return $active ? (new PaymentResource($active))->resolve($request) : null;
    }
}
