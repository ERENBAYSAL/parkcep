<?php

namespace Tests\Feature\Console;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DemoAccountsTest extends TestCase
{
    use RefreshDatabase;

    private const SEED_QUESTION = 'Demo hesapları için parola';

    private const NEW_QUESTION = 'Demo hesapları için yeni parola';

    private function loadDemo(): void
    {
        $this->artisan('park:seed-demo')->expectsQuestion(self::SEED_QUESTION, 'Demo-Parola-123')->assertSuccessful();
    }

    private function completeAccounts(string $password): void
    {
        $this->artisan('park:demo-accounts')->expectsQuestion(self::NEW_QUESTION, $password)->assertSuccessful();
    }

    public function test_it_requires_the_demo_data_first(): void
    {
        $this->artisan('park:demo-accounts')->assertFailed();

        $this->assertSame(0, User::count());
    }

    public function test_it_rejects_weak_passwords(): void
    {
        $this->loadDemo();

        $this->artisan('park:demo-accounts')->expectsQuestion(self::NEW_QUESTION, 'abc')->assertFailed();

        $this->assertNull(User::where('email', 'platform@demo.test')->first());
    }

    public function test_it_completes_the_accounts_and_aligns_every_password(): void
    {
        $this->loadDemo();
        $this->completeAccounts('Yeni-Parola-456');

        $this->assertSame(15, User::where('email', 'like', '%@demo.test')->count());
        $this->assertSame(2, Business::whereIn('slug', ['demo-otopark', 'demo-ikinci-isletme'])->count());

        // Eski parola artik gecmez, yeni parola tum web hesaplarinda gecer.
        $this->post('/login', ['email' => 'personel1@demo.test', 'password' => 'Demo-Parola-123'])
            ->assertSessionHasErrors('email');

        $this->post('/login', ['email' => 'odeme@demo.test', 'password' => 'Yeni-Parola-456'])->assertRedirect('/dashboard');
        $this->post('/logout');

        // Yoneticiler ikinci asamaya (kurulum) yonlenir.
        foreach (['yonetici@demo.test', 'yonetici2@demo.test', 'platform@demo.test'] as $email) {
            $this->post('/login', ['email' => $email, 'password' => 'Yeni-Parola-456'])->assertRedirect('/two-factor/setup');
            $this->post('/two-factor/cancel');
        }

        // Musteri artik web'e girebilir (musteri paneli); pasif hesap giremez.
        $this->post('/login', ['email' => 'musteri1@demo.test', 'password' => 'Yeni-Parola-456'])->assertRedirect('/dashboard');
        $this->assertAuthenticated();
        $this->post('/logout');
        $this->post('/login', ['email' => 'pasif@demo.test', 'password' => 'Yeni-Parola-456'])->assertSessionHasErrors('email');
    }

    public function test_it_is_idempotent_and_keeps_the_second_business_isolated(): void
    {
        $this->loadDemo();
        $this->completeAccounts('Yeni-Parola-456');
        $this->completeAccounts('Baska-Parola-789');

        $this->assertSame(15, User::where('email', 'like', '%@demo.test')->count());
        $this->assertSame(1, Business::where('slug', 'demo-ikinci-isletme')->count());

        $this->post('/login', ['email' => 'odeme@demo.test', 'password' => 'Yeni-Parola-456'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'odeme@demo.test', 'password' => 'Baska-Parola-789'])->assertRedirect('/dashboard');

        // Ikinci isletmenin yoneticisi yalnizca kendi otoparkini gorur.
        Sanctum::actingAs(User::where('email', 'yonetici2@demo.test')->firstOrFail());

        $this->getJson('/api/v1/parking-lots')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'İkinci İşletme Otoparkı');

        // Tek izinli personelin yetkileri dar kalir.
        Sanctum::actingAs(User::where('email', 'gelir@demo.test')->firstOrFail());
        $this->getJson('/api/v1/reports')->assertOk()->assertJsonCount(1, 'data');
    }
}
