<?php

namespace Tests\Feature\Pricing;

use App\Enums\UserRole;
use App\Models\ParkingLot;
use App\Models\Tariff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\Concerns\BuildsReservations;
use Tests\TestCase;

class TariffTest extends TestCase
{
    use BuildsReservations, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpReservationWorld();
        $this->admin = $this->makeUser(UserRole::BusinessAdmin, $this->business);
    }

    private function url(string $suffix = 'tariffs', ?ParkingLot $lot = null): string
    {
        return '/api/v1/parking-lots/'.($lot ?? $this->lot)->id.'/'.$suffix;
    }

    private function hourly(array $extra = []): array
    {
        return array_merge(['pricing_model' => 'hourly', 'hourly_rate_kurus' => 6000], $extra);
    }

    private function createTariff(array $payload): int
    {
        Sanctum::actingAs($this->admin);

        return $this->postJson($this->url(), $payload)->assertCreated()->json('data.id');
    }

    public function test_tariffs_are_immutable_versions(): void
    {
        $first = $this->createTariff($this->hourly([
            'free_minutes' => 15,
            'daily_cap_kurus' => 40000,
            'subscription_prices' => ['daily_kurus' => 15000, 'weekly_kurus' => 80000, 'monthly_kurus' => 250000],
        ]));

        $this->getJson($this->url('tariffs/current'))
            ->assertOk()
            ->assertJsonPath('data.id', $first)
            ->assertJsonPath('data.pricing_model', 'hourly')
            ->assertJsonPath('data.hourly_rate_kurus', 6000)
            ->assertJsonPath('data.display.hourly_rate', '60,00 TL')
            ->assertJsonPath('data.free_minutes', 15)
            ->assertJsonPath('data.daily_cap_kurus', 40000)
            ->assertJsonPath('data.subscription_prices.weekly_kurus', 80000)
            ->assertJsonPath('data.display.subscription_monthly', '2.500,00 TL');

        $second = $this->createTariff($this->hourly(['hourly_rate_kurus' => 8000]));

        $this->getJson($this->url('tariffs/current'))->assertJsonPath('data.id', $second);
        $this->getJson($this->url())
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $second)
            ->assertJsonPath('current_tariff_id', $second);

        // Eski surum oldugu gibi kalir.
        $old = Tariff::withoutGlobalScopes()->find($first);
        $this->assertSame(6000, $old->hourly_rate_kurus);
        $this->assertSame(15, $old->free_minutes);

        $this->assertDatabaseHas('audit_logs', ['action' => 'tariff.created', 'user_id' => $this->admin->id]);
    }

    public function test_tariff_records_cannot_be_modified_or_deleted(): void
    {
        $id = $this->createTariff($this->hourly());
        $tariff = Tariff::withoutGlobalScopes()->findOrFail($id);

        try {
            $tariff->forceFill(['hourly_rate_kurus' => 1])->save();
            $this->fail('Tarife guncellenebildi.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        try {
            $tariff->delete();
            $this->fail('Tarife silinebildi.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(6000, Tariff::withoutGlobalScopes()->find($id)->hourly_rate_kurus);
    }

    public function test_tariff_validation(): void
    {
        Sanctum::actingAs($this->admin);

        $cases = [
            [[], 'pricing_model'],
            [['pricing_model' => 'weekly'], 'pricing_model'],
            [['pricing_model' => 'hourly'], 'hourly_rate_kurus'],
            [['pricing_model' => 'hourly', 'hourly_rate_kurus' => -1], 'hourly_rate_kurus'],
            [['pricing_model' => 'hourly', 'hourly_rate_kurus' => '60.5'], 'hourly_rate_kurus'],
            [['pricing_model' => 'hourly', 'hourly_rate_kurus' => 6000.5], 'hourly_rate_kurus'],
            [$this->hourly(['hourly_rate_kurus' => 1_000_001]), 'hourly_rate_kurus'],
            [$this->hourly(['daily_rate_kurus' => 5000]), 'daily_rate_kurus'],
            [['pricing_model' => 'daily'], 'daily_rate_kurus'],
            [['pricing_model' => 'daily', 'daily_rate_kurus' => 20000, 'hourly_rate_kurus' => 100], 'hourly_rate_kurus'],
            [['pricing_model' => 'daily', 'daily_rate_kurus' => 20000, 'daily_cap_kurus' => 10000], 'daily_cap_kurus'],
            [$this->hourly(['free_minutes' => 1441]), 'free_minutes'],
            [$this->hourly(['free_minutes' => -5]), 'free_minutes'],
            [$this->hourly(['daily_cap_kurus' => -1]), 'daily_cap_kurus'],
            [$this->hourly(['subscription_prices' => ['weekly_kurus' => -1]]), 'subscription_prices.weekly_kurus'],
        ];

        foreach ($cases as [$payload, $field]) {
            $this->postJson($this->url(), $payload)
                ->assertStatus(422)
                ->assertJsonValidationErrors($field);
        }

        // Gecmise donuk veya cok uzak tarihli tarife olusturulamaz.
        $this->postJson($this->url(), $this->hourly(['effective_from' => $this->iso(now()->copy()->subDay())]))
            ->assertStatus(422)->assertJsonValidationErrors('effective_from');
        $this->postJson($this->url(), $this->hourly(['effective_from' => $this->iso(now()->copy()->addDays(400))]))
            ->assertStatus(422)->assertJsonValidationErrors('effective_from');

        $this->assertDatabaseCount('tariffs', 0);
    }

    public function test_daily_model_and_free_lot_are_valid(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson($this->url(), ['pricing_model' => 'daily', 'daily_rate_kurus' => 20000, 'free_minutes' => 15])
            ->assertCreated()
            ->assertJsonPath('data.pricing_model', 'daily')
            ->assertJsonPath('data.hourly_rate_kurus', null)
            ->assertJsonPath('data.display.daily_rate', '200,00 TL');

        // Ucretsiz otopark: saatlik ucret 0.
        $this->postJson($this->url(), $this->hourly(['hourly_rate_kurus' => 0]))->assertCreated();

        $this->getJson($this->url('fee-preview?duration_minutes=600'))
            ->assertOk()
            ->assertJsonPath('fee_kurus', 0);
    }

    public function test_scheduled_tariff_takes_effect_later(): void
    {
        $old = $this->createTariff($this->hourly());
        $new = $this->createTariff($this->hourly([
            'hourly_rate_kurus' => 9000,
            'effective_from' => $this->iso(now()->copy()->addDays(2)),
        ]));

        $this->getJson($this->url('tariffs/current'))->assertJsonPath('data.id', $old);
        $this->getJson($this->url())->assertJsonPath('current_tariff_id', $old);

        $this->travel(3)->days();

        $this->getJson($this->url('tariffs/current'))->assertJsonPath('data.id', $new);
    }

    public function test_tariff_access_rules(): void
    {
        $this->createTariff($this->hourly());

        $assigned = $this->staffAt($this->lot);
        $lot2 = $this->business->parkingLots()->create(['name' => 'Ikinci']);
        $unassigned = $this->staffAt($lot2);

        // Atanmis personel gorur ama olusturamaz.
        Sanctum::actingAs($assigned);
        $this->getJson($this->url())->assertOk();
        $this->getJson($this->url('tariffs/current'))->assertOk();
        $this->getJson($this->url('fee-preview?duration_minutes=60'))->assertOk();
        $this->postJson($this->url(), $this->hourly())->assertStatus(403);

        Sanctum::actingAs($unassigned);
        $this->getJson($this->url())->assertStatus(403);
        $this->getJson($this->url('tariffs/current'))->assertStatus(403);
        $this->getJson($this->url('fee-preview?duration_minutes=60'))->assertStatus(403);

        Sanctum::actingAs($this->makeUser(UserRole::Customer));
        $this->getJson($this->url())->assertStatus(403);
        $this->postJson($this->url(), $this->hourly())->assertStatus(403);

        Sanctum::actingAs($this->makeUser(UserRole::PlatformAdmin));
        $this->getJson($this->url())->assertStatus(403);

        // Baska isletmenin yoneticisi: otoparkin varligi sizmaz.
        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B')));
        $this->getJson($this->url())->assertStatus(404);
        $this->postJson($this->url(), $this->hourly())->assertStatus(404);

        $this->assertDatabaseCount('tariffs', 1);
    }

    public function test_fee_preview(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson($this->url('tariffs/current'))->assertStatus(404)->assertJsonPath('code', 'tariff_missing');
        $this->getJson($this->url('fee-preview?duration_minutes=75'))
            ->assertStatus(409)->assertJsonPath('code', 'tariff_missing');

        $this->postJson($this->url(), $this->hourly())->assertCreated();

        $this->getJson($this->url('fee-preview?duration_minutes=75'))
            ->assertOk()
            ->assertJsonPath('fee_kurus', 7500)
            ->assertJsonPath('formatted', '75,00 TL')
            ->assertJsonPath('duration_minutes', 75)
            ->assertJsonPath('currency', 'TRY')
            ->assertJsonCount(1, 'breakdown.periods');

        $this->postJson($this->url(), $this->hourly(['free_minutes' => 30, 'daily_cap_kurus' => 5000]))->assertCreated();

        // 45 dakika ucretli = 45 TL -> ust limit 50 TL'nin altinda
        $this->getJson($this->url('fee-preview?duration_minutes=75'))->assertJsonPath('fee_kurus', 4500);
        // 10 saat -> 570 TL -> ust limit 50 TL
        $this->getJson($this->url('fee-preview?duration_minutes=600'))
            ->assertJsonPath('fee_kurus', 5000)
            ->assertJsonPath('breakdown.periods.0.capped', true);

        foreach (['0', '-5', 'abc', '43201', ''] as $invalid) {
            $this->getJson($this->url('fee-preview?duration_minutes='.$invalid))
                ->assertStatus(422)->assertJsonValidationErrors('duration_minutes');
        }
    }

    public function test_reservation_estimate_is_non_binding_and_follows_the_tariff_at_start(): void
    {
        $firstId = $this->createTariff($this->hourly());

        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();

        $id = $this->holdAs($customer, $vehicle, $this->spotA, $start, $end)
            ->assertCreated()
            ->assertJsonPath('data.estimated_fee.amount_kurus', 12000)
            ->assertJsonPath('data.estimated_fee.formatted', '120,00 TL')
            ->assertJsonPath('data.estimated_fee.binding', false)
            ->assertJsonPath('data.estimated_fee.tariff_id', $firstId)
            ->assertJsonPath('data.estimated_fee.duration_minutes', 120)
            ->json('data.id');

        $this->postJson("/api/v1/reservations/{$id}/confirm")
            ->assertOk()
            ->assertJsonPath('data.estimated_fee.amount_kurus', 12000);

        // Tarife degisirse tahmin, rezervasyon baslangicinda gecerli tarifeye gore guncellenir (bagayici degil).
        $secondId = $this->createTariff($this->hourly(['hourly_rate_kurus' => 8000]));

        Sanctum::actingAs($customer);
        $this->getJson("/api/v1/reservations/{$id}")
            ->assertJsonPath('data.estimated_fee.amount_kurus', 16000)
            ->assertJsonPath('data.estimated_fee.tariff_id', $secondId);

        // Rezervasyon baslangicindan SONRA yururluge girecek tarife tahmini etkilemez.
        Sanctum::actingAs($this->admin);
        $this->postJson($this->url(), $this->hourly([
            'hourly_rate_kurus' => 10000,
            'effective_from' => $this->iso($end->copy()->addDay()),
        ]))->assertCreated();

        Sanctum::actingAs($customer);
        $this->getJson("/api/v1/reservations/{$id}")->assertJsonPath('data.estimated_fee.amount_kurus', 16000);

        // Iptal edilmis rezervasyonda tahmin gosterilmez.
        $this->postJson("/api/v1/reservations/{$id}/cancel")->assertOk();
        $this->getJson("/api/v1/reservations/{$id}")->assertJsonMissingPath('data.estimated_fee');
    }

    public function test_estimate_is_null_without_a_tariff_and_catalog_shows_the_tariff(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();

        $response = $this->holdAs($customer, $vehicle, $this->spotA, $start, $end)->assertCreated();
        $this->assertArrayHasKey('estimated_fee', $response->json('data'));
        $this->assertNull($response->json('data.estimated_fee'));

        Sanctum::actingAs($customer);
        $catalog = $this->getJson('/api/v1/lots')->assertOk();
        $this->assertArrayHasKey('tariff', $catalog->json('data.0'));
        $this->assertNull($catalog->json('data.0.tariff'));

        $this->createTariff($this->hourly(['free_minutes' => 15]));

        Sanctum::actingAs($customer);
        $this->getJson('/api/v1/lots')
            ->assertOk()
            ->assertJsonPath('data.0.tariff.pricing_model', 'hourly')
            ->assertJsonPath('data.0.tariff.hourly_rate_kurus', 6000)
            ->assertJsonPath('data.0.tariff.free_minutes', 15)
            ->assertJsonPath('data.0.tariff.display.hourly_rate', '60,00 TL');
    }
}
