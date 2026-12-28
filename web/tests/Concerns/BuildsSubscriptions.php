<?php

namespace Tests\Concerns;

use App\Models\ParkingLot;
use App\Models\ParkingSpot;
use App\Models\Subscription;
use App\Models\Tariff;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonInterface;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

/**
 * Abonelik testleri icin ortak dunya: operasyon dunyasi + abonelik fiyatli tarife + secilen abonelik modeli.
 * Fiyatlar: gunluk 100 TL, haftalik 500 TL, aylik 1.500 TL. Saatlik ucret 60 TL.
 */
trait BuildsSubscriptions
{
    use BuildsOperations;

    protected function setUpSubscriptionWorld(string $model = 'general'): void
    {
        $this->setUpOperationsWorld();

        Tariff::forceCreate([
            'business_id' => $this->lot->business_id,
            'parking_lot_id' => $this->lot->id,
            'pricing_model' => 'hourly',
            'hourly_rate_kurus' => 6000,
            'free_minutes' => 0,
            'subscription_daily_kurus' => 10000,
            'subscription_weekly_kurus' => 50000,
            'subscription_monthly_kurus' => 150000,
            'effective_from' => now()->copy()->subHour(),
        ]);

        $this->lot->forceFill(['subscription_model' => $model])->save();
    }

    /** Yonetici olarak API uzerinden abonelik satar. */
    protected function createSubscription(User $customer, string $plate, string $period = 'day', array $extra = []): TestResponse
    {
        Sanctum::actingAs($this->admin);

        return $this->postJson($this->lotUrl('subscriptions'), array_merge([
            'customer_email' => $customer->email,
            'plate' => $plate,
            'period' => $period,
            'payment_method' => 'cash',
        ], $extra));
    }

    /** API'yi atlayarak dogrudan abonelik kaydi olusturur (gecmis/gelecek durumlar icin). */
    protected function insertSubscription(
        ParkingLot $lot,
        User $customer,
        Vehicle $vehicle,
        CarbonInterface $start,
        CarbonInterface $end,
        ?ParkingSpot $spot = null,
        ?CarbonInterface $cancelledAt = null,
    ): Subscription {
        $tariffId = Tariff::withoutGlobalScopes()
            ->where('parking_lot_id', $lot->id)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->value('id');

        return Subscription::forceCreate([
            'business_id' => $lot->business_id,
            'parking_lot_id' => $lot->id,
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'parking_spot_id' => $spot?->id,
            'tariff_id' => $tariffId,
            'plate' => $vehicle->plate,
            'period' => 'week',
            'starts_at' => $start,
            'ends_at' => $end,
            'price_kurus' => 50000,
            'payment_method' => 'cash',
            'paid_at' => $start,
            'cancelled_at' => $cancelledAt,
        ]);
    }
}
