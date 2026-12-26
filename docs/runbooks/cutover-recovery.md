# Runbook — Cutover and recovery plan (ADR-0006, PRD Phase 2)

**Status: Approved** (Achmad, 2026-12-12; see the approval block at the end). Facts it relies on: PostgreSQL 17 is the only supported engine (ADR-0006);
there is **no production data** on the old MySQL baseline, so "cutover" means standing up the PostgreSQL environment and provisioning tenants fresh;
each tenant has its own database `pos_t_<slug>` (ADR-0002).

## 1. Cutover (first environment)

1. Provision PostgreSQL 17 (same major as `docker-compose.yml`), create the application role without superuser but with `CREATEDB` (`docker/postgres/init.sql` is the reference).
2. `php artisan migrate --force` (central), then `php artisan tenant:create <slug> … --admin-email=…` for the **pilot tenant only**.
3. CI must be green on the release commit (`.github/workflows/ci.yml`: Pint, full test suite on PostgreSQL, frontend build, tenant backup/restore).
4. Run the reconciliation SQL ([reconciliation.md](reconciliation.md)) on the pilot tenant after its first real business day; then onboard further tenants in batches.
5. Rollback checkpoint = the backup taken immediately before each step that changes data (see §2). Before the first tenant holds real data, rollback = recreate the tenant (`tenant:create --resume` / drop database).

## 2. Backups

| What | How | When |
|---|---|---|
| Tenant database | `pg_dump -Fc pos_t_<slug>` (custom format) | nightly, and **before every `tenants:migrate`** |
| Central database | `pg_dump -Fc pos_central` | nightly |
| Tenant files | `storage/tenant<slug>/` (uploads) | with the tenant dump |

Approved targets:

| Target | Value |
|---|---|
| RPO | ≤ 24 h (nightly `pg_dump` per tenant and central; WAL archiving for ≤ 1 h is revisited in Phase 6) |
| RTO | ≤ 4 h per tenant |
| Retention | 30 days |
| Off-site target | S3-compatible object storage; provider chosen in Phase 6 |

The scheduled implementation (nightly `backups:run`, retention, `backups:drill`, `ops:check`) is described in [backups.md](backups.md).

## 3. Restore

- One tenant: restore the dump into a **new** database, verify (row counts + reconciliation), then repoint/rename; never restore over a live database.
  `scripts/ci/tenant-backup-restore-check.sh` is the executable rehearsal of exactly this and also proves a tenant's dump contains no other tenant's data.
- Restore drill: run the script in CI on every change, and a manual drill with a real dump on staging each quarter.

## 4. Failed migration or provisioning

- `tenant:create` failure: `tenant:create --resume <slug>` (idempotent, last step recorded in `provisioning_runs`).
- `tenants:migrate` failure on a tenant: stop the rollout, restore that tenant from the pre-migration dump into a new DB, fix forward, retry. Other tenants are unaffected (separate databases).
- After PostgreSQL is the system of record there is no reverse path to MySQL; recovery is **forward-only**: restore + migrate forward (ADR-0006).

## 5. Decisions (resolved 2026-12-12)

- RPO/RTO/retention/off-site target: see §2.
- Restore drill: automated in CI on every pull request; manual per-tenant drill on staging once per quarter.
- On call for restores: Achmad.

## Approval

| | |
|---|---|
| Approved by | Achmad|
| Date | 12/12/2026 |
| Notes | If the backups neededs frequently, we'll skip in the start launch and will be re-discuss for next version for backups DB method |
