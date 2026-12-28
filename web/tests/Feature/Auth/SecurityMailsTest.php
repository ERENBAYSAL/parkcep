<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Mail\MailSamples;
use App\Mail\NoticeMail;
use App\Mail\VerifyEmailMail;
use App\Models\User;
use App\Services\OneTimeTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsOperations;
use Tests\TestCase;

class SecurityMailsTest extends TestCase
{
    use BuildsOperations, RefreshDatabase;

    private const CHROME_MAC = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

    private const FIREFOX_WINDOWS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:121.0) Gecko/20100101 Firefox/121.0';

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpOperationsWorld();
    }

    private function customer(): User
    {
        return $this->makeUser(UserRole::Customer, null, ['email_verified_at' => now()]);
    }

    private function assertMailTo(string $email, string $subjectPart): void
    {
        Mail::assertSent(NoticeMail::class, fn (NoticeMail $mail) => $mail->hasTo($email)
            && str_contains($mail->envelope()->subject, $subjectPart));
    }

    public function test_changing_the_password_sends_a_security_mail(): void
    {
        Mail::fake();

        $user = $this->customer();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/password/change', [
            'current_password' => 'password',
            'password' => 'Yeni-Parola-123',
            'password_confirmation' => 'Yeni-Parola-123',
        ])->assertOk();

        $this->assertMailTo($user->email, 'Parolanız değiştirildi');
    }

    public function test_resetting_the_password_sends_a_security_mail(): void
    {
        Mail::fake();

        $user = $this->customer();
        $token = app(OneTimeTokenService::class)->issue($user, OneTimeTokenService::PASSWORD_RESET);

        $this->postJson('/api/v1/auth/password/reset', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'Yeni-Parola-123',
            'password_confirmation' => 'Yeni-Parola-123',
        ])->assertOk();

        $this->assertMailTo($user->email, 'Parolanız sıfırlandı');
    }

    public function test_the_old_address_is_told_when_the_email_changes(): void
    {
        Mail::fake();

        $user = $this->customer();
        $old = $user->email;

        Sanctum::actingAs($user);
        $this->patchJson('/api/v1/account/profile', ['email' => 'yeni@example.com', 'current_password' => 'password'])->assertOk();

        $this->assertMailTo($old, 'E-posta adresiniz değiştirildi');
        Mail::assertSent(VerifyEmailMail::class, fn (VerifyEmailMail $mail) => $mail->hasTo('yeni@example.com'));
        Mail::assertNotSent(NoticeMail::class, fn (NoticeMail $mail) => $mail->hasTo('yeni@example.com'));
    }

    public function test_a_new_device_is_reported_but_the_first_login_and_known_devices_are_not(): void
    {
        Mail::fake();

        $user = $this->customer();
        $login = fn (string $agent, string $device) => $this->postJson(
            '/api/v1/auth/login',
            ['email' => $user->email, 'password' => 'password', 'device_name' => $device],
            ['User-Agent' => $agent]
        )->assertOk();

        $login(self::CHROME_MAC, 'web');
        $this->assertSame(0, Mail::sent(NoticeMail::class)->count(), 'İlk giriş uyarı üretmez.');

        $login(self::FIREFOX_WINDOWS, 'web');
        $this->assertSame(1, Mail::sent(NoticeMail::class)->count());
        $this->assertMailTo($user->email, 'Yeni cihazdan giriş');

        $login(self::FIREFOX_WINDOWS, 'web');
        $this->assertSame(1, Mail::sent(NoticeMail::class)->count(), 'Bilinen cihaz uyarı üretmez.');

        $login('Dart/3.12 (dart:io)', 'ios');
        $this->assertSame(2, Mail::sent(NoticeMail::class)->count(), 'Mobil uygulama ayrı bir cihazdır.');

        $this->assertSame(3, DB::table('login_devices')->where('user_id', $user->id)->count());
    }

    public function test_resetting_two_factor_tells_the_admin(): void
    {
        Mail::fake();

        $platform = $this->makeUser(UserRole::PlatformAdmin);
        $business = $this->makeBusiness('A');
        $admin = $this->makeUser(UserRole::BusinessAdmin, $business, ['activated_at' => now()]);
        $admin->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save();

        Sanctum::actingAs($platform);
        $this->postJson("/api/v1/platform/businesses/{$business->id}/admins/{$admin->id}/reset-two-factor")->assertOk();

        $this->assertMailTo($admin->email, 'İki aşamalı doğrulamanız sıfırlandı');
    }

    public function test_deleting_the_account_sends_a_confirmation_to_the_old_address(): void
    {
        Mail::fake();

        $user = $this->customer();
        $old = $user->email;

        Sanctum::actingAs($user);
        $this->postJson('/api/v1/account/delete', ['password' => 'password'])->assertOk();

        $this->assertMailTo($old, 'Hesabınız silindi');
    }

    public function test_a_failing_mail_server_never_breaks_a_security_action(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp kapalı'));

        $user = $this->customer();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/password/change', [
            'current_password' => 'password',
            'password' => 'Yeni-Parola-123',
            'password_confirmation' => 'Yeni-Parola-123',
        ])->assertOk();
    }

    public function test_every_email_template_renders_in_html_and_plain_text(): void
    {
        foreach (MailSamples::all() as $name => $mail) {
            $html = $mail->render();

            $this->assertStringContainsString('Merhaba Ayşe Yılmaz', $html, $name);
            $this->assertStringContainsString('<table', $html, $name);
            $this->assertStringContainsString('#0b1f3a', $html, "{$name}: marka rengi");
        }

        $text = view('mail.text.notice', [
            'appName' => 'Park', 'name' => 'Ayşe', 'title' => 'Başlık', 'lines' => ['Birinci satır.'],
            'buttonLabel' => 'Aç', 'url' => 'https://example.com/a?b=1&c=2', 'footnote' => 'Not.',
            'showPreferences' => true, 'preferencesUrl' => 'https://example.com/account',
        ])->render();

        $this->assertStringContainsString('Birinci satır.', $text);
        $this->assertStringContainsString('https://example.com/a?b=1&c=2', $text, 'Düz metinde adres kaçırılmaz.');
        $this->assertStringNotContainsString('<', $text);
    }
}
