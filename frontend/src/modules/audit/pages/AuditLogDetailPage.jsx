import React from 'react';
import { Link, useParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import auditApi from '../../../api/auditApi';
import { useLanguage } from '../../../contexts/LanguageContext';
import Loader from '../../../components/common/Loader';
import AlertBanner from '../../../components/common/AlertBanner';
import AuditChangeDiffViewer from '../components/AuditChangeDiffViewer';
import { EventTypeBadge, SeverityBadge } from '../components/AuditBadges';
import { formatAuditApiError, formatAuditDateTime } from '../utils/auditPermissions';

export const AuditLogDetailPage = () => {
  const { id } = useParams();
  const { t, lang } = useLanguage();

  const { data: res, isLoading, error } = useQuery({
    queryKey: ['audit', 'log', id],
    queryFn: () => auditApi.getLogDetail(id),
  });

  if (isLoading) {
    return <Loader message="অডিট ইভেন্টের বিস্তারিত লোড হচ্ছে..." messageEn="Loading audit event detail..." />;
  }

  if (error || !res?.data) {
    return (
      <div className="container-fluid py-3">
        <AlertBanner variant="danger" message={formatAuditApiError(error, t('অডিট ইভেন্ট পাওয়া যায়নি।', 'Audit event not found.'))} />
        <Link to="/audit/logs" className="btn btn-sm btn-outline-secondary mt-2">
          <i className="bi bi-arrow-left me-1"></i>{t('তালিকায় ফিরুন', 'Back to Audit Logs')}
        </Link>
      </div>
    );
  }

  const log = res.data;

  return (
    <div className="container-fluid py-3">
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
          <h4 className="fw-bold mb-1">
            <i className="bi bi-shield-lock-fill text-primary me-2"></i>
            {log.action_name}
          </h4>
          <div className="d-flex flex-wrap align-items-center gap-2 small">
            <SeverityBadge severity={log.severity} />
            <EventTypeBadge eventType={log.event_type} />
            <span className="badge bg-light text-dark border">{log.module_code || 'core'}</span>
            <span className="text-muted font-monospace">ID: {log.id}</span>
          </div>
        </div>

        <Link to="/audit/logs" className="btn btn-sm btn-outline-secondary">
          <i className="bi bi-arrow-left me-1"></i>
          {t('অডিট লগ তালিকায় ফিরুন', 'Back to Ledger')}
        </Link>
      </div>

      <div className="row g-3 mb-3">
        <div className="col-lg-6">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-header bg-white fw-semibold">
              <i className="bi bi-person-badge text-primary me-2"></i>
              {t('ব্যবহারকারী ও অধিক্ষেত্র তথ্য', 'Actor & Organizational Scope')}
            </div>
            <ul className="list-group list-group-flush small">
              <li className="list-group-item d-flex justify-content-between">
                <span className="text-muted">{t('ব্যবহারকারী', 'Actor')}</span>
                <span className="fw-semibold">
                  {log.user ? `${lang === 'bn' ? (log.user.full_name_bn || log.user.full_name_en) : log.user.full_name_en} (${log.user.role_code})` : 'System'}
                </span>
              </li>
              <li className="list-group-item d-flex justify-content-between">
                <span className="text-muted">{t('কীক্লক সাব (Sub)', 'Keycloak Sub')}</span>
                <span className="font-monospace">{log.keycloak_sub || '-'}</span>
              </li>
              <li className="list-group-item d-flex justify-content-between">
                <span className="text-muted">{t('সংগঠন', 'Organization')}</span>
                <span>{log.organization ? `${log.organization.name_en} (${log.organization.org_code})` : '-'}</span>
              </li>
              <li className="list-group-item d-flex justify-content-between">
                <span className="text-muted">{t('ভৌগোলিক অধিক্ষেত্র', 'Administrative Unit')}</span>
                <span>
                  {log.administrative_unit
                    ? `${log.administrative_unit.name_en} (${log.administrative_unit.tier_level}) ${log.administrative_unit.ancestry_path}`
                    : '-'}
                </span>
              </li>
              <li className="list-group-item d-flex justify-content-between">
                <span className="text-muted">{t('রেকর্ড রেফারেন্স', 'Record Reference')}</span>
                <span className="font-monospace">{log.auditable_model} {log.auditable_id ? `#${log.auditable_id}` : ''}</span>
              </li>
            </ul>
          </div>
        </div>

        <div className="col-lg-6">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-header bg-white fw-semibold">
              <i className="bi bi-fingerprint text-success me-2"></i>
              {t('অনুরোধ ও অপরিবর্তনীয় সিল তথ্য', 'Request Telemetry & Integrity Seal')}
            </div>
            <ul className="list-group list-group-flush small">
              <li className="list-group-item d-flex justify-content-between">
                <span className="text-muted">{t('সময়কাল (Asia/Dhaka)', 'Timestamp (Asia/Dhaka)')}</span>
                <span>{formatAuditDateTime(log.created_at, lang)}</span>
              </li>
              <li className="list-group-item d-flex justify-content-between">
                <span className="text-muted">{t('আইপি ঠিকানা', 'IP Address')}</span>
                <span className="font-monospace">{log.ip_address || '-'}</span>
              </li>
              <li className="list-group-item d-flex justify-content-between">
                <span className="text-muted">{t('কোরিলেশন আইডি', 'Correlation ID')}</span>
                <span className="font-monospace">{log.correlation_id || '-'}</span>
              </li>
              <li className="list-group-item d-flex justify-content-between">
                <span className="text-muted">{t('ক্রম ও হ্যাশ', 'Sequence / SHA-256')}</span>
                <span className="font-monospace text-truncate" style={{ maxWidth: 280 }} title={log.checksum_sha256 || ''}>
                  #{log.sequence_no ?? '-'} • {log.checksum_sha256 || '-'}
                </span>
              </li>
              <li className="list-group-item">
                <div className="text-muted mb-1">{t('ইউজার এজেন্ট', 'User Agent')}</div>
                <div className="font-monospace text-break">{log.user_agent || '-'}</div>
              </li>
            </ul>
          </div>
        </div>
      </div>

      {(log.summary || log.reason) && (
        <div className="card border-0 shadow-sm mb-3">
          <div className="card-body small">
            {log.summary && (
              <div className="mb-1">
                <strong>{t('সারসংক্ষেপ:', 'Summary:')}</strong> {log.summary}
              </div>
            )}
            {log.reason && (
              <div>
                <strong>{t('কারণ / মন্তব্য:', 'Reason / Comment:')}</strong> {log.reason}
              </div>
            )}
          </div>
        </div>
      )}

      <div className="card border-0 shadow-sm mb-3">
        <div className="card-header bg-white fw-semibold">
          <i className="bi bi-arrows-diff text-warning me-2"></i>
          {t('পূর্বের ও পরিবর্তিত তথ্যের তুলনা', 'State Change Diff (Previous vs Updated Values)')}
        </div>
        <div className="card-body">
          <AuditChangeDiffViewer
            oldValues={log.old_values}
            newValues={log.new_values}
            changedFields={log.changed_fields}
          />
        </div>
      </div>

      {log.metadata && (
        <div className="card border-0 shadow-sm">
          <div className="card-header bg-white fw-semibold">
            <i className="bi bi-code-square text-secondary me-2"></i>
            {t('অতিরিক্ত মেটাডাটা', 'Request Metadata')}
          </div>
          <div className="card-body">
            <pre className="bg-light p-2 rounded small mb-0">{JSON.stringify(log.metadata, null, 2)}</pre>
          </div>
        </div>
      )}
    </div>
  );
};

export default AuditLogDetailPage;
