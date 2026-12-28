<?php

namespace App\Services\Reports;

use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Rezervasyonlar: secilen tarih araliginda BASLAYAN rezervasyonlar. Onaylanmamis kilitler (held) ve
 * suresi dolmus kilitler (expired) rezervasyon sayilmaz. Musterinin e-postasi raporda yer almaz.
 */
class ReservationsReport extends BaseReport
{
    public function key(): string
    {
        return 'reservations';
    }

    public function title(): string
    {
        return 'Rezervasyon Raporu';
    }

    public function access(): string
    {
        return self::ACCESS_OPERATIONS;
    }

    public function statuses(): array
    {
        return array_keys(self::RESERVATION_STATUS);
    }

    public function columns(): array
    {
        return [
            self::col('starts_at', 'Başlangıç', 'datetime'),
            self::col('ends_at', 'Bitiş', 'datetime'),
            self::col('lot', 'Otopark'),
            self::col('spot', 'Park yeri'),
            self::col('plate', 'Plaka', 'plate'),
            self::col('customer', 'Müşteri'),
            self::col('status', 'Durum', 'enum', self::RESERVATION_STATUS),
            self::col('cancelled_at', 'İptal zamanı', 'datetime'),
        ];
    }

    public function summaryFields(): array
    {
        return [
            self::col('total', 'Toplam rezervasyon', 'int'),
            self::col('confirmed', 'Onaylı (devam eden/bekleyen)', 'int'),
            self::col('in_progress', 'Araç içeride', 'int'),
            self::col('completed', 'Tamamlanan', 'int'),
            self::col('cancelled', 'İptal edilen', 'int'),
            self::col('no_show', 'Gelmedi', 'int'),
        ];
    }

    public function query(ReportFilters $f): QueryBuilder
    {
        return $this->base($f)
            ->select('r.starts_at', 'r.ends_at', 'l.name as lot', 's.code as spot', 'r.plate', 'u.name as customer', 'r.status', 'r.cancelled_at')
            ->orderByDesc('r.starts_at')
            ->orderByDesc('r.id');
    }

    public function summary(ReportFilters $f): array
    {
        $counts = $this->base($f)
            ->selectRaw('r.status, count(*) as c')
            ->groupBy('r.status')
            ->pluck('c', 'status');

        $count = fn (string $status) => (int) ($counts[$status] ?? 0);

        return [
            'total' => (int) $counts->sum(),
            'confirmed' => $count('confirmed'),
            'in_progress' => $count('in_progress'),
            'completed' => $count('completed'),
            'cancelled' => $count('cancelled'),
            'no_show' => $count('no_show'),
        ];
    }

    private function base(ReportFilters $f): QueryBuilder
    {
        $query = DB::table('reservations as r')
            ->join('parking_lots as l', 'l.id', '=', 'r.parking_lot_id')
            ->join('parking_spots as s', 's.id', '=', 'r.parking_spot_id')
            ->join('users as u', 'u.id', '=', 'r.user_id')
            ->where('r.business_id', $f->businessId)
            ->whereIn('r.parking_lot_id', $f->lotIds)
            ->whereIn('r.status', array_keys(self::RESERVATION_STATUS));

        $this->between($query, 'r.starts_at', $f);

        if ($f->status !== null) {
            $query->where('r.status', $f->status);
        }

        return $query;
    }
}
