<?php

namespace App\Http\Resources;

use App\Models\ParkingSpot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ParkingSpot */
class ParkingSpotResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'parking_lot_id' => $this->parking_lot_id,
            'code' => $this->code,
            'status' => $this->status->value,
            'grid_row' => $this->grid_row,
            'grid_col' => $this->grid_col,
        ];
    }
}
