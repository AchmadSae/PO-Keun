# Platform operator audit (P6-05)

Every state-changing action by a platform operator is written to `platform_audit_events` (central DB) with who did it, when, from which IP, and a redacted context. Reading pages is not recorded.

## What is recorded

| Event | Source | Actor |
|---|---|---|
| `platform.login`, `platform.login_failed`, `platform.logout` | `/platform` web | the operator (`platform_user`), or guest for a failed login |
| `tenant.provisioning_started`, `tenant.provisioned`, `tenant.provisioning_failed` | `tenant:create` | CLI identity or `--operator` |
| `tenant.admin_password_reset` | `tenant:reset-admin-password` | CLI identity or `--operator` |
| `tenant.profile_backfilled` | `tenant:backfill-profile` | CLI identity or `--operator` |
| `subscription.invoice_marked_paid` + the lifecycle events it causes (`subscription.recovered`, ...) | `subscriptions:mark-paid` | CLI identity or `--operator` |
| `backup.run` | `backups:run --tenant=<slug>` (or `--operator`) | CLI identity or `--operator` |
| `backup.drill` (`result` ok/failed) | `backups:drill <slug>` | CLI identity or `--operator` |
| `subscription.*` transitions, nightly backups | scheduler | `system` |

## Who is the actor on the command line

There is no operator login in a terminal, so:

- Without options the actor is `cli` with `user@host` of the OS account that ran the command (for example `deploy@srv1`).
- `--operator=<email>` attributes the action to an active platform operator (`platform_user`). An unknown or disabled email stops the command before anything changes.
- The scheduler never has an operator, so scheduled work stays `system`.

```bash
docker compose exec app php artisan subscriptions:mark-paid INV-... --operator=ops@example.com
```

## Reading the log

`/platform/audit` (operator login required): newest first, 50 per page, filters for event, tenant, actor (email, id or `user@host`) and date range. Each tenant in `/platform` links to its own events. Every operator sees every event; there are no operator roles yet.

## Guarantees and limits

- **Append-only**: the model refuses update and delete, and a database trigger (`platform_audit_events_append_only`) rejects `UPDATE` and `DELETE` for any client. The only way to alter history is a superuser disabling the trigger, which is itself visible in the DB logs. Retention/archiving is not built; the table only grows.
- **Redaction**: values under keys such as `password`, `token`, `secret`, `api_key`, `signature` are stored as `[redacted]` and redacted again when displayed, so rows written before this card are masked on read too.
- **Not covered**: direct SQL by someone with database access, and changes made outside the platform (for example in the payment provider dashboard).
- Tenant-level activity (cashiers, admins) is in each tenant's own audit log (`/audit-logs`), not here.

Deploying this card needs `php artisan migrate` (central DB only) to install the trigger.
