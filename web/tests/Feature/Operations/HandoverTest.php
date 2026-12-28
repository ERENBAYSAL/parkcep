<?php

namespace Tests\Feature\Operations;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\ParkingSession;
use App\Services\HandoverService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\Concerns\BuildsReports;
use Tests\TestCase;

class HandoverTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSubscriptionWorld('general');
    }

    private function setMode(string $mode): void
    {
        Sanctum::actingAs($this->admin);

        $this->patchJson($this->lotUrl('handover-settings'), ['mode' => $mode])
            ->assertOk()
            ->assertJsonPath('data.handover_mode', $mode);
    }

    private function enter(string $plate, array $extra = []): TestResponse
    {
        Sanctum::actingAs($this->gate);

        return $this->postJson($this->lotUrl('entries'), ['plate' => $plate, 'spot_id' => $this->spotA->id] + $extra);
    }

    /** Arac iki saat kalir (120 TL), ucret hesaplanir ve odeme alinir; cikisa hazir. */
    private function ready(int $id): void
    {
        $this->travel(2)->hours();

        Sanctum::actingAs($this->gate);
        $this->checkoutSession($id)->assertOk();
        $this->payFor($id)->assertCreated();
    }

    private function leave(int $id, array $body = []): TestResponse
    {
        Sanctum::actingAs($this->gate);

        return $this->postJson($this->lotUrl("sessions/{$id}/exit"), $body);
    }

    private function sessionRow(int $id): ParkingSession
    {
        return ParkingSession::withoutGlobalScopes()->findOrFail($id);
    }

    public function test_the_default_mode_stores_vehicle_details_and_never_blocks_the_exit(): void
    {
        $id = $this->enter('34ABC123', [
            'vehicle_brand' => 'Renault',
            'vehicle_model' => 'Clio',
            'vehicle_color' => 'Beyaz',
            'drop_off_name' => 'Ali Veli',
            'drop_off_phone' => '0532 111 22 33',
        ])
            ->assertCreated()
            ->assertJsonPath('pickup_code', null)
            ->assertJsonPath('data.vehicle.brand', 'Renault')
            ->assertJsonPath('data.vehicle.model', 'Clio')
            ->assertJsonPath('data.vehicle.color', 'Beyaz')
            ->assertJsonPath('data.drop_off.name', 'Ali Veli')
            ->assertJsonPath('data.drop_off.phone', '0532 111 22 33')
            ->json('data.id');

        $this->assertNull($this->sessionRow($id)->pickup_code_hash);

        $this->ready($id);

        $this->leave($id)
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.handover.type', null);
    }

    public function test_entry_details_are_validated(): void
    {
        $this->enter('34ABC123', ['drop_off_phone' => 'telefon degil'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('drop_off_phone');

        $this->enter('34ABC123', ['vehicle_brand' => str_repeat('x', 61)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('vehicle_brand');

        // Bilgiler eksikse giris kaydedilmez.
        $this->enter('34ABC123', array_fill_keys(array_keys(self::ENTRY_DETAILS), null))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['vehicle_brand' => 'Marka seçin.', 'vehicle_model', 'vehicle_color', 'drop_off_name', 'drop_off_phone']);
        $this->assertSame(0, ParkingSession::withoutGlobalScopes()->count());
    }

    public function test_strict_mode_issues_a_code_stores_only_its_digest_and_requires_it(): void
    {
        $this->setMode('strict');

        $response = $this->enter('34ABC123', ['drop_off_name' => 'Ali Veli'])->assertCreated();
        $code = $response->json('pickup_code');
        $id = $response->json('data.id');

        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertNotNull($this->sessionRow($id)->pickup_code_hash);
        $this->assertNotSame($code, $this->sessionRow($id)->pickup_code_hash);

        $this->ready($id);

        // Kodsuz cikis reddedilir.
        $this->leave($id)->assertStatus(409)->assertJsonPath('code', 'handover_required');

        // Yanlis kod: sayilir ve kalan deneme bildirilir.
        $wrong = $code === '000000' ? '111111' : '000000';
        $this->leave($id, ['pickup_code' => $wrong])
            ->assertStatus(422)
            ->assertJsonPath('code', 'pickup_code_invalid')
            ->assertJsonPath('attempts_left', 4);
        $this->assertSame(1, (int) $this->sessionRow($id)->pickup_attempts);
        $this->assertSame('active', $this->sessionRow($id)->status->value);

        // Dogru kod: cikis tamamlanir, teslim kaydi yazilir, kod ozeti silinir.
        $this->leave($id, ['pickup_code' => $code, 'pickup_name' => 'Ali Veli'])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.handover.type', 'code')
            ->assertJsonPath('data.handover.name', 'Ali Veli');

        $this->assertNull($this->sessionRow($id)->pickup_code_hash);
    }

    public function test_the_code_locks_after_five_wrong_attempts_but_the_exception_path_still_works(): void
    {
        $this->setMode('strict');

        $response = $this->enter('34ABC123', ['drop_off_name' => 'Ali Veli'])->assertCreated();
        $code = $response->json('pickup_code');
        $id = $response->json('data.id');

        $this->ready($id);

        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->leave($id, ['pickup_code' => $wrong])->assertStatus(422);
        }

        // Dogru kod bile kilitlidir.
        $this->leave($id, ['pickup_code' => $code])->assertStatus(423)->assertJsonPath('code', 'pickup_code_locked');

        // Istisna: eksik alanlar reddedilir.
        $this->leave($id, ['exception_reason' => 'Kodu kaybetti, sahibi onay verdi'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['pickup_name', 'id_checked']);

        $this->assertDatabaseMissing('audit_logs', ['action' => 'session.handover_exception']);

        // Istisna: tam bilgiyle teslim edilir ve kaydedilir.
        $this->leave($id, [
            'pickup_name' => 'Mehmet Veli',
            'pickup_phone' => '0555 000 11 22',
            'pickup_relation' => 'Kardesi',
            'exception_reason' => 'Kodu kaybetti, sahibi onay verdi',
            'id_checked' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.handover.type', 'exception')
            ->assertJsonPath('data.handover.name', 'Mehmet Veli')
            ->assertJsonPath('data.handover.relation', 'Kardesi')
            ->assertJsonPath('data.handover.reason', 'Kodu kaybetti, sahibi onay verdi')
            ->assertJsonPath('data.handover.id_checked', true);

        $log = AuditLog::where('action', 'session.handover_exception')->firstOrFail();
        $this->assertSame('Mehmet Veli', $log->metadata['pickup_name']);
        $this->assertSame('Ali Veli', $log->metadata['drop_off_name']);
        $this->assertNull($this->sessionRow($id)->pickup_code_hash);
    }

    public function test_the_former_record_setting_now_demands_the_code_too(): void
    {
        $this->lot->forceFill(['handover_mode' => 'record'])->save();

        $id = $this->enter('34ABC123')->assertCreated()->json('data.id');
        $this->ready($id);

        $this->leave($id, ['pickup_name' => 'Ali Veli'])->assertStatus(409)->assertJsonPath('code', 'handover_required');
        $this->assertSame('active', $this->sessionRow($id)->status->value);
    }

    public function test_a_session_without_a_code_needs_the_receiver_details(): void
    {
        $id = $this->enter('34ABC123')->assertCreated()->assertJsonPath('data.has_pickup_code', false)->json('data.id');

        $this->setMode('strict');
        $this->ready($id);

        $this->leave($id)->assertStatus(409)->assertJsonPath('code', 'handover_required');
        // Uydurma kod da kabul edilmez.
        $this->leave($id, ['pickup_code' => '123456'])->assertStatus(422)->assertJsonPath('code', 'pickup_code_missing');
        $this->assertSame('active', $this->sessionRow($id)->status->value);

        $this->leave($id, ['pickup_name' => 'Ali Veli', 'exception_reason' => 'Girişte kod verilmemiş', 'id_checked' => true])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');
    }

    public function test_the_plate_lookup_returns_the_details_that_prefill_the_entry_form(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');

        Sanctum::actingAs($customer);
        $this->patchJson("/api/v1/vehicles/{$vehicle->id}", ['brand' => 'Renault', 'model' => 'Clio'])->assertOk();

        $start = now()->addMinutes(10);
        $id = $this->holdAs($customer, $vehicle, $this->spotA, $start, $start->copy()->addHours(2))->assertCreated()->json('data.id');

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/reservations/{$id}/confirm")->assertOk();

        Sanctum::actingAs($this->gate);
        $this->getJson($this->lotUrl('reservations/lookup?plate=34ABC123'))
            ->assertOk()
            ->assertJsonPath('data.0.vehicle.brand', 'Renault')
            ->assertJsonPath('data.0.vehicle.model', 'Clio')
            ->assertJsonPath('data.0.customer.name', $customer->name);
    }

    public function test_receipts_describe_the_entry_and_the_exit_without_leaking_the_code(): void
    {
        $this->setMode('strict');

        $response = $this->enter('34ABC123', ['vehicle_brand' => 'Renault', 'drop_off_name' => 'Ali Veli'])->assertCreated();
        $code = $response->json('pickup_code');
        $id = $response->json('data.id');

        Sanctum::actingAs($this->gate);

        // Giris fisi (islem icerideyken).
        $entry = $this->getJson($this->lotUrl("sessions/{$id}/receipt"))
            ->assertOk()
            ->assertJsonPath('data.type', 'entry')
            ->assertJsonPath('data.number', 'G-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT))
            ->assertJsonPath('data.plate_formatted', '34 ABC 123')
            ->assertJsonPath('data.vehicle.brand', 'Renault')
            ->assertJsonPath('data.drop_off.name', 'Ali Veli')
            ->assertJsonPath('data.has_pickup_code', true)
            ->assertJsonPath('data.source', 'walk_in');

        $this->assertStringNotContainsString($code, $entry->getContent());
        $this->assertMatchesRegularExpression('/^[0-9A-F]{8}$/', $entry->json('data.verify_code'));
        $this->assertSame($entry->json('data.verify_code'), $this->getJson($this->lotUrl("sessions/{$id}/receipt"))->json('data.verify_code'));

        // Tamamlanmamis islemin cikis fisi alinamaz.
        $this->getJson($this->lotUrl("sessions/{$id}/receipt?type=exit"))->assertStatus(409)->assertJsonPath('code', 'session_not_completed');
        $this->getJson($this->lotUrl("sessions/{$id}/receipt?type=bogus"))->assertStatus(422);

        $this->ready($id);
        $this->leave($id, ['pickup_code' => $code, 'pickup_name' => 'Ali Veli'])->assertOk();

        $exit = $this->getJson($this->lotUrl("sessions/{$id}/receipt"))
            ->assertOk()
            ->assertJsonPath('data.type', 'exit')
            ->assertJsonPath('data.number', 'C-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT))
            ->assertJsonPath('data.duration_minutes', 120)
            ->assertJsonPath('data.fee.formatted', '120,00 TL')
            ->assertJsonPath('data.fee.corrected', false)
            ->assertJsonPath('data.handover.type', 'code')
            ->assertJsonPath('data.has_pickup_code', false);

        $this->assertNotSame($entry->json('data.verify_code'), $exit->json('data.verify_code'));
        $this->assertNotNull($exit->json('data.payment.method'));
        $this->assertNotNull($exit->json('data.staff.exit'));

        // Giris fisi tamamlanmis islem icin de alinabilir; teslim kodu yine yoktur.
        $this->getJson($this->lotUrl("sessions/{$id}/receipt?type=entry"))->assertOk()->assertJsonPath('data.type', 'entry');

        // Duzeltme sonrasi cikis fisi gecerli tutari gosterir.
        Sanctum::actingAs($this->admin);
        $this->postJson($this->lotUrl("sessions/{$id}/corrections"), [
            'type' => 'fee', 'fee_kurus' => 9000, 'reason' => 'Musteri sikayeti', 'settlement_method' => 'cash',
        ])->assertCreated();

        $this->getJson($this->lotUrl("sessions/{$id}/receipt"))
            ->assertOk()
            ->assertJsonPath('data.fee.formatted', '90,00 TL')
            ->assertJsonPath('data.fee.corrected', true)
            ->assertJsonPath('data.fee.original_formatted', '120,00 TL');
    }

    public function test_receipt_access_follows_the_session_permissions(): void
    {
        $id = $this->enter('34ABC123')->assertCreated()->json('data.id');

        $editor = $this->makeUser(UserRole::Staff, $this->business);
        $editor->assignedParkingLots()->attach($this->lot->id);
        $editor->permissions()->create(['permission' => StaffPermission::EditSpots]);

        foreach ([$editor, $this->makeUser(UserRole::Customer), $this->makeUser(UserRole::PlatformAdmin)] as $denied) {
            Sanctum::actingAs($denied);
            $this->getJson($this->lotUrl("sessions/{$id}/receipt"))->assertStatus(403);
        }

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B')));
        $this->getJson($this->lotUrl("sessions/{$id}/receipt"))->assertStatus(404);

        Sanctum::actingAs($this->admin);
        $this->getJson($this->lotUrl("sessions/{$id}/receipt"))->assertOk();
    }

    public function test_the_handover_mode_is_an_admin_setting(): void
    {
        Sanctum::actingAs($this->admin);

        $this->patchJson($this->lotUrl('handover-settings'), ['mode' => 'paranoid'])->assertStatus(422)->assertJsonValidationErrors('mode');
        $this->patchJson($this->lotUrl('handover-settings'), [])->assertStatus(422);

        Sanctum::actingAs($this->gate);
        $this->patchJson($this->lotUrl('handover-settings'), ['mode' => 'strict'])->assertStatus(403);

        $this->assertSame('off', $this->lot->fresh()->handover_mode);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'parking_lot.handover_settings_updated']);

        $this->setMode('strict');

        $this->assertDatabaseHas('audit_logs', ['action' => 'parking_lot.handover_settings_updated']);
        $this->assertSame('strict', $this->lot->fresh()->handover_mode);
    }

    public function test_entry_and_exit_are_undone_when_the_handover_details_cannot_be_saved(): void
    {
        $this->setMode('strict');

        $broken = fn (string $method) => $this->partialMock(
            HandoverService::class,
            fn ($mock) => $mock->shouldReceive($method)->once()->andThrow(new RuntimeException('Bağlantı koptu'))
        );

        // Giris: teslim kodu yazilamadiysa arac iceride gorunmez ve yer bos kalir.
        $broken('recordEntry');
        $this->enter('34ABC123')->assertStatus(500);
        $this->assertSame(0, ParkingSession::withoutGlobalScopes()->count());
        $this->assertSame('available', $this->spotA->fresh()->status->value);

        $this->app->forgetInstance(HandoverService::class);
        $entered = $this->enter('34ABC123')->assertCreated();
        $id = $entered->json('data.id');
        $this->ready($id);

        // Cikis: teslim bilgisi yazilamadiysa arac iceride kalir ve cikis yeniden denenebilir.
        $broken('recordExit');
        $this->leave($id, ['pickup_code' => $entered->json('pickup_code')])->assertStatus(500);
        $this->assertSame('active', $this->sessionRow($id)->status->value);

        $this->app->forgetInstance(HandoverService::class);
        $this->leave($id, ['pickup_code' => $entered->json('pickup_code')])->assertOk();
    }
}
