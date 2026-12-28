<?php

namespace Tests\Unit;

use App\Services\WorkingHoursService;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/** Saat hesabinin saf testi (veritabani yok). 2026-11-02 bir Pazartesi'dir. */
class WorkingHoursServiceTest extends TestCase
{
    private WorkingHoursService $service;

    protected function setUp(): void
    {
        $this->service = new WorkingHoursService;
    }

    private function local(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($time, 'Europe/Istanbul');
    }

    private function closed(): array
    {
        return ['status' => 'closed', 'opens' => null, 'closes' => null];
    }

    private function hours(int $opens, int $closes): array
    {
        return ['status' => 'hours', 'opens' => $opens, 'closes' => $closes];
    }

    /** Pzt-Cum 08:00-20:00, Cmt 10:00-16:00, Pazar kapali. */
    private function week(): array
    {
        $weekday = $this->hours(480, 1200);

        return ['mode' => 'custom', 'days' => [
            1 => $weekday, 2 => $weekday, 3 => $weekday, 4 => $weekday, 5 => $weekday,
            6 => $this->hours(600, 960),
            7 => $this->closed(),
        ]];
    }

    private function onlyDays(array $open): array
    {
        $days = [];

        for ($d = 1; $d <= 7; $d++) {
            $days[$d] = $open[$d] ?? $this->closed();
        }

        return ['mode' => 'custom', 'days' => $days];
    }

    public function test_always_mode_is_open_at_any_time(): void
    {
        $always = WorkingHoursService::alwaysOpen();

        $this->assertTrue($this->service->isOpenAt($always, $this->local('2026-11-01 03:00')));
        $this->assertTrue($this->service->isOpenDuring($always, $this->local('2026-11-01 02:00'), $this->local('2026-11-09 22:00')));
        $this->assertNull($this->service->openUntil($always, $this->local('2026-11-01 03:00')));
        $this->assertSame(['open_now' => true, 'changes_at' => null], $this->service->state($always, $this->local('2026-11-01 03:00')));
    }

    public function test_opening_and_closing_boundaries(): void
    {
        $week = $this->week();

        $this->assertFalse($this->service->isOpenAt($week, $this->local('2026-11-02 07:59')));
        $this->assertTrue($this->service->isOpenAt($week, $this->local('2026-11-02 08:00')));
        $this->assertTrue($this->service->isOpenAt($week, $this->local('2026-11-02 19:59')));
        $this->assertFalse($this->service->isOpenAt($week, $this->local('2026-11-02 20:00')));

        // Pazar kapali, Cumartesi kisa gun.
        $this->assertFalse($this->service->isOpenAt($week, $this->local('2026-11-01 12:00')));
        $this->assertTrue($this->service->isOpenAt($week, $this->local('2026-11-07 10:00')));
        $this->assertFalse($this->service->isOpenAt($week, $this->local('2026-11-07 16:00')));
    }

    public function test_an_interval_must_fit_inside_one_open_period(): void
    {
        $week = $this->week();

        $this->assertTrue($this->service->isOpenDuring($week, $this->local('2026-11-02 09:00'), $this->local('2026-11-02 11:00')));
        $this->assertTrue($this->service->isOpenDuring($week, $this->local('2026-11-02 08:00'), $this->local('2026-11-02 20:00')));
        $this->assertFalse($this->service->isOpenDuring($week, $this->local('2026-11-02 19:00'), $this->local('2026-11-02 20:01')));
        $this->assertFalse($this->service->isOpenDuring($week, $this->local('2026-11-02 07:30'), $this->local('2026-11-02 09:00')));
        $this->assertFalse($this->service->isOpenDuring($week, $this->local('2026-11-01 10:00'), $this->local('2026-11-01 12:00')));
        $this->assertTrue($this->service->isOpenDuring($week, $this->local('2026-11-07 10:00'), $this->local('2026-11-07 16:00')));
        $this->assertFalse($this->service->isOpenDuring($week, $this->local('2026-11-07 15:00'), $this->local('2026-11-07 17:00')));

        // Iki acik gun arasindaki gece kapali oldugu icin gunleri asan aralik reddedilir.
        $this->assertFalse($this->service->isOpenDuring($week, $this->local('2026-11-02 19:00'), $this->local('2026-11-03 09:00')));
    }

    public function test_intervals_touching_midnight_merge_into_one(): void
    {
        $overnight = $this->onlyDays([1 => $this->hours(1080, 1440), 2 => $this->hours(0, 360)]);

        $this->assertTrue($this->service->isOpenDuring($overnight, $this->local('2026-11-02 22:00'), $this->local('2026-11-03 02:00')));
        $this->assertTrue($this->service->isOpenDuring($overnight, $this->local('2026-11-02 18:00'), $this->local('2026-11-03 06:00')));
        $this->assertFalse($this->service->isOpenDuring($overnight, $this->local('2026-11-02 17:00'), $this->local('2026-11-02 19:00')));
        $this->assertFalse($this->service->isOpenDuring($overnight, $this->local('2026-11-03 05:00'), $this->local('2026-11-03 07:00')));

        $twentyFour = $this->onlyDays([1 => ['status' => 'open_24h', 'opens' => null, 'closes' => null], 2 => ['status' => 'open_24h', 'opens' => null, 'closes' => null]]);

        $this->assertTrue($this->service->isOpenDuring($twentyFour, $this->local('2026-11-02 12:00'), $this->local('2026-11-03 12:00')));
        $this->assertFalse($this->service->isOpenDuring($twentyFour, $this->local('2026-11-02 12:00'), $this->local('2026-11-04 01:00')));
    }

    public function test_open_until_and_state(): void
    {
        $week = $this->week();

        $this->assertSame(
            $this->local('2026-11-02 20:00')->getTimestamp(),
            $this->service->openUntil($week, $this->local('2026-11-02 10:00'))->getTimestamp()
        );

        // Kapanis aninda uzatma payi yoktur.
        $closing = $this->local('2026-11-02 20:00');
        $this->assertSame($closing->getTimestamp(), $this->service->openUntil($week, $closing)->getTimestamp());

        $open = $this->service->state($week, $this->local('2026-11-02 10:00'));
        $this->assertTrue($open['open_now']);
        $this->assertSame($this->local('2026-11-02 20:00')->getTimestamp(), $open['changes_at']->getTimestamp());

        $evening = $this->service->state($week, $this->local('2026-11-02 21:00'));
        $this->assertFalse($evening['open_now']);
        $this->assertSame($this->local('2026-11-03 08:00')->getTimestamp(), $evening['changes_at']->getTimestamp());

        // Cumartesi aksami: Pazar kapali, bir sonraki acilis Pazartesi.
        $saturday = $this->service->state($week, $this->local('2026-11-07 17:00'));
        $this->assertFalse($saturday['open_now']);
        $this->assertSame($this->local('2026-11-09 08:00')->getTimestamp(), $saturday['changes_at']->getTimestamp());
    }

    public function test_times_are_interpreted_in_istanbul_time(): void
    {
        $week = $this->week();

        // 05:00 UTC = 08:00 Istanbul
        $this->assertTrue($this->service->isOpenAt($week, CarbonImmutable::parse('2026-11-02 05:00:00', 'UTC')));
        $this->assertFalse($this->service->isOpenAt($week, CarbonImmutable::parse('2026-11-02 04:59:00', 'UTC')));
    }

    public function test_absurdly_long_spans_fail_closed(): void
    {
        $this->assertFalse($this->service->isOpenDuring($this->week(), $this->local('2026-11-02 09:00'), $this->local('2028-06-01 09:00')));
    }

    public function test_time_helpers(): void
    {
        $this->assertSame(1080, WorkingHoursService::timeToMinutes('18:00'));
        $this->assertSame(0, WorkingHoursService::timeToMinutes('00:00'));
        $this->assertNull(WorkingHoursService::timeToMinutes('abc'));
        $this->assertNull(WorkingHoursService::timeToMinutes(null));
        $this->assertSame('18:00', WorkingHoursService::minutesToTime(1080));
        $this->assertSame('00:00', WorkingHoursService::minutesToTime(1440));
        $this->assertNull(WorkingHoursService::minutesToTime(null));
    }
}
