# Runbook: subscription lifecycle (P6-01)

Central database only (`subscriptions`, `subscription_invoices`). Code: `app/Domain/Platform/Billing/SubscriptionLifecycle.php`.

## States

```text
trialing --trial ends, invoice unpaid--> past_due --past_due_days--> grace --grace_days--> suspended
active   --period ends, invoice unpaid--> past_due
past_due | grace | suspended --invoice paid--> active      (from suspended: reactivated, new period starts at payment time)
```

- The invoice is issued when the trial or the paid period ends; `due_at` is that moment. The past_due and grace clocks start from `due_at`.
- A plan with price 0 never waits: its invoice is paid when issued and the subscription becomes (or stays) `active`.
- `plan_snapshot` on the invoice keeps plan code, name, price, interval and the period it bought; changing the plan later never rewrites history.
- Every move writes a `platform_audit_events` row (`subscription.past_due`, `.grace`, `.suspended`, `.activated`, `.recovered`, `.reactivated`, `.renewed`, `.invoice_issued`).
- Moving to `suspended` only changes `subscriptions.status`; `tenants.status` is untouched. What each status may use is the capability check (P6-03).

## Operating it

| Need | Command |
|---|---|
| Run the clock now (also scheduled hourly) | `docker compose exec app php artisan subscriptions:advance` |
| Settle an invoice by hand (until the P6-02 webhook) | `docker compose exec app php artisan subscriptions:mark-paid INV-20270115-1-001 --provider-ref=<ref>` |

Both are safe to repeat. Durations: `config/subscription.php` (`SUBSCRIPTION_PAST_DUE_DAYS`, default 3; `SUBSCRIPTION_GRACE_DAYS`, default 7); trial length: `tenancy.trial_days` (default 14).
Not covered yet: provider webhook and reconciliation (P6-02), access rules per status (P6-03), cancel/expire.

## Access per status and plan limits (P6-03)

| Status | Capabilities | What users see |
|---|---|---|
| trialing, active | everything the plan has | nothing |
| past_due, grace | everything the plan has (no restriction) | warning banner on every dashboard page with the date the service will be suspended (`suspends_at`); the invoice number only for the account owner (super-admin) |
| suspended, cancelled, expired, no subscription | none | login still works; every dashboard page redirects to `/dashboard/subscription` (status, open invoice for the owner); JSON requests get 403; public QR API stays 404; data is untouched |

- Gate: `subscription` middleware (`EnsureSubscriptionGrants`) on the dashboard group. Login, logout, profile and the subscription page are exempt. Each business route is still denied by its own `capability:` middleware.
- Paying the invoice (`subscriptions:mark-paid`, or the webhook of P6-02) reactivates the subscription and access returns on the next request.
- Limits: `plans.limits` keys `outlets` (active outlets) and `users`. Creating an outlet, switching an inactive outlet on, creating a user from the dashboard, or public registration is refused with a validation error once the limit is reached. Existing outlets and users are never removed or disabled. A plan that does not name a key has no limit on it. Code asks `App\Domain\Shared\Capabilities\PlanLimits`.
- The check counts then inserts without a lock: two simultaneous creations at the limit can both pass. Acceptable for admin-only actions; revisit if limits become billing-critical.
- Not covered: the POS screen (its own layout) does not show the grace banner yet; the cashier sees it on the dashboard pages only.
