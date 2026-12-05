import React, { useEffect, useMemo, useState } from 'react';
import { NavLink, useLocation } from 'react-router-dom';
import { useAuth } from '../../hooks/useAuth';
import { useLanguage } from '../../contexts/LanguageContext';
import { canInitiateNid, canViewNid } from '../../modules/nid/utils/nidPermissions';
import {
  canCreateBeneficiaries,
  canExportBeneficiaries,
  canReviewDuplicates,
  canViewBeneficiaries,
} from '../../modules/beneficiary/utils/beneficiaryPermissions';
import { canCreateDisaster } from '../../modules/disaster/utils/disasterPermissions';
import {
  canCreateAllocation,
  canCreateRequisition,
  canRecordDistribution,
} from '../../modules/relief/utils/reliefPermissions';
import { canCreateOperation } from '../../modules/response/utils/responsePermissions';
import { canCreateProject } from '../../modules/project/utils/projectPermissions';
import { canWriteResourceAssets } from '../../modules/resource/utils/resourcePermissions';
import { canManageFacilities } from '../../modules/warehouse/utils/warehousePermissions';
import { canCreateDamage } from '../../modules/damage/utils/damagePermissions';
import { canWriteVolunteers } from '../../modules/volunteer/utils/volunteerPermissions';
import {
  canManageDelegations,
  canManageWorkflowConfig,
  canSubmitWorkflow,
  canViewWorkflow,
} from '../../modules/workflow/utils/workflowPermissions';
import {
  canCreateUsers,
  canManageRoleConfig,
  canViewRoles,
  canViewUsers,
} from '../../modules/user-management/utils/userPermissions';
import {
  canManageNotificationTemplates,
  canSendNotificationBroadcast,
  canViewNotificationLogs,
} from '../../modules/notification/utils/notificationPermissions';
import {
  canManageDocumentCategories,
  canUploadDocuments,
  canViewDocuments,
} from '../../modules/document/utils/documentPermissions';
import {
  canExportAnalytics,
  canViewAnalytics,
  canViewSitreps,
} from '../../modules/reporting/utils/reportingPermissions';
import {
  canViewAuditLogs,
  canViewPiiAuditLogs,
} from '../../modules/audit/utils/auditPermissions';
import { canViewGisMap } from '../../modules/gis/utils/gisPermissions';
import {
  canConfigureAiModel,
  canGenerateAiReports,
  canViewAiInsights,
} from '../../modules/ai/utils/aiPermissions';

const STORAGE_KEY = 'idms_sidebar_expanded_groups';

export const Sidebar = ({ isOpen, isCollapsed, onNavigate }) => {
  const { user } = useAuth();
  const { t } = useLanguage();
  const location = useLocation();
  const role = user?.roles?.[0] || 'GUEST';

  const showBeneficiaryView = canViewBeneficiaries(user);
  const showBeneficiaryCreate = canCreateBeneficiaries(user);
  const showBeneficiaryDedup = canReviewDuplicates(user);
  const showBeneficiaryExport = canExportBeneficiaries(user);
  const showNidView = canViewNid(user);
  const showNidInitiate = canInitiateNid(user);
  const showDisasterCreate = canCreateDisaster(user);
  const showReliefReqCreate = canCreateRequisition(user);
  const showReliefAllocCreate = canCreateAllocation(user);
  const showReliefDistribute = canRecordDistribution(user);
  const showResponseOpCreate = canCreateOperation(user);
  const showProjectCreate = canCreateProject(user);
  const showResourceCreate = canWriteResourceAssets(user);
  const showWarehouseManage = canManageFacilities(user);
  const showDamageCreate = canCreateDamage(user);
  const showVolunteerCreate = canWriteVolunteers(user);
  const showWorkflowView = canViewWorkflow(user);
  const showWorkflowSubmit = canSubmitWorkflow(user);
  const showWorkflowConfig = canManageWorkflowConfig(user);
  const showWorkflowDelegations = canManageDelegations(user);
  const showUsersView = canViewUsers(user);
  const showUsersCreate = canCreateUsers(user);
  const showRolesView = canViewRoles(user);
  const showRolesManage = canManageRoleConfig(user);
  const showNotifLogs = canViewNotificationLogs(user);
  const showNotifSend = canSendNotificationBroadcast(user);
  const showNotifTemplates = canManageNotificationTemplates(user);
  const showDocView = canViewDocuments(user);
  const showDocUpload = canUploadDocuments(user);
  const showDocCategories = canManageDocumentCategories(user);
  const showReportingView = canViewAnalytics(user);
  const showReportingExport = canExportAnalytics(user);
  const showSitrepView = canViewSitreps(user);
  const showAuditView = canViewAuditLogs(user);
  const showAuditPii = canViewPiiAuditLogs(user);
  const showGisMap = canViewGisMap(user);
  const showAiView = canViewAiInsights(user);
  const showAiReport = canGenerateAiReports(user);
  const showAiConfig = canConfigureAiModel(user);

  const sections = useMemo(() => {
    const list = [
      {
        id: 'main',
        title: t('প্রধান মেনু', 'Main Menu'),
        prefixes: ['/dashboard', '/system'],
        items: [
          { to: '/dashboard', icon: 'bi-speedometer2', label: t('ড্যাশবোর্ড', 'Dashboard') },
          { to: '/system/health', icon: 'bi-heart-pulse-fill text-danger', label: t('সিস্টেম অবস্থা', 'System Health') },
        ],
      },
      {
        id: 'm01',
        visible: showBeneficiaryView,
        title: t('উপকারভোগী ব্যবস্থাপনা (M01)', 'Beneficiary Management (M01)'),
        prefixes: ['/beneficiary'],
        items: [
          { to: '/beneficiary/dashboard', icon: 'bi-pie-chart-fill text-primary', label: t('উপকারভোগী ড্যাশবোর্ড', 'Beneficiary Dashboard') },
          { to: '/beneficiary/households', icon: 'bi-people-fill text-info', label: t('মাস্টার রেজিস্ট্রি', 'Master Registry') },
          ...(showBeneficiaryCreate
            ? [{ to: '/beneficiary/register', icon: 'bi-person-plus-fill text-success', label: t('নতুন পরিবার নিবন্ধন', 'Register Household') }]
            : []),
          ...(showBeneficiaryDedup
            ? [{ to: '/beneficiary/duplicates', icon: 'bi-person-exclamation text-danger', label: t('ডুপ্লিকেট পর্যালোচনা', 'Duplicate Review') }]
            : []),
          ...(showBeneficiaryExport
            ? [{ to: '/beneficiary/import-export', icon: 'bi-file-earmark-excel-fill text-success', label: t('ইমপোর্ট ও এক্সপোর্ট', 'Import & Export') }]
            : []),
        ],
      },
      {
        id: 'm02',
        visible: showNidView,
        title: t('জাতীয় পরিচয়পত্র যাচাই (M02)', 'NID Verification (M02)'),
        prefixes: ['/nid'],
        items: [
          { to: '/nid/dashboard', icon: 'bi-person-vcard-fill text-primary', label: t('এনআইডি ড্যাশবোর্ড', 'NID Dashboard') },
          ...(showNidInitiate
            ? [{ to: '/nid/verify', icon: 'bi-patch-check-fill text-success', label: t('এনআইডি যাচাই করুন', 'Verify NID') }]
            : []),
          { to: '/nid/verifications', icon: 'bi-clock-history text-info', label: t('যাচাই ইতিহাস', 'Verification History') },
        ],
      },
      {
        id: 'm03',
        title: t('দুর্যোগ তথ্য ব্যবস্থাপনা (M03)', 'Disaster Info (M03)'),
        prefixes: ['/disaster'],
        items: [
          { to: '/disaster/dashboard', icon: 'bi-tsunami text-danger', label: t('দুর্যোগ ড্যাশবোর্ড', 'Disaster Dashboard') },
          { to: '/disaster/events', icon: 'bi-exclamation-diamond text-warning', label: t('দুর্যোগ তালিকা', 'Disaster Registry') },
          ...(showDisasterCreate
            ? [{ to: '/disaster/events/new', icon: 'bi-plus-circle-fill text-danger', label: t('নতুন দুর্যোগ নিবন্ধন', 'Register Disaster') }]
            : []),
          { to: '/disaster/map', icon: 'bi-map-fill text-primary', label: t('জিআইএস মানচিত্র', 'GIS Disaster Map') },
        ],
      },
      {
        id: 'm04',
        title: t('ত্রাণ বিতরণ ব্যবস্থাপনা (M04)', 'Relief Distribution (M04)'),
        prefixes: ['/relief'],
        items: [
          { to: '/relief/dashboard', icon: 'bi-box-seam-fill text-success', label: t('ত্রাণ ড্যাশবোর্ড', 'Relief Dashboard') },
          { to: '/relief/requisitions', icon: 'bi-file-earmark-text text-primary', label: t('ত্রাণ চাহিদাপত্র', 'Requisitions') },
          ...(showReliefReqCreate
            ? [{ to: '/relief/requisitions/new', icon: 'bi-plus-circle text-success', label: t('নতুন চাহিদাপত্র', 'New Requisition') }]
            : []),
          { to: '/relief/allocations', icon: 'bi-truck text-info', label: t('ত্রাণ বরাদ্দ আদেশ', 'Allocations') },
          ...(showReliefAllocCreate
            ? [{ to: '/relief/allocations/new', icon: 'bi-clipboard-plus text-primary', label: t('নতুন বরাদ্দ আদেশ', 'New Allocation') }]
            : []),
          {
            to: '/relief/distributions',
            icon: 'bi-hand-index-thumb-fill text-warning',
            label: showReliefDistribute
              ? t('ত্রাণ বিতরণ ও ভাউচার', 'Handover & Vouchers')
              : t('বিতরণ ভাউচার লেজার', 'Distribution Ledger'),
          },
        ],
      },
      {
        id: 'm05',
        title: t('দুর্যোগ সাড়াদান ব্যবস্থাপনা (M05)', 'Disaster Response (M05)'),
        prefixes: ['/response'],
        items: [
          { to: '/response/dashboard', icon: 'bi-broadcast-pin text-danger', label: t('সাড়াদান ড্যাশবোর্ড', 'Response Dashboard') },
          { to: '/response/operations', icon: 'bi-shield-exclamation text-primary', label: t('সাড়াদান অভিযানসমূহ', 'Response Operations') },
          ...(showResponseOpCreate
            ? [{ to: '/response/operations/new', icon: 'bi-plus-circle text-danger', label: t('নতুন অভিযান তৈরি', 'New Operation') }]
            : []),
          { to: '/response/map', icon: 'bi-map text-success', label: t('সাড়াদান জিআইএস মানচিত্র', 'Response GIS Map') },
        ],
      },
      {
        id: 'm06',
        title: t('প্রকল্প ব্যবস্থাপনা (M06)', 'Project Management (M06)'),
        prefixes: ['/project'],
        items: [
          { to: '/project/dashboard', icon: 'bi-kanban-fill text-primary', label: t('প্রকল্প ড্যাশবোর্ড', 'Project Dashboard') },
          { to: '/project/schemes', icon: 'bi-list-check text-info', label: t('প্রকল্প তালিকা', 'Project Registry') },
          ...(showProjectCreate
            ? [{ to: '/project/schemes/new', icon: 'bi-plus-circle text-primary', label: t('নতুন প্রকল্প নিবন্ধন', 'Register Project') }]
            : []),
          { to: '/project/reports', icon: 'bi-file-earmark-bar-graph text-warning', label: t('প্রকল্প প্রতিবেদন', 'Project Reports') },
          { to: '/project/map', icon: 'bi-geo-alt-fill text-success', label: t('প্রকল্প জিআইএস মানচিত্র', 'Project GIS Map') },
        ],
      },
      {
        id: 'm07',
        title: t('সম্পদ ব্যবস্থাপনা (M07)', 'Resource Management (M07)'),
        prefixes: ['/resource'],
        items: [
          { to: '/resource/dashboard', icon: 'bi-truck-front-fill text-primary', label: t('সম্পদ ড্যাশবোর্ড', 'Resource Dashboard') },
          { to: '/resource/assets', icon: 'bi-boxes text-info', label: t('সম্পদ রেজিস্টার', 'Resource Register') },
          ...(showResourceCreate
            ? [{ to: '/resource/assets/new', icon: 'bi-plus-circle text-primary', label: t('নতুন সম্পদ নিবন্ধন', 'Register Resource') }]
            : []),
          { to: '/resource/allocations', icon: 'bi-send-check text-success', label: t('সম্পদ বরাদ্দ ও ব্যবহার', 'Allocations & Returns') },
          { to: '/resource/maintenance', icon: 'bi-wrench-adjustable-circle text-warning', label: t('রক্ষণাবেক্ষণ ও পরিদর্শন', 'Maintenance & Alerts') },
          { to: '/resource/human-deployments', icon: 'bi-people-fill text-secondary', label: t('মানবসম্পদ মোতায়েন', 'Human Resources') },
          { to: '/resource/map', icon: 'bi-geo-alt-fill text-danger', label: t('সম্পদ জিআইএস মানচিত্র', 'Resource GIS Map') },
        ],
      },
      {
        id: 'm08',
        title: t('গুদাম ও মজুদ ব্যবস্থাপনা (M08)', 'Warehouse & Inventory (M08)'),
        prefixes: ['/warehouse'],
        items: [
          { to: '/warehouse/dashboard', icon: 'bi-building-fill-check text-primary', label: t('গুদাম ড্যাশবোর্ড ও সতর্কতা', 'Warehouse Dashboard') },
          { to: '/warehouse/facilities', icon: 'bi-houses-fill text-info', label: t('গুদাম ও সংরক্ষণাগার', 'Warehouses') },
          ...(showWarehouseManage
            ? [{ to: '/warehouse/facilities/new', icon: 'bi-plus-circle text-primary', label: t('নতুন গুদাম নিবন্ধন', 'Register Warehouse') }]
            : []),
          { to: '/warehouse/items', icon: 'bi-tags-fill text-secondary', label: t('পণ্য ক্যাটালগ (Items)', 'Inventory Items') },
          { to: '/warehouse/inventory', icon: 'bi-boxes text-success', label: t('মজুদ ও অপরিবর্তনীয় লেজার', 'Stock & Ledger') },
          { to: '/warehouse/receipts', icon: 'bi-box-arrow-in-down text-success', label: t('ক্রয় ও মালামাল গ্রহণ (GRN)', 'Receiving (GRN)') },
          { to: '/warehouse/transfers', icon: 'bi-arrow-left-right text-primary', label: t('আন্তঃগুদাম স্থানান্তর', 'Warehouse Transfers') },
          { to: '/warehouse/relief-issue', icon: 'bi-truck text-warning', label: t('ত্রাণ বরাদ্দ স্টক ইস্যু', 'Relief Stock Issue') },
          { to: '/warehouse/reports', icon: 'bi-file-earmark-spreadsheet-fill text-danger', label: t('গুদাম প্রতিবেদনসমূহ', 'Warehouse Reports') },
        ],
      },
      {
        id: 'm09',
        title: t('ক্ষয়ক্ষতি নিরূপণ - ডি-ফর্ম (M09)', 'Damage Assessment (M09)'),
        prefixes: ['/damage'],
        items: [
          { to: '/damage/dashboard', icon: 'bi-clipboard2-data-fill text-danger', label: t('ক্ষয়ক্ষতি ড্যাশবোর্ড', 'Damage Dashboard') },
          { to: '/damage/assessments', icon: 'bi-list-ul text-primary', label: t('ডি-ফর্ম তালিকা', 'D-Form Registry') },
          ...(showDamageCreate
            ? [{ to: '/damage/assessments/new', icon: 'bi-plus-circle-fill text-danger', label: t('নতুন ডি-ফর্ম নিবন্ধন', 'New D-Form') }]
            : []),
          { to: '/damage/map', icon: 'bi-geo-alt-fill text-warning', label: t('ক্ষয়ক্ষতি জিআইএস ও হিটম্যাপ', 'Damage GIS & Heatmap') },
          { to: '/damage/reports', icon: 'bi-file-earmark-bar-graph-fill text-success', label: t('ক্ষয়ক্ষতি প্রতিবেদন', 'Damage Reports') },
        ],
      },
      {
        id: 'm10',
        title: t('স্বেচ্ছাসেবক ব্যবস্থাপনা (M10)', 'Volunteer Management (M10)'),
        prefixes: ['/volunteer'],
        items: [
          { to: '/volunteer/dashboard', icon: 'bi-people-fill text-primary', label: t('স্বেচ্ছাসেবক ড্যাশবোর্ড', 'Volunteer Dashboard') },
          { to: '/volunteer/volunteers', icon: 'bi-person-lines-fill text-info', label: t('স্বেচ্ছাসেবক রোস্টার', 'Volunteer Roster') },
          ...(showVolunteerCreate
            ? [{ to: '/volunteer/volunteers/new', icon: 'bi-person-plus-fill text-success', label: t('নতুন স্বেচ্ছাসেবক নিবন্ধন', 'Register Volunteer') }]
            : []),
          { to: '/volunteer/organizations', icon: 'bi-building-check text-secondary', label: t('স্বেচ্ছাসেবক সংগঠন', 'Organizations') },
          { to: '/volunteer/deployments', icon: 'bi-send-check-fill text-danger', label: t('মোতায়েন ও উপস্থিতি', 'Deployments & Attendance') },
          { to: '/volunteer/training', icon: 'bi-mortarboard-fill text-warning', label: t('প্রশিক্ষণ ও সনদ', 'Training & Certificates') },
          { to: '/volunteer/reports', icon: 'bi-file-earmark-spreadsheet text-success', label: t('স্বেচ্ছাসেবক প্রতিবেদন', 'Volunteer Reports') },
        ],
      },
      {
        id: 'm11',
        visible: showWorkflowView,
        title: t('কর্মপ্রবাহ ব্যবস্থাপনা (M11)', 'Workflow Management (M11)'),
        prefixes: ['/workflow'],
        items: [
          { to: '/workflow/dashboard', icon: 'bi-diagram-3-fill text-primary', label: t('কর্মপ্রবাহ ড্যাশবোর্ড', 'Workflow Dashboard') },
          { to: '/workflow/instances', icon: 'bi-list-check text-info', label: t('অনুমোদন ও কর্মপ্রবাহ সারি', 'Approval Queues') },
          ...(showWorkflowSubmit
            ? [{ to: '/workflow/submit', icon: 'bi-send-plus-fill text-success', label: t('নতুন অনুমোদন আবেদন', 'Submit Request') }]
            : []),
          ...(showWorkflowDelegations
            ? [{ to: '/workflow/delegations', icon: 'bi-person-check-fill text-warning', label: t('প্রতিনিধিত্ব নিয়মাবলী', 'Delegations') }]
            : []),
          ...(showWorkflowConfig
            ? [{ to: '/workflow/configurations', icon: 'bi-sliders text-dark', label: t('কর্মপ্রবাহ কনফিগারেশন', 'Workflow Configs') }]
            : []),
        ],
      },
      {
        id: 'm12',
        visible: showUsersView || showRolesView,
        title: t('ব্যবহারকারী ও আরবিএসি (M12)', 'User & Access (M12)'),
        prefixes: ['/user-management'],
        items: [
          ...(showUsersView
            ? [
                { to: '/user-management/dashboard', icon: 'bi-person-gear text-primary', label: t('ব্যবহারকারী ড্যাশবোর্ড', 'User Dashboard') },
                { to: '/user-management/users', icon: 'bi-people-fill text-info', label: t('ব্যবহারকারী তালিকা', 'User Directory') },
              ]
            : []),
          ...(showUsersCreate
            ? [{ to: '/user-management/users/new', icon: 'bi-person-plus-fill text-success', label: t('নতুন ব্যবহারকারী', 'Provision User') }]
            : []),
          ...(showRolesView
            ? [
                {
                  to: '/user-management/roles',
                  icon: 'bi-shield-lock-fill text-warning',
                  label: showRolesManage ? t('ভূমিকা ও অনুমতি', 'Roles & Permissions') : t('ভূমিকা তালিকা', 'View Roles'),
                },
              ]
            : []),
          ...(showUsersView
            ? [{ to: '/user-management/organizations', icon: 'bi-building-fill text-secondary', label: t('সংগঠন ব্যবস্থাপনা', 'Organizations') }]
            : []),
        ],
      },
      {
        id: 'm13',
        title: t('বিজ্ঞপ্তি ও সতর্কতা (M13)', 'Notifications & Alerts (M13)'),
        prefixes: ['/notifications'],
        items: [
          { to: '/notifications/inbox', icon: 'bi-inbox-fill text-primary', label: t('আমার ইনবক্স', 'My Inbox') },
          ...(showNotifLogs
            ? [
                { to: '/notifications/dashboard', icon: 'bi-bell-fill text-warning', label: t('বিজ্ঞপ্তি ড্যাশবোর্ড', 'Notification Dashboard') },
                { to: '/notifications/alerts', icon: 'bi-exclamation-triangle-fill text-danger', label: t('সতর্কতা ও নিয়ম', 'Alerts & Rules') },
              ]
            : []),
          ...(showNotifSend
            ? [{ to: '/notifications/send', icon: 'bi-megaphone-fill text-danger', label: t('বিজ্ঞপ্তি প্রেরণ', 'Send Notification') }]
            : []),
          ...(showNotifTemplates
            ? [{ to: '/notifications/templates', icon: 'bi-file-earmark-richtext text-info', label: t('বিজ্ঞপ্তি টেমপ্লেট', 'Templates') }]
            : []),
          ...(showNotifLogs
            ? [{ to: '/notifications/logs', icon: 'bi-journal-text text-secondary', label: t('ডেলিভারি লগ', 'Delivery Logs') }]
            : []),
          { to: '/notifications/preferences', icon: 'bi-sliders text-success', label: t('পছন্দ ও ডিভাইস', 'Preferences & Devices') },
        ],
      },
      {
        id: 'm14',
        visible: showDocView || showDocUpload,
        title: t('নথিপত্র ব্যবস্থাপনা (M14)', 'Document Management (M14)'),
        prefixes: ['/documents'],
        items: [
          ...(showDocView
            ? [
                { to: '/documents/dashboard', icon: 'bi-folder2-open text-primary', label: t('নথি ড্যাশবোর্ড', 'Document Dashboard') },
                { to: '/documents', end: true, icon: 'bi-files text-info', label: t('কেন্দ্রীয় নথিপত্র', 'Document Registry') },
              ]
            : []),
          ...(showDocUpload
            ? [{ to: '/documents/upload', icon: 'bi-cloud-upload-fill text-success', label: t('নতুন নথি আপলোড', 'Upload Document') }]
            : []),
          ...(showDocCategories
            ? [{ to: '/documents/categories', icon: 'bi-tags-fill text-warning', label: t('নথি ক্যাটাগরি', 'Document Categories') }]
            : []),
        ],
      },
      {
        id: 'm15',
        visible: showReportingView || showSitrepView,
        title: t('প্রতিবেদন ও বিশ্লেষণ (M15)', 'Reporting & Analytics (M15)'),
        prefixes: ['/reports'],
        items: [
          ...(showReportingView
            ? [
                { to: '/reports/dashboard', icon: 'bi-bar-chart-line-fill text-success', label: t('বিশ্লেষণ ড্যাশবোর্ড', 'Analytics Dashboard') },
                { to: '/reports/geographical', icon: 'bi-geo-alt-fill text-primary', label: t('ভৌগোলিক বিশ্লেষণ', 'Geo & Heatmap') },
                { to: '/reports/time-analytics', icon: 'bi-calendar3-range-fill text-info', label: t('সময়ভিত্তিক ধারা', 'Time & History') },
                { to: '/reports/builder', icon: 'bi-sliders2 text-dark', label: t('রিপোর্ট বিল্ডার', 'Report Builder') },
              ]
            : []),
          ...(showSitrepView
            ? [{ to: '/reports/sitreps', icon: 'bi-file-earmark-medical-fill text-danger', label: t('পরিস্থিতি প্রতিবেদন (SitRep)', 'Situation Reports') }]
            : []),
          ...(showReportingExport
            ? [{ to: '/reports/exports', icon: 'bi-file-earmark-arrow-down-fill text-success', label: t('এক্সপোর্ট কেন্দ্র', 'Export Center') }]
            : []),
        ],
      },
      {
        id: 'm16',
        visible: showAuditView,
        title: t('নিরাপত্তা ও অডিট ট্রেইল (M16)', 'Security & Audit Trail (M16)'),
        prefixes: ['/audit'],
        items: [
          { to: '/audit/dashboard', icon: 'bi-shield-lock-fill text-primary', label: t('অডিট ড্যাশবোর্ড', 'Audit Dashboard') },
          { to: '/audit/logs', icon: 'bi-journal-check text-info', label: t('অডিট ট্রেইল লগ', 'Audit Trail Logs') },
          ...(showAuditPii
            ? [{ to: '/audit/pii-access', icon: 'bi-eye-slash-fill text-warning', label: t('ব্যক্তিগত তথ্য প্রবেশ লগ', 'PII Access Log') }]
            : []),
          { to: '/audit/reports', icon: 'bi-file-earmark-bar-graph-fill text-success', label: t('অডিট প্রতিবেদনসমূহ', 'Audit Reports') },
        ],
      },
      {
        id: 'gis',
        visible: showGisMap,
        title: t('জিআইএস ও মানচিত্র সেবা (GIS)', 'GIS & Spatial Mapping'),
        prefixes: ['/gis'],
        items: [
          { to: '/gis/dashboard', icon: 'bi-globe-asia-australia text-primary', label: t('সমন্বিত জিআইএস মানচিত্র', 'Integrated GIS Map') },
        ],
      },
      {
        id: 'm17',
        visible: showAiView || showAiReport || showAiConfig,
        title: t('এআই সিদ্ধান্ত সহায়তা (M17)', 'AI Decision Support (M17)'),
        prefixes: ['/ai'],
        items: [
          ...(showAiView
            ? [
                { to: '/ai/dashboard', icon: 'bi-cpu-fill text-primary', label: t('এআই সিদ্ধান্ত ড্যাশবোর্ড', 'Decision-Support Dashboard') },
                { to: '/ai/assistant', icon: 'bi-chat-dots-fill text-info', label: t('এআই অনুসন্ধান সহকারী', 'NL Search Assistant') },
                { to: '/ai/reports', icon: 'bi-file-earmark-richtext-fill text-success', label: t('এআই খসড়া প্রতিবেদন', 'AI Reports & Review') },
              ]
            : []),
          ...(showAiConfig
            ? [{ to: '/ai/governance', icon: 'bi-sliders text-danger', label: t('এআই গভর্নেন্স ও নীতি', 'AI Governance & Policy') }]
            : []),
        ],
      },
    ];

    return list.filter((section) => section.visible !== false);
  }, [
    t,
    showNidView,
    showNidInitiate,
    showDisasterCreate,
    showReliefReqCreate,
    showReliefAllocCreate,
    showReliefDistribute,
    showResponseOpCreate,
    showProjectCreate,
    showResourceCreate,
    showWarehouseManage,
    showDamageCreate,
    showVolunteerCreate,
    showWorkflowView,
    showWorkflowSubmit,
    showWorkflowDelegations,
    showWorkflowConfig,
    showUsersView,
    showUsersCreate,
    showRolesView,
    showRolesManage,
    showNotifLogs,
    showNotifSend,
    showNotifTemplates,
    showDocView,
    showDocUpload,
    showDocCategories,
    showReportingView,
    showSitrepView,
    showReportingExport,
    showAuditView,
    showAuditPii,
    showGisMap,
    showAiView,
    showAiReport,
    showAiConfig,
  ]);

  const activeSectionIds = useMemo(
    () =>
      sections
        .filter((s) => s.prefixes.some((prefix) => location.pathname.startsWith(prefix)))
        .map((s) => s.id),
    [sections, location.pathname]
  );

  const [expandedGroups, setExpandedGroups] = useState(() => {
    let initial = { main: true, m01: true };
    try {
      const saved = localStorage.getItem(STORAGE_KEY);
      if (saved) {
        const parsed = JSON.parse(saved);
        if (parsed && typeof parsed === 'object') {
          initial = { ...parsed };
        }
      }
    } catch {
      // ignore storage errors
    }
    activeSectionIds.forEach((id) => {
      initial[id] = true;
    });
    return initial;
  });

  const [prevPathname, setPrevPathname] = useState(location.pathname);
  if (location.pathname !== prevPathname) {
    setPrevPathname(location.pathname);
    if (activeSectionIds.some((id) => !expandedGroups[id])) {
      const next = { ...expandedGroups };
      activeSectionIds.forEach((id) => {
        next[id] = true;
      });
      setExpandedGroups(next);
    }
  }

  useEffect(() => {
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(expandedGroups));
    } catch {
      // ignore storage errors
    }
  }, [expandedGroups]);

  const toggleGroup = (id) => {
    setExpandedGroups((prev) => ({
      ...prev,
      [id]: !prev[id],
    }));
  };

  const allExpanded = sections.every((s) => Boolean(expandedGroups[s.id]));

  const toggleAllGroups = () => {
    const nextValue = !allExpanded;
    const nextState = {};
    sections.forEach((s) => {
      nextState[s.id] = nextValue;
    });
    setExpandedGroups(nextState);
  };

  return (
    <aside
      className={`idms-sidebar ${isOpen ? 'show' : ''} ${isCollapsed ? 'collapsed' : ''}`}
      aria-hidden={isCollapsed}
    >
      <div className="idms-sidebar-toolbar">
        <span className="small fw-semibold text-muted">
          <i className="bi bi-menu-button-wide me-1"></i>
          {t('মডিউল মেনু', 'Module Menu')}
        </span>
        <button
          type="button"
          className="btn btn-link btn-sm p-0 text-decoration-none text-secondary"
          onClick={toggleAllGroups}
          title={allExpanded ? t('সব সংকুচিত করুন', 'Collapse All') : t('সব বিস্তৃত করুন', 'Expand All')}
        >
          <i className={`bi ${allExpanded ? 'bi-arrows-collapse' : 'bi-arrows-expand'} me-1`}></i>
          <small>{allExpanded ? t('সংকুচিত', 'Collapse') : t('বিস্তৃত', 'Expand')}</small>
        </button>
      </div>

      <div className="py-1 idms-sidebar-nav">
        {sections.map((section) => {
          const isGroupOpen = Boolean(expandedGroups[section.id]);
          const hasActiveRoute = activeSectionIds.includes(section.id);

          return (
            <div key={section.id} className="idms-sidebar-group">
              <button
                type="button"
                className={`idms-sidebar-group-toggle ${hasActiveRoute ? 'has-active' : ''}`}
                onClick={() => toggleGroup(section.id)}
                aria-expanded={isGroupOpen}
              >
                <span className="text-truncate">{section.title}</span>
                <i className={`bi ${isGroupOpen ? 'bi-chevron-down' : 'bi-chevron-right'} flex-shrink-0`}></i>
              </button>

              {isGroupOpen && (
                <div className="idms-sidebar-group-items">
                  {section.items.map((item) =>
                    item.disabled ? (
                      <div
                        key={item.label}
                        className="nav-link text-muted opacity-75 d-flex justify-content-between align-items-center"
                      >
                        <span>
                          <i className={`bi ${item.icon} me-2`}></i>
                          {item.label}
                        </span>
                        {item.badge && (
                          <span className="badge bg-light text-secondary border">{item.badge}</span>
                        )}
                      </div>
                    ) : (
                      <NavLink
                        key={item.to}
                        to={item.to}
                        end={Boolean(item.end)}
                        onClick={onNavigate}
                        className={({ isActive }) => `nav-link ${isActive ? 'active' : ''}`}
                      >
                        <i className={`bi ${item.icon} me-2`}></i>
                        <span>{item.label}</span>
                      </NavLink>
                    )
                  )}
                </div>
              )}
            </div>
          );
        })}

        <div className="mt-3 px-3 pb-3">
          <div className="card bg-light border-0 p-2 text-center rounded">
            <small className="text-muted d-block mb-1">{t('বর্তমান ভূমিকা', 'Current Role')}</small>
            <span className="badge bg-secondary text-wrap">{role}</span>
          </div>
        </div>
      </div>
    </aside>
  );
};

export default Sidebar;
