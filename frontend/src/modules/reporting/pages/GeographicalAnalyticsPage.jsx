import React, { useState } from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import reportingApi from '../../../api/reportingApi';
import { useAuth } from '../../../hooks/useAuth';
import { useLanguage } from '../../../contexts/LanguageContext';
import Loader from '../../../components/common/Loader';
import AlertBanner from '../../../components/common/AlertBanner';
import ReportingFilterBar from '../components/ReportingFilterBar';
import ReportingHeatmap from '../components/ReportingHeatmap';
import { CompletenessBanner, HorizontalBarChart, ReportMetadataBar } from '../components/AnalyticsCharts';
import {
  canExportAnalytics,
  formatBdt,
  formatNumber,
  formatReportingApiError,
  triggerBlobDownload,
} from '../utils/reportingPermissions';

const TIERS = [
  { code: 'DIVISION', bn: 'বিভাগ', en: 'Division' },
  { code: 'DISTRICT', bn: 'জেলা', en: 'District' },
  { code: 'UPAZILA', bn: 'উপজেলা', en: 'Upazila' },
  { code: 'UNION', bn: 'ইউনিয়ন', en: 'Union' },
];

export const GeographicalAnalyticsPage = () => {
  const { user } = useAuth();
  const { t } = useLanguage();
  const [tierLevel, setTierLevel] = useState('DISTRICT');
  const [filters, setFilters] = useState({});
  const [feedback, setFeedback] = useState(null);

  const cleanParams = {
    tier_level: tierLevel,
    ...Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== '' && v != null)),
  };

  const { data: lookupsRes } = useQuery({
    queryKey: ['reporting', 'lookups'],
    queryFn: () => reportingApi.getLookups(),
  });

  const { data: geoRes, isLoading, error } = useQuery({
    queryKey: ['reporting', 'geographical', cleanParams],
    queryFn: () => reportingApi.getGeographical(cleanParams),
  });

  const exportMutation = useMutation({
    mutationFn: async (format) => {
      const res = await reportingApi.createExport({
        report_type: 'GEOGRAPHICAL_COVERAGE',
        format,
        filters: cleanParams,
      });
      const exp = res?.data;
      if (exp?.status === 'COMPLETED' && exp?.id) {
        const dl = await reportingApi.downloadExport(exp.id);
        triggerBlobDownload(dl, exp.file_name || `geo-analytics.${format.toLowerCase()}`);
      }
      return exp;
    },
    onSuccess: (exp) => {
      setFeedback({
        variant: 'success',
        message: t(`ভৌগোলিক প্রতিবেদন (${exp?.format}) ডাউনলোড হয়েছে।`, `Geographical report (${exp?.format}) exported.`),
      });
    },
    onError: (err) => {
      setFeedback({ variant: 'danger', message: formatReportingApiError(err, t('এক্সপোর্ট ব্যর্থ।', 'Export failed.')) });
    },
  });

  if (isLoading) return <Loader message="ভৌগোলিক বিশ্লেষণ লোড হচ্ছে..." messageEn="Loading geographical analytics..." />;

  const data = geoRes?.data || {};
  const rows = data.rows || [];
  const heatmapPoints = data.heatmap_points || [];
  const totals = data.totals || {};
  const metadata = data.metadata || null;

  const topLossBars = [...rows]
    .sort((a, b) => Number(b.verified_damage_loss_bdt) - Number(a.verified_damage_loss_bdt))
    .slice(0, 8)
    .map((r) => ({ label: t(r.name_bn, r.name_en), value: Number(r.verified_damage_loss_bdt), color: '#dc3545' }));

  const topReliefBars = [...rows]
    .sort((a, b) => Number(b.relief_qty_distributed) - Number(a.relief_qty_distributed))
    .slice(0, 8)
    .map((r) => ({ label: t(r.name_bn, r.name_en), value: Number(r.relief_qty_distributed), color: '#198754' }));

  return (
    <div className="container-fluid py-3">
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
          <h4 className="fw-bold mb-1">
            <i className="bi bi-geo-alt-fill text-primary me-2"></i>
            {t('ভৌগোলিক বিশ্লেষণ ও হিটম্যাপ (M15)', 'Geographical Analytics & Heatmaps (M15)')}
          </h4>
          <p className="text-muted small mb-0">
            {t(
              'বিভাগ, জেলা, উপজেলা ও ইউনিয়ন-ভিত্তিক দুর্যোগ প্রভাব, ত্রাণ কভারেজ এবং ঝুঁকিপূর্ণ উপকারভোগী বণ্টন',
              'Division, District, Upazila, and Union-wise disaster impact, relief coverage, and vulnerable beneficiary distribution'
            )}
          </p>
        </div>

        <div className="d-flex flex-wrap gap-2 align-items-center">
          <div className="btn-group btn-group-sm">
            {TIERS.map((tier) => (
              <button
                key={tier.code}
                type="button"
                className={`btn ${tierLevel === tier.code ? 'btn-primary' : 'btn-outline-primary'}`}
                onClick={() => setTierLevel(tier.code)}
              >
                {t(tier.bn, tier.en)}
              </button>
            ))}
          </div>

          {canExportAnalytics(user) && (
            <div className="btn-group btn-group-sm">
              <button type="button" className="btn btn-outline-success" onClick={() => exportMutation.mutate('XLSX')}>Excel</button>
              <button type="button" className="btn btn-outline-success" onClick={() => exportMutation.mutate('CSV')}>CSV</button>
              <button type="button" className="btn btn-outline-success" onClick={() => exportMutation.mutate('PDF')}>PDF</button>
            </div>
          )}
        </div>
      </div>

      <ReportingFilterBar filters={filters} onChange={setFilters} onReset={() => setFilters({})} lookups={lookupsRes?.data || {}} compact />

      {error && <AlertBanner variant="danger" message={formatReportingApiError(error)} />}
      {feedback && <AlertBanner variant={feedback.variant} message={feedback.message} onClose={() => setFeedback(null)} />}

      <ReportMetadataBar metadata={metadata} />
      <CompletenessBanner notices={metadata?.completeness_notices || []} />

      <div className="row g-3 mb-3">
        <div className="col-6 col-md-3">
          <div className="card border-0 shadow-sm p-3">
            <div className="small text-muted">{t('প্রশাসনিক ইউনিট', 'Administrative Units')}</div>
            <div className="fs-4 fw-bold text-primary">{formatNumber(totals.units_count)}</div>
          </div>
        </div>
        <div className="col-6 col-md-3">
          <div className="card border-0 shadow-sm p-3">
            <div className="small text-muted">{t('ঝুঁকিপূর্ণ পরিবার', 'Vulnerable Households')}</div>
            <div className="fs-4 fw-bold text-warning">{formatNumber(totals.vulnerable_households)}</div>
          </div>
        </div>
        <div className="col-6 col-md-3">
          <div className="card border-0 shadow-sm p-3">
            <div className="small text-muted">{t('বিতরণকৃত ত্রাণ', 'Relief Distributed')}</div>
            <div className="fs-4 fw-bold text-success">{formatNumber(totals.relief_qty_distributed)}</div>
          </div>
        </div>
        <div className="col-6 col-md-3">
          <div className="card border-0 shadow-sm p-3">
            <div className="small text-muted">{t('যাচাইকৃত আর্থিক ক্ষতি', 'Verified Damage Loss')}</div>
            <div className="fs-5 fw-bold text-danger">{formatBdt(totals.verified_damage_loss_bdt)}</div>
          </div>
        </div>
      </div>

      <div className="row g-3 mb-4">
        <div className="col-lg-7">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-header bg-white fw-semibold">
              <i className="bi bi-fire text-danger me-2"></i>
              {t('ভৌগোলিক প্রভাব ও ঝুঁকি হিটম্যাপ', 'Geographic Impact & Vulnerability Heatmap')}
            </div>
            <div className="card-body">
              <ReportingHeatmap points={heatmapPoints} height="390px" />
            </div>
          </div>
        </div>

        <div className="col-lg-5 d-flex flex-column gap-3">
          <div className="card border-0 shadow-sm">
            <div className="card-header bg-white fw-semibold">
              {t('শীর্ষ ক্ষতিগ্রস্ত এলাকা (যাচাইকৃত)', 'Top Impacted Areas (Verified Loss BDT)')}
            </div>
            <div className="card-body">
              <HorizontalBarChart items={topLossBars} unit="BDT" />
            </div>
          </div>

          <div className="card border-0 shadow-sm">
            <div className="card-header bg-white fw-semibold">
              {t('শীর্ষ ত্রাণ কভারেজ এলাকা', 'Top Relief Distribution by Location')}
            </div>
            <div className="card-body">
              <HorizontalBarChart items={topReliefBars} />
            </div>
          </div>
        </div>
      </div>

      <div className="card border-0 shadow-sm">
        <div className="card-header bg-white fw-semibold">
          {t('এলাকা-ভিত্তিক বিস্তারিত সারণি', 'Location-wise Analytical Matrix')} ({tierLevel})
        </div>
        <div className="table-responsive">
          <table className="table table-hover align-middle mb-0 small">
            <thead className="table-light">
              <tr>
                <th>{t('এলাকা', 'Unit')}</th>
                <th className="text-end">{t('দুর্যোগ', 'Disasters')}</th>
                <th className="text-end">{t('মোট / অনুমোদিত পরিবার', 'Total / Approved HH')}</th>
                <th className="text-end">{t('ঝুঁকিপূর্ণ পরিবার', 'Vulnerable HH')}</th>
                <th className="text-end">{t('বরাদ্দ / বিতরণ ত্রাণ', 'Alloc / Dist Qty')}</th>
                <th className="text-end">{t('কভারেজ %', 'Coverage %')}</th>
                <th className="text-end">{t('যাচাইকৃত ক্ষতি', 'Verified Loss (BDT)')}</th>
                <th className="text-end">{t('গুদাম / প্রকল্প', 'WH / Projects')}</th>
              </tr>
            </thead>
            <tbody>
              {rows.map((r) => (
                <tr key={r.administrative_unit_id}>
                  <td>
                    <div className="fw-semibold">{t(r.name_bn, r.name_en)}</div>
                    <div className="text-muted" style={{ fontSize: '0.75rem' }}>{r.code} • {r.tier_level}</div>
                  </td>
                  <td className="text-end">{formatNumber(r.disasters_count)}</td>
                  <td className="text-end">{formatNumber(r.households_total)} / <strong className="text-success">{formatNumber(r.households_approved)}</strong></td>
                  <td className="text-end">{formatNumber(r.vulnerable_households)}</td>
                  <td className="text-end">{formatNumber(r.relief_qty_allocated)} / <strong>{formatNumber(r.relief_qty_distributed)}</strong></td>
                  <td className="text-end"><span className="badge bg-success-subtle text-success">{r.relief_coverage_pct}%</span></td>
                  <td className="text-end text-danger fw-semibold">{formatBdt(r.verified_damage_loss_bdt)}</td>
                  <td className="text-end">{formatNumber(r.warehouses_count)} / {formatNumber(r.projects_count)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
};

export default GeographicalAnalyticsPage;
