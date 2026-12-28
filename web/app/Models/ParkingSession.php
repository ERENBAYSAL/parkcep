<?php

namespace App\Models;

use App\Enums\SessionStatus;
use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Fiili park islemi (arac iceride). Rezervasyondan ayri bir kavramdir: rezervasyon yapmak
 * aracin otoparka girdigi anlamina gelmez. Kayit silinmez; yalnizca tamamlanir.
 */
class ParkingSession extends Model
{
    use BelongsToBusiness;

    /** Cikistan once ucretin kilitli kaldigi sure (dakika). */
    public const CHECKOUT_WINDOW_MINUTES = 15;

    /** Hicbir alan mass-assignment ile atanmaz; kayit yalnizca ParkingSessionService uzerinden olusur. */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'status' => SessionStatus::class,
            'tariff_terms' => 'array',
            'campaign_offers' => 'array',
            'discount_kurus' => 'integer',
            'entry_at' => 'datetime',
            'exit_at' => 'datetime',
            'billed_until' => 'datetime',
            'checkout_at' => 'datetime',
            'subscription_covered_until' => 'datetime',
            'duration_seconds' => 'integer',
            'fee_kurus' => 'integer',
            'checkout_fee_kurus' => 'integer',
            'fee_breakdown' => 'array',
            'checkout_breakdown' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Park islemleri silinemez.'));
    }

    public function parkingLot(): BelongsTo
    {
        return $this->belongsTo(ParkingLot::class);
    }

    public function parkingSpot(): BelongsTo
    {
        return $this->belongsTo(ParkingSpot::class);
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function tariff(): BelongsTo
    {
        return $this->belongsTo(Tariff::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'parking_session_id')->orderBy('id');
    }

    public function checkoutExpiresAt()
    {
        return $this->checkout_at?->copy()->addMinutes(self::CHECKOUT_WINDOW_MINUTES);
    }

    /** Kilitlenmis cikis ucreti hala gecerli mi? */
    public function checkoutQuoteValid(): bool
    {
        return $this->checkout_at !== null && now()->lte($this->checkoutExpiresAt());
    }
}
