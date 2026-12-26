<?php

/*
|--------------------------------------------------------------------------
| Backups and ops monitoring (P6-04)
|--------------------------------------------------------------------------
|
| Targets from docs/runbooks/cutover-recovery.md §2: RPO 24 h (nightly), retention 30 days.
| Dumps go to a Laravel filesystem disk so the destination can change without code:
| the default `backups` disk is a local folder outside the web root; point BACKUP_DISK at an
| S3-compatible disk (and install its flysystem package) for the off-site copy.
|
*/

return [
    // Filesystem disk (config/filesystems.php) that receives the dumps.
    'disk' => env('BACKUP_DISK', 'backups'),

    // Completed backups older than this are deleted, except the newest one of each database.
    'retention_days' => (int) env('BACKUP_RETENTION_DAYS', 30),

    // A database whose newest completed backup is older than this counts as stale (nightly + slack).
    'stale_after_hours' => (int) env('BACKUP_STALE_AFTER_HOURS', 26),

    // Warn when no backup was restored in a drill for this long (runbook: once per quarter).
    'drill_warn_after_days' => (int) env('BACKUP_DRILL_WARN_AFTER_DAYS', 95),

    // pg_dump / pg_restore must be the same major version as the server (PostgreSQL 17).
    'pg_dump' => env('BACKUP_PG_DUMP', 'pg_dump'),
    'pg_restore' => env('BACKUP_PG_RESTORE', 'pg_restore'),
    'timeout_seconds' => (int) env('BACKUP_TIMEOUT', 1800),

    // Folder that holds storage/tenant<slug>/ (uploads). Archived together with the tenant dump.
    'tenant_files_root' => env('BACKUP_TENANT_FILES_ROOT', base_path('storage')),

    // Alerts (ops:check): always logged as an error; also e-mailed when this address is set.
    'alert_email' => env('OPS_ALERT_EMAIL'),

    // The scheduler writes a heartbeat every minute; older than this means it stopped.
    'scheduler_stale_minutes' => (int) env('OPS_SCHEDULER_STALE_MINUTES', 10),
];
