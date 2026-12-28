<?php

namespace Tests\Feature\Reservations;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsOperations;
use Tests\TestCase;

/** Suren gecici kapanis otopark kaynaginda gorunur; giris reddedilir; iptal edilince kalkar. */
class ClosureStatusTest extends TestCase
{
    use BuildsOperations, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpOperationsWorld();
    }

    public function test_an_ongoing_closure_is_reported_blocks_entries_and_clears_when_cancelled(): void
    {
        Sanctum::actingAs($this->admin);

        $closure = $this->postJson($this->lotUrl('closures'), [
            'starts_at' => now()->addMinutes(5)->toIso8601String(),
            'ends_at' => now()->addHours(2)->toIso8601String(),
            'reason' => 'Bakim calismasi',
        ])->assertCreated()->json('data.id');

        // Henuz baslamadi: otopark acik gorunur.
        $this->getJson("/api/v1/parking-lots/{$this->lot->id}")->assertOk()->assertJsonPath('data.closure_now', null);

        // Kapanis basladi.
        $this->travel(10)->minutes();

        $this->getJson("/api/v1/parking-lots/{$this->lot->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.closure_now.id', $closure);

        Sanctum::actingAs($this->gate);
        $this->postJson($this->lotUrl('entries'), ['plate' => '34ABC123', 'spot_id' => $this->spotA->id])
            ->assertStatus(409)
            ->assertJsonPath('code', 'lot_closed');

        // Yonetici kapanisi iptal eder: otopark yeniden girise acilir.
        Sanctum::actingAs($this->admin);
        $this->deleteJson($this->lotUrl("closures/{$closure}"), ['reason' => 'Calisma erken bitti'])->assertOk();

        $this->getJson("/api/v1/parking-lots/{$this->lot->id}")->assertOk()->assertJsonPath('data.closure_now', null);

        Sanctum::actingAs($this->gate);
        $this->postJson($this->lotUrl('entries'), ['plate' => '34ABC123', 'spot_id' => $this->spotA->id])->assertCreated();
    }
}
