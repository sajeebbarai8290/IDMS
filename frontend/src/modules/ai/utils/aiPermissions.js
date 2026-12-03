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

export const AI_INSIGHT_VIEW_ROLES = [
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

export const AI_REPORT_GENERATE_ROLES = [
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

export const canViewAiInsights = (user) =>
  hasPerm(user, 'ai.insight.view') || hasAnyRole(user, AI_INSIGHT_VIEW_ROLES);

export const canGenerateAiReports = (user) => {
  if (getUserRoles(user).includes('ROLE_EXTERNAL_PARTNER') && !getUserRoles(user).includes('ROLE_SUPER_ADMIN')) {
    return false;
  }
  return hasPerm(user, 'ai.report.generate') || hasAnyRole(user, AI_REPORT_GENERATE_ROLES);
};

export const canConfigureAiModel = (user) =>
  hasPerm(user, 'ai.model.configure') || getUserRoles(user).includes('ROLE_SUPER_ADMIN');

export const formatAiApiError = (err, fallback = 'Request failed.') => {
  const data = err?.response?.data;
  if (data?.errors && typeof data.errors === 'object') {
    const first = Object.values(data.errors).flat()[0];
    if (first) return String(first);
  }
  return data?.error?.message || data?.message || err?.message || fallback;
};
