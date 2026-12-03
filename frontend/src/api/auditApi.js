import axiosClient from './axiosClient';
import { ENDPOINTS } from './endpoints';

export const auditApi = {
  getDashboard: (params = {}) => axiosClient.get(ENDPOINTS.AUDIT.DASHBOARD, { params }),
  getLookups: () => axiosClient.get(ENDPOINTS.AUDIT.LOOKUPS),
  verifyIntegrity: (limit = 500) =>
    axiosClient.post(`${ENDPOINTS.AUDIT.INTEGRITY_VERIFY}?limit=${encodeURIComponent(limit)}`),

  getLogs: (params = {}) => axiosClient.get(ENDPOINTS.AUDIT.LOGS, { params }),
  getLogDetail: (id) => axiosClient.get(ENDPOINTS.AUDIT.LOG_DETAIL(id)),
  getPiiAccessLogs: (params = {}) => axiosClient.get(ENDPOINTS.AUDIT.PII_ACCESS, { params }),

  getUserActivityReport: (params = {}) => axiosClient.get(ENDPOINTS.AUDIT.REPORT_USER_ACTIVITY, { params }),
  getAdministrativeActivityReport: (params = {}) => axiosClient.get(ENDPOINTS.AUDIT.REPORT_ADMIN_ACTIVITY, { params }),
  getRecordModificationReport: (params = {}) => axiosClient.get(ENDPOINTS.AUDIT.REPORT_RECORD_MODIFICATION, { params }),
  getApprovalHistoryReport: (params = {}) => axiosClient.get(ENDPOINTS.AUDIT.REPORT_APPROVAL_HISTORY, { params }),
  getSecurityEventsReport: (params = {}) => axiosClient.get(ENDPOINTS.AUDIT.REPORT_SECURITY_EVENTS, { params }),

  exportLogs: (payload) =>
    axiosClient.post(ENDPOINTS.AUDIT.EXPORT, payload, {
      responseType: 'blob',
    }),
};

export default auditApi;
