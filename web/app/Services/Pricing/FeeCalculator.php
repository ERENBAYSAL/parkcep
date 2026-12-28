<?php

namespace App\Services\Pricing;

use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Park ucretinin TEK hesaplama noktasi. Saf fonksiyondur: ayni girdi her zaman ayni sonucu verir.
 *
 * Kurallar:
 *  - Tum tutarlar tam sayi kurustur; kayan noktali sayi kullanilmaz.
 *  - Ucret gercek sureye gore saniye hassasiyetiyle hesaplanir, tam saate yuvarlanmaz.
 *    Her donemin ucreti en yakin kurusa yuvarlanir (yarim kurus yukari).
 *  - Saatlik modelde ucretsiz sure, kalisin basindan bir kez dusulur.
 *  - Gunluk ust limit takvim gunune gore degil, giristen itibaren baslayan her 24 saatlik donem icin
 *    ayri uygulanir. Tamamlanmamis son donem yalnizca gecen sureye gore hesaplanir.
 *  - Gunluk modelde baslanan her 24 saatlik donem sabit gunluk ucrettir; sure ucretsiz sure icinde
 *    kaliyorsa ucret sifirdir.
 *
 * Abonelik asimi: asim suresi, yeni bir kalis gibi bu sinifa verilir (ucretsiz sure ve ust limit uygulanir).
 */
class FeeCalculator
{
    public const PERIOD_SECONDS = 86400;

    public const MAX_DURATION_SECONDS = 3660 * 86400;

    /** @return array{total_kurus: int, duration_seconds: int, free_seconds_applied: int, periods: array<int, array>} */
    public function between(TariffTerms $terms, CarbonInterface $entry, CarbonInterface $exit): array
    {
        return $this->calculate($terms, $exit->getTimestamp() - $entry->getTimestamp());
    }

    /** @return array{total_kurus: int, duration_seconds: int, free_seconds_applied: int, periods: array<int, array>} */
    public function calculate(TariffTerms $terms, int $durationSeconds): array
    {
        if ($durationSeconds < 0) {
            throw new InvalidArgumentException('Park suresi negatif olamaz.');
        }

        if ($durationSeconds > self::MAX_DURATION_SECONDS) {
            throw new InvalidArgumentException('Park suresi desteklenen azami sureyi asiyor.');
        }

        return $terms->pricingModel === TariffTerms::DAILY
            ? $this->daily($terms, $durationSeconds)
            : $this->hourly($terms, $durationSeconds);
    }

    private function hourly(TariffTerms $terms, int $duration): array
    {
        $free = $terms->freeMinutes * 60;
        $remaining = $duration;
        $index = 0;
        $total = 0;
        $periods = [];

        while ($remaining > 0) {
            $seconds = min(self::PERIOD_SECONDS, $remaining);
            $freeUsed = $index === 0 ? min($free, $seconds) : 0;
            $billable = $seconds - $freeUsed;

            // En yakin kurus, yarim kurus yukari: floor((oran + 0.5)).
            $raw = intdiv($terms->hourlyRateKurus * $billable + 1800, 3600);
            $charged = $terms->dailyCapKurus !== null ? min($raw, $terms->dailyCapKurus) : $raw;

            $periods[] = [
                'index' => $index,
                'seconds' => $seconds,
                'billable_seconds' => $billable,
                'raw_kurus' => $raw,
                'charged_kurus' => $charged,
                'capped' => $charged < $raw,
            ];

            $total += $charged;
            $remaining -= $seconds;
            $index++;
        }

        return [
            'total_kurus' => $total,
            'duration_seconds' => $duration,
            'free_seconds_applied' => min($free, $duration),
            'periods' => $periods,
        ];
    }

    private function daily(TariffTerms $terms, int $duration): array
    {
        $free = $terms->freeMinutes * 60;

        if ($duration <= $free) {
            return [
                'total_kurus' => 0,
                'duration_seconds' => $duration,
                'free_seconds_applied' => $duration,
                'periods' => [],
            ];
        }

        $count = intdiv($duration + self::PERIOD_SECONDS - 1, self::PERIOD_SECONDS);
        $periods = [];

        for ($i = 0; $i < $count; $i++) {
            $seconds = min(self::PERIOD_SECONDS, $duration - $i * self::PERIOD_SECONDS);

            $periods[] = [
                'index' => $i,
                'seconds' => $seconds,
                'billable_seconds' => $seconds,
                'raw_kurus' => $terms->dailyRateKurus,
                'charged_kurus' => $terms->dailyRateKurus,
                'capped' => false,
            ];
        }

        return [
            'total_kurus' => $count * $terms->dailyRateKurus,
            'duration_seconds' => $duration,
            'free_seconds_applied' => 0,
            'periods' => $periods,
        ];
    }
}
