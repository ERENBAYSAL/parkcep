<?php

namespace Tests\Feature\Reports;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsReports;
use Tests\TestCase;
use ZipArchive;

class ReportXlsxTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSubscriptionWorld('general');

        if (! class_exists(ZipArchive::class)) {
            $this->markTestSkipped('zip uzantısı yok.');
        }
    }

    private function wide(): array
    {
        return ['date_from' => $this->istanbulDate(-30), 'date_to' => $this->istanbulDate(30)];
    }

    private function export(string $key, string $format, array $params = [])
    {
        return $this->getJson("/api/v1/reports/{$key}/export?".http_build_query(['format' => $format] + $params + $this->wide()));
    }

    private function seedReservations(): void
    {
        [$c1, $v1] = $this->customerWithVehicle('34ABC123', ['name' => '=1+1']);
        [$c2, $v2] = $this->customerWithVehicle('06AB1234', ['name' => 'Ayşe Çelik']);

        foreach ([1, 2, 3] as $day) {
            [$start, $end] = $this->window($day);
            $this->reservation($this->lot, $this->spotA, $day === 1 ? $c1 : $c2, $day === 1 ? $v1 : $v2, $start, $end, 'confirmed');
        }
    }

    /** @return array{0: string, 1: int} Sayfa XML'i ve satır sayısı. */
    private function sheetOf($response): array
    {
        $file = $response->baseResponse->getFile()->getPathname();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file) === true);

        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertNotFalse(simplexml_load_string($xml), 'Sayfa geçerli XML olmalı.');

        return [$xml, substr_count($xml, '<row ')];
    }

    public function test_the_excel_export_matches_the_csv_export_row_for_row(): void
    {
        $this->seedReservations();
        Sanctum::actingAs($this->admin);

        $xlsx = $this->export('reservations', 'xlsx')->assertOk();

        $this->assertStringContainsString('spreadsheetml.sheet', $xlsx->headers->get('Content-Type'));
        $this->assertStringContainsString('.xlsx', $xlsx->headers->get('Content-Disposition'));

        [$sheet, $rowCount] = $this->sheetOf($xlsx);

        $csv = $this->export('reservations', 'csv')->streamedContent();
        $csvRows = count(array_filter(explode("\n", substr($csv, 3)), fn ($line) => $line !== ''));

        $this->assertSame($csvRows, $rowCount, 'Excel ve CSV aynı sayıda satır içermeli.');
        $this->assertGreaterThanOrEqual(4, $rowCount);

        $this->assertStringContainsString('Ayşe Çelik', $sheet);
        $this->assertStringContainsString('=1+1', $sheet, 'Formül gibi görünen ad metin olarak korunur.');
        $this->assertStringNotContainsString('<f>', $sheet, 'Hiç formül hücresi olmamalı.');
        $this->assertStringContainsString('<pane ySplit="1"', $sheet);
    }

    public function test_the_excel_export_uses_the_same_permissions_validation_and_audit(): void
    {
        $this->seedReservations();

        // Yetki: CSV/PDF ile aynı kapı.
        Sanctum::actingAs($this->gate);
        $this->export('revenue', 'xlsx')->assertStatus(403);

        Sanctum::actingAs($this->admin);
        $this->export('reservations', 'doc')->assertStatus(422);
        $this->export('reservations', 'xlsx')->assertOk();

        $log = AuditLog::where('action', 'report.exported')->latest('id')->firstOrFail();

        $this->assertSame('xlsx', $log->metadata['format']);
    }

    public function test_every_report_exports_to_excel(): void
    {
        $this->seedReservations();
        Sanctum::actingAs($this->admin);

        foreach (['entries-exits', 'revenue', 'reservations', 'subscriptions', 'staff-activity', 'occupancy'] as $key) {
            $response = $this->export($key, 'xlsx');

            if ($response->getStatusCode() === 404) {
                continue; // Bu kurulumda tanımlı olmayan rapor.
            }

            $response->assertOk();

            [, $rows] = $this->sheetOf($response);

            $this->assertGreaterThanOrEqual(1, $rows, $key.': en az başlık satırı olmalı.');
        }
    }
}
