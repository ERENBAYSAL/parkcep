<?php

namespace Tests\Feature\Management;

use App\Enums\UserRole;
use App\Models\Business;
use App\Models\User;
use App\Services\ActivationService;
use App\Services\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class PlatformAdminAccountsTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private User $platform;

    private Business $business;

    private User $enrolled;

    private User $pending;

    private User $staff;

    private User $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->platform = $this->makeUser(UserRole::PlatformAdmin);
        $this->business = $this->makeBusiness('A');
        $other = $this->makeBusiness('B');

        $this->enrolled = $this->makeUser(UserRole::BusinessAdmin, $this->business, ['name' => 'Ayse Yonetici']);
        $this->enrolled->forceFill([
            'two_factor_secret' => Totp::generateSecret(),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => [hash('sha256', 'abcde-fghij')],
        ])->save();

        $this->pending = $this->makeUser(UserRole::BusinessAdmin, $this->business, ['name' => 'Zeynep Bekleyen', 'activated_at' => null]);
        $this->staff = $this->makeUser(UserRole::Staff, $this->business);
        $this->outsider = $this->makeUser(UserRole::BusinessAdmin, $other);
    }

    private function url(string $suffix = '', ?int $business = null): string
    {
        return '/api/v1/platform/businesses/'.($business ?? $this->business->id).'/admins'.$suffix;
    }

    public function test_it_lists_only_the_business_admins_of_that_business(): void
    {
        Sanctum::actingAs($this->platform);

        $response = $this->getJson($this->url())
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $byName = collect($response->json('data'))->keyBy('name');

        $this->assertTrue($byName['Ayse Yonetici']['activated']);
        $this->assertTrue($byName['Ayse Yonetici']['two_factor_enabled']);
        $this->assertFalse($byName['Zeynep Bekleyen']['activated']);
        $this->assertFalse($byName['Zeynep Bekleyen']['two_factor_enabled']);

        // Personel, baska isletmenin yoneticisi ve hassas alanlar listede yok.
        $body = $response->getContent();
        $this->assertStringNotContainsString($this->staff->email, $body);
        $this->assertStringNotContainsString($this->outsider->email, $body);
        $this->assertStringNotContainsString('two_factor_secret', $body);
        $this->assertStringNotContainsString('password', $body);
    }

    public function test_resetting_two_factor_clears_it_and_closes_every_session(): void
    {
        $this->enrolled->createToken('telefon');
        $this->enrolled->createToken('tablet');

        DB::table('sessions')->insert([
            'id' => 'acik-oturum',
            'user_id' => $this->enrolled->id,
            'ip_address' => '10.0.0.1',
            'user_agent' => 'test',
            'payload' => 'x',
            'last_activity' => time(),
        ]);

        Sanctum::actingAs($this->platform);

        $this->postJson($this->url("/{$this->enrolled->id}/reset-two-factor"))
            ->assertOk()
            ->assertJsonPath('admin.two_factor_enabled', false);

        $fresh = $this->enrolled->fresh();

        $this->assertNull($fresh->two_factor_secret);
        $this->assertNull($fresh->two_factor_recovery_codes);
        $this->assertNull($fresh->two_factor_confirmed_at);
        $this->assertFalse($fresh->hasTwoFactorEnabled());
        $this->assertSame(0, $fresh->tokens()->count());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $this->enrolled->id)->count());

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.two_factor_reset',
            'user_id' => $this->platform->id,
            'business_id' => $this->business->id,
        ]);

        // Hesap bir sonraki giriste kurulum asamasina yonlenir.
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', ['email' => $this->enrolled->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('mfa_setup_required', true);
    }

    public function test_activation_codes_can_be_reissued_only_for_pending_admins(): void
    {
        $oldCode = app(ActivationService::class)->issue($this->pending);

        Sanctum::actingAs($this->platform);

        $new = $this->postJson($this->url("/{$this->pending->id}/activation"))
            ->assertOk()
            ->assertJsonStructure(['activation_code', 'activation_expires_in_hours', 'admin'])
            ->json('activation_code');

        $this->assertNotSame($oldCode, $new);

        // Eski kod gecersiz, yeni kod gecerli.
        $payload = ['password' => 'Yeni-Parola-123', 'password_confirmation' => 'Yeni-Parola-123'];

        $this->postJson('/api/v1/auth/activate', ['email' => $this->pending->email, 'token' => $oldCode] + $payload)->assertStatus(422);
        $this->postJson('/api/v1/auth/activate', ['email' => $this->pending->email, 'token' => $new] + $payload)->assertOk();

        // Aktive olmus hesap icin yeni kod uretilemez.
        $this->postJson($this->url("/{$this->pending->id}/activation"))
            ->assertStatus(422)
            ->assertJsonPath('code', 'already_activated');

        $this->assertDatabaseHas('audit_logs', ['action' => 'user.activation_reissued', 'user_id' => $this->platform->id]);
    }

    public function test_access_rules(): void
    {
        $reset = $this->url("/{$this->enrolled->id}/reset-two-factor");

        $this->getJson($this->url())->assertStatus(401);

        foreach ([
            $this->enrolled,
            $this->staff,
            $this->makeUser(UserRole::Customer),
        ] as $denied) {
            Sanctum::actingAs($denied);
            $this->getJson($this->url())->assertStatus(403);
            $this->postJson($reset)->assertStatus(403);
        }

        Sanctum::actingAs($this->platform);

        // Personel, baska isletmenin yoneticisi ve olmayan kayit: 404.
        $this->postJson($this->url("/{$this->staff->id}/reset-two-factor"))->assertStatus(404);
        $this->postJson($this->url("/{$this->outsider->id}/reset-two-factor"))->assertStatus(404);
        $this->postJson($this->url('/999999/reset-two-factor'))->assertStatus(404);
        $this->postJson($this->url("/{$this->enrolled->id}/activation", 999999))->assertStatus(404);
        $this->getJson($this->url('', 999999))->assertStatus(404);

        // Hicbir yetkisiz istek hesabi etkilemedi.
        $this->assertTrue($this->enrolled->fresh()->hasTwoFactorEnabled());
        $this->assertTrue($this->outsider->fresh()->is_active);
    }
}
