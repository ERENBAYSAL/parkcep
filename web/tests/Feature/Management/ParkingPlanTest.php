<?php

namespace Tests\Feature\Management;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsSubscriptions;
use Tests\TestCase;

class ParkingPlanTest extends TestCase
{
    use BuildsSubscriptions, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSubscriptionWorld('fixed_spot');
    }

    public function test_the_plan_derives_spot_states_and_respects_permissions(): void
    {
        $this->makeSpot($this->lot, 'A03', 'out_of_service');
        $soon = $this->makeSpot($this->lot, 'A04');
        $subscribed = $this->makeSpot($this->lot, 'A05');
        $later = $this->makeSpot($this->lot, 'A06');

        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');

        $this->reservation($this->lot, $soon, $c1, $v1, now()->copy()->addMinutes(30), now()->copy()->addMinutes(150));
        $this->reservation($this->lot, $later, $c1, $v1, now()->copy()->addHours(5), now()->copy()->addHours(7));
        $this->insertSubscription($this->lot, $c2, $v2, now()->copy()->subHour(), now()->copy()->addDay(), $subscribed);

        // A01'e bir arac girer.
        $this->enterWalkIn('07AB123', $this->spotA)->assertCreated();

        Sanctum::actingAs($this->admin);

        $response = $this->getJson($this->lotUrl('plan'))
            ->assertOk()
            ->assertJsonPath('lot.name', 'Merkez')
            ->assertJsonPath('can_manage', true)
            ->assertJsonPath('can_edit', true)
            ->assertJsonPath('capacity.total', 6)
            ->assertJsonPath('capacity.occupied', 1)
            ->assertJsonPath('capacity.reserved', 2)
            ->assertJsonPath('capacity.available', 2)
            ->assertJsonPath('capacity.out_of_service', 1);

        $spots = collect($response->json('spots'))->keyBy('code');

        $this->assertSame('occupied', $spots['A01']['display_status']);
        $this->assertSame('07 AB 123', $spots['A01']['vehicle']['plate_formatted']);
        $this->assertSame('available', $spots['A02']['display_status']);
        $this->assertNull($spots['A02']['vehicle']);
        $this->assertSame('out_of_service', $spots['A03']['display_status']);
        $this->assertSame('reserved', $spots['A04']['display_status']);   // 60 dk icinde rezervasyon
        $this->assertSame('available', $spots['A04']['status']);          // ham durum degismez
        $this->assertSame('reserved', $spots['A05']['display_status']);   // sabit yer aboneligi
        $this->assertSame('available', $spots['A06']['display_status']);  // rezervasyon 5 saat sonra

        // Giris-cikis izinli personel plakayi gorur ama duzenleyemez.
        Sanctum::actingAs($this->gate);
        $this->getJson($this->lotUrl('plan'))
            ->assertOk()
            ->assertJsonPath('can_edit', false)
            ->assertJsonPath('can_manage', false)
            ->assertJsonPath('spots.0.vehicle.plate', '07AB123');

        // Yalnizca park yeri duzenleme izni olan personel duzenler ama plakayi goremez.
        $editor = $this->staffAt($this->lot, [StaffPermission::EditSpots]);
        Sanctum::actingAs($editor);

        $plan = $this->getJson($this->lotUrl('plan'))
            ->assertOk()
            ->assertJsonPath('can_edit', true)
            ->assertJsonPath('can_manage', false);

        $this->assertNull(collect($plan->json('spots'))->firstWhere('code', 'A01')['vehicle']);
        $this->assertSame('occupied', collect($plan->json('spots'))->firstWhere('code', 'A01')['display_status']);
    }

    public function test_plan_access_rules(): void
    {
        $lot2 = $this->business->parkingLots()->create(['name' => 'Ikinci']);
        $unassigned = $this->staffAt($lot2, [StaffPermission::EditSpots, StaffPermission::VehicleEntryExit]);
        $outsider = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B'));
        $customer = $this->makeUser(UserRole::Customer);
        $platform = $this->makeUser(UserRole::PlatformAdmin);

        $this->getJson($this->lotUrl('plan'))->assertStatus(401);

        foreach ([$customer, $platform] as $denied) {
            Sanctum::actingAs($denied);
            $this->getJson($this->lotUrl('plan'))->assertStatus(403);
        }

        Sanctum::actingAs($unassigned);
        $this->getJson($this->lotUrl('plan'))->assertStatus(403);

        // Baska isletme: otoparkin varligi bile sizmaz.
        Sanctum::actingAs($outsider);
        $this->getJson($this->lotUrl('plan'))->assertStatus(404);
    }
}
