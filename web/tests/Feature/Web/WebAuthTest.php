<?php

namespace Tests\Feature\Web;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class WebAuthTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Testler derlenmis Vite dosyalarina bagimli olmasin.
        $this->withoutVite();
    }

    private function staff(array $state = []): User
    {
        return $this->makeUser(UserRole::Staff, $this->makeBusiness(), $state);
    }

    private function admin(): User
    {
        return $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness());
    }

    private function logIn(User $user)
    {
        return $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    }

    /** Kullaniciyi dogrudan 2FA'li yapar; tek kurtarma kodu: abcde-fghij. */
    private function enroll(User $user): string
    {
        $secret = Totp::generateSecret();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => [hash('sha256', 'abcde-fghij')],
        ])->save();

        return $secret;
    }

    private function wrongCode(string $secret): string
    {
        $now = now()->timestamp;
        $valid = [Totp::code($secret, $now - 30), Totp::code($secret, $now), Totp::code($secret, $now + 30)];

        foreach (['000000', '111111', '222222'] as $candidate) {
            if (! in_array($candidate, $valid, true)) {
                return $candidate;
            }
        }

        return '333333';
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/platform/businesses')->assertRedirect('/login');
        $this->get('/')->assertRedirect('/dashboard');
    }

    public function test_public_pages_render(): void
    {
        foreach ([
            '/login',
            '/activate',
            '/activate?email=a@example.com',
            '/password/forgot',
            '/password/reset?email=a@example.com&token=abc',
            '/email/verify?email=a@example.com&token=abc',
        ] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get('/login')->assertSee('Giriş yap');
    }

    public function test_staff_logs_in_without_two_factor(): void
    {
        $staff = $this->staff();

        $this->logIn($staff)->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($staff);

        $this->get('/dashboard')->assertOk()->assertSee($staff->name)->assertSee('Otopark personeli');
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'user_id' => $staff->id]);

        // Giris yapmis kullanici giris sayfasina gidemez.
        $this->get('/login')->assertRedirect('/dashboard');
    }

    public function test_login_failures_never_open_a_session(): void
    {
        $staff = $this->staff();

        $this->post('/login', ['email' => $staff->email, 'password' => 'yanlis'])
            ->assertSessionHasErrors(['email' => 'E-posta veya parola hatalı.']);
        $this->assertGuest();

        // Var olmayan hesap ayni yaniti verir.
        $this->post('/login', ['email' => 'yok@example.com', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'E-posta veya parola hatalı.']);
        $this->assertGuest();

        // Dogrulama hatalari Turkce gelir.
        $this->post('/login', ['email' => '', 'password' => ''])->assertSessionHasErrors(['email', 'password']);
    }

    public function test_blocked_accounts_cannot_log_in(): void
    {
        $customer = $this->makeUser(UserRole::Customer, null, ['is_active' => false]);
        $this->logIn($customer)->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->logIn($this->staff(['is_active' => false]))->assertSessionHasErrors('email');
        $this->logIn($this->staff(['activated_at' => null]))->assertSessionHasErrors('email');

        $business = $this->makeBusiness('Pasif');
        $business->update(['status' => 'disabled']);
        $admin = $this->makeUser(UserRole::BusinessAdmin, $business);

        $this->logIn($admin)->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_an_admin_without_two_factor_must_set_it_up_first(): void
    {
        $admin = $this->admin();

        $this->logIn($admin)->assertRedirect('/two-factor/setup');
        $this->assertGuest();

        // Giris onaylanmadan panele erisilemez.
        $this->get('/dashboard')->assertRedirect('/login');

        $page = $this->get('/two-factor/setup')->assertOk();
        $secret = $admin->fresh()->two_factor_secret;

        $this->assertNotNull($secret);
        $page->assertSee($secret, false);

        // Sayfa yenilenince ayni anahtar gosterilir.
        $this->get('/two-factor/setup')->assertOk()->assertSee($secret, false);
        $this->assertSame($secret, $admin->fresh()->two_factor_secret);

        // Yanlis kod 2FA'yi etkinlestirmez ve oturum acmaz.
        $this->post('/two-factor/setup', ['code' => $this->wrongCode($secret)])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertFalse($admin->fresh()->hasTwoFactorEnabled());

        // Dogru kod: etkinlesir, oturum acilir, kurtarma kodlari bu yanitta bir kez gosterilir.
        $this->post('/two-factor/setup', ['code' => Totp::code($secret, now()->timestamp)])
            ->assertOk()
            ->assertSee('Kurtarma kodları')
            ->assertViewHas('codes', fn ($codes) => count($codes) === 8);

        $this->assertAuthenticatedAs($admin);
        $this->assertTrue($admin->fresh()->hasTwoFactorEnabled());
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.mfa_enabled', 'user_id' => $admin->id]);

        $this->get('/dashboard')->assertOk()->assertSee('businessDashboard()', false);
    }

    public function test_an_enrolled_admin_verifies_with_a_code(): void
    {
        $admin = $this->admin();
        $secret = $this->enroll($admin);

        $this->logIn($admin)->assertRedirect('/two-factor');
        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect('/login');

        $this->get('/two-factor')->assertOk()->assertSee('Doğrulama kodu');

        $this->post('/two-factor', ['code' => $this->wrongCode($secret)])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post('/two-factor', ['code' => Totp::code($secret, now()->timestamp)])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($admin);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'user_id' => $admin->id]);
    }

    public function test_a_recovery_code_works_only_once(): void
    {
        $admin = $this->admin();
        $this->enroll($admin);

        $this->logIn($admin)->assertRedirect('/two-factor');
        $this->post('/two-factor', ['recovery_code' => 'abcde-fghij'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($admin);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        $this->logIn($admin)->assertRedirect('/two-factor');
        $this->post('/two-factor', ['recovery_code' => 'abcde-fghij'])->assertSessionHasErrors('code');
        $this->assertGuest();

        // Bos gonderim da hata verir.
        $this->post('/two-factor', [])->assertSessionHasErrors('code');
    }

    public function test_five_wrong_codes_end_the_pending_login(): void
    {
        $admin = $this->admin();
        $secret = $this->enroll($admin);
        $wrong = $this->wrongCode($secret);

        $this->logIn($admin)->assertRedirect('/two-factor');

        for ($i = 0; $i < 4; $i++) {
            $this->post('/two-factor', ['code' => $wrong])->assertSessionHasErrors('code');
        }

        $this->post('/two-factor', ['code' => $wrong])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'Çok fazla hatalı deneme. Lütfen yeniden giriş yapın.']);

        // Bekleyen giris silindi: dogru kod bile artik kabul edilmez.
        $this->post('/two-factor', ['code' => Totp::code($secret, now()->timestamp)])->assertRedirect('/login');
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.mfa_failed', 'user_id' => $admin->id]);
    }

    public function test_a_pending_login_expires_and_can_be_cancelled(): void
    {
        $admin = $this->admin();
        $this->enroll($admin);

        $this->logIn($admin)->assertRedirect('/two-factor');
        $this->travel(11)->minutes();

        $this->get('/two-factor')
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'Oturum süresi doldu. Lütfen yeniden giriş yapın.']);

        $this->logIn($admin)->assertRedirect('/two-factor');
        $this->post('/two-factor/cancel')->assertRedirect('/login');
        $this->get('/two-factor')->assertRedirect('/login');

        // Hic giris baslatilmadan iki asamali sayfalara gidilemez.
        $this->get('/two-factor/setup')->assertRedirect('/login');
    }

    public function test_a_web_session_can_call_the_api(): void
    {
        $staff = $this->staff();

        $this->logIn($staff)->assertRedirect('/dashboard');

        $this->withHeaders(['Referer' => 'http://localhost'])
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.role', 'staff')
            ->assertJsonPath('user.email', $staff->email);
    }

    public function test_logout_ends_the_session(): void
    {
        $staff = $this->staff();

        $this->logIn($staff)->assertRedirect('/dashboard');
        $this->post('/logout')->assertRedirect('/login');

        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.logout', 'user_id' => $staff->id]);
    }

    public function test_pages_and_menus_follow_the_role(): void
    {
        $platform = $this->makeUser(UserRole::PlatformAdmin);
        $admin = $this->admin();
        $staff = $this->staff();

        $this->actingAs($platform)->get('/dashboard')
            ->assertOk()
            ->assertSee('Platform yöneticisi')
            ->assertSee(route('platform.businesses'));
        $this->actingAs($platform)->get('/platform/businesses')->assertOk()->assertSee('businessesPage()', false);

        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertSee('İşletme yöneticisi')
            ->assertDontSee(route('platform.businesses'));
        $this->actingAs($admin)->get('/platform/businesses')->assertStatus(403);

        $this->actingAs($staff)->get('/dashboard')->assertOk()->assertSee('Otopark personeli');
        $this->actingAs($staff)->get('/platform/businesses')->assertStatus(403);
    }

    public function test_accounts_disabled_during_a_session_are_signed_out(): void
    {
        $admin = $this->admin();
        $admin->business->update(['status' => 'disabled']);

        $this->actingAs($admin)->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();

        $customer = $this->makeUser(UserRole::Customer, null, ['is_active' => false]);

        $this->actingAs($customer)->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    /** Personelin actigi sayfanin adresi oturumda kalmissa, sonra giren musteri 403 degil panel gorur. */
    public function test_login_never_redirects_to_a_page_of_another_role(): void
    {
        $customer = $this->makeUser(UserRole::Customer);

        $this->get('/gate')->assertRedirect('/login');
        $this->logIn($customer)->assertRedirect('/dashboard');
        $this->post('/logout');

        $this->get('/my/vehicles')->assertRedirect('/login');
        $this->logIn($customer)->assertRedirect('/my/vehicles');
        $this->post('/logout');

        $this->get('/my/vehicles')->assertRedirect('/login');
        $this->logIn($this->staff())->assertRedirect('/dashboard');
    }
}
