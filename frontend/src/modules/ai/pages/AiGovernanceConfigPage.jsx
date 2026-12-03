import React, { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import aiApi from '../../../api/aiApi';
import { useLanguage } from '../../../contexts/LanguageContext';
import Loader from '../../../components/common/Loader';
import AlertBanner from '../../../components/common/AlertBanner';
import AiGovernanceBanner from '../components/AiGovernanceBanner';
import { formatAiApiError } from '../utils/aiPermissions';

export const AiGovernanceConfigPage = () => {
  const { t } = useLanguage();
  const queryClient = useQueryClient();
  const [form, setForm] = useState(null);
  const [feedback, setFeedback] = useState(null);

  const configQuery = useQuery({
    queryKey: ['ai-governance-config'],
    queryFn: () => aiApi.getConfig(),
  });

  useEffect(() => {
    if (configQuery.data?.data && !form) {
      setForm(configQuery.data.data);
    }
  }, [configQuery.data, form]);

  const updateMutation = useMutation({
    mutationFn: (payload) => aiApi.updateConfig(payload),
    onSuccess: (res) => {
      setForm(res?.data || form);
      setFeedback({ type: 'success', text: res?.message || t('এআই নীতিমালা সংরক্ষিত হয়েছে।', 'AI governance configuration saved.') });
      queryClient.invalidateQueries({ queryKey: ['ai-governance-config'] });
      queryClient.invalidateQueries({ queryKey: ['ai-status'] });
    },
    onError: (err) => {
      setFeedback({ type: 'danger', text: formatAiApiError(err, t('কনফিগারেশন সংরক্ষণ ব্যর্থ হয়েছে।', 'Failed to update AI configuration.')) });
    },
  });

  if (configQuery.isLoading || !form) {
    return <Loader message={t('এআই গভর্নেন্স কনফিগারেশন লোড হচ্ছে...', 'Loading AI Governance Configuration...')} />;
  }

  if (configQuery.isError) {
    return <AlertBanner type="danger" message={formatAiApiError(configQuery.error)} />;
  }

  const handleSave = (e) => {
    e.preventDefault();
    updateMutation.mutate({
      is_enabled: Boolean(form.is_enabled),
      enable_report_generation: Boolean(form.enable_report_generation),
      enable_predictive_analytics: Boolean(form.enable_predictive_analytics),
      enable_nl_search: Boolean(form.enable_nl_search),
      active_provider: form.active_provider,
      active_model_name: form.active_model_name,
      active_model_version: form.active_model_version,
      max_query_length: Number(form.max_query_length),
      rate_limit_per_minute: Number(form.rate_limit_per_minute),
      data_residency_policy: form.data_residency_policy,
      allow_external_provider: Boolean(form.allow_external_provider),
      pii_masking_strict: Boolean(form.pii_masking_strict),
      prompt_injection_guard: Boolean(form.prompt_injection_guard),
    });
  };

  return (
    <div className="container-fluid py-2">
      <div className="mb-3">
        <h4 className="fw-bold mb-1">
          <i className="bi bi-sliders text-primary me-2"></i>
          {t('এআই গভর্নেন্স, প্রোভাইডার ও নিরাপত্তা নিয়ন্ত্রণ', 'AI Governance, Provider & Residency Controls')}
        </h4>
        <p className="text-muted small mb-0">
          {t('এআই সক্রিয়/নিষ্ক্রিয় সুইচ, ডেটা রেসিডেন্সি ও PII সুরক্ষা নীতি নির্ধারণ', 'Master kill-switch, sovereign residency policy, PII masking, and rate-limit controls')}
        </p>
      </div>

      <AiGovernanceBanner />

      {feedback && <div className={`alert alert-${feedback.type} py-2 small`}>{feedback.text}</div>}

      <form onSubmit={handleSave} className="card border-0 shadow-sm">
        <div className="card-body">
          <div className="row g-3">
            <div className="col-md-6">
              <div className="form-check form-switch mb-2">
                <input
                  id="aiMasterSwitch"
                  className="form-check-input"
                  type="checkbox"
                  checked={Boolean(form.is_enabled)}
                  onChange={(e) => setForm({ ...form, is_enabled: e.target.checked })}
                />
                <label className="form-check-label fw-bold" htmlFor="aiMasterSwitch">
                  {t('এআই ফিচারসমূহ সক্রিয় (Master AI Switch)', 'Master AI Features Enabled')}
                </label>
              </div>
              <div className="form-check form-switch mb-2">
                <input
                  id="aiRptSwitch"
                  className="form-check-input"
                  type="checkbox"
                  checked={Boolean(form.enable_report_generation)}
                  onChange={(e) => setForm({ ...form, enable_report_generation: e.target.checked })}
                />
                <label className="form-check-label small" htmlFor="aiRptSwitch">
                  {t('এআই খসড়া প্রতিবেদন তৈরি সক্রিয়', 'Enable AI Draft Report Generation')}
                </label>
              </div>
              <div className="form-check form-switch mb-2">
                <input
                  id="aiPredSwitch"
                  className="form-check-input"
                  type="checkbox"
                  checked={Boolean(form.enable_predictive_analytics)}
                  onChange={(e) => setForm({ ...form, enable_predictive_analytics: e.target.checked })}
                />
                <label className="form-check-label small" htmlFor="aiPredSwitch">
                  {t('পূর্বাভাস ও ঝুঁকি বিশ্লেষণ সক্রিয়', 'Enable Predictive Analytics & Forecasts')}
                </label>
              </div>
              <div className="form-check form-switch">
                <input
                  id="aiNlSwitch"
                  className="form-check-input"
                  type="checkbox"
                  checked={Boolean(form.enable_nl_search)}
                  onChange={(e) => setForm({ ...form, enable_nl_search: e.target.checked })}
                />
                <label className="form-check-label small" htmlFor="aiNlSwitch">
                  {t('প্রাকৃতিক ভাষা অনুসন্ধান সক্রিয়', 'Enable Controlled Natural Language Search')}
                </label>
              </div>
            </div>

            <div className="col-md-6">
              <div className="mb-2">
                <label className="form-label small fw-semibold">{t('সক্রিয় এআই প্রোভাইডার', 'Active AI Provider')}</label>
                <select
                  className="form-select form-select-sm"
                  value={form.active_provider}
                  onChange={(e) => setForm({ ...form, active_provider: e.target.value })}
                >
                  <option value="sovereign_local">sovereign_local (On-Premise Sovereign Engine)</option>
                  <option value="gov_llm_gateway">gov_llm_gateway (Government-Hosted LLM Gateway)</option>
                  <option value="external_approved">external_approved (Explicitly Authorized External Provider)</option>
                </select>
              </div>

              <div className="mb-2">
                <label className="form-label small fw-semibold">{t('ডেটা রেসিডেন্সি নীতি', 'Data Residency Policy')}</label>
                <select
                  className="form-select form-select-sm"
                  value={form.data_residency_policy}
                  onChange={(e) => setForm({ ...form, data_residency_policy: e.target.value })}
                >
                  <option value="BD_SOVEREIGN_ONLY">BD_SOVEREIGN_ONLY</option>
                  <option value="GOV_HOSTED_AND_APPROVED_CLOUD">GOV_HOSTED_AND_APPROVED_CLOUD</option>
                </select>
              </div>

              <div className="row g-2">
                <div className="col-6">
                  <label className="form-label small fw-semibold">{t('প্রতি মিনিটে সীমা', 'Rate Limit / Min')}</label>
                  <input
                    type="number"
                    className="form-control form-control-sm"
                    value={form.rate_limit_per_minute}
                    onChange={(e) => setForm({ ...form, rate_limit_per_minute: e.target.value })}
                  />
                </div>
                <div className="col-6">
                  <label className="form-label small fw-semibold">{t('সর্বোচ্চ প্রশ্ন দৈর্ঘ্য', 'Max Query Length')}</label>
                  <input
                    type="number"
                    className="form-control form-control-sm"
                    value={form.max_query_length}
                    onChange={(e) => setForm({ ...form, max_query_length: e.target.value })}
                  />
                </div>
              </div>
            </div>

            <div className="col-12 border-top pt-3">
              <div className="d-flex flex-wrap gap-4">
                <div className="form-check form-switch">
                  <input
                    id="aiPiiMask"
                    className="form-check-input"
                    type="checkbox"
                    checked={Boolean(form.pii_masking_strict)}
                    onChange={(e) => setForm({ ...form, pii_masking_strict: e.target.checked })}
                  />
                  <label className="form-check-label small" htmlFor="aiPiiMask">
                    {t('কঠোর PII ও NID মাস্কিং', 'Strict PII & NID Masking')}
                  </label>
                </div>

                <div className="form-check form-switch">
                  <input
                    id="aiPromptGuard"
                    className="form-check-input"
                    type="checkbox"
                    checked={Boolean(form.prompt_injection_guard)}
                    onChange={(e) => setForm({ ...form, prompt_injection_guard: e.target.checked })}
                  />
                  <label className="form-check-label small" htmlFor="aiPromptGuard">
                    {t('প্রম্পট ও SQL ইনজেকশন সুরক্ষা', 'Prompt & SQL Injection Guard')}
                  </label>
                </div>

                <div className="form-check form-switch">
                  <input
                    id="aiAllowExternal"
                    className="form-check-input"
                    type="checkbox"
                    checked={Boolean(form.allow_external_provider)}
                    onChange={(e) => setForm({ ...form, allow_external_provider: e.target.checked })}
                  />
                  <label className="form-check-label small" htmlFor="aiAllowExternal">
                    {t('অনুমোদিত বাহ্যিক প্রোভাইডার অনুমতি', 'Allow Authorized External Provider')}
                  </label>
                </div>
              </div>
            </div>
          </div>
        </div>
        <div className="card-footer bg-white text-end">
          <button type="submit" className="btn btn-primary btn-sm" disabled={updateMutation.isPending}>
            <i className="bi bi-save me-1"></i>
            {updateMutation.isPending ? t('সংরক্ষণ হচ্ছে...', 'Saving...') : t('নীতিমালা সংরক্ষণ করুন', 'Save AI Governance Policy')}
          </button>
        </div>
      </form>
    </div>
  );
};

export default AiGovernanceConfigPage;
