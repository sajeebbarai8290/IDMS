<?php

namespace App\Modules\Audit\Policies;

use App\Core\Models\AdministrativeUnit;
use App\Core\Models\AuditLog;
use App\Core\Models\User;
use App\Core\Services\AdministrativeScopeService;
use App\Core\Services\AuditService;
use Illuminate\Auth\Access\Response;

/**
 * Class AuditPolicy
 *
 * Enforces RBAC (ROLE_PERMISSION_MATRIX.md Module 16), 7-tier hierarchical
 * jurisdiction scoping, PII access log isolation, and strict immutability.
 */
class AuditPolicy
{
    public const VIEW_ROLES = [
        'ROLE_SUPER_ADMIN',
        'ROLE_MINISTRY_EXECUTIVE',
        'ROLE_NATIONAL_AUDITOR',
        'ROLE_DDM_DIRECTOR_GENERAL',
        'ROLE_DEPUTY_COMMISSIONER',
        'ROLE_DRRO',
        'ROLE_UNO',
        'ROLE_PIO',
    ];

    public const PII_VIEW_ROLES = [
        'ROLE_SUPER_ADMIN',
        'ROLE_MINISTRY_EXECUTIVE',
        'ROLE_NATIONAL_AUDITOR',
        'ROLE_DDM_DIRECTOR_GENERAL',
        'ROLE_DEPUTY_COMMISSIONER',
        'ROLE_DRRO',
        'ROLE_UNO',
        'ROLE_PIO',
    ];

    public const EXPORT_ROLES = [
        'ROLE_SUPER_ADMIN',
        'ROLE_MINISTRY_EXECUTIVE',
        'ROLE_NATIONAL_AUDITOR',
        'ROLE_DDM_DIRECTOR_GENERAL',
        'ROLE_DEPUTY_COMMISSIONER',
        'ROLE_DRRO',
    ];

    public function __construct(
        protected AdministrativeScopeService $scopeService
    ) {}

    public function viewAny(User $user): Response
    {
        if ($user->hasPermission('audit.log.view') || $this->hasAnyRole($user, self::VIEW_ROLES)) {
            return Response::allow();
        }

        return Response::deny('You do not have permission to view audit trail logs.');
    }

    public function viewPiiAccess(User $user): Response
    {
        if ($user->hasPermission('audit.pii_access.view') || $this->hasAnyRole($user, self::PII_VIEW_ROLES)) {
            return Response::allow();
        }

        return Response::deny('You do not have permission to view PII decryption audit logs.');
    }

    public function viewLog(User $user, AuditLog $auditLog): Response
    {
        if (!$this->viewAny($user)->allowed()) {
            return Response::deny('You do not have permission to view audit trail logs.');
        }

        $isPiiEvent = $auditLog->event_type === AuditService::EVENT_PII_ACCESS
            || str_contains(strtoupper((string) $auditLog->action_name), 'PII_DECRYPT');

        if ($isPiiEvent && !$this->viewPiiAccess($user)->allowed()) {
            return Response::deny('You do not have permission to view PII decryption audit logs.');
        }

        if ($user->isNationalScope()) {
            return Response::allow();
        }

        if (!$auditLog->administrative_unit_id) {
            if ($auditLog->user_id && $auditLog->user_id === $user->id) {
                return Response::allow();
            }

            return Response::deny('National/system audit record lies outside your administrative jurisdiction.');
        }

        $unit = AdministrativeUnit::find($auditLog->administrative_unit_id);
        if (!$unit || !$this->scopeService->canAccessScope($user, (string) $unit->ancestry_path)) {
            return Response::deny('Audit log record lies outside your administrative jurisdiction.');
        }

        return Response::allow();
    }

    public function export(User $user): Response
    {
        if ($user->hasPermission('audit.log.export') || $this->hasAnyRole($user, self::EXPORT_ROLES)) {
            return Response::allow();
        }

        return Response::deny('You do not have permission to export audit trail logs.');
    }

    public function verifyIntegrity(User $user): Response
    {
        if ($user->isNationalScope() && $this->viewAny($user)->allowed()) {
            return Response::allow();
        }

        return Response::deny('Only authorized national audit officials may verify the global audit hash chain.');
    }

    public function update(User $user, AuditLog $auditLog): Response
    {
        return Response::deny('Audit trail logs are append-only and cannot be modified.');
    }

    public function delete(User $user, AuditLog $auditLog): Response
    {
        return Response::deny('Audit trail logs are append-only and cannot be deleted.');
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
