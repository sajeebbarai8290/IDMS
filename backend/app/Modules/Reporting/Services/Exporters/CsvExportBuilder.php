<?php

namespace App\Modules\Reporting\Services\Exporters;

/**
 * Generates RFC 4180 UTF-8 CSV exports with BOM (for Bangla Excel compatibility)
 * and explicit report provenance / filter / completeness header rows.
 */
class CsvExportBuilder
{
    public function build(array $reportPayload): string
    {
        $handle = fopen('php://temp', 'w+b');
        fwrite($handle, "\xEF\xBB\xBF");

        $meta = $reportPayload['metadata'] ?? [];
        $titleEn = $reportPayload['title_en'] ?? $reportPayload['report_label_en'] ?? 'IDMS Analytical Report';
        $titleBn = $reportPayload['title_bn'] ?? $reportPayload['report_label_bn'] ?? '';

        $this->putCsvRow($handle, ['IDMS Reporting & Analytics Export', $titleEn, $titleBn]);
        $this->putCsvRow($handle, ['Generated At', $meta['generated_at'] ?? now()->toIso8601String()]);
        $this->putCsvRow($handle, ['Scope', ($meta['scope']['name_en'] ?? 'National') . ' (' . ($meta['scope']['ancestry_path'] ?? '/') . ')']);
        $this->putCsvRow($handle, ['Applied Filters', json_encode($meta['applied_filters'] ?? [], JSON_UNESCAPED_UNICODE)]);
        $this->putCsvRow($handle, ['Data Sources', implode('; ', $meta['data_sources'] ?? [])]);
        $this->putCsvRow($handle, ['Methodology', $meta['methodology_notes'] ?? '']);

        foreach ($meta['completeness_notices'] ?? [] as $notice) {
            $this->putCsvRow($handle, ['Completeness Notice', $notice['code'] ?? 'NOTICE', $notice['message_en'] ?? '']);
        }

        $this->putCsvRow($handle, []);

        $columns = $reportPayload['columns'] ?? [];
        $headers = array_map(
            fn ($col) => trim(($col['label_en'] ?? $col['key']) . (!empty($col['label_bn']) ? ' / ' . $col['label_bn'] : '')),
            $columns
        );
        $this->putCsvRow($handle, $headers);

        $keys = array_map(fn ($col) => $col['key'], $columns);
        foreach ($reportPayload['rows'] ?? [] as $row) {
            $line = [];
            foreach ($keys as $k) {
                $val = $row[$k] ?? '';
                $line[] = is_array($val) ? json_encode($val, JSON_UNESCAPED_UNICODE) : $val;
            }
            $this->putCsvRow($handle, $line);
        }

        rewind($handle);
        $bytes = stream_get_contents($handle);
        fclose($handle);

        return (string) $bytes;
    }

    protected function putCsvRow($handle, array $fields): void
    {
        fputcsv(
            $handle,
            \App\Core\Support\SpreadsheetSanitizer::sanitizeRow($fields),
            ',',
            '"',
            ''
        );
    }
}
