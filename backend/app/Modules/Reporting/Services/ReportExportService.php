<?php

namespace App\Modules\Reporting\Services;

use App\Core\Models\AuditLog;
use App\Core\Models\User;
use App\Modules\Reporting\Contracts\PdfRendererInterface;
use App\Modules\Reporting\Jobs\GenerateReportExportJob;
use App\Modules\Reporting\Models\ReportConfiguration;
use App\Modules\Reporting\Models\ReportExport;
use App\Modules\Reporting\Services\Exporters\CsvExportBuilder;
use App\Modules\Reporting\Services\Exporters\DocxExportBuilder;
use App\Modules\Reporting\Services\Exporters\XlsxExportBuilder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Multi-format export orchestrator supporting PDF, XLSX, CSV, and DOCX
 * with queued background execution for large exports, SHA-256 verification,
 * private disk storage, and audit trail logging.
 */
class ReportExportService
{
    public const ASYNC_ROW_THRESHOLD = 500;

    public function __construct(
        protected ReportingScopeAndFilterService $scopeFilter,
        protected ReportBuilderService $builderService,
        protected CsvExportBuilder $csvBuilder,
        protected XlsxExportBuilder $xlsxBuilder,
        protected DocxExportBuilder $docxBuilder,
        protected PdfRendererInterface $pdfRenderer
    ) {}

    public function listExports(User $actor, array $filters = [])
    {
        $context = $this->scopeFilter->resolveContext($actor, $filters);
        $query = ReportExport::with('requester:id,full_name_en,full_name_bn');

        if ($context['is_external_partner']) {
            $query->where('requested_by', $actor->id);
        } elseif (!$context['is_national']) {
            $this->scopeFilter->applyAdminUnitScope($query, $context);
            if ($actor->organization_id) {
                $query->where(function ($q) use ($actor) {
                    $q->where('organization_id', $actor->organization_id)
                        ->orWhereNull('organization_id')
                        ->orWhere('requested_by', $actor->id);
                });
            }
        }

        if (!empty($filters['format'])) {
            $query->where('format', strtoupper((string) $filters['format']));
        }
        if (!empty($filters['status'])) {
            $query->where('status', strtoupper((string) $filters['status']));
        }

        return $query->orderByDesc('created_at')->paginate(
            max(5, min(100, (int) ($filters['per_page'] ?? 15)))
        );
    }

    public function requestExport(User $actor, array $data): ReportExport
    {
        $filters = is_array($data['filters'] ?? null) ? $data['filters'] : [];
        $context = $this->scopeFilter->resolveContext($actor, $filters);

        $config = !empty($data['report_configuration_id'])
            ? ReportConfiguration::findOrFail($data['report_configuration_id'])
            : null;
        if ($config) {
            Gate::forUser($actor)->authorize('viewConfiguration', $config);
        }

        $reportType = $data['report_type'];
        $format = strtoupper((string) $data['format']);
        $selectedColumns = $data['selected_columns'] ?? $config?->selected_columns;

        $catalog = $this->builderService->getSchemaCatalog($actor);
        $titleEn = $data['title_en'] ?? $config?->title_en ?? ($catalog[$reportType]['label_en'] ?? 'IDMS Report');
        $titleBn = $data['title_bn'] ?? $config?->title_bn ?? ($catalog[$reportType]['label_bn'] ?? 'আইডিএমএস প্রতিবেদন');

        $forceAsync = filter_var($data['async'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $estimatedRows = $forceAsync ? 0 : $this->builderService->estimateRowCount($actor, $reportType, $filters);
        $shouldQueue = $forceAsync || $estimatedRows >= self::ASYNC_ROW_THRESHOLD;

        $export = ReportExport::create([
            'export_no' => 'EXP-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6)),
            'report_configuration_id' => $config?->id,
            'report_type' => $reportType,
            'format' => $format,
            'title_en' => $titleEn,
            'title_bn' => $titleBn,
            'filters' => $filters,
            'selected_columns' => $selectedColumns,
            'status' => ReportExport::STATUS_PENDING,
            'is_async' => $shouldQueue,
            'storage_disk' => 'reports_private',
            'administrative_unit_id' => $context['administrative_unit_id'] ?? $actor->administrative_unit_id,
            'organization_id' => $context['organization_id'] ?? $actor->organization_id,
            'requested_by' => $actor->id,
            'expires_at' => now()->addDays(7),
        ]);

        if ($config) {
            $config->update(['last_run_at' => now()]);
        }

        AuditLog::log(
            'REPORT_EXPORT_REQUESTED',
            ReportExport::class,
            $export->id,
            null,
            [
                'export_no' => $export->export_no,
                'report_type' => $reportType,
                'format' => $format,
                'is_async' => $shouldQueue,
                'estimated_rows' => $estimatedRows,
            ],
            $actor,
            $export->administrative_unit_id
        );

        if ($shouldQueue) {
            GenerateReportExportJob::dispatch($export->id);
            return $export->fresh();
        }

        return $this->processExport($export, $actor);
    }

    public function processExport(ReportExport $export, ?User $actorOverride = null): ReportExport
    {
        $export->update(['status' => ReportExport::STATUS_PROCESSING]);

        try {
            $actor = $actorOverride ?? User::findOrFail($export->requested_by);
            $payload = $this->builderService->executeReport($actor, [
                'report_type' => $export->report_type,
                'selected_columns' => $export->selected_columns,
                'filters' => $export->filters ?? [],
            ], false);

            $payload['title_en'] = $export->title_en;
            $payload['title_bn'] = $export->title_bn;

            // If a synchronous request turned out to be large, mark is_async flag accurately while completing cleanly
            $totalRows = (int) ($payload['total_rows'] ?? 0);
            if ($totalRows >= self::ASYNC_ROW_THRESHOLD && !$export->is_async) {
                $export->is_async = true;
            }

            [$bytes, $extension, $mime] = $this->renderFormat($export->format, $payload);

            $storagePath = sprintf(
                '%s/%s/%s.%s',
                now()->format('Y'),
                now()->format('m'),
                (string) Str::uuid(),
                $extension
            );

            $disk = $export->storage_disk ?: 'reports_private';
            Storage::disk($disk)->put($storagePath, $bytes);

            $fileName = Str::slug($export->export_no . '-' . $export->report_type) . '.' . $extension;
            $meta = $payload['metadata'] ?? [];

            $export->update([
                'status' => ReportExport::STATUS_COMPLETED,
                'total_rows' => $totalRows,
                'file_path' => $storagePath,
                'file_name' => $fileName,
                'mime_type' => $mime,
                'file_size_bytes' => strlen($bytes),
                'sha256_hash' => hash('sha256', $bytes),
                'data_sources' => $meta['data_sources'] ?? [],
                'completeness_warnings' => $meta['completeness_notices'] ?? [],
                'methodology_notes' => $meta['methodology_notes'] ?? null,
                'generated_at' => now(),
                'error_message' => null,
            ]);

            AuditLog::log(
                'REPORT_EXPORT_COMPLETED',
                ReportExport::class,
                $export->id,
                null,
                [
                    'export_no' => $export->export_no,
                    'format' => $export->format,
                    'total_rows' => $totalRows,
                    'sha256_hash' => $export->sha256_hash,
                ],
                $actor,
                $export->administrative_unit_id
            );

            return $export->fresh();
        } catch (Throwable $e) {
            $export->update([
                'status' => ReportExport::STATUS_FAILED,
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
            ]);

            AuditLog::log(
                'REPORT_EXPORT_FAILED',
                ReportExport::class,
                $export->id,
                null,
                [
                    'export_no' => $export->export_no,
                    'format' => $export->format,
                    'error' => mb_substr($e->getMessage(), 0, 300),
                ],
                $actorOverride,
                $export->administrative_unit_id
            );

            throw $e;
        }
    }

    public function downloadExport(User $actor, ReportExport $export): StreamedResponse
    {
        $disk = $export->storage_disk ?: 'reports_private';
        if ($export->status !== ReportExport::STATUS_COMPLETED || !$export->file_path || !Storage::disk($disk)->exists($export->file_path)) {
            abort(404, 'Export artifact is not ready or no longer exists.');
        }

        AuditLog::log(
            'REPORT_EXPORT_DOWNLOADED',
            ReportExport::class,
            $export->id,
            null,
            ['export_no' => $export->export_no, 'format' => $export->format, 'sha256_hash' => $export->sha256_hash],
            $actor,
            $export->administrative_unit_id
        );

        $fileName = $export->file_name ?: ($export->export_no . '.' . strtolower($export->format));
        $mime = $export->mime_type ?: 'application/octet-stream';

        return response()->streamDownload(function () use ($disk, $export) {
            $stream = Storage::disk($disk)->readStream($export->file_path);
            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }
        }, $fileName, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Scoped export audit log history for Export Center & compliance oversight.
     */
    public function listExportAuditLogs(User $actor, array $filters = [])
    {
        $context = $this->scopeFilter->resolveContext($actor, $filters);

        $query = AuditLog::with(['user:id,full_name_en,full_name_bn,email', 'administrativeUnit:id,name_en,name_bn,tier_level'])
            ->whereIn('action_name', [
                'REPORT_EXPORT_REQUESTED',
                'REPORT_EXPORT_COMPLETED',
                'REPORT_EXPORT_DOWNLOADED',
                'REPORT_EXPORT_FAILED',
            ]);

        if ($context['is_external_partner']) {
            $query->where('user_id', $actor->id);
        } elseif (!$context['is_national']) {
            $this->scopeFilter->applyAdminUnitScope($query, $context);
        }

        return $query->orderByDesc('created_at')->paginate(
            max(5, min(100, (int) ($filters['per_page'] ?? 15)))
        );
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    protected function renderFormat(string $format, array $payload): array
    {
        return match (strtoupper($format)) {
            ReportExport::FORMAT_CSV => [
                $this->csvBuilder->build($payload),
                'csv',
                'text/csv; charset=UTF-8',
            ],
            ReportExport::FORMAT_XLSX => [
                $this->xlsxBuilder->build($payload),
                'xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ],
            ReportExport::FORMAT_DOCX => [
                $this->docxBuilder->build($payload),
                'docx',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ],
            ReportExport::FORMAT_PDF => [
                $this->pdfRenderer->render($payload),
                'pdf',
                'application/pdf',
            ],
            default => throw new \InvalidArgumentException("Unsupported export format: {$format}"),
        };
    }
}
