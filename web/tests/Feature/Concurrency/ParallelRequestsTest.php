<?php

namespace Tests\Feature\Concurrency;

use App\Models\ParkingSession;
use App\Models\ParkingSpot;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsOperations;
use Tests\Concerns\RunsParallelRequests;
use Tests\TestCase;

/**
 * GERCEK eszamanlilik: istekler ayri PHP surecleri olarak ayni anda gonderilir (bkz. RunsParallelRequests).
 * Her durumda tam bir basari, hic 5xx ve veritabaninda tek kayit beklenir.
 */
#[Group('concurrency')]
class ParallelRequestsTest extends TestCase
{
    use BuildsOperations, RunsParallelRequests;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareCommittedDatabase();
        $this->setUpOperationsWorld();
        $this->travelBack();
    }

    protected function tearDown(): void
    {
        $this->cleanUpCommittedDatabase();

        parent::tearDown();
    }

    /** @return list<array{user: User, vehicle: Vehicle, token: string}> */
    private function customers(int $count): array
    {
        $customers = [];

        for ($i = 0; $i < $count; $i++) {
            [$user, $vehicle] = $this->customerWithVehicle(sprintf('34ABC%03d', 101 + $i));

            $customers[] = ['user' => $user, 'vehicle' => $vehicle, 'token' => $user->createToken('race')->plainTextToken];
        }

        return $customers;
    }

    /** @return list<ParkingSpot> */
    private function spots(int $total): array
    {
        $spots = [$this->spotA, $this->spotB];

        Sanctum::actingAs($this->admin);

        for ($i = 3; $i <= $total; $i++) {
            $id = $this->postJson($this->lotUrl('spots'), ['code' => sprintf('C%02d', $i)])->assertCreated()->json('data.id');
            $spots[] = ParkingSpot::withoutGlobalScopes()->findOrFail($id);
        }

        return array_slice($spots, 0, $total);
    }

    private function gateToken(): string
    {
        return $this->gate->createToken('race')->plainTextToken;
    }

    // ------------------------------------------------------------------------------------------------

    public function test_many_customers_racing_for_one_spot_get_exactly_one_reservation(): void
    {
        $start = now()->addDay()->startOfHour();
        $end = $start->copy()->addHours(2);

        $results = $this->race(array_map(
            fn (array $c) => ['POST', '/api/v1/reservations/holds', $c['token'], $this->holdPayload($this->spotA, $c['vehicle'], $start, $end)],
            $this->customers(8)
        ));

        $this->assertNoServerErrors($results);
        $this->assertSame(1, $this->countStatus($results, 201), $this->describeResults($results));
        $this->assertSame(7, $this->countStatus($results, 409), $this->describeResults($results));

        $this->assertSame(1, Reservation::withoutGlobalScopes()
            ->where('parking_spot_id', $this->spotA->id)
            ->whereIn('status', ['held', 'confirmed'])
            ->count());
    }

    public function test_overlapping_windows_never_produce_overlapping_reservations(): void
    {
        $base = now()->addDay()->startOfHour();
        $windows = [[0, 2], [1, 3], [2, 4], [0, 1], [3, 5], [1, 2]];

        $requests = [];

        foreach ($this->customers(8) as $i => $c) {
            [$from, $to] = $windows[$i % count($windows)];

            $requests[] = [
                'POST', '/api/v1/reservations/holds', $c['token'],
                $this->holdPayload($this->spotA, $c['vehicle'], $base->copy()->addHours($from), $base->copy()->addHours($to)),
            ];
        }

        $results = $this->race($requests);

        $this->assertNoServerErrors($results);
        $this->assertGreaterThanOrEqual(1, $this->countStatus($results, 201), $this->describeResults($results));

        $rows = Reservation::withoutGlobalScopes()
            ->where('parking_spot_id', $this->spotA->id)
            ->whereIn('status', ['held', 'confirmed'])
            ->orderBy('starts_at')
            ->get();

        for ($a = 0; $a < $rows->count(); $a++) {
            for ($b = $a + 1; $b < $rows->count(); $b++) {
                $this->assertTrue(
                    $rows[$a]->ends_at->lte($rows[$b]->starts_at) || $rows[$b]->ends_at->lte($rows[$a]->starts_at),
                    "Cakisan rezervasyonlar: #{$rows[$a]->id} ve #{$rows[$b]->id}"
                );
            }
        }
    }

    public function test_one_vehicle_cannot_hold_several_spots_at_the_same_time(): void
    {
        [$customer] = $this->customers(1);
        $spots = $this->spots(4);

        $start = now()->addDay()->startOfHour();
        $end = $start->copy()->addHours(2);

        $results = $this->race(array_map(
            fn (ParkingSpot $spot) => ['POST', '/api/v1/reservations/holds', $customer['token'], $this->holdPayload($spot, $customer['vehicle'], $start, $end)],
            $spots
        ));

        $this->assertNoServerErrors($results);
        $this->assertSame(1, $this->countStatus($results, 201), $this->describeResults($results));

        $this->assertSame(1, Reservation::withoutGlobalScopes()
            ->where('vehicle_id', $customer['vehicle']->id)
            ->whereIn('status', ['held', 'confirmed'])
            ->count());
    }

    public function test_two_plates_cannot_enter_the_same_spot_at_the_same_time(): void
    {
        $token = $this->gateToken();

        $results = $this->race(array_map(
            fn (int $i) => ['POST', $this->lotUrl('entries'), $token, ['plate' => sprintf('34KLM%03d', 201 + $i), 'spot_id' => $this->spotA->id] + self::ENTRY_DETAILS],
            range(0, 5)
        ));

        $this->assertNoServerErrors($results);
        $this->assertSame(1, $this->countStatus($results, 201), $this->describeResults($results));

        $this->assertSame(1, ParkingSession::withoutGlobalScopes()
            ->where('parking_spot_id', $this->spotA->id)
            ->where('status', 'active')
            ->count());
    }

    public function test_one_plate_cannot_enter_two_spots_at_the_same_time(): void
    {
        $token = $this->gateToken();

        $results = $this->race(array_map(
            fn (ParkingSpot $spot) => ['POST', $this->lotUrl('entries'), $token, ['plate' => '34KLM301', 'spot_id' => $spot->id] + self::ENTRY_DETAILS],
            $this->spots(4)
        ));

        $this->assertNoServerErrors($results);
        $this->assertSame(1, $this->countStatus($results, 201), $this->describeResults($results));

        $this->assertSame(1, ParkingSession::withoutGlobalScopes()
            ->where('plate', '34KLM301')
            ->where('status', 'active')
            ->count());
    }

    /** Arac iki saat once girmis, ucreti hesaplanmis (120 TL) bir islem; ucret/odeme/cikis yarislari icin. */
    private function sessionReadyForPayment(): int
    {
        $id = $this->enterWalkIn('34ABC123')->assertCreated()->json('data.id');

        ParkingSession::withoutGlobalScopes()->whereKey($id)->update(['entry_at' => now()->subHours(2)]);

        Sanctum::actingAs($this->gate);
        $this->checkoutSession($id)->assertOk();

        return $id;
    }

    public function test_parallel_payments_for_one_session_create_a_single_payment(): void
    {
        $id = $this->sessionReadyForPayment();
        $token = $this->gateToken();

        $results = $this->race(array_map(
            fn () => ['POST', $this->lotUrl("sessions/{$id}/payments"), $token, ['method' => 'cash']],
            range(1, 6)
        ));

        $this->assertNoServerErrors($results);
        $this->assertSame(1, $this->countStatus($results, 201), $this->describeResults($results));

        $this->assertSame(1, Payment::withoutGlobalScopes()->where('parking_session_id', $id)->count());
        $this->assertSame(1, Payment::withoutGlobalScopes()->where('parking_session_id', $id)->where('status', 'paid')->count());
    }

    public function test_parallel_exits_complete_the_session_exactly_once(): void
    {
        $id = $this->sessionReadyForPayment();

        Sanctum::actingAs($this->gate);
        $this->payFor($id)->assertCreated();

        $token = $this->gateToken();

        $results = $this->race(array_map(
            fn () => ['POST', $this->lotUrl("sessions/{$id}/exit"), $token, []],
            range(1, 6)
        ));

        $this->assertNoServerErrors($results);
        $this->assertSame(1, $this->countStatus($results, 200), $this->describeResults($results));

        $session = ParkingSession::withoutGlobalScopes()->findOrFail($id);

        $this->assertSame('completed', $session->status->value);
        $this->assertNotNull($session->exit_at);
        $this->assertSame(0, ParkingSession::withoutGlobalScopes()->where('parking_spot_id', $this->spotA->id)->where('status', 'active')->count());
    }

    public function test_parallel_confirmations_of_one_hold_confirm_it_once(): void
    {
        [$customer] = $this->customers(1);

        $start = now()->addDay()->startOfHour();
        $id = $this->holdAs($customer['user'], $customer['vehicle'], $this->spotA, $start, $start->copy()->addHours(2))
            ->assertCreated()
            ->json('data.id');

        $results = $this->race(array_map(
            fn () => ['POST', "/api/v1/reservations/{$id}/confirm", $customer['token'], []],
            range(1, 4)
        ));

        $this->assertNoServerErrors($results);
        $this->assertGreaterThanOrEqual(1, $this->countStatus($results, 200), $this->describeResults($results));

        $this->assertSame('confirmed', Reservation::withoutGlobalScopes()->findOrFail($id)->status->value);
        $this->assertSame(1, Reservation::withoutGlobalScopes()->where('parking_spot_id', $this->spotA->id)->count());
    }
}
