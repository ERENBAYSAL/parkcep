<?php

namespace App\Services\Reports;

use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Gelir ve odemeler. Satirlar park odeme kayitlari ile abonelik satislarinin birlesimidir.
 *
 * Tarih: odendi -> odeme zamani, beklemede -> olusturulma zamani, iptal -> iptal zamani, abonelik -> tahsilat zamani.
 * Tahsil edilen gelir yalnizca "odendi" kayitlardir; bekleyen ve iptal edilen kayitlar gelire dahil EDILMEZ.
 * Iptal edilen abonelik satislari ayri gosterilir ve tahsilata eklenmez (iade kaydi henuz tutulmuyor).
 * Tamamlanmis islem duzeltmeleri "Duzeltme" satirlari olarak eklenir (isaretli tutar); asil odeme satirlari degismez.
 */
class RevenueReport extends BaseReport
{
    public function key(): string
    {
        return 'revenue';
    }

    public function title(): string
    {
        return 'Gelir ve Ödemeler Raporu';
    }

    public function access(): string
    {
        return self::ACCESS_REVENUE;
    }

    public function statuses(): array
    {
        return array_keys(self::PAYMENT_STATUS);
    }

    public function columns(): array
    {
        return [
            self::col('event_at', 'Tarih', 'datetime'),
            self::col('kind', 'Tür', 'enum', ['parking' => 'Park ücreti', 'subscription' => 'Abonelik', 'adjustment' => 'Düzeltme', 'retained' => 'İptal kesintisi']),
            self::col('lot', 'Otopark'),
            self::col('plate', 'Plaka', 'plate'),
            self::col('method', 'Yöntem', 'enum', self::METHOD),
            self::col('status', 'Durum', 'enum', self::PAYMENT_STATUS),
            self::col('amount_kurus', 'Tutar (TL)', 'money'),
            self::col('recorded_by', 'Kaydeden'),
        ];
    }

    public function summaryFields(): array
    {
        return [
            self::col('collected_kurus', 'Tahsil edilen toplam', 'money'),
            self::col('parking_collected_kurus', 'Park ücreti tahsilatı', 'money'),
            self::col('subscription_collected_kurus', 'Abonelik tahsilatı', 'money'),
            self::col('adjustments_kurus', 'Düzeltmeler (net)', 'money'),
            self::col('cancellation_retained_kurus', 'İptal kesintileri', 'money'),
            self::col('refunds_pending_kurus', 'Bekleyen abonelik iadeleri', 'money'),
            self::col('cash_kurus', 'Nakit', 'money'),
            self::col('card_kurus', 'Kart', 'money'),
            self::col('pending_kurus', 'Bekleyen ödemeler', 'money'),
            self::col('cancelled_payments_kurus', 'İptal edilen ödeme kayıtları', 'money'),
            self::col('cancelled_subscription_sales_kurus', 'İptal edilen abonelik satışları', 'money'),
        ];
    }

    public function query(ReportFilters $f): QueryBuilder
    {
        $query = DB::query()->fromSub($this->union($f), 'r')->select('r.*');

        if ($f->status !== null) {
            $query->where('r.status', $f->status);
        }

        return $query->orderByDesc('r.event_at')->orderByDesc('r.record_id')->orderBy('r.kind');
    }

    public function summary(ReportFilters $f): array
    {
        $rows = DB::query()->fromSub($this->union($f), 'r')
            ->selectRaw('kind, status, method, count(*) as c, coalesce(sum(amount_kurus), 0) as total')
            ->groupBy('kind', 'status', 'method')
            ->get();

        $sum = fn (?string $kind, ?string $status, ?string $method = null): int => (int) $rows
            ->filter(fn ($r) => ($kind === null || $r->kind === $kind)
                && ($status === null || $r->status === $status)
                && ($method === null || $r->method === $method))
            ->sum(fn ($r) => (int) $r->total);

        $parking = $sum('parking', 'paid');
        $subscription = $sum('subscription', 'paid');
        $adjustments = $sum('adjustment', 'paid');
        $retained = $sum('retained', 'paid');

        return [
            'collected_kurus' => $parking + $subscription + $adjustments + $retained,
            'parking_collected_kurus' => $parking,
            'subscription_collected_kurus' => $subscription,
            'adjustments_kurus' => $adjustments,
            'cancellation_retained_kurus' => $retained,
            // Henuz yapilmamis iadeler (bilgi): gelir hesabini degistirmez.
            'refunds_pending_kurus' => (int) DB::table('subscription_refunds')
                ->where('business_id', $f->businessId)
                ->whereIn('parking_lot_id', $f->lotIds)
                ->where('status', 'pending')
                ->sum('refund_kurus'),
            'cash_kurus' => $sum(null, 'paid', 'cash'),
            'card_kurus' => $sum(null, 'paid', 'card'),
            'pending_kurus' => $sum('parking', 'pending'),
            'cancelled_payments_kurus' => $sum('parking', 'cancelled'),
            'cancelled_subscription_sales_kurus' => $sum('subscription', 'cancelled'),
        ];
    }

    /** Park odemeleri + abonelik satislari; sutun sirasi iki parcada da AYNI olmalidir. */
    private function union(ReportFilters $f): QueryBuilder
    {
        $from = $f->fromSql();
        $to = $f->toSql();

        $payments = DB::table('payments as p')
            ->join('parking_lots as l', 'l.id', '=', 'p.parking_lot_id')
            ->join('parking_sessions as ps', 'ps.id', '=', 'p.parking_session_id')
            ->leftJoin('users as u', 'u.id', '=', 'p.created_by_id')
            ->where('p.business_id', $f->businessId)
            ->whereIn('p.parking_lot_id', $f->lotIds)
            ->where(function ($q) use ($from, $to) {
                $q->where(fn ($w) => $w->where('p.status', 'paid')->where('p.paid_at', '>=', $from)->where('p.paid_at', '<', $to))
                    ->orWhere(fn ($w) => $w->where('p.status', 'pending')->where('p.created_at', '>=', $from)->where('p.created_at', '<', $to))
                    ->orWhere(fn ($w) => $w->where('p.status', 'cancelled')->where('p.cancelled_at', '>=', $from)->where('p.cancelled_at', '<', $to));
            })
            ->selectRaw("'parking' as kind")
            ->addSelect([
                DB::raw("CASE p.status WHEN 'paid' THEN p.paid_at WHEN 'cancelled' THEN p.cancelled_at ELSE p.created_at END as event_at"),
                'p.id as record_id',
                'l.name as lot',
                'ps.plate as plate',
                'p.method as method',
                'p.status as status',
                'p.amount_kurus as amount_kurus',
                'u.name as recorded_by',
            ]);

        $subscriptions = DB::table('subscriptions as s')
            ->join('parking_lots as l', 'l.id', '=', 's.parking_lot_id')
            ->leftJoin('users as u', 'u.id', '=', 's.created_by_id')
            ->where('s.business_id', $f->businessId)
            ->whereIn('s.parking_lot_id', $f->lotIds)
            ->where('s.paid_at', '>=', $from)
            ->where('s.paid_at', '<', $to)
            ->selectRaw("'subscription' as kind")
            ->addSelect([
                's.paid_at as event_at',
                's.id as record_id',
                'l.name as lot',
                's.plate as plate',
                's.payment_method as method',
                DB::raw("CASE WHEN s.cancelled_at IS NULL THEN 'paid' ELSE 'cancelled' END as status"),
                's.price_kurus as amount_kurus',
                'u.name as recorded_by',
            ]);

        // Duzeltmeler: isaretli tutar (+ ek tahsilat, - iade), olusturulma zamaninda ve "odendi" gibi sayilir.
        $adjustments = DB::table('payment_adjustments as a')
            ->join('parking_lots as l', 'l.id', '=', 'a.parking_lot_id')
            ->join('parking_sessions as ps', 'ps.id', '=', 'a.parking_session_id')
            ->leftJoin('users as u', 'u.id', '=', 'a.created_by_id')
            ->where('a.business_id', $f->businessId)
            ->whereIn('a.parking_lot_id', $f->lotIds)
            ->where('a.created_at', '>=', $from)
            ->where('a.created_at', '<', $to)
            ->selectRaw("'adjustment' as kind")
            ->addSelect([
                'a.created_at as event_at',
                'a.id as record_id',
                'l.name as lot',
                'ps.plate as plate',
                'a.method as method',
                DB::raw("'paid' as status"),
                'a.amount_kurus as amount_kurus',
                'u.name as recorded_by',
            ]);

        // Iptalde iade edilmeyen kisim (kesinti): iptal aninda, satisin odeme yontemiyle gelire eklenir.
        $retained = DB::table('subscription_refunds as r')
            ->join('parking_lots as l', 'l.id', '=', 'r.parking_lot_id')
            ->join('subscriptions as s', 's.id', '=', 'r.subscription_id')
            ->leftJoin('users as u', 'u.id', '=', 'r.created_by_id')
            ->where('r.business_id', $f->businessId)
            ->whereIn('r.parking_lot_id', $f->lotIds)
            ->where('r.retained_kurus', '>', 0)
            ->where('r.created_at', '>=', $from)
            ->where('r.created_at', '<', $to)
            ->selectRaw("'retained' as kind")
            ->addSelect([
                'r.created_at as event_at',
                'r.id as record_id',
                'l.name as lot',
                's.plate as plate',
                'r.sale_method as method',
                DB::raw("'paid' as status"),
                'r.retained_kurus as amount_kurus',
                'u.name as recorded_by',
            ]);

        return $payments->unionAll($subscriptions)->unionAll($adjustments)->unionAll($retained);
    }
}
