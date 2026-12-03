import React, { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import aiApi from '../../../api/aiApi';
import { useLanguage } from '../../../contexts/LanguageContext';
import { useAuth } from '../../../hooks/useAuth';
import Loader from '../../../components/common/Loader';
import AiGovernanceBanner from '../components/AiGovernanceBanner';
import { canGenerateAiReports, formatAiApiError } from '../utils/aiPermissions';

const REPORT_TYPES = [
  { code: 'DISASTER_SUMMARY', en: 'Disaster Summary', bn: 'দুর্যোগ সারসংক্ষেপ' },
  { code: 'BENEFICIARY_STATISTICS', en: 'Beneficiary Statistics Summary', bn: 'উপকারভোগী পরিসংখ্যান সারসংক্ষেপ' },
  { code: 'RELIEF_DISTRIBUTION', en: 'Relief Distribution Report', bn: 'ত্রাণ বিতরণ প্রতিবেদন' },
  { code: 'DAMAGE_ASSESSMENT', en: 'Damage Assessment Summary', bn: 'ক্ষয়ক্ষতি নিরূপণ সারসংক্ষেপ' },
  { code: 'PROJECT_PROGRESS', en: 'Project Progress Summary', bn: 'প্রকল্প অগ্রগতি সারসংক্ষেপ' },
  { code: 'EXECUTIVE_MANAGEMENT', en: 'Executive Management Report', bn: 'নির্বাহী ব্যবস্থাপনা প্রতিবেদন' },
];

const STATUS_BADGE = {
  DRAFT_ADVISORY: 'bg-warning text-dark',
  UNDER_REVIEW: 'bg-info text-dark',
  APPROVED_FOR_OFFICIAL_USE: 'bg-success',
  REJECTED: 'bg-danger',
  QUEUED: 'bg-secondary',
  PROCESSING: 'bg-primary',
  FAILED: 'bg-danger',
};

export const AiReportsPage = () => {
  const { t } = useLanguage();
  const { user } = useAuth();
  const queryClient = useQueryClient();
  const canGenerate = canGenerateAiReports(user);

  const [reportType, setReportType] = useState('EXECUTIVE_MANAGEMENT');
  const [language, setLanguage] = useState('BILINGUAL');
  const [isAsync, setIsAsync] = useState(false);
  const [selectedReport, setSelectedReport] = useState(null);
  const [reviewNotes, setReviewNotes] = useState('');
  const [feedback, setFeedback] = useState(null);

  const reportsQuery = useQuery({
    queryKey: ['ai-reports'],
    queryFn: () => aiApi.getReports({ per_page: 20 }),
  });

  const generateMutation = useMutation({
    mutationFn: () => aiApi.generateReport({ report_type: reportType, language, is_async: isAsync }),
    onSuccess: (res) => {
      setFeedback({ type: 'success', text: res?.message || t('খসড়া প্রতিবেদন তৈরি হয়েছে।', 'Draft advisory report generated.') });
      setSelectedReport(res?.data || null);
      queryClient.invalidateQueries({ queryKey: ['ai-reports'] });
    },
    onError: (err) => {
      setFeedback({ type: 'danger', text: formatAiApiError(err, t('প্রতিবেদন তৈরিতে ত্রুটি হয়েছে।', 'Failed to generate AI report.')) });
    },
  });

  const transitionMutation = useMutation({
    mutationFn: ({ action, id }) => {
      if (action === 'submit') return aiApi.submitReportReview(id, { notes: reviewNotes });
      if (action === 'approve') return aiApi.approveReport(id, { notes: reviewNotes });
      return aiApi.rejectReport(id, { reason: reviewNotes || 'Rejected during officer review.' });
    },
    onSuccess: (res) => {
      setFeedback({ type: 'success', text: res?.message || t('প্রতিবেদনের অবস্থা হালনাগাদ হয়েছে।', 'Report governance status updated.') });
      setSelectedReport(res?.data || null);
      setReviewNotes('');
      queryClient.invalidateQueries({ queryKey: ['ai-reports'] });
    },
    onError: (err) => {
      setFeedback({ type: 'danger', text: formatAiApiError(err, t('অনুমোদন কার্যক্রম ব্যর্থ হয়েছে।', 'Governance transition failed.')) });
    },
  });

  if (reportsQuery.isLoading) {
    return <Loader message={t('এআই প্রতিবেদন তালিকা লোড হচ্ছে...', 'Loading AI advisory reports...')} />;
  }

  const reports = reportsQuery.data?.data || [];

  return (
    <div className="container-fluid py-2">
      <div className="mb-3">
        <h4 className="fw-bold mb-1">
          <i className="bi bi-file-earmark-richtext-fill text-primary me-2"></i>
          {t('এআই খসড়া প্রতিবেদন ও মানব-অনুমোদন ওয়ার্কবেঞ্চ', 'AI-Assisted Reports & Human Review Gate')}
        </h4>
        <p className="text-muted small mb-0">
          {t('স্বচ্ছ তথ্যসূত্র, প্রকৃত বনাম পূর্বাভাস পার্থক্য এবং ৪-চোখ মানব-অনুমোদন প্রক্রিয়া', 'Bilingual draft reports with source provenance, actual vs. estimate separation, and 4-eye SoD approval')}
        </p>
      </div>

      <AiGovernanceBanner />

      {feedback && (
        <div className={`alert alert-${feedback.type} py-2 small`}>{feedback.text}</div>
      )}

      {canGenerate && (
        <div className="card border-0 shadow-sm mb-4">
          <div className="card-header bg-white fw-semibold">
            {t('নতুন এআই পরামর্শমূলক খসড়া প্রতিবেদন তৈরি করুন', 'Generate New AI Advisory Draft Report')}
          </div>
          <div className="card-body">
            <div className="row g-3 align-items-end">
              <div className="col-md-4">
                <label className="form-label small fw-semibold">{t('প্রতিবেদনের ধরন', 'Report Type')}</label>
                <select className="form-select form-select-sm" value={reportType} onChange={(e) => setReportType(e.target.value)}>
                  {REPORT_TYPES.map((rt) => (
                    <option key={rt.code} value={rt.code}>{t(rt.bn, rt.en)}</option>
                  ))}
                </select>
              </div>
              <div className="col-md-3">
                <label className="form-label small fw-semibold">{t('ভাষা', 'Language')}</label>
                <select className="form-select form-select-sm" value={language} onChange={(e) => setLanguage(e.target.value)}>
                  <option value="BILINGUAL">{t('দ্বিভাষিক (বাংলা ও ইংরেজি)', 'Bilingual (BN & EN)')}</option>
                  <option value="BN">{t('বাংলা', 'Bangla')}</option>
                  <option value="EN">{t('ইংরেজি', 'English')}</option>
                </select>
              </div>
              <div className="col-md-2">
                <div className="form-check">
                  <input
                    id="aiAsyncCheck"
                    type="checkbox"
                    className="form-check-input"
                    checked={isAsync}
                    onChange={(e) => setIsAsync(e.target.checked)}
                  />
                  <label className="form-check-label small" htmlFor="aiAsyncCheck">
                    {t('কিউতে প্রসেস করুন', 'Queue Async')}
                  </label>
                </div>
              </div>
              <div className="col-md-3 text-end">
                <button
                  type="button"
                  className="btn btn-primary btn-sm w-100"
                  disabled={generateMutation.isPending}
                  onClick={() => generateMutation.mutate()}
                >
                  <i className="bi bi-magic me-1"></i>
                  {generateMutation.isPending ? t('তৈরি হচ্ছে...', 'Generating...') : t('খসড়া প্রতিবেদন তৈরি করুন', 'Generate Draft Report')}
                </button>
              </div>
            </div>
          </div>
        </div>
      )}

      <div className="row g-3">
        <div className="col-lg-5">
          <div className="card border-0 shadow-sm">
            <div className="card-header bg-white fw-semibold">
              {t('সংরক্ষিত এআই খসড়া ও অনুমোদিত প্রতিবেদন', 'AI Reports Registry')}
            </div>
            <div className="list-group list-group-flush">
              {reports.length === 0 ? (
                <div className="p-3 text-muted small">{t('কোনো প্রতিবেদন পাওয়া যায়নি।', 'No AI reports generated yet.')}</div>
              ) : (
                reports.map((rpt) => (
                  <button
                    key={rpt.id}
                    type="button"
                    className={`list-group-item list-group-item-action ${selectedReport?.id === rpt.id ? 'active' : ''}`}
                    onClick={() => setSelectedReport(rpt)}
                  >
                    <div className="d-flex justify-content-between align-items-center">
                      <strong className="small">{rpt.report_no}</strong>
                      <span className={`badge ${STATUS_BADGE[rpt.status] || 'bg-secondary'}`}>{rpt.status}</span>
                    </div>
                    <div className="small text-truncate">{t(rpt.title_bn, rpt.title_en)}</div>
                    <div className="opacity-75" style={{ fontSize: '0.72rem' }}>
                      {rpt.report_type} • {rpt.model_name} ({rpt.model_version})
                    </div>
                  </button>
                ))
              )}
            </div>
          </div>
        </div>

        <div className="col-lg-7">
          {!selectedReport ? (
            <div className="card border-0 shadow-sm p-4 text-center text-muted small">
              {t('বিস্তারিত পর্যালোচনা ও অনুমোদনের জন্য বাম পাশ থেকে একটি প্রতিবেদন নির্বাচন করুন।', 'Select an AI report from the left list to review provenance, actual vs. estimate metrics, and approve.')}
            </div>
          ) : (
            <div className="card border-0 shadow-sm">
              <div className="card-header bg-white d-flex justify-content-between align-items-center">
                <div>
                  <div className="fw-bold">{t(selectedReport.title_bn, selectedReport.title_en)}</div>
                  <div className="small text-muted">{selectedReport.report_no} • {selectedReport.provider_name} ({selectedReport.model_version})</div>
                </div>
                <span className={`badge ${STATUS_BADGE[selectedReport.status] || 'bg-secondary'}`}>{selectedReport.status}</span>
              </div>

              <div className="card-body small">
                <div className="alert alert-warning py-2">
                  {t(selectedReport.advisory_disclaimer_bn, selectedReport.advisory_disclaimer_en)}
                </div>

                <h6 className="fw-bold">{t('সারসংক্ষেপ', 'Executive Narrative')}</h6>
                <p>{t(selectedReport.summary_bn, selectedReport.summary_en)}</p>

                {selectedReport.actual_vs_estimate && (
                  <div className="row g-2 mb-3">
                    <div className="col-md-6">
                      <div className="border rounded p-2 bg-success-subtle bg-opacity-25 h-100">
                        <div className="fw-bold text-success mb-1">
                          {t(selectedReport.actual_vs_estimate.actual_verified_metrics?.label_bn, selectedReport.actual_vs_estimate.actual_verified_metrics?.label_en)}
                        </div>
                        {Object.entries(selectedReport.actual_vs_estimate.actual_verified_metrics?.metrics || {}).map(([k, v]) => (
                          <div key={k} className="d-flex justify-content-between">
                            <span>{k.replaceAll('_', ' ')}:</span>
                            <strong>{Number(v || 0).toLocaleString()}</strong>
                          </div>
                        ))}
                      </div>
                    </div>
                    <div className="col-md-6">
                      <div className="border rounded p-2 bg-info-subtle bg-opacity-25 h-100">
                        <div className="fw-bold text-primary mb-1">
                          {t(selectedReport.actual_vs_estimate.estimated_or_predicted_metrics?.label_bn, selectedReport.actual_vs_estimate.estimated_or_predicted_metrics?.label_en)}
                        </div>
                        {Object.entries(selectedReport.actual_vs_estimate.estimated_or_predicted_metrics?.metrics || {}).map(([k, v]) => (
                          <div key={k} className="d-flex justify-content-between">
                            <span>{k.replaceAll('_', ' ')}:</span>
                            <strong>{Number(v || 0).toLocaleString()}</strong>
                          </div>
                        ))}
                      </div>
                    </div>
                  </div>
                )}

                <div className="border-top pt-2 text-muted mb-3">
                  <div><strong>{t('তথ্যসূত্র:', 'Data Sources:')}</strong> {(selectedReport.data_sources || []).join(', ')}</div>
                  <div><strong>{t('আত্মবিশ্বাস:', 'Confidence:')}</strong> {Math.round((selectedReport.confidence_score || 0) * 100)}% — {t(selectedReport.uncertainty_note_bn, selectedReport.uncertainty_note_en)}</div>
                  <div><strong>{t('সীমাবদ্ধতা:', 'Limitations:')}</strong> {(selectedReport.limitations || []).join(' ')}</div>
                </div>

                {canGenerate && ['DRAFT_ADVISORY', 'UNDER_REVIEW'].includes(selectedReport.status) && (
                  <div className="border-top pt-3">
                    <label className="form-label fw-semibold">{t('কর্মকর্তার পর্যালোচনা মন্তব্য', 'Officer Review / Approval Notes')}</label>
                    <textarea
                      className="form-control form-control-sm mb-2"
                      rows="2"
                      value={reviewNotes}
                      onChange={(e) => setReviewNotes(e.target.value)}
                      placeholder={t('যাচাই ও অনুমোদনের মন্তব্য লিখুন...', 'Enter verification or rejection rationale...')}
                    />
                    <div className="d-flex flex-wrap gap-2">
                      {selectedReport.status === 'DRAFT_ADVISORY' && (
                        <button
                          type="button"
                          className="btn btn-sm btn-outline-info"
                          disabled={transitionMutation.isPending}
                          onClick={() => transitionMutation.mutate({ action: 'submit', id: selectedReport.id })}
                        >
                          {t('পর্যালোচনায় প্রেরণ', 'Submit for Review')}
                        </button>
                      )}
                      {selectedReport.generated_by !== user?.id && (
                        <button
                          type="button"
                          className="btn btn-sm btn-success"
                          disabled={transitionMutation.isPending}
                          onClick={() => transitionMutation.mutate({ action: 'approve', id: selectedReport.id })}
                        >
                          <i className="bi bi-check-circle me-1"></i>
                          {t('সরকারি ব্যবহারের জন্য অনুমোদন (৪-চোখ)', 'Approve for Official Use (4-Eye)')}
                        </button>
                      )}
                      <button
                        type="button"
                        className="btn btn-sm btn-outline-danger"
                        disabled={transitionMutation.isPending}
                        onClick={() => transitionMutation.mutate({ action: 'reject', id: selectedReport.id })}
                      >
                        {t('প্রত্যাখ্যান', 'Reject')}
                      </button>
                    </div>
                    {selectedReport.generated_by === user?.id && (
                      <div className="text-muted mt-1" style={{ fontSize: '0.75rem' }}>
                        <i className="bi bi-shield-lock me-1"></i>
                        {t('৪-চোখ নীতি: যিনি প্রতিবেদন তৈরি করেছেন তিনি নিজে অনুমোদন করতে পারবেন না।', '4-Eye SoD: Report generator cannot self-approve; another authorized officer must sign off.')}
                      </div>
                    )}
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

export default AiReportsPage;
