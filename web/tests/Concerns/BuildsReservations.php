<?php

namespace Tests\Concerns;

use App\Enums\UserRole;
use App\Models\Business;
use App\Models\ParkingLot;
use App\Models\ParkingSpot;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\QrCodeService;
use Carbon\CarbonInterface;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

/** Rezervasyon testleri icin ortak dunya: bir isletme, bir otopark, iki park yeri. */
trait BuildsReservations
{
    use BuildsTenants;

    protected Business $business;

    protected ParkingLot $lot;

    protected ParkingSpot $spotA;

    protected ParkingSpot $spotB;

    protected function setUpReservationWorld(): void
    {
        $this->business = $this->makeBusiness('A');
        $this->lot = $this->business->parkingLots()->create(['name' => 'Merkez']);
        $this->spotA = $this->makeSpot($this->lot, 'A01');
        $this->spotB = $this->makeSpot($this->lot, 'A02');
    }

    protected function makeSpot(ParkingLot $lot, string $code, string $status = 'available'): ParkingSpot
    {
        return ParkingSpot::forceCreate([
            'business_id' => $lot->business_id,
            'parking_lot_id' => $lot->id,
            'code' => $code,
            'status' => $status,
        ]);
    }

    /** @return array{0: User, 1: Vehicle} */
    protected function customerWithVehicle(string $plate = '34ABC123', array $state = []): array
    {
        $user = $this->makeUser(UserRole::Customer, null, $state);

        $vehicle = new Vehicle(['brand' => 'Renault', 'model' => 'Clio']);
        $vehicle->forceFill(['user_id' => $user->id, 'plate' => $plate])->save();

        return [$user, $vehicle];
    }

    protected function reservation(
        ParkingLot $lot,
        ParkingSpot $spot,
        User $customer,
        Vehicle $vehicle,
        CarbonInterface $start,
        CarbonInterface $end,
        string $status = 'confirmed',
        ?CarbonInterface $holdUntil = null,
    ): Reservation {
        $reservation = new Reservation;
        $reservation->forceFill([
            'business_id' => $lot->business_id,
            'parking_lot_id' => $lot->id,
            'parking_spot_id' => $spot->id,
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'plate' => $vehicle->plate,
            'starts_at' => $start,
            'ends_at' => $end,
            'status' => $status,
            'hold_expires_at' => $holdUntil,
        ])->save();

        return $reservation;
    }

    /** Yarin, tam saat basindan baslayan 2 saatlik pencere. */
    protected function window(int $days = 1): array
    {
        $start = now()->copy()->addDays($days)->startOfHour();

        return [$start, $start->copy()->addHours(2)];
    }

    protected function iso(CarbonInterface $time): string
    {
        return $time->copy()->setTimezone('UTC')->format('Y-m-d\TH:i:s\Z');
    }

    protected function holdPayload(
        ParkingSpot $spot,
        Vehicle $vehicle,
        CarbonInterface $start,
        CarbonInterface $end,
        ?ParkingLot $lot = null,
    ): array {
        return [
            'parking_lot_id' => ($lot ?? $this->lot)->id,
            'parking_spot_id' => $spot->id,
            'vehicle_id' => $vehicle->id,
            'starts_at' => $this->iso($start),
            'ends_at' => $this->iso($end),
        ];
    }

    protected function holdAs(User $user, Vehicle $vehicle, ParkingSpot $spot, CarbonInterface $start, CarbonInterface $end): TestResponse
    {
        Sanctum::actingAs($user);

        return $this->postJson('/api/v1/reservations/holds', $this->holdPayload($spot, $vehicle, $start, $end));
    }

    /** Verilen otoparka atanmis personel; istenen izinlerle. */
    protected function staffAt(ParkingLot $lot, array $permissions = []): User
    {
        $staff = $this->makeUser(UserRole::Staff, Business::findOrFail($lot->business_id));
        $staff->assignedParkingLots()->attach($lot->id);

        foreach ($permissions as $permission) {
            $staff->permissions()->create(['permission' => $permission]);
        }

        return $staff;
    }

    /** Rezervasyona QR atar ve musterinin gorecegi tam kodu dondurur. */
    protected function qrFor(Reservation $reservation): string
    {
        app(QrCodeService::class)->issue($reservation);

        return QrCodeService::PREFIX.$reservation->qr_token;
    }
}
