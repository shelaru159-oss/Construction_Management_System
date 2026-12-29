# Release plan and acceptance testing

Delivery dates and effort estimates are intentionally **TBD until discovery**. Phases express dependency order; scope, estimates, staffing, and rollout dates must be baselined after requirements, data volumes, integrations, and acceptance owners are confirmed.

## Release phases and gates

| Phase | Scope | Dependencies | Exit conditions |
| --- | --- | --- | --- |
| 1 — Foundation | Tenant/company setup, users, roles, master data, projects, WBS, dashboard | Discovery decisions for tenancy, identity, roles, master-data ownership, and project model | Tenant and project isolation tests pass; least-privilege role matrix approved; project/WBS structure reviewed; demonstration completed; business owner accepts the release. |
| 2 — Planning and sites | BOQ, budgets, milestones, Gantt, DPR, measurements, issues | Phase 1 accepted; approved WBS and baseline workflow | Approved progress reconciles to the schedule/baseline; revisions and rejected approvals are tested; demonstration and stakeholder acceptance recorded. |
| 3 — Resources | Vendors, procurement, stores, labour, equipment, work orders | Phase 1 tenant/project model and Phase 2 project structure | MR-to-PO-to-GRN and resource workflows reconcile; concurrent stock operations preserve ledger/balance consistency; permission tests and demonstration pass; stakeholder acceptance recorded. |
| 4 — Finance | RA bills, client invoices, operational expenses, receipts/payments, cost and aging reports | Approved transactions and project cost sources from prior phases | Calculations reconcile to independently prepared expected values; retries do not duplicate money or cost; financial owner signs reconciliation; demonstration and acceptance recorded. |
| 5 — Governance and launch | Quality/safety, documents, notifications, advanced exports, final UAT, production deployment | All prior release gates accepted; operational controls and go-live owners confirmed | Mandatory E2E suite passes; restore and rollback drills pass; accessibility/security/performance checks accepted; no open critical/high defects; signed go-live checklist and stakeholder acceptance. |

Every release must have functioning in-scope workflows, automated permission/API/calculation tests where supported, a recorded demonstration, named business acceptance, and a release evidence bundle. A phase cannot inherit an unresolved critical/high defect as an implicit exception; a documented risk waiver requires an accountable approver and expiry date, and does not satisfy the launch rule below.

## Mandatory end-to-end scenarios

Use isolated seeded tenants and projects. Capture request/response identifiers, relevant ledger rows, screenshots or recordings, test-data version, environment/build, execution timestamp, tester, and defect links. Do not use real personal or financial data in test evidence.

| ID | Scenario and procedure | Expected result / evidence |
| --- | --- | --- |
| E2E-SEC-01 | As Tenant A, attempt Tenant B project reads and writes through API paths and URL identifiers. Repeat with a user who has Tenant A access but no membership in the target project. | Denied with the documented `403` contract (or `404` only if deliberately adopted consistently); no cross-scope data in body, logs, or side effects. Include response evidence and DB before/after comparison. |
| E2E-SEC-02 | Attempt to export a report and download an attachment belonging to another tenant/project; attempt access as a user with no corresponding report/document permission. | Requests are denied; no export file, download grant, or unauthorized job result is created or retrievable. Re-check access when retrieving any previously created job/file. |
| E2E-PROC-01 | Create and approve an MR/PO for 100 units at 100 currency units each. Accept a partial GRN of 60 units; match a vendor invoice for those 60 units; allocate a payment of 2,500. | PO open quantity is 40; accepted stock is 60 units; matched invoice principal is 6,000; unpaid balance is 3,500 before configured tax/discount rules. GRN, invoice, payment allocation, stock, and audit records reconcile and remain tenant/project scoped. |
| E2E-INV-01 | Seed 100 units at weighted-average cost 12. Submit two concurrent issues for 70 and 50 units. Retry the successful issue with its same idempotency key. | Exactly one competing issue succeeds and the other fails without a negative balance. Final quantity is 30 if 70 succeeds or 50 if 50 succeeds. Retry returns the original posting; it does not add another movement or cost. Balance equals the movement ledger. |
| E2E-INV-02 | Dispatch a transfer of 20 units and receive 19; then exercise an authorized return and a reversal with a reason. Retry each posting using the same idempotency key. | Source/destination quantities, in-transit/difference status, valuation, compensating cost entries, and reversal audit evidence reconcile. Duplicate retries do not create extra movements. Any invalid or repeated reversal fails without partial side effects. |
| E2E-FIN-01 | Approve a baseline with a known unit rate; submit DPR quantity 10; certify the measured quantity into an RA/client bill; allocate a part payment; repeat each posting request with the same idempotency key. | Certified quantity and bill amount equal independently computed values; paid and outstanding balances reconcile; each posting/cost/payment appears once; project cost and aging reports agree with source ledgers. Rejected approvals do not post. |
| E2E-REC-01 | Submit malformed and out-of-policy payloads, attempt a rejected approval, inject/facilitate a failure during a multi-write transaction, and retry a valid operation after a simulated timeout. | Validation uses the agreed error response; rejected/failed operations leave no partial writes; retry is safe and returns the canonical result. Capture transaction/ledger comparisons. |
| E2E-REC-02 | Restore the latest scheduled backup into isolated staging, verify representative business records and attachment references, then execute the documented rollback procedure against a release candidate. | Restore is completed and measured against approved RPO/RTO, integrity checks pass, and rollback returns service to the accepted build/data state. Attach runbook, timestamps, checksums/reconciliation, and drill approval. |

### Test data and calculations

- Use at least two tenants, two projects per tenant, project members with distinct roles, company administrators, and users with no membership.
- Include boundary cases: zero/negative quantities, insufficient stock, partial receipts, over-allocation, closed/rejected records, expired approvals, concurrent writes, duplicate keys, and cross-project resource identifiers.
- Record currency, precision, tax/retention/deduction policy, timezone, rounding rule, and seeded opening balances in the evidence bundle. Business owners approve each expected calculation before execution.
- Inventory concurrency must run against the production-equivalent database engine and isolation/locking configuration; SQLite-only results are not acceptable evidence for row-lock guarantees.

## Automation and UAT

Automate critical API authorization, validation, state-transition, idempotency, and calculation cases at the service/API boundary. Run concurrency tests against the target database engine. Keep a smaller browser smoke suite for the end-to-end user paths; include keyboard, responsive, and accessibility checks in release validation.

This workspace currently contains Laravel-style source fragments but no runnable Laravel application/test bootstrap. Therefore these cases are acceptance specifications, **not yet executable tests**. Before claiming automation, provide the complete application bootstrap, route registration, test database/configuration, factories/seed data, and CI runner; then automate the cases and store results by test ID.

Use [uat-run-template.md](uat-run-template.md) for run-level expected/actual results, evidence, owners, and defect status. Each run must be tied to a release/build and realistic seed-data version.

## Go-live gate

Go-live requires all of the following:

- All mandatory E2E cases pass, or have an explicitly approved non-critical exception with owner, mitigation, and expiry.
- **No unresolved critical or high-severity defect.** Severity definitions and triage owner are agreed during discovery.
- Security, permission, calculation, restore, rollback, performance, accessibility, and browser-support evidence is reviewed and accepted by the named owners.
- Business UAT sign-off and stakeholder acceptance are recorded; support/on-call, monitoring, backup, retention, and rollback ownership are assigned.
- Production deployment uses verified TLS, managed secrets, least privilege, approved retention, scheduled backups, and a successful staging restore drill. Local Docker Compose is not production evidence.
