<?php

namespace App\Modules\Reporting\Services\Exporters;

use App\Modules\Reporting\Contracts\PdfRendererInterface;

/**
 * Zero-dependency PDF 1.4 generator implementing PdfRendererInterface.
 * Generates valid multi-page %PDF-1.4 documents with header provenance,
 * applied filters, completeness warnings, and structured tabular lines.
 * Note: Complex-script Bangla glyph shaping requires mPDF/Browsershot in production;
 * this native renderer preserves ASCII/English labels cleanly and falls back safely.
 */
class NativePdfRenderer implements PdfRendererInterface
{
    public function render(array $reportPayload): string
    {
        $lines = $this->buildReportLines($reportPayload);
        $linesPerPage = 48;
        $pages = array_chunk($lines, $linesPerPage);
        if (empty($pages)) {
            $pages = [['No records found for selected filters.']];
        }

        // Objects:
        // 1 = Catalog, 2 = Pages, 3 = Font Helvetica, 4 = Font Helvetica-Bold, 5.. = Page & Content pairs
        $objects = [];
        $pageObjectIds = [];

        $nextId = 5;
        foreach ($pages as $pageLines) {
            $pageId = $nextId++;
            $contentId = $nextId++;
            $pageObjectIds[] = $pageId;

            $stream = "BT\n/F2 11 Tf\n40 800 Td\n";
            $isFirst = true;
            foreach ($pageLines as $idx => $line) {
                $escaped = $this->escapePdfText($this->toPdfSafeAscii($line));
                if ($isFirst && $idx === 0) {
                    $stream .= "({$escaped}) Tj\n";
                    $stream .= "/F1 9 Tf\n";
                    $isFirst = false;
                } else {
                    $stream .= "0 -15 Td\n({$escaped}) Tj\n";
                }
            }
            $stream .= "ET\n";

            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents {$contentId} 0 R >>";
            $objects[$contentId] = "<< /Length " . strlen($stream) . " >>\nstream\n{$stream}endstream";
        }

        $kidsStr = implode(' ', array_map(fn ($id) => "{$id} 0 R", $pageObjectIds));
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = "<< /Type /Pages /Kids [ {$kidsStr} ] /Count " . count($pageObjectIds) . ' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];

        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n";
        $pdf .= "0000000000 65535 f \n";
        foreach ($objects as $id => $_) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }

        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }

    protected function buildReportLines(array $payload): array
    {
        $meta = $payload['metadata'] ?? [];
        $title = $payload['title_en'] ?? $payload['report_label_en'] ?? 'IDMS Analytical Report';

        $lines = [
            'Ministry of Disaster Management and Relief (MoDMR) - IDMS Report',
            'Title: ' . $title,
            'Report Type: ' . ($payload['report_type'] ?? 'ANALYTICS'),
            'Generated At: ' . ($meta['generated_at'] ?? now()->toIso8601String()),
            'Scope: ' . ($meta['scope']['name_en'] ?? 'National') . ' (' . ($meta['scope']['ancestry_path'] ?? '/') . ')',
            'Filters: ' . json_encode($meta['applied_filters'] ?? []),
            'Sources: ' . implode(', ', $meta['data_sources'] ?? []),
            'Methodology: ' . ($meta['methodology_notes'] ?? ''),
        ];

        foreach ($meta['completeness_notices'] ?? [] as $notice) {
            $lines[] = 'Notice [' . ($notice['code'] ?? 'INFO') . ']: ' . ($notice['message_en'] ?? '');
        }

        $lines[] = str_repeat('-', 96);

        $columns = $payload['columns'] ?? [];
        $headers = array_map(fn ($c) => $c['label_en'] ?? $c['key'], $columns);
        $lines[] = implode(' | ', $headers);
        $lines[] = str_repeat('-', 96);

        $keys = array_map(fn ($c) => $c['key'], $columns);
        foreach ($payload['rows'] ?? [] as $row) {
            $vals = [];
            foreach ($keys as $k) {
                $v = $row[$k] ?? '';
                $vals[] = is_array($v) ? json_encode($v) : (string) $v;
            }
            $lines[] = implode(' | ', $vals);
        }

        return $lines;
    }

    protected function toPdfSafeAscii(string $text): string
    {
        $clean = preg_replace('/[^\x20-\x7E]/', ' ', $text) ?? '';
        return mb_substr(trim(preg_replace('/\s+/', ' ', $clean) ?? ''), 0, 110);
    }

    protected function escapePdfText(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }
}
