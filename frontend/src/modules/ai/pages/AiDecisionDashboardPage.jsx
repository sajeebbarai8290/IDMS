import React, { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import aiApi from '../../../api/aiApi';
import reportingApi from '../../../api/reportingApi';
import { useLanguage } from '../../../contexts/LanguageContext';
import { useAuth } from '../../../hooks/useAuth';
import Loader from '../../../components/common/Loader';
import AlertBanner from '../../../components/common/AlertBanner';
import ReportingFilterBar from '../../reporting/components/ReportingFilterBar';
import AiGovernanceBanner from '../components/AiGovernanceBanner';
import { canGenerateAiReports, formatAiApiError } from '../utils/aiPermissions';

const SEVERITY_BADGE = {
  CRITICAL: 'bg-danger',
  HIGH: 'bg-danger',
  WARNING: 'bg-warning text-dark',
  MEDIUM: 'bg-warning text-dark',
  INFO: 'bg-info text-dark',
  MODERATE: 'bg-info text-dark',
  LOW: 'bg-success',
  HEALTHY: 'bg-success',
};

export const AiDecisionDashboardPage = () => {
  const { t } = useLanguage();
  const { user } = useAuth();
  const queryClient = useQueryClient();
  const [filters, setFilters] = useState({});
  const canAcknowledge = canGenerateAiReports(user);

  const lookupsQuery = useQuery({
    queryKey: ['reporting-lookups'],
    queryFn: () => reportingApi.getLookups(),
  });

  const dashboardQuery = useQuery({
    queryKey: ['ai-decision-dashboard', filters],
    queryFn: () => aiApi.getDashboard(filters),
  });

  const snapshotsQuery = useQuery({
    queryKey: ['ai-snapshots'],
    queryFn: () => aiApi.getSnapshots({ per_page: 10 }),
  });

  const ackMutation = useMutation({
    mutationFn: ({ id, review_status }) => aiApi.acknowledgeSnapshot(id, { review_status }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['ai-snapshots'] });
      queryClient.invalidateQueries({ queryKey: ['ai-decision-dashboard'] });
    },
  });

  const persistSnapshotMutation = useMutation({
    mutationFn: () => aiApi.getPredictions({ ...filters, persist_snapshots: true }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['ai-snapshots'] });
      queryClient.invalidateQueries({ queryKey: ['ai-decision-dashboard'] });
    },
  });

  if (dashboardQuery.isLoading) {
    return <Loader message={t('এআই সিদ্ধান্ত সহায়তা ড্যাশবোর্ড লোড হচ্ছে...', 'Loading AI Decision-Support Dashboard...')} />;
  }

  if (dashboardQuery.isError) {
    return (
      <div className="container-fluid py-3">
        <AlertBanner
          type="danger"
          message={formatAiApiError(dashboardQuery.error, t('এআই ড্যাশবোর্ড লোড করতে ব্যর্থ হয়েছে।', 'Failed to load AI decision dashboard.'))}
        />
      </div>
    );
  }

  const data = dashboardQuery.data?.data || {};
  const governance = data.governance || {};
  const provider = data.provider || {};
  const trends = data.trends_and_analysis || {};
  const predictions = data.predictions || {};
  const dataQuality = data.data_quality_warnings || [];
  const assessments = data.suggested_further_assessments || [];
  const planning = data.suggested_resource_planning || [];
  const transparency = data.transparency || {};
  const snapshots = snapshotsQuery.data?.data || [];

  const popEst = predictions.affected_population_estimates || {};
  const reliefEst = predictions.relief_demand_forecast || {};
  const resEst = predictions.resource_requirement_forecast || {};
  const stockShortages = predictions.inventory_shortage_forecast?.items || [];
  const projectRisks = predictions.project_delay_risk?.items || [];
  const riskDistricts = predictions.disaster_risk_indicators?.districts || [];

  return (
    <div className="container-fluid py-2">
      <div className="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
          <h4 className="fw-bold mb-1">
            <i className="bi bi-cpu-fill text-primary me-2"></i>
            {t('এআই সিদ্ধান্ত সহায়তা ও পূর্বাভাস ড্যাশবোর্ড', 'AI Decision-Support & Predictive Analytics Dashboard')}
          </h4>
          <p className="text-muted small mb-0">
            {t('প্রবণতা বিশ্লেষণ, ঝুঁকি সূচক, পূর্বাভাস ও ডেটা মান সতর্কতা (মানব-অনুমোদন বাধ্যতামূলক)', 'Trends, risk indicators, forecasts, and data quality alerts (Human authorization required)')}
          </p>
        </div>
        {canAcknowledge && (
          <button
            type="button"
            className="btn btn-sm btn-outline-primary"
            disabled={persistSnapshotMutation.isPending}
            onClick={() => persistSnapshotMutation.mutate()}
          >
            <i className="bi bi-camera me-1"></i>
            {persistSnapshotMutation.isPending ? t('সংরক্ষণ হচ্ছে...', 'Saving...') : t('পূর্বাভাস স্ন্যাপশট সংরক্ষণ', 'Save Forecast Snapshot')}
          </button>
        )}
      </div>

      <AiGovernanceBanner provider={provider} governance={governance} />

      <ReportingFilterBar
        lookups={lookupsQuery.data?.data || {}}
        filters={filters}
        onChange={setFilters}
        onReset={() => setFilters({})}
      />

      {/* Predictive Summary Cards: Explicit Actual vs Estimate Separation */}
      <div className="row g-3 mb-4">
        <div className="col-md-6 col-xl-3">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-body">
              <div className="d-flex justify-content-between align-items-center mb-1">
                <span className="small text-muted fw-semibold">{t('গড় দুর্যোগ ঝুঁকি সূচক', 'Avg Disaster Risk Index')}</span>
                <span className="badge bg-info-subtle text-dark border">{t('পূর্বাভাস', 'ESTIMATE')}</span>
              </div>
              <h3 className="fw-bold mb-1">{predictions.disaster_risk_indicators?.average_risk_score ?? 0} / 100</h3>
              <div className="small text-muted">
                {t('সক্রিয় দুর্যোগ (প্রকৃত):', 'Active disasters (Actual):')} <strong>{trends.disaster_trends?.active_disasters ?? 0}</strong>
              </div>
            </div>
          </div>
        </div>

        <div className="col-md-6 col-xl-3">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-body">
              <div className="d-flex justify-content-between align-items-center mb-1">
                <span className="small text-muted fw-semibold">{t('সম্ভাব্য ক্ষতিগ্রস্ত জনসংখ্যা', 'Potentially Affected Population')}</span>
                <span className="badge bg-info-subtle text-dark border">{t('±১৫% অনুমান', '±15% EST')}</span>
              </div>
              <h3 className="fw-bold mb-1">{Number(popEst.estimated_potentially_affected_population || 0).toLocaleString()}</h3>
              <div className="small text-muted">
                {t('নথিভুক্ত প্রকৃত:', 'Reported Actual:')} <strong>{Number(popEst.actual_reported_affected_population || 0).toLocaleString()}</strong>
              </div>
            </div>
          </div>
        </div>

        <div className="col-md-6 col-xl-3">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-body">
              <div className="d-flex justify-content-between align-items-center mb-1">
                <span className="small text-muted fw-semibold">{t('৭ দিনের ত্রাণ চাহিদা পূর্বাভাস', '7-Day Relief Demand Forecast')}</span>
                <span className="badge bg-warning-subtle text-dark border">{t('পূর্বাভাস', 'FORECAST')}</span>
              </div>
              <h3 className="fw-bold mb-1">{Number(reliefEst.forecast_7_day_demand_units || 0).toLocaleString()}</h3>
              <div className="small text-muted">
                {t('বর্তমান গুদাম মজুদ (প্রকৃত):', 'Available Stock (Actual):')} <strong>{Number(reliefEst.actual_available_warehouse_units || 0).toLocaleString()}</strong>
              </div>
            </div>
          </div>
        </div>

        <div className="col-md-6 col-xl-3">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-body">
              <div className="d-flex justify-content-between align-items-center mb-1">
                <span className="small text-muted fw-semibold">{t('সম্পদ ও প্রকল্প ঝুঁকি', 'Resource & Delay Risks')}</span>
                <span className="badge bg-danger-subtle text-danger border">{t('সতর্কতা', 'ADVISORY')}</span>
              </div>
              <h3 className="fw-bold mb-1">{resEst.estimated_asset_shortfall ?? 0} {t('সম্পদ ঘাটতি', 'Asset Gap')}</h3>
              <div className="small text-muted">
                {t('উচ্চ বিলম্ব ঝুঁকি প্রকল্প:', 'High Delay-Risk Projects:')} <strong>{predictions.project_delay_risk?.high_risk_count ?? 0}</strong>
              </div>
            </div>
          </div>
        </div>
      </div>

      {/* Trends, Unusual Patterns & Data Quality Warnings */}
      <div className="row g-3 mb-4">
        <div className="col-lg-6">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-header bg-white fw-semibold">
              <i className="bi bi-graph-up-arrow text-primary me-2"></i>
              {t('অস্বাভাবিক ধারা ও প্রবণতা বিশ্লেষণ', 'Trends & Unusual Pattern Detection')}
            </div>
            <div className="card-body">
              <div className="row g-2 mb-3 small">
                <div className="col-6">
                  <div className="p-2 bg-light rounded">
                    <div className="text-muted">{t('দুর্যোগ প্রবণতা', 'Disaster Trend')}</div>
                    <div className="fw-bold">{trends.disaster_trends?.trend_direction} ({trends.disaster_trends?.change_pct ?? 0}%)</div>
                  </div>
                </div>
                <div className="col-6">
                  <div className="p-2 bg-light rounded">
                    <div className="text-muted">{t('ত্রাণ বিতরণ হার', 'Relief Execution')}</div>
                    <div className="fw-bold">{trends.relief_requirement_changes?.distribution_progress_pct ?? 0}%</div>
                  </div>
                </div>
                <div className="col-6">
                  <div className="p-2 bg-light rounded">
                    <div className="text-muted">{t('যাচাইকৃত ক্ষতি (ডি-ফর্ম)', 'Verified Damage Loss')}</div>
                    <div className="fw-bold">৳ {Number(trends.damage_patterns?.verified_estimated_loss_bdt || 0).toLocaleString()}</div>
                  </div>
                </div>
                <div className="col-6">
                  <div className="p-2 bg-light rounded">
                    <div className="text-muted">{t('সম্পদ প্রস্তুতি', 'Asset Readiness')}</div>
                    <div className="fw-bold">{trends.resource_availability?.readiness_pct ?? 0}%</div>
                  </div>
                </div>
              </div>

              {(trends.unusual_patterns || []).length === 0 ? (
                <div className="text-muted small">{t('কোনো অস্বাভাবিক ডেটা প্যাটার্ন শনাক্ত হয়নি।', 'No unusual data patterns detected in current scope.')}</div>
              ) : (
                trends.unusual_patterns.map((anom) => (
                  <div key={anom.code} className="alert alert-warning py-2 px-3 small mb-2">
                    <div className="fw-bold">{t(anom.title_bn, anom.title_en)}</div>
                    <div>{t(anom.detail_bn, anom.detail_en)}</div>
                  </div>
                ))
              )}
            </div>
          </div>
        </div>

        <div className="col-lg-6">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-header bg-white fw-semibold">
              <i className="bi bi-exclamation-diamond-fill text-warning me-2"></i>
              {t('ডেটা মান ও অসঙ্গতি সতর্কতা', 'Data Quality & Completeness Warnings')}
            </div>
            <div className="card-body">
              {dataQuality.length === 0 ? (
                <div className="text-success small">
                  <i className="bi bi-check-circle me-1"></i>
                  {t('অনুমোদিত অধিক্ষেত্রে কোনো উল্লেখযোগ্য ডেটা ঘাটতি নেই।', 'No significant missing or inconsistent records detected.')}
                </div>
              ) : (
                <ul className="list-group list-group-flush small">
                  {dataQuality.map((w, idx) => (
                    <li key={idx} className="list-group-item px-0 d-flex justify-content-between align-items-start gap-2">
                      <span>{t(w.message_bn, w.message_en)}</span>
                      <span className={`badge ${SEVERITY_BADGE[w.severity] || 'bg-secondary'}`}>{w.severity}</span>
                    </li>
                  ))}
                </ul>
              )}
            </div>
          </div>
        </div>
      </div>

      {/* Inventory Shortage Forecast & Project Delay Risk */}
      <div className="row g-3 mb-4">
        <div className="col-lg-6">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-header bg-white fw-semibold">
              <i className="bi bi-box-seam text-danger me-2"></i>
              {t('গুদাম মজুদ ঘাটতি পূর্বাভাস', 'Inventory Shortage Forecast')}
            </div>
            <div className="card-body p-0">
              {stockShortages.length === 0 ? (
                <div className="p-3 small text-muted">{t('কোনো স্বল্প মেয়াদী ঘাটতি ঝুঁকি নেই।', 'No near-term inventory shortage risks forecasted.')}</div>
              ) : (
                <div className="table-responsive">
                  <table className="table table-sm table-hover mb-0 small">
                    <thead className="table-light">
                      <tr>
                        <th>{t('গুদাম', 'Warehouse')}</th>
                        <th>{t('পণ্য', 'Commodity')}</th>
                        <th className="text-end">{t('লভ্য', 'Available')}</th>
                        <th className="text-end">{t('আনুমানিক দিন', 'Est. Days')}</th>
                        <th>{t('ঝুঁকি', 'Risk')}</th>
                      </tr>
                    </thead>
                    <tbody>
                      {stockShortages.map((item, i) => (
                        <tr key={i}>
                          <td>{t(item.warehouse_name_bn || item.warehouse_name, item.warehouse_name)}</td>
                          <td>{t(item.commodity_name_bn, item.commodity_name_en)}</td>
                          <td className="text-end">{item.actual_available_qty} {item.unit_of_measure}</td>
                          <td className="text-end">{item.estimated_days_of_supply}d</td>
                          <td><span className={`badge ${SEVERITY_BADGE[item.shortage_risk] || 'bg-secondary'}`}>{item.shortage_risk}</span></td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </div>
          </div>
        </div>

        <div className="col-lg-6">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-header bg-white fw-semibold">
              <i className="bi bi-clock-history text-warning me-2"></i>
              {t('প্রকল্প বিলম্ব ঝুঁকি সূচক', 'Project Delay Risk Indicators')}
            </div>
            <div className="card-body p-0">
              {projectRisks.length === 0 ? (
                <div className="p-3 small text-muted">{t('কোনো প্রকল্পে বিলম্ব ঝুঁকি শনাক্ত হয়নি।', 'No elevated project delay risks detected.')}</div>
              ) : (
                <div className="table-responsive">
                  <table className="table table-sm table-hover mb-0 small">
                    <thead className="table-light">
                      <tr>
                        <th>{t('প্রকল্প কোড', 'Code')}</th>
                        <th>{t('শিরোনাম', 'Project')}</th>
                        <th className="text-end">{t('ভৌত অগ্রগতি', 'Physical %')}</th>
                        <th className="text-end">{t('ব্যবধান', 'Schedule Lag')}</th>
                        <th>{t('ঝুঁকি', 'Risk')}</th>
                      </tr>
                    </thead>
                    <tbody>
                      {projectRisks.map((p) => (
                        <tr key={p.project_id}>
                          <td className="fw-semibold">{p.project_code}</td>
                          <td>{t(p.title_bn, p.title_en)}</td>
                          <td className="text-end">{p.actual_physical_progress_pct}%</td>
                          <td className="text-end">{p.schedule_lag_pct}%</td>
                          <td><span className={`badge ${SEVERITY_BADGE[p.delay_risk] || 'bg-secondary'}`}>{p.delay_risk}</span></td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </div>
          </div>
        </div>
      </div>

      {/* Suggested Further Assessments & Resource Planning + District Risk */}
      <div className="row g-3 mb-4">
        <div className="col-lg-6">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-header bg-white fw-semibold">
              <i className="bi bi-compass text-primary me-2"></i>
              {t('পরবর্তী মূল্যায়ন ও সম্পদ পরিকল্পনা পরামর্শ (মানব-পর্যালোচনা)', 'Suggested Assessments & Resource Planning (Advisory)')}
            </div>
            <div className="card-body small">
              {assessments.length === 0 && planning.length === 0 && (
                <div className="text-muted">{t('বর্তমান অধিক্ষেত্রে অতিরিক্ত পদক্ষেপের পরামর্শ নেই।', 'No immediate follow-up assessment or resource gap suggestions.')}</div>
              )}
              {assessments.map((a) => (
                <div key={a.administrative_unit_id} className="border-start border-3 border-danger ps-2 mb-2">
                  <div className="fw-bold">{t(a.name_bn, a.name_en)}</div>
                  <div className="text-muted">{t(a.reason_bn, a.reason_en)}</div>
                </div>
              ))}
              {planning.map((pl, idx) => (
                <div key={idx} className="border-start border-3 border-primary ps-2 mb-2">
                  <div className="fw-bold">{t(pl.title_bn, pl.title_en)}</div>
                  <div className="text-muted">{t(pl.detail_bn, pl.detail_en)}</div>
                </div>
              ))}
            </div>
          </div>
        </div>

        <div className="col-lg-6">
          <div className="card border-0 shadow-sm h-100">
            <div className="card-header bg-white fw-semibold">
              <i className="bi bi-geo-alt-fill text-danger me-2"></i>
              {t('জেলাভিত্তিক ঝুঁকি সূচক (শীর্ষ)', 'District Disaster Risk Indicators')}
            </div>
            <div className="card-body p-0">
              {riskDistricts.length === 0 ? (
                <div className="p-3 small text-muted">{t('কোনো জেলা ডেটা নেই।', 'No district risk metrics available.')}</div>
              ) : (
                <div className="table-responsive">
                  <table className="table table-sm mb-0 small">
                    <thead className="table-light">
                      <tr>
                        <th>{t('জেলা', 'District')}</th>
                        <th className="text-end">{t('ঝুঁকি স্কোর', 'Risk Score')}</th>
                        <th>{t('স্তর', 'Level')}</th>
                      </tr>
                    </thead>
                    <tbody>
                      {riskDistricts.map((d) => (
                        <tr key={d.administrative_unit_id}>
                          <td>{t(d.name_bn, d.name_en)}</td>
                          <td className="text-end fw-semibold">{d.risk_score} / 100</td>
                          <td><span className={`badge ${SEVERITY_BADGE[d.risk_level] || 'bg-secondary'}`}>{d.risk_level}</span></td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
            </div>
          </div>
        </div>
      </div>

      {/* Persisted Advisory Snapshots for Officer Acknowledgement */}
      {snapshots.length > 0 && (
        <div className="card border-0 shadow-sm mb-4">
          <div className="card-header bg-white fw-semibold">
            <i className="bi bi-clipboard-check text-success me-2"></i>
            {t('সংরক্ষিত পূর্বাভাস স্ন্যাপশট ও কর্মকর্তা পর্যালোচনা', 'Saved Forecast Snapshots & Officer Acknowledgement')}
          </div>
          <div className="table-responsive">
            <table className="table table-sm mb-0 small">
              <thead className="table-light">
                <tr>
                  <th>{t('নম্বর', 'Snapshot No')}</th>
                  <th>{t('শিরোনাম', 'Advisory')}</th>
                  <th>{t('অবস্থা', 'Review Status')}</th>
                  <th>{t('আত্মবিশ্বাস', 'Confidence')}</th>
                  <th className="text-end">{t('কার্যক্রম', 'Action')}</th>
                </tr>
              </thead>
              <tbody>
                {snapshots.map((snap) => (
                  <tr key={snap.id}>
                    <td className="fw-semibold">{snap.snapshot_no}</td>
                    <td>{t(snap.title_bn, snap.title_en)}</td>
                    <td><span className="badge bg-secondary-subtle text-dark border">{snap.review_status}</span></td>
                    <td>{Math.round((snap.confidence_score || 0) * 100)}%</td>
                    <td className="text-end">
                      {canAcknowledge && snap.review_status === 'PENDING_REVIEW' && (
                        <div className="btn-group btn-group-sm">
                          <button
                            type="button"
                            className="btn btn-outline-success"
                            onClick={() => ackMutation.mutate({ id: snap.id, review_status: 'ACKNOWLEDGED' })}
                          >
                            {t('অবহিত', 'Acknowledge')}
                          </button>
                          <button
                            type="button"
                            className="btn btn-outline-secondary"
                            onClick={() => ackMutation.mutate({ id: snap.id, review_status: 'DISMISSED' })}
                          >
                            {t('বাতিল', 'Dismiss')}
                          </button>
                        </div>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* AI Transparency Footer */}
      <div className="card border-0 bg-light small">
        <div className="card-body">
          <div className="fw-bold mb-1">
            <i className="bi bi-info-circle me-1"></i>
            {t('স্বচ্ছতা ও তথ্যসূত্র (AI Transparency)', 'AI Transparency, Data Sources & Limitations')}
          </div>
          <div><strong>{t('তথ্যসূত্র:', 'Data Sources:')}</strong> {(transparency.data_sources || []).join(', ')}</div>
          <div><strong>{t('অনুমানসমূহ:', 'Assumptions:')}</strong> {(transparency.assumptions || []).join(' ')}</div>
          <div><strong>{t('সীমাবদ্ধতা:', 'Limitations:')}</strong> {t(transparency.limitations_bn, transparency.limitations_en)}</div>
        </div>
      </div>
    </div>
  );
};

export default AiDecisionDashboardPage;
