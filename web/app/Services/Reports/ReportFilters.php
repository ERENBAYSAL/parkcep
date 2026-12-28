<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;

/** Raporun suzgecleri. Tarihler Turkiye gunune gore verilir, sorgularda UTC'ye cevrilir. */
final class ReportFilters
{
    public const TIMEZONE = 'Europe/Istanbul';

    public const MAX_DAYS = 366;

    /** @param int[] $lotIds Kullanicinin gorebildigi (ve istenirse tek bir) otopark */
    public function __construct(
        public readonly int $businessId,
        public readonly array $lotIds,
        public readonly ?int $requestedLotId,
        public readonly string $fromDate,
        public readonly string $toDate,
        public readonly ?string $status,
    ) {}

    public function fromUtc(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->fromDate, self::TIMEZONE)->startOfDay()->setTimezone('UTC');
    }

    /** Dahil olmayan ust sinir: bitis gununun ertesi gunu 00:00 (Istanbul). */
    public function toUtcExclusive(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->toDate, self::TIMEZONE)->addDay()->startOfDay()->setTimezone('UTC');
    }

    public function fromSql(): string
    {
        return $this->fromUtc()->format('Y-m-d H:i:s');
    }

    public function toSql(): string
    {
        return $this->toUtcExclusive()->format('Y-m-d H:i:s');
    }
}
