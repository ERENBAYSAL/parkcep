<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsOperations;
use Tests\TestCase;

/** API'nin kullaniciya gosterdigi mesajlar (message, errors) dogru Turkce karakterlerle gelir. */
class ApiMessagesTest extends TestCase
{
    use BuildsOperations, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpOperationsWorld();
    }

    public function test_business_error_messages_are_written_in_proper_turkish(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson($this->lotUrl('closures'), [
            'starts_at' => now()->addMinutes(5)->toIso8601String(),
            'ends_at' => now()->addHours(2)->toIso8601String(),
        ])->assertCreated();

        $this->travel(10)->minutes();

        Sanctum::actingAs($this->gate);

        $message = $this->postJson($this->lotUrl('entries'), ['plate' => '34ABC123', 'spot_id' => $this->spotA->id])
            ->assertStatus(409)
            ->assertJsonPath('code', 'lot_closed')
            ->json('message');

        $this->assertStringContainsString('geçici', $message);
        $this->assertStringNotContainsString('gecici', $message);
        $this->assertStringContainsString('şu an', $message);
    }

    public function test_validation_error_texts_are_translated_too(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');

        $response = $this->holdAs($customer, $vehicle, $this->spotA, now()->subHour(), now()->addHour())->assertStatus(422);

        $texts = collect($response->json('errors'))->flatten()->implode(' | ');

        $this->assertStringNotContainsString('gecmiste', $texts);
        $this->assertStringNotContainsString('Baslangic', $texts);
        $this->assertStringContainsString('geçmişte', $texts);
    }

    public function test_data_fields_are_never_rewritten(): void
    {
        Sanctum::actingAs($this->admin);

        // Plaka, kod ve ad gibi veri alanlari oldugu gibi kalir.
        $this->getJson("/api/v1/parking-lots/{$this->lot->id}")
            ->assertOk()
            ->assertJsonPath('data.name', $this->lot->name);
    }
}
