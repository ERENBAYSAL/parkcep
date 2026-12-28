<?php

namespace Tests\Feature\Auth;

use App\Enums\BusinessStatus;
use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    private const LOGIN_URL = '/api/v1/auth/login';

    private function makeBusiness(array $attrs = []): Business
    {
        return Business::create(array_merge([
            'name' => 'Test Otopark',
            'slug' => 'test-'.uniqid(),
            'status' => BusinessStatus::Active->value,
        ], $attrs));
    }

    private function makeUser(UserRole $role, ?Business $business = null, array $state = []): User
    {
        return User::factory()->create(array_merge([
            'role' => $role,
            'business_id' => $business?->id,
            'activated_at' => now(),
        ], $state));
    }

    public function test_login_returns_token_and_user(): void
    {
        $staff = $this->makeUser(UserRole::Staff, $this->makeBusiness());

        $this->postJson(self::LOGIN_URL, [
            'email' => $staff->email,
            'password' => 'password',
            'device_name' => 'test-device',
        ])
            ->assertOk()
            ->assertJsonStructure(['token', 'token_type', 'expires_at', 'user' => ['id', 'name', 'email', 'role']])
            ->assertJsonPath('user.role', 'staff');

        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertNotNull(PersonalAccessToken::first()->expires_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'user_id' => $staff->id]);
    }

    public function test_customer_without_business_can_login(): void
    {
        $customer = $this->makeUser(UserRole::Customer);

        $this->postJson(self::LOGIN_URL, ['email' => $customer->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('user.role', 'customer');
    }

    public function test_wrong_password_and_unknown_email_give_same_response(): void
    {
        $user = $this->makeUser(UserRole::Customer);

        $wrongPassword = $this->postJson(self::LOGIN_URL, ['email' => $user->email, 'password' => 'yanlis-parola']);
        $unknownEmail = $this->postJson(self::LOGIN_URL, ['email' => 'yok@example.com', 'password' => 'password']);

        $wrongPassword->assertStatus(401)->assertJsonPath('message', 'E-posta veya parola hatalı.');
        $unknownEmail->assertStatus(401)->assertJsonPath('message', 'E-posta veya parola hatalı.');
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = $this->makeUser(UserRole::Customer, null, ['is_active' => false]);

        $this->postJson(self::LOGIN_URL, ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(403);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_user_of_disabled_business_cannot_login(): void
    {
        $business = $this->makeBusiness(['status' => BusinessStatus::Disabled->value]);
        $admin = $this->makeUser(UserRole::BusinessAdmin, $business);

        $this->postJson(self::LOGIN_URL, ['email' => $admin->email, 'password' => 'password'])
            ->assertStatus(403);
    }

    public function test_staff_must_be_activated_before_login(): void
    {
        $staff = $this->makeUser(UserRole::Staff, $this->makeBusiness(), ['activated_at' => null]);

        $this->postJson(self::LOGIN_URL, ['email' => $staff->email, 'password' => 'password'])
            ->assertStatus(403);
    }

    public function test_login_is_rate_limited(): void
    {
        $user = $this->makeUser(UserRole::Customer);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::LOGIN_URL, ['email' => $user->email, 'password' => 'yanlis'])
                ->assertStatus(401);
        }

        $this->postJson(self::LOGIN_URL, ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(429);
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_me_returns_staff_permissions_and_lots(): void
    {
        $business = $this->makeBusiness();
        $lot = $business->parkingLots()->create(['name' => 'Merkez Otopark']);
        $staff = $this->makeUser(UserRole::Staff, $business);
        $staff->permissions()->create(['permission' => StaffPermission::QrVerify]);
        $staff->assignedParkingLots()->attach($lot->id);

        Sanctum::actingAs($staff);

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.role', 'staff')
            ->assertJsonPath('user.permissions.0', 'qr_verify')
            ->assertJsonPath('user.parking_lot_ids.0', $lot->id)
            ->assertJsonPath('user.business.id', $business->id);
    }

    public function test_existing_token_stops_working_when_user_is_deactivated(): void
    {
        $user = $this->makeUser(UserRole::Customer, null, ['is_active' => false]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/auth/me')->assertStatus(403);
    }

    public function test_existing_token_stops_working_when_business_is_disabled(): void
    {
        $business = $this->makeBusiness(['status' => BusinessStatus::Disabled->value]);
        $admin = $this->makeUser(UserRole::BusinessAdmin, $business);

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/auth/me')->assertStatus(403);
    }

    public function test_logout_revokes_the_token(): void
    {
        $user = $this->makeUser(UserRole::Customer);

        $token = $this->postJson(self::LOGIN_URL, ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->json('token');

        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}
