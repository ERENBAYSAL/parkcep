<?php

namespace App\Services;

use App\Models\Tariff;
use App\Services\Pricing\FeeCalculator;
use App\Support\Money;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

class TariffService
{
    public function __construct(private FeeCalculator $calculator, private CampaignService $campaigns) {}

    /** Verilen anda yururlukte olan tarife surumu (yoksa null). Yetki kontrolu cagiran tarafin isidir. */
    public function effectiveAt(int $lotId, CarbonInterface $at): ?Tariff
    {
        foreach ($this->versions($lotId) as $tariff) {
            // Surumler yeniden eskiye sirali: ilk uygun surum, o anda gecerli olandir.
            $from = Carbon::parse($tariff->getAttributes()['effective_from'], (string) config('app.timezone'));

            if ($from->lessThanOrEqualTo($at)) {
                return $tariff;
            }
        }

        return null;
    }

    /**
     * Bir otoparkin tum tarife surumleri (yeniden eskiye). Surumler degistirilemez oldugu icin 5 dakika onbellekte tutulur;
     * yeni surum eklenince onbellek hemen silinir (AppServiceProvider). Liste cok satirli ekranlarda tarife sorgusunu tekler.
     *
     * @return list<Tariff>
     */
    private function versions(int $lotId): array
    {
        $rows = Cache::remember("tariffs:lot:{$lotId}", 300, fn () => Tariff::withoutGlobalScopes()
            ->where('parking_lot_id', $lotId)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Tariff $tariff) => $tariff->getAttributes())
            ->all());

        return array_map(fn (array $row) => (new Tariff)->newFromBuilder($row), $rows);
    }

    /**
     * Rezervasyon icin TAHMINI ucret: rezervasyon baslangicinda gecerli tarife ve planlanan sure uzerinden.
     * Baglayici degildir; kesin ucret gercek giris ve cikis zamanina gore hesaplanir.
     */
    public function estimate(int $lotId, CarbonInterface $start, CarbonInterface $end): ?array
    {
        $tariff = $this->effectiveAt($lotId, $start);

        if ($tariff === null) {
            return null;
        }

        $seconds = max(0, $end->getTimestamp() - $start->getTimestamp());
        $result = $this->campaigns->apply(
            $this->calculator->calculate($tariff->terms(), $seconds),
            $this->campaigns->offersAt($lotId, $start, 'reservation'),
        );

        return [
            'amount_kurus' => $result['total_kurus'],
            'formatted' => Money::format($result['total_kurus']),
            'currency' => Money::CURRENCY,
            'binding' => false,
            'campaign' => CampaignService::present($result),
            'tariff_id' => $tariff->id,
            'duration_minutes' => intdiv($seconds, 60),
        ];
    }
}
