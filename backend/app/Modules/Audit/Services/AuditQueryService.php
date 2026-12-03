<?php

namespace App\Modules\Audit\Services;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\AuditLog;
use App\Core\Models\User;
use App\Core\Services\AuditService;
use App\Modules\Audit\Policies\AuditPolicy;
use App\Modules\UserManagement\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Class AuditQueryService
 *
 * Provides strictly jurisdiction-scoped, PII-gated queries, filters,
 * dashboard metrics, and lookups over the immutable audit trail.
 */
class AuditQueryService
{
    public const MODULE_LABELS = [
        'auth' => ['en' => 'Authentication & Session', 'bn' => 'প্রমাণীকরণ ও সেশন'],
        'beneficiary' => ['en' => 'Beneficiary Management', 'bn' => 'উপকারভোগী ব্যবস্থাপনা'],
        'nid' => ['en' => 'NID Verification', 'bn' => 'এনআইডি যাচাইকরণ'],
        'disaster' => ['en' => 'Disaster Information', 'bn' => 'দুর্যোগ তথ্য'],
        'relief' => ['en' => 'Relief Distribution', 'bn' => 'ত্রাণ বিতরণ'],
        'response' => ['en' => 'Disaster Response', 'bn' => 'দুর্যোগ সাড়াদান'],
        'project' => ['en' => 'Project Management', 'bn' => 'প্রকল্প ব্যবস্থাপনা'],
        'resource' => ['en' => 'Resource Management', 'bn' => 'সম্পদ ব্যবস্থাপনা'],
        'warehouse' => ['en' => 'Warehouse & Inventory', 'bn' => 'গুদাম ও মজুদ'],
        'damage' => ['en' => 'Damage Assessment', 'bn' => 'ক্ষয়ক্ষতি নিরূপণ'],
        'volunteer' => ['en' => 'Volunteer Management', 'bn' => 'স্বেচ্ছাসেবক ব্যবস্থাপনা'],
        'workflow' => ['en' => 'Workflow Management', 'bn' => 'কর্মপ্রবাহ ব্যবস্থাপনা'],
        'user_management' => ['en' => 'User & Access Management', 'bn' => 'ব্যবহারকারী ও আরবিএসি'],
        'notification' => ['en' => 'Notifications & Alerts', 'bn' => 'বিজ্ঞপ্তি ও সতর্কতা'],
        'document' => ['en' => 'Document Management', 'bn' => 'নথিপত্র ব্যবস্থাপনা'],
        'report' => ['en' => 'Reporting & Analytics', 'bn' => 'প্রতিবেদন ও বিশ্লেষণ'],
        'audit' => ['en' => 'Audit Trail', 'bn' => 'অডিট ট্রেইল'],
        'core' => ['en' => 'Core System', 'bn' => 'মূল সিস্টেম'],
    ];

    public function __construct(
        protected AuditPolicy $policy,
        protected AuditService $auditService
    ) {}

    /**
     * Build base query restricted to actor's 7-tier jurisdiction and PII visibility rights.
     */
    public function scopedBaseQuery(User $actor, bool $piiOnly = false): Builder
    {
        $query = AuditLog::query();

        if (!$actor->isNationalScope()) {
            $paths = $actor->getAccessibleAncestryPaths();
            if (!in_array('/', $paths, true)) {
                $adminTable = (new AdministrativeUnit())->getTable();
                $auditTable = (new AuditLog())->getTable();

                $query->where(function (Builder $outer) use ($paths, $adminTable, $auditTable, $actor) {
                    $outer->whereExists(function ($sub) use ($paths, $adminTable, $auditTable) {
                        $sub->selectRaw('1')
                            ->from($adminTable)
                            ->whereColumn("{$adminTable}.id", "{$auditTable}.administrative_unit_id")
                            ->where(function ($pathQ) use ($paths, $adminTable) {
                                foreach ($paths as $p) {
                                    $norm = rtrim($p, '/') . '/';
                                    $pathQ->orWhere("{$adminTable}.ancestry_path", 'like', $norm . '%');
                                }
                            });
                    })->orWhere(function (Builder $selfNull) use ($auditTable, $actor) {
                        $selfNull->whereNull("{$auditTable}.administrative_unit_id")
                            ->where("{$auditTable}.user_id", $actor->id);
                    });
                });
            }
        }

        $canViewPii = $this->policy->viewPiiAccess($actor)->allowed();
        if ($piiOnly) {
            if (!$canViewPii) {
                return $query->whereRaw('1 = 0');
            }
            $query->where(function (Builder $q) {
                $q->where('event_type', AuditService::EVENT_PII_ACCESS)
                    ->orWhere('action_name', 'like', '%PII_DECRYPT%');
            });
        } elseif (!$canViewPii) {
            $query->where(function (Builder $q) {
                $q->whereNull('event_type')
                    ->orWhere('event_type', '!=', AuditService::EVENT_PII_ACCESS);
            })->where('action_name', 'not like', '%PII_DECRYPT%');
        }

        return $query;
    }

    /**
     * Apply search, module, action, user, organization, jurisdiction, severity, event type, and date filters.
     */
    public function applyFilters(Builder $query, array $filters): Builder
    {
        if (!empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        if (!empty($filters['keycloak_sub'])) {
            $query->where('keycloak_sub', $filters['keycloak_sub']);
        }

        if (!empty($filters['module_code'])) {
            $modules = array_values(array_filter(array_map('trim', explode(',', (string) $filters['module_code']))));
            if (count($modules) === 1) {
                $query->where('module_code', $modules[0]);
            } elseif (count($modules) > 1) {
                $query->whereIn('module_code', $modules);
            }
        }

        if (!empty($filters['action_name'])) {
            $action = strtoupper(trim((string) $filters['action_name']));
            $query->where('action_name', 'like', '%' . $action . '%');
        }

        if (!empty($filters['event_type'])) {
            $query->where('event_type', strtoupper(trim((string) $filters['event_type'])));
        }

        if (!empty($filters['severity'])) {
            $query->where('severity', strtoupper(trim((string) $filters['severity'])));
        }

        if (!empty($filters['organization_id'])) {
            $query->where('organization_id', $filters['organization_id']);
        }

        if (!empty($filters['administrative_unit_id'])) {
            $unit = AdministrativeUnit::find($filters['administrative_unit_id']);
            if ($unit) {
                $norm = rtrim((string) $unit->ancestry_path, '/') . '/';
                $query->whereHas('administrativeUnit', fn (Builder $aq) => $aq->where('ancestry_path', 'like', $norm . '%'));
            } else {
                $query->where('administrative_unit_id', $filters['administrative_unit_id']);
            }
        }

        if (!empty($filters['auditable_type'])) {
            $type = trim((string) $filters['auditable_type']);
            $query->where(function (Builder $q) use ($type) {
                $q->where('auditable_type', $type)
                    ->orWhere('auditable_type', 'like', '%\\' . $type);
            });
        }

        if (!empty($filters['auditable_id'])) {
            $query->where('auditable_id', $filters['auditable_id']);
        }

        if (!empty($filters['correlation_id'])) {
            $query->where('correlation_id', trim((string) $filters['correlation_id']));
        }

        if (!empty($filters['ip_address'])) {
            $query->where('ip_address', 'like', trim((string) $filters['ip_address']) . '%');
        }

        $tz = (string) config('app.timezone', 'Asia/Dhaka');

        if (!empty($filters['date_from'])) {
            $from = Carbon::parse((string) $filters['date_from'], $tz)->startOfDay();
            $query->where('created_at', '>=', $from);
        }

        if (!empty($filters['date_to'])) {
            $to = Carbon::parse((string) $filters['date_to'], $tz)->endOfDay();
            $query->where('created_at', '<=', $to);
        }

        if (!empty($filters['search'])) {
            $term = '%' . trim((string) $filters['search']) . '%';
            $query->where(function (Builder $q) use ($term) {
                $q->where('action_name', 'like', $term)
                    ->orWhere('module_code', 'like', $term)
                    ->orWhere('event_type', 'like', $term)
                    ->orWhere('summary', 'like', $term)
                    ->orWhere('reason', 'like', $term)
                    ->orWhere('auditable_type', 'like', $term)
                    ->orWhere('auditable_id', 'like', $term)
                    ->orWhere('correlation_id', 'like', $term)
                    ->orWhere('ip_address', 'like', $term)
                    ->orWhere('keycloak_sub', 'like', $term)
                    ->orWhereHas('user', function (Builder $uq) use ($term) {
                        $uq->where('full_name_en', 'like', $term)
                            ->orWhere('full_name_bn', 'like', $term)
                            ->orWhere('email', 'like', $term);
                    });
            });
        }

        return $query;
    }

    public function getDashboardSummary(User $actor, array $filters = []): array
    {
        $baseQuery = $this->applyFilters($this->scopedBaseQuery($actor), $filters);

        $tz = (string) config('app.timezone', 'Asia/Dhaka');
        $todayStart = now($tz)->startOfDay();
        $weekStart = now($tz)->subDays(7)->startOfDay();

        $totalEvents = (clone $baseQuery)->count();
        $todayEvents = (clone $baseQuery)->where('created_at', '>=', $todayStart)->count();
        $last7DaysEvents = (clone $baseQuery)->where('created_at', '>=', $weekStart)->count();
        $highSeverityCount = (clone $baseQuery)->whereIn('severity', [AuditService::SEVERITY_HIGH, AuditService::SEVERITY_CRITICAL])->count();
        $criticalCount = (clone $baseQuery)->where('severity', AuditService::SEVERITY_CRITICAL)->count();
        $securityEventsCount = (clone $baseQuery)->whereIn('event_type', [AuditService::EVENT_SECURITY, AuditService::EVENT_AUTH])->count();
        $approvalsCount = (clone $baseQuery)->where('event_type', AuditService::EVENT_APPROVAL)->count();

        $piiAccessCount = $this->policy->viewPiiAccess($actor)->allowed()
            ? (clone $baseQuery)->where('event_type', AuditService::EVENT_PII_ACCESS)->count()
            : 0;

        $byModule = (clone $baseQuery)
            ->selectRaw('module_code, COUNT(*) as total')
            ->groupBy('module_code')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'module_code' => $row->module_code ?: 'core',
                'label_en' => self::MODULE_LABELS[$row->module_code]['en'] ?? ucfirst((string) $row->module_code),
                'label_bn' => self::MODULE_LABELS[$row->module_code]['bn'] ?? ($row->module_code ?: 'মূল'),
                'total' => (int) $row->total,
            ])
            ->values();

        $byEventType = (clone $baseQuery)
            ->selectRaw('event_type, COUNT(*) as total')
            ->groupBy('event_type')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'event_type' => $row->event_type ?: 'SYSTEM',
                'total' => (int) $row->total,
            ])
            ->values();

        $bySeverity = (clone $baseQuery)
            ->selectRaw('severity, COUNT(*) as total')
            ->groupBy('severity')
            ->get()
            ->map(fn ($row) => [
                'severity' => $row->severity ?: 'INFO',
                'total' => (int) $row->total,
            ])
            ->values();

        $topUsersRows = (clone $baseQuery)
            ->whereNotNull('user_id')
            ->selectRaw('user_id, COUNT(*) as total')
            ->groupBy('user_id')
            ->orderByDesc('total')
            ->limit(8)
            ->get();

        $usersMap = User::withTrashed()
            ->whereIn('id', $topUsersRows->pluck('user_id')->filter())
            ->get(['id', 'full_name_en', 'full_name_bn', 'role_code', 'email'])
            ->keyBy('id');

        $topUsers = $topUsersRows->map(function ($row) use ($usersMap) {
            $u = $usersMap->get($row->user_id);
            return [
                'user_id' => $row->user_id,
                'full_name_en' => $u?->full_name_en ?? 'Unknown',
                'full_name_bn' => $u?->full_name_bn,
                'role_code' => $u?->role_code,
                'email' => $u?->email,
                'total' => (int) $row->total,
            ];
        })->values();

        // Daily trend across last 14 days (computed safely across SQLite & PostgreSQL in app timezone)
        $trendCutoff = now($tz)->subDays(13)->startOfDay();
        $recentDates = (clone $baseQuery)
            ->where('created_at', '>=', $trendCutoff)
            ->get(['created_at', 'severity']);

        $trendBuckets = [];
        for ($i = 13; $i >= 0; $i--) {
            $day = now($tz)->subDays($i)->format('Y-m-d');
            $trendBuckets[$day] = ['date' => $day, 'total' => 0, 'high_critical' => 0];
        }
        foreach ($recentDates as $row) {
            $day = $row->created_at?->copy()->setTimezone($tz)->format('Y-m-d');
            if ($day && isset($trendBuckets[$day])) {
                $trendBuckets[$day]['total']++;
                if (in_array($row->severity, [AuditService::SEVERITY_HIGH, AuditService::SEVERITY_CRITICAL], true)) {
                    $trendBuckets[$day]['high_critical']++;
                }
            }
        }

        $integritySummary = $actor->isNationalScope()
            ? $this->auditService->verifyChainIntegrity(250)
            : null;

        return [
            'kpis' => [
                'total_events' => $totalEvents,
                'today_events' => $todayEvents,
                'last_7_days_events' => $last7DaysEvents,
                'high_severity_count' => $highSeverityCount,
                'critical_count' => $criticalCount,
                'security_events_count' => $securityEventsCount,
                'approvals_count' => $approvalsCount,
                'pii_access_count' => $piiAccessCount,
            ],
            'by_module' => $byModule,
            'by_event_type' => $byEventType,
            'by_severity' => $bySeverity,
            'top_users' => $topUsers,
            'daily_trend' => array_values($trendBuckets),
            'integrity' => $integritySummary,
            'timezone' => $tz,
            'scope' => $actor->getAdministrativeScope(),
        ];
    }

    public function getLookups(User $actor): array
    {
        $users = User::query()
            ->inJurisdiction($actor)
            ->orderBy('full_name_en')
            ->limit(250)
            ->get(['id', 'full_name_en', 'full_name_bn', 'email', 'role_code']);

        $organizations = Organization::query()
            ->where('is_active', true)
            ->inJurisdiction($actor)
            ->orderBy('name_en')
            ->get(['id', 'org_code', 'name_en', 'name_bn', 'org_type']);

        $adminQuery = AdministrativeUnit::query()
            ->where('is_active', true)
            ->orderBy('ancestry_path')
            ->orderBy('name_en');

        if (!$actor->isNationalScope()) {
            $paths = $actor->getAccessibleAncestryPaths();
            if (!in_array('/', $paths, true)) {
                $adminQuery->where(function (Builder $q) use ($paths) {
                    foreach ($paths as $p) {
                        $q->orWhere('ancestry_path', 'like', rtrim($p, '/') . '/%');
                    }
                });
            }
        }

        $distinctActions = $this->scopedBaseQuery($actor)
            ->select('action_name')
            ->distinct()
            ->orderBy('action_name')
            ->limit(150)
            ->pluck('action_name')
            ->values();

        return [
            'modules' => collect(self::MODULE_LABELS)->map(fn ($label, $code) => [
                'code' => $code,
                'name_en' => $label['en'],
                'name_bn' => $label['bn'],
            ])->values(),
            'event_types' => AuditService::EVENT_TYPES,
            'severities' => AuditService::SEVERITIES,
            'actions' => $distinctActions,
            'users' => $users,
            'organizations' => $organizations,
            'administrative_units' => $adminQuery->get(['id', 'code', 'name_en', 'name_bn', 'tier_level', 'ancestry_path']),
            'report_types' => AuditReportService::REPORT_METADATA,
        ];
    }
}
