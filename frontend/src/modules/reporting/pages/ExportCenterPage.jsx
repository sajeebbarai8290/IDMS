import React, { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import reportingApi from '../../../api/reportingApi';
import { useAuth } from '../../../hooks/useAuth';
import { useLanguage } from '../../../contexts/LanguageContext';
import Loader from '../../../components/common/Loader';
import AlertBanner from '../../../components/common/AlertBanner';
import EmptyState from '../../../components/common/EmptyState';
import ReportingFilterBar from '../components/ReportingFilterBar';
import { PaginationBar } from '../components/AnalyticsCharts';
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

  const [activeTab, setActiveTab] = useState('exports'); // exports | audit
  const [quickType, setQuickType] = useState('EXECUTIVE_SUMMARY');
  const [quickFormat, setQuickFormat] = useState('XLSX');
  const [asyncMode, setAsyncMode] = useState(false);
  const [filters, setFilters] = useState({});
  const [exportsPage, setExportsPage] = useState(1);
  const [auditPage, setAuditPage] = useState(1);
  const [feedback, setFeedback] = useState(null);

  const cleanFilters = Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== '' && v != null));

  const { data: lookupsRes } = useQuery({
    queryKey: ['reporting', 'lookups'],
    queryFn: () => reportingApi.getLookups(),
  });

  const { data: exportsRes, isLoading, error } = useQuery({
    queryKey: ['reporting', 'exports', exportsPage],
    queryFn: () => reportingApi.getExports({ page: exportsPage, per_page: 15 }),
    refetchInterval: (query) => {
      const list = query?.state?.data?.data || [];
      return list.some((e) => e.status === 'PENDING' || e.status === 'PROCESSING') ? 5000 : false;
    },
  });

  const { data: auditRes, isLoading: auditLoading } = useQuery({
    queryKey: ['reporting', 'exportAuditLogs', auditPage],
    queryFn: () => reportingApi.getExportAuditLogs({ page: auditPage, per_page: 15 }),
    enabled: activeTab === 'audit',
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
        filters: cleanFilters,
        async: asyncMode,
      }),
    onSuccess: (res) => {
      queryClient.invalidateQueries({ queryKey: ['reporting', 'exports'] });
      queryClient.invalidateQueries({ queryKey: ['reporting', 'exportAuditLogs'] });
      const exp = res?.data;
      setFeedback({
        variant: 'success',
        message: exp?.status === 'COMPLETED'
          ? t(`এক্সপোর্ট (${exp.export_no}) সম্পন্ন হয়েছে।`, `Export (${exp.export_no}) completed and ready.`)
          : t(`এক্সপোর্ট (${exp?.export_no}) ব্যাকগ্রাউন্ড কিউতে যুক্ত হয়েছে।`, `Export (${exp?.export_no}) queued in background.`),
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
      queryClient.invalidateQueries({ queryKey: ['reporting', 'exportAuditLogs'] });
    } catch (err) {
      setFeedback({ variant: 'danger', message: formatReportingApiError(err, t('ডাউনলোড ব্যর্থ।', 'Download failed.')) });
    }
  };

  if (isLoading) return <Loader message="এক্সপোর্ট সেন্টার লোড হচ্ছে..." messageEn="Loading Export Center..." />;

  const exports = exportsRes?.data || [];
  const exportsPagination = exportsRes?.meta?.pagination || null;
  const auditLogs = auditRes?.data || [];
  const auditPagination = auditRes?.meta?.pagination || null;
  const reportTypesCatalog = schemaRes?.data?.report_types || {};
  const reportTypeEntries = Object.entries(reportTypesCatalog);

  return (
    <div className="container-fluid py-3">
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
          <h4 className="fw-bold mb-1">
            <i className="bi bi-file-earmark-arrow-down-fill text-success me-2"></i>
            {t('প্রতিবেদন এক্সপোর্ট, ইতিহাস ও অডিট কেন্দ্র (M15)', 'Report Export, History & Audit Center (M15)')}
          </h4>
          <p className="text-muted small mb-0">
            {t(
              'পিডিএফ, এক্সেল (.xlsx), সিএসভি (.csv) ও ওয়ার্ড (.docx) ফরম্যাটে যাচাইকৃত এক্সপোর্ট, ব্যাকগ্রাউন্ড কিউ ও অডিট লগ',
              'PDF, Excel (.xlsx), CSV, and Word (.docx) analytical packages with async queue tracking and export audit logs'
            )}
          </p>
        </div>

        <div className="btn-group btn-group-sm">
          <button
            type="button"
            className={`btn ${activeTab === 'exports' ? 'btn-success' : 'btn-outline-success'}`}
            onClick={() => setActiveTab('exports')}
          >
            <i className="bi bi-clock-history me-1"></i>
            {t('এক্সপোর্ট ইতিহাস', 'Export History')}
          </button>
          <button
            type="button"
            className={`btn ${activeTab === 'audit' ? 'btn-dark' : 'btn-outline-dark'}`}
            onClick={() => setActiveTab('audit')}
          >
            <i className="bi bi-shield-lock me-1"></i>
            {t('এক্সপোর্ট অডিট লগ', 'Export Audit Logs')}
          </button>
        </div>
      </div>

      {feedback && <AlertBanner variant={feedback.variant} message={feedback.message} onClose={() => setFeedback(null)} />}
      {error && <AlertBanner variant="danger" message={formatReportingApiError(error)} />}

      {activeTab === 'exports' && (
        <>
          {canExportAnalytics(user) && (
            <>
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
                          {t('ব্যাকগ্রাউন্ড কিউ মোড (বৃহৎ রিপোর্ট)', 'Queue in Background')}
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

              <ReportingFilterBar
                filters={filters}
                onChange={setFilters}
                onReset={() => setFilters({})}
                lookups={lookupsRes?.data || {}}
              />
            </>
          )}

          <div className="card border-0 shadow-sm">
            <div className="card-header bg-white fw-semibold">{t('এক্সপোর্ট তালিকা ও ইতিহাস', 'Generated & Queued Exports')}</div>
            {exports.length === 0 ? (
              <div className="p-4"><EmptyState message={t('এখনো কোনো এক্সপোর্ট তৈরি হয়নি।', 'No exports generated yet.')} /></div>
            ) : (
              <>
                <div className="table-responsive">
                  <table className="table table-hover align-middle mb-0 small">
                    <thead className="table-light">
                      <tr>
                        <th>{t('এক্সপোর্ট নং', 'Export No')}</th>
                        <th>{t('প্রতিবেদন', 'Report')}</th>
                        <th>{t('ফরম্যাট', 'Format')}</th>
                        <th className="text-end">{t('সারি', 'Rows')}</th>
                        <th className="text-end">{t('আকার', 'Size')}</th>
                        <th>{t('মোড / অবস্থা', 'Mode / Status')}</th>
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
                            {exp.is_async && <span className="badge bg-light text-dark border ms-1">ASYNC</span>}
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
                <PaginationBar pagination={exportsPagination} onPageChange={setExportsPage} />
              </>
            )}
          </div>
        </>
      )}

      {activeTab === 'audit' && (
        <div className="card border-0 shadow-sm">
          <div className="card-header bg-white fw-semibold">
            <i className="bi bi-journal-check text-primary me-2"></i>
            {t('এক্সপোর্ট অডিট লগ ইতিহাস', 'Export Audit Trail Logs')}
          </div>
          {auditLoading ? (
            <div className="p-4"><Loader message="অডিট লগ লোড হচ্ছে..." messageEn="Loading export audit logs..." /></div>
          ) : auditLogs.length === 0 ? (
            <div className="p-4"><EmptyState message={t('কোনো এক্সপোর্ট অডিট লগ পাওয়া যায়নি।', 'No export audit logs recorded yet.')} /></div>
          ) : (
            <>
              <div className="table-responsive">
                <table className="table table-hover align-middle mb-0 small">
                  <thead className="table-light">
                    <tr>
                      <th>{t('কার্যক্রম', 'Action')}</th>
                      <th>{t('ব্যবহারকারী', 'Actor')}</th>
                      <th>{t('অধিক্ষেত্র', 'Jurisdiction')}</th>
                      <th>{t('বিবরণ', 'Details')}</th>
                      <th>{t('আইপি', 'IP')}</th>
                      <th>{t('সময়', 'Timestamp')}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {auditLogs.map((log) => (
                      <tr key={log.id}>
                        <td>
                          <span className={`badge ${log.action_name === 'REPORT_EXPORT_FAILED' ? 'bg-danger' : log.action_name === 'REPORT_EXPORT_DOWNLOADED' ? 'bg-primary' : 'bg-success'}`}>
                            {log.action_name}
                          </span>
                        </td>
                        <td>
                          <div className="fw-semibold">{log.actor ? t(log.actor.name_bn || log.actor.name_en, log.actor.name_en) : 'System'}</div>
                          <div className="text-muted" style={{ fontSize: '0.72rem' }}>{log.actor?.email || ''}</div>
                        </td>
                        <td>{log.administrative_unit ? t(log.administrative_unit.name_bn, log.administrative_unit.name_en) : 'National'}</td>
                        <td>
                          <code>{log.new_values?.export_no || '—'}</code>{' '}
                          {log.new_values?.format && <span className="badge bg-light text-dark border">{log.new_values.format}</span>}{' '}
                          {log.new_values?.report_type && <span className="text-muted">{log.new_values.report_type}</span>}
                        </td>
                        <td className="text-muted">{log.ip_address || '—'}</td>
                        <td>{log.created_at ? new Date(log.created_at).toLocaleString() : '—'}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <PaginationBar pagination={auditPagination} onPageChange={setAuditPage} />
            </>
          )}
        </div>
      )}
    </div>
  );
};

export default ExportCenterPage;
