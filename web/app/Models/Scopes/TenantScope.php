<?php

namespace App\Models\Scopes;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Isletme yoneticisi ve personel icin sorgulari kendi isletmesiyle sinirlar.
 * Isletmesi olmayan isletme-kapsamli kullanicida hicbir kayit donmez (fail-closed).
 * Not: auth()->user(), "auth:sanctum" middleware'i calistiktan sonra token sahibini verir.
 */
class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $user = auth()->user();

        if (! $user instanceof User || ! $user->role->isBusinessScoped()) {
            return;
        }

        if ($user->business_id === null) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where($model->qualifyColumn('business_id'), $user->business_id);
    }
}
