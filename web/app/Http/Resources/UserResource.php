<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified' => $this->email_verified_at !== null,
            'two_factor_enabled' => $this->hasTwoFactorEnabled(),
            'role' => $this->role->value,
            'business' => $this->whenLoaded('business', fn () => $this->business
                ? ['id' => $this->business->id, 'name' => $this->business->name]
                : null),
            'permissions' => $this->when($this->isStaff(), fn () => $this->permissions()
                ->get()
                ->map(fn ($p) => $p->permission->value)
                ->values()),
            'parking_lot_ids' => $this->when($this->isStaff(), fn () => $this->assignedParkingLots()
                ->pluck('parking_lots.id')
                ->values()),
        ];
    }
}
