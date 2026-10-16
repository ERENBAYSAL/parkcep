<?php

namespace App\Models;

use App\Enums\BusinessStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Business extends Model
{
    protected $fillable = ['name', 'slug', 'status'];

    protected function casts(): array
    {
        return [
            'status' => BusinessStatus::class,
        ];
    }

    public function isActive(): bool
    {
        return $this->status === BusinessStatus::Active;
    }

    public function parkingLots(): HasMany
    {
        return $this->hasMany(ParkingLot::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
