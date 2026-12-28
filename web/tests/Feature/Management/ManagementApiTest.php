<?php

namespace Tests\Feature\Management;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\ActivationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsTenants;
use Tests\TestCase;

class ManagementApiTest extends TestCase
{
    use BuildsTenants, RefreshDatabase;

    private const NEW_PASSWORD = 'Yeni-Parola-123';

    public function test_platform_admin_creates_business_with_admin(): void
    {
        Sanctum::actingAs($this->makeUser(UserRole::PlatformAdmin));

        $this->postJson('/api/v1/platform/businesses', [
            'name' => 'Merkez Otopark A.S.',
            'admin_name' => 'Ayse Yilmaz',
            'admin_email' => 'ayse@example.com',
        ])
            ->assertCreated()
            ->assertJsonStructure([
                'business' => ['id', 'name', 'slug', 'status'],
                'admin' => ['id', 'email'],
                'activation_code',
            ]);

        $this->assertDatabaseHas('businesses', ['name' => 'Merkez Otopark A.S.']);

        $admin = User::where('email', 'ayse@example.com')->firstOrFail();
        $this->assertSame(UserRole::BusinessAdmin, $admin->role);
        $this->assertNull($admin->activated_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'business.created']);
    }

    public function test_only_platform_admin_can_manage_businesses(): void
    {
        $payload = ['name' => 'X', 'admin_name' => 'Y', 'admin_email' => 'y@example.com'];

        $this->postJson('/api/v1/platform/businesses', $payload)->assertStatus(401);

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness()));
        $this->postJson('/api/v1/platform/businesses', $payload)->assertStatus(403);

        Sanctum::actingAs($this->makeUser(UserRole::Customer));
        $this->postJson('/api/v1/platform/businesses', $payload)->assertStatus(403);

        $this->assertDatabaseCount('businesses', 1); // yalnizca testin kurdugu isletme; yetkisiz istekler yenisini olusturmadi
    }

    public function test_activation_flow_and_single_use(): void
    {
        Sanctum::actingAs($this->makeUser(UserRole::PlatformAdmin));

        $code = $this->postJson('/api/v1/platform/businesses', [
            'name' => 'Merkez Otopark',
            'admin_name' => 'Ayse Yilmaz',
            'admin_email' => 'ayse@example.com',
        ])->assertCreated()->json('activation_code');

        // Aktivasyondan once hesap hicbir istekte kabul edilmez.
        Sanctum::actingAs(User::where('email', 'ayse@example.com')->firstOrFail());
        $this->getJson('/api/v1/auth/me')->assertStatus(403);

        $payload = [
            'email' => 'ayse@example.com',
            'token' => $code,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ];

        $this->postJson('/api/v1/auth/activate', $payload)->assertOk();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'ayse@example.com',
            'password' => self::NEW_PASSWORD,
        ])->assertOk();

        // Kod tek kullanimliktir.
        $this->postJson('/api/v1/auth/activate', $payload)->assertStatus(422);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.activated']);
    }

    public function test_activation_rejects_wrong_code_and_weak_password(): void
    {
        $user = $this->makeUser(UserRole::Staff, $this->makeBusiness(), ['activated_at' => null]);
        $code = app(ActivationService::class)->issue($user);

        $this->postJson('/api/v1/auth/activate', [
            'email' => $user->email,
            'token' => 'yanlis-kod',
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertStatus(422);

        $this->postJson('/api/v1/auth/activate', [
            'email' => $user->email,
            'token' => $code,
            'password' => 'abc',
            'password_confirmation' => 'abc',
        ])->assertStatus(422)->assertJsonValidationErrors('password');

        $this->assertNull($user->fresh()->activated_at);

        // Zayif parola kodu tuketmez, dogru parolayla hala aktive edilebilir.
        $this->postJson('/api/v1/auth/activate', [
            'email' => $user->email,
            'token' => $code,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertOk();

        $this->assertNotNull($user->fresh()->activated_at);
    }

    public function test_activation_code_expires(): void
    {
        $user = $this->makeUser(UserRole::Staff, $this->makeBusiness(), ['activated_at' => null]);
        $code = app(ActivationService::class)->issue($user);

        $this->travel(ActivationService::TTL_HOURS + 1)->hours();

        $this->postJson('/api/v1/auth/activate', [
            'email' => $user->email,
            'token' => $code,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertStatus(422);
    }

    public function test_disabling_a_business_blocks_its_users(): void
    {
        $business = $this->makeBusiness();
        $admin = $this->makeUser(UserRole::BusinessAdmin, $business);

        Sanctum::actingAs($this->makeUser(UserRole::PlatformAdmin));

        $this->patchJson("/api/v1/platform/businesses/{$business->id}/status", ['status' => 'xyz'])
            ->assertStatus(422);

        $this->patchJson("/api/v1/platform/businesses/{$business->id}/status", ['status' => 'disabled'])
            ->assertOk()
            ->assertJsonPath('data.status', 'disabled');

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/auth/me')->assertStatus(403);

        $this->assertDatabaseHas('audit_logs', ['action' => 'business.status_changed']);
    }

    public function test_business_admin_manages_own_parking_lots(): void
    {
        $a = $this->makeBusiness('A');
        $b = $this->makeBusiness('B');
        $b->parkingLots()->create(['name' => 'Merkez']);

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $a));

        // Baska isletmede ayni isim olmasi sorun degil.
        $id = $this->postJson('/api/v1/parking-lots', ['name' => 'Merkez', 'address' => 'Kadikoy'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Merkez')
            ->assertJsonPath('data.status', 'active')
            ->json('data.id');

        $this->assertDatabaseHas('parking_lots', ['id' => $id, 'business_id' => $a->id]);

        // Ayni isletmede yinelenen isim engellenir.
        $this->postJson('/api/v1/parking-lots', ['name' => 'Merkez'])->assertStatus(422);

        $this->patchJson("/api/v1/parking-lots/{$id}", ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $this->getJson('/api/v1/parking-lots')->assertOk()->assertJsonCount(1, 'data');
        $this->assertDatabaseHas('audit_logs', ['action' => 'parking_lot.updated']);
    }

    public function test_cross_tenant_parking_lot_access_returns_404(): void
    {
        $a = $this->makeBusiness('A');
        $b = $this->makeBusiness('B');
        $lotB = $b->parkingLots()->create(['name' => 'B Otopark']);

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $a));

        $this->getJson("/api/v1/parking-lots/{$lotB->id}")->assertStatus(404);
        $this->patchJson("/api/v1/parking-lots/{$lotB->id}", ['name' => 'Ele Gecirildi'])->assertStatus(404);
        $this->getJson('/api/v1/parking-lots')->assertOk()->assertJsonCount(0, 'data');

        $this->assertDatabaseHas('parking_lots', ['id' => $lotB->id, 'name' => 'B Otopark']);
    }

    public function test_staff_sees_only_assigned_lots_and_cannot_change_them(): void
    {
        $a = $this->makeBusiness('A');
        $lot1 = $a->parkingLots()->create(['name' => 'Otopark 1']);
        $lot2 = $a->parkingLots()->create(['name' => 'Otopark 2']);

        $staff = $this->makeUser(UserRole::Staff, $a);
        $staff->assignedParkingLots()->attach($lot1->id);

        Sanctum::actingAs($staff);

        $this->getJson('/api/v1/parking-lots')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $lot1->id);

        $this->getJson("/api/v1/parking-lots/{$lot1->id}")->assertOk();
        $this->getJson("/api/v1/parking-lots/{$lot2->id}")->assertStatus(403);
        $this->postJson('/api/v1/parking-lots', ['name' => 'Yeni'])->assertStatus(403);
        $this->patchJson("/api/v1/parking-lots/{$lot1->id}", ['name' => 'Degisti'])->assertStatus(403);
    }

    public function test_platform_admin_cannot_use_business_endpoints(): void
    {
        Sanctum::actingAs($this->makeUser(UserRole::PlatformAdmin));

        $this->getJson('/api/v1/parking-lots')->assertStatus(403);
        $this->getJson('/api/v1/staff')->assertStatus(403);
    }

    public function test_business_admin_creates_staff_with_permissions_and_lots(): void
    {
        $a = $this->makeBusiness('A');
        $b = $this->makeBusiness('B');
        $lotA = $a->parkingLots()->create(['name' => 'A Otopark']);
        $lotB = $b->parkingLots()->create(['name' => 'B Otopark']);

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $a));

        $payload = [
            'name' => 'Mehmet Personel',
            'email' => 'mehmet@example.com',
            'permissions' => ['vehicle_entry_exit', 'qr_verify'],
            'parking_lot_ids' => [$lotA->id],
        ];

        $this->postJson('/api/v1/staff', $payload)
            ->assertCreated()
            ->assertJsonPath('staff.activated', false)
            ->assertJsonPath('staff.parking_lot_ids.0', $lotA->id)
            ->assertJsonStructure(['activation_code']);

        $staff = User::where('email', 'mehmet@example.com')->firstOrFail();
        $this->assertSame(UserRole::Staff, $staff->role);
        $this->assertSame($a->id, $staff->business_id);
        $this->assertNull($staff->activated_at);
        $this->assertDatabaseHas('staff_permissions', ['user_id' => $staff->id, 'permission' => 'qr_verify']);
        $this->assertDatabaseHas('parking_lot_user', ['user_id' => $staff->id, 'parking_lot_id' => $lotA->id]);

        // Baska isletmenin otoparki, gecersiz izin ve yinelenen e-posta reddedilir.
        $this->postJson('/api/v1/staff', array_merge($payload, [
            'email' => 'baska@example.com',
            'parking_lot_ids' => [$lotB->id],
        ]))->assertStatus(422)->assertJsonValidationErrors('parking_lot_ids.0');

        $this->postJson('/api/v1/staff', array_merge($payload, [
            'email' => 'baska@example.com',
            'permissions' => ['god_mode'],
        ]))->assertStatus(422)->assertJsonValidationErrors('permissions.0');

        $this->postJson('/api/v1/staff', $payload)->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_cross_tenant_staff_management_returns_404(): void
    {
        $a = $this->makeBusiness('A');
        $b = $this->makeBusiness('B');
        $staffB = $this->makeUser(UserRole::Staff, $b);
        $customer = $this->makeUser(UserRole::Customer);

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $a));

        $this->patchJson("/api/v1/staff/{$staffB->id}", ['is_active' => false])->assertStatus(404);
        $this->postJson("/api/v1/staff/{$staffB->id}/activation")->assertStatus(404);
        $this->patchJson("/api/v1/staff/{$customer->id}", ['name' => 'Ele Gecirildi'])->assertStatus(404);
        $this->getJson('/api/v1/staff')->assertOk()->assertJsonCount(0, 'data');

        $this->assertTrue($staffB->fresh()->is_active);
    }

    public function test_deactivating_staff_revokes_tokens(): void
    {
        $a = $this->makeBusiness('A');
        $staff = $this->makeUser(UserRole::Staff, $a);
        $staff->createToken('telefon');
        $this->assertDatabaseCount('personal_access_tokens', 1);

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $a));

        $this->patchJson("/api/v1/staff/{$staff->id}", ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertFalse($staff->fresh()->is_active);
    }

    public function test_staff_cannot_manage_staff(): void
    {
        $a = $this->makeBusiness('A');
        $staff = $this->makeUser(UserRole::Staff, $a);

        Sanctum::actingAs($staff);

        $this->getJson('/api/v1/staff')->assertStatus(403);
        $this->postJson('/api/v1/staff', [
            'name' => 'Yetkisiz', 'email' => 'yetkisiz@example.com',
        ])->assertStatus(403);
        $this->patchJson("/api/v1/staff/{$staff->id}", ['name' => 'Kendi Adi'])->assertStatus(403);
    }

    public function test_resend_activation_only_for_unactivated_staff(): void
    {
        $a = $this->makeBusiness('A');
        $pending = $this->makeUser(UserRole::Staff, $a, ['activated_at' => null]);
        $active = $this->makeUser(UserRole::Staff, $a);

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $a));

        $this->postJson("/api/v1/staff/{$pending->id}/activation")
            ->assertOk()
            ->assertJsonStructure(['activation_code']);

        $this->postJson("/api/v1/staff/{$active->id}/activation")->assertStatus(422);
    }

    public function test_update_replaces_permissions_and_lots(): void
    {
        $a = $this->makeBusiness('A');
        $lot1 = $a->parkingLots()->create(['name' => 'Otopark 1']);
        $lot2 = $a->parkingLots()->create(['name' => 'Otopark 2']);
        $staff = $this->makeUser(UserRole::Staff, $a);
        $staff->permissions()->create(['permission' => 'qr_verify']);
        $staff->assignedParkingLots()->attach($lot1->id);

        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $a));

        $this->patchJson("/api/v1/staff/{$staff->id}", [
            'permissions' => ['record_payment'],
            'parking_lot_ids' => [$lot2->id],
        ])
            ->assertOk()
            ->assertJsonPath('data.permissions.0', 'record_payment')
            ->assertJsonCount(1, 'data.permissions')
            ->assertJsonPath('data.parking_lot_ids.0', $lot2->id);

        $this->assertDatabaseMissing('staff_permissions', ['user_id' => $staff->id, 'permission' => 'qr_verify']);
        $this->assertDatabaseMissing('parking_lot_user', ['user_id' => $staff->id, 'parking_lot_id' => $lot1->id]);
    }

    public function test_create_platform_admin_command(): void
    {
        $this->artisan('park:create-platform-admin', ['email' => 'admin@example.com'])
            ->expectsQuestion('Parola', 'Gizli-Parola-123')
            ->expectsQuestion('Parola (tekrar)', 'Gizli-Parola-123')
            ->expectsOutput('Platform yoneticisi olusturuldu: admin@example.com')
            ->assertSuccessful();

        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $this->assertSame(UserRole::PlatformAdmin, $user->role);
        $this->assertNotNull($user->activated_at);
        $this->assertNull($user->business_id);
    }
}
