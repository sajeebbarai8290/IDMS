import React, { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import aiApi from '../../../api/aiApi';
import reportingApi from '../../../api/reportingApi';
import { useLanguage } from '../../../contexts/LanguageContext';
import ReportingFilterBar from '../../reporting/components/ReportingFilterBar';
import AiGovernanceBanner from '../components/AiGovernanceBanner';
import { formatAiApiError } from '../utils/aiPermissions';

const SAMPLE_QUESTIONS = [
  {
    en: 'Show active floods in Bangladesh.',
    bn: 'বাংলাদেশে চলমান বন্যা দেখাও।',
  },
  {
    en: 'How many beneficiaries were affected by recent floods?',
    bn: 'সাম্প্রতিক বন্যায় কতজন উপকারভোগী ক্ষতিগ্রস্ত হয়েছে?',
  },
  {
    en: 'Which districts have the highest reported damage?',
    bn: 'কোন জেলাগুলোতে সর্বোচ্চ ক্ষয়ক্ষতি হয়েছে?',
  },
  {
    en: 'Show relief distribution progress in Khulna.',
    bn: 'খুলনায় ত্রাণ বিতরণের অগ্রগতি দেখাও।',
  },
  {
    en: 'Which warehouses have low stock?',
    bn: 'কোন গুদামগুলোতে স্বল্প মজুদ রয়েছে?',
  },
  {
    en: 'Show delayed disaster recovery projects.',
    bn: 'বিলম্বিত দুর্যোগ পুনরুদ্ধার প্রকল্পগুলো দেখাও।',
  },
];

export const AiAssistantPage = () => {
  const { t } = useLanguage();
  const queryClient = useQueryClient();
  const [question, setQuestion] = useState('');
  const [filters, setFilters] = useState({});
  const [result, setResult] = useState(null);
  const [errorMsg, setErrorMsg] = useState(null);

  const statusQuery = useQuery({
    queryKey: ['ai-status'],
    queryFn: () => aiApi.getStatus(),
  });

  const lookupsQuery = useQuery({
    queryKey: ['reporting-lookups'],
    queryFn: () => reportingApi.getLookups(),
  });

  const historyQuery = useQuery({
    queryKey: ['ai-query-history'],
    queryFn: () => aiApi.getQueryHistory({ per_page: 10 }),
  });

  const askMutation = useMutation({
    mutationFn: (q) => aiApi.askQuery({ query: q, filters }),
    onSuccess: (res) => {
      setErrorMsg(null);
      setResult(res?.data || null);
      queryClient.invalidateQueries({ queryKey: ['ai-query-history'] });
    },
    onError: (err) => {
      setErrorMsg(formatAiApiError(err, t('প্রশ্ন বিশ্লেষণ ব্যর্থ হয়েছে।', 'Failed to process natural language query.')));
    },
  });

  const handleSubmit = (e) => {
    e.preventDefault();
    if (question.trim().length < 2) return;
    askMutation.mutate(question.trim());
  };

  const statusData = statusQuery.data?.data || {};
  const rows = result?.rows || [];
  const rowKeys = rows.length > 0 ? Object.keys(rows[0]) : [];

  return (
    <div className="container-fluid py-2">
      <div className="mb-3">
        <h4 className="fw-bold mb-1">
          <i className="bi bi-chat-dots-fill text-primary me-2"></i>
          {t('এআই প্রাকৃতিক ভাষা অনুসন্ধান সহকারী', 'AI Natural Language Search & Controlled Query Assistant')}
        </h4>
        <p className="text-muted small mb-0">
          {t('অনুমোদিত পূর্বনির্ধারিত কোয়েরির মাধ্যমে নিরাপদ, অধিক্ষেত্র-সীমাবদ্ধ বিশ্লেষণ', 'Safe, jurisdiction-scoped analytics using whitelisted parameterized query tools (zero unrestricted AI SQL)')}
        </p>
      </div>

      <AiGovernanceBanner provider={statusData.provider} governance={statusData} />

      <ReportingFilterBar
        lookups={lookupsQuery.data?.data || {}}
        filters={filters}
        onChange={setFilters}
        onReset={() => setFilters({})}
      />

      <div className="card border-0 shadow-sm mb-4">
        <div className="card-body">
          <form onSubmit={handleSubmit}>
            <label className="form-label fw-semibold small">
              {t('বাংলা বা ইংরেজিতে আপনার প্রশ্ন লিখুন:', 'Ask an analytical question in English or Bangla:')}
            </label>
            <div className="input-group mb-2">
              <input
                type="text"
                className="form-control"
                value={question}
                onChange={(e) => setQuestion(e.target.value)}
                placeholder={t('যেমন: বাংলাদেশে চলমান বন্যা দেখাও অথবা কোন গুদামগুলোতে স্বল্প মজুদ রয়েছে?', 'e.g., Show active floods in Bangladesh or Which warehouses have low stock?')}
              />
              <button type="submit" className="btn btn-primary" disabled={askMutation.isPending || question.trim().length < 2}>
                <i className="bi bi-send-fill me-1"></i>
                {askMutation.isPending ? t('বিশ্লেষণ চলছে...', 'Querying...') : t('জিজ্ঞাসা করুন', 'Ask Assistant')}
              </button>
            </div>
          </form>

          <div className="d-flex flex-wrap gap-1 mt-2">
            {SAMPLE_QUESTIONS.map((sample, idx) => (
              <button
                key={idx}
                type="button"
                className="btn btn-sm btn-outline-secondary"
                onClick={() => {
                  const text = t(sample.bn, sample.en);
                  setQuestion(text);
                  askMutation.mutate(text);
                }}
              >
                {t(sample.bn, sample.en)}
              </button>
            ))}
          </div>
        </div>
      </div>

      {errorMsg && (
        <div className="alert alert-danger shadow-sm small mb-4">
          <i className="bi bi-shield-lock-fill me-2"></i>
          {errorMsg}
        </div>
      )}

      {result && (
        <div className="card border-0 shadow-sm mb-4 border-start border-4 border-primary">
          <div className="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span className="fw-bold">
              <i className="bi bi-stars text-primary me-2"></i>
              {t('নিয়ন্ত্রিত কোয়েরি উত্তর', 'Controlled Query Result')} — <code>{result.matched_tool}</code>
            </span>
            <div className="d-flex gap-2 small">
              <span className="badge bg-info-subtle text-dark border">{result.advisory_status}</span>
              <span className="badge bg-light text-dark border">
                {t('আত্মবিশ্বাস:', 'Confidence:')} {Math.round((result.confidence_score || 0) * 100)}%
              </span>
              {result.pii_masked_count > 0 && (
                <span className="badge bg-warning text-dark">
                  {result.pii_masked_count} PII Masked
                </span>
              )}
            </div>
          </div>

          <div className="card-body">
            <p className="fs-6 mb-3">{t(result.answer_bn, result.answer_en)}</p>

            {result.metrics && Object.keys(result.metrics).length > 0 && (
              <div className="row g-2 mb-3">
                {Object.entries(result.metrics).map(([k, v]) => (
                  <div key={k} className="col-6 col-md-3">
                    <div className="p-2 bg-light rounded small">
                      <div className="text-muted text-uppercase" style={{ fontSize: '0.7rem' }}>{k.replaceAll('_', ' ')}</div>
                      <div className="fw-bold">{typeof v === 'number' ? v.toLocaleString() : String(v)}</div>
                    </div>
                  </div>
                ))}
              </div>
            )}

            {rows.length > 0 && (
              <div className="table-responsive mb-3">
                <table className="table table-sm table-bordered table-hover small mb-0">
                  <thead className="table-light">
                    <tr>
                      {rowKeys.map((k) => (
                        <th key={k}>{k.replaceAll('_', ' ')}</th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {rows.map((row, rIdx) => (
                      <tr key={rIdx}>
                        {rowKeys.map((k) => (
                          <td key={k}>{row[k] === null || row[k] === undefined ? '-' : String(row[k])}</td>
                        ))}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}

            <div className="border-top pt-2 small text-muted">
              <div><strong>{t('কোয়েরি কোড:', 'Query Code:')}</strong> {result.query_code} | <strong>{t('মডেল:', 'Model:')}</strong> {result.model_name} ({result.model_version})</div>
              <div><strong>{t('তথ্যসূত্র:', 'Data Sources:')}</strong> {(result.data_sources || []).join(', ')}</div>
              <div><strong>{t('সীমাবদ্ধতা:', 'Limitations:')}</strong> {t(result.limitations_bn, result.limitations_en)}</div>
            </div>
          </div>
        </div>
      )}

      {/* Query Audit History */}
      <div className="card border-0 shadow-sm">
        <div className="card-header bg-white fw-semibold">
          <i className="bi bi-journal-text text-secondary me-2"></i>
          {t('সাম্প্রতিক এআই অনুসন্ধান লগ (PII-মুক্ত)', 'Recent AI Query Audit History (PII-Sanitized)')}
        </div>
        <div className="table-responsive">
          <table className="table table-sm table-hover mb-0 small">
            <thead className="table-light">
              <tr>
                <th>{t('কোড', 'Code')}</th>
                <th>{t('প্রশ্ন (পরিশোধিত)', 'Sanitized Question')}</th>
                <th>{t('টুল/উদ্দেশ্য', 'Tool / Intent')}</th>
                <th>{t('অবস্থা', 'Status')}</th>
                <th>{t('সময়', 'Latency')}</th>
              </tr>
            </thead>
            <tbody>
              {(historyQuery.data?.data || []).length === 0 ? (
                <tr>
                  <td colSpan="5" className="text-center text-muted py-3">
                    {t('এখনো কোনো এআই অনুসন্ধান রেকর্ড করা হয়নি।', 'No AI query logs recorded yet.')}
                  </td>
                </tr>
              ) : (
                (historyQuery.data?.data || []).map((log) => (
                  <tr key={log.id}>
                    <td className="fw-semibold">{log.query_code}</td>
                    <td>{log.sanitized_question}</td>
                    <td><code>{log.intent_code}</code></td>
                    <td>
                      <span className={`badge ${log.execution_status === 'COMPLETED' ? 'bg-success' : 'bg-danger'}`}>
                        {log.execution_status}
                      </span>
                    </td>
                    <td>{log.latency_ms} ms</td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
};

export default AiAssistantPage;
