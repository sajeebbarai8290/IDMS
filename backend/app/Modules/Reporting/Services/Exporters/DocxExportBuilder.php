<?php

namespace App\Modules\Reporting\Services\Exporters;

use RuntimeException;
use XMLWriter;
use ZipArchive;

/**
 * Pure-PHP OOXML (.docx) Word document generator using ZipArchive + XMLWriter.
 * Produces structured bilingual MoDMR Word reports with provenance & data tables.
 */
class DocxExportBuilder
{
    public function build(array $reportPayload): string
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'idms_docx_');
        if ($tmpPath === false) {
            throw new RuntimeException('Unable to create temporary file for DOCX generation.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpPath);
            throw new RuntimeException('Unable to open ZipArchive for DOCX generation.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $zip->addFromString('_rels/.rels', $this->rootRelsXml());
        $zip->addFromString('word/document.xml', $this->documentXml($reportPayload));
        $zip->close();

        $bytes = file_get_contents($tmpPath);
        @unlink($tmpPath);

        if ($bytes === false) {
            throw new RuntimeException('Failed to read generated DOCX bytes.');
        }

        return $bytes;
    }

    protected function documentXml(array $payload): string
    {
        $w = new XMLWriter();
        $w->openMemory();
        $w->startDocument('1.0', 'UTF-8', 'yes');
        $w->startElementNS('w', 'document', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $w->startElement('w:body');

        $titleEn = $payload['title_en'] ?? $payload['report_label_en'] ?? 'IDMS Analytical Report';
        $titleBn = $payload['title_bn'] ?? $payload['report_label_bn'] ?? '';
        $meta = $payload['metadata'] ?? [];

        $this->writeParagraph($w, 'Government of the People\'s Republic of Bangladesh — Ministry of Disaster Management and Relief (MoDMR)', true, 24);
        $this->writeParagraph($w, $titleEn, true, 32);
        if ($titleBn !== '') {
            $this->writeParagraph($w, $titleBn, true, 26);
        }
        $this->writeParagraph($w, 'Generated At: ' . ($meta['generated_at'] ?? now()->toIso8601String()), false, 20);
        $this->writeParagraph($w, 'Administrative Scope: ' . ($meta['scope']['name_en'] ?? 'National') . ' (' . ($meta['scope']['ancestry_path'] ?? '/') . ')', false, 20);
        $this->writeParagraph($w, 'Applied Filters: ' . json_encode($meta['applied_filters'] ?? [], JSON_UNESCAPED_UNICODE), false, 18);
        $this->writeParagraph($w, 'Data Sources: ' . implode('; ', $meta['data_sources'] ?? []), false, 18);
        $this->writeParagraph($w, 'Methodology: ' . ($meta['methodology_notes'] ?? ''), false, 18);

        foreach ($meta['completeness_notices'] ?? [] as $notice) {
            $this->writeParagraph($w, '[Completeness Notice] ' . ($notice['message_en'] ?? ''), false, 18);
        }

        $this->writeParagraph($w, '', false, 20);

        $columns = $payload['columns'] ?? [];
        $rows = $payload['rows'] ?? [];
        if (!empty($columns)) {
            $w->startElement('w:tbl');
            $w->startElement('w:tblPr');
            $w->startElement('w:tblBorders');
            foreach (['top', 'left', 'bottom', 'right', 'insideH', 'insideV'] as $side) {
                $w->startElement("w:{$side}");
                $w->writeAttribute('w:val', 'single');
                $w->writeAttribute('w:sz', '4');
                $w->writeAttribute('w:space', '0');
                $w->writeAttribute('w:color', 'CCCCCC');
                $w->endElement();
            }
            $w->endElement();
            $w->endElement();

            // Header row
            $headers = array_map(fn ($c) => trim(($c['label_en'] ?? $c['key']) . (!empty($c['label_bn']) ? ' / ' . $c['label_bn'] : '')), $columns);
            $this->writeTableRow($w, $headers, true);

            // Data rows
            $keys = array_map(fn ($c) => $c['key'], $columns);
            foreach ($rows as $row) {
                $vals = [];
                foreach ($keys as $k) {
                    $v = $row[$k] ?? '';
                    $vals[] = is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (string) $v;
                }
                $this->writeTableRow($w, $vals, false);
            }

            $w->endElement();
        }

        $w->endElement();
        $w->endElement();
        $w->endDocument();

        return $w->outputMemory();
    }

    protected function writeParagraph(XMLWriter $w, string $text, bool $bold, int $halfPoints): void
    {
        $w->startElement('w:p');
        $w->startElement('w:r');
        $w->startElement('w:rPr');
        if ($bold) {
            $w->writeElement('w:b');
        }
        $w->startElement('w:sz');
        $w->writeAttribute('w:val', (string) $halfPoints);
        $w->endElement();
        $w->endElement();
        $w->startElement('w:t');
        $w->writeAttribute('xml:space', 'preserve');
        $w->text($this->sanitizeXml($text));
        $w->endElement();
        $w->endElement();
        $w->endElement();
    }

    protected function writeTableRow(XMLWriter $w, array $cells, bool $isHeader): void
    {
        $w->startElement('w:tr');
        foreach ($cells as $text) {
            $w->startElement('w:tc');
            if ($isHeader) {
                $w->startElement('w:tcPr');
                $w->startElement('w:shd');
                $w->writeAttribute('w:val', 'clear');
                $w->writeAttribute('w:color', 'auto');
                $w->writeAttribute('w:fill', '006A4E');
                $w->endElement();
                $w->endElement();
            }
            $w->startElement('w:p');
            $w->startElement('w:r');
            $w->startElement('w:rPr');
            if ($isHeader) {
                $w->writeElement('w:b');
                $w->startElement('w:color');
                $w->writeAttribute('w:val', 'FFFFFF');
                $w->endElement();
            }
            $w->startElement('w:sz');
            $w->writeAttribute('w:val', '18');
            $w->endElement();
            $w->endElement();
            $w->startElement('w:t');
            $w->writeAttribute('xml:space', 'preserve');
            $w->text($this->sanitizeXml((string) $text));
            $w->endElement();
            $w->endElement();
            $w->endElement();
            $w->endElement();
        }
        $w->endElement();
    }

    protected function sanitizeXml(string $text): string
    {
        return preg_replace('/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}]+/u', ' ', $text) ?? '';
    }

    protected function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '</Types>';
    }

    protected function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '</Relationships>';
    }
}
