<?php

namespace App\Models;

use App\Enums\ParkingLotStatus;
use App\Enums\ReservationMode;
use App\Enums\SubscriptionModel;
use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ParkingLot extends Model
{
    use BelongsToBusiness;

    /** Veritabani varsayilanlariyla ayni: yeni nesne geri okunmadan da dogru davransin. */
    protected $attributes = [
        'status' => 'active',
        'reservation_mode' => 'flexible',
        'min_duration_minutes' => 30,
        'max_duration_minutes' => 1440,
        'grace_minutes' => 15,
        'cancellation_cutoff_minutes' => 60,
        'max_advance_days' => 30,
        'allow_walk_ins' => true,
    ];

    /** Kurallar, walk-in ve abonelik ayarlari mass-assignment disinda; yalnizca ayar uclarindan atanir. */
    protected $fillable = ['name', 'address', 'status'];

    protected function casts(): array
    {
        return [
            'status' => ParkingLotStatus::class,
            'reservation_mode' => ReservationMode::class,
            'fixed_durations' => 'array',
            'min_duration_minutes' => 'integer',
            'max_duration_minutes' => 'integer',
            'grace_minutes' => 'integer',
            'cancellation_cutoff_minutes' => 'integer',
            'max_advance_days' => 'integer',
            'allow_walk_ins' => 'boolean',
            'subscription_model' => SubscriptionModel::class,
        ];
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    public function spots(): HasMany
    {
        return $this->hasMany(ParkingSpot::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function reservationSettings(): array
    {
        return [
            'mode' => $this->reservation_mode->value,
            'min_duration_minutes' => $this->min_duration_minutes,
            'max_duration_minutes' => $this->max_duration_minutes,
            'fixed_durations' => $this->fixed_durations ?? [],
            'grace_minutes' => $this->grace_minutes,
            'cancellation_cutoff_minutes' => $this->cancellation_cutoff_minutes,
            'max_advance_days' => $this->max_advance_days,
        ];
    }
}
