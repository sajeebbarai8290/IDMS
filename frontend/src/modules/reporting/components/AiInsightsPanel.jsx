import React, { useState } from 'react';
import { useMutation } from '@tanstack/react-query';
import reportingApi from '../../../api/reportingApi';
import { useLanguage } from '../../../contexts/LanguageContext';
import { formatReportingApiError } from '../utils/reportingPermissions';

const SEVERITY_BADGE = {
  CRITICAL: 'bg-danger',
  WARNING: 'bg-warning text-dark',
  INFO: 'bg-info text-dark',
  POSITIVE: 'bg-success',
};

export const AiInsightsPanel = ({ aiData = {}, filters = {} }) => {
  const { t } = useLanguage();
  const [question, setQuestion] = useState('');
  const [nlResult, setNlResult] = useState(null);
  const [nlError, setNlError] = useState(null);

  const insights = aiData?.insights || [];
  const governance = aiData?.governance || {};

  const queryMutation = useMutation({
    mutationFn: (q) => reportingApi.askAiQuery({ query: q, filters }),
    onSuccess: (res) => {
      setNlError(null);
      setNlResult(res?.data || null);
    },
    onError: (err) => {
      setNlError(formatReportingApiError(err, t('প্রশ্ন বিশ্লেষণ ব্যর্থ হয়েছে।', 'Failed to process analytical query.')));
    },
  });

  const handleSubmit = (e) => {
    e.preventDefault();
    if (question.trim().length < 2) return;
    queryMutation.mutate(question.trim());
  };

  return (
    <div className="card border-0 shadow-sm mb-4">
      <div className="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
          <span className="fw-semibold">
            <i className="bi bi-stars text-primary me-2"></i>
            {t('এআই সিদ্ধান্ত সহায়তা ও পূর্বাভাস (মানব-অনুমোদন সাপেক্ষ)', 'AI Decision Support & Predictive Insights (Human-in-the-Loop)')}
          </span>
        </div>
        <div className="d-flex flex-wrap gap-1">
          <span className="badge bg-secondary-subtle text-secondary border">
            {governance.advisory_status || 'DRAFT_ADVISORY'}
          </span>
          <span className="badge bg-info-subtle text-dark border">
            <i className="bi bi-shield-check me-1"></i>
            {t('স্বয়ংক্রিয় অনুমোদন নিষিদ্ধ', 'Zero Autonomous Actions')}
          </span>
        </div>
      </div>

      <div className="card-body">
        {/* Natural Language Scoped Query Box */}
        <form onSubmit={handleSubmit} className="mb-3">
          <label className="form-label small fw-semibold text-muted">
            {t(
              'স্বাভাবিক ভাষায় প্রশ্ন করুন (বাংলা/ইংরেজি — কেবল আপনার অধিক্ষেত্রের তথ্যে সীমাবদ্ধ):',
              'Ask a Scoped Analytical Question (English / Bangla — read-only & jurisdiction-scoped):'
            )}
          </label>
          <div className="input-group input-group-sm">
            <input
              type="text"
              className="form-control"
              value={question}
              onChange={(e) => setQuestion(e.target.value)}
              placeholder={t(
                'যেমন: সক্রিয় দুর্যোগ, গুদাম মজুদ ও ত্রাণ বিতরণের অবস্থা কী?',
                'e.g., What is the active disaster, warehouse stock, and relief distribution status?'
              )}
            />
            <button type="submit" className="btn btn-primary" disabled={queryMutation.isPending || question.trim().length < 2}>
              <i className="bi bi-search me-1"></i>
              {queryMutation.isPending ? t('বিশ্লেষণ হচ্ছে...', 'Analyzing...') : t('জিজ্ঞাসা করুন', 'Ask AI')}
            </button>
          </div>
          <div className="d-flex flex-wrap gap-1 mt-2">
            {[
              { bn: 'সক্রিয় দুর্যোগ ও ক্ষতিগ্রস্ত জনসংখ্যা?', en: 'Active disasters & affected population?' },
              { bn: 'ত্রাণ বিতরণ ও গুদাম মজুদ পরিস্থিতি?', en: 'Relief distribution & warehouse stock?' },
              { bn: 'এনআইডি যাচাই ও উপকারভোগী অবস্থা?', en: 'NID verification & beneficiary status?' },
              { bn: 'প্রকল্প অগ্রগতি ও ডি-ফর্ম ক্ষতি?', en: 'Project progress & D-Form damage loss?' },
            ].map((sample, idx) => (
              <button
                key={idx}
                type="button"
                className="btn btn-xs btn-outline-secondary py-0 px-2"
                onClick={() => {
                  const text = t(sample.bn, sample.en);
                  setQuestion(text);
                  queryMutation.mutate(text);
                }}
              >
                {t(sample.bn, sample.en)}
              </button>
            ))}
          </div>
        </form>

        {nlError && <div className="alert alert-danger py-2 small">{nlError}</div>}

        {nlResult && (
          <div className="alert alert-primary border-start border-4 border-primary small mb-3">
            <div className="d-flex justify-content-between align-items-center mb-1">
              <strong>
                <i className="bi bi-chat-square-text-fill me-1"></i>
                {t('এআই বিশ্লেষণ উত্তর', 'AI Analytical Response')} ({nlResult.advisory_status})
              </strong>
              <span className="text-muted">{nlResult.model_version}</span>
            </div>
            <p className="mb-1">{t(nlResult.answer_bn, nlResult.answer_en)}</p>
            <div className="text-muted" style={{ fontSize: '0.75rem' }}>
              <strong>{t('তথ্যসূত্র:', 'Data Sources:')}</strong> {(nlResult.data_sources || []).join(', ')}
              <br />
              <strong>{t('সীমাবদ্ধতা:', 'Limitations:')}</strong> {t(nlResult.limitations_bn, nlResult.limitations_en)}
            </div>
          </div>
        )}

        {/* Scoped AI Insight Cards */}
        <div className="row g-3">
          {insights.map((item) => (
            <div key={item.id} className="col-12 col-lg-6">
              <div className="border rounded p-3 h-100 bg-light bg-opacity-50">
                <div className="d-flex justify-content-between align-items-start gap-2 mb-1">
                  <div className="fw-bold small">
                    {t(item.title_bn, item.title_en)}
                  </div>
                  <div className="d-flex align-items-center gap-1 flex-shrink-0">
                    <span className={`badge ${SEVERITY_BADGE[item.severity] || 'bg-secondary'}`}>
                      {item.severity}
                    </span>
                    <span className="badge bg-white text-dark border">
                      {Math.round((item.confidence_score || 0) * 100)}%
                    </span>
                  </div>
                </div>

                <p className="small mb-2">{t(item.summary_bn, item.summary_en)}</p>

                <div className="small text-success fw-semibold mb-2">
                  <i className="bi bi-person-check me-1"></i>
                  {t('প্রস্তাবিত পদক্ষেপ (মানব-অনুমোদন):', 'Recommended Action (Officer Review):')}{' '}
                  <span className="fw-normal text-dark">{t(item.recommended_action_bn, item.recommended_action_en)}</span>
                </div>

                <div className="border-top pt-2 text-muted" style={{ fontSize: '0.74rem' }}>
                  <div>
                    <strong>{t('উৎস:', 'Sources:')}</strong> {(item.data_sources || []).join(', ')}
                  </div>
                  <div>
                    <strong>{t('সীমাবদ্ধতা:', 'Limitations:')}</strong> {t(item.limitations_bn, item.limitations_en)}
                  </div>
                </div>
              </div>
            </div>
          ))}
        </div>
      </div>
    </div>
  );
};

export default AiInsightsPanel;
