# Runbook — Tenancy (ADR-0002)

Audience: developers and platform operators running PO-keun locally or on staging.
Every command runs inside the `app` container, because the PHP image there has `pdo_pgsql`:
`docker compose exec app php artisan ...` (or `docker compose run --rm app ...` if the stack is not up).

## First-time setup

```bash
cp .env.example .env
docker compose up -d                      # postgres 17, redis 7, app on :8000, queue worker
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed   # central DB: registry, platform operator (one-time password printed)
docker compose exec app php artisan laravolt:indonesia:seed   # optional: region reference data into central
npm install && npm run dev                # Vite on the host
```

Platform: <http://localhost:8000/platform>. Each tenant has its own host, for example <http://demo.localhost:8000>.

## Create a tenant

```bash
php artisan tenant:create <slug> "<Business Name>" \
  --admin-email=owner@example.com [--plan=starter] [--profile=fnb|retail_store] [--domain=full.domain] [--sample]
```

- The slug is immutable and must match `^[a-z][a-z0-9-]{2,29}$`. Reserved names (`www`, `api`, `admin`, …) are rejected before anything is created.
- The tenant database is `pos_t_<slug>`, with `-` replaced by `_`.
- The admin one-time password is printed **once** and must be changed at first login. It is never logged or stored in central.
- `--sample` loads the demo data seeders. Use it for development only.

### When provisioning fails

Each step is recorded in the central `provisioning_runs` table (`last_step`, `status`, `error_code`). Fix the cause, then run:

```bash
php artisan tenant:create --resume <slug>
```

Every step is idempotent, so resuming never creates a duplicate tenant, domain, database or admin. If the admin was created in an attempt whose output was lost:

```bash
php artisan tenant:reset-admin-password <slug> <email>
```

## Migrations

```bash
php artisan migrate                       # central only (database/migrations)
php artisan tenants:migrate               # every tenant (database/migrations/tenant)
php artisan tenants:migrate --tenants=demo
```

A deploy is not finished until `tenants:migrate` has succeeded for every active tenant (TEN-006).

## Scheduled tenant jobs

Tenant-scoped commands run once per active tenant through `php artisan tenants:each <command>` (see `routes/console.php`).
Suspended and archived tenants are skipped. A tenant whose command throws or returns a non-zero exit code is printed as `[<tenant>] failed`; the other tenants still run, and `tenants:each` itself exits non-zero so the scheduler log shows the failure.

Workers, queue and cache (P3-10, `tests/Feature/Platform/TenantWorkerCacheTest.php`):

- A job dispatched inside a tenant carries `tenant_id` in its payload and runs in that tenant's database, even if the worker process was in another tenant. Dispatch as a statement inside `$tenant->run()` (AGENTS.md gotcha 8).
- Cache calls are tagged per tenant: a key written in tenant A is not visible in B, and `Cache::flush()` in B leaves A alone. This needs a store with tags: `CACHE_STORE=redis` in production. The `database`/`file` stores cannot be used for tenant cache.
- The Redis cases skip locally when Redis is down and fail in CI (`CI=true`).

## Backup and restore one tenant (TEN-007)

Executable rehearsal (also run in CI): `scripts/ci/tenant-backup-restore-check.sh` — dumps one tenant, restores it into a separate database, asserts identical row counts and that nothing of another tenant is in the dump. Locally: `PG_RUNNER=compose ARTISAN_RUNNER=compose PGHOST=127.0.0.1 scripts/ci/tenant-backup-restore-check.sh`. Manual dump of a real tenant: `docker compose exec postgres pg_dump -U postgres -Fc pos_t_<slug_with_underscores> > tenant.dump`. Uploaded files are under `storage/tenant<slug>/` and must be backed up with the dump. Plan and targets: [cutover-recovery.md](cutover-recovery.md); data checks: [reconciliation.md](reconciliation.md).

## Tests

```bash
docker compose run --rm app php artisan test
```

Tests use `pos_central_test` and tenant databases prefixed `pos_test_t_`. These are dropped and rebuilt at the start of every run. The isolation suite is in `tests/Feature/Tenancy`. Any feature that touches tenant data needs an isolation test (PRD §16.2).
