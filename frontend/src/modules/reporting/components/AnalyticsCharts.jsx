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
