<?php

namespace Tests\Unit;

use App\Services\Reports\XlsxWriter;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class XlsxWriterTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        if (! class_exists(ZipArchive::class)) {
            $this->markTestSkipped('zip uzantısı yok.');
        }

        $this->path = tempnam(sys_get_temp_dir(), 'xlsx-test-');
        unlink($this->path);
    }

    protected function tearDown(): void
    {
        @unlink($this->path);

        parent::tearDown();
    }

    private function sheet(array $columns, array $rows, string $name = 'Rapor'): \SimpleXMLElement
    {
        (new XlsxWriter)->write($this->path, $name, $columns, $rows);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($this->path) === true);

        foreach (['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/styles.xml', 'xl/worksheets/sheet1.xml'] as $part) {
            $xml = $zip->getFromName($part);

            $this->assertNotFalse($xml, "{$part} yok");
            $this->assertNotFalse(simplexml_load_string($xml), "{$part} geçerli XML değil");
        }

        $sheet = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();

        return $sheet;
    }

    public function test_money_and_integers_become_real_numbers_and_text_stays_text(): void
    {
        $sheet = $this->sheet(
            [['label' => 'Ad', 'kind' => 'text'], ['label' => 'Tutar', 'kind' => 'money'], ['label' => 'Adet', 'kind' => 'int']],
            [['Ayşe Çelik', 12345, 1234567], ['=1+1', -150, 0], ['Boş', null, null], ['Kuruş', 5, 7]]
        );

        $rows = $sheet->sheetData->row;

        $this->assertCount(5, $rows, 'Başlık + 4 veri satırı');

        $header = $rows[0]->c;
        $this->assertSame('Tutar', (string) $header[1]->is->t);
        $this->assertSame('1', (string) $header[0]['s'], 'Başlık biçimli');

        $this->assertSame('Ayşe Çelik', (string) $rows[1]->c[0]->is->t);
        $this->assertSame('123.45', (string) $rows[1]->c[1]->v);
        $this->assertSame('2', (string) $rows[1]->c[1]['s']);
        $this->assertSame('1234567', (string) $rows[1]->c[2]->v);

        $this->assertSame('=1+1', (string) $rows[2]->c[0]->is->t, 'Formül gibi görünen metin metin kalır.');
        $this->assertCount(0, $rows[2]->xpath('.//*[local-name()="f"]'), 'Hiç formül hücresi olmamalı.');
        $this->assertSame('-1.50', (string) $rows[2]->c[1]->v);

        $this->assertCount(1, $rows[3]->c, 'Boş değerler için hücre yazılmaz.');
        $this->assertSame('0.05', (string) $rows[4]->c[1]->v);
    }

    public function test_special_characters_are_escaped_and_invalid_ones_are_dropped(): void
    {
        $sheet = $this->sheet(
            [['label' => 'Metin', 'kind' => 'text']],
            [['A<&>"\'B'], ["x\x01y\x0Bz"], ['Çok satırlı'."\n".'metin']]
        );

        $rows = $sheet->sheetData->row;

        $this->assertSame('A<&>"\'B', (string) $rows[1]->c[0]->is->t);
        $this->assertSame('xyz', (string) $rows[2]->c[0]->is->t);
        $this->assertSame("Çok satırlı\nmetin", (string) $rows[3]->c[0]->is->t);
    }

    public function test_columns_past_z_get_double_letter_references_and_the_header_is_frozen(): void
    {
        $columns = [];

        for ($i = 1; $i <= 27; $i++) {
            $columns[] = ['label' => "S{$i}", 'kind' => 'text'];
        }

        $sheet = $this->sheet($columns, [array_fill(0, 27, 'x')]);

        $this->assertSame('A1', (string) $sheet->sheetData->row[0]->c[0]['r']);
        $this->assertSame('Z1', (string) $sheet->sheetData->row[0]->c[25]['r']);
        $this->assertSame('AA1', (string) $sheet->sheetData->row[0]->c[26]['r']);
        $this->assertSame('AA2', (string) $sheet->sheetData->row[1]->c[26]['r']);
        $this->assertSame('frozen', (string) $sheet->sheetViews->sheetView->pane['state']);
    }

    public function test_the_sheet_name_is_made_safe(): void
    {
        (new XlsxWriter)->write($this->path, 'Gelir [özet]: 2026/11 * çok uzun bir rapor adı burada', [['label' => 'A', 'kind' => 'text']], []);

        $zip = new ZipArchive;
        $zip->open($this->path);
        $workbook = simplexml_load_string($zip->getFromName('xl/workbook.xml'));

        $name = (string) $workbook->sheets->sheet['name'];

        $this->assertLessThanOrEqual(31, mb_strlen($name));
        $this->assertDoesNotMatchRegularExpression('/[\[\]:*?\/\\\\]/u', $name);
    }
}
