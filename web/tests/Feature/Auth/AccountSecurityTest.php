<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\OneTimeTokenService;
use App\Services\Totp;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private const PASSWORD_URL = '/api/v1/auth/password/change';

    private const CODES_URL = '/api/v1/auth/two-factor/recovery-codes';

    private function enroll(User $user, array $recoveryCodes = ['eski-kodu1']): string
    {
        $secret = Totp::generateSecret();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => array_map(fn (string $c) => hash('sha256', $c), $recoveryCodes),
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

    public function test_password_change_validates_input(): void
    {
        $user = $this->makeUser(UserRole::Customer);
        $user->forceFill(['password' => 'Mevcut-Parola-1'])->save();

        $this->postJson(self::PASSWORD_URL, [])->assertStatus(401);

        Sanctum::actingAs($user);

        $good = ['password' => 'Yeni-Parola-123', 'password_confirmation' => 'Yeni-Parola-123'];

        $this->postJson(self::PASSWORD_URL, ['current_password' => 'yanlis'] + $good)
            ->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->postJson(self::PASSWORD_URL, ['current_password' => 'Mevcut-Parola-1', 'password' => 'abc', 'password_confirmation' => 'abc'])
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->postJson(self::PASSWORD_URL, ['current_password' => 'Mevcut-Parola-1', 'password' => 'Yeni-Parola-123', 'password_confirmation' => 'Baska-Parola-1'])
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->postJson(self::PASSWORD_URL, ['current_password' => 'Mevcut-Parola-1', 'password' => 'Mevcut-Parola-1', 'password_confirmation' => 'Mevcut-Parola-1'])
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->postJson(self::PASSWORD_URL, $good)->assertStatus(422)->assertJsonValidationErrors('current_password');

        $this->assertTrue(Hash::check('Mevcut-Parola-1', $user->fresh()->password));
    }

    public function test_password_change_revokes_other_sessions_and_tokens_but_keeps_the_current_one(): void
    {
        $business = $this->makeBusiness('A');
        $user = $this->makeUser(UserRole::Staff, $business);

        $keep = $user->createToken('bu-cihaz')->plainTextToken;
        $user->createToken('baska-cihaz');
        $user->createToken('eski-telefon');

        DB::table('sessions')->insert([
            'id' => 'baska-tarayici',
            'user_id' => $user->id,
            'ip_address' => '10.0.0.1',
            'user_agent' => 'test',
            'payload' => 'x',
            'last_activity' => time(),
        ]);

        $this->withHeader('Authorization', 'Bearer '.$keep)
            ->postJson(self::PASSWORD_URL, [
                'current_password' => 'password',
                'password' => 'Yeni-Parola-123',
                'password_confirmation' => 'Yeni-Parola-123',
            ])
            ->assertOk();

        $this->assertTrue(Hash::check('Yeni-Parola-123', $user->fresh()->password));
        $this->assertSame(1, $user->tokens()->count());
        $this->assertNotNull(PersonalAccessToken::findToken($keep));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.password_changed', 'user_id' => $user->id]);

        // Yeni parola gecerli, eskisi degil.
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertStatus(401);
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Yeni-Parola-123'])->assertOk();
    }

    public function test_recovery_codes_can_be_regenerated_with_password_and_a_fresh_code(): void
    {
        $admin = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('A'));
        $secret = $this->enroll($admin);

        Sanctum::actingAs($admin);

        $this->postJson(self::CODES_URL, [])->assertStatus(422);

        $this->postJson(self::CODES_URL, ['password' => 'yanlis', 'code' => Totp::code($secret, now()->timestamp)])
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->postJson(self::CODES_URL, ['password' => 'password', 'code' => $this->wrongCode($secret)])
            ->assertStatus(422)->assertJsonValidationErrors('code');

        // Eski kodlar yenilenmeden once gecerlidir (tuketmeden kontrol: yenilemeden sonra gecersiz olmali).
        $code = Totp::code($secret, now()->timestamp);

        $response = $this->postJson(self::CODES_URL, ['password' => 'password', 'code' => $code])
            ->assertOk()
            ->assertJsonCount(8, 'recovery_codes');

        $codes = $response->json('recovery_codes');
        $mfa = app(TwoFactorService::class);

        $this->assertFalse($mfa->consumeRecoveryCode($admin->fresh(), 'eski-kodu1'));
        $this->assertTrue($mfa->consumeRecoveryCode($admin->fresh(), $codes[0]));
        $this->assertFalse($mfa->consumeRecoveryCode($admin->fresh(), $codes[0]));

        // Kodlar duz metin saklanmaz; ayni TOTP kodu tekrar kullanilamaz.
        $this->assertStringNotContainsString($codes[1], json_encode($admin->fresh()->two_factor_recovery_codes));
        $this->postJson(self::CODES_URL, ['password' => 'password', 'code' => $code])
            ->assertStatus(422)->assertJsonValidationErrors('code');

        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.recovery_codes_regenerated', 'user_id' => $admin->id]);
    }

    public function test_recovery_codes_require_an_enrolled_account(): void
    {
        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('A')));

        $this->postJson(self::CODES_URL, ['password' => 'password', 'code' => '123456'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'two_factor_disabled');
    }

    public function test_a_password_reset_closes_every_web_session_and_token(): void
    {
        $user = $this->makeUser(UserRole::Customer);
        $other = $this->makeUser(UserRole::Customer);
        $user->createToken('telefon');

        foreach ([[$user, 'eski-oturum'], [$other, 'baska-kullanici']] as [$owner, $id]) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()]);
        }

        $this->postJson('/api/v1/auth/password/reset', [
            'email' => $user->email,
            'token' => app(OneTimeTokenService::class)->issue($user, OneTimeTokenService::PASSWORD_RESET),
            'password' => 'Yeni-Parola-2026',
            'password_confirmation' => 'Yeni-Parola-2026',
        ])->assertOk();

        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(['baska-kullanici'], DB::table('sessions')->pluck('id')->all());
    }

    public function test_login_does_the_same_amount_of_hashing_for_unknown_accounts(): void
    {
        $user = $this->makeUser(UserRole::Customer);

        // Ilk deneme bos hash'i onbellege koyar; sonrasinda iki durumda da tek hash denetimi yapilir, yeni hash uretilmez.
        $this->postJson('/api/v1/auth/login', ['email' => 'yok@example.com', 'password' => 'yanlis'])->assertStatus(401);

        Hash::partialMock()->shouldReceive('make')->never();
        Hash::shouldReceive('check')->twice()->andReturnFalse();

        foreach (['yok2@example.com', $user->email] as $email) {
            $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'yanlis'])->assertStatus(401);
        }
    }
}
