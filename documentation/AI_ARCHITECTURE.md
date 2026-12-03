# Integrated Disaster Management System (IDMS)
## Module 17: Enterprise AI Architecture, Controlled Query Layer & Human-in-the-Loop Governance

| Document Information | Details |
| :--- | :--- |
| **Document Version** | 2.0.0 |
| **Operational Role** | Non-Autonomous Decision Support, Predictive Analytics & Bilingual Copilot |
| **Human Governance** | Strict Human-in-the-Loop (HITL) — Zero Autonomous Binding Actions |
| **Compliance Standard** | Government of Bangladesh National AI Strategy / Ethical AI Principles / `AGENTS.md` §10 |

---

## 1. Ethical Governance & Core Operational Principles

In strict alignment with `AGENTS.md` Section 10:
1. **Zero Autonomous Authority:** The AI engine **must never** autonomously approve or reject beneficiaries, sanction or distribute relief allocations, initiate financial disbursements, or execute binding emergency decisions.
2. **Transparent Data Provenance:** Every AI output (decision-support indicator, predictive forecast, NL answer, or draft report) explicitly states its `data_sources`, reporting period (`reporting_period_from` / `reporting_period_to`), `assumptions`, `limitations`, `model_name`/`model_version`, and clearly separates **actual verified metrics** from **estimated/predicted values** with confidence scores and uncertainty bounds.
3. **Mandatory Human Review & 4-Eye Approval:** Generated reports enter the lifecycle as `DRAFT_ADVISORY` (`requires_human_authorization = true`). An authorized officer other than the generator (`approved_by !== generated_by`) must review and approve before `APPROVED_FOR_OFFICIAL_USE`.
4. **Immutable Audit Trail:** Every NL search query (post-sanitization), blocked prompt-injection/scope violation, AI report generation, review/approval/rejection, predictive snapshot acknowledgement, and AI configuration change is immutably logged in `audit.audit_logs` and persisted in `ai.*`.
5. **Kill-Switch & Data Residency:** Administrators holding `ai.model.configure` can globally disable all AI features or toggle individual sub-capabilities (`enable_report_generation`, `enable_predictive_analytics`, `enable_nl_search`), enforce `BD_SOVEREIGN_ONLY` residency, and keep external provider calls blocked unless explicitly authorized.

---

## 2. AI Service Abstraction & Integration Topology

```mermaid
flowchart TD
    subgraph ClientUI["React Bilingual UI (Bangla Default / English)"]
        DashboardUI["AI Decision-Support Dashboard (/ai/dashboard)"]
        AssistantUI["Natural Language Assistant (/ai/assistant)"]
        ReportsUI["AI Report Generator & Review Gate (/ai/reports)"]
        ConfigUI["AI Governance Settings (/ai/governance)"]
    end

    subgraph SecurityLayer["Laravel Auth, RBAC & Privacy Shield"]
        KC["Keycloak RS256 JWT + RBAC (ai.*)"]
        Scope["ReportingScopeAndFilterService (7-Tier Jurisdiction & Org Isolation)"]
        Sanitizer["AiDataSanitizer (PII Masking + Prompt Injection & SQL Guard)"]
    end

    subgraph ControlledLayer["Controlled Query & Analytics Engine"]
        CQ["ControlledQueryEngine (Whitelisted Tools Only — Zero Raw AI SQL)"]
        Analysis["AiDataAnalysisService (Trends, Anomalies, Missing Data)"]
        Predict["AiPredictiveAnalyticsService (Risk, Population, Demand, Stockout, Delay)"]
        ReportSvc["AiReportService + GenerateAiReportJob (Queue)"]
    end

    subgraph ProviderAbstraction["AiProviderInterface Abstraction"]
        Local["SovereignDeterministicAiAdapter (On-Premise Default)"]
        GovLLM["GovernmentHostedLlmAdapter (BCC / Sovereign Endpoint)"]
        ExtLLM["ApprovedExternalAiAdapter (Fail-Closed + Zero-Train + PII-Stripped)"]
    end

    subgraph Persistence["PostgreSQL (ai.* Schema & audit.audit_logs)"]
        AIConf["ai.ai_configurations"]
        AIReports["ai.ai_generated_reports"]
        AIQueries["ai.ai_query_logs"]
        AISnap["ai.ai_decision_snapshots"]
        Audit["audit.audit_logs"]
    end

    ClientUI --> KC --> Scope --> Sanitizer
    Sanitizer --> CQ & Analysis & Predict & ReportSvc
    CQ & ReportSvc --> ProviderAbstraction
    ProviderAbstraction --> Local & GovLLM & ExtLLM
    ReportSvc --> AIReports
    CQ --> AIQueries
    Predict --> AISnap
    Sanitizer --> Audit
    ReportSvc --> Audit
```

---

## 3. Core Capabilities

### 3.1 AI-Assisted Report Generation (`AiReportService` + `GenerateAiReportJob`)
- **Supported Report Types (Bangla, English, or Bilingual):**
  1. `DISASTER_SUMMARY`
  2. `BENEFICIARY_STATISTICS`
  3. `RELIEF_DISTRIBUTION`
  4. `DAMAGE_ASSESSMENT`
  5. `PROJECT_PROGRESS`
  6. `EXECUTIVE_MANAGEMENT`
- **Asynchronous Queuing:** Supports `is_async = true` dispatched onto Laravel's `ai-analytics` queue with exponential backoff retries (`tries = 3`).
- **Governance Lifecycle:** `QUEUED` / `PROCESSING` → `DRAFT_ADVISORY` → `UNDER_REVIEW` → `APPROVED_FOR_OFFICIAL_USE` / `REJECTED`. Enforces 4-eye Separation of Duties (`generated_by !== approved_by`).

### 3.2 Intelligent Data Analysis (`AiDataAnalysisService`)
- Compares current vs. prior period disaster trends via `ReportingAggregationService::getTimeBasedAnalytics`.
- Tracks relief requisition-to-distribution velocity and fulfillment gaps.
- Breaks down verified vs. unverified D-Form damage patterns by sector and administrative district.
- Evaluates resource asset readiness (`AVAILABLE`, `ASSIGNED`, `UNDER_MAINTENANCE`, `DAMAGED`) and volunteer deployment capacity.
- Flags unusual patterns (e.g., high voided voucher rates, unverified D-Form loss exceeding verified loss, zero-stock warehouses in active disaster zones, NID verification failure spikes) and missing/inconsistent information (disasters without impact summaries, missing GIS coordinates, unconfigured commodity buffer thresholds, overdue projects).

### 3.3 Predictive Analytics (`AiPredictiveAnalyticsService`)
- **Disaster Risk Indicators:** Composite 0–100 index (`LOW`, `MODERATE`, `HIGH`, `CRITICAL`) per scoped administrative unit.
- **Potentially Affected Population Estimates:** Verified baseline affected population plus projected vulnerable household exposure with confidence band (`±15%`).
- **Relief Demand Forecasting:** 7-day and 14-day projected commodity unit requirements relative to active affected households and pending requisitions.
- **Resource Requirement Forecasting:** Estimated rescue boats/vehicles/medical teams/volunteers needed vs. available assets.
- **Inventory Shortage Forecasting:** Estimates days-of-supply remaining (`available_qty / daily_burn_rate`) and flags batches projected to deplete within 7/14/30 days or expire prior to consumption.
- **Project Delay Risk Indicators:** Scores ongoing projects (`LOW`, `MEDIUM`, `HIGH`) using schedule elapsed % vs. physical progress %, overdue deadlines, and open high-severity risks.

### 3.4 Natural Language Search & Controlled Query Layer (`ControlledQueryEngine`)
- **Zero Unrestricted AI SQL:** Natural language requests are inspected by `AiDataSanitizer` (blocking prompt injections, raw SQL/DDL/DML, and PII dump requests) and mapped to strictly whitelisted, parameterized query tools:
  1. `ACTIVE_DISASTERS_BY_TYPE` (e.g., active floods/cyclones)
  2. `AFFECTED_BENEFICIARIES` (aggregated household & vulnerability counts — zero PII)
  3. `HIGHEST_DAMAGE_DISTRICTS` (district damage ranking separating verified vs. unverified D-Forms)
  4. `RELIEF_DISTRIBUTION_PROGRESS` (scoped by requested district/upazila after `AdministrativeScopeService` check)
  5. `WAREHOUSE_LOW_STOCK` (warehouses/batches below minimum threshold or expiring within 30 days)
  6. `DELAYED_PROJECTS` (delayed recovery projects in scope)
  7. `EXECUTIVE_SCOPE_SUMMARY` (general scoped multi-module overview)
- **Strict Scope & Role Enforcement:** If a scoped officer asks about a district outside their jurisdiction, the engine denies the request (`403`) and logs an `AI_SCOPE_VIOLATION` security audit record. External partners (`ROLE_EXTERNAL_PARTNER`) receive strictly anonymized/aggregated figures.

---

## 4. Data Protection, PII Shielding & Provider Resilience

1. **PII Stripping & Masking (`AiDataSanitizer`):** Strips 10/13/17-digit NID numbers, Bangladeshi phone numbers (`01XXXXXXXXX`, `+8801...`), emails, bank/MFS accounts, and sensitive keys (`nid_encrypted`, `password`, `token`, `secret`) before logging or passing context to any `AiProviderInterface` adapter.
2. **External Provider Guardrails:** `ApprovedExternalAiAdapter` is fail-closed unless `allow_external_provider = true`, `data_residency_policy !== 'BD_SOVEREIGN_ONLY'`, API credentials are present in backend `.env` (`config('services.ai.*')`), and `X-No-Train: true` headers are sent. API keys never leave the backend.
3. **Resilience:** Bounded HTTP timeouts, retry handling, Redis rate limiting (`rate_limit_per_minute`), and structured `AiProviderException` mapping to HTTP `503` without exposing internal stack traces or credentials.
