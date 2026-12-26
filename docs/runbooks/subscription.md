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
