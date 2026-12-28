<?php

namespace Tests\Concerns;

use App\Enums\BusinessStatus;
use App\Enums\UserRole;
use App\Models\Business;
use App\Models\User;

trait BuildsTenants
{
    protected function makeBusiness(string $name = 'Isletme'): Business
    {
        return Business::create([
            'name' => $name,
            'slug' => 'b-'.uniqid(),
            'status' => BusinessStatus::Active->value,
        ]);
    }

    protected function makeUser(UserRole $role, ?Business $business = null, array $state = []): User
    {
        return User::factory()->create(array_merge([
            'role' => $role,
            'business_id' => $business?->id,
            'activated_at' => now(),
        ], $state));
    }
}
