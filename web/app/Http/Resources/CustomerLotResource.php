<?php

namespace App\Http\Resources;

use App\Models\Campaign;
use App\Models\ParkingLot;
use App\Services\CampaignService;
use App\Services\TariffService;
use App\Services\WorkingHoursService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Musteriye gosterilen otopark ozeti: yalnizca rezervasyon icin gereken bilgiler. */
/** @mixin ParkingLot */
class CustomerLotResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tariff = app(TariffService::class)->effectiveAt($this->id, now());

        return [
            'id' => $this->id,
            'name' => $this->name,
            'address' => $this->address,
            'business' => $this->whenLoaded('business', fn () => [
                'id' => $this->business->id,
                'name' => $this->business->name,
            ]),
            'subscription_model' => $this->subscription_model?->value,
            'reservation_settings' => $this->reservationSettings(),
            'working_hours' => app(WorkingHoursService::class)->present($this->resource),
            // Su an rezervasyonla yararlanilabilecek kampanyalar.
            'campaigns' => array_map(fn (array $offer) => [
                'name' => $offer['name'],
                'label' => Campaign::discountLabel($offer['type'], $offer['value']),
                'min_minutes' => $offer['min_minutes'],
            ], app(CampaignService::class)->offersAt($this->id, now(), 'reservation')),
            'tariff' => $tariff !== null ? (new TariffResource($tariff))->resolve($request) : null,
        ];
    }
}
