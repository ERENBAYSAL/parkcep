<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\SubscriptionPeriod;
use App\Models\Concerns\BelongsToBusiness;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Abonelik. Kayit silinmez; iptal edilirse cancelled_at dolar.
 * Fiyat ve odeme bilgisi satis anindaki haliyle saklanir.
 */
class Subscription extends Model
{
    use BelongsToBusiness;

    /** "Yakinda sona erecek" esigi (gun). */
    public const EXPIRING_SOON_DAYS = 3;

    /** Hicbir alan mass-assignment ile atanmaz; kayit yalnizca SubscriptionService uzerinden olusur. */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'period' => SubscriptionPeriod::class,
            'payment_method' => PaymentMethod::class,
            'price_kurus' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Abonelik kayitlari silinemez; iptal edin.'));
    }

    public function parkingLot(): BelongsTo
    {
        return $this->belongsTo(ParkingLot::class);
    }

    public function parkingSpot(): BelongsTo
    {
        return $this->belongsTo(ParkingSpot::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Silinmis arac olsa bile abonelikte plaka gorunur kalir. */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    public function tariff(): BelongsTo
    {
        return $this->belongsTo(Tariff::class);
    }

    /** cancelled | upcoming | expired | active */
    public function currentStatus(): string
    {
        if ($this->cancelled_at !== null) {
            return 'cancelled';
        }

        if ($this->starts_at->gt(now())) {
            return 'upcoming';
        }

        if ($this->ends_at->lte(now())) {
            return 'expired';
        }

        return 'active';
    }

    public function isActiveNow(): bool
    {
        return $this->currentStatus() === 'active';
    }

    public function isExpiringSoon(): bool
    {
        return $this->isActiveNow() && $this->ends_at->lte(now()->addDays(self::EXPIRING_SOON_DAYS));
    }

    public function scopeWithStatus(Builder $query, string $status): Builder
    {
        $now = now();

        return match ($status) {
            'cancelled' => $query->whereNotNull('cancelled_at'),
            'upcoming' => $query->whereNull('cancelled_at')->where('starts_at', '>', $now),
            'expired' => $query->whereNull('cancelled_at')->where('ends_at', '<=', $now),
            'expiring_soon' => $query->whereNull('cancelled_at')
                ->where('starts_at', '<=', $now)
                ->where('ends_at', '>', $now)
                ->where('ends_at', '<=', $now->copy()->addDays(self::EXPIRING_SOON_DAYS)),
            default => $query->whereNull('cancelled_at')
                ->where('starts_at', '<=', $now)
                ->where('ends_at', '>', $now),
        };
    }

    /**
     * Verilen aralikla cakisan, iptal edilmemis SABIT YER abonelikleri.
     * ReservationService bu yardimciyi kullanir (SubscriptionService'e bagimli olmamak icin statiktir).
     */
    public static function blockingFixedSpots(int $lotId, CarbonInterface $start, CarbonInterface $end): Builder
    {
        return static::withoutGlobalScopes()
            ->where('parking_lot_id', $lotId)
            ->whereNotNull('parking_spot_id')
            ->whereNull('cancelled_at')
            ->where('starts_at', '<', $end)
            ->where('ends_at', '>', $start);
    }
}
