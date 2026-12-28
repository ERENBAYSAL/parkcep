<?php

namespace Tests\Feature\Reservations;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsReservations;
use Tests\TestCase;

class NoShowTest extends TestCase
{
    use BuildsReservations, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpReservationWorld();
    }

    public function test_marks_no_show_only_after_the_grace_period(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();

        // Tolerans 15 dakika. A: 20 dk once basladi (gecikmis). B: 5 dk once (tolerans dolmadi).
        $overdue = $this->reservation(
            $this->lot, $this->spotA, $customer, $vehicle,
            now()->copy()->subMinutes(20), now()->copy()->addMinutes(100)
        );
        $withinGrace = $this->reservation(
            $this->lot, $this->spotB, $customer, $vehicle,
            now()->copy()->subMinutes(5), now()->copy()->addMinutes(115)
        );
        // Girisi yapilmis (devam eden) ve iptal edilmis rezervasyonlara dokunulmaz.
        $arrived = $this->reservation(
            $this->lot, $this->spotA, $customer, $vehicle,
            now()->copy()->subMinutes(60), now()->copy()->addMinutes(60), 'in_progress'
        );
        $cancelled = $this->reservation(
            $this->lot, $this->spotB, $customer, $vehicle,
            now()->copy()->subMinutes(60), now()->copy()->addMinutes(60), 'cancelled'
        );

        $this->artisan('park:process-reservations')->assertSuccessful();

        $this->assertSame('no_show', $overdue->fresh()->status->value);
        $this->assertSame('grace_period_expired', $overdue->fresh()->no_show_reason);
        $this->assertNotNull($overdue->fresh()->no_show_at);

        $this->assertSame('confirmed', $withinGrace->fresh()->status->value);
        $this->assertSame('in_progress', $arrived->fresh()->status->value);
        $this->assertSame('cancelled', $cancelled->fresh()->status->value);

        // Neden, zaman ve otopark bilgisi denetim kaydinda.
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'reservation.no_show',
            'subject_id' => $overdue->id,
            'business_id' => $this->business->id,
        ]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'reservation.no_show', 'subject_id' => $withinGrace->id]);

        // Komut tekrar calisinca ayni kayit ikinci kez islenmez.
        $this->artisan('park:process-reservations')->assertSuccessful();
        $this->assertSame(1, AuditLog::where('action', 'reservation.no_show')->count());
    }

    public function test_no_show_releases_the_spot_for_new_reservations(): void
    {
        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');

        $this->reservation(
            $this->lot, $this->spotA, $c1, $v1,
            now()->copy()->subMinutes(20), now()->copy()->addMinutes(100)
        );

        $start = now()->copy()->addMinutes(30);
        $end = $start->copy()->addHour();

        // Gecikmis ama henuz no-show olmamis rezervasyon yeri tutar.
        $this->holdAs($c2, $v2, $this->spotA, $start, $end)->assertStatus(409);

        $this->artisan('park:process-reservations')->assertSuccessful();

        $this->holdAs($c2, $v2, $this->spotA, $start, $end)->assertCreated();
    }

    public function test_grace_period_is_per_lot(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();

        $lot2 = $this->business->parkingLots()->create(['name' => 'Ikinci']);
        $lot2->forceFill(['grace_minutes' => 60])->save();
        $spot2 = $this->makeSpot($lot2, 'B01');

        $patient = $this->reservation(
            $lot2, $spot2, $customer, $vehicle,
            now()->copy()->subMinutes(20), now()->copy()->addMinutes(100)
        );
        $strict = $this->reservation(
            $this->lot, $this->spotA, $customer, $vehicle,
            now()->copy()->subMinutes(20), now()->copy()->addMinutes(100)
        );

        $this->artisan('park:process-reservations')->assertSuccessful();

        $this->assertSame('confirmed', $patient->fresh()->status->value);
        $this->assertSame('no_show', $strict->fresh()->status->value);
    }

    public function test_expired_holds_are_cleaned_up(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        $start = now()->copy()->addDay();

        $expired = $this->reservation(
            $this->lot, $this->spotA, $customer, $vehicle,
            $start, $start->copy()->addHours(2), 'held', now()->copy()->subMinute()
        );
        $live = $this->reservation(
            $this->lot, $this->spotB, $customer, $vehicle,
            $start, $start->copy()->addHours(2), 'held', now()->copy()->addMinutes(3)
        );

        $this->artisan('park:process-reservations')->assertSuccessful();

        $this->assertSame('expired', $expired->fresh()->status->value);
        $this->assertSame('held', $live->fresh()->status->value);
    }
}
