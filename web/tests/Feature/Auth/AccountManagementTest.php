<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\AuthorizedPickup;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsOperations;
use Tests\TestCase;

class AccountManagementTest extends TestCase
{
    use BuildsOperations, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpOperationsWorld();
    }

    private function customer(): User
    {
        return $this->makeUser(UserRole::Customer, null, ['email_verified_at' => now()]);
    }

    /** Belirteçle istek: önceki isteğin kullanıcı önbelleği temizlenir. */
    private function as(string $plain): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($plain);
    }

    // ---- profil ----------------------------------------------------------------------------------

    public function test_the_name_can_be_changed_and_an_empty_request_is_rejected(): void
    {
        $user = $this->customer();
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/account/profile', ['name' => 'Yeni Ad Soyad'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Yeni Ad Soyad');

        $this->assertSame('Yeni Ad Soyad', $user->fresh()->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.profile_updated']);

        $this->patchJson('/api/v1/account/profile', [])->assertStatus(422);
        $this->patchJson('/api/v1/account/profile', ['name' => 'ab'])->assertStatus(422)->assertJsonValidationErrors('name');
    }

    public function test_changing_the_email_needs_the_current_password_and_asks_customers_to_verify_again(): void
    {
        $user = $this->customer();
        $other = $this->customer();
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/account/profile', ['email' => 'yeni@example.com'])
            ->assertStatus(422)->assertJsonValidationErrors('current_password');

        $this->patchJson('/api/v1/account/profile', ['email' => 'yeni@example.com', 'current_password' => 'yanlis-parola'])
            ->assertStatus(422)->assertJsonValidationErrors('current_password');

        $this->patchJson('/api/v1/account/profile', ['email' => $other->email, 'current_password' => 'password'])
            ->assertStatus(422)->assertJsonValidationErrors('email');

        $this->assertNotSame('yeni@example.com', $user->fresh()->email);

        $this->patchJson('/api/v1/account/profile', ['email' => 'Yeni@Example.com', 'current_password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.email', 'yeni@example.com')
            ->assertJsonPath('data.email_verified', false);

        $this->assertSame('yeni@example.com', $user->fresh()->email);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_the_same_email_does_not_ask_for_a_password(): void
    {
        $user = $this->customer();
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/account/profile', ['email' => strtoupper($user->email), 'name' => 'Başka Ad Soyad'])
            ->assertOk()
            ->assertJsonPath('data.email_verified', true);
    }

    // ---- oturumlar -------------------------------------------------------------------------------

    public function test_tokens_are_listed_and_can_be_revoked_one_by_one(): void
    {
        $user = $this->customer();
        $stranger = $this->customer();

        $ios = $user->createToken('ios', ['*'], now()->addDays(30));
        $android = $user->createToken('android', ['*'], now()->addDays(30));
        $theirs = $stranger->createToken('ios', ['*'], now()->addDays(30));
        $user->createToken('mfa-challenge', ['mfa:verify'], now()->addMinutes(10));

        $list = $this->as($ios->plainTextToken)->getJson('/api/v1/account/sessions')->assertOk()->json('data');

        $this->assertCount(2, $list, 'İkinci adım belirteci listede görünmemeli.');
        $this->assertSame('token-'.$ios->accessToken->id, $list[0]['key']);
        $this->assertTrue($list[0]['current']);
        $this->assertSame('iPhone / iPad uygulaması', $list[0]['label']);
        $this->assertFalse($list[1]['current']);

        // Bu cihazın oturumu buradan kapatılmaz.
        $this->as($ios->plainTextToken)->deleteJson('/api/v1/account/sessions/token-'.$ios->accessToken->id)
            ->assertStatus(409)->assertJsonPath('code', 'cannot_revoke_current');

        // Başkasının oturumu ve olmayan oturum bulunamaz.
        $this->as($ios->plainTextToken)->deleteJson('/api/v1/account/sessions/token-'.$theirs->accessToken->id)->assertStatus(404);
        $this->as($ios->plainTextToken)->deleteJson('/api/v1/account/sessions/token-999999')->assertStatus(404);
        $this->as($ios->plainTextToken)->deleteJson('/api/v1/account/sessions/uydurma')->assertStatus(404);

        $this->as($ios->plainTextToken)->deleteJson('/api/v1/account/sessions/token-'.$android->accessToken->id)->assertOk();

        $this->assertCount(1, $this->as($ios->plainTextToken)->getJson('/api/v1/account/sessions')->json('data'));

        // Kapatılan belirteç artık çalışmaz.
        $this->as($android->plainTextToken)->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $theirs->accessToken->id]);
    }

    public function test_web_sessions_are_listed_with_a_readable_device_and_revoked_with_the_others(): void
    {
        if (! Schema::hasTable('sessions')) {
            $this->markTestSkipped('sessions tablosu yok.');
        }

        $user = $this->customer();
        $stranger = $this->customer();
        $current = $user->createToken('ios', ['*'], now()->addDays(30));

        $row = fn (string $id, int $userId, string $agent) => [
            'id' => $id,
            'user_id' => $userId,
            'ip_address' => '203.0.113.7',
            'user_agent' => $agent,
            'payload' => '',
            'last_activity' => time() - 60,
        ];

        DB::table('sessions')->insert([
            $row('sessionmac000000000000000000000000000000', $user->id, 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36'),
            $row('sessionios000000000000000000000000000000', $user->id, 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1'),
            $row('sessionother00000000000000000000000000000', $stranger->id, 'Mozilla/5.0 (Windows NT 10.0) Firefox/121.0'),
        ]);

        $labels = collect($this->as($current->plainTextToken)->getJson('/api/v1/account/sessions')->assertOk()->json('data'))->pluck('label');

        $this->assertTrue($labels->contains('Chrome · macOS (web)'));
        $this->assertTrue($labels->contains('Safari · iOS (web)'));
        $this->assertCount(3, $labels, 'İki web oturumu ve bir belirteç.');

        // Başkasının web oturumu kapatılamaz.
        $this->as($current->plainTextToken)->deleteJson('/api/v1/account/sessions/web-sessionother00000000000000000000000000000')->assertStatus(404);

        $this->as($current->plainTextToken)->deleteJson('/api/v1/account/sessions/web-sessionmac000000000000000000000000000000')->assertOk();
        $this->assertDatabaseMissing('sessions', ['id' => 'sessionmac000000000000000000000000000000']);

        $other = $user->createToken('android', ['*'], now()->addDays(30));

        $this->as($current->plainTextToken)->postJson('/api/v1/account/sessions/revoke-others')
            ->assertOk()
            ->assertJsonPath('revoked', 2);

        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'sessionother00000000000000000000000000000']);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $other->accessToken->id]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $current->accessToken->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.sessions_revoked']);
    }

    public function test_api_tokens_expire_after_thirty_days(): void
    {
        $user = $this->customer();

        $login = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password', 'device_name' => 'ios'])->assertOk();
        $token = $login->json('token');

        $this->assertEqualsWithDelta(
            now()->addDays(30)->timestamp,
            Carbon::parse($login->json('expires_at'))->timestamp,
            120
        );

        $this->as($token)->getJson('/api/v1/auth/me')->assertOk();

        $this->travel(29)->days();
        $this->as($token)->getJson('/api/v1/auth/me')->assertOk();

        $this->travel(2)->days();
        $this->as($token)->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    // ---- hesap silme -----------------------------------------------------------------------------

    public function test_a_customer_deletes_their_account_and_personal_data_is_anonymized(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $email = $customer->email;

        Sanctum::actingAs($customer);
        $this->postJson('/api/v1/authorized-pickups', ['name' => 'Mehmet Veli', 'phone' => '0555 000 11 22'])->assertCreated();
        $customer->createToken('ios', ['*'], now()->addDays(30));

        // Yanlış parola.
        $this->postJson('/api/v1/account/delete', ['password' => 'yanlis'])->assertStatus(422)->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/account/delete', [])->assertStatus(422);
        $this->assertTrue($customer->fresh()->is_active);

        $this->postJson('/api/v1/account/delete', ['password' => 'password'])
            ->assertOk()
            ->assertJsonPath('message', 'Hesabınız silindi.');

        $fresh = $customer->fresh();

        $this->assertSame('Silinmiş kullanıcı', $fresh->name);
        $this->assertStringStartsWith('silinmis-'.$customer->id.'-', $fresh->email);
        $this->assertStringEndsWith('@silinmis.invalid', $fresh->email);
        $this->assertFalse($fresh->is_active);
        $this->assertNotNull($fresh->anonymized_at);
        $this->assertTrue(Vehicle::withTrashed()->findOrFail($vehicle->id)->trashed());
        $this->assertNotNull(AuthorizedPickup::where('user_id', $customer->id)->firstOrFail()->revoked_at);
        $this->assertNull(AuthorizedPickup::where('user_id', $customer->id)->firstOrFail()->phone);
        $this->assertSame(0, $customer->tokens()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.deleted']);

        // Eski e-posta ve parolayla artık girilemez.
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'password', 'device_name' => 'ios'])->assertStatus(401);
    }

    public function test_an_account_with_open_reservations_cannot_be_deleted(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');

        $start = now()->addDay()->startOfHour();
        $id = $this->holdAs($customer, $vehicle, $this->spotA, $start, $start->copy()->addHours(2))->assertCreated()->json('data.id');

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/reservations/{$id}/confirm")->assertOk();

        $this->postJson('/api/v1/account/delete', ['password' => 'password'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'account_has_active_items')
            ->assertJsonPath('blockers.reservations', 1);

        $this->assertTrue($customer->fresh()->is_active);
        $this->assertNull($customer->fresh()->anonymized_at);

        // Rezervasyon iptal edilince silinebilir.
        Reservation::withoutGlobalScopes()->whereKey($id)->update(['status' => 'cancelled']);

        $this->postJson('/api/v1/account/delete', ['password' => 'password'])->assertOk();
        $this->assertNotNull($customer->fresh()->anonymized_at);
    }

    public function test_only_customers_can_delete_their_own_account(): void
    {
        foreach ([$this->admin, $this->gate, $this->makeUser(UserRole::PlatformAdmin)] as $user) {
            Sanctum::actingAs($user);

            $this->postJson('/api/v1/account/delete', ['password' => 'password'])->assertStatus(403);
            $this->assertTrue($user->fresh()->is_active);
        }
    }
}
