import React, { Suspense, lazy } from 'react';
import { Routes, Route, Navigate } from 'react-router-dom';
import ProtectedRoute from './ProtectedRoute';
import MainLayout from '../components/layout/MainLayout';
import LoginPage from '../modules/auth/LoginPage';
import CallbackPage from '../modules/auth/CallbackPage';
import UnauthorizedPage from '../modules/errors/UnauthorizedPage';
import NotFoundPage from '../modules/errors/NotFoundPage';

const lazyNamed = (importer, exportName) =>
  lazy(() => importer().then((mod) => ({ default: mod[exportName] })));

const RouteLoadingFallback = () => (
  <div className="d-flex flex-column justify-content-center align-items-center py-5 my-5" role="status">
    <div className="spinner-border text-primary mb-3" aria-hidden="true" />
    <span className="text-muted small">লোড হচ্ছে... / Loading module...</span>
  </div>
);

const DashboardPage = lazy(() => import('../modules/dashboard/DashboardPage'));
const HealthPage = lazy(() => import('../modules/system/HealthPage'));

// Module 01: Beneficiary Management Pages
const BeneficiaryDashboardPage = lazy(() => import('../modules/beneficiary/pages/BeneficiaryDashboardPage'));
const BeneficiaryListPage = lazy(() => import('../modules/beneficiary/pages/BeneficiaryListPage'));
const BeneficiaryRegistrationPage = lazy(() => import('../modules/beneficiary/pages/BeneficiaryRegistrationPage'));
const BeneficiaryDetailPage = lazy(() => import('../modules/beneficiary/pages/BeneficiaryDetailPage'));
const BeneficiaryEditPage = lazy(() => import('../modules/beneficiary/pages/BeneficiaryEditPage'));
const DuplicateReviewPage = lazy(() => import('../modules/beneficiary/pages/DuplicateReviewPage'));
const ImportExportPage = lazy(() => import('../modules/beneficiary/pages/ImportExportPage'));

// Module 02: National ID Verification Pages
const NidDashboardPage = lazy(() => import('../modules/nid/pages/NidDashboardPage'));
const NidVerifyPage = lazy(() => import('../modules/nid/pages/NidVerifyPage'));
const NidVerificationListPage = lazy(() => import('../modules/nid/pages/NidVerificationListPage'));
const NidVerificationDetailPage = lazy(() => import('../modules/nid/pages/NidVerificationDetailPage'));

// Module 03: Disaster Information Management Pages
const DisasterDashboardPage = lazy(() => import('../modules/disaster/pages/DisasterDashboardPage'));
const DisasterListPage = lazy(() => import('../modules/disaster/pages/DisasterListPage'));
const DisasterFormPage = lazy(() => import('../modules/disaster/pages/DisasterFormPage'));
const DisasterDetailPage = lazy(() => import('../modules/disaster/pages/DisasterDetailPage'));
const DisasterMapPage = lazy(() => import('../modules/disaster/pages/DisasterMapPage'));

// Module 04: Relief Distribution Management Pages
const ReliefDashboardPage = lazy(() => import('../modules/relief/pages/ReliefDashboardPage'));
const ReliefRequisitionListPage = lazy(() => import('../modules/relief/pages/ReliefRequisitionListPage'));
const ReliefRequisitionFormPage = lazy(() => import('../modules/relief/pages/ReliefRequisitionFormPage'));
const ReliefRequisitionDetailPage = lazy(() => import('../modules/relief/pages/ReliefRequisitionDetailPage'));
const ReliefAllocationListPage = lazy(() => import('../modules/relief/pages/ReliefAllocationListPage'));
const ReliefAllocationFormPage = lazy(() => import('../modules/relief/pages/ReliefAllocationFormPage'));
const ReliefAllocationDetailPage = lazy(() => import('../modules/relief/pages/ReliefAllocationDetailPage'));
const ReliefDistributionPage = lazy(() => import('../modules/relief/pages/ReliefDistributionPage'));

// Module 05: Disaster Response Management Pages
const ResponseDashboardPage = lazy(() => import('../modules/response/pages/ResponseDashboardPage'));
const ResponseOperationListPage = lazy(() => import('../modules/response/pages/ResponseOperationListPage'));
const ResponseOperationFormPage = lazy(() => import('../modules/response/pages/ResponseOperationFormPage'));
const ResponseOperationDetailPage = lazy(() => import('../modules/response/pages/ResponseOperationDetailPage'));
const ResponseMapPage = lazy(() => import('../modules/response/pages/ResponseMapPage'));

// Module 06: Project Management Pages
const ProjectDashboardPage = lazy(() => import('../modules/project/pages/ProjectDashboardPage'));
const ProjectListPage = lazy(() => import('../modules/project/pages/ProjectListPage'));
const ProjectFormPage = lazy(() => import('../modules/project/pages/ProjectFormPage'));
const ProjectDetailPage = lazy(() => import('../modules/project/pages/ProjectDetailPage'));
const ProjectReportsPage = lazy(() => import('../modules/project/pages/ProjectReportsPage'));
const ProjectMapPage = lazy(() => import('../modules/project/pages/ProjectMapPage'));

// Module 07: Resource Management Pages
const ResourceDashboardPage = lazy(() => import('../modules/resource/pages/ResourceDashboardPage'));
const ResourceListPage = lazy(() => import('../modules/resource/pages/ResourceListPage'));
const ResourceFormPage = lazy(() => import('../modules/resource/pages/ResourceFormPage'));
const ResourceDetailPage = lazy(() => import('../modules/resource/pages/ResourceDetailPage'));
const ResourceAllocationPage = lazy(() => import('../modules/resource/pages/ResourceAllocationPage'));
const ResourceMaintenancePage = lazy(() => import('../modules/resource/pages/ResourceMaintenancePage'));

// Module 08: Warehouse & Inventory Management Pages
const WarehouseDashboardPage = lazyNamed(() => import('../modules/warehouse/pages/WarehouseDashboardPage'), 'WarehouseDashboardPage');
const WarehouseFacilityListPage = lazyNamed(() => import('../modules/warehouse/pages/WarehouseFacilityListPage'), 'WarehouseFacilityListPage');
const WarehouseFacilityFormPage = lazyNamed(() => import('../modules/warehouse/pages/WarehouseFacilityFormPage'), 'WarehouseFacilityFormPage');
const WarehouseItemListPage = lazyNamed(() => import('../modules/warehouse/pages/WarehouseItemListPage'), 'WarehouseItemListPage');
const WarehouseInventoryPage = lazyNamed(() => import('../modules/warehouse/pages/WarehouseInventoryPage'), 'WarehouseInventoryPage');
const StockReceiptPage = lazyNamed(() => import('../modules/warehouse/pages/StockReceiptPage'), 'StockReceiptPage');
const WarehouseTransferPage = lazyNamed(() => import('../modules/warehouse/pages/WarehouseTransferPage'), 'WarehouseTransferPage');
const WarehouseReliefIssuePage = lazyNamed(() => import('../modules/warehouse/pages/WarehouseReliefIssuePage'), 'WarehouseReliefIssuePage');
const WarehouseReportsPage = lazyNamed(() => import('../modules/warehouse/pages/WarehouseReportsPage'), 'WarehouseReportsPage');
const HumanResourceDeploymentPage = lazy(() => import('../modules/resource/pages/HumanResourceDeploymentPage'));
const ResourceMapPage = lazy(() => import('../modules/resource/pages/ResourceMapPage'));

// Module 09: Damage Assessment (D-Form) Pages
const DamageDashboardPage = lazy(() => import('../modules/damage/pages/DamageDashboardPage'));
const DamageAssessmentListPage = lazy(() => import('../modules/damage/pages/DamageAssessmentListPage'));
const DamageAssessmentFormPage = lazy(() => import('../modules/damage/pages/DamageAssessmentFormPage'));
const DamageAssessmentDetailPage = lazy(() => import('../modules/damage/pages/DamageAssessmentDetailPage'));
const DamageMapPage = lazy(() => import('../modules/damage/pages/DamageMapPage'));
const DamageReportsPage = lazy(() => import('../modules/damage/pages/DamageReportsPage'));

// Module 10: Volunteer Management Pages
const VolunteerDashboardPage = lazy(() => import('../modules/volunteer/pages/VolunteerDashboardPage'));
const VolunteerListPage = lazy(() => import('../modules/volunteer/pages/VolunteerListPage'));
const VolunteerFormPage = lazy(() => import('../modules/volunteer/pages/VolunteerFormPage'));
const VolunteerDetailPage = lazy(() => import('../modules/volunteer/pages/VolunteerDetailPage'));
const VolunteerOrganizationPage = lazy(() => import('../modules/volunteer/pages/VolunteerOrganizationPage'));
const VolunteerDeploymentPage = lazy(() => import('../modules/volunteer/pages/VolunteerDeploymentPage'));
const VolunteerTrainingPage = lazy(() => import('../modules/volunteer/pages/VolunteerTrainingPage'));
const VolunteerReportsPage = lazy(() => import('../modules/volunteer/pages/VolunteerReportsPage'));

// Module 11: Workflow Management Pages
const WorkflowDashboardPage = lazy(() => import('../modules/workflow/pages/WorkflowDashboardPage'));
const WorkflowInstanceListPage = lazy(() => import('../modules/workflow/pages/WorkflowInstanceListPage'));
const WorkflowSubmitPage = lazy(() => import('../modules/workflow/pages/WorkflowSubmitPage'));
const WorkflowInstanceDetailPage = lazy(() => import('../modules/workflow/pages/WorkflowInstanceDetailPage'));
const WorkflowConfigListPage = lazy(() => import('../modules/workflow/pages/WorkflowConfigListPage'));
const WorkflowConfigFormPage = lazy(() => import('../modules/workflow/pages/WorkflowConfigFormPage'));
const WorkflowDelegationPage = lazy(() => import('../modules/workflow/pages/WorkflowDelegationPage'));

// Module 12: User Management Pages
const UserDashboardPage = lazy(() => import('../modules/user-management/pages/UserDashboardPage'));
const UserListPage = lazy(() => import('../modules/user-management/pages/UserListPage'));
const UserFormPage = lazy(() => import('../modules/user-management/pages/UserFormPage'));
const UserDetailPage = lazy(() => import('../modules/user-management/pages/UserDetailPage'));
const RolePermissionPage = lazy(() => import('../modules/user-management/pages/RolePermissionPage'));
const OrganizationListPage = lazy(() => import('../modules/user-management/pages/OrganizationListPage'));

// Module 13: Notification & Alert Management Pages
const NotificationDashboardPage = lazy(() => import('../modules/notification/pages/NotificationDashboardPage'));
const NotificationCenterPage = lazy(() => import('../modules/notification/pages/NotificationCenterPage'));
const NotificationSendPage = lazy(() => import('../modules/notification/pages/NotificationSendPage'));
const NotificationLogPage = lazy(() => import('../modules/notification/pages/NotificationLogPage'));
const NotificationTemplatePage = lazy(() => import('../modules/notification/pages/NotificationTemplatePage'));
const AlertManagementPage = lazy(() => import('../modules/notification/pages/AlertManagementPage'));
const NotificationPreferencesPage = lazy(() => import('../modules/notification/pages/NotificationPreferencesPage'));

// Module 14: Document Management (e-Docs) Pages
const DocumentDashboardPage = lazy(() => import('../modules/document/pages/DocumentDashboardPage'));
const DocumentListPage = lazy(() => import('../modules/document/pages/DocumentListPage'));
const DocumentUploadPage = lazy(() => import('../modules/document/pages/DocumentUploadPage'));
const DocumentDetailPage = lazy(() => import('../modules/document/pages/DocumentDetailPage'));
const DocumentCategoryPage = lazy(() => import('../modules/document/pages/DocumentCategoryPage'));

// Module 15: Reporting & Analytics Pages
const ReportingDashboardPage = lazy(() => import('../modules/reporting/pages/ReportingDashboardPage'));
const GeographicalAnalyticsPage = lazy(() => import('../modules/reporting/pages/GeographicalAnalyticsPage'));
const TimeAnalyticsPage = lazy(() => import('../modules/reporting/pages/TimeAnalyticsPage'));
const ReportBuilderPage = lazy(() => import('../modules/reporting/pages/ReportBuilderPage'));
const SitrepPage = lazy(() => import('../modules/reporting/pages/SitrepPage'));
const ExportCenterPage = lazy(() => import('../modules/reporting/pages/ExportCenterPage'));

// Module 16: Centralized Audit Trail Pages
const AuditDashboardPage = lazy(() => import('../modules/audit/pages/AuditDashboardPage'));
const AuditLogListPage = lazy(() => import('../modules/audit/pages/AuditLogListPage'));
const AuditLogDetailPage = lazy(() => import('../modules/audit/pages/AuditLogDetailPage'));
const AuditPiiAccessPage = lazy(() => import('../modules/audit/pages/AuditPiiAccessPage'));
const AuditReportsPage = lazy(() => import('../modules/audit/pages/AuditReportsPage'));

// GIS Subsystem
const GisDashboardPage = lazy(() => import('../modules/gis/pages/GisDashboardPage'));

// Module 17: Artificial Intelligence Features Pages
const AiDecisionDashboardPage = lazy(() => import('../modules/ai/pages/AiDecisionDashboardPage'));
const AiAssistantPage = lazy(() => import('../modules/ai/pages/AiAssistantPage'));
const AiReportsPage = lazy(() => import('../modules/ai/pages/AiReportsPage'));
const AiGovernanceConfigPage = lazy(() => import('../modules/ai/pages/AiGovernanceConfigPage'));

export const AppRoutes = () => {
  return (
    <Suspense fallback={<RouteLoadingFallback />}>
      <Routes>
      {/* Public Authentication Routes */}
      <Route path="/login" element={<LoginPage />} />
      <Route path="/auth/callback" element={<CallbackPage />} />

      {/* Protected Core Application Routes */}
      <Route
        path="/dashboard"
        element={
          <ProtectedRoute>
            <MainLayout>
              <DashboardPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />

      <Route
        path="/system/health"
        element={
          <ProtectedRoute>
            <MainLayout>
              <HealthPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />

      {/* Module 01: Beneficiary Management Routes */}
      <Route
        path="/beneficiary/dashboard"
        element={
          <ProtectedRoute>
            <MainLayout>
              <BeneficiaryDashboardPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />

      <Route
        path="/beneficiary/households"
        element={
          <ProtectedRoute>
            <MainLayout>
              <BeneficiaryListPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />

      <Route
        path="/beneficiary/register"
        element={
          <ProtectedRoute>
            <MainLayout>
              <BeneficiaryRegistrationPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />

      <Route
        path="/beneficiary/households/:id"
        element={
          <ProtectedRoute>
            <MainLayout>
              <BeneficiaryDetailPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />

      <Route
        path="/beneficiary/households/:id/edit"
        element={
          <ProtectedRoute>
            <MainLayout>
              <BeneficiaryEditPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />

      <Route
        path="/beneficiary/duplicates"
        element={
          <ProtectedRoute>
            <MainLayout>
              <DuplicateReviewPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />

      <Route
        path="/beneficiary/import-export"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ImportExportPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />

      {/* Module 02: National ID Verification Routes */}
      <Route
        path="/nid/dashboard"
        element={
          <ProtectedRoute>
            <MainLayout>
              <NidDashboardPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/nid/verify"
        element={
          <ProtectedRoute>
            <MainLayout>
              <NidVerifyPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/nid/verifications"
        element={
          <ProtectedRoute>
            <MainLayout>
              <NidVerificationListPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/nid/verifications/:id"
        element={
          <ProtectedRoute>
            <MainLayout>
              <NidVerificationDetailPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />

      {/* Module 03: Disaster Information Management Routes */}
      <Route
        path="/disaster/dashboard"
        element={
          <ProtectedRoute>
            <MainLayout>
              <DisasterDashboardPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/disaster/events"
        element={
          <ProtectedRoute>
            <MainLayout>
              <DisasterListPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/disaster/events/new"
        element={
          <ProtectedRoute>
            <MainLayout>
              <DisasterFormPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/disaster/events/:id/edit"
        element={
          <ProtectedRoute>
            <MainLayout>
              <DisasterFormPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/disaster/events/:id"
        element={
          <ProtectedRoute>
            <MainLayout>
              <DisasterDetailPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/disaster/map"
        element={
          <ProtectedRoute>
            <MainLayout>
              <DisasterMapPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />

      {/* Module 04: Relief Distribution Management Routes */}
      <Route
        path="/relief/dashboard"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ReliefDashboardPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/relief/requisitions"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ReliefRequisitionListPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/relief/requisitions/new"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ReliefRequisitionFormPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/relief/requisitions/:id"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ReliefRequisitionDetailPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/relief/allocations"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ReliefAllocationListPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/relief/allocations/new"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ReliefAllocationFormPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/relief/allocations/:id"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ReliefAllocationDetailPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/relief/distributions"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ReliefDistributionPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />

      {/* Module 05: Disaster Response Management Routes */}
      <Route
        path="/response/dashboard"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ResponseDashboardPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/response/operations"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ResponseOperationListPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/response/operations/new"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ResponseOperationFormPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/response/operations/:id/edit"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ResponseOperationFormPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/response/operations/:id"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ResponseOperationDetailPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/response/map"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ResponseMapPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />

      {/* Module 06: Project Management Routes */}
      <Route
        path="/project/dashboard"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ProjectDashboardPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/project/schemes"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ProjectListPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/project/schemes/new"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ProjectFormPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/project/schemes/:id/edit"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ProjectFormPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/project/schemes/:id"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ProjectDetailPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/project/reports"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ProjectReportsPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/project/map"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ProjectMapPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />

      {/* Module 07: Resource Management Routes */}
      <Route
        path="/resource/dashboard"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ResourceDashboardPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/resource/assets"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ResourceListPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/resource/assets/new"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ResourceFormPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/resource/assets/:id/edit"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ResourceFormPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/resource/assets/:id"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ResourceDetailPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/resource/allocations"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ResourceAllocationPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/resource/maintenance"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ResourceMaintenancePage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/resource/human-deployments"
        element={
          <ProtectedRoute>
            <MainLayout>
              <HumanResourceDeploymentPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/resource/map"
        element={
          <ProtectedRoute>
            <MainLayout>
              <ResourceMapPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />

      {/* Module 08: Warehouse & Inventory Management Routes */}
      <Route
        path="/warehouse/dashboard"
        element={
          <ProtectedRoute>
            <MainLayout>
              <WarehouseDashboardPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/warehouse/facilities"
        element={
          <ProtectedRoute>
            <MainLayout>
              <WarehouseFacilityListPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/warehouse/facilities/new"
        element={
          <ProtectedRoute>
            <MainLayout>
              <WarehouseFacilityFormPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/warehouse/facilities/:id/edit"
        element={
          <ProtectedRoute>
            <MainLayout>
              <WarehouseFacilityFormPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/warehouse/items"
        element={
          <ProtectedRoute>
            <MainLayout>
              <WarehouseItemListPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/warehouse/inventory"
        element={
          <ProtectedRoute>
            <MainLayout>
              <WarehouseInventoryPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/warehouse/receipts"
        element={
          <ProtectedRoute>
            <MainLayout>
              <StockReceiptPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/warehouse/transfers"
        element={
          <ProtectedRoute>
            <MainLayout>
              <WarehouseTransferPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/warehouse/relief-issue"
        element={
          <ProtectedRoute>
            <MainLayout>
              <WarehouseReliefIssuePage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/warehouse/reports"
        element={
          <ProtectedRoute>
            <MainLayout>
              <WarehouseReportsPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />

      {/* Module 09: Damage Assessment (D-Form) Routes */}
      <Route
        path="/damage/dashboard"
        element={
          <ProtectedRoute>
            <MainLayout>
              <DamageDashboardPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/damage/assessments"
        element={
          <ProtectedRoute>
            <MainLayout>
              <DamageAssessmentListPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/damage/assessments/new"
        element={
          <ProtectedRoute>
            <MainLayout>
              <DamageAssessmentFormPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/damage/assessments/:id"
        element={
          <ProtectedRoute>
            <MainLayout>
              <DamageAssessmentDetailPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/damage/assessments/:id/edit"
        element={
          <ProtectedRoute>
            <MainLayout>
              <DamageAssessmentFormPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/damage/map"
        element={
          <ProtectedRoute>
            <MainLayout>
              <DamageMapPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />
      <Route
        path="/damage/reports"
        element={
          <ProtectedRoute>
            <MainLayout>
              <DamageReportsPage />
            </MainLayout>
          </ProtectedRoute>
        }
      />

      {/* Module 10: Volunteer Management Routes */}
      <Route path="/volunteer/dashboard" element={<ProtectedRoute><MainLayout><VolunteerDashboardPage /></MainLayout></ProtectedRoute>} />
      <Route path="/volunteer/volunteers" element={<ProtectedRoute><MainLayout><VolunteerListPage /></MainLayout></ProtectedRoute>} />
      <Route path="/volunteer/volunteers/new" element={<ProtectedRoute><MainLayout><VolunteerFormPage /></MainLayout></ProtectedRoute>} />
      <Route path="/volunteer/volunteers/:id" element={<ProtectedRoute><MainLayout><VolunteerDetailPage /></MainLayout></ProtectedRoute>} />
      <Route path="/volunteer/volunteers/:id/edit" element={<ProtectedRoute><MainLayout><VolunteerFormPage /></MainLayout></ProtectedRoute>} />
      <Route path="/volunteer/organizations" element={<ProtectedRoute><MainLayout><VolunteerOrganizationPage /></MainLayout></ProtectedRoute>} />
      <Route path="/volunteer/deployments" element={<ProtectedRoute><MainLayout><VolunteerDeploymentPage /></MainLayout></ProtectedRoute>} />
      <Route path="/volunteer/training" element={<ProtectedRoute><MainLayout><VolunteerTrainingPage /></MainLayout></ProtectedRoute>} />
      <Route path="/volunteer/reports" element={<ProtectedRoute><MainLayout><VolunteerReportsPage /></MainLayout></ProtectedRoute>} />

      {/* Module 11: Workflow Management Routes */}
      <Route path="/workflow/dashboard" element={<ProtectedRoute><MainLayout><WorkflowDashboardPage /></MainLayout></ProtectedRoute>} />
      <Route path="/workflow/instances" element={<ProtectedRoute><MainLayout><WorkflowInstanceListPage /></MainLayout></ProtectedRoute>} />
      <Route path="/workflow/submit" element={<ProtectedRoute><MainLayout><WorkflowSubmitPage /></MainLayout></ProtectedRoute>} />
      <Route path="/workflow/instances/:id" element={<ProtectedRoute><MainLayout><WorkflowInstanceDetailPage /></MainLayout></ProtectedRoute>} />
      <Route path="/workflow/configurations" element={<ProtectedRoute><MainLayout><WorkflowConfigListPage /></MainLayout></ProtectedRoute>} />
      <Route path="/workflow/configurations/new" element={<ProtectedRoute><MainLayout><WorkflowConfigFormPage /></MainLayout></ProtectedRoute>} />
      <Route path="/workflow/configurations/:id/edit" element={<ProtectedRoute><MainLayout><WorkflowConfigFormPage /></MainLayout></ProtectedRoute>} />
      <Route path="/workflow/delegations" element={<ProtectedRoute><MainLayout><WorkflowDelegationPage /></MainLayout></ProtectedRoute>} />

      {/* Module 12: User Management Routes */}
      <Route path="/user-management/dashboard" element={<ProtectedRoute><MainLayout><UserDashboardPage /></MainLayout></ProtectedRoute>} />
      <Route path="/user-management/users" element={<ProtectedRoute><MainLayout><UserListPage /></MainLayout></ProtectedRoute>} />
      <Route path="/user-management/users/new" element={<ProtectedRoute><MainLayout><UserFormPage /></MainLayout></ProtectedRoute>} />
      <Route path="/user-management/users/:id" element={<ProtectedRoute><MainLayout><UserDetailPage /></MainLayout></ProtectedRoute>} />
      <Route path="/user-management/users/:id/edit" element={<ProtectedRoute><MainLayout><UserFormPage /></MainLayout></ProtectedRoute>} />
      <Route path="/user-management/roles" element={<ProtectedRoute><MainLayout><RolePermissionPage /></MainLayout></ProtectedRoute>} />
      <Route path="/user-management/organizations" element={<ProtectedRoute><MainLayout><OrganizationListPage /></MainLayout></ProtectedRoute>} />

      {/* Module 13: Notification & Alert Management Routes */}
      <Route path="/notifications/dashboard" element={<ProtectedRoute><MainLayout><NotificationDashboardPage /></MainLayout></ProtectedRoute>} />
      <Route path="/notifications/inbox" element={<ProtectedRoute><MainLayout><NotificationCenterPage /></MainLayout></ProtectedRoute>} />
      <Route path="/notifications/send" element={<ProtectedRoute><MainLayout><NotificationSendPage /></MainLayout></ProtectedRoute>} />
      <Route path="/notifications/logs" element={<ProtectedRoute><MainLayout><NotificationLogPage /></MainLayout></ProtectedRoute>} />
      <Route path="/notifications/templates" element={<ProtectedRoute><MainLayout><NotificationTemplatePage /></MainLayout></ProtectedRoute>} />
      <Route path="/notifications/alerts" element={<ProtectedRoute><MainLayout><AlertManagementPage /></MainLayout></ProtectedRoute>} />
      <Route path="/notifications/preferences" element={<ProtectedRoute><MainLayout><NotificationPreferencesPage /></MainLayout></ProtectedRoute>} />

      {/* Module 14: Document Management Routes */}
      <Route path="/documents/dashboard" element={<ProtectedRoute><MainLayout><DocumentDashboardPage /></MainLayout></ProtectedRoute>} />
      <Route path="/documents" element={<ProtectedRoute><MainLayout><DocumentListPage /></MainLayout></ProtectedRoute>} />
      <Route path="/documents/upload" element={<ProtectedRoute><MainLayout><DocumentUploadPage /></MainLayout></ProtectedRoute>} />
      <Route path="/documents/categories" element={<ProtectedRoute><MainLayout><DocumentCategoryPage /></MainLayout></ProtectedRoute>} />
      <Route path="/documents/:id" element={<ProtectedRoute><MainLayout><DocumentDetailPage /></MainLayout></ProtectedRoute>} />
      <Route path="/documents/:id/edit" element={<ProtectedRoute><MainLayout><DocumentUploadPage /></MainLayout></ProtectedRoute>} />

      {/* Module 15: Reporting & Analytics Routes */}
      <Route path="/reports/dashboard" element={<ProtectedRoute><MainLayout><ReportingDashboardPage /></MainLayout></ProtectedRoute>} />
      <Route path="/reports/geographical" element={<ProtectedRoute><MainLayout><GeographicalAnalyticsPage /></MainLayout></ProtectedRoute>} />
      <Route path="/reports/time-analytics" element={<ProtectedRoute><MainLayout><TimeAnalyticsPage /></MainLayout></ProtectedRoute>} />
      <Route path="/reports/builder" element={<ProtectedRoute><MainLayout><ReportBuilderPage /></MainLayout></ProtectedRoute>} />
      <Route path="/reports/sitreps" element={<ProtectedRoute><MainLayout><SitrepPage /></MainLayout></ProtectedRoute>} />
      <Route path="/reports/exports" element={<ProtectedRoute><MainLayout><ExportCenterPage /></MainLayout></ProtectedRoute>} />

      {/* Module 16: Centralized Audit Trail Routes */}
      <Route path="/audit/dashboard" element={<ProtectedRoute><MainLayout><AuditDashboardPage /></MainLayout></ProtectedRoute>} />
      <Route path="/audit/logs" element={<ProtectedRoute><MainLayout><AuditLogListPage /></MainLayout></ProtectedRoute>} />
      <Route path="/audit/logs/:id" element={<ProtectedRoute><MainLayout><AuditLogDetailPage /></MainLayout></ProtectedRoute>} />
      <Route path="/audit/pii-access" element={<ProtectedRoute><MainLayout><AuditPiiAccessPage /></MainLayout></ProtectedRoute>} />
      <Route path="/audit/reports" element={<ProtectedRoute><MainLayout><AuditReportsPage /></MainLayout></ProtectedRoute>} />

      {/* Centralized GIS Subsystem */}
      <Route path="/gis/dashboard" element={<ProtectedRoute><MainLayout><GisDashboardPage /></MainLayout></ProtectedRoute>} />

      {/* Module 17: Artificial Intelligence Features Routes */}
      <Route path="/ai/dashboard" element={<ProtectedRoute><MainLayout><AiDecisionDashboardPage /></MainLayout></ProtectedRoute>} />
      <Route path="/ai/assistant" element={<ProtectedRoute><MainLayout><AiAssistantPage /></MainLayout></ProtectedRoute>} />
      <Route path="/ai/reports" element={<ProtectedRoute><MainLayout><AiReportsPage /></MainLayout></ProtectedRoute>} />
      <Route path="/ai/governance" element={<ProtectedRoute><MainLayout><AiGovernanceConfigPage /></MainLayout></ProtectedRoute>} />

      {/* Root Redirection */}
      <Route path="/" element={<Navigate to="/dashboard" replace />} />

      {/* Error Routes */}
      <Route path="/unauthorized" element={<UnauthorizedPage />} />
      <Route path="*" element={<NotFoundPage />} />
      </Routes>
    </Suspense>
  );
};

export default AppRoutes;
