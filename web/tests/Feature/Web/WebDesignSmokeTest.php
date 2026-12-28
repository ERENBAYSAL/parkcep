<?php

namespace Tests\Feature\Web;

use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

/** Tasarimin onemli parcalari sayfalarda yer alir ve kaldirilan ogeler geri gelmez. */
class WebDesignSmokeTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_login_screen_is_sober_and_corporate(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('auth-hero', false)
            ->assertSee('auth-card', false)
            ->assertSee('Forma geç')
            ->assertSee('Giriş yap')
            ->assertDontSee('car-a', false);
    }

    public function test_the_dashboard_shows_the_live_clock_and_the_new_cards(): void
    {
        $admin = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('A'));

        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertSee('liveClock()', false)
            ->assertSee('businessDashboard()', false)
            ->assertSee('side-link', false)
            ->assertSee('skip-link', false)
            ->assertSee('aria-current="page"', false)
            ->assertSee('user-chip', false)
            ->assertSee('x-count', false)
            ->assertSee('boş yer')
            ->assertSee('Bugünkü giriş')
            ->assertSee('Gelir')
            ->assertSee('Çıkış yap')
            ->assertSee(route('account.index'))
            ->assertDontSee('Anlık doluluk')
            ->assertDontSee('nakit + kart + abonelik');
    }

    public function test_the_account_link_lives_in_the_user_menu_not_the_sidebar(): void
    {
        $admin = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('A'));

        $html = $this->actingAs($admin)->get('/dashboard')->assertOk()->getContent();

        // Kenar cubugundaki menu ogeleri "side-link" sinifiyla gelir; hesap sayfasi bunlardan biri degildir.
        $this->assertStringNotContainsString(
            'side-link is-active"><span class="side-icon"><svg',
            preg_replace('/\s+/', ' ', str_contains($html, route('account.index').'" style') ? $html : '')
        );
        $this->assertStringNotContainsString(route('account.index').'" style="animation-delay', $html);
        $this->assertStringContainsString('menu-item', $html);
    }

    public function test_the_platform_dashboard_uses_the_new_cards(): void
    {
        $platform = $this->makeUser(UserRole::PlatformAdmin);

        $this->actingAs($platform)->get('/dashboard')
            ->assertOk()
            ->assertSee('stage-number', false)
            ->assertSee('liveClock()', false)
            ->assertSee('platformOverview()', false)
            ->assertSee(route('platform.businesses'))
            ->assertDontSee(route('parking-lots.index'));
    }

    public function test_the_account_page_says_title_instead_of_role(): void
    {
        $admin = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('A'));

        $this->actingAs($admin)->get('/account')
            ->assertOk()
            ->assertSee('Ünvan')
            ->assertDontSee('>Rol<', false);
    }
}
