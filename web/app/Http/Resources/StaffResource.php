<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class StaffResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'is_active' => $this->is_active,
            'activated' => $this->activated_at !== null,
            'permissions' => $this->permissions->map(fn ($p) => $p->permission->value)->values(),
            'parking_lot_ids' => $this->assignedParkingLots->pluck('id')->values(),
        ];
    }
}
