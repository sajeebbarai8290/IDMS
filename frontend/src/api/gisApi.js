import apiClient from './axiosClient';
import { ENDPOINTS } from './endpoints';

export const gisApi = {
  getDashboard: () => apiClient.get(ENDPOINTS.GIS.DASHBOARD),

  getGeoServerStatus: () => apiClient.get(ENDPOINTS.GIS.GEOSERVER_STATUS),

  getAdminUnits: (params = {}) => apiClient.get(ENDPOINTS.ADMIN_UNITS, { params }),

  getLayerFeatures: (layerCode, params = {}) =>
    apiClient.get(ENDPOINTS.GIS.LAYER_FEATURES(layerCode), { params }),

  getHeatmap: (params = {}) => apiClient.get(ENDPOINTS.GIS.HEATMAP, { params }),

  searchMap: (q, params = {}) => apiClient.get(ENDPOINTS.GIS.SEARCH, { params: { q, ...params } }),

  measureGeometry: (payload) => apiClient.post(ENDPOINTS.GIS.MEASURE, payload),

  findNearest: (params) => apiClient.get(ENDPOINTS.GIS.NEAREST, { params }),

  getSpatialFeatures: (params = {}) => apiClient.get(ENDPOINTS.GIS.FEATURES, { params }),

  createSpatialFeature: (payload) => apiClient.post(ENDPOINTS.GIS.FEATURES, payload),

  deleteSpatialFeature: (id) => apiClient.delete(ENDPOINTS.GIS.FEATURE_DETAIL(id)),

  getGeofences: (params = {}) => apiClient.get(ENDPOINTS.GIS.GEOFENCES, { params }),

  createGeofence: (payload) => apiClient.post(ENDPOINTS.GIS.GEOFENCES, payload),

  checkGeofencePoint: (payload) => apiClient.post(ENDPOINTS.GIS.GEOFENCE_CHECK_POINT, payload),

  deleteGeofence: (id) => apiClient.delete(ENDPOINTS.GIS.GEOFENCE_DETAIL(id)),

  importOfficialBoundaries: (payload) => apiClient.post(ENDPOINTS.GIS.BOUNDARIES_IMPORT, payload),

  getBoundaryHistory: (params = {}) => apiClient.get(ENDPOINTS.GIS.BOUNDARIES_HISTORY, { params }),

  getAdministrativeSummary: (params = {}) => apiClient.get(ENDPOINTS.GIS.ADMIN_SUMMARY, { params }),

  getBeneficiaryDensity: (params = {}) => apiClient.get(ENDPOINTS.GIS.BENEFICIARY_DENSITY, { params }),

  getWarehouseDisasterDistances: (params = {}) =>
    apiClient.get(ENDPOINTS.GIS.WAREHOUSE_DISASTER_DISTANCES, { params }),

  findSpatialIntersections: (payload) => apiClient.post(ENDPOINTS.GIS.INTERSECTIONS, payload),
};

export default gisApi;
