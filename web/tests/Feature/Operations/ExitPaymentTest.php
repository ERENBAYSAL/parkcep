<?php

namespace Tests\Feature\Operations;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\ParkingSession;
use App\Models\Payment;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsOperations;
use Tests\TestCase;

class ExitPaymentTest extends TestCase
{
    use BuildsOperations, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpOperationsWorld();
    }

    public function test_full_cycle_for_a_walk_in(): void
    {
        $id = $this->enterWalkIn()->assertCreated()->json('data.id');

        $this->travel(75)->minutes();

        // 60 TL/saat, 75 dakika: tam saate yuvarlanmadan 75,00 TL.
        $this->checkoutSession($id)
            ->assertOk()
            ->assertJsonPath('data.checkout.fee_kurus', 7500)
            ->assertJsonPath('data.checkout.formatted', '75,00 TL')
            ->assertJsonPath('data.checkout.valid', true);

        $this->payFor($id, 'cash')
            ->assertCreated()
            ->assertJsonPath('data.amount_kurus', 7500)
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.method', 'cash');

        $this->exitSession($id)
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.fee.fee_kurus', 7500)
            ->assertJsonPath('data.duration_minutes', 75);

        $this->assertSame('available', $this->spotA->fresh()->status->value);

        $row = ParkingSession::withoutGlobalScopes()->findOrFail($id);
        $this->assertNull($row->active_spot_id);
        $this->assertNull($row->active_plate);
        $this->assertSame($this->gate->id, $row->exit_by_id);

        foreach (['session.entry', 'session.checkout', 'payment.created', 'session.exit'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['action' => $action]);
        }

        // Cikistan sonra ayni arac ve yer yeniden kullanilabilir.
        $this->enterWalkIn()->assertCreated();
    }

    public function test_exit_requires_a_paid_payment_when_the_fee_is_positive(): void
    {
        $id = $this->enterWalkIn()->assertCreated()->json('data.id');

        $this->travel(60)->minutes();

        // Odeme kaydi yok.
        $this->exitSession($id)
            ->assertStatus(409)
            ->assertJsonPath('code', 'payment_required')
            ->assertJsonPath('fee_kurus', 6000);

        // Beklemede kayit cikisa yetmez.
        $this->checkoutSession($id)->assertOk();
        $paymentId = $this->payFor($id, 'card', 'pending')
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->json('data.id');

        $this->exitSession($id)->assertStatus(409)->assertJsonPath('code', 'payment_pending');
        $this->assertSame('active', ParkingSession::withoutGlobalScopes()->find($id)->status->value);

        $this->postJson($this->lotUrl("payments/{$paymentId}/mark-paid"))
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonStructure(['data' => ['paid_at']]);

        $this->postJson($this->lotUrl("payments/{$paymentId}/mark-paid"))
            ->assertStatus(409)->assertJsonPath('code', 'already_paid');

        $this->exitSession($id)->assertOk()->assertJsonPath('data.fee.fee_kurus', 6000);
    }

    public function test_zero_fee_exit_needs_no_payment(): void
    {
        // Ilk 30 dakika ucretsiz yeni tarife.
        $this->makeTariff(6000, 30, null, now()->copy()->subHour());

        $id = $this->enterWalkIn()->assertCreated()->json('data.id');
        $this->travel(10)->minutes();

        $this->exitSession($id)
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.fee.fee_kurus', 0);

        // Ucret sifirsa odeme kaydi da olusturulamaz.
        $second = $this->enterWalkIn()->assertCreated()->json('data.id');
        $this->travel(5)->minutes();
        $this->checkoutSession($second)->assertOk()->assertJsonPath('data.checkout.fee_kurus', 0);
        $this->payFor($second)->assertStatus(409)->assertJsonPath('code', 'no_payment_needed');
        $this->exitSession($second)->assertOk();

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_duplicate_payments_are_prevented_and_pending_records_are_editable(): void
    {
        $id = $this->enterWalkIn()->assertCreated()->json('data.id');
        $this->travel(60)->minutes();

        // Fiyat hesaplanmadan odeme olusturulamaz.
        $this->payFor($id)->assertStatus(409)->assertJsonPath('code', 'checkout_required');

        $this->checkoutSession($id)->assertOk();
        $first = $this->payFor($id, 'cash', 'pending')->assertCreated()->json('data.id');

        $this->payFor($id)->assertStatus(409)->assertJsonPath('code', 'payment_exists');
        $this->assertDatabaseCount('payments', 1);

        // Beklemedeki kaydin yontemi degistirilebilir.
        $this->patchJson($this->lotUrl("payments/{$first}"), ['method' => 'card'])
            ->assertOk()->assertJsonPath('data.method', 'card');
        $this->patchJson($this->lotUrl("payments/{$first}"), ['method' => 'havale'])->assertStatus(422);

        // Iptal icin gerekce zorunlu; yetkili personel beklemedeki kaydi iptal edebilir.
        $this->postJson($this->lotUrl("payments/{$first}/cancel"), [])
            ->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson($this->lotUrl("payments/{$first}/cancel"), ['reason' => 'Yanlis yontem'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancel_reason', 'Yanlis yontem');

        $this->assertNull(Payment::withoutGlobalScopes()->find($first)->active_session_id);

        // Iptalden sonra yeni kayit olusturulabilir; iptal edilen kayit gecmiste kalir.
        $second = $this->payFor($id)->assertCreated()->json('data.id');
        $this->assertNotSame($first, $second);

        $this->getJson($this->lotUrl("sessions/{$id}/payments"))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.status', 'cancelled')
            ->assertJsonPath('data.1.status', 'paid');

        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.updated']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.cancelled']);
    }

    public function test_paid_payments_are_not_editable_and_only_admin_cancels_them(): void
    {
        $id = $this->enterWalkIn()->assertCreated()->json('data.id');
        $this->travel(60)->minutes();
        $this->checkoutSession($id)->assertOk();
        $paymentId = $this->payFor($id)->assertCreated()->json('data.id');

        $this->patchJson($this->lotUrl("payments/{$paymentId}"), ['method' => 'card'])
            ->assertStatus(409)->assertJsonPath('code', 'payment_locked');

        // Personel alinmis odemeyi iptal edemez.
        $this->postJson($this->lotUrl("payments/{$paymentId}/cancel"), ['reason' => 'Yanlis'])
            ->assertStatus(403)->assertJsonPath('code', 'paid_cancel_requires_admin');

        Sanctum::actingAs($this->admin);
        $this->postJson($this->lotUrl("payments/{$paymentId}/cancel"), ['reason' => 'Yanlis tutar girildi'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson($this->lotUrl("payments/{$paymentId}/cancel"), ['reason' => 'Tekrar'])
            ->assertStatus(409)->assertJsonPath('code', 'already_cancelled');

        // Kaydi iptal edilen islem odemeden cikamaz; yeni dogru kayitla cikabilir.
        $this->exitSession($id)->assertStatus(409)->assertJsonPath('code', 'payment_required');
        $this->payFor($id, 'card')->assertCreated();
        $this->exitSession($id)->assertOk();

        // Iptal edilen kayit silinmeden gecmiste durur.
        $this->assertSame(2, Payment::withoutGlobalScopes()->where('parking_session_id', $id)->count());
    }

    public function test_exit_within_the_window_uses_the_locked_fee(): void
    {
        $id = $this->enterWalkIn()->assertCreated()->json('data.id');

        $this->travel(60)->minutes();
        $checkedOutAt = now()->copy();

        $this->checkoutSession($id)->assertOk()->assertJsonPath('data.checkout.fee_kurus', 6000);
        $this->payFor($id)->assertCreated();

        // 10 dakika sonra (pencere: 15 dk) cikis: ucret kilitli tutardir, gercek sure ise 70 dakikadir.
        $this->travel(10)->minutes();

        $this->exitSession($id)
            ->assertOk()
            ->assertJsonPath('data.fee.fee_kurus', 6000)
            ->assertJsonPath('data.duration_minutes', 70);

        $row = ParkingSession::withoutGlobalScopes()->findOrFail($id);
        $this->assertSame($checkedOutAt->getTimestamp(), $row->billed_until->getTimestamp());
    }

    public function test_exit_after_the_window_requires_a_new_payment(): void
    {
        $id = $this->enterWalkIn()->assertCreated()->json('data.id');

        $this->travel(60)->minutes();
        $this->checkoutSession($id)->assertOk();
        $this->payFor($id)->assertCreated();

        // Fiyat suresi doldu: guncel ucret (80 dk) odenen tutari asiyor.
        $this->travel(20)->minutes();
        $this->exitSession($id)
            ->assertStatus(409)
            ->assertJsonPath('code', 'payment_insufficient')
            ->assertJsonPath('paid_kurus', 6000)
            ->assertJsonPath('fee_kurus', 8000);

        $paymentId = Payment::withoutGlobalScopes()->where('parking_session_id', $id)->value('id');

        Sanctum::actingAs($this->admin);
        $this->postJson($this->lotUrl("payments/{$paymentId}/cancel"), ['reason' => 'Sure doldu'])->assertOk();

        $this->checkoutSession($id)->assertOk()->assertJsonPath('data.checkout.fee_kurus', 8000);
        $this->payFor($id)->assertCreated()->assertJsonPath('data.amount_kurus', 8000);
        $this->exitSession($id)
            ->assertOk()
            ->assertJsonPath('data.fee.fee_kurus', 8000)
            ->assertJsonPath('data.duration_minutes', 80);
    }

    public function test_tariff_change_does_not_affect_a_running_session(): void
    {
        $id = $this->enterWalkIn('34ABC123', $this->spotA)->assertCreated()->json('data.id');

        // Giristen sonra tarife iki katina cikiyor.
        $this->makeTariff(12000, 0, null, now()->copy());

        $this->travel(60)->minutes();

        Sanctum::actingAs($this->gate);
        $this->checkoutSession($id)->assertOk()->assertJsonPath('data.checkout.fee_kurus', 6000);

        // Yeni giren arac guncel tarifeyle ucretlenir.
        $newId = $this->enterWalkIn('06AB1234', $this->spotB)->assertCreated()->json('data.id');
        $this->assertSame(
            12000,
            ParkingSession::withoutGlobalScopes()->findOrFail($newId)->tariff_terms['hourly_rate_kurus']
        );
        $this->getJson($this->lotUrl('fee-preview?duration_minutes=60'))->assertJsonPath('fee_kurus', 12000);
    }

    public function test_reservation_cycle_completes_the_reservation(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $start = now()->copy()->addMinutes(5);
        $reservation = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $start->copy()->addHours(3));
        $code = $this->qrFor($reservation);

        Sanctum::actingAs($this->gate);
        $id = $this->postJson($this->lotUrl('entries'), ['code' => $code, 'plate' => '34ABC123'])
            ->assertCreated()->json('data.id');

        $this->travel(125)->minutes();

        $this->checkoutSession($id)->assertOk()->assertJsonPath('data.checkout.fee_kurus', 12500);
        $this->payFor($id)->assertCreated();
        $this->exitSession($id)->assertOk()->assertJsonPath('data.fee.formatted', '125,00 TL');

        $this->assertSame('completed', $reservation->fresh()->status->value);
        $this->assertSame('available', $this->spotA->fresh()->status->value);

        $this->postJson($this->lotUrl('qr/verify'), ['code' => $code])
            ->assertOk()
            ->assertJsonPath('valid', false)
            ->assertJsonPath('reason', 'used');
    }

    public function test_access_rules_and_completed_sessions(): void
    {
        $id = $this->enterWalkIn()->assertCreated()->json('data.id');
        $this->travel(60)->minutes();
        $this->checkoutSession($id)->assertOk();
        $paymentId = $this->payFor($id)->assertCreated()->json('data.id');

        $entryOnly = $this->staffAt($this->lot, [StaffPermission::VehicleEntryExit]);
        $payOnly = $this->staffAt($this->lot, [StaffPermission::RecordPayment]);

        // Giris-cikis yetkisi olan ama odeme yetkisi olmayan personel odeme olusturamaz.
        Sanctum::actingAs($entryOnly);
        $this->postJson($this->lotUrl("payments/{$paymentId}/cancel"), ['reason' => 'x'])->assertStatus(403);
        $this->patchJson($this->lotUrl("payments/{$paymentId}"), ['method' => 'card'])->assertStatus(403);
        $this->getJson($this->lotUrl("sessions/{$id}/payments"))->assertOk();

        // Odeme yetkisi olan ama giris-cikis yetkisi olmayan personel cikis yaptiramaz.
        Sanctum::actingAs($payOnly);
        $this->checkoutSession($id)->assertStatus(403);
        $this->exitSession($id)->assertStatus(403);
        $this->getJson($this->lotUrl("sessions/{$id}"))->assertOk();

        // Baska isletme: 404. Oturumsuz: 401.
        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B')));
        $this->exitSession($id)->assertStatus(404);
        $this->checkoutSession($id)->assertStatus(404);
        $this->getJson($this->lotUrl("sessions/{$id}/payments"))->assertStatus(404);

        $this->app['auth']->forgetGuards();
        $this->postJson($this->lotUrl("sessions/{$id}/exit"))->assertStatus(401);

        Sanctum::actingAs($this->gate);
        $this->exitSession($id)->assertOk();

        // Tamamlanmis islem tekrar islenemez; odeme kayitlari degistirilemez.
        $this->exitSession($id)->assertStatus(409)->assertJsonPath('code', 'session_completed');
        $this->checkoutSession($id)->assertStatus(409)->assertJsonPath('code', 'session_completed');
        $this->payFor($id)->assertStatus(409)->assertJsonPath('code', 'session_completed');

        Sanctum::actingAs($this->admin);
        $this->postJson($this->lotUrl("payments/{$paymentId}/cancel"), ['reason' => 'Gecikmis iptal'])
            ->assertStatus(409)->assertJsonPath('code', 'session_completed');

        $this->assertSame('paid', Payment::withoutGlobalScopes()->find($paymentId)->status->value);
    }

    public function test_session_listing_and_plate_search(): void
    {
        $first = $this->enterWalkIn('34ABC123', $this->spotA)->assertCreated()->json('data.id');
        $second = $this->enterWalkIn('06AB1234', $this->spotB)->assertCreated()->json('data.id');

        $this->getJson($this->lotUrl('sessions'))->assertOk()->assertJsonCount(2, 'data');
        $this->getJson($this->lotUrl('sessions?status=active'))->assertOk()->assertJsonCount(2, 'data');
        $this->getJson($this->lotUrl('sessions?plate='.urlencode('34 abc 123')))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $first);
        $this->getJson($this->lotUrl('sessions?status=completed'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($this->lotUrl('sessions?status=bilinmeyen'))->assertStatus(422);

        // Hic zaman gecmediyse ucret sifirdir ve odeme gerekmez.
        $this->exitSession($second)->assertOk()->assertJsonPath('data.fee.fee_kurus', 0);

        $this->getJson($this->lotUrl('sessions?status=completed'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $second);
        $this->getJson($this->lotUrl('sessions?status=active'))->assertOk()->assertJsonCount(1, 'data');

        Sanctum::actingAs($this->staffAt($this->lot, []));
        $this->getJson($this->lotUrl('sessions'))->assertStatus(403);

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B')));
        $this->getJson($this->lotUrl('sessions'))->assertStatus(404);
    }

    public function test_database_rejects_double_occupancy_and_duplicate_payments(): void
    {
        $id = $this->enterWalkIn()->assertCreated()->json('data.id');
        $this->travel(60)->minutes();
        $this->checkoutSession($id)->assertOk();
        $this->payFor($id)->assertCreated();

        // Uygulama kurallari atlansa bile veritabani ayni yerin/odemenin ikinci kez kaydini reddeder.
        $session = ParkingSession::withoutGlobalScopes()->findOrFail($id);
        $duplicate = $session->replicate();
        $duplicate->forceFill(['plate' => '06ZZ999', 'active_plate' => '06ZZ999']);

        try {
            $duplicate->save();
            $this->fail('Ayni park yeri icin ikinci aktif islem kaydedilebildi.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        $payment = Payment::withoutGlobalScopes()->where('parking_session_id', $id)->firstOrFail();
        $copy = $payment->replicate();

        try {
            $copy->save();
            $this->fail('Ayni islem icin ikinci aktif odeme kaydedilebildi.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(1, ParkingSession::withoutGlobalScopes()->count());
        $this->assertSame(1, Payment::withoutGlobalScopes()->count());
    }
}
