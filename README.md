# Construction Management System (CMS)
  Project documentation prepared from the uploaded source-code archive. This document describes the files and implementation evidence present in that archive; it   does not imply that every planned feature is complete or production-ready.

# 1. Project overview
  The Construction Management System is intended to support construction-company and project operations in one place. The repository contains a static HTML     
  interface, a Vue 3/Vite application, Laravel-style PHP backend source fragments, a MySQL starter schema, API/security documents, and local Docker Compose
  configuration.

  Current repository status: starter / development snapshot. The included documentation explicitly states that the PHP backend files are fragments rather than a 
  runnable Laravel application, and the browser UI is not connected to a live backend in the supplied Compose setup.
# 2. Main objectives
  - Centralize project and site information.
  - Track project schedules, daily progress, measurements and site issues.
  - Manage estimates, BOQ, budgets and budget variations.
  - Manage procurement, goods receipts, stores and stock movements.
  - Track labour, attendance, equipment and work orders.
  - Record contractor bills, client invoices, receipts and project expenses.
  - Manage quality inspections, defects, safety observations and project documents.
  - Provide dashboards, reports, exports, approvals and audit history.
  These are the system's intended functional areas as reflected by the supplied screens, schema, backend services and project documentation.
# 3. Technology stack found in the archive
  Layer	Technology / files
  Frontend pages	HTML, CSS, JavaScript (frontend/, style/)
  Modern frontend	Vue 3, Vue Router, Pinia, Axios
  Frontend build tool	Vite
  Backend source	PHP, Laravel-style controllers/services and route definitions
  Database	MySQL 8.4 in Docker Compose
  API design	REST-style /api/v1 routes; OpenAPI file in docs/openapi.yaml
  Authentication / authorization design	Sanctum middleware references, RBAC project middleware, permission and approval services
  Local container setup	Docker, Docker Compose, Nginx and MySQL
  Vue application scripts
  From the vue-app/ directory:
  - npm run dev — start the Vite development server.
  - npm run build — create a production build.
  - npm run preview — preview the production build.
  Dependencies listed in vue-app/package.json: vue, vue-router, pinia, axios; development dependencies include vite and @vitejs/plugin-vue.
  # 4. Functional modules
 # 4.1 Login, users and administration
  - Login and account-creation screens are present.
  - Platform administration screen is present.
  - Backend source includes permission services and project-level RBAC middleware.
  - API routes are grouped behind auth:sanctum and use permission middleware for protected operations.
    
 # 4.2 Dashboard
  - Company dashboard and project dashboard API routes are defined.
  - Dashboard controller and service source files are included.
  - Frontend home/dashboard page is present.
    
 # 4.3 Project management
  - Project listing and project detail/create/update/delete API routes are defined.
  - Project lifecycle transition endpoint is included.
  - Project membership and project-related master data are represented in the SQL schema.
    
#  4.4 Schedule and daily progress
  - Create tasks and dependencies.
  - Create schedule baselines.
  - Submit and approve progress entries.
  - View schedule summary and overdue tasks.
  - Schedule-management and schedule/DPR frontend pages are included.
    
#  4.5 Field execution, DPR and measurements
  - Create, submit and review Daily Progress Reports (DPRs).
  - Record labour, equipment and activity information for site execution.
  - Record and approve measurement-book entries; revise measurements.
  - Create and resolve field issues.
  - Field-execution frontend and backend controller/service files are included.
    
#  4.6 BOQ, estimates and budget control
  - Create estimates and BOQ lines.
  - Approve and revise estimates.
  - Create project budgets and budget variations.
  - Submit and approve variations.
  - Check purchase requests against project budget.
  - View budget metrics.
  - BOQ/budget pages and budget-control controller/service are included.
    
#  4.7 Procurement and inventory
  - Purchase orders and purchase-order submission.
  - Goods Receipt Notes (GRNs), approval and posting.
  - Stock issue posting, transfers, receiving and reversal.
  - Low-stock listing.
  - Procurement, stores and inventory screens and services are included.
  - StockIssueService.php is described in the repository README as supporting atomic, idempotent stock-issue posting.
    
  # 4.8 Labour and equipment
  - Attendance sheets with submit/approve workflow.
  - Equipment allocation and equipment expenses.
  - Work orders and approval.
  - Labour/equipment screens and corresponding backend source are included.
    
  # 4.9 Finance, billing and payments
  - Record payments and allocations.
  - Contractor RA bills and approval.
  - Client invoices and receipts.
  - Reverse receipts and record project expenses.
  - Project profitability endpoint.
  - Billing/finance and payment screens are present.
    
#  4.10 Quality, safety and documents
  - Create and approve inspections.
  - Record inspection results and defects.
  - Rectify and close defects.
  - Record safety observations.
  - Store project documents and log document downloads.
  - Quality, safety and document pages are included.
    
#  4.11 Reports and notifications
  - Reports endpoint and report-export endpoint are defined.
  - Report export jobs and report access logs are represented in the schema.
  - Notifications table is included.
  - Reports pages are present.
    
#  4.12 Approvals and audit
  - Submit, approve, reject and post approval workflows.
  - Approval matrices, delegations, exceptions and approval records are represented in the schema.
  - Audit logs and master-data change logs are included.
 # 5 Database design
  The SQL starter schema is located at frontend/database/schema.sql. It defines tables for organization, users, projects, stores, inventory, finance, permissions,
  approvals, scheduling, field execution, BOQ/budget, procurement, labour/equipment, billing, quality, safety, documents, notifications and reporting.
  Main table groups
  Area	Example tables
  Organization and access	companies, users, roles, company_users, permissions, role_permissions
  Projects and master data	projects, project_members, project_types, site_locations, vendors, contractors, clients
  Stores and stock	stores, materials, stock_balances, stock_movements, stock_transfers, stock_reversals
  Schedule and progress	schedule_tasks, schedule_dependencies, schedule_baselines, progress_entries, dprs
  Site measurements	measurement_books, field_evidence, field_issues
  BOQ and budget	estimate_versions, boq_lines, budget_allocations, budget_variations
  Procurement	purchase_orders, material_requisitions, rfqs, grns, vendor_invoices
  Labour and equipment	workers, attendance_sheets, attendance_lines, wage_bills, equipment, equipment_allocations
  Finance and billing	payments, payment_allocations, ra_bills, client_invoices, invoice_receipts, project_expenses
  Quality and safety	inspections, inspection_results, defects, safety_observations
  Governance and records	approval_matrices, approval_delegations, approvals, audit_logs, notifications
  Reporting	report_export_jobs, report_access_logs
  The schema contains primary/foreign-key relationships and supporting indexes/constraints as defined in the SQL file. Review the SQL file directly before making
  schema changes.
# 6. Project conclusion
  The archive provides a broad Construction Management System starter with multiple user-interface modules, a substantial MySQL schema, Laravel-style backend 
  services/routes and planning/security/release documentation. It is a useful development foundation, but it is not yet a fully integrated, production-ready 
  application. The next major milestone is to complete and run the Laravel backend, connect the frontend to authenticated APIs, verify the database workflows and 
  pass the documented UAT and security checks.

- # create Accounts page
<img width="1920" height="1080" alt="create Accounts" src="https://github.com/user-attachments/assets/8bffb5a5-c6da-41bd-8aec-e43a58ddd225" />

- # Login page
<img width="1920" height="1080" alt="login" src="https://github.com/user-attachments/assets/067822fe-7a0d-4b46-9e5d-ba3ed65917fd" />

 - # Dashbord page
<img width="1920" height="1080" alt="dashboard" src="https://github.com/user-attachments/assets/93745ee8-b533-4e34-877d-db0c4a3f0910" />

  - # Projects page
<img width="1920" height="1080" alt="project" src="https://github.com/user-attachments/assets/ce7d7f4b-68c8-487b-86fa-4354487f89a1" />

  - # Schedule & DPR page
<img width="1920" height="1080" alt="schedule   DPR" src="https://github.com/user-attachments/assets/7d4d559a-a784-41db-bb25-1669a1b973c5" />

  - # Field execution page
<img width="1920" height="1080" alt="field execution" src="https://github.com/user-attachments/assets/8c463eb1-8b1e-46c0-bc14-5f77c9913000" />

  - # BOQ & Budgets page
<img width="1920" height="1080" alt="BOQ   Budget" src="https://github.com/user-attachments/assets/c3a5a259-589f-442e-9b49-0acd6856b4b4" />

  - # Procurement page
<img width="1920" height="1080" alt="procurement" src="https://github.com/user-attachments/assets/6e21a9b6-f661-43da-b72f-c4f794adea4a" />

  - # Store & Stocks page
<img width="1920" height="1080" alt="Stores   stocks" src="https://github.com/user-attachments/assets/c5411c1c-8044-4502-911e-2e072cdcaf7b" />

  - # Labour & Equipments page
<img width="1920" height="1080" alt="labour   equipments" src="https://github.com/user-attachments/assets/8358b4e4-a756-4df5-b9d1-fcb4756a974c" />

  - # Contractors page 
<img width="1920" height="1080" alt="contractors" src="https://github.com/user-attachments/assets/7bd40d03-aca3-4f57-95f6-53494dcf7ca2" />

  - # Billing & Payments page
<img width="1920" height="1080" alt="billing   payments" src="https://github.com/user-attachments/assets/4bc43954-785c-42e0-8263-ed01dc2457fc" />

  - # Quality page
<img width="1920" height="1080" alt="Quality" src="https://github.com/user-attachments/assets/18c4d5b7-f57a-48e3-852b-954e3b58571f" />

  - # Safety page 
<img width="1920" height="1080" alt="Safety" src="https://github.com/user-attachments/assets/9ee97437-4855-469f-b77c-4713b1070230" />

  - # Documents page 
<img width="1920" height="1080" alt="Documents" src="https://github.com/user-attachments/assets/86da4b99-e7f7-4d88-80ab-3c1f45ee7f28" />

  # Reparts page
<img width="1920" height="1080" alt="Reparts" src="https://github.com/user-attachments/assets/85421578-b1c4-4f53-9221-f21b579224cc" />

