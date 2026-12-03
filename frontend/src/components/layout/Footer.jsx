import React from 'react';
import { useLanguage } from '../../contexts/LanguageContext';

const CURRENT_YEAR = new Date().getFullYear();

export const Footer = () => {
  const { t } = useLanguage();

  return (
    <footer className="idms-footer">
      <div className="container-fluid px-0">
        <div className="d-flex flex-column flex-md-row justify-content-between align-items-center gap-2">
          <div>
            &copy; {CURRENT_YEAR} {t(
              'গণপ্রজাতন্ত্রী বাংলাদেশ সরকার | দুর্যোগ ব্যবস্থাপনা ও ত্রাণ মন্ত্রণালয় (MoDMR)',
              'Government of the People\'s Republic of Bangladesh | Ministry of Disaster Management and Relief (MoDMR)'
            )}
          </div>
          <div className="d-flex align-items-center gap-3">
            <span className="text-danger fw-semibold">
              <i className="bi bi-telephone-fill me-1"></i>
              {t('দুর্যোগ জরুরি বার্তা: ১০৯০ / ৯৯৯', 'Disaster Emergency Helpline: 1090 / 999')}
            </span>
            <span className="text-muted">|</span>
            <span>{t('ভার্সন: ১.০.০-প্রস্তাবিত (BNDA মানসম্মত)', 'Version: 1.0.0-Proposed (BNDA Compliant)')}</span>
          </div>
        </div>
      </div>
    </footer>
  );
};

export default Footer;
