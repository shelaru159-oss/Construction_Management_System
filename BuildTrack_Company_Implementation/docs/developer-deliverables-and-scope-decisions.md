# Developer deliverables and scope decisions

**Status: discovery and management approval required.** This is a readiness checklist, not evidence that the listed artifacts or approvals already exist. The current repository is starter code; do not treat source fragments, demo pages, or local Compose as a production-ready system.

## Gate 0 — approval before implementation

Before feature implementation begins, the developer presents the architecture, estimates, prioritized backlog, milestone proposal, and unresolved decisions to management. Management records approval or rejection below. Until approval is recorded, work is limited to discovery, analysis, and approval-package preparation; no production implementation scope is authorized.

### Approval package

- Architecture overview: system boundaries, module interactions, tenant/project isolation, identity/authorization, data flows, integrations, hosting topology, security controls, and key risks.
- Module-wise estimate: discovery assumptions, role/skill mix, effort range, confidence, dependencies, contingency, and exclusions. Estimate only after discovery; no dates or costs are implied by this template.
- Prioritized backlog: item ID, value/priority, acceptance criteria, phase, dependencies, owner, estimate, and definition of done.
- Milestones: proposed start/end dates, phase acceptance gates, external dependencies, and decision deadlines. Dates require staffing and capacity confirmation.
- Open decisions: every decision in the register below has an owner, due date, recorded choice, rationale, and impact on estimate/scope.
- Risk and operating model: target users/data volume, availability/recovery expectations, support ownership, security/privacy constraints, and release/UAT approach.

### Gate record

| Field | Record |
| --- | --- |
| Architecture package revision | TBD |
| Estimate/backlog revision | TBD |
| Open-decision register revision | TBD |
| Management decision | Pending / Approved / Rejected |
| Conditions or exclusions | TBD |
| Management approver(s) and title | TBD |
| Developer presenter | TBD |
| Decision date | TBD |
| Next review / expiry | TBD |

Approval does not silently authorize out-of-scope work. Any scope change must have a written change request recording reason, affected deliverables/modules, acceptance impact, dependency/risk changes, effort and schedule/cost impact, funding owner, and authorized decision before implementation of that change.

## Required deliverables and current readiness

Readiness labels: **Available** means an artifact exists in this starter workspace; **Partial** means a starting point exists but needs review/completion; **Missing** means not evidenced here; **Pending** means it must be produced or confirmed before the named gate.

### Before coding

| Deliverable | Current readiness | Required completion / acceptance |
| --- | --- | --- |
| Module-wise estimate, dependencies, prioritized backlog, milestone dates | Pending | Complete after discovery; include assumptions, confidence, owners, and management approval at Gate 0. Existing phase ordering is not a dated commitment. |
| Responsive wireframes and navigation | Partial | Existing HTML/Vue screens are not approved wireframes. Produce agreed responsive flows for desktop/mobile, navigation map, key states, labels, validation, keyboard/focus behavior, and stakeholder review. |
| Project lifecycle and transaction workflows | Partial | Extract and validate lifecycle/state transitions and maker-checker flows with business owners; include success, rejection, cancellation, retry, and reversal paths. |
| ERD | Pending | Produce an authoritative, versioned diagram tied to actual migrations/schema; review tenant boundaries, ownership, keys, retention, and audit history. |
| Schema dictionary | Missing | Document each table/field, type, meaning, nullability, units/currency, constraints, indexes, sensitivity, and lifecycle. Link definitions to migration/schema version. |
| Permission and approval matrix | Partial | Code contains permission/approval service fragments but no approved human-readable matrix. Map roles × modules × actions, tenant/project scope, approval thresholds/delegation, and negative tests; obtain business/security approval. |
| Repository and component structure | Partial | README and folders describe a starter. Confirm target Laravel application layout, Vue/static frontend relationship, environments, migration/seeder organization, ownership, and CI conventions before implementation. |
| API contract | Partial | Initial [OpenAPI contract](openapi.yaml) exists. Reconcile all paths, schemas, pagination/filter/sort rules, auth scopes, status/error responses, idempotency, and generated implementation. |
| Test strategy | Partial | [Release and acceptance plan](release-and-acceptance-plan.md) defines scenarios; executable test harness, test data, CI jobs, and automated results are still required. |
| Hosting plan and deployment checklist | Partial | [Local Docker setup](local-deployment.md) is demo-only. Approve production/staging topology, TLS, managed secrets, networking, data/file storage, monitoring, backups, RPO/RTO, queue/scheduler, rollback, and cost/security review. |

### At handover

| Deliverable | Current readiness | Required completion / acceptance |
| --- | --- | --- |
| Version-controlled source code | Partial | Provide the approved repository/branch/tag, reproducible build instructions, review history, licenses, and clean release candidate. |
| Database migrations and seeders | Missing | Deliver ordered reversible migrations and deterministic non-production seeders. The starter `database/schema.sql` alone is not a migration history or seeder set. |
| Dependency manifests and lockfiles | Partial | Vue has a package manifest/lockfile. Deliver and lock dependencies for every runnable component, including the completed backend; document supported runtime versions and vulnerability review. |
| Environment configuration without secrets | Partial | `.env.example` covers local MySQL placeholders. Provide validated staging/production configuration inventory and secret references; never include secret values in source or handover documents. |
| Unit/integration/API/UAT results | Missing | Attach results tied to build, environment, test data, test IDs, expected/actual outputs, evidence, owner, and defect state. Current E2E cases are specifications, not executed tests. |
| Reconciliation checks | Pending | Provide independently verified stock, valuation, invoice, payment, cost, and report reconciliation evidence for agreed seeded and pilot data. |
| Role-based test accounts | Missing | Provide a secure account provisioning/reset method for each approved role and tenant/project scope. Do not write live passwords into this document; deliver credentials through the approved secret channel. |
| Known limitations and accepted risks | Partial | Maintain versioned limitation/exception register with severity, impact, owner, mitigation, expiry, and approver. Include the starter/backend and deployment limitations. |
| Staging and production deployment instructions | Partial | Local-only deployment guide exists. Produce environment-specific runbooks with prerequisites, release promotion, migrations, smoke checks, rollback, ownership, and approval steps. |
| Backup/restore procedure | Missing | Document backup scope/schedule/encryption/retention, restore steps, integrity checks, owners, and measured RPO/RTO; attach a successful staging drill. |
| Queue/scheduler setup | Missing | Identify asynchronous workloads, queue backend, retry/dead-letter/idempotency behavior, scheduler cadence, monitoring, scaling, and operational procedures. |
| Monitoring and incident response | Missing | Define health checks, logs/metrics/traces, alert thresholds, dashboards, escalation/on-call, security incident handling, and privacy-safe retention. |
| Admin guide and training demonstration | Missing | Provide role-specific admin/user guides, training dataset, recorded/live demonstration, and attendance/acceptance record. |

## Management decision register

All rows start **Pending**. Proposed defaults are discussion inputs only, not approved policy. Management should record the choice and its rationale before Gate 0 closes.

| Decision ID | Decision | Proposed default / options to confirm | Owner | Due date | Status / decision and rationale | Estimate/scope impact |
| --- | --- | --- | --- | --- | --- | --- |
| DEC-01 | Business model | Multi-company-ready data model. Confirm whether external SaaS subscriptions, tenant self-service, and billing are separately in scope. | Management / product | TBD | Pending | SaaS tenancy operations, billing, entitlements, and support may materially expand architecture and cost. |
| DEC-02 | Commercial handling | Proposed currency INR. Confirm applicable taxes, fiscal year, retention, rounding, cost allocation, billing rules, and approval thresholds with finance/legal. | Finance / legal | TBD | Pending | These policies affect schema precision, calculations, reports, and migration/reconciliation. |
| DEC-03 | Stock and labour | Proposed weighted-average costing. Confirm unit conversions, stock valuation, payroll/rate rules, attendance policy, and approval exceptions with operations/finance. | Operations / finance | TBD | Pending | Policy choices affect ledgers, interfaces, controls, and historical data conversion. |
| DEC-04 | Deployment and scope | Confirm VPS/cloud/on-prem hosting, user count, expected data/files/traffic volumes, budget, target dates, client/contractor portals, and support arrangements. | Management / IT | TBD | Pending | Required before production topology, capacity, operating cost, security, and schedule can be estimated. |
| DEC-05 | Explicit exclusions | Unless separately approved and estimated: native mobile apps, offline sync, GPS tracking, BIM/3D, accounting/ERP integrations, automated statutory filings. | Management / product | TBD | Pending | Each addition requires a documented change request with schedule and cost impact. |
| DEC-06 | Availability and recovery | Confirm availability target, data retention, backup cadence, RPO/RTO, and business continuity ownership. | Management / IT | TBD | Pending | Drives service tier, storage, backup, monitoring, and recurring cost. |
| DEC-07 | Identity and privacy | Confirm identity provider, MFA policy, user lifecycle, data residency, privacy/retention obligations, and audit access. | Security / legal / IT | TBD | Pending | Can change authentication, hosting region, access model, and compliance scope. |

## Scope change record template

Duplicate this section for each requested change and obtain approval before work begins.

- Change ID / requested date: TBD
- Requestor / business owner: TBD
- Description and reason: TBD
- In-scope/out-of-scope modules and affected acceptance criteria: TBD
- Architecture, security, data, and operational impact: TBD
- Dependencies and risks: TBD
- Effort, schedule, and cost impact (with assumptions/confidence): TBD
- Funding and priority decision: TBD
- Approver, decision, and date: TBD
- Updated backlog, milestone, and release-plan references: TBD
