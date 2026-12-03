<?php

namespace App\Modules\Reporting\Services;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\User;
use App\Core\Services\AdministrativeScopeService;
use App\Modules\UserManagement\Models\Organization;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Centralized 7-tier hierarchical scoping, cross-organization isolation,
 * and cross-module filter normalization for Module 15 (Reporting & Analytics).
 */
class ReportingScopeAndFilterService
{
    public const COORDINATOR_ROLES = [
        'ROLE_DIVISIONAL_COMMISSIONER',
        'ROLE_DEPUTY_COMMISSIONER',
        'ROLE_DRRO',
        'ROLE_UNO',
        'ROLE_PIO',
        'ROLE_UP_CHAIRMAN',
        'ROLE_UP_SECRETARY',
    ];

    public function __construct(
        protected AdministrativeScopeService $scopeService
    ) {}

    /**
     * Validate and normalize incoming analytics filters while strictly enforcing
     * administrative jurisdiction and organization isolation invariants.
     *
     * @throws AuthorizationException
     */
    public function resolveContext(User $actor, array $rawFilters = []): array
    {
        foreach ([
            'administrative_unit_id',
            'division_id',
            'district_id',
            'upazila_id',
            'union_id',
            'organization_id',
            'disaster_event_id',
            'project_id',
            'relief_category_id',
        ] as $uuidField) {
            if (!empty($rawFilters[$uuidField]) && !Str::isUuid((string) $rawFilters[$uuidField])) {
                throw ValidationException::withMessages([
                    $uuidField => ["Invalid UUID format supplied for {$uuidField}."],
                ]);
            }
        }

        $isNational = $actor->isNationalScope();
        $isExternalPartner = $actor->hasRole('ROLE_EXTERNAL_PARTNER') && !$isNational;
        $accessiblePaths = $isNational ? ['/'] : $actor->getAccessibleAncestryPaths();

        // Validate every supplied geographical tier unit against actor jurisdiction
        $resolvedUnitId = null;
        foreach (['union_id', 'upazila_id', 'district_id', 'division_id', 'administrative_unit_id'] as $geoKey) {
            if (!empty($rawFilters[$geoKey])) {
                $candidateUnit = AdministrativeUnit::find($rawFilters[$geoKey]);
                if ($candidateUnit && !$this->scopeService->canAccessScope($actor, (string) $candidateUnit->ancestry_path)) {
                    throw new AuthorizationException(
                        'Unauthorized cross-jurisdiction analytics request: target administrative unit is outside your scope.'
                    );
                }
                if ($resolvedUnitId === null && $candidateUnit) {
                    $resolvedUnitId = $candidateUnit->id;
                }
            }
        }

        $requestedUnit = $resolvedUnitId ? AdministrativeUnit::find($resolvedUnitId) : null;

        $requestedOrg = null;
        if (!empty($rawFilters['organization_id'])) {
            $requestedOrg = Organization::with('administrativeUnit')->find($rawFilters['organization_id']);
            if ($requestedOrg && !$isNational) {
                if (
                    $requestedOrg->administrativeUnit
                    && !$this->scopeService->canAccessScope($actor, (string) $requestedOrg->administrativeUnit->ancestry_path)
                ) {
                    throw new AuthorizationException(
                        'Unauthorized cross-organization analytics request: target organization is outside your jurisdiction.'
                    );
                }

                $isCoordinator = $this->hasAnyRole($actor, self::COORDINATOR_ROLES);
                if (
                    !$isCoordinator
                    && $actor->organization_id
                    && $actor->organization_id !== $requestedOrg->id
                ) {
                    throw new AuthorizationException(
                        'Unauthorized cross-organization analytics request: cannot aggregate data for another organization.'
                    );
                }
            }
        }

        // Resolve time window
        $granularity = strtoupper((string) ($rawFilters['time_granularity'] ?? 'MONTHLY'));
        [$dateFrom, $dateTo] = $this->resolveDateWindow(
            $rawFilters['date_from'] ?? null,
            $rawFilters['date_to'] ?? null,
            $granularity
        );

        $orgNameFilter = trim((string) ($rawFilters['organization_name'] ?? ''));
        if ($requestedOrg && $orgNameFilter === '') {
            $orgNameFilter = $requestedOrg->name_en;
        }

        return [
            'actor_id' => $actor->id,
            'is_national' => $isNational,
            'is_external_partner' => $isExternalPartner,
            'accessible_paths' => $accessiblePaths,
            'requested_unit' => $requestedUnit,
            'requested_org' => $requestedOrg,
            'organization_id' => $requestedOrg?->id ?? ($rawFilters['organization_id'] ?? null),
            'organization_name' => $orgNameFilter !== '' ? $orgNameFilter : null,
            'administrative_unit_id' => $requestedUnit?->id ?? ($rawFilters['administrative_unit_id'] ?? null),
            'division_id' => $rawFilters['division_id'] ?? null,
            'district_id' => $rawFilters['district_id'] ?? null,
            'upazila_id' => $rawFilters['upazila_id'] ?? null,
            'union_id' => $rawFilters['union_id'] ?? null,
            'disaster_event_id' => $rawFilters['disaster_event_id'] ?? null,
            'disaster_category' => $rawFilters['disaster_category'] ?? null,
            'beneficiary_category' => $rawFilters['beneficiary_category'] ?? null,
            'beneficiary_status' => !empty($rawFilters['beneficiary_status']) ? strtoupper((string) $rawFilters['beneficiary_status']) : null,
            'project_id' => $rawFilters['project_id'] ?? null,
            'project_status' => !empty($rawFilters['project_status']) ? strtoupper((string) $rawFilters['project_status']) : null,
            'relief_category_id' => $rawFilters['relief_category_id'] ?? null,
            'relief_status' => !empty($rawFilters['relief_status']) ? strtoupper((string) $rawFilters['relief_status']) : null,
            'assessment_status' => $rawFilters['assessment_status'] ?? null,
            'tier_level' => strtoupper((string) ($rawFilters['tier_level'] ?? '')),
            'time_granularity' => $granularity,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'include_unverified' => !$isExternalPartner && filter_var($rawFilters['include_unverified'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'scope_summary' => $actor->getAdministrativeScope(),
        ];
    }

    /**
     * Apply administrative jurisdiction + optional unit filter to any model query
     * that has an `administrative_unit_id` column.
     */
    public function applyAdminUnitScope(Builder $query, array $context, string $column = 'administrative_unit_id'): Builder
    {
        $adminTable = (new AdministrativeUnit())->getTable();
        $modelTable = $query->getModel()->getTable();

        $pathsToFilter = [];
        if (!empty($context['requested_unit'])) {
            $pathsToFilter[] = rtrim((string) $context['requested_unit']->ancestry_path, '/') . '/';
        } elseif (!$context['is_national']) {
            $pathsToFilter = $context['accessible_paths'];
        }

        if (empty($pathsToFilter) || in_array('/', $pathsToFilter, true)) {
            return $query;
        }

        return $query->whereExists(function ($sub) use ($adminTable, $modelTable, $column, $pathsToFilter) {
            $sub->selectRaw('1')
                ->from($adminTable)
                ->whereColumn("{$adminTable}.id", "{$modelTable}.{$column}")
                ->where(function ($pathQuery) use ($pathsToFilter, $adminTable) {
                    foreach ($pathsToFilter as $p) {
                        $norm = rtrim((string) $p, '/') . '/';
                        $pathQuery->orWhere("{$adminTable}.ancestry_path", 'like', $norm . '%');
                    }
                });
        });
    }

    /**
     * Apply jurisdiction scope to disaster events via `disaster_locations`.
     */
    public function applyDisasterScope(Builder $query, array $context): Builder
    {
        $isPgsql = DB::getDriverName() === 'pgsql';
        $locationsTable = $isPgsql ? 'disaster.disaster_locations' : 'disaster_locations';
        $adminTable = (new AdministrativeUnit())->getTable();
        $eventsTable = $query->getModel()->getTable();

        $pathsToFilter = [];
        if (!empty($context['requested_unit'])) {
            $pathsToFilter[] = rtrim((string) $context['requested_unit']->ancestry_path, '/') . '/';
        } elseif (!$context['is_national']) {
            $pathsToFilter = $context['accessible_paths'];
        }

        if (!empty($pathsToFilter) && !in_array('/', $pathsToFilter, true)) {
            $query->where(function ($outer) use ($eventsTable, $locationsTable, $adminTable, $pathsToFilter) {
                $outer->where('is_national', true)
                    ->orWhereExists(function ($sub) use ($eventsTable, $locationsTable, $adminTable, $pathsToFilter) {
                        $sub->selectRaw('1')
                            ->from($locationsTable)
                            ->join($adminTable, "{$adminTable}.id", '=', "{$locationsTable}.administrative_unit_id")
                            ->whereColumn("{$locationsTable}.disaster_event_id", "{$eventsTable}.id")
                            ->where(function ($pq) use ($pathsToFilter, $adminTable) {
                                foreach ($pathsToFilter as $p) {
                                    $norm = rtrim((string) $p, '/') . '/';
                                    $pq->orWhere("{$adminTable}.ancestry_path", 'like', $norm . '%');
                                }
                            });
                    });
            });
        }

        if (!empty($context['disaster_event_id'])) {
            $query->where("{$eventsTable}.id", $context['disaster_event_id']);
        }

        if (!empty($context['disaster_category'])) {
            $cat = (string) $context['disaster_category'];
            if (Str::isUuid($cat)) {
                $query->where("{$eventsTable}.category_id", $cat);
            } else {
                $query->where("{$eventsTable}.disaster_type", strtoupper($cat));
            }
        }

        return $query;
    }

    /**
     * Filter a query by disaster category or specific event if it owns `disaster_event_id`.
     */
    public function applyDisasterFilters(Builder $query, array $context, string $column = 'disaster_event_id'): Builder
    {
        $modelTable = $query->getModel()->getTable();

        if (!empty($context['disaster_event_id'])) {
            $query->where("{$modelTable}.{$column}", $context['disaster_event_id']);
        }

        if (!empty($context['disaster_category'])) {
            $isPgsql = DB::getDriverName() === 'pgsql';
            $eventsTable = $isPgsql ? 'disaster.disaster_events' : 'disaster_events';
            $cat = (string) $context['disaster_category'];

            $query->whereExists(function ($sub) use ($eventsTable, $modelTable, $column, $cat) {
                $sub->selectRaw('1')
                    ->from($eventsTable)
                    ->whereColumn("{$eventsTable}.id", "{$modelTable}.{$column}");
                if (Str::isUuid($cat)) {
                    $sub->where("{$eventsTable}.category_id", $cat);
                } else {
                    $sub->where("{$eventsTable}.disaster_type", strtoupper($cat));
                }
            });
        }

        return $query;
    }

    /**
     * Apply organization filter safely via organization name column or user organization membership.
     */
    public function applyOrganizationFilter(
        Builder $query,
        array $context,
        ?string $orgNameColumn = null,
        ?string $userForeignColumn = 'created_by'
    ): Builder {
        if (empty($context['organization_id']) && empty($context['organization_name'])) {
            return $query;
        }

        $modelTable = $query->getModel()->getTable();
        $orgId = $context['organization_id'];
        $orgName = $context['organization_name'];
        $isPgsql = DB::getDriverName() === 'pgsql';
        $usersTable = $isPgsql ? 'core.users' : 'users';

        return $query->where(function ($outer) use ($modelTable, $orgNameColumn, $userForeignColumn, $orgId, $orgName, $usersTable) {
            if ($orgNameColumn && $orgName) {
                $outer->where("{$modelTable}.{$orgNameColumn}", 'like', '%' . $orgName . '%');
            }
            if ($userForeignColumn && $orgId) {
                $method = ($orgNameColumn && $orgName) ? 'orWhereExists' : 'whereExists';
                $outer->{$method}(function ($sub) use ($usersTable, $modelTable, $userForeignColumn, $orgId) {
                    $sub->selectRaw('1')
                        ->from($usersTable)
                        ->whereColumn("{$usersTable}.id", "{$modelTable}.{$userForeignColumn}")
                        ->where("{$usersTable}.organization_id", $orgId);
                });
            }
        });
    }

    /**
     * Apply date window filtering to a date/timestamp column.
     */
    public function applyDateRange(Builder $query, array $context, string $column = 'created_at', bool $onlyWhenExplicit = false): Builder
    {
        if ($onlyWhenExplicit && empty($context['date_from']) && empty($context['date_to'])) {
            return $query;
        }

        if (!empty($context['date_from'])) {
            $query->where($column, '>=', Carbon::parse($context['date_from'])->startOfDay());
        }
        if (!empty($context['date_to'])) {
            $query->where($column, '<=', Carbon::parse($context['date_to'])->endOfDay());
        }

        return $query;
    }

    /**
     * Resolve explicit or default date range strings.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public function resolveDateWindow(?string $from, ?string $to, string $granularity = 'MONTHLY'): array
    {
        if (empty($from) && empty($to)) {
            return [null, null];
        }

        try {
            $parsedFrom = $from ? Carbon::parse($from)->toDateString() : null;
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'date_from' => ['Invalid date_from format. Expected YYYY-MM-DD.'],
            ]);
        }

        try {
            $parsedTo = $to ? Carbon::parse($to)->toDateString() : null;
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'date_to' => ['Invalid date_to format. Expected YYYY-MM-DD.'],
            ]);
        }

        if ($parsedFrom && $parsedTo && $parsedFrom > $parsedTo) {
            throw ValidationException::withMessages([
                'date_to' => ['date_to must be on or after date_from.'],
            ]);
        }

        return [$parsedFrom, $parsedTo];
    }

    /**
     * Return accessible administrative units optionally filtered by tier level.
     */
    public function getScopedUnits(array $context, ?string $tierLevel = null)
    {
        $query = AdministrativeUnit::query()->where('is_active', true);

        if (!empty($context['requested_unit'])) {
            $path = rtrim((string) $context['requested_unit']->ancestry_path, '/') . '/';
            $query->where('ancestry_path', 'like', $path . '%');
        } elseif (!$context['is_national']) {
            $paths = $context['accessible_paths'];
            if (!in_array('/', $paths, true)) {
                $query->where(function ($q) use ($paths) {
                    foreach ($paths as $p) {
                        $norm = rtrim((string) $p, '/') . '/';
                        $q->orWhere('ancestry_path', 'like', $norm . '%');
                    }
                });
            }
        }

        if ($tierLevel) {
            $query->where('tier_level', strtoupper($tierLevel));
        }

        return $query->orderBy('ancestry_path')->orderBy('name_en')->get([
            'id',
            'parent_id',
            'code',
            'name_en',
            'name_bn',
            'tier_level',
            'ancestry_path',
            'latitude',
            'longitude',
        ]);
    }

    public function buildMetadataPayload(array $context, array $dataSources, array $completenessNotices, string $methodology): array
    {
        return [
            'generated_at' => now()->toIso8601String(),
            'timezone' => config('app.timezone', 'Asia/Dhaka'),
            'scope' => [
                'is_national' => $context['is_national'],
                'is_external_partner_anonymized' => $context['is_external_partner'],
                'tier_level' => $context['scope_summary']['tier_level'] ?? 'NATIONAL',
                'name_en' => $context['scope_summary']['name_en'] ?? 'National',
                'name_bn' => $context['scope_summary']['name_bn'] ?? 'জাতীয় পর্যায়',
                'ancestry_path' => $context['scope_summary']['ancestry_path'] ?? '/',
            ],
            'applied_filters' => array_filter([
                'administrative_unit_id' => $context['administrative_unit_id'],
                'division_id' => $context['division_id'],
                'district_id' => $context['district_id'],
                'upazila_id' => $context['upazila_id'],
                'union_id' => $context['union_id'],
                'organization_id' => $context['organization_id'],
                'organization_name' => $context['organization_name'],
                'disaster_event_id' => $context['disaster_event_id'],
                'disaster_category' => $context['disaster_category'],
                'beneficiary_category' => $context['beneficiary_category'],
                'beneficiary_status' => $context['beneficiary_status'],
                'project_id' => $context['project_id'],
                'project_status' => $context['project_status'],
                'relief_category_id' => $context['relief_category_id'],
                'relief_status' => $context['relief_status'],
                'assessment_status' => $context['assessment_status'],
                'time_granularity' => $context['time_granularity'],
                'date_from' => $context['date_from'],
                'date_to' => $context['date_to'],
                'include_unverified' => $context['include_unverified'] ? true : null,
            ], fn ($v) => $v !== null && $v !== ''),
            'data_sources' => $dataSources,
            'completeness_notices' => $completenessNotices,
            'methodology_notes' => $methodology,
        ];
    }

    protected function hasAnyRole(User $user, array $roles): bool
    {
        foreach ($roles as $role) {
            if ($user->hasRole($role)) {
                return true;
            }
        }

        return false;
    }
}
