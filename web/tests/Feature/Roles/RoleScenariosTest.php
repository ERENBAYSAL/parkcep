<?php

namespace Tests\Feature\Roles;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsReports;
use Tests\TestCase;

/** Gercek bir gunun akisi: roller birbirine devrederek calisir, her rol yalniz kendi isini yapabilir. */
class RoleScenariosTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSubscriptionWorld('general');
    }

    private function staffWith(array $permissions): User
    {
        $staff = $this->makeUser(UserRole::Staff, $this->business);
        $staff->assignedParkingLots()->attach($this->lot->id);

        foreach ($permissions as $permission) {
            $staff->permissions()->create(['permission' => $permission]);
        }

        return $staff;
    }

    public function test_a_reservation_travels_through_customer_gate_cashier_and_admin(): void
    {
        $gate = $this->staffWith([StaffPermission::VehicleEntryExit, StaffPermission::QrVerify]);
        $cashier = $this->staffWith([StaffPermission::RecordPayment]);
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');

        // 1) Musteri rezervasyon yapar, onaylar ve QR kodunu alir.
        $start = now()->addMinutes(10);
        $id = $this->holdAs($customer, $vehicle, $this->spotA, $start, $start->copy()->addHours(2))
            ->assertCreated()
            ->json('data.id');

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/reservations/{$id}/confirm")->assertOk()->assertJsonPath('data.status', 'confirmed');

        $code = $this->getJson("/api/v1/reservations/{$id}")->assertOk()->json('data.qr_code');
        $this->assertNotEmpty($code);

        // 2) Kapi personeli QR'i dogrular ve araci alir.
        Sanctum::actingAs($gate);
        $this->postJson($this->lotUrl('qr/verify'), ['code' => $code, 'plate' => '34ABC123'])
            ->assertOk()
            ->assertJsonPath('valid', true);

        $session = $this->postJson($this->lotUrl('entries'), ['code' => $code, 'plate' => '34ABC123'])
            ->assertCreated()
            ->json('data.id');

        // 3) Musteri iceride: rezervasyon "devam ediyor", sure uzatir.
        Sanctum::actingAs($customer);
        $this->getJson("/api/v1/reservations/{$id}")->assertJsonPath('data.status', 'in_progress');
        $this->postJson("/api/v1/reservations/{$id}/extend", ['extra_minutes' => 30])
            ->assertOk()
            ->assertJsonPath('extension.extra_minutes', 30);

        // 4) 2,5 saat sonra ucret hesaplanir (60 TL/saat).
        $this->travel(150)->minutes();

        Sanctum::actingAs($gate);
        $this->checkoutSession($session)->assertOk()->assertJsonPath('data.checkout.fee_kurus', 15000);

        // 5) Gorev ayrimi: giris personeli odeme alamaz, odemesiz cikis yapilamaz.
        $this->payFor($session)->assertStatus(403);
        $this->exitSession($session)->assertStatus(409)->assertJsonPath('code', 'payment_required');

        // 6) Kasa personeli odemeyi alir ama cikis yaptiramaz.
        Sanctum::actingAs($cashier);
        $this->payFor($session)->assertCreated();
        $this->exitSession($session)->assertStatus(403);

        // 7) Giris personeli cikisi tamamlar; rezervasyon tamamlanir.
        Sanctum::actingAs($gate);
        $this->exitSession($session)->assertOk()->assertJsonPath('data.status', 'completed');

        Sanctum::actingAs($customer);
        $this->getJson("/api/v1/reservations/{$id}")->assertJsonPath('data.status', 'completed');
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonStructure(['data', 'unread_count']);
        $this->assertGreaterThan(0, $this->getJson('/api/v1/notifications')->json('unread_count'));

        // 8) Gelir: kasa personeli goremez, yonetici gorur; duzeltmeyi yalniz yonetici yapar.
        $range = ['date_from' => $this->istanbulDate(-1), 'date_to' => $this->istanbulDate(1)];

        Sanctum::actingAs($cashier);
        $this->report('revenue', $range)->assertStatus(403);

        Sanctum::actingAs($gate);
        $this->postJson($this->lotUrl("sessions/{$session}/corrections"), [
            'type' => 'fee', 'fee_kurus' => 12000, 'reason' => 'Musteri sikayeti', 'settlement_method' => 'cash',
        ])->assertStatus(403);

        Sanctum::actingAs($this->admin);
        $this->report('revenue', $range)->assertOk()->assertJsonPath('summary.collected_kurus', 15000);
        $this->postJson($this->lotUrl("sessions/{$session}/corrections"), [
            'type' => 'fee', 'fee_kurus' => 12000, 'reason' => 'Musteri sikayeti', 'settlement_method' => 'cash',
        ])->assertCreated();
        $this->report('revenue', $range)->assertOk()->assertJsonPath('summary.collected_kurus', 12000);
    }

    public function test_a_new_staff_member_gets_only_what_the_admin_granted(): void
    {
        Sanctum::actingAs($this->admin);

        $created = $this->postJson('/api/v1/staff', [
            'name' => 'Yeni Personel',
            'email' => 'yeni.personel@example.com',
            'permissions' => ['vehicle_entry_exit', 'qr_verify'],
            'parking_lot_ids' => [$this->lot->id],
        ])->assertCreated();

        $staffId = $created->json('staff.id');
        $password = 'Yeni-Parola-123';

        // Aktive olmadan giris yapamaz.
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', ['email' => 'yeni.personel@example.com', 'password' => $password])->assertStatus(401);

        $this->postJson('/api/v1/auth/activate', [
            'email' => 'yeni.personel@example.com',
            'token' => $created->json('activation_code'),
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertOk();

        $token = $this->postJson('/api/v1/auth/login', ['email' => 'yeni.personel@example.com', 'password' => $password])
            ->assertOk()
            ->json('token');

        $this->app['auth']->forgetGuards();

        // Yalniz verilen izinler ve atanan otopark.
        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.role', 'staff')
            ->assertJsonPath('user.parking_lot_ids', [$this->lot->id]);

        $this->withToken($token)->getJson('/api/v1/parking-lots')->assertOk()->assertJsonCount(1, 'data');
        $this->withToken($token)->postJson($this->lotUrl('entries'), [])->assertStatus(422);       // izinli: dogrulamaya kadar gelir
        $this->withToken($token)->postJson($this->lotUrl('qr/verify'), [])->assertStatus(422);
        $this->withToken($token)->postJson($this->lotUrl('sessions/1/payments'), [])->assertStatus(403);
        $this->withToken($token)->postJson($this->lotUrl('spots'), ['code' => 'Z01'])->assertStatus(403);
        $this->withToken($token)->getJson('/api/v1/staff')->assertStatus(403);
        $this->withToken($token)->getJson('/api/v1/reports/revenue')->assertStatus(403);
        $this->withToken($token)->getJson('/api/v1/reports/occupancy')->assertOk();

        // Yonetici izni kaldirir: bir sonraki istekte etkili olur (token ayni kalsa da).
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/v1/staff/{$staffId}", ['permissions' => []])->assertOk();

        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson($this->lotUrl('entries'), [])->assertStatus(403);

        // Yonetici personeli devre disi birakir: token hemen gecersiz olur.
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/v1/staff/{$staffId}", ['is_active' => false])->assertOk();

        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_the_platform_admin_runs_businesses_without_ever_seeing_their_data(): void
    {
        $platform = $this->makeUser(UserRole::PlatformAdmin);
        Sanctum::actingAs($platform);

        $created = $this->postJson('/api/v1/platform/businesses', [
            'name' => 'Yeni Otopark Isletmesi',
            'admin_name' => 'Yeni Yonetici',
            'admin_email' => 'yeni.yonetici@example.com',
        ])->assertCreated();

        $businessId = $created->json('business.id');
        $password = 'Yeni-Parola-123';

        // Isletme verisi platform yoneticisine kapali.
        $this->getJson('/api/v1/parking-lots')->assertStatus(403);
        $this->getJson('/api/v1/staff')->assertStatus(403);
        $this->getJson('/api/v1/reports')->assertStatus(403);
        $this->getJson('/api/v1/reservations')->assertStatus(403);

        // Yonetici aktive olur; ilk giriste iki asamali dogrulama kurulumu zorunludur (tam token verilmez).
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/activate', [
            'email' => 'yeni.yonetici@example.com',
            'token' => $created->json('activation_code'),
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertOk();

        $this->postJson('/api/v1/auth/login', ['email' => 'yeni.yonetici@example.com', 'password' => $password])
            ->assertOk()
            ->assertJsonPath('mfa_setup_required', true)
            ->assertJsonMissingPath('token');

        // Isletme kapatilinca yonetici giris yapamaz; yeniden acilinca yapabilir.
        Sanctum::actingAs($platform);
        $this->patchJson("/api/v1/platform/businesses/{$businessId}/status", ['status' => 'disabled'])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', ['email' => 'yeni.yonetici@example.com', 'password' => $password])->assertStatus(403);

        Sanctum::actingAs($platform);
        $this->patchJson("/api/v1/platform/businesses/{$businessId}/status", ['status' => 'active'])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', ['email' => 'yeni.yonetici@example.com', 'password' => $password])
            ->assertOk()
            ->assertJsonPath('mfa_setup_required', true);
    }

    public function test_customers_only_ever_touch_their_own_records(): void
    {
        [$alice, $aliceVehicle] = $this->customerWithVehicle('34ABC123');
        [$bob, $bobVehicle] = $this->customerWithVehicle('06AB1234');

        $start = now()->addDay()->startOfHour();
        $aliceReservation = $this->holdAs($alice, $aliceVehicle, $this->spotA, $start, $start->copy()->addHours(2))
            ->assertCreated()->json('data.id');

        Sanctum::actingAs($alice);
        $this->postJson("/api/v1/reservations/{$aliceReservation}/confirm")->assertOk();

        // Bob, Alice'in kayitlarini goremez, degistiremez, iptal edemez.
        Sanctum::actingAs($bob);
        $this->getJson("/api/v1/reservations/{$aliceReservation}")->assertStatus(404);
        $this->postJson("/api/v1/reservations/{$aliceReservation}/cancel", [])->assertStatus(404);
        $this->postJson("/api/v1/reservations/{$aliceReservation}/extend", ['extra_minutes' => 30])->assertStatus(404);
        $this->patchJson("/api/v1/vehicles/{$aliceVehicle->id}", ['brand' => 'X'])->assertStatus(404);
        $this->deleteJson("/api/v1/vehicles/{$aliceVehicle->id}")->assertStatus(404);
        $this->getJson('/api/v1/reservations')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/vehicles')->assertOk()->assertJsonCount(1, 'data');

        // Musteri isletme tarafina hic giremez.
        $this->getJson('/api/v1/parking-lots')->assertStatus(403);
        $this->getJson("/api/v1/parking-lots/{$this->lot->id}/spots")->assertStatus(403);
        $this->postJson("/api/v1/parking-lots/{$this->lot->id}/entries", [])->assertStatus(403);
        $this->getJson('/api/v1/reports')->assertStatus(403);
        $this->getJson('/api/v1/platform/businesses')->assertStatus(403);

        // Bob Alice'in rezervasyonu olan yeri ayni saatte alamaz.
        $this->holdAs($bob, $bobVehicle, $this->spotA, $start, $start->copy()->addHours(2))
            ->assertStatus(409)
            ->assertJsonPath('code', 'spot_unavailable');
    }
}
