<?php

namespace App\Modules\Ai\Policies;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\User;
use App\Core\Services\AdministrativeScopeService;
use App\Modules\Ai\Models\AiDecisionSnapshot;
use App\Modules\Ai\Models\AiGeneratedReport;
use Illuminate\Auth\Access\Response;

/**
 * Enforces RBAC (ROLE_PERMISSION_MATRIX.md Module 17: ai.*),
 * 7-tier jurisdiction scoping, cross-organization isolation, and 4-eye governance.
 */
class AiPolicy
{
    public const INSIGHT_VIEW_ROLES = [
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

    public const REPORT_GENERATE_ROLES = [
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

    public const MODEL_CONFIGURE_ROLES = [
        'ROLE_SUPER_ADMIN',
    ];

    public function __construct(
        protected AdministrativeScopeService $scopeService
    ) {}

    public function viewInsights(User $user): Response
    {
        if ($user->hasPermission('ai.insight.view') || $this->hasAnyRole($user, self::INSIGHT_VIEW_ROLES)) {
            return Response::allow();
        }

        return Response::deny('You do not have permission to view AI decision-support insights.');
    }

    public function generateReport(User $user): Response
    {
        if ($this->isExternalPartnerOnly($user)) {
            return Response::deny('External partners have read-only aggregated AI insight access and cannot generate official draft reports.');
        }

        if ($user->hasPermission('ai.report.generate') || $this->hasAnyRole($user, self::REPORT_GENERATE_ROLES)) {
            return Response::allow();
        }

        return Response::deny('You do not have permission to generate or govern AI advisory reports.');
    }

    public function configureModel(User $user): Response
    {
        if ($user->hasPermission('ai.model.configure') || $this->hasAnyRole($user, self::MODEL_CONFIGURE_ROLES)) {
            return Response::allow();
        }

        return Response::deny('Only authorized AI governance administrators may modify AI system configuration.');
    }

    public function viewReport(User $user, AiGeneratedReport $report): Response
    {
        if (!$this->viewInsights($user)->allowed()) {
            return Response::deny('You do not have permission to view AI reports.');
        }

        if ($this->isExternalPartnerOnly($user)) {
            if ($report->status !== AiGeneratedReport::STATUS_APPROVED) {
                return Response::deny('External partners may only view human-approved AI reports.');
            }
            return Response::allow();
        }

        if ($user->isNationalScope()) {
            return Response::allow();
        }

        if ($report->organization_id && $user->organization_id && $report->organization_id !== $user->organization_id) {
            $isCoordinator = $this->hasAnyRole($user, [
                'ROLE_DIVISIONAL_COMMISSIONER',
                'ROLE_DEPUTY_COMMISSIONER',
                'ROLE_DRRO',
                'ROLE_UNO',
                'ROLE_PIO',
            ]);
            if (!$isCoordinator) {
                return Response::deny('Cross-organization AI report access is prohibited.');
            }
        }

        if (!$this->isUnitInJurisdiction($user, $report->administrative_unit_id)) {
            return Response::deny('AI report lies outside your assigned administrative jurisdiction.');
        }

        return Response::allow();
    }

    public function approveReport(User $user, AiGeneratedReport $report): Response
    {
        if (!$this->generateReport($user)->allowed()) {
            return Response::deny('You do not have permission to approve AI reports.');
        }

        if (!$user->isNationalScope() && !$this->isUnitInJurisdiction($user, $report->administrative_unit_id)) {
            return Response::deny('Cannot approve an AI report outside your administrative jurisdiction.');
        }

        if ($report->generated_by === $user->id) {
            return Response::deny('Separation of Duties violation: you cannot approve an AI report you generated.');
        }

        return Response::allow();
    }

    public function acknowledgeSnapshot(User $user, AiDecisionSnapshot $snapshot): Response
    {
        if (!$this->generateReport($user)->allowed()) {
            return Response::deny('You do not have permission to acknowledge AI predictive snapshots.');
        }

        if (!$user->isNationalScope() && !$this->isUnitInJurisdiction($user, $snapshot->administrative_unit_id)) {
            return Response::deny('AI predictive snapshot lies outside your administrative jurisdiction.');
        }

        return Response::allow();
    }

    protected function isExternalPartnerOnly(User $user): bool
    {
        return $user->hasRole('ROLE_EXTERNAL_PARTNER') && !$user->isNationalScope();
    }

    protected function isUnitInJurisdiction(User $user, ?string $adminUnitId): bool
    {
        if ($user->isNationalScope()) {
            return true;
        }

        if (!$adminUnitId) {
            return false;
        }

        $unit = AdministrativeUnit::find($adminUnitId);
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
