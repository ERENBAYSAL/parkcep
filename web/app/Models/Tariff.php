<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Services\Pricing\TariffTerms;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Degistirilemez tarife surumu. Tarife degisince yeni satir eklenir; eski satirlar gecmis
 * islemlerin hangi kurallarla ucretlendirildigini kanitlamak icin oldugu gibi kalir.
 */
class Tariff extends Model
{
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    protected $attributes = [
        'free_minutes' => 0,
    ];

    /** Hicbir alan mass-assignment ile atanmaz; kayit yalnizca TariffController uzerinden olusur. */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'hourly_rate_kurus' => 'integer',
            'daily_rate_kurus' => 'integer',
            'free_minutes' => 'integer',
            'daily_cap_kurus' => 'integer',
            'subscription_daily_kurus' => 'integer',
            'subscription_weekly_kurus' => 'integer',
            'subscription_monthly_kurus' => 'integer',
            'effective_from' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Tarifeler degistirilemez; yeni surum olusturun.'));
        static::deleting(fn () => throw new LogicException('Tarifeler silinemez.'));
    }

    public function parkingLot(): BelongsTo
    {
        return $this->belongsTo(ParkingLot::class);
    }

    public function terms(): TariffTerms
    {
        return $this->pricing_model === TariffTerms::DAILY
            ? TariffTerms::daily((int) $this->daily_rate_kurus, (int) $this->free_minutes)
            : TariffTerms::hourly((int) $this->hourly_rate_kurus, (int) $this->free_minutes, $this->daily_cap_kurus);
    }
}
