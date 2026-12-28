<?php

namespace Tests\Feature\Management;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\Business;
use App\Models\ParkingLot;
use App\Models\ParkingSpot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class ParkingSpotTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private function lot(Business $business, string $name = 'Merkez'): ParkingLot
    {
        return $business->parkingLots()->create(['name' => $name]);
    }

    /** Test verisi: oturum acmadan once olusturulmali. */
    private function spot(ParkingLot $lot, string $code, string $status = 'available'): ParkingSpot
    {
        return ParkingSpot::forceCreate([
            'business_id' => $lot->business_id,
            'parking_lot_id' => $lot->id,
            'code' => $code,
            'status' => $status,
        ]);
    }

    private function url(ParkingLot $lot, string $suffix = 'spots'): string
    {
        return "/api/v1/parking-lots/{$lot->id}/{$suffix}";
    }

    public function test_admin_creates_spot_with_normalized_code(): void
    {
        $a = $this->makeBusiness('A');
        $lot1 = $this->lot($a, 'Otopark 1');
        $lot2 = $this->lot($a, 'Otopark 2');

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $a));

        $this->postJson($this->url($lot1), ['code' => ' a01 '])
            ->assertCreated()
            ->assertJsonPath('data.code', 'A01')
            ->assertJsonPath('data.status', 'available');

        $this->assertDatabaseHas('parking_spots', [
            'parking_lot_id' => $lot1->id,
            'business_id' => $a->id,
            'code' => 'A01',
        ]);

        // Ayni otoparkta tekrar edemez (kucuk harf yazimi dahil), baska otoparkta olabilir.
        $this->postJson($this->url($lot1), ['code' => 'a01'])
            ->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson($this->url($lot2), ['code' => 'A01'])->assertCreated();

        $this->postJson($this->url($lot1), ['code' => 'A 01'])->assertStatus(422);
        $this->postJson($this->url($lot1), [])->assertStatus(422);

        $this->assertDatabaseHas('audit_logs', ['action' => 'parking_spot.created']);
    }

    public function test_grid_positions_are_unique_and_paired(): void
    {
        $a = $this->makeBusiness('A');
        $lot = $this->lot($a);

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $a));

        $this->postJson($this->url($lot), ['code' => 'A01', 'grid_row' => 1, 'grid_col' => 1])->assertCreated();

        $this->postJson($this->url($lot), ['code' => 'A02', 'grid_row' => 1, 'grid_col' => 1])
            ->assertStatus(422)->assertJsonValidationErrors('grid_col');

        // Satir ve sutun birlikte verilmeli.
        $this->postJson($this->url($lot), ['code' => 'A03', 'grid_row' => 1])
            ->assertStatus(422)->assertJsonValidationErrors('grid_col');
        $this->postJson($this->url($lot), ['code' => 'A03', 'grid_col' => 5])
            ->assertStatus(422)->assertJsonValidationErrors('grid_row');

        $this->postJson($this->url($lot), ['code' => 'A04', 'grid_row' => 1, 'grid_col' => 2])->assertCreated();
        $this->postJson($this->url($lot), ['code' => 'A05'])->assertCreated();
        $this->postJson($this->url($lot), ['code' => 'A06'])->assertCreated();
    }

    public function test_bulk_creation(): void
    {
        $a = $this->makeBusiness('A');
        $lot = $this->lot($a);

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $a));

        $this->postJson($this->url($lot, 'spots/bulk'), [
            'prefix' => 'b', 'from' => 1, 'to' => 5, 'grid_row' => 3,
        ])
            ->assertCreated()
            ->assertJsonPath('created', 5)
            ->assertJsonPath('first_code', 'B01')
            ->assertJsonPath('last_code', 'B05');

        $this->assertDatabaseHas('parking_spots', [
            'parking_lot_id' => $lot->id, 'code' => 'B05', 'grid_row' => 3, 'grid_col' => 5, 'status' => 'available',
        ]);
        $this->assertSame(5, $lot->spots()->count());

        // Ayni kodlar tekrar olusturulamaz.
        $this->postJson($this->url($lot, 'spots/bulk'), ['prefix' => 'B', 'from' => 3, 'to' => 8])
            ->assertStatus(422)->assertJsonValidationErrors('from');

        // Ayni satirda dolu konumlar cakisirsa reddedilir.
        $this->postJson($this->url($lot, 'spots/bulk'), [
            'prefix' => 'C', 'from' => 1, 'to' => 3, 'grid_row' => 3,
        ])->assertStatus(422)->assertJsonValidationErrors('grid_row');

        // Konumsuz ve farkli doldurma.
        $this->postJson($this->url($lot, 'spots/bulk'), [
            'prefix' => 'D', 'from' => 1, 'to' => 3, 'pad' => 3,
        ])->assertCreated()->assertJsonPath('first_code', 'D001');

        // Sinirlar.
        $this->postJson($this->url($lot, 'spots/bulk'), ['prefix' => 'E', 'from' => 1, 'to' => 501])
            ->assertStatus(422)->assertJsonValidationErrors('to');
        $this->postJson($this->url($lot, 'spots/bulk'), ['prefix' => 'E', 'from' => 5, 'to' => 1])
            ->assertStatus(422)->assertJsonValidationErrors('to');
        $this->postJson($this->url($lot, 'spots/bulk'), ['prefix' => 'E1', 'from' => 1, 'to' => 2])
            ->assertStatus(422)->assertJsonValidationErrors('prefix');

        $this->assertDatabaseHas('audit_logs', ['action' => 'parking_spot.bulk_created']);
    }

    public function test_capacity_summary(): void
    {
        $a = $this->makeBusiness('A');
        $lot = $this->lot($a);
        $this->spot($lot, 'A01');
        $this->spot($lot, 'A02');
        $this->spot($lot, 'A03', 'reserved');
        $this->spot($lot, 'A04', 'occupied');
        $this->spot($lot, 'A05', 'out_of_service');

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $a));

        $this->getJson($this->url($lot, 'capacity'))
            ->assertOk()
            ->assertJsonPath('total_capacity', 5)
            ->assertJsonPath('counts.available', 2)
            ->assertJsonPath('counts.reserved', 1)
            ->assertJsonPath('counts.occupied', 1)
            ->assertJsonPath('counts.out_of_service', 1)
            ->assertJsonPath('usable_capacity', 4);

        $this->getJson($this->url($lot))->assertOk()->assertJsonCount(5, 'data');
    }

    public function test_status_can_only_toggle_between_available_and_out_of_service(): void
    {
        $a = $this->makeBusiness('A');
        $lot = $this->lot($a);
        $free = $this->spot($lot, 'A01');
        $reserved = $this->spot($lot, 'A02', 'reserved');

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $a));

        $this->patchJson($this->url($lot, "spots/{$free->id}"), ['status' => 'out_of_service'])
            ->assertOk()->assertJsonPath('data.status', 'out_of_service');
        $this->patchJson($this->url($lot, "spots/{$free->id}"), ['status' => 'available'])
            ->assertOk()->assertJsonPath('data.status', 'available');

        // Rezerve/dolu durumlar elle atanamaz ve degistirilemez.
        $this->patchJson($this->url($lot, "spots/{$free->id}"), ['status' => 'occupied'])
            ->assertStatus(422)->assertJsonValidationErrors('status');
        $this->patchJson($this->url($lot, "spots/{$reserved->id}"), ['status' => 'out_of_service'])
            ->assertStatus(409);

        $this->assertSame('reserved', $reserved->fresh()->status->value);
        $this->assertDatabaseHas('audit_logs', ['action' => 'parking_spot.status_changed']);

        // Kod ve konum guncelleme.
        $this->patchJson($this->url($lot, "spots/{$free->id}"), ['code' => 'z9', 'grid_row' => 2, 'grid_col' => 4])
            ->assertOk()
            ->assertJsonPath('data.code', 'Z9')
            ->assertJsonPath('data.grid_col', 4);
    }

    public function test_cross_tenant_access_returns_404(): void
    {
        $a = $this->makeBusiness('A');
        $b = $this->makeBusiness('B');
        $lotA = $this->lot($a, 'A Otopark');
        $lotB = $this->lot($b, 'B Otopark');
        $spotB = $this->spot($lotB, 'B01');

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $a));

        $this->getJson($this->url($lotB))->assertStatus(404);
        $this->getJson($this->url($lotB, 'capacity'))->assertStatus(404);
        $this->postJson($this->url($lotB), ['code' => 'X01'])->assertStatus(404);
        $this->postJson($this->url($lotB, 'spots/bulk'), ['prefix' => 'X', 'from' => 1, 'to' => 3])->assertStatus(404);

        // Baska isletmenin park yeri, kendi otoparki uzerinden de erisilemez.
        $this->patchJson($this->url($lotA, "spots/{$spotB->id}"), ['code' => 'ELE'])->assertStatus(404);
        $this->deleteJson($this->url($lotA, "spots/{$spotB->id}"))->assertStatus(404);
        $this->patchJson($this->url($lotB, "spots/{$spotB->id}"), ['code' => 'ELE'])->assertStatus(404);

        $this->assertDatabaseHas('parking_spots', ['id' => $spotB->id, 'code' => 'B01']);
        $this->assertSame(1, ParkingSpot::withoutGlobalScopes()->where('parking_lot_id', $lotB->id)->count());
    }

    public function test_staff_permissions_and_assignments(): void
    {
        $a = $this->makeBusiness('A');
        $lot1 = $this->lot($a, 'Otopark 1');
        $lot2 = $this->lot($a, 'Otopark 2');
        $spot = $this->spot($lot1, 'A01');

        $viewer = $this->makeUser(UserRole::Staff, $a);
        $viewer->assignedParkingLots()->attach($lot1->id);

        $editor = $this->makeUser(UserRole::Staff, $a);
        $editor->assignedParkingLots()->attach($lot1->id);
        $editor->permissions()->create(['permission' => StaffPermission::EditSpots]);

        $roaming = $this->makeUser(UserRole::Staff, $a);
        $roaming->assignedParkingLots()->attach($lot2->id);
        $roaming->permissions()->create(['permission' => StaffPermission::EditSpots]);

        // Atanmis ama duzenleme izni olmayan personel: yalnizca gorur.
        Sanctum::actingAs($viewer);
        $this->getJson($this->url($lot1))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($this->url($lot1, 'capacity'))->assertOk();
        $this->postJson($this->url($lot1), ['code' => 'A02'])->assertStatus(403);
        $this->postJson($this->url($lot1, 'spots/bulk'), ['prefix' => 'B', 'from' => 1, 'to' => 2])->assertStatus(403);
        $this->patchJson($this->url($lot1, "spots/{$spot->id}"), ['status' => 'out_of_service'])->assertStatus(403);
        $this->deleteJson($this->url($lot1, "spots/{$spot->id}"))->assertStatus(403);
        $this->getJson($this->url($lot2))->assertStatus(403);

        // Atanmis ve izinli personel duzenleyebilir, atanmadigi otoparka erisemez.
        Sanctum::actingAs($editor);
        $this->postJson($this->url($lot1), ['code' => 'A02'])->assertCreated();
        $this->getJson($this->url($lot2))->assertStatus(403);
        $this->postJson($this->url($lot2), ['code' => 'Z01'])->assertStatus(403);

        // Izinli ama bu otoparka atanmamis personel hicbir sey yapamaz.
        Sanctum::actingAs($roaming);
        $this->getJson($this->url($lot1))->assertStatus(403);
        $this->postJson($this->url($lot1), ['code' => 'A03'])->assertStatus(403);

        $this->assertSame(2, $lot1->spots()->withoutGlobalScopes()->count());
    }

    public function test_platform_admin_and_customer_cannot_access_spots(): void
    {
        $a = $this->makeBusiness('A');
        $lot = $this->lot($a);

        Sanctum::actingAs($this->makeUser(UserRole::PlatformAdmin));
        $this->getJson($this->url($lot))->assertStatus(403);
        $this->postJson($this->url($lot), ['code' => 'A01'])->assertStatus(403);

        Sanctum::actingAs($this->makeUser(UserRole::Customer));
        $this->getJson($this->url($lot))->assertStatus(403);
        $this->getJson($this->url($lot, 'capacity'))->assertStatus(403);
    }

    public function test_delete_rules(): void
    {
        $a = $this->makeBusiness('A');
        $lot = $this->lot($a);
        $free = $this->spot($lot, 'A01');
        $occupied = $this->spot($lot, 'A02', 'occupied');

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $a));

        $this->deleteJson($this->url($lot, "spots/{$occupied->id}"))->assertStatus(409);
        $this->getJson($this->url($lot, 'plan'))->assertOk()->assertJsonPath('spots.0.has_history', false);
        $this->assertDatabaseHas('parking_spots', ['id' => $occupied->id]);

        $this->deleteJson($this->url($lot, "spots/{$free->id}"))->assertNoContent();
        $this->assertDatabaseMissing('parking_spots', ['id' => $free->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'parking_spot.deleted']);
    }
}
