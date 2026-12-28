<?php

namespace App\Http\Resources;

use App\Models\LotClosure;
use App\Models\ParkingLot;
use App\Services\HandoverService;
use App\Services\WorkingHoursService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ParkingLot */
class ParkingLotResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'address' => $this->address,
            'status' => $this->status->value,
            'allow_walk_ins' => (bool) $this->allow_walk_ins,
            'subscription_model' => $this->subscription_model?->value,
            'reservation_settings' => $this->reservationSettings(),
            'working_hours' => app(WorkingHoursService::class)->present($this->resource),
            'refund_settings' => [
                'mode' => $this->subscription_refund_mode ?? 'fixed_percent',
                'percent' => (int) ($this->subscription_refund_percent ?? 100),
            ],
            'handover_mode' => app(HandoverService::class)->modeOf($this->resource),
            // Su an suren gecici kapanis (varsa): giris bu sirada reddedilir; arayuz "Gecici kapali" gosterir.
            'closure_now' => (function () {
                $closure = LotClosure::withoutGlobalScopes()
                    ->where('parking_lot_id', $this->id)
                    ->whereNull('cancelled_at')
                    ->where('starts_at', '<=', now())
                    ->where('ends_at', '>', now())
                    ->orderBy('ends_at')
                    ->first();

                return $closure === null ? null : [
                    'id' => $closure->id,
                    'ends_at' => $closure->ends_at->toIso8601String(),
                    'reason' => $closure->reason ?? null,
                ];
            })(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
