const getUserRoles = (user) => {
  const roles = [...(user?.roles || [])];
  if (user?.role_code && !roles.includes(user.role_code)) {
    roles.push(user.role_code);
  }
  return roles;
};

const getUserPermissions = (user) => user?.permissions || [];
const hasAnyRole = (user, list) => getUserRoles(user).some((r) => list.includes(r));
const hasPerm = (user, perm) =>
  getUserRoles(user).includes('ROLE_SUPER_ADMIN') || getUserPermissions(user).includes(perm);

export const REPORT_ANALYTICS_VIEW_ROLES = [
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

export const REPORT_ANALYTICS_EXPORT_ROLES = [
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

export const REPORT_SITREP_GENERATE_ROLES = [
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

export const canViewAnalytics = (user) =>
  hasPerm(user, 'report.analytics.view') || hasAnyRole(user, REPORT_ANALYTICS_VIEW_ROLES);

export const canExportAnalytics = (user) =>
  hasPerm(user, 'report.analytics.export') || hasAnyRole(user, REPORT_ANALYTICS_EXPORT_ROLES);

export const canViewSitreps = (user) =>
  hasPerm(user, 'report.sitrep.view') || getUserRoles(user).length > 0;

export const canGenerateSitrep = (user) =>
  hasPerm(user, 'report.sitrep.generate') || hasAnyRole(user, REPORT_SITREP_GENERATE_ROLES);

export const isExternalPartner = (user) =>
  getUserRoles(user).includes('ROLE_EXTERNAL_PARTNER');

export const formatBdt = (value) => {
  const num = Number(value || 0);
  return `৳ ${num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
};

export const formatNumber = (value) => Number(value || 0).toLocaleString('en-US');

export const formatBytes = (bytes) => {
  const n = Number(bytes || 0);
  if (n < 1024) return `${n} B`;
  if (n < 1024 * 1024) return `${(n / 1024).toFixed(1)} KB`;
  return `${(n / (1024 * 1024)).toFixed(2)} MB`;
};

export const formatReportingApiError = (err, fallback = 'Request failed.') => {
  const data = err?.response?.data;
  if (data?.errors && typeof data.errors === 'object') {
    const first = Object.values(data.errors).flat()[0];
    if (first) return String(first);
  }
  return data?.error?.message || data?.message || err?.message || fallback;
};

export const triggerBlobDownload = (blobData, fileName) => {
  const payload = blobData instanceof Blob ? blobData : blobData?.data ?? blobData;
  if (!payload) {
    throw new Error('Empty export payload received from server.');
  }
  const blob = payload instanceof Blob ? payload : new Blob([payload]);
  const url = window.URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.setAttribute('download', fileName);
  document.body.appendChild(link);
  link.click();
  link.remove();
  window.URL.revokeObjectURL(url);
};
