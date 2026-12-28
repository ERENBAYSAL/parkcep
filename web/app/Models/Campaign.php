<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Park ücreti indirimi. Hesap ve seçim kuralları CampaignService içindedir. */
class Campaign extends Model
{
    use BelongsToBusiness;

    public const PERCENT = 'percent';

    public const AMOUNT = 'amount';

    public const AUDIENCES = ['all', 'reservation', 'walk_in'];

    /** Hicbir alan mass-assignment ile atanmaz. */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'discount_value' => 'integer',
            'min_minutes' => 'integer',
            'weekdays' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'paused_at' => 'datetime',
        ];
    }

    public function parkingLots(): BelongsToMany
    {
        return $this->belongsToMany(ParkingLot::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ParkingSession::class);
    }

    /** planned | active | paused | ended */
    public function state(): string
    {
        return match (true) {
            $this->ends_at->lte(now()) => 'ended',
            $this->paused_at !== null => 'paused',
            $this->starts_at->gt(now()) => 'planned',
            default => 'active',
        };
    }

    /** "%20 indirim" / "50,00 TL indirim" */
    public static function discountLabel(string $type, int $value): string
    {
        return ($type === self::PERCENT ? "%{$value}" : Money::format($value)).' indirim';
    }
}
