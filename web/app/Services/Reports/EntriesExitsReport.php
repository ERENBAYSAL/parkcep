<?php

namespace App\Services\Reports;

use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/** Arac giris-cikis: secilen tarih araliginda GIRIS yapmis tum park islemleri (icerideki araclar dahil). */
class EntriesExitsReport extends BaseReport
{
    public function key(): string
    {
        return 'entries-exits';
    }

    public function title(): string
    {
        return 'Araç Giriş-Çıkış Raporu';
    }

    public function access(): string
    {
        return self::ACCESS_OPERATIONS;
    }

    public function statuses(): array
    {
        return ['active', 'completed'];
    }

    public function columns(): array
    {
        return [
            self::col('entry_at', 'Giriş', 'datetime'),
            self::col('exit_at', 'Çıkış', 'datetime'),
            self::col('plate', 'Plaka', 'plate'),
            self::col('lot', 'Otopark'),
            self::col('spot', 'Park yeri'),
            self::col('source', 'Giriş türü', 'enum', [
                'reservation' => 'Rezervasyon',
                'subscription' => 'Abonelik',
                'walk_in' => 'Rezervasyonsuz',
            ]),
            self::col('status', 'Durum', 'enum', ['active' => 'İçeride', 'completed' => 'Tamamlandı']),
            self::col('duration_seconds', 'Süre', 'duration'),
            self::col('fee_kurus', 'Ücret (TL)', 'money'),
        ];
    }

    public function summaryFields(): array
    {
        return [
            self::col('total', 'Toplam işlem', 'int'),
            self::col('completed', 'Tamamlanan', 'int'),
            self::col('active', 'İçerideki', 'int'),
            self::col('fee_kurus', 'Toplam ücret (tamamlananlar)', 'money'),
            self::col('avg_duration_seconds', 'Ortalama süre', 'duration'),
        ];
    }

    public function query(ReportFilters $f): QueryBuilder
    {
        return $this->base($f)
            ->select('ps.entry_at', 'ps.exit_at', 'ps.plate', 'l.name as lot', 's.code as spot', 'ps.status', 'ps.duration_seconds', 'ps.fee_kurus')
            ->selectRaw("CASE WHEN ps.subscription_id IS NOT NULL THEN 'subscription' WHEN ps.reservation_id IS NOT NULL THEN 'reservation' ELSE 'walk_in' END as source")
            ->orderByDesc('ps.entry_at')
            ->orderByDesc('ps.id');
    }

    public function summary(ReportFilters $f): array
    {
        $row = $this->base($f)->selectRaw(
            "count(*) as total,
             coalesce(sum(ps.status = 'completed'), 0) as completed,
             coalesce(sum(ps.status = 'active'), 0) as active,
             coalesce(sum(ps.fee_kurus), 0) as fee_kurus,
             coalesce(round(avg(ps.duration_seconds)), 0) as avg_duration_seconds"
        )->first();

        return [
            'total' => (int) $row->total,
            'completed' => (int) $row->completed,
            'active' => (int) $row->active,
            'fee_kurus' => (int) $row->fee_kurus,
            'avg_duration_seconds' => (int) $row->avg_duration_seconds,
        ];
    }

    private function base(ReportFilters $f): QueryBuilder
    {
        $query = DB::table('parking_sessions as ps')
            ->join('parking_lots as l', 'l.id', '=', 'ps.parking_lot_id')
            ->join('parking_spots as s', 's.id', '=', 'ps.parking_spot_id')
            ->where('ps.business_id', $f->businessId)
            ->whereIn('ps.parking_lot_id', $f->lotIds);

        $this->between($query, 'ps.entry_at', $f);

        if ($f->status !== null) {
            $query->where('ps.status', $f->status);
        }

        return $query;
    }
}
