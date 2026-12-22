# Construction Management System: starter code
- database/schema.sql: core MySQL tables (tenant, projects, stock, cost, payments, audit)
- backend/StockIssueService.php: atomic, idempotent stock issue posting (Laravel)
- backend/routes_api_v1.php: sample /api/v1 routes
- frontend/home.html: dashboard home page (open in a browser)
- docs/: API, security/NFR, release/UAT, local deployment, and handover/scope-decision documents
This is a starter, not the complete system. Remaining modules follow the phase plan.

## Local deployment
- See [docs/local-deployment.md](docs/local-deployment.md) for the Docker Compose setup and its current deployment boundaries.

## Release and acceptance
- See [docs/release-and-acceptance-plan.md](docs/release-and-acceptance-plan.md) for phase gates and mandatory end-to-end scenarios.
- Copy [docs/uat-run-template.md](docs/uat-run-template.md) for each release's execution evidence and acceptance record.

## Deliverables and management approval
- See [docs/developer-deliverables-and-scope-decisions.md](docs/developer-deliverables-and-scope-decisions.md) for readiness gaps, the Gate 0 approval package, handover checklist, management decision register, and scope-change record.

## SRS compliance
- See [docs/srs-compliance-audit.md](docs/srs-compliance-audit.md) for section-by-section review and current implementation evidence.
