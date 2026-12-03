import React, { useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery } from '@tanstack/react-query';
import axiosClient from '../../api/axiosClient';
import reportingApi from '../../api/reportingApi';
import { ENDPOINTS } from '../../api/endpoints';
import { useAuth } from '../../hooks/useAuth';
import { useLanguage } from '../../contexts/LanguageContext';
import Loader from '../../components/common/Loader';
import Badge from '../../components/common/Badge';
import AlertBanner from '../../components/common/AlertBanner';
import ReportingFilterBar from '../reporting/components/ReportingFilterBar';
import CentralGisMapPanel from '../reporting/components/CentralGisMapPanel';
import AiInsightsPanel from '../reporting/components/AiInsightsPanel';
import ExportToolbar from '../reporting/components/ExportToolbar';
import {
  CompletenessBanner,
  DonutBreakdownChart,
  HorizontalBarChart,
  KpiMetricCard,
  ReportMetadataBar,
} from '../reporting/components/AnalyticsCharts';
import {
  canExportAnalytics,
  canViewAnalytics,
  formatBdt,
  formatNumber,
  formatReportingApiError,
  triggerBlobDownload,
} from '../reporting/utils/reportingPermissions';

const EMPTY_FILTERS = {
  date_from: '',
  date_to: '',
  disaster_category: '',
  disaster_event_id: '',
  division_id: '',
  district_id: '',
  upazila_id: '',
  union_id: '',
  organization_id: '',
  beneficiary_status: '',
  relief_status: '',
  project_status: '',
};

const PERSONA_BADGE_TONE = {
  MINISTRY_ADMIN: 'bg-success',
  DIVISIONAL_OFFICER: 'bg-primary',
  DISTRICT_OFFICER: 'bg-info text-dark',
  UPAZILA_OFFICER: 'bg-warning text-dark',
  FIELD_OFFICER: 'bg-secondary',
  EXTERNAL_PARTNER: 'bg-dark',
};

export const DashboardPage = () => {
  const { user } = useAuth();
  const { lang, t } = useLanguage();
  const scope = user?.administrativeScope;
  const hasAnalyticsAccess = canViewAnalytics(user);

  const [filters, setFilters] = useState(EMPTY_FILTERS);
  const [showFilters, setShowFilters] = useState(false);
  const [feedback, setFeedback] = useState(null);

  const cleanParams = Object.fromEntries(
    Object.entries(filters).filter(([, v]) => v !== '' && v != null)
  );

  const { data: centralRes, isLoading, error, refetch } = useQuery({
    queryKey: ['centralDashboard', cleanParams],
    queryFn: () => reportingApi.getCentralDashboard(cleanParams),
    enabled: hasAnalyticsAccess,
  });

  const { data: lookupsRes } = useQuery({
    queryKey: ['reporting', 'lookups'],
    queryFn: () => reportingApi.getLookups(),
    enabled: hasAnalyticsAccess,
  });

  const { data: realtimeRes } = useQuery({
    queryKey: ['centralDashboard', 'realtime', cleanParams],
    queryFn: () => reportingApi.getRealtime(cleanParams),
    enabled: hasAnalyticsAccess,
    refetchInterval: 30000,
  });

  const { data: healthData } = useQuery({
    queryKey: ['systemHealth'],
    queryFn: () => axiosClient.get(ENDPOINTS.HEALTH),
    refetchInterval: 30000,
  });

  const exportMutation = useMutation({
    mutationFn: async (format) => {
      const created = await reportingApi.createExport({
        report_type: 'EXECUTIVE_SUMMARY',
        format,
        filters: cleanParams,
      });
      const exp = created?.data;
      if (exp?.status === 'COMPLETED' && exp?.id) {
        const blobRes = await reportingApi.downloadExport(exp.id);
        triggerBlobDownload(blobRes, exp.file_name || `idms-central-dashboard.${format.toLowerCase()}`);
      }
      return exp;
    },
    onSuccess: (exp) => {
      setFeedback({
        variant: 'success',
        message: exp?.status === 'COMPLETED'
          ? t(`কেন্দ্রীয় প্রতিবেদন (${exp.format}) ডাউনলোড সম্পন্ন হয়েছে।`, `Central report (${exp.format}) exported successfully.`)
          : t('বৃহৎ প্রতিবেদন পটভূমিতে প্রক্রিয়াধীন। এক্সপোর্ট সেন্টারে দেখুন।', 'Large export queued in background. Check Export Center.'),
      });
    },
    onError: (err) => {
      setFeedback({
        variant: 'danger',
        message: formatReportingApiError(err, t('এক্সপোর্ট ব্যর্থ হয়েছে।', 'Export failed.')),
      });
    },
  });

  if (isLoading && hasAnalyticsAccess) {
    return (
      <Loader
        message={t('আইডিএমএস কেন্দ্রীয় ড্যাশবোর্ড লোড হচ্ছে...', 'Loading IDMS Central Dashboard...')}
        messageEn="Loading IDMS Central Dashboard..."
      />
    );
  }

  const data = centralRes?.data || {};
  const roleProfile = data.role_profile || {};
  const kpis = data.kpis || {};
  const modules = data.modules || {};
  const realtime = realtimeRes?.data || data.realtime_indicators || {};
  const rtInd = realtime.indicators || {};
  const subordinate = data.subordinate_breakdown || {};
  const subRows = subordinate.rows || [];
  const gisSummary = data.gis_summary || {};
  const aiInsights = data.ai_insights || {};
  const rolePanels = data.role_focus_panels || [];
  const notices = data.completeness_notices || [];
  const metadata = data.metadata || null;

  const nidSegments = [
    { label: t('যাচাইকৃত', 'Verified'), value: modules.nid?.verified_count ?? 0, color: '#198754' },
    { label: t('অপেক্ষমাণ', 'Pending'), value: (modules.nid?.pending_count ?? 0) + (modules.nid?.processing_count ?? 0), color: '#0dcaf0' },
    { label: t('ম্যানুয়াল পর্যালোচনা', 'Manual Review'), value: modules.nid?.manual_review_required_count ?? 0, color: '#ffc107' },
    { label: t('ব্যর্থ', 'Failed'), value: modules.nid?.failed_count ?? 0, color: '#dc3545' },
  ];

  const vulnerabilityBars = [
    { label: t('নারী-প্রধান পরিবার', 'Female-Headed'), value: modules.beneficiary?.female_headed_count ?? 0, color: '#6f42c1' },
    { label: t('বয়স্ক সদস্যযুক্ত', 'Elderly Members'), value: modules.beneficiary?.elderly_count ?? 0, color: '#0d6efd' },
    { label: t('প্রতিবন্ধী সদস্যযুক্ত', 'Persons w/ Disability'), value: modules.beneficiary?.disabled_count ?? 0, color: '#dc3545' },
    { label: t('শিশু ও নবজাতক', 'Children & Infants'), value: modules.beneficiary?.children_infants_count ?? 0, color: '#20c997' },
    { label: t('গর্ভবতী ও প্রসূতি', 'Pregnant / Lactating'), value: modules.beneficiary?.pregnant_lactating_count ?? 0, color: '#fd7e14' },
    { label: t('বাস্তুচ্যুত পরিবার', 'Displaced'), value: modules.beneficiary?.displaced_count ?? 0, color: '#ffc107' },
  ];

  const activeDisasterPreview = modules.disaster?.active_events_preview || [];
  const recentAlerts = realtime.recent_alerts || [];

  return (
    <div className="container-fluid py-2">
      {/* Role-Aware Welcome & Command Header */}
      <div className="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3 mb-3 pb-3 border-bottom">
        <div>
          <div className="d-flex flex-wrap align-items-center gap-2 mb-1">
            <h3 className="fw-bold text-secondary mb-0">
              {t(roleProfile.title_bn || 'আইডিএমএস কেন্দ্রীয় ড্যাশবোর্ড', roleProfile.title_en || 'IDMS Central Dashboard')}
            </h3>
            <span className={`badge ${PERSONA_BADGE_TONE[roleProfile.persona] || 'bg-success'}`}>
              {roleProfile.persona || 'AUTHORIZED'}
            </span>
          </div>
          <p className="text-muted small mb-1">
            {t(roleProfile.subtitle_bn, roleProfile.subtitle_en)}
          </p>
          <div className="small text-muted d-flex flex-wrap align-items-center gap-2">
            <span>
              {t('কর্মকর্তা:', 'Officer:')} <strong>{user?.name || t('কর্মকর্তা', 'Officer')}</strong>
            </span>
            <span>•</span>
            <span>
              {t('অধিক্ষেত্র:', 'Jurisdiction:')}{' '}
              <strong>
                {lang === 'en'
                  ? (scope?.name_en || scope?.name_bn || 'National Level')
                  : (scope?.name_bn || scope?.name_en || 'জাতীয় পর্যায়')}
              </strong>
            </span>
            <Badge tier={scope?.tier_level || 'NATIONAL'}>
              {scope?.tier_level || 'NATIONAL'}
            </Badge>
          </div>
        </div>

        <div className="d-flex flex-wrap align-items-center gap-2">
          {hasAnalyticsAccess && (
            <>
              <button
                type="button"
                className={`btn btn-sm ${showFilters ? 'btn-primary' : 'btn-outline-primary'}`}
                onClick={() => setShowFilters((v) => !v)}
              >
                <i className="bi bi-funnel me-1"></i>
                {t('ড্যাশবোর্ড ফিল্টার', 'Filters')}
              </button>
              <button type="button" className="btn btn-sm btn-outline-secondary" onClick={() => refetch()}>
                <i className="bi bi-arrow-clockwise me-1"></i>
                {t('রিফ্রেশ', 'Refresh')}
              </button>
              <Link to="/reports/builder" className="btn btn-sm btn-outline-dark">
                <i className="bi bi-sliders2 me-1"></i>
                {t('রিপোর্ট বিল্ডার', 'Report Builder')}
              </Link>
              <Link to="/reports/exports" className="btn btn-sm btn-outline-info">
                <i className="bi bi-clock-history me-1"></i>
                {t('এক্সপোর্ট ইতিহাস', 'Exports')}
              </Link>
              {canExportAnalytics(user) && (
                <ExportToolbar
                  onExport={(fmt) => exportMutation.mutate(fmt)}
                  disabled={exportMutation.isPending}
                />
              )}
            </>
          )}
        </div>
      </div>

      {!hasAnalyticsAccess && (
        <AlertBanner
          variant="warning"
          message={t(
            'আপনার বর্তমান ভূমিকায় কেন্দ্রীয় বিশ্লেষণ দেখার অনুমতি সীমিত।',
            'Your current role has limited permissions for centralized analytics.'
          )}
        />
      )}

      {showFilters && hasAnalyticsAccess && (
        <ReportingFilterBar
          filters={filters}
          onChange={setFilters}
          onReset={() => setFilters(EMPTY_FILTERS)}
          lookups={lookupsRes?.data || {}}
        />
      )}

      {error && (
        <AlertBanner
          variant="danger"
          message={formatReportingApiError(error, t('কেন্দ্রীয় ড্যাশবোর্ড তথ্য লোড করতে ব্যর্থ।', 'Failed to load central dashboard metrics.'))}
        />
      )}
      {feedback && (
        <AlertBanner variant={feedback.variant} message={feedback.message} onClose={() => setFeedback(null)} />
      )}

      {hasAnalyticsAccess && (
        <>
          <ReportMetadataBar metadata={metadata} />
          <CompletenessBanner notices={notices} />

          {/* Real-Time Monitoring Strip */}
          <div className="card border-0 shadow-sm mb-3 bg-dark text-white">
            <div className="card-body py-2 px-3">
              <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <span className="small fw-bold d-inline-flex align-items-center gap-2">
                  <span
                    className="d-inline-block rounded-circle bg-success"
                    style={{ width: '9px', height: '9px' }}
                  />
                  {t('রিয়েল-টাইম পর্যবেক্ষণ সূচক (৩০ সেকেন্ড পরপর হালনাগাদ)', 'Real-Time Monitoring Indicators (Live DB Telemetry • 30s Poll)')}
                </span>
                <span className="small text-light opacity-75">
                  {t('সর্বশেষ যাচাই:', 'Last Checked:')}{' '}
                  {realtime.checked_at ? new Date(realtime.checked_at).toLocaleTimeString() : '—'}
                  {' | '}
                  DB: <strong className="text-success">{realtime.database_status || healthData?.checks?.database?.status || 'UP'}</strong>
                  {' | '}
                  Redis: <strong className="text-info">{healthData?.checks?.cache_redis?.status || 'UP'}</strong>
                </span>
              </div>
              <div className="row g-2 small">
                <div className="col-6 col-md-4 col-xl-2">
                  <div className="bg-white bg-opacity-10 rounded px-2 py-1">
                    <div className="opacity-75" style={{ fontSize: '0.72rem' }}>{t('জরুরি দুর্যোগ', 'Emergency Disasters')}</div>
                    <div className="fw-bold fs-6 text-danger">{formatNumber(rtInd.emergency_disasters_active)}</div>
                  </div>
                </div>
                <div className="col-6 col-md-4 col-xl-2">
                  <div className="bg-white bg-opacity-10 rounded px-2 py-1">
                    <div className="opacity-75" style={{ fontSize: '0.72rem' }}>{t('সক্রিয় সতর্কবার্তা', 'Active System Alerts')}</div>
                    <div className="fw-bold fs-6 text-warning">{formatNumber(rtInd.active_system_alerts)}</div>
                  </div>
                </div>
                <div className="col-6 col-md-4 col-xl-2">
                  <div className="bg-white bg-opacity-10 rounded px-2 py-1">
                    <div className="opacity-75" style={{ fontSize: '0.72rem' }}>{t('বিলম্বিত/অপেক্ষমাণ অনুমোদন', 'Overdue / Pending WF')}</div>
                    <div className="fw-bold fs-6 text-info">
                      {formatNumber(rtInd.overdue_workflows)} / {formatNumber(rtInd.pending_workflows)}
                    </div>
                  </div>
                </div>
                <div className="col-6 col-md-4 col-xl-2">
                  <div className="bg-white bg-opacity-10 rounded px-2 py-1">
                    <div className="opacity-75" style={{ fontSize: '0.72rem' }}>{t('২৪ ঘণ্টায় ভাউচার', '24h Relief Vouchers')}</div>
                    <div className="fw-bold fs-6 text-success">{formatNumber(rtInd.vouchers_last_24h)}</div>
                  </div>
                </div>
                <div className="col-6 col-md-4 col-xl-2">
                  <div className="bg-white bg-opacity-10 rounded px-2 py-1">
                    <div className="opacity-75" style={{ fontSize: '0.72rem' }}>{t('চলমান সাড়াদান কাজ', 'Active Response Tasks')}</div>
                    <div className="fw-bold fs-6 text-light">{formatNumber(rtInd.active_response_tasks)}</div>
                  </div>
                </div>
                <div className="col-6 col-md-4 col-xl-2">
                  <div className="bg-white bg-opacity-10 rounded px-2 py-1">
                    <div className="opacity-75" style={{ fontSize: '0.72rem' }}>{t('স্বল্প/মেয়াদোত্তীর্ণ ব্যাচ', 'Stock / Expiry Alerts')}</div>
                    <div className="fw-bold fs-6 text-warning">
                      {formatNumber(rtInd.warehouse_low_stock_batches)} / {formatNumber(rtInd.warehouse_expiring_30d_batches)}
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>

          {/* Core 9 KPI Dimensions (1-9) */}
          <div className="row g-3 mb-4">
            <div className="col-12 col-sm-6 col-xl-3">
              <KpiMetricCard
                title={t('১. মোট ও সক্রিয় দুর্যোগ', '1-2. Total & Active Disasters')}
                value={formatNumber(kpis.active_disasters)}
                subValue={`/ ${formatNumber(kpis.total_disasters)} ${t('মোট', 'total')}`}
                subtitle={`${t('জরুরি ঘোষিত:', 'Emergency:')} ${formatNumber(modules.disaster?.emergency_declared)}`}
                icon="bi-exclamation-triangle-fill"
                tone="danger"
              />
            </div>

            <div className="col-12 col-sm-6 col-xl-3">
              <KpiMetricCard
                title={t('৩. ক্ষতিগ্রস্ত জনসংখ্যা', '3. Affected Population')}
                value={formatNumber(kpis.affected_population)}
                subValue={t('জন', 'people')}
                subtitle={`${t('ক্ষতিগ্রস্ত পরিবার:', 'Affected HH:')} ${formatNumber(kpis.affected_households)}`}
                icon="bi-person-exclamation"
                tone="warning"
              />
            </div>

            <div className="col-12 col-sm-6 col-xl-3">
              <KpiMetricCard
                title={t('৪. উপকারভোগী পরিসংখ্যান', '4. Beneficiary Households')}
                value={formatNumber(kpis.approved_households)}
                subValue={`/ ${formatNumber(kpis.total_households)}`}
                subtitle={`${t('মোট সদস্য:', 'Members:')} ${formatNumber(modules.beneficiary?.total_members)} | ${t('উচ্চ ঝুঁকি:', 'High Vuln:')} ${formatNumber(modules.beneficiary?.high_vulnerability_count)}`}
                icon="bi-people-fill"
                tone="primary"
              />
            </div>

            <div className="col-12 col-sm-6 col-xl-3">
              <KpiMetricCard
                title={t('৫. এনআইডি যাচাই পরিসংখ্যান', '5. NID Verification Stats')}
                value={`${kpis.nid_verification_rate_pct ?? 0}%`}
                subValue={`(${formatNumber(kpis.nid_verified_total)} / ${formatNumber(kpis.nid_total_requests)})`}
                subtitle={`${t('ম্যানুয়াল পর্যালোচনা:', 'Manual Review:')} ${formatNumber(modules.nid?.manual_review_required_count)} | ${t('ব্যর্থ:', 'Failed:')} ${formatNumber(modules.nid?.failed_count)}`}
                icon="bi-person-vcard-fill"
                tone="info"
              />
            </div>

            <div className="col-12 col-sm-6 col-xl-3">
              <KpiMetricCard
                title={t('৬. ত্রাণ বিতরণ পরিসংখ্যান', '6. Relief Distribution')}
                value={formatNumber(kpis.relief_distributed_qty)}
                subValue={`(${kpis.relief_distribution_pct ?? 0}%)`}
                subtitle={`${t('বরাদ্দ:', 'Allocated:')} ${formatNumber(modules.relief?.total_allocated_qty)} | ${t('ভাউচার:', 'Vouchers:')} ${formatNumber(modules.relief?.vouchers_issued)}`}
                icon="bi-box-seam-fill"
                tone="success"
              />
            </div>

            <div className="col-12 col-sm-6 col-xl-3">
              <KpiMetricCard
                title={t('৭. গুদাম ও মজুদ অবস্থা', '7. Warehouse Inventory Status')}
                value={formatNumber(kpis.warehouse_available_stock)}
                subValue={t('লভ্য ইউনিট', 'avail')}
                subtitle={`${t('সক্রিয় গুদাম:', 'Warehouses:')} ${formatNumber(modules.warehouse?.active_warehouses)} | ${t('ক্ষমতা:', 'Capacity:')} ${formatNumber(modules.warehouse?.total_capacity_mt)} MT`}
                icon="bi-houses-fill"
                tone="secondary"
              />
            </div>

            <div className="col-12 col-sm-6 col-xl-3">
              <KpiMetricCard
                title={t('৮. সম্পদ ও জনবল প্রাপ্যতা', '8. Resource Availability')}
                value={formatNumber(kpis.available_resources)}
                subValue={`/ ${formatNumber(modules.resource?.total_assets)} ${t('সম্পদ', 'assets')}`}
                subtitle={`${t('স্বেচ্ছাসেবক মোতায়েন:', 'Volunteers:')} ${formatNumber(kpis.active_volunteers_deployed)} | ${t('মানবসম্পদ:', 'HR:')} ${formatNumber(modules.resource?.active_human_deployments)}`}
                icon="bi-truck-front-fill"
                tone="primary"
              />
            </div>

            <div className="col-12 col-sm-6 col-xl-3">
              <KpiMetricCard
                title={t('৯. প্রকল্প অগ্রগতি', '9. Project Progress')}
                value={`${kpis.avg_project_progress_pct ?? 0}%`}
                subValue={`(${formatNumber(kpis.ongoing_projects)} ${t('চলমান', 'ongoing')})`}
                subtitle={`${t('মোট প্রকল্প:', 'Total:')} ${formatNumber(modules.project?.total_projects)} | ${t('বিলম্বিত:', 'Delayed:')} ${formatNumber(modules.project?.delayed_count)}`}
                icon="bi-kanban-fill"
                tone="success"
              />
            </div>
          </div>

          {/* Role-Specific Focus Queue Cards */}
          {rolePanels.length > 0 && (
            <div className="card border-0 shadow-sm mb-4">
              <div className="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                <span>
                  <i className="bi bi-person-workspace text-success me-2"></i>
                  {t('ভূমিকা-ভিত্তিক অগ্রাধিকার কার্যক্রম', 'Role-Based Operational Focus')}
                </span>
                <span className="badge bg-light text-secondary border">
                  {roleProfile.persona}
                </span>
              </div>
              <div className="card-body py-3">
                <div className="row g-3">
                  {rolePanels.map((panel) => {
                    const formattedVal =
                      panel.format === 'bdt'
                        ? formatBdt(panel.value)
                        : panel.format === 'pct'
                        ? `${panel.value ?? 0}%`
                        : formatNumber(panel.value);
                    return (
                      <div key={panel.key} className="col-6 col-md-3">
                        <div className={`p-3 rounded border bg-${panel.tone} bg-opacity-10 h-100`}>
                          <div className="small text-muted">{t(panel.label_bn, panel.label_en)}</div>
                          <div className={`fs-5 fw-bold text-${panel.tone} mt-1`}>{formattedVal}</div>
                        </div>
                      </div>
                    );
                  })}
                </div>
              </div>
            </div>
          )}

          {/* GIS Map Visualization + NID & Vulnerability Breakdown */}
          <div className="row g-3 mb-4">
            <div className="col-12 col-xl-7">
              <CentralGisMapPanel gisSummary={gisSummary} height="390px" />
            </div>

            <div className="col-12 col-xl-5 d-flex flex-column gap-3">
              <div className="card border-0 shadow-sm">
                <div className="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                  <span>
                    <i className="bi bi-patch-check-fill text-info me-2"></i>
                    {t('এনআইডি যাচাই অবস্থা বণ্টন', 'NID Verification Breakdown')}
                  </span>
                  <Link to="/nid/dashboard" className="small text-decoration-none">
                    {t('বিস্তারিত', 'Details')} &rarr;
                  </Link>
                </div>
                <div className="card-body">
                  <DonutBreakdownChart
                    segments={nidSegments}
                    centerValue={`${modules.nid?.verification_rate_pct ?? 0}%`}
                    centerLabel={t('যাচাই হার', 'Verified')}
                  />
                </div>
              </div>

              <div className="card border-0 shadow-sm flex-grow-1">
                <div className="card-header bg-white fw-semibold">
                  <i className="bi bi-shield-heart text-primary me-2"></i>
                  {t('ঝুঁকিপূর্ণ উপকারভোগী পরিবার বিন্যাস', 'Vulnerable Household Profile')}
                </div>
                <div className="card-body">
                  <HorizontalBarChart items={vulnerabilityBars} />
                </div>
              </div>
            </div>
          </div>

          {/* AI-Generated Insights & Natural Language Query */}
          <AiInsightsPanel aiData={aiInsights} filters={cleanParams} />

          {/* Subordinate Administrative Breakdown + Active Disasters & Alerts */}
          <div className="row g-3 mb-4">
            <div className="col-12 col-xl-8">
              <div className="card border-0 shadow-sm h-100">
                <div className="card-header bg-white d-flex justify-content-between align-items-center">
                  <span className="fw-semibold">
                    <i className="bi bi-diagram-3-fill text-success me-2"></i>
                    {t(
                      `অধস্তন প্রশাসনিক ইউনিট সারসংক্ষেপ (${subordinate.tier_level || 'DIVISION'})`,
                      `Jurisdiction Breakdown (${subordinate.tier_level || 'DIVISION'} Level)`
                    )}
                  </span>
                  <Link to="/reports/geographical" className="btn btn-xs btn-outline-primary py-0 px-2">
                    {t('পূর্ণ ভৌগোলিক বিশ্লেষণ', 'Full Geo Analytics')}
                  </Link>
                </div>
                <div className="table-responsive">
                  <table className="table table-hover align-middle mb-0 small">
                    <thead className="table-light">
                      <tr>
                        <th>{t('ইউনিট', 'Unit')}</th>
                        <th className="text-end">{t('দুর্যোগ', 'Disasters')}</th>
                        <th className="text-end">{t('পরিবার (অনুমোদিত)', 'Households (App)')}</th>
                        <th className="text-end">{t('ত্রাণ বিতরণ %', 'Relief %')}</th>
                        <th className="text-end">{t('যাচাইকৃত ক্ষতি', 'Verified Loss')}</th>
                        <th className="text-end">{t('গুদাম / প্রকল্প', 'WH / Proj')}</th>
                      </tr>
                    </thead>
                    <tbody>
                      {subRows.length === 0 ? (
                        <tr>
                          <td colSpan="6" className="text-center text-muted py-3">
                            {t('অধীনস্থ ইউনিটের কোনো তথ্য নেই।', 'No subordinate unit data found.')}
                          </td>
                        </tr>
                      ) : (
                        subRows.slice(0, 12).map((row) => (
                          <tr key={row.administrative_unit_id}>
                            <td>
                              <div className="fw-semibold">{t(row.name_bn, row.name_en)}</div>
                              <div className="text-muted" style={{ fontSize: '0.72rem' }}>
                                {row.code} • {row.tier_level}
                              </div>
                            </td>
                            <td className="text-end">{formatNumber(row.disasters_count)}</td>
                            <td className="text-end">
                              {formatNumber(row.households_total)} <span className="text-success">({formatNumber(row.households_approved)})</span>
                            </td>
                            <td className="text-end">{row.relief_coverage_pct ?? 0}%</td>
                            <td className="text-end">{formatBdt(row.verified_damage_loss_bdt)}</td>
                            <td className="text-end">
                              {formatNumber(row.warehouses_count)} / {formatNumber(row.projects_count)}
                            </td>
                          </tr>
                        ))
                      )}
                    </tbody>
                  </table>
                </div>
              </div>
            </div>

            <div className="col-12 col-xl-4 d-flex flex-column gap-3">
              {/* Active Disasters Feed */}
              <div className="card border-0 shadow-sm">
                <div className="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                  <span>
                    <i className="bi bi-tsunami text-danger me-2"></i>
                    {t('সক্রিয় দুর্যোগসমূহ', 'Active Disasters')}
                  </span>
                  <Link to="/disaster/events" className="small text-decoration-none">
                    {t('সব দেখুন', 'View All')} &rarr;
                  </Link>
                </div>
                <div className="list-group list-group-flush small">
                  {activeDisasterPreview.length === 0 ? (
                    <div className="p-3 text-muted">{t('কোনো সক্রিয় দুর্যোগ নেই।', 'No active disasters in scope.')}</div>
                  ) : (
                    activeDisasterPreview.map((ev) => (
                      <div key={ev.id} className="list-group-item">
                        <div className="d-flex justify-content-between align-items-start gap-2">
                          <div className="fw-semibold">{t(ev.name_bn, ev.name_en)}</div>
                          <span className={`badge ${ev.is_emergency_declared ? 'bg-danger' : 'bg-warning text-dark'}`}>
                            {ev.severity_level}
                          </span>
                        </div>
                        <div className="text-muted" style={{ fontSize: '0.75rem' }}>
                          {ev.disaster_code} • {ev.lifecycle_phase} • {t('ক্ষতিগ্রস্ত:', 'Affected:')} {formatNumber(ev.affected_population)}
                        </div>
                      </div>
                    ))
                  )}
                </div>
              </div>

              {/* Recent Alerts Feed */}
              <div className="card border-0 shadow-sm">
                <div className="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                  <span>
                    <i className="bi bi-bell-fill text-warning me-2"></i>
                    {t('সাম্প্রতিক সতর্কবার্তা', 'Recent System Alerts')}
                  </span>
                  <Link to="/notifications/alerts" className="small text-decoration-none">
                    {t('সতর্কতা কেন্দ্র', 'Alerts')} &rarr;
                  </Link>
                </div>
                <div className="list-group list-group-flush small">
                  {recentAlerts.length === 0 ? (
                    <div className="p-3 text-muted">{t('কোনো সক্রিয় সতর্কবার্তা নেই।', 'No active alerts.')}</div>
                  ) : (
                    recentAlerts.map((al) => (
                      <div key={al.id} className="list-group-item">
                        <div className="d-flex justify-content-between align-items-start gap-2">
                          <span className="fw-semibold">{t(al.title_bn, al.title_en)}</span>
                          <span className="badge bg-danger">{al.severity}</span>
                        </div>
                        <div className="text-muted" style={{ fontSize: '0.74rem' }}>
                          {al.alert_no} • {al.source_module} • {al.status}
                        </div>
                      </div>
                    ))
                  )}
                </div>
              </div>
            </div>
          </div>
        </>
      )}
    </div>
  );
};

export default DashboardPage;
