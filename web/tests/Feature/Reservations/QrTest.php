<?php

namespace Tests\Feature\Reservations;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\ParkingLot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsReservations;
use Tests\TestCase;

class QrTest extends TestCase
{
    use BuildsReservations, RefreshDatabase;

    private User $scanner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpReservationWorld();
        $this->scanner = $this->staffAt($this->lot, [StaffPermission::QrVerify]);
    }

    private function verifyUrl(?ParkingLot $lot = null): string
    {
        return '/api/v1/parking-lots/'.($lot ?? $this->lot)->id.'/qr/verify';
    }

    private function lookupUrl(string $query): string
    {
        return '/api/v1/parking-lots/'.$this->lot->id.'/reservations/lookup?'.$query;
    }

    public function test_confirmation_issues_an_opaque_qr_code(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        [$start, $end] = $this->window();

        $id = $this->holdAs($customer, $vehicle, $this->spotA, $start, $end)
            ->assertCreated()
            ->assertJsonMissingPath('data.qr_code')
            ->json('data.id');

        $code = $this->postJson("/api/v1/reservations/{$id}/confirm")
            ->assertOk()
            ->assertJsonStructure(['data' => ['qr_code', 'qr_valid_from', 'qr_valid_until']])
            ->json('data.qr_code');

        $this->assertStringStartsWith('PKY1.', $code);
        $token = substr($code, 5);
        $this->assertGreaterThanOrEqual(30, strlen($token));
        $this->assertDoesNotMatchRegularExpression('/^\d+$/', $token);

        // Kod veritabaninda sifreli saklanir; arama icin yalnizca ozeti kullanilir.
        $row = DB::table('reservations')->where('id', $id)->first();
        $this->assertNotSame($token, $row->qr_token);
        $this->assertSame(hash('sha256', $token), $row->qr_token_hash);

        // Musteri kodunu tekrar goruntuleyebilir.
        $this->getJson("/api/v1/reservations/{$id}")->assertJsonPath('data.qr_code', $code);

        // Her rezervasyonun kodu farklidir.
        $otherId = $this->holdAs($customer, $vehicle, $this->spotB, $end->copy()->addHour(), $end->copy()->addHours(3))
            ->assertCreated()
            ->json('data.id');
        $otherCode = $this->postJson("/api/v1/reservations/{$otherId}/confirm")->json('data.qr_code');

        $this->assertNotSame($code, $otherCode);
    }

    public function test_valid_qr_passes_verification(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();
        $start = now()->copy()->addMinutes(5);
        $reservation = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $start->copy()->addHours(2));
        $code = $this->qrFor($reservation);

        Sanctum::actingAs($this->scanner);

        $this->postJson($this->verifyUrl(), ['code' => $code, 'plate' => '34 abc 123'])
            ->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('reason', null)
            ->assertJsonPath('reservation.id', $reservation->id)
            ->assertJsonPath('reservation.parking_spot.code', 'A01')
            ->assertJsonPath('reservation.vehicle.plate', '34ABC123')
            ->assertJsonMissingPath('reservation.qr_code');

        // Plaka girilmeden de dogrulanir.
        $this->postJson($this->verifyUrl(), ['code' => $code])->assertOk()->assertJsonPath('valid', true);

        $this->assertDatabaseHas('audit_logs', ['action' => 'qr.verified', 'user_id' => $this->scanner->id]);

        // QR kodun kendisi hicbir yerde loglanmaz.
        $logged = DB::table('audit_logs')->pluck('metadata')->implode('');
        $this->assertStringNotContainsString(substr($code, 5), $logged);
    }

    public function test_rejections_have_clear_reasons(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle();

        $make = function (int $startOffsetMinutes, int $durationMinutes, string $status = 'confirmed') use ($customer, $vehicle) {
            $start = now()->copy()->addMinutes($startOffsetMinutes);
            $reservation = $this->reservation(
                $this->lot, $this->spotA, $customer, $vehicle, $start, $start->copy()->addMinutes($durationMinutes), $status
            );

            return $this->qrFor($reservation);
        };

        // Baska otoparka ait kod (ayni isletme).
        $lot2 = $this->business->parkingLots()->create(['name' => 'Ikinci']);
        $spot2 = $this->makeSpot($lot2, 'B01');
        $start = now()->copy()->addMinutes(5);
        $wrongLotCode = $this->qrFor(
            $this->reservation($lot2, $spot2, $customer, $vehicle, $start, $start->copy()->addHours(2))
        );

        // Baska isletmenin kodu.
        $otherBusiness = $this->makeBusiness('B');
        $otherLot = $otherBusiness->parkingLots()->create(['name' => 'B Otopark']);
        $otherSpot = $this->makeSpot($otherLot, 'X01');
        $otherCode = $this->qrFor(
            $this->reservation($otherLot, $otherSpot, $customer, $vehicle, $start, $start->copy()->addHours(2))
        );

        $cases = [
            'too_early' => $make(120, 120),
            'expired' => $make(-30, 120),
            'cancelled' => $make(0, 120, 'cancelled'),
            'used' => $make(-10, 120, 'in_progress'),
            'wrong_lot' => $wrongLotCode,
            'invalid_code' => $otherCode,
        ];

        Sanctum::actingAs($this->scanner);

        foreach ($cases as $reason => $code) {
            $this->postJson($this->verifyUrl(), ['code' => $code])
                ->assertOk()
                ->assertJsonPath('valid', false)
                ->assertJsonPath('reason', $reason);
        }

        // Erken gelene gecerlilik baslangici bildirilir.
        $this->postJson($this->verifyUrl(), ['code' => $cases['too_early']])->assertJsonStructure(['valid_from']);

        // Baska isletmenin ve baska otoparkin kaydi hakkinda ayrinti verilmez.
        $this->postJson($this->verifyUrl(), ['code' => $otherCode])->assertJsonMissingPath('reservation');
        $this->postJson($this->verifyUrl(), ['code' => $wrongLotCode])->assertJsonMissingPath('reservation');

        // Tanimsiz kodlar.
        foreach (['', 'PKY1.', 'PKY1.yok-boyle-bir-kod', 'baska-sistem-kodu', 'PKY1.'.str_repeat('a', 80)] as $garbage) {
            $response = $this->postJson($this->verifyUrl(), ['code' => $garbage]);

            if ($garbage === '') {
                $response->assertStatus(422);
            } else {
                $response->assertOk()->assertJsonPath('reason', 'invalid_code');
            }
        }

        $this->assertDatabaseHas('audit_logs', ['action' => 'qr.verify_failed']);
    }

    public function test_plate_mismatch_blocks_entry(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $start = now()->copy()->addMinutes(5);
        $code = $this->qrFor(
            $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $start, $start->copy()->addHours(2))
        );

        Sanctum::actingAs($this->scanner);

        $this->postJson($this->verifyUrl(), ['code' => $code, 'plate' => '06 AB 1234'])
            ->assertOk()
            ->assertJsonPath('valid', false)
            ->assertJsonPath('reason', 'plate_mismatch')
            ->assertJsonPath('reservation.vehicle.plate', '34ABC123');

        // Farkli yazimlar ayni plaka sayilir.
        $this->postJson($this->verifyUrl(), ['code' => $code, 'plate' => '34-abc-123'])
            ->assertOk()->assertJsonPath('valid', true);

        // Gecersiz formatli plaka dogrulama hatasidir.
        $this->postJson($this->verifyUrl(), ['code' => $code, 'plate' => 'plaka-degil'])
            ->assertStatus(422)->assertJsonValidationErrors('plate');
    }

    public function test_scan_permissions(): void
    {
        $this->postJson($this->verifyUrl(), ['code' => 'PKY1.deneme'])->assertStatus(401);

        $admin = $this->makeUser(UserRole::BusinessAdmin, $this->business);
        $noPermission = $this->staffAt($this->lot);
        $entryOnly = $this->staffAt($this->lot, [StaffPermission::VehicleEntryExit]);

        $lot2 = $this->business->parkingLots()->create(['name' => 'Ikinci']);
        $unassigned = $this->staffAt($lot2, [StaffPermission::QrVerify]);

        $payload = ['code' => 'PKY1.deneme'];

        Sanctum::actingAs($noPermission);
        $this->postJson($this->verifyUrl(), $payload)->assertStatus(403);
        $this->getJson($this->lookupUrl('plate=34ABC123'))->assertStatus(403);

        // Izinli ama bu otoparka atanmamis personel.
        Sanctum::actingAs($unassigned);
        $this->postJson($this->verifyUrl(), $payload)->assertStatus(403);

        // Giris-cikis izni de dogrulamaya yeter; yonetici zaten yetkilidir.
        foreach ([$entryOnly, $admin, $this->scanner] as $allowed) {
            Sanctum::actingAs($allowed);
            $this->postJson($this->verifyUrl(), $payload)->assertOk()->assertJsonPath('reason', 'invalid_code');
        }

        Sanctum::actingAs($this->makeUser(UserRole::Customer));
        $this->postJson($this->verifyUrl(), $payload)->assertStatus(403);

        Sanctum::actingAs($this->makeUser(UserRole::PlatformAdmin));
        $this->postJson($this->verifyUrl(), $payload)->assertStatus(403);

        // Baska isletmenin yoneticisi: otoparkin varligi bile sizmaz.
        Sanctum::actingAs($this->makeUser(UserRole::BusinessAdmin, $this->makeBusiness('B')));
        $this->postJson($this->verifyUrl(), $payload)->assertStatus(404);
    }

    public function test_lookup_by_plate(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');

        $soon = now()->copy()->addMinutes(10);
        $current = $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $soon, $soon->copy()->addHours(2));

        $past = now()->copy()->subHours(5);
        $this->reservation($this->lot, $this->spotA, $customer, $vehicle, $past, $past->copy()->addHours(2), 'completed');
        $this->reservation($this->lot, $this->spotB, $customer, $vehicle, $soon, $soon->copy()->addHours(2), 'cancelled');

        $lot2 = $this->business->parkingLots()->create(['name' => 'Ikinci']);
        $this->reservation($lot2, $this->makeSpot($lot2, 'B01'), $customer, $vehicle, $soon, $soon->copy()->addHours(2));

        $far = now()->copy()->addDays(3);
        $this->reservation($this->lot, $this->spotB, $customer, $vehicle, $far, $far->copy()->addHours(2));

        Sanctum::actingAs($this->scanner);

        $this->getJson($this->lookupUrl('plate='.urlencode('34 abc-123')))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $current->id)
            ->assertJsonPath('data.0.customer.name', $customer->name);

        $this->getJson($this->lookupUrl('plate=06AB1234'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($this->lookupUrl('plate=gecersiz'))->assertStatus(422)->assertJsonValidationErrors('plate');
        $this->getJson($this->lookupUrl(''))->assertStatus(422)->assertJsonValidationErrors('plate');
    }
}
