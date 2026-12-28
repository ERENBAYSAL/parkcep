<?php

namespace Tests\Feature\Management;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class VehicleTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private const URL = '/api/v1/vehicles';

    private function customer(): User
    {
        return $this->makeUser(UserRole::Customer);
    }

    private function vehicle(User $user, string $plate = '34ABC123'): Vehicle
    {
        $vehicle = new Vehicle(['brand' => 'Renault', 'model' => 'Clio']);
        $vehicle->forceFill(['user_id' => $user->id, 'plate' => $plate])->save();

        return $vehicle;
    }

    public function test_customer_adds_vehicle_with_normalized_plate(): void
    {
        $user = $this->customer();
        Sanctum::actingAs($user);

        $this->postJson(self::URL, ['plate' => ' 34 abc-123 ', 'brand' => 'Renault', 'model' => 'Clio'])
            ->assertCreated()
            ->assertJsonPath('data.plate', '34ABC123')
            ->assertJsonPath('data.plate_formatted', '34 ABC 123')
            ->assertJsonPath('data.brand', 'Renault');

        $this->assertDatabaseHas('vehicles', ['user_id' => $user->id, 'plate' => '34ABC123']);

        // Marka ve model istege baglidir.
        $this->postJson(self::URL, ['plate' => '06 AB 1234'])
            ->assertCreated()
            ->assertJsonPath('data.brand', null);

        $this->getJson(self::URL)->assertOk()->assertJsonCount(2, 'data');
        $this->assertDatabaseHas('audit_logs', ['action' => 'vehicle.created', 'user_id' => $user->id]);
    }

    public function test_only_customers_can_use_vehicle_endpoints(): void
    {
        $this->getJson(self::URL)->assertStatus(401);

        $business = $this->makeBusiness('A');

        foreach ([
            $this->makeUser(UserRole::PlatformAdmin),
            $this->makeUser(UserRole::BusinessAdmin, $business),
            $this->makeUser(UserRole::Staff, $business),
        ] as $user) {
            Sanctum::actingAs($user);

            $this->getJson(self::URL)->assertStatus(403);
            $this->postJson(self::URL, ['plate' => '34ABC123'])->assertStatus(403);
        }

        $this->assertDatabaseCount('vehicles', 0);
    }

    public function test_plate_validation_and_duplicates(): void
    {
        $user = $this->customer();
        $other = $this->customer();
        $this->vehicle($user);

        Sanctum::actingAs($user);

        // Ayni plaka, farkli yazimlarla da tekrar edemez.
        foreach (['34ABC123', '34 abc 123', '34-ABC-123'] as $plate) {
            $this->postJson(self::URL, ['plate' => $plate])
                ->assertStatus(422)->assertJsonValidationErrors('plate');
        }

        foreach (['', '34QBC123', '00ABC123', '34ABC1', 'plaka-degil'] as $plate) {
            $this->postJson(self::URL, ['plate' => $plate])
                ->assertStatus(422)->assertJsonValidationErrors('plate');
        }

        $this->postJson(self::URL, [])->assertStatus(422)->assertJsonValidationErrors('plate');
        $this->postJson(self::URL, ['plate' => ['34ABC123']])->assertStatus(422);

        $this->assertDatabaseCount('vehicles', 1);

        // Baska musteri ayni plakayi kaydedebilir.
        Sanctum::actingAs($other);
        $this->postJson(self::URL, ['plate' => '34ABC123'])->assertCreated();
        $this->assertDatabaseCount('vehicles', 2);
    }

    public function test_customers_cannot_see_or_change_each_others_vehicles(): void
    {
        $a = $this->customer();
        $b = $this->customer();
        $mine = $this->vehicle($a, '34ABC123');
        $theirs = $this->vehicle($b, '06AB1234');

        Sanctum::actingAs($a);

        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id);

        $this->patchJson(self::URL."/{$theirs->id}", ['brand' => 'Ele Gecirildi'])->assertStatus(404);
        $this->deleteJson(self::URL."/{$theirs->id}")->assertStatus(404);

        $this->assertSame('Renault', $theirs->fresh()->brand);
        $this->assertNull($theirs->fresh()->deleted_at);
    }

    public function test_update_changes_brand_and_model_but_not_plate(): void
    {
        $user = $this->customer();
        $vehicle = $this->vehicle($user);

        Sanctum::actingAs($user);

        $this->patchJson(self::URL."/{$vehicle->id}", [
            'brand' => 'Fiat', 'model' => 'Egea', 'plate' => '06ZZ999', 'user_id' => 999,
        ])
            ->assertOk()
            ->assertJsonPath('data.brand', 'Fiat')
            ->assertJsonPath('data.model', 'Egea')
            ->assertJsonPath('data.plate', '34ABC123');

        $fresh = $vehicle->fresh();
        $this->assertSame('34ABC123', $fresh->plate);
        $this->assertSame($user->id, $fresh->user_id);
    }

    public function test_delete_hides_vehicle_and_readding_restores_the_same_record(): void
    {
        $user = $this->customer();
        $vehicle = $this->vehicle($user);

        Sanctum::actingAs($user);

        $this->deleteJson(self::URL."/{$vehicle->id}")->assertNoContent();

        // Kayit veritabanindan silinmez, yalnizca gizlenir.
        $this->assertSoftDeleted('vehicles', ['id' => $vehicle->id]);
        $this->getJson(self::URL)->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('audit_logs', ['action' => 'vehicle.deleted']);

        // Ayni plaka tekrar eklenince yeni kopya acilmaz, eski kayit geri gelir.
        $this->postJson(self::URL, ['plate' => '34 abc 123', 'brand' => 'Dacia'])
            ->assertCreated()
            ->assertJsonPath('data.id', $vehicle->id)
            ->assertJsonPath('data.brand', 'Dacia');

        $this->assertSame(1, Vehicle::withTrashed()->where('user_id', $user->id)->count());
        $this->getJson(self::URL)->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_active_vehicle_limit(): void
    {
        $user = $this->customer();
        Sanctum::actingAs($user);

        for ($i = 1; $i <= 10; $i++) {
            $this->postJson(self::URL, ['plate' => '34AB'.str_pad((string) $i, 3, '0', STR_PAD_LEFT)])
                ->assertCreated();
        }

        $this->postJson(self::URL, ['plate' => '34AB011'])
            ->assertStatus(422)->assertJsonValidationErrors('plate');

        // Silinen arac limiti bosaltir.
        $first = Vehicle::where('user_id', $user->id)->orderBy('id')->first();
        $this->deleteJson(self::URL."/{$first->id}")->assertNoContent();

        $this->postJson(self::URL, ['plate' => '34AB011'])->assertCreated();
    }
}
