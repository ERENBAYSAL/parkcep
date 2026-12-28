<?php

namespace Tests\Feature\Web;

use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class WebAuditPageTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_audit_page_is_for_the_business_admin_only(): void
    {
        $business = $this->makeBusiness('A');
        $admin = $this->makeUser(UserRole::BusinessAdmin, $business);
        $staff = $this->makeUser(UserRole::Staff, $business);
        $platform = $this->makeUser(UserRole::PlatformAdmin);

        $this->actingAs($admin)->get('/audit-logs')->assertOk()->assertSee('auditPage()', false);
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee(route('audit.index'));

        foreach ([$staff, $platform] as $denied) {
            $this->actingAs($denied)->get('/audit-logs')->assertStatus(403);
            $this->actingAs($denied)->get('/dashboard')->assertOk()->assertDontSee(route('audit.index'));
        }

        auth()->logout();
        $this->get('/audit-logs')->assertRedirect('/login');
    }
}
