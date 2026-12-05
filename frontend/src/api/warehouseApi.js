import apiClient from './axiosClient';
import { ENDPOINTS } from './endpoints';

export const warehouseApi = {
  getDashboard: () => apiClient.get(ENDPOINTS.WAREHOUSE.DASHBOARD),

  getLookups: () => apiClient.get(ENDPOINTS.WAREHOUSE.LOOKUPS),

  getGeoJson: (params = {}) => apiClient.get(ENDPOINTS.WAREHOUSE.GEOJSON, { params }),

  getAlerts: (params = {}) => apiClient.get(ENDPOINTS.WAREHOUSE.ALERTS, { params }),

  getReports: (params = {}) => apiClient.get(ENDPOINTS.WAREHOUSE.REPORTS, { params }),

  exportLedgerCsv: (params = {}) =>
    apiClient.get(ENDPOINTS.WAREHOUSE.EXPORT_LEDGER, {
      params,
      responseType: 'blob',
    }),

  // Facilities
  getFacilities: (params = {}) => apiClient.get(ENDPOINTS.WAREHOUSE.FACILITIES, { params }),

  getFacility: (id) => apiClient.get(ENDPOINTS.WAREHOUSE.FACILITY_DETAIL(id)),

  createFacility: (payload) => apiClient.post(ENDPOINTS.WAREHOUSE.FACILITIES, payload),

  updateFacility: (id, payload) => apiClient.put(ENDPOINTS.WAREHOUSE.FACILITY_DETAIL(id), payload),

  // Items / Commodities
  getItems: (params = {}) => apiClient.get(ENDPOINTS.WAREHOUSE.ITEMS, { params }),

  createItem: (payload) => apiClient.post(ENDPOINTS.WAREHOUSE.ITEMS, payload),

  updateItem: (id, payload) => apiClient.put(ENDPOINTS.WAREHOUSE.ITEM_DETAIL(id), payload),

  // Stock Balances & Ledger
  getInventories: (params = {}) => apiClient.get(ENDPOINTS.WAREHOUSE.INVENTORIES, { params }),

  getTransactions: (params = {}) => apiClient.get(ENDPOINTS.WAREHOUSE.TRANSACTIONS, { params }),

  recordAdjustment: (payload) => apiClient.post(ENDPOINTS.WAREHOUSE.TRANSACTION_ADJUSTMENT, payload),

  // Procurement & Receiving (GRN)
  getReceipts: (params = {}) => apiClient.get(ENDPOINTS.WAREHOUSE.RECEIPTS, { params }),

  createReceipt: (formDataOrPayload) => {
    const config = formDataOrPayload instanceof FormData
      ? { headers: { 'Content-Type': 'multipart/form-data' } }
      : {};
    return apiClient.post(ENDPOINTS.WAREHOUSE.RECEIPTS, formDataOrPayload, config);
  },

  verifyReceipt: (id, payload = {}) => apiClient.post(ENDPOINTS.WAREHOUSE.RECEIPT_VERIFY(id), payload),

  rejectReceipt: (id, payload) => apiClient.post(ENDPOINTS.WAREHOUSE.RECEIPT_REJECT(id), payload),

  downloadReceiptAttachment: (id) =>
    apiClient.get(ENDPOINTS.WAREHOUSE.RECEIPT_ATTACHMENT(id), {
      responseType: 'blob',
    }),

  // Inter-Warehouse Transfers
  getTransfers: (params = {}) => apiClient.get(ENDPOINTS.WAREHOUSE.TRANSFERS, { params }),

  createTransfer: (payload) => apiClient.post(ENDPOINTS.WAREHOUSE.TRANSFERS, payload),

  approveTransfer: (id) => apiClient.post(ENDPOINTS.WAREHOUSE.TRANSFER_APPROVE(id)),

  dispatchTransfer: (id, payload = {}) => apiClient.post(ENDPOINTS.WAREHOUSE.TRANSFER_DISPATCH(id), payload),

  receiveTransfer: (id, payload = {}) => apiClient.post(ENDPOINTS.WAREHOUSE.TRANSFER_RECEIVE(id), payload),

  cancelTransfer: (id, payload) => apiClient.post(ENDPOINTS.WAREHOUSE.TRANSFER_CANCEL(id), payload),

  // Relief Allocation Integration
  getReliefAllocations: (params = {}) => apiClient.get(ENDPOINTS.WAREHOUSE.RELIEF_ALLOCATIONS, { params }),

  issueAgainstReliefAllocation: (allocationId, payload) =>
    apiClient.post(ENDPOINTS.WAREHOUSE.RELIEF_ISSUE(allocationId), payload),
};
