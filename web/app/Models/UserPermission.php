<?php

namespace App\Models;

use App\Enums\StaffPermission;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserPermission extends Model
{
    protected $table = 'staff_permissions';

    protected $fillable = ['permission'];

    protected function casts(): array
    {
        return [
            'permission' => StaffPermission::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
