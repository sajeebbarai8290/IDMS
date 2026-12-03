import React from 'react';
import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { useAuth } from '../../hooks/useAuth';
import { useLanguage } from '../../contexts/LanguageContext';
import { notificationApi } from '../../api/notificationApi';
import Badge from '../common/Badge';

export const Header = ({ toggleSidebar, sidebarCollapsed }) => {
  const { user, isAuthenticated, logout } = useAuth();
  const { lang, setLang, t } = useLanguage();

  const { data: inboxRes } = useQuery({
    queryKey: ['notifications', 'inbox', 'header-badge'],
    queryFn: () => notificationApi.getInbox({ unread_only: 'true', per_page: 1 }),
    enabled: isAuthenticated,
    staleTime: 30000,
    retry: false,
  });

  const unreadCount = inboxRes?.meta?.unread_count ?? 0;

  const scope = user?.administrativeScope;

  return (
    <header className="idms-header d-flex align-items-center justify-content-between px-3">
      <div className="d-flex align-items-center gap-3">
        <button
          type="button"
          className="btn btn-sm btn-outline-secondary d-inline-flex align-items-center justify-content-center"
          onClick={toggleSidebar}
          aria-label={t('নেভিগেশন টগল করুন', 'Toggle navigation')}
          aria-expanded={!sidebarCollapsed}
          title={t('সাইডবার লুকান/দেখান', 'Collapse / Expand Sidebar')}
        >
          <i className={`bi ${sidebarCollapsed ? 'bi-layout-sidebar-inset' : 'bi-list'} fs-5`}></i>
        </button>

        <Link to="/dashboard" className="text-decoration-none d-flex align-items-center gap-2">
          <img
            src="/govt-logo.svg"
            alt={t('গণপ্রজাতন্ত্রী বাংলাদেশ সরকার', 'Government of Bangladesh')}
            className="idms-brand-logo"
          />
          <div>
            <div className="idms-brand-title">{t('আইডিএমএস | IDMS', 'IDMS')}</div>
            <div className="idms-brand-subtitle d-none d-sm-block">
              {t('দুর্যোগ ব্যবস্থাপনা ও ত্রাণ মন্ত্রণালয়', 'Ministry of Disaster Management & Relief')}
            </div>
          </div>
        </Link>
      </div>

      <div className="d-flex align-items-center gap-3">
        {/* Active Administrative Scope Indicator */}
        {isAuthenticated && scope && (
          <div className="d-none d-lg-flex align-items-center gap-2 px-3 py-1 bg-light border rounded">
            <i className="bi bi-geo-alt-fill text-danger"></i>
            <div className="small">
              <span className="text-muted">{t('আওতাধীন এলাকা:', 'Scope:')} </span>
              <strong className="text-secondary">
                {lang === 'en'
                  ? (scope.name_en || scope.name_bn || 'National')
                  : (scope.name_bn || scope.name_en || 'জাতীয়')}
              </strong>
            </div>
            <Badge tier={scope.tier_level || 'NATIONAL'}>
              {scope.tier_level || 'NATIONAL'}
            </Badge>
          </div>
        )}

        {/* In-App Notification Bell */}
        {isAuthenticated && (
          <Link
            to="/notifications/inbox"
            className="btn btn-outline-secondary btn-sm position-relative"
            title={lang === 'en' ? 'Notification Inbox' : 'বিজ্ঞপ্তি ইনবক্স'}
          >
            <i className="bi bi-bell-fill"></i>
            {unreadCount > 0 && (
              <span className="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                {unreadCount > 99 ? '99+' : unreadCount}
              </span>
            )}
          </Link>
        )}

        {/* Language Selector */}
        <div className="btn-group btn-group-sm" role="group">
          <button
            type="button"
            className={`btn ${lang === 'bn' ? 'btn-success' : 'btn-outline-secondary'}`}
            onClick={() => setLang('bn')}
          >
            বাংলা
          </button>
          <button
            type="button"
            className={`btn ${lang === 'en' ? 'btn-success' : 'btn-outline-secondary'}`}
            onClick={() => setLang('en')}
          >
            EN
          </button>
        </div>

        {/* User Account / SSO Status */}
        {isAuthenticated ? (
          <div className="dropdown">
            <button
              className="btn btn-outline-secondary btn-sm dropdown-toggle d-flex align-items-center gap-2"
              type="button"
              id="userMenu"
              data-bs-toggle="dropdown"
              aria-expanded="false"
            >
              <i className="bi bi-person-circle fs-5 text-success"></i>
              <span className="d-none d-md-inline fw-semibold">{user?.name}</span>
            </button>
            <ul className="dropdown-menu dropdown-menu-end shadow-sm border-0" aria-labelledby="userMenu">
              <li className="dropdown-header">
                <div className="fw-bold">{user?.name}</div>
                <small className="text-muted">{user?.email}</small>
                <div className="mt-1">
                  <span className="badge bg-primary">{user?.roles?.[0] || 'OFFICER'}</span>
                </div>
              </li>
              <li><hr className="dropdown-divider" /></li>
              <li>
                <Link className="dropdown-item d-flex align-items-center gap-2" to="/system/health">
                  <i className="bi bi-activity text-info"></i>
                  <span>{t('সিস্টেম স্বাস্থ্য', 'System Health')}</span>
                </Link>
              </li>
              <li><hr className="dropdown-divider" /></li>
              <li>
                <button className="dropdown-item text-danger d-flex align-items-center gap-2" onClick={logout}>
                  <i className="bi bi-box-arrow-right"></i>
                  <span>{t('লগআউট', 'Logout')}</span>
                </button>
              </li>
            </ul>
          </div>
        ) : (
          <Link to="/login" className="btn btn-success btn-sm d-flex align-items-center gap-1">
            <i className="bi bi-key-fill"></i>
            <span>{t('লগইন (SSO)', 'Login (SSO)')}</span>
          </Link>
        )}
      </div>
    </header>
  );
};

export default Header;
