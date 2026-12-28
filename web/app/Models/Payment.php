<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Odeme kaydi. Gercek para hareketi degildir; yalnizca tahsilatin kaydidir.
 * Silinmez: yanlis kayit iptal edilir (gerekce, kullanici ve zaman saklanir).
 */
class Payment extends Model
{
    use BelongsToBusiness;

    /** Hicbir alan mass-assignment ile atanmaz; kayit yalnizca PaymentService uzerinden olusur. */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'amount_kurus' => 'integer',
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Odeme kayitlari silinemez; iptal edin.'));
    }

    public function parkingSession(): BelongsTo
    {
        return $this->belongsTo(ParkingSession::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }
}
