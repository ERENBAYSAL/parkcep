<?php

namespace Tests\Feature\Console;

use App\Models\ParkingSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DemoRevenueTest extends TestCase
{
    use RefreshDatabase;

    private function loadDemo(): void
    {
        $this->artisan('park:seed-demo')->expectsQuestion('Demo hesapları için parola', 'Demo-Parola-123')->assertSuccessful();
    }

    public function test_it_requires_the_demo_data_first(): void
    {
        $this->artisan('park:demo-revenue')->assertFailed();
    }

    public function test_it_fills_the_last_seven_days_with_revenue_once(): void
    {
        $this->loadDemo();

        $before = ParkingSession::withoutGlobalScopes()->count();

        $this->artisan('park:demo-revenue')->assertSuccessful();

        $added = ParkingSession::withoutGlobalScopes()->count() - $before;
        $this->assertGreaterThan(30, $added);

        Sanctum::actingAs(User::where('email', 'yonetici@demo.test')->firstOrFail());

        $from = now('Europe/Istanbul')->subDays(6)->format('Y-m-d');
        $to = now('Europe/Istanbul')->format('Y-m-d');

        $report = $this->getJson("/api/v1/reports/revenue?date_from={$from}&date_to={$to}")->assertOk();

        $this->assertGreaterThan(0, $report->json('summary.collected_kurus'));

        // Grafik icin gunluk toplamlar: son 7 gunun cogunda gelir olmali.
        $daysWithRevenue = 0;

        for ($offset = 6; $offset >= 0; $offset--) {
            $day = now('Europe/Istanbul')->subDays($offset)->format('Y-m-d');
            $daily = $this->getJson("/api/v1/reports/revenue?date_from={$day}&date_to={$day}&per_page=1")->assertOk();

            if ($daily->json('summary.collected_kurus') > 0) {
                $daysWithRevenue++;
            }
        }

        $this->assertGreaterThanOrEqual(6, $daysWithRevenue);

        // Ikinci calistirma reddedilir; --force ile eklenir.
        $this->artisan('park:demo-revenue')->assertFailed();
        $this->artisan('park:demo-revenue', ['--force' => true])->assertSuccessful();
    }
}
