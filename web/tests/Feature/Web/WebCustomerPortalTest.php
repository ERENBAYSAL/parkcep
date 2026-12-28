<?php

namespace Tests\Feature\Web;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class WebCustomerPortalTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function customer(array $state = []): User
    {
        return $this->makeUser(UserRole::Customer, null, $state);
    }

    public function test_customers_can_log_in_on_the_web_and_see_their_own_portal(): void
    {
        $customer = $this->customer(['email_verified_at' => now()]);

        $this->post('/login', ['email' => $customer->email, 'password' => 'password'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($customer);

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('customerDashboard()', false)
            ->assertSee('liveClock()', false)
            ->assertSee('Araçlarım')
            ->assertSee('Aboneliklerim')
            ->assertDontSee('verifyBanner()', false)
            ->assertDontSee(route('gate.index'))
            ->assertDontSee(route('platform.businesses'))
            ->assertDontSee(route('audit.index'));

        $this->get(route('customer.vehicles'))->assertOk()->assertSee('customerVehicles()', false);
        $this->get(route('customer.subscriptions'))->assertOk()->assertSee('customerSubscriptions()', false);
        $this->get(route('notifications.index'))->assertOk();
    }

    public function test_an_unverified_customer_is_reminded_to_verify_the_email(): void
    {
        $customer = $this->customer(['email_verified_at' => null]);

        $this->actingAs($customer)->get('/dashboard')
            ->assertOk()
            ->assertSee('verifyBanner()', false)
            ->assertSee('doğrulanmamış');
    }

    public function test_inactive_customers_cannot_log_in(): void
    {
        $customer = $this->customer(['is_active' => false]);

        $this->post('/login', ['email' => $customer->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_customers_cannot_open_business_or_platform_pages(): void
    {
        $customer = $this->customer();

        foreach (['/gate', '/parking-lots', '/reservations', '/tariffs', '/reports', '/subscriptions', '/closures', '/staff', '/audit-logs', '/platform/businesses'] as $url) {
            $this->actingAs($customer)->get($url)->assertStatus(403);
        }
    }

    public function test_customer_pages_are_closed_to_business_users_and_guests(): void
    {
        $business = $this->makeBusiness('A');

        foreach ([$this->makeUser(UserRole::BusinessAdmin, $business), $this->makeUser(UserRole::Staff, $business), $this->makeUser(UserRole::PlatformAdmin)] as $user) {
            foreach (['/my/vehicles', '/my/subscriptions'] as $url) {
                $this->actingAs($user)->get($url)->assertStatus(403);
            }
        }

        auth()->logout();

        foreach (['/my/vehicles', '/my/subscriptions'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_the_registration_page_is_public_and_linked_from_the_login_page(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertSee('registerForm()', false)
            ->assertSee('İşletme hesabı oluşturun')
            ->assertSee('Vergi dairesi')
            ->assertDontSee('Ad soyad');

        $this->get('/login')->assertOk()->assertSee(route('register'))->assertDontSee('işletme veya platform hesabınızla');
    }

    public function test_web_registration_creates_a_customer_without_issuing_a_token(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Yeni Müşteri',
            'email' => 'yeni.musteri@example.com',
            'password' => 'Demo-Parola-123',
            'password_confirmation' => 'Demo-Parola-123',
            'device_name' => 'web',
        ])
            ->assertCreated()
            ->assertJsonMissingPath('token')
            ->assertJsonStructure(['message']);

        $user = User::where('email', 'yeni.musteri@example.com')->firstOrFail();

        $this->assertSame(UserRole::Customer, $user->role);
        $this->assertNull($user->email_verified_at);
        $this->assertSame(0, $user->tokens()->count());

        // Ayni parolayla web'den giris yapabilir.
        $this->post('/login', ['email' => 'yeni.musteri@example.com', 'password' => 'Demo-Parola-123'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_vehicles_carry_a_color(): void
    {
        $customer = $this->customer();

        Sanctum::actingAs($customer);

        $id = $this->postJson('/api/v1/vehicles', ['plate' => '34 ABC 123', 'brand' => 'Renault', 'model' => 'Clio', 'color' => 'Beyaz'])
            ->assertCreated()
            ->assertJsonPath('data.color', 'Beyaz')
            ->json('data.id');

        $this->patchJson("/api/v1/vehicles/{$id}", ['color' => 'Siyah'])->assertOk()->assertJsonPath('data.color', 'Siyah');
        $this->patchJson("/api/v1/vehicles/{$id}", ['color' => str_repeat('x', 41)])->assertStatus(422)->assertJsonValidationErrors('color');

        // Silinen plaka yeniden eklenince eski kayit renkle birlikte geri gelir.
        $this->deleteJson("/api/v1/vehicles/{$id}")->assertSuccessful();
        $this->postJson('/api/v1/vehicles', ['plate' => '34ABC123', 'color' => 'Mavi'])
            ->assertCreated()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.color', 'Mavi');
    }

    public function test_the_verify_email_command_marks_the_account_verified(): void
    {
        $customer = $this->customer(['email_verified_at' => null]);

        $this->artisan('park:verify-email', ['email' => $customer->email])->assertSuccessful();
        $this->assertNotNull($customer->fresh()->email_verified_at);

        $this->artisan('park:verify-email', ['email' => 'yok@example.com'])->assertFailed();
    }
}
