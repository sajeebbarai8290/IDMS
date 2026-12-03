import React, { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import reportingApi from '../../../api/reportingApi';
import { useLanguage } from '../../../contexts/LanguageContext';
import Loader from '../../../components/common/Loader';
import AlertBanner from '../../../components/common/AlertBanner';
import ReportingFilterBar from '../components/ReportingFilterBar';
import { ReportMetadataBar, TrendLineChart } from '../components/AnalyticsCharts';
import { formatBdt, formatNumber, formatReportingApiError } from '../utils/reportingPermissions';

const GRANULARITIES = [
  { code: 'DAILY', bn: 'দৈনিক', en: 'Daily' },
  { code: 'WEEKLY', bn: 'সাপ্তাহিক', en: 'Weekly' },
  { code: 'MONTHLY', bn: 'মাসিক', en: 'Monthly' },
  { code: 'QUARTERLY', bn: 'ত্রৈমাসিক', en: 'Quarterly' },
  { code: 'ANNUAL', bn: 'বার্ষিক', en: 'Annual' },
  { code: 'CUSTOM', bn: 'কাস্টম', en: 'Custom' },
];

export const TimeAnalyticsPage = () => {
  const { t } = useLanguage();
  const [granularity, setGranularity] = useState('MONTHLY');
  const [filters, setFilters] = useState({});

  const cleanParams = {
    time_granularity: granularity,
    ...Object.fromEntries(Object.entries(filters).filter(([, v]) => v !== '' && v != null)),
  };

  const { data: lookupsRes } = useQuery({
    queryKey: ['reporting', 'lookups'],
    queryFn: () => reportingApi.getLookups(),
  });

  const { data: timeRes, isLoading, error } = useQuery({
    queryKey: ['reporting', 'timeSeries', cleanParams],
    queryFn: () => reportingApi.getTimeSeries(cleanParams),
  });

  if (isLoading) return <Loader message="সময়ভিত্তিক বিশ্লেষণ লোড হচ্ছে..." messageEn="Loading time-based analytics..." />;

  const data = timeRes?.data || {};
  const series = data.series || [];
  const comparisons = data.historical_comparison || {};
  const metadata = data.metadata || null;

  const comparisonCards = [
    { key: 'disasters_count', label: t('দুর্যোগ ঘোষণা', 'Disasters Declared') },
    { key: 'households_registered', label: t('নিবন্ধিত পরিবার', 'Households Enrolled') },
    { key: 'vouchers_issued', label: t('বিতরণ ভাউচার', 'Vouchers Issued') },
    { key: 'relief_qty_distributed', label: t('ত্রাণ বিতরণ পরিমাণ', 'Relief Qty Distributed') },
    { key: 'verified_damage_assessments', label: t('যাচাইকৃত ডি-ফর্ম', 'Verified D-Forms') },
    { key: 'verified_damage_loss_bdt', label: t('যাচাইকৃত আর্থিক ক্ষতি', 'Verified Loss (BDT)'), isBdt: true },
  ];

  return (
    <div className="container-fluid py-3">
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
          <h4 className="fw-bold mb-1">
            <i className="bi bi-calendar3-range-fill text-info me-2"></i>
            {t('সময়ভিত্তিক বিশ্লেষণ ও ঐতিহাসিক তুলনা (M15)', 'Time-Based Analytics & Historical Comparisons (M15)')}
          </h4>
          <p className="text-muted small mb-0">
            {t(
              'দৈনিক, সাপ্তাহিক, মাসিক, ত্রৈমাসিক, বার্ষিক ও কাস্টম সময়সীমায় প্রবণতা ও পূর্ববর্তী সময়ের সাথে তুলনা',
              'Daily, weekly, monthly, quarterly, annual, and custom range trend analysis with period-over-period comparisons'
            )}
          </p>
        </div>

        <div className="btn-group btn-group-sm">
          {GRANULARITIES.map((g) => (
            <button
              key={g.code}
              type="button"
              className={`btn ${granularity === g.code ? 'btn-info text-white' : 'btn-outline-info'}`}
              onClick={() => setGranularity(g.code)}
            >
              {t(g.bn, g.en)}
            </button>
          ))}
        </div>
      </div>

      <ReportingFilterBar filters={filters} onChange={setFilters} onReset={() => setFilters({})} lookups={lookupsRes?.data || {}} compact />

      {error && <AlertBanner variant="danger" message={formatReportingApiError(error)} />}
      <ReportMetadataBar metadata={metadata} />

      <div className="alert alert-light border shadow-sm small mb-3">
        <strong>{t('তুলনামূলক সময়কাল:', 'Comparison Windows:')}</strong>{' '}
        {t('বর্তমান:', 'Current:')} <code>{data.current_period?.from}</code> &rarr; <code>{data.current_period?.to}</code>{' '}
        <span className="mx-2 text-muted">vs</span>
        {t('পূর্ববর্তী সমতুল্য:', 'Previous Equivalent:')} <code>{data.previous_period?.from}</code> &rarr; <code>{data.previous_period?.to}</code>
      </div>

      {/* Historical Comparison Cards */}
      <div className="row g-3 mb-4">
        {comparisonCards.map((card) => {
          const stat = comparisons[card.key] || { current: 0, previous: 0, delta: 0, pct_change: 0 };
          const positive = Number(stat.delta) >= 0;
          return (
            <div key={card.key} className="col-6 col-md-4 col-xl-2">
              <div className="card border-0 shadow-sm h-100">
                <div className="card-body">
                  <div className="small text-muted">{card.label}</div>
                  <div className="fs-5 fw-bold my-1">
                    {card.isBdt ? formatBdt(stat.current) : formatNumber(stat.current)}
                  </div>
                  <div className="small">
                    <span className={`badge ${positive ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger'}`}>
                      {positive ? '+' : ''}{stat.pct_change}%
                    </span>{' '}
                    <span className="text-muted">({t('পূর্ব:', 'Prev:')} {card.isBdt ? formatBdt(stat.previous) : formatNumber(stat.previous)})</span>
                  </div>
                </div>
              </div>
            </div>
          );
        })}
      </div>

      {/* Trend Charts */}
      <div className="row g-3 mb-4">
        <div className="col-lg-6">
          <div className="card border-0 shadow-sm">
            <div className="card-header bg-white fw-semibold">{t('ত্রাণ বিতরণ ভাউচার ধারা', 'Relief Distribution Vouchers Trend')}</div>
            <div className="card-body">
              <TrendLineChart series={series} valueKey="vouchers_issued" color="#198754" />
            </div>
          </div>
        </div>
        <div className="col-lg-6">
          <div className="card border-0 shadow-sm">
            <div className="card-header bg-white fw-semibold">{t('যাচাইকৃত আর্থিক ক্ষতি ধারা (BDT)', 'Verified Damage Loss Trend (BDT)')}</div>
            <div className="card-body">
              <TrendLineChart series={series} valueKey="verified_damage_loss_bdt" color="#dc3545" />
            </div>
          </div>
        </div>
      </div>

      {/* Time-Series Table */}
      <div className="card border-0 shadow-sm">
        <div className="card-header bg-white fw-semibold">{t('সময়ভিত্তিক পরিসংখ্যান সারণি', 'Periodic Statistical Breakdown')}</div>
        <div className="table-responsive">
          <table className="table table-hover align-middle mb-0 small">
            <thead className="table-light">
              <tr>
                <th>{t('সময়কাল', 'Period')}</th>
                <th className="text-end">{t('দুর্যোগ', 'Disasters')}</th>
                <th className="text-end">{t('পরিবার', 'Households')}</th>
                <th className="text-end">{t('ভাউচার', 'Vouchers')}</th>
                <th className="text-end">{t('ত্রাণ পরিমাণ', 'Relief Qty')}</th>
                <th className="text-end">{t('যাচাইকৃত ডি-ফর্ম', 'Verified D-Forms')}</th>
                <th className="text-end">{t('যাচাইকৃত ক্ষতি', 'Verified Loss (BDT)')}</th>
                <th className="text-end">{t('প্রকল্প / অভিযান', 'Projects / Ops')}</th>
              </tr>
            </thead>
            <tbody>
              {series.map((row) => (
                <tr key={row.period_label}>
                  <td className="fw-semibold">{row.period_label}</td>
                  <td className="text-end">{formatNumber(row.disasters_count)}</td>
                  <td className="text-end">{formatNumber(row.households_registered)}</td>
                  <td className="text-end">{formatNumber(row.vouchers_issued)}</td>
                  <td className="text-end">{formatNumber(row.relief_qty_distributed)}</td>
                  <td className="text-end">{formatNumber(row.verified_damage_assessments)}</td>
                  <td className="text-end text-danger">{formatBdt(row.verified_damage_loss_bdt)}</td>
                  <td className="text-end">{formatNumber(row.projects_started)} / {formatNumber(row.response_operations_started)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
};

export default TimeAnalyticsPage;
