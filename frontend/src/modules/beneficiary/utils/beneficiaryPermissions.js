export const BENEFICIARY_VIEW_ROLES = [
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
  'ROLE_TAG_OFFICER',
  'ROLE_FIELD_ENUMERATOR',
  'ROLE_DATA_ENTRY_OPERATOR',
  'ROLE_SHELTER_MANAGER',
  'ROLE_CPP_LEADER',
  'ROLE_EXTERNAL_PARTNER',
];

export const BENEFICIARY_CREATE_ROLES = [
  'ROLE_PIO',
  'ROLE_UP_SECRETARY',
  'ROLE_FIELD_ENUMERATOR',
  'ROLE_DATA_ENTRY_OPERATOR',
  'ROLE_SHELTER_MANAGER',
];

export const BENEFICIARY_UPDATE_ROLES = [
  'ROLE_DRRO',
  'ROLE_UNO',
  'ROLE_PIO',
  'ROLE_UP_CHAIRMAN',
  'ROLE_UP_SECRETARY',
  'ROLE_FIELD_ENUMERATOR',
  'ROLE_DATA_ENTRY_OPERATOR',
  'ROLE_SHELTER_MANAGER',
];

export const BENEFICIARY_DELETE_ROLES = [
  'ROLE_DRRO',
  'ROLE_PIO',
];

export const BENEFICIARY_PII_DECRYPT_ROLES = [
  'ROLE_DRRO',
  'ROLE_UNO',
  'ROLE_PIO',
  'ROLE_UP_SECRETARY',
  'ROLE_TAG_OFFICER',
  'ROLE_NATIONAL_AUDITOR',
];

export const BENEFICIARY_APPROVE_ROLES = [
  'ROLE_MINISTRY_EXECUTIVE',
  'ROLE_DDM_DIRECTOR_GENERAL',
  'ROLE_DEPUTY_COMMISSIONER',
  'ROLE_DRRO',
  'ROLE_UNO',
  'ROLE_PIO',
];

export const BENEFICIARY_DEDUP_OVERRIDE_ROLES = [
  'ROLE_DEPUTY_COMMISSIONER',
  'ROLE_DRRO',
  'ROLE_UNO',
  'ROLE_PIO',
];

export const BENEFICIARY_EXPORT_ROLES = [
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
  'ROLE_EXTERNAL_PARTNER',
];

const hasBlackout = (user) => (user?.roles || []).includes('ROLE_SUPER_ADMIN');

export const canViewBeneficiaries = (user) => {
  if (!user) return false;
  const roles = user.roles || [];
  return roles.some((r) => BENEFICIARY_VIEW_ROLES.includes(r));
};

export const canCreateBeneficiaries = (user) => {
  if (!user || hasBlackout(user)) return false;
  const roles = user.roles || [];
  return roles.some((r) => BENEFICIARY_CREATE_ROLES.includes(r));
};

export const canUpdateBeneficiaries = (user) => {
  if (!user || hasBlackout(user)) return false;
  const roles = user.roles || [];
  return roles.some((r) => BENEFICIARY_UPDATE_ROLES.includes(r));
};

export const canDeleteBeneficiaries = (user) => {
  if (!user || hasBlackout(user)) return false;
  const roles = user.roles || [];
  return roles.some((r) => BENEFICIARY_DELETE_ROLES.includes(r));
};

export const canDecryptPii = (user) => {
  if (!user || hasBlackout(user)) return false;
  const roles = user.roles || [];
  return roles.some((r) => BENEFICIARY_PII_DECRYPT_ROLES.includes(r));
};

export const canFinalApproveBeneficiaries = (user, createdById = null) => {
  if (!user || hasBlackout(user)) return false;
  if (createdById && user.id && createdById === user.id) return false;
  const roles = user.roles || [];
  return roles.some((r) => BENEFICIARY_APPROVE_ROLES.includes(r));
};

export const canReviewDuplicates = (user) => {
  if (!user || hasBlackout(user)) return false;
  const roles = user.roles || [];
  return roles.some((r) => BENEFICIARY_DEDUP_OVERRIDE_ROLES.includes(r));
};

export const canExportBeneficiaries = (user) => {
  if (!user) return false;
  const roles = user.roles || [];
  return roles.some((r) => BENEFICIARY_EXPORT_ROLES.includes(r));
};
