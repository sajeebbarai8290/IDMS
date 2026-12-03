import React from 'react';
import { useLanguage } from '../../../contexts/LanguageContext';

export const ExportToolbar = ({
  onExport,
  disabled = false,
  formats = ['PDF', 'XLSX', 'CSV', 'DOCX'],
  size = 'sm',
}) => {
  const { t } = useLanguage();

  const labelFor = (fmt) => {
    switch (fmt) {
      case 'XLSX':
        return 'Excel';
      case 'DOCX':
        return 'Word';
      default:
        return fmt;
    }
  };

  const iconFor = (fmt) => {
    switch (fmt) {
      case 'PDF':
        return 'bi-file-earmark-pdf';
      case 'XLSX':
        return 'bi-file-earmark-excel';
      case 'DOCX':
        return 'bi-file-earmark-word';
      default:
        return 'bi-filetype-csv';
    }
  };

  return (
    <div className={`btn-group btn-group-${size}`} role="group" aria-label={t('রিপোর্ট এক্সপোর্ট', 'Report Export')}>
      {formats.map((fmt) => (
        <button
          key={fmt}
          type="button"
          className="btn btn-outline-success"
          disabled={disabled}
          onClick={() => onExport(fmt)}
        >
          <i className={`bi ${iconFor(fmt)} me-1`}></i>
          {labelFor(fmt)}
        </button>
      ))}
    </div>
  );
};

export default ExportToolbar;
