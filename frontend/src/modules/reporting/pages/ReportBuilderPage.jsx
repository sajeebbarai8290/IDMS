import React, { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import reportingApi from '../../../api/reportingApi';
import { useAuth } from '../../../hooks/useAuth';
import { useLanguage } from '../../../contexts/LanguageContext';
import Loader from '../../../components/common/Loader';
import AlertBanner from '../../../components/common/AlertBanner';
import EmptyState from '../../../components/common/EmptyState';
import ReportingFilterBar from '../components/ReportingFilterBar';
import { CompletenessBanner, ReportMetadataBar } from '../components/AnalyticsCharts';
import {
  canExportAnalytics,
  formatReportingApiError,
  isExternalPartner,
  triggerBlobDownload,
} from '../utils/reportingPermissions';

export const ReportBuilderPage = () => {
  const { user } = useAuth();
  const { t } = useLanguage();
  const queryClient = useQueryClient();

  const [reportType, setReportType] = useState('EXECUTIVE_SUMMARY');
  const [customColumns, setCustomColumns] = useState(null);
  const [filters, setFilters] = useState({});
  const [sortBy, setSortBy] = useState('');
  const [sortDir, setSortDir] = useState('desc');
  const [page, setPage] = useState(1);
  const [saveForm, setSaveForm] = useState({
    title_en: '',
    title_bn: '',
    visibility: 'ORGANIZATION',
  });
  const [showSaveModal, setShowSaveModal] = useState(false);
  const [feedback, setFeedback] = useState(null);

  const { data: schemaRes, isLoading: schemaLoading } = useQuery({
    queryKey: ['reporting', 'builderSchema'],
    queryFn: () => reportingApi.getBuilderSchema(),
  });

  const { data: lookupsRes } = useQuery({
    queryKey: ['reporting', 'lookups'],
    queryFn: () => reportingApi.getLookups(),
  });

  const { data: configsRes } = useQuery({
    queryKey: ['reporting', 'configurations'],
    queryFn: () => reportingApi.getConfigurations(),
  });

  const reportTypesCatalog = useMemo(() => schemaRes?.data?.report_types || {}, [schemaRes]);
  const availableColumns = useMemo(
    () => reportTypesCatalog[reportType]?.columns || [],
    [reportTypesCatalog, reportType]
  );
  const selectedColumns = useMemo(
    () => (customColumns && customColumns.length > 0 ? customColumns : availableColumns.map((c) => c.key)),
    [customColumns, availableColumns]
  );

  const cleanFilters = Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== '' && v != null));

  const previewMutation = useMutation({
    mutationFn: (overridePage = page) =>
      reportingApi.previewReport({
        report_type: reportType,
        selected_columns: selectedColumns.length > 0 ? selectedColumns : availableColumns.map((c) => c.key),
        filters: cleanFilters,
        sort_by: sortBy || undefined,
        sort_dir: sortDir,
        page: overridePage,
        per_page: 25,
      }),
    onError: (err) => {
      setFeedback({ variant: 'danger', message: formatReportingApiError(err, t('রিপোর্ট চালাতে ব্যর্থ।', 'Failed to run report.')) });
    },
  });

  const saveConfigMutation = useMutation({
    mutationFn: () =>
      reportingApi.saveConfiguration({
        title_en: saveForm.title_en,
        title_bn: saveForm.title_bn,
        report_type: reportType,
        selected_columns: selectedColumns,
        filters: cleanFilters,
        sort_by: sortBy || null,
        sort_dir: sortDir,
        visibility: saveForm.visibility,
      }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['reporting', 'configurations'] });
      setShowSaveModal(false);
      setSaveForm({ title_en: '', title_bn: '', visibility: 'ORGANIZATION' });
      setFeedback({ variant: 'success', message: t('রিপোর্ট কনফিগারেশন সংরক্ষিত হয়েছে।', 'Report configuration saved successfully.') });
    },
    onError: (err) => {
      setFeedback({ variant: 'danger', message: formatReportingApiError(err, t('সংরক্ষণ ব্যর্থ।', 'Failed to save configuration.')) });
    },
  });

  const deleteConfigMutation = useMutation({
    mutationFn: (id) => reportingApi.deleteConfiguration(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['reporting', 'configurations'] });
      setFeedback({ variant: 'success', message: t('সংরক্ষিত রিপোর্ট মুছে ফেলা হয়েছে।', 'Saved configuration removed.') });
    },
  });

  const exportMutation = useMutation({
    mutationFn: async (format) => {
      const res = await reportingApi.createExport({
        report_type: reportType,
        format,
        selected_columns: selectedColumns,
        filters: cleanFilters,
      });
      const exp = res?.data;
      if (exp?.status === 'COMPLETED' && exp?.id) {
        const dl = await reportingApi.downloadExport(exp.id);
        triggerBlobDownload(dl, exp.file_name || `custom-report.${format.toLowerCase()}`);
      }
      return exp;
    },
    onSuccess: (exp) => {
      setFeedback({
        variant: 'success',
        message: exp?.status === 'COMPLETED'
          ? t(`রিপোর্ট (${exp.format}) ডাউনলোড হয়েছে।`, `Report exported (${exp.format}).`)
          : t('রিপোর্ট এক্সপোর্ট কিউতে যুক্ত হয়েছে।', 'Report export queued.'),
      });
    },
    onError: (err) => {
      setFeedback({ variant: 'danger', message: formatReportingApiError(err, t('এক্সপোর্ট ব্যর্থ।', 'Export failed.')) });
    },
  });

  const handleReportTypeChange = (nextType) => {
    setReportType(nextType);
    const cols = reportTypesCatalog[nextType]?.columns || [];
    setCustomColumns(cols.map((c) => c.key));
    setSortBy('');
    setPage(1);
  };

  const toggleColumn = (key) => {
    setCustomColumns((prev) => {
      const current = prev && prev.length > 0 ? prev : availableColumns.map((c) => c.key);
      if (current.includes(key)) {
        return current.length > 1 ? current.filter((k) => k !== key) : current;
      }
      return [...current, key];
    });
  };

  const loadConfiguration = (cfg) => {
    setReportType(cfg.report_type);
    setCustomColumns(cfg.selected_columns || null);
    setFilters(cfg.filters || {});
    setSortBy(cfg.sort_by || '');
    setSortDir(cfg.sort_dir || 'desc');
    setPage(1);
    setFeedback({
      variant: 'info',
      message: t(`"${cfg.title_bn || cfg.title_en}" কনফিগারেশন লোড হয়েছে।`, `Loaded configuration "${cfg.title_en}".`),
    });
  };

  if (schemaLoading) return <Loader message="রিপোর্ট বিল্ডার লোড হচ্ছে..." messageEn="Loading Report Builder..." />;

  const previewData = previewMutation.data?.data || null;
  const savedConfigs = configsRes?.data || [];

  return (
    <div className="container-fluid py-3">
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
          <h4 className="fw-bold mb-1">
            <i className="bi bi-sliders2 text-dark me-2"></i>
            {t('কাস্টম রিপোর্ট বিল্ডার (M15)', 'Custom Report Builder (M15)')}
          </h4>
          <p className="text-muted small mb-0">
            {t(
              'প্রতিবেদনের ধরন, কলাম, ফিল্টার নির্বাচন করে প্রতিবেদন তৈরি, সংরক্ষণ ও ডাউনলোড করুন',
              'Select report types, columns, and filters to generate, save reusable templates, and export datasets'
            )}
          </p>
        </div>

        <div className="d-flex flex-wrap gap-2">
          <button
            type="button"
            className="btn btn-sm btn-primary"
            onClick={() => { setPage(1); previewMutation.mutate(1); }}
            disabled={previewMutation.isPending}
          >
            <i className="bi bi-play-fill me-1"></i>
            {t('প্রতিবেদন চালান', 'Run Report')}
          </button>

          {!isExternalPartner(user) && (
            <button type="button" className="btn btn-sm btn-outline-primary" onClick={() => setShowSaveModal(true)}>
              <i className="bi bi-bookmark-plus me-1"></i>
              {t('কনফিগারেশন সংরক্ষণ', 'Save Config')}
            </button>
          )}

          {canExportAnalytics(user) && (
            <div className="btn-group btn-group-sm">
              {['PDF', 'XLSX', 'CSV', 'DOCX'].map((fmt) => (
                <button
                  key={fmt}
                  type="button"
                  className="btn btn-outline-success"
                  disabled={exportMutation.isPending}
                  onClick={() => exportMutation.mutate(fmt)}
                >
                  {fmt}
                </button>
              ))}
            </div>
          )}
        </div>
      </div>

      {feedback && <AlertBanner variant={feedback.variant} message={feedback.message} onClose={() => setFeedback(null)} />}

      <div className="row g-3 mb-3">
        {/* Saved Configurations Sidebar */}
        <div className="col-lg-3">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-header bg-white fw-semibold">
              <i className="bi bi-bookmarks me-2 text-primary"></i>
              {t('সংরক্ষিত রিপোর্ট টেমপ্লেট', 'Saved Configurations')}
            </div>
            <div className="list-group list-group-flush small" style={{ maxHeight: '420px', overflowY: 'auto' }}>
              {savedConfigs.length === 0 && (
                <div className="p-3 text-muted">{t('কোনো সংরক্ষিত কনফিগারেশন নেই।', 'No saved configurations.')}</div>
              )}
              {savedConfigs.map((cfg) => (
                <div key={cfg.id} className="list-group-item d-flex justify-content-between align-items-start gap-2">
                  <button
                    type="button"
                    className="btn btn-link btn-sm text-start p-0 text-decoration-none flex-grow-1"
                    onClick={() => loadConfiguration(cfg)}
                  >
                    <div className="fw-semibold text-dark">{t(cfg.title_bn, cfg.title_en)}</div>
                    <div className="text-muted" style={{ fontSize: '0.72rem' }}>
                      {cfg.report_type} • {cfg.is_system ? 'SYSTEM' : cfg.visibility}
                    </div>
                  </button>
                  {!cfg.is_system && (
                    <button
                      type="button"
                      className="btn btn-sm btn-outline-danger py-0 px-1"
                      onClick={() => deleteConfigMutation.mutate(cfg.id)}
                      title={t('মুছুন', 'Delete')}
                    >
                      <i className="bi bi-trash"></i>
                    </button>
                  )}
                </div>
              ))}
            </div>
          </div>
        </div>

        {/* Builder Controls */}
        <div className="col-lg-9">
          <div className="card border-0 shadow-sm mb-3">
            <div className="card-body">
              <div className="row g-3 mb-3">
                <div className="col-md-5">
                  <label className="form-label small fw-semibold">{t('প্রতিবেদনের ধরন', 'Report Type')}</label>
                  <select
                    className="form-select form-select-sm"
                    value={reportType}
                    onChange={(e) => handleReportTypeChange(e.target.value)}
                  >
                    {Object.entries(reportTypesCatalog).map(([key, meta]) => (
                      <option key={key} value={key}>{t(meta.label_bn, meta.label_en)}</option>
                    ))}
                  </select>
                </div>

                <div className="col-md-4">
                  <label className="form-label small fw-semibold">{t('সাজানোর কলাম', 'Sort Column')}</label>
                  <select className="form-select form-select-sm" value={sortBy} onChange={(e) => setSortBy(e.target.value)}>
                    <option value="">{t('ডিফল্ট ক্রম', 'Default Order')}</option>
                    {availableColumns.map((col) => (
                      <option key={col.key} value={col.key}>{t(col.label_bn, col.label_en)}</option>
                    ))}
                  </select>
                </div>

                <div className="col-md-3">
                  <label className="form-label small fw-semibold">{t('ক্রম', 'Direction')}</label>
                  <select className="form-select form-select-sm" value={sortDir} onChange={(e) => setSortDir(e.target.value)}>
                    <option value="desc">{t('বড় থেকে ছোট', 'Descending')}</option>
                    <option value="asc">{t('ছোট থেকে বড়', 'Ascending')}</option>
                  </select>
                </div>
              </div>

              <div>
                <label className="form-label small fw-semibold">{t('কলাম নির্বাচন করুন (ব্যক্তিগত তথ্য সুরক্ষিত)', 'Select Columns (PII Excluded)')}</label>
                <div className="d-flex flex-wrap gap-2">
                  {availableColumns.map((col) => {
                    const checked = selectedColumns.includes(col.key);
                    return (
                      <button
                        key={col.key}
                        type="button"
                        className={`btn btn-sm ${checked ? 'btn-success' : 'btn-outline-secondary'}`}
                        onClick={() => toggleColumn(col.key)}
                      >
                        <i className={`bi ${checked ? 'bi-check-square-fill' : 'bi-square'} me-1`}></i>
                        {t(col.label_bn, col.label_en)}
                      </button>
                    );
                  })}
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
        </div>
      </div>

      {/* Results Preview */}
      {previewData && (
        <>
          <ReportMetadataBar metadata={previewData.metadata} />
          <CompletenessBanner notices={previewData.metadata?.completeness_notices || []} />

          <div className="card border-0 shadow-sm">
            <div className="card-header bg-white d-flex justify-content-between align-items-center">
              <span className="fw-semibold">
                {t(previewData.report_label_bn, previewData.report_label_en)} ({previewData.total_rows} {t('সারি', 'rows')})
              </span>
              {previewData.pagination && previewData.pagination.last_page > 1 && (
                <div className="btn-group btn-group-sm">
                  <button
                    type="button"
                    className="btn btn-outline-secondary"
                    disabled={page <= 1}
                    onClick={() => {
                      const next = page - 1;
                      setPage(next);
                      previewMutation.mutate(next);
                    }}
                  >
                    {t('পূর্ববর্তী', 'Prev')}
                  </button>
                  <span className="btn btn-light disabled">
                    {previewData.pagination.current_page} / {previewData.pagination.last_page}
                  </span>
                  <button
                    type="button"
                    className="btn btn-outline-secondary"
                    disabled={page >= previewData.pagination.last_page}
                    onClick={() => {
                      const next = page + 1;
                      setPage(next);
                      previewMutation.mutate(next);
                    }}
                  >
                    {t('পরবর্তী', 'Next')}
                  </button>
                </div>
              )}
            </div>

            {previewData.rows?.length === 0 ? (
              <div className="p-4">
                <EmptyState message={t('নির্বাচিত ফিল্টারে কোনো তথ্য পাওয়া যায়নি।', 'No rows match the selected filters.')} />
              </div>
            ) : (
              <div className="table-responsive">
                <table className="table table-hover align-middle mb-0 small">
                  <thead className="table-light">
                    <tr>
                      {previewData.columns.map((col) => (
                        <th key={col.key}>{t(col.label_bn, col.label_en)}</th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {previewData.rows.map((row, rIdx) => (
                      <tr key={rIdx}>
                        {previewData.columns.map((col) => (
                          <td key={col.key}>{String(row[col.key] ?? '')}</td>
                        ))}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
        </>
      )}

      {/* Save Modal */}
      {showSaveModal && (
        <div className="modal d-block" style={{ backgroundColor: 'rgba(0,0,0,0.45)' }}>
          <div className="modal-dialog">
            <div className="modal-content">
              <div className="modal-header">
                <h6 className="modal-title fw-bold">{t('রিপোর্ট কনফিগারেশন সংরক্ষণ', 'Save Report Configuration')}</h6>
                <button type="button" className="btn-close" onClick={() => setShowSaveModal(false)} />
              </div>
              <div className="modal-body">
                <div className="mb-2">
                  <label className="form-label small fw-semibold">{t('শিরোনাম (ইংরেজি)', 'Title (English)')}</label>
                  <input
                    type="text"
                    className="form-control form-control-sm"
                    value={saveForm.title_en}
                    onChange={(e) => setSaveForm({ ...saveForm, title_en: e.target.value })}
                    required
                  />
                </div>
                <div className="mb-2">
                  <label className="form-label small fw-semibold">{t('শিরোনাম (বাংলা)', 'Title (Bangla)')}</label>
                  <input
                    type="text"
                    className="form-control form-control-sm"
                    value={saveForm.title_bn}
                    onChange={(e) => setSaveForm({ ...saveForm, title_bn: e.target.value })}
                    required
                  />
                </div>
                <div className="mb-2">
                  <label className="form-label small fw-semibold">{t('দৃশ্যমানতা', 'Visibility Scope')}</label>
                  <select
                    className="form-select form-select-sm"
                    value={saveForm.visibility}
                    onChange={(e) => setSaveForm({ ...saveForm, visibility: e.target.value })}
                  >
                    <option value="PRIVATE">{t('ব্যক্তিগত', 'Private (Owner Only)')}</option>
                    <option value="ORGANIZATION">{t('সংস্থা-ভিত্তিক', 'Organization')}</option>
                    <option value="JURISDICTION">{t('অধিক্ষেত্র-ভিত্তিক', 'Jurisdiction')}</option>
                  </select>
                </div>
              </div>
              <div className="modal-footer">
                <button type="button" className="btn btn-sm btn-secondary" onClick={() => setShowSaveModal(false)}>
                  {t('বাতিল', 'Cancel')}
                </button>
                <button
                  type="button"
                  className="btn btn-sm btn-primary"
                  disabled={!saveForm.title_en || !saveForm.title_bn || saveConfigMutation.isPending}
                  onClick={() => saveConfigMutation.mutate()}
                >
                  {t('সংরক্ষণ করুন', 'Save')}
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};

export default ReportBuilderPage;
