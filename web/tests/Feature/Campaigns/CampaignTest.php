<?php

namespace Tests\Feature\Campaigns;

use App\Enums\UserRole;
use App\Models\ParkingSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsOperations;
use Tests\TestCase;

class CampaignTest extends TestCase
{
    use BuildsOperations, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Çarşamba, Türkiye saatiyle 12:00; saatlik ücret 60 TL.
        Carbon::setTestNow(Carbon::parse('2026-12-30 09:00:00', 'UTC'));
        $this->setUpOperationsWorld();
    }

    private function create(array $override = []): TestResponse
    {
        Sanctum::actingAs($this->admin);

        return $this->postJson('/api/v1/campaigns', $override + [
            'name' => 'Yılbaşı',
            'discount_type' => 'percent',
            'discount_value' => 20,
            'audience' => 'all',
            'starts_on' => '2026-12-30',
            'ends_on' => '2027-01-02',
        ]);
    }

    private function stay(int $minutes, string $plate = '34ABC123'): int
    {
        $id = $this->enterWalkIn($plate)->assertCreated()->json('data.id');
        $this->travel($minutes)->minutes();
        Sanctum::actingAs($this->gate);

        return $id;
    }

    public function test_the_discount_reaches_checkout_payment_exit_and_receipt(): void
    {
        $campaign = $this->create()->assertCreated()
            ->assertJsonPath('data.state', 'active')
            ->assertJsonPath('data.ends_on', '2027-01-02')
            ->json('data.id');

        $id = $this->stay(120);

        $this->checkoutSession($id)->assertOk()
            ->assertJsonPath('data.checkout.fee_kurus', 9600)
            ->assertJsonPath('data.checkout.campaign.name', 'Yılbaşı')
            ->assertJsonPath('data.checkout.campaign.gross_kurus', 12000)
            ->assertJsonPath('data.checkout.campaign.discount_kurus', 2400);
        $this->payFor($id)->assertCreated();
        $this->exitSession($id)->assertOk()->assertJsonPath('data.fee.fee_kurus', 9600);

        $this->getJson($this->lotUrl("sessions/{$id}/receipt"))->assertJsonPath('data.fee.campaign.discount_kurus', 2400);
        $this->assertSame($campaign, ParkingSession::withoutGlobalScopes()->find($id)->campaign_id);

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/campaigns')
            ->assertJsonPath('data.0.used_count', 1)
            ->assertJsonPath('data.0.discount_total_formatted', '24,00 TL');

        // Süre düzeltmesi de girişteki kampanyayla hesaplanır: 1 saat = 60 TL - %20.
        $this->postJson($this->lotUrl("sessions/{$id}/corrections"), [
            'type' => 'times', 'reason' => 'Geç kaydedildi', 'exit_at' => '2026-12-30T10:00:00Z', 'dry_run' => true,
        ])->assertOk()->assertJsonPath('preview.fee_after_kurus', 4800);
    }

    /** Kampanyalar birleşmez; en avantajlısı uygulanır ve indirim ücreti aşmaz. */
    public function test_only_the_best_offer_is_used_and_never_goes_below_zero(): void
    {
        $this->create();
        $this->create(['name' => 'Uzun kal', 'discount_type' => 'amount', 'discount_value' => 5000, 'min_minutes' => 120])->assertCreated();

        $short = $this->stay(60);
        $this->checkoutSession($short)->assertJsonPath('data.checkout.campaign.name', 'Yılbaşı')->assertJsonPath('data.checkout.fee_kurus', 4800);

        $this->travel(60)->minutes();
        $this->checkoutSession($short)->assertJsonPath('data.checkout.campaign.name', 'Uzun kal')->assertJsonPath('data.checkout.fee_kurus', 7000);

        $this->create(['name' => 'Bedava', 'discount_type' => 'amount', 'discount_value' => 999999]);
        Sanctum::actingAs($this->gate);
        $free = $this->postJson($this->lotUrl('entries'), ['spot_id' => $this->spotB->id, 'plate' => '06AB1234'])->json('data.id');
        $this->travel(30)->minutes();
        $this->checkoutSession($free)->assertJsonPath('data.checkout.fee_kurus', 0);
        $this->exitSession($free)->assertOk();
    }

    /** Koşullar girişte kopyalanır: sonradan durdurulan veya açılan kampanya içerideki aracı etkilemez. */
    public function test_conditions_are_fixed_at_entry(): void
    {
        $campaign = $this->create()->json('data.id');
        $id = $this->stay(60);

        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/v1/campaigns/{$campaign}/status", ['paused' => true])->assertOk()->assertJsonPath('data.state', 'paused');
        $this->deleteJson("/api/v1/campaigns/{$campaign}")->assertStatus(409)->assertJsonPath('code', 'campaign_used');

        Sanctum::actingAs($this->gate);
        $this->checkoutSession($id)->assertJsonPath('data.checkout.fee_kurus', 4800);

        $late = $this->postJson($this->lotUrl('entries'), ['spot_id' => $this->spotB->id, 'plate' => '06AB1234'])->json('data.id');
        $this->travel(60)->minutes();
        $this->checkoutSession($late)->assertJsonPath('data.checkout.fee_kurus', 6000)->assertJsonPath('data.checkout.campaign', null);
    }

    public function test_day_lot_audience_and_date_limits(): void
    {
        $other = $this->business->parkingLots()->create(['name' => 'Sahil']);

        $this->create(['weekdays' => [6, 7]]);
        $this->create(['parking_lot_ids' => [$other->id]])->assertCreated()->assertJsonPath('data.parking_lots.0.name', 'Sahil');
        $this->create(['audience' => 'reservation']);
        $this->create(['starts_on' => '2026-12-31'])->assertJsonPath('data.state', 'planned');

        $id = $this->stay(60);
        $this->checkoutSession($id)->assertJsonPath('data.checkout.campaign', null);

        // Rezervasyona özel kampanya müşterinin tahmini ücretine yansır.
        [$customer, $vehicle] = $this->customerWithVehicle('35DE4567');
        $start = now()->copy()->addMinutes(30);
        $reservation = $this->reservation($this->lot, $this->spotB, $customer, $vehicle, $start, $start->copy()->addHour());
        Sanctum::actingAs($customer);
        $this->getJson("/api/v1/reservations/{$reservation->id}")
            ->assertJsonPath('data.estimated_fee.amount_kurus', 4800)
            ->assertJsonPath('data.estimated_fee.campaign.discount_kurus', 1200);
        $this->getJson('/api/v1/lots')->assertJsonCount(1, 'data.0.campaigns');
    }

    public function test_validation_editing_and_tenant_isolation(): void
    {
        $foreign = $this->makeBusiness('B');
        $foreignLot = $foreign->parkingLots()->create(['name' => 'Yabancı']);

        $this->create(['discount_value' => 101])->assertStatus(422)->assertJsonValidationErrors('discount_value');
        $this->create(['ends_on' => '2026-12-29'])->assertStatus(422)->assertJsonValidationErrors('ends_on');

        $this->create(['parking_lot_ids' => [$foreignLot->id]])->assertStatus(422);

        $id = $this->create()->json('data.id');
        $body = [
            'name' => 'Yeni ad', 'discount_type' => 'amount', 'discount_value' => 2500, 'audience' => 'walk_in',
            'starts_on' => '2026-12-30', 'ends_on' => '2026-12-31',
        ];
        $this->putJson("/api/v1/campaigns/{$id}", $body)->assertOk()->assertJsonPath('data.discount_label', '25,00 TL indirim');

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $foreign));
        $this->getJson('/api/v1/campaigns')->assertJsonCount(0, 'data');
        $this->putJson("/api/v1/campaigns/{$id}", $body)->assertNotFound();

        Sanctum::actingAs($this->admin);
        $this->deleteJson("/api/v1/campaigns/{$id}")->assertNoContent();
        $this->assertDatabaseHas('audit_logs', ['action' => 'campaign.deleted']);
    }
}
