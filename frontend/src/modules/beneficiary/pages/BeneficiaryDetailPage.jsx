import React, { useState } from 'react';
import { useParams, Link } from 'react-router-dom';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import beneficiaryApi from '../../../api/beneficiaryApi';
import { useAuth } from '../../../hooks/useAuth';
import { useLanguage } from '../../../contexts/LanguageContext';
import {
  canDecryptPii,
  canFinalApproveBeneficiaries,
  canReviewDuplicates,
  canUpdateBeneficiaries,
} from '../utils/beneficiaryPermissions';
import VulnerabilityBadge from '../components/VulnerabilityBadge';
import VerificationStatusBadge from '../components/VerificationStatusBadge';
import PiiRevealModal from '../components/PiiRevealModal';
import Loader from '../../../components/common/Loader';
import AlertBanner from '../../../components/common/AlertBanner';

export const BeneficiaryDetailPage = () => {
  const { id } = useParams();
  const queryClient = useQueryClient();
  const { user } = useAuth();
  const { lang, t } = useLanguage();

  const [addMemberModal, setAddMemberModal] = useState(false);
  const [memberDraft, setMemberDraft] = useState({
    full_name_en: '',
    full_name_bn: '',
    relationship_to_hoh: 'SPOUSE',
    gender: 'FEMALE',
    age: '',
    has_disability: false,
    is_pregnant_lactating: false,
  });

  const [linkDisasterModal, setLinkDisasterModal] = useState(false);
  const [selectedDisasterId, setSelectedDisasterId] = useState('');
  const [disasterCriteria, setDisasterCriteria] = useState('');

  const [verifyModal, setVerifyModal] = useState(false);
  const [verifyStage, setVerifyStage] = useState('FIELD_SURVEY');
  const [verifyStatus, setVerifyStatus] = useState('VERIFIED');
  const [verifyRemarks, setVerifyRemarks] = useState('');

  const [approvalModal, setApprovalModal] = useState(false);
  const [approvalAction, setApprovalAction] = useState('APPROVE');
  const [approvalRemarks, setApprovalRemarks] = useState('');

  const { data: householdData, isLoading, error } = useQuery({
    queryKey: ['household', id],
    queryFn: async () => {
      const res = await beneficiaryApi.getHousehold(id);
      return res?.household || res?.data?.household || res?.data || res || null;
    },
  });

  const { data: disastersList } = useQuery({
    queryKey: ['disasters'],
    queryFn: async () => {
      const res = await beneficiaryApi.getDisasters();
      const list = Array.isArray(res?.data) ? res.data : Array.isArray(res) ? res : res?.data?.data || [];
      return list || [];
    },
  });

  // Mutations
  const addMemberMutation = useMutation({
    mutationFn: (data) => beneficiaryApi.addMember(id, data),
    onSuccess: () => {
      queryClient.invalidateQueries(['household', id]);
      setAddMemberModal(false);
      setMemberDraft({
        full_name_en: '',
        full_name_bn: '',
        relationship_to_hoh: 'CHILD',
        gender: 'MALE',
        age: '',
        has_disability: false,
        is_pregnant_lactating: false,
      });
    },
  });

  const removeMemberMutation = useMutation({
    mutationFn: (memberId) => beneficiaryApi.removeMember(id, memberId),
    onSuccess: () => {
      queryClient.invalidateQueries(['household', id]);
    },
  });

  const verifyStepMutation = useMutation({
    mutationFn: (data) => beneficiaryApi.verifyStep(id, data),
    onSuccess: () => {
      queryClient.invalidateQueries(['household', id]);
      setVerifyModal(false);
      setVerifyRemarks('');
    },
  });

  const approvalMutation = useMutation({
    mutationFn: (data) => beneficiaryApi.finalApproval(id, data),
    onSuccess: () => {
      queryClient.invalidateQueries(['household', id]);
      setApprovalModal(false);
      setApprovalRemarks('');
    },
  });

  const linkDisasterMutation = useMutation({
    mutationFn: (data) => beneficiaryApi.linkDisaster(id, data),
    onSuccess: () => {
      queryClient.invalidateQueries(['household', id]);
      setLinkDisasterModal(false);
      setDisasterCriteria('');
    },
  });

  const disburseMutation = useMutation({
    mutationFn: (eligibilityId) => beneficiaryApi.disburseAssistance(id, eligibilityId),
    onSuccess: () => {
      queryClient.invalidateQueries(['household', id]);
    },
  });

  if (isLoading) {
    return (
      <Loader
        message={t('উপকারভোগী পরিবারের বিবরণ লোড হচ্ছে...', 'Loading beneficiary household details...')}
        messageEn="Loading beneficiary household details..."
      />
    );
  }

  if (error || !householdData) {
    return (
      <div className="container py-4">
        <AlertBanner
          variant="danger"
          message={`${t('বিবরণ লোড করতে ব্যর্থ হয়েছে: ', 'Failed to load details: ')}${
            error?.response?.data?.message ||
            error?.message ||
            t('পরিবারটি খুঁজে পাওয়া যায়নি।', 'Household not found.')
          }`}
        />
        <Link to="/beneficiary/households" className="btn btn-secondary btn-sm mt-3">
          {t('তালিকাভুক্তিতে ফিরে যান', 'Back to Registry')}
        </Link>
      </div>
    );
  }

  const h = householdData;
  const canUpdate = canUpdateBeneficiaries(user);
  const canRevealPii = canDecryptPii(user);
  const canApprove = canFinalApproveBeneficiaries(user, h.creator?.id);
  const canReviewDedup = canReviewDuplicates(user);

  return (
    <div className="container-fluid py-2" style={{ maxWidth: '1200px' }}>
      {/* Breadcrumb & Actions */}
      <div className="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
          <nav aria-label="breadcrumb">
            <ol className="breadcrumb mb-1 small">
              <li className="breadcrumb-item">
                <Link to="/beneficiary/dashboard">{t('উপকারভোগী', 'Beneficiaries')}</Link>
              </li>
              <li className="breadcrumb-item">
                <Link to="/beneficiary/households">{t('মাস্টার রেজিস্ট্রি', 'Master Registry')}</Link>
              </li>
              <li className="breadcrumb-item active font-monospace" aria-current="page">
                {h.household_code}
              </li>
            </ol>
          </nav>
          <h4 className="fw-bold text-dark mb-0">
            {lang === 'en' ? (h.hoh_name_en || h.hoh_name_bn) : (h.hoh_name_bn || h.hoh_name_en)}
            <span className="fs-6 font-monospace text-muted ms-2">({h.household_code})</span>
          </h4>
        </div>

        {/* Action Buttons Toolbar */}
        <div className="d-flex flex-wrap gap-2">
          {canRevealPii && (
            <PiiRevealModal
              householdId={h.id}
              maskedNid={h.hoh_nid_masked}
              maskedMobile={h.hoh_mobile_masked}
            />
          )}

          {canUpdate && (
            <>
              <Link to={`/beneficiary/households/${h.id}/edit`} className="btn btn-outline-secondary btn-sm">
                <i className="bi bi-pencil me-1"></i> {t('সম্পাদনা', 'Edit')}
              </Link>

              <button
                type="button"
                className="btn btn-outline-primary btn-sm"
                onClick={() => setVerifyModal(true)}
              >
                <i className="bi bi-check-circle me-1"></i> {t('মাঠ যাচাই (Verify Step)', 'Field Verification')}
              </button>
            </>
          )}

          {canApprove && (
            <>
              <button
                type="button"
                className="btn btn-success btn-sm shadow-sm"
                onClick={() => {
                  setApprovalAction('APPROVE');
                  setApprovalModal(true);
                }}
              >
                <i className="bi bi-patch-check-fill me-1"></i> {t('চূড়ান্ত অনুমোদন', 'Final Approval')}
              </button>

              <button
                type="button"
                className="btn btn-outline-danger btn-sm"
                onClick={() => {
                  setApprovalAction('REJECT');
                  setApprovalModal(true);
                }}
              >
                <i className="bi bi-x-circle me-1"></i> {t('বাতিল', 'Reject')}
              </button>
            </>
          )}
        </div>
      </div>

      {/* Duplicate Suspect Warning if any */}
      {h.duplicate_suspects && h.duplicate_suspects.length > 0 && (
        <div className="alert alert-danger shadow-sm py-2 mb-3 d-flex align-items-center">
          <i className="bi bi-exclamation-triangle-fill fs-4 me-3"></i>
          <div className="flex-grow-1">
            <strong>{t('ডুপ্লিকেট সন্দেহ সংকেত:', 'Suspected Duplicate Alert:')}</strong>{' '}
            {t(
              `এই পরিবারের সাথে মাস্টার ডাটাবেজের ${h.duplicate_suspects.length}টি রেকর্ড হুবহু বা আংশিক মিলে গেছে।`,
              `This household partially or exactly matches ${h.duplicate_suspects.length} record(s) in the master database.`
            )}
          </div>
          {canReviewDedup && (
            <Link to="/beneficiary/duplicates" className="btn btn-danger btn-sm">
              {t('পর্যালোচনা করুন', 'Review')}
            </Link>
          )}
        </div>
      )}

      {/* Main Profile Info Row */}
      <div className="row g-3 mb-4">
        {/* Left Card: HoH Details */}
        <div className="col-lg-8">
          <div className="card shadow-sm border-0 h-100">
            <div className="card-header bg-white py-3 border-0 d-flex justify-content-between align-items-center">
              <h5 className="fw-bold mb-0 text-dark">
                <i className="bi bi-person-circle text-primary me-2"></i>
                {t('পরিবারের প্রধানের তথ্য (Head of Household)', 'Head of Household Information')}
              </h5>
              <div className="d-flex gap-2 align-items-center">
                <VerificationStatusBadge status={h.verification?.status} />
                <VulnerabilityBadge score={h.vulnerability?.score} />
              </div>
            </div>
            <div className="card-body pt-0">
              <div className="row g-3">
                <div className="col-md-6">
                  <div className="p-3 bg-light rounded">
                    <small className="text-muted d-block">
                      {t('নাম (ইংরেজি ও বাংলা):', 'Name (English & Bangla):')}
                    </small>
                    <strong className="fs-6 text-dark d-block">{h.hoh_name_en}</strong>
                    <span className="text-secondary">{h.hoh_name_bn || '—'}</span>
                  </div>
                </div>

                <div className="col-md-6">
                  <div className="p-3 bg-light rounded">
                    <small className="text-muted d-block">
                      {t('জাতীয় পরিচয়পত্র (NID):', 'National ID (NID):')}
                    </small>
                    <strong className="fs-6 font-monospace text-dark d-block">
                      {h.hoh_nid || h.hoh_nid_masked}
                    </strong>
                    {h.verification?.nid_verified ? (
                      <span className="text-success small fw-bold">
                        <i className="bi bi-shield-check me-1"></i> {t('এনআইডি যাচাইকৃত', 'NID Verified')}
                      </span>
                    ) : (
                      <span className="text-warning-emphasis small">
                        <i className="bi bi-shield-exclamation me-1"></i> {t('যাচাই হয়নি', 'Not Verified')}
                      </span>
                    )}
                  </div>
                </div>

                <div className="col-md-4">
                  <small className="text-muted d-block">{t('লিঙ্গ ও জন্ম তারিখ:', 'Gender & Date of Birth:')}</small>
                  <strong>{h.hoh_gender}</strong> | {h.hoh_dob || '—'}
                </div>

                <div className="col-md-4">
                  <small className="text-muted d-block">{t('মোবাইল নম্বর:', 'Mobile Number:')}</small>
                  <span className="font-monospace fw-bold">{h.hoh_mobile || h.hoh_mobile_masked || '—'}</span>
                </div>

                <div className="col-md-4">
                  <small className="text-muted d-block">{t('পেশা ও মাসিক আয়:', 'Occupation & Monthly Income:')}</small>
                  <strong>{h.hoh_occupation || t('দিনমজুর', 'Day Laborer')}</strong> ({h.monthly_income_bdt} {t('টাকা', 'BDT')})
                </div>

                <div className="col-md-6">
                  <small className="text-muted d-block">{t('বর্তমান ঠিকানা:', 'Present Address:')}</small>
                  <div>{h.present_address}</div>
                  <small className="text-secondary">
                    {t('গ্রাম/ওয়ার্ড:', 'Village/Ward:')} {h.village_ward_name || t('ওয়ার্ড ১', 'Ward 1')}
                  </small>
                </div>

                <div className="col-md-6">
                  <small className="text-muted d-block">{t('অধিক্ষেত্র (Jurisdiction):', 'Jurisdiction:')}</small>
                  <strong className="text-primary">
                    {lang === 'en'
                      ? (h.administrative_unit?.name_en || h.administrative_unit?.name_bn)
                      : (h.administrative_unit?.name_bn || h.administrative_unit?.name_en)}
                  </strong>
                  <div className="small text-muted font-monospace">{h.administrative_unit?.ancestry_path}</div>
                </div>
              </div>

              {/* Vulnerability Badges Tags */}
              <div className="mt-3 pt-3 border-top">
                <small className="text-muted d-block mb-2 fw-bold">
                  {t('শনাক্তকৃত সুরক্ষা নির্দেশক:', 'Identified Vulnerability Indicators:')}
                </small>
                <div className="d-flex flex-wrap gap-2">
                  {h.vulnerability?.is_female_headed && (
                    <span className="badge bg-danger-subtle text-danger border border-danger">
                      <i className="bi bi-gender-female me-1"></i> {t('নারী প্রধান পরিবার', 'Female-Headed Household')}
                    </span>
                  )}
                  {h.vulnerability?.has_disabled && (
                    <span className="badge bg-warning-subtle text-warning-emphasis border border-warning">
                      <i className="bi bi-universal-access me-1"></i> {t('প্রতিবন্ধী ব্যক্তি রয়েছে', 'Person with Disability')}
                    </span>
                  )}
                  {h.vulnerability?.has_elderly && (
                    <span className="badge bg-info-subtle text-info-emphasis border border-info">
                      <i className="bi bi-person-walking me-1"></i> {t('প্রবীণ সদস্য রয়েছে', 'Elderly Member')}
                    </span>
                  )}
                  {h.vulnerability?.has_children_infants && (
                    <span className="badge bg-primary-subtle text-primary border border-primary">
                      <i className="bi bi-person-arms-up me-1"></i> {t('শিশু সদস্য', 'Child / Infant Member')}
                    </span>
                  )}
                  {h.vulnerability?.is_displaced && (
                    <span className="badge bg-danger-subtle text-danger border border-danger">
                      <i className="bi bi-tornado me-1"></i> {t('বাস্তুচ্যুত পরিবার', 'Displaced Household')}
                    </span>
                  )}
                  <span className="badge bg-light text-secondary border">
                    {t('আয় স্তর:', 'Income Category:')} {h.income_category}
                  </span>
                </div>
              </div>
            </div>
          </div>
        </div>

        {/* Right Card: Location & Verification Summary */}
        <div className="col-lg-4">
          <div className="card shadow-sm border-0 h-100">
            <div className="card-header bg-white py-3 border-0">
              <h6 className="fw-bold mb-0">
                <i className="bi bi-pin-map-fill text-danger me-2"></i>
                {t('ভৌগোলিক স্থানাঙ্ক ও নিরীক্ষণ', 'Coordinates & Verification')}
              </h6>
            </div>
            <div className="card-body pt-0">
              <div className="bg-light p-3 rounded mb-3 text-center">
                <div className="font-monospace fs-6 mb-1">
                  Lat: {h.coordinates?.latitude || 'N/A'}, Lng: {h.coordinates?.longitude || 'N/A'}
                </div>
                {h.coordinates?.latitude && h.coordinates?.longitude ? (
                  <a
                    href={`https://www.google.com/maps?q=${h.coordinates.latitude},${h.coordinates.longitude}`}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="btn btn-outline-primary btn-sm mt-2"
                  >
                    <i className="bi bi-map me-1"></i> {t('গুগল ম্যাপে অবস্থান দেখুন', 'View on Google Maps')}
                  </a>
                ) : (
                  <small className="text-muted">{t('জিপিএস স্থানাঙ্ক সংযুক্ত নেই', 'No GPS coordinates attached')}</small>
                )}
              </div>

              <div className="small">
                <div className="d-flex justify-content-between py-1 border-bottom">
                  <span className="text-muted">{t('নিবন্ধনকারী:', 'Registered By:')}</span>
                  <span className="fw-bold">{h.creator?.name || t('অফিসার', 'Officer')}</span>
                </div>
                <div className="d-flex justify-content-between py-1 border-bottom">
                  <span className="text-muted">{t('নিবন্ধন তারিখ:', 'Registration Date:')}</span>
                  <span>{new Date(h.created_at).toLocaleDateString()}</span>
                </div>
                <div className="d-flex justify-content-between py-1 border-bottom">
                  <span className="text-muted">{t('এনআইডি যাচাই:', 'NID Verification:')}</span>
                  <span className={h.verification?.nid_verified ? 'text-success fw-bold' : 'text-danger'}>
                    {h.verification?.nid_verified ? t('সম্পন্ন', 'Completed') : t('অসম্পন্ন', 'Incomplete')}
                  </span>
                </div>
                <div className="d-flex justify-content-between py-1 border-bottom">
                  <span className="text-muted">{t('মাঠ যাচাই:', 'Field Verification:')}</span>
                  <span className={h.verification?.field_verified ? 'text-success fw-bold' : 'text-warning-emphasis'}>
                    {h.verification?.field_verified ? t('সম্পন্ন', 'Completed') : t('অপেক্ষমান', 'Pending')}
                  </span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      {/* Tabs: Family Members, Verification Trail, Disaster Aid */}
      <div className="card shadow-sm border-0 mb-4">
        <div className="card-header bg-white py-2 border-0">
          <ul className="nav nav-tabs card-header-tabs" role="tablist">
            <li className="nav-item">
              <button className="nav-link active fw-bold text-dark" data-bs-toggle="tab" data-bs-target="#tabMembers">
                <i className="bi bi-people me-2"></i>
                {t('পরিবারের সদস্য তালিকা', 'Family Members')} ({h.members?.length || 0})
              </button>
            </li>
            <li className="nav-item">
              <button className="nav-link fw-bold text-dark" data-bs-toggle="tab" data-bs-target="#tabVerifications">
                <i className="bi bi-clock-history me-2"></i>
                {t('যাচাই ও অনুমোদনের ইতিহাস', 'Verification History')} ({h.verification_history?.length || 0})
              </button>
            </li>
            <li className="nav-item">
              <button className="nav-link fw-bold text-dark" data-bs-toggle="tab" data-bs-target="#tabDisasters">
                <i className="bi bi-tsunami me-2"></i>
                {t('দুর্যোগ ও ত্রাণ সহায়তা', 'Disaster & Relief Aid')} ({h.disaster_eligibilities?.length || 0})
              </button>
            </li>
          </ul>
        </div>

        <div className="card-body p-3">
          <div className="tab-content">
            {/* Tab 1: Members */}
            <div className="tab-pane fade show active" id="tabMembers">
              <div className="d-flex justify-content-between align-items-center mb-3">
                <h6 className="fw-bold mb-0">{t('নির্ভরশীল সদস্যদের রোস্টার', 'Dependent Members Roster')}</h6>
                {canUpdate && (
                  <button
                    type="button"
                    className="btn btn-outline-primary btn-sm"
                    onClick={() => setAddMemberModal(true)}
                  >
                    <i className="bi bi-plus-lg me-1"></i> {t('সদস্য যোগ করুন', 'Add Member')}
                  </button>
                )}
              </div>

              {h.members && h.members.length > 0 ? (
                <div className="table-responsive">
                  <table className="table table-hover align-middle mb-0">
                    <thead className="table-light small">
                      <tr>
                        <th>{t('নাম (ইংরেজি ও বাংলা)', 'Name (English & Bangla)')}</th>
                        <th>{t('সম্পর্ক', 'Relationship')}</th>
                        <th>{t('বয়স', 'Age')}</th>
                        <th>{t('লিঙ্গ', 'Gender')}</th>
                        <th>{t('এনআইডি (মাস্কড)', 'NID (Masked)')}</th>
                        <th>{t('প্রতিবন্ধী', 'Disability')}</th>
                        <th>{t('স্তন্যদাত্রী মা', 'Lactating/Pregnant')}</th>
                        <th className="text-end">{t('অ্যাকশন', 'Actions')}</th>
                      </tr>
                    </thead>
                    <tbody>
                      {h.members.map((m) => (
                        <tr key={m.id}>
                          <td>
                            <div className="fw-bold">{m.full_name_en}</div>
                            {m.full_name_bn && <small className="text-muted">{m.full_name_bn}</small>}
                          </td>
                          <td>
                            <span className="badge bg-light text-dark border">{m.relationship_to_hoh}</span>
                          </td>
                          <td>{m.age ?? '—'}</td>
                          <td>{m.gender}</td>
                          <td>
                            <code className="text-secondary">{m.nid || m.nid_masked || '—'}</code>
                          </td>
                          <td>
                            {m.has_disability ? (
                              <span className="badge bg-warning text-dark">
                                {t('হ্যাঁ', 'Yes')} {m.disability_type ? `(${m.disability_type})` : ''}
                              </span>
                            ) : (
                              t('না', 'No')
                            )}
                          </td>
                          <td>
                            {m.is_pregnant_lactating ? (
                              <span className="badge bg-info text-dark">{t('হ্যাঁ', 'Yes')}</span>
                            ) : (
                              t('না', 'No')
                            )}
                          </td>
                          <td className="text-end">
                            {canUpdate ? (
                              <button
                                type="button"
                                className="btn btn-outline-danger btn-sm"
                                title={t('সদস্য মুছে ফেলুন', 'Remove Member')}
                                onClick={() => removeMemberMutation.mutate(m.id)}
                              >
                                <i className="bi bi-trash"></i>
                              </button>
                            ) : (
                              <span className="text-muted small">—</span>
                            )}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              ) : (
                <div className="text-center py-4 text-muted">
                  {t('পরিবারের কোনো নির্ভরশীল সদস্য এখনো যোগ করা হয়নি।', 'No dependent family members have been added yet.')}
                </div>
              )}
            </div>

            {/* Tab 2: Verification History */}
            <div className="tab-pane fade" id="tabVerifications">
              <h6 className="fw-bold mb-3">{t('যাচাইকরণ কার্যবিবরণী ও অডিট হিস্টোরি', 'Verification Proceedings & Audit History')}</h6>
              {h.verification_history && h.verification_history.length > 0 ? (
                <div className="timeline">
                  {h.verification_history.map((v) => (
                    <div key={v.id} className="p-3 mb-2 rounded border bg-light">
                      <div className="d-flex justify-content-between align-items-center mb-1">
                        <strong className="text-primary">{v.stage}</strong>
                        <span
                          className={`badge ${
                            v.status === 'VERIFIED' ? 'bg-success' : 'bg-danger'
                          }`}
                        >
                          {v.status}
                        </span>
                      </div>
                      <div className="small text-muted mb-1">
                        {t('যাচাইকারী:', 'Verified by:')} <strong>{v.verified_by}</strong> •{' '}
                        {v.verified_at ? new Date(v.verified_at).toLocaleString() : ''}
                      </div>
                      {v.remarks && <p className="mb-0 small text-dark">{v.remarks}</p>}
                    </div>
                  ))}
                </div>
              ) : (
                <div className="text-center py-4 text-muted">
                  {t('এখনো কোনো যাচাই কার্যক্রম রেকর্ড করা হয়নি।', 'No verification activities have been recorded yet.')}
                </div>
              )}
            </div>

            {/* Tab 3: Disaster Eligibility */}
            <div className="tab-pane fade" id="tabDisasters">
              <div className="d-flex justify-content-between align-items-center mb-3">
                <h6 className="fw-bold mb-0">{t('সংযুক্ত দুর্যোগ ঘোষণা ও ত্রাণ গ্রহণ রেকর্ড', 'Linked Disasters & Relief Disbursement')}</h6>
                {canUpdate && (
                  <button
                    type="button"
                    className="btn btn-outline-primary btn-sm"
                    onClick={() => setLinkDisasterModal(true)}
                  >
                    <i className="bi bi-plus-circle me-1"></i> {t('দুর্যোগে অন্তর্ভুক্ত করুন', 'Enroll in Disaster')}
                  </button>
                )}
              </div>

              {h.disaster_eligibilities && h.disaster_eligibilities.length > 0 ? (
                <div className="table-responsive">
                  <table className="table table-hover align-middle mb-0">
                    <thead className="table-light small">
                      <tr>
                        <th>{t('দুর্যোগ কোড', 'Disaster Code')}</th>
                        <th>{t('দুর্যোগের নাম', 'Disaster Name')}</th>
                        <th>{t('যোগ্যতা অবস্থা', 'Eligibility Status')}</th>
                        <th className="text-center">{t('ত্রাণ গ্রহণের সংখ্যা', 'Assistance Count')}</th>
                        <th>{t('সর্বশেষ বিতরণ', 'Last Disbursed')}</th>
                        <th className="text-end">{t('অ্যাকশন', 'Actions')}</th>
                      </tr>
                    </thead>
                    <tbody>
                      {h.disaster_eligibilities.map((e) => (
                        <tr key={e.id}>
                          <td className="font-monospace fw-bold">{e.disaster?.code}</td>
                          <td>
                            {lang === 'en'
                              ? (e.disaster?.name_en || e.disaster?.name_bn)
                              : (e.disaster?.name_bn || e.disaster?.name_en)}
                          </td>
                          <td>
                            <span className="badge bg-primary-subtle text-primary border border-primary">
                              {e.eligibility_status}
                            </span>
                          </td>
                          <td className="text-center fw-bold fs-6">
                            {e.assistance_count} {t('বার', 'time(s)')}
                          </td>
                          <td>{e.last_assistance_at ? new Date(e.last_assistance_at).toLocaleDateString() : '—'}</td>
                          <td className="text-end">
                            {canUpdate ? (
                              <button
                                type="button"
                                className="btn btn-outline-success btn-sm"
                                onClick={() => disburseMutation.mutate(e.id)}
                                title={t('ত্রাণ বিতরণ রেকর্ড করুন', 'Record Assistance Disbursement')}
                              >
                                <i className="bi bi-box-seam me-1"></i> {t('ত্রাণ বিতরণ রেকর্ড', 'Record Disbursement')}
                              </button>
                            ) : (
                              <span className="text-muted small">—</span>
                            )}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              ) : (
                <div className="text-center py-4 text-muted">
                  {t(
                    'এই পরিবারটি বর্তমানে কোনো দুর্যোগ তালিকায় অন্তর্ভুক্ত নেই।',
                    'This household is not currently enrolled under any disaster event.'
                  )}
                </div>
              )}
            </div>
          </div>
        </div>
      </div>

      {/* MODAL: Add Member */}
      {addMemberModal && (
        <div className="modal show d-block" tabIndex="-1" style={{ backgroundColor: 'rgba(0,0,0,0.5)' }}>
          <div className="modal-dialog">
            <div className="modal-content shadow-lg">
              <div className="modal-header">
                <h5 className="modal-title fw-bold">{t('পরিবারের নতুন সদস্য যোগ করুন', 'Add Family Member')}</h5>
                <button type="button" className="btn-close" onClick={() => setAddMemberModal(false)}></button>
              </div>
              <div className="modal-body">
                <div className="mb-2">
                  <label className="form-label small fw-bold">{t('নাম (ইংরেজি) *', 'Name (English) *')}</label>
                  <input
                    type="text"
                    className="form-control form-control-sm"
                    value={memberDraft.full_name_en}
                    onChange={(e) => setMemberDraft({ ...memberDraft, full_name_en: e.target.value })}
                    required
                  />
                </div>
                <div className="mb-2">
                  <label className="form-label small fw-bold">{t('নাম (বাংলা)', 'Name (Bangla)')}</label>
                  <input
                    type="text"
                    className="form-control form-control-sm"
                    value={memberDraft.full_name_bn}
                    onChange={(e) => setMemberDraft({ ...memberDraft, full_name_bn: e.target.value })}
                  />
                </div>
                <div className="row g-2 mb-2">
                  <div className="col-6">
                    <label className="form-label small fw-bold">{t('সম্পর্ক', 'Relationship')}</label>
                    <select
                      className="form-select form-select-sm"
                      value={memberDraft.relationship_to_hoh}
                      onChange={(e) => setMemberDraft({ ...memberDraft, relationship_to_hoh: e.target.value })}
                    >
                      <option value="SPOUSE">{t('স্ত্রী / স্বামী', 'Spouse')}</option>
                      <option value="CHILD">{t('সন্তান', 'Child')}</option>
                      <option value="PARENT">{t('পিতামাতা', 'Parent')}</option>
                      <option value="SIBLING">{t('ভাই / বোন', 'Sibling')}</option>
                      <option value="OTHER">{t('অন্যান্য', 'Other')}</option>
                    </select>
                  </div>
                  <div className="col-3">
                    <label className="form-label small fw-bold">{t('বয়স', 'Age')}</label>
                    <input
                      type="number"
                      className="form-control form-control-sm"
                      value={memberDraft.age}
                      onChange={(e) => setMemberDraft({ ...memberDraft, age: e.target.value })}
                    />
                  </div>
                  <div className="col-3">
                    <label className="form-label small fw-bold">{t('লিঙ্গ', 'Gender')}</label>
                    <select
                      className="form-select form-select-sm"
                      value={memberDraft.gender}
                      onChange={(e) => setMemberDraft({ ...memberDraft, gender: e.target.value })}
                    >
                      <option value="FEMALE">{t('নারী', 'Female')}</option>
                      <option value="MALE">{t('পুরুষ', 'Male')}</option>
                      <option value="OTHER">{t('অন্যান্য', 'Other')}</option>
                    </select>
                  </div>
                </div>

                <div className="mb-2 form-check">
                  <input
                    type="checkbox"
                    className="form-check-input"
                    id="chkDisab"
                    checked={memberDraft.has_disability}
                    onChange={(e) => setMemberDraft({ ...memberDraft, has_disability: e.target.checked })}
                  />
                  <label className="form-check-label small" htmlFor="chkDisab">
                    {t('প্রতিবন্ধী ব্যক্তি রয়েছে', 'Has Person with Disability')}
                  </label>
                </div>
                <div className="mb-2 form-check">
                  <input
                    type="checkbox"
                    className="form-check-input"
                    id="chkPreg"
                    checked={memberDraft.is_pregnant_lactating}
                    onChange={(e) => setMemberDraft({ ...memberDraft, is_pregnant_lactating: e.target.checked })}
                  />
                  <label className="form-check-label small" htmlFor="chkPreg">
                    {t('গর্ভবতী বা স্তন্যদাত্রী মা', 'Pregnant or Lactating Mother')}
                  </label>
                </div>
              </div>
              <div className="modal-footer">
                <button type="button" className="btn btn-secondary btn-sm" onClick={() => setAddMemberModal(false)}>
                  {t('বাতিল', 'Cancel')}
                </button>
                <button
                  type="button"
                  className="btn btn-primary btn-sm"
                  onClick={() => addMemberMutation.mutate(memberDraft)}
                  disabled={addMemberMutation.isLoading}
                >
                  {t('সংরক্ষণ করুন', 'Save')}
                </button>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* MODAL: Link Disaster */}
      {linkDisasterModal && (
        <div className="modal show d-block" tabIndex="-1" style={{ backgroundColor: 'rgba(0,0,0,0.5)' }}>
          <div className="modal-dialog">
            <div className="modal-content shadow-lg">
              <div className="modal-header">
                <h5 className="modal-title fw-bold">
                  {t('দুর্যোগ ঘোষণায় পরিবারকে অন্তর্ভুক্ত করুন', 'Enroll Household in Disaster Event')}
                </h5>
                <button type="button" className="btn-close" onClick={() => setLinkDisasterModal(false)}></button>
              </div>
              <div className="modal-body">
                <div className="mb-3">
                  <label className="form-label small fw-bold">
                    {t('দুর্যোগ নির্বাচন করুন *', 'Select Disaster Event *')}
                  </label>
                  <select
                    className="form-select"
                    value={selectedDisasterId}
                    onChange={(e) => setSelectedDisasterId(e.target.value)}
                  >
                    <option value="">{t('বাছাই করুন...', 'Select...')}</option>
                    {disastersList?.map((d) => (
                      <option key={d.id} value={d.id}>
                        {d.disaster_code} - {lang === 'en' ? (d.name_en || d.name_bn) : (d.name_bn || d.name_en)}
                      </option>
                    ))}
                  </select>
                </div>
                <div className="mb-3">
                  <label className="form-label small fw-bold">
                    {t('অন্তর্ভুক্তির কারণ / ক্ষয়ক্ষতির বর্ণনা', 'Reason for Enrollment / Damage Summary')}
                  </label>
                  <textarea
                    className="form-control"
                    rows="3"
                    placeholder={t('বাড়িঘর বিধ্বস্ত, আবাদি জমি প্লাবিত...', 'House damaged, cropland flooded...')}
                    value={disasterCriteria}
                    onChange={(e) => setDisasterCriteria(e.target.value)}
                  ></textarea>
                </div>
              </div>
              <div className="modal-footer">
                <button type="button" className="btn btn-secondary btn-sm" onClick={() => setLinkDisasterModal(false)}>
                  {t('বাতিল', 'Cancel')}
                </button>
                <button
                  type="button"
                  className="btn btn-primary btn-sm"
                  disabled={!selectedDisasterId || linkDisasterMutation.isLoading}
                  onClick={() =>
                    linkDisasterMutation.mutate({
                      disaster_event_id: selectedDisasterId,
                      eligibility_criteria: disasterCriteria,
                    })
                  }
                >
                  {t('তালিকাভুক্ত করুন', 'Enroll Household')}
                </button>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* MODAL: Verify Step */}
      {verifyModal && (
        <div className="modal show d-block" tabIndex="-1" style={{ backgroundColor: 'rgba(0,0,0,0.5)' }}>
          <div className="modal-dialog">
            <div className="modal-content shadow-lg">
              <div className="modal-header">
                <h5 className="modal-title fw-bold">
                  {t('মাঠপর্যায়ে যাচাইকরণ রেকর্ড (Verify Step)', 'Record Field Verification Step')}
                </h5>
                <button type="button" className="btn-close" onClick={() => setVerifyModal(false)}></button>
              </div>
              <div className="modal-body">
                <div className="mb-3">
                  <label className="form-label small fw-bold">{t('যাচাই ধাপ (Stage)', 'Verification Stage')}</label>
                  <select
                    className="form-select"
                    value={verifyStage}
                    onChange={(e) => setVerifyStage(e.target.value)}
                  >
                    <option value="FIELD_SURVEY">{t('মাঠ জরিপ (Field Survey)', 'Field Survey')}</option>
                    <option value="ADDRESS_CHECK">{t('ঠিকানা যাচাই (Address Check)', 'Address Check')}</option>
                    <option value="NID_CHECK">{t('এনআইডি যাচাই (NID Verification)', 'NID Verification')}</option>
                  </select>
                </div>
                <div className="mb-3">
                  <label className="form-label small fw-bold">{t('ফলাফল (Status)', 'Result Status')}</label>
                  <select
                    className="form-select"
                    value={verifyStatus}
                    onChange={(e) => setVerifyStatus(e.target.value)}
                  >
                    <option value="VERIFIED">{t('সঠিক ও অনুমোদিত (Verified)', 'Verified')}</option>
                    <option value="REJECTED">{t('ত্রুটিপূর্ণ / বাতিল (Rejected)', 'Rejected')}</option>
                  </select>
                </div>
                <div className="mb-3">
                  <label className="form-label small fw-bold">{t('মন্তব্য ও পর্যবেক্ষণ (Remarks)', 'Remarks & Observations')}</label>
                  <textarea
                    className="form-control"
                    rows="3"
                    value={verifyRemarks}
                    onChange={(e) => setVerifyRemarks(e.target.value)}
                    placeholder={t('মাঠ পরিদর্শন সাপেক্ষে মন্তব্য লিখুন...', 'Enter field inspection remarks...')}
                  ></textarea>
                </div>
              </div>
              <div className="modal-footer">
                <button type="button" className="btn btn-secondary btn-sm" onClick={() => setVerifyModal(false)}>
                  {t('বাতিল', 'Cancel')}
                </button>
                <button
                  type="button"
                  className="btn btn-primary btn-sm"
                  disabled={verifyStepMutation.isLoading}
                  onClick={() =>
                    verifyStepMutation.mutate({
                      stage: verifyStage,
                      status: verifyStatus,
                      remarks: verifyRemarks,
                    })
                  }
                >
                  {t('সংরক্ষণ করুন', 'Save')}
                </button>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* MODAL: Approval / Rejection */}
      {approvalModal && (
        <div className="modal show d-block" tabIndex="-1" style={{ backgroundColor: 'rgba(0,0,0,0.5)' }}>
          <div className="modal-dialog">
            <div className={`modal-content shadow-lg border-${approvalAction === 'APPROVE' ? 'success' : 'danger'}`}>
              <div className={`modal-header bg-${approvalAction === 'APPROVE' ? 'success' : 'danger'}-subtle`}>
                <h5 className="modal-title fw-bold">
                  {approvalAction === 'APPROVE'
                    ? t('উপকারভোগী চূড়ান্ত অনুমোদন', 'Final Beneficiary Approval')
                    : t('উপকারভোগী বাতিলকরণ', 'Reject Beneficiary Record')}
                </h5>
                <button type="button" className="btn-close" onClick={() => setApprovalModal(false)}></button>
              </div>
              <div className="modal-body">
                <p>
                  {approvalAction === 'APPROVE'
                    ? t(
                        'আপনি কি নিশ্চিতভাবে এই পরিবারকে ত্রাণ সহায়তার জন্য অনুমোদন করতে চান?',
                        'Are you sure you want to APPROVE this household for relief assistance?'
                      )
                    : t(
                        'আপনি কি নিশ্চিতভাবে এই পরিবারকে ত্রাণ সহায়তার তালিকা থেকে বাতিল করতে চান?',
                        'Are you sure you want to REJECT this household from relief assistance?'
                      )}
                </p>
                <div className="mb-3">
                  <label className="form-label small fw-bold">
                    {t('মন্তব্য / সিদ্ধান্তের বিবরণ', 'Remarks / Decision Notes')}
                  </label>
                  <textarea
                    className="form-control"
                    rows="3"
                    value={approvalRemarks}
                    onChange={(e) => setApprovalRemarks(e.target.value)}
                    placeholder={t('অনুমোদনের কারণ বা রেফারেন্স নম্বর লিখুন...', 'Enter approval/rejection reason or reference number...')}
                  ></textarea>
                </div>
              </div>
              <div className="modal-footer">
                <button type="button" className="btn btn-secondary btn-sm" onClick={() => setApprovalModal(false)}>
                  {t('বাতিল', 'Cancel')}
                </button>
                <button
                  type="button"
                  className={`btn btn-${approvalAction === 'APPROVE' ? 'success' : 'danger'} btn-sm`}
                  disabled={approvalMutation.isLoading}
                  onClick={() =>
                    approvalMutation.mutate({
                      action: approvalAction,
                      remarks: approvalRemarks,
                    })
                  }
                >
                  {t('নিশ্চিত করুন', 'Confirm')}
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};

export default BeneficiaryDetailPage;
