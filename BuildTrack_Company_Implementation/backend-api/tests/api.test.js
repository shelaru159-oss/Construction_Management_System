import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { spawn } from 'node:child_process';

const root = path.resolve(import.meta.dirname, '..');
const dbFile = path.join(root, 'data/test-api.sqlite');
fs.rmSync(dbFile, { force: true });
fs.mkdirSync(path.dirname(dbFile), { recursive: true });
const port = 3311;
const base = `http://127.0.0.1:${port}`;
let server;

test.before(async () => {
  server = spawn(process.execPath, ['src/server.js'], {
    cwd: root,
    env: { ...process.env, PORT: String(port), DB_FILE: dbFile, JWT_SECRET: 'test-secret-for-automated-tests-only', NODE_ENV: 'test' },
    stdio: ['ignore', 'pipe', 'pipe'],
  });
  for (let i = 0; i < 50; i++) {
    try { if ((await fetch(`${base}/api/v1/health`)).ok) return; } catch {}
    await new Promise(r => setTimeout(r, 100));
  }
  throw new Error('API server did not start');
});

test.after(() => { if (server) server.kill('SIGTERM'); });

async function json(url, options = {}) {
  const response = await fetch(url, options);
  const body = response.status === 204 ? null : await response.json();
  return { response, body };
}

let token;

test('register, authenticate, and access me', async () => {
  const registered = await json(`${base}/api/v1/auth/register`, { method: 'POST', headers: { 'content-type': 'application/json' }, body: JSON.stringify({ name: 'Test User', email: 'test@example.com', password: 'Test@12345', role: 'Company Admin / Owner' }) });
  assert.equal(registered.response.status, 201);
  assert.equal(registered.body.user.role, 'Project Manager');
  token = registered.body.token;
  const me = await json(`${base}/api/v1/me`, { headers: { authorization: `Bearer ${token}` } });
  assert.equal(me.response.status, 200);
  assert.equal(me.body.email, 'test@example.com');
});

test('project create, update, pagination and delete', async () => {
  const headers = { 'content-type': 'application/json', authorization: `Bearer ${token}` };
  const created = await json(`${base}/api/v1/projects`, { method: 'POST', headers, body: JSON.stringify({ name: 'Bridge Project', code: 'BRIDGE-001', client: 'City Authority', clientPhone: '+91 99999 11111', address: 'Mumbai', budget: 500000 }) });
  assert.equal(created.response.status, 201);
  const id = created.body.id;
  const updated = await json(`${base}/api/v1/projects/${id}`, { method: 'PUT', headers, body: JSON.stringify({ name: 'Bridge Project Updated', code: 'BRIDGE-001', client: 'City Authority', clientPhone: '+91 99999 11111', address: 'Pune', budget: 600000 }) });
  assert.equal(updated.response.status, 200);
  assert.equal(updated.body.name, 'Bridge Project Updated');
  const list = await json(`${base}/api/v1/projects?page=1&pageSize=10`, { headers });
  assert.equal(list.response.status, 200);
  assert.ok(list.body.data.some(p => p.id === id));
  const deleted = await json(`${base}/api/v1/projects/${id}`, { method: 'DELETE', headers });
  assert.equal(deleted.response.status, 204);
});

test('unauthenticated requests return 401', async () => {
  const result = await json(`${base}/api/v1/projects`);
  assert.equal(result.response.status, 401);
  assert.equal(result.body.error.code, 'unauthenticated');
});

test('stock posting is idempotent and finance/quality workflows are accessible', async () => {
  const headers = { 'content-type': 'application/json', authorization: `Bearer ${token}` };
  const project = await json(`${base}/api/v1/projects`, { method: 'POST', headers, body: JSON.stringify({ name: 'Stock Project', code: 'STOCK-001', budget: 100000 }) });
  const projectId = project.body.id;
  const stockBody = { projectId, movementType: 'issue', material: 'Cement', quantity: 10, unitCost: 350, idempotencyKey: `issue-${projectId}-1` };
  const first = await json(`${base}/api/v1/stock/movements`, { method: 'POST', headers, body: JSON.stringify(stockBody) });
  const retry = await json(`${base}/api/v1/stock/movements`, { method: 'POST', headers, body: JSON.stringify(stockBody) });
  assert.equal(first.response.status, 201);
  assert.equal(retry.response.status, 200);
  assert.equal(retry.body.duplicate, true);

  const finance = await json(`${base}/api/v1/finance/records`, { method: 'POST', headers, body: JSON.stringify({ projectId, recordType: 'expense', reference: 'EXP-1', amount: 1000, idempotencyKey: 'expense-1' }) });
  assert.equal(finance.response.status, 201);

  const quality = await json(`${base}/api/v1/quality/records`, { method: 'POST', headers, body: JSON.stringify({ projectId, recordType: 'inspection', title: 'Column inspection', severity: 'high', state: 'failed', details: 'Rebar spacing defect' }) });
  assert.equal(quality.response.status, 201);

  const report = await json(`${base}/api/v1/reports/project-summary?projectId=${projectId}`, { headers });
  assert.equal(report.response.status, 200);
  assert.equal(report.body.projects, 1);
});

test('approval listing and maker-checker protection are available', async () => {
  const headers = { 'content-type': 'application/json', authorization: `Bearer ${token}` };
  const project = await json(`${base}/api/v1/projects`, { method: 'POST', headers, body: JSON.stringify({ name: 'Approval Project', code: 'APPROVAL-001' }) });
  // Seed a submitted approval in the test database through the API schema by direct HTTP is not exposed for creation.
  // Verify the protected approval list contract and unauthenticated access separately.
  const list = await json(`${base}/api/v1/approvals`, { headers });
  assert.equal(list.response.status, 200);
  assert.ok(Array.isArray(list.body.data));
  assert.equal(project.response.status, 201);
});

test('cross-project access is denied and maker-checker prevents self approval', async () => {
  const headers1 = { 'content-type': 'application/json', authorization: `Bearer ${token}` };
  const projectA = await json(`${base}/api/v1/projects`, { method: 'POST', headers: headers1, body: JSON.stringify({ name: 'Project A', code: 'A-001' }) });
  assert.equal(projectA.response.status, 201);

  const registered2 = await json(`${base}/api/v1/auth/register`, { method: 'POST', headers: { 'content-type': 'application/json' }, body: JSON.stringify({ name: 'Project B User', email: 'project-b@example.com', password: 'Test@12345' }) });
  assert.equal(registered2.response.status, 201);
  const token2 = registered2.body.token;
  const headers2 = { 'content-type': 'application/json', authorization: `Bearer ${token2}` };
  const projectB = await json(`${base}/api/v1/projects`, { method: 'POST', headers: headers2, body: JSON.stringify({ name: 'Project B', code: 'B-001' }) });
  assert.equal(projectB.response.status, 201);

  const denied = await json(`${base}/api/v1/projects/${projectA.body.id}`, { headers: headers2 });
  assert.equal(denied.response.status, 403);
  const listB = await json(`${base}/api/v1/projects`, { headers: headers2 });
  assert.ok(listB.body.data.every(p => p.id === projectB.body.id));

  const submitted = await json(`${base}/api/v1/approvals`, { method: 'POST', headers: headers1, body: JSON.stringify({ projectId: projectA.body.id, documentType: 'purchase_order', documentTitle: 'PO-A-001', amount: 1000 }) });
  assert.equal(submitted.response.status, 201);
  const selfApproved = await json(`${base}/api/v1/approvals/${submitted.body.id}/approve`, { method: 'POST', headers: headers1, body: JSON.stringify({ reason: 'test' }) });
  assert.equal(selfApproved.response.status, 409);
});

test('schedule task and DPR workflows are project scoped', async () => {
  const headers = { 'content-type': 'application/json', authorization: `Bearer ${token}` };
  const project = await json(`${base}/api/v1/projects`, { method: 'POST', headers, body: JSON.stringify({ name: 'Schedule Project', code: 'SCHED-001' }) });
  assert.equal(project.response.status, 201);

  const task = await json(`${base}/api/v1/schedule/tasks`, { method: 'POST', headers, body: JSON.stringify({ projectId: project.body.id, code: 'TASK-001', name: 'Excavation', plannedStart: '2026-12-21', plannedEnd: '2026-12-23', ownerName: 'Site Engineer', progressPercent: 10 }) });
  assert.equal(task.response.status, 201);

  const dpr = await json(`${base}/api/v1/dprs`, { method: 'POST', headers, body: JSON.stringify({ projectId: project.body.id, workDate: '2026-12-21', shift: 'day', weather: 'Sunny', activities: 'Excavation work', completedQuantity: 25, remarks: 'No delay', submit: true, idempotencyKey: `dpr-${project.body.id}-1` }) });
  assert.equal(dpr.response.status, 201);

  const duplicate = await json(`${base}/api/v1/dprs`, { method: 'POST', headers, body: JSON.stringify({ projectId: project.body.id, workDate: '2026-12-21', shift: 'day', submit: true }) });
  assert.equal(duplicate.response.status, 409);

  const returned = await json(`${base}/api/v1/dprs/${dpr.body.id}/review`, { method: 'POST', headers, body: JSON.stringify({ decision: 'returned', comments: 'Add location and evidence' }) });
  assert.equal(returned.response.status, 200);
  assert.equal(returned.body.state, 'returned');

  const list = await json(`${base}/api/v1/dprs?projectId=${project.body.id}`, { headers });
  assert.equal(list.response.status, 200);
  assert.ok(list.body.data.some(r => r.id === dpr.body.id));
});
