<?php

namespace App\Models\Concerns;

use App\Models\Business;
use App\Models\Scopes\TenantScope;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToBusiness
{
    public static function bootBelongsToBusiness(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model) {
            $user = auth()->user();

            if (! $user instanceof User || ! $user->role->isBusinessScoped()) {
                return;
            }

            if ($model->business_id === null) {
                $model->business_id = $user->business_id;
            } elseif ((int) $model->business_id !== (int) $user->business_id) {
                throw new AuthorizationException('Baska bir isletme adina kayit olusturulamaz.');
            }
        });
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
