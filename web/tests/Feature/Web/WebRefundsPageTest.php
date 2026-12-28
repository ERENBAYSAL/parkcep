<?php

namespace Tests\Feature\Web;

use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class WebRefundsPageTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_subscriptions_page_offers_refund_rules_and_records(): void
    {
        $admin = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('A'));

        $this->actingAs($admin)->get('/subscriptions')
            ->assertOk()
            ->assertSee('openComplete(', false)
            ->assertSee('saveRefundSettings()', false)
            ->assertSee('İade kayıtları')
            ->assertSee('İade kuralı');
    }
}
