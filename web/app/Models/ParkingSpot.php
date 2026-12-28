<?php

namespace App\Models;

use App\Enums\ParkingSpotStatus;
use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ParkingSpot extends Model
{
    use BelongsToBusiness;

    /**
     * Veritabani varsayilaniyla ayni: yeni nesne geri okunmadan da dogru davransin.
     * status bilerek mass-assignment disinda; yalnizca kodda acikca atanir.
     */
    protected $attributes = [
        'status' => 'available',
    ];

    protected $fillable = ['code', 'grid_row', 'grid_col'];

    protected function casts(): array
    {
        return [
            'status' => ParkingSpotStatus::class,
            'grid_row' => 'integer',
            'grid_col' => 'integer',
        ];
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ParkingSession::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function parkingLot(): BelongsTo
    {
        return $this->belongsTo(ParkingLot::class);
    }
}
