<?php

namespace App\Services\Reports;

use App\Services\PlateNormalizer;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** CSV (Excel'de acilir) ve PDF uretimi. Hucre bicimleri tek yerde (format) tutulur. */
class ReportExporter
{
    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $meta  file_suffix
     */
    public function csv(BaseReport $report, array $rows, array $meta): StreamedResponse
    {
        $columns = $report->columns();

        return response()->streamDownload(function () use ($columns, $rows) {
            $out = fopen('php://output', 'w');

            // UTF-8 BOM: Excel Turkce karakterleri dogru okusun. Ayirac ";" (Turkce Excel varsayilani).
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn ($column) => $column['label'], $columns), ';', '"', '');

            foreach ($rows as $row) {
                fputcsv(
                    $out,
                    array_map(fn ($column) => $this->csvCell($column, $row[$column['key']] ?? null), $columns),
                    ';',
                    '"',
                    ''
                );
            }

            fclose($out);
        }, $this->filename($report, $meta, 'csv'), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $summary
     * @param  array<string, mixed>  $meta  file_suffix, lots_text, period_text, status, generated_at
     */
    public function pdf(BaseReport $report, array $rows, array $summary, array $meta): Response
    {
        $columns = $report->columns();

        $pairs = ['Rapor' => $report->title(), 'Otopark' => $meta['lots_text']];

        if (! empty($meta['period_text'])) {
            $pairs['Dönem'] = $meta['period_text'];
        }

        if (! empty($meta['status'])) {
            $pairs['Durum filtresi'] = $meta['status'];
        }

        $pairs['Oluşturulma'] = $meta['generated_at'];
        $pairs['Kayıt sayısı'] = (string) count($rows);

        $summaryPairs = [];

        foreach ($report->summaryFields() as $field) {
            $summaryPairs[$field['label']] = $this->format($field, $summary[$field['key']] ?? null, 'pdf');
        }

        $html = view('reports.pdf', [
            'title' => $report->title(),
            'meta' => $pairs,
            'summary' => $summaryPairs,
            'columns' => array_map(fn ($column) => [
                'label' => $column['label'],
                'right' => in_array($column['type'], ['int', 'money', 'duration'], true),
            ], $columns),
            'rows' => array_map(
                fn ($row) => array_map(fn ($column) => $this->format($column, $row[$column['key']] ?? null, 'pdf'), $columns),
                $rows
            ),
        ])->render();

        $tempDir = storage_path('app/dompdf');
        File::ensureDirectoryExists($tempDir);

        $options = new Options;
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('tempDir', $tempDir);

        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->filename($report, $meta, 'pdf').'"',
        ]);
    }

    /**
     * Excel (.xlsx): tutar ve sayılar gerçek sayı hücresidir, başlık satırı sabittir, metin hücreleri formül olmaz.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $meta  file_suffix
     */
    public function xlsx(BaseReport $report, array $rows, array $meta): BinaryFileResponse
    {
        $columns = $report->columns();

        $kinds = array_map(fn ($column) => [
            'label' => $column['label'],
            'kind' => match ($column['type']) {
                'money' => 'money',
                'int' => 'int',
                default => 'text',
            },
        ], $columns);

        $lines = (function () use ($columns, $rows) {
            foreach ($rows as $row) {
                yield array_map(function ($column) use ($row) {
                    $value = $row[$column['key']] ?? null;

                    return in_array($column['type'], ['money', 'int'], true) ? $value : $this->format($column, $value, 'csv');
                }, $columns);
            }
        })();

        $path = tempnam(sys_get_temp_dir(), 'rapor-');
        @unlink($path);

        (new XlsxWriter)->write($path, $report->title(), $kinds, $lines);

        return response()->download(
            $path,
            $this->filename($report, $meta, 'xlsx'),
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        )->deleteFileAfterSend(true);
    }

    public function format(array $column, mixed $value, string $target): string
    {
        if ($value === null) {
            return '';
        }

        return match ($column['type']) {
            'money' => $target === 'pdf' ? Money::formatSigned((int) $value) : $this->plainMoney((int) $value),
            'duration' => $this->duration((int) $value),
            'datetime' => CarbonImmutable::parse((string) $value)->setTimezone(ReportFilters::TIMEZONE)->format('d.m.Y H:i'),
            'bool' => $value ? 'Evet' : 'Hayır',
            'plate' => PlateNormalizer::format((string) $value),
            'enum' => (string) (($column['labels'] ?? [])[$value] ?? $value),
            default => (string) $value,
        };
    }

    /**
     * Excel formul enjeksiyonuna karsi: metin hucreleri "=", "+", "-", "@" ile basliyorsa basina "'" konur.
     * (Musteri adi gibi kullanicidan gelen alanlar bu tiptedir.)
     */
    private function csvCell(array $column, mixed $value): string
    {
        $text = $this->format($column, $value, 'csv');

        if (in_array($column['type'], ['text', 'plate'], true)
            && $text !== ''
            && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$text;
        }

        return $text;
    }

    private function plainMoney(int $kurus): string
    {
        $sign = $kurus < 0 ? '-' : '';
        $abs = abs($kurus);

        return $sign.intdiv($abs, 100).','.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    private function duration(int $seconds): string
    {
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return $hours > 0 ? "{$hours} sa {$minutes} dk" : "{$minutes} dk";
    }

    private function filename(BaseReport $report, array $meta, string $extension): string
    {
        return 'rapor-'.$report->key().'-'.$meta['file_suffix'].'.'.$extension;
    }
}
