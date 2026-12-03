import React from 'react';
import { useLanguage } from '../../../contexts/LanguageContext';
import { EVENT_TYPE_META, SEVERITY_META } from '../utils/auditPermissions';

export const SeverityBadge = ({ severity }) => {
  const { lang } = useLanguage();
  const key = (severity || 'INFO').toUpperCase();
  const meta = SEVERITY_META[key] || SEVERITY_META.INFO;

  return (
    <span className={`badge ${meta.badge}`}>
      {lang === 'bn' ? meta.bn : meta.en}
    </span>
  );
};

export const EventTypeBadge = ({ eventType }) => {
  const { lang } = useLanguage();
  const key = (eventType || 'SYSTEM').toUpperCase();
  const meta = EVENT_TYPE_META[key] || { badge: 'bg-light text-dark border', en: key, bn: key };

  return (
    <span className={`badge ${meta.badge}`}>
      {lang === 'bn' ? meta.bn : meta.en}
    </span>
  );
};
