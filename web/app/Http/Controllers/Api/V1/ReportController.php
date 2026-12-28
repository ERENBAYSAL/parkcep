<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ParkingLot;
use App\Services\Reports\BaseReport;
use App\Services\Reports\ReportExporter;
use App\Services\Reports\ReportFilters;
use App\Services\Reports\ReportRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Raporlar. Yetki ve otopark sinirlari ekranda ve disa aktarmada AYNIDIR:
 * yonetici isletmenin tum otoparklarini, personel yalnizca atandigi otoparklari gorur.
 */
class ReportController extends Controller
{
    public function __construct(private ReportRegistry $registry, private ReportExporter $exporter) {}

    /** Kullanicinin gorebildigi raporlar. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $reports = collect($this->registry->all())
            ->filter(fn (BaseReport $report) => $report->canView($user))
            ->map(fn (BaseReport $report) => [
                'key' => $report->key(),
                'title' => $report->title(),
                'uses_dates' => $report->usesDates(),
                'statuses' => $report->statuses(),
            ])
            ->values();

        return response()->json(['data' => $reports]);
    }

    public function show(Request $request, string $report): JsonResponse
    {
        [$definition, $filters] = $this->prepare($request, $report);

        $page = $definition->page($filters, (int) $request->input('per_page', 50));

        return response()->json([
            'report' => [
                'key' => $definition->key(),
                'title' => $definition->title(),
                'uses_dates' => $definition->usesDates(),
            ],
            'filters' => $this->describe($definition, $filters),
            'columns' => $definition->columns(),
            'summary_fields' => $definition->summaryFields(),
            'summary' => $definition->summary($filters),
            'data' => $page['rows'],
            'meta' => [
                'total' => $page['total'],
                'current_page' => $page['current_page'],
                'last_page' => $page['last_page'],
                'per_page' => $page['per_page'],
            ],
        ]);
    }

    public function export(Request $request, string $report): mixed
    {
        [$definition, $filters] = $this->prepare($request, $report);

        $format = $request->validate(['format' => ['required', 'in:csv,pdf,xlsx']])['format'];

        $cap = in_array($format, ['csv', 'xlsx'], true)
            ? (int) config('park.reports.csv_rows', 50000)
            : (int) config('park.reports.pdf_rows', 2000);

        $rows = $definition->all($filters, $cap);

        if (count($rows) > $cap) {
            return response()->json([
                'message' => "Bu filtrelerle sonuç çok büyük (en fazla {$cap} satır). Tarih aralığını veya otoparkı daraltın."
                    .($format === 'pdf' ? ' Daha büyük listeler için CSV kullanın.' : ''),
                'code' => 'export_too_large',
                'limit' => $cap,
            ], 422);
        }

        $user = $request->user();

        AuditLog::record('report.exported', null, [
            'report' => $definition->key(),
            'format' => $format,
            'rows' => count($rows),
            'date_from' => $definition->usesDates() ? $filters->fromDate : null,
            'date_to' => $definition->usesDates() ? $filters->toDate : null,
            'parking_lot_ids' => $filters->lotIds,
            'status' => $filters->status,
        ], $user->business_id, $user);

        $names = DB::table('parking_lots')->whereIn('id', $filters->lotIds)->orderBy('name')->pluck('name')->all();

        $meta = [
            'file_suffix' => $definition->usesDates()
                ? $filters->fromDate.'_'.$filters->toDate
                : now()->setTimezone(ReportFilters::TIMEZONE)->format('Y-m-d'),
            'lots_text' => $names === [] ? '-' : (count($names) > 4 ? count($names).' otopark' : implode(', ', $names)),
            'period_text' => $definition->usesDates()
                ? CarbonImmutable::parse($filters->fromDate)->format('d.m.Y').' - '.CarbonImmutable::parse($filters->toDate)->format('d.m.Y')
                : null,
            'status' => $filters->status,
            'generated_at' => now()->setTimezone(ReportFilters::TIMEZONE)->format('d.m.Y H:i'),
        ];

        if ($format === 'xlsx') {
            return $this->exporter->xlsx($definition, $rows, $meta);
        }

        return $format === 'csv'
            ? $this->exporter->csv($definition, $rows, $meta)
            : $this->exporter->pdf($definition, $rows, $definition->summary($filters), $meta);
    }

    /** @return array{0: BaseReport, 1: ReportFilters} */
    private function prepare(Request $request, string $key): array
    {
        $definition = $this->registry->find($key);

        abort_if($definition === null, 404, 'Rapor bulunamadi.');

        $user = $request->user();

        abort_unless($definition->canView($user), 403, 'Bu raporu görüntüleme yetkiniz yok.');

        $data = $request->validate([
            'parking_lot_id' => ['sometimes', 'nullable', 'integer'],
            'date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', 'nullable', Rule::in($definition->statuses())],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:200'],
        ]);

        // Gorulebilir otoparklar: yonetici -> isletmenin hepsi, personel -> atandiklari.
        $allowed = $user->isBusinessAdmin()
            ? ParkingLot::query()->pluck('id')
            : $user->assignedParkingLots()->pluck('parking_lots.id');

        $allowed = $allowed->map(fn ($id) => (int) $id)->all();

        $lotIds = $allowed;
        $requested = null;

        if (! empty($data['parking_lot_id'])) {
            $lot = ParkingLot::find((int) $data['parking_lot_id']);

            abort_if($lot === null, 404, 'Otopark bulunamadi.');
            abort_unless(in_array((int) $lot->id, $allowed, true), 403, 'Bu otoparka erisim yetkiniz yok.');

            $requested = (int) $lot->id;
            $lotIds = [$requested];
        }

        $zone = ReportFilters::TIMEZONE;
        $toDate = $data['date_to'] ?? now()->setTimezone($zone)->toDateString();
        $fromDate = $data['date_from'] ?? CarbonImmutable::parse($toDate, $zone)->subDays(29)->toDateString();

        if ($fromDate > $toDate) {
            throw ValidationException::withMessages(['date_to' => ['Bitis tarihi baslangic tarihinden once olamaz.']]);
        }

        $days = (int) CarbonImmutable::parse($fromDate, $zone)->diffInDays(CarbonImmutable::parse($toDate, $zone)) + 1;

        if ($days > ReportFilters::MAX_DAYS) {
            throw ValidationException::withMessages([
                'date_from' => ['Tarih araligi en fazla '.ReportFilters::MAX_DAYS.' gun olabilir.'],
            ]);
        }

        return [
            $definition,
            new ReportFilters((int) $user->business_id, $lotIds, $requested, $fromDate, $toDate, $data['status'] ?? null),
        ];
    }

    private function describe(BaseReport $definition, ReportFilters $filters): array
    {
        return [
            'parking_lots' => DB::table('parking_lots')
                ->whereIn('id', $filters->lotIds)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn ($lot) => ['id' => (int) $lot->id, 'name' => $lot->name])
                ->all(),
            'date_from' => $definition->usesDates() ? $filters->fromDate : null,
            'date_to' => $definition->usesDates() ? $filters->toDate : null,
            'status' => $filters->status,
            'timezone' => ReportFilters::TIMEZONE,
            'as_of' => now()->toIso8601String(),
        ];
    }
}
