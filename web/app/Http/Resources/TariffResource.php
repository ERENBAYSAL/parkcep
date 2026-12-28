<?php

namespace App\Http\Resources;

use App\Models\Tariff;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Tariff */
class TariffResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $fmt = fn (?int $kurus) => $kurus === null ? null : Money::format($kurus);

        return [
            'id' => $this->id,
            'parking_lot_id' => $this->parking_lot_id,
            'pricing_model' => $this->pricing_model,
            'hourly_rate_kurus' => $this->hourly_rate_kurus,
            'daily_rate_kurus' => $this->daily_rate_kurus,
            'free_minutes' => $this->free_minutes,
            'daily_cap_kurus' => $this->daily_cap_kurus,
            'subscription_prices' => [
                'daily_kurus' => $this->subscription_daily_kurus,
                'weekly_kurus' => $this->subscription_weekly_kurus,
                'monthly_kurus' => $this->subscription_monthly_kurus,
            ],
            'display' => [
                'hourly_rate' => $fmt($this->hourly_rate_kurus),
                'daily_rate' => $fmt($this->daily_rate_kurus),
                'daily_cap' => $fmt($this->daily_cap_kurus),
                'subscription_daily' => $fmt($this->subscription_daily_kurus),
                'subscription_weekly' => $fmt($this->subscription_weekly_kurus),
                'subscription_monthly' => $fmt($this->subscription_monthly_kurus),
            ],
            'currency' => Money::CURRENCY,
            'effective_from' => $this->effective_from->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
