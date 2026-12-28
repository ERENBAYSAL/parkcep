<?php

namespace App\Services\Reports;

use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Personel faaliyetleri: secilen donemde yapilan giris, cikis ve odeme kayitlari (isletme personeli ve yoneticileri).
 * Hareketi olmayan personel de sifirlarla listelenir. Odemeler olusturan kullaniciya atfedilir.
 */
class StaffActivityReport extends BaseReport
{
    public function key(): string
    {
        return 'staff-activity';
    }

    public function title(): string
    {
        return 'Personel Faaliyetleri Raporu';
    }

    public function access(): string
    {
        return self::ACCESS_ADMIN;
    }

    public function columns(): array
    {
        return [
            self::col('name', 'Personel'),
            self::col('role', 'Rol', 'enum', ['staff' => 'Personel', 'business_admin' => 'Yönetici']),
            self::col('is_active', 'Aktif', 'bool'),
            self::col('entries_count', 'Giriş işlemi', 'int'),
            self::col('exits_count', 'Çıkış işlemi', 'int'),
            self::col('payments_count', 'Alınan ödeme', 'int'),
            self::col('payments_kurus', 'Tahsil edilen (TL)', 'money'),
            self::col('payments_cancelled_count', 'İptal ettiği ödeme', 'int'),
        ];
    }

    public function summaryFields(): array
    {
        return [
            self::col('entries_count', 'Giriş işlemi', 'int'),
            self::col('exits_count', 'Çıkış işlemi', 'int'),
            self::col('payments_count', 'Alınan ödeme', 'int'),
            self::col('payments_kurus', 'Tahsil edilen', 'money'),
            self::col('payments_cancelled_count', 'İptal edilen ödeme', 'int'),
        ];
    }

    public function query(ReportFilters $f): QueryBuilder
    {
        $lots = $f->lotIds;
        $from = $f->fromSql();
        $to = $f->toSql();

        $sessions = fn (string $userColumn, string $timeColumn) => DB::table('parking_sessions as ps')
            ->selectRaw('count(*)')
            ->whereColumn("ps.{$userColumn}", 'u.id')
            ->whereIn('ps.parking_lot_id', $lots)
            ->where("ps.{$timeColumn}", '>=', $from)
            ->where("ps.{$timeColumn}", '<', $to);

        $paid = fn () => DB::table('payments as p')
            ->whereColumn('p.created_by_id', 'u.id')
            ->whereIn('p.parking_lot_id', $lots)
            ->where('p.status', 'paid')
            ->where('p.paid_at', '>=', $from)
            ->where('p.paid_at', '<', $to);

        return DB::table('users as u')
            ->where('u.business_id', $f->businessId)
            ->whereIn('u.role', ['staff', 'business_admin'])
            ->select('u.name', 'u.role', 'u.is_active')
            ->selectSub($sessions('entry_by_id', 'entry_at'), 'entries_count')
            ->selectSub($sessions('exit_by_id', 'exit_at'), 'exits_count')
            ->selectSub($paid()->selectRaw('count(*)'), 'payments_count')
            ->selectSub($paid()->selectRaw('coalesce(sum(p.amount_kurus), 0)'), 'payments_kurus')
            ->selectSub(
                DB::table('payments as pc')
                    ->selectRaw('count(*)')
                    ->whereColumn('pc.cancelled_by_id', 'u.id')
                    ->whereIn('pc.parking_lot_id', $lots)
                    ->where('pc.status', 'cancelled')
                    ->where('pc.cancelled_at', '>=', $from)
                    ->where('pc.cancelled_at', '<', $to),
                'payments_cancelled_count'
            )
            ->orderBy('u.name')
            ->orderBy('u.id');
    }

    public function summary(ReportFilters $f): array
    {
        $rows = $this->query($f)->get();

        $sum = fn (string $key) => (int) $rows->sum(fn ($row) => (int) $row->{$key});

        return [
            'entries_count' => $sum('entries_count'),
            'exits_count' => $sum('exits_count'),
            'payments_count' => $sum('payments_count'),
            'payments_kurus' => $sum('payments_kurus'),
            'payments_cancelled_count' => $sum('payments_cancelled_count'),
        ];
    }
}
