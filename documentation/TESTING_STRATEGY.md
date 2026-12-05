# Integrated Disaster Management System (IDMS)
## Enterprise Quality Assurance & Automated Testing Strategy

| Document Information | Details |
| :--- | :--- |
| **Document Version** | 1.0.0-PROPOSED |
| **Backend Testing Framework**| PHPUnit / Pest PHP / Laravel HTTP Tests |
| **Frontend Testing Framework**| Vitest / React Testing Library / Playwright E2E |
| **Load Testing Engine** | k6 / Locust |
| **Target Code Coverage** | &ge; 85% on Domain Services, Requests, and Security Scopes |

---

## 1. Testing Pyramid & Architectural Strategy

Testing follows the standard pyramid model, prioritizing high-velocity unit and feature tests while ensuring comprehensive coverage across multi-tier administrative workflows:

```mermaid
flowchart TD
    E2E["End-to-End Tests (Playwright)<br>Full Multi-Tier Approval Flows (Union to Ministry)"]
    Integration["Integration & API Tests (PHPUnit / HTTP Tests)<br>Keycloak JWT Verification, PostGIS Spatial Queries, Mock NID Adapter"]
    Unit["Unit & Domain Service Tests (Pest / Vitest)<br>Deduplication Algorithms, Vulnerability Scoring, Inventory FIFO Balancing"]

    E2E --> Integration
    Integration --> Unit
```

---

## 2. Test Execution Tiers

### 2.1 Backend Unit & Domain Tests (PHPUnit / Pest)
- **Domain Business Logic:** Validate edge cases in relief requisition allocation matrices, warehouse lot FIFO balancing, and D-Form damage financial total computations.
- **Hierarchical Scope Enforcement Tests:** 
  - Ensure Upazila officer cannot retrieve sibling Upazila records.
  - Verify that a District officer automatically inherits read access to all child Upazila records.
  - Confirm that an unauthorized role calling `/api/v1/relief/allocations` yields `HTTP 403 Forbidden`.
- **NID Mock Adapter Tests:** Verify format checks (10, 13, 17 digits), deceased flags, and network error handling.

### 2.2 Spatial & GIS Testing (PostGIS Test Harness)
- **Spatial Topology Tests:** Validate that all union boundary MultiPolygons are topologically valid (`ST_IsValid(geom) = true`).
- **Geo-Radius & Containment Queries:** Test shelter discovery algorithms (`ST_DWithin`) against known GPS coordinates across coastal upazilas.

### 2.3 Frontend Component & Integration Tests (Vitest + RTL)
- **Form Validation:** Verify both English and Bangla error messages render correctly on invalid input.
- **Auth State & Route Guards:** Verify that expired Keycloak tokens trigger background silent refresh, and revoked permissions redirect to access-denied screens.
- **Language Switching:** Validate dynamic i18n switching without UI degradation or un-translated string leaks.

### 2.4 End-to-End (E2E) Integration Workflows (Playwright)
Simulate end-to-end multi-tier operations across distinct user roles:
1. *Step 1 (Union Officer):* Enrolls a beneficiary household with NID verification.
2. *Step 2 (Union Officer):* Submits an emergency relief requisition for 500 households.
3. *Step 3 (UNO / PIO):* Logs in, reviews requisition, verifies against local warehouse inventory, and forwards to District.
4. *Step 4 (DC / DRRO):* Approves requisition, generating an official allocation order.
5. *Step 5 (Field Officer):* Executes hand-off to beneficiary, logging verification proof.

---

## 3. Performance, Concurrency & Stress Testing (k6)

Disasters cause acute spikes in concurrent traffic. k6 load scripts simulate:
- **Baseline Load:** 500 concurrent users performing typical dashboard browsing and reporting.
- **Crisis Peak Load:** 5,000 concurrent virtual users simulating:
  - 40% Field Officers submitting D-Forms and relief distributions.
  - 30% Public / Volunteers querying open cyclone shelters.
  - 20% Administrative officers processing approvals.
  - 10% Heavy GIS map tile requests via GeoServer.
- **Pass Criteria:**
  - HTTP 95th percentile response time &le; 300ms.
  - Zero database deadlocks on inventory tables.
  - Error rate < 0.1%.

---

## 4. Module 15 (Reporting & Analytics) Automated Test Coverage
- **Unit Tests (`backend/tests/Unit/Reporting/ReportingEngineAndExportUnitTest.php`)**: Verifies UTF-8 BOM CSV export with provenance/completeness headers, multi-sheet OOXML `.xlsx` archive structure, OOXML `.docx` document XML with bilingual UTF-8 Bangla/English content, and `%PDF-1.4` binary generation (`NativePdfRenderer`).
- **Feature Tests (`backend/tests/Feature/Api/V1/ReportingModuleTest.php`)**: Verifies 401 unauthenticated rejection, cross-module aggregation across all 9 domains, strict separation of verified vs unverified D-Form loss figures, completeness notice generation, 7-tier hierarchical scoping & 403 blocking on cross-jurisdiction/cross-organization requests, `ROLE_EXTERNAL_PARTNER` PII exclusion & read-only enforcement, Division/District geographical analytics & time-series historical comparisons, Report Builder configuration saving/execution, synchronous `PDF`/`XLSX`/`CSV`/`DOCX` download, `GenerateReportExportJob` background queue dispatch, SitRep compilation & role authorization, and `AuditLog` persistence.
- **Full Suite Verification**: `php artisan test` executed after final Module 15 edits — **162 passed (1453 assertions)**.

---

## 5. Module 16 (Centralized Audit Trail) Automated Test Coverage
- **Unit Tests (`backend/tests/Unit/Audit/AuditServiceAndSanitizerTest.php`)**: Verifies secret/token/encrypted-field redaction and raw NID/bank-account masking (`AuditSanitizer`), automatic inference of `module_code`/`event_type`/`severity`, `changed_fields` diff calculation, `Asia/Dhaka` (+06:00) timestamp and SHA-256 hash-chain consistency across reload, Eloquent `update`/`delete` immutability exceptions (`LogicException`), and out-of-band DB tampering detection.
- **Feature Tests (`backend/tests/Feature/Api/V1/AuditModuleTest.php`)**: Verifies 401 unauthenticated rejection, RBAC enforcement (`audit.log.view`, `audit.pii_access.view`, `audit.log.export`, national-only integrity verification, 403 rejection of `PUT`/`PATCH`/`DELETE` on audit logs), 7-tier hierarchical jurisdiction isolation, `USER_LOGIN` / `USER_LOGOUT` events, confidential document download auditing without duplicate logs, `X-Correlation-ID` propagation, self-auditing of detail/PII/report/export/verify accesses, all 5 audit reports (`USER_ACTIVITY`, `ADMINISTRATIVE_ACTIVITY`, `RECORD_MODIFICATION`, `APPROVAL_HISTORY`, `SECURITY_EVENT`), CSV/XLSX/PDF exports, and `Asia/Dhaka` date-range filtering.
- **Full Suite Verification**: `php artisan test` executed after final Module 16 edits — **171 passed (1561 assertions)**.

---

## 6. Centralized GIS Subsystem Automated Test Coverage
- **Unit Tests (`backend/tests/Unit/Gis/PostGisGeometryAndGeofenceTest.php`)**: Verifies GeoJSON Polygon ring closure & centroid extraction, out-of-bounds WGS84 rejection, geodesic/BTM LineString length & Polygon area calculation, Polygon & Circle geofence containment evaluation, and BBOX / radius spatial filtering.
- **Feature Tests (`backend/tests/Feature/Api/V1/GisModuleTest.php`)**: Verifies 401 unauthenticated rejection, dashboard & GeoServer `idms` workspace `CQL_FILTER` scoping, multi-geometry geo-tagging (`Point`, `LineString`, `Polygon`) CRUD with cross-jurisdiction isolation, GeoServer proxy strict blocking of protected beneficiary layers (`403`), beneficiary PII redaction & `ROLE_EXTERNAL_PARTNER` administrative cluster aggregation + `AuditLog` persistence, circular/polygon geofence breach checks, heatmap data, nearest warehouse proximity & measurement APIs, and official administrative boundary GeoJSON import provenance (`BBS` source/version/CRS/license).

### Module 17: Artificial Intelligence Features Automated Verification
- **Unit Tests (`backend/tests/Unit/Ai/AiDataSanitizerTest.php`, `backend/tests/Unit/Ai/AiProviderFailureTest.php`)**: Verifies NID/mobile/email/JWT token masking, outbound PII key stripping, prompt-injection / raw SQL / PII-extraction blocking, fail-closed `GovernmentHostedLlmAdapter` error & 429 rate-limit handling, and `BD_SOVEREIGN_ONLY` residency blocking of external AI providers.
- **Feature Tests (`backend/tests/Feature/Api/V1/AiModuleTest.php`)**: Verifies 401 unauthenticated rejection, all 6 bilingual Natural Language Search controlled queries with PII masking, 7-tier jurisdiction & `ROLE_EXTERNAL_PARTNER` anonymization enforcement (`403` + `AI_SCOPE_VIOLATION` audit), prompt/SQL injection blocking (`422` + `AI_QUERY_BLOCKED` audit), predictive analytics & missing/incomplete data warnings, snapshot acknowledgement, bilingual AI draft report generation (`DRAFT_ADVISORY`), queued `GenerateAiReportJob`, mandatory 4-eye human approval (`approved_by !== generated_by`), administrator global kill-switch (`is_enabled = false` -> `503`), and provider outage handling.

---

## 7. Security Remediation, Performance & BCDR Verification Baseline
- **Full Backend Regression Suite (`cd backend; php artisan test`)**: **212 passed (1,935 assertions)** verifying `CRIT-01`–`CRIT-04` (cross-district IDOR blocking, 4-eye SoD, unscoped fail-closed, Keycloak sync `401` fail-closed, `ROLE_SUPER_ADMIN` blackout) and `HIGH-01`–`HIGH-08` (API rate limiter `429`, strict `iss`/`aud` JWT checks, external partner anonymization, GeoServer `disasters` scoping & `CQL_FILTER` validation, audit hash-chain continuity, CSV/XLSX formula sanitization, `ReliefPolicy` canonical roles).
- **Frontend Build & Code-Splitting (`cd frontend; npm run lint && npm run build`)**: `oxlint` passed with `0 errors` (`26` pre-existing warnings); Vite 8.3.8 production build passed with lazy-loaded module routes and separated `vendor-gis` bundle.
- **PostgreSQL 16 + PostGIS 3.4.3 Isolated Verification & BCDR Drill**: Executed `backup_idms.ps1` and `verify_backup_restore.ps1` plus `verify_postgres_live.php` against an ephemeral restored database (`idms_pg_verify`), verifying all 15 schemas, PostGIS `ST_IsValid`, `pg_advisory_xact_lock`, append-only `trg_prevent_audit_log_mutation` update rejection, SQL `GROUP BY` geo aggregations, and `ilike` search without mutating `idms_db`.
