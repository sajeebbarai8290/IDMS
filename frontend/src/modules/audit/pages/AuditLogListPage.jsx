import React, { useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery } from '@tanstack/react-query';
import auditApi from '../../../api/auditApi';
import { useAuth } from '../../../hooks/useAuth';
import { useLanguage } from '../../../contexts/LanguageContext';
import Loader from '../../../components/common/Loader';
import AlertBanner from '../../../components/common/AlertBanner';
import EmptyState from '../../../components/common/EmptyState';
import AuditFilterBar from '../components/AuditFilterBar';
import { EventTypeBadge, SeverityBadge } from '../components/AuditBadges';
import {
  canExportAuditLogs,
  formatAuditApiError,
  formatAuditDateTime,
  triggerAuditBlobDownload,
} from '../utils/auditPermissions';

const EMPTY_FILTERS = {
  search: '',
  user_id: '',
  module_code: '',
  action_name: '',
  event_type: '',
  severity: '',
  organization_id: '',
  administrative_unit_id: '',
  date_from: '',
  date_to: '',
};

export const AuditLogListPage = () => {
  const { user } = useAuth();
  const { t, lang } = useLanguage();
  const [filters, setFilters] = useState(EMPTY_FILTERS);
  const [page, setPage] = useState(1);
  const [feedback, setFeedback] = useState(null);

  const cleanParams = {
    ...Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== '' && v != null)),
    page,
    per_page: 20,
  };

  const { data: lookupsRes } = useQuery({
    queryKey: ['audit', 'lookups'],
    queryFn: () => auditApi.getLookups(),
  });

  const { data: logsRes, isLoading, error } = useQuery({
    queryKey: ['audit', 'logs', cleanParams],
    queryFn: () => auditApi.getLogs(cleanParams),
  });

  const exportMutation = useMutation({
    mutationFn: async (format) => {
      const payload = {
        ...Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== '' && v != null)),
        format,
      };
      const blobRes = await auditApi.exportLogs(payload);
      triggerAuditBlobDownload(blobRes, `idms-audit-logs.${format.toLowerCase()}`);
      return format;
    },
    onSuccess: (format) => {
      setFeedback({
        variant: 'success',
        message: t(`অডিট লগ (${format}) সফলভাবে ডাউনলোড হয়েছে।`, `Audit logs exported as ${format}.`),
      });
    },
    onError: (err) => {
      setFeedback({
        variant: 'danger',
        message: formatAuditApiError(err, t('অডিট এক্সপোর্ট ব্যর্থ হয়েছে।', 'Audit export failed.')),
      });
    },
  });

  const handleFilterChange = (next) => {
    setPage(1);
    setFilters(next);
  };

  const logs = logsRes?.data || [];
  const meta = logsRes?.meta || {};
  const lookups = lookupsRes?.data || {};

  return (
    <div className="container-fluid py-3">
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
          <h4 className="fw-bold mb-1">
            <i className="bi bi-journal-check text-primary me-2"></i>
            {t('অপরিবর্তনীয় অডিট ট্রেইল লগ (M16)', 'Immutable Audit Trail Ledger (M16)')}
          </h4>
          <p className="text-muted small mb-0">
            {t(
              'ব্যবহারকারী, মডিউল, অ্যাকশন, তারিখ, সংগঠন এবং গুরুত্ব অনুযায়ী অনুসন্ধানযোগ্য কার্যক্রম ইতিহাস',
              'Append-only system activity ledger searchable by user, module, action, date range, organization, and severity'
            )}
          </p>
        </div>

        <div className="d-flex flex-wrap gap-2">
          <Link to="/audit/dashboard" className="btn btn-sm btn-outline-secondary">
            <i className="bi bi-speedometer2 me-1"></i>
            {t('ড্যাশবোর্ড', 'Dashboard')}
          </Link>
          <Link to="/audit/reports" className="btn btn-sm btn-outline-dark">
            <i className="bi bi-file-earmark-bar-graph me-1"></i>
            {t('অডিট প্রতিবেদন', 'Reports')}
          </Link>
          {canExportAuditLogs(user) && (
            <div className="btn-group btn-group-sm">
              <button type="button" className="btn btn-success" disabled={exportMutation.isPending} onClick={() => exportMutation.mutate('CSV')}>
                CSV
              </button>
              <button type="button" className="btn btn-outline-success" disabled={exportMutation.isPending} onClick={() => exportMutation.mutate('XLSX')}>
                Excel
              </button>
              <button type="button" className="btn btn-outline-success" disabled={exportMutation.isPending} onClick={() => exportMutation.mutate('PDF')}>
                PDF
              </button>
            </div>
          )}
        </div>
      </div>

      <AuditFilterBar
        filters={filters}
        onChange={handleFilterChange}
        onReset={() => handleFilterChange(EMPTY_FILTERS)}
        lookups={lookups}
      />

      {error && (
        <AlertBanner variant="danger" message={formatAuditApiError(error, t('অডিট লগ লোড ব্যর্থ হয়েছে।', 'Failed to load audit logs.'))} />
      )}
      {feedback && (
        <AlertBanner variant={feedback.variant} message={feedback.message} onClose={() => setFeedback(null)} />
      )}

      {isLoading ? (
        <Loader message="অডিট লগ লোড হচ্ছে..." messageEn="Loading audit trail logs..." />
      ) : logs.length === 0 ? (
        <EmptyState
          icon="bi-shield-check"
          title={t('কোনো অডিট রেকর্ড পাওয়া যায়নি', 'No Audit Records Found')}
          description={t('নির্বাচিত ফিল্টার অনুযায়ী কোনো কার্যক্রম লগ পাওয়া যায়নি।', 'No audit events match your selected filters.')}
        />
      ) : (
        <div className="card border-0 shadow-sm">
          <div className="table-responsive">
            <table className="table table-sm table-hover align-middle mb-0">
              <thead className="table-light">
                <tr>
                  <th>{t('সময়', 'Timestamp')}</th>
                  <th>{t('গুরুত্ব / ধরন', 'Severity / Type')}</th>
                  <th>{t('মডিউল ও অ্যাকশন', 'Module & Action')}</th>
                  <th>{t('ব্যবহারকারী ও সংগঠন', 'Actor & Scope')}</th>
                  <th>{t('সারসংক্ষেপ', 'Summary')}</th>
                  <th>{t('আইপি / ট্রেস', 'IP / Correlation')}</th>
                  <th className="text-end">{t('বিবরণ', 'Detail')}</th>
                </tr>
              </thead>
              <tbody>
                {logs.map((log) => (
                  <tr key={log.id}>
                    <td className="small text-nowrap">
                      <div>{formatAuditDateTime(log.created_at, lang)}</div>
                      {log.sequence_no && <span className="text-muted">#{log.sequence_no}</span>}
                    </td>
                    <td>
                      <div className="d-flex flex-column gap-1 align-items-start">
                        <SeverityBadge severity={log.severity} />
                        <EventTypeBadge eventType={log.event_type} />
                      </div>
                    </td>
                    <td className="small">
                      <div className="fw-semibold font-monospace">{log.action_name}</div>
                      <div className="text-muted">
                        <span className="badge bg-light text-dark border me-1">{log.module_code || 'core'}</span>
                        <span>{log.auditable_model}</span>
                      </div>
                    </td>
                    <td className="small">
                      <div className="fw-semibold">
                        {log.user ? (lang === 'bn' ? (log.user.full_name_bn || log.user.full_name_en) : log.user.full_name_en) : 'System'}
                      </div>
                      <div className="text-muted">
                        {log.administrative_unit?.name_en || '-'}
                        {log.organization ? ` • ${log.organization.org_code}` : ''}
                      </div>
                    </td>
                    <td className="small" style={{ maxWidth: 280 }}>
                      <div className="text-truncate" title={log.summary || ''}>{log.summary || '-'}</div>
                      {log.changed_fields?.length > 0 && (
                        <div className="text-muted" style={{ fontSize: '0.72rem' }}>
                          {t('পরিবর্তিত:', 'Changed:')} {log.changed_fields.slice(0, 3).join(', ')}
                          {log.changed_fields.length > 3 ? ` +${log.changed_fields.length - 3}` : ''}
                        </div>
                      )}
                    </td>
                    <td className="small font-monospace text-muted">
                      <div>{log.ip_address || '-'}</div>
                      {log.correlation_id && (
                        <div title={log.correlation_id}>{log.correlation_id.slice(0, 12)}…</div>
                      )}
                    </td>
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
                {t(`মোট ${meta.total}টি রেকর্ড (পৃষ্ঠা ${meta.current_page}/${meta.last_page})`, `Total ${meta.total} records (Page ${meta.current_page} of ${meta.last_page})`)}
              </small>
              <div className="btn-group btn-group-sm">
                <button
                  type="button"
                  className="btn btn-outline-secondary"
                  disabled={meta.current_page <= 1}
                  onClick={() => setPage((p) => Math.max(1, p - 1))}
                >
                  {t('পূর্ববর্তী', 'Previous')}
                </button>
                <button
                  type="button"
                  className="btn btn-outline-secondary"
                  disabled={meta.current_page >= meta.last_page}
                  onClick={() => setPage((p) => p + 1)}
                >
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

export default AuditLogListPage;
