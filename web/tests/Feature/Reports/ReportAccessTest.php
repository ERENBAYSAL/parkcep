<?php

namespace Tests\Feature\Reports;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsReports;
use Tests\TestCase;

class ReportAccessTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSubscriptionWorld('general');
    }

    public function test_the_report_list_follows_permissions(): void
    {
        $revenueOnly = $this->staffAt($this->lot, [StaffPermission::ViewRevenueReports]);
        $both = $this->staffAt($this->lot, [StaffPermission::VehicleEntryExit, StaffPermission::ViewRevenueReports]);
        $customer = $this->makeUser(UserRole::Customer);
        $platform = $this->makeUser(UserRole::PlatformAdmin);

        $this->getJson('/api/v1/reports')->assertStatus(401);

        $keys = function ($user) {
            Sanctum::actingAs($user);

            return collect($this->getJson('/api/v1/reports')->assertOk()->json('data'))->pluck('key')->sort()->values()->all();
        };

        $this->assertSame(
            ['entries-exits', 'occupancy', 'reservations', 'revenue', 'staff-activity', 'subscriptions'],
            $keys($this->admin)
        );
        $this->assertSame(['entries-exits', 'occupancy', 'reservations'], $keys($this->gate));
        $this->assertSame(['revenue'], $keys($revenueOnly));
        $this->assertSame(['entries-exits', 'occupancy', 'reservations', 'revenue'], $keys($both));

        foreach ([$customer, $platform] as $denied) {
            Sanctum::actingAs($denied);
            $this->getJson('/api/v1/reports')->assertStatus(403);
            $this->report('occupancy')->assertStatus(403);
        }
    }

    public function test_each_report_enforces_its_own_permission_and_lot_scope(): void
    {
        $revenueOnly = $this->staffAt($this->lot, [StaffPermission::ViewRevenueReports]);
        $lot2 = $this->business->parkingLots()->create(['name' => 'Ikinci']);
        $otherBusiness = $this->makeBusiness('B');
        $otherLot = $otherBusiness->parkingLots()->create(['name' => 'B Otopark']);
        $outsider = $this->makeUser(UserRole::BusinessAdmin, $otherBusiness);

        // Giris-cikis ve odeme izinli kapi personeli: gelir, abonelik ve personel raporlarini goremez.
        Sanctum::actingAs($this->gate);
        $this->report('occupancy')->assertOk();
        $this->report('entries-exits', $this->wide())->assertOk();
        $this->report('reservations', $this->wide())->assertOk();
        $this->report('revenue', $this->wide())->assertStatus(403);
        $this->report('subscriptions', $this->wide())->assertStatus(403);
        $this->report('staff-activity', $this->wide())->assertStatus(403);

        // Atanmadigi otopark: 403. Baska isletmenin otoparki: 404.
        $this->report('occupancy', ['parking_lot_id' => $lot2->id])->assertStatus(403);
        $this->report('occupancy', ['parking_lot_id' => $otherLot->id])->assertStatus(404);
        $this->report('occupancy', ['parking_lot_id' => 999999])->assertStatus(404);

        // Yalnizca gelir izni olan personel gelir raporunu gorur, digerlerini goremez.
        Sanctum::actingAs($revenueOnly);
        $this->report('revenue', $this->wide())->assertOk();
        $this->report('occupancy')->assertStatus(403);
        $this->report('reservations', $this->wide())->assertStatus(403);

        // Yonetici her seyi gorur; baska isletmenin yoneticisi bu isletmenin otoparkini goremez.
        Sanctum::actingAs($this->admin);
        foreach (['occupancy', 'revenue', 'entries-exits', 'subscriptions', 'staff-activity', 'reservations'] as $key) {
            $this->report($key, $this->wide())->assertOk();
        }
        $this->report('occupancy', ['parking_lot_id' => $lot2->id])->assertOk();
        $this->report('occupancy', ['parking_lot_id' => $otherLot->id])->assertStatus(404);
        $this->report('bilinmeyen-rapor')->assertStatus(404);

        Sanctum::actingAs($outsider);
        $this->report('occupancy', ['parking_lot_id' => $this->lot->id])->assertStatus(404);
    }

    public function test_filter_validation(): void
    {
        Sanctum::actingAs($this->admin);

        $this->report('reservations', ['date_from' => '18-10-2026'])
            ->assertStatus(422)->assertJsonValidationErrors('date_from');
        $this->report('reservations', ['date_from' => $this->istanbulDate(3), 'date_to' => $this->istanbulDate(1)])
            ->assertStatus(422)->assertJsonValidationErrors('date_to');
        $this->report('reservations', ['date_from' => $this->istanbulDate(-400), 'date_to' => $this->istanbulDate(0)])
            ->assertStatus(422)->assertJsonValidationErrors('date_from');
        $this->report('reservations', ['status' => 'held'])
            ->assertStatus(422)->assertJsonValidationErrors('status');
        $this->report('reservations', ['per_page' => 500])
            ->assertStatus(422)->assertJsonValidationErrors('per_page');
        $this->report('occupancy', ['status' => 'active'])
            ->assertStatus(422)->assertJsonValidationErrors('status');
        $this->report('reservations', ['parking_lot_id' => 'abc'])
            ->assertStatus(422)->assertJsonValidationErrors('parking_lot_id');

        // Sinir degeri: tam 366 gun kabul edilir.
        $this->report('reservations', ['date_from' => $this->istanbulDate(-365), 'date_to' => $this->istanbulDate(0)])
            ->assertOk();
    }

    public function test_the_occupancy_report_and_the_capacity_endpoint_agree(): void
    {
        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');

        $this->makeSpot($this->lot, 'A03', 'occupied');
        $this->makeSpot($this->lot, 'A04', 'out_of_service');
        $soon = $this->makeSpot($this->lot, 'A05');
        $subscribed = $this->makeSpot($this->lot, 'A06');
        $later = $this->makeSpot($this->lot, 'A07');

        // 60 dakika icinde baslayan rezervasyon -> rezerve. 5 saat sonrakine kadar yer hala bos.
        $this->reservation($this->lot, $soon, $c1, $v1, now()->copy()->addMinutes(30), now()->copy()->addMinutes(150));
        $this->reservation($this->lot, $later, $c1, $v1, now()->copy()->addHours(5), now()->copy()->addHours(7));
        // Iptal edilmis rezervasyon yeri tutmaz.
        $this->reservation($this->lot, $this->spotA, $c2, $v2, now()->copy()->addMinutes(10), now()->copy()->addMinutes(90), 'cancelled');
        // Su an gecerli sabit yer aboneligi -> rezerve.
        $this->insertSubscription($this->lot, $c2, $v2, now()->copy()->subHour(), now()->copy()->addDay(), $subscribed);

        Sanctum::actingAs($this->admin);

        $expected = ['total' => 7, 'available' => 3, 'reserved' => 2, 'occupied' => 1, 'out_of_service' => 1, 'usable' => 6];

        $this->report('occupancy')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.lot', 'Merkez')
            ->assertJsonPath('data.0.total', 7)
            ->assertJsonPath('data.0.available', 3)
            ->assertJsonPath('data.0.reserved', 2)
            ->assertJsonPath('data.0.occupied', 1)
            ->assertJsonPath('data.0.out_of_service', 1)
            ->assertJsonPath('data.0.usable', 6)
            ->assertJsonPath('summary.lots', 1)
            ->assertJsonPath('summary.total', 7)
            ->assertJsonPath('summary.usable', 6)
            ->assertJsonPath('filters.date_from', null);

        // Kapasite ucu ayni sayilari verir.
        $this->getJson($this->lotUrl('capacity'))
            ->assertOk()
            ->assertJsonPath('total_capacity', $expected['total'])
            ->assertJsonPath('counts.available', $expected['available'])
            ->assertJsonPath('counts.reserved', $expected['reserved'])
            ->assertJsonPath('counts.occupied', $expected['occupied'])
            ->assertJsonPath('counts.out_of_service', $expected['out_of_service'])
            ->assertJsonPath('usable_capacity', $expected['usable']);
    }

    public function test_reports_never_leak_across_businesses_or_lots(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        [$start, $end] = $this->window(1);

        $lot2 = $this->business->parkingLots()->create(['name' => 'Ikinci']);
        $spot2 = $this->makeSpot($lot2, 'B01');

        $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $end);
        $this->reservation($lot2, $spot2, $customer, $vehicle, $start->copy()->addDay(), $end->copy()->addDay());

        $outsider = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B'));
        $staff2 = $this->staffAt($lot2, [StaffPermission::VehicleEntryExit]);

        // Yonetici iki otoparkin da rezervasyonlarini gorur.
        Sanctum::actingAs($this->admin);
        $this->report('reservations', $this->wide())->assertOk()->assertJsonPath('meta.total', 2);

        // Personel yalnizca atandigi otoparkin verisini gorur.
        Sanctum::actingAs($this->gate);
        $this->report('reservations', $this->wide())->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.lot', 'Merkez');

        Sanctum::actingAs($staff2);
        $this->report('reservations', $this->wide())->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.lot', 'Ikinci');
        $this->report('occupancy')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.lot', 'Ikinci');

        // Baska isletmenin yoneticisi hicbir sey gormez.
        Sanctum::actingAs($outsider);
        $this->report('reservations', $this->wide())->assertOk()->assertJsonPath('meta.total', 0);
        $this->report('occupancy')->assertOk()->assertJsonPath('meta.total', 0)->assertJsonPath('summary.total', 0);
        $this->report('staff-activity', $this->wide())->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_day_boundaries_follow_istanbul_time(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();

        // 21:30 UTC = ertesi gun 00:30 Istanbul.
        $start = now()->copy()->addDays(3)->setTime(21, 30);
        $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $start->copy()->addHours(2));

        $utcDay = $start->toDateString();
        $istanbulDay = $start->copy()->setTimezone('Europe/Istanbul')->toDateString();

        $this->assertNotSame($utcDay, $istanbulDay);

        Sanctum::actingAs($this->admin);

        $this->report('reservations', ['date_from' => $utcDay, 'date_to' => $utcDay])
            ->assertOk()->assertJsonPath('meta.total', 0);
        $this->report('reservations', ['date_from' => $istanbulDay, 'date_to' => $istanbulDay])
            ->assertOk()->assertJsonPath('meta.total', 1);
    }
}
