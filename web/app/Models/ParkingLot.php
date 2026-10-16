<?php

namespace App\Models;

use App\Enums\ParkingLotStatus;
use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ParkingLot extends Model
{
    use BelongsToBusiness;

    protected $fillable = ['name', 'address', 'status'];

    protected function casts(): array
    {
        return [
            'status' => ParkingLotStatus::class,
        ];
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }
}
