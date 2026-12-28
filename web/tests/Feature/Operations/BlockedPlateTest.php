<?php

namespace Tests\Feature\Operations;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\BlockedPlate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsSubscriptions;
use Tests\TestCase;

class BlockedPlateTest extends TestCase
{
    use BuildsSubscriptions, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSubscriptionWorld();
    }

    private function block(string $plate = '34 abc 123', string $reason = 'Ödeme yapmadan ayrıldı'): TestResponse
    {
        Sanctum::actingAs($this->admin);

        return $this->postJson('/api/v1/blocked-plates', ['plate' => $plate, 'reason' => $reason]);
    }

    private function lookup(string $plate = '34ABC123'): TestResponse
    {
        Sanctum::actingAs($this->gate);

        return $this->getJson($this->lotUrl('blocked-plates/lookup').'?plate='.$plate);
    }

    public function test_the_admin_adds_lists_searches_and_removes_a_plate(): void
    {
        $id = $this->block()->assertCreated()
            ->assertJsonPath('data.plate_formatted', '34 ABC 123')
            ->assertJsonPath('data.created_by', $this->admin->name)
            ->assertJsonPath('open', ['inside' => false, 'reservations' => 0, 'subscriptions' => 0])
            ->json('data.id');

        $this->block('34ABC123')->assertStatus(422)->assertJsonPath('errors.plate.0', 'Bu plaka zaten listede.');
        $this->block('34', '')->assertStatus(422)->assertJsonValidationErrors(['plate', 'reason']);

        $this->getJson('/api/v1/blocked-plates')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/blocked-plates?q=34%20ab')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/blocked-plates?q=06')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/blocked-plates?q=%25')->assertJsonCount(0, 'data');

        $this->deleteJson("/api/v1/blocked-plates/{$id}")->assertNoContent();
        $this->enterWalkIn()->assertCreated();

        $this->assertSame(
            ['blocked_plate.created', 'blocked_plate.deleted'],
            AuditLog::withoutGlobalScopes()->where('action', 'like', 'blocked_plate%')->orderBy('id')->pluck('action')->all()
        );
    }

    public function test_a_blocked_plate_cannot_enter_in_any_way(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $reservation = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, now(), now()->addHours(2));
        $code = $this->qrFor($reservation);

        $this->block()->assertCreated()->assertJsonPath('open.reservations', 1);

        $this->enterWalkIn()->assertStatus(409)->assertJsonPath('code', 'plate_blocked');
        $this->postJson($this->lotUrl('entries'), ['plate' => '34ABC123', 'code' => $code])
            ->assertStatus(409)->assertJsonPath('code', 'plate_blocked');
        $this->postJson($this->lotUrl('entries'), ['plate' => '34ABC123', 'reservation_id' => $reservation->id, 'id_checked' => true])
            ->assertStatus(409)->assertJsonPath('code', 'plate_blocked');

        $this->enterWalkIn('06AB1234', $this->spotB)->assertCreated();
        $this->assertDatabaseCount('parking_sessions', 1);
    }

    public function test_the_gate_sees_the_reason_and_the_visit_is_recorded_once(): void
    {
        $this->lookup()->assertOk()->assertJsonPath('data', null);
        $this->block();

        $this->lookup()->assertOk()->assertJsonPath('data.reason', 'Ödeme yapmadan ayrıldı');
        $this->travel(2)->minutes();
        $this->lookup();
        $this->enterWalkIn()->assertStatus(409);
        $this->assertSame(1, AuditLog::withoutGlobalScopes()->where('action', 'blocked_plate.seen')->count());

        $this->travel(1)->hours();
        $this->lookup();
        $this->assertSame(2, AuditLog::withoutGlobalScopes()->where('action', 'blocked_plate.seen')->count());

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/blocked-plates')->assertJsonPath('data.0.last_seen_lot', $this->lot->name);
    }

    public function test_a_car_that_is_already_inside_can_always_leave(): void
    {
        $id = $this->enterWalkIn()->assertCreated()->json('data.id');
        $this->travel(1)->hours();

        $this->block()->assertCreated()->assertJsonPath('open.inside', true);
        $this->lookup();
        $this->assertNull(BlockedPlate::withoutGlobalScopes()->first()->last_seen_at);

        $this->checkoutSession($id)->assertOk();
        $this->payFor($id)->assertCreated();
        $this->exitSession($id)->assertOk();
    }

    public function test_the_customer_cannot_reserve_and_never_sees_the_reason(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        [$start, $end] = $this->window();

        $held = $this->holdAs($customer, $vehicle, $this->spotA, $start, $end)->assertCreated()->json('data.id');
        $this->block();

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/reservations/{$held}/confirm")->assertStatus(409)->assertJsonPath('code', 'plate_blocked');

        $body = $this->holdAs($customer, $vehicle, $this->spotB, $start->addDay(), $end->addDay())
            ->assertStatus(409)->assertJsonPath('code', 'plate_blocked')->getContent();

        $this->assertStringNotContainsString('Ödeme', json_decode($body, true)['message']);
        $this->assertStringNotContainsString('istenmeyen', json_decode($body, true)['message']);
    }

    public function test_no_subscription_is_sold_to_a_blocked_plate(): void
    {
        [$customer] = $this->customerWithVehicle('34ABC123');
        $this->block();

        $this->createSubscription($customer, '34ABC123')->assertStatus(409)->assertJsonPath('code', 'plate_blocked');
    }

    public function test_the_list_belongs_to_one_business(): void
    {
        $id = $this->block()->json('data.id');

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B')));
        $this->getJson('/api/v1/blocked-plates')->assertJsonCount(0, 'data');
        $this->deleteJson("/api/v1/blocked-plates/{$id}")->assertNotFound();
        $this->postJson('/api/v1/blocked-plates', ['plate' => '34ABC123', 'reason' => 'Bizim de nedenimiz var'])->assertCreated();

        Sanctum::actingAs($this->staffAt($this->lot, [StaffPermission::RecordPayment]));
        $this->getJson($this->lotUrl('blocked-plates/lookup').'?plate=34ABC123')->assertForbidden();
    }
}
