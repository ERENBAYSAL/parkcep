<?php

namespace Tests\Feature\Subscriptions;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\ParkingSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsSubscriptions;
use Tests\TestCase;

class SubscriptionEntryTest extends TestCase
{
    use BuildsSubscriptions, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSubscriptionWorld('general');
    }

    public function test_general_use_subscriber_enters_and_leaves_free_within_the_validity(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $subscription = $this->insertSubscription(
            $this->lot, $customer, $vehicle, now()->copy()->subHour(), now()->copy()->addDays(2)
        );

        Sanctum::actingAs($this->gate);

        $id = $this->postJson($this->lotUrl('entries'), ['spot_id' => $this->spotA->id, 'plate' => '34 abc 123'])
            ->assertCreated()
            ->assertJsonPath('data.subscription_id', $subscription->id)
            ->assertJsonPath('data.plate', '34ABC123')
            ->assertJsonPath('data.reservation_id', null)
            ->json('data.id');

        $this->assertSame('occupied', $this->spotA->fresh()->status->value);

        $row = ParkingSession::withoutGlobalScopes()->findOrFail($id);
        $this->assertSame($subscription->ends_at->getTimestamp(), $row->subscription_covered_until->getTimestamp());
        $this->assertDatabaseHas('audit_logs', ['action' => 'session.entry', 'user_id' => $this->gate->id]);

        $this->travel(5)->hours();

        // Abonelik kapsami icinde ucret sifirdir: odeme gerekmez.
        $this->exitSession($id)
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.fee.fee_kurus', 0);

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_subscribers_can_enter_even_when_walk_ins_are_disabled(): void
    {
        $this->lot->forceFill(['allow_walk_ins' => false])->save();

        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $this->insertSubscription($this->lot, $customer, $vehicle, now()->copy()->subHour(), now()->copy()->addDays(2));

        $this->enterWalkIn('06ZZ999', $this->spotB)
            ->assertStatus(409)->assertJsonPath('code', 'walk_ins_disabled');

        $this->enterWalkIn('34ABC123', $this->spotA)->assertCreated();

        // Abone girisi icin aday yerler, walk-in kapaliyken ayri istenebilir.
        $this->getJson($this->lotUrl('walk-in/spots'))
            ->assertOk()->assertJsonPath('allow_walk_ins', false)->assertJsonCount(0, 'spots');
        $this->getJson($this->lotUrl('walk-in/spots?subscriber=1'))
            ->assertOk()->assertJsonPath('for_subscribers', true)->assertJsonCount(1, 'spots');
    }

    public function test_fixed_spot_subscriber_enters_with_the_plate_only(): void
    {
        $this->lot->forceFill(['subscription_model' => 'fixed_spot'])->save();

        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $subscription = $this->insertSubscription(
            $this->lot, $customer, $vehicle, now()->copy()->subHour(), now()->copy()->addDays(2), $this->spotB
        );

        Sanctum::actingAs($this->gate);

        // Atanmis yerden baska yer secilemez.
        $this->postJson($this->lotUrl('entries'), ['plate' => '34ABC123', 'spot_id' => $this->spotA->id])
            ->assertStatus(422)->assertJsonValidationErrors('spot_id');

        $this->postJson($this->lotUrl('entries'), ['plate' => '34ABC123'])
            ->assertCreated()
            ->assertJsonPath('data.parking_spot.code', 'A02')
            ->assertJsonPath('data.subscription_id', $subscription->id);

        $this->assertSame('occupied', $this->spotB->fresh()->status->value);
    }

    public function test_general_use_requires_a_spot_and_plate_only_needs_a_subscription(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $this->insertSubscription($this->lot, $customer, $vehicle, now()->copy()->subHour(), now()->copy()->addDays(2));

        Sanctum::actingAs($this->gate);

        // Genel kullanimda yer secilmeli.
        $this->postJson($this->lotUrl('entries'), ['plate' => '34ABC123'])
            ->assertStatus(422)->assertJsonValidationErrors('spot_id');

        // Aboneligi olmayan plaka yalnizca plakayla giremez.
        $this->postJson($this->lotUrl('entries'), ['plate' => '06AB1234'])
            ->assertStatus(422)->assertJsonValidationErrors('spot_id');

        $this->assertDatabaseCount('parking_sessions', 0);
    }

    public function test_expired_cancelled_and_upcoming_subscriptions_are_not_applied(): void
    {
        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');
        [$c3, $v3] = $this->customerWithVehicle('35DE4567');
        $spotC = $this->makeSpot($this->lot, 'A03');

        $this->insertSubscription($this->lot, $c1, $v1, now()->copy()->subDays(3), now()->copy()->subDay());
        $this->insertSubscription(
            $this->lot, $c2, $v2, now()->copy()->subDay(), now()->copy()->addDays(5), null, now()->copy()->subHour()
        );
        $this->insertSubscription($this->lot, $c3, $v3, now()->copy()->addDay(), now()->copy()->addDays(3));

        Sanctum::actingAs($this->gate);

        // Abonelikle (yalniz plaka) giris yapilamaz.
        foreach (['34ABC123', '06AB1234', '35DE4567'] as $plate) {
            $this->postJson($this->lotUrl('entries'), ['plate' => $plate])
                ->assertStatus(422)->assertJsonValidationErrors('spot_id');
        }

        // Yer secilirse normal arac sayilir; abonelik uygulanmaz.
        $this->postJson($this->lotUrl('entries'), ['spot_id' => $this->spotA->id, 'plate' => '34ABC123'])
            ->assertCreated()->assertJsonPath('data.subscription_id', null);
        $this->postJson($this->lotUrl('entries'), ['spot_id' => $this->spotB->id, 'plate' => '06AB1234'])
            ->assertCreated()->assertJsonPath('data.subscription_id', null);
        $this->postJson($this->lotUrl('entries'), ['spot_id' => $spotC->id, 'plate' => '35DE4567'])
            ->assertCreated()->assertJsonPath('data.subscription_id', null);

        $this->travel(60)->minutes();

        $id = ParkingSession::withoutGlobalScopes()->where('plate', '34ABC123')->value('id');
        $this->checkoutSession($id)->assertOk()->assertJsonPath('data.checkout.fee_kurus', 6000);
    }

    public function test_time_beyond_the_subscription_is_billed_at_the_normal_tariff(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $subscription = $this->insertSubscription(
            $this->lot, $customer, $vehicle, now()->copy()->subDay(), now()->copy()->addHour()
        );

        Sanctum::actingAs($this->gate);
        $id = $this->postJson($this->lotUrl('entries'), ['spot_id' => $this->spotA->id, 'plate' => '34ABC123'])
            ->assertCreated()->json('data.id');

        $this->travel(3)->hours();

        // 1 saat abonelikle ortulu, 2 saat normal tarife: 120 TL. Abonelik bitmis olsa bile cikis engellenmez.
        $this->checkoutSession($id)->assertOk()->assertJsonPath('data.checkout.fee_kurus', 12000);
        $this->exitSession($id)->assertStatus(409)->assertJsonPath('code', 'payment_required');

        $this->payFor($id)->assertCreated()->assertJsonPath('data.amount_kurus', 12000);

        $this->exitSession($id)
            ->assertOk()
            ->assertJsonPath('data.fee.fee_kurus', 12000)
            ->assertJsonPath('data.duration_minutes', 180);

        $row = ParkingSession::withoutGlobalScopes()->findOrFail($id);
        $this->assertSame(7200, $row->fee_breakdown['subscription']['excess_seconds']);
        $this->assertSame(3600, $row->fee_breakdown['subscription']['covered_seconds']);
        $this->assertSame($subscription->id, $row->fee_breakdown['subscription']['id']);
    }

    public function test_free_minutes_apply_to_the_excess_time(): void
    {
        $this->makeTariff(6000, 30, null, now()->copy()->subMinutes(30));

        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $this->insertSubscription($this->lot, $customer, $vehicle, now()->copy()->subDay(), now()->copy()->addMinutes(30));

        Sanctum::actingAs($this->gate);
        $id = $this->postJson($this->lotUrl('entries'), ['spot_id' => $this->spotA->id, 'plate' => '34ABC123'])
            ->assertCreated()->json('data.id');

        $this->travel(2)->hours();

        // Asim 90 dakika; ilk 30 dakika ucretsiz, 60 dakika ucretli: 60 TL.
        $this->checkoutSession($id)->assertOk()->assertJsonPath('data.checkout.fee_kurus', 6000);
    }

    public function test_cancelling_a_subscription_ends_the_coverage_at_that_moment(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $subscription = $this->insertSubscription(
            $this->lot, $customer, $vehicle, now()->copy()->subHour(), now()->copy()->addDays(2)
        );

        Sanctum::actingAs($this->gate);
        $id = $this->postJson($this->lotUrl('entries'), ['spot_id' => $this->spotA->id, 'plate' => '34ABC123'])
            ->assertCreated()->json('data.id');

        $this->travel(1)->hours();

        Sanctum::actingAs($this->admin);
        $this->postJson($this->lotUrl("subscriptions/{$subscription->id}/cancel"), ['reason' => 'Odeme alinamadi'])
            ->assertOk();

        $this->travel(1)->hours();

        // Iptalden sonraki 1 saat normal tarifeyle ucretlenir.
        Sanctum::actingAs($this->gate);
        $this->checkoutSession($id)->assertOk()->assertJsonPath('data.checkout.fee_kurus', 6000);
    }

    public function test_a_reservation_entry_applies_the_active_subscription(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $subscription = $this->insertSubscription(
            $this->lot, $customer, $vehicle, now()->copy()->subHour(), now()->copy()->addDay()
        );

        $start = now()->copy()->addMinutes(5);
        $reservation = $this->reservation($this->lot, $this->spotB, $customer, $vehicle, $start, $start->copy()->addHours(3));
        $code = $this->qrFor($reservation);

        Sanctum::actingAs($this->gate);
        $id = $this->postJson($this->lotUrl('entries'), ['code' => $code, 'plate' => '34ABC123'])
            ->assertCreated()
            ->assertJsonPath('data.subscription_id', $subscription->id)
            ->assertJsonPath('data.reservation_id', $reservation->id)
            ->json('data.id');

        $this->travel(2)->hours();

        $this->exitSession($id)->assertOk()->assertJsonPath('data.fee.fee_kurus', 0);
        $this->assertSame('completed', $reservation->fresh()->status->value);
    }

    public function test_a_subscriber_with_a_valid_reservation_must_use_the_qr_code(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $this->insertSubscription($this->lot, $customer, $vehicle, now()->copy()->subHour(), now()->copy()->addDay());

        $start = now()->copy()->addMinutes(10);
        $this->reservation($this->lot, $this->spotB, $customer, $vehicle, $start, $start->copy()->addHours(2));

        $this->enterWalkIn('34ABC123', $this->spotA)
            ->assertStatus(409)->assertJsonPath('code', 'has_reservation');

        $this->assertDatabaseCount('parking_sessions', 0);
    }

    public function test_a_vehicle_cannot_be_inside_twice(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $this->insertSubscription($this->lot, $customer, $vehicle, now()->copy()->subHour(), now()->copy()->addDay());

        $this->enterWalkIn('34ABC123', $this->spotA)->assertCreated();
        $this->enterWalkIn('34ABC123', $this->spotB)
            ->assertStatus(409)->assertJsonPath('code', 'vehicle_already_inside');

        $this->assertSame(1, ParkingSession::withoutGlobalScopes()->count());
    }

    public function test_general_use_spot_rules(): void
    {
        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');
        $spotC = $this->makeSpot($this->lot, 'A03');
        $spotD = $this->makeSpot($this->lot, 'A04', 'out_of_service');

        $this->insertSubscription($this->lot, $c1, $v1, now()->copy()->subHour(), now()->copy()->addDay());

        $soon = now()->copy()->addMinutes(30);
        $this->reservation($this->lot, $spotC, $c2, $v2, $soon, $soon->copy()->addHours(2));

        // Dolu yer, hizmet disi yer ve yakinda rezervasyonu olan yer verilmez.
        $this->enterWalkIn('06AB1234', $this->spotA)->assertCreated();

        $this->enterWalkIn('34ABC123', $this->spotA)
            ->assertStatus(409)->assertJsonPath('code', 'spot_unavailable');
        $this->enterWalkIn('34ABC123', $spotD)
            ->assertStatus(409)->assertJsonPath('code', 'spot_unavailable');
        $this->enterWalkIn('34ABC123', $spotC)
            ->assertStatus(409)->assertJsonPath('code', 'spot_reserved');

        $this->enterWalkIn('34ABC123', $this->spotB)->assertCreated();
    }

    public function test_subscription_lookup_by_plate(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $subscription = $this->insertSubscription(
            $this->lot, $customer, $vehicle, now()->copy()->subHour(), now()->copy()->addDay()
        );

        $lot2 = $this->business->parkingLots()->create(['name' => 'Ikinci']);
        $noPermission = $this->staffAt($this->lot, [StaffPermission::QrVerify]);
        $unassigned = $this->staffAt($lot2, [StaffPermission::VehicleEntryExit]);
        $outsider = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B'));

        Sanctum::actingAs($this->gate);

        $this->getJson($this->lotUrl('subscriptions/lookup?plate='.urlencode('34 abc 123')))
            ->assertOk()
            ->assertJsonPath('data.id', $subscription->id)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.customer.name', $customer->name);

        $this->getJson($this->lotUrl('subscriptions/lookup?plate=06AB1234'))
            ->assertOk()->assertJsonPath('data', null);
        $this->getJson($this->lotUrl('subscriptions/lookup?plate=gecersiz'))
            ->assertStatus(422)->assertJsonValidationErrors('plate');

        foreach ([$noPermission, $unassigned, $customer] as $denied) {
            Sanctum::actingAs($denied);
            $this->getJson($this->lotUrl('subscriptions/lookup?plate=34ABC123'))->assertStatus(403);
        }

        Sanctum::actingAs($outsider);
        $this->getJson($this->lotUrl('subscriptions/lookup?plate=34ABC123'))->assertStatus(404);
    }
}
