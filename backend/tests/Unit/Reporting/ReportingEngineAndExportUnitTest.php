<?php

namespace Tests\Unit\Reporting;

use App\Modules\Reporting\Services\Exporters\CsvExportBuilder;
use App\Modules\Reporting\Services\Exporters\DocxExportBuilder;
use App\Modules\Reporting\Services\Exporters\NativePdfRenderer;
use App\Modules\Reporting\Services\Exporters\XlsxExportBuilder;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class ReportingEngineAndExportUnitTest extends TestCase
{
    protected function samplePayload(): array
    {
        return [
            'report_type' => 'GEOGRAPHICAL_COVERAGE',
            'report_label_en' => 'Geographical Coverage & Impact',
            'report_label_bn' => 'ভৌগোলিক কভারেজ ও প্রভাব',
            'title_en' => 'District Impact Report',
            'title_bn' => 'জেলা প্রভাব প্রতিবেদন',
            'columns' => [
                ['key' => 'name_en', 'label_en' => 'Unit Name', 'label_bn' => 'এলাকা'],
                ['key' => 'verified_damage_loss_bdt', 'label_en' => 'Verified Loss (BDT)', 'label_bn' => 'যাচাইকৃত ক্ষতি'],
            ],
            'rows' => [
                ['name_en' => 'Khulna District', 'verified_damage_loss_bdt' => 1250000.50],
                ['name_en' => 'Barishal District', 'verified_damage_loss_bdt' => 450000.00],
            ],
            'metadata' => [
                'generated_at' => '2026-11-28T10:00:00Z',
                'scope' => [
                    'name_en' => 'National',
                    'ancestry_path' => '/',
                ],
                'applied_filters' => ['tier_level' => 'DISTRICT'],
                'data_sources' => ['core.administrative_units', 'damage.damage_assessments'],
                'completeness_notices' => [
                    [
                        'code' => 'UNVERIFIED_DAMAGE_ESTIMATES_EXCLUDED',
                        'message_en' => '2 unverified D-Forms excluded from verified totals.',
                    ],
                ],
                'methodology_notes' => 'Verified D-Forms only.',
            ],
        ];
    }

    public function test_csv_exporter_includes_utf8_bom_provenance_and_rows(): void
    {
        $bytes = (new CsvExportBuilder())->build($this->samplePayload());

        $this->assertStringStartsWith("\xEF\xBB\xBF", $bytes);
        $this->assertStringContainsString('District Impact Report', $bytes);
        $this->assertStringContainsString('UNVERIFIED_DAMAGE_ESTIMATES_EXCLUDED', $bytes);
        $this->assertStringContainsString('Khulna District', $bytes);
        $this->assertStringContainsString('1250000.5', $bytes);
    }

    public function test_xlsx_exporter_produces_valid_ooxml_workbook_with_two_sheets(): void
    {
        $bytes = (new XlsxExportBuilder())->build($this->samplePayload());

        $tmp = tempnam(sys_get_temp_dir(), 'test_xlsx_');
        file_put_contents($tmp, $bytes);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tmp) === true);

        $sheet1 = $zip->getFromName('xl/worksheets/sheet1.xml');
        $sheet2 = $zip->getFromName('xl/worksheets/sheet2.xml');
        $zip->close();
        @unlink($tmp);

        $this->assertIsString($sheet1);
        $this->assertIsString($sheet2);
        $this->assertStringContainsString('Khulna District', $sheet1);
        $this->assertStringContainsString('1250000.5', $sheet1);
        $this->assertStringContainsString('UNVERIFIED_DAMAGE_ESTIMATES_EXCLUDED', $sheet2);
    }

    public function test_docx_exporter_produces_valid_word_ooxml_document(): void
    {
        $bytes = (new DocxExportBuilder())->build($this->samplePayload());

        $tmp = tempnam(sys_get_temp_dir(), 'test_docx_');
        file_put_contents($tmp, $bytes);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tmp) === true);

        $docXml = $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($tmp);

        $this->assertIsString($docXml);
        $this->assertStringContainsString('District Impact Report', $docXml);
        $this->assertStringContainsString('জেলা প্রভাব প্রতিবেদন', $docXml);
        $this->assertStringContainsString('Khulna District', $docXml);
    }

    public function test_native_pdf_renderer_produces_valid_pdf_14_binary(): void
    {
        $bytes = (new NativePdfRenderer())->render($this->samplePayload());

        $this->assertStringStartsWith('%PDF-1.4', $bytes);
        $this->assertStringContainsString('%%EOF', $bytes);
        $this->assertStringContainsString('District Impact Report', $bytes);
        $this->assertStringContainsString('Khulna District', $bytes);
    }
}
