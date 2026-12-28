<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureFullAccess;
use App\Http\Middleware\RequireVerifiedEmail;
use App\Mail\PasswordResetMail;
use App\Mail\VerifyEmailMail;
use App\Models\User;
use App\Services\OneTimeTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class CustomerAccountTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private const PASSWORD = 'Musteri-Parola-1';

    private const REGISTER = '/api/v1/auth/register';

    private const VERIFY = '/api/v1/auth/email/verify';

    private const RESEND = '/api/v1/auth/email/resend';

    private const FORGOT = '/api/v1/auth/password/forgot';

    private const RESET = '/api/v1/auth/password/reset';

    private const LOGIN = '/api/v1/auth/login';

    private function registerPayload(array $override = []): array
    {
        return array_merge([
            'name' => 'Ali Veli',
            'email' => 'ali@example.com',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'device_name' => 'telefon',
        ], $override);
    }

    /** Gonderilen e-postalar arasindan ilgili adrese giden en son kodu dondurur. */
    private function sentToken(string $mailable, string $email): string
    {
        $token = null;

        Mail::assertSent($mailable, function ($mail) use (&$token, $email) {
            if ($mail->hasTo($email)) {
                $token = $mail->token;

                return true;
            }

            return false;
        });

        return (string) $token;
    }

    public function test_register_creates_customer_and_sends_verification(): void
    {
        Mail::fake();

        $this->postJson(self::REGISTER, $this->registerPayload([
            'role' => 'platform_admin',
            'business_id' => 1,
        ]))
            ->assertCreated()
            ->assertJsonStructure(['token', 'token_type', 'expires_at', 'user' => ['id', 'email', 'role']])
            ->assertJsonPath('user.role', 'customer')
            ->assertJsonPath('user.email_verified', false);

        $user = User::where('email', 'ali@example.com')->firstOrFail();

        $this->assertSame(UserRole::Customer, $user->role);
        $this->assertNull($user->business_id);
        $this->assertNull($user->email_verified_at);
        $this->assertTrue($user->is_active);

        Mail::assertSent(VerifyEmailMail::class, fn ($mail) => $mail->hasTo('ali@example.com'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'customer.registered', 'user_id' => $user->id]);
    }

    public function test_register_validation(): void
    {
        User::factory()->create(['email' => 'ali@example.com']);

        $this->postJson(self::REGISTER, $this->registerPayload())
            ->assertStatus(422)->assertJsonValidationErrors('email');

        $this->postJson(self::REGISTER, $this->registerPayload(['email' => 'ALI@EXAMPLE.COM']))
            ->assertStatus(422)->assertJsonValidationErrors('email');

        $this->postJson(self::REGISTER, $this->registerPayload([
            'email' => 'yeni@example.com', 'password' => 'abc', 'password_confirmation' => 'abc',
        ]))->assertStatus(422)->assertJsonValidationErrors('password');

        $this->postJson(self::REGISTER, $this->registerPayload(['email' => 'gecersiz']))
            ->assertStatus(422)->assertJsonValidationErrors('email');

        $this->postJson(self::REGISTER, $this->registerPayload([
            'email' => 'yeni@example.com', 'password_confirmation' => 'Baska-Parola-1',
        ]))->assertStatus(422)->assertJsonValidationErrors('password');

        $this->assertDatabaseCount('users', 1);
    }

    public function test_unverified_customer_can_login_but_is_blocked_from_verified_only_routes(): void
    {
        Route::middleware([
            'auth:sanctum',
            EnsureAccountIsActive::class,
            EnsureFullAccess::class,
            RequireVerifiedEmail::class,
        ])->get('/api/v1/_test/verified-only', fn () => response()->json(['ok' => true]));

        Sanctum::actingAs($this->makeUser(UserRole::Customer, null, ['email_verified_at' => null]));

        $this->getJson('/api/v1/auth/me')->assertOk();
        $this->getJson('/api/v1/_test/verified-only')
            ->assertStatus(403)
            ->assertJsonPath('code', 'email_not_verified');

        Sanctum::actingAs($this->makeUser(UserRole::Customer, null, ['email_verified_at' => now()]));

        $this->getJson('/api/v1/_test/verified-only')->assertOk();
    }

    public function test_email_verification_flow_and_single_use(): void
    {
        Mail::fake();

        $this->postJson(self::REGISTER, $this->registerPayload())->assertCreated();
        $token = $this->sentToken(VerifyEmailMail::class, 'ali@example.com');

        $this->postJson(self::VERIFY, ['email' => 'ali@example.com', 'token' => 'yanlis-kod'])
            ->assertStatus(422);

        $this->postJson(self::VERIFY, ['email' => 'ali@example.com', 'token' => $token])->assertOk();

        $this->assertNotNull(User::where('email', 'ali@example.com')->value('email_verified_at'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.email_verified']);

        // Baglanti tek kullanimliktir.
        $this->postJson(self::VERIFY, ['email' => 'ali@example.com', 'token' => $token])
            ->assertStatus(422);
    }

    public function test_verification_link_expires(): void
    {
        Mail::fake();

        $this->postJson(self::REGISTER, $this->registerPayload())->assertCreated();
        $token = $this->sentToken(VerifyEmailMail::class, 'ali@example.com');

        $this->travel(25)->hours();

        $this->postJson(self::VERIFY, ['email' => 'ali@example.com', 'token' => $token])
            ->assertStatus(422);

        $this->assertNull(User::where('email', 'ali@example.com')->value('email_verified_at'));
    }

    public function test_resend_replaces_old_link_and_stops_after_verification(): void
    {
        Mail::fake();

        $this->postJson(self::REGISTER, $this->registerPayload())->assertCreated();
        $first = $this->sentToken(VerifyEmailMail::class, 'ali@example.com');
        $user = User::where('email', 'ali@example.com')->firstOrFail();

        $this->postJson(self::RESEND)->assertStatus(401);

        Sanctum::actingAs($user);
        $this->postJson(self::RESEND)->assertOk();

        $second = $this->sentToken(VerifyEmailMail::class, 'ali@example.com');
        $this->assertNotSame($first, $second);

        // Eski baglanti gecersiz, yenisi gecerli.
        $this->postJson(self::VERIFY, ['email' => 'ali@example.com', 'token' => $first])->assertStatus(422);
        $this->postJson(self::VERIFY, ['email' => 'ali@example.com', 'token' => $second])->assertOk();

        Sanctum::actingAs($user->fresh());
        $this->postJson(self::RESEND)->assertStatus(422);
    }

    public function test_forgot_password_does_not_reveal_accounts(): void
    {
        Mail::fake();

        $this->makeUser(UserRole::Customer, null, ['email' => 'ali@example.com']);
        $this->makeUser(UserRole::Customer, null, ['email' => 'pasif@example.com', 'is_active' => false]);

        $known = $this->postJson(self::FORGOT, ['email' => 'ali@example.com'])->assertOk();
        $unknown = $this->postJson(self::FORGOT, ['email' => 'yok@example.com'])->assertOk();
        $this->postJson(self::FORGOT, ['email' => 'pasif@example.com'])->assertOk();

        $this->assertSame($known->json('message'), $unknown->json('message'));

        Mail::assertSentCount(1);
        Mail::assertSent(PasswordResetMail::class, fn ($mail) => $mail->hasTo('ali@example.com'));
    }

    public function test_reset_password_flow(): void
    {
        $user = $this->makeUser(UserRole::Customer, null, ['email' => 'ali@example.com']);
        $user->createToken('telefon');
        $user->createToken('tablet');
        $this->assertDatabaseCount('personal_access_tokens', 2);

        $token = app(OneTimeTokenService::class)->issue($user, OneTimeTokenService::PASSWORD_RESET);

        $payload = [
            'email' => 'ali@example.com',
            'token' => $token,
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ];

        // Zayif parola ve yanlis kod reddedilir; zayif parola kodu tuketmez.
        $this->postJson(self::RESET, array_merge($payload, ['password' => 'abc', 'password_confirmation' => 'abc']))
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->postJson(self::RESET, array_merge($payload, ['token' => 'yanlis-kod']))
            ->assertStatus(422);

        $this->postJson(self::RESET, $payload)->assertOk();

        // Tum acik oturumlar kapandi.
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.password_reset', 'user_id' => $user->id]);

        $this->postJson(self::LOGIN, ['email' => 'ali@example.com', 'password' => 'password'])->assertStatus(401);
        $this->postJson(self::LOGIN, ['email' => 'ali@example.com', 'password' => self::PASSWORD])->assertOk();

        // Kod tek kullanimliktir.
        $this->postJson(self::RESET, $payload)->assertStatus(422);
    }

    public function test_reset_link_expires(): void
    {
        $user = $this->makeUser(UserRole::Customer, null, ['email' => 'ali@example.com']);
        $token = app(OneTimeTokenService::class)->issue($user, OneTimeTokenService::PASSWORD_RESET);

        $this->travel(61)->minutes();

        $this->postJson(self::RESET, [
            'email' => 'ali@example.com',
            'token' => $token,
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])->assertStatus(422);
    }

    public function test_password_reset_does_not_bypass_two_factor(): void
    {
        $admin = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness(), ['email' => 'admin@example.com']);
        $token = app(OneTimeTokenService::class)->issue($admin, OneTimeTokenService::PASSWORD_RESET);

        $this->postJson(self::RESET, [
            'email' => 'admin@example.com',
            'token' => $token,
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])->assertOk();

        $this->postJson(self::LOGIN, ['email' => 'admin@example.com', 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('mfa_setup_required', true)
            ->assertJsonMissingPath('token');
    }

    public function test_mail_failure_does_not_break_registration(): void
    {
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('smtp down'));

        $this->postJson(self::REGISTER, $this->registerPayload())->assertCreated();

        $this->assertDatabaseHas('users', ['email' => 'ali@example.com']);
    }
}
