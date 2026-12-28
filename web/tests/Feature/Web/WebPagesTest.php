<?php

namespace Tests\Feature\Web;

use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class WebPagesTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_lot_pages_render_for_business_users(): void
    {
        $business = $this->makeBusiness('A');
        $lot = $business->parkingLots()->create(['name' => 'Merkez Otopark']);
        $admin = $this->makeUser(UserRole::BusinessAdmin, $business);

        $staff = $this->makeUser(UserRole::Staff, $business);
        $staff->assignedParkingLots()->attach($lot->id);

        $this->actingAs($admin)->get('/parking-lots')
            ->assertOk()
            ->assertSee('lotsPage(', false)
            ->assertSee(route('parking-lots.index'));

        $this->actingAs($admin)->get('/parking-lots/'.$lot->id)
            ->assertOk()
            ->assertSee('Merkez Otopark')
            ->assertSee('lotDetail(', false);

        $this->actingAs($staff)->get('/parking-lots')->assertOk();
        $this->actingAs($staff)->get('/parking-lots/'.$lot->id)->assertOk()->assertSee('Merkez Otopark');
    }

    public function test_the_lot_page_respects_tenancy_and_assignments(): void
    {
        $business = $this->makeBusiness('A');
        $other = $this->makeBusiness('B');
        $lot = $business->parkingLots()->create(['name' => 'Merkez']);
        $otherLot = $other->parkingLots()->create(['name' => 'Baska Otopark']);
        $lot2 = $business->parkingLots()->create(['name' => 'Ikinci']);

        $admin = $this->makeUser(UserRole::BusinessAdmin, $business);
        $unassigned = $this->makeUser(UserRole::Staff, $business);
        $unassigned->assignedParkingLots()->attach($lot2->id);
        $platform = $this->makeUser(UserRole::PlatformAdmin);

        // Baska isletmenin otoparki: 404. Atanmamis personel: 403.
        $this->actingAs($admin)->get('/parking-lots/'.$otherLot->id)->assertStatus(404);
        $this->actingAs($unassigned)->get('/parking-lots/'.$lot->id)->assertStatus(403);
        $this->actingAs($admin)->get('/parking-lots/999999')->assertStatus(404);

        // Platform yoneticisi isletme verisine girmez.
        $this->actingAs($platform)->get('/parking-lots')->assertStatus(403);
        $this->actingAs($platform)->get('/parking-lots/'.$lot->id)->assertStatus(403);

        // Oturumsuz kullanici giris sayfasina yonlenir.
        auth()->logout();
        $this->get('/parking-lots')->assertRedirect('/login');
        $this->get('/parking-lots/'.$lot->id)->assertRedirect('/login');
    }

    public function test_the_dashboards_render_per_role(): void
    {
        $business = $this->makeBusiness('A');
        $admin = $this->makeUser(UserRole::BusinessAdmin, $business);
        $platform = $this->makeUser(UserRole::PlatformAdmin);

        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertSee('businessDashboard()', false)
            ->assertSee(route('parking-lots.index'))
            ->assertDontSee(route('platform.businesses'));

        $this->actingAs($platform)->get('/dashboard')
            ->assertOk()
            ->assertSee('platformOverview()', false)
            ->assertSee(route('platform.businesses'))
            ->assertDontSee(route('parking-lots.index'));
    }
}
