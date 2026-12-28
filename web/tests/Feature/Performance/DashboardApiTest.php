<?php

namespace Tests\Feature\Performance;

use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsReports;
use Tests\TestCase;

/** Panel tek istekte gelir ama sayıları raporların kendisiyle birebir aynıdır. */
class DashboardApiTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSubscriptionWorld('general');
    }

    private function seedToday(): void
    {
        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');

        [$start, $end] = $this->window(0);

        $this->reservation($this->lot, $this->spotA, $c1, $v1, $start, $end, 'confirmed');
        $this->reservation($this->lot, $this->spotB, $c2, $v2, $start, $end, 'confirmed');
    }

    public function test_the_dashboard_matches_the_individual_reports(): void
    {
        $this->seedToday();
        Sanctum::actingAs($this->admin);

        $today = $this->istanbulDate(0);
        $dash = $this->getJson('/api/v1/dashboard')->assertOk()->json();

        $this->assertEqualsCanonicalizing(
            collect($this->getJson('/api/v1/reports')->json('data'))->pluck('key')->all(),
            $dash['allowed']
        );

        $occupancy = $this->getJson('/api/v1/reports/occupancy')->json();
        $this->assertSame($occupancy['summary'], $dash['occupancy']['summary']);
        $this->assertSame($occupancy['data'], $dash['occupancy']['lots']);

        $entries = $this->getJson("/api/v1/reports/entries-exits?date_from={$today}&date_to={$today}&per_page=1")->json();
        $this->assertSame($entries['summary'], $dash['entries']);

        $reservations = $this->getJson("/api/v1/reports/reservations?date_from={$today}&date_to={$today}&per_page=8")->json();
        $this->assertSame($reservations['summary'], $dash['reservations']['summary']);
        $this->assertSame($reservations['data'], $dash['reservations']['rows']);
        $this->assertGreaterThanOrEqual(2, count($dash['reservations']['rows']), 'Bugünkü iki rezervasyon görünmeli.');

        $this->assertCount(7, $dash['revenue']['week']);
        $this->assertSame($today, end($dash['revenue']['week'])['date']);

        foreach ($dash['revenue']['week'] as $entry) {
            $revenue = $this->getJson("/api/v1/reports/revenue?date_from={$entry['date']}&date_to={$entry['date']}&per_page=1")->json();

            $this->assertSame($revenue['summary']['collected_kurus'], $entry['total'], "{$entry['date']} geliri");
        }

        $expiring = $this->getJson('/api/v1/reports/subscriptions?status=expiring_soon&date_from='.$this->istanbulDate(-30).'&date_to='.$this->istanbulDate(30).'&per_page=1')->json();
        $this->assertSame($expiring['meta']['total'], $dash['expiring']);
    }

    public function test_staff_only_gets_the_parts_their_permissions_allow(): void
    {
        $this->seedToday();

        foreach ([$this->gate, $this->makeUser(UserRole::Staff, $this->business)] as $staff) {
            Sanctum::actingAs($staff);

            $allowed = collect($this->getJson('/api/v1/reports')->json('data'))->pluck('key')->all();
            $dash = $this->getJson('/api/v1/dashboard')->assertOk()->json();

            $this->assertEqualsCanonicalizing($allowed, $dash['allowed']);

            $parts = ['occupancy' => 'occupancy', 'entries-exits' => 'entries', 'reservations' => 'reservations', 'revenue' => 'revenue', 'subscriptions' => 'expiring'];

            foreach ($parts as $report => $key) {
                $this->assertSame(in_array($report, $allowed, true), array_key_exists($key, $dash), "{$report} parçası yetkiyle uyumlu olmalı");
            }
        }
    }

    public function test_the_dashboard_is_one_request_with_a_bounded_number_of_queries(): void
    {
        $this->seedToday();
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/dashboard')->assertOk(); // ısınma

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->getJson('/api/v1/dashboard')->assertOk();

        $queries = count(DB::getQueryLog());

        DB::disableQueryLog();

        $this->assertLessThan(60, $queries, "Panel {$queries} sorgu attı; beklenenden çok.");
    }
}
