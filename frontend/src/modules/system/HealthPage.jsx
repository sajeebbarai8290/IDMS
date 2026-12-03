import React from 'react';
import { useQuery } from '@tanstack/react-query';
import axiosClient from '../../api/axiosClient';
import { ENDPOINTS } from '../../api/endpoints';
import { useLanguage } from '../../contexts/LanguageContext';
import Loader from '../../components/common/Loader';
import Button from '../../components/common/Button';
import AlertBanner from '../../components/common/AlertBanner';

export const HealthPage = () => {
  const { t } = useLanguage();

  const { data, isLoading, isError, error, refetch, isFetching } = useQuery({
    queryKey: ['systemHealthDetail'],
    queryFn: () => axiosClient.get(ENDPOINTS.HEALTH),
  });

  if (isLoading) {
    return (
      <Loader
        message={t('সিস্টেম স্বাস্থ্য পর্যবেক্ষণ করা হচ্ছে...', 'Checking system health & infrastructure status...')}
        messageEn="Checking system health & infrastructure status..."
      />
    );
  }

  const checks = data?.checks || {};
  const isHealthy = data?.status === 'healthy';

  return (
    <div>
      <div className="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 pb-2 border-bottom">
        <div>
          <h3 className="fw-bold text-secondary mb-1">
            {t('সিস্টেম স্বাস্থ্য ও অবকাঠামো মনিটর', 'System Health & Infrastructure Monitor')}
          </h3>
          <p className="text-muted small mb-0">
            {t(
              'রিয়েল-টাইম ডাটাবেস, পোস্টজিআইএস, রেডিস এবং কীক্লোক আইএএম অবস্থা',
              'Real-time PostgreSQL, PostGIS, Redis, and Keycloak IAM status'
            )}
          </p>
        </div>
        <div className="mt-2 mt-md-0">
          <Button
            variant="outline-success"
            size="sm"
            icon="bi-arrow-clockwise"
            onClick={() => refetch()}
            isLoading={isFetching}
          >
            {t('পুনরায় যাচাই করুন', 'Refresh')}
          </Button>
        </div>
      </div>

      {isError && (
        <AlertBanner
          variant="danger"
          title={t('সার্ভার সংযোগে ত্রুটি', 'Server Connection Error')}
          message={
            error?.message ||
            t('ব্যাকএন্ড এপিআই সার্ভারে সংযোগ স্থাপন করা যায়নি।', 'Unable to connect to the backend API server.')
          }
        />
      )}

      {/* Main Status Hero */}
      <div className={`alert ${isHealthy ? 'alert-success' : 'alert-warning'} p-4 rounded-3 border-0 shadow-sm mb-4`}>
        <div className="d-flex align-items-center gap-3">
          <div className={`p-3 rounded-circle ${isHealthy ? 'bg-success text-white' : 'bg-warning text-dark'}`}>
            <i className={`bi ${isHealthy ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill'} fs-2`}></i>
          </div>
          <div>
            <h4 className="fw-bold mb-1">
              {t('সিস্টেম স্ট্যাটাস:', 'System Status:')}{' '}
              {isHealthy
                ? t('সকল সেবা সচল (Operational)', 'All Services Operational')
                : t('আংশিক সচল (Degraded / Standby)', 'Degraded / Standby')}
            </h4>
            <div className="small opacity-75">
              {t('সার্ভিস:', 'Service:')} {data?.service} | {t('সংস্করণ:', 'Version:')} {data?.version} |{' '}
              {t('পরিবেশ:', 'Environment:')} {data?.environment} | {t('পিএইচপি:', 'PHP:')} {data?.php_version}
            </div>
            <div className="small text-muted mt-1">
              {t('যাচাইয়ের সময়:', 'Checked at:')} {data?.timestamp}
            </div>
          </div>
        </div>
      </div>

      {/* Infrastructure Details */}
      <div className="row g-4">
        {/* PostgreSQL & PostGIS */}
        <div className="col-12 col-md-4">
          <div className="idms-card h-100 p-4">
            <div className="d-flex align-items-center justify-content-between mb-3">
              <div className="d-flex align-items-center gap-2">
                <i className="bi bi-database-fill fs-3 text-primary"></i>
                <h5 className="fw-bold mb-0">PostgreSQL 16</h5>
              </div>
              <span className={`badge ${checks.database?.status === 'UP' ? 'bg-success' : 'bg-danger'}`}>
                {checks.database?.status || 'DOWN'}
              </span>
            </div>
            <ul className="list-unstyled small text-secondary mb-0">
              <li className="mb-2">
                <strong>{t('ড্রাইভার:', 'Driver:')} </strong>
                {checks.database?.connection || 'pgsql'}
              </li>
              <li className="mb-2">
                <strong>{t('লেটেন্সি:', 'Latency:')} </strong>
                {checks.database?.latency_ms ? `${checks.database.latency_ms} ms` : 'N/A'}
              </li>
              <li className="mb-2">
                <strong>{t('PostGIS এক্সটেনশন:', 'PostGIS Extension:')} </strong>
                {checks.database?.postgis_enabled ? (
                  <span className="badge bg-success ms-1">{t('সক্রিয়', 'Active')}</span>
                ) : (
                  <span className="badge bg-info ms-1">{t('কনফিগারড (প্রস্তুত)', 'Configured (Ready)')}</span>
                )}
              </li>
              <li className="text-muted">
                {t(
                  'স্পেশাল কোঅর্ডিনেট সিস্টেম: WGS84 (EPSG:4326) / BTM (EPSG:3106)',
                  'Spatial Coordinate Systems: WGS84 (EPSG:4326) / BTM (EPSG:3106)'
                )}
              </li>
            </ul>
          </div>
        </div>

        {/* Redis Cache & Queues */}
        <div className="col-12 col-md-4">
          <div className="idms-card h-100 p-4">
            <div className="d-flex align-items-center justify-content-between mb-3">
              <div className="d-flex align-items-center gap-2">
                <i className="bi bi-hdd-network-fill fs-3 text-warning"></i>
                <h5 className="fw-bold mb-0">Redis 7 (Predis)</h5>
              </div>
              <span className={`badge ${checks.cache_redis?.status === 'UP' ? 'bg-success' : 'bg-danger'}`}>
                {checks.cache_redis?.status || 'DOWN'}
              </span>
            </div>
            <ul className="list-unstyled small text-secondary mb-0">
              <li className="mb-2">
                <strong>{t('ক্যাশ ড্রাইভার:', 'Cache Driver:')} </strong>
                {checks.cache_redis?.driver || 'redis'}
              </li>
              <li className="mb-2">
                <strong>{t('লেটেন্সি:', 'Latency:')} </strong>
                {checks.cache_redis?.latency_ms ? `${checks.cache_redis.latency_ms} ms` : 'N/A'}
              </li>
              <li className="mb-2">
                <strong>{t('সার্ভিস দায়িত্ব:', 'Responsibilities:')} </strong>
                {t('সেশন, জেডব্লিউকেএস ক্যাশ, ব্যাকগ্রাউন্ড কিউ', 'Sessions, JWKS Cache, Background Queues')}
              </li>
              <li className="text-muted">
                {t('ক্লায়েন্ট: predis/predis (PHP ৮.৪ সামঞ্জস্যপূর্ণ)', 'Client: predis/predis (PHP 8.4 compatible)')}
              </li>
            </ul>
          </div>
        </div>

        {/* Keycloak Sovereign IAM */}
        <div className="col-12 col-md-4">
          <div className="idms-card h-100 p-4">
            <div className="d-flex align-items-center justify-content-between mb-3">
              <div className="d-flex align-items-center gap-2">
                <i className="bi bi-shield-lock-fill fs-3 text-success"></i>
                <h5 className="fw-bold mb-0">Keycloak 24+ IAM</h5>
              </div>
              <span className={`badge ${checks.keycloak_iam?.status === 'UP' ? 'bg-success' : 'bg-info'}`}>
                {checks.keycloak_iam?.status || 'STANDBY'}
              </span>
            </div>
            <ul className="list-unstyled small text-secondary mb-0">
              <li className="mb-2">
                <strong>{t('রিয়েলম:', 'Realm:')} </strong>
                {checks.keycloak_iam?.realm || 'idms-gov-realm'}
              </li>
              <li className="mb-2">
                <strong>{t('টোকেন স্ট্যান্ডার্ড:', 'Token Standard:')} </strong>
                RFC 7519 (RS256 JWT)
              </li>
              <li className="mb-2">
                <strong>{t('নিরাপত্তা স্তর:', 'Security Level:')} </strong>
                {t('MFA (TOTP + সরকারি SMS গেটওয়ে)', 'MFA (TOTP + Govt SMS Gateway)')}
              </li>
              <li className="text-muted">
                {t(
                  'সার্ভিস টাইপ: কেন্দ্রীভূত পরিচয় প্রমাণীকরণ (Centralized IdP)',
                  'Service Type: Centralized Identity Provider (IdP)'
                )}
              </li>
            </ul>
          </div>
        </div>
      </div>
    </div>
  );
};

export default HealthPage;
