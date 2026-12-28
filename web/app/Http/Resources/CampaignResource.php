<?php

namespace App\Http\Resources;

use App\Models\Campaign;
use App\Services\CampaignService;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Campaign */
class CampaignResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'state' => $this->state(),
            'discount_type' => $this->discount_type,
            'discount_value' => $this->discount_value,
            'discount_label' => Campaign::discountLabel($this->discount_type, $this->discount_value),
            'audience' => $this->audience,
            'min_minutes' => $this->min_minutes,
            'weekdays' => $this->weekdays ?? [],
            'starts_on' => $this->starts_at->copy()->setTimezone(CampaignService::TIMEZONE)->toDateString(),
            // Bitiş anı, son günün ertesi 00:00'ıdır.
            'ends_on' => $this->ends_at->copy()->setTimezone(CampaignService::TIMEZONE)->subSecond()->toDateString(),
            'parking_lots' => $this->whenLoaded('parkingLots', fn () => $this->parkingLots->map->only(['id', 'name'])->values()),
            'used_count' => (int) ($this->sessions_count ?? 0),
            'discount_total_formatted' => Money::format((int) ($this->sessions_sum_discount_kurus ?? 0)),
        ];
    }
}
