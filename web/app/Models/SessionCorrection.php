<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Tamamlanmis bir park isleminin duzeltme kaydi. Degistirilemez ve silinemez. */
class SessionCorrection extends Model
{
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    public const TYPE_TIMES = 'times';

    public const TYPE_FEE = 'fee';

    public const TYPE_PAYMENT_METHOD = 'payment_method';

    protected $table = 'session_corrections';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'fee_before_kurus' => 'integer',
            'fee_after_kurus' => 'integer',
            'delta_kurus' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Duzeltme kayitlari degistirilemez.'));
        static::deleting(fn () => throw new LogicException('Duzeltme kayitlari silinemez.'));
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }
}
