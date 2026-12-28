<?php

namespace Tests\Concerns;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use App\Models\ParkingLot;
use App\Models\ParkingSpot;
use App\Models\Tariff;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

/**
 * Giris-cikis ve odeme testleri icin ortak dunya: reservation dunyasi + yonetici + kapi personeli + 60 TL/saat tarife.
 * Zaman donduruldugu icin (freezeTime) ucretler saniyesine kadar kesindir; ilerletmek icin travel() kullanilir.
 */
trait BuildsOperations
{
    use BuildsReservations;

    protected User $admin;

    /** Hem giris-cikis, hem odeme, hem QR izni olan personel. */
    protected User $gate;

    protected function setUpOperationsWorld(int $hourlyKurus = 6000, int $freeMinutes = 0): void
    {
        $this->freezeTime();

        $this->setUpReservationWorld();

        $this->admin = $this->makeUser(UserRole::BusinessAdmin, $this->business);
        $this->gate = $this->staffAt($this->lot, [
            StaffPermission::VehicleEntryExit,
            StaffPermission::RecordPayment,
            StaffPermission::QrVerify,
        ]);

        $this->makeTariff($hourlyKurus, $freeMinutes);
    }

    protected function makeTariff(
        int $hourlyKurus,
        int $freeMinutes = 0,
        ?int $capKurus = null,
        ?CarbonInterface $from = null,
        ?ParkingLot $lot = null,
    ): Tariff {
        $lot ??= $this->lot;

        return Tariff::forceCreate([
            'business_id' => $lot->business_id,
            'parking_lot_id' => $lot->id,
            'pricing_model' => 'hourly',
            'hourly_rate_kurus' => $hourlyKurus,
            'free_minutes' => $freeMinutes,
            'daily_cap_kurus' => $capKurus,
            'effective_from' => $from ?? now()->copy()->subDay(),
        ]);
    }

    protected function lotUrl(string $suffix, ?ParkingLot $lot = null): string
    {
        return '/api/v1/parking-lots/'.($lot ?? $this->lot)->id.'/'.$suffix;
    }

    protected function enterWalkIn(string $plate = '34ABC123', ?ParkingSpot $spot = null, ?User $by = null): TestResponse
    {
        Sanctum::actingAs($by ?? $this->gate);

        return $this->postJson($this->lotUrl('entries'), [
            'spot_id' => ($spot ?? $this->spotA)->id,
            'plate' => $plate,
        ]);
    }

    protected function checkoutSession(int $id): TestResponse
    {
        return $this->postJson($this->lotUrl("sessions/{$id}/checkout"));
    }

    protected function exitSession(int $id): TestResponse
    {
        return $this->postJson($this->lotUrl("sessions/{$id}/exit"));
    }

    protected function payFor(int $id, string $method = 'cash', ?string $status = null): TestResponse
    {
        return $this->postJson(
            $this->lotUrl("sessions/{$id}/payments"),
            array_filter(['method' => $method, 'status' => $status])
        );
    }
}
