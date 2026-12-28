<?php

namespace App\Services\Reports;

use App\Models\Subscription;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Abonelikler: secilen donemle ortusen (baslangic < bitis gunu sonu, bitis >= baslangic gunu) abonelikler.
 * Durum anlik hesaplanir. "Yakinda sona erecek", aktif aboneliklerin bir alt kumesidir.
 */
class SubscriptionsReport extends BaseReport
{
    public function key(): string
    {
        return 'subscriptions';
    }

    public function title(): string
    {
        return 'Abonelik Raporu';
    }

    public function access(): string
    {
        return self::ACCESS_ADMIN;
    }

    public function statuses(): array
    {
        return ['active', 'expiring_soon', 'upcoming', 'expired', 'cancelled'];
    }

    public function columns(): array
    {
        return [
            self::col('lot', 'Otopark'),
            self::col('plate', 'Plaka', 'plate'),
            self::col('customer', 'Müşteri'),
            self::col('period', 'Dönem', 'enum', ['day' => 'Günlük', 'week' => 'Haftalık', 'month' => 'Aylık']),
            self::col('starts_at', 'Başlangıç', 'datetime'),
            self::col('ends_at', 'Bitiş', 'datetime'),
            self::col('status', 'Durum', 'enum', [
                'active' => 'Aktif',
                'upcoming' => 'Başlamadı',
                'expired' => 'Sona erdi',
                'cancelled' => 'İptal edildi',
            ]),
            self::col('expiring_soon', 'Yakında sona erecek', 'bool'),
            self::col('spot', 'Park yeri'),
            self::col('price_kurus', 'Fiyat (TL)', 'money'),
        ];
    }

    public function summaryFields(): array
    {
        return [
            self::col('total', 'Toplam abonelik', 'int'),
            self::col('active', 'Aktif', 'int'),
            self::col('expiring_soon', 'Yakında sona erecek', 'int'),
            self::col('upcoming', 'Başlamamış', 'int'),
            self::col('expired', 'Sona ermiş', 'int'),
            self::col('cancelled', 'İptal edilmiş', 'int'),
        ];
    }

    public function query(ReportFilters $f): QueryBuilder
    {
        [$now, $soon] = $this->instants();

        return $this->base($f)
            ->select('l.name as lot', 's.plate', 'u.name as customer', 's.period', 's.starts_at', 's.ends_at', 'sp.code as spot', 's.price_kurus')
            ->selectRaw(
                "CASE WHEN s.cancelled_at IS NOT NULL THEN 'cancelled' WHEN s.starts_at > ? THEN 'upcoming' WHEN s.ends_at <= ? THEN 'expired' ELSE 'active' END as status",
                [$now, $now]
            )
            ->selectRaw(
                'CASE WHEN s.cancelled_at IS NULL AND s.starts_at <= ? AND s.ends_at > ? AND s.ends_at <= ? THEN 1 ELSE 0 END as expiring_soon',
                [$now, $now, $soon]
            )
            ->orderByDesc('s.starts_at')
            ->orderByDesc('s.id');
    }

    public function summary(ReportFilters $f): array
    {
        [$now, $soon] = $this->instants();

        $count = fn (string $condition) => "coalesce(sum(CASE WHEN {$condition} THEN 1 ELSE 0 END), 0)";

        $row = $this->base($f)->selectRaw(
            'count(*) as total, '
            .$count('s.cancelled_at IS NULL AND s.starts_at <= ? AND s.ends_at > ?').' as active, '
            .$count('s.cancelled_at IS NULL AND s.starts_at <= ? AND s.ends_at > ? AND s.ends_at <= ?').' as expiring_soon, '
            .$count('s.cancelled_at IS NULL AND s.starts_at > ?').' as upcoming, '
            .$count('s.cancelled_at IS NULL AND s.ends_at <= ?').' as expired, '
            .$count('s.cancelled_at IS NOT NULL').' as cancelled',
            [$now, $now, $now, $now, $soon, $now, $now]
        )->first();

        return [
            'total' => (int) $row->total,
            'active' => (int) $row->active,
            'expiring_soon' => (int) $row->expiring_soon,
            'upcoming' => (int) $row->upcoming,
            'expired' => (int) $row->expired,
            'cancelled' => (int) $row->cancelled,
        ];
    }

    private function base(ReportFilters $f): QueryBuilder
    {
        [$now, $soon] = $this->instants();

        $query = DB::table('subscriptions as s')
            ->join('parking_lots as l', 'l.id', '=', 's.parking_lot_id')
            ->join('users as u', 'u.id', '=', 's.user_id')
            ->leftJoin('parking_spots as sp', 'sp.id', '=', 's.parking_spot_id')
            ->where('s.business_id', $f->businessId)
            ->whereIn('s.parking_lot_id', $f->lotIds)
            ->where('s.starts_at', '<', $f->toSql())
            ->where('s.ends_at', '>=', $f->fromSql());

        match ($f->status) {
            'cancelled' => $query->whereNotNull('s.cancelled_at'),
            'upcoming' => $query->whereNull('s.cancelled_at')->where('s.starts_at', '>', $now),
            'expired' => $query->whereNull('s.cancelled_at')->where('s.ends_at', '<=', $now),
            'active' => $query->whereNull('s.cancelled_at')->where('s.starts_at', '<=', $now)->where('s.ends_at', '>', $now),
            'expiring_soon' => $query->whereNull('s.cancelled_at')->where('s.starts_at', '<=', $now)
                ->where('s.ends_at', '>', $now)->where('s.ends_at', '<=', $soon),
            default => null,
        };

        return $query;
    }

    /** @return array{0:string,1:string} */
    private function instants(): array
    {
        return [
            now()->format('Y-m-d H:i:s'),
            now()->addDays(Subscription::EXPIRING_SOON_DAYS)->format('Y-m-d H:i:s'),
        ];
    }
}
