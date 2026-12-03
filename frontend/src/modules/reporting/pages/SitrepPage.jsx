import React, { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import reportingApi from '../../../api/reportingApi';
import { useAuth } from '../../../hooks/useAuth';
import { useLanguage } from '../../../contexts/LanguageContext';
import Loader from '../../../components/common/Loader';
import AlertBanner from '../../../components/common/AlertBanner';
import EmptyState from '../../../components/common/EmptyState';
import { CompletenessBanner } from '../components/AnalyticsCharts';
import {
  canGenerateSitrep,
  formatBdt,
  formatNumber,
  formatReportingApiError,
} from '../utils/reportingPermissions';

const getDefaultReportDate = () => new Date().toISOString().slice(0, 10);

export const SitrepPage = () => {
  const { user } = useAuth();
  const { t } = useLanguage();
  const queryClient = useQueryClient();

  const [selectedSitrep, setSelectedSitrep] = useState(null);
  const [form, setForm] = useState(() => ({
    period_type: 'DAILY',
    report_date: getDefaultReportDate(),
    disaster_event_id: '',
    publish: true,
  }));
  const [feedback, setFeedback] = useState(null);

  const { data: lookupsRes } = useQuery({
    queryKey: ['reporting', 'lookups'],
    queryFn: () => reportingApi.getLookups(),
  });

  const { data: sitrepsRes, isLoading, error } = useQuery({
    queryKey: ['reporting', 'sitreps'],
    queryFn: () => reportingApi.getSitreps(),
  });

  const generateMutation = useMutation({
    mutationFn: () =>
      reportingApi.generateSitrep({
        period_type: form.period_type,
        report_date: form.report_date,
        ...(form.disaster_event_id ? { disaster_event_id: form.disaster_event_id } : {}),
        publish: form.publish,
      }),
    onSuccess: (res) => {
      queryClient.invalidateQueries({ queryKey: ['reporting', 'sitreps'] });
      setSelectedSitrep(res?.data || null);
      setFeedback({
        variant: 'success',
        message: t('পরিস্থিতি প্রতিবেদন (SitRep) সফলভাবে তৈরি হয়েছে।', 'Situation Report compiled successfully.'),
      });
    },
    onError: (err) => {
      setFeedback({
        variant: 'danger',
        message: formatReportingApiError(err, t('সিটরেপ তৈরি ব্যর্থ।', 'Failed to generate SitRep.')),
      });
    },
  });

  if (isLoading) return <Loader message="পরিস্থিতি প্রতিবেদন লোড হচ্ছে..." messageEn="Loading Situation Reports..." />;

  const sitreps = sitrepsRes?.data || [];
  const disasters = lookupsRes?.data?.disasters || [];
  const activeSitrep = selectedSitrep || sitreps[0] || null;

  return (
    <div className="container-fluid py-3">
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
          <h4 className="fw-bold mb-1">
            <i className="bi bi-file-earmark-medical-fill text-danger me-2"></i>
            {t('দৈনিক ও দুর্যোগ পরিস্থিতি প্রতিবেদন (SitRep - M15)', 'Situation Reports (SitRep - M15)')}
          </h4>
          <p className="text-muted small mb-0">
            {t(
              'স্বয়ংক্রিয় ও নিরীক্ষাযোগ্য জাতীয় এবং আঞ্চলিক পরিস্থিতি প্রতিবেদন ও যাচাইকৃত স্ন্যাপশট',
              'Automated, auditable national and regional situation reports with verified vs unverified separation'
            )}
          </p>
        </div>

        <button type="button" className="btn btn-sm btn-outline-secondary d-print-none" onClick={() => window.print()}>
          <i className="bi bi-printer me-1"></i>
          {t('প্রিন্ট / পিডিএফ সংরক্ষণ', 'Print / Save PDF')}
        </button>
      </div>

      {feedback && <AlertBanner variant={feedback.variant} message={feedback.message} onClose={() => setFeedback(null)} />}
      {error && <AlertBanner variant="danger" message={formatReportingApiError(error)} />}

      {canGenerateSitrep(user) && (
        <div className="card border-0 shadow-sm mb-3 d-print-none">
          <div className="card-header bg-white fw-semibold">{t('নতুন পরিস্থিতি প্রতিবেদন সংকলন করুন', 'Compile New Situation Report')}</div>
          <div className="card-body">
            <div className="row g-2 align-items-end">
              <div className="col-md-2">
                <label className="form-label small fw-semibold mb-1">{t('ধরন', 'Period Type')}</label>
                <select
                  className="form-select form-select-sm"
                  value={form.period_type}
                  onChange={(e) => setForm({ ...form, period_type: e.target.value })}
                >
                  <option value="DAILY">{t('দৈনিক (DAILY)', 'Daily (DAILY)')}</option>
                  <option value="WEEKLY">{t('সাপ্তাহিক (WEEKLY)', 'Weekly (WEEKLY)')}</option>
                  <option value="EVENT">{t('দুর্যোগ-ভিত্তিক (EVENT)', 'Event (EVENT)')}</option>
                  <option value="AD_HOC">{t('বিশেষ (AD_HOC)', 'Ad-Hoc (AD_HOC)')}</option>
                </select>
              </div>

              <div className="col-md-2">
                <label className="form-label small fw-semibold mb-1">{t('তারিখ', 'Report Date')}</label>
                <input
                  type="date"
                  className="form-control form-control-sm"
                  value={form.report_date}
                  onChange={(e) => setForm({ ...form, report_date: e.target.value })}
                />
              </div>

              <div className="col-md-4">
                <label className="form-label small fw-semibold mb-1">{t('নির্দিষ্ট দুর্যোগ (ঐচ্ছিক)', 'Disaster Event (Optional)')}</label>
                <select
                  className="form-select form-select-sm"
                  value={form.disaster_event_id}
                  onChange={(e) => setForm({ ...form, disaster_event_id: e.target.value })}
                >
                  <option value="">{t('সকল সক্রিয় ও প্রযোজ্য দুর্যোগ', 'All Scoped Disasters')}</option>
                  {disasters.map((d) => (
                    <option key={d.id} value={d.id}>{t(d.name_bn, d.name_en)} ({d.disaster_code})</option>
                  ))}
                </select>
              </div>

              <div className="col-md-2">
                <div className="form-check">
                  <input
                    className="form-check-input"
                    type="checkbox"
                    id="publishSitrepCheck"
                    checked={form.publish}
                    onChange={(e) => setForm({ ...form, publish: e.target.checked })}
                  />
                  <label className="form-check-label small" htmlFor="publishSitrepCheck">
                    {t('প্রকাশিত করুন', 'Publish Immediately')}
                  </label>
                </div>
              </div>

              <div className="col-md-2">
                <button
                  type="button"
                  className="btn btn-sm btn-danger w-100"
                  disabled={generateMutation.isPending}
                  onClick={() => generateMutation.mutate()}
                >
                  <i className="bi bi-lightning-fill me-1"></i>
                  {t('সিটরেপ তৈরি', 'Generate SitRep')}
                </button>
              </div>
            </div>
          </div>
        </div>
      )}

      <div className="row g-3">
        <div className="col-lg-4 d-print-none">
          <div className="card border-0 shadow-sm">
            <div className="card-header bg-white fw-semibold">{t('সংরক্ষিত সিটরেপ তালিকা', 'Historical SitReps')}</div>
            <div className="list-group list-group-flush small">
              {sitreps.length === 0 && (
                <div className="p-3"><EmptyState message={t('কোনো সিটরেপ তৈরি হয়নি।', 'No situation reports yet.')} /></div>
              )}
              {sitreps.map((s) => (
                <button
                  key={s.id}
                  type="button"
                  className={`list-group-item list-group-item-action ${activeSitrep?.id === s.id ? 'active' : ''}`}
                  onClick={() => setSelectedSitrep(s)}
                >
                  <div className="d-flex justify-content-between">
                    <strong>{s.sitrep_no}</strong>
                    <span className="badge bg-light text-dark">{s.period_type}</span>
                  </div>
                  <div className="text-truncate">{t(s.title_bn, s.title_en)}</div>
                  <div style={{ fontSize: '0.72rem' }} className="opacity-75">
                    {s.report_date} • {s.status}
                  </div>
                </button>
              ))}
            </div>
          </div>
        </div>

        <div className="col-lg-8">
          {!activeSitrep ? (
            <div className="card border-0 shadow-sm p-4">
              <EmptyState message={t('প্রদর্শনের জন্য একটি সিটরেপ নির্বাচন করুন বা তৈরি করুন।', 'Select or generate a situation report to inspect.')} />
            </div>
          ) : (
            <div className="card border-0 shadow-sm">
              <div className="card-header bg-white d-flex justify-content-between align-items-center">
                <div>
                  <h5 className="fw-bold mb-0">{t(activeSitrep.title_bn, activeSitrep.title_en)}</h5>
                  <div className="small text-muted">
                    <code>{activeSitrep.sitrep_no}</code> • {activeSitrep.report_date} • {t('তৈরি:', 'Generated:')} {activeSitrep.generated_at ? new Date(activeSitrep.generated_at).toLocaleString() : ''}
                  </div>
                </div>
                <span className="badge bg-success">{activeSitrep.status}</span>
              </div>
              <div className="card-body">
                <div className="alert alert-light border mb-3">
                  <div className="fw-semibold mb-1">{t('নির্বাহী সারসংক্ষেপ', 'Executive Summary')}</div>
                  <p className="mb-1 small">{activeSitrep.executive_summary_bn}</p>
                  <p className="mb-0 small text-muted">{activeSitrep.executive_summary_en}</p>
                </div>

                <CompletenessBanner notices={activeSitrep.completeness_notices || []} />

                <div className="row g-2 mb-3">
                  <div className="col-6 col-md-3">
                    <div className="border rounded p-2 text-center">
                      <div className="small text-muted">{t('সক্রিয় দুর্যোগ', 'Active Disasters')}</div>
                      <div className="fs-5 fw-bold text-danger">{formatNumber(activeSitrep.metrics_snapshot?.kpis?.active_disasters)}</div>
                    </div>
                  </div>
                  <div className="col-6 col-md-3">
                    <div className="border rounded p-2 text-center">
                      <div className="small text-muted">{t('অনুমোদিত পরিবার', 'Approved HH')}</div>
                      <div className="fs-5 fw-bold text-primary">{formatNumber(activeSitrep.metrics_snapshot?.kpis?.approved_households)}</div>
                    </div>
                  </div>
                  <div className="col-6 col-md-3">
                    <div className="border rounded p-2 text-center">
                      <div className="small text-muted">{t('বিতরণকৃত ত্রাণ', 'Relief Distributed')}</div>
                      <div className="fs-5 fw-bold text-success">{formatNumber(activeSitrep.metrics_snapshot?.kpis?.relief_distributed_qty)}</div>
                    </div>
                  </div>
                  <div className="col-6 col-md-3">
                    <div className="border rounded p-2 text-center">
                      <div className="small text-muted">{t('যাচাইকৃত ক্ষতি', 'Verified Loss')}</div>
                      <div className="fs-6 fw-bold text-danger">{formatBdt(activeSitrep.metrics_snapshot?.kpis?.verified_damage_loss_bdt)}</div>
                    </div>
                  </div>
                </div>

                <div className="small text-muted">
                  <strong>{t('তথ্যসূত্র:', 'Data Sources:')}</strong> {(activeSitrep.data_sources || []).join(', ')}
                </div>
                {activeSitrep.methodology_notes && (
                  <div className="small text-muted mt-1">
                    <strong>{t('পদ্ধতি:', 'Methodology:')}</strong> {activeSitrep.methodology_notes}
                  </div>
                )}
              </div>
            </div>
          )}
        </div>
      </div>
    </div>
  );
};

export default SitrepPage;
