import React, { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import gisApi from '../../../api/gisApi';
import { useAuth } from '../../../hooks/useAuth';
import { useLanguage } from '../../../contexts/LanguageContext';
import Loader from '../../../components/common/Loader';
import AlertBanner from '../../../components/common/AlertBanner';
import OpenLayersGisMap from '../components/OpenLayersGisMap';
import {
  canImportOfficialBoundaries,
  canManageGeofences,
  canManageSpatialFeatures,
  canViewBeneficiaryGisLayer,
  formatGisApiError,
} from '../utils/gisPermissions';

const LAYER_LEGEND_META = [
  { code: 'admin_boundaries', color: '#334155', bn: 'প্রশাসনিক সীমানা (বিভাগ–ইউনিয়ন)', en: 'Admin Boundaries (Div–Union)' },
  { code: 'disasters', color: '#dc2626', bn: 'দুর্যোগ অবস্থান', en: 'Disaster Locations' },
  { code: 'affected_zones', color: '#ea580c', bn: 'ক্ষতিগ্রস্ত ঝুঁকি এলাকা', en: 'Affected Zones' },
  { code: 'warehouses', color: '#0284c7', bn: 'ত্রাণ গুদাম ও মজুদ', en: 'Relief Warehouses & Stock' },
  { code: 'distribution_points', color: '#16a34a', bn: 'বিতরণ কেন্দ্র ও কভারেজ', en: 'Distribution Coverage Points' },
  { code: 'response_centers', color: '#7c3aed', bn: 'জরুরি সাড়াদান কেন্দ্র (EOC)', en: 'Response Centers (EOC)' },
  { code: 'damage_assessments', color: '#9333ea', bn: 'ক্ষয়ক্ষতি নিরূপণ', en: 'Damage Assessments' },
  { code: 'beneficiaries', color: '#0f766e', bn: 'সুরক্ষিত উপকারভোগী (PII গোপন)', en: 'Protected Beneficiaries', protected: true },
  { code: 'beneficiary_density', color: '#0d9488', bn: 'উপকারভোগী ঘনত্ব (সমষ্টিগত)', en: 'Beneficiary Density (Aggregated)', protected: true },
  { code: 'spatial_features', color: '#d97706', bn: 'জিও-ট্যাগকৃত উপাদান', en: 'Geo-Tagged Features' },
  { code: 'geofences', color: '#b91c1c', bn: 'সক্রিয় জিও-ফেন্স', en: 'Active Geo-Fences' },
];

export const GisDashboardPage = () => {
  const { user } = useAuth();
  const { t } = useLanguage();
  const queryClient = useQueryClient();

  const canBeneficiary = canViewBeneficiaryGisLayer(user);
  const canFeatures = canManageSpatialFeatures(user);
  const canGeofences = canManageGeofences(user);
  const canImport = canImportOfficialBoundaries(user);

  const [activeTab, setActiveTab] = useState('layers');
  const [feedback, setFeedback] = useState(null);

  // Administrative hierarchy & multi-dimensional filters
  const [divisionId, setDivisionId] = useState('');
  const [districtId, setDistrictId] = useState('');
  const [upazilaId, setUpazilaId] = useState('');
  const [unionId, setUnionId] = useState('');
  const [disasterCategory, setDisasterCategory] = useState('');
  const [severityLevel, setSeverityLevel] = useState('');
  const [damageCategoryId, setDamageCategoryId] = useState('');
  const [organizationId, setOrganizationId] = useState('');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [bboxFilter, setBboxFilter] = useState('');
  const [radiusKm, setRadiusKm] = useState('');
  const [searchQuery, setSearchQuery] = useState('');
  const [focusCoord, setFocusCoord] = useState(null);
  const [pickedCoord, setPickedCoord] = useState({ lat: 22.5625, lng: 89.5275 });

  // Layer toggles & visualization modes
  const [enabledLayers, setEnabledLayers] = useState({
    admin_boundaries: true,
    disasters: true,
    affected_zones: true,
    warehouses: true,
    distribution_points: true,
    response_centers: true,
    damage_assessments: true,
    beneficiaries: false,
    beneficiary_density: false,
    spatial_features: true,
    geofences: true,
  });
  const [clusterEnabled, setClusterEnabled] = useState(true);
  const [heatmapEnabled, setHeatmapEnabled] = useState(false);
  const [heatmapSource, setHeatmapSource] = useState('disasters');
  const [geoserverWmsEnabled, setGeoserverWmsEnabled] = useState(false);
  const [interactionMode, setInteractionMode] = useState('VIEW');
  const [summaryTier, setSummaryTier] = useState('DISTRICT');

  // Forms
  const [featureForm, setFeatureForm] = useState({
    feature_category: 'GEO_TAG',
    disaster_event_id: '',
    title_en: '',
    title_bn: '',
    severity_level: 'MODERATE',
    description: '',
    geometry_geojson: null,
  });
  const [fenceForm, setFenceForm] = useState({
    fence_type: 'HAZARD_EXCLUSION',
    name_en: '',
    name_bn: '',
    geometry_type: 'CIRCLE',
    center_lat: 22.5625,
    center_lng: 89.5275,
    radius_meters: 2500,
    geometry_geojson: null,
    severity_level: 'WARNING',
    alert_on_entry: true,
  });
  const [measureResult, setMeasureResult] = useState(null);
  const [intersectionResult, setIntersectionResult] = useState(null);
  const [fenceEvalResult, setFenceEvalResult] = useState(null);
  const [nearestResult, setNearestResult] = useState(null);
  const [boundaryImportForm, setBoundaryImportForm] = useState({
    dataset_code: 'BBS_HDX_BGD_ADM_4326',
    publisher: 'Bangladesh Bureau of Statistics (BBS) / LGED',
    version: '2024-COD-AB-v4',
    publication_date: '',
    crs: 'EPSG:4326',
    license: 'CC BY-IGO',
    geojsonText: '',
  });

  const filterParams = useMemo(() => {
    const params = {};
    if (divisionId) params.division_id = divisionId;
    if (districtId) params.district_id = districtId;
    if (upazilaId) params.upazila_id = upazilaId;
    if (unionId) params.union_id = unionId;
    if (disasterCategory) params.disaster_category = disasterCategory;
    if (severityLevel) params.severity_level = severityLevel;
    if (damageCategoryId) params.damage_category_id = damageCategoryId;
    if (organizationId) params.organization_id = organizationId;
    if (dateFrom) params.date_from = dateFrom;
    if (dateTo) params.date_to = dateTo;
    if (bboxFilter) params.bbox = bboxFilter;
    if (radiusKm && pickedCoord?.lat && pickedCoord?.lng) {
      params.lat = pickedCoord.lat;
      params.lng = pickedCoord.lng;
      params.radius_km = radiusKm;
    }
    return params;
  }, [
    divisionId,
    districtId,
    upazilaId,
    unionId,
    disasterCategory,
    severityLevel,
    damageCategoryId,
    organizationId,
    dateFrom,
    dateTo,
    bboxFilter,
    radiusKm,
    pickedCoord,
  ]);

  // Dashboard Summary & GeoServer Status
  const { data: dashboardRes, isLoading, error: dashboardError } = useQuery({
    queryKey: ['gis', 'dashboard'],
    queryFn: () => gisApi.getDashboard(),
  });
  const { data: gsStatusRes } = useQuery({
    queryKey: ['gis', 'geoserver-status'],
    queryFn: () => gisApi.getGeoServerStatus(),
  });

  // Administrative Cascade Queries
  const { data: divisionsRes } = useQuery({
    queryKey: ['gis', 'admin', 'DIVISION'],
    queryFn: () => gisApi.getAdminUnits({ tier_level: 'DIVISION' }),
  });
  const { data: districtsRes } = useQuery({
    queryKey: ['gis', 'admin', 'DISTRICT', divisionId],
    queryFn: () => gisApi.getAdminUnits({ tier_level: 'DISTRICT', parent_id: divisionId }),
    enabled: Boolean(divisionId),
  });
  const { data: upazilasRes } = useQuery({
    queryKey: ['gis', 'admin', 'UPAZILA', districtId],
    queryFn: () => gisApi.getAdminUnits({ tier_level: 'UPAZILA', parent_id: districtId }),
    enabled: Boolean(districtId),
  });
  const { data: unionsRes } = useQuery({
    queryKey: ['gis', 'admin', 'UNION', upazilaId],
    queryFn: () => gisApi.getAdminUnits({ tier_level: 'UNION', parent_id: upazilaId }),
    enabled: Boolean(upazilaId),
  });

  // Active Vector Layers (plus aggregated density when toggled)
  const activeLayerCodes = useMemo(
    () =>
      Object.entries(enabledLayers)
        .filter(
          ([code, on]) =>
            on &&
            code !== 'beneficiary_density' &&
            (code !== 'beneficiaries' || canBeneficiary)
        )
        .map(([code]) => code),
    [enabledLayers, canBeneficiary]
  );

  const { data: vectorLayersBundle = {}, isFetching: fetchingLayers } = useQuery({
    queryKey: ['gis', 'layers-bundle', activeLayerCodes, filterParams],
    queryFn: async () => {
      const settled = await Promise.allSettled(
        activeLayerCodes.map(async (code) => {
          const res = await gisApi.getLayerFeatures(code, filterParams);
          return [code, res?.data || { type: 'FeatureCollection', features: [] }];
        })
      );
      return Object.fromEntries(
        settled.map((result, idx) =>
          result.status === 'fulfilled'
            ? result.value
            : [activeLayerCodes[idx], { type: 'FeatureCollection', features: [] }]
        )
      );
    },
  });

  const { data: densityRes } = useQuery({
    queryKey: ['gis', 'beneficiary-density', filterParams],
    queryFn: () => gisApi.getBeneficiaryDensity(filterParams),
    enabled: Boolean(canBeneficiary && enabledLayers.beneficiary_density),
  });

  const layersData = useMemo(
    () => ({
      ...vectorLayersBundle,
      ...(densityRes?.data ? { beneficiary_density: densityRes.data } : {}),
    }),
    [vectorLayersBundle, densityRes]
  );

  const { data: heatmapRes } = useQuery({
    queryKey: ['gis', 'heatmap', heatmapSource, filterParams],
    queryFn: () => gisApi.getHeatmap({ source: heatmapSource, ...filterParams }),
    enabled: heatmapEnabled,
  });

  const { data: searchRes } = useQuery({
    queryKey: ['gis', 'search', searchQuery],
    queryFn: () => gisApi.searchMap(searchQuery),
    enabled: searchQuery.trim().length >= 2,
  });

  const { data: spatialFeaturesList } = useQuery({
    queryKey: ['gis', 'features-list'],
    queryFn: () => gisApi.getSpatialFeatures({ per_page: 25 }),
  });

  const { data: geofencesList } = useQuery({
    queryKey: ['gis', 'geofences-list'],
    queryFn: () => gisApi.getGeofences({ per_page: 25 }),
  });

  const { data: adminSummaryRes } = useQuery({
    queryKey: ['gis', 'admin-summary', summaryTier, divisionId, districtId, upazilaId, dateFrom, dateTo],
    queryFn: () =>
      gisApi.getAdministrativeSummary({
        tier_level: summaryTier,
        division_id: divisionId || undefined,
        district_id: districtId || undefined,
        upazila_id: upazilaId || undefined,
        date_from: dateFrom || undefined,
        date_to: dateTo || undefined,
      }),
    enabled: activeTab === 'summary',
  });

  const { data: whDisasterMatrixRes } = useQuery({
    queryKey: ['gis', 'wh-disaster-distances'],
    queryFn: () => gisApi.getWarehouseDisasterDistances({ limit: 5 }),
    enabled: activeTab === 'tools',
  });

  const { data: boundaryHistoryRes } = useQuery({
    queryKey: ['gis', 'boundary-history'],
    queryFn: () => gisApi.getBoundaryHistory({ per_page: 10 }),
    enabled: activeTab === 'boundaries',
  });

  // Mutations
  const createFeatureMutation = useMutation({
    mutationFn: (payload) => gisApi.createSpatialFeature(payload),
    onSuccess: () => {
      setFeedback({ type: 'success', text: t('জিও-ট্যাগ সফলভাবে সংরক্ষিত হয়েছে।', 'Geo-tagged feature saved successfully.') });
      setFeatureForm((prev) => ({ ...prev, title_en: '', title_bn: '', description: '', geometry_geojson: null }));
      setInteractionMode('VIEW');
      queryClient.invalidateQueries({ queryKey: ['gis'] });
    },
    onError: (err) => setFeedback({ type: 'danger', text: formatGisApiError(err, t('সংরক্ষণ ব্যর্থ হয়েছে।', 'Failed to save spatial feature.')) }),
  });

  const deleteFeatureMutation = useMutation({
    mutationFn: (id) => gisApi.deleteSpatialFeature(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['gis'] });
    },
  });

  const createGeofenceMutation = useMutation({
    mutationFn: (payload) => gisApi.createGeofence(payload),
    onSuccess: () => {
      setFeedback({ type: 'success', text: t('জিও-ফেন্স সফলভাবে তৈরি হয়েছে।', 'Geo-fence perimeter saved successfully.') });
      setFenceForm((prev) => ({ ...prev, name_en: '', name_bn: '', geometry_geojson: null }));
      setInteractionMode('VIEW');
      queryClient.invalidateQueries({ queryKey: ['gis'] });
    },
    onError: (err) => setFeedback({ type: 'danger', text: formatGisApiError(err, t('জিও-ফেন্স তৈরি ব্যর্থ হয়েছে।', 'Failed to save geo-fence.')) }),
  });

  const deleteGeofenceMutation = useMutation({
    mutationFn: (id) => gisApi.deleteGeofence(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['gis'] });
    },
  });

  const measureMutation = useMutation({
    mutationFn: (payload) => gisApi.measureGeometry(payload),
    onSuccess: (res) => setMeasureResult(res?.data || null),
  });

  const intersectMutation = useMutation({
    mutationFn: (payload) => gisApi.findSpatialIntersections(payload),
    onSuccess: (res) => setIntersectionResult(res?.data || null),
  });

  const checkPointMutation = useMutation({
    mutationFn: (coords) => gisApi.checkGeofencePoint({ latitude: coords.lat, longitude: coords.lng }),
    onSuccess: (res) => setFenceEvalResult(res?.data || null),
  });

  const nearestMutation = useMutation({
    mutationFn: ({ lat, lng, target }) => gisApi.findNearest({ latitude: lat, longitude: lng, target, limit: 5 }),
    onSuccess: (res) => setNearestResult(res?.data || null),
  });

  const importBoundariesMutation = useMutation({
    mutationFn: (payload) => gisApi.importOfficialBoundaries(payload),
    onSuccess: (res) => {
      const matched = res?.data?.matched_count || 0;
      const invalids = res?.data?.invalid_geometries_count || 0;
      const overlaps = res?.data?.overlapping_geometries_count || 0;
      setFeedback({
        type: invalids > 0 || overlaps > 0 ? 'warning' : 'success',
        text: t(
          `${matched}টি সীমানা আমদানি হয়েছে (অকার্যকর: ${invalids}, ওভারল্যাপ: ${overlaps})।`,
          `Imported ${matched} official boundaries (invalid: ${invalids}, overlaps: ${overlaps}).`
        ),
      });
      queryClient.invalidateQueries({ queryKey: ['gis'] });
    },
    onError: (err) => setFeedback({ type: 'danger', text: formatGisApiError(err, t('সীমানা আমদানি ব্যর্থ হয়েছে।', 'Boundary import failed.')) }),
  });

  if (isLoading) {
    return <Loader />;
  }

  if (dashboardError) {
    return (
      <div className="container-fluid py-3">
        <AlertBanner
          type="danger"
          message={formatGisApiError(dashboardError, t('জিআইএস তথ্য লোড করা যায়নি।', 'Failed to load GIS command center data.'))}
        />
      </div>
    );
  }

  const summary = dashboardRes?.data || {};
  const counts = summary.counts || {};
  const adminCov = summary.administrative_boundaries || {};
  const lookups = summary.lookups || {};
  const gsHealth = gsStatusRes?.data?.geoserver_health || {};
  const gsConfig = summary.geoserver || {};

  const handleDrawComplete = (geoJsonGeom) => {
    if (interactionMode === 'MEASURE_LINE' || interactionMode === 'MEASURE_POLYGON') {
      measureMutation.mutate({ geometry: geoJsonGeom });
    } else if (interactionMode === 'INTERSECT_POLYGON') {
      intersectMutation.mutate({ geometry: geoJsonGeom });
    } else if (activeTab === 'geotag') {
      setFeatureForm((prev) => ({ ...prev, geometry_geojson: geoJsonGeom }));
    } else if (activeTab === 'geofence') {
      setFenceForm((prev) => ({
        ...prev,
        geometry_type: 'POLYGON',
        geometry_geojson: geoJsonGeom,
      }));
    }
  };

  const handlePointPick = ({ lat, lng }) => {
    setPickedCoord({ lat, lng });
    setFenceForm((prev) => ({ ...prev, center_lat: lat, center_lng: lng }));
    if (interactionMode === 'PICK_COORDINATE') {
      checkPointMutation.mutate({ lat, lng });
      nearestMutation.mutate({ lat, lng, target: 'warehouses' });
    }
  };

  const handleSelectAdminUnit = (setter, resetFns, unitList, selectedId) => {
    setter(selectedId);
    resetFns.forEach((fn) => fn(''));
    const match = (unitList || []).find((u) => u.id === selectedId);
    if (match?.latitude && match?.longitude) {
      setFocusCoord({ lat: Number(match.latitude), lng: Number(match.longitude), zoom: match.tier_level === 'DIVISION' ? 8 : match.tier_level === 'DISTRICT' ? 10 : 12 });
    }
  };

  const handleBoundaryImportSubmit = (e) => {
    e.preventDefault();
    try {
      const parsed = JSON.parse(boundaryImportForm.geojsonText);
      importBoundariesMutation.mutate({
        dataset_code: boundaryImportForm.dataset_code,
        publisher: boundaryImportForm.publisher,
        version: boundaryImportForm.version,
        publication_date: boundaryImportForm.publication_date || undefined,
        crs: boundaryImportForm.crs,
        license: boundaryImportForm.license,
        feature_collection: parsed,
      });
    } catch {
      setFeedback({ type: 'danger', text: t('সঠিক GeoJSON FeatureCollection প্রদান করুন।', 'Provide a valid GeoJSON FeatureCollection JSON.') });
    }
  };

  return (
    <div className="container-fluid py-3">
      {/* Header */}
      <div className="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
          <h4 className="mb-0 fw-bold text-dark">
            <i className="bi bi-globe-asia-australia me-2 text-primary"></i>
            {t('সমন্বিত জিআইএস ও ভূ-স্থানিক কমান্ড কেন্দ্র', 'Integrated GIS & Geospatial Command Center')}
          </h4>
          <small className="text-muted">
            {t('PostGIS + GeoServer + OpenLayers • বাংলাদেশ সরকারি প্রশাসনিক মানচিত্র (EPSG:4326 / EPSG:3106 BTM)', 'PostGIS + GeoServer + OpenLayers • Bangladesh Administrative GIS (EPSG:4326 / EPSG:3106 BTM)')}
          </small>
        </div>
        <div className="d-flex align-items-center gap-2">
          <span className={`badge ${gsHealth.reachable ? 'bg-success' : 'bg-secondary'}`}>
            GeoServer: {gsHealth.reachable ? t('সক্রিয়', 'Online') : t('হাইব্রিড API মোড', 'Hybrid API Mode')}
          </span>
          {fetchingLayers && <span className="spinner-border spinner-border-sm text-primary" />}
        </div>
      </div>

      {feedback && (
        <AlertBanner type={feedback.type} message={feedback.text} onClose={() => setFeedback(null)} />
      )}

      {/* KPI Row */}
      <div className="row g-2 mb-3">
        {[
          { label: t('সক্রিয় দুর্যোগ', 'Disasters'), val: counts.disasters ?? 0, color: 'danger', icon: 'bi-exclamation-triangle-fill' },
          { label: t('ত্রাণ গুদাম', 'Warehouses'), val: counts.warehouses ?? 0, color: 'info', icon: 'bi-building' },
          { label: t('বিতরণ কেন্দ্র', 'Distribution Pts'), val: counts.distribution_points ?? 0, color: 'success', icon: 'bi-geo-alt-fill' },
          { label: t('সাড়াদান কেন্দ্র (EOC)', 'Response Centers'), val: counts.response_centers ?? 0, color: 'primary', icon: 'bi-broadcast' },
          { label: t('জিও-ট্যাগ / ফেন্স', 'Tags / Fences'), val: `${counts.spatial_features ?? 0} / ${counts.geofences ?? 0}`, color: 'warning', icon: 'bi-pin-map-fill' },
          { label: t('সরকারি সীমানা', 'Official Boundaries'), val: `${adminCov.official_polygons_imported ?? 0}/${adminCov.total_units ?? 0}`, color: 'secondary', icon: 'bi-map' },
        ].map((kpi) => (
          <div className="col-6 col-md-4 col-xl-2" key={kpi.label}>
            <div className={`card border-0 shadow-sm border-start border-4 border-${kpi.color} h-100`}>
              <div className="card-body py-2 px-3 d-flex align-items-center justify-content-between">
                <div>
                  <div className="small text-muted">{kpi.label}</div>
                  <div className="fs-5 fw-bold">{kpi.val}</div>
                </div>
                <i className={`bi ${kpi.icon} fs-4 text-${kpi.color} opacity-75`} />
              </div>
            </div>
          </div>
        ))}
      </div>

      {/* Multi-Dimensional Search, Geography, Category, Date Range & Organization Filters */}
      <div className="card border-0 shadow-sm mb-3">
        <div className="card-body py-2 px-3">
          <div className="row g-2 align-items-end">
            <div className="col-12 col-lg-3 position-relative">
              <label className="form-label small fw-semibold mb-1">{t('মানচিত্র অনুসন্ধান', 'Map Search')}</label>
              <input
                type="text"
                className="form-control form-control-sm"
                placeholder={t('বিভাগ, জেলা, দুর্যোগ বা গুদাম খুঁজুন...', 'Search division, disaster, warehouse...')}
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
              />
              {searchRes?.data?.results?.length > 0 && (
                <div className="list-group position-absolute start-0 end-0 shadow mt-1" style={{ zIndex: 30, maxHeight: '220px', overflowY: 'auto' }}>
                  {searchRes.data.results.map((item) => (
                    <button
                      type="button"
                      key={`${item.layer}-${item.id}`}
                      className="list-group-item list-group-item-action py-1 px-2 small d-flex justify-content-between"
                      onClick={() => {
                        setFocusCoord({ lat: item.lat, lng: item.lng, zoom: 12 });
                        setSearchQuery('');
                      }}
                    >
                      <span className="fw-semibold">{t(item.title_bn || item.title_en, item.title_en)}</span>
                      <span className="badge bg-light text-dark border">{item.subtitle}</span>
                    </button>
                  ))}
                </div>
              )}
            </div>

            <div className="col-6 col-md-3 col-lg-2">
              <label className="form-label small fw-semibold mb-1">{t('বিভাগ (Division)', 'Division')}</label>
              <select
                className="form-select form-select-sm"
                value={divisionId}
                onChange={(e) => handleSelectAdminUnit(setDivisionId, [setDistrictId, setUpazilaId, setUnionId], divisionsRes?.data, e.target.value)}
              >
                <option value="">{t('সকল বিভাগ', 'All Divisions')}</option>
                {(divisionsRes?.data || []).map((d) => (
                  <option key={d.id} value={d.id}>{t(d.name_bn, d.name_en)}</option>
                ))}
              </select>
            </div>

            <div className="col-6 col-md-3 col-lg-2">
              <label className="form-label small fw-semibold mb-1">{t('জেলা (District)', 'District')}</label>
              <select
                className="form-select form-select-sm"
                value={districtId}
                disabled={!divisionId}
                onChange={(e) => handleSelectAdminUnit(setDistrictId, [setUpazilaId, setUnionId], districtsRes?.data, e.target.value)}
              >
                <option value="">{t('সকল জেলা', 'All Districts')}</option>
                {(districtsRes?.data || []).map((d) => (
                  <option key={d.id} value={d.id}>{t(d.name_bn, d.name_en)}</option>
                ))}
              </select>
            </div>

            <div className="col-6 col-md-3 col-lg-2">
              <label className="form-label small fw-semibold mb-1">{t('উপজেলা (Upazila)', 'Upazila')}</label>
              <select
                className="form-select form-select-sm"
                value={upazilaId}
                disabled={!districtId}
                onChange={(e) => handleSelectAdminUnit(setUpazilaId, [setUnionId], upazilasRes?.data, e.target.value)}
              >
                <option value="">{t('সকল উপজেলা', 'All Upazilas')}</option>
                {(upazilasRes?.data || []).map((d) => (
                  <option key={d.id} value={d.id}>{t(d.name_bn, d.name_en)}</option>
                ))}
              </select>
            </div>

            <div className="col-6 col-md-3 col-lg-2">
              <label className="form-label small fw-semibold mb-1">{t('ইউনিয়ন (Union)', 'Union')}</label>
              <select
                className="form-select form-select-sm"
                value={unionId}
                disabled={!upazilaId}
                onChange={(e) => handleSelectAdminUnit(setUnionId, [], unionsRes?.data, e.target.value)}
              >
                <option value="">{t('সকল ইউনিয়ন', 'All Unions')}</option>
                {(unionsRes?.data || []).map((d) => (
                  <option key={d.id} value={d.id}>{t(d.name_bn, d.name_en)}</option>
                ))}
              </select>
            </div>

            <div className="col-12 col-lg-1">
              <button
                type="button"
                className="btn btn-sm btn-outline-secondary w-100"
                onClick={() => {
                  setDivisionId('');
                  setDistrictId('');
                  setUpazilaId('');
                  setUnionId('');
                  setDisasterCategory('');
                  setSeverityLevel('');
                  setDamageCategoryId('');
                  setOrganizationId('');
                  setDateFrom('');
                  setDateTo('');
                  setBboxFilter('');
                  setRadiusKm('');
                }}
              >
                {t('রিসেট', 'Reset')}
              </button>
            </div>
          </div>

          <div className="row g-2 mt-1 align-items-end">
            <div className="col-6 col-md-2">
              <label className="form-label small mb-1">{t('দুর্যোগ ধরন', 'Disaster Category')}</label>
              <select className="form-select form-select-sm" value={disasterCategory} onChange={(e) => setDisasterCategory(e.target.value)}>
                <option value="">{t('সকল ধরন', 'All Categories')}</option>
                {(lookups.disaster_categories || []).map((c) => (
                  <option key={c.id} value={c.code}>{t(c.name_bn, c.name_en)}</option>
                ))}
              </select>
            </div>
            <div className="col-6 col-md-2">
              <label className="form-label small mb-1">{t('তীব্রতা', 'Severity')}</label>
              <select className="form-select form-select-sm" value={severityLevel} onChange={(e) => setSeverityLevel(e.target.value)}>
                <option value="">{t('সকল স্তর', 'All Severities')}</option>
                {['ADVISORY', 'WARNING', 'MODERATE', 'HIGH', 'DANGER', 'SEVERE', 'GREAT_DANGER', 'CRITICAL', 'CATASTROPHIC'].map((lvl) => (
                  <option key={lvl} value={lvl}>{lvl}</option>
                ))}
              </select>
            </div>
            <div className="col-6 col-md-2">
              <label className="form-label small mb-1">{t('ক্ষয়ক্ষতি খাত', 'Damage Sector')}</label>
              <select className="form-select form-select-sm" value={damageCategoryId} onChange={(e) => setDamageCategoryId(e.target.value)}>
                <option value="">{t('সকল খাত', 'All Sectors')}</option>
                {(lookups.damage_categories || []).map((c) => (
                  <option key={c.id} value={c.id}>{t(c.name_bn, c.name_en)}</option>
                ))}
              </select>
            </div>
            <div className="col-6 col-md-2">
              <label className="form-label small mb-1">{t('সংস্থা / অফিস', 'Organization Scope')}</label>
              <select className="form-select form-select-sm" value={organizationId} onChange={(e) => setOrganizationId(e.target.value)}>
                <option value="">{t('সকল সংস্থা', 'All Organizations')}</option>
                {(lookups.organizations || []).map((org) => (
                  <option key={org.id} value={org.id}>{t(org.name_bn || org.name_en, org.name_en)}</option>
                ))}
              </select>
            </div>
            <div className="col-6 col-md-2">
              <label className="form-label small mb-1">{t('শুরু তারিখ', 'Date From')}</label>
              <input type="date" className="form-control form-control-sm" value={dateFrom} onChange={(e) => setDateFrom(e.target.value)} />
            </div>
            <div className="col-6 col-md-2">
              <label className="form-label small mb-1">{t('শেষ তারিখ', 'Date To')}</label>
              <input type="date" className="form-control form-control-sm" value={dateTo} onChange={(e) => setDateTo(e.target.value)} />
            </div>
          </div>

          {bboxFilter && (
            <div className="mt-2 d-flex align-items-center gap-2 small">
              <span className="badge bg-info text-dark">BBOX: {bboxFilter}</span>
              <button type="button" className="btn btn-link btn-sm p-0 text-danger" onClick={() => setBboxFilter('')}>
                {t('BBOX বাতিল', 'Clear BBOX')}
              </button>
            </div>
          )}
        </div>
      </div>

      {/* Main Split Map & Workbench */}
      <div className="row g-3">
        <div className="col-12 col-xl-8">
          <div className="card border-0 shadow-sm">
            <div className="card-body p-2">
              <OpenLayersGisMap
                layersData={layersData}
                enabledLayers={enabledLayers}
                heatmapPoints={heatmapRes?.data?.points || []}
                heatmapEnabled={heatmapEnabled}
                clusterEnabled={clusterEnabled}
                geoserverWmsUrl={gsConfig.wms_proxy_url}
                geoserverWmsEnabled={geoserverWmsEnabled}
                geoserverCqlFilter={gsConfig.cql_scope_filter || 'INCLUDE'}
                interactionMode={interactionMode}
                focusCoordinate={focusCoord}
                onDrawComplete={handleDrawComplete}
                onPointPick={handlePointPick}
                onBboxApply={(bbox) => setBboxFilter(bbox)}
                t={t}
              />
            </div>
          </div>
        </div>

        <div className="col-12 col-xl-4">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-header bg-white py-2">
              <ul className="nav nav-pills nav-fill small gap-1">
                {[
                  { id: 'layers', label: t('স্তর', 'Layers') },
                  { id: 'summary', label: t('পরিসংখ্যান', 'Area Stats') },
                  { id: 'geotag', label: t('জিও-ট্যাগ', 'Geo-Tag'), show: canFeatures },
                  { id: 'geofence', label: t('জিও-ফেন্স', 'Geo-Fence') },
                  { id: 'tools', label: t('বিশ্লেষণ', 'Analysis') },
                  { id: 'boundaries', label: t('ডাটাসেট', 'Datasets') },
                ]
                  .filter((tab) => tab.show !== false)
                  .map((tab) => (
                    <li className="nav-item" key={tab.id}>
                      <button
                        type="button"
                        className={`nav-link py-1 px-1 ${activeTab === tab.id ? 'active' : ''}`}
                        onClick={() => {
                          setActiveTab(tab.id);
                          setInteractionMode('VIEW');
                        }}
                      >
                        {tab.label}
                      </button>
                    </li>
                  ))}
              </ul>
            </div>

            <div className="card-body overflow-auto" style={{ maxHeight: '530px' }}>
              {/* TAB 1: Layers, Legend, Clustering & Heatmap */}
              {activeTab === 'layers' && (
                <div>
                  <h6 className="fw-bold mb-2">{t('মানচিত্র স্তর ও লিজেন্ড', 'Map Layers & Legend')}</h6>
                  <div className="list-group list-group-flush mb-3">
                    {LAYER_LEGEND_META.map((layer) => {
                      if (layer.protected && !canBeneficiary) return null;
                      const count = layersData[layer.code]?.features?.length ?? 0;
                      return (
                        <label
                          key={layer.code}
                          className="list-group-item px-0 py-1 d-flex justify-content-between align-items-center"
                          style={{ cursor: 'pointer' }}
                        >
                          <div className="d-flex align-items-center gap-2">
                            <input
                              type="checkbox"
                              className="form-check-input mt-0"
                              checked={Boolean(enabledLayers[layer.code])}
                              onChange={(e) =>
                                setEnabledLayers((prev) => ({ ...prev, [layer.code]: e.target.checked }))
                              }
                            />
                            <span
                              className="rounded-circle d-inline-block"
                              style={{ width: 12, height: 12, backgroundColor: layer.color }}
                            />
                            <span className="small">{t(layer.bn, layer.en)}</span>
                          </div>
                          <span className="badge bg-light text-dark border">{count}</span>
                        </label>
                      );
                    })}
                  </div>

                  {canBeneficiary && (enabledLayers.beneficiaries || enabledLayers.beneficiary_density) && (
                    <div className="alert alert-warning py-1 px-2 small mb-3">
                      <i className="bi bi-shield-lock me-1"></i>
                      {t('উপকারভোগী স্তরে নাম, এনআইডি ও মোবাইল নম্বর সম্পূর্ণ গোপন রাখা হয়েছে (অডিট লগ সক্রিয়)।', 'Beneficiary layer redacts names/NIDs/mobiles. Access is audited.')}
                    </div>
                  )}

                  <div className="border-top pt-2">
                    <h6 className="fw-bold small text-uppercase text-muted mb-2">{t('দৃশ্যমানতা মোড', 'Visualization Controls')}</h6>
                    <div className="form-check form-switch mb-2">
                      <input
                        className="form-check-input"
                        type="checkbox"
                        id="clusterSwitch"
                        checked={clusterEnabled}
                        onChange={(e) => setClusterEnabled(e.target.checked)}
                      />
                      <label className="form-check-label small" htmlFor="clusterSwitch">
                        {t('মার্কার ক্লাস্টারিং সক্রিয় করুন', 'Enable Marker Clustering')}
                      </label>
                    </div>

                    <div className="form-check form-switch mb-2">
                      <input
                        className="form-check-input"
                        type="checkbox"
                        id="heatmapSwitch"
                        checked={heatmapEnabled}
                        onChange={(e) => setHeatmapEnabled(e.target.checked)}
                      />
                      <label className="form-check-label small" htmlFor="heatmapSwitch">
                        {t('হিট ম্যাপ (Heat Map) প্রদর্শন', 'Enable Intensity Heat Map')}
                      </label>
                    </div>

                    {heatmapEnabled && (
                      <select
                        className="form-select form-select-sm mb-2"
                        value={heatmapSource}
                        onChange={(e) => setHeatmapSource(e.target.value)}
                      >
                        <option value="disasters">{t('দুর্যোগ তীব্রতা হিটম্যাপ', 'Disaster Severity Heatmap')}</option>
                        <option value="damage_assessments">{t('ক্ষয়ক্ষতি হিটম্যাপ', 'Damage Intensity Heatmap')}</option>
                        {canBeneficiary && <option value="beneficiaries">{t('ঝুঁকিপূর্ণ পরিবার হিটম্যাপ', 'Household Vulnerability Heatmap')}</option>}
                      </select>
                    )}

                    <div className="form-check form-switch mb-2">
                      <input
                        className="form-check-input"
                        type="checkbox"
                        id="wmsSwitch"
                        checked={geoserverWmsEnabled}
                        onChange={(e) => setGeoserverWmsEnabled(e.target.checked)}
                      />
                      <label className="form-check-label small" htmlFor="wmsSwitch">
                        {t('GeoServer WMS স্তর যুক্ত করুন', 'Overlay GeoServer WMS Tile Layer')}
                      </label>
                    </div>

                    <div className="mt-2">
                      <label className="form-label small mb-1">{t('স্থানীয় ব্যাসার্ধ ফিল্টার (কিমি)', 'Radius Filter around Picked Point (km)')}</label>
                      <input
                        type="number"
                        className="form-control form-control-sm"
                        placeholder="e.g. 25"
                        value={radiusKm}
                        onChange={(e) => setRadiusKm(e.target.value)}
                      />
                    </div>
                  </div>
                </div>
              )}

              {/* TAB 2: Administrative Area-Based Statistics */}
              {activeTab === 'summary' && (
                <div>
                  <div className="d-flex justify-content-between align-items-center mb-2">
                    <h6 className="fw-bold mb-0">{t('এলাকাভিত্তিক পরিসংখ্যান', 'Area-Based GIS Statistics')}</h6>
                    <select className="form-select form-select-sm w-auto" value={summaryTier} onChange={(e) => setSummaryTier(e.target.value)}>
                      <option value="DIVISION">{t('বিভাগ', 'Division')}</option>
                      <option value="DISTRICT">{t('জেলা', 'District')}</option>
                      <option value="UPAZILA">{t('উপজেলা', 'Upazila')}</option>
                      <option value="UNION">{t('ইউনিয়ন', 'Union')}</option>
                    </select>
                  </div>
                  <div className="table-responsive">
                    <table className="table table-sm table-striped small mb-0">
                      <thead>
                        <tr>
                          <th>{t('এলাকা', 'Area')}</th>
                          <th className="text-end">{t('দুর্যোগ', 'Dis')}</th>
                          <th className="text-end">{t('গুদাম', 'WH')}</th>
                          <th className="text-end">{t('বিতরণ', 'DP')}</th>
                          <th className="text-end">{t('ক্ষতি (টাকা)', 'Verified Loss')}</th>
                        </tr>
                      </thead>
                      <tbody>
                        {(adminSummaryRes?.data?.items || []).slice(0, 20).map((row) => (
                          <tr key={row.administrative_unit_id}>
                            <td className="fw-semibold">{t(row.name_bn, row.name_en)}</td>
                            <td className="text-end">{row.disasters_count}</td>
                            <td className="text-end">{row.warehouses_count}</td>
                            <td className="text-end">{row.distribution_points_count}</td>
                            <td className="text-end">{Number(row.verified_damage_loss_bdt || 0).toLocaleString()}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                </div>
              )}

              {/* TAB 3: Geo-tagging (Point, LineString, Polygon) + Field Report link */}
              {activeTab === 'geotag' && canFeatures && (
                <div>
                  <h6 className="fw-bold mb-2">{t('মাঠ প্রতিবেদন ও জিও-ট্যাগ সংযোগ', 'Field Geo-Tagging & Spatial Features')}</h6>
                  <div className="btn-group btn-group-sm w-100 mb-2">
                    <button
                      type="button"
                      className={`btn ${interactionMode === 'DRAW_POINT' ? 'btn-primary' : 'btn-outline-primary'}`}
                      onClick={() => setInteractionMode('DRAW_POINT')}
                    >
                      Point
                    </button>
                    <button
                      type="button"
                      className={`btn ${interactionMode === 'DRAW_LINESTRING' ? 'btn-primary' : 'btn-outline-primary'}`}
                      onClick={() => setInteractionMode('DRAW_LINESTRING')}
                    >
                      LineString
                    </button>
                    <button
                      type="button"
                      className={`btn ${interactionMode === 'DRAW_POLYGON' ? 'btn-primary' : 'btn-outline-primary'}`}
                      onClick={() => setInteractionMode('DRAW_POLYGON')}
                    >
                      Polygon
                    </button>
                  </div>

                  <form
                    onSubmit={(e) => {
                      e.preventDefault();
                      createFeatureMutation.mutate({
                        ...featureForm,
                        disaster_event_id: featureForm.disaster_event_id || undefined,
                        administrative_unit_id: unionId || upazilaId || districtId || divisionId || undefined,
                      });
                    }}
                  >
                    <div className="mb-2">
                      <select
                        className="form-select form-select-sm"
                        value={featureForm.feature_category}
                        onChange={(e) => setFeatureForm((p) => ({ ...p, feature_category: e.target.value }))}
                      >
                        <option value="GEO_TAG">GEO_TAG</option>
                        <option value="EVACUATION_ROUTE">EVACUATION_ROUTE</option>
                        <option value="EMBANKMENT_LINE">EMBANKMENT_LINE</option>
                        <option value="AFFECTED_ROAD">AFFECTED_ROAD</option>
                        <option value="HAZARD_ZONE">HAZARD_ZONE</option>
                        <option value="RELIEF_CORRIDOR">RELIEF_CORRIDOR</option>
                      </select>
                    </div>
                    <div className="mb-2">
                      <select
                        className="form-select form-select-sm"
                        value={featureForm.disaster_event_id}
                        onChange={(e) => setFeatureForm((p) => ({ ...p, disaster_event_id: e.target.value }))}
                      >
                        <option value="">{t('দুর্যোগ ইভেন্ট সংযুক্ত করুন (ঐচ্ছিক)', 'Link Disaster Event (Optional)')}</option>
                        {(lookups.disasters || []).map((ev) => (
                          <option key={ev.id} value={ev.id}>{t(ev.name_bn || ev.name_en, ev.name_en)} ({ev.disaster_code})</option>
                        ))}
                      </select>
                    </div>
                    <div className="mb-2">
                      <input
                        type="text"
                        required
                        className="form-control form-control-sm"
                        placeholder={t('শিরোনাম (English)', 'Title (English)')}
                        value={featureForm.title_en}
                        onChange={(e) => setFeatureForm((p) => ({ ...p, title_en: e.target.value }))}
                      />
                    </div>
                    <div className="mb-2">
                      <input
                        type="text"
                        className="form-control form-control-sm"
                        placeholder={t('শিরোনাম (বাংলা)', 'Title (Bangla)')}
                        value={featureForm.title_bn}
                        onChange={(e) => setFeatureForm((p) => ({ ...p, title_bn: e.target.value }))}
                      />
                    </div>
                    <div className="small text-muted mb-2">
                      {featureForm.geometry_geojson
                        ? t(`জ্যামিতি প্রস্তুত: ${featureForm.geometry_geojson.type}`, `Geometry captured: ${featureForm.geometry_geojson.type}`)
                        : t('উপরের বাটন চেপে মানচিত্রে আঁকুন।', 'Select Point, LineString, or Polygon above and draw on map.')}
                    </div>
                    <button
                      type="submit"
                      className="btn btn-sm btn-success w-100 mb-3"
                      disabled={!featureForm.geometry_geojson || createFeatureMutation.isPending}
                    >
                      {t('জিও-ট্যাগ সংরক্ষণ করুন', 'Save Spatial Feature')}
                    </button>
                  </form>

                  <h6 className="fw-bold small text-muted">{t('সংরক্ষিত জিও-ট্যাগসমূহ', 'Saved Spatial Features')}</h6>
                  <div className="list-group list-group-flush small">
                    {(spatialFeaturesList?.data || []).slice(0, 6).map((sf) => (
                      <div key={sf.id} className="list-group-item px-0 py-1 d-flex justify-content-between align-items-center">
                        <div>
                          <div className="fw-semibold">{t(sf.title_bn || sf.title_en, sf.title_en)}</div>
                          <div className="text-muted">
                            {sf.geometry_type} {sf.length_km ? `• ${sf.length_km} km` : ''} {sf.area_sq_km ? `• ${sf.area_sq_km} km²` : ''}
                          </div>
                        </div>
                        <button
                          type="button"
                          className="btn btn-sm btn-outline-danger py-0 px-1"
                          onClick={() => deleteFeatureMutation.mutate(sf.id)}
                        >
                          <i className="bi bi-trash" />
                        </button>
                      </div>
                    ))}
                  </div>
                </div>
              )}

              {/* TAB 4: Geo-Fencing & Proximity */}
              {activeTab === 'geofence' && (
                <div>
                  <h6 className="fw-bold mb-2">{t('অবস্থান ও জিও-ফেন্স যাচাই', 'Check Point vs Geo-Fences & Nearest')}</h6>
                  <button
                    type="button"
                    className={`btn btn-sm w-100 mb-2 ${interactionMode === 'PICK_COORDINATE' ? 'btn-warning' : 'btn-outline-warning text-dark'}`}
                    onClick={() => setInteractionMode(interactionMode === 'PICK_COORDINATE' ? 'VIEW' : 'PICK_COORDINATE')}
                  >
                    <i className="bi bi-crosshair me-1"></i>
                    {interactionMode === 'PICK_COORDINATE'
                      ? t('মানচিত্রে যেকোনো স্থানে ক্লিক করুন...', 'Click anywhere on map...')
                      : t('মানচিত্র থেকে অবস্থান নির্বাচন করুন', 'Pick Coordinate on Map')}
                  </button>

                  {fenceEvalResult && (
                    <div className={`alert py-2 px-2 small ${fenceEvalResult.inside_count > 0 ? 'alert-danger' : 'alert-success'}`}>
                      <strong>
                        {fenceEvalResult.inside_count > 0
                          ? t(`${fenceEvalResult.inside_count}টি জিও-ফেন্সের ভেতরে রয়েছে!`, `Inside ${fenceEvalResult.inside_count} active geofence(s)!`)
                          : t('কোনো সতর্কতা জিও-ফেন্সের ভেতরে নয়।', 'Point is outside restricted geofences.')}
                      </strong>
                    </div>
                  )}

                  {nearestResult?.nearest?.length > 0 && (
                    <div className="mb-3">
                      <div className="small fw-semibold mb-1">{t('নিকটতম ত্রাণ গুদামসমূহ', 'Nearest Relief Warehouses')}</div>
                      {nearestResult.nearest.slice(0, 3).map((w) => (
                        <div key={w.id} className="d-flex justify-content-between small border-bottom py-1">
                          <span>{t(w.name_bn || w.name_en, w.name_en)}</span>
                          <span className="badge bg-info text-dark">{w.distance_km} km</span>
                        </div>
                      ))}
                    </div>
                  )}

                  {canGeofences && (
                    <form
                      className="border-top pt-2"
                      onSubmit={(e) => {
                        e.preventDefault();
                        createGeofenceMutation.mutate({
                          ...fenceForm,
                          administrative_unit_id: unionId || upazilaId || districtId || divisionId || undefined,
                        });
                      }}
                    >
                      <h6 className="fw-bold small mb-2">{t('নতুন জিও-ফেন্স তৈরি করুন', 'Create Geo-Fence Perimeter')}</h6>
                      <div className="d-flex gap-1 mb-2">
                        <button
                          type="button"
                          className="btn btn-sm btn-outline-primary flex-fill"
                          onClick={() => setInteractionMode('DRAW_POLYGON')}
                        >
                          {t('পলিগন আঁকুন', 'Draw Polygon')}
                        </button>
                      </div>
                      <input
                        type="text"
                        required
                        className="form-control form-control-sm mb-2"
                        placeholder={t('জিও-ফেন্স নাম (English)', 'Geo-fence name (EN)')}
                        value={fenceForm.name_en}
                        onChange={(e) => setFenceForm((p) => ({ ...p, name_en: e.target.value }))}
                      />
                      <select
                        className="form-select form-select-sm mb-2"
                        value={fenceForm.fence_type}
                        onChange={(e) => setFenceForm((p) => ({ ...p, fence_type: e.target.value }))}
                      >
                        <option value="HAZARD_EXCLUSION">HAZARD_EXCLUSION</option>
                        <option value="EVACUATION_MANDATORY">EVACUATION_MANDATORY</option>
                        <option value="RELIEF_SERVICE_AREA">RELIEF_SERVICE_AREA</option>
                        <option value="WAREHOUSE_BUFFER">WAREHOUSE_BUFFER</option>
                        <option value="DISTRIBUTION_PERIMETER">DISTRIBUTION_PERIMETER</option>
                      </select>
                      {!fenceForm.geometry_geojson && (
                        <div className="mb-2">
                          <label className="form-label small mb-1">{t('বৃত্তাকার ব্যাসার্ধ (মিটার)', 'Circle Radius (meters)')}</label>
                          <input
                            type="number"
                            className="form-control form-control-sm"
                            value={fenceForm.radius_meters}
                            onChange={(e) => setFenceForm((p) => ({ ...p, radius_meters: Number(e.target.value) }))}
                          />
                        </div>
                      )}
                      <button type="submit" className="btn btn-sm btn-danger w-100 mb-2">
                        {t('জিও-ফেন্স সক্রিয় করুন', 'Activate Geo-Fence')}
                      </button>
                    </form>
                  )}

                  <div className="list-group list-group-flush small">
                    {(geofencesList?.data || []).slice(0, 5).map((gf) => (
                      <div key={gf.id} className="list-group-item px-0 py-1 d-flex justify-content-between align-items-center">
                        <div>
                          <div className="fw-semibold">{t(gf.name_bn || gf.name_en, gf.name_en)}</div>
                          <div className="text-muted">{gf.fence_type} • {gf.area_sq_km ?? '—'} km²</div>
                        </div>
                        {canGeofences && (
                          <button
                            type="button"
                            className="btn btn-sm btn-outline-danger py-0 px-1"
                            onClick={() => deleteGeofenceMutation.mutate(gf.id)}
                          >
                            <i className="bi bi-trash" />
                          </button>
                        )}
                      </div>
                    ))}
                  </div>
                </div>
              )}

              {/* TAB 5: Spatial Analysis (Measure + Intersection + Warehouse-Disaster Distance Matrix) */}
              {activeTab === 'tools' && (
                <div>
                  <h6 className="fw-bold mb-2">{t('পরিমাপ ও স্থানিক বিশ্লেষণ', 'Measurement & Spatial Intersection')}</h6>
                  <div className="d-grid gap-2 mb-3">
                    <button
                      type="button"
                      className={`btn btn-sm ${interactionMode === 'MEASURE_LINE' ? 'btn-primary' : 'btn-outline-primary'}`}
                      onClick={() => setInteractionMode('MEASURE_LINE')}
                    >
                      <i className="bi bi-slash-lg me-1"></i>
                      {t('দূরত্ব পরিমাপ (LineString)', 'Measure Distance (LineString)')}
                    </button>
                    <button
                      type="button"
                      className={`btn btn-sm ${interactionMode === 'MEASURE_POLYGON' ? 'btn-primary' : 'btn-outline-primary'}`}
                      onClick={() => setInteractionMode('MEASURE_POLYGON')}
                    >
                      <i className="bi bi-bounding-box-circles me-1"></i>
                      {t('ক্ষেত্রফল পরিমাপ (Polygon)', 'Measure Area (Polygon)')}
                    </button>
                    <button
                      type="button"
                      className={`btn btn-sm ${interactionMode === 'INTERSECT_POLYGON' ? 'btn-dark' : 'btn-outline-dark'}`}
                      onClick={() => setInteractionMode('INTERSECT_POLYGON')}
                    >
                      <i className="bi bi-intersect me-1"></i>
                      {t('আঁকা এলাকার ভেতরের স্থাপনা খুঁজুন', 'Intersect AOI with GIS Layers')}
                    </button>
                  </div>

                  {measureResult && (
                    <div className="card bg-light border-0 p-2 small mb-2">
                      <div className="fw-bold mb-1">{measureResult.measurement_type} ({measureResult.crs})</div>
                      {measureResult.distance_km !== null && (
                        <div>{t('দূরত্ব:', 'Distance:')} <strong>{measureResult.distance_km} km</strong></div>
                      )}
                      {measureResult.area_sq_km !== null && (
                        <div>{t('ক্ষেত্রফল:', 'Area:')} <strong>{measureResult.area_sq_km} km² ({measureResult.area_hectares} ha)</strong></div>
                      )}
                    </div>
                  )}

                  {intersectionResult && (
                    <div className="card bg-light border-0 p-2 small mb-3">
                      <div className="fw-bold mb-1">{t('ছেদকৃত স্থাপনা সারাংশ', 'AOI Intersection Summary')} ({intersectionResult.aoi_area_sq_km} km²)</div>
                      <div>{t('দুর্যোগ:', 'Disasters:')} {intersectionResult.counts?.disasters ?? 0} • {t('গুদাম:', 'Warehouses:')} {intersectionResult.counts?.warehouses ?? 0}</div>
                      <div>{t('বিতরণ কেন্দ্র:', 'Dist. Points:')} {intersectionResult.counts?.distribution_points ?? 0} • {t('সাড়াদান কেন্দ্র:', 'EOCs:')} {intersectionResult.counts?.response_centers ?? 0}</div>
                    </div>
                  )}

                  <div className="border-top pt-2">
                    <h6 className="fw-bold small mb-2">{t('গুদাম থেকে দুর্যোগ দূরত্ব ম্যাট্রিক্স', 'Warehouse to Disaster Distance Matrix')}</h6>
                    {(whDisasterMatrixRes?.data?.matrix || []).slice(0, 3).map((d) => (
                      <div key={d.disaster_event_id} className="border rounded p-2 mb-2 small bg-light">
                        <div className="fw-bold text-danger">{t(d.name_bn, d.name_en)}</div>
                        {(d.nearest_warehouses || []).slice(0, 3).map((w) => (
                          <div key={w.warehouse_id} className="d-flex justify-content-between mt-1">
                            <span className="text-truncate me-2">{t(w.warehouse_name_bn, w.warehouse_name)}</span>
                            <span className="badge bg-info text-dark">{w.distance_km} km</span>
                          </div>
                        ))}
                      </div>
                    ))}
                  </div>
                </div>
              )}

              {/* TAB 6: Official Datasets, Import History & GeoServer */}
              {activeTab === 'boundaries' && (
                <div>
                  <h6 className="fw-bold mb-2">{t('সরকারি সীমানা ডাটাসেট উৎস', 'Official Dataset Provenance')}</h6>
                  {(summary.dataset_sources || []).map((ds) => (
                    <div key={ds.id} className="border rounded p-2 mb-2 small bg-light">
                      <div className="fw-semibold">{ds.title_en}</div>
                      <div>{t('প্রকাশক:', 'Publisher:')} {ds.publisher}</div>
                      <div>{t('সংস্করণ/CRS:', 'Version/CRS:')} {ds.version} • {ds.crs} • {ds.validation_status}</div>
                      <div>{t('লাইসেন্স:', 'License:')} {ds.license}</div>
                    </div>
                  ))}

                  <div className="border rounded p-2 mb-2 small">
                    <div className="fw-semibold">GeoServer Workspace: <code>{gsConfig.workspace}</code></div>
                    <div className="text-muted">Store: <code>{gsConfig.datastore}</code> • Scope: <code>{gsConfig.cql_scope_filter}</code></div>
                  </div>

                  {boundaryHistoryRes?.data?.length > 0 && (
                    <div className="mb-3">
                      <h6 className="fw-bold small text-muted">{t('সাম্প্রতিক সীমানা আপডেট ইতিহাস', 'Recent Boundary Import History')}</h6>
                      {boundaryHistoryRes.data.slice(0, 4).map((h) => (
                        <div key={h.id} className="small border-bottom py-1 d-flex justify-content-between">
                          <span>{h.administrative_unit?.name_en} ({h.action_type})</span>
                          <span className="text-muted">{h.new_version}</span>
                        </div>
                      ))}
                    </div>
                  )}

                  {canImport && (
                    <form onSubmit={handleBoundaryImportSubmit} className="border-top pt-2">
                      <h6 className="fw-bold small mb-2">{t('সরকারি GeoJSON সীমানা আমদানি', 'Import Official GeoJSON Boundaries')}</h6>
                      <input
                        type="text"
                        required
                        className="form-control form-control-sm mb-1"
                        placeholder="Publisher (e.g. BBS / LGED)"
                        value={boundaryImportForm.publisher}
                        onChange={(e) => setBoundaryImportForm((p) => ({ ...p, publisher: e.target.value }))}
                      />
                      <div className="row g-1 mb-1">
                        <div className="col-4">
                          <input
                            type="text"
                            required
                            className="form-control form-control-sm"
                            placeholder="Version"
                            value={boundaryImportForm.version}
                            onChange={(e) => setBoundaryImportForm((p) => ({ ...p, version: e.target.value }))}
                          />
                        </div>
                        <div className="col-4">
                          <input
                            type="date"
                            className="form-control form-control-sm"
                            value={boundaryImportForm.publication_date}
                            onChange={(e) => setBoundaryImportForm((p) => ({ ...p, publication_date: e.target.value }))}
                          />
                        </div>
                        <div className="col-4">
                          <input
                            type="text"
                            required
                            className="form-control form-control-sm"
                            placeholder="EPSG:4326"
                            value={boundaryImportForm.crs}
                            onChange={(e) => setBoundaryImportForm((p) => ({ ...p, crs: e.target.value }))}
                          />
                        </div>
                      </div>
                      <textarea
                        rows={3}
                        required
                        className="form-control form-control-sm mb-2 font-monospace"
                        placeholder='{"type":"FeatureCollection","features":[...]}'
                        value={boundaryImportForm.geojsonText}
                        onChange={(e) => setBoundaryImportForm((p) => ({ ...p, geojsonText: e.target.value }))}
                      />
                      <button
                        type="submit"
                        className="btn btn-sm btn-primary w-100"
                        disabled={importBoundariesMutation.isPending}
                      >
                        {t('সরকারি সীমানা আমদানি করুন', 'Import Official Boundaries')}
                      </button>
                    </form>
                  )}
                </div>
              )}
            </div>
          </div>
        </div>
      </div>
    </div>
  );
};

export default GisDashboardPage;
