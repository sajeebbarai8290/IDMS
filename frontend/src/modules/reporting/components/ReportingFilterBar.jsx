import React, { useMemo } from 'react';
import { useLanguage } from '../../../contexts/LanguageContext';

export const ReportingFilterBar = ({ filters, onChange, onReset, lookups = {}, compact = false }) => {
  const { t } = useLanguage();

  const handleField = (key, value) => {
    const next = { ...filters, [key]: value };
    if (key === 'division_id') {
      next.district_id = '';
      next.upazila_id = '';
      next.union_id = '';
    } else if (key === 'district_id') {
      next.upazila_id = '';
      next.union_id = '';
    } else if (key === 'upazila_id') {
      next.union_id = '';
    }
    onChange(next);
  };

  const units = lookups.administrative_units || [];
  const disasterCategories = lookups.disaster_categories || [];
  const disasters = lookups.disasters || [];
  const organizations = lookups.organizations || [];
  const projects = lookups.projects || [];
  const reliefCategories = lookups.relief_categories || [];
  const beneficiaryCategories = lookups.beneficiary_categories || [];
  const assessmentStatuses = lookups.assessment_statuses || [];
  const beneficiaryStatuses = lookups.beneficiary_statuses || ['DRAFT', 'PENDING_VERIFICATION', 'FIELD_VERIFIED', 'APPROVED', 'REJECTED'];
  const reliefStatuses = lookups.relief_statuses || ['DRAFT', 'SUBMITTED', 'UNDER_REVIEW', 'APPROVED', 'SANCTIONED', 'DISPATCHED', 'PARTIALLY_DISTRIBUTED', 'COMPLETED', 'CANCELLED'];
  const projectStatuses = lookups.project_statuses || ['PROPOSED', 'UNDER_REVIEW', 'APPROVED', 'ONGOING', 'SUSPENDED', 'COMPLETED', 'CLOSED'];

  const divisions = useMemo(
    () => units.filter((u) => u.tier_level === 'DIVISION'),
    [units]
  );

  const districts = useMemo(() => {
    const list = units.filter((u) => u.tier_level === 'DISTRICT');
    return filters.division_id ? list.filter((u) => u.parent_id === filters.division_id) : list;
  }, [units, filters.division_id]);

  const upazilas = useMemo(() => {
    const list = units.filter((u) => u.tier_level === 'UPAZILA');
    if (filters.district_id) return list.filter((u) => u.parent_id === filters.district_id);
    if (filters.division_id) {
      const distIds = new Set(districts.map((d) => d.id));
      return list.filter((u) => distIds.has(u.parent_id));
    }
    return list;
  }, [units, filters.district_id, filters.division_id, districts]);

  const unions = useMemo(() => {
    const list = units.filter((u) => u.tier_level === 'UNION');
    if (filters.upazila_id) return list.filter((u) => u.parent_id === filters.upazila_id);
    if (filters.district_id) {
      const upzIds = new Set(upazilas.map((u) => u.id));
      return list.filter((u) => upzIds.has(u.parent_id));
    }
    return list;
  }, [units, filters.upazila_id, filters.district_id, upazilas]);

  return (
    <div className="card border-0 shadow-sm mb-3">
      <div className="card-body py-3">
        <div className="row g-2 align-items-end">
          {/* Date Range */}
          <div className="col-6 col-sm-3 col-lg-2">
            <label className="form-label small fw-semibold mb-1">{t('তারিখ হতে', 'Date From')}</label>
            <input
              type="date"
              className="form-control form-control-sm"
              value={filters.date_from || ''}
              onChange={(e) => handleField('date_from', e.target.value)}
            />
          </div>

          <div className="col-6 col-sm-3 col-lg-2">
            <label className="form-label small fw-semibold mb-1">{t('তারিখ পর্যন্ত', 'Date To')}</label>
            <input
              type="date"
              className="form-control form-control-sm"
              value={filters.date_to || ''}
              onChange={(e) => handleField('date_to', e.target.value)}
            />
          </div>

          {/* Disaster Type / Event */}
          <div className="col-12 col-sm-6 col-lg-2">
            <label className="form-label small fw-semibold mb-1">{t('দুর্যোগের ধরন', 'Disaster Type')}</label>
            <select
              className="form-select form-select-sm"
              value={filters.disaster_category || ''}
              onChange={(e) => handleField('disaster_category', e.target.value)}
            >
              <option value="">{t('সকল ধরন', 'All Types')}</option>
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

          {/* Cascading Geographical Filters: Division -> District -> Upazila -> Union */}
          <div className="col-6 col-sm-3 col-lg-3">
            <label className="form-label small fw-semibold mb-1">{t('বিভাগ', 'Division')}</label>
            <select
              className="form-select form-select-sm"
              value={filters.division_id || ''}
              onChange={(e) => handleField('division_id', e.target.value)}
            >
              <option value="">{t('সকল বিভাগ', 'All Divisions')}</option>
              {divisions.map((u) => (
                <option key={u.id} value={u.id}>{t(u.name_bn, u.name_en)}</option>
              ))}
            </select>
          </div>

          <div className="col-6 col-sm-3 col-lg-3">
            <label className="form-label small fw-semibold mb-1">{t('জেলা', 'District')}</label>
            <select
              className="form-select form-select-sm"
              value={filters.district_id || ''}
              onChange={(e) => handleField('district_id', e.target.value)}
            >
              <option value="">{t('সকল জেলা', 'All Districts')}</option>
              {districts.map((u) => (
                <option key={u.id} value={u.id}>{t(u.name_bn, u.name_en)}</option>
              ))}
            </select>
          </div>

          <div className="col-6 col-sm-3 col-lg-3">
            <label className="form-label small fw-semibold mb-1">{t('উপজেলা', 'Upazila')}</label>
            <select
              className="form-select form-select-sm"
              value={filters.upazila_id || ''}
              onChange={(e) => handleField('upazila_id', e.target.value)}
            >
              <option value="">{t('সকল উপজেলা', 'All Upazilas')}</option>
              {upazilas.map((u) => (
                <option key={u.id} value={u.id}>{t(u.name_bn, u.name_en)}</option>
              ))}
            </select>
          </div>

          <div className="col-6 col-sm-3 col-lg-3">
            <label className="form-label small fw-semibold mb-1">{t('ইউনিয়ন', 'Union')}</label>
            <select
              className="form-select form-select-sm"
              value={filters.union_id || ''}
              onChange={(e) => handleField('union_id', e.target.value)}
            >
              <option value="">{t('সকল ইউনিয়ন', 'All Unions')}</option>
              {unions.map((u) => (
                <option key={u.id} value={u.id}>{t(u.name_bn, u.name_en)}</option>
              ))}
            </select>
          </div>

          {!compact && (
            <>
              <div className="col-6 col-sm-4 col-lg-2">
                <label className="form-label small fw-semibold mb-1">{t('উপকারভোগী অবস্থা', 'Beneficiary Status')}</label>
                <select
                  className="form-select form-select-sm"
                  value={filters.beneficiary_status || ''}
                  onChange={(e) => handleField('beneficiary_status', e.target.value)}
                >
                  <option value="">{t('সকল অবস্থা', 'All Statuses')}</option>
                  {beneficiaryStatuses.map((s) => (
                    <option key={s} value={s}>{s}</option>
                  ))}
                </select>
              </div>

              <div className="col-6 col-sm-4 col-lg-2">
                <label className="form-label small fw-semibold mb-1">{t('ত্রাণ অবস্থা', 'Relief Status')}</label>
                <select
                  className="form-select form-select-sm"
                  value={filters.relief_status || ''}
                  onChange={(e) => handleField('relief_status', e.target.value)}
                >
                  <option value="">{t('সকল অবস্থা', 'All Statuses')}</option>
                  {reliefStatuses.map((s) => (
                    <option key={s} value={s}>{s}</option>
                  ))}
                </select>
              </div>

              <div className="col-6 col-sm-4 col-lg-2">
                <label className="form-label small fw-semibold mb-1">{t('প্রকল্প অবস্থা', 'Project Status')}</label>
                <select
                  className="form-select form-select-sm"
                  value={filters.project_status || ''}
                  onChange={(e) => handleField('project_status', e.target.value)}
                >
                  <option value="">{t('সকল অবস্থা', 'All Statuses')}</option>
                  {projectStatuses.map((s) => (
                    <option key={s} value={s}>{s}</option>
                  ))}
                </select>
              </div>

              <div className="col-6 col-sm-4 col-lg-2">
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

              <div className="col-6 col-sm-4 col-lg-2">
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

              <div className="col-6 col-sm-4 col-lg-2">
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

              {projects.length > 0 && (
                <div className="col-12 col-sm-6 col-lg-4">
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
              )}
            </>
          )}

          <div className="col-12 col-sm-4 col-lg-auto ms-lg-auto">
            <button type="button" className="btn btn-sm btn-outline-secondary w-100" onClick={onReset}>
              <i className="bi bi-arrow-counterclockwise me-1"></i>
              {t('ফিল্টার রিসেট', 'Reset Filters')}
            </button>
          </div>
        </div>
      </div>
    </div>
  );
};

export default ReportingFilterBar;
