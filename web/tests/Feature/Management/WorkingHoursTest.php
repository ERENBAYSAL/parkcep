<?php

namespace Tests\Feature\Management;

use App\Enums\UserRole;
use App\Models\Reservation;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsOperations;
use Tests\TestCase;

/**
 * Calisma saatleri. Tarihler "bir sonraki Pazartesi"ye gore hesaplanir (testin ne zaman calistigi onemsizdir):
 * offset 0 = Pazartesi, 1 = Sali, 2 = Carsamba, 5 = Cumartesi, 6 = Pazar.
 */
class WorkingHoursTest extends TestCase
{
    use BuildsOperations, RefreshDatabase;

    private CarbonImmutable $monday;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpOperationsWorld();

        $this->monday = CarbonImmutable::now('Europe/Istanbul')->next(CarbonInterface::MONDAY);
    }

    private function at(int $offset, string $time): CarbonImmutable
    {
        return $this->monday->addDays($offset)->setTimeFromTimeString($time)->setTimezone('UTC');
    }

    /** Pzt-Cum 08:00-20:00, Cmt 10:00-16:00, Pazar kapali. */
    private function days(): array
    {
        $rows = [];

        foreach ([1, 2, 3, 4, 5] as $weekday) {
            $rows[] = ['weekday' => $weekday, 'status' => 'hours', 'opens_at' => '08:00', 'closes_at' => '20:00'];
        }

        $rows[] = ['weekday' => 6, 'status' => 'hours', 'opens_at' => '10:00', 'closes_at' => '16:00'];
        $rows[] = ['weekday' => 7, 'status' => 'closed'];

        return $rows;
    }

    private function patchHours(array $payload): TestResponse
    {
        Sanctum::actingAs($this->admin);

        return $this->patchJson($this->lotUrl('working-hours'), $payload);
    }

    private function setHours(): TestResponse
    {
        return $this->patchHours(['mode' => 'custom', 'days' => $this->days()]);
    }

    private function extendUrl(Reservation $reservation): string
    {
        return "/api/v1/reservations/{$reservation->id}/extend";
    }

    public function test_admin_sets_and_reads_working_hours(): void
    {
        $this->travelTo($this->at(0, '10:00'));

        $response = $this->setHours()
            ->assertOk()
            ->assertJsonPath('data.working_hours.mode', 'custom')
            ->assertJsonPath('data.working_hours.timezone', 'Europe/Istanbul')
            ->assertJsonCount(7, 'data.working_hours.days')
            ->assertJsonPath('data.working_hours.days.0.weekday', 1)
            ->assertJsonPath('data.working_hours.days.0.opens_at', '08:00')
            ->assertJsonPath('data.working_hours.days.5.closes_at', '16:00')
            ->assertJsonPath('data.working_hours.days.6.status', 'closed')
            ->assertJsonPath('data.working_hours.days.6.opens_at', null)
            ->assertJsonPath('data.working_hours.open_now', true);

        $this->assertSame(
            $this->at(0, '20:00')->getTimestamp(),
            Carbon::parse($response->json('data.working_hours.changes_at'))->getTimestamp()
        );

        $this->assertDatabaseCount('lot_working_hours', 7);
        $this->assertSame('custom', $this->lot->fresh()->working_hours_mode);
        $this->assertDatabaseHas('audit_logs', ['action' => 'parking_lot.working_hours_updated', 'user_id' => $this->admin->id]);

        // Isletme listesi ve musteri katalogu ayni bilgiyi gosterir.
        $this->getJson('/api/v1/parking-lots')->assertOk()->assertJsonPath('data.0.working_hours.mode', 'custom');

        [$customer] = $this->customerWithVehicle();
        Sanctum::actingAs($customer);
        $this->getJson('/api/v1/lots')
            ->assertOk()
            ->assertJsonPath('data.0.working_hours.mode', 'custom')
            ->assertJsonPath('data.0.working_hours.open_now', true);

        // 7/24'e donus: saat kayitlari silinir.
        $this->patchHours(['mode' => 'always'])
            ->assertOk()
            ->assertJsonPath('data.working_hours.mode', 'always')
            ->assertJsonPath('data.working_hours.days', [])
            ->assertJsonPath('data.working_hours.open_now', true);

        $this->assertDatabaseCount('lot_working_hours', 0);
        $this->assertSame('always', $this->lot->fresh()->working_hours_mode);
    }

    public function test_validation_rules(): void
    {
        $days = $this->days();

        $this->patchHours([])->assertStatus(422)->assertJsonValidationErrors('mode');
        $this->patchHours(['mode' => 'x'])->assertStatus(422)->assertJsonValidationErrors('mode');
        $this->patchHours(['mode' => 'custom'])->assertStatus(422)->assertJsonValidationErrors('days');

        // Yedi gun de tanimlanmali.
        $this->patchHours(['mode' => 'custom', 'days' => array_slice($days, 0, 6)])
            ->assertStatus(422)->assertJsonValidationErrors('days');

        // Ayni gun iki kez.
        $duplicate = $days;
        $duplicate[6]['weekday'] = 1;
        $this->patchHours(['mode' => 'custom', 'days' => $duplicate])
            ->assertStatus(422)->assertJsonValidationErrors('days.6.weekday');

        // Gecersiz durum ve saat bicimi.
        $badStatus = $days;
        $badStatus[0]['status'] = 'yarim';
        $this->patchHours(['mode' => 'custom', 'days' => $badStatus])
            ->assertStatus(422)->assertJsonValidationErrors('days.0.status');

        $badTime = $days;
        $badTime[0]['opens_at'] = 'abc';
        $this->patchHours(['mode' => 'custom', 'days' => $badTime])
            ->assertStatus(422)->assertJsonValidationErrors('days.0.opens_at');

        // Saat araligi: acilis zorunlu, kapanis acilistan sonra olmali, 00:00-00:00 anlamsiz.
        $missing = $days;
        unset($missing[0]['opens_at']);
        $this->patchHours(['mode' => 'custom', 'days' => $missing])
            ->assertStatus(422)->assertJsonValidationErrors('days.0.opens_at');

        $reversed = $days;
        $reversed[0]['opens_at'] = '20:00';
        $reversed[0]['closes_at'] = '08:00';
        $this->patchHours(['mode' => 'custom', 'days' => $reversed])
            ->assertStatus(422)->assertJsonValidationErrors('days.0.closes_at');

        $fullDay = $days;
        $fullDay[0]['opens_at'] = '00:00';
        $fullDay[0]['closes_at'] = '00:00';
        $this->patchHours(['mode' => 'custom', 'days' => $fullDay])
            ->assertStatus(422)->assertJsonValidationErrors('days.0.closes_at');

        // Tum gunler kapali olamaz.
        $allClosed = array_map(fn (array $d) => ['weekday' => $d['weekday'], 'status' => 'closed'], $days);
        $this->patchHours(['mode' => 'custom', 'days' => $allClosed])
            ->assertStatus(422)->assertJsonValidationErrors('days');

        // Gecersiz istekler hicbir sey degistirmedi.
        $this->assertDatabaseCount('lot_working_hours', 0);
        $this->assertSame('always', $this->lot->fresh()->working_hours_mode);
    }

    public function test_midnight_closing_and_all_day_open_are_normalized(): void
    {
        $days = $this->days();
        $days[0]['opens_at'] = '18:00';
        $days[0]['closes_at'] = '00:00';

        $this->patchHours(['mode' => 'custom', 'days' => $days])
            ->assertOk()
            ->assertJsonPath('data.working_hours.days.0.opens_at', '18:00')
            ->assertJsonPath('data.working_hours.days.0.closes_at', '00:00');

        $this->assertDatabaseHas('lot_working_hours', ['weekday' => 1, 'opens_minute' => 1080, 'closes_minute' => 1440]);

        // Yedi gun de 24 saat acik, 7/24 ile ayni seydir.
        $allDay = array_map(fn (int $d) => ['weekday' => $d, 'status' => 'open_24h'], range(1, 7));

        $this->patchHours(['mode' => 'custom', 'days' => $allDay])
            ->assertOk()
            ->assertJsonPath('data.working_hours.mode', 'always');

        $this->assertDatabaseCount('lot_working_hours', 0);
    }

    public function test_only_the_business_admin_of_the_lot_can_change_hours(): void
    {
        $payload = ['mode' => 'custom', 'days' => $this->days()];
        $outsider = $this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B'));

        $this->patchJson($this->lotUrl('working-hours'), $payload)->assertStatus(401);

        foreach ([$this->gate, $this->makeUser(UserRole::Customer), $this->makeUser(UserRole::PlatformAdmin)] as $denied) {
            Sanctum::actingAs($denied);
            $this->patchJson($this->lotUrl('working-hours'), $payload)->assertStatus(403);
        }

        Sanctum::actingAs($outsider);
        $this->patchJson($this->lotUrl('working-hours'), $payload)->assertStatus(404);

        $this->assertDatabaseCount('lot_working_hours', 0);
    }

    public function test_reservations_must_fit_inside_working_hours(): void
    {
        $this->travelTo($this->at(0, '08:00'));
        $this->setHours()->assertOk();

        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');

        // Icinde ve tam sinirlarda: kabul.
        $this->holdAs($c1, $v1, $this->spotA, $this->at(1, '09:00'), $this->at(1, '11:00'))->assertCreated();
        $this->holdAs($c2, $v2, $this->spotB, $this->at(2, '08:00'), $this->at(2, '20:00'))->assertCreated();

        // Disinda: kapanisi asan, acilistan once baslayan, kapali gun, kisa gun, gunleri asan.
        $cases = [
            [$this->at(3, '19:00'), $this->at(3, '21:00')],
            [$this->at(3, '07:30'), $this->at(3, '09:00')],
            [$this->at(6, '10:00'), $this->at(6, '12:00')],
            [$this->at(5, '15:00'), $this->at(5, '17:00')],
            [$this->at(3, '19:00'), $this->at(4, '09:00')],
        ];

        foreach ($cases as [$start, $end]) {
            $this->holdAs($c1, $v1, $this->spotA, $start, $end)
                ->assertStatus(409)
                ->assertJsonPath('code', 'outside_hours');
        }

        $this->assertSame(2, Reservation::withoutGlobalScopes()->count());
    }

    public function test_the_hold_is_rechecked_when_confirming(): void
    {
        $this->travelTo($this->at(0, '08:00'));
        $this->setHours()->assertOk();

        [$customer, $vehicle] = $this->customerWithVehicle();
        $id = $this->holdAs($customer, $vehicle, $this->spotA, $this->at(1, '18:00'), $this->at(1, '20:00'))
            ->assertCreated()
            ->json('data.id');

        // Yonetici Sali kapanisini 19:00'a ceker: canli kilit etkilenir ve onay ister.
        $tighter = $this->days();
        $tighter[1]['closes_at'] = '19:00';

        $this->patchHours(['mode' => 'custom', 'days' => $tighter])
            ->assertStatus(409)
            ->assertJsonPath('code', 'hours_conflicts')
            ->assertJsonPath('affected_count', 1);

        $this->patchHours(['mode' => 'custom', 'days' => $tighter, 'acknowledge_conflicts' => true])->assertOk();

        // Kilit sessizce silinmez; ancak artik onaylanamaz.
        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/reservations/{$id}/confirm")
            ->assertStatus(409)
            ->assertJsonPath('code', 'outside_hours');

        $this->assertSame('held', Reservation::withoutGlobalScopes()->find($id)->status->value);
    }

    public function test_availability_reports_outside_hours(): void
    {
        $this->travelTo($this->at(0, '08:00'));
        $this->setHours()->assertOk();

        [$customer] = $this->customerWithVehicle();
        Sanctum::actingAs($customer);

        $url = fn (CarbonInterface $start, CarbonInterface $end) => '/api/v1/lots/'.$this->lot->id.'/availability?'.http_build_query([
            'starts_at' => $this->iso($start),
            'ends_at' => $this->iso($end),
        ]);

        $this->getJson($url($this->at(1, '10:00'), $this->at(1, '12:00')))
            ->assertOk()
            ->assertJsonPath('outside_hours', false)
            ->assertJsonPath('lot_closed', false)
            ->assertJsonPath('available_spots', 2);

        $outside = $this->getJson($url($this->at(1, '19:00'), $this->at(1, '21:00')))
            ->assertOk()
            ->assertJsonPath('outside_hours', true)
            ->assertJsonPath('lot_closed', false)
            ->assertJsonPath('available_spots', 0);

        foreach ($outside->json('spots') as $spot) {
            $this->assertFalse($spot['available']);
        }
    }

    public function test_vehicle_entry_is_blocked_outside_hours(): void
    {
        $this->travelTo($this->at(0, '08:00'));
        $this->setHours()->assertOk();

        // Pazartesi 21:00: mesai bitti.
        $this->travelTo($this->at(0, '21:00'));

        $this->enterWalkIn('34ABC123', $this->spotA)
            ->assertStatus(409)
            ->assertJsonPath('code', 'outside_hours');

        [$customer, $vehicle] = $this->customerWithVehicle('06AB1234');
        $start = now()->copy()->addMinutes(5);
        $reservation = $this->reservation($this->lot, $this->spotB, $customer, $vehicle, $start, $start->copy()->addHours(2));
        $code = $this->qrFor($reservation);

        Sanctum::actingAs($this->gate);
        $this->postJson($this->lotUrl('entries'), ['code' => $code, 'plate' => '06AB1234'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'outside_hours');

        $this->assertSame('confirmed', $reservation->fresh()->status->value);

        // Salı 10:00: acik, giris yapilir.
        $this->travelTo($this->at(1, '10:00'));
        $this->enterWalkIn('34ABC123', $this->spotA)->assertCreated();
    }

    public function test_exits_are_never_blocked_by_working_hours(): void
    {
        $this->travelTo($this->at(0, '08:00'));
        $this->setHours()->assertOk();

        $this->travelTo($this->at(0, '19:00'));
        $id = $this->enterWalkIn('34ABC123')->assertCreated()->json('data.id');

        // 21:00: mesai bitti, arac icerde. Cikis serbest.
        $this->travelTo($this->at(0, '21:00'));

        Sanctum::actingAs($this->gate);
        $this->checkoutSession($id)->assertOk()->assertJsonPath('data.checkout.fee_kurus', 12000);
        $this->payFor($id)->assertCreated();
        $this->exitSession($id)->assertOk()->assertJsonPath('data.status', 'completed');
    }

    public function test_extensions_cannot_run_past_closing_time(): void
    {
        $this->travelTo($this->at(0, '08:00'));
        $this->setHours()->assertOk();

        [$c1, $v1] = $this->customerWithVehicle('34ABC123');
        [$c2, $v2] = $this->customerWithVehicle('06AB1234');

        $r1 = $this->reservation($this->lot, $this->spotA, $c1, $v1, $this->at(1, '17:00'), $this->at(1, '19:00'));
        $r2 = $this->reservation($this->lot, $this->spotB, $c2, $v2, $this->at(2, '17:00'), $this->at(2, '19:00'));

        // 120 dk kapanisi (20:00) asar: en fazla 60 dk uzatilabilir.
        Sanctum::actingAs($c2);
        $this->postJson($this->extendUrl($r2), ['extra_minutes' => 120])
            ->assertStatus(409)
            ->assertJsonPath('code', 'extension_conflict')
            ->assertJsonPath('reason', 'outside_hours')
            ->assertJsonPath('max_extra_minutes', 60);

        // 60 dk tam kapanista biter: serbest.
        Sanctum::actingAs($c1);
        $this->postJson($this->extendUrl($r1), ['extra_minutes' => 60])
            ->assertOk()
            ->assertJsonPath('extension.extra_minutes', 60);

        // Kapanista bitmis rezervasyon bir dakika bile uzatilamaz.
        $this->postJson($this->extendUrl($r1), ['extra_minutes' => 15])
            ->assertStatus(409)
            ->assertJsonPath('reason', 'outside_hours')
            ->assertJsonPath('max_extra_minutes', 0);
    }

    public function test_changing_hours_asks_for_confirmation_and_never_cancels_reservations(): void
    {
        $this->travelTo($this->at(0, '08:00'));

        [$customer, $vehicle] = $this->customerWithVehicle();

        $outsideTuesday = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $this->at(1, '19:00'), $this->at(1, '21:00'));
        $onSunday = $this->reservation($this->lot, $this->spotB, $customer, $vehicle, $this->at(6, '10:00'), $this->at(6, '12:00'));
        $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $this->at(1, '10:00'), $this->at(1, '12:00'));
        $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $this->at(2, '19:00'), $this->at(2, '21:00'), 'cancelled');
        $this->reservation($this->lot, $this->spotB, $customer, $vehicle, $this->at(0, '07:00'), $this->at(0, '09:00'), 'in_progress');

        $response = $this->patchHours(['mode' => 'custom', 'days' => $this->days()])
            ->assertStatus(409)
            ->assertJsonPath('code', 'hours_conflicts')
            ->assertJsonPath('affected_count', 2);

        // Yalnizca sigmayan, baslamamis, onayli rezervasyonlar listelenir.
        $this->assertEqualsCanonicalizing(
            [$outsideTuesday->id, $onSunday->id],
            array_column($response->json('affected_reservations'), 'id')
        );

        // Onaysiz hicbir sey kaydedilmedi.
        $this->assertDatabaseCount('lot_working_hours', 0);
        $this->assertSame('always', $this->lot->fresh()->working_hours_mode);

        // Onayla: kaydedilir, rezervasyonlar iptal edilmez.
        $this->patchHours(['mode' => 'custom', 'days' => $this->days(), 'acknowledge_conflicts' => true])
            ->assertOk()
            ->assertJsonPath('affected_count', 2);

        $this->assertDatabaseCount('lot_working_hours', 7);
        $this->assertSame(3, Reservation::withoutGlobalScopes()->where('status', 'confirmed')->count());
        $this->assertSame('confirmed', $outsideTuesday->fresh()->status->value);
    }
}
