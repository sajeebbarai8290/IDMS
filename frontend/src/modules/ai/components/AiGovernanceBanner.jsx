import React from 'react';
import { useLanguage } from '../../../contexts/LanguageContext';

export const AiGovernanceBanner = ({ provider = {}, governance = {} }) => {
  const { t } = useLanguage();

  return (
    <div className="alert alert-warning border-start border-4 border-warning shadow-sm d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <div className="fw-bold small">
          <i className="bi bi-shield-exclamation me-2"></i>
          {t(
            'মানব-নিয়ন্ত্রিত এআই সিদ্ধান্ত সহায়তা (স্বয়ংক্রিয় সিদ্ধান্ত গ্রহণ সম্পূর্ণ নিষিদ্ধ)',
            'Human-in-the-Loop AI Decision Support (Zero Autonomous Authority)'
          )}
        </div>
        <div className="small text-muted">
          {t(
            'এই এআই উপকারভোগী অনুমোদন, ত্রাণ বরাদ্দ বা কোনো আইনগত সিদ্ধান্ত স্বয়ংক্রিয়ভাবে নিতে পারে না। প্রতিটি খসড়া প্রতিবেদন ও পূর্বাভাস অনুমোদিত কর্মকর্তার পর্যালোচনা সাপেক্ষ।',
            'AI never autonomously approves beneficiaries, distributes relief, or issues official orders. All outputs are advisory drafts requiring authorized human sign-off.'
          )}
        </div>
      </div>
      <div className="d-flex flex-wrap gap-1">
        <span className="badge bg-dark">
          <i className="bi bi-cpu me-1"></i>
          {provider?.model_name || 'idms-sovereign-advisory-v2'} ({provider?.model_version || '2.0.0'})
        </span>
        <span className="badge bg-success">
          <i className="bi bi-incognito me-1"></i>
          {t('PII সুরক্ষিত', 'PII Masked')}
        </span>
        <span className="badge bg-primary">
          {governance?.data_residency_policy || 'BD_SOVEREIGN_ONLY'}
        </span>
      </div>
    </div>
  );
};

export default AiGovernanceBanner;
