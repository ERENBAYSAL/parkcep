<?php

namespace Tests\Feature\Console;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class ResetTwoFactorTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private function enrolled(UserRole $role = UserRole::PlatformAdmin): User
    {
        $user = $this->makeUser($role, $role === UserRole::PlatformAdmin ? null : $this->makeBusiness('A'));

        $user->forceFill([
            'two_factor_secret' => Totp::generateSecret(),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => [hash('sha256', 'abcde-fghij')],
        ])->save();

        return $user;
    }

    public function test_it_resets_two_factor_without_asking_when_forced(): void
    {
        $user = $this->enrolled();
        $user->createToken('telefon');

        $this->artisan('park:reset-two-factor', ['email' => $user->email, '--force' => true])->assertSuccessful();

        $fresh = $user->fresh();

        $this->assertFalse($fresh->hasTwoFactorEnabled());
        $this->assertNull($fresh->two_factor_secret);
        $this->assertNull($fresh->two_factor_recovery_codes);
        $this->assertSame(0, $fresh->tokens()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.two_factor_reset', 'subject_id' => $user->id]);
    }

    public function test_it_asks_for_confirmation_and_respects_a_refusal(): void
    {
        $user = $this->enrolled(UserRole::BusinessAdmin);
        $question = "{$user->email} hesabının iki aşamalı doğrulaması sıfırlansın mı?";

        $this->artisan('park:reset-two-factor', ['email' => $user->email])
            ->expectsConfirmation($question, 'no')
            ->assertSuccessful();

        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());

        $this->artisan('park:reset-two-factor', ['email' => $user->email])
            ->expectsConfirmation($question, 'yes')
            ->assertSuccessful();

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_it_rejects_unknown_and_exempt_accounts(): void
    {
        $this->artisan('park:reset-two-factor', ['email' => 'yok@example.com', '--force' => true])->assertFailed();

        // Personel ve musteri icin 2FA zorunlu degildir.
        $staff = $this->makeUser(UserRole::Staff, $this->makeBusiness('A'));

        $this->artisan('park:reset-two-factor', ['email' => $staff->email, '--force' => true])->assertFailed();

        // Kurulu olmayan yonetici icin yapilacak bir sey yoktur ve hata verilmez.
        $admin = $this->makeUser(UserRole::PlatformAdmin);

        $this->artisan('park:reset-two-factor', ['email' => $admin->email, '--force' => true])->assertSuccessful();
        $this->assertDatabaseMissing('audit_logs', ['action' => 'user.two_factor_reset']);
    }
}
