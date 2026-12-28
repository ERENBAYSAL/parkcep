<?php

namespace Tests\Feature\Reservations;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\LotClosure;
use App\Models\ParkingLot;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsReservations;
use Tests\TestCase;

class ClosureTest extends TestCase
{
    use BuildsReservations, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpReservationWorld();
        $this->admin = $this->makeUser(UserRole::BusinessAdmin, $this->business);
    }

    private function url(?ParkingLot $lot = null, string $suffix = 'closures'): string
    {
        return '/api/v1/parking-lots/'.($lot ?? $this->lot)->id.'/'.$suffix;
    }

    private function payload(CarbonInterface $start, CarbonInterface $end, array $extra = []): array
    {
        return array_merge([
            'starts_at' => $this->iso($start),
            'ends_at' => $this->iso($end),
            'reason' => 'Bakim',
        ], $extra);
    }

    public function test_admin_creates_a_closure(): void
    {
        [$start, $end] = $this->window(2);

        Sanctum::actingAs($this->admin);

        $this->postJson($this->url(), $this->payload($start, $end))
            ->assertCreated()
            ->assertJsonPath('data.reason', 'Bakim')
            ->assertJsonPath('data.created_by.name', $this->admin->name)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonMissingPath('affected_count');

        $this->assertDatabaseHas('lot_closures', [
            'parking_lot_id' => $this->lot->id,
            'business_id' => $this->business->id,
            'created_by_id' => $this->admin->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'lot_closure.created']);

        $this->getJson($this->url())->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_closure_blocks_new_reservations_and_shows_in_availability(): void
    {
        [$start, $end] = $this->window();
        [$customer, $vehicle] = $this->customerWithVehicle();

        Sanctum::actingAs($this->admin);
        $this->postJson($this->url(), $this->payload($start, $end))->assertCreated();

        Sanctum::actingAs($customer);

        $this->getJson("/api/v1/lots/{$this->lot->id}/availability?starts_at={$this->iso($start)}&ends_at={$this->iso($end)}")
            ->assertOk()
            ->assertJsonPath('lot_closed', true)
            ->assertJsonPath('available_spots', 0);

        $this->holdAs($customer, $vehicle, $this->spotA, $start, $end)
            ->assertStatus(409)
            ->assertJsonPath('code', 'lot_closed');
        $this->holdAs($customer, $vehicle, $this->spotA, $start->copy()->addHour(), $end->copy()->addHour())
            ->assertStatus(409);

        // Kapanisin bittigi andan itibaren ve baslamadan once alinabilir; otopark kendiliginden acilir.
        $this->holdAs($customer, $vehicle, $this->spotA, $end, $end->copy()->addHours(2))->assertCreated();
        $this->holdAs($customer, $vehicle, $this->spotB, $start->copy()->subHours(4), $start->copy()->subHours(2))
            ->assertCreated();

        Sanctum::actingAs($customer);
        $this->getJson("/api/v1/lots/{$this->lot->id}/availability?starts_at={$this->iso($end)}&ends_at={$this->iso($end->copy()->addHours(2))}")
            ->assertOk()
            ->assertJsonPath('lot_closed', false);
    }

    public function test_conflicting_reservations_require_acknowledgement_and_are_never_cancelled(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();
        $reservation = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $end);

        Sanctum::actingAs($this->admin);

        $payload = $this->payload($start->copy()->addHour(), $end->copy()->addHour());

        $this->postJson($this->url(), $payload)
            ->assertStatus(409)
            ->assertJsonPath('code', 'closure_conflicts')
            ->assertJsonPath('affected_count', 1)
            ->assertJsonPath('affected_reservations.0.id', $reservation->id)
            ->assertJsonPath('affected_reservations.0.customer.name', $customer->name);

        $this->assertDatabaseCount('lot_closures', 0);

        $this->postJson($this->url(), $payload + ['acknowledge_conflicts' => true])
            ->assertCreated()
            ->assertJsonPath('affected_count', 1)
            ->assertJsonPath('affected_reservations.0.id', $reservation->id);

        $this->assertDatabaseCount('lot_closures', 1);

        // Mevcut rezervasyon sessizce iptal edilmez veya silinmez.
        $this->assertSame('confirmed', $reservation->fresh()->status->value);
        $this->assertDatabaseHas('audit_logs', ['action' => 'lot_closure.created']);
    }

    public function test_adjacent_reservations_do_not_conflict(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();
        $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $end);

        Sanctum::actingAs($this->admin);

        // Kapanis tam rezervasyonun bittigi anda basliyor.
        $this->postJson($this->url(), $this->payload($end, $end->copy()->addHours(3)))
            ->assertCreated()
            ->assertJsonMissingPath('affected_count');
    }

    public function test_hold_cannot_be_confirmed_after_a_closure_is_created(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();

        $id = $this->holdAs($customer, $vehicle, $this->spotA, $start, $end)->assertCreated()->json('data.id');

        // Canli kilit de cakisma sayilir.
        Sanctum::actingAs($this->admin);
        $this->postJson($this->url(), $this->payload($start, $end))->assertStatus(409);
        $this->postJson($this->url(), $this->payload($start, $end) + ['acknowledge_conflicts' => true])->assertCreated();

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/reservations/{$id}/confirm")
            ->assertStatus(409)
            ->assertJsonPath('code', 'lot_closed');

        $this->assertSame('held', Reservation::withoutGlobalScopes()->find($id)->status->value);
    }

    public function test_cancelling_a_closure_keeps_the_record_and_reopens_the_lot(): void
    {
        [$start, $end] = $this->window();
        [$customer, $vehicle] = $this->customerWithVehicle();

        Sanctum::actingAs($this->admin);
        $closureId = $this->postJson($this->url(), $this->payload($start, $end))->assertCreated()->json('data.id');

        $this->holdAs($customer, $vehicle, $this->spotA, $start, $end)->assertStatus(409);

        Sanctum::actingAs($this->admin);
        $this->deleteJson($this->url($this->lot, "closures/{$closureId}"))
            ->assertOk()
            ->assertJsonPath('data.is_active', false)
            ->assertJsonStructure(['data' => ['cancelled_at']]);

        $this->assertDatabaseHas('lot_closures', ['id' => $closureId]);
        $this->assertNotNull(LotClosure::withoutGlobalScopes()->find($closureId)->cancelled_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'lot_closure.cancelled']);

        // Ikinci iptal ayni kaydi dondurur, hata vermez.
        $this->deleteJson($this->url($this->lot, "closures/{$closureId}"))->assertOk();

        $this->holdAs($customer, $vehicle, $this->spotA, $start, $end)->assertCreated();

        Sanctum::actingAs($this->admin);
        $this->getJson($this->url())->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($this->url($this->lot, 'closures?scope=all'))->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_closure_validation(): void
    {
        [$start, $end] = $this->window();

        Sanctum::actingAs($this->admin);

        $this->postJson($this->url(), [])->assertStatus(422);
        $this->postJson($this->url(), $this->payload($end, $start))
            ->assertStatus(422)->assertJsonValidationErrors('ends_at');
        $this->postJson($this->url(), $this->payload(now()->copy()->subHours(3), now()->copy()->subHour()))
            ->assertStatus(422)->assertJsonValidationErrors('ends_at');
        $this->postJson($this->url(), $this->payload($start, $end, ['reason' => str_repeat('x', 300)]))
            ->assertStatus(422)->assertJsonValidationErrors('reason');

        // Hemen baslayan ve gelecekte biten kapanis gecerlidir.
        $this->postJson($this->url(), $this->payload(now()->copy()->subMinutes(10), now()->copy()->addHours(2)))
            ->assertCreated();

        $this->assertDatabaseCount('lot_closures', 1);
    }

    public function test_closure_access_rules(): void
    {
        [$start, $end] = $this->window();

        $staff = $this->staffAt($this->lot, [StaffPermission::EditSpots, StaffPermission::QrVerify]);
        $payload = $this->payload($start, $end);

        Sanctum::actingAs($staff);
        $this->getJson($this->url())->assertStatus(403);
        $this->postJson($this->url(), $payload)->assertStatus(403);

        Sanctum::actingAs($this->makeUser(UserRole::Customer));
        $this->postJson($this->url(), $payload)->assertStatus(403);

        Sanctum::actingAs($this->makeUser(UserRole::PlatformAdmin));
        $this->postJson($this->url(), $payload)->assertStatus(403);

        // Baska isletmenin yoneticisi: 404.
        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B')));
        $this->getJson($this->url())->assertStatus(404);
        $this->postJson($this->url(), $payload)->assertStatus(404);

        $this->assertDatabaseCount('lot_closures', 0);
    }
}
