<?php

namespace Tests\Feature\Web;

use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class WebAccountExtrasTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_every_role_gets_the_profile_and_session_sections(): void
    {
        $business = $this->makeBusiness('A');

        foreach ([
            $this->makeUser(UserRole::BusinessAdmin, $business),
            $this->makeUser(UserRole::Staff, $business),
            $this->makeUser(UserRole::Customer),
            $this->makeUser(UserRole::PlatformAdmin),
        ] as $user) {
            $this->actingAs($user)->get('/account')
                ->assertOk()
                ->assertSee('profileForm(', false)
                ->assertSee('accountSessions()', false)
                ->assertSee('Oturumlar ve cihazlar')
                ->assertSee('Hesabı sil');
        }
    }

    public function test_only_customers_get_the_delete_button(): void
    {
        $this->actingAs($this->makeUser(UserRole::Customer))->get('/account')
            ->assertOk()
            ->assertSee('Hesabımı sil')
            ->assertSee('Hesabımı kalıcı olarak sil');

        $this->actingAs($this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('A')))->get('/account')
            ->assertOk()
            ->assertDontSee('Hesabımı kalıcı olarak sil')
            ->assertSee('yöneticinizle iletişime geçin');
    }
}
