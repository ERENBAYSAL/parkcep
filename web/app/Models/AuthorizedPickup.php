<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bir musterinin tanimladigi arac teslim yetkilisi. Iptal edilir (revoked_at), silinmez. */
class AuthorizedPickup extends Model
{
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'valid_until' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
