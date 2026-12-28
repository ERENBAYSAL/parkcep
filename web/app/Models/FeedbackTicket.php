<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/** Bir kullanicinin platforma gonderdigi geri bildirim. Isletme kapsami yoktur: gonderen ve platform gorur. */
class FeedbackTicket extends Model
{
    public const TYPES = ['problem', 'suggestion', 'complaint', 'question'];

    public const STATUSES = ['new', 'in_progress', 'resolved', 'closed'];

    public const PRIORITIES = ['low', 'normal', 'high'];

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'submitter_unread' => 'boolean',
            'resolved_at' => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Geri bildirim kayitlari silinemez.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(FeedbackMessage::class, 'ticket_id');
    }
}
