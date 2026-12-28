<?php

namespace Tests\Unit;

use App\Services\Pricing\FeeCalculator;
use App\Services\Pricing\TariffTerms;
use Carbon\Carbon;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class FeeCalculatorTest extends TestCase
{
    private const HOUR = 3600;

    private const DAY = 86400;

    private FeeCalculator $calc;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calc = new FeeCalculator;
    }

    private function total(TariffTerms $terms, int $seconds): int
    {
        return $this->calc->calculate($terms, $seconds)['total_kurus'];
    }

    public function test_spec_example_one_and_a_quarter_hours_is_exactly_75_tl(): void
    {
        $terms = TariffTerms::hourly(6000); // saatlik 60,00 TL

        // 1,25 saat = 75 dakika: tam saate yuvarlanmaz.
        $this->assertSame(7500, $this->total($terms, 75 * 60));
        $this->assertNotSame(12000, $this->total($terms, 75 * 60));

        $this->assertSame(6000, $this->total($terms, self::HOUR));
        $this->assertSame(3000, $this->total($terms, 30 * 60));
        $this->assertSame(0, $this->total($terms, 0));
    }

    public function test_rounding_is_to_the_nearest_kurus_half_up(): void
    {
        $this->assertSame(2, $this->total(TariffTerms::hourly(6000), 1));    // 1,67 -> 2
        $this->assertSame(100, $this->total(TariffTerms::hourly(6000), 60));  // tam 1,00 TL
        $this->assertSame(3, $this->total(TariffTerms::hourly(100), 90));    // 2,5 -> 3 (yarim yukari)
        $this->assertSame(2, $this->total(TariffTerms::hourly(100), 89));    // 2,47 -> 2
    }

    public function test_free_minutes_are_deducted_from_the_start_of_the_stay(): void
    {
        $terms = TariffTerms::hourly(6000, 30);

        $this->assertSame(0, $this->total($terms, 10 * 60));
        $this->assertSame(0, $this->total($terms, 30 * 60));      // tam ucretsiz sure
        $this->assertSame(2, $this->total($terms, 30 * 60 + 1)); // 1 saniye ucretli
        $this->assertSame(4500, $this->total($terms, 75 * 60));  // 45 dakika ucretli

        $result = $this->calc->calculate($terms, 75 * 60);
        $this->assertSame(1800, $result['free_seconds_applied']);

        // Ucretsiz sure devre disi (0) ise hicbir sey dusulmez.
        $this->assertSame(7500, $this->total(TariffTerms::hourly(6000, 0), 75 * 60));
    }

    public function test_daily_cap_applies_to_each_24_hour_period_from_entry(): void
    {
        $terms = TariffTerms::hourly(6000, 0, 40000); // saatlik 60 TL, 24 saatlik donem basina en fazla 400 TL

        $this->assertSame(30000, $this->total($terms, 5 * self::HOUR));   // ust limite ulasmadi
        $this->assertSame(40000, $this->total($terms, 10 * self::HOUR));  // 600 TL -> 400 TL
        $this->assertSame(40000, $this->total($terms, self::DAY));
        $this->assertSame(76000, $this->total($terms, 30 * self::HOUR));  // 400 + 6 saat (360)
        $this->assertSame(80000, $this->total($terms, 48 * self::HOUR));  // iki tam donem
        $this->assertSame(86000, $this->total($terms, 49 * self::HOUR));  // tamamlanmamis ucuncu donem yalnizca 1 saat

        $this->assertCount(3, $this->calc->calculate($terms, 49 * self::HOUR)['periods']);
    }

    public function test_daily_cap_is_not_tied_to_calendar_days(): void
    {
        $terms = TariffTerms::hourly(6000, 0, 20000);

        // 23:00 -> 03:00 ertesi gun: tek 24 saatlik donem (4 saat = 240 TL -> 200 TL).
        // Takvim gunune gore uygulansaydi 60 + 180 = 240 TL olurdu.
        $entry = Carbon::parse('2026-10-16 23:00:00', 'UTC');
        $exit = Carbon::parse('2026-10-17 03:00:00', 'UTC');

        $this->assertSame(20000, $this->calc->between($terms, $entry, $exit)['total_kurus']);
    }

    public function test_free_minutes_and_daily_cap_work_together(): void
    {
        $terms = TariffTerms::hourly(6000, 60, 40000);

        // 24 saat: ilk saat ucretsiz, 23 saat = 1380 TL -> ust limit 400 TL
        $this->assertSame(40000, $this->total($terms, self::DAY));
        // 25 saat: ilk donem 400 TL + ikinci donemde 1 saat (ucretsiz sure yalnizca bir kez)
        $this->assertSame(46000, $this->total($terms, 25 * self::HOUR));

        // Ucretsiz sure tutari ust limitin altina indirir: 23 saat * 5 TL = 115 TL < 120 TL
        $lowRate = TariffTerms::hourly(500, 60, 12000);
        $this->assertSame(11500, $this->total($lowRate, self::DAY));

        // Ikinci donem tam: 24 saat * 5 TL = 120 TL, ust limite esit (sinirlanmis sayilmaz)
        $this->assertSame(23500, $this->total($lowRate, 2 * self::DAY));
    }

    public function test_daily_cap_can_be_disabled(): void
    {
        $terms = TariffTerms::hourly(6000, 0, null);
        $result = $this->calc->calculate($terms, 100 * self::HOUR);

        $this->assertSame(600000, $result['total_kurus']);
        $this->assertCount(5, $result['periods']);
        $this->assertSame(14400, $result['periods'][4]['seconds']);
    }

    public function test_daily_pricing_model(): void
    {
        $terms = TariffTerms::daily(20000);

        $this->assertSame(0, $this->total($terms, 0));
        $this->assertSame(20000, $this->total($terms, 1));
        $this->assertSame(20000, $this->total($terms, self::DAY));
        $this->assertSame(40000, $this->total($terms, self::DAY + 1));
        $this->assertSame(60000, $this->total($terms, 3 * self::DAY));

        $withFree = TariffTerms::daily(20000, 15);
        $this->assertSame(0, $this->total($withFree, 15 * 60));
        $this->assertSame(20000, $this->total($withFree, 15 * 60 + 1));
    }

    public function test_breakdown_is_reported_per_period(): void
    {
        $terms = TariffTerms::hourly(6000, 0, 40000);
        $result = $this->calc->calculate($terms, 30 * self::HOUR);

        $this->assertSame(30 * self::HOUR, $result['duration_seconds']);
        $this->assertSame(0, $result['free_seconds_applied']);
        $this->assertSame(76000, $result['total_kurus']);

        $first = $result['periods'][0];
        $this->assertSame(0, $first['index']);
        $this->assertSame(self::DAY, $first['seconds']);
        $this->assertSame(144000, $first['raw_kurus']);
        $this->assertSame(40000, $first['charged_kurus']);
        $this->assertTrue($first['capped']);

        $second = $result['periods'][1];
        $this->assertSame(6 * self::HOUR, $second['seconds']);
        $this->assertSame(36000, $second['charged_kurus']);
        $this->assertFalse($second['capped']);
    }

    public function test_between_uses_real_timestamps_and_rejects_reversed_times(): void
    {
        $terms = TariffTerms::hourly(6000);
        $entry = Carbon::parse('2026-10-16 10:00:00', 'UTC');

        $this->assertSame(7500, $this->calc->between($terms, $entry, $entry->copy()->addMinutes(75))['total_kurus']);

        $this->expectException(InvalidArgumentException::class);
        $this->calc->between($terms, $entry, $entry->copy()->subMinute());
    }

    public function test_amounts_stay_exact_integers_for_large_values(): void
    {
        $terms = TariffTerms::hourly(1_000_000);
        $total = $this->total($terms, self::DAY);

        $this->assertIsInt($total);
        $this->assertSame(24_000_000, $total);
    }

    public function test_invalid_durations_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->calc->calculate(TariffTerms::hourly(6000), -1);
    }

    public function test_absurdly_long_durations_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->calc->calculate(TariffTerms::hourly(6000), FeeCalculator::MAX_DURATION_SECONDS + 1);
    }

    public function test_tariff_terms_validate_and_round_trip(): void
    {
        $terms = TariffTerms::hourly(6000, 15, 40000);
        $this->assertEquals($terms, TariffTerms::fromArray($terms->toArray()));

        $daily = TariffTerms::daily(20000, 10);
        $this->assertEquals($daily, TariffTerms::fromArray($daily->toArray()));

        foreach ([
            fn () => TariffTerms::hourly(-1),
            fn () => TariffTerms::hourly(100, 1441),
            fn () => TariffTerms::hourly(100, -1),
            fn () => TariffTerms::hourly(100, 0, -5),
            fn () => TariffTerms::fromArray(['pricing_model' => 'weekly']),
        ] as $invalid) {
            try {
                $invalid();
                $this->fail('InvalidArgumentException bekleniyordu.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
