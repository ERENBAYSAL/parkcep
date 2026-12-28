<?php

namespace Tests\Feature\Console;

use App\Enums\UserRole;
use App\Services\OneTimeTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class PruneExpiredTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    public function test_only_long_expired_codes_and_tokens_are_deleted(): void
    {
        $user = $this->makeUser(UserRole::Customer);

        app(OneTimeTokenService::class)->issue($user, OneTimeTokenService::PASSWORD_RESET);
        $user->createToken('eski', ['*'], now()->addDay());
        $this->travel(9)->days();
        app(OneTimeTokenService::class)->issue($user, OneTimeTokenService::EMAIL_VERIFICATION);
        $user->createToken('gecerli', ['*'], now()->addDays(30));
        $user->createToken('suresiz');

        $this->artisan('park:prune')->assertSuccessful();

        $this->assertSame(['email_verification'], DB::table('one_time_tokens')->pluck('purpose')->all());
        $this->assertEqualsCanonicalizing(['gecerli', 'suresiz'], $user->tokens()->pluck('name')->all());
    }
}
