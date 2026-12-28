<?php

namespace Tests\Concerns;

use Illuminate\Testing\TestResponse;

/** Rapor testleri icin ortak yardimcilar. Tarihler Turkiye gunune gore uretilir. */
trait BuildsReports
{
    use BuildsSubscriptions;

    protected function istanbulDate(int $offsetDays = 0): string
    {
        return now()->copy()->setTimezone('Europe/Istanbul')->addDays($offsetDays)->toDateString();
    }

    /** Dun/bugun/yakin gelecegi kapsayan genis aralik (-2 ... +5 gun). */
    protected function wide(array $extra = []): array
    {
        return array_merge(['date_from' => $this->istanbulDate(-2), 'date_to' => $this->istanbulDate(5)], $extra);
    }

    protected function report(string $key, array $params = []): TestResponse
    {
        return $this->getJson('/api/v1/reports/'.$key.($params === [] ? '' : '?'.http_build_query($params)));
    }

    protected function exportReport(string $key, string $format, array $params = []): TestResponse
    {
        return $this->get('/api/v1/reports/'.$key.'/export?'.http_build_query($params + ['format' => $format]));
    }
}
