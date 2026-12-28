<?php

namespace App\Enums;

use Carbon\CarbonInterface;

enum SubscriptionPeriod: string
{
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';

    public function endFrom(CarbonInterface $start): CarbonInterface
    {
        return match ($this) {
            self::Day => $start->copy()->addDay(),
            self::Week => $start->copy()->addWeek(),
            self::Month => $start->copy()->addMonthNoOverflow(),
        };
    }

    /** Tarifedeki abonelik fiyati sutunu. */
    public function priceColumn(): string
    {
        return match ($this) {
            self::Day => 'subscription_daily_kurus',
            self::Week => 'subscription_weekly_kurus',
            self::Month => 'subscription_monthly_kurus',
        };
    }
}
