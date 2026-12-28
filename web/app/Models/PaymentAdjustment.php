<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Para defteri satiri: bir duzeltmenin nakit/kart etkisi (isaretli tutar). Degistirilemez ve silinemez. */
class PaymentAdjustment extends Model
{
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    protected $table = 'payment_adjustments';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'amount_kurus' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Duzeltme satirlari degistirilemez.'));
        static::deleting(fn () => throw new LogicException('Duzeltme satirlari silinemez.'));
    }
}
