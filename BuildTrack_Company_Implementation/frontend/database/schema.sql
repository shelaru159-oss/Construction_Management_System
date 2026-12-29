-- Construction Management System: core MySQL 8 schema (starter)
-- Money DECIMAL(18,2), quantities DECIMAL(18,3), rates DECIMAL(18,4)
CREATE TABLE companies (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(200) NOT NULL, tax_no VARCHAR(50), currency CHAR(3) DEFAULT 'INR',
  fiscal_year_start DATE, timezone VARCHAR(50) DEFAULT 'Asia/Kolkata',
  created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
  legal_name VARCHAR(200) NULL,
  logo_url VARCHAR(500) NULL,
  address VARCHAR(500) NULL,
  invoice_series VARCHAR(30) NULL,
  document_number_series VARCHAR(30) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL
) ENGINE=InnoDB;

CREATE TABLE roles (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL, name VARCHAR(100) NOT NULL,
  UNIQUE (company_id, name), FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB;

CREATE TABLE company_users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, role_id BIGINT UNSIGNED NOT NULL,
  UNIQUE (company_id, user_id),
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (role_id) REFERENCES roles(id)
) ENGINE=InnoDB;

CREATE TABLE projects (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL, code VARCHAR(40) NOT NULL, name VARCHAR(200) NOT NULL,
  contract_value DECIMAL(18,2) DEFAULT 0, approved_budget DECIMAL(18,2) DEFAULT 0,
  status ENUM('draft','planned','active','on_hold','completed','closed','cancelled') DEFAULT 'draft',
  start_date DATE, end_date DATE, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
  client_id BIGINT UNSIGNED NULL,
  project_type_id BIGINT UNSIGNED NULL,
  address VARCHAR(500) NULL,
  scope_text TEXT NULL,
  cancel_reason VARCHAR(255) NULL,
  cancelled_at DATETIME NULL,
  closure_approved_at DATETIME NULL,
  closure_approved_by BIGINT UNSIGNED NULL,
  UNIQUE (company_id, code), FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB;

CREATE TABLE project_members (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL, project_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL, role_id BIGINT UNSIGNED NOT NULL,
  UNIQUE (project_id, user_id),
  FOREIGN KEY (project_id) REFERENCES projects(id), FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE stores (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL, project_id BIGINT UNSIGNED NOT NULL, name VARCHAR(150) NOT NULL,
  FOREIGN KEY (project_id) REFERENCES projects(id)
) ENGINE=InnoDB;

CREATE TABLE materials (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL, code VARCHAR(40) NOT NULL, name VARCHAR(200) NOT NULL,
  base_unit VARCHAR(20) NOT NULL, reorder_level DECIMAL(18,3) DEFAULT 0, is_active TINYINT(1) DEFAULT 1,
  UNIQUE (company_id, code)
) ENGINE=InnoDB;

CREATE TABLE stock_balances (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL, store_id BIGINT UNSIGNED NOT NULL, material_id BIGINT UNSIGNED NOT NULL,
  qty DECIMAL(18,3) NOT NULL DEFAULT 0, avg_cost DECIMAL(18,4) NOT NULL DEFAULT 0,
  UNIQUE (store_id, material_id),
  FOREIGN KEY (store_id) REFERENCES stores(id), FOREIGN KEY (material_id) REFERENCES materials(id)
) ENGINE=InnoDB;

CREATE TABLE stock_movements (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL, project_id BIGINT UNSIGNED NOT NULL,
  store_id BIGINT UNSIGNED NOT NULL, material_id BIGINT UNSIGNED NOT NULL,
  type ENUM('opening','receipt','issue','return','transfer_out','transfer_in','waste','adjustment') NOT NULL,
  qty DECIMAL(18,3) NOT NULL, unit_cost DECIMAL(18,4) NOT NULL,
  source_type VARCHAR(40) NOT NULL, source_id BIGINT UNSIGNED NOT NULL,
  idempotency_key VARCHAR(100) NOT NULL, created_by BIGINT UNSIGNED, created_at TIMESTAMP NULL,
  UNIQUE (company_id, idempotency_key),
  FOREIGN KEY (store_id) REFERENCES stores(id), FOREIGN KEY (material_id) REFERENCES materials(id)
) ENGINE=InnoDB;

CREATE TABLE cost_entries (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL, project_id BIGINT UNSIGNED NOT NULL,
  amount DECIMAL(18,2) NOT NULL, source_type VARCHAR(40) NOT NULL, source_id BIGINT UNSIGNED NOT NULL,
  posted_at TIMESTAMP NULL,
  UNIQUE (company_id, source_type, source_id)
) ENGINE=InnoDB;

CREATE TABLE payments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL, method VARCHAR(30) NOT NULL, amount DECIMAL(18,2) NOT NULL,
  paid_on DATE NOT NULL, idempotency_key VARCHAR(100) NOT NULL,
  UNIQUE (company_id, idempotency_key)
) ENGINE=InnoDB;

CREATE TABLE payment_allocations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL, payment_id BIGINT UNSIGNED NOT NULL,
  bill_type VARCHAR(40) NOT NULL, bill_id BIGINT UNSIGNED NOT NULL, amount DECIMAL(18,2) NOT NULL,
  FOREIGN KEY (payment_id) REFERENCES payments(id)
) ENGINE=InnoDB;

CREATE TABLE audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL, actor_id BIGINT UNSIGNED, action VARCHAR(60) NOT NULL,
  entity VARCHAR(60) NOT NULL, entity_id BIGINT UNSIGNED, before_json JSON, after_json JSON,
  reason VARCHAR(255), created_at TIMESTAMP NULL
) ENGINE=InnoDB;

-- FR-01: granular permission and approval controls
CREATE TABLE permissions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  module VARCHAR(60) NOT NULL,
  action ENUM('create','view','update','submit','approve','reject','post','export','cancel') NOT NULL,
  UNIQUE (module, action)
) ENGINE=InnoDB;

CREATE TABLE role_permissions (
  role_id BIGINT UNSIGNED NOT NULL,
  permission_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  FOREIGN KEY (role_id) REFERENCES roles(id),
  FOREIGN KEY (permission_id) REFERENCES permissions(id)
) ENGINE=InnoDB;

CREATE TABLE approval_matrices (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  document_type VARCHAR(60) NOT NULL,
  project_id BIGINT UNSIGNED NULL,
  min_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  max_amount DECIMAL(18,2) NULL,
  approver_role_id BIGINT UNSIGNED NOT NULL,
  sequence_no SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (approver_role_id) REFERENCES roles(id)
) ENGINE=InnoDB;

CREATE TABLE approval_delegations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  delegator_user_id BIGINT UNSIGNED NOT NULL,
  delegate_user_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NULL,
  document_type VARCHAR(60) NULL,
  starts_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (delegator_user_id) REFERENCES users(id),
  FOREIGN KEY (delegate_user_id) REFERENCES users(id),
  FOREIGN KEY (project_id) REFERENCES projects(id)
) ENGINE=InnoDB;

CREATE TABLE approvals (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NULL,
  document_type VARCHAR(60) NOT NULL,
  document_id BIGINT UNSIGNED NOT NULL,
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  state ENUM('draft','submitted','approved','rejected','posted','closed','cancelled') NOT NULL DEFAULT 'draft',
  submitted_by BIGINT UNSIGNED NULL,
  approved_by BIGINT UNSIGNED NULL,
  submitted_at DATETIME NULL,
  decided_at DATETIME NULL,
  posted_at DATETIME NULL,
  rejection_reason VARCHAR(255) NULL,
  UNIQUE (company_id, document_type, document_id),
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (submitted_by) REFERENCES users(id),
  FOREIGN KEY (approved_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE approval_exceptions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  document_type VARCHAR(60) NOT NULL,
  project_id BIGINT UNSIGNED NULL,
  maker_user_id BIGINT UNSIGNED NOT NULL,
  approver_user_id BIGINT UNSIGNED NULL,
  reason VARCHAR(255) NOT NULL,
  expires_at DATETIME NOT NULL,
  approved_by BIGINT UNSIGNED NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (maker_user_id) REFERENCES users(id),
  FOREIGN KEY (approver_user_id) REFERENCES users(id),
  FOREIGN KEY (approved_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- FR-02/FR-03: organization setup and master integrity
CREATE TABLE project_types (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id BIGINT UNSIGNED NOT NULL,
  code VARCHAR(40) NOT NULL, name VARCHAR(150) NOT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE (company_id, code), FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB;

CREATE TABLE site_locations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id BIGINT UNSIGNED NOT NULL,
  code VARCHAR(40) NOT NULL, name VARCHAR(150) NOT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE (company_id, code), FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB;

CREATE TABLE cost_codes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id BIGINT UNSIGNED NOT NULL,
  code VARCHAR(40) NOT NULL, name VARCHAR(150) NOT NULL, parent_id BIGINT UNSIGNED NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE (company_id, code), FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (parent_id) REFERENCES cost_codes(id)
) ENGINE=InnoDB;

CREATE TABLE work_activities (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id BIGINT UNSIGNED NOT NULL,
  code VARCHAR(40) NOT NULL, name VARCHAR(150) NOT NULL, unit_id BIGINT UNSIGNED NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE (company_id, code), FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB;

CREATE TABLE units_of_measure (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id BIGINT UNSIGNED NOT NULL,
  code VARCHAR(30) NOT NULL, name VARCHAR(100) NOT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE (company_id, code), FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB;

CREATE TABLE material_categories (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id BIGINT UNSIGNED NOT NULL,
  code VARCHAR(40) NOT NULL, name VARCHAR(150) NOT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE (company_id, code), FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB;

CREATE TABLE vendors (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id BIGINT UNSIGNED NOT NULL,
  code VARCHAR(40) NOT NULL, name VARCHAR(200) NOT NULL, tax_no VARCHAR(50) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE (company_id, code), FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB;

CREATE TABLE contractors (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id BIGINT UNSIGNED NOT NULL,
  code VARCHAR(40) NOT NULL, name VARCHAR(200) NOT NULL, tax_no VARCHAR(50) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE (company_id, code), FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB;

CREATE TABLE clients (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id BIGINT UNSIGNED NOT NULL,
  code VARCHAR(40) NOT NULL, name VARCHAR(200) NOT NULL, tax_no VARCHAR(50) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE (company_id, code), FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB;

CREATE TABLE labour_trades (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id BIGINT UNSIGNED NOT NULL,
  code VARCHAR(40) NOT NULL, name VARCHAR(150) NOT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE (company_id, code), FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB;

CREATE TABLE equipment_categories (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id BIGINT UNSIGNED NOT NULL,
  code VARCHAR(40) NOT NULL, name VARCHAR(150) NOT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE (company_id, code), FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB;

CREATE TABLE expense_heads (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id BIGINT UNSIGNED NOT NULL,
  code VARCHAR(40) NOT NULL, name VARCHAR(150) NOT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE (company_id, code), FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB;

CREATE TABLE tax_codes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id BIGINT UNSIGNED NOT NULL,
  code VARCHAR(40) NOT NULL, name VARCHAR(150) NOT NULL, rate DECIMAL(18,4) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE (company_id, code), FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB;

CREATE TABLE master_change_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, company_id BIGINT UNSIGNED NOT NULL,
  entity_type VARCHAR(60) NOT NULL, entity_id BIGINT UNSIGNED NOT NULL,
  actor_id BIGINT UNSIGNED NULL, action VARCHAR(30) NOT NULL,
  before_json JSON NULL, after_json JSON NULL, reason VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (actor_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- FR-04/FR-05: project lifecycle, WBS, schedules and progress
CREATE TABLE project_zones (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  code VARCHAR(40) NOT NULL,
  name VARCHAR(150) NOT NULL,
  zone_type VARCHAR(50) NOT NULL DEFAULT 'custom',
  parent_id BIGINT UNSIGNED NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE (project_id, code),
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (parent_id) REFERENCES project_zones(id)
) ENGINE=InnoDB;

CREATE TABLE work_packages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  zone_id BIGINT UNSIGNED NULL,
  code VARCHAR(40) NOT NULL,
  name VARCHAR(180) NOT NULL,
  baseline_weight DECIMAL(9,6) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE (project_id, code),
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (zone_id) REFERENCES project_zones(id)
) ENGINE=InnoDB;

CREATE TABLE schedule_tasks (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  work_package_id BIGINT UNSIGNED NULL,
  code VARCHAR(40) NOT NULL,
  name VARCHAR(180) NOT NULL,
  owner_user_id BIGINT UNSIGNED NULL,
  priority ENUM('low','normal','high','critical') NOT NULL DEFAULT 'normal',
  task_type ENUM('measurable','non_measurable','milestone') NOT NULL DEFAULT 'measurable',
  planned_start DATE NOT NULL,
  planned_end DATE NOT NULL,
  actual_start DATE NULL,
  actual_end DATE NULL,
  planned_quantity DECIMAL(18,3) NULL,
  completed_quantity DECIMAL(18,3) NOT NULL DEFAULT 0,
  progress_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
  weight DECIMAL(9,6) NOT NULL DEFAULT 0,
  status ENUM('draft','planned','in_progress','blocked','completed','cancelled') NOT NULL DEFAULT 'draft',
  is_milestone TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE (project_id, code),
  CHECK (planned_end >= planned_start),
  CHECK (progress_percent >= 0 AND progress_percent <= 100),
  CHECK (planned_quantity IS NULL OR planned_quantity >= 0),
  CHECK (completed_quantity IS NULL OR completed_quantity >= 0),
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (work_package_id) REFERENCES work_packages(id),
  FOREIGN KEY (owner_user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE schedule_dependencies (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  predecessor_task_id BIGINT UNSIGNED NOT NULL,
  successor_task_id BIGINT UNSIGNED NOT NULL,
  dependency_type ENUM('finish_to_start','start_to_start','finish_to_finish','start_to_finish') NOT NULL DEFAULT 'finish_to_start',
  lag_days SMALLINT NOT NULL DEFAULT 0,
  UNIQUE (project_id, predecessor_task_id, successor_task_id, dependency_type),
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (predecessor_task_id) REFERENCES schedule_tasks(id),
  FOREIGN KEY (successor_task_id) REFERENCES schedule_tasks(id)
) ENGINE=InnoDB;

CREATE TABLE schedule_baselines (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  version_no INT UNSIGNED NOT NULL,
  name VARCHAR(150) NOT NULL,
  change_reason VARCHAR(255) NULL,
  approved_by BIGINT UNSIGNED NULL,
  approved_at DATETIME NULL,
  is_current TINYINT(1) NOT NULL DEFAULT 0,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (project_id, version_no),
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (approved_by) REFERENCES users(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE schedule_baseline_tasks (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  baseline_id BIGINT UNSIGNED NOT NULL,
  task_id BIGINT UNSIGNED NOT NULL,
  planned_start DATE NOT NULL,
  planned_end DATE NOT NULL,
  planned_quantity DECIMAL(18,3) NULL,
  weight DECIMAL(9,6) NOT NULL DEFAULT 0,
  UNIQUE (baseline_id, task_id),
  FOREIGN KEY (baseline_id) REFERENCES schedule_baselines(id),
  FOREIGN KEY (task_id) REFERENCES schedule_tasks(id)
) ENGINE=InnoDB;

CREATE TABLE progress_entries (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  task_id BIGINT UNSIGNED NOT NULL,
  entry_type ENUM('measurable','non_measurable') NOT NULL,
  completed_quantity DECIMAL(18,3) NULL,
  progress_percent DECIMAL(5,2) NULL,
  evidence_url VARCHAR(500) NULL,
  entry_date DATE NOT NULL,
  state ENUM('draft','submitted','approved','rejected') NOT NULL DEFAULT 'draft',
  submitted_by BIGINT UNSIGNED NULL,
  approved_by BIGINT UNSIGNED NULL,
  submitted_at DATETIME NULL,
  approved_at DATETIME NULL,
  rejection_reason VARCHAR(255) NULL,
  CHECK (progress_percent IS NULL OR (progress_percent >= 0 AND progress_percent <= 100)),
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (task_id) REFERENCES schedule_tasks(id),
  FOREIGN KEY (submitted_by) REFERENCES users(id),
  FOREIGN KEY (approved_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE project_change_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  actor_id BIGINT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL,
  before_json JSON NULL,
  after_json JSON NULL,
  reason VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (actor_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- FR-06/FR-07: DPR, measurements and field issues
CREATE TABLE dprs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  site_id BIGINT UNSIGNED NULL,
  work_date DATE NOT NULL,
  shift VARCHAR(30) NOT NULL DEFAULT 'day',
  weather VARCHAR(100) NULL,
  remarks TEXT NULL,
  state ENUM('draft','submitted','approved','returned','cancelled') NOT NULL DEFAULT 'draft',
  submitted_by BIGINT UNSIGNED NULL,
  submitted_at DATETIME NULL,
  reviewed_by BIGINT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  review_comments VARCHAR(500) NULL,
  idempotency_key VARCHAR(100) NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (company_id, project_id, site_id, work_date, shift),
  UNIQUE (company_id, idempotency_key),
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (submitted_by) REFERENCES users(id),
  FOREIGN KEY (reviewed_by) REFERENCES users(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE dpr_labour (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  dpr_id BIGINT UNSIGNED NOT NULL,
  labour_trade_id BIGINT UNSIGNED NULL,
  trade_name VARCHAR(150) NULL,
  headcount INT UNSIGNED NOT NULL DEFAULT 0,
  hours DECIMAL(6,2) NOT NULL DEFAULT 0,
  FOREIGN KEY (dpr_id) REFERENCES dprs(id)
) ENGINE=InnoDB;

CREATE TABLE dpr_equipment (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  dpr_id BIGINT UNSIGNED NOT NULL,
  equipment_category_id BIGINT UNSIGNED NULL,
  equipment_name VARCHAR(150) NULL,
  quantity DECIMAL(10,2) NOT NULL DEFAULT 0,
  hours DECIMAL(6,2) NOT NULL DEFAULT 0,
  FOREIGN KEY (dpr_id) REFERENCES dprs(id)
) ENGINE=InnoDB;

CREATE TABLE dpr_activities (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  dpr_id BIGINT UNSIGNED NOT NULL,
  work_package_id BIGINT UNSIGNED NULL,
  task_id BIGINT UNSIGNED NULL,
  activity_name VARCHAR(180) NOT NULL,
  completed_quantity DECIMAL(18,3) NOT NULL DEFAULT 0,
  unit VARCHAR(30) NULL,
  delay_reason VARCHAR(255) NULL,
  safety_issue TEXT NULL,
  FOREIGN KEY (dpr_id) REFERENCES dprs(id),
  FOREIGN KEY (work_package_id) REFERENCES work_packages(id),
  FOREIGN KEY (task_id) REFERENCES schedule_tasks(id)
) ENGINE=InnoDB;

CREATE TABLE field_evidence (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  entity_type ENUM('dpr','measurement','issue','progress','document') NOT NULL,
  entity_id BIGINT UNSIGNED NOT NULL,
  file_name VARCHAR(255) NOT NULL,
  file_url VARCHAR(500) NOT NULL,
  mime_type VARCHAR(100) NULL,
  file_size BIGINT UNSIGNED NULL,
  captured_at DATETIME NULL,
  uploaded_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (uploaded_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE measurement_books (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  work_package_id BIGINT UNSIGNED NULL,
  task_id BIGINT UNSIGNED NULL,
  boq_item_id BIGINT UNSIGNED NULL,
  line_code VARCHAR(40) NOT NULL,
  description VARCHAR(255) NOT NULL,
  location VARCHAR(255) NULL,
  measurement_date DATE NOT NULL,
  length DECIMAL(18,4) NULL,
  width DECIMAL(18,4) NULL,
  height DECIMAL(18,4) NULL,
  count_value DECIMAL(18,4) NULL,
  manual_quantity DECIMAL(18,3) NULL,
  manual_reason VARCHAR(255) NULL,
  derived_quantity DECIMAL(18,3) NOT NULL DEFAULT 0,
  executed_quantity DECIMAL(18,3) NOT NULL DEFAULT 0,
  certified_quantity DECIMAL(18,3) NOT NULL DEFAULT 0,
  invoiced_quantity DECIMAL(18,3) NOT NULL DEFAULT 0,
  state ENUM('draft','submitted','approved','rejected','revised','cancelled') NOT NULL DEFAULT 'draft',
  parent_measurement_id BIGINT UNSIGNED NULL,
  submitted_by BIGINT UNSIGNED NULL,
  approved_by BIGINT UNSIGNED NULL,
  approved_at DATETIME NULL,
  rejection_reason VARCHAR(255) NULL,
  idempotency_key VARCHAR(100) NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (company_id, idempotency_key),
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (work_package_id) REFERENCES work_packages(id),
  FOREIGN KEY (task_id) REFERENCES schedule_tasks(id),
  FOREIGN KEY (parent_measurement_id) REFERENCES measurement_books(id),
  FOREIGN KEY (submitted_by) REFERENCES users(id),
  FOREIGN KEY (approved_by) REFERENCES users(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE field_issues (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  type ENUM('issue','rfi') NOT NULL DEFAULT 'issue',
  subject VARCHAR(255) NOT NULL,
  category VARCHAR(80) NOT NULL,
  priority ENUM('low','normal','high','critical') NOT NULL DEFAULT 'normal',
  owner_user_id BIGINT UNSIGNED NULL,
  due_date DATE NULL,
  response TEXT NULL,
  closure_evidence VARCHAR(500) NULL,
  state ENUM('open','in_review','resolved','closed','cancelled') NOT NULL DEFAULT 'open',
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (owner_user_id) REFERENCES users(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- FR-08/FR-09: estimates, BOQ, budgets and variation control
CREATE TABLE estimate_versions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  version_no INT UNSIGNED NOT NULL,
  type ENUM('internal','contract') NOT NULL,
  name VARCHAR(150) NOT NULL,
  state ENUM('draft','submitted','approved','revised','cancelled') NOT NULL DEFAULT 'draft',
  rounding_scale TINYINT UNSIGNED NOT NULL DEFAULT 2,
  approved_by BIGINT UNSIGNED NULL,
  approved_at DATETIME NULL,
  change_reason VARCHAR(255) NULL,
  is_current TINYINT(1) NOT NULL DEFAULT 0,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (project_id, type, version_no),
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (approved_by) REFERENCES users(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE boq_lines (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  estimate_version_id BIGINT UNSIGNED NOT NULL,
  section VARCHAR(150) NULL,
  item_code VARCHAR(40) NOT NULL,
  description VARCHAR(255) NOT NULL,
  unit VARCHAR(30) NOT NULL,
  quantity DECIMAL(18,3) NOT NULL DEFAULT 0,
  unit_rate DECIMAL(18,4) NOT NULL DEFAULT 0,
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  cost_code_id BIGINT UNSIGNED NULL,
  work_package_id BIGINT UNSIGNED NULL,
  tax_code_id BIGINT UNSIGNED NULL,
  material_component DECIMAL(18,4) NOT NULL DEFAULT 0,
  labour_component DECIMAL(18,4) NOT NULL DEFAULT 0,
  equipment_component DECIMAL(18,4) NOT NULL DEFAULT 0,
  overhead_component DECIMAL(18,4) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE (estimate_version_id, item_code),
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (estimate_version_id) REFERENCES estimate_versions(id),
  FOREIGN KEY (cost_code_id) REFERENCES cost_codes(id),
  FOREIGN KEY (work_package_id) REFERENCES work_packages(id),
  FOREIGN KEY (tax_code_id) REFERENCES tax_codes(id)
) ENGINE=InnoDB;

CREATE TABLE budget_allocations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  cost_code_id BIGINT UNSIGNED NULL,
  work_package_id BIGINT UNSIGNED NULL,
  original_budget DECIMAL(18,2) NOT NULL DEFAULT 0,
  current_budget DECIMAL(18,2) NOT NULL DEFAULT 0,
  estimated_remaining DECIMAL(18,2) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (cost_code_id) REFERENCES cost_codes(id),
  FOREIGN KEY (work_package_id) REFERENCES work_packages(id),
  UNIQUE (project_id, cost_code_id, work_package_id)
) ENGINE=InnoDB;

CREATE TABLE budget_variations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  variation_no VARCHAR(40) NOT NULL,
  reason VARCHAR(255) NOT NULL,
  cost_impact DECIMAL(18,2) NOT NULL DEFAULT 0,
  contract_value_impact DECIMAL(18,2) NOT NULL DEFAULT 0,
  time_impact_days INT NOT NULL DEFAULT 0,
  quantity_change DECIMAL(18,3) NOT NULL DEFAULT 0,
  rate_change DECIMAL(18,4) NOT NULL DEFAULT 0,
  idempotency_key VARCHAR(100) NULL,
  state ENUM('draft','submitted','approved','rejected','cancelled') NOT NULL DEFAULT 'draft',
  submitted_by BIGINT UNSIGNED NULL,
  approved_by BIGINT UNSIGNED NULL,
  submitted_at DATETIME NULL,
  approved_at DATETIME NULL,
  applied_at DATETIME NULL,
  rejection_reason VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (company_id, variation_no),
  UNIQUE (company_id, idempotency_key),
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (submitted_by) REFERENCES users(id),
  FOREIGN KEY (approved_by) REFERENCES users(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE budget_variation_allocations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  variation_id BIGINT UNSIGNED NOT NULL,
  budget_allocation_id BIGINT UNSIGNED NOT NULL,
  cost_impact DECIMAL(18,2) NOT NULL,
  UNIQUE (variation_id, budget_allocation_id),
  FOREIGN KEY (variation_id) REFERENCES budget_variations(id),
  FOREIGN KEY (budget_allocation_id) REFERENCES budget_allocations(id)
) ENGINE=InnoDB;

CREATE TABLE purchase_orders (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  po_number VARCHAR(40) NOT NULL,
  vendor_id BIGINT UNSIGNED NULL,
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  actual_recognized DECIMAL(18,2) NOT NULL DEFAULT 0,
  state ENUM('draft','submitted','approved','ordered','part_received','received','cancelled','closed') NOT NULL DEFAULT 'draft',
  idempotency_key VARCHAR(100) NULL,
  created_by BIGINT UNSIGNED NULL,
  approved_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (company_id, po_number),
  UNIQUE (company_id, idempotency_key),
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (vendor_id) REFERENCES vendors(id),
  FOREIGN KEY (created_by) REFERENCES users(id),
  FOREIGN KEY (approved_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- FR-10/FR-11: procurement-to-pay and controlled inventory ledger
CREATE TABLE material_requisitions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL, project_id BIGINT UNSIGNED NOT NULL,
  store_id BIGINT UNSIGNED NULL, requisition_no VARCHAR(40) NOT NULL,
  state ENUM('draft','submitted','approved','rejected','cancelled','ordered','closed') NOT NULL DEFAULT 'draft',
  idempotency_key VARCHAR(100) NULL, created_by BIGINT UNSIGNED NULL,
  approved_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (company_id,requisition_no), UNIQUE (company_id,idempotency_key),
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (project_id) REFERENCES projects(id)
) ENGINE=InnoDB;

CREATE TABLE mr_lines (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  mr_id BIGINT UNSIGNED NOT NULL, material_id BIGINT UNSIGNED NOT NULL,
  work_package_id BIGINT UNSIGNED NULL, qty DECIMAL(18,3) NOT NULL,
  FOREIGN KEY (mr_id) REFERENCES material_requisitions(id), FOREIGN KEY (material_id) REFERENCES materials(id)
) ENGINE=InnoDB;

CREATE TABLE rfqs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL, project_id BIGINT UNSIGNED NOT NULL,
  mr_id BIGINT UNSIGNED NULL, rfq_number VARCHAR(40) NOT NULL,
  state ENUM('draft','sent','closed','cancelled') NOT NULL DEFAULT 'draft',
  idempotency_key VARCHAR(100) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (company_id,rfq_number), UNIQUE (company_id,idempotency_key),
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (project_id) REFERENCES projects(id), FOREIGN KEY (mr_id) REFERENCES material_requisitions(id)
) ENGINE=InnoDB;

CREATE TABLE quotation_lines (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rfq_id BIGINT UNSIGNED NOT NULL, vendor_id BIGINT UNSIGNED NOT NULL,
  material_id BIGINT UNSIGNED NOT NULL, qty DECIMAL(18,3) NOT NULL,
  unit_rate DECIMAL(18,4) NOT NULL, discount DECIMAL(18,2) NOT NULL DEFAULT 0,
  tax_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  is_selected TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (rfq_id) REFERENCES rfqs(id), FOREIGN KEY (vendor_id) REFERENCES vendors(id), FOREIGN KEY (material_id) REFERENCES materials(id)
) ENGINE=InnoDB;

CREATE TABLE po_lines (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  po_id BIGINT UNSIGNED NOT NULL, material_id BIGINT UNSIGNED NOT NULL,
  work_package_id BIGINT UNSIGNED NULL, qty DECIMAL(18,3) NOT NULL,
  received_qty DECIMAL(18,3) NOT NULL DEFAULT 0, invoiced_qty DECIMAL(18,3) NOT NULL DEFAULT 0,
  unit_rate DECIMAL(18,4) NOT NULL, discount DECIMAL(18,2) NOT NULL DEFAULT 0,
  tax_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  FOREIGN KEY (po_id) REFERENCES purchase_orders(id), FOREIGN KEY (material_id) REFERENCES materials(id)
) ENGINE=InnoDB;

CREATE TABLE grns (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL, project_id BIGINT UNSIGNED NOT NULL,
  po_id BIGINT UNSIGNED NOT NULL, store_id BIGINT UNSIGNED NOT NULL,
  grn_number VARCHAR(40) NOT NULL, receipt_date DATE NOT NULL,
  state ENUM('draft','submitted','accepted','rejected','cancelled') NOT NULL DEFAULT 'draft',
  idempotency_key VARCHAR(100) NULL, created_by BIGINT UNSIGNED NULL,
  accepted_by BIGINT UNSIGNED NULL, accepted_at DATETIME NULL,
  UNIQUE (company_id,grn_number), UNIQUE (company_id,idempotency_key),
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (po_id) REFERENCES purchase_orders(id), FOREIGN KEY (store_id) REFERENCES stores(id)
) ENGINE=InnoDB;

CREATE TABLE grn_lines (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  grn_id BIGINT UNSIGNED NOT NULL, po_line_id BIGINT UNSIGNED NOT NULL,
  accepted_qty DECIMAL(18,3) NOT NULL DEFAULT 0, rejected_qty DECIMAL(18,3) NOT NULL DEFAULT 0,
  unit_cost DECIMAL(18,4) NOT NULL,
  FOREIGN KEY (grn_id) REFERENCES grns(id), FOREIGN KEY (po_line_id) REFERENCES po_lines(id)
) ENGINE=InnoDB;

CREATE TABLE rejected_stock (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL, project_id BIGINT UNSIGNED NOT NULL,
  grn_id BIGINT UNSIGNED NOT NULL, material_id BIGINT UNSIGNED NOT NULL,
  qty DECIMAL(18,3) NOT NULL, disposition ENUM('quarantine','returned','disposed') NOT NULL DEFAULT 'quarantine',
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (grn_id) REFERENCES grns(id), FOREIGN KEY (material_id) REFERENCES materials(id)
) ENGINE=InnoDB;

CREATE TABLE vendor_invoices (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL, project_id BIGINT UNSIGNED NOT NULL,
  vendor_id BIGINT UNSIGNED NOT NULL, po_id BIGINT UNSIGNED NULL,
  invoice_number VARCHAR(80) NOT NULL, invoice_date DATE NOT NULL,
  amount DECIMAL(18,2) NOT NULL, state ENUM('draft','verified','approved','paid','cancelled') NOT NULL DEFAULT 'draft',
  idempotency_key VARCHAR(100) NULL,
  UNIQUE (company_id,vendor_id,invoice_number), UNIQUE (company_id,idempotency_key),
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (vendor_id) REFERENCES vendors(id), FOREIGN KEY (po_id) REFERENCES purchase_orders(id)
) ENGINE=InnoDB;

CREATE TABLE invoice_lines (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_id BIGINT UNSIGNED NOT NULL, po_line_id BIGINT UNSIGNED NULL,
  material_id BIGINT UNSIGNED NULL, qty DECIMAL(18,3) NOT NULL,
  unit_rate DECIMAL(18,4) NOT NULL, tax_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  discrepancy_status ENUM('matched','quantity','rate','other') NOT NULL DEFAULT 'matched',
  FOREIGN KEY (invoice_id) REFERENCES vendor_invoices(id), FOREIGN KEY (po_line_id) REFERENCES po_lines(id)
) ENGINE=InnoDB;

CREATE TABLE stock_transfers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL, project_id BIGINT UNSIGNED NOT NULL,
  transfer_number VARCHAR(40) NOT NULL, from_store_id BIGINT UNSIGNED NOT NULL,
  to_store_id BIGINT UNSIGNED NOT NULL, material_id BIGINT UNSIGNED NOT NULL,
  dispatched_qty DECIMAL(18,3) NOT NULL, received_qty DECIMAL(18,3) NOT NULL DEFAULT 0,
  state ENUM('draft','dispatched','in_transit','received','difference','closed','cancelled') NOT NULL DEFAULT 'draft',
  idempotency_key VARCHAR(100) NULL, dispatched_at DATETIME NULL, received_at DATETIME NULL,
  UNIQUE (company_id,transfer_number), UNIQUE (company_id,idempotency_key),
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (from_store_id) REFERENCES stores(id), FOREIGN KEY (to_store_id) REFERENCES stores(id),
  FOREIGN KEY (material_id) REFERENCES materials(id)
) ENGINE=InnoDB;

CREATE TABLE stock_reversals (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL, project_id BIGINT UNSIGNED NOT NULL,
  original_movement_id BIGINT UNSIGNED NOT NULL, reversal_movement_id BIGINT UNSIGNED NULL,
  reason VARCHAR(255) NOT NULL, idempotency_key VARCHAR(100) NULL,
  created_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (company_id,idempotency_key),
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (original_movement_id) REFERENCES stock_movements(id), FOREIGN KEY (reversal_movement_id) REFERENCES stock_movements(id)
) ENGINE=InnoDB;

-- FR-12/13/14: labour, attendance, equipment and subcontractors
CREATE TABLE workers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  worker_code VARCHAR(40) NOT NULL,
  name VARCHAR(150) NOT NULL,
  trade_id BIGINT UNSIGNED NULL,
  contractor_id BIGINT UNSIGNED NULL,
  contact_masked VARCHAR(30) NULL,
  rate_type ENUM('daily','hourly','piece') NOT NULL DEFAULT 'daily',
  rate DECIMAL(18,4) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE (company_id, worker_code),
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (trade_id) REFERENCES labour_trades(id),
  FOREIGN KEY (contractor_id) REFERENCES contractors(id)
) ENGINE=InnoDB;

CREATE TABLE attendance_sheets (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  work_date DATE NOT NULL,
  shift VARCHAR(30) NOT NULL DEFAULT 'day',
  state ENUM('draft','submitted','approved','paid','cancelled') NOT NULL DEFAULT 'draft',
  submitted_by BIGINT UNSIGNED NULL,
  idempotency_key VARCHAR(100) NULL,
  approved_by BIGINT UNSIGNED NULL,
  approved_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (company_id, project_id, work_date, shift),
  UNIQUE (company_id, idempotency_key),
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (project_id) REFERENCES projects(id)
) ENGINE=InnoDB;

CREATE TABLE attendance_lines (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sheet_id BIGINT UNSIGNED NOT NULL,
  worker_id BIGINT UNSIGNED NOT NULL,
  work_package_id BIGINT UNSIGNED NULL,
  status ENUM('present','absent','half_day') NOT NULL DEFAULT 'present',
  regular_hours DECIMAL(6,2) NOT NULL DEFAULT 0,
  overtime_hours DECIMAL(6,2) NOT NULL DEFAULT 0,
  approved_overtime_hours DECIMAL(6,2) NOT NULL DEFAULT 0,
  piece_quantity DECIMAL(18,3) NOT NULL DEFAULT 0,
  FOREIGN KEY (sheet_id) REFERENCES attendance_sheets(id), FOREIGN KEY (worker_id) REFERENCES workers(id), FOREIGN KEY (work_package_id) REFERENCES work_packages(id)
) ENGINE=InnoDB;

CREATE TABLE wage_bills (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  attendance_sheet_id BIGINT UNSIGNED NOT NULL,
  gross_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  advance DECIMAL(18,2) NOT NULL DEFAULT 0,
  deduction DECIMAL(18,2) NOT NULL DEFAULT 0,
  net_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  state ENUM('draft','verified','approved','paid','cancelled') NOT NULL DEFAULT 'draft',
  idempotency_key VARCHAR(100) NULL,
  approved_by BIGINT UNSIGNED NULL,
  approved_at DATETIME NULL,
  UNIQUE (company_id, attendance_sheet_id), UNIQUE (company_id, idempotency_key),
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (project_id) REFERENCES projects(id), FOREIGN KEY (attendance_sheet_id) REFERENCES attendance_sheets(id)
) ENGINE=InnoDB;

CREATE TABLE equipment (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  equipment_code VARCHAR(40) NOT NULL,
  name VARCHAR(150) NOT NULL,
  category_id BIGINT UNSIGNED NULL,
  ownership ENUM('owned','rented') NOT NULL DEFAULT 'owned',
  supplier_id BIGINT UNSIGNED NULL,
  meter_reading DECIMAL(18,3) NOT NULL DEFAULT 0,
  rental_rate DECIMAL(18,4) NOT NULL DEFAULT 0,
  rental_unit ENUM('hour','day','month') NOT NULL DEFAULT 'day',
  service_due DATE NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE (company_id, equipment_code),
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (category_id) REFERENCES equipment_categories(id)
) ENGINE=InnoDB;

CREATE TABLE equipment_allocations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  equipment_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  site_id BIGINT UNSIGNED NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  usage_hours DECIMAL(10,2) NOT NULL DEFAULT 0,
  operator_user_id BIGINT UNSIGNED NULL,
  exception_reason VARCHAR(255) NULL,
  state ENUM('planned','active','completed','cancelled') NOT NULL DEFAULT 'planned',
  idempotency_key VARCHAR(100) NULL,
  UNIQUE (company_id, idempotency_key),
  CHECK (end_date >= start_date),
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (equipment_id) REFERENCES equipment(id),
  FOREIGN KEY (project_id) REFERENCES projects(id), FOREIGN KEY (operator_user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE equipment_expenses (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    project_id BIGINT UNSIGNED NOT NULL,
    equipment_id BIGINT UNSIGNED NOT NULL,
    `type` ENUM('rental','fuel','maintenance','usage') NOT NULL,
    amount DECIMAL(18,2) NOT NULL,
    expense_date DATE NOT NULL,
    idempotency_key VARCHAR(100) NULL,
    cost_posted TINYINT(1) NOT NULL DEFAULT 0,

    UNIQUE (company_id, idempotency_key),

    FOREIGN KEY (company_id)
        REFERENCES companies(id),

    FOREIGN KEY (project_id)
        REFERENCES projects(id),

    FOREIGN KEY (equipment_id)
        REFERENCES equipment(id)
) ENGINE=InnoDB;

CREATE TABLE work_orders (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  contractor_id BIGINT UNSIGNED NOT NULL,
  work_order_no VARCHAR(40) NOT NULL,
  scope_text TEXT NOT NULL,
  start_date DATE NULL,
  end_date DATE NULL,
  contract_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  retention_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
  advance_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  commercial_terms TEXT NULL,
  state ENUM('draft','submitted','approved','active','completed','cancelled','closed') NOT NULL DEFAULT 'draft',
  idempotency_key VARCHAR(100) NULL,
  approved_by BIGINT UNSIGNED NULL,
  approved_at DATETIME NULL,
  UNIQUE (company_id, work_order_no), UNIQUE (company_id, idempotency_key),
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (contractor_id) REFERENCES contractors(id), FOREIGN KEY (approved_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE work_order_lines (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  work_order_id BIGINT UNSIGNED NOT NULL,
  boq_line_id BIGINT UNSIGNED NULL,
  description VARCHAR(255) NOT NULL,
  quantity DECIMAL(18,3) NOT NULL,
  unit_rate DECIMAL(18,4) NOT NULL,
  amount DECIMAL(18,2) NOT NULL,
  FOREIGN KEY (work_order_id) REFERENCES work_orders(id), FOREIGN KEY (boq_line_id) REFERENCES boq_lines(id)
) ENGINE=InnoDB;

-- FR-15/16/17: contractor bills, client billing and project finance
CREATE TABLE ra_bills (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  work_order_id BIGINT UNSIGNED NULL,
  bill_no VARCHAR(40) NOT NULL,
  bill_type ENUM('running','final','credit') NOT NULL DEFAULT 'running',
  bill_period_start DATE NULL,
  bill_period_end DATE NULL,
  cumulative_certified DECIMAL(18,2) NOT NULL DEFAULT 0,
  previous_certified DECIMAL(18,2) NOT NULL DEFAULT 0,
  current_period_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  tax_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  retention_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  advance_recovery DECIMAL(18,2) NOT NULL DEFAULT 0,
  deductions DECIMAL(18,2) NOT NULL DEFAULT 0,
  net_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  paid_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  balance_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  state ENUM('draft','submitted','engineer_certified','accounts_verified','approved','posted','partial_paid','paid','cancelled','reversed') NOT NULL DEFAULT 'draft',
  idempotency_key VARCHAR(100) NULL,
  submitted_by BIGINT UNSIGNED NULL,
  certified_by BIGINT UNSIGNED NULL,
  verified_by BIGINT UNSIGNED NULL,
  approved_by BIGINT UNSIGNED NULL,
  posted_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (company_id,bill_no), UNIQUE (company_id,idempotency_key),
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (work_order_id) REFERENCES work_orders(id)
) ENGINE=InnoDB;

CREATE TABLE ra_bill_lines (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ra_bill_id BIGINT UNSIGNED NOT NULL,
  measurement_id BIGINT UNSIGNED NULL,
  boq_line_id BIGINT UNSIGNED NULL,
  description VARCHAR(255) NOT NULL,
  certified_quantity DECIMAL(18,3) NOT NULL DEFAULT 0,
  unit_rate DECIMAL(18,4) NOT NULL DEFAULT 0,
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  FOREIGN KEY (ra_bill_id) REFERENCES ra_bills(id), FOREIGN KEY (measurement_id) REFERENCES measurement_books(id), FOREIGN KEY (boq_line_id) REFERENCES boq_lines(id)
) ENGINE=InnoDB;

CREATE TABLE client_invoices (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  client_id BIGINT UNSIGNED NOT NULL,
  invoice_no VARCHAR(40) NOT NULL,
  invoice_type ENUM('regular','milestone','variation','credit') NOT NULL DEFAULT 'regular',
  invoice_date DATE NOT NULL,
  due_date DATE NULL,
  billing_period_start DATE NULL,
  billing_period_end DATE NULL,
  subtotal DECIMAL(18,2) NOT NULL DEFAULT 0,
  tax_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  discount DECIMAL(18,2) NOT NULL DEFAULT 0,
  deductions DECIMAL(18,2) NOT NULL DEFAULT 0,
  net_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  received_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  balance_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  state ENUM('draft','submitted','approved','posted','partial_paid','paid','cancelled','reversed') NOT NULL DEFAULT 'draft',
  idempotency_key VARCHAR(100) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (company_id,invoice_no), UNIQUE (company_id,idempotency_key),
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (project_id) REFERENCES projects(id), FOREIGN KEY (client_id) REFERENCES clients(id)
) ENGINE=InnoDB;

CREATE TABLE invoice_receipts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  invoice_id BIGINT UNSIGNED NOT NULL,
  receipt_no VARCHAR(40) NOT NULL,
  received_amount DECIMAL(18,2) NOT NULL,
  received_date DATE NOT NULL,
  method VARCHAR(30) NULL,
  reference VARCHAR(100) NULL,
  idempotency_key VARCHAR(100) NULL,
  reversed_at DATETIME NULL,
  UNIQUE (company_id,receipt_no), UNIQUE (company_id,idempotency_key),
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (project_id) REFERENCES projects(id), FOREIGN KEY (invoice_id) REFERENCES client_invoices(id)
) ENGINE=InnoDB;

CREATE TABLE financial_adjustments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  source_type ENUM('ra_bill','client_invoice','receipt','payment','cost_entry') NOT NULL,
  source_id BIGINT UNSIGNED NOT NULL,
  adjustment_type ENUM('credit','reversal','retention_release','advance_settlement','deduction') NOT NULL,
  amount DECIMAL(18,2) NOT NULL,
  reason VARCHAR(255) NOT NULL,
  state ENUM('draft','approved','posted','cancelled') NOT NULL DEFAULT 'draft',
  idempotency_key VARCHAR(100) NULL,
  created_by BIGINT UNSIGNED NULL,
  approved_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (company_id,idempotency_key),
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (project_id) REFERENCES projects(id)
) ENGINE=InnoDB;

CREATE TABLE project_expenses (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  cost_code_id BIGINT UNSIGNED NULL,
  expense_category VARCHAR(100) NOT NULL,
  counterparty VARCHAR(200) NULL,
  reference VARCHAR(100) NULL,
  expense_date DATE NOT NULL,
  payment_method VARCHAR(30) NULL,
  amount DECIMAL(18,2) NOT NULL,
  attachment_url VARCHAR(500) NULL,
  state ENUM('draft','submitted','approved','posted','cancelled','reversed') NOT NULL DEFAULT 'draft',
  idempotency_key VARCHAR(100) NULL,
  created_by BIGINT UNSIGNED NULL,
  posted_at DATETIME NULL,
  UNIQUE (company_id,idempotency_key),
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (project_id) REFERENCES projects(id), FOREIGN KEY (cost_code_id) REFERENCES cost_codes(id)
) ENGINE=InnoDB;

-- FR-18/19/20: quality, safety, documents and notifications
CREATE TABLE inspection_templates (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  work_type VARCHAR(100) NOT NULL,
  name VARCHAR(150) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (company_id) REFERENCES companies(id)
) ENGINE=InnoDB;

CREATE TABLE inspection_template_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  template_id BIGINT UNSIGNED NOT NULL,
  item_text VARCHAR(255) NOT NULL,
  required_evidence TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (template_id) REFERENCES inspection_templates(id)
) ENGINE=InnoDB;

CREATE TABLE inspections (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  work_package_id BIGINT UNSIGNED NULL,
  template_id BIGINT UNSIGNED NULL,
  location VARCHAR(255) NULL,
  inspection_date DATE NOT NULL,
  inspector_user_id BIGINT UNSIGNED NULL,
  outcome ENUM('draft','passed','failed','approved','cancelled') NOT NULL DEFAULT 'draft',
  remarks TEXT NULL,
  idempotency_key VARCHAR(100) NULL,
  submitted_by BIGINT UNSIGNED NULL,
  approved_by BIGINT UNSIGNED NULL,
  approved_at DATETIME NULL,
  UNIQUE (company_id,idempotency_key),
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (project_id) REFERENCES projects(id),
  FOREIGN KEY (work_package_id) REFERENCES work_packages(id), FOREIGN KEY (template_id) REFERENCES inspection_templates(id)
) ENGINE=InnoDB;

CREATE TABLE inspection_results (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  inspection_id BIGINT UNSIGNED NOT NULL,
  template_item_id BIGINT UNSIGNED NULL,
  item_text VARCHAR(255) NOT NULL,
  result ENUM('pass','fail','na') NOT NULL,
  remarks TEXT NULL,
  FOREIGN KEY (inspection_id) REFERENCES inspections(id)
) ENGINE=InnoDB;

CREATE TABLE defects (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  inspection_id BIGINT UNSIGNED NULL,
  title VARCHAR(255) NOT NULL,
  severity ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
  owner_user_id BIGINT UNSIGNED NULL,
  deadline DATE NULL,
  state ENUM('open','in_rectification','reinspection','closed','cancelled') NOT NULL DEFAULT 'open',
  rectification_notes TEXT NULL,
  reinspection_notes TEXT NULL,
  closed_at DATETIME NULL,
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (project_id) REFERENCES projects(id), FOREIGN KEY (inspection_id) REFERENCES inspections(id), FOREIGN KEY (owner_user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE safety_observations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  type ENUM('observation','incident','checklist') NOT NULL,
  subject VARCHAR(255) NOT NULL,
  details TEXT NULL,
  severity ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
  is_sensitive TINYINT(1) NOT NULL DEFAULT 0,
  owner_user_id BIGINT UNSIGNED NULL,
  state ENUM('open','in_progress','resolved','closed','cancelled') NOT NULL DEFAULT 'open',
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (project_id) REFERENCES projects(id), FOREIGN KEY (owner_user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE project_documents (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NULL,
  work_package_id BIGINT UNSIGNED NULL,
  category VARCHAR(100) NOT NULL,
  title VARCHAR(255) NOT NULL,
  revision VARCHAR(40) NOT NULL DEFAULT '1',
  parent_document_id BIGINT UNSIGNED NULL,
  current_version TINYINT(1) NOT NULL DEFAULT 1,
  superseded TINYINT(1) NOT NULL DEFAULT 0,
  access_scope ENUM('company','project','role','contractor') NOT NULL DEFAULT 'project',
  file_name VARCHAR(255) NOT NULL,
  file_url VARCHAR(500) NOT NULL,
  mime_type VARCHAR(100) NULL,
  file_size BIGINT UNSIGNED NULL,
  uploaded_by BIGINT UNSIGNED NULL,
  document_date DATE NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (project_id) REFERENCES projects(id), FOREIGN KEY (work_package_id) REFERENCES work_packages(id), FOREIGN KEY (parent_document_id) REFERENCES project_documents(id)
) ENGINE=InnoDB;

CREATE TABLE document_download_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  document_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  granted TINYINT(1) NOT NULL,
  reason VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (document_id) REFERENCES project_documents(id), FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  project_id BIGINT UNSIGNED NULL,
  type VARCHAR(60) NOT NULL,
  title VARCHAR(255) NOT NULL,
  message VARCHAR(500) NOT NULL,
  action_url VARCHAR(500) NULL,
  source_type VARCHAR(60) NULL,
  source_id BIGINT UNSIGNED NULL,
  dedup_key VARCHAR(150) NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  email_requested TINYINT(1) NOT NULL DEFAULT 0,
  delivery_state ENUM('pending','sent','failed','cancelled') NOT NULL DEFAULT 'pending',
  retry_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  failure_reason VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (company_id,dedup_key),
  FOREIGN KEY (company_id) REFERENCES companies(id), FOREIGN KEY (user_id) REFERENCES users(id), FOREIGN KEY (project_id) REFERENCES projects(id)
) ENGINE=InnoDB;

-- FR-21: report exports and audit
CREATE TABLE report_export_jobs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  requested_by BIGINT UNSIGNED NOT NULL,
  report_type VARCHAR(100) NOT NULL,
  format ENUM('xlsx','csv','pdf') NOT NULL,
  filters_json JSON NULL,
  state ENUM('queued','running','completed','failed','expired') NOT NULL DEFAULT 'queued',
  file_name VARCHAR(255) NULL,
  file_url VARCHAR(500) NULL,
  expires_at DATETIME NULL,
  error_message VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at DATETIME NULL,
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (requested_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE report_access_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  report_type VARCHAR(100) NOT NULL,
  filters_json JSON NULL,
  action ENUM('view','excel','pdf','download') NOT NULL,
  authorized TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (company_id) REFERENCES companies(id),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- Seed each permission needed by the RBAC middleware.
INSERT IGNORE INTO permissions (module, action) VALUES
('projects','create'), ('projects','view'), ('projects','update'), ('projects','cancel'),
('dashboard','view'), ('dpr','create'), ('dpr','view'), ('dpr','submit'), ('dpr','approve'),
('procurement','create'), ('procurement','view'), ('procurement','submit'), ('procurement','approve'),
('inventory','view'), ('inventory','post'), ('inventory','update'),
('finance','create'), ('finance','view'), ('finance','post'), ('billing','approve'),
('approvals','submit'), ('approvals','approve'), ('approvals','reject'), ('approvals','post'),
('reports','view'), ('reports','export'), ('quality','create'), ('quality','view'), ('quality','approve'), ('documents','create'), ('documents','view'), ('documents','update');

-- Assign baseline role permissions by role name. Platform and company roles receive the full baseline;
-- project/team roles receive scoped project permissions; Contractor/Client receives read-only own-record access.
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name IN ('Platform Super Admin','Company Admin / Owner');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name='Project Manager' AND (
 p.module IN ('projects','dashboard','dpr','procurement','inventory','reports','quality','documents')
);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name='Site Engineer / Supervisor'
AND ((p.module='dpr' AND p.action IN ('create','view','submit'))
 OR (p.module='quality' AND p.action IN ('create','view'))
 OR (p.module='documents' AND p.action='view'));

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name='Purchase Manager'
AND p.module='procurement';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name='Storekeeper'
AND p.module='inventory';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name='Accountant'
AND p.module IN ('finance','reports','billing');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name='Quality / Safety Officer'
AND p.module IN ('quality','documents','reports');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name='Contractor / Client'
AND p.action='view';
