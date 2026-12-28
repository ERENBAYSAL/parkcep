<?php

namespace Tests\Feature\Reservations;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\ParkingLot;
use App\Models\ParkingSpot;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class ReservationTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private Business $business;

    private ParkingLot $lot;

    private ParkingSpot $spotA;

    private ParkingSpot $spotB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->business = $this->makeBusiness('A');
        $this->lot = $this->business->parkingLots()->create(['name' => 'Merkez']);
        $this->spotA = $this->makeSpot($this->lot, 'A01');
        $this->spotB = $this->makeSpot($this->lot, 'A02');
    }

    // ---- yardimcilar -------------------------------------------------------------------------

    private function makeSpot(ParkingLot $lot, string $code, string $status = 'available'): ParkingSpot
    {
        return ParkingSpot::forceCreate([
            'business_id' => $lot->business_id,
            'parking_lot_id' => $lot->id,
            'code' => $code,
            'status' => $status,
        ]);
    }

    /** @return array{0: User, 1: Vehicle} */
    private function customerWithVehicle(string $plate = '34ABC123', array $state = []): array
    {
        $user = $this->makeUser(UserRole::Customer, null, $state);

        $vehicle = new Vehicle(['brand' => 'Renault', 'model' => 'Clio']);
        $vehicle->forceFill(['user_id' => $user->id, 'plate' => $plate])->save();

        return [$user, $vehicle];
    }

    private function reservation(
        ParkingLot $lot,
        ParkingSpot $spot,
        User $customer,
        Vehicle $vehicle,
        CarbonInterface $start,
        CarbonInterface $end,
        string $status = 'confirmed',
        ?CarbonInterface $holdUntil = null,
    ): Reservation {
        $reservation = new Reservation;
        $reservation->forceFill([
            'business_id' => $lot->business_id,
            'parking_lot_id' => $lot->id,
            'parking_spot_id' => $spot->id,
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'plate' => $vehicle->plate,
            'starts_at' => $start,
            'ends_at' => $end,
            'status' => $status,
            'hold_expires_at' => $holdUntil,
        ])->save();

        return $reservation;
    }

    /** Yarin, tam saat basindan baslayan 2 saatlik pencere. */
    private function window(int $days = 1): array
    {
        $start = now()->copy()->addDays($days)->startOfHour();

        return [$start, $start->copy()->addHours(2)];
    }

    private function iso(CarbonInterface $time): string
    {
        return $time->copy()->setTimezone('UTC')->format('Y-m-d\TH:i:s\Z');
    }

    private function holdPayload(
        ParkingSpot $spot,
        Vehicle $vehicle,
        CarbonInterface $start,
        CarbonInterface $end,
        ?ParkingLot $lot = null,
    ): array {
        return [
            'parking_lot_id' => ($lot ?? $this->lot)->id,
            'parking_spot_id' => $spot->id,
            'vehicle_id' => $vehicle->id,
            'starts_at' => $this->iso($start),
            'ends_at' => $this->iso($end),
        ];
    }

    private function holdAs(User $user, Vehicle $vehicle, ParkingSpot $spot, CarbonInterface $start, CarbonInterface $end): TestResponse
    {
        Sanctum::actingAs($user);

        return $this->postJson('/api/v1/reservations/holds', $this->holdPayload($spot, $vehicle, $start, $end));
    }

    private function availabilityUrl(ParkingLot $lot, CarbonInterface $start, CarbonInterface $end): string
    {
        return "/api/v1/lots/{$lot->id}/availability?starts_at={$this->iso($start)}&ends_at={$this->iso($end)}";
    }

    private function settingsUrl(ParkingLot $lot): string
    {
        return "/api/v1/parking-lots/{$lot->id}/reservation-settings";
    }

    // ---- katalog ve uygunluk -----------------------------------------------------------------

    public function test_catalog_lists_only_bookable_lots(): void
    {
        $this->business->parkingLots()->create(['name' => 'Kapali', 'status' => 'inactive']);

        $disabled = $this->makeBusiness('Pasif Isletme');
        $disabled->update(['status' => 'disabled']);
        $disabled->parkingLots()->create(['name' => 'Pasif Isletme Otopark']);

        [$customer] = $this->customerWithVehicle();
        Sanctum::actingAs($customer);

        $this->getJson('/api/v1/lots')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->lot->id)
            ->assertJsonPath('data.0.business.name', 'A')
            ->assertJsonPath('data.0.reservation_settings.mode', 'flexible')
            ->assertJsonPath('data.0.reservation_settings.min_duration_minutes', 30);

        $this->getJson('/api/v1/lots?search=Merk')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/lots?search=yokboyle')->assertOk()->assertJsonCount(0, 'data');

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $this->business));
        $this->getJson('/api/v1/lots')->assertStatus(403);
    }

    public function test_availability_marks_spots_by_interval(): void
    {
        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');
        $this->makeSpot($this->lot, 'A03', 'out_of_service');
        $spotD = $this->makeSpot($this->lot, 'A04');
        $spotE = $this->makeSpot($this->lot, 'A05');

        [$start, $end] = $this->window();

        // A01: cakisan onayli. A02: bitisi tam bizim baslangicimiz (cakisma degil).
        $this->reservation($this->lot, $this->spotA, $c1, $v1, $start->copy()->subHour(), $start->copy()->addHour());
        $this->reservation($this->lot, $this->spotB, $c1, $v1, $start->copy()->subHours(3), $start);
        // A04: canli kilit. A05: suresi dolmus kilit (serbest).
        $this->reservation($this->lot, $spotD, $c2, $v2, $start, $end, 'held', now()->copy()->addMinutes(3));
        $this->reservation($this->lot, $spotE, $c2, $v2, $start, $end, 'held', now()->copy()->subMinute());

        Sanctum::actingAs($c2);

        $response = $this->getJson($this->availabilityUrl($this->lot, $start, $end))
            ->assertOk()
            ->assertJsonPath('total_spots', 5)
            ->assertJsonPath('available_spots', 2);

        $spots = collect($response->json('spots'))->keyBy('code');

        $this->assertFalse($spots['A01']['available']);
        $this->assertTrue($spots['A02']['available']);
        $this->assertFalse($spots['A03']['available']);
        $this->assertFalse($spots['A04']['available']);
        $this->assertTrue($spots['A05']['available']);

        // Anlik durum ile aralik uygunlugu ayri alanlardir.
        $this->assertSame('out_of_service', $spots['A03']['current_status']);
        $this->assertSame('available', $spots['A01']['current_status']);
    }

    // ---- hold, onay, cakisma -----------------------------------------------------------------

    public function test_hold_then_confirm(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();

        $id = $this->holdAs($customer, $vehicle, $this->spotA, $start, $end)
            ->assertCreated()
            ->assertJsonPath('data.status', 'held')
            ->assertJsonPath('data.parking_spot.code', 'A01')
            ->assertJsonPath('data.vehicle.plate', '34ABC123')
            ->assertJsonStructure(['data' => ['id', 'hold_expires_at', 'starts_at', 'ends_at']])
            ->json('data.id');

        $this->postJson("/api/v1/reservations/{$id}/confirm")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonMissingPath('data.hold_expires_at');

        // Tekrar onay zararsizdir ve ikinci denetim kaydi acmaz.
        $this->postJson("/api/v1/reservations/{$id}/confirm")->assertOk();

        $this->assertSame(1, AuditLog::where('action', 'reservation.confirmed')->count());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'reservation.confirmed',
            'business_id' => $this->business->id,
            'user_id' => $customer->id,
        ]);

        $this->getJson('/api/v1/reservations')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/reservations/{$id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.can_cancel', true);
    }

    public function test_unverified_customer_cannot_hold_or_confirm(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123', ['email_verified_at' => null]);
        [$start, $end] = $this->window();

        $this->holdAs($customer, $vehicle, $this->spotA, $start, $end)
            ->assertStatus(403)
            ->assertJsonPath('code', 'email_not_verified');

        $this->postJson('/api/v1/reservations/1/confirm')
            ->assertStatus(403)
            ->assertJsonPath('code', 'email_not_verified');

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_double_booking_is_prevented(): void
    {
        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');
        [$start, $end] = $this->window();

        $this->holdAs($c1, $v1, $this->spotA, $start, $end)->assertCreated();

        // Ayni yer, ayni aralik ve kismen cakisan aralik reddedilir.
        $this->holdAs($c2, $v2, $this->spotA, $start, $end)
            ->assertStatus(409)
            ->assertJsonPath('code', 'spot_unavailable');
        $this->holdAs($c2, $v2, $this->spotA, $start->copy()->addHour(), $end->copy()->addHour())
            ->assertStatus(409);

        // Arka arkaya aralik ve baska park yeri serbesttir.
        $this->holdAs($c2, $v2, $this->spotA, $end, $end->copy()->addHours(2))->assertCreated();
        $this->holdAs($c2, $v2, $this->spotB, $start, $end)->assertCreated();

        $this->assertSame(3, Reservation::withoutGlobalScopes()->count());
    }

    public function test_hold_expires_and_releases_the_spot(): void
    {
        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');
        [$start, $end] = $this->window();

        $id = $this->holdAs($c1, $v1, $this->spotA, $start, $end)->assertCreated()->json('data.id');

        $this->travel(6)->minutes();

        // Kilit suresi doldu: baska musteri ayni yeri alabilir.
        $this->holdAs($c2, $v2, $this->spotA, $start, $end)->assertCreated();

        // Eski musteri artik onaylayamaz.
        Sanctum::actingAs($c1);
        $this->postJson("/api/v1/reservations/{$id}/confirm")
            ->assertStatus(422)
            ->assertJsonPath('code', 'hold_expired');

        $this->assertDatabaseHas('reservations', ['id' => $id, 'status' => 'expired']);
    }

    public function test_hold_takes_a_row_lock_on_the_spot(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();

        DB::enableQueryLog();
        $this->holdAs($customer, $vehicle, $this->spotA, $start, $end)->assertCreated();
        $queries = collect(DB::getQueryLog())->pluck('query')->map(fn ($q) => strtolower($q));
        DB::disableQueryLog();

        $this->assertTrue(
            $queries->contains(fn ($q) => str_contains($q, 'parking_spots') && str_contains($q, 'for update')),
            'Park yeri satiri FOR UPDATE ile kilitlenmeliydi.'
        );
        $this->assertTrue(
            $queries->contains(fn ($q) => str_contains($q, 'vehicles') && str_contains($q, 'for update')),
            'Arac satiri FOR UPDATE ile kilitlenmeliydi.'
        );
    }

    // ---- sure ve otopark kurallari -----------------------------------------------------------

    public function test_flexible_interval_rules(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        Sanctum::actingAs($customer);

        [$start] = $this->window();
        $post = fn (CarbonInterface $s, CarbonInterface $e) => $this->postJson(
            '/api/v1/reservations/holds',
            $this->holdPayload($this->spotA, $vehicle, $s, $e)
        );

        // Gecmis baslangic.
        $post(now()->copy()->subHour(), now()->copy()->addHour())
            ->assertStatus(422)->assertJsonValidationErrors('starts_at');
        // Bitis baslangictan once.
        $post($start, $start->copy()->subHour())
            ->assertStatus(422)->assertJsonValidationErrors('ends_at');
        // Cok kisa (min 30 dk) ve cok uzun (max 24 saat).
        $post($start, $start->copy()->addMinutes(15))
            ->assertStatus(422)->assertJsonValidationErrors('ends_at');
        $post($start, $start->copy()->addHours(25))
            ->assertStatus(422)->assertJsonValidationErrors('ends_at');
        // En fazla 30 gun sonrasi.
        $far = now()->copy()->addDays(31)->startOfHour();
        $post($far, $far->copy()->addHours(2))
            ->assertStatus(422)->assertJsonValidationErrors('starts_at');
        // Gecersiz tarih.
        $this->postJson('/api/v1/reservations/holds', array_merge(
            $this->holdPayload($this->spotA, $vehicle, $start, $start->copy()->addHours(2)),
            ['starts_at' => 'tarih-degil']
        ))->assertStatus(422)->assertJsonValidationErrors('starts_at');

        $this->assertDatabaseCount('reservations', 0);

        // Sinir degerleri kabul edilir: tam 30 dk ve tam 24 saat.
        $post($start, $start->copy()->addMinutes(30))->assertCreated();
        $later = $start->copy()->addDays(2);
        $post($later, $later->copy()->addHours(24))->assertCreated();
    }

    public function test_fixed_duration_mode(): void
    {
        $admin = $this->makeUser(UserRole::BusinessAdmin, $this->business);
        Sanctum::actingAs($admin);

        $this->patchJson($this->settingsUrl($this->lot), [
            'reservation_mode' => 'fixed',
            'fixed_durations' => [240, 60, 120],
        ])
            ->assertOk()
            ->assertJsonPath('data.reservation_settings.mode', 'fixed')
            ->assertJsonPath('data.reservation_settings.fixed_durations', [60, 120, 240]);

        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start] = $this->window();

        $this->holdAs($customer, $vehicle, $this->spotA, $start, $start->copy()->addMinutes(90))
            ->assertStatus(422)->assertJsonValidationErrors('ends_at');

        $this->holdAs($customer, $vehicle, $this->spotA, $start, $start->copy()->addMinutes(120))
            ->assertCreated();
    }

    public function test_cannot_book_unavailable_spot_or_closed_lot(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();

        // Hizmet disi park yeri.
        $outOfService = $this->makeSpot($this->lot, 'A09', 'out_of_service');
        $this->holdAs($customer, $vehicle, $outOfService, $start, $end)
            ->assertStatus(422)->assertJsonValidationErrors('parking_spot_id');

        // Baska otoparkin park yeri bu otoparkla kullanilamaz.
        $otherLot = $this->business->parkingLots()->create(['name' => 'Ikinci']);
        $otherSpot = $this->makeSpot($otherLot, 'B01');
        $this->holdAs($customer, $vehicle, $otherSpot, $start, $end)
            ->assertStatus(422)->assertJsonValidationErrors('parking_spot_id');

        // Olmayan otopark.
        Sanctum::actingAs($customer);
        $this->postJson('/api/v1/reservations/holds', array_merge(
            $this->holdPayload($this->spotA, $vehicle, $start, $end),
            ['parking_lot_id' => 999999]
        ))->assertStatus(422)->assertJsonValidationErrors('parking_lot_id');

        // Pasif otopark ve pasif isletme.
        $this->lot->update(['status' => 'inactive']);
        $this->holdAs($customer, $vehicle, $this->spotA, $start, $end)
            ->assertStatus(422)->assertJsonValidationErrors('parking_lot_id');
        $this->getJson($this->availabilityUrl($this->lot, $start, $end))->assertStatus(404);

        $this->lot->update(['status' => 'active']);
        $this->business->update(['status' => 'disabled']);
        $this->holdAs($customer, $vehicle, $this->spotA, $start, $end)
            ->assertStatus(422)->assertJsonValidationErrors('parking_lot_id');

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_vehicle_rules(): void
    {
        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [, $v2] = $this->customerWithVehicle('06AB1234');
        $deleted = new Vehicle(['brand' => 'Fiat']);
        $deleted->forceFill(['user_id' => $c1->id, 'plate' => '35DE4567'])->save();
        $deleted->delete();

        [$start, $end] = $this->window();

        // Baska musterinin araci ve silinmis arac.
        $this->holdAs($c1, $v2, $this->spotA, $start, $end)
            ->assertStatus(422)->assertJsonValidationErrors('vehicle_id');
        $this->holdAs($c1, $deleted, $this->spotA, $start, $end)
            ->assertStatus(422)->assertJsonValidationErrors('vehicle_id');

        // Ayni arac ayni anda iki yerde olamaz; ardisik aralik serbesttir.
        $this->holdAs($c1, $v1, $this->spotA, $start, $end)->assertCreated();
        $this->holdAs($c1, $v1, $this->spotB, $start->copy()->addHour(), $end->copy()->addHour())
            ->assertStatus(422)->assertJsonValidationErrors('vehicle_id');
        $this->holdAs($c1, $v1, $this->spotB, $end, $end->copy()->addHours(2))->assertCreated();
    }

    // ---- iptal -------------------------------------------------------------------------------

    public function test_cancel_before_cutoff_releases_the_spot(): void
    {
        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');
        [$start, $end] = $this->window();

        $id = $this->holdAs($c1, $v1, $this->spotA, $start, $end)->assertCreated()->json('data.id');
        $this->postJson("/api/v1/reservations/{$id}/confirm")->assertOk();

        $this->postJson("/api/v1/reservations/{$id}/cancel", ['reason' => 'Plan degisti'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.can_cancel', false);

        $this->assertDatabaseHas('reservations', [
            'id' => $id,
            'status' => 'cancelled',
            'cancelled_by_id' => $c1->id,
            'cancel_reason' => 'Plan degisti',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reservation.cancelled', 'user_id' => $c1->id]);

        // Tekrar iptal edilemez.
        $this->postJson("/api/v1/reservations/{$id}/cancel")->assertStatus(409);

        // Yer serbest kaldi.
        $this->holdAs($c2, $v2, $this->spotA, $start, $end)->assertCreated();
    }

    public function test_cancellation_window_closes_but_holds_can_always_be_released(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();

        // 30 dakika sonra baslayan onayli rezervasyon; iptal siniri 60 dakika.
        $soon = now()->copy()->addMinutes(30);
        $confirmed = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $soon, $soon->copy()->addHours(2));

        Sanctum::actingAs($customer);

        $this->postJson("/api/v1/reservations/{$confirmed->id}/cancel")
            ->assertStatus(422)
            ->assertJsonPath('code', 'cancellation_window_closed')
            ->assertJsonStructure(['message', 'cancel_deadline']);

        $this->assertDatabaseHas('reservations', ['id' => $confirmed->id, 'status' => 'confirmed']);
        $this->getJson("/api/v1/reservations/{$confirmed->id}")->assertJsonPath('data.can_cancel', false);

        // Onaylanmamis kilit, sinira bakilmaksizin birakilabilir.
        $start = now()->copy()->addMinutes(30);
        $holdId = $this->holdAs($customer, $vehicle, $this->spotB, $start->copy()->addHours(3), $start->copy()->addHours(5))
            ->assertCreated()
            ->json('data.id');

        $this->postJson("/api/v1/reservations/{$holdId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
    }

    public function test_customers_are_isolated_from_each_other(): void
    {
        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');
        [$start, $end] = $this->window();

        $mine = $this->reservation($this->lot, $this->spotA, $c1, $v1, $start, $end);
        $theirs = $this->reservation($this->lot, $this->spotB, $c2, $v2, $start, $end);
        // Onaylanmamis kilit listede gorunmez.
        $this->reservation($this->lot, $this->spotB, $c1, $v1, $end->copy()->addDay(), $end->copy()->addDay()->addHours(2), 'held', now()->copy()->addMinutes(3));

        Sanctum::actingAs($c1);

        $this->getJson('/api/v1/reservations')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id);

        $this->getJson('/api/v1/reservations?status=cancelled')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/reservations?status=bilinmeyen')->assertStatus(422);

        $this->getJson("/api/v1/reservations/{$theirs->id}")->assertStatus(404);
        $this->postJson("/api/v1/reservations/{$theirs->id}/confirm")->assertStatus(404);
        $this->postJson("/api/v1/reservations/{$theirs->id}/cancel")->assertStatus(404);

        $this->assertSame('confirmed', $theirs->fresh()->status->value);
    }

    public function test_vehicle_with_active_reservation_cannot_be_deleted(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window(3);

        $reservation = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $end);

        Sanctum::actingAs($customer);

        $this->deleteJson("/api/v1/vehicles/{$vehicle->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'vehicle_in_use');
        $this->assertNull($vehicle->fresh()->deleted_at);

        $this->postJson("/api/v1/reservations/{$reservation->id}/cancel")->assertOk();

        $this->deleteJson("/api/v1/vehicles/{$vehicle->id}")->assertNoContent();

        // Gecmis rezervasyonda plaka silinen arac icin de gorunur kalir.
        $this->getJson("/api/v1/reservations/{$reservation->id}")
            ->assertOk()
            ->assertJsonPath('data.vehicle.plate', '34ABC123');
    }

    // ---- isletme tarafi ----------------------------------------------------------------------

    public function test_business_admin_updates_reservation_settings(): void
    {
        $admin = $this->makeUser(UserRole::BusinessAdmin, $this->business);
        Sanctum::actingAs($admin);

        // Capraz kontroller: min > max, sabit modda sure yok, alan sinirlari.
        $this->patchJson($this->settingsUrl($this->lot), ['max_duration_minutes' => 15])
            ->assertStatus(422)->assertJsonValidationErrors('max_duration_minutes');
        $this->patchJson($this->settingsUrl($this->lot), ['reservation_mode' => 'fixed'])
            ->assertStatus(422)->assertJsonValidationErrors('fixed_durations');
        $this->patchJson($this->settingsUrl($this->lot), ['fixed_durations' => [60, 60]])
            ->assertStatus(422);
        $this->patchJson($this->settingsUrl($this->lot), ['grace_minutes' => 999])
            ->assertStatus(422)->assertJsonValidationErrors('grace_minutes');
        $this->patchJson($this->settingsUrl($this->lot), ['reservation_mode' => 'sacma'])
            ->assertStatus(422);

        $this->assertSame(1440, $this->lot->fresh()->max_duration_minutes);

        $this->patchJson($this->settingsUrl($this->lot), [
            'grace_minutes' => 30,
            'cancellation_cutoff_minutes' => 120,
            'max_advance_days' => 10,
            'min_duration_minutes' => 60,
        ])
            ->assertOk()
            ->assertJsonPath('data.reservation_settings.grace_minutes', 30)
            ->assertJsonPath('data.reservation_settings.cancellation_cutoff_minutes', 120)
            ->assertJsonPath('data.reservation_settings.max_advance_days', 10)
            ->assertJsonPath('data.reservation_settings.min_duration_minutes', 60);

        $this->assertDatabaseHas('audit_logs', ['action' => 'parking_lot.reservation_settings_updated']);
    }

    public function test_settings_access_rules(): void
    {
        $other = $this->makeBusiness('B');
        $lotB = $other->parkingLots()->create(['name' => 'B Otopark']);

        $staff = $this->makeUser(UserRole::Staff, $this->business);
        $staff->assignedParkingLots()->attach($this->lot->id);
        $staff->permissions()->create(['permission' => StaffPermission::EditSpots]);

        Sanctum::actingAs($staff);
        $this->patchJson($this->settingsUrl($this->lot), ['grace_minutes' => 5])->assertStatus(403);

        Sanctum::actingAs($this->makeUser(UserRole::Customer));
        $this->patchJson($this->settingsUrl($this->lot), ['grace_minutes' => 5])->assertStatus(403);

        // Baska isletmenin otoparki: 404, kayit varligi sizmaz.
        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $this->business));
        $this->patchJson($this->settingsUrl($lotB), ['grace_minutes' => 5])->assertStatus(404);

        $this->assertSame(15, $this->lot->fresh()->grace_minutes);
        $this->assertSame(15, $lotB->fresh()->grace_minutes);
    }

    public function test_business_sees_reservations_of_its_lots_only(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();

        $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $end);
        $this->reservation($this->lot, $this->spotB, $customer, $vehicle, $end->copy()->addDay(), $end->copy()->addDay()->addHours(2), 'cancelled');
        $this->reservation($this->lot, $this->spotB, $customer, $vehicle, $end->copy()->addDays(5), $end->copy()->addDays(5)->addHours(2), 'held', now()->copy()->addMinutes(3));

        $url = "/api/v1/parking-lots/{$this->lot->id}/reservations";

        $admin = $this->makeUser(UserRole::BusinessAdmin, $this->business);
        Sanctum::actingAs($admin);

        $response = $this->getJson($url)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.customer.name', $customer->name)
            ->assertJsonPath('data.1.parking_spot.code', 'A01');

        // Musterinin e-postasi isletmeye paylasilmaz; onaylanmamis kilitler listelenmez.
        $this->assertStringNotContainsString($customer->email, $response->getContent());
        $this->getJson($url.'?status=cancelled')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($url.'?status=held')->assertStatus(422);

        // Atanmis personel gorur, atanmamis personel gormez.
        $assigned = $this->makeUser(UserRole::Staff, $this->business);
        $assigned->assignedParkingLots()->attach($this->lot->id);
        $unassigned = $this->makeUser(UserRole::Staff, $this->business);

        Sanctum::actingAs($assigned);
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'data');

        Sanctum::actingAs($unassigned);
        $this->getJson($url)->assertStatus(403);

        // Baska isletme, platform yoneticisi ve musteri.
        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B')));
        $this->getJson($url)->assertStatus(404);

        Sanctum::actingAs($this->makeUser(UserRole::PlatformAdmin));
        $this->getJson($url)->assertStatus(403);

        Sanctum::actingAs($customer);
        $this->getJson($url)->assertStatus(403);
    }
}
