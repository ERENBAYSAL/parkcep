<?php

namespace Tests\Feature\Management;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class PlatformOverviewTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private function enrolled(User $user): User
    {
        $user->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save();

        return $user;
    }

    public function test_the_overview_counts_accounts_and_flags_what_needs_attention(): void
    {
        $platform = $this->makeUser(UserRole::PlatformAdmin);

        $a = $this->makeBusiness('A');
        $b = $this->makeBusiness('B');
        $b->forceFill(['status' => 'disabled'])->save();

        $this->enrolled($this->makeUser(UserRole::BusinessAdmin, $a, ['activated_at' => now()]));
        $this->makeUser(UserRole::BusinessAdmin, $a, ['activated_at' => now()]);          // 2FA yok
        $this->makeUser(UserRole::BusinessAdmin, $b, ['activated_at' => null]);           // aktivasyon bekliyor
        $this->makeUser(UserRole::Staff, $a);
        $this->makeUser(UserRole::Staff, $a);
        foreach (range(1, 3) as $i) {
            $this->makeUser(UserRole::Customer);
        }

        Sanctum::actingAs($platform);

        $this->getJson('/api/v1/platform/overview')
            ->assertOk()
            ->assertJsonPath('data.businesses.total', 2)
            ->assertJsonPath('data.businesses.active', 1)
            ->assertJsonPath('data.businesses.disabled', 1)
            ->assertJsonPath('data.businesses.new_30d', 2)
            ->assertJsonPath('data.accounts.business_admins', 3)
            ->assertJsonPath('data.accounts.staff', 2)
            ->assertJsonPath('data.accounts.customers', 3)
            ->assertJsonPath('data.accounts.admins_without_two_factor', 1)
            ->assertJsonPath('data.accounts.pending_activations', 1)
            ->assertJsonPath('data.feedback.new', 0);
    }

    public function test_the_business_summary_shows_account_level_facts_only(): void
    {
        $platform = $this->makeUser(UserRole::PlatformAdmin);
        $a = $this->makeBusiness('A');

        $this->enrolled($this->makeUser(UserRole::BusinessAdmin, $a, ['activated_at' => now()]));
        $this->makeUser(UserRole::BusinessAdmin, $a, ['activated_at' => null]);
        $this->makeUser(UserRole::Staff, $a, ['is_active' => true]);
        $this->makeUser(UserRole::Staff, $a, ['is_active' => false]);

        Sanctum::actingAs($platform);

        $response = $this->getJson("/api/v1/platform/businesses/{$a->id}/summary")
            ->assertOk()
            ->assertJsonPath('data.name', $a->name)
            ->assertJsonPath('data.admins', 2)
            ->assertJsonPath('data.staff', 2)
            ->assertJsonPath('data.active_staff', 1)
            ->assertJsonPath('data.admins_without_two_factor', 0)
            ->assertJsonPath('data.pending_activations', 1)
            ->assertJsonPath('data.lots', 0)
            ->assertJsonPath('data.spots', 0);

        // Operasyon verisi (gelir, islem, rezervasyon) bu yanitta bulunmaz.
        foreach (['revenue', 'sessions', 'reservations', 'payments'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $response->getContent());
        }

        $this->getJson('/api/v1/platform/businesses/999999/summary')->assertStatus(404);
    }

    public function test_the_activity_log_lists_only_what_platform_admins_did(): void
    {
        $platform = $this->makeUser(UserRole::PlatformAdmin, null, ['name' => 'Platform Sorumlusu']);

        Sanctum::actingAs($platform);
        $this->postJson('/api/v1/platform/businesses', [
            'name' => 'Etkinlik Otopark',
            'admin_name' => 'Yeni Yonetici',
            'admin_email' => 'etkinlik@example.com',
        ])->assertCreated();

        // Isletme yoneticisinin kendi islemi platform etkinligine girmez.
        $admin = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('A'));
        AuditLog::record('test.business_action', $admin, [], $admin->business_id, $admin);

        $rows = collect($this->getJson('/api/v1/platform/activity')->assertOk()->json('data'));

        $this->assertTrue($rows->contains(fn ($row) => $row['action'] === 'business.created' && $row['actor'] === 'Platform Sorumlusu' && $row['business'] === 'Etkinlik Otopark'));
        $this->assertFalse($rows->contains('action', 'test.business_action'));
    }
}
