import React, { useEffect, useRef } from 'react';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { useLanguage } from '../../../contexts/LanguageContext';

const BANGLADESH_CENTER = [23.685, 90.3563];

const escapeHtml = (val) =>
  String(val ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#39;');

export const ReportingHeatmap = ({ points = [], height = '400px' }) => {
  const { t } = useLanguage();
  const containerRef = useRef(null);
  const mapRef = useRef(null);
  const layerRef = useRef(null);

  useEffect(() => {
    if (!containerRef.current || mapRef.current) return;

    const map = L.map(containerRef.current, {
      center: BANGLADESH_CENTER,
      zoom: 7,
    });

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      attribution: '&copy; OpenStreetMap contributors',
      maxZoom: 18,
    }).addTo(map);

    layerRef.current = L.featureGroup().addTo(map);
    mapRef.current = map;

    return () => {
      map.remove();
      mapRef.current = null;
      layerRef.current = null;
    };
  }, []);

  useEffect(() => {
    const group = layerRef.current;
    const map = mapRef.current;
    if (!group || !map) return;

    group.clearLayers();
    if (!Array.isArray(points) || points.length === 0) return;

    points.forEach((pt) => {
      if (pt.latitude == null || pt.longitude == null) return;
      const lat = Number(pt.latitude);
      const lng = Number(pt.longitude);
      const intensity = Math.min(1, Math.max(0.15, Number(pt.intensity || 0.3)));
      const radius = 14000 + intensity * 26000;

      L.circle([lat, lng], {
        radius,
        stroke: false,
        fillColor: '#fd7e14',
        fillOpacity: 0.16 * intensity,
      }).addTo(group);

      L.circle([lat, lng], {
        radius: radius * 0.55,
        stroke: false,
        fillColor: '#dc3545',
        fillOpacity: 0.28 * intensity,
      }).addTo(group);

      const marker = L.circleMarker([lat, lng], {
        radius: 7,
        color: '#006a4e',
        fillColor: intensity >= 0.65 ? '#dc3545' : intensity >= 0.35 ? '#fd7e14' : '#198754',
        fillOpacity: 0.9,
        weight: 2,
      }).addTo(group);

      marker.bindPopup(`
        <div style="min-width:200px">
          <div class="fw-bold mb-1">${escapeHtml(t(pt.name_bn, pt.name_en))} (${escapeHtml(pt.tier_level)})</div>
          <div class="small">${escapeHtml(t('দুর্যোগ:', 'Disasters:'))} <strong>${escapeHtml(pt.disasters_count)}</strong></div>
          <div class="small">${escapeHtml(t('ঝুঁকিপূর্ণ পরিবার:', 'Vulnerable HH:'))} <strong>${escapeHtml(pt.vulnerable_households)}</strong></div>
          <div class="small">${escapeHtml(t('ত্রাণ কভারেজ:', 'Relief Coverage:'))} <strong>${escapeHtml(pt.relief_coverage_pct)}%</strong></div>
          <div class="small">${escapeHtml(t('যাচাইকৃত ক্ষতি:', 'Verified Loss:'))} <strong>BDT ${Number(pt.verified_damage_loss_bdt || 0).toLocaleString('en-US')}</strong></div>
        </div>
      `);
    });

    const bounds = group.getBounds();
    if (bounds.isValid()) {
      map.fitBounds(bounds, { padding: [30, 30], maxZoom: 10 });
    }
  }, [points, t]);

  return (
    <div className="position-relative border rounded overflow-hidden">
      <div ref={containerRef} style={{ height, width: '100%' }} />
      <div
        className="position-absolute bottom-0 end-0 m-2 bg-white bg-opacity-90 border rounded px-2 py-1 small shadow-sm"
        style={{ zIndex: 400 }}
      >
        <span className="me-2"><span className="badge bg-danger">&nbsp;</span> {t('উচ্চ তীব্রতা', 'High Impact')}</span>
        <span className="me-2"><span className="badge bg-warning">&nbsp;</span> {t('মধ্যম', 'Moderate')}</span>
        <span><span className="badge bg-success">&nbsp;</span> {t('নিম্ন', 'Low')}</span>
      </div>
    </div>
  );
};

export default ReportingHeatmap;
