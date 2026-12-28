<?php

namespace Tests\Feature\Operations;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\ParkingSession;
use App\Models\Payment;
use App\Models\PaymentAdjustment;
use App\Models\SessionCorrection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\Concerns\BuildsOperations;
use Tests\TestCase;

class SessionCorrectionTest extends TestCase
{
    use BuildsOperations, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpOperationsWorld();
    }

    private function url(int $session, string $suffix = ''): string
    {
        return $this->lotUrl("sessions/{$session}/corrections".$suffix);
    }

    /** 2 saatlik tamamlanmis islem: 120 TL, odendi. Giris dakikaya yuvarlanir (ucret hesabi net olsun). Donus: islem id. */
    private function completedSession(string $plate = '34ABC123', $spot = null): int
    {
        $this->travelTo(now()->startOfMinute());

        $entered = $spot === null ? $this->enterWalkIn($plate) : $this->enterWalkIn($plate, $spot);
        $id = $entered->assertCreated()->json('data.id');

        $this->travel(2)->hours();

        Sanctum::actingAs($this->gate);
        $this->checkoutSession($id)->assertOk();
        $this->payFor($id)->assertCreated();
        $this->exitSession($id)->assertOk()->assertJsonPath('data.status', 'completed');

        return $id;
    }

    private function staffWith(array $permissions)
    {
        $staff = $this->makeUser(UserRole::Staff, $this->business);
        $staff->assignedParkingLots()->attach($this->lot->id);

        foreach ($permissions as $permission) {
            $staff->permissions()->create(['permission' => $permission]);
        }

        return $staff;
    }

    public function test_corrections_keep_the_original_and_move_money_through_signed_adjustments(): void
    {
        $id = $this->completedSession();
        $session = ParkingSession::withoutGlobalScopes()->findOrFail($id);
        $original = Payment::withoutGlobalScopes()->where('parking_session_id', $id)->firstOrFail()->method->value;
        $other = $original === 'cash' ? 'card' : 'cash';
        $entry = $session->entry_at->copy();

        Sanctum::actingAs($this->admin);

        // Onizleme hicbir sey yazmaz.
        $this->postJson($this->url($id), ['type' => 'fee', 'reason' => 'Musteri sikayeti', 'fee_kurus' => 9000, 'dry_run' => true])
            ->assertOk()
            ->assertJsonPath('preview.fee_before_kurus', 12000)
            ->assertJsonPath('preview.fee_after_kurus', 9000)
            ->assertJsonPath('preview.delta_kurus', -3000)
            ->assertJsonPath('preview.delta_formatted', '-30,00 TL')
            ->assertJsonPath('preview.needs_settlement', true);

        $this->assertDatabaseCount('session_corrections', 0);
        $this->assertDatabaseCount('payment_adjustments', 0);

        // Ucret farki varsa tahsilat/iade yontemi zorunlu.
        $this->postJson($this->url($id), ['type' => 'fee', 'reason' => 'Musteri sikayeti', 'fee_kurus' => 9000])
            ->assertStatus(422)
            ->assertJsonValidationErrors('settlement_method');

        // 1) 120 TL -> 90 TL
        $this->postJson($this->url($id), ['type' => 'fee', 'reason' => 'Musteri sikayeti', 'fee_kurus' => 9000, 'settlement_method' => $original])
            ->assertCreated()
            ->assertJsonPath('data.delta_kurus', -3000)
            ->assertJsonPath('data.created_by.id', $this->admin->id)
            ->assertJsonPath('state.fee_kurus', 9000);

        // 2) 90 TL -> 95 TL
        $this->postJson($this->url($id), ['type' => 'fee', 'reason' => 'Indirim kismen geri alindi', 'fee_kurus' => 9500, 'settlement_method' => $original])
            ->assertCreated()
            ->assertJsonPath('data.delta_kurus', 500);

        // 3) Cikis saati bir saat erken: 60 TL
        $this->postJson($this->url($id), [
            'type' => 'times',
            'reason' => 'Cikis saati yanlis girilmis',
            'exit_at' => $entry->copy()->addHour()->toIso8601String(),
            'settlement_method' => $original,
        ])
            ->assertCreated()
            ->assertJsonPath('data.after.fee_kurus', 6000)
            ->assertJsonPath('data.delta_kurus', -3500);

        // 4) Odeme yontemi duzeltmesi: net toplam degismez
        $this->postJson($this->url($id), ['type' => 'payment_method', 'reason' => 'Kartla odenmis', 'payment_method' => $other])
            ->assertCreated()
            ->assertJsonPath('data.delta_kurus', 0)
            ->assertJsonPath('state.payment_method', $other);

        // Asil kayitlar degismedi.
        $this->assertSame(12000, (int) $session->fresh()->fee_kurus);
        $payment = Payment::withoutGlobalScopes()->where('parking_session_id', $id)->firstOrFail();
        $this->assertSame(12000, (int) $payment->amount_kurus);
        $this->assertSame($original, $payment->method->value);

        $this->assertSame(4, SessionCorrection::withoutGlobalScopes()->count());
        $this->assertSame(5, PaymentAdjustment::withoutGlobalScopes()->count());
        $this->assertSame(-6000, (int) PaymentAdjustment::withoutGlobalScopes()->sum('amount_kurus'));
        $this->assertSame(4, AuditLog::where('action', 'session.corrected')->count());

        // Gecmis ve gecerli degerler.
        $this->getJson($this->url($id))
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('state.fee_kurus', 6000)
            ->assertJsonPath('state.payment_method', $other)
            ->assertJsonPath('state.corrections_count', 4)
            ->assertJsonPath('can_correct', true);

        // Gelir raporu: asil odeme + duzeltmeler = gecerli ucret.
        $range = 'date_from='.now('Europe/Istanbul')->subDay()->format('Y-m-d').'&date_to='.now('Europe/Istanbul')->addDay()->format('Y-m-d');

        $report = $this->getJson("/api/v1/reports/revenue?{$range}")
            ->assertOk()
            ->assertJsonPath('summary.parking_collected_kurus', 12000)
            ->assertJsonPath('summary.adjustments_kurus', -6000)
            ->assertJsonPath('summary.collected_kurus', 6000)
            ->assertJsonPath('summary.'.$original.'_kurus', -6000)
            ->assertJsonPath('summary.'.$other.'_kurus', 12000)
            ->assertJsonPath('meta.total', 6);

        $kinds = collect($report->json('data'))->pluck('kind')->countBy()->all();
        $this->assertEquals(['parking' => 1, 'adjustment' => 5], $kinds);

        // Eksi tutarli satirlar CSV ve PDF'de de sorunsuz cikar.
        $csv = $this->get("/api/v1/reports/revenue/export?format=csv&{$range}")->assertOk();
        $this->assertStringContainsString('-30,00', $csv->streamedContent());
        $this->get("/api/v1/reports/revenue/export?format=pdf&{$range}")->assertOk();
    }

    public function test_time_corrections_are_validated(): void
    {
        $id = $this->completedSession();
        $session = ParkingSession::withoutGlobalScopes()->findOrFail($id);
        $entry = $session->entry_at->copy();
        $base = ['type' => 'times', 'reason' => 'Saat hatasi duzeltildi', 'settlement_method' => 'cash'];

        Sanctum::actingAs($this->admin);

        $this->postJson($this->url($id), $base)->assertStatus(422)->assertJsonValidationErrors('entry_at');

        $this->postJson($this->url($id), $base + ['exit_at' => $entry->copy()->subMinutes(5)->toIso8601String()])
            ->assertStatus(422)->assertJsonValidationErrors('exit_at');

        $this->postJson($this->url($id), $base + ['exit_at' => now()->addHour()->toIso8601String()])
            ->assertStatus(422)->assertJsonValidationErrors('exit_at');

        $this->postJson($this->url($id), $base + ['entry_at' => $entry->toIso8601String()])
            ->assertStatus(422)->assertJsonValidationErrors('entry_at');

        // Gerekce zorunlu ve en az 5 karakter.
        $this->postJson($this->url($id), ['type' => 'fee', 'fee_kurus' => 100])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson($this->url($id), ['type' => 'fee', 'fee_kurus' => 100, 'reason' => 'abc'])->assertStatus(422)->assertJsonValidationErrors('reason');

        // Ucret zaten bu tutar.
        $this->postJson($this->url($id), ['type' => 'fee', 'fee_kurus' => 12000, 'reason' => 'Ayni tutar'])
            ->assertStatus(422)->assertJsonValidationErrors('fee_kurus');

        $this->assertDatabaseCount('session_corrections', 0);
    }

    public function test_corrected_times_cannot_overlap_another_session_of_the_same_plate(): void
    {
        $id = $this->completedSession('34ABC123');
        $first = ParkingSession::withoutGlobalScopes()->findOrFail($id);

        // Ayni plaka tekrar girer ve iceride kalir.
        $this->enterWalkIn('34ABC123')->assertCreated();
        $this->travel(1)->hours();

        Sanctum::actingAs($this->admin);

        $this->postJson($this->url($id), [
            'type' => 'times',
            'reason' => 'Cikis gec girilmis',
            'exit_at' => $first->exit_at->copy()->addMinutes(30)->toIso8601String(),
            'settlement_method' => 'cash',
        ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'time_overlap');

        $this->assertDatabaseCount('session_corrections', 0);
    }

    public function test_only_completed_sessions_with_a_paid_payment_can_be_corrected(): void
    {
        // Icerideki arac: duzeltme yok.
        $active = $this->enterWalkIn('34ABC123')->assertCreated()->json('data.id');

        Sanctum::actingAs($this->admin);
        $this->postJson($this->url($active), ['type' => 'fee', 'fee_kurus' => 100, 'reason' => 'Deneme duzeltme', 'settlement_method' => 'cash'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'session_not_completed');

        // Ucretsiz cikis: odeme kaydi yok, yontem duzeltilemez.
        $free = $this->enterWalkIn('06AB1234', $this->spotB)->assertCreated()->json('data.id');
        Sanctum::actingAs($this->gate);
        $this->checkoutSession($free)->assertOk()->assertJsonPath('data.checkout.fee_kurus', 0);
        $this->exitSession($free)->assertOk();

        Sanctum::actingAs($this->admin);
        $this->postJson($this->url($free), ['type' => 'payment_method', 'payment_method' => 'card', 'reason' => 'Deneme duzeltme'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'no_paid_payment');

        // Ayni yonteme duzeltme anlamsiz.
        $paid = $this->completedSession('35DE4567', $this->spotB);
        $current = Payment::withoutGlobalScopes()->where('parking_session_id', $paid)->firstOrFail()->method->value;

        Sanctum::actingAs($this->admin);
        $this->postJson($this->url($paid), ['type' => 'payment_method', 'payment_method' => $current, 'reason' => 'Deneme duzeltme'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('payment_method');
    }

    public function test_access_rules(): void
    {
        $id = $this->completedSession();
        $payload = ['type' => 'fee', 'fee_kurus' => 9000, 'reason' => 'Musteri sikayeti', 'settlement_method' => 'cash'];
        $outsider = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B'));
        $editorOnly = $this->staffWith([StaffPermission::EditSpots]);
        $payer = $this->staffWith([StaffPermission::RecordPayment]);

        $this->app['auth']->forgetGuards();
        $this->getJson($this->url($id))->assertStatus(401);
        $this->postJson($this->url($id), $payload)->assertStatus(401);

        // Personel gecmisi gorur ama duzeltme ekleyemez.
        foreach ([$this->gate, $payer] as $staff) {
            Sanctum::actingAs($staff);
            $this->getJson($this->url($id))->assertOk()->assertJsonPath('can_correct', false);
            $this->postJson($this->url($id), $payload)->assertStatus(403);
        }

        // Ilgisiz izinli personel, musteri ve platform yoneticisi hicbir sey goremez.
        foreach ([$editorOnly, $this->makeUser(UserRole::Customer), $this->makeUser(UserRole::PlatformAdmin)] as $denied) {
            Sanctum::actingAs($denied);
            $this->getJson($this->url($id))->assertStatus(403);
            $this->postJson($this->url($id), $payload)->assertStatus(403);
        }

        // Baska isletmenin yoneticisi: kayit varligi sizmaz.
        Sanctum::actingAs($outsider);
        $this->getJson($this->url($id))->assertStatus(404);
        $this->postJson($this->url($id), $payload)->assertStatus(404);

        $this->assertDatabaseCount('session_corrections', 0);
    }

    public function test_the_summary_lists_only_corrected_sessions(): void
    {
        $corrected = $this->completedSession('34ABC123');
        $untouched = $this->completedSession('06AB1234');

        Sanctum::actingAs($this->admin);
        $this->postJson($this->url($corrected), ['type' => 'fee', 'fee_kurus' => 9000, 'reason' => 'Musteri sikayeti', 'settlement_method' => 'cash'])->assertCreated();
        $this->postJson($this->url($corrected), ['type' => 'fee', 'fee_kurus' => 8000, 'reason' => 'Ek indirim verildi', 'settlement_method' => 'cash'])->assertCreated();

        Sanctum::actingAs($this->gate);
        $this->getJson($this->lotUrl("corrections/summary?ids={$corrected},{$untouched},999999"))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.session_id', $corrected)
            ->assertJsonPath('data.0.count', 2)
            ->assertJsonPath('data.0.fee_kurus', 8000);

        $this->getJson($this->lotUrl('corrections/summary'))->assertOk()->assertJsonPath('data', []);

        Sanctum::actingAs($this->staffWith([StaffPermission::EditSpots]));
        $this->getJson($this->lotUrl("corrections/summary?ids={$corrected}"))->assertStatus(403);
    }

    public function test_correction_records_are_immutable(): void
    {
        $id = $this->completedSession();

        Sanctum::actingAs($this->admin);
        $this->postJson($this->url($id), ['type' => 'fee', 'fee_kurus' => 9000, 'reason' => 'Musteri sikayeti', 'settlement_method' => 'cash'])->assertCreated();

        $correction = SessionCorrection::withoutGlobalScopes()->firstOrFail();
        $adjustment = PaymentAdjustment::withoutGlobalScopes()->firstOrFail();

        foreach ([
            function () use ($correction) {
                $correction->reason = 'degistirildi';
                $correction->save();
            },
            fn () => $correction->delete(),
            function () use ($adjustment) {
                $adjustment->amount_kurus = 1;
                $adjustment->save();
            },
            fn () => $adjustment->delete(),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Degistirilemez kayit degistirilebildi.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame('Musteri sikayeti', $correction->fresh()->reason);
    }
}
