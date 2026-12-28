<?php

namespace Tests\Feature\Reports;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsReports;
use Tests\TestCase;

class ReportDataTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSubscriptionWorld('general');
    }

    public function test_the_entries_exits_report(): void
    {
        $lot2 = $this->business->parkingLots()->create(['name' => 'Ikinci']);

        $a = $this->enterWalkIn('34ABC123', $this->spotA)->assertCreated()->json('data.id');
        $this->enterWalkIn('06AB1234', $this->spotB)->assertCreated();

        $this->travel(75)->minutes();

        Sanctum::actingAs($this->gate);
        $this->checkoutSession($a)->assertOk();
        $this->payFor($a)->assertCreated();
        $this->exitSession($a)->assertOk();

        Sanctum::actingAs($this->admin);

        $response = $this->report('entries-exits', $this->wide())
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.completed', 1)
            ->assertJsonPath('summary.active', 1)
            ->assertJsonPath('summary.fee_kurus', 7500)
            ->assertJsonPath('summary.avg_duration_seconds', 4500);

        $rows = collect($response->json('data'))->keyBy('plate');

        $this->assertSame('completed', $rows['34ABC123']['status']);
        $this->assertSame(7500, $rows['34ABC123']['fee_kurus']);
        $this->assertSame(4500, $rows['34ABC123']['duration_seconds']);
        $this->assertSame('walk_in', $rows['34ABC123']['source']);
        $this->assertSame('A01', $rows['34ABC123']['spot']);
        $this->assertSame('Merkez', $rows['34ABC123']['lot']);
        $this->assertNotNull($rows['34ABC123']['exit_at']);

        $this->assertSame('active', $rows['06AB1234']['status']);
        $this->assertNull($rows['06AB1234']['fee_kurus']);
        $this->assertNull($rows['06AB1234']['duration_seconds']);
        $this->assertNull($rows['06AB1234']['exit_at']);

        // Filtreler.
        $this->report('entries-exits', $this->wide(['status' => 'active']))
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('summary.total', 1);
        $this->report('entries-exits', $this->wide(['parking_lot_id' => $lot2->id]))
            ->assertOk()->assertJsonPath('meta.total', 0);
        $this->report('entries-exits', ['date_from' => $this->istanbulDate(3), 'date_to' => $this->istanbulDate(4)])
            ->assertOk()->assertJsonPath('meta.total', 0)->assertJsonPath('summary.fee_kurus', 0);

        // Sayfalama.
        $this->report('entries-exits', $this->wide(['per_page' => 1]))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 2)->assertJsonPath('meta.last_page', 2);
    }

    public function test_the_revenue_report_excludes_pending_and_cancelled_from_collections(): void
    {
        $spotC = $this->makeSpot($this->lot, 'A03');
        $spotD = $this->makeSpot($this->lot, 'A04');
        [$subA] = $this->customerWithVehicle('35DE4567');
        [$subB] = $this->customerWithVehicle('06KL789');

        $s1 = $this->enterWalkIn('34ABC123', $this->spotA)->assertCreated()->json('data.id');
        $s2 = $this->enterWalkIn('06AB1234', $this->spotB)->assertCreated()->json('data.id');
        $s3 = $this->enterWalkIn('07AB123', $spotC)->assertCreated()->json('data.id');
        $s4 = $this->enterWalkIn('16AB123', $spotD)->assertCreated()->json('data.id');

        $this->travel(60)->minutes();

        Sanctum::actingAs($this->gate);

        foreach ([$s1, $s2, $s3, $s4] as $id) {
            $this->checkoutSession($id)->assertOk();
        }

        $this->payFor($s1, 'cash')->assertCreated();
        $this->payFor($s2, 'card')->assertCreated();
        $this->payFor($s3, 'cash', 'pending')->assertCreated();
        $cancelledPayment = $this->payFor($s4, 'card')->assertCreated()->json('data.id');

        Sanctum::actingAs($this->admin);
        $this->postJson($this->lotUrl("payments/{$cancelledPayment}/cancel"), ['reason' => 'Yanlis kayit'])->assertOk();

        $this->createSubscription($subA, '35DE4567', 'day')->assertCreated();
        $cancelledSale = $this->createSubscription($subB, '06KL789', 'day')->assertCreated()->json('data.id');
        $this->postJson($this->lotUrl("subscriptions/{$cancelledSale}/cancel"), ['reason' => 'Vazgecti'])->assertOk();

        $response = $this->report('revenue', $this->wide())
            ->assertOk()
            ->assertJsonPath('meta.total', 6)
            ->assertJsonPath('summary.collected_kurus', 22000)
            ->assertJsonPath('summary.parking_collected_kurus', 12000)
            ->assertJsonPath('summary.subscription_collected_kurus', 10000)
            ->assertJsonPath('summary.cash_kurus', 16000)
            ->assertJsonPath('summary.card_kurus', 6000)
            ->assertJsonPath('summary.pending_kurus', 6000)
            ->assertJsonPath('summary.cancelled_payments_kurus', 6000)
            ->assertJsonPath('summary.cancelled_subscription_sales_kurus', 10000);

        // Ozet, satirlarla tutarlidir: odendi satirlarin toplami tahsilata esittir.
        $rows = collect($response->json('data'));
        $this->assertSame(22000, (int) $rows->where('status', 'paid')->sum('amount_kurus'));
        $this->assertSame(1, $rows->where('kind', 'subscription')->where('status', 'cancelled')->count());
        $this->assertSame(1, $rows->where('status', 'pending')->count());

        // Durum filtresi ve donem disi sonuc.
        $this->report('revenue', $this->wide(['status' => 'pending']))
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('summary.pending_kurus', 6000);
        $this->report('revenue', ['date_from' => $this->istanbulDate(3), 'date_to' => $this->istanbulDate(4)])
            ->assertOk()->assertJsonPath('meta.total', 0)->assertJsonPath('summary.collected_kurus', 0);

        // Gelir izni olan personel ayni sayilari gorur.
        $viewer = $this->staffAt($this->lot, [StaffPermission::ViewRevenueReports]);
        Sanctum::actingAs($viewer);
        $this->report('revenue', $this->wide())->assertOk()->assertJsonPath('summary.collected_kurus', 22000);
    }

    public function test_the_reservations_report(): void
    {
        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');
        [$start, $end] = $this->window(1);

        $lot2 = $this->business->parkingLots()->create(['name' => 'Ikinci']);
        $spot2 = $this->makeSpot($lot2, 'B01');

        foreach (['confirmed', 'in_progress', 'completed', 'cancelled', 'no_show'] as $status) {
            $this->reservation($this->lot, $this->spotA, $c1, $v1, $start, $end, $status);
        }

        // Onaylanmamis kilit ve suresi dolmus kilit rezervasyon sayilmaz.
        $this->reservation($this->lot, $this->spotB, $c1, $v1, $start, $end, 'held', now()->copy()->addMinutes(3));
        $this->reservation($this->lot, $this->spotB, $c1, $v1, $start, $end, 'expired');
        $this->reservation($lot2, $spot2, $c2, $v2, $start, $end, 'confirmed');

        Sanctum::actingAs($this->admin);

        $response = $this->report('reservations', $this->wide())
            ->assertOk()
            ->assertJsonPath('meta.total', 6)
            ->assertJsonPath('summary.total', 6)
            ->assertJsonPath('summary.confirmed', 2)
            ->assertJsonPath('summary.in_progress', 1)
            ->assertJsonPath('summary.completed', 1)
            ->assertJsonPath('summary.cancelled', 1)
            ->assertJsonPath('summary.no_show', 1);

        // Musterinin e-postasi isletmeye paylasilmaz.
        $this->assertStringNotContainsString($c1->email, $response->getContent());
        $this->assertStringNotContainsString($c2->email, $response->getContent());
        $this->assertContains($c1->name, collect($response->json('data'))->pluck('customer')->all());

        $this->report('reservations', $this->wide(['parking_lot_id' => $this->lot->id]))
            ->assertOk()->assertJsonPath('meta.total', 5)->assertJsonPath('summary.confirmed', 1);
        $this->report('reservations', $this->wide(['status' => 'cancelled']))
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('summary.cancelled', 1)->assertJsonPath('summary.total', 1);
        $this->report('reservations', ['date_from' => $this->istanbulDate(-9), 'date_to' => $this->istanbulDate(-5)])
            ->assertOk()->assertJsonPath('meta.total', 0);

        // Atanmis personel yalnizca kendi otoparkini gorur.
        Sanctum::actingAs($this->gate);
        $this->report('reservations', $this->wide())->assertOk()->assertJsonPath('meta.total', 5);
    }

    public function test_the_subscriptions_report(): void
    {
        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');
        [$c3, $v3] = $this->customerWithVehicle('35DE4567');
        [$c4, $v4] = $this->customerWithVehicle('06KL789');
        [$c5, $v5] = $this->customerWithVehicle('07AB123');
        [$c6, $v6] = $this->customerWithVehicle('16AB123');

        $this->insertSubscription($this->lot, $c1, $v1, now()->copy()->subHour(), now()->copy()->addDays(10));
        $this->insertSubscription($this->lot, $c2, $v2, now()->copy()->subDay(), now()->copy()->addDays(2));
        $this->insertSubscription($this->lot, $c3, $v3, now()->copy()->addDay(), now()->copy()->addDays(3));
        $this->insertSubscription($this->lot, $c4, $v4, now()->copy()->subDays(5), now()->copy()->subDay());
        $this->insertSubscription($this->lot, $c5, $v5, now()->copy()->subDay(), now()->copy()->addDays(5), null, now()->copy()->subHour());
        $this->insertSubscription($this->lot, $c6, $v6, now()->copy()->subDays(120), now()->copy()->subDays(100));

        $range = ['date_from' => $this->istanbulDate(-30), 'date_to' => $this->istanbulDate(5)];

        Sanctum::actingAs($this->admin);

        $response = $this->report('subscriptions', $range)
            ->assertOk()
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('summary.total', 5)
            ->assertJsonPath('summary.active', 2)
            ->assertJsonPath('summary.expiring_soon', 1)
            ->assertJsonPath('summary.upcoming', 1)
            ->assertJsonPath('summary.expired', 1)
            ->assertJsonPath('summary.cancelled', 1);

        $byPlate = collect($response->json('data'))->keyBy('plate');
        $this->assertSame('active', $byPlate['34ABC123']['status']);
        $this->assertFalse($byPlate['34ABC123']['expiring_soon']);
        $this->assertTrue($byPlate['06AB1234']['expiring_soon']);
        $this->assertSame('upcoming', $byPlate['35DE4567']['status']);
        $this->assertSame('expired', $byPlate['06KL789']['status']);
        $this->assertSame('cancelled', $byPlate['07AB123']['status']);

        $this->report('subscriptions', $range + ['status' => 'active'])->assertOk()->assertJsonPath('meta.total', 2);
        $this->report('subscriptions', $range + ['status' => 'expiring_soon'])->assertOk()->assertJsonPath('meta.total', 1);
        $this->report('subscriptions', $range + ['status' => 'cancelled'])->assertOk()->assertJsonPath('meta.total', 1);

        // Donemle ortusmeyen eski abonelik dar aralikta gorunmez, genis aralikta gorunur.
        $this->report('subscriptions', ['date_from' => $this->istanbulDate(-150), 'date_to' => $this->istanbulDate(5)])
            ->assertOk()->assertJsonPath('meta.total', 6)->assertJsonPath('summary.expired', 2);

        // Yalnizca yonetici: kapi personeli goremez.
        Sanctum::actingAs($this->gate);
        $this->report('subscriptions', $range)->assertStatus(403);
    }

    public function test_the_staff_activity_report(): void
    {
        $other = $this->staffAt($this->lot, [StaffPermission::VehicleEntryExit]);
        $ghost = $this->makeUser(UserRole::Staff, $this->makeBusiness('B'));

        $a = $this->enterWalkIn('34ABC123', $this->spotA)->assertCreated()->json('data.id');
        $b = $this->enterWalkIn('06AB1234', $this->spotB)->assertCreated()->json('data.id');

        $this->travel(75)->minutes();

        Sanctum::actingAs($this->gate);
        $this->checkoutSession($a)->assertOk();
        $this->payFor($a, 'cash')->assertCreated();
        $this->exitSession($a)->assertOk();
        $this->checkoutSession($b)->assertOk();
        $paymentB = $this->payFor($b, 'card')->assertCreated()->json('data.id');

        Sanctum::actingAs($this->admin);
        $this->postJson($this->lotUrl("payments/{$paymentB}/cancel"), ['reason' => 'Yanlis'])->assertOk();

        $response = $this->report('staff-activity', $this->wide())->assertOk();
        $rows = collect($response->json('data'))->keyBy('name');

        $this->assertSame(2, $rows[$this->gate->name]['entries_count']);
        $this->assertSame(1, $rows[$this->gate->name]['exits_count']);
        $this->assertSame(1, $rows[$this->gate->name]['payments_count']);
        $this->assertSame(7500, $rows[$this->gate->name]['payments_kurus']);
        $this->assertSame(0, $rows[$this->gate->name]['payments_cancelled_count']);

        $this->assertSame(0, $rows[$this->admin->name]['entries_count']);
        $this->assertSame(1, $rows[$this->admin->name]['payments_cancelled_count']);

        // Hareketi olmayan personel de sifirlarla listelenir; baska isletmenin personeli listelenmez.
        $this->assertSame(0, $rows[$other->name]['entries_count']);
        $this->assertFalse($rows->has($ghost->name));

        $response
            ->assertJsonPath('summary.entries_count', 2)
            ->assertJsonPath('summary.exits_count', 1)
            ->assertJsonPath('summary.payments_count', 1)
            ->assertJsonPath('summary.payments_kurus', 7500)
            ->assertJsonPath('summary.payments_cancelled_count', 1);

        // Donem disinda hicbir hareket yok.
        $this->report('staff-activity', ['date_from' => $this->istanbulDate(3), 'date_to' => $this->istanbulDate(4)])
            ->assertOk()->assertJsonPath('summary.entries_count', 0)->assertJsonPath('summary.payments_kurus', 0);

        Sanctum::actingAs($this->gate);
        $this->report('staff-activity', $this->wide())->assertStatus(403);
    }
}
