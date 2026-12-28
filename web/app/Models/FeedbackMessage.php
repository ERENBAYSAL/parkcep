<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Geri bildirim konusmasindaki bir mesaj. Degistirilemez ve silinemez. */
class FeedbackMessage extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [];

    protected function casts(): array
    {
        return ['is_internal' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Geri bildirim mesajlari degistirilemez.'));
        static::deleting(fn () => throw new LogicException('Geri bildirim mesajlari silinemez.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
