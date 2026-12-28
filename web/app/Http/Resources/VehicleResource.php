<?php

namespace App\Http\Resources;

use App\Models\Vehicle;
use App\Services\PlateNormalizer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Vehicle */
class VehicleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'plate' => $this->plate,
            'plate_formatted' => PlateNormalizer::format($this->plate),
            'brand' => $this->brand,
            'model' => $this->model,
            'color' => $this->color,
        ];
    }
}
