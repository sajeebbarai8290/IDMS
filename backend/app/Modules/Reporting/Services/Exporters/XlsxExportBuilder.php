<?php

namespace App\Modules\Reporting\Services\Exporters;

use RuntimeException;
use XMLWriter;
use ZipArchive;

/**
 * Pure-PHP OOXML (.xlsx) workbook generator using ZipArchive + XMLWriter.
 * Produces multi-sheet Excel workbooks (Report Data + Provenance & Completeness)
 * with full UTF-8 Bangla and English Unicode support.
 */
class XlsxExportBuilder
{
    public function build(array $reportPayload): string
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'idms_xlsx_');
        if ($tmpPath === false) {
            throw new RuntimeException('Unable to create temporary file for XLSX generation.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpPath);
            throw new RuntimeException('Unable to open ZipArchive for XLSX generation.');
        }

        $columns = $reportPayload['columns'] ?? [];
        $rows = $reportPayload['rows'] ?? [];
        $meta = $reportPayload['metadata'] ?? [];

        $dataSheetRows = [];
        $dataSheetRows[] = array_map(
            fn ($c) => trim(($c['label_en'] ?? $c['key']) . (!empty($c['label_bn']) ? ' (' . $c['label_bn'] . ')' : '')),
            $columns
        );
        $keys = array_map(fn ($c) => $c['key'], $columns);
        foreach ($rows as $row) {
            $line = [];
            foreach ($keys as $k) {
                $val = $row[$k] ?? '';
                $line[] = is_array($val) ? json_encode($val, JSON_UNESCAPED_UNICODE) : $val;
            }
            $dataSheetRows[] = $line;
        }

        $metaSheetRows = [
            ['Field', 'Value'],
            ['Report Title (EN)', $reportPayload['title_en'] ?? $reportPayload['report_label_en'] ?? 'IDMS Report'],
            ['Report Title (BN)', $reportPayload['title_bn'] ?? $reportPayload['report_label_bn'] ?? ''],
            ['Report Type', $reportPayload['report_type'] ?? 'CUSTOM'],
            ['Generated At', $meta['generated_at'] ?? now()->toIso8601String()],
            ['Scope', ($meta['scope']['name_en'] ?? 'National') . ' (' . ($meta['scope']['ancestry_path'] ?? '/') . ')'],
            ['Applied Filters', json_encode($meta['applied_filters'] ?? [], JSON_UNESCAPED_UNICODE)],
            ['Data Sources', implode('; ', $meta['data_sources'] ?? [])],
            ['Methodology', $meta['methodology_notes'] ?? ''],
            ['Total Rows', count($rows)],
        ];
        foreach ($meta['completeness_notices'] ?? [] as $idx => $notice) {
            $metaSheetRows[] = ['Completeness Notice #' . ($idx + 1), ($notice['code'] ?? '') . ': ' . ($notice['message_en'] ?? '')];
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $zip->addFromString('_rels/.rels', $this->rootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->worksheetXml($dataSheetRows, true));
        $zip->addFromString('xl/worksheets/sheet2.xml', $this->worksheetXml($metaSheetRows, true));
        $zip->close();

        $bytes = file_get_contents($tmpPath);
        @unlink($tmpPath);

        if ($bytes === false) {
            throw new RuntimeException('Failed to read generated XLSX bytes.');
        }

        return $bytes;
    }

    protected function worksheetXml(array $rows, bool $boldHeader = true): string
    {
        $writer = new XMLWriter();
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement('worksheet');
        $writer->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $writer->startElement('sheetData');

        foreach ($rows as $rowIdx => $cells) {
            $excelRow = $rowIdx + 1;
            $writer->startElement('row');
            $writer->writeAttribute('r', (string) $excelRow);

            foreach (array_values($cells) as $colIdx => $value) {
                $cellRef = $this->colLetter($colIdx) . $excelRow;
                $writer->startElement('c');
                $writer->writeAttribute('r', $cellRef);
                if ($boldHeader && $rowIdx === 0) {
                    $writer->writeAttribute('s', '1');
                }

                if (is_int($value) || is_float($value)) {
                    $writer->writeAttribute('t', 'n');
                    $writer->writeElement('v', (string) $value);
                } else {
                    $safeValue = \App\Core\Support\SpreadsheetSanitizer::sanitizeCell((string) $value);
                    $writer->writeAttribute('t', 'inlineStr');
                    $writer->startElement('is');
                    $writer->writeElement('t', $this->sanitizeXmlString($safeValue));
                    $writer->endElement();
                }

                $writer->endElement();
            }

            $writer->endElement();
        }

        $writer->endElement();
        $writer->endElement();
        $writer->endDocument();

        return $writer->outputMemory();
    }

    protected function colLetter(int $index): string
    {
        $letter = '';
        $n = $index + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letter = chr(65 + $rem) . $letter;
            $n = intdiv($n - 1, 26);
        }
        return $letter;
    }

    protected function sanitizeXmlString(string $text): string
    {
        return preg_replace('/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}]+/u', ' ', $text) ?? '';
    }

    protected function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    protected function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    protected function workbookXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>'
            . '<sheet name="Analytics Data" sheetId="1" r:id="rId1"/>'
            . '<sheet name="Metadata and Sources" sheetId="2" r:id="rId2"/>'
            . '</sheets>'
            . '</workbook>';
    }

    protected function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    protected function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF006A4E"/></patternFill></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>'
            . '</styleSheet>';
    }
}
