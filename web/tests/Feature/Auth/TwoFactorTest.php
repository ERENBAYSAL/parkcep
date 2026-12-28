<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private const LOGIN = '/api/v1/auth/login';

    /** Ayni testte farkli token'larla ard arda istek: onbellekteki kimlik dogrulama durumunu sifirla. */
    private function bearer(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    private function admin(): User
    {
        return $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness());
    }

    private function login(User $user): TestResponse
    {
        return $this->postJson(self::LOGIN, ['email' => $user->email, 'password' => 'password']);
    }

    /** Kullaniciyi dogrudan 2FA'li hale getirir (kurulum akisini test etmeyen testler icin). */
    private function enroll(User $user, array $recoveryCodes = []): string
    {
        $secret = Totp::generateSecret();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => array_map(fn (string $c) => hash('sha256', $c), $recoveryCodes),
        ])->save();

        return $secret;
    }

    private function validCode(string $secret): string
    {
        return Totp::code($secret, now()->timestamp);
    }

    /** Su an gecerli olabilecek hicbir kodla cakismayan yanlis kod. */
    private function wrongCode(string $secret): string
    {
        $now = now()->timestamp;
        $valid = [
            Totp::code($secret, $now - 30),
            Totp::code($secret, $now),
            Totp::code($secret, $now + 30),
        ];

        foreach (['000000', '111111', '222222'] as $candidate) {
            if (! in_array($candidate, $valid, true)) {
                return $candidate;
            }
        }

        return '333333';
    }

    public function test_unenrolled_admin_gets_setup_challenge_not_a_full_token(): void
    {
        $admin = $this->admin();

        $response = $this->login($admin)
            ->assertOk()
            ->assertJsonPath('mfa_setup_required', true)
            ->assertJsonMissingPath('token')
            ->assertJsonStructure(['mfa_token', 'expires_at']);

        $challenge = $response->json('mfa_token');

        $this->bearer($challenge)->getJson('/api/v1/auth/me')->assertStatus(403);
        $this->bearer($challenge)->getJson('/api/v1/parking-lots')->assertStatus(403);
    }

    public function test_setup_and_confirm_enable_two_factor(): void
    {
        $admin = $this->admin();
        $challenge = $this->login($admin)->json('mfa_token');

        $setup = $this->bearer($challenge)->postJson('/api/v1/auth/mfa/setup')
            ->assertOk()
            ->assertJsonStructure(['secret', 'otpauth_uri']);

        $secret = $setup->json('secret');
        $this->assertStringStartsWith('otpauth://totp/', $setup->json('otpauth_uri'));

        // Anahtar veritabaninda duz metin olarak saklanmaz.
        $raw = DB::table('users')->where('id', $admin->id)->value('two_factor_secret');
        $this->assertNotSame($secret, $raw);

        // Yanlis kod 2FA'yi etkinlestirmez.
        $this->bearer($challenge)
            ->postJson('/api/v1/auth/mfa/confirm', ['code' => $this->wrongCode($secret)])
            ->assertStatus(422);
        $this->assertFalse($admin->fresh()->hasTwoFactorEnabled());

        $confirm = $this->bearer($challenge)
            ->postJson('/api/v1/auth/mfa/confirm', ['code' => $this->validCode($secret)])
            ->assertOk()
            ->assertJsonStructure(['token', 'recovery_codes', 'user'])
            ->assertJsonCount(8, 'recovery_codes');

        $fresh = $admin->fresh();
        $this->assertTrue($fresh->hasTwoFactorEnabled());

        // Kurtarma kodlari yalnizca hash olarak saklanir.
        $this->assertStringNotContainsString(
            $confirm->json('recovery_codes.0'),
            json_encode($fresh->two_factor_recovery_codes)
        );

        $this->bearer($confirm->json('token'))->getJson('/api/v1/auth/me')->assertOk();

        // Gecici dogrulama token'i tuketildi.
        $this->bearer($challenge)->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_enrolled_admin_must_verify_code(): void
    {
        $admin = $this->admin();
        $secret = $this->enroll($admin);

        $challenge = $this->login($admin)
            ->assertOk()
            ->assertJsonPath('mfa_required', true)
            ->assertJsonMissingPath('token')
            ->json('mfa_token');

        $this->bearer($challenge)->getJson('/api/v1/auth/me')->assertStatus(403);

        $verify = $this->bearer($challenge)
            ->postJson('/api/v1/auth/mfa/verify', ['code' => $this->validCode($secret)])
            ->assertOk()
            ->assertJsonStructure(['token', 'user']);

        $this->bearer($verify->json('token'))->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.two_factor_enabled', true);

        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'user_id' => $admin->id]);
    }

    public function test_five_wrong_codes_revoke_the_challenge(): void
    {
        $admin = $this->admin();
        $secret = $this->enroll($admin);
        $challenge = $this->login($admin)->json('mfa_token');
        $wrong = $this->wrongCode($secret);

        for ($i = 0; $i < 4; $i++) {
            $this->bearer($challenge)->postJson('/api/v1/auth/mfa/verify', ['code' => $wrong])
                ->assertStatus(422);
        }

        $this->bearer($challenge)->postJson('/api/v1/auth/mfa/verify', ['code' => $wrong])
            ->assertStatus(401);

        // Token iptal edildi: dogru kod bile artik kabul edilmez.
        $this->bearer($challenge)
            ->postJson('/api/v1/auth/mfa/verify', ['code' => $this->validCode($secret)])
            ->assertStatus(401);

        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.mfa_failed', 'user_id' => $admin->id]);
    }

    public function test_code_cannot_be_replayed(): void
    {
        $admin = $this->admin();
        $secret = $this->enroll($admin);
        $code = $this->validCode($secret);

        $first = $this->login($admin)->json('mfa_token');
        $this->bearer($first)->postJson('/api/v1/auth/mfa/verify', ['code' => $code])->assertOk();

        $second = $this->login($admin)->json('mfa_token');
        $this->bearer($second)->postJson('/api/v1/auth/mfa/verify', ['code' => $code])->assertStatus(422);
    }

    public function test_recovery_code_works_only_once(): void
    {
        $admin = $this->admin();
        $this->enroll($admin, ['abcde-fghij', 'klmno-pqrst']);

        $first = $this->login($admin)->json('mfa_token');
        $this->bearer($first)->postJson('/api/v1/auth/mfa/verify', ['recovery_code' => 'abcde-fghij'])
            ->assertOk()
            ->assertJsonStructure(['token']);

        $second = $this->login($admin)->json('mfa_token');
        $this->bearer($second)->postJson('/api/v1/auth/mfa/verify', ['recovery_code' => 'abcde-fghij'])
            ->assertStatus(422);

        // Kullanilmamis diger kurtarma kodu hala gecerli.
        $third = $this->login($admin)->json('mfa_token');
        $this->bearer($third)->postJson('/api/v1/auth/mfa/verify', ['recovery_code' => 'klmno-pqrst'])
            ->assertOk();
    }

    public function test_full_token_cannot_use_mfa_endpoints(): void
    {
        $staff = $this->makeUser(UserRole::Staff, $this->makeBusiness());

        $token = $this->login($staff)->assertOk()->json('token');

        $this->bearer($token)->postJson('/api/v1/auth/mfa/setup')->assertStatus(403);
        $this->bearer($token)->postJson('/api/v1/auth/mfa/verify', ['code' => '123456'])->assertStatus(403);
    }
}
