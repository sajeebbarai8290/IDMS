import React, { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import beneficiaryApi from '../../../api/beneficiaryApi';
import { useAuth } from '../../../hooks/useAuth';
import { useLanguage } from '../../../contexts/LanguageContext';
import {
  canCreateBeneficiaries,
  canDecryptPii,
  canDeleteBeneficiaries,
  canExportBeneficiaries,
  canUpdateBeneficiaries,
  canViewBeneficiaries,
} from '../utils/beneficiaryPermissions';
import BeneficiaryFilterBar from '../components/BeneficiaryFilterBar';
import VulnerabilityBadge from '../components/VulnerabilityBadge';
import VerificationStatusBadge from '../components/VerificationStatusBadge';
import PiiRevealModal from '../components/PiiRevealModal';
import Loader from '../../../components/common/Loader';
import EmptyState from '../../../components/common/EmptyState';
import ConfirmDialog from '../../../components/common/ConfirmDialog';

export const BeneficiaryListPage = () => {
  const { user } = useAuth();
  const { lang, t } = useLanguage();
  const queryClient = useQueryClient();
  const canView = canViewBeneficiaries(user);
  const canCreate = canCreateBeneficiaries(user);
  const canUpdate = canUpdateBeneficiaries(user);
  const canDelete = canDeleteBeneficiaries(user);
  const canRevealPii = canDecryptPii(user);
  const canExport = canExportBeneficiaries(user);
  const [exporting, setExporting] = useState(false);
  const [filters, setFilters] = useState({
    page: 1,
    per_page: 15,
  });
  const [deleteTarget, setDeleteTarget] = useState(null);

  const { data, isLoading, error } = useQuery({
    queryKey: ['households', filters],
    queryFn: async () => {
      const res = await beneficiaryApi.getHouseholds(filters);
      return res || {};
    },
    enabled: canView,
    keepPreviousData: true,
  });

  const deleteMutation = useMutation({
    mutationFn: (id) => beneficiaryApi.deleteHousehold(id),
    onSuccess: () => {
      queryClient.invalidateQueries(['households']);
      setDeleteTarget(null);
    },
  });

  const handleFilterChange = (newFilters) => {
    setFilters({ ...newFilters, page: 1 });
  };

  const handleResetFilters = () => {
    setFilters({ page: 1, per_page: 15 });
  };

  const handlePageChange = (newPage) => {
    setFilters((prev) => ({ ...prev, page: newPage }));
  };

  const households = Array.isArray(data) ? data : data?.data || [];
  const pagination = data?.pagination || {};

  return (
    <div className="container-fluid py-2">
      {/* Title & Actions */}
      <div className="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
          <h4 className="fw-bold text-dark mb-1">
            <i className="bi bi-people me-2 text-primary"></i>
            {t('উপকারভোগী মাস্টার রেজিস্ট্রি', 'Beneficiary Master Registry')}
          </h4>
          <p className="text-muted small mb-0">
            {t(
              'জাতীয় পরিচয়পত্র যাচাইকৃত নাগরিক ও দুস্থ পরিবারের তালিকা',
              'NID-verified citizens and vulnerable beneficiary households'
            )}
          </p>
        </div>
        <div className="d-flex flex-wrap gap-2">
          {canCreate && (
            <Link to="/beneficiary/register" className="btn btn-primary btn-sm shadow-sm">
              <i className="bi bi-person-plus-fill me-1"></i>
              {t('নতুন পরিবার নিবন্ধন', 'Register Household')}
            </Link>
          )}
          {canExport && (
            <button
              type="button"
              disabled={exporting}
              onClick={async () => {
                setExporting(true);
                try {
                  await beneficiaryApi.downloadExport(filters);
                } finally {
                  setExporting(false);
                }
              }}
              className="btn btn-outline-success btn-sm"
            >
              <i className="bi bi-download me-1"></i>
              {exporting
                ? t('ডাউনলোড হচ্ছে...', 'Exporting...')
                : t('মাস্টার রোল এক্সপোর্ট (CSV)', 'Export Master Roll (CSV)')}
            </button>
          )}
        </div>
      </div>

      {!canView ? (
        <div className="alert alert-warning border-0 shadow-sm" role="alert">
          <i className="bi bi-shield-lock-fill me-2"></i>
          {t(
            'নীতিমালা অনুযায়ী এই ভূমিকায় (যেমন ROLE_SUPER_ADMIN) উপকারভোগীর ব্যক্তিগত তথ্য ও মাস্টার রেজিস্ট্রি দেখা অনুমোদিত নয়।',
            'Access restricted: Operational beneficiary PII and Master Registry access is prohibited for this role under MoDMR RBAC blackout rules.'
          )}
        </div>
      ) : (
        <>

      {/* Filter Bar */}
      <BeneficiaryFilterBar
        filters={filters}
        onFilterChange={handleFilterChange}
        onReset={handleResetFilters}
      />

      {/* Table Content */}
      <div className="card shadow-sm border-0">
        <div className="card-body p-0">
          {isLoading ? (
            <div className="py-5">
              <Loader
                message={t('উপকারভোগী তালিকা লোড হচ্ছে...', 'Loading beneficiary registry...')}
                messageEn="Loading beneficiary registry..."
              />
            </div>
          ) : error ? (
            <div className="p-4 text-center text-danger">
              <i className="bi bi-exclamation-triangle fs-3 d-block mb-2"></i>
              {t('ডেটা লোড করতে ব্যর্থ হয়েছে:', 'Failed to load data:')} {error.message}
            </div>
          ) : households.length === 0 ? (
            <EmptyState
              title={t('কোনো উপকারভোগী পাওয়া যায়নি', 'No Beneficiaries Found')}
              titleEn="No records found"
              description={t(
                'আপনার প্রদত্ত ফিল্টার অনুযায়ী কোনো পরিবারের তথ্য মেলেনি অথবা কোনো নিবন্ধন করা হয়নি।',
                'No households match your selected filters or none have been registered yet.'
              )}
              action={
                <Link to="/beneficiary/register" className="btn btn-primary btn-sm">
                  <i className="bi bi-plus-lg me-1"></i>
                  {t('প্রথম পরিবার নিবন্ধন করুন', 'Register First Household')}
                </Link>
              }
            />
          ) : (
            <div className="table-responsive">
              <table className="table table-hover align-middle mb-0">
                <thead className="table-light small">
                  <tr>
                    <th>{t('পরিবার কোড (Code)', 'Household Code')}</th>
                    <th>{t('প্রধানের নাম', 'Head of Household')}</th>
                    <th>{t('এনআইডি (National ID)', 'National ID (NID)')}</th>
                    <th>{t('মোবাইল নম্বর', 'Mobile Number')}</th>
                    <th>{t('অধিক্ষেত্র', 'Jurisdiction')}</th>
                    <th className="text-center">{t('সদস্য', 'Members')}</th>
                    <th className="text-center">{t('স্কোর', 'Score')}</th>
                    <th className="text-center">{t('অবস্থা', 'Status')}</th>
                    <th className="text-end">{t('অ্যাকশন', 'Actions')}</th>
                  </tr>
                </thead>
                <tbody>
                  {households.map((hh) => (
                    <tr key={hh.id}>
                      {/* Household Code */}
                      <td>
                        <Link to={`/beneficiary/households/${hh.id}`} className="fw-bold text-primary font-monospace text-decoration-none">
                          {hh.household_code}
                        </Link>
                      </td>

                      {/* HoH Name */}
                      <td>
                        <div className="fw-bold text-dark">
                          {lang === 'en' ? (hh.hoh_name_en || hh.hoh_name_bn) : (hh.hoh_name_bn || hh.hoh_name_en)}
                        </div>
                        <small className="text-muted">
                          {lang === 'en' ? (hh.hoh_name_bn || '') : (hh.hoh_name_en || '')}
                        </small>
                      </td>

                      {/* Masked NID */}
                      <td>
                        <span className="font-monospace text-secondary">{hh.hoh_nid || hh.hoh_nid_masked}</span>
                      </td>

                      {/* Masked Mobile */}
                      <td>
                        <small className="font-monospace text-muted">{hh.hoh_mobile || hh.hoh_mobile_masked || '—'}</small>
                      </td>

                      {/* Jurisdiction & Village */}
                      <td>
                        <div>
                          {lang === 'en'
                            ? (hh.administrative_unit?.name_en || hh.administrative_unit?.name_bn || 'N/A')
                            : (hh.administrative_unit?.name_bn || hh.administrative_unit?.name_en || 'N/A')}
                        </div>
                        <small className="text-muted">{hh.village_ward_name || t('ওয়ার্ড ১', 'Ward 1')}</small>
                      </td>

                      {/* Member Count */}
                      <td className="text-center">
                        <span className="badge bg-light text-dark border">
                          <i className="bi bi-people-fill me-1 text-secondary"></i>
                          {hh.family_member_count}
                        </span>
                      </td>

                      {/* Vulnerability Score */}
                      <td className="text-center">
                        <VulnerabilityBadge score={hh.vulnerability?.score} />
                      </td>

                      {/* Verification Status */}
                      <td className="text-center">
                        <VerificationStatusBadge status={hh.verification?.status} />
                      </td>

                      {/* Action Buttons */}
                      <td className="text-end">
                        <div className="btn-group btn-group-sm">
                          <Link
                            to={`/beneficiary/households/${hh.id}`}
                            className="btn btn-outline-secondary"
                            title={t('বিস্তারিত দেখুন', 'View Details')}
                          >
                            <i className="bi bi-eye"></i>
                          </Link>
                          {canUpdate && (
                            <Link
                              to={`/beneficiary/households/${hh.id}/edit`}
                              className="btn btn-outline-secondary"
                              title={t('সম্পাদনা করুন', 'Edit')}
                            >
                              <i className="bi bi-pencil"></i>
                            </Link>
                          )}
                          {canRevealPii && (
                            <PiiRevealModal
                              householdId={hh.id}
                              maskedNid={hh.hoh_nid_masked}
                              maskedMobile={hh.hoh_mobile_masked}
                            />
                          )}
                          {canDelete && (
                            <button
                              type="button"
                              className="btn btn-outline-danger"
                              title={t('মুছে ফেলুন', 'Delete')}
                              onClick={() => setDeleteTarget(hh)}
                            >
                              <i className="bi bi-trash"></i>
                            </button>
                          )}
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>

        {/* Pagination Footer */}
        {pagination.total > 0 && (
          <div className="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center py-2">
            <small className="text-muted">
              {t('মোট', 'Showing')}{' '}
              {lang === 'en' ? (
                <>
                  <strong>{(pagination.current_page - 1) * pagination.per_page + 1}</strong>–
                  <strong>{Math.min(pagination.current_page * pagination.per_page, pagination.total)}</strong> of{' '}
                  <strong>{pagination.total}</strong> households
                </>
              ) : (
                <>
                  <strong>{pagination.total}</strong>টি পরিবারের মধ্যে{' '}
                  <strong>{(pagination.current_page - 1) * pagination.per_page + 1}</strong> থেকে{' '}
                  <strong>{Math.min(pagination.current_page * pagination.per_page, pagination.total)}</strong> দেখানো হচ্ছে
                </>
              )}
            </small>

            <nav aria-label="Page navigation">
              <ul className="pagination pagination-sm mb-0">
                <li className={`page-item ${pagination.current_page <= 1 ? 'disabled' : ''}`}>
                  <button className="page-link" onClick={() => handlePageChange(pagination.current_page - 1)}>
                    {t('পূর্ববর্তী', 'Previous')}
                  </button>
                </li>
                {Array.from({ length: Math.min(5, pagination.last_page) }, (_, i) => {
                  const p = i + 1;
                  return (
                    <li key={p} className={`page-item ${pagination.current_page === p ? 'active' : ''}`}>
                      <button className="page-link" onClick={() => handlePageChange(p)}>
                        {p}
                      </button>
                    </li>
                  );
                })}
                <li className={`page-item ${pagination.current_page >= pagination.last_page ? 'disabled' : ''}`}>
                  <button className="page-link" onClick={() => handlePageChange(pagination.current_page + 1)}>
                    {t('পরবর্তী', 'Next')}
                  </button>
                </li>
              </ul>
            </nav>
          </div>
        )}
      </div>

      {/* Delete Confirmation Dialog */}
      <ConfirmDialog
        isOpen={Boolean(deleteTarget)}
        title={t('উপকারভোগী পরিবার মুছে ফেলার নিশ্চিতকরণ', 'Confirm Household Deletion')}
        titleEn="Confirm Household Deletion"
        message={t(
          `আপনি কি নিশ্চিতভাবে "${deleteTarget?.hoh_name_en} (${deleteTarget?.household_code})" এর রেকর্ড মুছে ফেলতে চান?`,
          `Are you sure you want to delete the record for "${deleteTarget?.hoh_name_en} (${deleteTarget?.household_code})"?`
        )}
        confirmText={t('হ্যাঁ, মুছে ফেলুন', 'Yes, Delete')}
        cancelText={t('বাতিল', 'Cancel')}
        confirmVariant="danger"
        isLoading={deleteMutation.isLoading}
        onConfirm={() => deleteTarget && deleteMutation.mutate(deleteTarget.id)}
        onCancel={() => setDeleteTarget(null)}
      />
        </>
      )}
    </div>
  );
};

export default BeneficiaryListPage;
