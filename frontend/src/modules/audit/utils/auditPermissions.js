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

export const AUDIT_VIEW_ROLES = [
  'ROLE_SUPER_ADMIN',
  'ROLE_MINISTRY_EXECUTIVE',
  'ROLE_NATIONAL_AUDITOR',
  'ROLE_DDM_DIRECTOR_GENERAL',
  'ROLE_DEPUTY_COMMISSIONER',
  'ROLE_DRRO',
  'ROLE_UNO',
  'ROLE_PIO',
];

export const AUDIT_PII_VIEW_ROLES = [...AUDIT_VIEW_ROLES];

export const AUDIT_EXPORT_ROLES = [
  'ROLE_SUPER_ADMIN',
  'ROLE_MINISTRY_EXECUTIVE',
  'ROLE_NATIONAL_AUDITOR',
  'ROLE_DDM_DIRECTOR_GENERAL',
  'ROLE_DEPUTY_COMMISSIONER',
  'ROLE_DRRO',
];

export const AUDIT_NATIONAL_ROLES = [
  'ROLE_SUPER_ADMIN',
  'ROLE_MINISTRY_EXECUTIVE',
  'ROLE_NATIONAL_AUDITOR',
  'ROLE_DDM_DIRECTOR_GENERAL',
];

export const canViewAuditLogs = (user) =>
  hasPerm(user, 'audit.log.view') || hasAnyRole(user, AUDIT_VIEW_ROLES);

export const canViewPiiAuditLogs = (user) =>
  hasPerm(user, 'audit.pii_access.view') || hasAnyRole(user, AUDIT_PII_VIEW_ROLES);

export const canExportAuditLogs = (user) =>
  hasPerm(user, 'audit.log.export') || hasAnyRole(user, AUDIT_EXPORT_ROLES);

export const canVerifyAuditIntegrity = (user) =>
  hasAnyRole(user, AUDIT_NATIONAL_ROLES) && canViewAuditLogs(user);

export const SEVERITY_META = {
  CRITICAL: { badge: 'bg-danger', en: 'Critical', bn: 'অতি জরুরি' },
  HIGH: { badge: 'bg-warning text-dark', en: 'High', bn: 'উচ্চ' },
  MEDIUM: { badge: 'bg-primary', en: 'Medium', bn: 'মাঝারি' },
  LOW: { badge: 'bg-info text-dark', en: 'Low', bn: 'নিম্ন' },
  INFO: { badge: 'bg-secondary', en: 'Info', bn: 'তথ্য' },
};

export const EVENT_TYPE_META = {
  AUTH: { badge: 'bg-dark', en: 'Authentication', bn: 'প্রমাণীকরণ' },
  CREATE: { badge: 'bg-success', en: 'Create', bn: 'সৃষ্টি' },
  UPDATE: { badge: 'bg-primary', en: 'Update', bn: 'হালনাগাদ' },
  DELETE: { badge: 'bg-danger', en: 'Delete / Archive', bn: 'মুছে ফেলা / আর্কাইভ' },
  APPROVAL: { badge: 'bg-success', en: 'Approval / Decision', bn: 'অনুমোদন / সিদ্ধান্ত' },
  VERIFICATION: { badge: 'bg-info text-dark', en: 'Verification', bn: 'যাচাইকরণ' },
  PII_ACCESS: { badge: 'bg-warning text-dark', en: 'PII Decryption', bn: 'ব্যক্তিগত তথ্য প্রবেশ' },
  RELIEF_DISTRIBUTION: { badge: 'bg-success', en: 'Relief & Distribution', bn: 'ত্রাণ ও বিতরণ' },
  INVENTORY: { badge: 'bg-secondary', en: 'Inventory Ledger', bn: 'মজুদ লেনদেন' },
  RBAC: { badge: 'bg-danger', en: 'Role & Permission', bn: 'ভূমিকা ও অনুমতি' },
  DOCUMENT_ACCESS: { badge: 'bg-warning text-dark', en: 'Sensitive Document', bn: 'গোপনীয় নথি প্রবেশ' },
  CONFIGURATION: { badge: 'bg-dark', en: 'Configuration', bn: 'কনফিগারেশন' },
  AUDIT_ACCESS: { badge: 'bg-secondary', en: 'Audit Access', bn: 'অডিট প্রবেশ' },
  EXPORT: { badge: 'bg-info text-dark', en: 'Data Export', bn: 'ডাটা এক্সপোর্ট' },
  SECURITY: { badge: 'bg-danger', en: 'Security Event', bn: 'নিরাপত্তা ঘটনা' },
  SYSTEM: { badge: 'bg-light text-dark border', en: 'System', bn: 'সিস্টেম' },
};

export const formatAuditApiError = (err, fallback = 'Audit request failed.') => {
  const data = err?.response?.data;
  if (data?.details && typeof data.details === 'object') {
    const first = Object.values(data.details).flat()[0];
    if (first) return String(first);
  }
  if (data?.errors && typeof data.errors === 'object') {
    const first = Object.values(data.errors).flat()[0];
    if (first) return String(first);
  }
  return data?.error?.message || err?.message || data?.message || fallback;
};

export const formatAuditDateTime = (value, lang = 'bn') => {
  if (!value) return '-';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return String(value);

  return new Intl.DateTimeFormat(lang === 'bn' ? 'bn-BD' : 'en-GB', {
    timeZone: 'Asia/Dhaka',
    year: 'numeric',
    month: 'short',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hour12: true,
  }).format(date);
};

export const triggerAuditBlobDownload = (blobData, fileName) => {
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
