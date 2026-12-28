<?php

namespace Tests\Feature\Performance;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\FeedbackTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsReports;
use Tests\TestCase;

/**
 * N+1 koruması: liste satır sayısı arttıkça sorgu sayısı da artmamalı.
 * Her test önce az satırla, sonra daha fazla satırla aynı listeyi çağırır ve sorgu sayılarını karşılaştırır.
 */
class QueryCountTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSubscriptionWorld('general');
    }

    /** Isınma isteği (kimlik doğrulama önbellekleri) sonrası, tek isteğin sorgu sayısı. */
    private function queries(string $url): int
    {
        $this->getJson($url)->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->getJson($url)->assertOk();

        $count = count(DB::getQueryLog());

        DB::disableQueryLog();

        return $count;
    }

    private function assertNoGrowth(string $label, string $url, callable $addRows): void
    {
        $addRows(3);
        $before = $this->queries($url);

        $addRows(12);
        $after = $this->queries($url);

        $this->assertLessThanOrEqual(
            $before + 2,
            $after,
            "{$label}: satır sayısı 3'ten 15'e çıkınca sorgu sayısı {$before} → {$after} oldu. Muhtemel N+1."
        );
    }

    private function addReservations(int $count, ?User $customer = null, $vehicle = null): void
    {
        for ($k = 0; $k < $count; $k++) {
            $this->seq++;

            if ($customer === null) {
                [$who, $car] = $this->customerWithVehicle(sprintf('34KLM%03d', $this->seq), ['name' => "Müşteri {$this->seq}"]);
            } else {
                [$who, $car] = [$customer, $vehicle];
            }

            $start = now()->addDays($this->seq)->startOfDay()->addHours(10);

            $this->reservation($this->lot, $this->seq % 2 ? $this->spotA : $this->spotB, $who, $car, $start, $start->copy()->addHours(2));
        }
    }

    public function test_the_business_reservation_list_has_no_n_plus_one(): void
    {
        Sanctum::actingAs($this->admin);

        $this->assertNoGrowth(
            'İşletme rezervasyon listesi',
            "/api/v1/parking-lots/{$this->lot->id}/reservations",
            fn (int $n) => $this->addReservations($n)
        );
    }

    public function test_the_customer_reservation_list_has_no_n_plus_one(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        Sanctum::actingAs($customer);

        $this->assertNoGrowth(
            'Müşteri rezervasyon listesi',
            '/api/v1/reservations',
            fn (int $n) => $this->addReservations($n, $customer, $vehicle)
        );
    }

    public function test_the_reservations_report_has_no_n_plus_one(): void
    {
        Sanctum::actingAs($this->admin);

        $query = http_build_query(['date_from' => $this->istanbulDate(-1), 'date_to' => $this->istanbulDate(40)]);

        $this->assertNoGrowth(
            'Rezervasyon raporu',
            '/api/v1/reports/reservations?'.$query,
            fn (int $n) => $this->addReservations($n)
        );
    }

    public function test_the_notification_list_has_no_n_plus_one(): void
    {
        [$customer] = $this->customerWithVehicle('34ABC123');
        Sanctum::actingAs($customer);

        $this->assertNoGrowth('Bildirim listesi', '/api/v1/notifications', function (int $n) use ($customer) {
            for ($k = 0; $k < $n; $k++) {
                $this->seq++;

                DB::table('user_notifications')->insert([
                    'user_id' => $customer->id,
                    'type' => 'reservation.confirmed',
                    'title' => "Bildirim {$this->seq}",
                    'body' => 'Gövde',
                    'data' => json_encode(['reservation_id' => $this->seq]),
                    'dedupe_key' => "qc:{$customer->id}:{$this->seq}",
                    'created_at' => now(),
                ]);
            }
        });
    }

    public function test_the_audit_log_list_has_no_n_plus_one(): void
    {
        Sanctum::actingAs($this->admin);

        $this->assertNoGrowth('Denetim kayıtları', '/api/v1/audit-logs', function (int $n) {
            for ($k = 0; $k < $n; $k++) {
                $this->seq++;

                $actor = $this->makeUser(UserRole::Staff, $this->business);

                AuditLog::record("test.eylem{$this->seq}", null, ['sira' => $this->seq], $this->business->id, $actor);
            }
        });
    }

    public function test_the_platform_feedback_inbox_has_no_n_plus_one(): void
    {
        Sanctum::actingAs($this->makeUser(UserRole::PlatformAdmin));

        $this->assertNoGrowth('Geri bildirim kutusu', '/api/v1/platform/feedback', function (int $n) {
            for ($k = 0; $k < $n; $k++) {
                $this->seq++;

                $sender = $this->makeUser(UserRole::BusinessAdmin, $this->business);

                (new FeedbackTicket)->forceFill([
                    'user_id' => $sender->id,
                    'business_id' => $this->business->id,
                    'type' => 'problem',
                    'subject' => "Konu {$this->seq}",
                    'status' => 'new',
                    'priority' => 'normal',
                    'last_activity_at' => now(),
                ])->save();
            }
        });
    }

    public function test_the_staff_list_has_no_n_plus_one(): void
    {
        Sanctum::actingAs($this->admin);

        $this->assertNoGrowth('Personel listesi', '/api/v1/staff', function (int $n) {
            for ($k = 0; $k < $n; $k++) {
                $staff = $this->makeUser(UserRole::Staff, $this->business);

                $staff->assignedParkingLots()->attach($this->lot->id);
                $staff->permissions()->create(['permission' => StaffPermission::EditSpots]);
            }
        });
    }
}
