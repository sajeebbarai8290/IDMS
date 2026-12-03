import React, { useState } from 'react';
import beneficiaryApi from '../../../api/beneficiaryApi';
import { useLanguage } from '../../../contexts/LanguageContext';

export const PiiRevealModal = ({ householdId, maskedNid, maskedMobile, onUnmasked }) => {
  const { t } = useLanguage();
  const [show, setShow] = useState(false);
  const [loading, setLoading] = useState(false);
  const [unmaskedData, setUnmaskedData] = useState(null);
  const [error, setError] = useState(null);

  const handleReveal = async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await beneficiaryApi.revealPii(householdId);
      const isSuccess = res?.success ?? res?.data?.success;
      const dataPayload = res?.data || res;
      const unmaskedNid = dataPayload?.unmasked_nid || res?.unmasked_nid;

      if (isSuccess && unmaskedNid) {
        const finalData = {
          ...dataPayload,
          unmasked_nid: unmaskedNid,
          unmasked_mobile: dataPayload?.unmasked_mobile || res?.unmasked_mobile,
          warning:
            dataPayload?.warning ||
            res?.warning ||
            t('তথ্য উন্মোচন অডিট লগে রেকর্ড করা হয়েছে।', 'PII reveal event has been recorded in the audit log.'),
        };
        setUnmaskedData(finalData);
        if (onUnmasked) {
          onUnmasked(finalData);
        }
      } else {
        setError(
          dataPayload?.message ||
            res?.message ||
            t('অনুমোদন ব্যর্থ হয়েছে বা অনুমতি নেই।', 'Authorization failed or permission denied.')
        );
      }
    } catch (err) {
      const errorMsg =
        err?.message ||
        err?.response?.data?.message ||
        t(
          'সংবেদনশীল তথ্য উন্মোচন করার অনুমতি নেই।',
          'Unauthorized to decrypt sensitive PII.'
        );
      setError(errorMsg);
    } finally {
      setLoading(false);
    }
  };

  const handleClose = () => {
    setShow(false);
    setUnmaskedData(null);
    setError(null);
  };

  return (
    <>
      <button
        type="button"
        className="btn btn-outline-danger btn-sm"
        onClick={() => setShow(true)}
        title={t('সংবেদনশীল নাগরিক তথ্য উন্মোচন করুন', 'Reveal Sensitive Citizen PII')}
      >
        <i className="bi bi-eye-fill me-1"></i>
        {t('এনআইডি দেখুন (PII)', 'View NID (PII)')}
      </button>

      {show && (
        <div className="modal show d-block" tabIndex="-1" style={{ backgroundColor: 'rgba(0,0,0,0.5)' }}>
          <div className="modal-dialog modal-dialog-centered">
            <div className="modal-content shadow-lg border-danger">
              <div className="modal-header bg-danger-subtle text-danger">
                <h5 className="modal-title">
                  <i className="bi bi-shield-lock-fill me-2"></i>
                  {t('সংবেদনশীল তথ্য উন্মোচন (PII Decryption)', 'Sensitive Information Disclosure (PII Decryption)')}
                </h5>
                <button type="button" className="btn-close" onClick={handleClose}></button>
              </div>
              <div className="modal-body">
                <div className="alert alert-warning py-2 mb-3">
                  <small>
                    <i className="bi bi-exclamation-triangle-fill me-1"></i>
                    <strong>{t('সতর্কবার্তা:', 'Warning:')}</strong>{' '}
                    {t(
                      'এই তথ্য উন্মোচন করার প্রতিটি ঘটনা সার্ভার অডিট ট্রেইলে (Audit Log) আপনার ইউজার আইডি ও আইপি এড্রেস সহ স্থায়ীভাবে সংরক্ষিত হবে।',
                      'Every PII decryption event is permanently recorded in the server Audit Log along with your User ID and IP address.'
                    )}
                  </small>
                </div>

                {error && <div className="alert alert-danger py-2">{error}</div>}

                {unmaskedData ? (
                  <div className="bg-light p-3 rounded border">
                    <div className="mb-2">
                      <small className="text-muted d-block">
                        {t('উন্মোচিত জাতীয় পরিচয়পত্র (Unmasked NID):', 'Unmasked National ID (NID):')}
                      </small>
                      <strong className="fs-5 text-dark font-monospace">{unmaskedData.unmasked_nid}</strong>
                    </div>
                    {unmaskedData.unmasked_mobile && (
                      <div className="mb-2">
                        <small className="text-muted d-block">
                          {t('মোবাইল নম্বর (Unmasked Mobile):', 'Unmasked Mobile Number:')}
                        </small>
                        <strong className="fs-6 text-dark font-monospace">{unmaskedData.unmasked_mobile}</strong>
                      </div>
                    )}
                    <div className="mt-3 text-success">
                      <small>
                        <i className="bi bi-check2-circle me-1"></i>
                        {unmaskedData.warning}
                      </small>
                    </div>
                  </div>
                ) : (
                  <div>
                    <p className="mb-2 text-muted">
                      {t('বর্তমান মাস্কড তথ্য: এনআইডি:', 'Current Masked Data: NID:')}{' '}
                      <code className="fs-6">{maskedNid || '••••••••••••'}</code>
                      {maskedMobile && (
                        <span>
                          , {t('মোবাইল:', 'Mobile:')} <code className="fs-6">{maskedMobile}</code>
                        </span>
                      )}
                    </p>
                    <p className="small text-secondary mb-3">
                      {t(
                        'আপনি কি এই নাগরিকের সম্পূর্ণ জাতীয় পরিচয়পত্র ও ব্যক্তিগত ফোন নম্বর দেখতে চান?',
                        'Do you want to decrypt and view this citizen\'s full National ID and personal phone number?'
                      )}
                    </p>
                  </div>
                )}
              </div>
              <div className="modal-footer">
                {!unmaskedData ? (
                  <>
                    <button type="button" className="btn btn-secondary btn-sm" onClick={handleClose}>
                      {t('বাতিল করুন', 'Cancel')}
                    </button>
                    <button
                      type="button"
                      className="btn btn-danger btn-sm"
                      onClick={handleReveal}
                      disabled={loading}
                    >
                      {loading ? (
                        <>
                          <span className="spinner-border spinner-border-sm me-1"></span>
                          {t('উন্মোচিত হচ্ছে...', 'Decrypting...')}
                        </>
                      ) : (
                        t('অনুমোদন দিয়ে দেখুন (Decrypt)', 'Confirm & Decrypt PII')
                      )}
                    </button>
                  </>
                ) : (
                  <button type="button" className="btn btn-primary btn-sm" onClick={handleClose}>
                    {t('সম্পন্ন', 'Done')}
                  </button>
                )}
              </div>
            </div>
          </div>
        </div>
      )}
    </>
  );
};

export default PiiRevealModal;
