import React, { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import reportingApi from '../../../api/reportingApi';
import { useAuth } from '../../../hooks/useAuth';
import { useLanguage } from '../../../contexts/LanguageContext';
import Loader from '../../../components/common/Loader';
import AlertBanner from '../../../components/common/AlertBanner';
import EmptyState from '../../../components/common/EmptyState';
import {
  canExportAnalytics,
  formatBytes,
  formatNumber,
  formatReportingApiError,
  triggerBlobDownload,
} from '../utils/reportingPermissions';

export const ExportCenterPage = () => {
  const { user } = useAuth();
  const { t } = useLanguage();
  const queryClient = useQueryClient();

  const [quickType, setQuickType] = useState('EXECUTIVE_SUMMARY');
  const [quickFormat, setQuickFormat] = useState('XLSX');
  const [asyncMode, setAsyncMode] = useState(false);
  const [feedback, setFeedback] = useState(null);

  const { data: exportsRes, isLoading, error } = useQuery({
    queryKey: ['reporting', 'exports'],
    queryFn: () => reportingApi.getExports(),
  });

  const { data: schemaRes } = useQuery({
    queryKey: ['reporting', 'builderSchema'],
    queryFn: () => reportingApi.getBuilderSchema(),
  });

  const createExportMutation = useMutation({
    mutationFn: () =>
      reportingApi.createExport({
        report_type: quickType,
        format: quickFormat,
        async: asyncMode,
      }),
    onSuccess: (res) => {
      queryClient.invalidateQueries({ queryKey: ['reporting', 'exports'] });
      const exp = res?.data;
      setFeedback({
        variant: 'success',
        message: exp?.status === 'COMPLETED'
          ? t(`এক্সপোর্ট (${exp.export_no}) সম্পন্ন হয়েছে।`, `Export (${exp.export_no}) completed and ready.`)
          : t(`এক্সপোর্ট (${exp?.export_no}) কিউতে যুক্ত হয়েছে।`, `Export (${exp?.export_no}) queued.`),
      });
    },
    onError: (err) => {
      setFeedback({ variant: 'danger', message: formatReportingApiError(err, t('এক্সপোর্ট তৈরি ব্যর্থ।', 'Failed to create export.')) });
    },
  });

  const handleDownload = async (exp) => {
    try {
      const res = await reportingApi.downloadExport(exp.id);
      triggerBlobDownload(res, exp.file_name || `${exp.export_no}.${exp.format.toLowerCase()}`);
    } catch (err) {
      setFeedback({ variant: 'danger', message: formatReportingApiError(err, t('ডাউনলোড ব্যর্থ।', 'Download failed.')) });
    }
  };

  if (isLoading) return <Loader message="এক্সপোর্ট সেন্টার লোড হচ্ছে..." messageEn="Loading Export Center..." />;

  const exports = exportsRes?.data || [];
  const reportTypesCatalog = schemaRes?.data?.report_types || {};
  const reportTypeEntries = Object.entries(reportTypesCatalog);

  return (
    <div className="container-fluid py-3">
      <div className="mb-3">
        <h4 className="fw-bold mb-1">
          <i className="bi bi-file-earmark-arrow-down-fill text-success me-2"></i>
          {t('প্রতিবেদন এক্সপোর্ট ও ডাউনলোড কেন্দ্র (M15)', 'Report Export & Download Center (M15)')}
        </h4>
        <p className="text-muted small mb-0">
          {t(
            'পিডিএফ, এক্সেল (.xlsx), সিএসভি (.csv) ও ওয়ার্ড (.docx) ফরম্যাটে যাচাইকৃত এক্সপোর্ট এবং কিউ অবস্থা',
            'Downloadable PDF, Excel (.xlsx), CSV, and Word (.docx) analytical packages with SHA-256 integrity hashes'
          )}
        </p>
      </div>

      {feedback && <AlertBanner variant={feedback.variant} message={feedback.message} onClose={() => setFeedback(null)} />}
      {error && <AlertBanner variant="danger" message={formatReportingApiError(error)} />}

      {canExportAnalytics(user) && (
        <div className="card border-0 shadow-sm mb-3">
          <div className="card-header bg-white fw-semibold">{t('নতুন এক্সপোর্ট অনুরোধ করুন', 'Request New Report Export')}</div>
          <div className="card-body">
            <div className="row g-2 align-items-end">
              <div className="col-md-5">
                <label className="form-label small fw-semibold mb-1">{t('প্রতিবেদনের ধরন', 'Report Type')}</label>
                <select className="form-select form-select-sm" value={quickType} onChange={(e) => setQuickType(e.target.value)}>
                  {reportTypeEntries.map(([code, meta]) => (
                    <option key={code} value={code}>{t(meta.label_bn, meta.label_en)}</option>
                  ))}
                </select>
              </div>
              <div className="col-md-2">
                <label className="form-label small fw-semibold mb-1">{t('ফরম্যাট', 'Format')}</label>
                <select className="form-select form-select-sm" value={quickFormat} onChange={(e) => setQuickFormat(e.target.value)}>
                  <option value="PDF">PDF (.pdf)</option>
                  <option value="XLSX">Excel (.xlsx)</option>
                  <option value="CSV">CSV (.csv)</option>
                  <option value="DOCX">Word (.docx)</option>
                </select>
              </div>
              <div className="col-md-3">
                <div className="form-check">
                  <input
                    className="form-check-input"
                    type="checkbox"
                    id="asyncExportCheck"
                    checked={asyncMode}
                    onChange={(e) => setAsyncMode(e.target.checked)}
                  />
                  <label className="form-check-label small" htmlFor="asyncExportCheck">
                    {t('ব্যাকগ্রাউন্ড কিউ মোড', 'Queue in Background')}
                  </label>
                </div>
              </div>
              <div className="col-md-2">
                <button
                  type="button"
                  className="btn btn-sm btn-success w-100"
                  disabled={createExportMutation.isPending}
                  onClick={() => createExportMutation.mutate()}
                >
                  <i className="bi bi-cloud-arrow-down me-1"></i>
                  {t('এক্সপোর্ট তৈরি', 'Generate')}
                </button>
              </div>
            </div>
          </div>
        </div>
      )}

      <div className="card border-0 shadow-sm">
        <div className="card-header bg-white fw-semibold">{t('এক্সপোর্ট তালিকা', 'Generated & Queued Exports')}</div>
        {exports.length === 0 ? (
          <div className="p-4"><EmptyState message={t('এখনো কোনো এক্সপোর্ট তৈরি হয়নি।', 'No exports generated yet.')} /></div>
        ) : (
          <div className="table-responsive">
            <table className="table table-hover align-middle mb-0 small">
              <thead className="table-light">
                <tr>
                  <th>{t('এক্সপোর্ট নং', 'Export No')}</th>
                  <th>{t('প্রতিবেদন', 'Report')}</th>
                  <th>{t('ফরম্যাট', 'Format')}</th>
                  <th className="text-end">{t('সারি', 'Rows')}</th>
                  <th className="text-end">{t('আকার', 'Size')}</th>
                  <th>{t('অবস্থা', 'Status')}</th>
                  <th>{t('সময়', 'Generated')}</th>
                  <th className="text-end">{t('ডাউনলোড', 'Action')}</th>
                </tr>
              </thead>
              <tbody>
                {exports.map((exp) => (
                  <tr key={exp.id}>
                    <td>
                      <div className="fw-semibold">{exp.export_no}</div>
                      {exp.sha256_hash && (
                        <div className="text-muted" style={{ fontSize: '0.7rem' }}>
                          SHA-256: {exp.sha256_hash.slice(0, 14)}...
                        </div>
                      )}
                    </td>
                    <td>
                      <div>{t(exp.title_bn, exp.title_en)}</div>
                      <div className="text-muted" style={{ fontSize: '0.72rem' }}>{exp.report_type}</div>
                    </td>
                    <td><span className="badge bg-secondary">{exp.format}</span></td>
                    <td className="text-end">{formatNumber(exp.total_rows)}</td>
                    <td className="text-end">{exp.file_size_bytes ? formatBytes(exp.file_size_bytes) : '—'}</td>
                    <td>
                      <span className={`badge ${exp.status === 'COMPLETED' ? 'bg-success' : exp.status === 'FAILED' ? 'bg-danger' : 'bg-warning text-dark'}`}>
                        {exp.status}
                      </span>
                    </td>
                    <td>{exp.generated_at ? new Date(exp.generated_at).toLocaleString() : '—'}</td>
                    <td className="text-end">
                      {exp.status === 'COMPLETED' && (
                        <button type="button" className="btn btn-sm btn-outline-success" onClick={() => handleDownload(exp)}>
                          <i className="bi bi-download me-1"></i>
                          {t('ডাউনলোড', 'Download')}
                        </button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </div>
  );
};

export default ExportCenterPage;
