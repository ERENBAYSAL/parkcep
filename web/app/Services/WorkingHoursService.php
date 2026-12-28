<?php

namespace App\Services;

use App\Models\LotWorkingHour;
use App\Models\ParkingLot;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Otopark calisma saatleri (haftalik). Varsayilan 7/24 aciktir.
 *
 * Saatler Turkiye saatine gore tanimlanir; karsilastirmalar mutlak zamanla (UTC) yapilir.
 * Bir gun "24 saat acik", "saat araligi" veya "kapali" olabilir. Gece yarisinda biten ve baslayan
 * araliklar (ornegin 18:00-00:00 ve ertesi gun 00:00-06:00) tek kesintisiz acik aralikta birlesir.
 *
 * Bir zaman araligi ancak TEK bir acik aralik tarafindan tamamen kapsaniyorsa "calisma saatleri icindedir".
 * Cok uzun araliklarda (420 gunden fazla) hesap yapilmaz ve kapali sayilir.
 */
class WorkingHoursService
{
    public const TIMEZONE = 'Europe/Istanbul';

    public const MODE_ALWAYS = 'always';

    public const MODE_CUSTOM = 'custom';

    public const OPEN_24H = 'open_24h';

    public const HOURS = 'hours';

    public const CLOSED = 'closed';

    private const MAX_SPAN_DAYS = 420;

    /** @return array{mode: string, days: array} */
    public static function alwaysOpen(): array
    {
        return ['mode' => self::MODE_ALWAYS, 'days' => []];
    }

    public static function minutesToTime(?int $minute): ?string
    {
        if ($minute === null) {
            return null;
        }

        $minute %= 1440;

        return sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
    }

    public static function timeToMinutes(?string $time): ?int
    {
        if ($time === null || ! preg_match('/^(\d{1,2}):(\d{2})$/', trim($time), $m)) {
            return null;
        }

        return ((int) $m[1]) * 60 + (int) $m[2];
    }

    /**
     * Otoparkin kayitli programi. Gun basina: ['status' => ..., 'opens' => ?int, 'closes' => ?int] (dakika).
     * Ozel modda eksik bir gun kapali sayilir.
     *
     * @return array{mode: string, days: array<int, array{status: string, opens: ?int, closes: ?int}>}
     */
    public function scheduleFor(ParkingLot $lot): array
    {
        if ($lot->working_hours_mode !== self::MODE_CUSTOM) {
            return self::alwaysOpen();
        }

        $rows = LotWorkingHour::withoutGlobalScopes()->where('parking_lot_id', $lot->id)->get()->keyBy('weekday');
        $days = [];

        for ($weekday = 1; $weekday <= 7; $weekday++) {
            $row = $rows->get($weekday);

            $days[$weekday] = $row === null
                ? ['status' => self::CLOSED, 'opens' => null, 'closes' => null]
                : ['status' => $row->status, 'opens' => $row->opens_minute, 'closes' => $row->closes_minute];
        }

        return ['mode' => self::MODE_CUSTOM, 'days' => $days];
    }

    /** [baslangic, bitis) araligi TEK bir acik aralik tarafindan tamamen kapsaniyor mu? */
    public function isOpenDuring(ParkingLot|array $source, CarbonInterface $start, CarbonInterface $end): bool
    {
        $schedule = $this->resolve($source);

        if (! $this->isCustom($schedule)) {
            return true;
        }

        foreach ($this->intervals($schedule, $start, $end) as [$from, $to]) {
            if ($from->lte($start) && $to->gte($end)) {
                return true;
            }
        }

        return false;
    }

    public function isOpenAt(ParkingLot|array $source, CarbonInterface $at): bool
    {
        $schedule = $this->resolve($source);

        if (! $this->isCustom($schedule)) {
            return true;
        }

        $at = $this->utc($at);

        foreach ($this->intervals($schedule, $at, $at->addMinute()) as [$from, $to]) {
            if ($from->lte($at) && $to->gt($at)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Verilen andan itibaren kesintisiz acik kalinan son ani. 7/24 otoparkta null (sinirsiz).
     * O an kapaliysa verilen ani aynen doner (uzatma payi yok).
     */
    public function openUntil(ParkingLot|array $source, CarbonInterface $at): ?CarbonImmutable
    {
        $schedule = $this->resolve($source);

        if (! $this->isCustom($schedule)) {
            return null;
        }

        $at = $this->utc($at);

        foreach ($this->intervals($schedule, $at, $at->addDays(8)) as [$from, $to]) {
            if ($from->lte($at) && $to->gt($at)) {
                return $to;
            }
        }

        return $at;
    }

    /**
     * Su an acik mi ve bir sonraki degisiklik (kapanis veya acilis) ne zaman?
     *
     * @return array{open_now: bool, changes_at: ?CarbonImmutable}
     */
    public function state(ParkingLot|array $source, ?CarbonInterface $at = null): array
    {
        $schedule = $this->resolve($source);
        $at = $this->utc($at ?? now());

        if (! $this->isCustom($schedule)) {
            return ['open_now' => true, 'changes_at' => null];
        }

        $intervals = $this->intervals($schedule, $at, $at->addDays(9));

        foreach ($intervals as [$from, $to]) {
            if ($from->lte($at) && $to->gt($at)) {
                return ['open_now' => true, 'changes_at' => $to->setTimezone('UTC')];
            }
        }

        foreach ($intervals as [$from]) {
            if ($from->gt($at)) {
                return ['open_now' => false, 'changes_at' => $from->setTimezone('UTC')];
            }
        }

        return ['open_now' => false, 'changes_at' => null];
    }

    /** API ciktisi: otopark kaynagina eklenir. */
    public function present(ParkingLot $lot): array
    {
        $schedule = $this->scheduleFor($lot);
        $state = $this->state($schedule);

        $days = [];

        if ($this->isCustom($schedule)) {
            foreach ($schedule['days'] as $weekday => $day) {
                $days[] = [
                    'weekday' => $weekday,
                    'status' => $day['status'],
                    'opens_at' => $day['status'] === self::HOURS ? self::minutesToTime($day['opens']) : null,
                    'closes_at' => $day['status'] === self::HOURS ? self::minutesToTime($day['closes']) : null,
                ];
            }
        }

        return [
            'mode' => $schedule['mode'],
            'timezone' => self::TIMEZONE,
            'days' => $days,
            'open_now' => $state['open_now'],
            'changes_at' => $state['changes_at']?->toIso8601String(),
        ];
    }

    /** Arac girisi icin: otopark su an calisma saatleri disindaysa 409 outside_hours. */
    public function assertOpenNow(ParkingLot $lot): void
    {
        if ($this->isOpenAt($lot, now())) {
            return;
        }

        $state = $this->state($lot);

        throw new HttpResponseException(response()->json([
            'message' => 'Otopark su an calisma saatleri disinda.',
            'code' => 'outside_hours',
            'opens_at' => $state['changes_at']?->toIso8601String(),
        ], 409));
    }

    /**
     * [from, to] ile kesisen, birlestirilmis acik araliklar (kirpilmamis). Ozel modda kullanilir.
     *
     * @return array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    public function intervals(array $schedule, CarbonInterface $from, CarbonInterface $to): array
    {
        $from = $this->utc($from);
        $to = $this->utc($to);

        if (! $this->isCustom($schedule)) {
            return [[$from, $to]];
        }

        if ($from->diffInDays($to, true) > self::MAX_SPAN_DAYS) {
            return [];
        }

        // Onceki gunun gece yarisina uzanan araligi da yakalamak icin bir gun geriden baslanir.
        $day = $from->setTimezone(self::TIMEZONE)->startOfDay()->subDay();
        $last = $to->setTimezone(self::TIMEZONE)->startOfDay()->addDay();
        $merged = [];

        for (; $day->lte($last); $day = $day->addDay()) {
            $config = $schedule['days'][$day->dayOfWeekIso] ?? null;

            $window = match ($config['status'] ?? self::CLOSED) {
                self::OPEN_24H => [0, 1440],
                self::HOURS => [(int) $config['opens'], (int) $config['closes']],
                default => null,
            };

            if ($window === null) {
                continue;
            }

            $start = $this->at($day, $window[0]);
            $end = $this->at($day, $window[1]);

            if ($end->lte($start)) {
                continue;
            }

            $index = count($merged) - 1;

            if ($index >= 0 && $merged[$index][1]->gte($start)) {
                if ($end->gt($merged[$index][1])) {
                    $merged[$index][1] = $end;
                }
            } else {
                $merged[] = [$start, $end];
            }
        }

        return array_values(array_filter(
            $merged,
            fn (array $interval) => $interval[1]->gt($from) && $interval[0]->lt($to)
        ));
    }

    private function resolve(ParkingLot|array $source): array
    {
        return is_array($source) ? $source : $this->scheduleFor($source);
    }

    private function isCustom(array $schedule): bool
    {
        return ($schedule['mode'] ?? self::MODE_ALWAYS) === self::MODE_CUSTOM;
    }

    private function utc(CarbonInterface $time): CarbonImmutable
    {
        return CarbonImmutable::instance($time)->setTimezone('UTC');
    }

    private function at(CarbonImmutable $day, int $minute): CarbonImmutable
    {
        return $minute >= 1440
            ? $day->addDay()->startOfDay()
            : $day->setTime(intdiv($minute, 60), $minute % 60);
    }
}
