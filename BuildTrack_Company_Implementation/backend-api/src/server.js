import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import express from 'express';
import cors from 'cors';
import { openDatabase } from './db.js';
import { migrations } from './migrations.js';

const port = Number(process.env.PORT || 3001);
const jwtSecret = process.env.JWT_SECRET || '';
if (jwtSecret.length < 32 && process.env.NODE_ENV !== 'test') {
  throw new Error('JWT_SECRET must be set to a random value of at least 32 characters');
}
const allowedOrigins = (process.env.CORS_ORIGINS || 'http://localhost:5173,http://127.0.0.1:5173').split(',').map(v => v.trim()).filter(Boolean);
const dbFile = process.env.DB_FILE || path.resolve('data/buildtrack.sqlite');
fs.mkdirSync(path.dirname(dbFile), { recursive: true });
const db = openDatabase(dbFile);
db.exec(migrations);
db.prepare("INSERT OR IGNORE INTO companies(id,name,legal_name,code,status) VALUES(1,?,?,?,?)")
  .run('BuildTrack Demo Company', 'BuildTrack Demo Company', 'BUILTRACK', 'active');

const roleNames = ['Platform Super Admin','Company Admin / Owner','Project Manager','Site Engineer / Supervisor','Purchase Manager','Storekeeper','Accountant','Quality / Safety Officer','Contractor / Client'];
for (const roleName of roleNames) db.prepare('INSERT OR IGNORE INTO roles(company_id,name) VALUES(1,?)').run(roleName);
const permissionRows = [
  ['projects','create'],['projects','view'],['projects','update'],['projects','cancel'],
  ['approvals','view'],['approvals','submit'],['approvals','approve'],['approvals','reject'],['approvals','post'],
  ['inventory','view'],['inventory','post'],['finance','view'],['finance','create'],['finance','post'],
  ['quality','create'],['quality','approve'],['quality','view'],['reports','view'],['reports','export'],
];
for (const [module, action] of permissionRows) db.prepare('INSERT OR IGNORE INTO permissions(module,action) VALUES(?,?)').run(module, action);
const runtimeRolePermissions = {
  'Project Manager': [['projects','create'],['projects','view'],['projects','update'],['projects','cancel'],['approvals','view'],['approvals','submit'],['approvals','approve'],['inventory','view'],['inventory','post'],['finance','view'],['finance','create'],['quality','view'],['quality','create'],['reports','view']],
  'Site Engineer / Supervisor': [['projects','view'],['approvals','view'],['approvals','submit'],['quality','create'],['quality','view'],['inventory','view']],
  'Purchase Manager': [['projects','view'],['approvals','view'],['approvals','submit'],['inventory','view'],['finance','view']],
  'Storekeeper': [['projects','view'],['inventory','view'],['inventory','post']],
  'Accountant': [['projects','view'],['approvals','view'],['approvals','approve'],['approvals','post'],['finance','view'],['finance','create'],['finance','post'],['reports','view']],
  'Quality / Safety Officer': [['projects','view'],['quality','view'],['quality','create'],['quality','approve']],
  'Contractor / Client': [['projects','view'],['approvals','view']],
};
for (const [roleName, grants] of Object.entries(runtimeRolePermissions)) {
  const role = db.prepare('SELECT id FROM roles WHERE company_id=1 AND name=?').get(roleName);
  for (const [module, action] of grants) {
    const permission = db.prepare('SELECT id FROM permissions WHERE module=? AND action=?').get(module, action);
    if (role && permission) db.prepare('INSERT OR IGNORE INTO role_permissions(role_id,permission_id) VALUES(?,?)').run(role.id, permission.id);
  }
}

function passwordHash(password) {
  const salt = crypto.randomBytes(16).toString('hex');
  const hash = crypto.scryptSync(password, salt, 64).toString('hex');
  return `scrypt:${salt}:${hash}`;
}
function passwordVerify(password, encoded) {
  const [scheme, salt, expected] = String(encoded).split(':');
  if (scheme !== 'scrypt') return false;
  const actual = crypto.scryptSync(password, salt, 64).toString('hex');
  return crypto.timingSafeEqual(Buffer.from(actual, 'hex'), Buffer.from(expected, 'hex'));
}
function sign(payload) {
  const secret = jwtSecret;
  const body = Buffer.from(JSON.stringify({ ...payload, iat: Math.floor(Date.now()/1000), exp: Math.floor(Date.now()/1000) + 60*60*8 })).toString('base64url');
  const sig = crypto.createHmac('sha256', secret).update(body).digest('base64url');
  return `${body}.${sig}`;
}
function verify(token) {
  const [body, sig] = String(token).split('.');
  const secret = jwtSecret;
  if (!body || !sig) throw new Error('Invalid token');
  const expected = crypto.createHmac('sha256', secret).update(body).digest('base64url');
  const supplied = Buffer.from(sig); const wanted = Buffer.from(expected);
  if (supplied.length !== wanted.length || !crypto.timingSafeEqual(supplied, wanted)) throw new Error('Invalid token');
  const payload = JSON.parse(Buffer.from(body, 'base64url').toString('utf8'));
  if (!Number.isFinite(payload.exp) || payload.exp <= Math.floor(Date.now()/1000)) throw new Error('Expired token');
  return payload;
}

const app = express();
app.use(cors({ origin(origin, callback) { if (!origin || allowedOrigins.includes(origin)) return callback(null, true); return callback(new Error('Origin not allowed by CORS')); }, credentials: true }));
app.use(express.json({ limit: '1mb' }));
app.disable('x-powered-by');
app.use((req, res, next) => { res.setHeader('X-Content-Type-Options','nosniff'); res.setHeader('Referrer-Policy','no-referrer'); res.setHeader('Cache-Control','no-store'); next(); });
const authRateBuckets = new Map();
app.use('/api/v1/auth', (req, res, next) => {
  const key = `${req.ip}:${req.path}`; const now = Date.now(); const bucket = authRateBuckets.get(key) || { start: now, count: 0 };
  if (now - bucket.start > 15 * 60 * 1000) { bucket.start = now; bucket.count = 0; }
  bucket.count += 1; authRateBuckets.set(key, bucket);
  if (bucket.count > 25) return error(res, 429, 'rate_limited', 'Too many authentication requests. Try again later.');
  next();
});

function error(res, status, code, message, details) {
  return res.status(status).json({ error: { code, message, details } });
}
function auth(req, res, next) {
  const header = req.headers.authorization || '';
  if (!header.startsWith('Bearer ')) return error(res, 401, 'unauthenticated', 'Authentication required');
  try {
    req.user = verify(header.slice(7));
    if (req.user.role !== 'Platform Super Admin') {
      const company = db.prepare('SELECT status FROM companies WHERE id=?').get(req.user.companyId);
      if (!company || company.status !== 'active') return error(res, 403, 'forbidden', 'Company is inactive or suspended');
    }
    next();
  } catch (e) {
    if (e && e.status) return e;
    return error(res, 401, 'unauthenticated', 'Invalid or expired token');
  }
}
function audit(actorId, action, entity, entityId, before, after, reason = null) {
  const actorCompany = actorId ? db.prepare('SELECT company_id FROM users WHERE id=?').get(actorId)?.company_id : 1;
  db.prepare('INSERT INTO audit_logs(company_id,actor_id,action,entity,entity_id,before_json,after_json,reason) VALUES(?,?,?,?,?,?,?,?)')
    .run(actorCompany || 1, actorId || null, action, entity, entityId, before ? JSON.stringify(before) : null, after ? JSON.stringify(after) : null, reason);
}

app.get('/api/v1/health', (_req, res) => res.json({ status: 'ok', database: 'sqlite' }));

app.post('/api/v1/auth/register', (req, res) => {
  const { name, email, password } = req.body || {};
  const allowedRoles = ['Company Admin / Owner','Project Manager','Site Engineer / Supervisor','Purchase Manager','Storekeeper','Accountant','Quality / Safety Officer','Contractor / Client'];
  const role = 'Project Manager'; // public self-registration cannot grant privileged roles
  if (!name || !email || !password || password.length < 8) return error(res, 422, 'validation_failed', 'Name, email and a password of at least 8 characters are required');
  try {
    const result = db.prepare('INSERT INTO users(company_id,name,email,password_hash,role) VALUES(?,?,?,?,?)')
      .run(1, String(name).trim(), String(email).toLowerCase().trim(), passwordHash(password), role);
    const userId = Number(result.lastInsertRowid);
    const roleRow = db.prepare('SELECT id FROM roles WHERE company_id=? AND name=?').get(1, role);
    db.prepare('INSERT OR IGNORE INTO company_users(company_id,user_id,role_id,status) VALUES(?,?,?,?)').run(1, userId, roleRow?.id || null, 'active');
    if (roleRow) db.prepare('INSERT OR IGNORE INTO role_user(company_id,role_id,user_id) VALUES(?,?,?)').run(1, roleRow.id, userId);
    const user = { id: userId, companyId: 1, name: String(name).trim(), email: String(email).toLowerCase().trim(), role };
    res.status(201).json({ user, token: sign({ sub: user.id, companyId: 1, role: user.role }) });
  } catch (e) {
    if (String(e).includes('UNIQUE')) return error(res, 409, 'conflict', 'Email already exists');
    return error(res, 500, 'server_error', 'Registration failed');
  }
});

app.post('/api/v1/auth/login', (req, res) => {
  const email = String(req.body?.email || '').toLowerCase().trim();
  const password = String(req.body?.password || '');
  const row = db.prepare('SELECT * FROM users WHERE email=?').get(email);
  if (!row || !passwordVerify(password, row.password_hash)) return error(res, 401, 'unauthenticated', 'Invalid credentials');
  if (row.role !== 'Platform Super Admin') {
    const company = db.prepare('SELECT status FROM companies WHERE id=?').get(row.company_id);
    if (!company || company.status !== 'active') return error(res, 403, 'forbidden', 'Company is inactive or suspended');
  }
  const user = { id: row.id, companyId: row.company_id, name: row.name, email: row.email, role: row.role };
  res.json({ user, token: sign({ sub: row.id, companyId: row.company_id, role: row.role }) });
});

app.post('/api/v1/auth/forgot-password', (_req, res) => {
  // Do not accept a new password from an unauthenticated request. Configure a verified email/token flow before enabling reset.
  return error(res, 501, 'not_configured', 'Password reset is not configured. Contact your company administrator.');
});

app.use('/api/v1', auth);

app.get('/api/v1/me', (req, res) => {
  const row = db.prepare('SELECT id,company_id,name,email,role FROM users WHERE id=?').get(req.user.sub);
  res.json(row ? { id: row.id, companyId: row.company_id, name: row.name, email: row.email, role: row.role } : null);
});

app.get('/api/v1/projects', (req, res) => {
  if (!hasPermission(req.user, 'projects', 'view')) return error(res, 403, 'forbidden', 'Permission denied');
  const companyId = req.user.companyId;
  const page = Math.max(1, Number(req.query.page || 1));
  const pageSize = Math.min(100, Math.max(1, Number(req.query.pageSize || 20)));
  const status = req.query.status ? String(req.query.status) : null;
  const search = req.query.search ? `%${String(req.query.search).toLowerCase()}%` : null;
  let sql = 'SELECT p.* FROM projects p';
  const params = [companyId];
  if (!isCompanyAdmin(req.user)) { sql += ' JOIN project_members pm ON pm.project_id=p.id AND pm.company_id=p.company_id'; params.push(req.user.sub); }
  sql += ' WHERE p.company_id=?';
  if (!isCompanyAdmin(req.user)) sql += ' AND pm.user_id=?';
  if (status) { sql += ' AND p.status=?'; params.push(status); }
  if (search) { sql += ' AND (LOWER(p.name) LIKE ? OR LOWER(p.code) LIKE ?)'; params.push(search, search); }
  sql += ' ORDER BY p.id DESC LIMIT ? OFFSET ?'; params.push(pageSize, (page - 1) * pageSize);
  const rows = db.prepare(sql).all(...params);
  const total = isCompanyAdmin(req.user)
    ? db.prepare('SELECT COUNT(*) AS count FROM projects WHERE company_id=?').get(companyId).count
    : db.prepare('SELECT COUNT(*) AS count FROM project_members WHERE company_id=? AND user_id=?').get(companyId, req.user.sub).count;
  res.json({ data: rows, pagination: { page, pageSize, total } });
});

app.get('/api/v1/projects/:id', (req, res) => {
  if (!hasPermission(req.user, 'projects', 'view')) return error(res, 403, 'forbidden', 'Permission denied');
  const id = Number(req.params.id);
  if (!canActOnProject(req.user, id)) return error(res, 403, 'forbidden', 'Project access denied');
  const row = db.prepare('SELECT * FROM projects WHERE company_id=? AND id=?').get(1, id);
  if (!row) return error(res, 404, 'not_found', 'Project not found');
  res.json(row);
});

app.post('/api/v1/projects', (req, res) => {
  if (!hasPermission(req.user, 'projects', 'create')) return error(res, 403, 'forbidden', 'Permission denied');
  const b = req.body || {}; const companyId = req.user.companyId;
  if (!String(b.name || '').trim() || !String(b.code || '').trim()) return error(res, 422, 'validation_failed', 'Name and code are required');
  const existing = db.prepare('SELECT id FROM projects WHERE company_id=? AND code=?').get(companyId, b.code.trim());
  if (existing) return error(res, 409, 'conflict', 'Project code already exists');
  try {
    const result = db.prepare(`INSERT INTO projects(company_id,code,name,client,client_phone,address,start_date,end_date,budget,plan_image,plan_image_name,status)
      VALUES(?,?,?,?,?,?,?,?,?,?,?,?)`).run(companyId, b.code.trim(), b.name.trim(), b.client || null, b.clientPhone || null, b.address || null, b.startDate || null, b.endDate || null, Number(b.budget || 0), b.planImage || null, b.planImageName || null, b.status || 'planned');
    const row = db.prepare('SELECT * FROM projects WHERE id=?').get(Number(result.lastInsertRowid));
    db.prepare('INSERT OR IGNORE INTO project_members(company_id,project_id,user_id,role) VALUES(?,?,?,?)').run(companyId, row.id, req.user.sub, req.user.role);
    audit(req.user.sub, 'create', 'project', row.id, null, row); res.status(201).json(row);
  } catch (e) { return error(res, 409, 'conflict', 'Project could not be created', { reason: String(e.message || e) }); }
});

app.put('/api/v1/projects/:id', (req, res) => {
  if (!hasPermission(req.user, 'projects', 'update')) return error(res, 403, 'forbidden', 'Permission denied');
  const id = Number(req.params.id);
  if (!canActOnProject(req.user, id)) return error(res, 403, 'forbidden', 'Project access denied');
  const before = db.prepare('SELECT * FROM projects WHERE company_id=? AND id=?').get(1, id);
  if (!before) return error(res, 404, 'not_found', 'Project not found');
  const b = req.body || {};
  if (!String(b.name || '').trim() || !String(b.code || '').trim()) return error(res, 422, 'validation_failed', 'Name and code are required');
  const duplicate = db.prepare('SELECT id FROM projects WHERE company_id=? AND code=? AND id<>?').get(1, b.code.trim(), id);
  if (duplicate) return error(res, 409, 'conflict', 'Project code already exists');
  db.prepare(`UPDATE projects SET code=?,name=?,client=?,client_phone=?,address=?,start_date=?,end_date=?,budget=?,plan_image=?,plan_image_name=?,status=?,updated_at=CURRENT_TIMESTAMP WHERE id=? AND company_id=?`)
    .run(b.code.trim(), b.name.trim(), b.client || null, b.clientPhone || null, b.address || null, b.startDate || null, b.endDate || null, Number(b.budget || 0), b.planImage || before.plan_image, b.planImageName || before.plan_image_name, b.status || before.status, id, 1);
  const after = db.prepare('SELECT * FROM projects WHERE id=?').get(id);
  audit(req.user.sub, 'update', 'project', id, before, after, b.reason || null);
  res.json(after);
});

app.delete('/api/v1/projects/:id', (req, res) => {
  if (!hasPermission(req.user, 'projects', 'cancel')) return error(res, 403, 'forbidden', 'Permission denied');
  const id = Number(req.params.id);
  if (!canActOnProject(req.user, id)) return error(res, 403, 'forbidden', 'Project access denied');
  const before = db.prepare('SELECT * FROM projects WHERE company_id=? AND id=?').get(1, id);
  if (!before) return error(res, 404, 'not_found', 'Project not found');
  db.prepare('DELETE FROM project_members WHERE company_id=? AND project_id=?').run(1, id);
  db.prepare('DELETE FROM projects WHERE company_id=? AND id=?').run(1, id);
  audit(req.user.sub, 'delete', 'project', id, before, null, req.query.reason || 'Project deleted');
  res.status(204).send();
});

app.get('/api/v1/dashboard', (req, res) => {
  if (!hasPermission(req.user, 'reports', 'view')) return error(res, 403, 'forbidden', 'Permission denied');
  const companyId = req.user.companyId;
  let projectQuery = db.prepare('SELECT COUNT(*) AS count FROM projects WHERE company_id=?').get(companyId).count;
  let budget = db.prepare('SELECT COALESCE(SUM(budget),0) AS total FROM projects WHERE company_id=?').get(companyId).total;
  if (!isCompanyAdmin(req.user)) {
    projectQuery = db.prepare('SELECT COUNT(*) AS count FROM project_members WHERE company_id=? AND user_id=?').get(companyId, req.user.sub).count;
    budget = db.prepare(`SELECT COALESCE(SUM(p.budget),0) AS total FROM projects p JOIN project_members pm ON pm.project_id=p.id AND pm.company_id=p.company_id WHERE p.company_id=? AND pm.user_id=?`).get(companyId, req.user.sub).total;
  }
  const activeProjects = db.prepare("SELECT COUNT(*) AS count FROM projects WHERE company_id=? AND status='active'").get(companyId).count;
  const pendingDprs = db.prepare("SELECT COUNT(*) AS count FROM dprs WHERE company_id=? AND state='submitted'").get(companyId).count;
  const openPurchaseOrders = db.prepare("SELECT COUNT(*) AS count FROM purchase_orders WHERE company_id=? AND state!='closed'").get(companyId).count;
  const pendingBills = db.prepare("SELECT COUNT(*) AS count FROM bills WHERE company_id=? AND state!='verified' AND state!='paid'").get(companyId).count;
  res.json({ projectCount: projectQuery, activeProjects, initialBudget: budget, actualCost: 0, openCommitments: openPurchaseOrders, vendorDues: pendingBills, pendingDprs });
});

app.get('/api/v1/approvals', (req, res) => {
  if (!hasPermission(req.user, 'approvals', 'view')) return error(res, 403, 'forbidden', 'Permission denied');
  const rows = isCompanyAdmin(req.user)
    ? db.prepare('SELECT * FROM approvals WHERE company_id=? ORDER BY id DESC').all(1)
    : db.prepare(`SELECT a.* FROM approvals a JOIN project_members pm ON pm.project_id=a.project_id AND pm.company_id=a.company_id WHERE a.company_id=? AND pm.user_id=? ORDER BY a.id DESC`).all(1, req.user.sub);
  res.json({ data: rows, pagination: { page: 1, pageSize: rows.length, total: rows.length } });
});

app.post('/api/v1/approvals/:id/:action', (req, res) => {
  const id = Number(req.params.id);
  const action = req.params.action;
  const actionPermission = action === 'submit' ? 'submit' : action;
  if (!['approve', 'reject', 'post', 'submit'].includes(action)) return error(res, 422, 'validation_failed', 'Unsupported approval action');
  if (!hasPermission(req.user, 'approvals', actionPermission)) return error(res, 403, 'forbidden', 'Permission denied');

  const before = db.prepare('SELECT * FROM approvals WHERE company_id=? AND id=?').get(1, id);
  if (!before) return error(res, 404, 'not_found', 'Approval not found');
  if (!canActOnProject(req.user, before.project_id)) return error(res, 403, 'forbidden', 'Project access denied');

  const allowedStates = {
    submit: ['draft', 'rejected'],
    approve: ['submitted'],
    reject: ['submitted'],
    post: ['approved'],
  };
  if (!allowedStates[action].includes(before.state)) return error(res, 409, 'conflict', `Approval cannot be ${action}ed in ${before.state} state`);

  if (action === 'submit') {
    db.prepare('UPDATE approvals SET state=?,submitted_by=?,reason=?,decided_at=NULL WHERE id=?').run('submitted', req.user.sub, req.body?.reason || null, id);
  } else if (action === 'approve') {
    if (before.submitted_by === req.user.sub) {
      const exception = db.prepare(`SELECT 1 FROM approval_exceptions WHERE company_id=? AND document_type=?
        AND (project_id IS NULL OR project_id=?) AND maker_user_id=?
        AND (approver_user_id IS NULL OR approver_user_id=?) AND is_active=1 AND expires_at>datetime('now')`).get(1, before.document_type, before.project_id, req.user.sub, req.user.sub);
      if (!exception) return error(res, 409, 'conflict', 'Maker-checker: submitter cannot approve');
    }

    const matrixAllowed = db.prepare(`SELECT 1 FROM approval_matrices WHERE company_id=? AND document_type=?
      AND (project_id IS NULL OR project_id=?) AND is_active=1 AND min_amount<=?
      AND (max_amount IS NULL OR max_amount>=?) AND approver_role=?`).get(1, before.document_type, before.project_id, before.amount, before.amount, req.user.role);
    const delegated = db.prepare(`SELECT 1 FROM approval_delegations WHERE company_id=? AND delegate_user_id=?
      AND (project_id IS NULL OR project_id=?) AND (document_type IS NULL OR document_type=?)
      AND is_active=1 AND starts_at<=datetime('now') AND expires_at>datetime('now')`).get(1, req.user.sub, before.project_id, before.document_type);
    if (!matrixAllowed && !delegated) return error(res, 403, 'forbidden', 'Approver is not authorized by the approval matrix');

    db.prepare('UPDATE approvals SET state=?,approved_by=?,reason=?,decided_at=CURRENT_TIMESTAMP WHERE id=?').run('approved', req.user.sub, req.body?.reason || null, id);
  } else if (action === 'reject') {
    if (!String(req.body?.reason || '').trim()) return error(res, 422, 'validation_failed', 'Rejection reason is required');
    db.prepare('UPDATE approvals SET state=?,approved_by=?,reason=?,decided_at=CURRENT_TIMESTAMP WHERE id=?').run('rejected', req.user.sub, req.body.reason.trim(), id);
  } else {
    db.prepare('UPDATE approvals SET state=?,approved_by=?,reason=?,decided_at=CURRENT_TIMESTAMP WHERE id=?').run('posted', before.approved_by, req.body?.reason || null, id);
  }

  const after = db.prepare('SELECT * FROM approvals WHERE id=?').get(id);
  audit(req.user.sub, action, 'approval', id, before, after, req.body?.reason || null);
  res.json(after);
});

app.post('/api/v1/approvals', (req, res) => {
  if (!hasPermission(req.user, 'approvals', 'submit')) return error(res, 403, 'forbidden', 'Permission denied');
  const b = req.body || {};
  if (!b.projectId || !b.documentType || !b.documentTitle) return error(res, 422, 'validation_failed', 'Project, document type and title are required');
  if (!canActOnProject(req.user, Number(b.projectId))) return error(res, 403, 'forbidden', 'Project access denied');
  const amount = Number(b.amount || 0);
  const existing = db.prepare('SELECT id FROM approvals WHERE company_id=? AND document_type=? AND document_id=?').get(1, b.documentType, b.documentId || null);
  if (existing) return error(res, 409, 'conflict', 'Approval already exists');
  const result = db.prepare('INSERT INTO approvals(company_id,project_id,document_type,document_id,document_title,amount,state,submitted_by) VALUES(1,?,?,?,?,?,\'submitted\',?)')
    .run(Number(b.projectId), b.documentType, b.documentId || null, b.documentTitle, amount, req.user.sub);
  const row = db.prepare('SELECT * FROM approvals WHERE id=?').get(Number(result.lastInsertRowid));
  audit(req.user.sub, 'submit', 'approval', row.id, null, row, b.reason || null);
  res.status(201).json(row);
});

app.post('/api/v1/stock/movements', (req, res) => {
  const b = req.body || {};
  if (!hasPermission(req.user, 'inventory', 'post')) return error(res, 403, 'forbidden', 'Permission denied');
  if (!b.projectId || !canActOnProject(req.user, Number(b.projectId))) return error(res, 403, 'forbidden', 'Project access denied');
  if (!Number.isFinite(Number(b.quantity)) || Number(b.quantity) <= 0) return error(res, 422, 'validation_failed', 'Positive quantity is required');
  const existing = db.prepare('SELECT * FROM stock_movements WHERE company_id=? AND idempotency_key=?').get(1, b.idempotencyKey);
  if (existing) return res.json({ ...existing, duplicate: true });
  try {
    db.exec('BEGIN IMMEDIATE');
    const result = db.prepare('INSERT INTO stock_movements(company_id,project_id,movement_type,material,quantity,unit_cost,idempotency_key,created_by) VALUES(1,?,?,?,?,?,?,?)')
      .run(Number(b.projectId), b.movementType || 'issue', b.material, Number(b.quantity), Number(b.unitCost || 0), b.idempotencyKey, req.user.sub);
    const row = db.prepare('SELECT * FROM stock_movements WHERE id=?').get(Number(result.lastInsertRowid));
    audit(req.user.sub, 'post', 'stock_movement', row.id, null, row, b.reason || null);
    db.exec('COMMIT');
    res.status(201).json({ ...row, duplicate: false });
  } catch (e) { db.exec('ROLLBACK'); return error(res, 409, 'conflict', 'Stock posting failed', { reason: String(e.message || e) }); }
});

app.post('/api/v1/finance/records', (req, res) => {
  const b = req.body || {};
  if (!hasPermission(req.user, 'finance', 'create')) return error(res, 403, 'forbidden', 'Permission denied');
  if (!b.projectId || !canActOnProject(req.user, Number(b.projectId))) return error(res, 403, 'forbidden', 'Project access denied');
  if (!Number.isFinite(Number(b.amount))) return error(res, 422, 'validation_failed', 'Valid amount is required');
  if (b.idempotencyKey) { const existing = db.prepare('SELECT * FROM finance_records WHERE company_id=? AND idempotency_key=?').get(1, b.idempotencyKey); if (existing) return res.json({ ...existing, duplicate: true }); }
  const result = db.prepare('INSERT INTO finance_records(company_id,project_id,record_type,reference,amount,paid_amount,state,idempotency_key) VALUES(1,?,?,?,?,?,?,?)')
    .run(Number(b.projectId), b.recordType, b.reference, Number(b.amount), Number(b.paidAmount || 0), b.state || 'draft', b.idempotencyKey || null);
  const row = db.prepare('SELECT * FROM finance_records WHERE id=?').get(Number(result.lastInsertRowid));
  audit(req.user.sub, 'post', 'finance_record', row.id, null, row);
  res.status(201).json({ ...row, duplicate: false });
});

app.post('/api/v1/quality/records', (req, res) => {
  const b = req.body || {};
  if (!hasPermission(req.user, 'quality', 'create')) return error(res, 403, 'forbidden', 'Permission denied');
  if (!b.projectId || !canActOnProject(req.user, Number(b.projectId))) return error(res, 403, 'forbidden', 'Project access denied');
  if (!b.recordType || !b.title) return error(res, 422, 'validation_failed', 'Project, record type and title are required');
  const result = db.prepare('INSERT INTO quality_records(company_id,project_id,record_type,title,severity,state,details) VALUES(1,?,?,?,?,?,?)')
    .run(Number(b.projectId), b.recordType, b.title.trim(), b.severity || null, b.state || 'open', b.details || null);
  const row = db.prepare('SELECT * FROM quality_records WHERE id=?').get(Number(result.lastInsertRowid));
  if (b.recordType === 'inspection' && b.state === 'failed') {
    db.prepare('INSERT INTO notifications(company_id,user_id,project_id,title,message,action_url) VALUES(1,?,?,?,?,?)').run(req.user.sub, Number(b.projectId), 'Inspection defect', 'A failed inspection requires corrective action.', `/api/v1/quality/records/${row.id}`);
  }
  audit(req.user.sub, 'create', 'quality_record', row.id, null, row);
  res.status(201).json(row);
});

app.get('/api/v1/notifications', (req, res) => {
  if (!hasPermission(req.user, 'projects', 'view')) return error(res, 403, 'forbidden', 'Permission denied');
  const rows = isCompanyAdmin(req.user)
    ? db.prepare('SELECT * FROM notifications WHERE company_id=? AND (user_id=? OR user_id IS NULL) ORDER BY id DESC').all(1, req.user.sub)
    : db.prepare(`SELECT n.* FROM notifications n JOIN project_members pm ON pm.project_id=n.project_id AND pm.company_id=n.company_id
      WHERE n.company_id=? AND pm.user_id=? AND (n.user_id=? OR n.user_id IS NULL) ORDER BY n.id DESC`).all(1, req.user.sub, req.user.sub);
  res.json({ data: rows, pagination: { page: 1, pageSize: rows.length, total: rows.length } });
});

app.get('/api/v1/reports/:type', (req, res) => {
  if (!hasPermission(req.user, 'reports', 'view')) return error(res, 403, 'forbidden', 'Permission denied');
  const projectId = req.query.projectId ? Number(req.query.projectId) : null;
  if (projectId && !canActOnProject(req.user, projectId)) return error(res, 403, 'forbidden', 'Project access denied');
  let projects;
  if (isCompanyAdmin(req.user)) {
    projects = projectId
      ? db.prepare('SELECT * FROM projects WHERE company_id=? AND id=?').all(1, projectId)
      : db.prepare('SELECT * FROM projects WHERE company_id=?').all(1);
  } else {
    projects = projectId
      ? db.prepare('SELECT p.* FROM projects p JOIN project_members pm ON pm.project_id=p.id WHERE p.company_id=? AND p.id=? AND pm.user_id=?').all(1, projectId, req.user.sub)
      : db.prepare('SELECT p.* FROM projects p JOIN project_members pm ON pm.project_id=p.id WHERE p.company_id=? AND pm.user_id=?').all(1, req.user.sub);
  }
  const projectIds = projects.map(p => p.id);
  let stock = 0, finance = 0, quality = 0;
  if (projectIds.length) {
    const placeholders = projectIds.map(() => '?').join(',');
    stock = db.prepare(`SELECT COALESCE(SUM(quantity),0) AS total FROM stock_movements WHERE company_id=? AND project_id IN (${placeholders})`).get(1, ...projectIds).total;
    finance = db.prepare(`SELECT COALESCE(SUM(amount),0) AS total FROM finance_records WHERE company_id=? AND project_id IN (${placeholders})`).get(1, ...projectIds).total;
    quality = db.prepare(`SELECT COUNT(*) AS count FROM quality_records WHERE company_id=? AND project_id IN (${placeholders})`).get(1, ...projectIds).count;
  }
  res.json({ type: req.params.type, generatedAt: new Date().toISOString(), projects: projects.length, stockQuantity: stock, financeAmount: finance, qualityRecords: quality });
});

app.get('/api/v1/schedule/tasks', (req, res) => {
  const projectId = Number(req.query.projectId || 0);
  if (!projectId || !canActOnProject(req.user, projectId)) return error(res, 403, 'forbidden', 'Project access denied');
  const rows = db.prepare('SELECT * FROM schedule_tasks WHERE company_id=? AND project_id=? ORDER BY planned_start, id').all(1, projectId);
  res.json({ data: rows, pagination: { page: 1, pageSize: rows.length, total: rows.length } });
});

app.post('/api/v1/schedule/tasks', (req, res) => {
  const b = req.body || {};
  const projectId = Number(b.projectId || 0);
  if (!hasPermission(req.user, 'projects', 'update')) return error(res, 403, 'forbidden', 'Permission denied');
  if (!projectId || !canActOnProject(req.user, projectId)) return error(res, 403, 'forbidden', 'Project access denied');
  if (!String(b.code || '').trim() || !String(b.name || '').trim() || !b.plannedStart || !b.plannedEnd) return error(res, 422, 'validation_failed', 'Code, name, start date and end date are required');
  if (b.plannedEnd < b.plannedStart) return error(res, 422, 'validation_failed', 'End date must be on or after start date');
  const progress = Number(b.progressPercent || 0);
  if (progress < 0 || progress > 100) return error(res, 422, 'validation_failed', 'Progress must be between 0 and 100');
  try {
    const result = db.prepare('INSERT INTO schedule_tasks(company_id,project_id,code,name,planned_start,planned_end,progress_percent,status,owner_name) VALUES(1,?,?,?,?,?,?,?,?)')
      .run(projectId, b.code.trim(), b.name.trim(), b.plannedStart, b.plannedEnd, progress, b.status || 'planned', b.ownerName || null);
    const row = db.prepare('SELECT * FROM schedule_tasks WHERE id=?').get(Number(result.lastInsertRowid));
    audit(req.user.sub, 'create', 'schedule_task', row.id, null, row);
    res.status(201).json(row);
  } catch (e) {
    if (String(e).includes('UNIQUE')) return error(res, 409, 'conflict', 'Task code already exists in this project');
    return error(res, 500, 'server_error', 'Task could not be created');
  }
});

app.get('/api/v1/dprs', (req, res) => {
  const projectId = Number(req.query.projectId || 0);
  if (!projectId || !canActOnProject(req.user, projectId)) return error(res, 403, 'forbidden', 'Project access denied');
  const rows = db.prepare('SELECT * FROM dprs WHERE company_id=? AND project_id=? ORDER BY work_date DESC, id DESC').all(1, projectId);
  res.json({ data: rows, pagination: { page: 1, pageSize: rows.length, total: rows.length } });
});

app.post('/api/v1/dprs', (req, res) => {
  const b = req.body || {};
  const projectId = Number(b.projectId || 0);
  if (!projectId || !canActOnProject(req.user, projectId)) return error(res, 403, 'forbidden', 'Project access denied');
  if (!b.workDate) return error(res, 422, 'validation_failed', 'Work date is required');
  const duplicate = db.prepare('SELECT * FROM dprs WHERE company_id=? AND project_id=? AND work_date=? AND shift=?').get(1, projectId, b.workDate, b.shift || 'day');
  if (duplicate) {
    if (duplicate.state !== 'draft') return error(res, 409, 'conflict', 'A submitted or reviewed DPR already exists for this project, date and shift');
    db.prepare(`UPDATE dprs SET weather=?,activities=?,completed_quantity=?,remarks=?,state=?,submitted_by=?,idempotency_key=? WHERE id=?`)
      .run(b.weather || null, b.activities || null, Number(b.completedQuantity || 0), b.remarks || null, b.submit ? 'submitted' : 'draft', b.submit ? req.user.sub : null, b.idempotencyKey || duplicate.idempotency_key, duplicate.id);
    const row = db.prepare('SELECT * FROM dprs WHERE id=?').get(duplicate.id);
    audit(req.user.sub, b.submit ? 'submit' : 'update', 'dpr', row.id, duplicate, row);
    return res.json(row);
  }
  const result = db.prepare(`INSERT INTO dprs(company_id,project_id,work_date,shift,weather,activities,completed_quantity,remarks,state,submitted_by,created_by,idempotency_key)
    VALUES(1,?,?,?,?,?,?,?,?,?,?,?)`).run(projectId, b.workDate, b.shift || 'day', b.weather || null, b.activities || null, Number(b.completedQuantity || 0), b.remarks || null, b.submit ? 'submitted' : 'draft', b.submit ? req.user.sub : null, req.user.sub, b.idempotencyKey || null);
  const row = db.prepare('SELECT * FROM dprs WHERE id=?').get(Number(result.lastInsertRowid));
  audit(req.user.sub, b.submit ? 'submit' : 'create', 'dpr', row.id, null, row);
  res.status(201).json(row);
});

app.post('/api/v1/dprs/:id/review', (req, res) => {
  const id = Number(req.params.id);
  const decision = req.body?.decision;
  if (!['approved', 'returned'].includes(decision)) return error(res, 422, 'validation_failed', 'Decision must be approved or returned');
  if (!hasPermission(req.user, 'approvals', 'approve')) return error(res, 403, 'forbidden', 'Daily progress approval permission denied');
  const before = db.prepare('SELECT * FROM dprs WHERE company_id=? AND id=?').get(req.user.companyId, id);
  if (!before) return error(res, 404, 'not_found', 'DPR not found');
  if (!canActOnProject(req.user, before.project_id)) return error(res, 403, 'forbidden', 'Project access denied');
  if (before.state !== 'submitted') return error(res, 409, 'conflict', 'DPR is not submitted');
  if (decision === 'approved' && before.submitted_by === req.user.sub) return error(res, 409, 'conflict', 'Maker-checker: submitter cannot approve DPR');
  if (decision === 'returned' && !String(req.body?.comments || '').trim()) return error(res, 422, 'validation_failed', 'Return comments are required');
  db.prepare('UPDATE dprs SET state=?,reviewed_by=?,review_comments=? WHERE id=?').run(decision, req.user.sub, req.body?.comments || null, id);
  const after = db.prepare('SELECT * FROM dprs WHERE id=?').get(id);
  audit(req.user.sub, decision, 'dpr', id, before, after, req.body?.comments || null);
  res.json(after);
});

app.get('/api/v1/platform/overview', (req, res) => {
  if (!isPlatformSuperAdmin(req.user)) return error(res, 403, 'forbidden', 'Platform Super Admin access required');
  res.json({
    companyCount: db.prepare('SELECT COUNT(*) AS count FROM companies').get().count,
    activeCompanyCount: db.prepare("SELECT COUNT(*) AS count FROM companies WHERE status='active'").get().count,
    userCount: db.prepare('SELECT COUNT(*) AS count FROM users').get().count,
    projectCount: db.prepare('SELECT COUNT(*) AS count FROM projects').get().count,
  });
});

app.get('/api/v1/platform/companies', (req, res) => {
  if (!isPlatformSuperAdmin(req.user)) return error(res, 403, 'forbidden', 'Platform Super Admin access required');
  const rows = db.prepare(`SELECT c.*,
    (SELECT COUNT(*) FROM users u WHERE u.company_id=c.id) AS user_count,
    (SELECT COUNT(*) FROM projects p WHERE p.company_id=c.id) AS project_count
    FROM companies c ORDER BY c.created_at DESC, c.id DESC`).all();
  res.json({ data: rows, pagination: { page: 1, pageSize: rows.length, total: rows.length } });
});

app.post('/api/v1/platform/companies', (req, res) => {
  if (!isPlatformSuperAdmin(req.user)) return error(res, 403, 'forbidden', 'Platform Super Admin access required');
  const b = req.body || {};
  const name = String(b.name || '').trim();
  const code = String(b.code || '').trim().toUpperCase();
  const ownerName = String(b.ownerName || '').trim();
  const ownerEmail = String(b.ownerEmail || '').toLowerCase().trim();
  const ownerPassword = String(b.ownerPassword || '');
  if (!name || !code || !ownerName || !ownerEmail || ownerPassword.length < 8) {
    return error(res, 422, 'validation_failed', 'Company name, code, owner name, owner email and an 8-character password are required');
  }
  const existingCompany = db.prepare('SELECT id FROM companies WHERE code=?').get(code);
  if (existingCompany) return error(res, 409, 'conflict', 'Company code already exists');
  const existingUser = db.prepare('SELECT id FROM users WHERE email=?').get(ownerEmail);
  if (existingUser) return error(res, 409, 'conflict', 'Owner email already exists');
  try {
    db.exec('BEGIN IMMEDIATE');
    const companyResult = db.prepare('INSERT INTO companies(name,legal_name,code,status) VALUES(?,?,?,?)')
      .run(name, String(b.legalName || name).trim(), code, b.status || 'active');
    const companyId = Number(companyResult.lastInsertRowid);
    const ownerResult = db.prepare('INSERT INTO users(company_id,name,email,password_hash,role) VALUES(?,?,?,?,?)')
      .run(companyId, ownerName, ownerEmail, passwordHash(ownerPassword), 'Company Admin / Owner');
    const ownerId = Number(ownerResult.lastInsertRowid);
    db.prepare('INSERT OR IGNORE INTO roles(company_id,name) VALUES(?,?)').run(companyId, 'Company Admin / Owner');
    audit(req.user.sub, 'create', 'company', companyId, null, { id: companyId, name, code, ownerEmail });
    db.exec('COMMIT');
    res.status(201).json({ id: companyId, name, code, status: b.status || 'active', owner: { id: ownerId, name: ownerName, email: ownerEmail, role: 'Company Admin / Owner' } });
  } catch (e) {
    db.exec('ROLLBACK');
    return error(res, 500, 'server_error', 'Company could not be provisioned', { reason: String(e.message || e) });
  }
});

app.patch('/api/v1/platform/companies/:id/status', (req, res) => {
  if (!isPlatformSuperAdmin(req.user)) return error(res, 403, 'forbidden', 'Platform Super Admin access required');
  const id = Number(req.params.id);
  const status = String(req.body?.status || '').toLowerCase();
  if (!['active', 'suspended', 'inactive'].includes(status)) {
    return error(res, 422, 'validation_failed', 'Status must be active, suspended or inactive');
  }
  const before = db.prepare('SELECT * FROM companies WHERE id=?').get(id);
  if (!before) return error(res, 404, 'not_found', 'Company not found');
  db.prepare('UPDATE companies SET status=?,updated_at=CURRENT_TIMESTAMP WHERE id=?').run(status, id);
  const after = db.prepare('SELECT * FROM companies WHERE id=?').get(id);
  audit(req.user.sub, status === 'active' ? 'activate' : 'deactivate', 'company', id, before, after, req.body?.reason || null);
  res.json(after);
});

const companyColumns = db.prepare('PRAGMA table_info(companies)').all();
if (!companyColumns.some((column) => column.name === 'settings_json')) {
  db.exec("ALTER TABLE companies ADD COLUMN settings_json TEXT");
}

function requireCompanyAdmin(req, res) {
  if (!['Platform Super Admin', 'Company Admin / Owner'].includes(req.user.role)) {
    error(res, 403, 'forbidden', 'Company Admin access required');
    return false;
  }
  return true;
}

app.get('/api/v1/company/settings', (req, res) => {
  if (!requireCompanyAdmin(req, res)) return;
  const company = db.prepare('SELECT id,name,legal_name,code,status,settings_json FROM companies WHERE id=?').get(req.user.companyId);
  if (!company) return error(res, 404, 'not_found', 'Company not found');
  let settings = {};
  try { settings = JSON.parse(company.settings_json || '{}'); } catch {}
  res.json({ id: company.id, name: company.name, legalName: company.legal_name, code: company.code, status: company.status, settings });
});

app.patch('/api/v1/company/settings', (req, res) => {
  if (!requireCompanyAdmin(req, res)) return;
  const b = req.body || {};
  const before = db.prepare('SELECT * FROM companies WHERE id=?').get(req.user.companyId);
  if (!before) return error(res, 404, 'not_found', 'Company not found');
  const name = String(b.name || before.name).trim();
  const settings = JSON.stringify(b.settings || {});
  db.prepare('UPDATE companies SET name=?,legal_name=?,settings_json=?,updated_at=CURRENT_TIMESTAMP WHERE id=?')
    .run(name, String(b.legalName || name).trim(), settings, req.user.companyId);
  const after = db.prepare('SELECT * FROM companies WHERE id=?').get(req.user.companyId);
  audit(req.user.sub, 'update', 'company_settings', req.user.companyId, before, after);
  res.json({ id: after.id, name: after.name, legalName: after.legal_name, code: after.code, status: after.status, settings: b.settings || {} });
});

app.get('/api/v1/company/users', (req, res) => {
  if (!requireCompanyAdmin(req, res)) return;
  const rows = db.prepare('SELECT id,name,email,role,created_at FROM users WHERE company_id=? ORDER BY id DESC').all(req.user.companyId);
  res.json({ data: rows, pagination: { page: 1, pageSize: rows.length, total: rows.length } });
});

app.post('/api/v1/company/users', (req, res) => {
  if (!requireCompanyAdmin(req, res)) return;
  const b = req.body || {};
  const name = String(b.name || '').trim();
  const email = String(b.email || '').toLowerCase().trim();
  const role = String(b.role || '').trim();
  const password = String(b.password || '');
  if (!name || !email || !role || password.length < 8) return error(res, 422, 'validation_failed', 'Name, email, role and a password of at least 8 characters are required');
  if (db.prepare('SELECT id FROM users WHERE email=?').get(email)) return error(res, 409, 'conflict', 'Email already exists');
  const roleRow = db.prepare('SELECT id FROM roles WHERE company_id=? AND name=?').get(req.user.companyId, role);
  if (!roleRow && role !== 'Platform Super Admin') {
    db.prepare('INSERT OR IGNORE INTO roles(company_id,name) VALUES(?,?)').run(req.user.companyId, role);
  }
  const result = db.prepare('INSERT INTO users(company_id,name,email,password_hash,role) VALUES(?,?,?,?,?)')
    .run(req.user.companyId, name, email, passwordHash(password), role);
  const row = db.prepare('SELECT id,name,email,role,created_at FROM users WHERE id=?').get(Number(result.lastInsertRowid));
  audit(req.user.sub, 'create', 'company_user', row.id, null, row);
  res.status(201).json(row);
});

app.patch('/api/v1/company/users/:id/role', (req, res) => {
  if (!requireCompanyAdmin(req, res)) return;
  const id = Number(req.params.id);
  const role = String(req.body?.role || '').trim();
  if (!role) return error(res, 422, 'validation_failed', 'Role is required');
  const before = db.prepare('SELECT id,name,email,role FROM users WHERE id=? AND company_id=?').get(id, req.user.companyId);
  if (!before) return error(res, 404, 'not_found', 'User not found');
  db.prepare('INSERT OR IGNORE INTO roles(company_id,name) VALUES(?,?)').run(req.user.companyId, role);
  db.prepare('UPDATE users SET role=? WHERE id=? AND company_id=?').run(role, id, req.user.companyId);
  const assignedRole = db.prepare('SELECT id FROM roles WHERE company_id=? AND name=?').get(req.user.companyId, role);
  if (assignedRole) {
    db.prepare('DELETE FROM role_user WHERE company_id=? AND user_id=?').run(req.user.companyId, id);
    db.prepare('INSERT INTO role_user(company_id,role_id,user_id) VALUES(?,?,?)').run(req.user.companyId, assignedRole.id, id);
    db.prepare('UPDATE company_users SET role_id=?,status=? WHERE company_id=? AND user_id=?').run(assignedRole.id, 'active', req.user.companyId, id);
  }
  const after = db.prepare('SELECT id,name,email,role FROM users WHERE id=?').get(id);
  audit(req.user.sub, 'update', 'company_user_role', id, before, after);
  res.json(after);
});

app.get('/api/v1/company/approval-matrices', (req, res) => {
  if (!requireCompanyAdmin(req, res)) return;
  const rows = db.prepare('SELECT * FROM approval_matrices WHERE company_id=? ORDER BY document_type,sequence_no').all(req.user.companyId);
  res.json({ data: rows, pagination: { page: 1, pageSize: rows.length, total: rows.length } });
});

app.post('/api/v1/company/approval-matrices', (req, res) => {
  if (!requireCompanyAdmin(req, res)) return;
  const b = req.body || {};
  const documentType = String(b.documentType || '').trim();
  const approverRole = String(b.approverRole || '').trim();
  if (!documentType || !approverRole) return error(res, 422, 'validation_failed', 'Document type and approver role are required');
  const minAmount = Number(b.minAmount || 0);
  const maxAmount = b.maxAmount === '' || b.maxAmount == null ? null : Number(b.maxAmount);
  const result = db.prepare(`INSERT INTO approval_matrices(company_id,document_type,project_id,min_amount,max_amount,approver_role,sequence_no,is_active)
    VALUES(?,?,?,?,?,?,?,1)`).run(req.user.companyId, documentType, b.projectId || null, minAmount, maxAmount, approverRole, Number(b.sequenceNo || 1));
  const row = db.prepare('SELECT * FROM approval_matrices WHERE id=?').get(Number(result.lastInsertRowid));
  audit(req.user.sub, 'create', 'approval_matrix', row.id, null, row);
  res.status(201).json(row);
});

app.delete('/api/v1/company/approval-matrices/:id', (req, res) => {
  if (!requireCompanyAdmin(req, res)) return;
  const id = Number(req.params.id);
  const before = db.prepare('SELECT * FROM approval_matrices WHERE id=? AND company_id=?').get(id, req.user.companyId);
  if (!before) return error(res, 404, 'not_found', 'Approval setting not found');
  db.prepare('DELETE FROM approval_matrices WHERE id=? AND company_id=?').run(id, req.user.companyId);
  audit(req.user.sub, 'delete', 'approval_matrix', id, before, null);
  res.status(204).send();
});

app.patch('/api/v1/projects/:id/budget', (req, res) => {
  const id = Number(req.params.id);
  if (!hasPermission(req.user, 'projects', 'update')) return error(res, 403, 'forbidden', 'Permission denied');
  if (!canActOnProject(req.user, id)) return error(res, 403, 'forbidden', 'Project access denied');
  const budget = Number(req.body?.budget);
  if (!Number.isFinite(budget) || budget < 0) return error(res, 422, 'validation_failed', 'Valid non-negative budget is required');
  const before = db.prepare('SELECT * FROM projects WHERE company_id=? AND id=?').get(req.user.companyId, id);
  if (!before) return error(res, 404, 'not_found', 'Project not found');
  db.prepare('UPDATE projects SET budget=?,updated_at=CURRENT_TIMESTAMP WHERE company_id=? AND id=?').run(budget, req.user.companyId, id);
  const after = db.prepare('SELECT * FROM projects WHERE id=?').get(id);
  audit(req.user.sub, 'update', 'project_budget', id, before, after, req.body?.reason || null);
  res.json(after);
});

app.patch('/api/v1/schedule/tasks/:id/assign', (req, res) => {
  const id = Number(req.params.id);
  if (!hasPermission(req.user, 'projects', 'update')) return error(res, 403, 'forbidden', 'Permission denied');
  const task = db.prepare('SELECT * FROM schedule_tasks WHERE company_id=? AND id=?').get(req.user.companyId, id);
  if (!task) return error(res, 404, 'not_found', 'Schedule task not found');
  if (!canActOnProject(req.user, task.project_id)) return error(res, 403, 'forbidden', 'Project access denied');
  const ownerName = String(req.body?.ownerName || '').trim();
  if (!ownerName) return error(res, 422, 'validation_failed', 'Owner name is required');
  db.prepare('UPDATE schedule_tasks SET owner_name=? WHERE company_id=? AND id=?').run(ownerName, req.user.companyId, id);
  const after = db.prepare('SELECT * FROM schedule_tasks WHERE id=?').get(id);
  audit(req.user.sub, 'assign', 'schedule_task', id, task, after, req.body?.reason || null);
  res.json(after);
});

app.post('/api/v1/labour/attendance', (req, res) => {
  const b = req.body || {}; const projectId = Number(b.projectId || 0);
  if (!hasPermission(req.user, 'projects', 'update')) return error(res, 403, 'forbidden', 'Permission denied');
  if (!projectId || !canActOnProject(req.user, projectId) || !b.workDate || !String(b.workerName || '').trim()) return error(res, 422, 'validation_failed', 'Project, work date and worker name are required');
  const result = db.prepare('INSERT INTO labour_attendance(company_id,project_id,work_date,worker_name,status,headcount,created_by) VALUES(?,?,?,?,?,?,?)')
    .run(req.user.companyId, projectId, b.workDate, b.workerName.trim(), b.status || 'present', Number(b.headcount || 1), req.user.sub);
  const row = db.prepare('SELECT * FROM labour_attendance WHERE id=?').get(Number(result.lastInsertRowid)); audit(req.user.sub, 'create', 'labour_attendance', row.id, null, row); res.status(201).json(row);
});

app.post('/api/v1/material-requests', (req, res) => {
  const b = req.body || {}; const projectId = Number(b.projectId || 0);
  if (!hasPermission(req.user, 'inventory', 'view') && !hasPermission(req.user, 'projects', 'update')) return error(res, 403, 'forbidden', 'Permission denied');
  if (!projectId || !canActOnProject(req.user, projectId) || !b.requestNo || !b.material) return error(res, 422, 'validation_failed', 'Project, request number and material are required');
  const result = db.prepare('INSERT INTO material_requests(company_id,project_id,request_no,material,quantity,unit,required_date,state,created_by) VALUES(?,?,?,?,?,?,?,?,?)')
    .run(req.user.companyId, projectId, b.requestNo, b.material, Number(b.quantity || 0), b.unit || null, b.requiredDate || null, b.state || 'draft', req.user.sub);
  const row = db.prepare('SELECT * FROM material_requests WHERE id=?').get(Number(result.lastInsertRowid)); audit(req.user.sub, 'create', 'material_request', row.id, null, row); res.status(201).json(row);
});

app.get('/api/v1/material-requests', (req, res) => {
  const rows = db.prepare('SELECT * FROM material_requests WHERE company_id=? ORDER BY id DESC').all(req.user.companyId); res.json({ data: rows, pagination: { page: 1, pageSize: rows.length, total: rows.length } });
});

app.post('/api/v1/vendor-quotations', (req, res) => {
  const b = req.body || {}; const projectId = Number(b.projectId || 0);
  if (!hasPermission(req.user, 'finance', 'view') && !hasPermission(req.user, 'inventory', 'view')) return error(res, 403, 'forbidden', 'Permission denied');
  if (!projectId || !canActOnProject(req.user, projectId) || !b.quotationNo || !b.vendorName) return error(res, 422, 'validation_failed', 'Project, quotation number and vendor are required');
  const result = db.prepare('INSERT INTO vendor_quotations(company_id,project_id,quotation_no,vendor_name,amount,valid_until,state) VALUES(?,?,?,?,?,?,?)')
    .run(req.user.companyId, projectId, b.quotationNo, b.vendorName, Number(b.amount || 0), b.validUntil || null, b.state || 'draft');
  const row = db.prepare('SELECT * FROM vendor_quotations WHERE id=?').get(Number(result.lastInsertRowid)); audit(req.user.sub, 'create', 'vendor_quotation', row.id, null, row); res.status(201).json(row);
});

app.post('/api/v1/purchase-orders', (req, res) => {
  const b = req.body || {}; const projectId = Number(b.projectId || 0);
  if (!hasPermission(req.user, 'inventory', 'view') && !hasPermission(req.user, 'finance', 'view')) return error(res, 403, 'forbidden', 'Permission denied');
  if (!projectId || !canActOnProject(req.user, projectId) || !b.poNo || !b.vendorName) return error(res, 422, 'validation_failed', 'Project, PO number and vendor are required');
  const result = db.prepare('INSERT INTO purchase_orders(company_id,project_id,po_no,vendor_name,amount,due_date,state,created_by) VALUES(?,?,?,?,?,?,?,?)')
    .run(req.user.companyId, projectId, b.poNo, b.vendorName, Number(b.amount || 0), b.dueDate || null, b.state || 'draft', req.user.sub);
  const row = db.prepare('SELECT * FROM purchase_orders WHERE id=?').get(Number(result.lastInsertRowid)); audit(req.user.sub, 'create', 'purchase_order', row.id, null, row); res.status(201).json(row);
});

app.get('/api/v1/purchase-orders', (req, res) => {
  const rows = db.prepare('SELECT * FROM purchase_orders WHERE company_id=? ORDER BY id DESC').all(req.user.companyId); res.json({ data: rows, pagination: { page: 1, pageSize: rows.length, total: rows.length } });
});

app.post('/api/v1/bills', (req, res) => {
  const b = req.body || {}; const projectId = Number(b.projectId || 0);
  if (!hasPermission(req.user, 'finance', 'create')) return error(res, 403, 'forbidden', 'Permission denied');
  if (!projectId || !canActOnProject(req.user, projectId) || !b.billNo) return error(res, 422, 'validation_failed', 'Project and bill number are required');
  const result = db.prepare('INSERT INTO bills(company_id,project_id,bill_no,party_name,bill_type,amount,paid_amount,state) VALUES(?,?,?,?,?,?,?,?)')
    .run(req.user.companyId, projectId, b.billNo, b.partyName || null, b.billType || 'contractor', Number(b.amount || 0), Number(b.paidAmount || 0), b.state || 'draft');
  const row = db.prepare('SELECT * FROM bills WHERE id=?').get(Number(result.lastInsertRowid)); audit(req.user.sub, 'create', 'bill', row.id, null, row); res.status(201).json(row);
});

app.get('/api/v1/bills', (req, res) => {
  let rows;
  if (req.user.role === 'Contractor / Client') {
    const user = db.prepare('SELECT name FROM users WHERE id=?').get(req.user.sub);
    rows = db.prepare('SELECT * FROM bills WHERE company_id=? AND party_name=? ORDER BY id DESC').all(req.user.companyId, user?.name || '');
  } else {
    rows = db.prepare('SELECT * FROM bills WHERE company_id=? ORDER BY id DESC').all(req.user.companyId);
  }
  res.json({ data: rows, pagination: { page: 1, pageSize: rows.length, total: rows.length } });
});

app.patch('/api/v1/bills/:id/verify', (req, res) => {
  if (!hasPermission(req.user, 'finance', 'post')) return error(res, 403, 'forbidden', 'Bill verification permission denied');
  const id = Number(req.params.id);
  const before = db.prepare('SELECT * FROM bills WHERE company_id=? AND id=?').get(req.user.companyId, id);
  if (!before) return error(res, 404, 'not_found', 'Bill not found');
  const state = req.body?.state === 'rejected' ? 'rejected' : 'verified';
  db.prepare('UPDATE bills SET state=? WHERE id=?').run(state, id);
  const after = db.prepare('SELECT * FROM bills WHERE id=?').get(id);
  audit(req.user.sub, state, 'bill', id, before, after, req.body?.reason || null);
  res.json(after);
});

app.post('/api/v1/site/photos', (req, res) => {
  const b = req.body || {}; const projectId = Number(b.projectId || 0);
  if (!projectId || !canActOnProject(req.user, projectId) || !b.fileName) return error(res, 422, 'validation_failed', 'Project and file name are required');
  if (String(b.fileData || '').length > 2_000_000) return error(res, 413, 'payload_too_large', 'Photo exceeds upload limit');
  const result = db.prepare('INSERT INTO site_photos(company_id,project_id,file_name,file_data,caption,created_by) VALUES(?,?,?,?,?,?)')
    .run(req.user.companyId, projectId, b.fileName, b.fileData || null, b.caption || null, req.user.sub);
  const row = db.prepare('SELECT id,company_id,project_id,file_name,caption,created_by,created_at FROM site_photos WHERE id=?').get(Number(result.lastInsertRowid));
  audit(req.user.sub, 'upload', 'site_photo', row.id, null, row); res.status(201).json(row);
});

app.post('/api/v1/auth/change-password', (req, res) => {
  const currentPassword = String(req.body?.currentPassword || '');
  const newPassword = String(req.body?.newPassword || '');
  if (newPassword.length < 8) return error(res, 422, 'validation_failed', 'New password must be at least 8 characters');
  const row = db.prepare('SELECT * FROM users WHERE id=?').get(req.user.sub);
  if (!row || !passwordVerify(currentPassword, row.password_hash)) return error(res, 401, 'unauthenticated', 'Current password is incorrect');
  db.prepare('UPDATE users SET password_hash=? WHERE id=?').run(passwordHash(newPassword), req.user.sub);
  audit(req.user.sub, 'change_password', 'user', req.user.sub, null, { id: req.user.sub });
  res.json({ message: 'Password changed successfully.' });
});

app.post('/api/v1/auth/logout', (req, res) => {
  audit(req.user.sub, 'logout', 'session', null, null, null);
  res.json({ message: 'Logged out successfully.' });
});

function isCompanyAdmin(user) { return ['Platform Super Admin','Company Admin / Owner'].includes(user.role); }
function isPlatformSuperAdmin(user) { return user?.role === 'Platform Super Admin'; }
function hasPermission(user, module, action) {
  if (isCompanyAdmin(user)) return true;
  const role = db.prepare('SELECT id FROM roles WHERE company_id=? AND name=?').get(user.companyId, user.role);
  if (!role) return false;
  return Boolean(db.prepare(`SELECT 1 FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=? AND p.module=? AND p.action=?`).get(role.id,module,action));
}
function canActOnProject(user, projectId) {
  if (isCompanyAdmin(user)) return true;
  return Boolean(db.prepare('SELECT 1 FROM project_members WHERE company_id=? AND project_id=? AND user_id=?').get(user.companyId,projectId,user.sub));
}

app.get('/api/v1/roles',(req,res)=>{if(!isCompanyAdmin(req.user))return error(res,403,'forbidden','Role management access required');const roles=db.prepare('SELECT id,name FROM roles WHERE company_id=? ORDER BY name').all(req.user.companyId);res.json({data:roles})});

app.get('/api/v1/boq',(req,res)=>{const projectId=Number(req.query.projectId||0);if(!projectId||!canActOnProject(req.user,projectId))return error(res,403,'forbidden','Project access denied');const rows=db.prepare('SELECT * FROM boq_lines WHERE company_id=? AND project_id=? ORDER BY id').all(req.user.companyId,projectId);res.json({data:rows,totalAmount:rows.reduce((sum,row)=>sum+Number(row.amount||0),0)})});
app.post('/api/v1/boq',(req,res)=>{const b=req.body||{};const projectId=Number(b.projectId||0);if(!hasPermission(req.user,'projects','update'))return error(res,403,'forbidden','Permission denied');if(!projectId||!canActOnProject(req.user,projectId)||!b.code||!b.description)return error(res,422,'validation_failed','Project, code and description are required');const quantity=Number(b.quantity||0),rate=Number(b.rate||0),amount=Number((quantity*rate).toFixed(2));try{const result=db.prepare('INSERT INTO boq_lines(company_id,project_id,code,description,unit,quantity,rate,amount,state) VALUES(?,?,?,?,?,?,?,?,?)').run(req.user.companyId,projectId,b.code.trim(),b.description.trim(),b.unit||null,quantity,rate,amount,b.state||'draft');const row=db.prepare('SELECT * FROM boq_lines WHERE id=?').get(Number(result.lastInsertRowid));audit(req.user.sub,'create','boq_line',row.id,null,row);res.status(201).json(row)}catch(e){return error(res,409,'conflict','BOQ line could not be created',{reason:String(e.message||e)})}});
app.put('/api/v1/boq/:id',(req,res)=>{const id=Number(req.params.id);const b=req.body||{};if(!hasPermission(req.user,'projects','update'))return error(res,403,'forbidden','Permission denied');const before=db.prepare('SELECT * FROM boq_lines WHERE company_id=? AND id=?').get(req.user.companyId,id);if(!before)return error(res,404,'not_found','BOQ line not found');if(!canActOnProject(req.user,before.project_id))return error(res,403,'forbidden','Project access denied');if(before.state==='approved')return error(res,409,'conflict','Approved BOQ lines cannot be edited');const code=String(b.code||before.code).trim(),description=String(b.description||before.description).trim();if(!code||!description)return error(res,422,'validation_failed','Code and description are required');const quantity=Number(b.quantity??before.quantity),rate=Number(b.rate??before.rate);if(quantity<0||rate<0)return error(res,422,'validation_failed','Quantity and rate must be non-negative');const duplicate=db.prepare('SELECT id FROM boq_lines WHERE company_id=? AND project_id=? AND code=? AND id<>?').get(req.user.companyId,before.project_id,code,id);if(duplicate)return error(res,409,'conflict','BOQ code already exists');db.prepare('UPDATE boq_lines SET code=?,description=?,unit=?,quantity=?,rate=?,amount=?,state=? WHERE id=?').run(code,description,b.unit??before.unit,quantity,rate,Number((quantity*rate).toFixed(2)),b.state||before.state,id);const after=db.prepare('SELECT * FROM boq_lines WHERE id=?').get(id);audit(req.user.sub,'update','boq_line',id,before,after);res.json(after)});
app.delete('/api/v1/boq/:id',(req,res)=>{const id=Number(req.params.id);if(!hasPermission(req.user,'projects','update'))return error(res,403,'forbidden','Permission denied');const before=db.prepare('SELECT * FROM boq_lines WHERE company_id=? AND id=?').get(req.user.companyId,id);if(!before)return error(res,404,'not_found','BOQ line not found');if(!canActOnProject(req.user,before.project_id))return error(res,403,'forbidden','Project access denied');if(before.state==='approved')return error(res,409,'conflict','Approved BOQ lines cannot be deleted');db.prepare('DELETE FROM boq_lines WHERE id=?').run(id);audit(req.user.sub,'delete','boq_line',id,before,null);res.status(204).send()});

app.get('/api/v1/budget-variations',(req,res)=>{const projectId=Number(req.query.projectId||0);if(!projectId||!canActOnProject(req.user,projectId))return error(res,403,'forbidden','Project access denied');const rows=db.prepare('SELECT * FROM budget_variations WHERE company_id=? AND project_id=? ORDER BY id DESC').all(req.user.companyId,projectId);res.json({data:rows,pagination:{page:1,pageSize:rows.length,total:rows.length}})});
app.post('/api/v1/budget-variations',(req,res)=>{const b=req.body||{};const projectId=Number(b.projectId||0);if(!hasPermission(req.user,'projects','update'))return error(res,403,'forbidden','Permission denied');if(!projectId||!canActOnProject(req.user,projectId)||!b.variationNo||!b.reason)return error(res,422,'validation_failed','Project, variation number and reason are required');try{const result=db.prepare('INSERT INTO budget_variations(company_id,project_id,variation_no,reason,cost_impact,contract_impact,quantity_change,rate_change,time_impact,state) VALUES(?,?,?,?,?,?,?,?,?,?)').run(req.user.companyId,projectId,b.variationNo,b.reason,Number(b.costImpact||0),Number(b.contractImpact||0),Number(b.quantityChange||0),Number(b.rateChange||0),Number(b.timeImpact||0),b.state||'draft');const row=db.prepare('SELECT * FROM budget_variations WHERE id=?').get(Number(result.lastInsertRowid));audit(req.user.sub,'create','budget_variation',row.id,null,row);res.status(201).json(row)}catch(e){return error(res,409,'conflict','Variation could not be created',{reason:String(e.message||e)})}});
app.put('/api/v1/budget-variations/:id',(req,res)=>{const id=Number(req.params.id);const b=req.body||{};const before=db.prepare('SELECT * FROM budget_variations WHERE company_id=? AND id=?').get(req.user.companyId,id);if(!before)return error(res,404,'not_found','Variation not found');if(!canActOnProject(req.user,before.project_id))return error(res,403,'forbidden','Project access denied');if(before.state==='approved')return error(res,409,'conflict','Approved variations cannot be edited');db.prepare('UPDATE budget_variations SET variation_no=?,reason=?,cost_impact=?,contract_impact=?,quantity_change=?,rate_change=?,time_impact=?,state=? WHERE id=?').run(b.variationNo||before.variation_no,b.reason||before.reason,Number(b.costImpact??before.cost_impact),Number(b.contractImpact??before.contract_impact),Number(b.quantityChange??before.quantity_change),Number(b.rateChange??before.rate_change),Number(b.timeImpact??before.time_impact),b.state||before.state,id);const after=db.prepare('SELECT * FROM budget_variations WHERE id=?').get(id);audit(req.user.sub,'update','budget_variation',id,before,after);res.json(after)});
app.delete('/api/v1/budget-variations/:id',(req,res)=>{const id=Number(req.params.id);const before=db.prepare('SELECT * FROM budget_variations WHERE company_id=? AND id=?').get(req.user.companyId,id);if(!before)return error(res,404,'not_found','Variation not found');if(!canActOnProject(req.user,before.project_id))return error(res,403,'forbidden','Project access denied');if(before.state==='approved')return error(res,409,'conflict','Approved variations cannot be deleted');db.prepare('DELETE FROM budget_variations WHERE id=?').run(id);audit(req.user.sub,'delete','budget_variation',id,before,null);res.status(204).send()});
app.use((req,res)=>error(res,404,'not_found','Endpoint not found'));
app.use((err, req, res, next) => { console.error('Unhandled API error:', err?.message || 'unknown'); return error(res, 500, 'server_error', 'An unexpected server error occurred'); });
const server=app.listen(port, process.env.HOST || '0.0.0.0',()=>console.log(`BuildTrack API listening on port ${port}`));
process.on('SIGTERM',()=>{server.close(()=>db.close())});

for (const user of db.prepare('SELECT id,company_id,role FROM users').all()) {
  const role = db.prepare('SELECT id FROM roles WHERE company_id=? AND name=?').get(user.company_id, user.role);
  db.prepare('INSERT OR IGNORE INTO company_users(company_id,user_id,role_id,status) VALUES(?,?,?,?)')
    .run(user.company_id, user.id, role?.id || null, 'active');
  if (role) db.prepare('INSERT OR IGNORE INTO role_user(company_id,role_id,user_id) VALUES(?,?,?)')
    .run(user.company_id, role.id, user.id);
}

app.post('/api/v1/boq/approve',(req,res)=>{const projectId=Number(req.body?.projectId||0);if(!hasPermission(req.user,'approvals','approve'))return error(res,403,'forbidden','Permission denied');if(!projectId||!canActOnProject(req.user,projectId))return error(res,403,'forbidden','Project access denied');db.prepare("UPDATE boq_lines SET state='approved' WHERE company_id=? AND project_id=?").run(req.user.companyId,projectId);audit(req.user.sub,'approve','boq',projectId,null,{projectId,state:'approved'});res.json({projectId,state:'approved'})});
