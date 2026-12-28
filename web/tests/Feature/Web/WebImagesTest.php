<?php

namespace Tests\Feature\Web;

use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class WebImagesTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_error_pages_are_friendly_and_offer_a_way_back(): void
    {
        $this->get('/bu-sayfa-kesinlikle-yok')
            ->assertStatus(404)
            ->assertSee('Sayfa bulunamadı')
            ->assertSee('Ana sayfaya dön');

        $business = $this->makeBusiness('A');
        $staff = $this->makeUser(UserRole::Staff, $business);

        $this->actingAs($staff)->get('/audit-logs')
            ->assertStatus(403)
            ->assertSee('Erişim yetkiniz yok')
            ->assertSee('Geri git');
    }

    public function test_the_empty_state_draws_an_empty_bay_and_shows_the_text(): void
    {
        $html = Blade::render('<x-empty-state text="Kayıt yok." />');

        $this->assertStringContainsString('Kayıt yok.', $html);
        $this->assertStringContainsString('<svg', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
    }

    public function test_the_brand_mark_is_a_decorative_drawing(): void
    {
        $html = Blade::render('<x-brand class="h-9 w-9" />');

        $this->assertStringContainsString('<svg', $html);
        $this->assertStringContainsString('h-9 w-9', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
    }
}
