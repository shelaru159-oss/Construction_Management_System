import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { openDatabase } from './db.js';

function passwordHash(password) {
  const salt = crypto.randomBytes(16).toString('hex');
  const hash = crypto.scryptSync(password, salt, 64).toString('hex');
  return `scrypt:${salt}:${hash}`;
}

fs.mkdirSync(path.dirname(process.env.DB_FILE || 'data/buildtrack.sqlite'), { recursive: true });
const db = openDatabase();
const count = db.prepare('SELECT COUNT(*) AS count FROM users').get().count;
if (!count) {
  db.prepare('INSERT INTO users(company_id,name,email,password_hash,role) VALUES(?,?,?,?,?)')
    .run(1, 'System Administrator', 'admin@buildtrack.local', passwordHash('Admin@123'), 'Company Admin / Owner');
  db.prepare('INSERT INTO projects(company_id,code,name,client,client_phone,address,budget,status) VALUES(?,?,?,?,?,?,?,?)')
    .run(1, 'PRJ-DEMO-001', 'Riverside Tower', 'Demo Client', '+91 98765 43210', 'Pune, Maharashtra', 1200000, 'planned');
  const project = db.prepare('SELECT id FROM projects WHERE code=?').get('PRJ-DEMO-001');
  db.prepare('INSERT INTO notifications(company_id,user_id,project_id,title,message,action_url) VALUES(?,?,?,?,?,?)')
    .run(1, 1, project.id, 'Welcome', 'Seed project and demo approval data are ready.', '/api/v1/projects');
  const approvalCount = db.prepare('SELECT COUNT(*) AS count FROM approvals').get().count;
  if (!approvalCount) {
    db.prepare('INSERT INTO approvals(company_id,project_id,document_type,document_title,amount,state,submitted_by) VALUES(1,?,?,?,?,?,?)')
      .run(project.id, 'purchase_order', 'PO-PRJ-DEMO-001', 275000, 'submitted', 1);
  }
} else {
  const existingProject = db.prepare('SELECT id FROM projects WHERE code=?').get('PRJ-DEMO-001');
  if (existingProject) {
    const approvalCount = db.prepare('SELECT COUNT(*) AS count FROM approvals').get().count;
    if (!approvalCount) {
      db.prepare('INSERT INTO approvals(company_id,project_id,document_type,document_title,amount,state,submitted_by) VALUES(1,?,?,?,?,?,?)')
        .run(existingProject.id, 'purchase_order', 'PO-PRJ-DEMO-001', 275000, 'submitted', 1);
    }
  }
}
const roleNames = ['Platform Super Admin','Company Admin / Owner','Project Manager','Site Engineer / Supervisor','Purchase Manager','Storekeeper','Accountant','Quality / Safety Officer','Contractor / Client'];
for (const name of roleNames) {
  db.prepare('INSERT OR IGNORE INTO roles(company_id,name) VALUES(1,?)').run(name);
}
const permissionRows = [
  ['projects','create'],['projects','view'],['projects','update'],['projects','cancel'],
  ['approvals','view'],['approvals','submit'],['approvals','approve'],['approvals','reject'],['approvals','post'],
  ['inventory','view'],['inventory','post'],['finance','view'],['finance','create'],['finance','post'],
  ['quality','create'],['quality','approve'],['quality','view'],['reports','view'],['reports','export'],
];
for (const [module, action] of permissionRows) {
  db.prepare('INSERT OR IGNORE INTO permissions(module,action) VALUES(?,?)').run(module, action);
}
const rolePermissionMap = {
  'Platform Super Admin': permissionRows,
  'Company Admin / Owner': permissionRows,
  'Project Manager': [['projects','create'],['projects','view'],['projects','update'],['projects','cancel'],['approvals','view'],['approvals','submit'],['approvals','approve'],['inventory','view'],['inventory','post'],['finance','view'],['finance','create'],['quality','view'],['quality','create'],['reports','view']],
  'Site Engineer / Supervisor': [['projects','view'],['approvals','view'],['approvals','submit'],['quality','create'],['quality','view'],['inventory','view']],
  'Purchase Manager': [['projects','view'],['approvals','view'],['approvals','submit'],['inventory','view'],['finance','view']],
  'Storekeeper': [['projects','view'],['inventory','view'],['inventory','post']],
  'Accountant': [['projects','view'],['approvals','view'],['approvals','approve'],['approvals','post'],['finance','view'],['finance','create'],['finance','post'],['reports','view']],
  'Quality / Safety Officer': [['projects','view'],['quality','view'],['quality','create'],['quality','approve']],
  'Contractor / Client': [['projects','view'],['approvals','view']],
};
for (const [roleName, grants] of Object.entries(rolePermissionMap)) {
  const role = db.prepare('SELECT id FROM roles WHERE company_id=1 AND name=?').get(roleName);
  for (const [module, action] of grants) {
    const permission = db.prepare('SELECT id FROM permissions WHERE module=? AND action=?').get(module, action);
    if (role && permission) db.prepare('INSERT OR IGNORE INTO role_permissions(role_id,permission_id) VALUES(?,?)').run(role.id, permission.id);
  }
}
const seedAdmin = db.prepare('SELECT id FROM users WHERE email=?').get('admin@buildtrack.local');
const seedProject = db.prepare('SELECT id FROM projects WHERE code=?').get('PRJ-DEMO-001');
if (seedAdmin && seedProject) {
  db.prepare('INSERT OR IGNORE INTO project_members(company_id,project_id,user_id,role) VALUES(1,?,?,?)')
    .run(seedProject.id, seedAdmin.id, 'Company Admin / Owner');
}
const matrixCount = db.prepare('SELECT COUNT(*) AS count FROM approval_matrices').get().count;
if (!matrixCount) {
  db.prepare('INSERT INTO approval_matrices(company_id,document_type,project_id,min_amount,max_amount,approver_role,sequence_no,is_active) VALUES(1,?,?,?,?,?,?,1)')
    .run('purchase_order', seedProject?.id || null, 0, null, 'Company Admin / Owner', 1);
}
const requester = db.prepare('SELECT id FROM users WHERE email=?').get('requester@buildtrack.local');
let requesterId = requester?.id;
if (!requesterId) {
  const result = db.prepare('INSERT INTO users(company_id,name,email,password_hash,role) VALUES(1,?,?,?,?)')
    .run('Demo Requester', 'requester@buildtrack.local', passwordHash('Requester@123'), 'Project Manager');
  requesterId = Number(result.lastInsertRowid);
}
if (seedProject && seedAdmin && requesterId) {
  db.prepare('INSERT OR IGNORE INTO project_members(company_id,project_id,user_id,role) VALUES(1,?,?,?)').run(seedProject.id, requesterId, 'Project Manager');
}
if (requesterId) {
  db.prepare('UPDATE approvals SET submitted_by=? WHERE document_type=? AND document_title=? AND state=?')
    .run(requesterId, 'purchase_order', 'PO-PRJ-DEMO-001', 'submitted');
}
db.prepare("INSERT OR IGNORE INTO companies(id,name,legal_name,code,status) VALUES(1,?,?,?,?)")
  .run('BuildTrack Demo Company', 'BuildTrack Demo Company', 'BUILTRACK', 'active');
db.prepare('INSERT OR IGNORE INTO users(company_id,name,email,password_hash,role) VALUES(?,?,?,?,?)')
  .run(1, 'Platform Super Admin', 'platform@buildtrack.local', passwordHash('Platform@123'), 'Platform Super Admin');
console.log('Seed completed');
db.close();

// Project Manager permissions are also defined consistently at API startup.
