<?php

namespace Tests\Feature\Web;

use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class WebAccountTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_account_page_is_available_to_every_web_role(): void
    {
        $business = $this->makeBusiness('A');

        foreach ([
            $this->makeUser(UserRole::PlatformAdmin),
            $this->makeUser(UserRole::BusinessAdmin, $business),
            $this->makeUser(UserRole::Staff, $business),
        ] as $user) {
            $this->actingAs($user)->get('/account')
                ->assertOk()
                ->assertSee('accountPage(', false)
                ->assertSee($user->email);

            $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee(route('account.index'));
        }

        auth()->logout();
        $this->get('/account')->assertRedirect('/login');
    }

    public function test_the_platform_page_offers_admin_account_management(): void
    {
        $platform = $this->makeUser(UserRole::PlatformAdmin);

        $this->actingAs($platform)->get('/platform/businesses')
            ->assertOk()
            ->assertSee('businessAdmins()', false)
            ->assertSee('open-admins', false);
    }

    public function test_recovery_code_section_depends_on_two_factor_state(): void
    {
        $admin = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('A'));

        $this->actingAs($admin)->get('/account')->assertOk()->assertDontSee('Yeni kodlar üret');

        $admin->forceFill([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->actingAs($admin->fresh())->get('/account')->assertOk()->assertSee('Yeni kodlar üret');
    }
}
