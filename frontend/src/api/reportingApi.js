import axiosClient from './axiosClient';
import { ENDPOINTS } from './endpoints';

export const reportingApi = {
  getDashboard: (params = {}) => axiosClient.get(ENDPOINTS.REPORTING.DASHBOARD, { params }),
  getLookups: () => axiosClient.get(ENDPOINTS.REPORTING.LOOKUPS),
  getGeographical: (params = {}) => axiosClient.get(ENDPOINTS.REPORTING.GEOGRAPHICAL, { params }),
  getTimeSeries: (params = {}) => axiosClient.get(ENDPOINTS.REPORTING.TIME_SERIES, { params }),

  getBuilderSchema: () => axiosClient.get(ENDPOINTS.REPORTING.BUILDER_SCHEMA),
  previewReport: (payload) => axiosClient.post(ENDPOINTS.REPORTING.BUILDER_PREVIEW, payload),
  getConfigurations: (params = {}) => axiosClient.get(ENDPOINTS.REPORTING.CONFIGURATIONS, { params }),
  saveConfiguration: (payload) => axiosClient.post(ENDPOINTS.REPORTING.CONFIGURATIONS, payload),
  getConfiguration: (id) => axiosClient.get(ENDPOINTS.REPORTING.CONFIGURATION_DETAIL(id)),
  updateConfiguration: (id, payload) => axiosClient.put(ENDPOINTS.REPORTING.CONFIGURATION_DETAIL(id), payload),
  deleteConfiguration: (id) => axiosClient.delete(ENDPOINTS.REPORTING.CONFIGURATION_DETAIL(id)),

  getSitreps: (params = {}) => axiosClient.get(ENDPOINTS.REPORTING.SITREPS, { params }),
  generateSitrep: (payload) => axiosClient.post(ENDPOINTS.REPORTING.SITREP_GENERATE, payload),
  getSitrep: (id) => axiosClient.get(ENDPOINTS.REPORTING.SITREP_DETAIL(id)),

  getExports: (params = {}) => axiosClient.get(ENDPOINTS.REPORTING.EXPORTS, { params }),
  createExport: (payload) => axiosClient.post(ENDPOINTS.REPORTING.EXPORTS, payload),
  getExport: (id) => axiosClient.get(ENDPOINTS.REPORTING.EXPORT_DETAIL(id)),
  downloadExport: (id) =>
    axiosClient.get(ENDPOINTS.REPORTING.EXPORT_DOWNLOAD(id), {
      responseType: 'blob',
    }),
};

export default reportingApi;
