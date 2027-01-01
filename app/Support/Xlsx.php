<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/** Writes a statement as an Excel file, with real numbers that can be added up. */
class Xlsx
{
    public static function statement(Sheet $sheet, ?string $institution): BinaryFileResponse
    {
        $bold = 1;
        $figure = 2;
        $boldFigure = 3;
        $lead = $sheet->hasCodes ? 2 : 1;
        $rows = [
            [[$institution ?? '', $bold]], [[$sheet->title, $bold]], [[$sheet->period, 0]],
            ...array_map(fn (string $label, ?string $value) => [[$label.': '.$value, 0]], array_keys(array_filter($sheet->meta)), array_filter($sheet->meta)),
            [],
            [...($sheet->hasCodes ? [['Code', $bold]] : []), ['Account', $bold], ...array_map(fn (string $name) => [$name, $bold], $sheet->columns)],
        ];
        foreach ($sheet->rows as $row) {
            $isBold = $row['kind'] !== 'line';
            $rows[] = [
                ...($sheet->hasCodes ? [[$row['code'] ?? '', 0]] : []), [$row['label'], $isBold ? $bold : 0],
                ...array_map(fn (?float $value) => [$value, $isBold ? $boldFigure : $figure], $row['values']),
            ];
        }
        if ($sheet->note) {
            array_push($rows, [], [[$sheet->note, 0]]);
        }

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $package = 'http://schemas.openxmlformats.org/package/2006';
        $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml';
        $zip->addFromString('[Content_Types].xml', $head."<Types xmlns=\"{$package}/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/>"
            ."<Override PartName=\"/xl/workbook.xml\" ContentType=\"{$type}.sheet.main+xml\"/><Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"{$type}.worksheet+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"{$type}.styles+xml\"/></Types>");
        $zip->addFromString('_rels/.rels', $head."<Relationships xmlns=\"{$package}/relationships\"><Relationship Id=\"rId1\" Type=\"{$office}/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>");
        $zip->addFromString('xl/workbook.xml', $head."<workbook xmlns=\"{$main}\" xmlns:r=\"{$office}\"><sheets><sheet name=\"".self::text(mb_substr($sheet->title, 0, 30)).'" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $head."<Relationships xmlns=\"{$package}/relationships\"><Relationship Id=\"rId1\" Type=\"{$office}/worksheet\" Target=\"worksheets/sheet1.xml\"/><Relationship Id=\"rId2\" Type=\"{$office}/styles\" Target=\"styles.xml\"/></Relationships>");
        $zip->addFromString('xl/styles.xml', $head."<styleSheet xmlns=\"{$main}\"><numFmts count=\"1\"><numFmt numFmtId=\"164\" formatCode=\"#,##0.00;(#,##0.00);&quot;-&quot;\"/></numFmts>"
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="164" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/></cellXfs></styleSheet>');
        $widths = ($sheet->hasCodes ? '<col min="1" max="1" width="10" customWidth="1"/>' : '')."<col min=\"{$lead}\" max=\"{$lead}\" width=\"46\" customWidth=\"1\"/><col min=\"".($lead + 1).'" max="'.($lead + max(1, count($sheet->columns))).'" width="20" customWidth="1"/>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $head."<worksheet xmlns=\"{$main}\"><cols>{$widths}</cols><sheetData>".self::cells($rows).'</sheetData></worksheet>');
        $zip->close();

        return response()->download($path, $sheet->fileName().'.xlsx', ['Content-Type' => $type.'.sheet'])->deleteFileAfterSend();
    }

    /** @param  list<list<array{string|float|null, int}>>  $rows */
    private static function cells(array $rows): string
    {
        $xml = '';
        foreach ($rows as $number => $cells) {
            $xml .= '<row r="'.($number + 1).'">';
            foreach ($cells as $place => [$value, $style]) {
                $name = chr(65 + $place).($number + 1);
                $xml .= is_float($value) ? "<c r=\"{$name}\" s=\"{$style}\"><v>".number_format($value, 2, '.', '').'</v></c>'
                    : ($value === null || $value === '' ? '' : "<c r=\"{$name}\" s=\"{$style}\" t=\"inlineStr\"><is><t xml:space=\"preserve\">".self::text($value).'</t></is></c>');
            }
            $xml .= '</row>';
        }

        return $xml;
    }

    private static function text(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
