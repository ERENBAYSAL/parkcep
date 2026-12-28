<?php

namespace Tests\Feature\Web;

use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class WebSystemLogPageTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_page_and_menu_entry_are_for_the_platform_admin_only(): void
    {
        $this->actingAs($this->makeUser(UserRole::PlatformAdmin));

        $this->get('/platform/system-log')->assertOk()->assertSee('platformSystemLog()', false);
        $this->get('/dashboard')->assertOk()->assertSee(route('platform.system-log'));

        $business = $this->makeBusiness('A');

        foreach ([$this->makeUser(UserRole::BusinessAdmin, $business), $this->makeUser(UserRole::Staff, $business), $this->makeUser(UserRole::Customer)] as $user) {
            $this->actingAs($user)->get('/platform/system-log')->assertStatus(403);
        }

        auth()->logout();
        $this->get('/platform/system-log')->assertRedirect('/login');
    }
}
