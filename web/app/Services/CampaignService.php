<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\ParkingLot;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Kampanya kuralları.
 *
 *  - Kampanya, aracın GİRİŞ anına göre belirlenir ve koşulları işleme kopyalanır (tarife gibi).
 *  - Kampanyalar birleşmez; çıkışta koşulu sağlayanlar içinden en çok indirim sağlayan tek kampanya uygulanır.
 *  - İndirim ücreti sıfırın altına düşürmez. Abonelikli işlemlere kampanya uygulanmaz.
 */
class CampaignService
{
    public const TIMEZONE = 'Europe/Istanbul';

    /**
     * Verilen anda bu otoparkta geçerli kampanyaların kopyası.
     *
     * @param  ?string  $source  reservation | walk_in; null ise hedef kitleye bakılmaz (tanıtım listesi)
     * @return list<array{id: int, name: string, type: string, value: int, min_minutes: int}>
     */
    public function offersAt(int $lotId, CarbonInterface $at, ?string $source): array
    {
        $weekday = $at->copy()->setTimezone(self::TIMEZONE)->dayOfWeekIso;

        return collect($this->rows($lotId))
            ->filter(fn (array $row) => $at->getTimestamp() >= $row['from']
                && $at->getTimestamp() < $row['until']
                && ($row['weekdays'] === [] || in_array($weekday, $row['weekdays'], true))
                && ($source === null || in_array($row['audience'], ['all', $source], true)))
            ->map(fn (array $row) => collect($row)->only(['id', 'name', 'type', 'value', 'min_minutes'])->all())
            ->values()
            ->all();
    }

    /**
     * FeeCalculator çıktısına en avantajlı kampanyayı uygular: total_kurus indirimli tutar olur, "campaign" ayrıntısı eklenir.
     *
     * @param  ?list<array>  $offers
     */
    public function apply(array $calc, ?array $offers): array
    {
        $gross = (int) $calc['total_kurus'];
        $best = null;

        foreach ($offers ?? [] as $offer) {
            if ($gross <= 0 || $calc['duration_seconds'] < $offer['min_minutes'] * 60) {
                continue;
            }

            // Yüzde indirimi en yakın kuruşa yuvarlanır (yarım kuruş yukarı).
            $discount = min($gross, $offer['type'] === Campaign::PERCENT
                ? intdiv($gross * $offer['value'] + 50, 100)
                : $offer['value']);

            if ($discount > ($best['discount_kurus'] ?? 0)) {
                $best = [
                    'id' => $offer['id'],
                    'name' => $offer['name'],
                    'label' => Campaign::discountLabel($offer['type'], $offer['value']),
                    'gross_kurus' => $gross,
                    'discount_kurus' => $discount,
                ];
            }
        }

        if ($best !== null) {
            $calc['total_kurus'] = $gross - $best['discount_kurus'];
            $calc['campaign'] = $best;
        }

        return $calc;
    }

    /** Ücret ayrıntısındaki kampanyanın ekran/fiş biçimi. */
    public static function present(?array $breakdown): ?array
    {
        $campaign = $breakdown['campaign'] ?? null;

        return $campaign === null ? null : [
            'id' => $campaign['id'],
            'name' => $campaign['name'],
            'label' => $campaign['label'],
            'gross_kurus' => $campaign['gross_kurus'],
            'gross_formatted' => Money::format($campaign['gross_kurus']),
            'discount_kurus' => $campaign['discount_kurus'],
            'discount_formatted' => Money::format($campaign['discount_kurus']),
        ];
    }

    /** İşletmenin kampanyaları değişince çağrılır. */
    public function forget(int $businessId): void
    {
        ParkingLot::withoutGlobalScopes()->where('business_id', $businessId)->pluck('id')
            ->each(fn (int $id) => Cache::forget("campaigns:lot:{$id}"));
    }

    /** Bitmemiş ve durdurulmamış kampanyalar; liste ekranlarında sorguyu teklemek için kısa süre önbellekte tutulur. */
    private function rows(int $lotId): array
    {
        return Cache::remember("campaigns:lot:{$lotId}", 300, function () use ($lotId) {
            $businessId = ParkingLot::withoutGlobalScopes()->whereKey($lotId)->value('business_id');

            return Campaign::withoutGlobalScopes()
                ->where('business_id', $businessId)
                ->whereNull('paused_at')
                ->where('ends_at', '>', Carbon::now())
                ->with(['parkingLots' => fn ($query) => $query->withoutGlobalScopes()->select('parking_lots.id')])
                ->orderBy('id')
                ->get()
                ->filter(fn (Campaign $c) => $c->parkingLots->isEmpty() || $c->parkingLots->contains('id', $lotId))
                ->map(fn (Campaign $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'type' => $c->discount_type,
                    'value' => $c->discount_value,
                    'min_minutes' => $c->min_minutes,
                    'audience' => $c->audience,
                    'weekdays' => $c->weekdays ?? [],
                    'from' => $c->starts_at->getTimestamp(),
                    'until' => $c->ends_at->getTimestamp(),
                ])
                ->values()
                ->all();
        });
    }
}
