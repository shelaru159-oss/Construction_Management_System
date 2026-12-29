# BuildTrack Laravel API

Laravel 12 API service intended to run alongside the existing Express/Node.js API. Laravel currently owns Sanctum authentication and company-scoped project CRUD. The Node.js API remains the existing operational workflow service (DPR, BOQ, stock, finance, approvals, quality and reports). They are separate services and databases in this phase; do not assume automatic user/project synchronization between them.

## Requirements
- PHP 8.2+, Composer 2
- MySQL 8+
- Node.js 22.13+ for the existing Node service (uses `node:sqlite`)

## Setup
```bash
cd backend-laravel
copy .env.example .env   # Windows PowerShell: Copy-Item .env.example .env
composer install
php artisan key:generate
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8000
```
Configure MySQL values in `.env` before migration. Laravel routes are under `/api/v1`.

## Endpoints
- `GET /api/v1/health`
- `POST /api/v1/auth/register` (public signup always creates Project Manager; password confirmation and 12+ chars required)
- `POST /api/v1/auth/login`
- `POST /api/v1/auth/logout` (Sanctum bearer token)
- `GET /api/v1/me`
- `GET|POST /api/v1/projects`
- `GET|PUT|PATCH|DELETE /api/v1/projects/{project}`

## Existing Node.js API
```bash
cd backend-api
npm ci
$env:JWT_SECRET = [Convert]::ToBase64String((1..48 | ForEach-Object { Get-Random -Maximum 256 }))
$env:CORS_ORIGINS = 'http://localhost:5173,http://127.0.0.1:5173'
npm run migrate
npm run seed
npm test
npm start
```
Node listens on `0.0.0.0:$PORT` for container networking. Keep it behind a reverse proxy/firewall; do not expose the service port directly to the public internet. The Node and Laravel identity stores are not synchronized yet. For production SSO / unified identity, implement a signed service-to-service identity exchange before routing protected Node endpoints through Laravel.

## Security notes
- Never commit `.env`, database files, tokens, or private keys.
- Rotate all secrets before deployment; use TLS and a restricted CORS allowlist.
- Node public registration cannot assign elevated roles; admin creation must be an audited operator-only process.
- Node password reset intentionally returns `501 not_configured` until a verified one-time email token flow is deployed. Do not implement password reset by accepting `newPassword` unauthenticated.
- Laravel public registration creates a non-admin role only. Add company invitation / tenant provisioning before multi-company production use.
- Current Laravel scope is a runnable API foundation plus project CRUD, not a completed implementation of every construction workflow in Node.

## Tests
```bash
php artisan test
cd ../backend-api
npm test
```
Run static analysis, dependency audit, migration rollback/restore, load tests and a third-party penetration test before production sign-off.
