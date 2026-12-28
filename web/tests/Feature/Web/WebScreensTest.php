<?php

namespace Tests\Feature\Web;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class WebScreensTest extends TestCase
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

    public function test_business_admin_reaches_the_operation_screens(): void
    {
        $admin = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('A'));

        $this->actingAs($admin)->get('/tariffs')->assertOk()->assertSee('tariffsPage(', false);
        $this->actingAs($admin)->get('/reservations')->assertOk()->assertSee('reservationsPage(', false);
        $this->actingAs($admin)->get('/gate')->assertOk()->assertSee('gatePage(', false);

        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertSee(route('gate.index'))
            ->assertSee(route('reservations.index'))
            ->assertSee(route('tariffs.index'));
    }

    public function test_the_gate_requires_an_entry_or_payment_permission(): void
    {
        $editor = $this->staffWith([StaffPermission::EditSpots]);
        $entry = $this->staffWith([StaffPermission::VehicleEntryExit]);
        $payment = $this->staffWith([StaffPermission::RecordPayment]);

        // Yalnizca park yeri duzenleme izni olan personel kapiyi goremez ama diger ekranlara girer.
        $this->actingAs($editor)->get('/gate')->assertStatus(403);
        $this->actingAs($editor)->get('/reservations')->assertOk();
        $this->actingAs($editor)->get('/tariffs')->assertOk();
        $this->actingAs($editor)->get('/dashboard')->assertOk()->assertDontSee(route('gate.index'));

        $this->actingAs($entry)->get('/gate')->assertOk();
        $this->actingAs($entry)->get('/dashboard')->assertOk()->assertSee(route('gate.index'));

        $this->actingAs($payment)->get('/gate')->assertOk();
    }

    public function test_screens_are_closed_to_platform_admins_and_guests(): void
    {
        $platform = $this->makeUser(UserRole::PlatformAdmin);

        foreach (['/gate', '/reservations', '/tariffs'] as $url) {
            $this->actingAs($platform)->get($url)->assertStatus(403);
        }

        auth()->logout();

        foreach (['/gate', '/reservations', '/tariffs'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }
}
