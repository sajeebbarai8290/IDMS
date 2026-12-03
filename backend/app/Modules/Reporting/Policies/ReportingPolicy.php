<?php

namespace App\Modules\Reporting\Policies;

use App\Core\Models\User;
use App\Core\Services\AdministrativeScopeService;
use App\Modules\Reporting\Models\ReportConfiguration;
use App\Modules\Reporting\Models\ReportExport;
use App\Modules\Reporting\Models\SituationReport;
use Illuminate\Auth\Access\Response;

/**
 * Enforces RBAC (ROLE_PERMISSION_MATRIX.md Module 15), 7-tier jurisdiction scoping,
 * strict external partner anonymization/aggregation, and cross-organization isolation.
 */
class ReportingPolicy
{
    public const ANALYTICS_VIEW_ROLES = [
        'ROLE_SUPER_ADMIN',
        'ROLE_MINISTRY_EXECUTIVE',
        'ROLE_NEOC_DIRECTOR',
        'ROLE_NATIONAL_AUDITOR',
        'ROLE_DDM_DIRECTOR_GENERAL',
        'ROLE_DDM_RELIEF_DIRECTOR',
        'ROLE_DDM_PLANNING_DIRECTOR',
        'ROLE_DDM_PLANNING_OFFICER',
        'ROLE_DIVISIONAL_COMMISSIONER',
        'ROLE_DEPUTY_COMMISSIONER',
        'ROLE_DRRO',
        'ROLE_UNO',
        'ROLE_PIO',
        'ROLE_UP_CHAIRMAN',
        'ROLE_UP_SECRETARY',
        'ROLE_FIELD_ENUMERATOR',
        'ROLE_TAG_OFFICER',
        'ROLE_WAREHOUSE_OFFICER',
        'ROLE_SHELTER_MANAGER',
        'ROLE_CPP_LEADER',
        'ROLE_VOLUNTEER_RESPONDER',
        'ROLE_EXTERNAL_PARTNER',
    ];

    public const ANALYTICS_EXPORT_ROLES = [
        'ROLE_SUPER_ADMIN',
        'ROLE_MINISTRY_EXECUTIVE',
        'ROLE_NEOC_DIRECTOR',
        'ROLE_NATIONAL_AUDITOR',
        'ROLE_DDM_DIRECTOR_GENERAL',
        'ROLE_DDM_RELIEF_DIRECTOR',
        'ROLE_DDM_PLANNING_DIRECTOR',
        'ROLE_DIVISIONAL_COMMISSIONER',
        'ROLE_DEPUTY_COMMISSIONER',
        'ROLE_DRRO',
        'ROLE_UNO',
        'ROLE_PIO',
        'ROLE_UP_CHAIRMAN',
        'ROLE_UP_SECRETARY',
        'ROLE_TAG_OFFICER',
        'ROLE_WAREHOUSE_OFFICER',
        'ROLE_EXTERNAL_PARTNER',
    ];

    public const SITREP_VIEW_ROLES = [
        'ROLE_SUPER_ADMIN',
        'ROLE_MINISTRY_EXECUTIVE',
        'ROLE_NEOC_DIRECTOR',
        'ROLE_NATIONAL_AUDITOR',
        'ROLE_DDM_DIRECTOR_GENERAL',
        'ROLE_DDM_RELIEF_DIRECTOR',
        'ROLE_DDM_PLANNING_DIRECTOR',
        'ROLE_DDM_PLANNING_OFFICER',
        'ROLE_DIVISIONAL_COMMISSIONER',
        'ROLE_DEPUTY_COMMISSIONER',
        'ROLE_DRRO',
        'ROLE_UNO',
        'ROLE_PIO',
        'ROLE_UP_CHAIRMAN',
        'ROLE_UP_SECRETARY',
        'ROLE_FIELD_ENUMERATOR',
        'ROLE_DATA_ENTRY_OPERATOR',
        'ROLE_TAG_OFFICER',
        'ROLE_WAREHOUSE_OFFICER',
        'ROLE_SHELTER_MANAGER',
        'ROLE_CPP_LEADER',
        'ROLE_VOLUNTEER_RESPONDER',
        'ROLE_EXTERNAL_PARTNER',
    ];

    public const SITREP_GENERATE_ROLES = [
        'ROLE_SUPER_ADMIN',
        'ROLE_MINISTRY_EXECUTIVE',
        'ROLE_NEOC_DIRECTOR',
        'ROLE_DDM_DIRECTOR_GENERAL',
        'ROLE_DDM_RELIEF_DIRECTOR',
        'ROLE_DDM_PLANNING_DIRECTOR',
        'ROLE_DIVISIONAL_COMMISSIONER',
        'ROLE_DEPUTY_COMMISSIONER',
        'ROLE_DRRO',
        'ROLE_UNO',
        'ROLE_PIO',
    ];

    public function __construct(
        protected AdministrativeScopeService $scopeService
    ) {}

    public function viewAnalytics(User $user): Response
    {
        if ($user->hasPermission('report.analytics.view') || $this->hasAnyRole($user, self::ANALYTICS_VIEW_ROLES)) {
            return Response::allow();
        }

        return Response::deny('You do not have permission to view reporting and analytics dashboards.');
    }

    public function exportAnalytics(User $user): Response
    {
        if ($user->hasPermission('report.analytics.export') || $this->hasAnyRole($user, self::ANALYTICS_EXPORT_ROLES)) {
            return Response::allow();
        }

        return Response::deny('You do not have permission to export analytical datasets.');
    }

    public function viewSitreps(User $user): Response
    {
        if ($user->hasPermission('report.sitrep.view') || $this->hasAnyRole($user, self::SITREP_VIEW_ROLES)) {
            return Response::allow();
        }

        return Response::deny('You do not have permission to view situation reports.');
    }

    public function generateSitrep(User $user): Response
    {
        if ($user->hasPermission('report.sitrep.generate') || $this->hasAnyRole($user, self::SITREP_GENERATE_ROLES)) {
            return Response::allow();
        }

        return Response::deny('You do not have permission to generate situation reports.');
    }

    public function viewConfiguration(User $user, ReportConfiguration $config): Response
    {
        if (!$this->viewAnalytics($user)->allowed()) {
            return Response::deny('You do not have permission to view report configurations.');
        }

        if ($config->is_system || $config->visibility === ReportConfiguration::VISIBILITY_NATIONAL) {
            return Response::allow();
        }

        if ($config->owner_user_id === $user->id || $config->created_by === $user->id) {
            return Response::allow();
        }

        if ($config->visibility === ReportConfiguration::VISIBILITY_PRIVATE) {
            return Response::deny('This report configuration is private to its owner.');
        }

        if ($config->visibility === ReportConfiguration::VISIBILITY_ORGANIZATION) {
            if ($user->isNationalScope()) {
                return Response::allow();
            }
            if ($config->organization_id && $user->organization_id && $config->organization_id === $user->organization_id) {
                return Response::allow();
            }

            return Response::deny('This report configuration belongs to another organization.');
        }

        if (!$this->isUnitInJurisdiction($user, $config->administrative_unit_id)) {
            return Response::deny('Report configuration lies outside your administrative jurisdiction.');
        }

        return Response::allow();
    }

    public function saveConfiguration(User $user): Response
    {
        if ($this->isExternalPartnerOnly($user)) {
            return Response::deny('External partners have read-only aggregated analytics access.');
        }

        return $this->viewAnalytics($user);
    }

    public function manageConfiguration(User $user, ReportConfiguration $config): Response
    {
        if ($config->is_system && !$user->isNationalScope()) {
            return Response::deny('System report templates cannot be modified.');
        }

        if ($user->hasRole('ROLE_SUPER_ADMIN') || $user->hasRole('ROLE_MINISTRY_EXECUTIVE')) {
            return Response::allow();
        }

        if ($config->owner_user_id === $user->id || $config->created_by === $user->id) {
            return Response::allow();
        }

        return Response::deny('Only the configuration owner or a national administrator can modify this saved report.');
    }

    public function viewExport(User $user, ReportExport $export): Response
    {
        if (!$this->exportAnalytics($user)->allowed()) {
            return Response::deny('You do not have permission to access report exports.');
        }

        if ($export->requested_by === $user->id) {
            return Response::allow();
        }

        if ($user->isNationalScope()) {
            return Response::allow();
        }

        if ($this->isExternalPartnerOnly($user)) {
            return Response::deny('External partners may only download exports they requested.');
        }

        if ($export->organization_id && $user->organization_id && $export->organization_id !== $user->organization_id) {
            return Response::deny('Cross-organization export access is prohibited.');
        }

        if (!$this->isUnitInJurisdiction($user, $export->administrative_unit_id)) {
            return Response::deny('Report export lies outside your administrative jurisdiction.');
        }

        return Response::allow();
    }

    public function viewSitrep(User $user, SituationReport $sitrep): Response
    {
        if (!$this->viewSitreps($user)->allowed()) {
            return Response::deny('You do not have permission to view situation reports.');
        }

        if ($user->isNationalScope() || $this->isExternalPartnerOnly($user)) {
            if ($this->isExternalPartnerOnly($user) && $sitrep->status !== SituationReport::STATUS_PUBLISHED && $sitrep->status !== SituationReport::STATUS_GENERATED) {
                return Response::deny('Situation report is not available to external partners.');
            }
            return Response::allow();
        }

        if (!$this->isUnitInJurisdiction($user, $sitrep->administrative_unit_id)) {
            return Response::deny('Situation report lies outside your administrative jurisdiction.');
        }

        return Response::allow();
    }

    public function isExternalPartnerOnly(User $user): bool
    {
        return $user->hasRole('ROLE_EXTERNAL_PARTNER') && !$user->isNationalScope();
    }

    public function isUnitInJurisdiction(User $user, ?string $adminUnitId): bool
    {
        if ($user->isNationalScope()) {
            return true;
        }

        if (!$adminUnitId) {
            return false;
        }

        $unit = \App\Core\Models\AdministrativeUnit::find($adminUnitId);
        if (!$unit) {
            return false;
        }

        return $this->scopeService->canAccessScope($user, (string) $unit->ancestry_path);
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
