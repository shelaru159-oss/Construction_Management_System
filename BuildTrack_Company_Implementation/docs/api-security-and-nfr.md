# API, security, and non-functional requirements

This document is the pilot implementation baseline for requirement 13. It does not assert that deployment controls or proposed targets have already been verified. See [openapi.yaml](openapi.yaml) for the initial API contract; add every implemented route and its validated request/response schema there.

## API contract

- Mount all application endpoints under `/api/v1`; preserve the version prefix in generated links and client configuration.
- Authenticated endpoints require Sanctum authentication. Return JSON errors consistently: `401` unauthenticated, `403` authenticated but unauthorized, `422` invalid input, and `409` a valid request that conflicts with current state or an invariant.
- Paginated list endpoints must cap page size, validate filters against allow-lists, and allow sorting only by documented fields and directions. Return pagination metadata and stable ordering. Never pass user-provided SQL identifiers into query builders.
- Financial and inventory posting calls must use an idempotency key and return the original result for an exact retry. Enforce uniqueness in the database; a lookup before an insert alone is not sufficient under concurrent requests.
- Business state transitions must be atomic. Use transactions and row locks for balances, invoices, approvals, and posting records. Record audit actor, timestamp, entity, before/after state, and a reason where a user initiates a reversal or override.

## Authorization and data protection

- Deny by default. Resolve tenant and project scope from authenticated server-side authorization context; a client-supplied tenant/project identifier is a selector, not evidence of access.
- Scope every target entity lookup and every attachment, report, export, and background job by tenant and its persisted project. Re-check authorization when retrieving completed jobs/files, not only when creating them.
- Protect administrative routes separately. Apply configured login throttling and the `posting` limiter to all state-changing financial/inventory operations; test limiter behavior and disclose `429` responses.
- Store passwords only as server-side password hashes. Enforce HTTPS at the edge/application boundary; keep secrets in a managed secret store/environment injection, not source control. Redact credentials, tokens, sensitive safety details, and personal data from logs.
- Validate input server-side, escape output for its context, and protect against injection, CSRF where cookie authentication is used, XSS, unsafe file upload/download, and spreadsheet formula injection. Never treat request parameters as authorization decisions.

## Operating targets and verification

The targets below are proposed pending pilot-volume agreement and discovery sign-off:

| Measure | Proposed target | Verification evidence required |
| --- | --- | --- |
| Ordinary read latency | p95 under 2 seconds at 30 concurrent users; reports, exports, and transfers excluded | Representative, documented dataset; repeatable load test; endpoint-level p95/p99 and error rate |
| Recovery point | 24 hours | Automated daily backup schedule and successful restore from a selected backup |
| Recovery time | 4 hours | Timed staging recovery drill including application, database, files, and credential/config restoration |
| Availability and retention | To be agreed during discovery | Approved SLO, data-retention schedule, and deletion/archive procedure |

Do not mark these targets met until the evidence is attached to the release/pilot record. Test with representative data volumes, not an empty development database.

## Browser and accessibility support

Support current desktop and mobile Chrome, Edge, and Safari. Verify responsive layouts, readable color contrast, programmatic form labels, keyboard-only navigation, visible focus, and clear field-level validation messages. Include manual keyboard checks and automated accessibility scans in release validation; document any known exceptions.

## Current implementation caveat

This workspace is starter code, not a production deployment. Route mounting, global JSON exception rendering, actual throttle definitions, authentication/password hashing, HTTPS, secret management, backups, retention, availability, and load-test results depend on application/deployment configuration and must be confirmed before pilot acceptance.
