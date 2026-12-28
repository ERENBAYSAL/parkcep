<?php

namespace Tests\Feature\Web;

use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_privacy_page_is_public_and_names_the_controller(): void
    {
        config(['legal.company' => 'Örnek Otopark A.Ş.', 'legal.contact_email' => 'kvkk@ornek.test']);

        $this->get('/privacy')
            ->assertOk()
            ->assertSee('Gizlilik ve KVKK Aydınlatma Metni')
            ->assertSee('Örnek Otopark A.Ş.')
            ->assertSee('kvkk@ornek.test')
            ->assertSee('Veri sorumlusu')
            ->assertSee('Hesabı sil')
            ->assertSee('Haklarınız')
            ->assertSee('Analiz, reklam veya takip çerezi kullanılmaz.')
            ->assertDontSee('Geliştirme ortamı uyarısı', false);
    }

    public function test_the_page_is_reachable_for_signed_in_users_too(): void
    {
        $this->actingAs($this->makeUser(UserRole::Customer))->get('/privacy')->assertOk();
    }

    public function test_the_notice_is_linked_from_login_registration_and_account_deletion(): void
    {
        $this->get('/login')->assertOk()->assertSee(route('legal.privacy'))->assertSee('data-privacy-open', false)->assertSee('<dialog id="privacy-dialog"', false)->assertDontSee('target="_blank"', false);
        $this->get('/register')->assertOk()->assertSee(route('legal.privacy'))->assertSee('okuduğunuzu onaylamış olursunuz');

        $this->actingAs($this->makeUser(UserRole::Customer))->get('/account')->assertOk()->assertSee(route('legal.privacy'));
    }
}
