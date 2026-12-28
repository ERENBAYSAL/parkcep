<?php

namespace Tests\Feature\Web;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class WebScreensManagementTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function staffWith(array $permissions): User
    {
        $staff = $this->makeUser(UserRole::Staff, $this->makeBusiness('A'));

        foreach ($permissions as $permission) {
            $staff->permissions()->create(['permission' => $permission]);
        }

        return $staff;
    }

    public function test_business_admin_reaches_the_management_screens(): void
    {
        $admin = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('A'));

        $this->actingAs($admin)->get('/subscriptions')->assertOk()->assertSee('subscriptionsPage(', false);
        $this->actingAs($admin)->get('/campaigns')->assertOk()->assertSee('campaignsPage(', false);
        $this->actingAs($admin)->get('/blocked-plates')->assertOk()->assertSee('blockedPlatesPage(', false);
        $this->actingAs($admin)->get('/closures')->assertOk()->assertSee('closuresPage(', false);
        $this->actingAs($admin)->get('/staff')->assertOk()->assertSee('staffPage(', false);
        $this->actingAs($admin)->get('/reports')->assertOk()->assertSee('reportsPage(', false);
        $this->actingAs($admin)->get('/notifications')->assertOk()->assertSee('notificationsPage(', false);

        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertSee('notificationBell()', false)
            ->assertSee(route('subscriptions.index'))
            ->assertSee(route('closures.index'))
            ->assertSee(route('staff.index'))
            ->assertSee(route('reports.index'))
            ->assertSee(route('notifications.index'));
    }

    public function test_admin_only_screens_are_closed_to_staff(): void
    {
        $staff = $this->staffWith([StaffPermission::VehicleEntryExit, StaffPermission::RecordPayment, StaffPermission::EditSpots]);

        foreach (['/subscriptions', '/campaigns', '/blocked-plates', '/closures', '/staff'] as $url) {
            $this->actingAs($staff)->get($url)->assertStatus(403);
        }

        $this->actingAs($staff)->get('/dashboard')
            ->assertOk()
            ->assertDontSee(route('staff.index'))
            ->assertDontSee(route('subscriptions.index'))
            ->assertDontSee(route('campaigns.index'))
            ->assertDontSee(route('closures.index'));
    }

    public function test_reports_follow_permissions(): void
    {
        $entry = $this->staffWith([StaffPermission::VehicleEntryExit]);
        $revenue = $this->staffWith([StaffPermission::ViewRevenueReports]);
        $editorOnly = $this->staffWith([StaffPermission::EditSpots, StaffPermission::RecordPayment]);

        $this->actingAs($entry)->get('/reports')->assertOk();
        $this->actingAs($revenue)->get('/reports')->assertOk();
        $this->actingAs($editorOnly)->get('/reports')->assertStatus(403);

        $this->actingAs($editorOnly)->get('/dashboard')->assertOk()->assertDontSee(route('reports.index'));
        $this->actingAs($revenue)->get('/dashboard')->assertOk()->assertSee(route('reports.index'));
    }

    public function test_notifications_are_available_to_every_signed_in_user(): void
    {
        $platform = $this->makeUser(UserRole::PlatformAdmin);
        $staff = $this->staffWith([]);

        $this->actingAs($platform)->get('/notifications')->assertOk();
        $this->actingAs($staff)->get('/notifications')->assertOk();

        // Platform yoneticisi isletme ekranlarina giremez.
        foreach (['/subscriptions', '/campaigns', '/blocked-plates', '/closures', '/staff', '/reports'] as $url) {
            $this->actingAs($platform)->get($url)->assertStatus(403);
        }

        auth()->logout();

        foreach (['/subscriptions', '/campaigns', '/blocked-plates', '/closures', '/staff', '/reports', '/notifications'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }
}
