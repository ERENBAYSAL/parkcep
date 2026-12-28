<?php

namespace App\Console\Commands;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SessionStatus;
use App\Enums\StaffPermission;
use App\Enums\SubscriptionPeriod;
use App\Enums\UserRole;
use App\Models\Business;
use App\Models\ParkingLot;
use App\Models\ParkingSession;
use App\Models\ParkingSpot;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Subscription;
use App\Models\Tariff;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\PlateNormalizer;
use App\Services\Pricing\FeeCalculator;
use App\Services\QrCodeService;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Arayuzu denemek icin gercekci bir ornek isletme uretir. Canli ortamda calismaz; tekrar calistirilamaz
 * (kayitlar degistirilemez/silinemez olacak sekilde tasarlandigi icin "sifirlama" yoktur).
 */
class SeedDemoData extends Command
{
    protected $signature = 'park:seed-demo';

    protected $description = 'Arayüzü denemek için örnek işletme, otopark, müşteri ve işlem verisi oluşturur.';

    private const SLUG = 'demo-otopark';

    private const LETTERS = 'ABCDEFGHJKLMNPRSTUVYZ';

    private const PROVINCES = ['34', '06', '35', '16', '07', '01', '41', '26', '42', '55'];

    /** @var array<string, bool> */
    private array $plates = [];

    private User $admin;

    private FeeCalculator $calculator;

    private QrCodeService $qr;

    public function handle(FeeCalculator $calculator, QrCodeService $qr): int
    {
        if (app()->environment('production')) {
            $this->error('Demo veri üretimi canlı ortamda çalıştırılmaz.');

            return self::FAILURE;
        }

        if (Business::where('slug', self::SLUG)->exists() || User::where('email', 'like', '%@demo.test')->exists()) {
            $this->error('Demo veri zaten mevcut. Kayıtlar silinemediği için komut yalnızca bir kez çalışır.');

            return self::FAILURE;
        }

        $this->line('Tüm demo hesaplar aynı parolayı kullanır (en az 10 karakter; büyük harf, küçük harf ve rakam).');
        $password = (string) $this->secret('Demo hesapları için parola');

        $validator = Validator::make(['password' => $password], ['password' => ['required', Password::defaults()]]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $this->calculator = $calculator;
        $this->qr = $qr;

        mt_srand(2026);

        $hash = Hash::make($password);

        DB::transaction(fn () => $this->build($hash));

        $this->info('Demo veri oluşturuldu.');
        $this->table(['Rol', 'E-posta'], [
            ['İşletme yöneticisi', 'yonetici@demo.test'],
            ['Personel (Merkez otopark, giriş-çıkış + ödeme)', 'personel1@demo.test'],
            ['Personel (Sahil otopark, giriş-çıkış)', 'personel2@demo.test'],
            ['Müşteriler (mobil için)', 'musteri1@demo.test ... musteri6@demo.test'],
        ]);
        $this->line('Yönetici ilk girişte iki aşamalı doğrulamayı kuracak (zorunlu).');

        return self::SUCCESS;
    }

    private function build(string $hash): void
    {
        $now = now()->startOfMinute();

        $business = Business::create(['name' => 'Demo Otopark A.Ş.', 'slug' => self::SLUG, 'status' => 'active']);

        $this->admin = $this->user('Ayşe Yılmaz', 'yonetici@demo.test', UserRole::BusinessAdmin, $hash, $business);
        $gate1 = $this->user('Mehmet Kaya', 'personel1@demo.test', UserRole::Staff, $hash, $business);
        $gate2 = $this->user('Zeynep Demir', 'personel2@demo.test', UserRole::Staff, $hash, $business);

        $customers = [];

        foreach ([
            ['Can Öztürk', 'Renault', 'Clio'],
            ['Elif Şahin', 'Fiat', 'Egea'],
            ['Burak Aydın', 'Toyota', 'Corolla'],
            ['Selin Arslan', 'Hyundai', 'i20'],
            ['Murat Çelik', 'Volkswagen', 'Golf'],
            ['Deniz Koç', 'Dacia', 'Duster'],
        ] as $i => [$name, $brand, $model]) {
            $user = $this->user($name, 'musteri'.($i + 1).'@demo.test', UserRole::Customer, $hash);

            $vehicle = new Vehicle(['brand' => $brand, 'model' => $model]);
            $vehicle->forceFill(['user_id' => $user->id, 'plate' => $this->plate()])->save();

            $customers[] = ['user' => $user, 'vehicle' => $vehicle];
        }

        [$c1, $c2, $c3, $c4, $c5, $c6] = $customers;

        $lot1 = $this->lot($business, 'Merkez Katlı Otopark', 'Bağdat Caddesi No:112, Kadıköy / İstanbul', 'general', [
            'reservation_mode' => 'flexible',
            'min_duration_minutes' => 30,
            'max_duration_minutes' => 1440,
            'grace_minutes' => 15,
            'cancellation_cutoff_minutes' => 60,
            'max_advance_days' => 30,
            'allow_walk_ins' => true,
        ]);

        $lot2 = $this->lot($business, 'Sahil Açık Otopark', 'Sahil Yolu No:8, Maltepe / İstanbul', 'fixed_spot', [
            'reservation_mode' => 'fixed',
            'fixed_durations' => [60, 120, 240, 480],
            'grace_minutes' => 10,
            'cancellation_cutoff_minutes' => 120,
            'max_advance_days' => 14,
            'allow_walk_ins' => false,
        ]);

        $s1 = $this->spots($lot1, ['A' => 10, 'B' => 10, 'C' => 10]);
        $s2 = $this->spots($lot2, ['S' => 8, 'T' => 8]);

        $t1 = $this->tariff($lot1, [
            'hourly_rate_kurus' => 6000, 'free_minutes' => 15, 'daily_cap_kurus' => 40000,
            'subscription_daily_kurus' => 10000, 'subscription_weekly_kurus' => 50000, 'subscription_monthly_kurus' => 150000,
        ]);
        $t2 = $this->tariff($lot2, [
            'hourly_rate_kurus' => 4000, 'free_minutes' => 10, 'daily_cap_kurus' => 25000,
            'subscription_daily_kurus' => 8000, 'subscription_weekly_kurus' => 40000, 'subscription_monthly_kurus' => 120000,
        ]);

        $gate1->assignedParkingLots()->attach($lot1->id);
        foreach ([StaffPermission::VehicleEntryExit, StaffPermission::QrVerify, StaffPermission::RecordPayment] as $permission) {
            $gate1->permissions()->create(['permission' => $permission]);
        }

        $gate2->assignedParkingLots()->attach($lot2->id);
        foreach ([StaffPermission::VehicleEntryExit, StaffPermission::QrVerify] as $permission) {
            $gate2->permissions()->create(['permission' => $permission]);
        }

        // Abonelikler
        $subMonthly = $this->subscription($lot1, $t1, $c2, 'month', $now->copy()->subDays(10), null, 'card');
        $this->subscription($lot1, $t1, $c3, 'week', $now->copy()->subDays(5), null, 'cash'); // yakinda bitecek
        $this->subscription($lot1, $t1, $c4, 'week', $now->copy()->subDays(12), null, 'cash'); // sona ermis
        $this->subscription($lot1, $t1, $c5, 'month', $now->copy()->addDays(3), null, 'card'); // baslamamis
        $subFixed = $this->subscription($lot2, $t2, $c6, 'month', $now->copy()->subDays(4), $s2['S01'], 'cash');
        $this->subscription($lot2, $t2, $c1, 'month', $now->copy()->subDays(1), $s2['S02'], 'card');

        // Rezervasyonlar (Merkez)
        $inProgress = $this->reservation($lot1, $s1['A02'], $c1, $now->copy()->subMinutes(135), $now->copy()->addMinutes(105), 'in_progress', [], true);
        $inProgress->forceFill(['qr_used_at' => $now->copy()->subMinutes(130)])->save();

        $this->reservation($lot1, $s1['B01'], $c3, $now->copy()->addMinutes(50), $now->copy()->addMinutes(170), 'confirmed', [], true);
        $this->reservation($lot1, $s1['B02'], $c4, $now->copy()->addHours(3), $now->copy()->addHours(5), 'confirmed', [], true);
        $this->reservation($lot1, $s1['B03'], $c5, $now->copy()->addHours(6), $now->copy()->addHours(9), 'confirmed', [], true);
        $this->reservation($lot1, $s1['B04'], $c6, $now->copy()->addDay()->setTime(9, 0), $now->copy()->addDay()->setTime(12, 0), 'confirmed', [], true);
        $this->reservation($lot1, $s1['B05'], $c2, $now->copy()->addDays(2)->setTime(8, 30), $now->copy()->addDays(2)->setTime(11, 30), 'confirmed', [], true);

        $this->reservation($lot1, $s1['C01'], $c3, $now->copy()->addDays(4)->setTime(10, 0), $now->copy()->addDays(4)->setTime(13, 0), 'cancelled', [
            'cancelled_at' => $now->copy()->subDay(), 'cancelled_by_id' => $c3['user']->id, 'cancel_reason' => 'Plan değişti',
        ]);
        $this->reservation($lot1, $s1['C02'], $c4, $now->copy()->addDays(5)->setTime(14, 0), $now->copy()->addDays(5)->setTime(17, 0), 'cancelled', [
            'cancelled_at' => $now->copy()->subHours(5), 'cancelled_by_id' => $c4['user']->id, 'cancel_reason' => 'Toplantı iptal oldu',
        ]);

        foreach ([[$c5, 'C03', 3], [$c6, 'C04', 6]] as [$customer, $code, $daysAgo]) {
            $start = $now->copy()->subDays($daysAgo)->setTime(11, 0);

            $this->reservation($lot1, $s1[$code], $customer, $start, $start->copy()->addHours(2), 'no_show', [
                'no_show_at' => $start->copy()->addMinutes(15), 'no_show_reason' => 'grace_period_expired',
            ]);
        }

        // Rezervasyonlar (Sahil)
        $this->reservation($lot2, $s2['T01'], $c6, $now->copy()->addDays(2)->setTime(10, 0), $now->copy()->addDays(2)->setTime(12, 0), 'confirmed', [], true);
        $this->reservation($lot2, $s2['T02'], $c1, $now->copy()->addDay()->setTime(10, 0), $now->copy()->addDay()->setTime(14, 0), 'confirmed', [], true);

        // Icerideki araclar
        $insideSpots = [];

        foreach ([
            ['A01', $this->plate(), 25, null, null],
            ['A02', $c1['vehicle']->plate, 135, $inProgress, null],
            ['A03', $c2['vehicle']->plate, 300, null, $subMonthly],
            ['A04', $this->plate(), 50, null, null],
            ['A05', $this->plate(), 190, null, null],
            ['A06', $this->plate(), 12, null, null],
        ] as [$code, $plate, $minutes, $reservation, $subscription]) {
            $this->session($lot1, $s1[$code], $plate, $t1, $gate1, $now->copy()->subMinutes($minutes), null, $reservation, $subscription);
            $insideSpots[] = $s1[$code]->id;
        }

        $this->session($lot2, $s2['S01'], $c6['vehicle']->plate, $t2, $gate2, $now->copy()->subMinutes(180), null, null, $subFixed);
        $insideSpots[] = $s2['S01']->id;

        // Gecmis islemler
        $special = ['A01', 'A02', 'A03', 'A04', 'A05', 'A06', 'C09', 'C10'];
        $this->history($lot1, $t1, array_diff_key($s1, array_flip($special)), $gate1, $this->admin, 30, $now);
        $this->history($lot2, $t2, array_diff_key($s2, array_flip(['S01', 'T08'])), $gate2, $this->admin, 6, $now);

        // Rezervasyonla gelip tamamlanan islemler
        foreach ([[$c1, 2, 'B06'], [$c2, 4, 'B07'], [$c3, 6, 'B08'], [$c4, 8, 'B09']] as [$customer, $daysAgo, $code]) {
            $start = $now->copy()->subDays($daysAgo)->setTime(10, 0);
            $reservation = $this->reservation($lot1, $s1[$code], $customer, $start, $start->copy()->addHours(3), 'completed', [
                'qr_used_at' => $start->copy()->addMinutes(5),
            ]);

            $session = $this->session(
                $lot1, $s1[$code], $customer['vehicle']->plate, $t1, $gate1,
                $start->copy()->addMinutes(5), $start->copy()->addMinutes(170), $reservation
            );
            $this->pay($session, $gate1);
        }

        // Park yeri durumlari
        ParkingSpot::withoutGlobalScopes()->whereIn('id', $insideSpots)->update(['status' => 'occupied']);
        ParkingSpot::withoutGlobalScopes()
            ->whereIn('id', [$s1['C09']->id, $s1['C10']->id, $s2['T08']->id])
            ->update(['status' => 'out_of_service']);
    }

    private function user(string $name, string $email, UserRole $role, string $hash, ?Business $business = null): User
    {
        $user = new User(['name' => $name, 'email' => $email, 'password' => $hash]);
        $user->forceFill([
            'role' => $role,
            'business_id' => $business?->id,
            'is_active' => true,
            'activated_at' => now(),
            'email_verified_at' => now(),
        ])->save();

        return $user;
    }

    private function lot(Business $business, string $name, string $address, string $subscriptionModel, array $rules): ParkingLot
    {
        $lot = $business->parkingLots()->create(['name' => $name, 'address' => $address]);
        $lot->forceFill(array_merge(['subscription_model' => $subscriptionModel], $rules))->save();

        return $lot;
    }

    /**
     * @param  array<string, int>  $layout  satir oneki => park yeri sayisi (her onek bir satir)
     * @return array<string, ParkingSpot>
     */
    private function spots(ParkingLot $lot, array $layout): array
    {
        $rows = [];
        $row = 0;

        foreach ($layout as $prefix => $count) {
            $row++;

            for ($i = 1; $i <= $count; $i++) {
                $rows[] = [
                    'business_id' => $lot->business_id,
                    'parking_lot_id' => $lot->id,
                    'code' => $prefix.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                    'status' => 'available',
                    'grid_row' => $row,
                    'grid_col' => $i,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        DB::table('parking_spots')->insert($rows);

        return ParkingSpot::withoutGlobalScopes()->where('parking_lot_id', $lot->id)->get()->keyBy('code')->all();
    }

    private function tariff(ParkingLot $lot, array $attributes): Tariff
    {
        return Tariff::forceCreate(array_merge([
            'business_id' => $lot->business_id,
            'parking_lot_id' => $lot->id,
            'pricing_model' => 'hourly',
            'effective_from' => now()->subDays(60),
            'created_by_id' => $this->admin->id,
        ], $attributes));
    }

    private function subscription(
        ParkingLot $lot,
        Tariff $tariff,
        array $customer,
        string $period,
        CarbonInterface $start,
        ?ParkingSpot $spot,
        string $method,
    ): Subscription {
        $enum = SubscriptionPeriod::from($period);

        return Subscription::forceCreate([
            'business_id' => $lot->business_id,
            'parking_lot_id' => $lot->id,
            'user_id' => $customer['user']->id,
            'vehicle_id' => $customer['vehicle']->id,
            'parking_spot_id' => $spot?->id,
            'tariff_id' => $tariff->id,
            'plate' => $customer['vehicle']->plate,
            'period' => $period,
            'starts_at' => $start,
            'ends_at' => $enum->endFrom($start),
            'price_kurus' => $tariff->{$enum->priceColumn()},
            'payment_method' => $method,
            'paid_at' => $start->lt(now()) ? $start : now(),
            'created_by_id' => $this->admin->id,
        ]);
    }

    private function reservation(
        ParkingLot $lot,
        ParkingSpot $spot,
        array $customer,
        CarbonInterface $start,
        CarbonInterface $end,
        string $status,
        array $extra = [],
        bool $withQr = false,
    ): Reservation {
        $reservation = new Reservation;
        $reservation->forceFill(array_merge([
            'business_id' => $lot->business_id,
            'parking_lot_id' => $lot->id,
            'parking_spot_id' => $spot->id,
            'user_id' => $customer['user']->id,
            'vehicle_id' => $customer['vehicle']->id,
            'plate' => $customer['vehicle']->plate,
            'starts_at' => $start,
            'ends_at' => $end,
            'status' => $status,
            'created_at' => $start->lt(now()) ? $start->copy()->subDay() : now()->subHours(6),
        ], $extra))->save();

        if ($withQr) {
            $this->qr->issue($reservation);
        }

        return $reservation;
    }

    private function session(
        ParkingLot $lot,
        ParkingSpot $spot,
        string $plate,
        Tariff $tariff,
        User $operator,
        CarbonInterface $entry,
        ?CarbonInterface $exit,
        ?Reservation $reservation = null,
        ?Subscription $subscription = null,
    ): ParkingSession {
        $terms = $tariff->terms();

        $attributes = [
            'business_id' => $lot->business_id,
            'parking_lot_id' => $lot->id,
            'parking_spot_id' => $spot->id,
            'reservation_id' => $reservation?->id,
            'subscription_id' => $subscription?->id,
            'subscription_covered_until' => $subscription?->ends_at,
            'plate' => $plate,
            'tariff_id' => $tariff->id,
            'tariff_terms' => $terms->toArray(),
            'entry_at' => $entry,
            'entry_by_id' => $operator->id,
        ];

        if ($exit === null) {
            $attributes += [
                'status' => SessionStatus::Active,
                'active_spot_id' => $spot->id,
                'active_plate' => $plate,
            ];
        } else {
            $seconds = max(0, $exit->getTimestamp() - $entry->getTimestamp());
            $calc = $this->calculator->calculate($terms, $seconds);

            $attributes += [
                'status' => SessionStatus::Completed,
                'exit_at' => $exit,
                'exit_by_id' => $operator->id,
                'duration_seconds' => $seconds,
                'fee_kurus' => $calc['total_kurus'],
                'billed_until' => $exit,
                'fee_breakdown' => $calc,
                'active_spot_id' => null,
                'active_plate' => null,
            ];
        }

        $session = new ParkingSession;
        $session->forceFill($attributes)->save();

        return $session;
    }

    /** @param array<string, ParkingSpot> $spots */
    private function history(ParkingLot $lot, Tariff $tariff, array $spots, User $operator, User $payee, int $count, CarbonInterface $now): void
    {
        $codes = array_keys($spots);

        for ($i = 0; $i < $count; $i++) {
            $minutes = [20, 35, 55, 75, 110, 150, 210, 300, 420, 600, 1500][mt_rand(0, 10)];
            $entry = $now->copy()->subDays(mt_rand(0, 9))->setTime(mt_rand(6, 20), mt_rand(0, 59));
            $exit = $entry->copy()->addMinutes($minutes);

            if ($exit->gt($now->copy()->subMinutes(30))) {
                $entry->subDay();
                $exit->subDay();
            }

            $session = $this->session($lot, $spots[$codes[mt_rand(0, count($codes) - 1)]], $this->plate(), $tariff, $operator, $entry, $exit);
            $this->pay($session, $payee, $i === 3);
        }
    }

    /** Ucret sifirdan buyukse odeme kaydi; istenirse once yanlis girilip iptal edilmis bir kayit da olusur. */
    private function pay(ParkingSession $session, User $by, bool $withCancelled = false): void
    {
        if ((int) $session->fee_kurus <= 0) {
            return;
        }

        if ($withCancelled) {
            $this->payment($session, $by, 'card', PaymentStatus::Cancelled);
        }

        $this->payment($session, $by, mt_rand(0, 1) ? 'cash' : 'card', PaymentStatus::Paid);
    }

    private function payment(ParkingSession $session, User $by, string $method, PaymentStatus $status): Payment
    {
        $payment = new Payment;
        $payment->forceFill([
            'business_id' => $session->business_id,
            'parking_lot_id' => $session->parking_lot_id,
            'parking_session_id' => $session->id,
            'amount_kurus' => (int) $session->fee_kurus,
            'method' => PaymentMethod::from($method),
            'status' => $status,
            'created_by_id' => $by->id,
            'paid_at' => $status === PaymentStatus::Paid ? $session->exit_at : null,
            'cancelled_at' => $status === PaymentStatus::Cancelled ? $session->exit_at : null,
            'cancelled_by_id' => $status === PaymentStatus::Cancelled ? $this->admin->id : null,
            'cancel_reason' => $status === PaymentStatus::Cancelled ? 'Yanlış ödeme yöntemi seçildi' : null,
            'active_session_id' => $status === PaymentStatus::Paid ? $session->id : null,
        ])->save();

        return $payment;
    }

    /** Benzersiz, gecerli bir Turkiye plakasi (ornek: 34ABC123). */
    private function plate(): string
    {
        do {
            $letters = '';

            for ($i = 0; $i < 3; $i++) {
                $letters .= self::LETTERS[mt_rand(0, strlen(self::LETTERS) - 1)];
            }

            $plate = self::PROVINCES[mt_rand(0, count(self::PROVINCES) - 1)]
                .$letters
                .(mt_rand(0, 1) ? (string) mt_rand(10, 99) : (string) mt_rand(100, 999));
        } while (isset($this->plates[$plate]) || ! PlateNormalizer::isValid($plate));

        $this->plates[$plate] = true;

        return $plate;
    }
}
