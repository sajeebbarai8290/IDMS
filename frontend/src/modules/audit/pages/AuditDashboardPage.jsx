import React, { useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery } from '@tanstack/react-query';
import auditApi from '../../../api/auditApi';
import { useAuth } from '../../../hooks/useAuth';
import { useLanguage } from '../../../contexts/LanguageContext';
import Loader from '../../../components/common/Loader';
import AlertBanner from '../../../components/common/AlertBanner';
import AuditFilterBar from '../components/AuditFilterBar';
import { EventTypeBadge, SeverityBadge } from '../components/AuditBadges';
import {
  canVerifyAuditIntegrity,
  canViewPiiAuditLogs,
  formatAuditApiError,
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

export const AuditDashboardPage = () => {
  const { user } = useAuth();
  const { t, lang } = useLanguage();
  const [filters, setFilters] = useState(EMPTY_FILTERS);
  const [integrityNotice, setIntegrityNotice] = useState(null);

  const cleanParams = Object.fromEntries(
    Object.entries(filters).filter(([, v]) => v !== '' && v != null)
  );

  const { data: lookupsRes } = useQuery({
    queryKey: ['audit', 'lookups'],
    queryFn: () => auditApi.getLookups(),
  });

  const { data: dashRes, isLoading, error } = useQuery({
    queryKey: ['audit', 'dashboard', cleanParams],
    queryFn: () => auditApi.getDashboard(cleanParams),
  });

  const verifyMutation = useMutation({
    mutationFn: () => auditApi.verifyIntegrity(500),
    onSuccess: (res) => {
      const result = res?.data;
      setIntegrityNotice({
        variant: result?.is_intact ? 'success' : 'danger',
        message: result?.is_intact
          ? t(
              `অডিট হ্যাশ-চেইন যাচাই সম্পন্ন: ${result.checked_count}টি রেকর্ডের সবগুলোই অক্ষত রয়েছে।`,
              `Audit SHA-256 hash chain intact across ${result.checked_count} checked records.`
            )
          : t(
              `সতর্কতা: ${result?.tampered_count}টি রেকর্ডে অখণ্ডতার অসঙ্গতি পাওয়া গেছে!`,
              `Alert: ${result?.tampered_count} record(s) failed SHA-256 integrity verification!`
            ),
      });
    },
    onError: (err) => {
      setIntegrityNotice({
        variant: 'danger',
        message: formatAuditApiError(err, t('অখণ্ডতা যাচাই ব্যর্থ হয়েছে।', 'Integrity verification failed.')),
      });
    },
  });

  if (isLoading) {
    return <Loader message="কেন্দ্রীয় অডিট ট্রেইল ড্যাশবোর্ড লোড হচ্ছে..." messageEn="Loading Audit Trail dashboard..." />;
  }

  const data = dashRes?.data || {};
  const kpis = data.kpis || {};
  const byModule = data.by_module || [];
  const byEventType = data.by_event_type || [];
  const bySeverity = data.by_severity || [];
  const topUsers = data.top_users || [];
  const dailyTrend = data.daily_trend || [];
  const integrity = data.integrity || null;
  const lookups = lookupsRes?.data || {};

  const maxModuleCount = Math.max(1, ...byModule.map((m) => m.total || 0));
  const maxTrendCount = Math.max(1, ...dailyTrend.map((d) => d.total || 0));

  return (
    <div className="container-fluid py-3">
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
          <h4 className="fw-bold mb-1">
            <i className="bi bi-shield-lock-fill text-primary me-2"></i>
            {t('কেন্দ্রীয় নিরাপত্তা ও অডিট ট্রেইল ড্যাশবোর্ড (M16)', 'Centralized Audit Trail Dashboard (M16)')}
          </h4>
          <p className="text-muted small mb-0">
            {t(
              'অপরিবর্তনীয় সিস্টেম কার্যক্রম লগ, নিরাপত্তা ঘটনা পর্যবেক্ষণ এবং SHA-256 অখণ্ডতা যাচাই',
              'Immutable append-only activity ledger, security telemetry, and SHA-256 tamper-evident monitoring'
            )}
          </p>
        </div>

        <div className="d-flex flex-wrap gap-2">
          <Link to="/audit/logs" className="btn btn-sm btn-primary">
            <i className="bi bi-journal-text me-1"></i>
            {t('অডিট লগ অনুসন্ধান', 'Browse Audit Logs')}
          </Link>
          {canViewPiiAuditLogs(user) && (
            <Link to="/audit/pii-access" className="btn btn-sm btn-outline-warning">
              <i className="bi bi-eye-slash-fill me-1"></i>
              {t('ব্যক্তিগত তথ্য প্রবেশ লগ', 'PII Access Log')}
            </Link>
          )}
          <Link to="/audit/reports" className="btn btn-sm btn-outline-dark">
            <i className="bi bi-file-earmark-bar-graph me-1"></i>
            {t('অডিট প্রতিবেদনসমূহ', 'Audit Reports')}
          </Link>
          {canVerifyAuditIntegrity(user) && (
            <button
              type="button"
              className="btn btn-sm btn-outline-success"
              disabled={verifyMutation.isPending}
              onClick={() => verifyMutation.mutate()}
            >
              <i className="bi bi-patch-check-fill me-1"></i>
              {verifyMutation.isPending ? t('যাচাই চলছে...', 'Verifying...') : t('হ্যাশ-চেইন যাচাই', 'Verify Hash Chain')}
            </button>
          )}
        </div>
      </div>

      <AuditFilterBar
        filters={filters}
        onChange={setFilters}
        onReset={() => setFilters(EMPTY_FILTERS)}
        lookups={lookups}
      />

      {error && (
        <AlertBanner variant="danger" message={formatAuditApiError(error, t('অডিট ড্যাশবোর্ড লোড ব্যর্থ হয়েছে।', 'Failed to load audit dashboard.'))} />
      )}
      {integrityNotice && (
        <AlertBanner variant={integrityNotice.variant} message={integrityNotice.message} onClose={() => setIntegrityNotice(null)} />
      )}

      {/* KPI Cards */}
      <div className="row g-3 mb-4">
        <div className="col-6 col-md-3">
          <div className="card border-0 shadow-sm h-100 border-start border-4 border-primary">
            <div className="card-body">
              <div className="small text-muted">{t('মোট অডিট ইভেন্ট', 'Total Audit Events')}</div>
              <div className="fs-3 fw-bold text-primary">{(kpis.total_events ?? 0).toLocaleString()}</div>
              <div className="small text-muted">
                {t('আজ:', 'Today:')} {kpis.today_events ?? 0} | {t('৭ দিন:', '7d:')} {kpis.last_7_days_events ?? 0}
              </div>
            </div>
          </div>
        </div>

        <div className="col-6 col-md-3">
          <div className="card border-0 shadow-sm h-100 border-start border-4 border-danger">
            <div className="card-body">
              <div className="small text-muted">{t('উচ্চ / জরুরি সতর্কতা', 'High / Critical Events')}</div>
              <div className="fs-3 fw-bold text-danger">{(kpis.high_severity_count ?? 0).toLocaleString()}</div>
              <div className="small text-muted">
                {t('জরুরি (Critical):', 'Critical:')} {kpis.critical_count ?? 0}
              </div>
            </div>
          </div>
        </div>

        <div className="col-6 col-md-3">
          <div className="card border-0 shadow-sm h-100 border-start border-4 border-warning">
            <div className="card-body">
              <div className="small text-muted">{t('নিরাপত্তা ও প্রবেশ', 'Security & Auth Events')}</div>
              <div className="fs-3 fw-bold text-warning">{(kpis.security_events_count ?? 0).toLocaleString()}</div>
              <div className="small text-muted">
                {t('ব্যক্তিগত তথ্য প্রবেশ:', 'PII Access:')} {kpis.pii_access_count ?? 0}
              </div>
            </div>
          </div>
        </div>

        <div className="col-6 col-md-3">
          <div className="card border-0 shadow-sm h-100 border-start border-4 border-success">
            <div className="card-body">
              <div className="small text-muted">{t('অনুমোদন ও অখণ্ডতা', 'Approvals & Chain Seal')}</div>
              <div className="fs-3 fw-bold text-success">{(kpis.approvals_count ?? 0).toLocaleString()}</div>
              <div className="small text-muted">
                {integrity
                  ? (integrity.is_intact
                      ? t(`হ্যাশ-চেইন অক্ষত (${integrity.checked_count})`, `Chain Intact (${integrity.checked_count})`)
                      : t('হ্যাশ অসঙ্গতি!', 'Chain Anomaly!'))
                  : t('অধিক্ষেত্র-সীমিত পরিসর', 'Jurisdiction Scoped')}
              </div>
            </div>
          </div>
        </div>
      </div>

      {/* Distribution & Trend */}
      <div className="row g-3 mb-4">
        <div className="col-lg-6">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-header bg-white fw-semibold">
              <i className="bi bi-grid-3x3-gap-fill text-primary me-2"></i>
              {t('মডিউলভিত্তিক অডিট কার্যক্রম', 'Audit Events by Module')}
            </div>
            <div className="card-body">
              {byModule.length === 0 ? (
                <div className="text-muted small">{t('কোনো তথ্য নেই।', 'No module activity recorded.')}</div>
              ) : (
                byModule.slice(0, 10).map((item) => (
                  <div key={item.module_code} className="mb-2">
                    <div className="d-flex justify-content-between small mb-1">
                      <span>{lang === 'bn' ? item.label_bn : item.label_en}</span>
                      <strong>{item.total}</strong>
                    </div>
                    <div className="progress" style={{ height: 7 }}>
                      <div
                        className="progress-bar bg-primary"
                        style={{ width: `${Math.max(4, Math.round((item.total / maxModuleCount) * 100))}%` }}
                      />
                    </div>
                  </div>
                ))
              )}
            </div>
          </div>
        </div>

        <div className="col-lg-6">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-header bg-white fw-semibold">
              <i className="bi bi-activity text-danger me-2"></i>
              {t('গত ১৪ দিনের অডিট ধারা', '14-Day Activity Trend')}
            </div>
            <div className="card-body">
              <div className="overflow-auto pb-1">
                <div className="d-flex align-items-end gap-1" style={{ height: 150, minWidth: 360 }}>
                {dailyTrend.map((d) => {
                  const pct = Math.max(4, Math.round((d.total / maxTrendCount) * 100));
                  return (
                    <div key={d.date} className="flex-fill text-center" title={`${d.date}: ${d.total} (${d.high_critical} high/critical)`}>
                      <div className="small text-muted" style={{ fontSize: '0.65rem' }}>{d.total > 0 ? d.total : ''}</div>
                      <div
                        className={`mx-auto rounded-top ${d.high_critical > 0 ? 'bg-warning' : 'bg-success'}`}
                        style={{ height: `${pct}%`, minHeight: 4, width: '75%' }}
                      />
                      <div className="text-muted mt-1" style={{ fontSize: '0.62rem' }}>{d.date.slice(5)}</div>
                    </div>
                  );
                })}
                </div>
              </div>

              <hr />
              <div className="d-flex flex-wrap gap-2">
                {bySeverity.map((s) => (
                  <div key={s.severity} className="d-flex align-items-center gap-1 small border rounded px-2 py-1">
                    <SeverityBadge severity={s.severity} />
                    <strong>{s.total}</strong>
                  </div>
                ))}
              </div>
            </div>
          </div>
        </div>
      </div>

      {/* Event Types & Top Users */}
      <div className="row g-3">
        <div className="col-lg-5">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-header bg-white fw-semibold">
              <i className="bi bi-tags-fill text-info me-2"></i>
              {t('ঘটনার ধরন অনুযায়ী বিভাজন', 'Events by Category')}
            </div>
            <div className="card-body">
              <div className="d-flex flex-wrap gap-2">
                {byEventType.map((et) => (
                  <div key={et.event_type} className="border rounded px-2 py-1 d-flex align-items-center gap-2 small">
                    <EventTypeBadge eventType={et.event_type} />
                    <strong>{et.total}</strong>
                  </div>
                ))}
              </div>
            </div>
          </div>
        </div>

        <div className="col-lg-7">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-header bg-white fw-semibold">
              <i className="bi bi-people-fill text-success me-2"></i>
              {t('সর্বাধিক সক্রিয় ব্যবহারকারী', 'Most Active Officers')}
            </div>
            <div className="table-responsive">
              <table className="table table-sm table-hover mb-0 align-middle">
                <thead className="table-light">
                  <tr>
                    <th>{t('কর্মকর্তা', 'Officer')}</th>
                    <th>{t('ভূমিকা', 'Role')}</th>
                    <th className="text-end">{t('কার্যক্রম সংখ্যা', 'Events')}</th>
                  </tr>
                </thead>
                <tbody>
                  {topUsers.length === 0 ? (
                    <tr>
                      <td colSpan={3} className="text-center text-muted py-3">
                        {t('কোনো সক্রিয় ব্যবহারকারী পাওয়া যায়নি।', 'No user activity found.')}
                      </td>
                    </tr>
                  ) : (
                    topUsers.map((u) => (
                      <tr key={u.user_id}>
                        <td className="small">
                          <strong>{lang === 'bn' ? (u.full_name_bn || u.full_name_en) : u.full_name_en}</strong>
                          <div className="text-muted">{u.email}</div>
                        </td>
                        <td><span className="badge bg-light text-dark border">{u.role_code || '-'}</span></td>
                        <td className="text-end fw-bold">{u.total}</td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
};

export default AuditDashboardPage;
