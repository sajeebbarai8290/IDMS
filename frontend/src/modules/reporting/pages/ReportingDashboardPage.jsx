import React, { useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery } from '@tanstack/react-query';
import reportingApi from '../../../api/reportingApi';
import { useAuth } from '../../../hooks/useAuth';
import { useLanguage } from '../../../contexts/LanguageContext';
import Loader from '../../../components/common/Loader';
import AlertBanner from '../../../components/common/AlertBanner';
import ReportingFilterBar from '../components/ReportingFilterBar';
import ExportToolbar from '../components/ExportToolbar';
import {
  CompletenessBanner,
  DonutBreakdownChart,
  HorizontalBarChart,
  ReportMetadataBar,
} from '../components/AnalyticsCharts';
import {
  canExportAnalytics,
  canGenerateSitrep,
  formatBdt,
  formatNumber,
  formatReportingApiError,
  triggerBlobDownload,
} from '../utils/reportingPermissions';

const EMPTY_FILTERS = {
  disaster_category: '',
  disaster_event_id: '',
  division_id: '',
  district_id: '',
  upazila_id: '',
  union_id: '',
  organization_id: '',
  beneficiary_category: '',
  beneficiary_status: '',
  project_id: '',
  project_status: '',
  relief_category_id: '',
  relief_status: '',
  assessment_status: '',
  date_from: '',
  date_to: '',
};

export const ReportingDashboardPage = () => {
  const { user } = useAuth();
  const { t } = useLanguage();
  const [filters, setFilters] = useState(EMPTY_FILTERS);
  const [feedback, setFeedback] = useState(null);

  const cleanParams = Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== '' && v != null));

  const { data: lookupsRes } = useQuery({
    queryKey: ['reporting', 'lookups'],
    queryFn: () => reportingApi.getLookups(),
  });

  const { data: dashRes, isLoading, error } = useQuery({
    queryKey: ['reporting', 'dashboard', cleanParams],
    queryFn: () => reportingApi.getDashboard(cleanParams),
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
        triggerBlobDownload(blobRes, exp.file_name || `idms-executive-summary.${format.toLowerCase()}`);
      }
      return exp;
    },
    onSuccess: (exp) => {
      setFeedback({
        variant: 'success',
        message: exp?.status === 'COMPLETED'
          ? t(`প্রতিবেদন (${exp.format}) সফলভাবে ডাউনলোড হয়েছে।`, `Report exported (${exp.format}) successfully.`)
          : t('বৃহৎ এক্সপোর্ট পটভূমিতে প্রক্রিয়াধীন রয়েছে। এক্সপোর্ট সেন্টারে দেখুন।', 'Large export queued for background processing. Check Export Center.'),
      });
    },
    onError: (err) => {
      setFeedback({
        variant: 'danger',
        message: formatReportingApiError(err, t('এক্সপোর্ট ব্যর্থ হয়েছে।', 'Export failed.')),
      });
    },
  });

  if (isLoading) {
    return <Loader message="কেন্দ্রীয় প্রতিবেদন ও বিশ্লেষণ ড্যাশবোর্ড লোড হচ্ছে..." messageEn="Loading Reporting & Analytics dashboard..." />;
  }

  const data = dashRes?.data || {};
  const kpis = data.kpis || {};
  const modules = data.modules || {};
  const metadata = data.metadata || null;
  const notices = data.completeness_notices || [];
  const lookups = lookupsRes?.data || {};

  const moduleReadinessBars = [
    { label: t('দুর্যোগ (M03)', 'Disasters (M03)'), value: modules.disaster?.total ?? 0, color: '#dc3545' },
    { label: t('উপকারভোগী (M01)', 'Beneficiaries (M01)'), value: modules.beneficiary?.total_households ?? 0, color: '#0d6efd' },
    { label: t('ত্রাণ বরাদ্দ (M04)', 'Relief Allocations (M04)'), value: modules.relief?.total_allocations ?? 0, color: '#198754' },
    { label: t('ডি-ফর্ম (M09)', 'D-Form Assessments (M09)'), value: modules.damage?.total_assessments ?? 0, color: '#fd7e14' },
    { label: t('সম্পদ (M07)', 'Resources (M07)'), value: modules.resource?.total_assets ?? 0, color: '#6f42c1' },
    { label: t('গুদাম ব্যাচ (M08)', 'Warehouse Batches (M08)'), value: modules.warehouse?.total_stock_batches ?? 0, color: '#20c997' },
    { label: t('স্বেচ্ছাসেবক (M10)', 'Volunteers (M10)'), value: modules.volunteer?.total_volunteers ?? 0, color: '#0dcaf0' },
    { label: t('প্রকল্প (M06)', 'Projects (M06)'), value: modules.project?.total_projects ?? 0, color: '#6610f2' },
    { label: t('সাড়াদান (M05)', 'Response Ops (M05)'), value: modules.response?.total_operations ?? 0, color: '#d63384' },
  ];

  const vulnerabilityBars = [
    { label: t('নারী-প্রধান পরিবার', 'Female-Headed'), value: modules.beneficiary?.female_headed_count ?? 0, color: '#6f42c1' },
    { label: t('বয়স্ক সদস্যযুক্ত', 'Elderly Members'), value: modules.beneficiary?.elderly_count ?? 0, color: '#0d6efd' },
    { label: t('প্রতিবন্ধী সদস্যযুক্ত', 'Persons w/ Disability'), value: modules.beneficiary?.disabled_count ?? 0, color: '#dc3545' },
    { label: t('শিশু ও নবজাতক', 'Children & Infants'), value: modules.beneficiary?.children_infants_count ?? 0, color: '#20c997' },
    { label: t('গর্ভবতী ও প্রসূতি', 'Pregnant / Lactating'), value: modules.beneficiary?.pregnant_lactating_count ?? 0, color: '#fd7e14' },
    { label: t('বাস্তুচ্যুত পরিবার', 'Displaced'), value: modules.beneficiary?.displaced_count ?? 0, color: '#ffc107' },
  ];

  return (
    <div className="container-fluid py-3">
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
          <h4 className="fw-bold mb-1">
            <i className="bi bi-bar-chart-line-fill text-success me-2"></i>
            {t('কেন্দ্রীয় প্রতিবেদন ও বিশ্লেষণ ড্যাশবোর্ড (M15)', 'Central Reporting & Analytics Dashboard (M15)')}
          </h4>
          <p className="text-muted small mb-0">
            {t(
              'আইডিএমএস-এর সকল মডিউলের সমন্বিত পরিসংখ্যান, যাচাই-নির্ভর বিশ্লেষণ ও বহু-ফরম্যাট প্রতিবেদন',
              'Cross-module operational monitoring, verified statistics, and multi-format analytics across IDMS'
            )}
          </p>
        </div>

        <div className="d-flex flex-wrap gap-2">
          <Link to="/reports/geographical" className="btn btn-sm btn-outline-primary">
            <i className="bi bi-map me-1"></i>
            {t('ভৌগোলিক বিশ্লেষণ', 'Geographical')}
          </Link>
          <Link to="/reports/time-analytics" className="btn btn-sm btn-outline-info">
            <i className="bi bi-calendar3-range me-1"></i>
            {t('সময়ভিত্তিক ধারা', 'Time Analytics')}
          </Link>
          <Link to="/reports/builder" className="btn btn-sm btn-outline-dark">
            <i className="bi bi-sliders2 me-1"></i>
            {t('রিপোর্ট বিল্ডার', 'Report Builder')}
          </Link>
          <Link to="/reports/sitreps" className="btn btn-sm btn-outline-danger">
            <i className="bi bi-file-earmark-medical me-1"></i>
            {t(canGenerateSitrep(user) ? 'সিটরেপ তৈরি ও তালিকা' : 'সিটরেপ তালিকা', 'SitReps')}
          </Link>
          {canExportAnalytics(user) && (
            <ExportToolbar
              onExport={(fmt) => exportMutation.mutate(fmt)}
              disabled={exportMutation.isPending}
            />
          )}
        </div>
      </div>

      <ReportingFilterBar
        filters={filters}
        onChange={setFilters}
        onReset={() => setFilters(EMPTY_FILTERS)}
        lookups={lookups}
      />

      {error && (
        <AlertBanner variant="danger" message={formatReportingApiError(error, t('বিশ্লেষণ তথ্য লোড ব্যর্থ।', 'Failed to load analytics.'))} />
      )}
      {feedback && (
        <AlertBanner variant={feedback.variant} message={feedback.message} onClose={() => setFeedback(null)} />
      )}

      <ReportMetadataBar metadata={metadata} />
      <CompletenessBanner notices={notices} />

      {/* 9-Module KPI Grid */}
      <div className="row g-3 mb-4">
        <div className="col-6 col-md-4 col-xl-3">
          <div className="card border-0 shadow-sm h-100 border-start border-4 border-danger">
            <div className="card-body">
              <div className="small text-muted">{t('সক্রিয় / মোট দুর্যোগ (M03)', 'Active / Total Disasters (M03)')}</div>
              <div className="fs-3 fw-bold text-danger">
                {formatNumber(kpis.active_disasters)} <span className="fs-6 text-muted">/ {formatNumber(kpis.total_disasters)}</span>
              </div>
              <div className="small text-muted">
                {t('ক্ষতিগ্রস্ত মানুষ:', 'Affected Pop:')} {formatNumber(modules.disaster?.affected_population)}
              </div>
            </div>
          </div>
        </div>

        <div className="col-6 col-md-4 col-xl-3">
          <div className="card border-0 shadow-sm h-100 border-start border-4 border-primary">
            <div className="card-body">
              <div className="small text-muted">{t('অনুমোদিত / মোট পরিবার (M01)', 'Approved / Total HH (M01)')}</div>
              <div className="fs-3 fw-bold text-primary">
                {formatNumber(kpis.approved_households)} <span className="fs-6 text-muted">/ {formatNumber(kpis.total_households)}</span>
              </div>
              <div className="small text-muted">
                {t('মোট সদস্য:', 'Members:')} {formatNumber(modules.beneficiary?.total_members)} | {t('গড় স্কোর:', 'Avg Score:')} {modules.beneficiary?.avg_vulnerability_score ?? 0}
              </div>
            </div>
          </div>
        </div>

        <div className="col-6 col-md-4 col-xl-3">
          <div className="card border-0 shadow-sm h-100 border-start border-4 border-success">
            <div className="card-body">
              <div className="small text-muted">{t('ত্রাণ বিতরণ অগ্রগতি (M04)', 'Relief Distributed (M04)')}</div>
              <div className="fs-3 fw-bold text-success">
                {formatNumber(kpis.relief_distributed_qty)} <span className="fs-6 text-muted">({kpis.relief_distribution_pct ?? 0}%)</span>
              </div>
              <div className="small text-muted">
                {t('ভাউচার:', 'Vouchers:')} {formatNumber(modules.relief?.vouchers_issued)} ({t('ট্যাগ যাচাইকৃত:', 'Tag Verified:')} {formatNumber(modules.relief?.vouchers_verified_by_tag_officer)})
              </div>
            </div>
          </div>
        </div>

        <div className="col-6 col-md-4 col-xl-3">
          <div className="card border-0 shadow-sm h-100 border-start border-4 border-warning">
            <div className="card-body">
              <div className="small text-muted">{t('যাচাইকৃত আর্থিক ক্ষতি (M09)', 'Verified Damage Loss (M09)')}</div>
              <div className="fs-4 fw-bold text-danger">{formatBdt(kpis.verified_damage_loss_bdt)}</div>
              <div className="small text-muted">
                {t('অযাচাইকৃত আনুমানিক:', 'Unverified Est.:')} {formatBdt(kpis.unverified_damage_loss_bdt)}
              </div>
            </div>
          </div>
        </div>

        <div className="col-6 col-md-4 col-xl-3">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-body">
              <div className="small text-muted">{t('সম্পদ প্রাপ্যতা (M07)', 'Resource Availability (M07)')}</div>
              <div className="fs-3 fw-bold text-info">
                {formatNumber(kpis.available_resources)} <span className="fs-6 text-muted">/ {formatNumber(modules.resource?.total_assets)}</span>
              </div>
              <div className="small text-muted">
                {t('চলমান বরাদ্দ:', 'Active Allocations:')} {formatNumber(modules.resource?.active_allocations)}
              </div>
            </div>
          </div>
        </div>

        <div className="col-6 col-md-4 col-xl-3">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-body">
              <div className="small text-muted">{t('গুদাম লভ্য মজুদ (M08)', 'Warehouse Available Stock (M08)')}</div>
              <div className="fs-3 fw-bold text-secondary">{formatNumber(kpis.warehouse_available_stock)}</div>
              <div className="small text-muted">
                {t('সক্রিয় গুদাম:', 'Warehouses:')} {formatNumber(modules.warehouse?.active_warehouses)} | {t('স্বল্প মজুদ ব্যাচ:', 'Low Stock:')} {formatNumber(modules.warehouse?.low_stock_batches)}
              </div>
            </div>
          </div>
        </div>

        <div className="col-6 col-md-4 col-xl-3">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-body">
              <div className="small text-muted">{t('স্বেচ্ছাসেবক মোতায়েন (M10)', 'Volunteer Deployments (M10)')}</div>
              <div className="fs-3 fw-bold text-primary">
                {formatNumber(kpis.active_volunteers_deployed)} <span className="fs-6 text-muted">{t('সক্রিয়', 'Active')}</span>
              </div>
              <div className="small text-muted">
                {t('মোট নিবন্ধিত:', 'Total:')} {formatNumber(modules.volunteer?.total_volunteers)} ({t('যাচাইকৃত:', 'Verified:')} {formatNumber(modules.volunteer?.verified_volunteers)})
              </div>
            </div>
          </div>
        </div>

        <div className="col-6 col-md-4 col-xl-3">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-body">
              <div className="small text-muted">{t('চলমান প্রকল্প ও সাড়াদান (M06/M05)', 'Projects & Response (M06/M05)')}</div>
              <div className="fs-3 fw-bold text-success">
                {formatNumber(kpis.ongoing_projects)} <span className="fs-6 text-muted">/ {formatNumber(kpis.active_response_operations)} {t('অভিযান', 'Ops')}</span>
              </div>
              <div className="small text-muted">
                {t('গড় প্রকল্প অগ্রগতি:', 'Avg Project Progress:')} {modules.project?.avg_physical_progress_pct ?? 0}%
              </div>
            </div>
          </div>
        </div>
      </div>

      {/* Charts */}
      <div className="row g-3 mb-4">
        <div className="col-lg-6">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-header bg-white fw-semibold">
              <i className="bi bi-bar-chart-fill text-success me-2"></i>
              {t('মডিউল-ভিত্তিক রেকর্ড ভলিউম তুলনা', 'Cross-Module Record Volume Comparison')}
            </div>
            <div className="card-body">
              <HorizontalBarChart items={moduleReadinessBars} />
            </div>
          </div>
        </div>

        <div className="col-lg-6">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-header bg-white fw-semibold">
              <i className="bi bi-people-fill text-primary me-2"></i>
              {t('ঝুঁকিপূর্ণ উপকারভোগী পরিবার বিন্যাস', 'Vulnerable Beneficiary Profile Breakdown')}
            </div>
            <div className="card-body">
              <HorizontalBarChart items={vulnerabilityBars} />
            </div>
          </div>
        </div>

        <div className="col-lg-6">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-header bg-white fw-semibold">
              <i className="bi bi-person-vcard-fill text-info me-2"></i>
              {t('এনআইডি যাচাই পরিসংখ্যান (M02)', 'NID Verification Breakdown (M02)')}
            </div>
            <div className="card-body">
              <DonutBreakdownChart
                segments={[
                  { label: t('যাচাইকৃত', 'Verified'), value: modules.nid?.verified_count ?? 0, color: '#198754' },
                  { label: t('অপেক্ষমাণ', 'Pending'), value: (modules.nid?.pending_count ?? 0) + (modules.nid?.processing_count ?? 0), color: '#0dcaf0' },
                  { label: t('ম্যানুয়াল পর্যালোচনা', 'Manual Review'), value: modules.nid?.manual_review_required_count ?? 0, color: '#ffc107' },
                  { label: t('ব্যর্থ', 'Failed'), value: modules.nid?.failed_count ?? 0, color: '#dc3545' },
                ]}
                centerValue={`${modules.nid?.verification_rate_pct ?? 0}%`}
                centerLabel={t('যাচাই হার', 'Verified')}
              />
            </div>
          </div>
        </div>
      </div>

      {/* Detailed Verified vs Unverified Summary Table */}
      <div className="card border-0 shadow-sm">
        <div className="card-header bg-white d-flex justify-content-between align-items-center">
          <span className="fw-semibold">
            <i className="bi bi-table me-2 text-secondary"></i>
            {t('সকল মডিউলের যাচাইকরণ ও তথ্যের মানদণ্ড সারসংক্ষেপ', 'Cross-Module Verification & Operational Status Summary')}
          </span>
          <Link to="/reports/exports" className="btn btn-sm btn-outline-secondary">
            {t('এক্সপোর্ট ইতিহাস', 'Export Center')}
          </Link>
        </div>
        <div className="table-responsive">
          <table className="table table-hover align-middle mb-0 small">
            <thead className="table-light">
              <tr>
                <th>{t('মডিউল', 'Module')}</th>
                <th className="text-end">{t('মোট রেকর্ড', 'Total')}</th>
                <th className="text-end">{t('যাচাইকৃত / সক্রিয়', 'Verified / Active')}</th>
                <th className="text-end">{t('অপেক্ষমাণ / অসম্পূর্ণ', 'Pending / Incomplete')}</th>
                <th>{t('মূল সূচক', 'Key Indicator')}</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td className="fw-semibold">{t('দুর্যোগ তথ্য (M03)', 'Disaster Info (M03)')}</td>
                <td className="text-end">{formatNumber(modules.disaster?.total)}</td>
                <td className="text-end text-success fw-semibold">{formatNumber(modules.disaster?.verified_or_beyond)}</td>
                <td className="text-end text-warning">{formatNumber(modules.disaster?.missing_impact_summary_count)} {t('প্রভাব অনুপস্থিত', 'missing impact')}</td>
                <td>{t('জরুরি ঘোষিত:', 'Emergency:')} {formatNumber(modules.disaster?.emergency_declared)}</td>
              </tr>
              <tr>
                <td className="fw-semibold">{t('উপকারভোগী (M01)', 'Beneficiaries (M01)')}</td>
                <td className="text-end">{formatNumber(modules.beneficiary?.total_households)}</td>
                <td className="text-end text-success fw-semibold">{formatNumber(modules.beneficiary?.approved)}</td>
                <td className="text-end text-warning">{formatNumber(modules.beneficiary?.pending_or_draft)}</td>
                <td>{t('এনআইডি যাচাইকৃত:', 'NID Verified:')} {formatNumber(modules.beneficiary?.nid_verified_count)}</td>
              </tr>
              <tr>
                <td className="fw-semibold">{t('ত্রাণ বিতরণ (M04)', 'Relief Distribution (M04)')}</td>
                <td className="text-end">{formatNumber(modules.relief?.total_allocations)}</td>
                <td className="text-end text-success fw-semibold">{formatNumber(modules.relief?.vouchers_verified_by_tag_officer)} {t('ভাউচার', 'vouchers')}</td>
                <td className="text-end text-warning">{formatNumber(modules.relief?.vouchers_unverified_count)} {t('অযাচাইকৃত ভাউচার', 'unverified')}</td>
                <td>{t('বরাদ্দ:', 'Alloc:')} {formatNumber(modules.relief?.total_allocated_qty)} / {t('বিতরণ:', 'Dist:')} {formatNumber(modules.relief?.total_distributed_qty)}</td>
              </tr>
              <tr>
                <td className="fw-semibold">{t('ক্ষয়ক্ষতি ডি-ফর্ম (M09)', 'Damage D-Form (M09)')}</td>
                <td className="text-end">{formatNumber(modules.damage?.total_assessments)}</td>
                <td className="text-end text-success fw-semibold">{formatNumber(modules.damage?.verified_assessments_count)}</td>
                <td className="text-end text-warning">{formatNumber(modules.damage?.unverified_estimates_count)} {t('অনুমান', 'estimates')}</td>
                <td>{t('যাচাইকৃত ক্ষতি:', 'Verified Loss:')} {formatBdt(modules.damage?.verified_estimated_loss_bdt)}</td>
              </tr>
              <tr>
                <td className="fw-semibold">{t('গুদাম ও মজুদ (M08)', 'Warehouse & Stock (M08)')}</td>
                <td className="text-end">{formatNumber(modules.warehouse?.total_stock_batches)} {t('ব্যাচ', 'batches')}</td>
                <td className="text-end text-success fw-semibold">{formatNumber(modules.warehouse?.active_warehouses)} {t('গুদাম', 'warehouses')}</td>
                <td className="text-end text-warning">{formatNumber(modules.warehouse?.expiring_within_30d_batches)} {t('মেয়াদোত্তীর্ণপ্রায়', 'expiring')}</td>
                <td>{t('মোট ক্ষমতা:', 'Capacity:')} {formatNumber(modules.warehouse?.total_capacity_mt)} MT</td>
              </tr>
              <tr>
                <td className="fw-semibold">{t('প্রকল্প ব্যবস্থাপনা (M06)', 'Project Management (M06)')}</td>
                <td className="text-end">{formatNumber(modules.project?.total_projects)}</td>
                <td className="text-end text-success fw-semibold">{formatNumber(modules.project?.completed_or_closed)} {t('সম্পন্ন', 'done')}</td>
                <td className="text-end text-warning">{formatNumber(modules.project?.delayed_count)} {t('বিলম্বিত', 'delayed')}</td>
                <td>{t('মোট বাজেট:', 'Budget:')} {formatBdt(modules.project?.total_approved_budget_bdt)}</td>
              </tr>
              <tr>
                <td className="fw-semibold">{t('দুর্যোগ সাড়াদান (M05)', 'Response Ops (M05)')}</td>
                <td className="text-end">{formatNumber(modules.response?.total_operations)}</td>
                <td className="text-end text-success fw-semibold">{formatNumber(modules.response?.completed_tasks)} / {formatNumber(modules.response?.total_tasks)} {t('কাজ', 'tasks')}</td>
                <td className="text-end text-info">{formatNumber(modules.response?.active_or_ongoing)} {t('চলমান', 'ongoing')}</td>
                <td>{t('মাঠ সিটরেপ:', 'Field SitReps:')} {formatNumber(modules.response?.field_sitreps_count)}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
};

export default ReportingDashboardPage;
