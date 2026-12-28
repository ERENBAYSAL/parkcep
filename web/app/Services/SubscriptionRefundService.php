<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ParkingLot;
use App\Models\Subscription;
use App\Models\SubscriptionRefund;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Abonelik iptalinde iade karari (uygunluk, tutar, durum). Gercek para hareketi YAPILMAZ: yalnizca kayit tutulur.
 *
 * Kurallar (otopark basina):
 *  - none:          iade yok
 *  - fixed_percent: odenen tutarin %X'i (100 = tam iade)
 *  - prorated:      kullanilmayan sure orani x %X (baslamamis abonelikte sure tamamen kullanilmamis sayilir)
 *
 * Gelir: iptal edilen satis gelirden dusulur (iptal edilen satis kaydi); iadeden arta kalan "kesinti" iptal aninda
 * gelire eklenir. Iadenin kendisi (bekliyor / yapildi) gelir hesabini degistirmez.
 */
class SubscriptionRefundService
{
    public const MODE_NONE = 'none';

    public const MODE_FIXED = 'fixed_percent';

    public const MODE_PRORATED = 'prorated';

    public const MODES = [self::MODE_NONE, self::MODE_FIXED, self::MODE_PRORATED];

    public function settingsFor(ParkingLot $lot): array
    {
        $mode = in_array($lot->subscription_refund_mode, self::MODES, true) ? $lot->subscription_refund_mode : self::MODE_FIXED;
        $percent = $lot->subscription_refund_percent === null ? 100 : (int) $lot->subscription_refund_percent;

        return ['mode' => $mode, 'percent' => max(0, min(100, $percent))];
    }

    /** @return array{mode: string, percent: int, price_kurus: int, refund_kurus: int, retained_kurus: int} */
    public function compute(Subscription $subscription, ParkingLot $lot, CarbonInterface $at): array
    {
        ['mode' => $mode, 'percent' => $percent] = $this->settingsFor($lot);

        $price = max(0, (int) $subscription->price_kurus);

        $refund = match ($mode) {
            self::MODE_NONE => 0,
            self::MODE_PRORATED => $this->prorated($subscription, $price, $percent, $at),
            default => $this->percentOf($price, $percent),
        };

        $refund = max(0, min($price, $refund));

        return [
            'mode' => $mode,
            'percent' => $percent,
            'price_kurus' => $price,
            'refund_kurus' => $refund,
            'retained_kurus' => $price - $refund,
        ];
    }

    /** API ciktisi icin bicimli alanlar. */
    public function present(array $calc): array
    {
        return $calc + [
            'eligible' => $calc['refund_kurus'] > 0,
            'price_formatted' => Money::format($calc['price_kurus']),
            'refund_formatted' => Money::format($calc['refund_kurus']),
            'retained_formatted' => Money::format($calc['retained_kurus']),
        ];
    }

    /** Iptal islemiyle ayni transaction icinde cagrilir (abonelik iptal edilmis olmalidir). */
    public function recordForCancellation(Subscription $subscription, User $admin): SubscriptionRefund
    {
        $lot = ParkingLot::withoutGlobalScopes()->findOrFail($subscription->parking_lot_id);
        $calc = $this->compute($subscription, $lot, $subscription->cancelled_at ?? now());

        return SubscriptionRefund::forceCreate([
            'business_id' => $subscription->business_id,
            'parking_lot_id' => $subscription->parking_lot_id,
            'subscription_id' => $subscription->id,
            'mode' => $calc['mode'],
            'percent' => $calc['percent'],
            'price_kurus' => $calc['price_kurus'],
            'refund_kurus' => $calc['refund_kurus'],
            'retained_kurus' => $calc['retained_kurus'],
            'sale_method' => $subscription->payment_method->value,
            'status' => $calc['refund_kurus'] > 0 ? SubscriptionRefund::STATUS_PENDING : SubscriptionRefund::STATUS_NOT_ELIGIBLE,
            'created_by_id' => $admin->id,
        ]);
    }

    /** Bekleyen iadeyi "yapildi" olarak isaretler (yontem ve not kaydedilir; para hareketi yapilmaz). */
    public function complete(User $admin, SubscriptionRefund $refund, string $method, ?string $note): SubscriptionRefund
    {
        $result = DB::transaction(function () use ($admin, $refund, $method, $note) {
            $fresh = SubscriptionRefund::withoutGlobalScopes()->lockForUpdate()->find($refund->id);

            if ($fresh === null || $fresh->status !== SubscriptionRefund::STATUS_PENDING) {
                throw new HttpResponseException(response()->json([
                    'message' => 'Bu iade kaydi beklemede degil.',
                    'code' => 'refund_not_pending',
                ], 409));
            }

            $fresh->forceFill([
                'status' => SubscriptionRefund::STATUS_COMPLETED,
                'completed_method' => $method,
                'completed_at' => now(),
                'completed_by_id' => $admin->id,
                'note' => $note !== null && trim($note) !== '' ? Str::limit(trim($note), 255, '') : null,
            ])->save();

            return $fresh;
        });

        AuditLog::record('subscription.refund_completed', $result, [
            'subscription_id' => $result->subscription_id,
            'refund_kurus' => $result->refund_kurus,
            'method' => $method,
        ], $result->business_id, $admin);

        return $result;
    }

    /** Yuvarlama: yari yukari, tam sayi islemleriyle. */
    private function percentOf(int $amount, int $percent): int
    {
        return intdiv($amount * $percent * 2 + 100, 200);
    }

    private function prorated(Subscription $subscription, int $price, int $percent, CarbonInterface $at): int
    {
        $start = $subscription->starts_at->getTimestamp();
        $end = $subscription->ends_at->getTimestamp();
        $total = max(1, $end - $start);
        $from = max($at->getTimestamp(), $start);
        $unused = max(0, $end - $from);

        $numerator = $price * $percent * $unused;
        $denominator = 100 * $total;

        return intdiv($numerator * 2 + $denominator, $denominator * 2);
    }
}
