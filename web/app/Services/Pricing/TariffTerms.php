<?php

namespace App\Services\Pricing;

use InvalidArgumentException;

/**
 * Bir tarifenin ucret hesabini etkileyen kurallari (degistirilemez deger nesnesi).
 * Park islemi baslarken bu kurallar kayda alinir; hesap her zaman bu nesneyle yapilir.
 */
final class TariffTerms
{
    public const HOURLY = 'hourly';

    public const DAILY = 'daily';

    public const MAX_FREE_MINUTES = 1440;

    private function __construct(
        public readonly string $pricingModel,
        public readonly int $hourlyRateKurus,
        public readonly int $dailyRateKurus,
        public readonly int $freeMinutes,
        public readonly ?int $dailyCapKurus,
    ) {
        if (! in_array($pricingModel, [self::HOURLY, self::DAILY], true)) {
            throw new InvalidArgumentException('Gecersiz tarife modeli.');
        }

        if ($hourlyRateKurus < 0 || $dailyRateKurus < 0 || ($dailyCapKurus !== null && $dailyCapKurus < 0)) {
            throw new InvalidArgumentException('Tutarlar negatif olamaz.');
        }

        if ($freeMinutes < 0 || $freeMinutes > self::MAX_FREE_MINUTES) {
            throw new InvalidArgumentException('Ucretsiz sure 0-'.self::MAX_FREE_MINUTES.' dakika olmali.');
        }
    }

    /** $dailyCapKurus null ise gunluk ust limit devre disidir. */
    public static function hourly(int $hourlyRateKurus, int $freeMinutes = 0, ?int $dailyCapKurus = null): self
    {
        return new self(self::HOURLY, $hourlyRateKurus, 0, $freeMinutes, $dailyCapKurus);
    }

    public static function daily(int $dailyRateKurus, int $freeMinutes = 0): self
    {
        return new self(self::DAILY, 0, $dailyRateKurus, $freeMinutes, null);
    }

    public static function fromArray(array $data): self
    {
        return new self(
            (string) ($data['pricing_model'] ?? ''),
            (int) ($data['hourly_rate_kurus'] ?? 0),
            (int) ($data['daily_rate_kurus'] ?? 0),
            (int) ($data['free_minutes'] ?? 0),
            isset($data['daily_cap_kurus']) ? (int) $data['daily_cap_kurus'] : null,
        );
    }

    public function toArray(): array
    {
        return [
            'pricing_model' => $this->pricingModel,
            'hourly_rate_kurus' => $this->hourlyRateKurus,
            'daily_rate_kurus' => $this->dailyRateKurus,
            'free_minutes' => $this->freeMinutes,
            'daily_cap_kurus' => $this->dailyCapKurus,
        ];
    }
}
