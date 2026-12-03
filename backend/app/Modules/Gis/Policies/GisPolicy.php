<?php

namespace App\Modules\Gis\Policies;

use App\Core\Models\User;
use App\Core\Services\AdministrativeScopeService;
use App\Modules\Gis\Models\Geofence;
use App\Modules\Gis\Models\SpatialDatasetSource;
use App\Modules\Gis\Models\SpatialFeature;
use App\Modules\Gis\Models\SpatialLayer;

class GisPolicy
{
    public function __construct(
        protected AdministrativeScopeService $scopeService
    ) {
    }

    public function viewAny(User $user): bool
    {
        return $user->hasRole('ROLE_SUPER_ADMIN')
            || $user->hasRole('ROLE_MINISTRY_EXECUTIVE')
            || $user->hasPermission('gis.map.view')
            || $user->hasPermission('disaster.event.view')
            || $user->hasPermission('warehouse.facility.view')
            || $user->hasPermission('relief.allocation.view');
    }

    public function viewBeneficiaries(User $user): bool
    {
        return $user->hasRole('ROLE_SUPER_ADMIN')
            || $user->hasRole('ROLE_MINISTRY_EXECUTIVE')
            || $user->hasPermission('gis.beneficiary_layer.view')
            || $user->hasPermission('beneficiary.household.view');
    }

    public function manageFeatures(User $user): bool
    {
        return $user->hasRole('ROLE_SUPER_ADMIN')
            || $user->hasRole('ROLE_MINISTRY_EXECUTIVE')
            || $user->hasPermission('gis.feature.manage')
            || $user->hasPermission('disaster.hazard_map.manage')
            || $user->hasPermission('response.operation.create');
    }

    public function manageGeofences(User $user): bool
    {
        return $user->hasRole('ROLE_SUPER_ADMIN')
            || $user->hasRole('ROLE_MINISTRY_EXECUTIVE')
            || $user->hasPermission('gis.geofence.manage')
            || $user->hasPermission('disaster.hazard_map.manage')
            || $user->hasPermission('response.operation.create');
    }

    public function importBoundaries(User $user): bool
    {
        return $user->hasRole('ROLE_SUPER_ADMIN')
            || $user->hasRole('ROLE_MINISTRY_EXECUTIVE')
            || $user->hasPermission('gis.boundary.import');
    }

    public function view(User $user, SpatialFeature|Geofence|SpatialLayer|SpatialDatasetSource $model): bool
    {
        if (!$this->viewAny($user)) {
            return false;
        }

        if ($model instanceof SpatialFeature || $model instanceof Geofence) {
            return $this->inScope($user, $model->administrativeUnit?->ancestry_path);
        }

        return true;
    }

    public function update(User $user, SpatialFeature|Geofence $model): bool
    {
        $can = $model instanceof Geofence ? $this->manageGeofences($user) : $this->manageFeatures($user);
        if (!$can) {
            return false;
        }

        return $this->inScope($user, $model->administrativeUnit?->ancestry_path);
    }

    public function delete(User $user, SpatialFeature|Geofence $model): bool
    {
        return $this->update($user, $model);
    }

    protected function inScope(User $user, ?string $targetPath): bool
    {
        if ($user->isNationalScope() || !$targetPath) {
            return true;
        }

        return $this->scopeService->canAccessScope($user, $targetPath);
    }
}
