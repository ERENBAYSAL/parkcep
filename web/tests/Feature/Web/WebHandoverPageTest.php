<?php

namespace Tests\Feature\Web;

use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class WebHandoverPageTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_gate_page_offers_vehicle_details_receipts_and_handover_control(): void
    {
        $admin = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('A'));

        $this->actingAs($admin)->get('/gate')
            ->assertOk()
            ->assertSee('entryExtra.brand', false)
            ->assertSee('openReceipt(', false)
            ->assertSee('saveHandoverMode()', false)
            ->assertSee('Teslim kontrolü')
            ->assertSee('Teslim güvenliği')
            ->assertSee('printReceipt()', false)
            ->assertSee('brandOptions(', false)
            ->assertDontSee('isteğe bağlı')
            ->assertDontSee('(ops.)');
    }
}
