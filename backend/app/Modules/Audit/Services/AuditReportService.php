<?php

namespace App\Modules\Audit\Services;

use App\Core\Models\AuditLog;
use App\Core\Models\User;
use App\Core\Services\AuditService;
use App\Modules\Audit\Resources\AuditLogResource;
use App\Modules\Reporting\Contracts\PdfRendererInterface;
use App\Modules\Reporting\Services\Exporters\CsvExportBuilder;
use App\Modules\Reporting\Services\Exporters\XlsxExportBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Class AuditReportService
 *
 * Generates the 5 standardized government audit reports and exports
 * (CSV, XLSX, PDF) with strict jurisdiction scoping and audit self-logging.
 */
class AuditReportService
{
    public const REPORT_USER_ACTIVITY = 'USER_ACTIVITY';
    public const REPORT_ADMINISTRATIVE_ACTIVITY = 'ADMINISTRATIVE_ACTIVITY';
    public const REPORT_RECORD_MODIFICATION = 'RECORD_MODIFICATION';
    public const REPORT_APPROVAL_HISTORY = 'APPROVAL_HISTORY';
    public const REPORT_SECURITY_EVENT = 'SECURITY_EVENT';

    public const REPORT_TYPES = [
        self::REPORT_USER_ACTIVITY,
        self::REPORT_ADMINISTRATIVE_ACTIVITY,
        self::REPORT_RECORD_MODIFICATION,
        self::REPORT_APPROVAL_HISTORY,
        self::REPORT_SECURITY_EVENT,
    ];

    public const REPORT_METADATA = [
        [
            'code' => self::REPORT_USER_ACTIVITY,
            'name_en' => 'User Activity Report',
            'name_bn' => 'ব্যবহারকারীর কার্যক্রম প্রতিবেদন',
            'description_en' => 'User login/logout, operational actions, and session correlation summary.',
            'description_bn' => 'ব্যবহারকারীর লগইন/লগআউট এবং কার্যক্রম সারসংক্ষেপ।',
        ],
        [
            'code' => self::REPORT_ADMINISTRATIVE_ACTIVITY,
            'name_en' => 'Administrative Activity Report',
            'name_bn' => 'প্রশাসনিক কার্যক্রম প্রতিবেদন',
            'description_en' => 'Role/permission updates, user provisioning, scope assignments, and configuration changes.',
            'description_bn' => 'ভূমিকা, অনুমতি, অধিক্ষেত্র ও কনফিগারেশন পরিবর্তনসমূহ।',
        ],
        [
            'code' => self::REPORT_RECORD_MODIFICATION,
            'name_en' => 'Record Modification Report',
            'name_bn' => 'নথি ও তথ্য পরিবর্তন প্রতিবেদন',
            'description_en' => 'Record creation, modification, deletion, and field-level diff audit history.',
            'description_bn' => 'তথ্য তৈরি, পরিবর্তন, অপসারণ এবং ফিল্ড-ভিত্তিক পার্থক্য।',
        ],
        [
            'code' => self::REPORT_APPROVAL_HISTORY,
            'name_en' => 'Approval History Report',
            'name_bn' => 'অনুমোদন ও যাচাই ইতিহাস প্রতিবেদন',
            'description_en' => 'Multi-tier approvals, rejections, certifications, and manual verification overrides.',
            'description_bn' => 'অনুমোদন, প্রত্যাখ্যান, প্রত্যয়ন ও যাচাই সিদ্ধান্তসমূহ।',
        ],
        [
            'code' => self::REPORT_SECURITY_EVENT,
            'name_en' => 'Security Event Report',
            'name_bn' => 'নিরাপত্তা ঘটনা প্রতিবেদন',
            'description_en' => 'Authentication events, access denials, PII decryptions, sensitive document accesses, and audit exports.',
            'description_bn' => 'প্রমাণীকরণ, প্রবেশ প্রত্যাখ্যান, ব্যক্তিগত তথ্য ও গোপনীয় নথি প্রবেশ।',
        ],
    ];

    public function __construct(
        protected AuditQueryService $queryService,
        protected AuditService $auditService,
        protected CsvExportBuilder $csvBuilder,
        protected XlsxExportBuilder $xlsxBuilder,
        protected PdfRendererInterface $pdfRenderer
    ) {}

    public function generateReport(User $actor, string $reportType, array $filters = []): array
    {
        $limit = min(500, max(1, (int) ($filters['limit'] ?? 150)));
        $query = $this->buildReportQuery($actor, $reportType, $filters);

        $totalMatching = (clone $query)->count();
        $rows = $query->with(['user', 'administrativeUnit', 'organization'])
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();

        $summary = $this->summarizeReportRows($reportType, $rows, $totalMatching);

        // Record audit-log access for audit report generation
        $this->auditService->record(
            'AUDIT_REPORT_GENERATED',
            AuditLog::class,
            null,
            null,
            [
                'report_type' => $reportType,
                'total_matching' => $totalMatching,
                'filters' => array_filter($filters, fn ($v) => $v !== null && $v !== ''),
            ],
            $actor,
            $actor->administrative_unit_id,
            [
                'module_code' => 'audit',
                'event_type' => AuditService::EVENT_AUDIT_ACCESS,
                'severity' => AuditService::SEVERITY_INFO,
                'summary' => "Generated {$reportType} audit report ({$totalMatching} matching events).",
            ]
        );

        return [
            'report_type' => $reportType,
            'meta_info' => collect(self::REPORT_METADATA)->firstWhere('code', $reportType),
            'total_matching' => $totalMatching,
            'returned_count' => $rows->count(),
            'summary' => $summary,
            'rows' => AuditLogResource::collection($rows)->resolve(),
            'timezone' => config('app.timezone', 'Asia/Dhaka'),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    public function buildExport(User $actor, array $filters, string $format, ?string $reportType = null): array
    {
        $fmt = strtoupper($format);
        $limit = min(2000, max(1, (int) ($filters['limit'] ?? 1000)));

        $query = $reportType
            ? $this->buildReportQuery($actor, $reportType, $filters)
            : $this->queryService->applyFilters($this->queryService->scopedBaseQuery($actor), $filters);

        $rows = $query->with(['user', 'administrativeUnit', 'organization'])
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();

        $titleEn = $reportType
            ? (collect(self::REPORT_METADATA)->firstWhere('code', $reportType)['name_en'] ?? 'Audit Trail Report')
            : 'IDMS Centralized Audit Trail Export';
        $titleBn = $reportType
            ? (collect(self::REPORT_METADATA)->firstWhere('code', $reportType)['name_bn'] ?? 'অডিট ট্রেইল প্রতিবেদন')
            : 'আইডিএমএস কেন্দ্রীয় অডিট ট্রেইল এক্সপোর্ট';

        $tz = (string) config('app.timezone', 'Asia/Dhaka');
        $columns = [
            ['key' => 'sequence_no', 'label_en' => 'Seq #', 'label_bn' => 'ক্রম'],
            ['key' => 'created_at', 'label_en' => "Timestamp ({$tz})", 'label_bn' => 'সময়'],
            ['key' => 'severity', 'label_en' => 'Severity', 'label_bn' => 'গুরুত্ব'],
            ['key' => 'event_type', 'label_en' => 'Event Type', 'label_bn' => 'ধরন'],
            ['key' => 'module_code', 'label_en' => 'Module', 'label_bn' => 'মডিউল'],
            ['key' => 'action_name', 'label_en' => 'Action', 'label_bn' => 'কার্যক্রম'],
            ['key' => 'actor', 'label_en' => 'User / Actor', 'label_bn' => 'ব্যবহারকারী'],
            ['key' => 'keycloak_sub', 'label_en' => 'Keycloak Sub', 'label_bn' => 'কীক্লক আইডি'],
            ['key' => 'organization', 'label_en' => 'Organization', 'label_bn' => 'সংগঠন'],
            ['key' => 'administrative_unit', 'label_en' => 'Jurisdiction', 'label_bn' => 'অধিক্ষেত্র'],
            ['key' => 'auditable_record', 'label_en' => 'Record Reference', 'label_bn' => 'রেকর্ড সূত্র'],
            ['key' => 'changed_fields', 'label_en' => 'Changed Fields', 'label_bn' => 'পরিবর্তিত ক্ষেত্র'],
            ['key' => 'summary', 'label_en' => 'Summary', 'label_bn' => 'সারসংক্ষেপ'],
            ['key' => 'ip_address', 'label_en' => 'IP Address', 'label_bn' => 'আইপি ঠিকানা'],
            ['key' => 'correlation_id', 'label_en' => 'Correlation ID', 'label_bn' => 'কোরিলেশন আইডি'],
            ['key' => 'checksum_sha256', 'label_en' => 'SHA-256 Seal', 'label_bn' => 'চেকসাম'],
        ];

        $exportRows = $rows->map(fn (AuditLog $log) => [
            'sequence_no' => $log->sequence_no ?? '',
            'created_at' => $log->created_at?->toIso8601String() ?? '',
            'severity' => $log->severity ?? 'INFO',
            'event_type' => $log->event_type ?? '',
            'module_code' => $log->module_code ?? '',
            'action_name' => $log->action_name,
            'actor' => $log->user ? "{$log->user->full_name_en} ({$log->user->role_code})" : 'System',
            'keycloak_sub' => $log->keycloak_sub ?? '',
            'organization' => $log->organization?->name_en ?? '',
            'administrative_unit' => $log->administrativeUnit ? "{$log->administrativeUnit->name_en} ({$log->administrativeUnit->tier_level})" : '',
            'auditable_record' => class_basename((string) $log->auditable_type) . ($log->auditable_id ? ":{$log->auditable_id}" : ''),
            'changed_fields' => is_array($log->changed_fields) ? implode(', ', $log->changed_fields) : '',
            'summary' => $log->summary ?? '',
            'ip_address' => $log->ip_address ?? '',
            'correlation_id' => $log->correlation_id ?? '',
            'checksum_sha256' => $log->checksum_sha256 ?? '',
        ])->all();

        $scope = $actor->getAdministrativeScope();
        $payload = [
            'title_en' => $titleEn,
            'title_bn' => $titleBn,
            'report_type' => $reportType ?? 'AUDIT_TRAIL_EXPORT',
            'columns' => $columns,
            'rows' => $exportRows,
            'metadata' => [
                'generated_at' => now()->toIso8601String(),
                'timezone' => $tz,
                'scope' => $scope,
                'applied_filters' => array_filter($filters, fn ($v) => $v !== null && $v !== ''),
                'data_sources' => ['audit.audit_logs (append-only SHA-256 chained ledger)'],
                'methodology_notes' => 'Sensitive credentials, tokens, and raw NIDs are redacted/masked prior to storage and export.',
                'completeness_notices' => [],
            ],
        ];

        $bytes = match ($fmt) {
            'XLSX' => $this->xlsxBuilder->build($payload),
            'PDF' => $this->pdfRenderer->render($payload),
            default => $this->csvBuilder->build($payload),
        };

        $extension = strtolower($fmt);
        $mime = match ($fmt) {
            'XLSX' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'PDF' => 'application/pdf',
            default => 'text/csv; charset=UTF-8',
        };
        $fileName = 'idms-audit-' . strtolower($reportType ?? 'logs') . '-' . now()->format('Ymd-His') . '.' . $extension;
        $exportHash = hash('sha256', $bytes);

        $this->auditService->record(
            'AUDIT_LOG_EXPORTED',
            AuditLog::class,
            null,
            null,
            [
                'format' => $fmt,
                'report_type' => $reportType ?? 'ALL_LOGS',
                'exported_rows' => count($exportRows),
                'export_sha256' => $exportHash,
                'filters' => array_filter($filters, fn ($v) => $v !== null && $v !== ''),
            ],
            $actor,
            $actor->administrative_unit_id,
            [
                'module_code' => 'audit',
                'event_type' => AuditService::EVENT_EXPORT,
                'severity' => AuditService::SEVERITY_HIGH,
                'summary' => "Exported " . count($exportRows) . " audit records as {$fmt} (SHA-256: " . substr($exportHash, 0, 12) . "...).",
            ]
        );

        return [
            'bytes' => $bytes,
            'mime' => $mime,
            'file_name' => $fileName,
            'sha256' => $exportHash,
            'count' => count($exportRows),
        ];
    }

    protected function buildReportQuery(User $actor, string $reportType, array $filters): Builder
    {
        $query = $this->queryService->scopedBaseQuery($actor);

        switch ($reportType) {
            case self::REPORT_USER_ACTIVITY:
                $query->whereNotNull('user_id');
                break;

            case self::REPORT_ADMINISTRATIVE_ACTIVITY:
                $query->where(function (Builder $q) {
                    $q->whereIn('event_type', [
                        AuditService::EVENT_RBAC,
                        AuditService::EVENT_CONFIGURATION,
                        AuditService::EVENT_AUDIT_ACCESS,
                    ])->orWhere('module_code', 'user_management');
                });
                break;

            case self::REPORT_RECORD_MODIFICATION:
                $query->where(function (Builder $q) {
                    $q->whereIn('event_type', [
                        AuditService::EVENT_CREATE,
                        AuditService::EVENT_UPDATE,
                        AuditService::EVENT_DELETE,
                    ])->orWhereNotNull('changed_fields');
                });
                break;

            case self::REPORT_APPROVAL_HISTORY:
                $query->whereIn('event_type', [
                    AuditService::EVENT_APPROVAL,
                    AuditService::EVENT_VERIFICATION,
                ]);
                break;

            case self::REPORT_SECURITY_EVENT:
                $query->where(function (Builder $q) {
                    $q->whereIn('event_type', [
                        AuditService::EVENT_SECURITY,
                        AuditService::EVENT_AUTH,
                        AuditService::EVENT_PII_ACCESS,
                        AuditService::EVENT_DOCUMENT_ACCESS,
                        AuditService::EVENT_AUDIT_ACCESS,
                        AuditService::EVENT_EXPORT,
                    ])->orWhereIn('severity', [
                        AuditService::SEVERITY_HIGH,
                        AuditService::SEVERITY_CRITICAL,
                    ]);
                });
                break;
        }

        return $this->queryService->applyFilters($query, $filters);
    }

    protected function summarizeReportRows(string $reportType, Collection $rows, int $totalMatching): array
    {
        $baseSummary = [
            'total_matching' => $totalMatching,
            'unique_actors' => $rows->pluck('user_id')->filter()->unique()->count(),
            'by_severity' => $rows->groupBy('severity')->map->count(),
            'by_module' => $rows->groupBy('module_code')->map->count(),
        ];

        if ($reportType === self::REPORT_USER_ACTIVITY) {
            $baseSummary['actor_breakdown'] = $rows
                ->groupBy('user_id')
                ->map(function (Collection $group) {
                    $first = $group->first();
                    return [
                        'user_id' => $first->user_id,
                        'full_name_en' => $first->user?->full_name_en ?? 'System',
                        'role_code' => $first->user?->role_code,
                        'actions_count' => $group->count(),
                        'login_count' => $group->where('action_name', 'USER_LOGIN')->count(),
                        'logout_count' => $group->where('action_name', 'USER_LOGOUT')->count(),
                        'last_activity_at' => $group->max('created_at')?->toIso8601String(),
                    ];
                })
                ->sortByDesc('actions_count')
                ->values();
        }

        return $baseSummary;
    }
}
