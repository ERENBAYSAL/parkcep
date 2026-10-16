<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Degistirilemez denetim kaydi: guncelleme ve silme engellenir.
 * metadata icine parola, token, kart bilgisi gibi hassas veri YAZILMAZ.
 */
class AuditLog extends Model
{
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    protected $fillable = [
        'business_id', 'user_id', 'action',
        'subject_type', 'subject_id', 'metadata', 'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Denetim kayitlari degistirilemez.'));
        static::deleting(fn () => throw new LogicException('Denetim kayitlari silinemez.'));
    }

    public static function record(string $action, ?Model $subject = null, array $metadata = [], ?int $businessId = null): self
    {
        $user = auth()->user();

        return static::create([
            'business_id' => $businessId ?? ($user instanceof User ? $user->business_id : null),
            'user_id' => $user?->getAuthIdentifier(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'metadata' => $metadata ?: null,
            'ip_address' => request()?->ip(),
        ]);
    }
}
