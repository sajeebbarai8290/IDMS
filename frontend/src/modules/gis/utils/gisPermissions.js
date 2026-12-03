const getUserRoles = (user) => {
  const roles = [...(user?.roles || [])];
  if (user?.role_code && !roles.includes(user.role_code)) {
    roles.push(user.role_code);
  }
  return roles;
};

const getUserPermissions = (user) => user?.permissions || [];

const hasPerm = (user, perm) =>
  getUserRoles(user).includes('ROLE_SUPER_ADMIN') ||
  getUserRoles(user).includes('ROLE_MINISTRY_EXECUTIVE') ||
  getUserPermissions(user).includes(perm);

export const canViewGisMap = (user) =>
  Boolean(user) &&
  (hasPerm(user, 'gis.map.view') ||
    hasPerm(user, 'disaster.event.view') ||
    hasPerm(user, 'warehouse.facility.view') ||
    hasPerm(user, 'relief.allocation.view'));

export const canViewBeneficiaryGisLayer = (user) =>
  hasPerm(user, 'gis.beneficiary_layer.view') || hasPerm(user, 'beneficiary.household.view');

export const canManageSpatialFeatures = (user) =>
  hasPerm(user, 'gis.feature.manage') || hasPerm(user, 'disaster.hazard_map.manage');

export const canManageGeofences = (user) =>
  hasPerm(user, 'gis.geofence.manage') || hasPerm(user, 'disaster.hazard_map.manage');

export const canImportOfficialBoundaries = (user) =>
  hasPerm(user, 'gis.boundary.import');

export const formatGisApiError = (err, fallback) => {
  const msg = err?.response?.data?.message || err?.message;
  return msg || fallback;
};
