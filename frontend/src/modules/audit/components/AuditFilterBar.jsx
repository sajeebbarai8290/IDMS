import React from 'react';
import { useLanguage } from '../../../contexts/LanguageContext';

export const AuditFilterBar = ({
  filters,
  onChange,
  onReset,
  lookups = {},
  hideEventType = false,
}) => {
  const { t, lang } = useLanguage();

  const updateField = (key, value) => {
    onChange({ ...filters, [key]: value });
  };

  return (
    <div className="card border-0 shadow-sm mb-3">
      <div className="card-body py-3">
        <div className="row g-2 align-items-end">
          <div className="col-md-3">
            <label className="form-label small fw-semibold mb-1">
              {t('অনুসন্ধান', 'Search')}
            </label>
            <input
              type="text"
              className="form-control form-control-sm"
              placeholder={t('অ্যাকশন, সারসংক্ষেপ, আইপি, কোরিলেশন আইডি...', 'Action, summary, IP, correlation ID...')}
              value={filters.search || ''}
              onChange={(e) => updateField('search', e.target.value)}
            />
          </div>

          <div className="col-md-2">
            <label className="form-label small fw-semibold mb-1">
              {t('ব্যবহারকারী', 'User')}
            </label>
            <select
              className="form-select form-select-sm"
              value={filters.user_id || ''}
              onChange={(e) => updateField('user_id', e.target.value)}
            >
              <option value="">{t('সকল ব্যবহারকারী', 'All Users')}</option>
              {(lookups.users || []).map((u) => (
                <option key={u.id} value={u.id}>
                  {lang === 'bn' ? (u.full_name_bn || u.full_name_en) : u.full_name_en} ({u.role_code})
                </option>
              ))}
            </select>
          </div>

          <div className="col-md-2">
            <label className="form-label small fw-semibold mb-1">
              {t('মডিউল', 'Module')}
            </label>
            <select
              className="form-select form-select-sm"
              value={filters.module_code || ''}
              onChange={(e) => updateField('module_code', e.target.value)}
            >
              <option value="">{t('সকল মডিউল', 'All Modules')}</option>
              {(lookups.modules || []).map((m) => (
                <option key={m.code} value={m.code}>
                  {lang === 'bn' ? m.name_bn : m.name_en}
                </option>
              ))}
            </select>
          </div>

          <div className="col-md-2">
            <label className="form-label small fw-semibold mb-1">
              {t('কার্যক্রম (Action)', 'Action')}
            </label>
            <input
              type="text"
              list="audit-actions-list"
              className="form-control form-control-sm"
              placeholder={t('যেমন: ROLE_UPDATED', 'e.g. ROLE_UPDATED')}
              value={filters.action_name || ''}
              onChange={(e) => updateField('action_name', e.target.value)}
            />
            <datalist id="audit-actions-list">
              {(lookups.actions || []).map((act) => (
                <option key={act} value={act} />
              ))}
            </datalist>
          </div>

          {!hideEventType && (
            <div className="col-md-3">
              <label className="form-label small fw-semibold mb-1">
                {t('ঘটনার ধরন', 'Event Type')}
              </label>
              <select
                className="form-select form-select-sm"
                value={filters.event_type || ''}
                onChange={(e) => updateField('event_type', e.target.value)}
              >
                <option value="">{t('সকল ধরন', 'All Event Types')}</option>
                {(lookups.event_types || []).map((et) => (
                  <option key={et} value={et}>{et}</option>
                ))}
              </select>
            </div>
          )}

          <div className="col-md-2">
            <label className="form-label small fw-semibold mb-1">
              {t('গুরুত্ব (Severity)', 'Severity')}
            </label>
            <select
              className="form-select form-select-sm"
              value={filters.severity || ''}
              onChange={(e) => updateField('severity', e.target.value)}
            >
              <option value="">{t('সকল স্তর', 'All Severities')}</option>
              {(lookups.severities || ['INFO', 'LOW', 'MEDIUM', 'HIGH', 'CRITICAL']).map((sev) => (
                <option key={sev} value={sev}>{sev}</option>
              ))}
            </select>
          </div>

          <div className="col-md-2">
            <label className="form-label small fw-semibold mb-1">
              {t('সংগঠন', 'Organization')}
            </label>
            <select
              className="form-select form-select-sm"
              value={filters.organization_id || ''}
              onChange={(e) => updateField('organization_id', e.target.value)}
            >
              <option value="">{t('সকল সংগঠন', 'All Organizations')}</option>
              {(lookups.organizations || []).map((org) => (
                <option key={org.id} value={org.id}>
                  {lang === 'bn' ? (org.name_bn || org.name_en) : org.name_en}
                </option>
              ))}
            </select>
          </div>

          <div className="col-md-2">
            <label className="form-label small fw-semibold mb-1">
              {t('অধিক্ষেত্র', 'Jurisdiction')}
            </label>
            <select
              className="form-select form-select-sm"
              value={filters.administrative_unit_id || ''}
              onChange={(e) => updateField('administrative_unit_id', e.target.value)}
            >
              <option value="">{t('সকল অধিক্ষেত্র', 'All Units')}</option>
              {(lookups.administrative_units || []).map((u) => (
                <option key={u.id} value={u.id}>
                  [{u.tier_level}] {lang === 'bn' ? (u.name_bn || u.name_en) : u.name_en}
                </option>
              ))}
            </select>
          </div>

          <div className="col-md-2">
            <label className="form-label small fw-semibold mb-1">
              {t('শুরুর তারিখ', 'Date From')}
            </label>
            <input
              type="date"
              className="form-control form-control-sm"
              value={filters.date_from || ''}
              onChange={(e) => updateField('date_from', e.target.value)}
            />
          </div>

          <div className="col-md-2">
            <label className="form-label small fw-semibold mb-1">
              {t('শেষ তারিখ', 'Date To')}
            </label>
            <input
              type="date"
              className="form-control form-control-sm"
              value={filters.date_to || ''}
              onChange={(e) => updateField('date_to', e.target.value)}
            />
          </div>

          <div className="col-md-2 d-flex gap-1">
            <button
              type="button"
              className="btn btn-outline-secondary btn-sm w-100"
              onClick={onReset}
            >
              <i className="bi bi-arrow-counterclockwise me-1"></i>
              {t('রিসেট', 'Reset')}
            </button>
          </div>
        </div>
      </div>
    </div>
  );
};

export default AuditFilterBar;
