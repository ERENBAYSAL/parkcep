<?php

namespace Tests\Feature\Performance;

use App\Models\Tariff;
use App\Services\TariffService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsReports;
use Tests\TestCase;

class TariffCacheTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSubscriptionWorld('general');
    }

    public function test_repeated_lookups_for_one_lot_hit_the_database_once(): void
    {
        $service = app(TariffService::class);
        $now = now();

        Cache::forget('tariffs:lot:'.$this->lot->id);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $first = $service->effectiveAt($this->lot->id, $now);

        for ($i = 0; $i < 10; $i++) {
            $again = $service->effectiveAt($this->lot->id, $now);
            $this->assertSame($first?->id, $again?->id);
        }

        $tariffQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from `tariffs`'))->count();

        DB::disableQueryLog();

        $this->assertNotNull($first, 'Dünya kurulumunda tarife olmalı.');
        $this->assertSame(1, $tariffQueries, '11 aramada tarife tablosu yalnızca bir kez okunmalı.');
    }

    public function test_a_new_tariff_version_clears_the_cache_immediately(): void
    {
        $service = app(TariffService::class);
        $key = 'tariffs:lot:'.$this->lot->id;

        $service->effectiveAt($this->lot->id, now());
        $this->assertTrue(Cache::has($key));

        $copy = Tariff::withoutGlobalScopes()->where('parking_lot_id', $this->lot->id)->firstOrFail()->replicate();
        $copy->save();

        $this->assertFalse(Cache::has($key), 'Yeni tarife sürümü eklenince önbellek silinmeli.');
        $this->assertNotNull($service->effectiveAt($this->lot->id, now()));
    }

    public function test_the_version_in_effect_at_the_asked_time_is_still_chosen(): void
    {
        $service = app(TariffService::class);

        // Çok eski bir anda henüz tarife yoktur; şimdi ise vardır.
        $this->assertNull($service->effectiveAt($this->lot->id, now()->subYears(20)));
        $this->assertNotNull($service->effectiveAt($this->lot->id, now()->addDay()));
    }
}
