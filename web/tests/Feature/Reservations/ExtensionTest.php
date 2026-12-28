<?php

namespace Tests\Feature\Reservations;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\LotClosure;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsOperations;
use Tests\TestCase;

class ExtensionTest extends TestCase
{
    use BuildsOperations, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpOperationsWorld();
    }

    private function customerExtend(User $user, Reservation $reservation, int $extra): TestResponse
    {
        Sanctum::actingAs($user);

        return $this->postJson("/api/v1/reservations/{$reservation->id}/extend", ['extra_minutes' => $extra]);
    }

    private function staffExtend(User $user, Reservation $reservation, int $extra): TestResponse
    {
        Sanctum::actingAs($user);

        return $this->postJson($this->lotUrl("reservations/{$reservation->id}/extend"), ['extra_minutes' => $extra]);
    }

    public function test_customer_extends_when_nothing_conflicts(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();
        $reservation = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $end);

        $this->customerExtend($customer, $reservation, 60)
            ->assertOk()
            ->assertJsonPath('data.id', $reservation->id)
            ->assertJsonPath('extension.extra_minutes', 60)
            ->assertJsonPath('extension.additional_estimated_fee.amount_kurus', 6000)
            ->assertJsonPath('extension.additional_estimated_fee.formatted', '60,00 TL')
            ->assertJsonPath('extension.additional_estimated_fee.binding', false)
            ->assertJsonPath('data.estimated_fee.amount_kurus', 18000);

        $this->assertSame($end->copy()->addHour()->getTimestamp(), $reservation->fresh()->ends_at->getTimestamp());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'reservation.extended',
            'user_id' => $customer->id,
            'business_id' => $this->business->id,
        ]);
    }

    public function test_conflict_is_rejected_and_the_customer_sees_no_other_customers_data(): void
    {
        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');
        [$start, $end] = $this->window();

        $mine = $this->reservation($this->lot, $this->spotA, $c1, $v1, $start, $end);
        $nextStart = $end->copy()->addMinutes(30);
        $this->reservation($this->lot, $this->spotA, $c2, $v2, $nextStart, $nextStart->copy()->addHours(2));

        $response = $this->customerExtend($c1, $mine, 60)
            ->assertStatus(409)
            ->assertJsonPath('code', 'extension_conflict')
            ->assertJsonPath('reason', 'spot_reserved')
            ->assertJsonPath('max_extra_minutes', 30)
            ->assertJsonMissingPath('details');

        $this->assertStringNotContainsString($c2->name, $response->getContent());
        $this->assertStringNotContainsString('06AB1234', $response->getContent());

        $this->assertSame($end->getTimestamp(), $mine->fresh()->ends_at->getTimestamp());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'reservation.extension_rejected',
            'user_id' => $c1->id,
        ]);

        // Siradaki rezervasyonun basladigi ana kadar uzatilabilir: arka arkaya rezervasyon cakisma degildir.
        $this->customerExtend($c1, $mine, 30)->assertOk();
        $this->assertSame($nextStart->getTimestamp(), $mine->fresh()->ends_at->getTimestamp());
    }

    public function test_staff_is_warned_with_the_conflicting_reservations(): void
    {
        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');
        [$start, $end] = $this->window();

        $mine = $this->reservation($this->lot, $this->spotA, $c1, $v1, $start, $end);
        $nextStart = $end->copy()->addMinutes(30);
        $other = $this->reservation($this->lot, $this->spotA, $c2, $v2, $nextStart, $nextStart->copy()->addHours(2));

        $this->staffExtend($this->gate, $mine, 60)
            ->assertStatus(409)
            ->assertJsonPath('code', 'extension_conflict')
            ->assertJsonPath('reason', 'spot_reserved')
            ->assertJsonPath('max_extra_minutes', 30)
            ->assertJsonPath('details.reservations.0.id', $other->id)
            ->assertJsonPath('details.reservations.0.customer.name', $c2->name)
            ->assertJsonPath('details.reservations.0.parking_spot.code', 'A01');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'reservation.extension_rejected',
            'user_id' => $this->gate->id,
        ]);

        // Yonetici de uzatabilir; musteriye gore siniri asmayan uzatma kabul edilir.
        $this->staffExtend($this->admin, $mine, 30)->assertOk()->assertJsonPath('extension.extra_minutes', 30);
    }

    public function test_closures_block_extension(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();
        $reservation = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $end);

        LotClosure::forceCreate([
            'business_id' => $this->business->id,
            'parking_lot_id' => $this->lot->id,
            'starts_at' => $end->copy()->addMinutes(30),
            'ends_at' => $end->copy()->addHours(4),
        ]);

        $this->customerExtend($customer, $reservation, 60)
            ->assertStatus(409)
            ->assertJsonPath('reason', 'lot_closed')
            ->assertJsonPath('max_extra_minutes', 30)
            ->assertJsonStructure(['details' => ['closure' => ['starts_at', 'ends_at']]]);

        $this->customerExtend($customer, $reservation, 30)->assertOk();
    }

    public function test_the_same_vehicle_cannot_be_in_two_reservations(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();

        $mine = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $end);
        $next = $end->copy()->addMinutes(30);
        $this->reservation($this->lot, $this->spotB, $customer, $vehicle, $next, $next->copy()->addHours(2));

        $this->customerExtend($customer, $mine, 60)
            ->assertStatus(409)
            ->assertJsonPath('reason', 'vehicle_busy')
            ->assertJsonPath('max_extra_minutes', 30)
            ->assertJsonMissingPath('details');
    }

    public function test_flexible_mode_duration_rules(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();
        $reservation = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $end);

        Sanctum::actingAs($customer);
        $url = "/api/v1/reservations/{$reservation->id}/extend";

        foreach ([0, 14, -5, 10081, 'abc', 60.5] as $bad) {
            $this->postJson($url, ['extra_minutes' => $bad])
                ->assertStatus(422)->assertJsonValidationErrors('extra_minutes');
        }
        $this->postJson($url, [])->assertStatus(422)->assertJsonValidationErrors('extra_minutes');

        // Toplam sure otoparkin ust sinirini (1440 dk) asamaz: 120 + 1400 = 1520.
        $this->customerExtend($customer, $reservation, 1400)
            ->assertStatus(422)->assertJsonValidationErrors('extra_minutes');

        // Tam sinir kabul edilir; bir adim fazlasi edilmez.
        $this->customerExtend($customer, $reservation, 1320)->assertOk();
        $this->customerExtend($customer, $reservation, 15)
            ->assertStatus(422)->assertJsonValidationErrors('extra_minutes');

        $this->assertSame(
            $end->copy()->addMinutes(1320)->getTimestamp(),
            $reservation->fresh()->ends_at->getTimestamp()
        );
    }

    public function test_fixed_mode_requires_a_listed_option(): void
    {
        $this->lot->forceFill(['reservation_mode' => 'fixed', 'fixed_durations' => [60, 120]])->save();

        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();
        $reservation = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $end);

        $this->customerExtend($customer, $reservation, 90)
            ->assertStatus(422)->assertJsonValidationErrors('extra_minutes');

        $this->customerExtend($customer, $reservation, 60)->assertOk();
        $this->assertSame($end->copy()->addHour()->getTimestamp(), $reservation->fresh()->ends_at->getTimestamp());
    }

    public function test_only_confirmed_or_in_progress_reservations_can_be_extended(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();

        foreach (['cancelled', 'completed', 'no_show', 'expired'] as $i => $status) {
            $reservation = $this->reservation(
                $this->lot, $this->spotA, $customer, $vehicle,
                $start->copy()->addDays($i + 1), $end->copy()->addDays($i + 1), $status
            );

            $this->customerExtend($customer, $reservation, 60)
                ->assertStatus(409)->assertJsonPath('code', 'not_extendable');
        }

        $held = $this->reservation(
            $this->lot, $this->spotA, $customer, $vehicle,
            $start->copy()->addDays(7), $end->copy()->addDays(7), 'held', now()->copy()->addMinutes(3)
        );

        $this->customerExtend($customer, $held, 60)->assertStatus(409)->assertJsonPath('code', 'not_extendable');
    }

    public function test_access_rules(): void
    {
        // Tum test verileri oturum acilmadan ONCE olusturulur: baska bir isletmenin
        // yoneticisi olarak oturum aciyken A isletmesi adina kayit olusturmak (dogru sekilde) engellenir.
        [$owner, $vehicle] = $this->customerWithVehicle('34ABC123');
        [$other] = $this->customerWithVehicle('06AB1234');
        [$unverified, $unverifiedVehicle] = $this->customerWithVehicle('35DE4567', ['email_verified_at' => null]);
        [$start, $end] = $this->window();

        $reservation = $this->reservation($this->lot, $this->spotA, $owner, $vehicle, $start, $end);
        $unverifiedReservation = $this->reservation($this->lot, $this->spotB, $unverified, $unverifiedVehicle, $start, $end);

        $lot2 = $this->business->parkingLots()->create(['name' => 'Ikinci']);
        $spot2 = $this->makeSpot($lot2, 'B01');
        $foreign = $this->reservation($lot2, $spot2, $owner, $vehicle, $start->copy()->addDays(3), $end->copy()->addDays(3));

        $noPermission = $this->staffAt($this->lot, [StaffPermission::QrVerify, StaffPermission::RecordPayment]);
        $unassigned = $this->staffAt($lot2, [StaffPermission::VehicleEntryExit]);
        $outsiderAdmin = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B'));
        $platformAdmin = $this->makeUser(UserRole::PlatformAdmin);

        $this->postJson("/api/v1/reservations/{$reservation->id}/extend", ['extra_minutes' => 60])
            ->assertStatus(401);

        // Baska musteri ve dogrulanmamis e-posta.
        $this->customerExtend($other, $reservation, 60)->assertStatus(404);
        $this->customerExtend($unverified, $unverifiedReservation, 60)
            ->assertStatus(403)->assertJsonPath('code', 'email_not_verified');

        // Personel: izinsiz, atanmamis, musteri ve platform yoneticisi.
        $this->staffExtend($noPermission, $reservation, 60)->assertStatus(403);
        $this->staffExtend($unassigned, $reservation, 60)->assertStatus(403);
        $this->staffExtend($owner, $reservation, 60)->assertStatus(403);
        $this->staffExtend($platformAdmin, $reservation, 60)->assertStatus(403);

        // Baska isletmenin yoneticisi: 404. Baska otoparkin rezervasyonu bu otoparkin adresiyle bulunamaz.
        $this->staffExtend($outsiderAdmin, $reservation, 60)->assertStatus(404);
        $this->staffExtend($this->gate, $foreign, 60)->assertStatus(404);

        $this->assertSame($end->getTimestamp(), $reservation->fresh()->ends_at->getTimestamp());
        $this->assertSame($end->getTimestamp(), $unverifiedReservation->fresh()->ends_at->getTimestamp());
    }

    public function test_staff_can_extend_a_reservation_whose_vehicle_is_inside(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');

        $running = $this->reservation(
            $this->lot, $this->spotA, $customer, $vehicle,
            now()->copy()->subHour(), now()->copy()->addHour(), 'in_progress'
        );
        $late = $this->reservation(
            $this->lot, $this->spotB, $c2, $v2,
            now()->copy()->subHours(5), now()->copy()->subHours(3), 'in_progress'
        );

        $this->staffExtend($this->gate, $running, 60)
            ->assertOk()
            ->assertJsonPath('extension.extra_minutes', 60);

        $this->assertSame(now()->copy()->addHours(2)->getTimestamp(), $running->fresh()->ends_at->getTimestamp());

        // Suresi cok onceden dolmus arac: uzatma yine de gecmiste kalirsa reddedilir.
        $this->staffExtend($this->gate, $late, 60)
            ->assertStatus(422)->assertJsonValidationErrors('extra_minutes');
        $this->staffExtend($this->gate, $late, 200)->assertOk();
    }

    public function test_extension_takes_the_same_row_locks_as_a_new_reservation(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();
        $reservation = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $end);

        DB::enableQueryLog();
        $this->customerExtend($customer, $reservation, 60)->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query')->map(fn ($q) => strtolower($q));
        DB::disableQueryLog();

        foreach (['vehicles', 'parking_spots', 'parking_lots', 'reservations'] as $table) {
            $this->assertTrue(
                $queries->contains(fn ($q) => str_contains($q, $table) && str_contains($q, 'for update')),
                "{$table} satiri FOR UPDATE ile kilitlenmeliydi."
            );
        }
    }

    public function test_expired_holds_are_ignored_but_live_holds_conflict(): void
    {
        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');
        [$start, $end] = $this->window();
        $mine = $this->reservation($this->lot, $this->spotA, $c1, $v1, $start, $end);

        // Suresi dolmus kilit yer tutmaz.
        $stale = $end->copy()->addMinutes(30);
        $this->reservation($this->lot, $this->spotA, $c2, $v2, $stale, $stale->copy()->addHour(), 'held', now()->copy()->subMinute());
        $this->customerExtend($c1, $mine, 60)->assertOk();

        // Canli kilit yer tutar.
        $live = $end->copy()->addMinutes(75);
        $this->reservation($this->lot, $this->spotA, $c2, $v2, $live, $live->copy()->addHour(), 'held', now()->copy()->addMinutes(3));

        $this->customerExtend($c1, $mine, 30)
            ->assertStatus(409)
            ->assertJsonPath('reason', 'spot_reserved')
            ->assertJsonPath('max_extra_minutes', 15);
    }

    public function test_unavailable_spot_or_lot_blocks_extension(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();
        $reservation = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $end);

        $this->spotA->forceFill(['status' => 'out_of_service'])->save();
        $this->customerExtend($customer, $reservation, 60)
            ->assertStatus(409)->assertJsonPath('code', 'spot_unavailable');

        $this->spotA->forceFill(['status' => 'available'])->save();
        $this->lot->update(['status' => 'inactive']);
        $this->customerExtend($customer, $reservation, 60)
            ->assertStatus(409)->assertJsonPath('code', 'lot_unavailable');

        $this->lot->update(['status' => 'active']);
        $this->business->update(['status' => 'disabled']);
        $this->customerExtend($customer, $reservation, 60)
            ->assertStatus(409)->assertJsonPath('code', 'lot_unavailable');

        $this->assertSame($end->getTimestamp(), $reservation->fresh()->ends_at->getTimestamp());
    }

    public function test_extension_without_a_tariff_has_no_fee_estimate(): void
    {
        $lot2 = $this->business->parkingLots()->create(['name' => 'Ikinci']);
        $spot2 = $this->makeSpot($lot2, 'B01');

        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();
        $reservation = $this->reservation($lot2, $spot2, $customer, $vehicle, $start, $end);

        $this->customerExtend($customer, $reservation, 60)
            ->assertOk()
            ->assertJsonPath('extension.additional_estimated_fee', null);
    }
}
