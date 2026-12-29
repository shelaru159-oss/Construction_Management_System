# Local Docker deployment

This Compose setup serves the static HTML pages and the production-built Vue app, and starts MySQL 8.4 with the starter schema. It is for local development/demo use only; it is not a production deployment.

## Start

1. Install Docker Desktop with the Compose plugin and start its engine.
2. Copy `.env.example` to `.env`; replace both database passwords with unique local values. Do not commit `.env`.
3. From the repository root, run `docker compose up --build -d`.
4. Open `http://localhost:8080/` for the static pages or `http://localhost:8080/app/` for the Vue build.
5. MySQL is available only on the local machine at `127.0.0.1:3307`; the Compose network hostname is `database`, port `3306`.
6. Stop the services with `docker compose down`. The named database volume is retained. To discard the local database and re-run schema initialization, use `docker compose down -v` (destructive).

The schema mount is processed only when MySQL initializes an empty data directory. Editing `database/schema.sql` later does not migrate an existing volume; use a deliberate migration or reset the local volume.

## Deployment boundary / blockers

- The PHP files under `backend/` are Laravel-style source fragments, not a runnable Laravel application in this workspace snapshot. There is no root `composer.json`, `artisan`, Laravel bootstrap, route registration, or executable API entrypoint. Therefore this Compose configuration deliberately does not publish an API container, and the browser UI is not connected to a live backend.
- The web container contains only `frontend/` and the compiled `vue-app/`. It does not copy PHP source, SQL schema, or environment files into Nginx's document root.
- The database is initialized from the starter SQL schema but no application service consumes it in this setup.
- Do not expose this Compose stack to the public internet. It has no production TLS termination, managed secrets, backup/restore automation, hardened MySQL network policy, or production observability. A production rollout needs a complete Laravel application and its dependencies, verified auth/error/throttle behavior, TLS and secret management, persistent storage policy, and a tested backup/restore plan.

## Checks

After startup, check service state with `docker compose ps`; inspect logs with `docker compose logs web database`. The web health check requests `/healthz`. For a production-quality release, separately test deep links under `/app/`, static-page navigation, representative mobile browsers, and the agreed load/recovery targets.