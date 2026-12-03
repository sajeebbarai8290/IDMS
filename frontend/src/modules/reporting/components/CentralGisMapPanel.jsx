import React, { useEffect, useMemo, useRef, useState } from 'react';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { Link } from 'react-router-dom';
import { useLanguage } from '../../../contexts/LanguageContext';

const BANGLADESH_CENTER = [23.685, 90.3563];

const escapeHtml = (val) =>
  String(val ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#39;');

export const CentralGisMapPanel = ({
  gisSummary = {},
  height = '380px',
}) => {
  const { t } = useLanguage();
  const containerRef = useRef(null);
  const mapRef = useRef(null);
  const layerGroupRef = useRef(null);

  const [showHeatmap, setShowHeatmap] = useState(true);
  const [showDisasters, setShowDisasters] = useState(true);
  const [showWarehouses, setShowWarehouses] = useState(true);

  const heatmapPoints = useMemo(() => gisSummary?.heatmap_points || [], [gisSummary?.heatmap_points]);
  const disasterMarkers = useMemo(() => gisSummary?.disaster_markers || [], [gisSummary?.disaster_markers]);
  const warehouseMarkers = useMemo(() => gisSummary?.warehouse_markers || [], [gisSummary?.warehouse_markers]);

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

    layerGroupRef.current = L.featureGroup().addTo(map);
    mapRef.current = map;

    return () => {
      map.remove();
      mapRef.current = null;
      layerGroupRef.current = null;
    };
  }, []);

  useEffect(() => {
    const group = layerGroupRef.current;
    const map = mapRef.current;
    if (!group || !map) return;

    group.clearLayers();

    if (showHeatmap) {
      heatmapPoints.forEach((pt) => {
        if (pt.latitude == null || pt.longitude == null) return;
        const lat = Number(pt.latitude);
        const lng = Number(pt.longitude);
        const intensity = Math.min(1, Math.max(0.15, Number(pt.intensity || 0.3)));

        L.circle([lat, lng], {
          radius: 12000 + intensity * 24000,
          stroke: false,
          fillColor: '#fd7e14',
          fillOpacity: 0.18 * intensity,
        }).addTo(group);

        const marker = L.circleMarker([lat, lng], {
          radius: 6,
          color: '#006a4e',
          fillColor: intensity >= 0.65 ? '#dc3545' : intensity >= 0.35 ? '#fd7e14' : '#198754',
          fillOpacity: 0.85,
          weight: 1.5,
        }).addTo(group);

        marker.bindPopup(`
          <div style="min-width:190px">
            <div class="fw-bold mb-1">${escapeHtml(t(pt.name_bn, pt.name_en))} (${escapeHtml(pt.tier_level)})</div>
            <div class="small">${escapeHtml(t('দুর্যোগ:', 'Disasters:'))} <strong>${escapeHtml(pt.disasters_count)}</strong></div>
            <div class="small">${escapeHtml(t('ঝুঁকিপূর্ণ পরিবার:', 'Vulnerable HH:'))} <strong>${escapeHtml(pt.vulnerable_households)}</strong></div>
            <div class="small">${escapeHtml(t('ত্রাণ কভারেজ:', 'Relief Coverage:'))} <strong>${escapeHtml(pt.relief_coverage_pct)}%</strong></div>
          </div>
        `);
      });
    }

    if (showDisasters) {
      disasterMarkers.forEach((d) => {
        if (d.latitude == null || d.longitude == null) return;
        const marker = L.circleMarker([Number(d.latitude), Number(d.longitude)], {
          radius: 9,
          color: '#7f1d1d',
          fillColor: '#dc2626',
          fillOpacity: 0.9,
          weight: 2,
        }).addTo(group);

        marker.bindPopup(`
          <div style="min-width:200px">
            <div class="fw-bold text-danger mb-1">${escapeHtml(t(d.name_bn, d.name_en))}</div>
            <div class="small">${escapeHtml(t('কোড:', 'Code:'))} <strong>${escapeHtml(d.disaster_code)}</strong></div>
            <div class="small">${escapeHtml(t('তীব্রতা:', 'Severity:'))} <strong>${escapeHtml(d.severity_level)}</strong></div>
            <div class="small">${escapeHtml(t('পর্যায়:', 'Phase:'))} <strong>${escapeHtml(d.lifecycle_phase)}</strong></div>
          </div>
        `);
      });
    }

    if (showWarehouses) {
      warehouseMarkers.forEach((w) => {
        if (w.latitude == null || w.longitude == null) return;
        const marker = L.circleMarker([Number(w.latitude), Number(w.longitude)], {
          radius: 7,
          color: '#0c4a6e',
          fillColor: '#0284c7',
          fillOpacity: 0.9,
          weight: 2,
        }).addTo(group);

        marker.bindPopup(`
          <div style="min-width:190px">
            <div class="fw-bold text-primary mb-1">${escapeHtml(t(w.name_bn, w.name_en))}</div>
            <div class="small">${escapeHtml(t('গুদাম কোড:', 'Code:'))} <strong>${escapeHtml(w.warehouse_code)}</strong></div>
            <div class="small">${escapeHtml(t('স্তর:', 'Tier:'))} <strong>${escapeHtml(w.tier)}</strong></div>
            <div class="small">${escapeHtml(t('ক্ষমতা:', 'Capacity:'))} <strong>${escapeHtml(w.capacity_mt)} MT</strong></div>
          </div>
        `);
      });
    }

    const bounds = group.getBounds();
    if (bounds.isValid()) {
      map.fitBounds(bounds, { padding: [28, 28], maxZoom: 10 });
    }
  }, [heatmapPoints, disasterMarkers, warehouseMarkers, showHeatmap, showDisasters, showWarehouses, t]);

  return (
    <div className="card border-0 shadow-sm h-100">
      <div className="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span className="fw-semibold">
          <i className="bi bi-geo-alt-fill text-danger me-2"></i>
          {t('জিআইএস পরিস্থিতি ও সম্পদ মানচিত্র', 'GIS Situational & Resource Map')}
        </span>

        <div className="d-flex flex-wrap align-items-center gap-2 small">
          <label className="form-check form-check-inline mb-0">
            <input type="checkbox" className="form-check-input" checked={showHeatmap} onChange={(e) => setShowHeatmap(e.target.checked)} />
            <span className="form-check-label">{t('প্রভাব হিটম্যাপ', 'Impact')} ({heatmapPoints.length})</span>
          </label>
          <label className="form-check form-check-inline mb-0">
            <input type="checkbox" className="form-check-input" checked={showDisasters} onChange={(e) => setShowDisasters(e.target.checked)} />
            <span className="form-check-label">{t('দুর্যোগ', 'Disasters')} ({disasterMarkers.length})</span>
          </label>
          <label className="form-check form-check-inline mb-0">
            <input type="checkbox" className="form-check-input" checked={showWarehouses} onChange={(e) => setShowWarehouses(e.target.checked)} />
            <span className="form-check-label">{t('গুদাম', 'Warehouses')} ({warehouseMarkers.length})</span>
          </label>
          <Link to="/gis/command-center" className="btn btn-xs btn-outline-primary py-0 px-2">
            <i className="bi bi-arrows-fullscreen me-1"></i>
            {t('পূর্ণ জিআইএস', 'Full GIS')}
          </Link>
        </div>
      </div>

      <div className="position-relative">
        <div ref={containerRef} style={{ height, width: '100%' }} />
        <div
          className="position-absolute bottom-0 end-0 m-2 bg-white bg-opacity-90 border rounded px-2 py-1 small shadow-sm"
          style={{ zIndex: 400 }}
        >
          <span className="me-2"><span className="badge bg-danger">&nbsp;</span> {t('সক্রিয় দুর্যোগ', 'Disaster')}</span>
          <span className="me-2"><span className="badge bg-info">&nbsp;</span> {t('গুদাম', 'Warehouse')}</span>
          <span><span className="badge bg-warning">&nbsp;</span> {t('ঝুঁকি কেন্দ্র', 'Impact Zone')}</span>
        </div>
      </div>
    </div>
  );
};

export default CentralGisMapPanel;
