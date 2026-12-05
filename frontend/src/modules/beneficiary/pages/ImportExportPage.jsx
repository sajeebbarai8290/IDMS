import React, { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import beneficiaryApi from '../../../api/beneficiaryApi';
import { useAuth } from '../../../hooks/useAuth';
import { useLanguage } from '../../../contexts/LanguageContext';
import { canCreateBeneficiaries, canExportBeneficiaries } from '../utils/beneficiaryPermissions';

export const ImportExportPage = () => {
  const { user } = useAuth();
  const { t } = useLanguage();
  const queryClient = useQueryClient();
  const canImport = canCreateBeneficiaries(user);
  const canExport = canExportBeneficiaries(user);
  const [file, setFile] = useState(null);
  const [csvText, setCsvText] = useState('');
  const [importResult, setImportResult] = useState(null);
  const [activeTab, setActiveTab] = useState('upload'); // 'upload' | 'paste'
  const [downloading, setDownloading] = useState({ template: false, export: false });
  const [downloadError, setDownloadError] = useState('');

  const importFileMutation = useMutation({
    mutationFn: (formData) => beneficiaryApi.importBeneficiaries(formData),
    onSuccess: (res) => {
      setImportResult(res?.data || res);
      queryClient.invalidateQueries(['households']);
    },
    onError: (err) => {
      setImportResult(
        err.response?.data || {
          success: false,
          message: t('ইমপোর্ট ব্যর্থ হয়েছে।', 'Import failed.'),
        }
      );
    },
  });

  const importTextMutation = useMutation({
    mutationFn: (text) => beneficiaryApi.importCsvData(text),
    onSuccess: (res) => {
      setImportResult(res?.data || res);
      queryClient.invalidateQueries(['households']);
    },
    onError: (err) => {
      setImportResult(
        err.response?.data || {
          success: false,
          message: t('ইমপোর্ট ব্যর্থ হয়েছে।', 'Import failed.'),
        }
      );
    },
  });

  const handleFileUpload = (e) => {
    e.preventDefault();
    if (!file) return;
    const formData = new FormData();
    formData.append('file', file);
    importFileMutation.mutate(formData);
  };

  const handleTextUpload = (e) => {
    e.preventDefault();
    if (!csvText.trim()) return;
    importTextMutation.mutate(csvText);
  };

  const isSubmitting = importFileMutation.isLoading || importTextMutation.isLoading;

  return (
    <div className="container py-2" style={{ maxWidth: '960px' }}>
      {/* Title */}
      <div className="d-flex justify-content-between align-items-center mb-4">
        <div>
          <h4 className="fw-bold mb-1">
            <i className="bi bi-file-earmark-excel text-success me-2"></i>
            {t('উপকারভোগী বাল্ক ইমপোর্ট ও এক্সপোর্ট', 'Beneficiary Bulk Import & Export')}
          </h4>
          <p className="text-muted small mb-0">
            {t(
              'একসাথে একাধিক পরিবার নিবন্ধন ও অনুমোদিত তালিকা ডাউনলোড',
              'Batch household registration and approved muster roll export'
            )}
          </p>
        </div>
        <Link to="/beneficiary/households" className="btn btn-outline-secondary btn-sm">
          {t('মাস্টার রেজিস্ট্রি', 'Master Registry')}
        </Link>
      </div>

      <div className="row g-4">
        {/* Import Section */}
        <div className="col-lg-7">
          <div className="card shadow-sm border-0 h-100">
            <div className="card-header bg-white py-3 border-0">
              <h5 className="fw-bold mb-0 text-primary">
                <i className="bi bi-cloud-arrow-up me-2"></i>
                {t('সিএসভি / এক্সেল ইমপোর্ট', 'CSV / Excel Import')}
              </h5>
            </div>
            <div className="card-body pt-0">
              {!canImport ? (
                <div className="alert alert-info mb-0 small">
                  <i className="bi bi-shield-lock me-2"></i>
                  {t(
                    'আপনার বর্তমান ভূমিকা শুধুমাত্র মাস্টার রোল এক্সপোর্ট করার অনুমতিপ্রাপ্ত; ব্যাচ সিএসভি ইমপোর্ট শুধুমাত্র অনুমোদিত নিবন্ধন কর্মকর্তাদের জন্য সীমাবদ্ধ।',
                    'Your current role is permitted for Master Roll export only; batch CSV import is restricted to authorized enrollment officers.'
                  )}
                </div>
              ) : (
                <>
              {/* Tab Selector */}
              <div className="btn-group btn-group-sm w-100 mb-3">
                <button
                  type="button"
                  className={`btn ${activeTab === 'upload' ? 'btn-primary' : 'btn-outline-primary'}`}
                  onClick={() => setActiveTab('upload')}
                >
                  <i className="bi bi-file-earmark-arrow-up me-1"></i> {t('ফাইল আপলোড', 'File Upload')}
                </button>
                <button
                  type="button"
                  className={`btn ${activeTab === 'paste' ? 'btn-primary' : 'btn-outline-primary'}`}
                  onClick={() => setActiveTab('paste')}
                >
                  <i className="bi bi-textarea-t me-1"></i> {t('সরাসরি সিএসভি টেক্সট পেস্ট', 'Paste Raw CSV Text')}
                </button>
              </div>

              {activeTab === 'upload' ? (
                <form onSubmit={handleFileUpload}>
                  <div className="mb-3">
                    <label className="form-label small fw-bold">
                      {t('CSV ফাইল নির্বাচন করুন (.csv)', 'Select CSV File (.csv)')}
                    </label>
                    <input
                      type="file"
                      className="form-control"
                      accept=".csv,text/csv"
                      onChange={(e) => setFile(e.target.files[0])}
                      required
                    />
                    <small className="text-muted">
                      {t('ইউনিকোড (UTF-8) ফরম্যাটের সিএসভি ফাইল সমর্থনযোগ্য।', 'Unicode (UTF-8) CSV files are supported.')}
                    </small>
                  </div>
                  <button type="submit" className="btn btn-success w-100" disabled={!file || isSubmitting}>
                    {isSubmitting
                      ? t('প্রসেস হচ্ছে...', 'Processing...')
                      : t('ফাইল আপলোড ও যাচাই করুন', 'Upload & Validate File')}
                  </button>
                </form>
              ) : (
                <form onSubmit={handleTextUpload}>
                  <div className="mb-3">
                    <label className="form-label small fw-bold">
                      {t('সিএসভি ডাটা পেস্ট করুন', 'Paste CSV Data')}
                    </label>
                    <textarea
                      className="form-control font-monospace small"
                      rows="7"
                      placeholder="hoh_name_en,hoh_name_bn,nid,mobile,gender,dob,admin_code,village,income..."
                      value={csvText}
                      onChange={(e) => setCsvText(e.target.value)}
                      required
                    ></textarea>
                  </div>
                  <button type="submit" className="btn btn-success w-100" disabled={!csvText.trim() || isSubmitting}>
                    {isSubmitting
                      ? t('প্রসেস হচ্ছে...', 'Processing...')
                      : t('ডাটা ইমপোর্ট সম্পন্ন করুন', 'Complete Data Import')}
                  </button>
                </form>
              )}

              {/* Import Results Banner */}
              {importResult && (
                <div className={`alert mt-4 ${importResult.created > 0 ? 'alert-success' : 'alert-danger'}`}>
                  <h6 className="fw-bold mb-1">
                    <i
                      className={`bi ${importResult.created > 0 ? 'bi-check-circle-fill' : 'bi-x-circle-fill'} me-2`}
                    ></i>
                    {importResult.message || t('ইমপোর্ট ফলাফল:', 'Import Result:')}
                  </h6>
                  <p className="mb-1 small">
                    {t('মোট প্রসেসকৃত:', 'Total Processed:')} <strong>{importResult.processed || 0}</strong> •{' '}
                    {t('সফল নিবন্ধন:', 'Created:')} <strong>{importResult.created || 0}</strong> •{' '}
                    {t('ত্রুটি:', 'Failed:')} <strong>{importResult.failed || 0}</strong>
                  </p>

                  {importResult.errors && importResult.errors.length > 0 && (
                    <div className="mt-3">
                      <small className="fw-bold d-block mb-1 text-danger">
                        {t('ত্রুটিযুক্ত রেকর্ডের বিবরণ:', 'Error Details:')}
                      </small>
                      <div className="table-responsive bg-white rounded border">
                        <table className="table table-sm table-bordered mb-0 small">
                          <thead className="table-light">
                            <tr>
                              <th>{t('লাইন নং', 'Row')}</th>
                              <th>{t('ফিল্ড', 'Field')}</th>
                              <th>{t('কারণের বিবরণ', 'Reason')}</th>
                            </tr>
                          </thead>
                          <tbody>
                            {importResult.errors.map((err, idx) => (
                              <tr key={idx}>
                                <td className="text-center font-monospace">{err.row}</td>
                                <td>{err.field}</td>
                                <td className="text-danger">{err.message}</td>
                              </tr>
                            ))}
                          </tbody>
                        </table>
                      </div>
                    </div>
                  )}
                </div>
              )}
                </>
              )}
            </div>
          </div>
        </div>

        {/* Template & Export Section */}
        <div className="col-lg-5">
          {downloadError && (
            <div className="alert alert-danger py-2 small mb-3">{downloadError}</div>
          )}
          {/* Download Sample Template */}
          <div className="card shadow-sm border-0 mb-4">
            <div className="card-header bg-white py-3 border-0">
              <h5 className="fw-bold mb-0 text-success">
                <i className="bi bi-file-earmark-arrow-down me-2"></i>
                {t('নমুনা টেমপ্লেট', 'Sample Template')}
              </h5>
            </div>
            <div className="card-body pt-0">
              <p className="small text-muted mb-3">
                {t(
                  'সঠিক ফরম্যাটে তথ্য প্রস্তুত করার জন্য নিচের নির্ধারিত সরকারি সিএসভি টেমপ্লেটটি ডাউনলোড করুন:',
                  'Download the official CSV template below to prepare records in the required format:'
                )}
              </p>
              <button
                type="button"
                disabled={downloading.template}
                onClick={async () => {
                  setDownloadError('');
                  setDownloading((p) => ({ ...p, template: true }));
                  try {
                    await beneficiaryApi.downloadTemplate();
                  } catch (err) {
                    setDownloadError(err?.response?.data?.message || err?.message || 'Download failed.');
                  } finally {
                    setDownloading((p) => ({ ...p, template: false }));
                  }
                }}
                className="btn btn-outline-success w-100 mb-2"
              >
                <i className="bi bi-download me-2"></i>
                {downloading.template
                  ? t('ডাউনলোড হচ্ছে...', 'Downloading...')
                  : t('সিএসভি টেমপ্লেট ডাউনলোড করুন (.csv)', 'Download CSV Template (.csv)')}
              </button>
              <div className="bg-light p-2 rounded small text-muted">
                <strong>{t('কলামের ক্রম:', 'Column Order:')}</strong> hoh_name_en, hoh_name_bn, nid, mobile, gender, dob, admin_code, village,
                present_address, income, member_count, has_elderly, has_disabled, is_displaced
              </div>
            </div>
          </div>

          {/* Export Muster Roll */}
          {canExport && (
            <div className="card shadow-sm border-0">
              <div className="card-header bg-white py-3 border-0">
                <h5 className="fw-bold mb-0 text-dark">
                  <i className="bi bi-file-earmark-spreadsheet me-2"></i>
                  {t('অনুমোদিত মাস্টার রোল এক্সপোর্ট', 'Export Approved Master Roll')}
                </h5>
              </div>
              <div className="card-body pt-0">
                <p className="small text-muted mb-3">
                  {t(
                    'ত্রাণ বিতরণের জন্য ফিল্ড অফিসারদের স্বাক্ষর গ্রহণ উপযোগী সরকারি মাস্টার রোল এক্সেল/সিএসভি ফরম্যাটে ডাউনলোড করুন:',
                    'Download the official muster roll in CSV/Excel format ready for field officer distribution and signature collection:'
                  )}
                </p>
                <button
                  type="button"
                  disabled={downloading.export}
                  onClick={async () => {
                    setDownloadError('');
                    setDownloading((p) => ({ ...p, export: true }));
                    try {
                      await beneficiaryApi.downloadExport();
                    } catch (err) {
                      setDownloadError(err?.response?.data?.message || err?.message || 'Export failed.');
                    } finally {
                      setDownloading((p) => ({ ...p, export: false }));
                    }
                  }}
                  className="btn btn-primary w-100"
                >
                  <i className="bi bi-file-earmark-arrow-down-fill me-2"></i>
                  {downloading.export
                    ? t('এক্সপোর্ট হচ্ছে...', 'Exporting...')
                    : t('সম্পূর্ণ মাস্টার রোল এক্সপোর্ট (CSV)', 'Export Full Master Roll (CSV)')}
                </button>
              </div>
            </div>
          )}
        </div>
      </div>
    </div>
  );
};

export default ImportExportPage;
