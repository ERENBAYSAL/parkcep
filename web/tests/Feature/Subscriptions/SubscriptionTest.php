<?php

namespace Tests\Feature\Subscriptions;

use App\Enums\UserRole;
use App\Models\ParkingSpot;
use App\Models\Subscription;
use App\Models\Tariff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsSubscriptions;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    use BuildsSubscriptions, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSubscriptionWorld('general');
    }

    public function test_admin_sets_the_subscription_model(): void
    {
        $url = $this->lotUrl('subscription-settings');

        Sanctum::actingAs($this->gate);
        $this->patchJson($url, ['subscription_model' => 'fixed_spot'])->assertStatus(403);

        Sanctum::actingAs($this->admin);
        $this->patchJson($url, [])->assertStatus(422);
        $this->patchJson($url, ['subscription_model' => 'karma'])->assertStatus(422);

        $this->patchJson($url, ['subscription_model' => 'fixed_spot'])
            ->assertOk()->assertJsonPath('data.subscription_model', 'fixed_spot');
        $this->patchJson($url, ['subscription_model' => null])
            ->assertOk()->assertJsonPath('data.subscription_model', null);
        $this->patchJson($url, ['subscription_model' => 'general'])->assertOk();

        $this->assertDatabaseHas('audit_logs', ['action' => 'parking_lot.subscription_model_changed']);

        // Bitmemis abonelik varken model degistirilemez; ayni deger gonderilirse sorun olmaz.
        [$customer] = $this->customerWithVehicle('34ABC123');
        $this->createSubscription($customer, '34ABC123')->assertCreated();

        Sanctum::actingAs($this->admin);
        $this->patchJson($url, ['subscription_model' => 'fixed_spot'])
            ->assertStatus(409)->assertJsonPath('code', 'subscriptions_exist');
        $this->patchJson($url, ['subscription_model' => null])->assertStatus(409);
        $this->patchJson($url, ['subscription_model' => 'general'])->assertOk();

        $this->assertSame('general', $this->lot->fresh()->subscription_model->value);
    }

    public function test_admin_creates_a_general_use_subscription(): void
    {
        [$c1] = $this->customerWithVehicle('34ABC123');
        [$c2] = $this->customerWithVehicle('06AB1234');
        [$c3] = $this->customerWithVehicle('35DE4567');

        $this->createSubscription($c1, '34 abc 123', 'week')
            ->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.period', 'week')
            ->assertJsonPath('data.plate', '34ABC123')
            ->assertJsonPath('data.price_kurus', 50000)
            ->assertJsonPath('data.formatted', '500,00 TL')
            ->assertJsonPath('data.payment_method', 'cash')
            ->assertJsonPath('data.parking_spot', null)
            ->assertJsonPath('data.customer.name', $c1->name);

        $this->createSubscription($c2, '06AB1234', 'month')
            ->assertCreated()->assertJsonPath('data.price_kurus', 150000);
        $this->createSubscription($c3, '35DE4567', 'day')
            ->assertCreated()
            ->assertJsonPath('data.price_kurus', 10000)
            ->assertJsonPath('data.formatted', '100,00 TL');

        // Bitis, doneme gore baslangictan hesaplanir.
        foreach (Subscription::withoutGlobalScopes()->get() as $subscription) {
            $expected = match ($subscription->period->value) {
                'day' => $subscription->starts_at->copy()->addDay(),
                'week' => $subscription->starts_at->copy()->addWeek(),
                'month' => $subscription->starts_at->copy()->addMonthNoOverflow(),
            };

            $this->assertSame($expected->getTimestamp(), $subscription->ends_at->getTimestamp());
            $this->assertSame(now()->startOfMinute()->getTimestamp(), $subscription->starts_at->getTimestamp());
        }

        $this->assertDatabaseHas('audit_logs', ['action' => 'subscription.created', 'user_id' => $this->admin->id]);

        // Musteri kendi aboneligini gorur; baska musterinin bilgisi ve isletme notlari gorunmez.
        Sanctum::actingAs($c1);
        $this->getJson('/api/v1/subscriptions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'active')
            ->assertJsonPath('data.0.parking_lot.name', 'Merkez')
            ->assertJsonMissingPath('data.0.customer')
            ->assertJsonMissingPath('data.0.cancel_reason');
    }

    public function test_creation_rules(): void
    {
        [$customer] = $this->customerWithVehicle('34ABC123');
        [$other] = $this->customerWithVehicle('06AB1234');

        // Gecersiz girdiler.
        $this->createSubscription($customer, '34ABC123', 'day', ['customer_email' => 'yok@example.com'])
            ->assertStatus(422)->assertJsonValidationErrors('customer_email');
        $this->createSubscription($customer, '06AB1234')
            ->assertStatus(422)->assertJsonValidationErrors('plate');
        $this->createSubscription($customer, 'plaka-degil')
            ->assertStatus(422)->assertJsonValidationErrors('plate');
        $this->createSubscription($customer, '34ABC123', 'year')
            ->assertStatus(422)->assertJsonValidationErrors('period');
        $this->createSubscription($customer, '34ABC123', 'day', ['payment_method' => 'havale'])
            ->assertStatus(422)->assertJsonValidationErrors('payment_method');
        $this->createSubscription($customer, '34ABC123', 'day', ['starts_at' => $this->iso(now()->copy()->subHour())])
            ->assertStatus(422)->assertJsonValidationErrors('starts_at');
        $this->createSubscription($customer, '34ABC123', 'day', ['starts_at' => $this->iso(now()->copy()->addDays(91))])
            ->assertStatus(422)->assertJsonValidationErrors('starts_at');
        $this->createSubscription($customer, '34ABC123', 'day', ['spot_id' => $this->spotA->id])
            ->assertStatus(422)->assertJsonValidationErrors('spot_id');

        $this->assertDatabaseCount('subscriptions', 0);

        // Tarifede abonelik fiyati yoksa o donem satilamaz.
        Tariff::forceCreate([
            'business_id' => $this->business->id,
            'parking_lot_id' => $this->lot->id,
            'pricing_model' => 'hourly',
            'hourly_rate_kurus' => 6000,
            'free_minutes' => 0,
            'subscription_daily_kurus' => 10000,
            'subscription_weekly_kurus' => null,
            'subscription_monthly_kurus' => null,
            'effective_from' => now()->copy()->subMinutes(2),
        ]);

        $this->createSubscription($customer, '34ABC123', 'week')
            ->assertStatus(422)->assertJsonValidationErrors('period');

        // Ayni plakanin ayni donemde ikinci aboneligi olmaz (plakayi baska musteri de kaydetmis olsa bile).
        $first = $this->createSubscription($customer, '34ABC123', 'day')->assertCreated()->json('data');

        $this->createSubscription($customer, '34ABC123', 'day')
            ->assertStatus(422)->assertJsonValidationErrors('plate');

        [$twin] = $this->customerWithVehicle('34ABC123');
        $this->createSubscription($twin, '34ABC123', 'day')
            ->assertStatus(422)->assertJsonValidationErrors('plate');

        // Ardisik donem serbesttir.
        $this->createSubscription($customer, '34ABC123', 'day', ['starts_at' => $first['ends_at']])->assertCreated();

        // Abonelik satilmayan veya aktif olmayan otopark.
        $this->lot->forceFill(['subscription_model' => null])->save();
        $this->createSubscription($other, '06AB1234')
            ->assertStatus(409)->assertJsonPath('code', 'subscriptions_disabled');

        $this->lot->forceFill(['subscription_model' => 'general', 'status' => 'inactive'])->save();
        $this->createSubscription($other, '06AB1234')
            ->assertStatus(409)->assertJsonPath('code', 'lot_unavailable');

        $this->assertDatabaseCount('subscriptions', 2);
    }

    public function test_fixed_spot_subscriptions_reserve_the_spot(): void
    {
        $this->lot->forceFill(['subscription_model' => 'fixed_spot'])->save();

        $lot2 = $this->business->parkingLots()->create(['name' => 'Ikinci']);
        $foreign = $this->makeSpot($lot2, 'B01');
        $this->makeSpot($this->lot, 'A03', 'out_of_service');
        $outOfService = ParkingSpot::where('code', 'A03')->first();

        [$c1] = $this->customerWithVehicle('34ABC123');
        [$c2] = $this->customerWithVehicle('06AB1234');
        [$c3, $v3] = $this->customerWithVehicle('35DE4567');
        $this->reservation($this->lot, $this->spotB, $c3, $v3, now()->copy()->addHours(5), now()->copy()->addHours(7));

        // Yer secimi zorunlu; baska otoparkin yeri, hizmet disi yer ve yerinde rezervasyon olan yer atanamaz.
        $this->createSubscription($c1, '34ABC123')
            ->assertStatus(422)->assertJsonValidationErrors('spot_id');
        $this->createSubscription($c1, '34ABC123', 'day', ['spot_id' => $foreign->id])
            ->assertStatus(422)->assertJsonValidationErrors('spot_id');
        $this->createSubscription($c1, '34ABC123', 'day', ['spot_id' => $outOfService->id])
            ->assertStatus(409)->assertJsonPath('code', 'spot_unavailable');
        $this->createSubscription($c2, '06AB1234', 'day', ['spot_id' => $this->spotB->id])
            ->assertStatus(409)
            ->assertJsonPath('code', 'spot_has_reservations')
            ->assertJsonPath('affected_reservations', 1);

        $this->createSubscription($c1, '34ABC123', 'day', ['spot_id' => $this->spotA->id])
            ->assertCreated()
            ->assertJsonPath('data.parking_spot.code', 'A01');

        // Ayni yer ayni donemde baska aboneye verilemez; ardisik donem serbesttir.
        $this->createSubscription($c2, '06AB1234', 'day', ['spot_id' => $this->spotA->id])
            ->assertStatus(409)->assertJsonPath('code', 'spot_taken');

        $first = Subscription::withoutGlobalScopes()->firstOrFail();
        $this->createSubscription($c2, '06AB1234', 'day', [
            'spot_id' => $this->spotA->id,
            'starts_at' => $this->iso($first->ends_at),
        ])->assertCreated();

        // Atanan yer rezervasyona kapanir: uygunlukta musait degil, hold reddedilir.
        $from = now()->copy()->addHour();
        $to = $from->copy()->addHours(2);

        Sanctum::actingAs($c3);
        $availability = $this->getJson(
            "/api/v1/lots/{$this->lot->id}/availability?starts_at={$this->iso($from)}&ends_at={$this->iso($to)}"
        )->assertOk();

        $spots = collect($availability->json('spots'))->keyBy('code');
        $this->assertFalse($spots['A01']['available']);
        $this->assertTrue($spots['A02']['available']);
        $this->assertFalse($spots['A03']['available']);

        $this->holdAs($c3, $v3, $this->spotA, $from, $to)
            ->assertStatus(409)->assertJsonPath('code', 'spot_unavailable');

        // Rezervasyonsuz giriste de atanmis yer verilmez.
        Sanctum::actingAs($this->gate);
        $codes = collect($this->getJson($this->lotUrl('walk-in/spots'))->assertOk()->json('spots'))->pluck('code')->all();
        $this->assertNotContains('A01', $codes);
        $this->assertContains('A02', $codes);

        $this->enterWalkIn('06ZZ999', $this->spotA)
            ->assertStatus(409)->assertJsonPath('code', 'spot_assigned');
    }

    public function test_reservation_extension_cannot_run_into_a_fixed_spot_subscription(): void
    {
        $this->lot->forceFill(['subscription_model' => 'fixed_spot'])->save();

        [$owner, $ownerVehicle] = $this->customerWithVehicle('34ABC123');
        [$subscriber] = $this->customerWithVehicle('06AB1234');

        $base = now()->copy()->startOfMinute();
        $reservation = $this->reservation(
            $this->lot, $this->spotB, $owner, $ownerVehicle,
            $base->copy()->addHour(), $base->copy()->addHours(3)
        );

        $this->createSubscription($subscriber, '06AB1234', 'day', [
            'spot_id' => $this->spotB->id,
            'starts_at' => $this->iso($base->copy()->addHours(4)),
        ])->assertCreated();

        Sanctum::actingAs($owner);
        $url = "/api/v1/reservations/{$reservation->id}/extend";

        $this->postJson($url, ['extra_minutes' => 120])
            ->assertStatus(409)
            ->assertJsonPath('code', 'extension_conflict')
            ->assertJsonPath('reason', 'spot_subscription')
            ->assertJsonPath('max_extra_minutes', 60);

        // Abonelik baslayana kadar uzatilabilir.
        $this->postJson($url, ['extra_minutes' => 60])->assertOk();
    }

    public function test_cancellation(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $id = $this->createSubscription($customer, '34ABC123')->assertCreated()->json('data.id');
        $expired = $this->insertSubscription(
            $this->lot, $customer, $vehicle, now()->copy()->subDays(3), now()->copy()->subDay()
        );

        $url = $this->lotUrl("subscriptions/{$id}/cancel");

        Sanctum::actingAs($this->gate);
        $this->postJson($url, ['reason' => 'x'])->assertStatus(403);

        Sanctum::actingAs($this->admin);
        $this->postJson($url, [])->assertStatus(422)->assertJsonValidationErrors('reason');

        $this->postJson($url, ['reason' => 'Musteri vazgecti'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancel_reason', 'Musteri vazgecti');

        $this->postJson($url, ['reason' => 'Tekrar'])
            ->assertStatus(409)->assertJsonPath('code', 'already_cancelled');

        // Sona ermis abonelik iptal edilemez; kayitlar silinmez.
        $this->postJson($this->lotUrl("subscriptions/{$expired->id}/cancel"), ['reason' => 'Gec'])
            ->assertStatus(409)->assertJsonPath('code', 'subscription_expired');

        $this->assertDatabaseHas('subscriptions', ['id' => $id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'subscription.cancelled', 'user_id' => $this->admin->id]);

        // Iptalden sonra ayni plaka yeniden abone olabilir.
        $this->createSubscription($customer, '34ABC123')->assertCreated();
    }

    public function test_listing_and_status_filters(): void
    {
        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');
        [$c3, $v3] = $this->customerWithVehicle('35DE4567');
        [$c4, $v4] = $this->customerWithVehicle('06KL789');

        $active = $this->insertSubscription($this->lot, $c1, $v1, now()->copy()->subHour(), now()->copy()->addDays(10));
        $soon = $this->insertSubscription($this->lot, $c2, $v2, now()->copy()->subDay(), now()->copy()->addDays(2));
        $upcoming = $this->insertSubscription($this->lot, $c3, $v3, now()->copy()->addDay(), now()->copy()->addDays(2));
        $expired = $this->insertSubscription($this->lot, $c4, $v4, now()->copy()->subDays(5), now()->copy()->subDay());
        $cancelled = $this->insertSubscription(
            $this->lot, $c1, $v1, now()->copy()->subDay(), now()->copy()->addDays(5), null, now()->copy()->subHour()
        );

        Sanctum::actingAs($this->admin);

        $ids = fn (string $query) => collect($this->getJson($this->lotUrl('subscriptions').$query)->assertOk()->json('data'))
            ->pluck('id')->sort()->values()->all();

        $this->assertSame(
            collect([$active->id, $soon->id, $upcoming->id, $expired->id, $cancelled->id])->sort()->values()->all(),
            $ids('')
        );
        $this->assertSame(collect([$active->id, $soon->id])->sort()->values()->all(), $ids('?status=active'));
        $this->assertSame([$soon->id], $ids('?status=expiring_soon'));
        $this->assertSame([$upcoming->id], $ids('?status=upcoming'));
        $this->assertSame([$expired->id], $ids('?status=expired'));
        $this->assertSame([$cancelled->id], $ids('?status=cancelled'));
        $this->assertSame(
            collect([$active->id, $cancelled->id])->sort()->values()->all(),
            $ids('?plate='.urlencode('34 abc 123'))
        );

        $this->getJson($this->lotUrl('subscriptions').'?status=bilinmeyen')->assertStatus(422);
        $this->getJson($this->lotUrl('subscriptions').'?status=expiring_soon')
            ->assertJsonPath('data.0.expiring_soon', true);

        // Musteri yalnizca kendi kayitlarini gorur; baskasinin kaydi 404.
        Sanctum::actingAs($c1);
        $this->getJson('/api/v1/subscriptions')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/subscriptions?status=active')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/subscriptions/{$active->id}")->assertOk()->assertJsonPath('data.id', $active->id);
        $this->getJson("/api/v1/subscriptions/{$soon->id}")->assertStatus(404);

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/subscriptions')->assertStatus(403);
    }

    public function test_access_rules(): void
    {
        [$customer] = $this->customerWithVehicle('34ABC123');
        $outsider = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B'));
        $platform = $this->makeUser(UserRole::PlatformAdmin);

        $payload = [
            'customer_email' => $customer->email,
            'plate' => '34ABC123',
            'period' => 'day',
            'payment_method' => 'cash',
        ];

        $this->postJson($this->lotUrl('subscriptions'), $payload)->assertStatus(401);

        foreach ([$this->gate, $customer, $platform] as $denied) {
            Sanctum::actingAs($denied);
            $this->postJson($this->lotUrl('subscriptions'), $payload)->assertStatus(403);
            $this->getJson($this->lotUrl('subscriptions'))->assertStatus(403);
        }

        Sanctum::actingAs($outsider);
        $this->postJson($this->lotUrl('subscriptions'), $payload)->assertStatus(404);
        $this->getJson($this->lotUrl('subscriptions'))->assertStatus(404);

        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_a_vehicle_with_a_live_subscription_cannot_be_deleted(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $id = $this->createSubscription($customer, '34ABC123')->assertCreated()->json('data.id');

        Sanctum::actingAs($customer);
        $this->deleteJson("/api/v1/vehicles/{$vehicle->id}")
            ->assertStatus(409)->assertJsonPath('code', 'vehicle_in_use');

        Sanctum::actingAs($this->admin);
        $this->postJson($this->lotUrl("subscriptions/{$id}/cancel"), ['reason' => 'Iptal'])->assertOk();

        Sanctum::actingAs($customer);
        $this->deleteJson("/api/v1/vehicles/{$vehicle->id}")->assertNoContent();

        // Gecmis abonelikte plaka silinen arac icin de gorunur kalir.
        $this->getJson('/api/v1/subscriptions')->assertOk()->assertJsonPath('data.0.plate', '34ABC123');
    }
}
