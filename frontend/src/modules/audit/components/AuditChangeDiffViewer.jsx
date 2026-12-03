import React from 'react';
import { useLanguage } from '../../../contexts/LanguageContext';

const formatValue = (val) => {
  if (val === null || val === undefined) return '—';
  if (typeof val === 'boolean') return val ? 'true' : 'false';
  if (typeof val === 'object') return JSON.stringify(val, null, 2);
  return String(val);
};

export const AuditChangeDiffViewer = ({ oldValues, newValues, changedFields = [] }) => {
  const { t } = useLanguage();

  const oldObj = oldValues && typeof oldValues === 'object' ? oldValues : {};
  const newObj = newValues && typeof newValues === 'object' ? newValues : {};
  const keys = Array.from(new Set([...(changedFields || []), ...Object.keys(oldObj), ...Object.keys(newObj)]));

  if (keys.length === 0) {
    return (
      <div className="text-muted small py-2">
        {t('এই ইভেন্টে কোনো ফিল্ড-পরিবর্তনের তথ্য সংরক্ষিত নেই।', 'No field-level state diff recorded for this event.')}
      </div>
    );
  }

  return (
    <div className="table-responsive">
      <table className="table table-sm table-bordered align-middle mb-0">
        <thead className="table-light">
          <tr>
            <th style={{ width: '24%' }}>{t('ক্ষেত্র (Field)', 'Field')}</th>
            <th style={{ width: '38%' }}>{t('পূর্বের মান (Previous)', 'Previous Value')}</th>
            <th style={{ width: '38%' }}>{t('নতুন মান (Updated)', 'Updated Value')}</th>
          </tr>
        </thead>
        <tbody>
          {keys.map((key) => {
            const isChanged = (changedFields || []).includes(key)
              || JSON.stringify(oldObj[key]) !== JSON.stringify(newObj[key]);
            return (
              <tr key={key} className={isChanged ? 'table-warning bg-opacity-25' : ''}>
                <td className="font-monospace small fw-semibold">
                  {key}
                  {isChanged && (
                    <span className="badge bg-warning text-dark ms-2" style={{ fontSize: '0.65rem' }}>
                      {t('পরিবর্তিত', 'Changed')}
                    </span>
                  )}
                </td>
                <td className="font-monospace small text-danger" style={{ whiteSpace: 'pre-wrap', wordBreak: 'break-word' }}>
                  {formatValue(oldObj[key])}
                </td>
                <td className="font-monospace small text-success" style={{ whiteSpace: 'pre-wrap', wordBreak: 'break-word' }}>
                  {formatValue(newObj[key])}
                </td>
              </tr>
            );
          })}
        </tbody>
      </table>
    </div>
  );
};

export default AuditChangeDiffViewer;
