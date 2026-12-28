<?php

namespace App\Http\Resources;

use App\Models\SubscriptionRefund;
use App\Services\PlateNormalizer;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SubscriptionRefund */
class SubscriptionRefundResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'subscription_id' => $this->subscription_id,
            'status' => $this->status,
            'eligible' => (int) $this->refund_kurus > 0,
            'mode' => $this->mode,
            'percent' => (int) $this->percent,
            'price_kurus' => (int) $this->price_kurus,
            'price_formatted' => Money::format((int) $this->price_kurus),
            'refund_kurus' => (int) $this->refund_kurus,
            'refund_formatted' => Money::format((int) $this->refund_kurus),
            'retained_kurus' => (int) $this->retained_kurus,
            'retained_formatted' => Money::format((int) $this->retained_kurus),
            'sale_method' => $this->sale_method,
            'completed_method' => $this->completed_method,
            'completed_at' => $this->completed_at?->toIso8601String(),
            'completed_by' => $this->whenLoaded('completedBy', fn () => $this->completedBy
                ? ['id' => $this->completedBy->id, 'name' => $this->completedBy->name]
                : null),
            'note' => $this->note,
            'subscription' => $this->whenLoaded('subscription', fn () => [
                'id' => $this->subscription->id,
                'plate' => $this->subscription->plate,
                'plate_formatted' => PlateNormalizer::format($this->subscription->plate),
                'period' => $this->subscription->period->value,
                'customer' => $this->subscription->relationLoaded('user') && $this->subscription->user
                    ? ['id' => $this->subscription->user->id, 'name' => $this->subscription->user->name]
                    : null,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
