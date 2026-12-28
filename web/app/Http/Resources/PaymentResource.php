<?php

namespace App\Http\Resources;

use App\Models\Payment;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Payment */
class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'parking_session_id' => $this->parking_session_id,
            'amount_kurus' => $this->amount_kurus,
            'formatted' => Money::format((int) $this->amount_kurus),
            'currency' => Money::CURRENCY,
            'method' => $this->method->value,
            'status' => $this->status->value,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancel_reason' => $this->cancel_reason,
            'created_by' => $this->whenLoaded('createdBy', fn () => $this->createdBy
                ? ['id' => $this->createdBy->id, 'name' => $this->createdBy->name]
                : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
