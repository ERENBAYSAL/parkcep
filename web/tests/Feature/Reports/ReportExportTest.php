<?php

namespace Tests\Feature\Reports;

use App\Enums\StaffPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsReports;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpSubscriptionWorld('general');
    }

    /** @return string[] */
    private function csvLines(string $body): array
    {
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);

        return array_values(array_filter(explode("\n", substr($body, 3)), fn ($line) => $line !== ''));
    }

    private function seedReservations(): void
    {
        [$c1, $v1] = $this->customerWithVehicle('34ABC123', ['name' => '=1+1']);
        [$c2, $v2] = $this->customerWithVehicle('06AB1234', ['name' => 'Ayşe Çelik']);

        foreach ([1, 2, 3] as $day) {
            [$start, $end] = $this->window($day);
            $this->reservation($this->lot, $this->spotA, $day === 1 ? $c1 : $c2, $day === 1 ? $v1 : $v2, $start, $end, 'confirmed');
        }

        [$start, $end] = $this->window(4);
        $this->reservation($this->lot, $this->spotB, $c2, $v2, $start, $end, 'cancelled');
    }

    public function test_csv_and_pdf_exports_match_the_screen(): void
    {
        $this->seedReservations();

        Sanctum::actingAs($this->admin);

        $screen = $this->report('reservations', $this->wide())->assertOk()->assertJsonPath('meta.total', 4);

        // CSV: BOM, noktalı virgül, başlık + ekrandaki kadar satır.
        $csv = $this->exportReport('reservations', 'csv', $this->wide());
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', $csv->headers->get('Content-Type'));
        $this->assertStringContainsString('.csv', $csv->headers->get('Content-Disposition'));

        $body = $csv->streamedContent();
        $lines = $this->csvLines($body);

        $this->assertCount(1 + $screen->json('meta.total'), $lines);

        $header = str_getcsv($lines[0], ';', '"', '');
        $this->assertSame(['Başlangıç', 'Bitiş', 'Otopark', 'Park yeri', 'Plaka', 'Müşteri', 'Durum', 'İptal zamanı'], $header);

        // Turkce karakterler, bicimlenmis plaka ve Turkce durum etiketleri.
        $this->assertStringContainsString('Ayşe Çelik', $body);
        $this->assertStringContainsString('34 ABC 123', $body);
        $this->assertStringContainsString('Onaylı', $body);
        $this->assertStringContainsString('İptal edildi', $body);

        // Formul enjeksiyonuna karsi: "=" ile baslayan metin hucresi etkisizlestirilir.
        $this->assertStringContainsString("'=1+1", $body);
        $this->assertStringNotContainsString(';=1+1', $body);

        // Suzgecler ekran ile ayni sonucu verir.
        $filtered = $this->csvLines(
            $this->exportReport('reservations', 'csv', $this->wide(['status' => 'confirmed']))->streamedContent()
        );
        $this->report('reservations', $this->wide(['status' => 'confirmed']))->assertJsonPath('meta.total', 3);
        $this->assertCount(1 + 3, $filtered);

        // PDF.
        $pdf = $this->exportReport('reservations', 'pdf', $this->wide());
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertGreaterThan(1000, strlen($pdf->getContent()));

        // Dis aktarma, ekranla ayni yetki ve kapsamla calisir: sifir sonuclu rapor da uretilir.
        $empty = $this->exportReport('reservations', 'csv', ['date_from' => $this->istanbulDate(-9), 'date_to' => $this->istanbulDate(-5)]);
        $this->assertCount(1, $this->csvLines($empty->streamedContent()));
        $this->assertStringStartsWith(
            '%PDF-',
            $this->exportReport('reservations', 'pdf', ['date_from' => $this->istanbulDate(-9), 'date_to' => $this->istanbulDate(-5)])->getContent()
        );
    }

    public function test_every_report_exports_in_both_formats(): void
    {
        [$customer, $vehicle] = $this->customerWithVehicle('34ABC123');
        $this->insertSubscription($this->lot, $customer, $vehicle, now()->copy()->subHour(), now()->copy()->addDays(10));
        $this->enterWalkIn('06AB1234', $this->spotA)->assertCreated();

        Sanctum::actingAs($this->admin);

        foreach (['occupancy', 'revenue', 'entries-exits', 'subscriptions', 'staff-activity', 'reservations'] as $key) {
            $csv = $this->exportReport($key, 'csv', $this->wide());
            $csv->assertOk();
            $this->assertGreaterThanOrEqual(1, count($this->csvLines($csv->streamedContent())), $key);

            $this->assertStringStartsWith('%PDF-', $this->exportReport($key, 'pdf', $this->wide())->getContent(), $key);
        }

        // 6 rapor x 2 bicim = 12 dis aktarma, hepsi denetim kaydina yazilir (kisisel veri olmadan).
        $this->assertSame(12, DB::table('audit_logs')->where('action', 'report.exported')->count());
    }

    public function test_export_permissions_validation_limits_and_audit(): void
    {
        $this->seedReservations();

        // Yetkisiz kullanici: ekranda gormedigi raporu disa da aktaramaz.
        Sanctum::actingAs($this->gate);
        $this->exportReport('revenue', 'csv', $this->wide())->assertStatus(403);
        $this->exportReport('subscriptions', 'pdf', $this->wide())->assertStatus(403);
        $this->exportReport('staff-activity', 'csv', $this->wide())->assertStatus(403);
        $this->exportReport('reservations', 'csv', $this->wide())->assertOk();

        $revenueOnly = $this->staffAt($this->lot, [StaffPermission::ViewRevenueReports]);
        Sanctum::actingAs($revenueOnly);
        $this->exportReport('revenue', 'csv', $this->wide())->assertOk();
        $this->exportReport('reservations', 'csv', $this->wide())->assertStatus(403);

        Sanctum::actingAs($this->admin);

        // Gecersiz veya eksik bicim.
        $this->exportReport('reservations', 'docx', $this->wide())->assertStatus(422)->assertJsonValidationErrors('format');
        $this->get('/api/v1/reports/reservations/export?'.http_build_query($this->wide()))
            ->assertStatus(422)->assertJsonValidationErrors('format');
        $this->exportReport('bilinmeyen', 'csv')->assertStatus(404);

        // Satir sinirlari asilirsa 422 ve acik bir mesaj doner; sinir icinde calisir.
        config(['park.reports.pdf_rows' => 3, 'park.reports.csv_rows' => 3]);

        $this->exportReport('reservations', 'pdf', $this->wide())
            ->assertStatus(422)
            ->assertJsonPath('code', 'export_too_large')
            ->assertJsonPath('limit', 3);
        $this->exportReport('reservations', 'csv', $this->wide())
            ->assertStatus(422)->assertJsonPath('code', 'export_too_large');
        $this->exportReport('reservations', 'csv', $this->wide(['status' => 'confirmed']))->assertOk();

        // Denetim kaydi: rapor, bicim ve satir sayisi var, kisisel veri yok.
        $log = DB::table('audit_logs')->where('action', 'report.exported')->where('user_id', $this->admin->id)->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame($this->business->id, (int) $log->business_id);

        $meta = json_decode($log->metadata, true);
        $this->assertSame('reservations', $meta['report']);
        $this->assertSame('csv', $meta['format']);
        $this->assertSame(3, $meta['rows']);
        $this->assertStringNotContainsString('Ayşe', $log->metadata);
        $this->assertStringNotContainsString('34ABC123', $log->metadata);
    }
}
