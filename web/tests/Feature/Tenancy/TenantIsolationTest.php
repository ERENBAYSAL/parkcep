<?php

namespace Tests\Feature\Tenancy;

use App\Enums\BusinessStatus;
use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\ParkingLot;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function makeBusiness(string $name = 'Isletme'): Business
    {
        return Business::create([
            'name' => $name,
            'slug' => 'b-'.uniqid(),
            'status' => BusinessStatus::Active->value,
        ]);
    }

    private function makeUser(UserRole $role, ?Business $business = null, array $state = []): User
    {
        return User::factory()->create(array_merge([
            'role' => $role,
            'business_id' => $business?->id,
            'activated_at' => now(),
        ], $state));
    }

    public function test_business_admin_sees_only_own_parking_lots(): void
    {
        $a = $this->makeBusiness('A');
        $b = $this->makeBusiness('B');
        $lotA = $a->parkingLots()->create(['name' => 'A Otopark']);
        $lotB = $b->parkingLots()->create(['name' => 'B Otopark']);
        $admin = $this->makeUser(UserRole::BusinessAdmin, $a);

        $this->actingAs($admin);

        $this->assertEquals([$lotA->id], ParkingLot::pluck('id')->all());
        $this->assertNull(ParkingLot::find($lotB->id));
    }

    public function test_business_admin_cannot_create_records_for_another_business(): void
    {
        $a = $this->makeBusiness('A');
        $b = $this->makeBusiness('B');
        $admin = $this->makeUser(UserRole::BusinessAdmin, $a);

        $this->actingAs($admin);
        $this->expectException(AuthorizationException::class);

        ParkingLot::forceCreate(['business_id' => $b->id, 'name' => 'Sizma Denemesi']);
    }

    public function test_business_id_is_assigned_from_the_authenticated_user(): void
    {
        $a = $this->makeBusiness('A');
        $admin = $this->makeUser(UserRole::BusinessAdmin, $a);

        $this->actingAs($admin);

        $lot = ParkingLot::create(['name' => 'Yeni Otopark']);

        $this->assertEquals($a->id, $lot->business_id);
    }

    public function test_business_scoped_user_without_business_sees_nothing(): void
    {
        $a = $this->makeBusiness('A');
        $a->parkingLots()->create(['name' => 'A Otopark']);
        $orphan = $this->makeUser(UserRole::Staff, null);

        $this->actingAs($orphan);

        $this->assertSame(0, ParkingLot::count());
    }

    public function test_parking_lot_access_rules(): void
    {
        $a = $this->makeBusiness('A');
        $b = $this->makeBusiness('B');
        $lot1 = $a->parkingLots()->create(['name' => 'Otopark 1']);
        $lot2 = $a->parkingLots()->create(['name' => 'Otopark 2']);
        $lot3 = $b->parkingLots()->create(['name' => 'Otopark 3']);

        $staff = $this->makeUser(UserRole::Staff, $a);
        $staff->assignedParkingLots()->attach($lot1->id);
        $admin = $this->makeUser(UserRole::BusinessAdmin, $a);
        $customer = $this->makeUser(UserRole::Customer);

        $this->assertTrue($staff->canAccessParkingLot($lot1));
        $this->assertFalse($staff->canAccessParkingLot($lot2));
        $this->assertFalse($staff->canAccessParkingLot($lot3));

        $this->assertTrue($admin->canAccessParkingLot($lot1));
        $this->assertTrue($admin->canAccessParkingLot($lot2));
        $this->assertFalse($admin->canAccessParkingLot($lot3));

        $this->assertFalse($customer->canAccessParkingLot($lot1));
    }

    public function test_staff_permissions(): void
    {
        $a = $this->makeBusiness('A');
        $staff = $this->makeUser(UserRole::Staff, $a);
        $admin = $this->makeUser(UserRole::BusinessAdmin, $a);
        $inactiveAdmin = $this->makeUser(UserRole::BusinessAdmin, $a, ['is_active' => false]);
        $customer = $this->makeUser(UserRole::Customer);

        $this->assertFalse($staff->hasStaffPermission(StaffPermission::RecordPayment));

        $staff->permissions()->create(['permission' => StaffPermission::RecordPayment]);

        $this->assertTrue($staff->hasStaffPermission(StaffPermission::RecordPayment));
        $this->assertFalse($staff->hasStaffPermission(StaffPermission::ViewRevenueReports));
        $this->assertTrue($admin->hasStaffPermission(StaffPermission::ViewRevenueReports));
        $this->assertFalse($inactiveAdmin->hasStaffPermission(StaffPermission::ViewRevenueReports));
        $this->assertFalse($customer->hasStaffPermission(StaffPermission::QrVerify));
    }

    public function test_role_and_business_cannot_be_mass_assigned(): void
    {
        $a = $this->makeBusiness('A');

        $user = User::create([
            'name' => 'Saldirgan',
            'email' => 'saldirgan@example.com',
            'password' => 'Gizli-Parola-123',
            'role' => 'platform_admin',
            'business_id' => $a->id,
            'is_active' => false,
        ]);

        $fresh = $user->fresh();

        $this->assertSame(UserRole::Customer, $fresh->role);
        $this->assertNull($fresh->business_id);
        $this->assertTrue($fresh->is_active);
    }

    public function test_audit_log_cannot_be_updated(): void
    {
        $log = AuditLog::record('test.action');

        $this->expectException(LogicException::class);

        $log->update(['action' => 'degistirildi']);
    }

    public function test_audit_log_cannot_be_deleted(): void
    {
        $log = AuditLog::record('test.action');

        $this->expectException(LogicException::class);

        $log->delete();
    }
}
