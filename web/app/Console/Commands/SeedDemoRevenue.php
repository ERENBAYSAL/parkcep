<?php

namespace App\Console\Commands;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SessionStatus;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\ParkingLot;
use App\Models\ParkingSession;
use App\Models\ParkingSpot;
use App\Models\Payment;
use App\Models\Tariff;
use App\Models\User;
use App\Services\PlateNormalizer;
use App\Services\Pricing\FeeCalculator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Demo isletmeye son 7 gunun (bugun dahil) tamamlanmis islem ve odeme verisini ekler: gelir grafigi dolu gorunur.
 * Yalnizca gelistirme ortami icindir. Tekrar calistirmak icin --force gerekir.
 */
class SeedDemoRevenue extends Command
{
    protected $signature = 'park:demo-revenue {--force : Daha önce çalıştırılmış olsa da yeniden üret}';

    protected $description = 'Demo işletme için son 7 günün örnek işlem ve gelir verisini üretir (grafikler dolu görünsün).';

    private const LETTERS = 'ABCDEFGHJKLMNPRSTUVYZ';

    private const PROVINCES = ['34', '06', '35', '16', '07', '01', '41', '26', '42', '55'];

    private const MINUTES = [25, 45, 70, 95, 130, 190, 260, 410];

    /** @var array<string, bool> */
    private array $plates = [];

    public function handle(FeeCalculator $calculator): int
    {
        if (app()->environment('production')) {
            $this->error('Demo veri üretimi canlı ortamda çalıştırılmaz.');

            return self::FAILURE;
        }

        $business = Business::where('slug', 'demo-otopark')->first();

        if ($business === null) {
            $this->error('Önce demo veriyi yükleyin: php artisan park:seed-demo');

            return self::FAILURE;
        }

        $marker = AuditLog::withoutGlobalScopes()
            ->where('business_id', $business->id)
            ->where('action', 'demo.revenue_seeded')
            ->exists();

        if ($marker && ! $this->option('force')) {
            $this->error('Örnek gelir verisi zaten üretilmiş. Yine de eklemek için --force kullanın.');

            return self::FAILURE;
        }

        $admin = User::withoutGlobalScopes()->where('email', 'yonetici@demo.test')->first();
        $lots = ParkingLot::withoutGlobalScopes()->where('business_id', $business->id)->orderBy('id')->get();

        if ($admin === null || $lots->isEmpty()) {
            $this->error('Demo yönetici veya otopark bulunamadı.');

            return self::FAILURE;
        }

        $operators = [
            User::withoutGlobalScopes()->where('email', 'personel1@demo.test')->first() ?? $admin,
            User::withoutGlobalScopes()->where('email', 'personel2@demo.test')->first() ?? $admin,
        ];

        $created = 0;

        DB::transaction(function () use ($calculator, $business, $admin, $lots, $operators, &$created) {
            $nowLocal = now('Europe/Istanbul');

            foreach ($lots as $index => $lot) {
                $spots = ParkingSpot::withoutGlobalScopes()->where('parking_lot_id', $lot->id)->get();
                $tariff = Tariff::withoutGlobalScopes()->where('parking_lot_id', $lot->id)->orderByDesc('effective_from')->first();

                if ($spots->isEmpty() || $tariff === null) {
                    continue;
                }

                $terms = $tariff->terms();
                $operator = $operators[$index % 2];

                for ($offset = 6; $offset >= 0; $offset--) {
                    $day = $nowLocal->copy()->startOfDay()->subDays($offset);
                    $from = $day->copy()->addHours(8);
                    $to = $offset === 0 ? $nowLocal->copy()->subMinutes(20) : $day->copy()->addHours(21);

                    if ($to->lte($from->copy()->addHour())) {
                        continue;
                    }

                    $count = $offset === 0 ? mt_rand(3, 5) : mt_rand(4, 8);

                    for ($i = 0; $i < $count; $i++) {
                        $exit = $from->copy()->addMinutes(mt_rand(0, (int) $from->diffInMinutes($to)))->utc();
                        $entry = $exit->copy()->subMinutes(self::MINUTES[mt_rand(0, count(self::MINUTES) - 1)]);
                        $seconds = $exit->getTimestamp() - $entry->getTimestamp();
                        $calc = $calculator->calculate($terms, $seconds);
                        $plate = $this->plate();
                        $spot = $spots[mt_rand(0, $spots->count() - 1)];

                        $session = new ParkingSession;
                        $session->forceFill([
                            'business_id' => $business->id,
                            'parking_lot_id' => $lot->id,
                            'parking_spot_id' => $spot->id,
                            'reservation_id' => null,
                            'subscription_id' => null,
                            'subscription_covered_until' => null,
                            'plate' => $plate,
                            'tariff_id' => $tariff->id,
                            'tariff_terms' => $terms->toArray(),
                            'entry_at' => $entry,
                            'entry_by_id' => $operator->id,
                            'status' => SessionStatus::Completed,
                            'exit_at' => $exit,
                            'exit_by_id' => $operator->id,
                            'duration_seconds' => $seconds,
                            'fee_kurus' => $calc['total_kurus'],
                            'billed_until' => $exit,
                            'fee_breakdown' => $calc,
                            'active_spot_id' => null,
                            'active_plate' => null,
                        ])->save();

                        if ($calc['total_kurus'] > 0) {
                            $payment = new Payment;
                            $payment->forceFill([
                                'business_id' => $business->id,
                                'parking_lot_id' => $lot->id,
                                'parking_session_id' => $session->id,
                                'amount_kurus' => $calc['total_kurus'],
                                'method' => mt_rand(0, 1) ? PaymentMethod::Cash : PaymentMethod::Card,
                                'status' => PaymentStatus::Paid,
                                'created_by_id' => $operator->id,
                                'paid_at' => $exit,
                                'cancelled_at' => null,
                                'cancelled_by_id' => null,
                                'cancel_reason' => null,
                                'active_session_id' => $session->id,
                            ])->save();
                        }

                        $created++;
                    }
                }
            }

            AuditLog::record('demo.revenue_seeded', $business, ['sessions' => $created], $business->id, $admin);
        });

        $this->info("{$created} örnek tamamlanmış işlem ve ödemesi eklendi (son 7 gün).");

        return self::SUCCESS;
    }

    /** Benzersiz, geçerli bir Türkiye plakası (örnek: 34ABC123). */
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
