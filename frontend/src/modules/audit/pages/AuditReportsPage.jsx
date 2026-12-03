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

const REPORT_TABS = [
  {
    code: 'USER_ACTIVITY',
    en: 'User Activity',
    bn: 'ব্যবহারকারীর কার্যক্রম',
    fetcher: (params) => auditApi.getUserActivityReport(params),
  },
  {
    code: 'ADMINISTRATIVE_ACTIVITY',
    en: 'Administrative Activity',
    bn: 'প্রশাসনিক কার্যক্রম',
    fetcher: (params) => auditApi.getAdministrativeActivityReport(params),
  },
  {
    code: 'RECORD_MODIFICATION',
    en: 'Record Modification',
    bn: 'তথ্য পরিবর্তন',
    fetcher: (params) => auditApi.getRecordModificationReport(params),
  },
  {
    code: 'APPROVAL_HISTORY',
    en: 'Approval History',
    bn: 'অনুমোদন ইতিহাস',
    fetcher: (params) => auditApi.getApprovalHistoryReport(params),
  },
  {
    code: 'SECURITY_EVENT',
    en: 'Security Events',
    bn: 'নিরাপত্তা ঘটনা',
    fetcher: (params) => auditApi.getSecurityEventsReport(params),
  },
];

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

export const AuditReportsPage = () => {
  const { user } = useAuth();
  const { t, lang } = useLanguage();
  const [activeTab, setActiveTab] = useState('USER_ACTIVITY');
  const [filters, setFilters] = useState(EMPTY_FILTERS);
  const [feedback, setFeedback] = useState(null);

  const cleanParams = Object.fromEntries(
    Object.entries(filters).filter(([, v]) => v !== '' && v != null)
  );

  const currentTabMeta = REPORT_TABS.find((tab) => tab.code === activeTab) || REPORT_TABS[0];

  const { data: lookupsRes } = useQuery({
    queryKey: ['audit', 'lookups'],
    queryFn: () => auditApi.getLookups(),
  });

  const { data: reportRes, isLoading, error } = useQuery({
    queryKey: ['audit', 'report', activeTab, cleanParams],
    queryFn: () => currentTabMeta.fetcher(cleanParams),
  });

  const exportMutation = useMutation({
    mutationFn: async (format) => {
      const blobRes = await auditApi.exportLogs({
        ...cleanParams,
        format,
        report_type: activeTab,
      });
      triggerAuditBlobDownload(blobRes, `idms-audit-${activeTab.toLowerCase()}.${format.toLowerCase()}`);
      return format;
    },
    onSuccess: (format) => {
      setFeedback({
        variant: 'success',
        message: t(`অডিট প্রতিবেদন (${format}) সফলভাবে ডাউনলোড হয়েছে।`, `Audit report exported (${format}).`),
      });
    },
    onError: (err) => {
      setFeedback({
        variant: 'danger',
        message: formatAuditApiError(err, t('প্রতিবেদন এক্সপোর্ট ব্যর্থ হয়েছে।', 'Export failed.')),
      });
    },
  });

  const report = reportRes?.data || {};
  const rows = report.rows || [];
  const summary = report.summary || {};
  const actorBreakdown = summary.actor_breakdown || [];
  const lookups = lookupsRes?.data || {};

  return (
    <div className="container-fluid py-3">
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
          <h4 className="fw-bold mb-1">
            <i className="bi bi-file-earmark-bar-graph-fill text-primary me-2"></i>
            {t('অডিট ট্রেইল প্রতিবেদনসমূহ (M16)', 'Audit Trail Reports (M16)')}
          </h4>
          <p className="text-muted small mb-0">
            {t(
              'ব্যবহারকারী, প্রশাসনিক কার্যক্রম, তথ্য পরিবর্তন, অনুমোদন ইতিহাস এবং নিরাপত্তা ঘটনা প্রতিবেদন',
              'User activity, administrative activity, record modification, approval history, and security event reports'
            )}
          </p>
        </div>

        <div className="d-flex flex-wrap gap-2">
          <Link to="/audit/logs" className="btn btn-sm btn-outline-secondary">
            <i className="bi bi-journal-text me-1"></i>
            {t('অডিট লগ', 'Audit Logs')}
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

      {/* Report Selector Tabs */}
      <ul className="nav nav-pills mb-3 gap-1">
        {REPORT_TABS.map((tab) => (
          <li className="nav-item" key={tab.code}>
            <button
              type="button"
              className={`nav-link btn-sm ${activeTab === tab.code ? 'active' : 'bg-white border text-dark'}`}
              onClick={() => setActiveTab(tab.code)}
            >
              {lang === 'bn' ? tab.bn : tab.en}
            </button>
          </li>
        ))}
      </ul>

      <AuditFilterBar
        filters={filters}
        onChange={setFilters}
        onReset={() => setFilters(EMPTY_FILTERS)}
        lookups={lookups}
      />

      {error && (
        <AlertBanner variant="danger" message={formatAuditApiError(error, t('প্রতিবেদন লোড ব্যর্থ হয়েছে।', 'Failed to load audit report.'))} />
      )}
      {feedback && (
        <AlertBanner variant={feedback.variant} message={feedback.message} onClose={() => setFeedback(null)} />
      )}

      {isLoading ? (
        <Loader message="অডিট প্রতিবেদন প্রস্তুত হচ্ছে..." messageEn="Generating audit report..." />
      ) : (
        <>
          <div className="row g-3 mb-3">
            <div className="col-md-4">
              <div className="card border-0 shadow-sm">
                <div className="card-body py-2">
                  <div className="small text-muted">{t('মোট মিলিত ইভেন্ট', 'Total Matching Events')}</div>
                  <div className="fs-4 fw-bold text-primary">{report.total_matching ?? 0}</div>
                </div>
              </div>
            </div>
            <div className="col-md-4">
              <div className="card border-0 shadow-sm">
                <div className="card-body py-2">
                  <div className="small text-muted">{t('অংশগ্রহণকারী ব্যবহারকারী', 'Unique Actors')}</div>
                  <div className="fs-4 fw-bold text-success">{summary.unique_actors ?? 0}</div>
                </div>
              </div>
            </div>
            <div className="col-md-4">
              <div className="card border-0 shadow-sm">
                <div className="card-body py-2">
                  <div className="small text-muted">{t('প্রদর্শিত সারি', 'Displayed Rows')}</div>
                  <div className="fs-4 fw-bold text-dark">{report.returned_count ?? 0}</div>
                </div>
              </div>
            </div>
          </div>

          {activeTab === 'USER_ACTIVITY' && actorBreakdown.length > 0 && (
            <div className="card border-0 shadow-sm mb-3">
              <div className="card-header bg-white fw-semibold">
                <i className="bi bi-person-lines-fill text-primary me-2"></i>
                {t('ব্যবহারকারীভিত্তিক সারসংক্ষেপ', 'Actor Activity Summary')}
              </div>
              <div className="table-responsive">
                <table className="table table-sm mb-0 align-middle">
                  <thead className="table-light">
                    <tr>
                      <th>{t('ব্যবহারকারী', 'User')}</th>
                      <th>{t('ভূমিকা', 'Role')}</th>
                      <th className="text-end">{t('মোট অ্যাকশন', 'Actions')}</th>
                      <th className="text-end">{t('লগইন', 'Logins')}</th>
                      <th className="text-end">{t('লগআউট', 'Logouts')}</th>
                      <th>{t('সর্বশেষ কার্যক্রম', 'Last Activity')}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {actorBreakdown.map((actor) => (
                      <tr key={actor.user_id || actor.full_name_en}>
                        <td className="small fw-semibold">{actor.full_name_en}</td>
                        <td><span className="badge bg-light text-dark border">{actor.role_code || '-'}</span></td>
                        <td className="text-end fw-bold">{actor.actions_count}</td>
                        <td className="text-end">{actor.login_count}</td>
                        <td className="text-end">{actor.logout_count}</td>
                        <td className="small text-muted">
                          {formatAuditDateTime(actor.last_activity_at, lang)}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>
          )}

          {rows.length === 0 ? (
            <EmptyState
              icon="bi-file-earmark-check"
              title={t('কোনো ইভেন্ট পাওয়া যায়নি', 'No Events in This Report')}
              description={t('নির্বাচিত প্রতিবেদন ও ফিল্টার অনুযায়ী কোনো রেকর্ড নেই।', 'No audit events matched this report criteria.')}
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
                      <th>{t('ব্যবহারকারী', 'Actor')}</th>
                      <th>{t('সারসংক্ষেপ', 'Summary')}</th>
                      <th className="text-end">{t('বিবরণ', 'Detail')}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {rows.map((log) => (
                      <tr key={log.id}>
                        <td className="small text-nowrap">{formatAuditDateTime(log.created_at, lang)}</td>
                        <td>
                          <div className="d-flex flex-column gap-1 align-items-start">
                            <SeverityBadge severity={log.severity} />
                            <EventTypeBadge eventType={log.event_type} />
                          </div>
                        </td>
                        <td className="small">
                          <div className="fw-semibold font-monospace">{log.action_name}</div>
                          <div className="text-muted">{log.module_code || 'core'} • {log.auditable_model}</div>
                        </td>
                        <td className="small">
                          {log.user ? `${lang === 'bn' ? (log.user.full_name_bn || log.user.full_name_en) : log.user.full_name_en}` : 'System'}
                        </td>
                        <td className="small" style={{ maxWidth: 320 }}>
                          <div className="text-truncate" title={log.summary || ''}>{log.summary || '-'}</div>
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
            </div>
          )}
        </>
      )}
    </div>
  );
};

export default AuditReportsPage;
