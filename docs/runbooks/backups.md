# Runbook: backups and ops monitoring (P6-04)

Targets are the approved ones in [cutover-recovery.md](cutover-recovery.md) §2: RPO 24 h, retention 30 days, restore on a **new** database, never over a live one.
Code: `app/Domain/Platform/Backup/` (backups, drill) and `app/Domain/Platform/Ops/OpsHealth.php`. Run everything in the `app` container (`docker compose exec app php artisan ...`); it carries a `pg_dump` of the same major version as the server (17).

## What runs

| Command | Schedule | What it does |
|---|---|---|
| `backups:run` | daily 02:00 | `pg_dump -Fc` of the central database and of every active or suspended tenant database, one at a time; uploads of each tenant (`storage/tenant<slug>/`) as `-files.tar.gz`; then deletes backups older than the retention |
| `backups:run --tenant=<slug>` | by hand, **before every `tenants:migrate`** | only that tenant; no central dump, no pruning |
| `backups:drill <slug>` | by hand, once per quarter | restores the newest backup of the tenant into a throwaway database `pos_drill_*`, checks the checksum and that it has tables and migrations, drops it, and stamps the backup as verified |
| `ops:check` | hourly | prints the health checks; exit code 1 and an alert when one fails |
| heartbeat | every minute | proves the scheduler is alive (`ops:check` fails when it is older than `OPS_SCHEDULER_STALE_MINUTES`) |

A failure of one database is recorded and reported and never stops the others. Each attempt is a row in the central table `backup_runs`
(status, path, size, sha256 of the dump, safe error summary, `verified_at`). A dump is checked readable (`pg_restore --list`) and compared by size on the backup disk before the run counts as completed.

## Where backups go

The Laravel disk named by `BACKUP_DISK` (default `backups`: `BACKUP_PATH`, default `storage/app/backups`, outside the web root).
**That folder is on the same machine as the database: it is not an off-site copy.** For the off-site target (S3-compatible, cutover-recovery.md §2) add a disk in `config/filesystems.php`,
install its flysystem package, and set `BACKUP_DISK`; no code change is needed. Until then, copy the folder off the server yourself.

Retention: completed backups older than `BACKUP_RETENTION_DAYS` (30) lose their files and get `pruned_at`; the newest completed backup of each database is always kept, however old.

## Monitoring

`/platform` shows the health checks and, per tenant, the newest backup (time, size, fresh / stale / missing / last failed, last verified restore).

| Check | fail | warn |
|---|---|---|
| `backup.central` | no completed backup newer than `BACKUP_STALE_AFTER_HOURS` (26) | the last attempt failed (an older one succeeded) |
| `backup.tenants` | a tenant has no fresh completed backup (tenants created within the window are not due yet) | the last attempt of a tenant failed |
| `scheduler` | heartbeat older than the limit | never recorded |
| `failed_jobs` | - | failed jobs in the last 24 h |
| `restore_drill` | - | no verified restore for `BACKUP_DRILL_WARN_AFTER_DAYS` (95) |

Alerts: every failing `ops:check` is logged as `ops.alert` (error). With `OPS_ALERT_EMAIL` set it is also e-mailed, once per day for the same set of failing checks.
`ops:check` cannot run when the scheduler itself is down: have an external monitor poll the exit code of `php artisan ops:check`, or watch the `scheduler` row on `/platform`.

## Restoring a tenant

1. `docker compose exec app php artisan backups:drill <slug>` proves the newest backup restores. To restore for real, take the path from `backup_runs` (or the folder `YYYY/MM/DD/<slug>-HHMMSS.dump` on the backup disk).
2. `createdb` a **new** database, then `pg_restore --no-owner -d <new_db> <file>`; unpack `-files.tar.gz` into `storage/tenant<slug>/`.
3. Verify with the row counts and the checks in [reconciliation.md](reconciliation.md), then repoint the tenant. The CI script `scripts/ci/tenant-backup-restore-check.sh` is the automated rehearsal of the same steps.

## Not covered

- Point-in-time recovery (WAL archiving): RPO stays 24 h; revisit as cutover-recovery.md §2 says.
- Encryption of dumps at rest and off-site upload: depends on the disk chosen.
- Queue backlog metrics: only failed jobs are checked.
