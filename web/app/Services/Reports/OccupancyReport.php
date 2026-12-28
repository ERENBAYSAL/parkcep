<?php

namespace App\Services\Reports;

use App\Services\OccupancyService;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Doluluk: anlik goruntu (tarih araligi kullanmaz). Otopark basina bir satir. */
class OccupancyReport extends BaseReport
{
    public function key(): string
    {
        return 'occupancy';
    }

    public function title(): string
    {
        return 'Doluluk Raporu';
    }

    public function access(): string
    {
        return self::ACCESS_OPERATIONS;
    }

    public function usesDates(): bool
    {
        return false;
    }

    public function columns(): array
    {
        return [
            self::col('lot', 'Otopark'),
            self::col('total', 'Toplam kapasite', 'int'),
            self::col('available', 'Boş', 'int'),
            self::col('reserved', 'Rezerve', 'int'),
            self::col('occupied', 'Dolu', 'int'),
            self::col('out_of_service', 'Hizmet dışı', 'int'),
            self::col('usable', 'Kullanılabilir kapasite', 'int'),
        ];
    }

    public function summaryFields(): array
    {
        return [
            self::col('lots', 'Otopark sayısı', 'int'),
            self::col('total', 'Toplam kapasite', 'int'),
            self::col('available', 'Boş', 'int'),
            self::col('reserved', 'Rezerve', 'int'),
            self::col('occupied', 'Dolu', 'int'),
            self::col('out_of_service', 'Hizmet dışı', 'int'),
            self::col('usable', 'Kullanılabilir kapasite', 'int'),
        ];
    }

    public function query(ReportFilters $f): QueryBuilder
    {
        throw new LogicException('Doluluk raporu anlik goruntudur; satirlar rows() ile uretilir.');
    }

    public function page(ReportFilters $f, int $perPage): array
    {
        $rows = $this->rows($f);

        return [
            'rows' => $rows,
            'total' => count($rows),
            'current_page' => 1,
            'last_page' => 1,
            'per_page' => max(count($rows), 1),
        ];
    }

    public function all(ReportFilters $f, int $cap): array
    {
        return array_slice($this->rows($f), 0, $cap + 1);
    }

    public function summary(ReportFilters $f): array
    {
        $rows = $this->rows($f);
        $sum = fn (string $key) => (int) array_sum(array_column($rows, $key));

        return [
            'lots' => count($rows),
            'total' => $sum('total'),
            'available' => $sum('available'),
            'reserved' => $sum('reserved'),
            'occupied' => $sum('occupied'),
            'out_of_service' => $sum('out_of_service'),
            'usable' => $sum('usable'),
        ];
    }

    private function rows(ReportFilters $f): array
    {
        $lots = DB::table('parking_lots')
            ->where('business_id', $f->businessId)
            ->whereIn('id', $f->lotIds)
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name']);

        $counts = app(OccupancyService::class)->forLots($lots->pluck('id')->map(fn ($id) => (int) $id)->all());

        return $lots->map(fn ($lot) => $this->cast(['lot' => $lot->name] + $counts[(int) $lot->id]))->all();
    }
}
