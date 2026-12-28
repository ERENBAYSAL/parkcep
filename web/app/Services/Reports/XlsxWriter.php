<?php

namespace App\Services\Reports;

use RuntimeException;
use ZipArchive;

/**
 * Bağımlılıksız, akışla yazan minimal .xlsx üretici (Excel, Numbers, LibreOffice açar).
 *
 * - money: kuruş (int) -> gerçek sayı hücresi, "#,##0.00" biçimi
 * - int:   tam sayı     -> gerçek sayı hücresi, "#,##0" biçimi
 * - text:  metin        -> satır içi metin hücresi (asla formül olarak yorumlanmaz)
 * Başlık satırı kalın, lacivert zeminli ve kaydırmada sabittir.
 */
final class XlsxWriter
{
    private const MAIN_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const PKG_REL_NS = 'http://schemas.openxmlformats.org/package/2006/relationships';

    /**
     * @param  list<array{label: string, kind: string}>  $columns  kind: text | int | money
     * @param  iterable<array<int, mixed>>  $rows  Her satır, sütun sırasıyla değerler (money: kuruş).
     */
    public function write(string $path, string $sheetName, array $columns, iterable $rows): void
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP zip uzantısı yüklü değil; Excel dosyası üretilemez.');
        }

        $sheet = tempnam(sys_get_temp_dir(), 'xlsx-sheet-');

        try {
            $this->writeSheet($sheet, $columns, $rows);

            $zip = new ZipArchive;

            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Excel dosyası oluşturulamadı.');
            }

            $zip->addFromString('[Content_Types].xml', $this->contentTypes());
            $zip->addFromString('_rels/.rels', $this->rootRels());
            $zip->addFromString('xl/workbook.xml', $this->workbook($sheetName));
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRels());
            $zip->addFromString('xl/styles.xml', $this->styles());
            $zip->addFile($sheet, 'xl/worksheets/sheet1.xml');
            $zip->close();
        } finally {
            @unlink($sheet);
        }
    }

    private function writeSheet(string $file, array $columns, iterable $rows): void
    {
        $out = fopen($file, 'w');

        fwrite($out, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>');
        fwrite($out, '<worksheet xmlns="'.self::MAIN_NS.'">');
        fwrite($out, '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft"/></sheetView></sheetViews>');
        fwrite($out, '<sheetFormatPr defaultRowHeight="15"/>');

        fwrite($out, '<cols>');

        foreach ($columns as $i => $column) {
            $width = $column['kind'] === 'text' ? 24 : 14;
            $width = max($width, min(40, mb_strlen($column['label']) + 4));

            fwrite($out, '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$width.'" customWidth="1"/>');
        }

        fwrite($out, '</cols><sheetData>');

        // Başlık satırı
        fwrite($out, '<row r="1">');

        foreach ($columns as $i => $column) {
            fwrite($out, $this->textCell($this->letter($i).'1', $column['label'], 1));
        }

        fwrite($out, '</row>');

        $n = 1;

        foreach ($rows as $row) {
            $n++;
            fwrite($out, '<row r="'.$n.'">');

            foreach ($columns as $i => $column) {
                fwrite($out, $this->cell($this->letter($i).$n, $column['kind'], $row[$i] ?? null));
            }

            fwrite($out, '</row>');
        }

        fwrite($out, '</sheetData></worksheet>');
        fclose($out);
    }

    private function cell(string $ref, string $kind, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($kind) {
            'money' => '<c r="'.$ref.'" s="2"><v>'.$this->money((int) $value).'</v></c>',
            'int' => '<c r="'.$ref.'" s="3"><v>'.(int) $value.'</v></c>',
            default => $this->textCell($ref, (string) $value, 0),
        };
    }

    private function textCell(string $ref, string $text, int $style): string
    {
        return '<c r="'.$ref.'"'.($style > 0 ? ' s="'.$style.'"' : '').' t="inlineStr"><is><t xml:space="preserve">'.$this->escape($text).'</t></is></c>';
    }

    private function money(int $kurus): string
    {
        $abs = abs($kurus);

        return sprintf('%s%d.%02d', $kurus < 0 ? '-' : '', intdiv($abs, 100), $abs % 100);
    }

    /** 0 -> A, 25 -> Z, 26 -> AA */
    private function letter(int $index): string
    {
        $letter = '';

        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $letter = chr(65 + ($n - 1) % 26).$letter;
        }

        return $letter;
    }

    private function escape(string $text): string
    {
        // XML'de geçersiz denetim karakterleri atılır; kalanı kaçırılır.
        $clean = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text);

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    private function rootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="'.self::PKG_REL_NS.'">'
            .'<Relationship Id="rId1" Type="'.self::REL_NS.'/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function workbook(string $sheetName): string
    {
        // Sayfa adı en çok 31 karakter olabilir ve [ ] : * ? / \ içeremez.
        $name = trim((string) preg_replace('/[\[\]:*?\/\\\\]/u', ' ', $sheetName));
        $name = mb_substr($name === '' ? 'Rapor' : $name, 0, 31);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="'.self::MAIN_NS.'" xmlns:r="'.self::REL_NS.'">'
            .'<sheets><sheet name="'.$this->escape($name).'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
    }

    private function workbookRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="'.self::PKG_REL_NS.'">'
            .'<Relationship Id="rId1" Type="'.self::REL_NS.'/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="'.self::REL_NS.'/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="'.self::MAIN_NS.'">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF0B1F3A"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="4">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }
}
