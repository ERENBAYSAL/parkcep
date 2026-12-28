<?php

namespace Tests\Feature\Console;

use App\Models\Business;
use App\Models\ParkingLot;
use App\Models\ParkingSession;
use App\Models\ParkingSpot;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SeedDemoTest extends TestCase
{
    use RefreshDatabase;

    private const QUESTION = 'Demo hesapları için parola';

    private function seedDemo(): void
    {
        $this->artisan('park:seed-demo')
            ->expectsQuestion(self::QUESTION, 'Demo-Parola-123')
            ->assertSuccessful();
    }

    public function test_it_creates_a_realistic_demo_business(): void
    {
        $this->seedDemo();

        $business = Business::where('slug', 'demo-otopark')->firstOrFail();

        $this->assertSame(2, ParkingLot::withoutGlobalScopes()->where('business_id', $business->id)->count());
        $this->assertSame(46, ParkingSpot::withoutGlobalScopes()->where('business_id', $business->id)->count());
        $this->assertSame(9, User::where('email', 'like', '%@demo.test')->count());

        // Icerideki araclar: aktif islem sayisi kadar dolu park yeri.
        $this->assertSame(7, ParkingSession::withoutGlobalScopes()->where('status', 'active')->count());
        $this->assertSame(7, ParkingSpot::withoutGlobalScopes()->where('status', 'occupied')->count());
        $this->assertSame(3, ParkingSpot::withoutGlobalScopes()->where('status', 'out_of_service')->count());

        // Gecmis islemler ve odemeler.
        $this->assertGreaterThan(30, ParkingSession::withoutGlobalScopes()->where('status', 'completed')->count());
        $this->assertGreaterThan(0, Payment::withoutGlobalScopes()->where('status', 'paid')->count());
        $this->assertGreaterThan(0, Payment::withoutGlobalScopes()->where('status', 'cancelled')->count());

        // Rezervasyon durumlari.
        $byStatus = Reservation::withoutGlobalScopes()->get()->groupBy(fn ($r) => $r->status->value)->map->count();
        $this->assertSame(7, $byStatus['confirmed']);
        $this->assertSame(1, $byStatus['in_progress']);
        $this->assertSame(4, $byStatus['completed']);
        $this->assertSame(2, $byStatus['cancelled']);
        $this->assertSame(2, $byStatus['no_show']);

        // Abonelik durumlari: aktif, yakinda bitecek, bitmis, baslamamis.
        $subscriptions = Subscription::withoutGlobalScopes()->get();
        $this->assertSame(1, $subscriptions->filter->isExpiringSoon()->count());
        $this->assertSame(1, $subscriptions->where(fn ($s) => $s->currentStatus() === 'expired')->count());
        $this->assertSame(1, $subscriptions->where(fn ($s) => $s->currentStatus() === 'upcoming')->count());
        $this->assertSame(4, $subscriptions->where(fn ($s) => $s->currentStatus() === 'active')->count());

        // Yonetici ve personel hesaplari kullanilabilir durumda.
        $admin = User::where('email', 'yonetici@demo.test')->firstOrFail();
        $this->assertTrue($admin->isBusinessAdmin());
        $this->assertNotNull($admin->activated_at);
        $this->assertFalse($admin->hasTwoFactorEnabled());
        $this->assertSame(1, User::where('email', 'personel1@demo.test')->firstOrFail()->assignedParkingLots()->count());
    }

    public function test_the_demo_data_fills_the_reports(): void
    {
        $this->seedDemo();

        $from = now()->setTimezone('Europe/Istanbul')->subDays(12)->toDateString();
        $to = now()->setTimezone('Europe/Istanbul')->addDays(6)->toDateString();
        $range = "date_from={$from}&date_to={$to}";

        Sanctum::actingAs(User::where('email', 'yonetici@demo.test')->firstOrFail());

        $this->getJson('/api/v1/reports/occupancy')
            ->assertOk()
            ->assertJsonPath('summary.lots', 2)
            ->assertJsonPath('summary.total', 46)
            ->assertJsonPath('summary.occupied', 7)
            ->assertJsonPath('summary.out_of_service', 3);

        $revenue = $this->getJson("/api/v1/reports/revenue?{$range}")->assertOk();
        $this->assertGreaterThan(0, $revenue->json('summary.collected_kurus'));
        $this->assertGreaterThan(0, $revenue->json('summary.cancelled_payments_kurus'));

        $this->getJson("/api/v1/reports/reservations?{$range}")
            ->assertOk()
            ->assertJsonPath('summary.total', 16)
            ->assertJsonPath('summary.no_show', 2);

        $this->getJson("/api/v1/reports/subscriptions?{$range}&status=expiring_soon")
            ->assertOk()
            ->assertJsonPath('summary.expiring_soon', 1);

        $this->getJson("/api/v1/reports/entries-exits?{$range}")->assertOk();
        $this->assertGreaterThan(30, $this->getJson("/api/v1/reports/entries-exits?{$range}&per_page=1")->json('meta.total'));

        // Personel yalnizca atandigi otoparki ve yetkisi olan raporlari gorur.
        Sanctum::actingAs(User::where('email', 'personel1@demo.test')->firstOrFail());
        $this->getJson('/api/v1/reports/occupancy')->assertOk()->assertJsonPath('summary.lots', 1)->assertJsonPath('summary.total', 30);
        $this->getJson("/api/v1/reports/revenue?{$range}")->assertStatus(403);
    }

    public function test_it_refuses_to_run_twice_and_rejects_weak_passwords(): void
    {
        $this->artisan('park:seed-demo')
            ->expectsQuestion(self::QUESTION, 'abc')
            ->assertFailed();

        $this->assertDatabaseCount('businesses', 0);

        $this->seedDemo();

        $this->artisan('park:seed-demo')->assertFailed();

        $this->assertSame(1, Business::where('slug', 'demo-otopark')->count());
        $this->assertSame(9, User::where('email', 'like', '%@demo.test')->count());
    }
}
