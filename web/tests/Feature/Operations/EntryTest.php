<?php

namespace Tests\Feature\Operations;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\LotClosure;
use App\Models\ParkingSession;
use App\Models\Tariff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsOperations;
use Tests\TestCase;

class EntryTest extends TestCase
{
    use BuildsOperations, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpOperationsWorld();
    }

    public function test_reservation_entry_via_qr(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $start = now()->copy()->addMinutes(5);
        $reservation = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $start->copy()->addHours(2));
        $code = $this->qrFor($reservation);
        $tariff = Tariff::withoutGlobalScopes()->where('parking_lot_id', $this->lot->id)->firstOrFail();

        Sanctum::actingAs($this->gate);

        $this->postJson($this->lotUrl('entries'), ['code' => $code, 'plate' => '34 abc 123'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.plate', '34ABC123')
            ->assertJsonPath('data.parking_spot.code', 'A01')
            ->assertJsonPath('data.reservation_id', $reservation->id)
            ->assertJsonPath('data.tariff_id', $tariff->id);

        // Rezervasyon ve fiili giris ayri durumlardir.
        $this->assertSame('in_progress', $reservation->fresh()->status->value);
        $this->assertNotNull($reservation->fresh()->qr_used_at);
        $this->assertSame('occupied', $this->spotA->fresh()->status->value);

        $session = ParkingSession::withoutGlobalScopes()->firstOrFail();
        $this->assertSame($this->gate->id, $session->entry_by_id);
        $this->assertSame(6000, $session->tariff_terms['hourly_rate_kurus']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'session.entry', 'user_id' => $this->gate->id]);

        // QR kod tekrar kullanilamaz.
        $this->postJson($this->lotUrl('entries'), ['code' => $code, 'plate' => '34ABC123'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'used');

        $this->assertSame(1, ParkingSession::withoutGlobalScopes()->count());
    }

    /** Musteri QR gosteremiyorsa kimlik kontroluyle, ayni kurallarla ve denetim kaydiyla girilir. */
    public function test_reservation_entry_without_qr(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $start = now()->copy()->addMinutes(5);
        $later = now()->copy()->addHours(5);
        $reservation = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $start->copy()->addHours(2));
        $early = $this->reservation($this->lot, $this->spotB, $customer, $vehicle, $later, $later->copy()->addHour());

        Sanctum::actingAs($this->gate);
        $payload = ['reservation_id' => $reservation->id, 'plate' => '34ABC123'];

        $this->postJson($this->lotUrl('entries'), $payload)->assertStatus(422)->assertJsonValidationErrors('id_checked');
        $payload['id_checked'] = true;

        $this->postJson($this->lotUrl('entries'), ['plate' => '06AB1234'] + $payload)
            ->assertStatus(422)->assertJsonPath('code', 'plate_mismatch');
        $this->postJson($this->lotUrl('entries'), ['reservation_id' => $early->id] + $payload)
            ->assertStatus(422)->assertJsonPath('code', 'too_early');
        $this->postJson($this->lotUrl('entries'), ['reservation_id' => 999999] + $payload)
            ->assertStatus(422)->assertJsonPath('code', 'invalid_code');
        $this->postJson($this->lotUrl('entries'), ['spot_id' => $this->spotB->id] + $payload)
            ->assertStatus(422)->assertJsonValidationErrors('code');
        $this->assertDatabaseCount('parking_sessions', 0);

        $this->getJson($this->lotUrl('reservations/lookup').'?plate=34ABC123')
            ->assertOk()->assertJsonPath('data.0.entry_from', $start->copy()->subMinutes(15)->toIso8601String());

        $this->postJson($this->lotUrl('entries'), $payload)
            ->assertCreated()
            ->assertJsonPath('data.parking_spot.code', 'A01')
            ->assertJsonPath('data.reservation_id', $reservation->id);

        $this->assertDatabaseHas('audit_logs', ['action' => 'session.entry_without_qr', 'user_id' => $this->gate->id]);
        $this->postJson($this->lotUrl('entries'), $payload)->assertStatus(422)->assertJsonPath('code', 'used');
    }

    public function test_qr_entry_rejections(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $soon = now()->copy()->addMinutes(5);
        $later = now()->copy()->addHours(3);

        $valid = $this->qrFor($this->reservation($this->lot, $this->spotA, $customer, $vehicle, $soon, $soon->copy()->addHours(2)));
        $early = $this->qrFor($this->reservation($this->lot, $this->spotB, $customer, $vehicle, $later, $later->copy()->addHours(2)));

        Sanctum::actingAs($this->gate);

        $this->postJson($this->lotUrl('entries'), ['code' => $valid, 'plate' => '06AB1234'])
            ->assertStatus(422)->assertJsonPath('code', 'plate_mismatch');
        $this->postJson($this->lotUrl('entries'), ['code' => $early, 'plate' => '34ABC123'])
            ->assertStatus(422)->assertJsonPath('code', 'too_early');
        $this->postJson($this->lotUrl('entries'), ['code' => 'PKY1.yok-boyle-bir-kod', 'plate' => '34ABC123'])
            ->assertStatus(422)->assertJsonPath('code', 'invalid_code');

        // Plaka zorunludur.
        $this->postJson($this->lotUrl('entries'), ['code' => $valid])
            ->assertStatus(422)->assertJsonValidationErrors('plate');

        $this->assertDatabaseCount('parking_sessions', 0);
        $this->assertSame('available', $this->spotA->fresh()->status->value);
    }

    /** Icinde arac duran yer, hemen baslayacak bir rezervasyona verilmez; ileri tarihe acik kalir. */
    public function test_an_occupied_spot_cannot_be_reserved_for_the_near_future(): void
    {
        $this->enterWalkIn('06AB1234', $this->spotA)->assertCreated();
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        Sanctum::actingAs($customer);

        $free = function (int $minutes): bool {
            $start = now()->copy()->addMinutes($minutes)->startOfMinute();
            $query = http_build_query(['starts_at' => $start->toIso8601ZuluString(), 'ends_at' => $start->copy()->addHour()->toIso8601ZuluString()]);
            $spots = collect($this->getJson("/api/v1/lots/{$this->lot->id}/availability?{$query}")->assertOk()->json('spots'));

            return $spots->firstWhere('id', $this->spotA->id)['available'];
        };

        $hold = function (int $minutes) use ($vehicle) {
            $start = now()->copy()->addMinutes($minutes)->startOfMinute();

            return $this->postJson('/api/v1/reservations/holds', [
                'parking_lot_id' => $this->lot->id,
                'parking_spot_id' => $this->spotA->id,
                'vehicle_id' => $vehicle->id,
                'starts_at' => $start->toIso8601ZuluString(),
                'ends_at' => $start->copy()->addHour()->toIso8601ZuluString(),
            ]);
        };

        $this->assertFalse($free(30));
        $hold(30)->assertStatus(409)->assertJsonPath('code', 'spot_unavailable');

        $this->assertTrue($free(180));
        $hold(180)->assertCreated();
    }

    /** Icerideki aracin rezervasyonu yeni baslangictan once bitiyorsa arka arkaya rezervasyon yapilabilir. */
    public function test_an_occupied_spot_can_be_reserved_after_the_current_reservation_ends(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $start = now()->copy()->addMinutes(5)->startOfMinute();
        $end = $start->copy()->addHour();
        $code = $this->qrFor($this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $end));

        Sanctum::actingAs($this->gate);
        $this->postJson($this->lotUrl('entries'), ['code' => $code, 'plate' => '34ABC123'])->assertCreated();

        [$other, $otherVehicle] = $this->customerWithVehicle('06AB1234');
        Sanctum::actingAs($other);

        $this->postJson('/api/v1/reservations/holds', [
            'parking_lot_id' => $this->lot->id,
            'parking_spot_id' => $this->spotA->id,
            'vehicle_id' => $otherVehicle->id,
            'starts_at' => $end->toIso8601ZuluString(),
            'ends_at' => $end->copy()->addHour()->toIso8601ZuluString(),
        ])->assertCreated();
    }

    public function test_entry_is_blocked_without_a_tariff(): void
    {
        $lot2 = $this->business->parkingLots()->create(['name' => 'Ikinci']);
        $spot2 = $this->makeSpot($lot2, 'B01');
        $gate2 = $this->staffAt($lot2, [StaffPermission::VehicleEntryExit]);

        [$customer, $vehicle] = $this->customerWithVehicle();
        $start = now()->copy()->addMinutes(5);
        $reservation = $this->reservation($lot2, $spot2, $customer, $vehicle, $start, $start->copy()->addHours(2));
        $code = $this->qrFor($reservation);

        Sanctum::actingAs($gate2);

        $this->postJson($this->lotUrl('entries', $lot2), ['spot_id' => $spot2->id, 'plate' => '06AB1234'])
            ->assertStatus(409)->assertJsonPath('code', 'tariff_missing');
        $this->postJson($this->lotUrl('entries', $lot2), ['code' => $code, 'plate' => '34ABC123'])
            ->assertStatus(409)->assertJsonPath('code', 'tariff_missing');

        $this->assertSame('confirmed', $reservation->fresh()->status->value);
        $this->assertSame('available', $spot2->fresh()->status->value);
        $this->assertDatabaseCount('parking_sessions', 0);
    }

    public function test_entry_is_blocked_when_the_lot_is_closed_or_inactive(): void
    {
        LotClosure::forceCreate([
            'business_id' => $this->business->id,
            'parking_lot_id' => $this->lot->id,
            'starts_at' => now()->copy()->subHour(),
            'ends_at' => now()->copy()->addHours(2),
        ]);

        $this->enterWalkIn()->assertStatus(409)->assertJsonPath('code', 'lot_closed');

        LotClosure::withoutGlobalScopes()->update(['cancelled_at' => now()]);
        $this->enterWalkIn()->assertCreated();

        $this->lot->update(['status' => 'inactive']);
        $this->enterWalkIn('06AB1234', $this->spotB)->assertStatus(409)->assertJsonPath('code', 'lot_inactive');
    }

    public function test_entry_permissions(): void
    {
        $lot2 = $this->business->parkingLots()->create(['name' => 'Ikinci']);
        $unassigned = $this->staffAt($lot2, [StaffPermission::VehicleEntryExit]);
        $qrOnly = $this->staffAt($this->lot, [StaffPermission::QrVerify, StaffPermission::RecordPayment]);
        $payload = ['spot_id' => $this->spotA->id, 'plate' => '34ABC123'];

        $this->postJson($this->lotUrl('entries'), $payload)->assertStatus(401);

        foreach ([
            $qrOnly,
            $unassigned,
            $this->makeUser(UserRole::Customer),
            $this->makeUser(UserRole::PlatformAdmin),
        ] as $denied) {
            Sanctum::actingAs($denied);
            $this->postJson($this->lotUrl('entries'), $payload)->assertStatus(403);
        }

        // Baska isletmenin yoneticisi: otoparkin varligi bile sizmaz.
        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B')));
        $this->postJson($this->lotUrl('entries'), $payload)->assertStatus(404);

        $this->assertDatabaseCount('parking_sessions', 0);

        // Isletme yoneticisi dogal olarak yetkilidir.
        Sanctum::actingAs($this->admin);
        $this->postJson($this->lotUrl('entries'), $payload)->assertCreated();
    }

    public function test_walk_in_entry_and_capacity(): void
    {
        Sanctum::actingAs($this->gate);

        $this->getJson($this->lotUrl('walk-in/spots'))
            ->assertOk()
            ->assertJsonPath('allow_walk_ins', true)
            ->assertJsonCount(2, 'spots');

        $this->postJson($this->lotUrl('entries'), ['spot_id' => $this->spotA->id, 'plate' => '34 abc-123'])
            ->assertCreated()
            ->assertJsonPath('data.plate', '34ABC123')
            ->assertJsonPath('data.reservation_id', null)
            ->assertJsonPath('data.parking_spot.code', 'A01');

        $this->assertSame('occupied', $this->spotA->fresh()->status->value);
        $this->getJson($this->lotUrl('walk-in/spots'))->assertJsonCount(1, 'spots');

        // Ayni arac iki kez iceride olamaz; dolu yere ikinci arac alinamaz.
        $this->postJson($this->lotUrl('entries'), ['spot_id' => $this->spotB->id, 'plate' => '34ABC123'])
            ->assertStatus(409)->assertJsonPath('code', 'vehicle_already_inside');
        $this->postJson($this->lotUrl('entries'), ['spot_id' => $this->spotA->id, 'plate' => '06AB1234'])
            ->assertStatus(409)->assertJsonPath('code', 'spot_unavailable');

        $this->getJson($this->lotUrl('capacity'))
            ->assertOk()
            ->assertJsonPath('counts.occupied', 1)
            ->assertJsonPath('counts.available', 1);

        $this->assertSame(1, ParkingSession::withoutGlobalScopes()->count());
    }

    public function test_walk_in_rules(): void
    {
        $outOfService = $this->makeSpot($this->lot, 'A03', 'out_of_service');
        $soon = $this->makeSpot($this->lot, 'A04');
        $later = $this->makeSpot($this->lot, 'A05');
        $free = $this->makeSpot($this->lot, 'A06');
        $lot2 = $this->business->parkingLots()->create(['name' => 'Ikinci']);
        $foreignSpot = $this->makeSpot($lot2, 'B01');

        [$c1, $v1] = $this->customerWithVehicle('06AB1234');
        [$c2, $v2] = $this->customerWithVehicle('35DE4567');
        [$c3, $v3] = $this->customerWithVehicle('06KL789');

        $t30 = now()->copy()->addMinutes(30);
        $t120 = now()->copy()->addHours(2);
        $t10 = now()->copy()->addMinutes(10);

        $this->reservation($this->lot, $soon, $c1, $v1, $t30, $t30->copy()->addHours(2));
        $this->reservation($this->lot, $later, $c2, $v2, $t120, $t120->copy()->addHours(2));
        $this->reservation($this->lot, $this->spotB, $c3, $v3, $t10, $t10->copy()->addHours(2));

        Sanctum::actingAs($this->gate);

        // Yakinda rezervasyonu olan, hizmet disi yerler listede yok: A01, A05, A06.
        $this->getJson($this->lotUrl('walk-in/spots'))->assertOk()->assertJsonCount(3, 'spots');

        $this->postJson($this->lotUrl('entries'), ['spot_id' => $outOfService->id, 'plate' => '34ABC123'])
            ->assertStatus(409)->assertJsonPath('code', 'spot_unavailable');
        $this->postJson($this->lotUrl('entries'), ['spot_id' => $soon->id, 'plate' => '34ABC123'])
            ->assertStatus(409)->assertJsonPath('code', 'spot_reserved');

        // Rezervasyon saati gelmis aracin walk-in olarak alinmasi engellenir.
        $this->postJson($this->lotUrl('entries'), ['spot_id' => $free->id, 'plate' => '06KL789'])
            ->assertStatus(409)->assertJsonPath('code', 'has_reservation');

        // Rezervasyonu 2 saat sonra olan yer, tampon disinda kaldigi icin alinabilir.
        $this->postJson($this->lotUrl('entries'), ['spot_id' => $later->id, 'plate' => '34ABC123'])->assertCreated();

        // Girdi dogrulamalari.
        $this->postJson($this->lotUrl('entries'), ['spot_id' => $free->id, 'plate' => 'plaka-degil'])
            ->assertStatus(422)->assertJsonValidationErrors('plate');
        $this->postJson($this->lotUrl('entries'), ['spot_id' => $free->id, 'code' => 'PKY1.x', 'plate' => '06ZZ999'])
            ->assertStatus(422);
        $this->postJson($this->lotUrl('entries'), ['plate' => '06ZZ999'])->assertStatus(422);
        $this->postJson($this->lotUrl('entries'), ['spot_id' => $foreignSpot->id, 'plate' => '06ZZ999'])
            ->assertStatus(422)->assertJsonValidationErrors('spot_id');

        $this->assertSame(1, ParkingSession::withoutGlobalScopes()->count());
    }

    /** Baskasinin plakasiyla rezervasyon yapan kisi, o aracin girisini engelleyemez. */
    public function test_a_strangers_reservation_does_not_keep_the_car_out(): void
    {
        [$stranger, $vehicle] = $this->customerWithVehicle('34ABC123');
        $start = now()->copy()->addMinutes(10);
        $reservation = $this->reservation($this->lot, $this->spotB, $stranger, $vehicle, $start, $start->copy()->addHours(2));

        Sanctum::actingAs($this->gate);

        $entry = ['spot_id' => $this->spotA->id, 'plate' => '34ABC123'];

        $this->postJson($this->lotUrl('entries'), $entry)->assertStatus(409)->assertJsonPath('code', 'has_reservation');

        $this->postJson($this->lotUrl('entries'), $entry + ['reservation_disowned' => true])
            ->assertCreated()
            ->assertJsonPath('data.reservation_id', null);

        $this->assertSame('confirmed', $reservation->fresh()->status->value);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reservation.disowned_at_gate']);
    }

    public function test_walk_ins_can_be_disabled_without_affecting_reservations(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $start = now()->copy()->addMinutes(5);
        $code = $this->qrFor($this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $start->copy()->addHours(2)));

        $settings = $this->lotUrl('walk-in-settings');

        Sanctum::actingAs($this->gate);
        $this->patchJson($settings, ['allow_walk_ins' => false])->assertStatus(403);

        Sanctum::actingAs($this->admin);
        $this->patchJson($settings, [])->assertStatus(422);
        $this->patchJson($settings, ['allow_walk_ins' => false])
            ->assertOk()
            ->assertJsonPath('data.allow_walk_ins', false);
        $this->assertDatabaseHas('audit_logs', ['action' => 'parking_lot.walk_in_setting_changed']);

        Sanctum::actingAs($this->gate);
        $this->getJson($this->lotUrl('walk-in/spots'))
            ->assertOk()
            ->assertJsonPath('allow_walk_ins', false)
            ->assertJsonCount(0, 'spots');
        $this->postJson($this->lotUrl('entries'), ['spot_id' => $this->spotB->id, 'plate' => '06AB1234'])
            ->assertStatus(409)->assertJsonPath('code', 'walk_ins_disabled');

        // Rezervasyonlu giris etkilenmez.
        $this->postJson($this->lotUrl('entries'), ['code' => $code, 'plate' => '34ABC123'])->assertCreated();

        Sanctum::actingAs($this->admin);
        $this->patchJson($settings, ['allow_walk_ins' => true])->assertOk()->assertJsonPath('data.allow_walk_ins', true);

        $this->enterWalkIn('06AB1234', $this->spotB)->assertCreated();
    }
}
