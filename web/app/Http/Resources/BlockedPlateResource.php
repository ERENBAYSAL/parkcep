<?php

namespace App\Http\Resources;

use App\Models\BlockedPlate;
use App\Services\PlateNormalizer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin BlockedPlate */
class BlockedPlateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'plate' => $this->plate,
            'plate_formatted' => PlateNormalizer::format($this->plate),
            'reason' => $this->reason,
            'created_at' => $this->created_at->toIso8601String(),
            'created_by' => $this->whenLoaded('createdBy', fn () => $this->createdBy?->name),
            'last_seen_at' => $this->last_seen_at?->toIso8601String(),
            'last_seen_lot' => $this->whenLoaded('lastSeenLot', fn () => $this->lastSeenLot?->name),
        ];
    }
}
