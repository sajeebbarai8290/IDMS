<?php

namespace App\Modules\Beneficiary\Policies;

use App\Core\Models\User;
use App\Core\Services\AdministrativeScopeService;
use App\Modules\Beneficiary\Models\Household;

/**
 * Class HouseholdPolicy
 *
 * Enforces 7-tier hierarchical data scoping and gated PII decryption rules.
 *
 * @package App\Modules\Beneficiary\Policies
 */
class HouseholdPolicy
{
    public function __construct(
        protected AdministrativeScopeService $scopeService
    ) {}

    /**
     * Determine whether the user can view any households.
     */
    public function viewAny(User $user): bool
    {
        return in_array($user->role_code, [
            'ROLE_SUPER_ADMIN',
            'ROLE_MINISTRY_EXECUTIVE',
            'ROLE_NEOC_DIRECTOR',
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
            'ROLE_TAG_OFFICER',
            'ROLE_FIELD_ENUMERATOR',
            'ROLE_DATA_ENTRY_OPERATOR',
            'ROLE_SHELTER_MANAGER',
            'ROLE_NATIONAL_AUDITOR',
            'ROLE_EXTERNAL_PARTNER',
        ], true) || $user->hasPermission('beneficiary.household.view');
    }

    /**
     * Determine whether the user can view a specific household.
     */
    public function view(User $user, Household $household): bool
    {
        if ($user->isNationalScope()) {
            return true;
        }

        $ancestryPath = $household->administrativeUnit?->ancestry_path ?? '/';
        return $this->scopeService->canAccessScope($user, $ancestryPath);
    }

    /**
     * Determine whether the user can create households.
     */
    public function create(User $user): bool
    {
        if ($user->hasRole('ROLE_SUPER_ADMIN')) {
            return false;
        }

        return in_array($user->role_code, [
            'ROLE_MINISTRY_EXECUTIVE',
            'ROLE_DDM_DIRECTOR_GENERAL',
            'ROLE_DEPUTY_COMMISSIONER',
            'ROLE_DRRO',
            'ROLE_UNO',
            'ROLE_PIO',
            'ROLE_UP_CHAIRMAN',
            'ROLE_UP_SECRETARY',
            'ROLE_FIELD_ENUMERATOR',
            'ROLE_DATA_ENTRY_OPERATOR',
            'ROLE_SHELTER_MANAGER',
        ], true) || $user->hasPermission('beneficiary.household.create');
    }

    /**
     * Determine whether the user can update the household.
     */
    public function update(User $user, Household $household): bool
    {
        if ($user->hasRole('ROLE_SUPER_ADMIN')) {
            return false;
        }

        if (!$this->view($user, $household)) {
            return false;
        }

        return in_array($user->role_code, [
            'ROLE_DRRO',
            'ROLE_UNO',
            'ROLE_PIO',
            'ROLE_UP_CHAIRMAN',
            'ROLE_UP_SECRETARY',
            'ROLE_FIELD_ENUMERATOR',
            'ROLE_DATA_ENTRY_OPERATOR',
            'ROLE_SHELTER_MANAGER',
        ], true) || $user->hasPermission('beneficiary.household.update');
    }

    /**
     * Determine whether the user can delete the household.
     */
    public function delete(User $user, Household $household): bool
    {
        if ($user->hasRole('ROLE_SUPER_ADMIN')) {
            return false;
        }

        if (!$this->view($user, $household)) {
            return false;
        }

        // Only PIO and DRRO (or explicitly authorized officers) can soft-delete master records
        return in_array($user->role_code, [
            'ROLE_DRRO',
            'ROLE_PIO',
        ], true) || $user->hasPermission('beneficiary.household.delete');
    }

    /**
     * Determine whether the user can decrypt and view cleartext citizen PII.
     */
    public function decryptPii(User $user, Household $household): bool
    {
        if ($user->hasRole('ROLE_SUPER_ADMIN')) {
            return false;
        }

        if (!$this->view($user, $household)) {
            return false;
        }

        // PII decryption is strictly limited to authorized operational & audit roles
        return in_array($user->role_code, [
            'ROLE_DRRO',
            'ROLE_UNO',
            'ROLE_PIO',
            'ROLE_UP_SECRETARY',
            'ROLE_TAG_OFFICER',
            'ROLE_NATIONAL_AUDITOR',
        ], true) || $user->hasPermission('beneficiary.pii.decrypt');
    }

    /**
     * Determine whether the user can override duplicate suspect flags.
     */
    public function overrideDuplicate(User $user, Household $household): bool
    {
        if ($user->hasRole('ROLE_SUPER_ADMIN')) {
            return false;
        }

        if (!$this->view($user, $household)) {
            return false;
        }

        return in_array($user->role_code, [
            'ROLE_DRRO',
            'ROLE_PIO',
        ], true) || $user->hasPermission('beneficiary.dedup.override');
    }

    /**
     * Final relief entitlement approval requires jurisdiction scope, statutory role,
     * Super Admin blackout, and 4-eye separation of duties (creator cannot self-approve).
     */
    public function finalApprove(User $user, Household $household): bool
    {
        if ($user->hasRole('ROLE_SUPER_ADMIN')) {
            return false;
        }

        if (!$this->view($user, $household)) {
            return false;
        }

        // 4-eye separation of duties: creator cannot self-approve
        if ($household->created_by !== null && $household->created_by === $user->id) {
            return false;
        }

        return in_array($user->role_code, [
            'ROLE_MINISTRY_EXECUTIVE',
            'ROLE_DDM_DIRECTOR_GENERAL',
            'ROLE_DEPUTY_COMMISSIONER',
            'ROLE_DRRO',
            'ROLE_UNO',
            'ROLE_PIO',
        ], true) || $user->hasPermission('beneficiary.household.approve');
    }

    /**
     * Determine whether the user can export household datasets.
     */
    public function export(User $user): bool
    {
        return in_array($user->role_code, [
            'ROLE_SUPER_ADMIN',
            'ROLE_MINISTRY_EXECUTIVE',
            'ROLE_NEOC_DIRECTOR',
            'ROLE_DDM_DIRECTOR_GENERAL',
            'ROLE_DDM_RELIEF_DIRECTOR',
            'ROLE_DDM_PLANNING_DIRECTOR',
            'ROLE_DDM_PLANNING_OFFICER',
            'ROLE_DIVISIONAL_COMMISSIONER',
            'ROLE_DEPUTY_COMMISSIONER',
            'ROLE_DRRO',
            'ROLE_UNO',
            'ROLE_PIO',
            'ROLE_NATIONAL_AUDITOR',
            'ROLE_EXTERNAL_PARTNER',
        ], true) || $user->hasPermission('beneficiary.household.export');
    }
}
