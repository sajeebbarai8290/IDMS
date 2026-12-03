import axiosClient from './axiosClient';
import { ENDPOINTS } from './endpoints';

export const aiApi = {
  getStatus: () => axiosClient.get(ENDPOINTS.AI.STATUS),
  getConfig: () => axiosClient.get(ENDPOINTS.AI.CONFIG),
  updateConfig: (payload) => axiosClient.put(ENDPOINTS.AI.CONFIG, payload),

  getDashboard: (params = {}) => axiosClient.get(ENDPOINTS.AI.DASHBOARD, { params }),
  getAnalysis: (params = {}) => axiosClient.get(ENDPOINTS.AI.ANALYSIS, { params }),
  getPredictions: (params = {}) => axiosClient.get(ENDPOINTS.AI.PREDICTIONS, { params }),

  getSnapshots: (params = {}) => axiosClient.get(ENDPOINTS.AI.SNAPSHOTS, { params }),
  acknowledgeSnapshot: (id, payload) => axiosClient.post(ENDPOINTS.AI.SNAPSHOT_ACKNOWLEDGE(id), payload),

  askQuery: (payload) => axiosClient.post(ENDPOINTS.AI.QUERY, payload),
  getQueryHistory: (params = {}) => axiosClient.get(ENDPOINTS.AI.QUERIES, { params }),

  getReports: (params = {}) => axiosClient.get(ENDPOINTS.AI.REPORTS, { params }),
  generateReport: (payload) => axiosClient.post(ENDPOINTS.AI.REPORTS, payload),
  getReport: (id) => axiosClient.get(ENDPOINTS.AI.REPORT_DETAIL(id)),
  submitReportReview: (id, payload = {}) => axiosClient.post(ENDPOINTS.AI.REPORT_SUBMIT_REVIEW(id), payload),
  approveReport: (id, payload = {}) => axiosClient.post(ENDPOINTS.AI.REPORT_APPROVE(id), payload),
  rejectReport: (id, payload = {}) => axiosClient.post(ENDPOINTS.AI.REPORT_REJECT(id), payload),
};

export default aiApi;
