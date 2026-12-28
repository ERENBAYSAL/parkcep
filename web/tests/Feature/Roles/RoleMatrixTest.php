<?php

namespace Tests\Feature\Roles;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\SubscriptionRefund;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsReports;
use Tests\TestCase;

/**
 * ROL x UC NOKTA MATRISI.
 *
 * Gercek rota listesindeki her uc nokta icin 13 rolle istek atilir ve sonuc beklentiyle karsilastirilir:
 *   - misafir: 401
 *   - yetkisiz rol / yetkisiz personel: 403
 *   - baska isletmenin yoneticisi, isletmeye bagli kayitta: 404 (varlik sizmaz)
 *   - baska musterinin kaydi: 404
 *   - yetkili rol: 401/403 disinda herhangi bir sonuc (dogrulama hatasi, cakisma vb. olabilir), asla 5xx
 * Matriste olmayan veya artik var olmayan rota testi dusurur: her yeni uc nokta bilincli bir yetki karari gerektirir.
 *
 * Her rota, geri alinan bir islem (kayit noktasi) icinde denenir; yetkili rollerin yaptigi degisiklikler sonraki
 * rotalari etkilemez. Govdeler bos gonderilir; yetkili rol dogrulama hatasina (422) kadar gelir.
 */
class RoleMatrixTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSubscriptionWorld('general');
    }

    private const PERMS = [
        'entry' => 'vehicle_entry_exit',
        'qr' => 'qr_verify',
        'pay' => 'record_payment',
        'edit' => 'edit_spots',
        'revenue' => 'view_revenue_reports',
    ];

    /** Kimlik dogrulamasiz acik uclar: matris disinda. */
    private const PUBLIC_ROUTES = [
        'POST auth/register',
        'POST auth/register-business',
        'POST auth/login',
        'POST auth/activate',
        'POST auth/email/verify',
        'POST auth/password/forgot',
        'POST auth/password/reset',
        'POST auth/mfa/setup',
        'POST auth/mfa/confirm',
        'POST auth/mfa/verify',
    ];

    /**
     * 'METODU yol' => [erisim, [izinlerden biri yeterli]]
     * erisim: any (her giris yapmis kullanici) | platform | customer | business (yonetici + personel) | admin (yalniz yonetici)
     */
    private static function rules(): array
    {
        return [
            // Her giris yapmis kullanici
            'GET auth/me' => ['any'],
            'POST auth/logout' => ['any'],
            'POST auth/email/resend' => ['any'],
            'POST auth/password/change' => ['any'],
            'POST auth/two-factor/recovery-codes' => ['any'],
            'GET notifications' => ['any'],
            'GET notifications/unread-count' => ['any'],
            'POST notifications/read-all' => ['any'],
            'POST notifications/{}/read' => ['any'],

            // Platform yoneticisi
            'GET platform/overview' => ['platform'],
            'GET platform/businesses/{}/summary' => ['platform'],
            'GET platform/applications' => ['platform'],
            'PATCH platform/businesses/{}/phone-verification' => ['platform'],
            'GET platform/activity' => ['platform'],
            'GET platform/system-log' => ['platform'],
            'GET platform/feedback/summary' => ['platform'],
            'GET platform/feedback' => ['platform'],
            'GET platform/feedback/{}' => ['platform'],
            'PATCH platform/feedback/{}' => ['platform'],
            'POST platform/feedback/{}/messages' => ['platform'],
            'GET platform/businesses' => ['platform'],
            'POST platform/businesses' => ['platform'],
            'PATCH platform/businesses/{}/status' => ['platform'],
            'GET platform/businesses/{}/admins' => ['platform'],
            'POST platform/businesses/{}/admins/{}/reset-two-factor' => ['platform'],
            'POST platform/businesses/{}/admins/{}/activation' => ['platform'],

            // Musteri
            'GET feedback' => ['nonplatform'],
            'POST feedback' => ['nonplatform'],
            'GET feedback/{}' => ['nonplatform'],
            'POST feedback/{}/messages' => ['nonplatform'],
            'GET dashboard' => ['business', []],
            'GET notification-preferences' => ['any'],
            'PUT notification-preferences' => ['any'],
            'PATCH account/profile' => ['any'],
            'GET account/sessions' => ['any'],
            'DELETE account/sessions/{}' => ['any'],
            'POST account/sessions/revoke-others' => ['any'],
            'POST account/delete' => ['customer'],
            'GET vehicles' => ['customer'],
            'POST vehicles' => ['customer'],
            'PATCH vehicles/{}' => ['customer'],
            'DELETE vehicles/{}' => ['customer'],
            'GET lots' => ['customer'],
            'GET lots/{}/availability' => ['customer'],
            'GET subscriptions' => ['customer'],
            'GET subscriptions/{}' => ['customer'],
            'GET authorized-pickups' => ['customer'],
            'POST authorized-pickups' => ['customer'],
            'DELETE authorized-pickups/{}' => ['customer'],
            'GET reservations' => ['customer'],
            'POST reservations/holds' => ['customer'],
            'GET reservations/{}' => ['customer'],
            'POST reservations/{}/confirm' => ['customer'],
            'POST reservations/{}/extend' => ['customer'],
            'POST reservations/{}/cancel' => ['customer'],

            // Yonetici + personel (izne gore)
            'GET reports' => ['business', []],
            'GET reports/{}' => ['business', ['entry']],
            'GET reports/{}/export' => ['business', ['entry']],
            'GET parking-lots' => ['business', []],
            'GET parking-lots/{}' => ['business', []],
            'GET parking-lots/{}/reservations' => ['business', []],
            'POST parking-lots/{}/reservations/{}/extend' => ['business', ['entry']],
            'GET parking-lots/{}/tariffs' => ['business', []],
            'GET parking-lots/{}/tariffs/current' => ['business', []],
            'GET parking-lots/{}/fee-preview' => ['business', []],
            'POST parking-lots/{}/qr/verify' => ['business', ['qr', 'entry']],
            'GET parking-lots/{}/reservations/lookup' => ['business', ['qr', 'entry']],
            'GET parking-lots/{}/subscriptions/lookup' => ['business', ['entry']],
            'GET parking-lots/{}/walk-in/spots' => ['business', ['entry']],
            'POST parking-lots/{}/entries' => ['business', ['entry']],
            'GET parking-lots/{}/sessions' => ['business', ['entry', 'pay']],
            'GET parking-lots/{}/sessions/{}' => ['business', ['entry', 'pay']],
            'POST parking-lots/{}/sessions/{}/checkout' => ['business', ['entry']],
            'POST parking-lots/{}/sessions/{}/exit' => ['business', ['entry']],
            'GET parking-lots/{}/sessions/{}/payments' => ['business', ['pay', 'entry']],
            'POST parking-lots/{}/sessions/{}/payments' => ['business', ['pay']],
            'PATCH parking-lots/{}/payments/{}' => ['business', ['pay']],
            'POST parking-lots/{}/payments/{}/mark-paid' => ['business', ['pay']],
            'POST parking-lots/{}/payments/{}/cancel' => ['business', ['pay']],
            'GET parking-lots/{}/spots' => ['business', []],
            'GET parking-lots/{}/capacity' => ['business', []],
            'GET parking-lots/{}/plan' => ['business', []],
            'POST parking-lots/{}/spots' => ['business', ['edit']],
            'POST parking-lots/{}/spots/bulk' => ['business', ['edit']],
            'POST parking-lots/{}/spots/import' => ['business', ['edit']],
            'PATCH parking-lots/{}/spots/{}' => ['business', ['edit']],
            'DELETE parking-lots/{}/spots/{}' => ['business', ['edit']],
            'GET parking-lots/{}/sessions/{}/corrections' => ['business', ['entry', 'pay']],
            'GET parking-lots/{}/corrections/summary' => ['business', ['entry', 'pay']],

            // Yalnizca isletme yoneticisi
            'POST parking-lots' => ['admin'],
            'PATCH parking-lots/{}' => ['admin'],
            'PATCH parking-lots/{}/reservation-settings' => ['admin'],
            'PATCH parking-lots/{}/walk-in-settings' => ['admin'],
            'PATCH parking-lots/{}/subscription-settings' => ['admin'],
            'PATCH parking-lots/{}/working-hours' => ['admin'],
            'PATCH parking-lots/{}/refund-settings' => ['admin'],
            'POST parking-lots/{}/reservations/{}/cancel' => ['admin'],
            'POST parking-lots/{}/tariffs' => ['admin'],
            'GET parking-lots/{}/subscriptions' => ['admin'],
            'POST parking-lots/{}/subscriptions' => ['admin'],
            'POST parking-lots/{}/subscriptions/{}/cancel' => ['admin'],
            'GET parking-lots/{}/subscriptions/{}/refund-preview' => ['admin'],
            'GET parking-lots/{}/refunds' => ['admin'],
            'POST parking-lots/{}/refunds/{}/complete' => ['admin'],
            'GET parking-lots/{}/closures' => ['admin'],
            'POST parking-lots/{}/closures' => ['admin'],
            'DELETE parking-lots/{}/closures/{}' => ['admin'],
            'POST parking-lots/{}/sessions/{}/corrections' => ['admin'],
            'GET audit-logs' => ['admin'],
            'GET audit-logs/filters' => ['admin'],
            'GET parking-lots/{}/sessions/{}/receipt' => ['business', ['entry', 'pay']],
            'GET parking-lots/{}/sessions/{}/authorized-pickups' => ['business', ['entry']],
            'PATCH parking-lots/{}/handover-settings' => ['admin'],
            'GET campaigns' => ['admin'],
            'POST campaigns' => ['admin'],
            'PUT campaigns/{}' => ['admin'],
            'PATCH campaigns/{}/status' => ['admin'],
            'DELETE campaigns/{}' => ['admin'],
            'GET parking-lots/{}/blocked-plates/lookup' => ['business', ['entry']],
            'GET blocked-plates' => ['admin'],
            'POST blocked-plates' => ['admin'],
            'DELETE blocked-plates/{}' => ['admin'],
            'GET staff' => ['admin'],
            'POST staff' => ['admin'],
            'PATCH staff/{}' => ['admin'],
            'POST staff/{}/activation' => ['admin'],
        ];
    }

    private static function permsOf(string $role): array
    {
        return match ($role) {
            'staffEntry' => ['entry'],
            'staffQr' => ['qr'],
            'staffPay' => ['pay'],
            'staffEdit' => ['edit'],
            'staffRevenue' => ['revenue'],
            'staffOut' => ['entry', 'qr', 'pay', 'edit', 'revenue'],
            default => [],
        };
    }

    // ---------------------------------------------------------------------------------------------

    /** @return array<string, array{method: string, uri: string}> */
    private function actualRoutes(): array
    {
        $routes = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }

            $uri = substr($route->uri(), strlen('api/v1/'));

            foreach ($route->methods() as $method) {
                if ($method === 'HEAD') {
                    continue;
                }

                $key = $method.' '.preg_replace('/\{[^}]+\}/', '{}', $uri);

                if (in_array($key, self::PUBLIC_ROUTES, true)) {
                    continue;
                }

                $routes[$key] = ['method' => $method, 'uri' => $uri];
            }
        }

        ksort($routes);

        return $routes;
    }

    private function staffUser(array $permissionKeys, bool $assigned = true): User
    {
        $staff = $this->makeUser(UserRole::Staff, $this->business);

        if ($assigned) {
            $staff->assignedParkingLots()->attach($this->lot->id);
        }

        foreach ($permissionKeys as $key) {
            $staff->permissions()->create(['permission' => StaffPermission::from(self::PERMS[$key])]);
        }

        return $staff;
    }

    /** @return array{roles: array<string, User>, ids: array<string, int|string>} */
    private function buildWorld(): array
    {
        [$owner, $vehicle] = $this->customerWithVehicle('34ABC123');

        $start = now()->addDay()->startOfHour();
        $reservation = $this->reservation($this->lot, $this->spotA, $owner, $vehicle, $start, $start->copy()->addHours(2));

        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/vehicles', ['plate' => '35DE4567'])->assertCreated();
        $this->postJson('/api/v1/vehicles', ['plate' => '07AB1234'])->assertCreated();
        $pickup = $this->postJson('/api/v1/authorized-pickups', ['name' => 'Matris Yetkili'])->assertCreated()->json('data.id');
        $ticket = $this->postJson('/api/v1/feedback', [
            'type' => 'problem',
            'subject' => 'Matris deneme kaydi',
            'body' => 'Matris testi icin olusturulan geri bildirim.',
        ])->assertCreated()->json('data.id');

        $subscription = $this->createSubscription($owner, '35DE4567', 'week')->assertCreated()->json('data.id');
        $cancelled = $this->createSubscription($owner, '07AB1234', 'week')->assertCreated()->json('data.id');

        Sanctum::actingAs($this->admin);
        $this->postJson($this->lotUrl("subscriptions/{$cancelled}/cancel"), ['reason' => 'Matris testi'])->assertOk();
        $refund = SubscriptionRefund::withoutGlobalScopes()->firstOrFail()->id;

        $closure = $this->postJson($this->lotUrl('closures'), [
            'starts_at' => now()->addDays(10)->toIso8601String(),
            'ends_at' => now()->addDays(10)->addHours(2)->toIso8601String(),
        ])->assertCreated()->json('data.id');

        $campaign = $this->postJson('/api/v1/campaigns', [
            'name' => 'Matris kampanyasi', 'discount_type' => 'percent', 'discount_value' => 10, 'audience' => 'reservation',
            'starts_on' => now()->addDays(3)->toDateString(), 'ends_on' => now()->addDays(9)->toDateString(),
        ])->assertCreated()->json('data.id');

        $blockedPlate = $this->postJson('/api/v1/blocked-plates', ['plate' => '01ABC123', 'reason' => 'Matris testi'])
            ->assertCreated()->json('data.id');

        $session = $this->enterWalkIn('06AB1234', $this->spotB)->assertCreated()->json('data.id');

        // Arac iki saat iceride kalir: ucret sifirdan buyuk olur ve odeme kaydi alinabilir.
        $this->travel(2)->hours();

        Sanctum::actingAs($this->gate);
        $this->checkoutSession($session)->assertOk();
        $payment = $this->payFor($session)->assertCreated()->json('data.id');

        $staffEntry = $this->staffUser(['entry']);

        $roles = [
            'customer' => $owner,
            'customer2' => $this->makeUser(UserRole::Customer),
            'platform' => $this->makeUser(UserRole::PlatformAdmin),
            'adminA' => $this->admin,
            'adminB' => $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B')),
            'staff0' => $this->staffUser([]),
            'staffEntry' => $staffEntry,
            'staffQr' => $this->staffUser(['qr']),
            'staffPay' => $this->staffUser(['pay']),
            'staffEdit' => $this->staffUser(['edit']),
            'staffRevenue' => $this->staffUser(['revenue']),
            'staffOut' => $this->staffUser(['entry', 'qr', 'pay', 'edit', 'revenue'], false),
        ];

        $ids = [
            'parkingLot' => $this->lot->id,
            'spot' => $this->spotA->id,
            'reservation' => $reservation->id,
            'session' => $session,
            'payment' => $payment,
            'subscription' => $subscription,
            'closure' => $closure,
            'staff' => $staffEntry->id,
            'campaign' => $campaign,
            'blockedPlate' => $blockedPlate,
            'refund' => $refund,
            'vehicle' => $vehicle->id,
            'notification' => 999999,
            'pickup' => $pickup,
            'ticket' => $ticket,
            'business' => $this->business->id,
            'admin' => $this->admin->id,
            'report' => 'occupancy',
        ];

        return ['roles' => $roles, 'ids' => $ids];
    }

    private function expected(string $role, string $key, array $spec): string
    {
        if ($role === 'guest') {
            return '401';
        }

        // Musteri uc noktasi otopark kaydini isletme kapsaminda cozer: baska isletmenin yoneticisi yetki hatasindan (403)
        // once 404 gorur. Baska isletmenin kaydi hicbir durumda sizmaz.
        if ($role === 'adminB' && $key === 'GET lots/{}/availability') {
            return '404';
        }

        $access = $spec[0];
        $needs = $spec[1] ?? [];

        $isCustomer = in_array($role, ['customer', 'customer2'], true);
        $isPlatform = $role === 'platform';
        $isAdmin = in_array($role, ['adminA', 'adminB'], true);

        // Geri bildirim: gonderenler yalnizca kendi kayitlarini gorur (dunyadaki kayit 'customer' rolune aittir).
        if (str_starts_with($key, 'GET feedback/') || $key === 'POST feedback/{}/messages') {
            if ($isPlatform) {
                return '403';
            }

            return $role === 'customer' ? 'allow' : '404';
        }

        if ($access === 'nonplatform') {
            return $isPlatform ? '403' : 'allow';
        }

        if ($access === 'any') {
            return 'allow';
        }

        if ($access === 'platform') {
            return $isPlatform ? 'allow' : '403';
        }

        if ($access === 'customer') {
            if (! $isCustomer) {
                return '403';
            }

            $owned = str_contains($key, '{}') && ! str_contains($key, 'availability');

            return $role === 'customer2' && $owned ? '404' : 'allow';
        }

        // business | admin: musteri ve platform yoneticisi hicbirine giremez
        if ($isCustomer || $isPlatform) {
            return '403';
        }

        $tenantBound = str_contains($key, 'parking-lots/{}') || str_contains($key, 'staff/{}');

        if ($role === 'adminB' && $tenantBound) {
            return '404';
        }

        if ($isAdmin) {
            return 'allow';
        }

        if ($access === 'admin') {
            return '403';
        }

        if ($role === 'staffOut' && str_contains($key, 'parking-lots/{}')) {
            return '403'; // izinleri var ama bu otoparka atanmamis
        }

        if ($needs !== [] && array_intersect($needs, self::permsOf($role)) === []) {
            return '403';
        }

        return 'allow';
    }

    private function url(string $uri, array $ids): string
    {
        return '/api/v1/'.preg_replace_callback('/\{(\w+)\}/', fn (array $m) => (string) ($ids[$m[1]] ?? 0), $uri);
    }

    private function statusFor(string $role, array $roles, string $method, string $url): int
    {
        if ($role === 'guest') {
            $this->app['auth']->forgetGuards();
        } else {
            Sanctum::actingAs($roles[$role]);
        }

        return $this->json($method, $url, [])->getStatusCode();
    }

    // ---------------------------------------------------------------------------------------------

    public function test_the_matrix_covers_every_api_route(): void
    {
        $actual = array_keys($this->actualRoutes());
        $listed = array_keys(self::rules());

        $this->assertSame([], array_values(array_diff($actual, $listed)), 'Rol matrisinde olmayan rotalar var: her yeni uc nokta icin yetki karari ekleyin.');
        $this->assertSame([], array_values(array_diff($listed, $actual)), 'Rol matrisinde olup artik var olmayan rotalar var.');
    }

    public function test_every_route_enforces_the_role_matrix(): void
    {
        $world = $this->buildWorld();
        $roles = $world['roles'];
        $ids = $world['ids'];
        $routes = $this->actualRoutes();

        // Dunya gecerli mi: yonetici kendi otoparkini ve kayitlarini gorebilmeli.
        Sanctum::actingAs($this->admin);
        foreach (["/api/v1/parking-lots/{$this->lot->id}", "/api/v1/parking-lots/{$this->lot->id}/spots", "/api/v1/parking-lots/{$this->lot->id}/sessions/{$ids['session']}"] as $url) {
            $this->getJson($url)->assertOk();
        }

        $failures = [];
        $checked = 0;
        $roleNames = array_merge(['guest'], array_keys($roles));

        foreach (self::rules() as $key => $spec) {
            $route = $routes[$key];
            $url = $this->url($route['uri'], $ids);

            $expected = [];

            foreach ($roleNames as $role) {
                $expected[$role] = $this->expected($role, $key, $spec);
            }

            // Reddedilecek roller once, yetkililer sonda: yetkililerin yaptigi degisiklik reddedilenleri etkilemez.
            $order = $roleNames;
            usort($order, fn (string $a, string $b) => (int) ($expected[$a] === 'allow') <=> (int) ($expected[$b] === 'allow'));

            DB::beginTransaction();

            try {
                foreach ($order as $role) {
                    Cache::flush();

                    $status = $this->statusFor($role, $roles, $route['method'], $url);
                    $checked++;
                    $want = $expected[$role];

                    $ok = match ($want) {
                        '401' => $status === 401,
                        '403' => $status === 403,
                        '404' => $status === 404,
                        default => ! in_array($status, [401, 403], true) && $status < 500,
                    };

                    if ($ok && $want === 'allow' && $role === 'adminA' && str_contains($key, '{}') && $status === 404 && ! str_starts_with($key, 'POST notifications') && ! str_starts_with($key, 'DELETE account/sessions')) {
                        $ok = false;
                        $want = 'allow (404 olmamali: kayit bulunamadi)';
                    }

                    if (! $ok) {
                        $failures[] = sprintf('%-13s %-62s beklenen=%-10s gelen=%d', $role, $key, $want, $status);
                    }
                }
            } finally {
                DB::rollBack();
            }
        }

        $this->assertGreaterThan(1000, $checked);
        $this->assertEmpty(
            $failures,
            count($failures)." uyusmazlik:\n".implode("\n", array_slice($failures, 0, 150))
        );
    }
}
