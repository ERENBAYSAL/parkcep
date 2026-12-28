<?php

namespace App\Services\Reports;

class ReportRegistry
{
    /** @return array<string, BaseReport> */
    public function all(): array
    {
        $reports = [
            new OccupancyReport,
            new RevenueReport,
            new EntriesExitsReport,
            new SubscriptionsReport,
            new StaffActivityReport,
            new ReservationsReport,
        ];

        $keyed = [];

        foreach ($reports as $report) {
            $keyed[$report->key()] = $report;
        }

        return $keyed;
    }

    public function find(string $key): ?BaseReport
    {
        return $this->all()[$key] ?? null;
    }
}
