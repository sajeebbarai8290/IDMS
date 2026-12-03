import React, { useState } from 'react';
import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import auditApi from '../../../api/auditApi';
import { useLanguage } from '../../../contexts/LanguageContext';
import Loader from '../../../components/common/Loader';
import AlertBanner from '../../../components/common/AlertBanner';
import EmptyState from '../../../components/common/EmptyState';
import AuditFilterBar from '../components/AuditFilterBar';
import { SeverityBadge } from '../components/AuditBadges';
import { formatAuditApiError, formatAuditDateTime } from '../utils/auditPermissions';

const EMPTY_FILTERS = {
  search: '',
  user_id: '',
  module_code: '',
  action_name: '',
  severity: '',
  organization_id: '',
  administrative_unit_id: '',
  date_from: '',
  date_to: '',
};

export const AuditPiiAccessPage = () => {
  const { t, lang } = useLanguage();
  const [filters, setFilters] = useState(EMPTY_FILTERS);
  const [page, setPage] = useState(1);

  const cleanParams = {
    ...Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== '' && v != null)),
    page,
    per_page: 20,
  };

  const { data: lookupsRes } = useQuery({
    queryKey: ['audit', 'lookups'],
    queryFn: () => auditApi.getLookups(),
  });

  const { data: res, isLoading, error } = useQuery({
    queryKey: ['audit', 'pii-access', cleanParams],
    queryFn: () => auditApi.getPiiAccessLogs(cleanParams),
  });

  const logs = res?.data || [];
  const meta = res?.meta || {};
  const lookups = lookupsRes?.data || {};

  return (
    <div className="container-fluid py-3">
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
          <h4 className="fw-bold mb-1">
            <i className="bi bi-eye-slash-fill text-warning me-2"></i>
            {t('সংবেদনশীল ব্যক্তিগত তথ্য (PII) প্রবেশ অডিট লগ', 'PII Decryption Access Audit Ledger')}
          </h4>
          <p className="text-muted small mb-0">
            {t(
              'উপকারভোগী ও স্বেচ্ছাসেবকের গোপন এনআইডি/মোবাইল নম্বর আনমাস্ক করার সম্পূর্ণ নিরীক্ষা লগ',
              'Dedicated audit ledger tracking authorized unmasking of citizen NID and contact PII'
            )}
          </p>
        </div>

        <Link to="/audit/logs" className="btn btn-sm btn-outline-secondary">
          <i className="bi bi-arrow-left me-1"></i>
          {t('সকল অডিট লগ', 'All Audit Logs')}
        </Link>
      </div>

      <AuditFilterBar
        filters={filters}
        onChange={(next) => { setPage(1); setFilters(next); }}
        onReset={() => { setPage(1); setFilters(EMPTY_FILTERS); }}
        lookups={lookups}
        hideEventType
      />

      {error && (
        <AlertBanner variant="danger" message={formatAuditApiError(error, t('ব্যক্তিগত তথ্য প্রবেশ লগ লোড ব্যর্থ হয়েছে।', 'Failed to load PII access logs.'))} />
      )}

      {isLoading ? (
        <Loader message="ব্যক্তিগত তথ্য প্রবেশ লগ লোড হচ্ছে..." messageEn="Loading PII access audit logs..." />
      ) : logs.length === 0 ? (
        <EmptyState
          icon="bi-shield-check"
          title={t('কোনো ব্যক্তিগত তথ্য প্রবেশ ইভেন্ট নেই', 'No PII Decryption Events Found')}
          description={t('নির্বাচিত ফিল্টারে কোনো ব্যক্তিগত তথ্য আনমাস্ক ইভেন্ট পাওয়া যায়নি।', 'No PII decryption events match your filters.')}
        />
      ) : (
        <div className="card border-0 shadow-sm">
          <div className="table-responsive">
            <table className="table table-sm table-hover align-middle mb-0">
              <thead className="table-light">
                <tr>
                  <th>{t('সময়', 'Timestamp')}</th>
                  <th>{t('গুরুত্ব', 'Severity')}</th>
                  <th>{t('কার্যক্রম', 'Action')}</th>
                  <th>{t('কর্মকর্তা', 'Officer')}</th>
                  <th>{t('অধিক্ষেত্র', 'Jurisdiction')}</th>
                  <th>{t('রেকর্ড', 'Target Record')}</th>
                  <th>{t('আইপি', 'IP')}</th>
                  <th className="text-end">{t('বিবরণ', 'Detail')}</th>
                </tr>
              </thead>
              <tbody>
                {logs.map((log) => (
                  <tr key={log.id}>
                    <td className="small text-nowrap">{formatAuditDateTime(log.created_at, lang)}</td>
                    <td><SeverityBadge severity={log.severity} /></td>
                    <td className="small font-monospace fw-semibold">{log.action_name}</td>
                    <td className="small">
                      {log.user ? `${lang === 'bn' ? (log.user.full_name_bn || log.user.full_name_en) : log.user.full_name_en} (${log.user.role_code})` : 'System'}
                    </td>
                    <td className="small">{log.administrative_unit?.name_en || '-'}</td>
                    <td className="small font-monospace">{log.auditable_model} #{log.auditable_id || '-'}</td>
                    <td className="small font-monospace">{log.ip_address || '-'}</td>
                    <td className="text-end">
                      <Link to={`/audit/logs/${log.id}`} className="btn btn-outline-primary btn-sm">
                        <i className="bi bi-eye"></i>
                      </Link>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          {meta.last_page > 1 && (
            <div className="card-footer bg-white d-flex justify-content-between align-items-center">
              <small className="text-muted">
                {t(`মোট ${meta.total}টি রেকর্ড`, `Total ${meta.total} records`)}
              </small>
              <div className="btn-group btn-group-sm">
                <button type="button" className="btn btn-outline-secondary" disabled={meta.current_page <= 1} onClick={() => setPage((p) => p - 1)}>
                  {t('পূর্ববর্তী', 'Previous')}
                </button>
                <button type="button" className="btn btn-outline-secondary" disabled={meta.current_page >= meta.last_page} onClick={() => setPage((p) => p + 1)}>
                  {t('পরবর্তী', 'Next')}
                </button>
              </div>
            </div>
          )}
        </div>
      )}
    </div>
  );
};

export default AuditPiiAccessPage;
