# Integrated Disaster Management System (IDMS)
## Enterprise Security, Keycloak IAM & BCDR Architecture

| Document Information | Details |
| :--- | :--- |
| **Document Version** | 1.0.0-PROPOSED |
| **Identity Provider** | Keycloak 24+ (OpenID Connect / OAuth 2.0 / SAML 2.0) |
| **Token Standard** | RFC 7519 (JSON Web Tokens - RS256 Asymmetric Encryption) |
| **Compliance Baseline**| Bangladesh National Digital Architecture (BNDA) / Bangladesh Cyber Security Guidelines / ISO 27001 |

---

## 1. Identity & Access Management (IAM) Architecture with Keycloak

Authentication is decoupled from the core application. Keycloak acts as the centralized Sovereign Identity Provider:

```mermaid
sequenceDiagram
    autonumber
    actor Officer as Government Officer / Field Staff
    participant Browser as React SPA (Client)
    participant Keycloak as Keycloak Identity Server
    participant Laravel as Laravel Backend API (/api/v1)
    participant Redis as Redis Cache (JWKS & Session)

    Officer->>Browser: Access IDMS Portal
    Browser->>Keycloak: Redirect to Keycloak Login (OIDC Authorization Code Flow + PKCE)
    Keycloak->>Officer: Challenge for Credentials + MFA (TOTP / SMS OTP)
    Officer->>Keycloak: Submit Primary Auth & MFA
    Keycloak-->>Browser: Redirect with Authorization Code
    Browser->>Keycloak: Exchange Code + PKCE Verifier for Tokens
    Keycloak-->>Browser: Return Access Token (JWT), ID Token & Refresh Token
    
    Browser->>Laravel: Request /api/v1/relief/allocations (Authorization: Bearer <JWT>)
    Laravel->>Redis: Check Cached JWKS Public Key
    alt JWKS not in Redis
        Laravel->>Keycloak: Fetch Certs Endpoint (/.well-known/openid-configuration/jwks)
        Keycloak-->>Laravel: Return Public Signing Keys
        Laravel->>Redis: Cache JWKS (TTL: 24 Hours)
    end
    Laravel->>Laravel: Verify RS256 Signature, Expiry, Audience, Issuer
    Laravel->>Laravel: Extract administrative_scope_id and roles from Claims
    Laravel-->>Browser: Return Authorized Scoped Dataset (HTTP 200 OK)
```

### 1.1 Keycloak Realm & Client Configurations
- **Realm:** `idms-gov-realm`
- **Clients:**
  1. `idms-spa-frontend`:
     - *Client Type:* Public Client
     - *Auth Flow:* Standard Authorization Code Flow with **Proof Key for Code Exchange (PKCE)**
     - *Redirect URIs:* `https://idms.modmr.gov.bd/*`
     - *Web Origins:* `https://idms.modmr.gov.bd`
  2. `idms-backend-api`:
     - *Client Type:* Bearer-Only Resource Server
     - Validates tokens using public certificates exposed by Keycloak JWKS.
  3. `idms-mobile-client` (Future):
     - *Client Type:* Public Client with PKCE and custom deep-link redirect URIs.

### 1.2 Custom JWT Claims Mapping
Keycloak user attributes are enriched via custom protocol mappers to embed administrative jurisdiction directly into the access token payload:
```json
{
  "iss": "https://auth.modmr.gov.bd/realms/idms-gov-realm",
  "sub": "4a7f29b0-8c21-41e9-b541-6e3e57f20108",
  "aud": "idms-backend-api",
  "exp": 1732356000,
  "nbf": 1732355100,
  "iat": 1732355100,
  "preferred_username": "uno_dacope",
  "email": "uno.dacope@modmr.gov.bd",
  "roles": [
    "UNO_PIO"
  ],
  "administrative_profile": {
    "tier_level": "UPAZILA",
    "scope_id": "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d",
    "division_code": "40",
    "district_code": "47",
    "upazila_code": "12",
    "name_en": "Dacope",
    "name_bn": "দাকোপ"
  }
}
```

### 1.3 Multi-Factor Authentication (MFA)
- Mandatory for all users at or above Upazila level (`UNO_PIO`, `DC_DRRO`, `DDM_DIRECTOR`, `MINISTRY_OFFICER`, `SUPER_ADMIN`).
- Supports Time-based One-Time Password (TOTP via Google Authenticator, FreeOTP) and automated SMS-OTP via the Government SMS Gateway.

### 1.4 Implemented Centralized Authentication & Verification Stack (Phase 1)
- **React Frontend Implementation:**
  - Implements RFC 7636 Authorization Code Flow with PKCE (`keycloakService.js`).
  - Cryptographically random state and S256 code challenge generated via Web Crypto API on login.
  - `/auth/callback` handles redirect and securely exchanges code + verifier for tokens.
  - Token refresh handled transparently via Axios response interceptors (`axiosClient.js`) with request queuing during silent refresh.
  - Zero client secrets exposed in frontend code.
- **Laravel Backend Implementation:**
  - `KeycloakJwtService.php`: strictly enforces RS256 algorithm (rejects `none` and symmetric algs), checks expiration (`exp`), not-before (`nbf`), issuer (`iss`), and audience (`aud`), verifies cryptographic RS256 signature using Keycloak JWKS public certs with rotation cache.
  - `UserSynchronizationService.php`: maps validated token claims into PostgreSQL `core.users` without storing passwords in Laravel.
  - `AdministrativeScopeService.php`: strictly enforces 7-tier hierarchical scoping (downward subtree access, lateral boundary isolation, upward access denial, national executive bypass).
  - `KeycloakAuthenticate` & `RequireRole` middleware on protected `/api/v1` routes.
- **Security Invariants Enforced & Tested:**
  - Zero passwords stored in Laravel: `User::getAuthPassword()` returns empty string.
  - 18 automated PHPUnit feature tests verify all authentication rejection gates (missing, malformed, expired, future nbf, invalid issuer, invalid audience, tampered signature, unauthorized roles, and lateral scope boundary violations).
  - Live end-to-end integration verified against Keycloak 24.0.5, PostgreSQL PostGIS (`core.users`), and Redis.

---

## 2. Comprehensive Security Architecture

### 2.1 API & Perimeter Security Controls
1. **Zero-Trust Network Perimeter:** Reverse proxy (Nginx) enforces TLS 1.3 with high-grade ciphers, HTTP Strict Transport Security (HSTS - 2 years max-age with includeSubDomains), and strict Content-Security-Policy (CSP) headers.
2. **API Rate Limiting (Redis-Backed):**
   - Public / Auth Endpoints: 10 requests / minute per IP.
   - Standard Authenticated Endpoints: 300 requests / minute per user token.
   - Disaster Emergency Burst Mode: Elevates to 1,200 requests / minute for certified field monitors during active disaster declarations.
3. **CORS Hardening:** Whitelisted strictly to official government subdomains (`*.modmr.gov.bd`). Wildcard `*` origins are rejected at the Nginx layer.
4. **Input Sanitization & Injection Defense:**
   - 100% of incoming payloads pass through Laravel Form Request validation classes with strict typed rules.
   - Database operations use parameterized PDO statements via Eloquent ORM. Raw queries (`DB::raw`) are prohibited unless verified by senior database architects.
   - Output responses automatically escape HTML entities to prevent Cross-Site Scripting (XSS).

### 2.2 Data Protection & Encryption
- **Encryption at Rest:** 
  - Database volumes encrypted using LUKS (Linux Unified Key Setup) with AES-256-XTS.
  - Column-level encryption for sensitive citizen PII (NID numbers, mobile numbers, beneficiary bank account details) using Laravel's native AES-256-GCM encryption with managed rotation keys.
- **Encryption in Transit:** All inter-service communications (Laravel &harr; PostgreSQL, Laravel &harr; Redis, Laravel &harr; Keycloak, Laravel &harr; GeoServer) enforce mutual TLS (mTLS) or encrypted internal VPC channels.

### 2.3 Centralized Audit Trail & Tamper-Evident Controls (Module 16)
- **Centralized Sanitization (`AuditSanitizer`):** Automatically redacts (`[REDACTED]`) passwords, bearer/JWT tokens, secrets, and encrypted columns, and masks raw NIDs and financial account numbers before persistence.
- **Tamper-Evident Append-Only Storage:** `audit.audit_logs` maintains a monotonic `sequence_no` and SHA-256 hash chain (`previous_checksum_sha256` &rarr; `checksum_sha256`), protected by Eloquent model immutability guards (`updating`/`deleting` blocked), `403 Forbidden` API mutation endpoints, and PostgreSQL `BEFORE UPDATE OR DELETE` triggers.
- **Correlation & Access Auditing:** `CorrelationIdMiddleware` propagates `X-Correlation-ID` across API requests into audit logs; PII decryption logs require `audit.pii_access.view`, and audit detail views, reports, integrity verifications, and exports are themselves audited.

---

## 3. Backup and Disaster Recovery (BCDR) Architecture

Because IDMS operates during natural disasters, its underlying infrastructure must withstand datacenter disruptions.

```mermaid
flowchart TD
    subgraph PrimaryDC["Primary Data Center (BCC National Data Center, Dhaka)"]
        PrimaryApp["Active Laravel / React Cluster"]
        PrimaryDB[("Primary PostgreSQL 16 DB (Read/Write)")]
        PrimaryRedis[("Redis Master Cluster")]
        WALArchive["Local WAL Archiver (pg_backrest)"]
    end

    subgraph SecondaryDR["Disaster Recovery Center (Disaster Recovery Data Center, Jashore)"]
        StandbyApp["Standby Application Cluster"]
        StandbyDB[("Standby PostgreSQL 16 DB (Hot Standby / Streaming Replication)")]
        RemoteWAL[("Encrypted Offsite Object Store")]
    end

    PrimaryApp --> PrimaryDB
    PrimaryApp --> PrimaryRedis
    PrimaryDB -->|Synchronous / Async Streaming Replication| StandbyDB
    PrimaryDB -->|Continuous WAL Archiving| WALArchive
    WALArchive -->|Encrypted WAN Sync| RemoteWAL
    RemoteWAL -->|WAL Recovery Standby| StandbyDB
```

### 3.1 Recovery Objectives (RPO & RTO)
- **Recovery Point Objective (RPO):** &le; 15 minutes during standard operations; &le; 0 minutes (zero data loss) for committed relief transactions via synchronous streaming replication.
- **Recovery Time Objective (RTO):** &le; 60 minutes for complete DNS switchover to the Jashore DR facility during a catastrophic outage of the primary Dhaka datacenter.

### 3.2 Backup Execution Schedule
1. **Continuous WAL Streaming:** PostgreSQL Write-Ahead Logs (WAL) are streamed continuously offsite every 5 minutes.
2. **Daily Incremental Backups:** Automated nightly incremental database snapshots stored in an encrypted offsite bucket, complemented by automated checksummed `pg_dump -Fc` scripts in [database/backups/](file:///c:/wamp64/www/IDMS/database/backups/README.md) (`backup_idms.sh` / `backup_idms.ps1`).
3. **Weekly Full Backups:** Full database image dump with `.sha256` checksum and `.manifest.json` verification every Friday at 02:00 AM UTC.
4. **Automated Recovery Drills:** Automated isolated restore verification drills (`verify_backup_restore.sh` / `verify_backup_restore.ps1`) validating all 15 PostgreSQL schemas, PostGIS extension health, and `audit.audit_logs` append-only immutability triggers (`trg_prevent_audit_log_mutation`).

---

## 4. Security Hardening Controls (Phase 1 & Phase 2 Baseline)
- **Fail-Closed Authentication & Jurisdiction Scoping:** `KeycloakJwtService` requires exact issuer match and mandatory `aud` claims; `KeycloakAuthenticate` rejects token sync failures with `401`; `User`, `AdministrativeScopeService`, `Household`, `DisasterPolicy`, and `GeoServerService` fail closed (`UNASSIGNED`/`1=0`/`EXCLUDE`) when officers lack assigned administrative scope; `ROLE_SUPER_ADMIN` is explicitly blocked from beneficiary CRUD/PII/NID initiation and the `beneficiaries` GIS layer.
- **Separation of Duties & External Partner Anonymization:** `HouseholdPolicy::finalApprove()` and `BeneficiaryVerificationService` enforce 4-eye non-self-approval and jurisdictional bounds across approval, store, update, and batch import/export; `ROLE_EXTERNAL_PARTNER` is restricted to `APPROVED`, PII-redacted datasets.
- **API Rate Limiting, Audit Concurrency & Export Sanitization:** Redis-backed `RateLimiter` (`300/min` API, `10/min` auth) with `429` JSON error forwarding; PostgreSQL `pg_advisory_xact_lock` + `lockForUpdate()` serializing audit SHA-256 hash-chain sequences; `SpreadsheetSanitizer` neutralizing formula prefixes across CSV/XLSX exports.
