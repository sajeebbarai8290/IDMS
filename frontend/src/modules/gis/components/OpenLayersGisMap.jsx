import React, { useEffect, useRef, useState } from 'react';
import Map from 'ol/Map';
import View from 'ol/View';
import TileLayer from 'ol/layer/Tile';
import VectorLayer from 'ol/layer/Vector';
import HeatmapLayer from 'ol/layer/Heatmap';
import OSM from 'ol/source/OSM';
import XYZ from 'ol/source/XYZ';
import TileWMS from 'ol/source/TileWMS';
import VectorSource from 'ol/source/Vector';
import Cluster from 'ol/source/Cluster';
import GeoJSON from 'ol/format/GeoJSON';
import { fromLonLat, toLonLat, transformExtent } from 'ol/proj';
import { Circle as CircleStyle, Fill, Stroke, Style, Text } from 'ol/style';
import Draw from 'ol/interaction/Draw';
import { getArea, getLength } from 'ol/sphere';
import Feature from 'ol/Feature';
import Point from 'ol/geom/Point';
import apiClient from '../../../api/axiosClient';
import { ENDPOINTS } from '../../../api/endpoints';
import 'ol/ol.css';

const normalizeWmsProxyPath = (rawUrl) => {
  if (!rawUrl) return ENDPOINTS.GIS.GEOSERVER_WMS;
  return rawUrl.replace(/^\/api\/v1(?=\/)/, '');
};

const LAYER_COLORS = {
  admin_boundaries: '#334155',
  disasters: '#dc2626',
  affected_zones: '#ea580c',
  warehouses: '#0284c7',
  distribution_points: '#16a34a',
  response_centers: '#7c3aed',
  damage_assessments: '#9333ea',
  beneficiaries: '#0f766e',
  beneficiary_density: '#0d9488',
  spatial_features: '#d97706',
  geofences: '#b91c1c',
};

const geoJsonFormat = new GeoJSON({
  dataProjection: 'EPSG:4326',
  featureProjection: 'EPSG:3857',
});

export const OpenLayersGisMap = ({
  layersData = {},
  enabledLayers = {},
  heatmapPoints = [],
  heatmapEnabled = false,
  clusterEnabled = true,
  geoserverWmsUrl = null,
  geoserverWmsEnabled = false,
  geoserverCqlFilter = 'INCLUDE',
  interactionMode = 'VIEW', // VIEW | MEASURE_LINE | MEASURE_POLYGON | DRAW_POINT | DRAW_LINESTRING | DRAW_POLYGON | PICK_COORDINATE
  focusCoordinate = null,
  height = '560px',
  onDrawComplete,
  onPointPick,
  onFeatureSelect,
  onBboxApply,
  t,
}) => {
  const mapContainerRef = useRef(null);
  const mapRef = useRef(null);
  const baseLayersRef = useRef({});
  const wmsLayerRef = useRef(null);
  const vectorSourcesRef = useRef({});
  const heatmapSourceRef = useRef(null);
  const heatmapLayerRef = useRef(null);
  const drawSourceRef = useRef(new VectorSource());
  const drawInteractionRef = useRef(null);
  const callbacksRef = useRef({ onDrawComplete, onPointPick, onFeatureSelect });

  const [baseMap, setBaseMap] = useState('OSM');
  const [selectedProps, setSelectedProps] = useState(null);
  const [measurePreview, setMeasurePreview] = useState(null);
  const [isFullscreen, setIsFullscreen] = useState(false);
  const wrapperRef = useRef(null);

  useEffect(() => {
    callbacksRef.current = { onDrawComplete, onPointPick, onFeatureSelect };
  }, [onDrawComplete, onPointPick, onFeatureSelect]);

  // Initialize OpenLayers Map once
  useEffect(() => {
    if (!mapContainerRef.current || mapRef.current) return;

    const osmLayer = new TileLayer({ source: new OSM(), visible: true });
    const lightLayer = new TileLayer({
      source: new XYZ({
        url: 'https://{a-c}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}.png',
        attributions: '© CartoDB',
      }),
      visible: false,
    });
    const satLayer = new TileLayer({
      source: new XYZ({
        url: 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
        attributions: '© Esri',
      }),
      visible: false,
    });
    baseLayersRef.current = { OSM: osmLayer, LIGHT: lightLayer, SATELLITE: satLayer };

    const layers = [osmLayer, lightLayer, satLayer];

    // Optional GeoServer WMS overlay (proxied through authenticated Laravel endpoint when enabled)
    const wmsLayer = new TileLayer({
      visible: false,
      opacity: 0.72,
      source: new TileWMS({
        url: ENDPOINTS.GIS.GEOSERVER_WMS,
        params: {
          LAYERS: 'idms:administrative_units',
          TILED: true,
        },
        serverType: 'geoserver',
        tileLoadFunction: (imageTile, src) => {
          apiClient
            .get(src, { responseType: 'blob' })
            .then((res) => {
              const blob = res instanceof Blob ? res : res?.data;
              if (!(blob instanceof Blob)) {
                imageTile.setState(3);
                return;
              }
              const objUrl = URL.createObjectURL(blob);
              const img = imageTile.getImage();
              img.onload = () => URL.revokeObjectURL(objUrl);
              img.src = objUrl;
            })
            .catch(() => {
              imageTile.setState(3); // ERROR state without leaking broken image
            });
        },
      }),
    });
    wmsLayerRef.current = wmsLayer;
    layers.push(wmsLayer);

    // Create vector layers in logical z-order
    const orderedCodes = [
      'admin_boundaries',
      'beneficiary_density',
      'affected_zones',
      'geofences',
      'spatial_features',
      'damage_assessments',
      'beneficiaries',
      'response_centers',
      'warehouses',
      'distribution_points',
      'disasters',
    ];

    const pointClusterCapable = ['disasters', 'warehouses', 'distribution_points', 'response_centers', 'damage_assessments', 'beneficiaries'];

    orderedCodes.forEach((code) => {
      const rawSource = new VectorSource();
      const isClusteredPoint = pointClusterCapable.includes(code);
      const source = isClusteredPoint
        ? new Cluster({ distance: 42, minDistance: 18, source: rawSource })
        : rawSource;

      const color = LAYER_COLORS[code] || '#0d6efd';
      const vectorLayer = new VectorLayer({
        source,
        visible: true,
        properties: { layerCode: code },
        style: (feature) => {
          const nested = feature.get('features');
          if (Array.isArray(nested)) {
            if (nested.length > 1) {
              return new Style({
                image: new CircleStyle({
                  radius: Math.min(22, 11 + Math.log2(nested.length) * 3),
                  fill: new Fill({ color }),
                  stroke: new Stroke({ color: '#ffffff', width: 2 }),
                }),
                text: new Text({
                  text: String(nested.length),
                  fill: new Fill({ color: '#ffffff' }),
                  font: 'bold 11px sans-serif',
                }),
              });
            }
            const single = nested[0];
            return new Style({
              image: new CircleStyle({
                radius: 7,
                fill: new Fill({ color }),
                stroke: new Stroke({ color: '#ffffff', width: 2 }),
              }),
              text: single?.get('disaster_code') || single?.get('warehouse_code') || single?.get('point_code')
                ? new Text({
                    text: '',
                  })
                : undefined,
            });
          }

          if (code === 'geofences') {
            return new Style({
              stroke: new Stroke({ color, width: 2.5, lineDash: [6, 4] }),
              fill: new Fill({ color: 'rgba(185, 28, 28, 0.14)' }),
            });
          }

          if (code === 'admin_boundaries') {
            return new Style({
              stroke: new Stroke({ color: '#475569', width: 1.5, lineDash: [4, 2] }),
              fill: new Fill({ color: 'rgba(30, 58, 138, 0.06)' }),
              image: new CircleStyle({
                radius: 4,
                fill: new Fill({ color: '#475569' }),
                stroke: new Stroke({ color: '#ffffff', width: 1 }),
              }),
            });
          }

          return new Style({
            stroke: new Stroke({ color, width: 2.5 }),
            fill: new Fill({ color: `${color}33` }),
            image: new CircleStyle({
              radius: 7,
              fill: new Fill({ color }),
              stroke: new Stroke({ color: '#ffffff', width: 2 }),
            }),
          });
        },
      });

      vectorSourcesRef.current[code] = { rawSource, layer: vectorLayer, isClusteredPoint };
      layers.push(vectorLayer);
    });

    // Heatmap Layer
    const hmSource = new VectorSource();
    const hmLayer = new HeatmapLayer({
      source: hmSource,
      blur: 22,
      radius: 14,
      weight: (feature) => Number(feature.get('weight') || 0.5),
      visible: false,
    });
    heatmapSourceRef.current = hmSource;
    heatmapLayerRef.current = hmLayer;
    layers.push(hmLayer);

    // Interactive Draw Scratch Layer
    const drawLayer = new VectorLayer({
      source: drawSourceRef.current,
      style: new Style({
        fill: new Fill({ color: 'rgba(14, 165, 233, 0.25)' }),
        stroke: new Stroke({ color: '#0284c7', width: 3, lineDash: [5, 5] }),
        image: new CircleStyle({
          radius: 7,
          fill: new Fill({ color: '#0284c7' }),
          stroke: new Stroke({ color: '#fff', width: 2 }),
        }),
      }),
    });
    layers.push(drawLayer);

    const map = new Map({
      target: mapContainerRef.current,
      layers,
      view: new View({
        center: fromLonLat([90.3563, 23.685]), // Bangladesh National Centroid
        zoom: 7,
        minZoom: 5,
        maxZoom: 19,
      }),
    });

    map.on('singleclick', (evt) => {
      const [lng, lat] = toLonLat(evt.coordinate);
      if (drawInteractionRef.current) return;

      if (callbacksRef.current.onPointPick) {
        callbacksRef.current.onPointPick({ lat: Number(lat.toFixed(6)), lng: Number(lng.toFixed(6)) });
      }

      let found = null;
      map.forEachFeatureAtPixel(evt.pixel, (feature, layer) => {
        if (found) return;
        const layerCode = layer?.get('layerCode');
        const nested = feature.get('features');
        if (Array.isArray(nested) && nested.length > 1) {
          found = {
            layerCode,
            isCluster: true,
            count: nested.length,
            sample: nested[0].getProperties(),
          };
          return;
        }
        const target = Array.isArray(nested) && nested.length === 1 ? nested[0] : feature;
        const props = { ...target.getProperties() };
        delete props.geometry;
        found = { layerCode, isCluster: false, properties: props };
      });

      setSelectedProps(found);
      if (found && callbacksRef.current.onFeatureSelect) {
        callbacksRef.current.onFeatureSelect(found);
      }
    });

    mapRef.current = map;
    const resizeTimer = setTimeout(() => map.updateSize(), 120);

    return () => {
      clearTimeout(resizeTimer);
      map.setTarget(undefined);
      mapRef.current = null;
    };
  }, []);

  // Switch Base Layer
  useEffect(() => {
    Object.entries(baseLayersRef.current).forEach(([key, layer]) => {
      layer.setVisible(key === baseMap);
    });
  }, [baseMap]);

  // Update GeoServer WMS layer visibility, URL & CQL filter
  useEffect(() => {
    if (!wmsLayerRef.current) return;
    wmsLayerRef.current.setVisible(Boolean(geoserverWmsEnabled));
    const src = wmsLayerRef.current.getSource();
    if (src) {
      if (geoserverWmsUrl) {
        src.setUrl(normalizeWmsProxyPath(geoserverWmsUrl));
      }
      if (geoserverCqlFilter) {
        src.updateParams({
          CQL_FILTER: geoserverCqlFilter === 'INCLUDE' ? undefined : geoserverCqlFilter,
        });
      }
    }
  }, [geoserverWmsEnabled, geoserverWmsUrl, geoserverCqlFilter]);

  // Update Vector Sources when layersData or enabledLayers change
  useEffect(() => {
    Object.entries(vectorSourcesRef.current).forEach(([code, entry]) => {
      const visible = enabledLayers[code] !== false;
      entry.layer.setVisible(visible);

      if (entry.isClusteredPoint && entry.layer.getSource()?.setDistance) {
        entry.layer.getSource().setDistance(clusterEnabled ? 42 : 0);
      }

      const fc = layersData[code];
      entry.rawSource.clear();
      if (visible && fc?.features?.length) {
        const validFeatures = fc.features.filter(
          (f) => f && f.geometry && f.geometry.type && Array.isArray(f.geometry.coordinates)
        );
        if (validFeatures.length > 0) {
          try {
            const features = geoJsonFormat.readFeatures({
              type: 'FeatureCollection',
              features: validFeatures,
            });
            entry.rawSource.addFeatures(features);
          } catch {
            // Skip malformed external feature geometry cleanly
          }
        }
      }
    });
  }, [layersData, enabledLayers, clusterEnabled]);

  // Update Heatmap Source & Visibility
  useEffect(() => {
    if (!heatmapLayerRef.current || !heatmapSourceRef.current) return;
    heatmapLayerRef.current.setVisible(Boolean(heatmapEnabled));
    heatmapSourceRef.current.clear();

    if (heatmapEnabled && heatmapPoints?.length) {
      const feats = heatmapPoints.map((pt) => {
        const f = new Feature({
          geometry: new Point(fromLonLat([Number(pt.lng), Number(pt.lat)])),
        });
        f.set('weight', Number(pt.weight || 0.5));
        return f;
      });
      heatmapSourceRef.current.addFeatures(feats);
    }
  }, [heatmapPoints, heatmapEnabled]);

  // Handle Interaction Modes (Draw / Measure)
  useEffect(() => {
    const map = mapRef.current;
    if (!map) return;

    if (drawInteractionRef.current) {
      map.removeInteraction(drawInteractionRef.current);
      drawInteractionRef.current = null;
    }

    const typeMap = {
      MEASURE_LINE: 'LineString',
      MEASURE_POLYGON: 'Polygon',
      INTERSECT_POLYGON: 'Polygon',
      DRAW_POINT: 'Point',
      DRAW_LINESTRING: 'LineString',
      DRAW_POLYGON: 'Polygon',
    };

    const drawType = typeMap[interactionMode];
    if (!drawType) return;

    const draw = new Draw({
      source: drawSourceRef.current,
      type: drawType,
    });

    draw.on('drawstart', () => {
      drawSourceRef.current.clear();
      setMeasurePreview(null);
    });

    draw.on('drawend', (evt) => {
      const geom = evt.feature.getGeometry();
      const geoJsonGeom = geoJsonFormat.writeGeometryObject(geom, {
        featureProjection: 'EPSG:3857',
        dataProjection: 'EPSG:4326',
      });

      const lengthKm = drawType === 'LineString' ? Number((getLength(geom) / 1000).toFixed(4)) : null;
      const areaSqKm = drawType === 'Polygon' ? Number((getArea(geom) / 1000000).toFixed(4)) : null;

      setMeasurePreview({ type: drawType, lengthKm, areaSqKm });
      if (callbacksRef.current.onDrawComplete) {
        callbacksRef.current.onDrawComplete(geoJsonGeom, { type: drawType, lengthKm, areaSqKm });
      }
    });

    map.addInteraction(draw);
    drawInteractionRef.current = draw;

    return () => {
      if (mapRef.current && draw) {
        mapRef.current.removeInteraction(draw);
      }
    };
  }, [interactionMode]);

  // Animate View to Search / Filter Coordinate
  useEffect(() => {
    if (!mapRef.current || !focusCoordinate?.lat || !focusCoordinate?.lng) return;
    mapRef.current.getView().animate({
      center: fromLonLat([Number(focusCoordinate.lng), Number(focusCoordinate.lat)]),
      zoom: focusCoordinate.zoom || 12,
      duration: 500,
    });
  }, [focusCoordinate]);

  const handleResetView = () => {
    mapRef.current?.getView().animate({
      center: fromLonLat([90.3563, 23.685]),
      zoom: 7,
      duration: 400,
    });
  };

  const handleApplyViewportBbox = () => {
    if (!mapRef.current || !onBboxApply) return;
    const extent = mapRef.current.getView().calculateExtent(mapRef.current.getSize());
    const wgs84 = transformExtent(extent, 'EPSG:3857', 'EPSG:4326');
    onBboxApply(wgs84.map((n) => Number(n).toFixed(5)).join(','));
  };

  const handleToggleFullscreen = () => {
    const next = !isFullscreen;
    setIsFullscreen(next);
    if (next && wrapperRef.current?.requestFullscreen) {
      wrapperRef.current.requestFullscreen().catch(() => {});
    } else if (!next && document.fullscreenElement && document.exitFullscreen) {
      document.exitFullscreen().catch(() => {});
    }
    setTimeout(() => mapRef.current?.updateSize(), 150);
  };

  const handleExportPng = () => {
    const map = mapRef.current;
    if (!map) return;
    map.once('rendercomplete', () => {
      const mapCanvas = document.createElement('canvas');
      const size = map.getSize();
      mapCanvas.width = size[0];
      mapCanvas.height = size[1];
      const mapContext = mapCanvas.getContext('2d');
      mapContext.fillStyle = '#ffffff';
      mapContext.fillRect(0, 0, mapCanvas.width, mapCanvas.height);

      const canvases = map.getViewport().querySelectorAll('.ol-layer canvas, canvas.ol-layer');
      canvases.forEach((canvas) => {
        if (canvas.width > 0) {
          const opacity = canvas.parentNode.style.opacity || canvas.style.opacity;
          mapContext.globalAlpha = opacity === '' ? 1 : Number(opacity);
          const transform = canvas.style.transform;
          const matrix = transform
            .match(/^matrix\(([^(]*)\)$/)?.[1]
            ?.split(',')
            ?.map(Number);
          if (matrix && matrix.length === 6) {
            mapContext.setTransform(matrix[0], matrix[1], matrix[2], matrix[3], matrix[4], matrix[5]);
          } else {
            mapContext.setTransform(1, 0, 0, 1, 0, 0);
          }
          mapContext.drawImage(canvas, 0, 0);
        }
      });

      const link = document.createElement('a');
      link.download = `idms-gis-map-${new Date().toISOString().slice(0, 10)}.png`;
      link.href = mapCanvas.toDataURL('image/png');
      link.click();
    });
    map.renderSync();
  };

  return (
    <div
      ref={wrapperRef}
      className={`position-relative border rounded overflow-hidden bg-light ${isFullscreen ? 'vw-100 vh-100' : ''}`}
    >
      {/* Top Floating Map Toolbar */}
      <div
        className="position-absolute top-0 start-0 end-0 d-flex flex-wrap justify-content-between align-items-center p-2 gap-2"
        style={{ zIndex: 10, pointerEvents: 'none' }}
      >
        <div className="btn-group btn-group-sm shadow-sm bg-white rounded" style={{ pointerEvents: 'auto' }}>
          <button
            type="button"
            className={`btn ${baseMap === 'OSM' ? 'btn-primary' : 'btn-outline-secondary'}`}
            onClick={() => setBaseMap('OSM')}
          >
            OSM
          </button>
          <button
            type="button"
            className={`btn ${baseMap === 'LIGHT' ? 'btn-primary' : 'btn-outline-secondary'}`}
            onClick={() => setBaseMap('LIGHT')}
          >
            {t('হালকা মানচিত্র', 'Light')}
          </button>
          <button
            type="button"
            className={`btn ${baseMap === 'SATELLITE' ? 'btn-primary' : 'btn-outline-secondary'}`}
            onClick={() => setBaseMap('SATELLITE')}
          >
            {t('স্যাটেলাইট', 'Satellite')}
          </button>
        </div>

        <div className="d-flex gap-1" style={{ pointerEvents: 'auto' }}>
          {onBboxApply && (
            <button
              type="button"
              className="btn btn-sm btn-light border shadow-sm"
              onClick={handleApplyViewportBbox}
              title={t('বর্তমান ভিউ অনুযায়ী ফিল্টার করুন', 'Filter by current map view')}
            >
              <i className="bi bi-bounding-box me-1 text-primary"></i>
              {t('ভিউ ফিল্টার', 'Filter BBOX')}
            </button>
          )}
          <button
            type="button"
            className="btn btn-sm btn-light border shadow-sm"
            onClick={() => {
              drawSourceRef.current.clear();
              setMeasurePreview(null);
            }}
          >
            <i className="bi bi-eraser me-1"></i>
            {t('পরিষ্কার', 'Clear Draw')}
          </button>
          <button type="button" className="btn btn-sm btn-light border shadow-sm" onClick={handleResetView}>
            <i className="bi bi-geo me-1"></i>
            {t('বাংলাদেশ', 'BD View')}
          </button>
          <button
            type="button"
            className="btn btn-sm btn-light border shadow-sm"
            onClick={handleExportPng}
            title={t('মানচিত্র PNG ডাউনলোড', 'Export Map PNG')}
          >
            <i className="bi bi-download me-1 text-success"></i>
            PNG
          </button>
          <button
            type="button"
            className="btn btn-sm btn-light border shadow-sm"
            onClick={() => window.print()}
            title={t('মানচিত্র প্রিন্ট করুন', 'Print Map View')}
          >
            <i className="bi bi-printer me-1"></i>
          </button>
          <button
            type="button"
            className="btn btn-sm btn-light border shadow-sm"
            onClick={handleToggleFullscreen}
            title={t('পূর্ণ স্ক্রিন', 'Toggle Fullscreen')}
          >
            <i className={`bi ${isFullscreen ? 'bi-fullscreen-exit' : 'bi-arrows-fullscreen'}`}></i>
          </button>
        </div>
      </div>

      {/* Map Canvas */}
      <div ref={mapContainerRef} style={{ width: '100%', height: isFullscreen ? '100vh' : height }} />

      {/* Live Measurement Badge */}
      {measurePreview && (
        <div
          className="position-absolute bottom-0 start-0 m-2 p-2 bg-dark text-white rounded shadow-sm small"
          style={{ zIndex: 10 }}
        >
          <i className="bi bi-rulers me-1 text-warning"></i>
          {measurePreview.lengthKm !== null && (
            <span>{t('দূরত্ব:', 'Length:')} <strong>{measurePreview.lengthKm} km</strong></span>
          )}
          {measurePreview.areaSqKm !== null && (
            <span>{t('ক্ষেত্রফল:', 'Area:')} <strong>{measurePreview.areaSqKm} km²</strong></span>
          )}
        </div>
      )}

      {/* Feature Inspector Popover */}
      {selectedProps && (
        <div
          className="position-absolute bottom-0 end-0 m-2 card shadow border-0"
          style={{ zIndex: 12, width: '310px', maxHeight: '240px', overflowY: 'auto' }}
        >
          <div className="card-header py-1 px-2 d-flex justify-content-between align-items-center bg-primary text-white">
            <small className="fw-semibold">
              {selectedProps.isCluster
                ? t(`ক্লাস্টার (${selectedProps.count}টি পয়েন্ট)`, `Cluster (${selectedProps.count} points)`)
                : selectedProps.layerCode}
            </small>
            <button
              type="button"
              className="btn-close btn-close-white btn-sm"
              style={{ fontSize: '0.65rem' }}
              onClick={() => setSelectedProps(null)}
            />
          </div>
          <div className="card-body p-2 small">
            {selectedProps.isCluster ? (
              <div className="text-muted">
                {t('বিস্তারিত দেখতে জুম ইন করুন।', 'Zoom in to inspect individual features.')}
              </div>
            ) : (
              Object.entries(selectedProps.properties || {})
                .filter(([k]) => !['metadata', 'geometry'].includes(k))
                .slice(0, 8)
                .map(([k, v]) => (
                  <div key={k} className="d-flex justify-content-between border-bottom py-1 gap-2">
                    <span className="text-muted text-truncate">{k}:</span>
                    <span className="fw-semibold text-end text-truncate">{String(v ?? '—')}</span>
                  </div>
                ))
            )}
          </div>
        </div>
      )}
    </div>
  );
};

export default OpenLayersGisMap;
