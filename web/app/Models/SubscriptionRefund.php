<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Abonelik iptalindeki iade karari. Tutarlar degismez; yalnizca bekleyen kayit "tamamlandi" olur. Silinemez. */
class SubscriptionRefund extends Model
{
    use BelongsToBusiness;

    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_NOT_ELIGIBLE = 'not_eligible';

    protected $table = 'subscription_refunds';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'percent' => 'integer',
            'price_kurus' => 'integer',
            'refund_kurus' => 'integer',
            'retained_kurus' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (SubscriptionRefund $refund) {
            $allowed = ['status', 'completed_method', 'completed_at', 'completed_by_id', 'note', 'updated_at'];

            if (
                $refund->getRawOriginal('status') !== self::STATUS_PENDING
                || $refund->status !== self::STATUS_COMPLETED
                || array_diff(array_keys($refund->getDirty()), $allowed) !== []
            ) {
                throw new LogicException('Iade kaydi degistirilemez; yalnizca bekleyen iade tamamlandi olarak isaretlenebilir.');
            }
        });

        static::deleting(fn () => throw new LogicException('Iade kayitlari silinemez.'));
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by_id');
    }
}
