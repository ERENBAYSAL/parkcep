<?php

namespace App\Services\Reports;

use App\Enums\StaffPermission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Rapor tanimi. Ekran (JSON), CSV ve PDF AYNI query()'den beslenir; bu yuzden disa aktarilan veri
 * secilen suzgeclerle ekrandaki sonuclarla tutarlidir.
 *
 * Sutun tipleri: text, plate, int, money (kurus), duration (saniye), datetime (UTC), bool, enum (labels).
 */
abstract class BaseReport
{
    public const ACCESS_ADMIN = 'admin';

    public const ACCESS_REVENUE = 'revenue';

    public const ACCESS_OPERATIONS = 'operations';

    protected const RESERVATION_STATUS = [
        'confirmed' => 'Onaylı',
        'in_progress' => 'Devam ediyor',
        'completed' => 'Tamamlandı',
        'cancelled' => 'İptal edildi',
        'no_show' => 'Gelmedi',
    ];

    protected const PAYMENT_STATUS = [
        'paid' => 'Ödendi',
        'pending' => 'Beklemede',
        'cancelled' => 'İptal edildi',
    ];

    protected const METHOD = ['cash' => 'Nakit', 'card' => 'Kart'];

    abstract public function key(): string;

    abstract public function title(): string;

    abstract public function access(): string;

    /** @return array<int, array{key:string,label:string,type:string,labels?:array}> */
    abstract public function columns(): array;

    /** @return array<int, array{key:string,label:string,type:string}> */
    abstract public function summaryFields(): array;

    abstract public function summary(ReportFilters $f): array;

    abstract public function query(ReportFilters $f): QueryBuilder;

    public function usesDates(): bool
    {
        return true;
    }

    /** Gecerli "status" suzgec degerleri. */
    public function statuses(): array
    {
        return [];
    }

    public function canView(User $user): bool
    {
        return match ($this->access()) {
            self::ACCESS_ADMIN => $user->isBusinessAdmin() && $user->is_active,
            self::ACCESS_REVENUE => $user->hasStaffPermission(StaffPermission::ViewRevenueReports),
            default => $user->hasStaffPermission(StaffPermission::VehicleEntryExit),
        };
    }

    public function page(ReportFilters $f, int $perPage): array
    {
        $paginator = $this->query($f)->paginate($perPage);

        return [
            'rows' => array_map(fn ($row) => $this->cast((array) $row), $paginator->items()),
            'total' => $paginator->total(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
        ];
    }

    /** En fazla $cap + 1 satir (cagiran, sinirin asilip asilmadigini sayidan anlar). */
    public function all(ReportFilters $f, int $cap): array
    {
        return $this->query($f)->limit($cap + 1)->get()
            ->map(fn ($row) => $this->cast((array) $row))
            ->all();
    }

    protected function between(QueryBuilder $query, string $column, ReportFilters $f): QueryBuilder
    {
        return $query->where($column, '>=', $f->fromSql())->where($column, '<', $f->toSql());
    }

    protected static function col(string $key, string $label, string $type = 'text', ?array $labels = null): array
    {
        return array_filter(
            ['key' => $key, 'label' => $label, 'type' => $type, 'labels' => $labels],
            fn ($value) => $value !== null
        );
    }

    protected function cast(array $row): array
    {
        $out = [];

        foreach ($this->columns() as $column) {
            $value = $row[$column['key']] ?? null;

            $out[$column['key']] = match ($column['type']) {
                'int', 'money', 'duration' => $value === null ? null : (int) $value,
                'bool' => (bool) $value,
                'datetime' => $value === null ? null : CarbonImmutable::parse((string) $value, 'UTC')->toIso8601String(),
                default => $value === null ? null : (string) $value,
            };
        }

        return $out;
    }
}
