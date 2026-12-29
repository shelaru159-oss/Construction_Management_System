# UAT execution record template

Copy this file per release/build. Replace every `TBD`; retain failed runs and link any retest rather than overwriting evidence.

## Run metadata

- Release / phase: TBD
- Build or commit: TBD
- Environment and database engine/version: TBD
- Seed-data version / dataset identifier: TBD
- Run date/time and timezone: TBD
- Test lead: TBD
- Business acceptance owner: TBD
- Related release checklist: TBD

## Results

| Test ID | Expected result | Actual result | Status (Not Run / Pass / Fail / Blocked) | Evidence link(s) | Owner | Defect ID and severity | Defect status / retest |
| --- | --- | --- | --- | --- | --- | --- | --- |
| E2E-SEC-01 | Cross-tenant and unauthorized project actions are denied with no data leakage or side effects. | TBD | Not Run | TBD | TBD | TBD | TBD |
| E2E-SEC-02 | Cross-scope report/export/download access is denied, including job/file retrieval. | TBD | Not Run | TBD | TBD | TBD | TBD |
| E2E-PROC-01 | 100 ordered, 60 accepted, 40 remain open; invoice principal 6,000; payment 2,500; balance 3,500 before configured adjustments. | TBD | Not Run | TBD | TBD | TBD | TBD |
| E2E-INV-01 | Exactly one concurrent issue succeeds; no negative stock; retry is idempotent; movement ledger and balance reconcile. | TBD | Not Run | TBD | TBD | TBD | TBD |
| E2E-INV-02 | Transfer, receipt, return, reversal, valuation, cost, and retries reconcile with no duplicate posting. | TBD | Not Run | TBD | TBD | TBD | TBD |
| E2E-FIN-01 | DPR, certified quantity, bill, part payment, costs, and aging reconcile with no duplicate posting. | TBD | Not Run | TBD | TBD | TBD | TBD |
| E2E-REC-01 | Invalid, rejected, and failed transactions have no partial side effects; safe retries return the canonical result. | TBD | Not Run | TBD | TBD | TBD | TBD |
| E2E-REC-02 | Staging restore and release rollback pass integrity checks and measured recovery objectives. | TBD | Not Run | TBD | TBD | TBD | TBD |

## Defects and acceptance

- Open critical/high defects: TBD (must be zero for go-live)
- Approved exceptions (risk owner, mitigation, expiry): TBD
- Business acceptance decision: Pending / Accepted / Rejected
- Acceptance owner and date: TBD
- Release manager decision and date: TBD
- Notes / evidence bundle location: TBD
