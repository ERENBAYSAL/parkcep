<?php

namespace Tests\Feature\Operations;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\ParkingSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsReports;
use Tests\TestCase;

class AuthorizedPickupTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSubscriptionWorld('general');
    }

    private function add($customer, array $extra = []): TestResponse
    {
        Sanctum::actingAs($customer);

        // Soldaki deger kazanir: testin verdigi alanlar varsayilanlari ezer.
        return $this->postJson('/api/v1/authorized-pickups', $extra + ['name' => 'Mehmet Veli', 'phone' => '0555 000 11 22', 'relation' => 'Kardesi']);
    }

    private function enter(string $plate): int
    {
        Sanctum::actingAs($this->gate);

        return $this->postJson($this->lotUrl('entries'), ['plate' => $plate, 'spot_id' => $this->spotA->id])->assertCreated()->json('data.id');
    }

    /** Bir saat sonra biten abonelik: arac abone olarak girer, cikista bir saatlik ucret olusur. */
    private function subscribe($customer, $vehicle): void
    {
        $this->insertSubscription($this->lot, $customer, $vehicle, now()->copy()->subHour(), now()->copy()->addHour());
    }

    private function ready(int $id): void
    {
        $this->travel(2)->hours();

        Sanctum::actingAs($this->gate);
        $this->checkoutSession($id)->assertOk();
        $this->payFor($id)->assertCreated();
    }

    private function setStrict(): void
    {
        Sanctum::actingAs($this->admin);
        $this->patchJson($this->lotUrl('handover-settings'), ['mode' => 'strict'])->assertOk();
    }

    public function test_a_customer_manages_their_own_pickup_persons(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        [$other] = $this->customerWithVehicle('06AB1234');

        $id = $this->add($customer, ['vehicle_id' => $vehicle->id])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Mehmet Veli')
            ->assertJsonPath('data.relation', 'Kardesi')
            ->assertJsonPath('data.vehicle.plate', '34ABC123')
            ->json('data.id');

        Sanctum::actingAs($customer);
        $this->getJson('/api/v1/authorized-pickups')->assertOk()->assertJsonCount(1, 'data');

        // Baska musteri goremez ve kaldiramaz.
        Sanctum::actingAs($other);
        $this->getJson('/api/v1/authorized-pickups')->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson("/api/v1/authorized-pickups/{$id}")->assertStatus(404);

        // Kaldirma kaydi siler gibi gorunur ama izi denetimde kalir.
        Sanctum::actingAs($customer);
        $this->deleteJson("/api/v1/authorized-pickups/{$id}")->assertOk()->assertJsonPath('data.name', 'Mehmet Veli');
        $this->getJson('/api/v1/authorized-pickups')->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson("/api/v1/authorized-pickups/{$id}")->assertStatus(404);

        $this->assertDatabaseHas('audit_logs', ['action' => 'pickup.authorized']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'pickup.revoked']);
    }

    public function test_the_pickup_form_is_validated(): void
    {
        [$customer] = $this->customerWithVehicle('34ABC123');
        [, $otherVehicle] = $this->customerWithVehicle('06AB1234');

        $this->add($customer, ['name' => ''])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->add($customer, ['phone' => 'telefon degil'])->assertStatus(422)->assertJsonValidationErrors('phone');
        $this->add($customer, ['valid_until' => now()->subDay()->toIso8601String()])->assertStatus(422)->assertJsonValidationErrors('valid_until');
        $this->add($customer, ['vehicle_id' => $otherVehicle->id])->assertStatus(422)->assertJsonValidationErrors('vehicle_id');

        $this->add($customer)->assertCreated();
        $this->add($customer)->assertStatus(422)->assertJsonValidationErrors('name');

        for ($i = 2; $i <= 10; $i++) {
            $this->add($customer, ['name' => "Kisi Numara {$i}"])->assertCreated();
        }

        $this->add($customer, ['name' => 'Fazla Kisi'])->assertStatus(422)->assertJsonValidationErrors('name');
    }

    public function test_staff_sees_only_the_valid_pickups_of_the_vehicles_owner(): void
    {
        [$owner, $vehicle] = $this->customerWithVehicle('34ABC123');
        [$stranger] = $this->customerWithVehicle('06AB1234');

        $this->add($owner, ['name' => 'Tum Araclar Yetkilisi'])->assertCreated();
        $this->add($owner, ['name' => 'Bu Arac Yetkilisi', 'vehicle_id' => $vehicle->id])->assertCreated();
        $expired = $this->add($owner, ['name' => 'Suresi Dolacak', 'valid_until' => now()->addHour()->toIso8601String()])->assertCreated();
        $revoked = $this->add($owner, ['name' => 'Kaldirilan'])->assertCreated()->json('data.id');
        $this->add($stranger, ['name' => 'Baska Musterinin Kisisi'])->assertCreated();

        Sanctum::actingAs($owner);
        $this->deleteJson("/api/v1/authorized-pickups/{$revoked}")->assertOk();

        $this->subscribe($owner, $vehicle);
        $session = $this->enter('34ABC123');

        Sanctum::actingAs($this->gate);
        $names = collect($this->getJson($this->lotUrl("sessions/{$session}/authorized-pickups"))->assertOk()->json('data'))->pluck('name')->sort()->values()->all();

        $this->assertSame(['Bu Arac Yetkilisi', 'Suresi Dolacak', 'Tum Araclar Yetkilisi'], $names);

        // Sure dolunca liste de daralir.
        $this->travel(2)->hours();
        $names = collect($this->getJson($this->lotUrl("sessions/{$session}/authorized-pickups"))->json('data'))->pluck('name')->sort()->values()->all();
        $this->assertSame(['Bu Arac Yetkilisi', 'Tum Araclar Yetkilisi'], $names);

        // Erisim: izni olmayan personel, musteri ve baska isletme.
        $editor = $this->makeUser(UserRole::Staff, $this->business);
        $editor->assignedParkingLots()->attach($this->lot->id);
        $editor->permissions()->create(['permission' => StaffPermission::EditSpots]);

        foreach ([$editor, $owner] as $denied) {
            Sanctum::actingAs($denied);
            $this->getJson($this->lotUrl("sessions/{$session}/authorized-pickups"))->assertStatus(403);
        }

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B')));
        $this->getJson($this->lotUrl("sessions/{$session}/authorized-pickups"))->assertStatus(404);
    }

    public function test_a_registered_pickup_person_can_take_the_vehicle_after_an_id_check(): void
    {
        [$owner, $vehicle] = $this->customerWithVehicle('34ABC123');
        $pickup = $this->add($owner, ['vehicle_id' => $vehicle->id])->assertCreated()->json('data.id');
        [$stranger] = $this->customerWithVehicle('06AB1234');
        $foreign = $this->add($stranger, ['name' => 'Yabanci Yetkili'])->assertCreated()->json('data.id');

        $this->setStrict();
        $this->subscribe($owner, $vehicle);
        $id = $this->enter('34ABC123');
        $this->ready($id);

        Sanctum::actingAs($this->gate);
        $exit = fn (array $body) => $this->postJson($this->lotUrl("sessions/{$id}/exit"), $body);

        // Kimlik kontrolu onaylanmadan olmaz.
        $exit(['authorized_pickup_id' => $pickup])->assertStatus(422)->assertJsonValidationErrors('id_checked');

        // Baska musterinin yetkilisi bu arac icin gecersizdir.
        $exit(['authorized_pickup_id' => $foreign, 'id_checked' => true])
            ->assertStatus(422)
            ->assertJsonPath('code', 'authorized_pickup_invalid');

        $this->assertSame('active', ParkingSession::withoutGlobalScopes()->find($id)->status->value);

        // Kaldirilan yetkili artik gecersizdir.
        Sanctum::actingAs($owner);
        $this->deleteJson("/api/v1/authorized-pickups/{$pickup}")->assertOk();
        Sanctum::actingAs($this->gate);
        $exit(['authorized_pickup_id' => $pickup, 'id_checked' => true])->assertStatus(422)->assertJsonPath('code', 'authorized_pickup_invalid');

        // Yeniden tanimlanan yetkili kod olmadan teslim alabilir (siki modda bile).
        $again = $this->add($owner, ['vehicle_id' => $vehicle->id])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->gate);
        $exit(['authorized_pickup_id' => $again, 'id_checked' => true])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.handover.type', 'authorized')
            ->assertJsonPath('data.handover.name', 'Mehmet Veli')
            ->assertJsonPath('data.handover.relation', 'Kardesi')
            ->assertJsonPath('data.handover.id_checked', true);

        $this->assertNotNull(AuditLog::where('action', 'session.handover_authorized')->first());

        $this->getJson($this->lotUrl("sessions/{$id}/receipt"))->assertOk()->assertJsonPath('data.handover.type', 'authorized');
    }

    public function test_adding_someone_elses_plate_never_gives_the_right_to_take_the_vehicle(): void
    {
        [$owner, $vehicle] = $this->customerWithVehicle('34ABC123');
        [$thief] = $this->customerWithVehicle('06AB1234');

        // Plakayi herkes kendi hesabina ekleyebilir; bu, araci teslim alma hakki vermez.
        Sanctum::actingAs($thief);
        $this->postJson('/api/v1/vehicles', ['plate' => '34 ABC 123'])->assertCreated();
        $fake = $this->add($thief, ['name' => 'Yabanci Kisi'])->assertCreated()->json('data.id');
        $real = $this->add($owner, ['name' => 'Gercek Yetkili'])->assertCreated()->json('data.id');

        $this->setStrict();

        // Rezervasyonsuz giriste sahibin kim oldugu bilinmez: yetkili listesi bostur, teslim kodu gerekir.
        $walkIn = $this->enter('34ABC123');
        $this->getJson($this->lotUrl("sessions/{$walkIn}/authorized-pickups"))->assertOk()->assertJsonCount(0, 'data');
        $this->ready($walkIn);

        foreach ([$fake, $real] as $pickup) {
            $this->postJson($this->lotUrl("sessions/{$walkIn}/exit"), ['authorized_pickup_id' => $pickup, 'id_checked' => true])
                ->assertStatus(422)
                ->assertJsonPath('code', 'authorized_pickup_invalid');
        }

        $this->postJson($this->lotUrl("sessions/{$walkIn}/exit"), [
            'exception_reason' => 'Fis kayboldu', 'pickup_name' => 'Arac Sahibi', 'id_checked' => true,
        ])->assertOk();

        // Abonelikle giriste yalnizca abonelik sahibinin yetkilisi gorunur.
        $this->subscribe($owner, $vehicle);
        $session = $this->enter('34ABC123');
        $this->getJson($this->lotUrl("sessions/{$session}/authorized-pickups"))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Gercek Yetkili');
    }

    public function test_the_reservation_owners_pickups_are_listed(): void
    {
        [$owner, $vehicle] = $this->customerWithVehicle('34ABC123');
        [$other] = $this->customerWithVehicle('06AB1234');
        $this->add($owner, ['name' => 'Gercek Yetkili'])->assertCreated();
        $this->add($other, ['name' => 'Yabanci Kisi'])->assertCreated();

        $reservation = $this->reservation($this->lot, $this->spotA, $owner, $vehicle, now()->copy()->addMinutes(5), now()->copy()->addHours(2));

        Sanctum::actingAs($this->gate);
        $id = $this->postJson($this->lotUrl('entries'), ['plate' => '34ABC123', 'code' => $this->qrFor($reservation)])->assertCreated()->json('data.id');

        $this->getJson($this->lotUrl("sessions/{$id}/authorized-pickups"))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Gercek Yetkili');
    }
}
