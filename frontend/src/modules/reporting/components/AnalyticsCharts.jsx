import React from 'react';
import { useLanguage } from '../../../contexts/LanguageContext';

export const HorizontalBarChart = ({ items = [], valueKey = 'value', labelKey = 'label', color = '#006a4e', unit = '' }) => {
  const { t } = useLanguage();

  if (!items || items.length === 0) {
    return <div className="text-muted small py-3 text-center">{t('চার্টের জন্য কোনো তথ্য নেই।', 'No data available for chart.')}</div>;
  }

  const maxVal = Math.max(1, ...items.map((item) => Number(item[valueKey] || 0)));

  return (
    <div className="d-flex flex-column gap-2">
      {items.map((item, idx) => {
        const val = Number(item[valueKey] || 0);
        const pct = Math.min(100, Math.round((val / maxVal) * 100));
        return (
          <div key={item.id || item[labelKey] || idx}>
            <div className="d-flex justify-content-between small mb-1">
              <span className="fw-semibold text-truncate" style={{ maxWidth: '68%' }}>
                {item[labelKey]}
              </span>
              <span className="text-muted">
                {val.toLocaleString('en-US')} {unit}
              </span>
            </div>
            <div className="progress" style={{ height: '10px', backgroundColor: '#eef2f5' }}>
              <div
                className="progress-bar"
                role="progressbar"
                style={{ width: `${Math.max(val > 0 ? 4 : 0, pct)}%`, backgroundColor: item.color || color }}
                aria-valuenow={val}
                aria-valuemin="0"
                aria-valuemax={maxVal}
              />
            </div>
          </div>
        );
      })}
    </div>
  );
};

export const TrendLineChart = ({ series = [], valueKey = 'vouchers_issued', labelKey = 'period_label', color = '#0d6efd', title = '' }) => {
  const { t } = useLanguage();

  if (!series || series.length === 0) {
    return <div className="text-muted small py-3 text-center">{t('সময়ভিত্তিক ধারা নেই।', 'No time-series points available.')}</div>;
  }

  const width = 620;
  const height = 210;
  const padX = 40;
  const padY = 24;
  const plotW = width - padX * 2;
  const plotH = height - padY * 2;

  const values = series.map((s) => Number(s[valueKey] || 0));
  const maxVal = Math.max(1, ...values);
  const stepX = series.length > 1 ? plotW / (series.length - 1) : 0;

  const points = series.map((s, idx) => {
    const x = series.length === 1 ? padX + plotW / 2 : padX + idx * stepX;
    const y = padY + plotH - (Number(s[valueKey] || 0) / maxVal) * plotH;
    return { x, y, val: Number(s[valueKey] || 0), label: s[labelKey] };
  });

  const polylinePoints = points.map((p) => `${p.x},${p.y}`).join(' ');
  const areaPoints = `${points[0].x},${padY + plotH} ${polylinePoints} ${points[points.length - 1].x},${padY + plotH}`;

  return (
    <div>
      {title && <div className="small fw-semibold text-muted mb-2">{title}</div>}
      <svg viewBox={`0 0 ${width} ${height}`} className="w-100" style={{ maxHeight: '220px' }}>
        <line x1={padX} y1={padY} x2={padX} y2={padY + plotH} stroke="#dee2e6" strokeWidth="1" />
        <line x1={padX} y1={padY + plotH} x2={padX + plotW} y2={padY + plotH} stroke="#dee2e6" strokeWidth="1" />
        <polygon points={areaPoints} fill={color} fillOpacity="0.12" />
        {points.length > 1 && (
          <polyline fill="none" stroke={color} strokeWidth="2.5" points={polylinePoints} />
        )}
        {points.map((p, idx) => (
          <g key={idx}>
            <circle cx={p.x} cy={p.y} r="4.2" fill="#ffffff" stroke={color} strokeWidth="2.2">
              <title>{`${p.label}: ${p.val.toLocaleString('en-US')}`}</title>
            </circle>
            {(series.length <= 10 || idx % 2 === 0 || idx === series.length - 1) && (
              <text x={p.x} y={height - 5} textAnchor="middle" fontSize="9.5" fill="#6c757d">
                {p.label}
              </text>
            )}
          </g>
        ))}
        <text x={padX - 6} y={padY + 6} textAnchor="end" fontSize="9.5" fill="#6c757d">
          {maxVal.toLocaleString('en-US')}
        </text>
        <text x={padX - 6} y={padY + plotH} textAnchor="end" fontSize="9.5" fill="#6c757d">
          0
        </text>
      </svg>
    </div>
  );
};

export const CompletenessBanner = ({ notices = [] }) => {
  const { t } = useLanguage();
  if (!notices || notices.length === 0) return null;

  return (
    <div className="alert alert-warning border-start border-4 border-warning shadow-sm mb-3" role="alert">
      <div className="fw-bold mb-1">
        <i className="bi bi-exclamation-triangle-fill me-2"></i>
        {t('তথ্যের পূর্ণতা ও যাচাই সতর্কতা (Data Accuracy & Completeness)', 'Data Accuracy & Completeness Notices')}
      </div>
      <ul className="mb-0 small ps-3">
        {notices.map((n, idx) => (
          <li key={n.code || idx}>
            <strong>[{n.code}]</strong> {t(n.message_bn || n.message_en, n.message_en)}
          </li>
        ))}
      </ul>
    </div>
  );
};

export const ReportMetadataBar = ({ metadata }) => {
  const { t } = useLanguage();
  if (!metadata) return null;

  const filterCount = Object.keys(metadata.applied_filters || {}).length;

  return (
    <div className="card border-0 bg-light shadow-sm mb-3">
      <div className="card-body py-2 px-3 small">
        <div className="d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div>
            <span className="fw-semibold text-secondary me-2">
              <i className="bi bi-clock-history me-1"></i>
              {t('তৈরির সময়:', 'Generated At:')}
            </span>
            <span>{metadata.generated_at ? new Date(metadata.generated_at).toLocaleString() : 'N/A'}</span>
            <span className="mx-2 text-muted">|</span>
            <span className="fw-semibold text-secondary me-1">
              <i className="bi bi-diagram-3 me-1"></i>
              {t('অধিক্ষেত্র:', 'Scope:')}
            </span>
            <span className="badge bg-success-subtle text-success border border-success-subtle">
              {t(metadata.scope?.name_bn, metadata.scope?.name_en)} ({metadata.scope?.tier_level || 'NATIONAL'})
            </span>
            {metadata.scope?.is_external_partner_anonymized && (
              <span className="badge bg-info text-dark ms-2">
                {t('বেনামী/সমন্বিত মোড', 'Anonymized Partner Mode')}
              </span>
            )}
          </div>
          <div className="text-muted">
            <span className="me-3">
              <i className="bi bi-funnel me-1"></i>
              {t('সক্রিয় ফিল্টার:', 'Active Filters:')} <strong>{filterCount}</strong>
            </span>
            <span>
              <i className="bi bi-database me-1"></i>
              {t('উৎস:', 'Sources:')} <strong>{(metadata.data_sources || []).length}</strong>
            </span>
          </div>
        </div>
        {metadata.methodology_notes && (
          <div className="text-muted mt-1" style={{ fontSize: '0.78rem' }}>
            <i className="bi bi-info-circle me-1"></i>
            {metadata.methodology_notes}
          </div>
        )}
      </div>
    </div>
  );
};

export const KpiMetricCard = ({
  title,
  value,
  subValue = '',
  subtitle = '',
  icon = 'bi-bar-chart',
  tone = 'primary',
}) => (
  <div className={`card border-0 shadow-sm h-100 border-start border-4 border-${tone}`}>
    <div className="card-body py-3">
      <div className="d-flex justify-content-between align-items-start gap-2">
        <div>
          <div className="small text-muted fw-semibold">{title}</div>
          <div className={`fs-4 fw-bold text-${tone} my-1`}>
            {value}
            {subValue && <span className="fs-6 text-muted fw-normal ms-1">{subValue}</span>}
          </div>
          {subtitle && <div className="text-muted" style={{ fontSize: '0.78rem' }}>{subtitle}</div>}
        </div>
        <div className={`p-2 rounded-circle bg-${tone} bg-opacity-10 text-${tone}`}>
          <i className={`bi ${icon} fs-5`}></i>
        </div>
      </div>
    </div>
  </div>
);

export const DonutBreakdownChart = ({ segments = [], centerLabel = '', centerValue = '' }) => {
  const { t } = useLanguage();
  const valid = (segments || []).filter((s) => Number(s.value || 0) > 0);
  const total = valid.reduce((acc, s) => acc + Number(s.value || 0), 0);

  if (total === 0) {
    return <div className="text-muted small py-3 text-center">{t('বণ্টন তথ্য উপলব্ধ নেই।', 'No breakdown data available.')}</div>;
  }

  const radius = 44;
  const circumference = 2 * Math.PI * radius;
  let cumulative = 0;

  return (
    <div className="d-flex flex-column flex-sm-row align-items-center gap-3">
      <div className="position-relative" style={{ width: '124px', height: '124px', flexShrink: 0 }}>
        <svg viewBox="0 0 120 120" className="w-100 h-100">
          <circle cx="60" cy="60" r={radius} fill="none" stroke="#e9ecef" strokeWidth="14" />
          {valid.map((seg, idx) => {
            const val = Number(seg.value || 0);
            const len = (val / total) * circumference;
            const offset = -cumulative;
            cumulative += len;
            return (
              <circle
                key={seg.label || idx}
                cx="60"
                cy="60"
                r={radius}
                fill="none"
                stroke={seg.color || '#006a4e'}
                strokeWidth="14"
                strokeDasharray={`${len} ${circumference - len}`}
                strokeDashoffset={offset}
                transform="rotate(-90 60 60)"
              >
                <title>{`${seg.label}: ${val.toLocaleString('en-US')}`}</title>
              </circle>
            );
          })}
        </svg>
        {(centerValue !== '' || centerLabel !== '') && (
          <div className="position-absolute top-50 start-50 translate-middle text-center">
            <div className="fw-bold small lh-1">{centerValue}</div>
            {centerLabel && <div className="text-muted" style={{ fontSize: '0.65rem' }}>{centerLabel}</div>}
          </div>
        )}
      </div>

      <div className="flex-grow-1 w-100 d-flex flex-column gap-1 small">
        {segments.map((seg, idx) => {
          const val = Number(seg.value || 0);
          const pct = total > 0 ? Math.round((val / total) * 100) : 0;
          return (
            <div key={seg.label || idx} className="d-flex justify-content-between align-items-center">
              <span className="d-inline-flex align-items-center gap-2 text-truncate">
                <span
                  className="d-inline-block rounded-circle"
                  style={{ width: '10px', height: '10px', backgroundColor: seg.color || '#006a4e', flexShrink: 0 }}
                />
                <span>{seg.label}</span>
              </span>
              <span className="fw-semibold text-nowrap">
                {val.toLocaleString('en-US')} <span className="text-muted fw-normal">({pct}%)</span>
              </span>
            </div>
          );
        })}
      </div>
    </div>
  );
};

export const PaginationBar = ({ pagination, onPageChange }) => {
  const { t } = useLanguage();
  if (!pagination || pagination.last_page <= 1) return null;

  return (
    <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 px-3 py-2 border-top bg-light small">
      <span className="text-muted">
        {t('মোট রেকর্ড:', 'Total:')} <strong>{Number(pagination.total || 0).toLocaleString('en-US')}</strong>
      </span>
      <div className="btn-group btn-group-sm">
        <button
          type="button"
          className="btn btn-outline-secondary"
          disabled={pagination.current_page <= 1}
          onClick={() => onPageChange(pagination.current_page - 1)}
        >
          {t('পূর্ববর্তী', 'Prev')}
        </button>
        <span className="btn btn-light disabled">
          {pagination.current_page} / {pagination.last_page}
        </span>
        <button
          type="button"
          className="btn btn-outline-secondary"
          disabled={pagination.current_page >= pagination.last_page}
          onClick={() => onPageChange(pagination.current_page + 1)}
        >
          {t('পরবর্তী', 'Next')}
        </button>
      </div>
    </div>
  );
};
