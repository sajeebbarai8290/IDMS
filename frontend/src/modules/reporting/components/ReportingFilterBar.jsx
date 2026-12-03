import React from 'react';
import { useLanguage } from '../../../contexts/LanguageContext';

export const ReportingFilterBar = ({ filters, onChange, onReset, lookups = {}, compact = false }) => {
  const { t } = useLanguage();

  const handleField = (key, value) => {
    onChange({ ...filters, [key]: value });
  };

  const units = lookups.administrative_units || [];
  const disasterCategories = lookups.disaster_categories || [];
  const disasters = lookups.disasters || [];
  const organizations = lookups.organizations || [];
  const projects = lookups.projects || [];
  const reliefCategories = lookups.relief_categories || [];
  const beneficiaryCategories = lookups.beneficiary_categories || [];
  const assessmentStatuses = lookups.assessment_statuses || [];

  return (
    <div className="card border-0 shadow-sm mb-3">
      <div className="card-body py-3">
        <div className="row g-2 align-items-end">
          <div className="col-12 col-sm-6 col-lg-3">
            <label className="form-label small fw-semibold mb-1">{t('দুর্যোগ ক্যাটাগরি', 'Disaster Category')}</label>
            <select
              className="form-select form-select-sm"
              value={filters.disaster_category || ''}
              onChange={(e) => handleField('disaster_category', e.target.value)}
            >
              <option value="">{t('সকল ক্যাটাগরি', 'All Categories')}</option>
              {disasterCategories.map((c) => (
                <option key={c.id} value={c.id}>{t(c.name_bn, c.name_en)}</option>
              ))}
            </select>
          </div>

          <div className="col-12 col-sm-6 col-lg-3">
            <label className="form-label small fw-semibold mb-1">{t('দুর্যোগ ইভেন্ট', 'Disaster Event')}</label>
            <select
              className="form-select form-select-sm"
              value={filters.disaster_event_id || ''}
              onChange={(e) => handleField('disaster_event_id', e.target.value)}
            >
              <option value="">{t('সকল দুর্যোগ', 'All Disasters')}</option>
              {disasters.map((d) => (
                <option key={d.id} value={d.id}>{t(d.name_bn, d.name_en)} ({d.disaster_code})</option>
              ))}
            </select>
          </div>

          <div className="col-12 col-sm-6 col-lg-3">
            <label className="form-label small fw-semibold mb-1">{t('ভৌগোলিক এলাকা', 'Geographical Location')}</label>
            <select
              className="form-select form-select-sm"
              value={filters.administrative_unit_id || ''}
              onChange={(e) => handleField('administrative_unit_id', e.target.value)}
            >
              <option value="">{t('সকল অনুমোদিত এলাকা', 'All Accessible Units')}</option>
              {units.map((u) => (
                <option key={u.id} value={u.id}>
                  [{u.tier_level}] {t(u.name_bn, u.name_en)}
                </option>
              ))}
            </select>
          </div>

          <div className="col-12 col-sm-6 col-lg-3">
            <label className="form-label small fw-semibold mb-1">{t('সংস্থা / সংগঠন', 'Organization')}</label>
            <select
              className="form-select form-select-sm"
              value={filters.organization_id || ''}
              onChange={(e) => handleField('organization_id', e.target.value)}
            >
              <option value="">{t('সকল সংস্থা', 'All Organizations')}</option>
              {organizations.map((o) => (
                <option key={o.id} value={o.id}>{t(o.name_bn || o.name_en, o.name_en)}</option>
              ))}
            </select>
          </div>

          {!compact && (
            <>
              <div className="col-12 col-sm-6 col-lg-3">
                <label className="form-label small fw-semibold mb-1">{t('উপকারভোগী শ্রেণি', 'Beneficiary Category')}</label>
                <select
                  className="form-select form-select-sm"
                  value={filters.beneficiary_category || ''}
                  onChange={(e) => handleField('beneficiary_category', e.target.value)}
                >
                  <option value="">{t('সকল শ্রেণি', 'All Categories')}</option>
                  {beneficiaryCategories.map((b) => (
                    <option key={b.code} value={b.code}>{t(b.name_bn, b.name_en)}</option>
                  ))}
                </select>
              </div>

              <div className="col-12 col-sm-6 col-lg-3">
                <label className="form-label small fw-semibold mb-1">{t('প্রকল্প', 'Project')}</label>
                <select
                  className="form-select form-select-sm"
                  value={filters.project_id || ''}
                  onChange={(e) => handleField('project_id', e.target.value)}
                >
                  <option value="">{t('সকল প্রকল্প', 'All Projects')}</option>
                  {projects.map((p) => (
                    <option key={p.id} value={p.id}>{p.project_code} - {t(p.title_bn, p.title_en)}</option>
                  ))}
                </select>
              </div>

              <div className="col-12 col-sm-6 col-lg-2">
                <label className="form-label small fw-semibold mb-1">{t('ত্রাণ খাত', 'Relief Category')}</label>
                <select
                  className="form-select form-select-sm"
                  value={filters.relief_category_id || ''}
                  onChange={(e) => handleField('relief_category_id', e.target.value)}
                >
                  <option value="">{t('সকল খাত', 'All Relief')}</option>
                  {reliefCategories.map((r) => (
                    <option key={r.id} value={r.id}>{t(r.name_bn, r.name_en)}</option>
                  ))}
                </select>
              </div>

              <div className="col-12 col-sm-6 col-lg-2">
                <label className="form-label small fw-semibold mb-1">{t('নিরূপণ অবস্থা', 'Assessment Status')}</label>
                <select
                  className="form-select form-select-sm"
                  value={filters.assessment_status || ''}
                  onChange={(e) => handleField('assessment_status', e.target.value)}
                >
                  <option value="">{t('সকল অবস্থা', 'All Statuses')}</option>
                  {assessmentStatuses.map((s) => (
                    <option key={s} value={s}>{s}</option>
                  ))}
                </select>
              </div>
            </>
          )}

          <div className="col-6 col-sm-4 col-lg-1">
            <label className="form-label small fw-semibold mb-1">{t('হতে', 'From')}</label>
            <input
              type="date"
              className="form-control form-control-sm"
              value={filters.date_from || ''}
              onChange={(e) => handleField('date_from', e.target.value)}
            />
          </div>

          <div className="col-6 col-sm-4 col-lg-1">
            <label className="form-label small fw-semibold mb-1">{t('পর্যন্ত', 'To')}</label>
            <input
              type="date"
              className="form-control form-control-sm"
              value={filters.date_to || ''}
              onChange={(e) => handleField('date_to', e.target.value)}
            />
          </div>

          <div className="col-12 col-sm-4 col-lg-auto ms-lg-auto">
            <button type="button" className="btn btn-sm btn-outline-secondary w-100" onClick={onReset}>
              <i className="bi bi-arrow-counterclockwise me-1"></i>
              {t('ফিল্টার রিসেট', 'Reset')}
            </button>
          </div>
        </div>
      </div>
    </div>
  );
};

export default ReportingFilterBar;
