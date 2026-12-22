<img width="1920" height="1080" alt="Screenshot 2026-12-22 143554" src="https://github.com/user-attachments/assets/7fb9aec4-414f-42c5-8fdd-6b8a2c9ab974" />
<img width="1920" height="1080" alt="Screenshot 2026-12-22 143544" src="https://github.com/user-attachments/assets/55febe45-b4e1-4dce-b9be-4a4512e863de" />
<img width="1920" height="1080" alt="Screenshot 2026-12-22 143534" src="https://github.com/user-attachments/assets/91cfddb1-dc8b-4596-b235-3a61d4e04c62" />
<img width="1920" height="1080" alt="Screenshot 2026-12-22 143525" src="https://github.com/user-attachments/assets/73343444-2424-4789-b200-c95cf6a0e527" />
<img width="1920" height="1080" alt="Screenshot 2026-12-22 143516" src="https://github.com/user-attachments/assets/e0930813-2d82-46ab-a22c-e5fa0d332a1a" />
<img width="1920" height="1080" alt="Screenshot 2026-12-22 143504" src="https://github.com/user-attachments/assets/ac78f7ef-8ad2-4033-a64c-33efd71579c1" />
<img width="1920" height="1080" alt="Screenshot 2026-12-22 143449" src="https://github.com/user-attachments/assets/e86e568a-aaeb-4047-ba50-7b92daff2041" />
<img width="1920" height="1080" alt="Screenshot 2026-12-22 143439" src="https://github.com/user-attachments/assets/a844a5d1-d581-4cfc-9daf-74966d6854b7" />
<img width="1920" height="1080" alt="Screenshot 2026-12-22 143428" src="https://github.com/user-attachments/assets/de4c095f-a3c6-427f-b6b4-93ff246e25d2" />
<img width="1920" height="1080" alt="Screenshot 2026-12-22 143417" src="https://github.com/user-attachments/assets/0554d8e4-2440-44e0-ae3b-a981386288d0" />
<img width="1920" height="1080" alt="Screenshot 2026-12-22 143331" src="https://github.com/user-attachments/assets/ce6559f3-9533-4a2d-ae71-df047bf2b535" />
<img width="1920" height="1080" alt="Screenshot 2026-12-22 143321" src="https://github.com/user-attachments/assets/8e590e91-936e-46d1-aac5-82922c9462b9" />
<img width="1920" height="1080" alt="Screenshot 2026-12-22 143311" src="https://github.com/user-attachments/assets/ef910987-4ce7-4442-b167-56bac85930c4" />
<img width="1920" height="1080" alt="Screenshot 2026-12-22 143258" src="https://github.com/user-attachments/assets/68ef6f51-41b1-4ed5-bbca-6dc67294d44c" />
<img width="1920" height="1080" alt="Screenshot 2026-12-22 143241" src="https://github.com/user-attachments/assets/85caaa73-7fa9-4abc-b902-6dea2efa915a" />
<img width="1920" height="1080" alt="Screenshot 2026-12-22 143149" src="https://github.com/user-attachments/assets/c2f9e09f-50cb-409d-9926-ba75dbe4f4fc" />
<img width="1920" height="1080" alt="Screenshot 2026-12-22 143057" src="https://github.com/user-attachments/assets/e32a2f9e-b215-4d82-8c1a-61acdb1c9aa9" />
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
