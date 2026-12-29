# BuildTrack – Company Implementation Package

This package keeps the existing frontend, PHP domain/service source, and Node.js API, and adds a Laravel 12 API foundation. Laravel and Node.js are separate services in this delivery.

## Architecture / current scope

- **Frontend:** existing HTML/CSS/JS and Vue application source.
- **Laravel API (`backend-laravel/`):** Laravel 12 + Sanctum authentication, health check, company-scoped project CRUD, MySQL migrations, validation, and feature-test scaffolding.
- **Node.js API (`backend-api/`):** existing construction workflows (projects, schedule/DPR, BOQ/budget, approvals, inventory, finance, quality and reports) retained. Security hardening applied to JWT secret handling, token expiry/signature verification, CORS allowlist, JSON size, response headers, authentication rate limiting, public role assignment and password reset.
- **Existing PHP domain files (`backend/`):** retained from the original submission; these are not yet fully wired into the Laravel service container/routes. They are reference/domain implementation material, not proof that every module is runnable in Laravel.

**Important integration boundary:** Laravel Sanctum identities and Node JWT identities are not yet synchronized. Do not assume one login token works on both APIs. Node remains directly authenticated through its own API. A production single-sign-on/service-token exchange, tenant provisioning, and shared project identity mapping are still required before unified workflows.

## Requirements

- PHP 8.2+ and Composer 2
- MySQL 8+
- Node.js 22.13+ (Node API uses the built-in `node:sqlite` module)
- Docker Desktop (optional)

## Run Node.js API (Windows PowerShell)

```powershell
cd backend-api
npm ci
$env:JWT_SECRET = [Convert]::ToBase64String((1..48 | ForEach-Object { Get-Random -Maximum 256 }))
$env:CORS_ORIGINS = 'http://localhost:5173,http://127.0.0.1:5173'
npm run migrate
npm run seed
npm test
npm start
```

Health: `http://localhost:3001/api/v1/health`

## Run Laravel API (Windows PowerShell)

First create a MySQL database named `buildtrack_laravel` (the Compose setup provisions it separately from the original `cms` database) and set DB credentials in `backend-laravel/.env`.

```powershell
cd backend-laravel
Copy-Item .env.example .env
composer install
php artisan key:generate
php artisan migrate
php artisan test
php artisan serve --host=127.0.0.1 --port=8000
```

Health: `http://localhost:8000/api/v1/health`

## Laravel API endpoints

- `GET /api/v1/health`
- `POST /api/v1/auth/register` (always creates Project Manager; never accepts an elevated role)
- `POST /api/v1/auth/login`
- `POST /api/v1/auth/logout` (Sanctum bearer token)
- `GET /api/v1/me`
- `GET|POST /api/v1/projects`
- `GET|PUT|PATCH|DELETE /api/v1/projects/{project}`

## Docker Compose

1. Copy root `.env.example` to `.env` and replace all placeholders.
2. Generate a Laravel key: `cd backend-laravel; composer install; php artisan key:generate --show` and put the displayed `base64:...` value in root `.env` as `LARAVEL_APP_KEY`.
3. Set a random `JWT_SECRET` of at least 32 characters.
4. From the repository root run `docker compose up --build -d`.

The current Compose file is a local/acceptance deployment topology. It is not a hardened production topology: use a managed secret store, TLS reverse proxy, external database backups, persistent volumes, restricted network exposure, monitoring and an appropriate PHP-FPM/web-server setup before production.

## Tests and validation

- Node tests: `cd backend-api && npm ci && npm test`
- Laravel tests: `cd backend-laravel && composer install && php artisan test`
- PHP syntax check: `Get-ChildItem backend-laravel -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }`

Tests were **not executed in the packaging environment**: npm dependency installation did not complete within the available execution window, and Composer is not installed in that environment. PHP syntax checks were performed for the Laravel source files. Run the commands above on the development machine and attach the output as CI evidence.

## Security / production release gates

- Replace all credentials and rotate any secrets that may have appeared in prior local files.
- Never commit `.env`, database files, runtime folders, `node_modules`, `vendor`, access tokens or private keys.
- Enforce HTTPS, restrictive CORS, reverse-proxy rate limits, request logging with secret redaction, database least privilege and automated backups.
- Configure verified email-based password reset before enabling it. Node reset endpoint intentionally responds `501 not_configured`; it no longer accepts an unauthenticated `newPassword`.
- Create admin users only through a controlled, audited operator/invitation flow.
- Complete cross-company authorization tests for every Node endpoint; review hard-coded tenant defaults and all raw SQL paths.
- Complete Laravel/Node identity synchronization and shared tenant/project mapping.
- Run dependency audits, static analysis, API integration tests, restore drills, load tests and independent penetration testing.

**Release status: NOT PRODUCTION READY.** This is an implementation foundation and security-hardening pass, not a production sign-off.
