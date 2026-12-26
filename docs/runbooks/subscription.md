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
Not covered yet: access rules per status (P6-03), cancel/expire, creating the charge or payment link at the provider.

## Provider webhooks and reconciliation (P6-02)

The platform's own Midtrans/Xendit account pays subscription invoices. Set `MIDTRANS_BILLING_SERVER_KEY` and `XENDIT_BILLING_CALLBACK_TOKEN`
(never a tenant's gateway keys) and point the provider at `https://<central domain>/billing/webhooks/midtrans` or `/xendit`.
The provider must use the **invoice number** as `order_id` (Midtrans) / `external_id` (Xendit), and the amount must equal the invoice amount.

- Each verified notification is stored once in `billing_webhook_events`, unique per (provider, event id); redelivery only bumps `received_count`.
- `paid` with the right amount settles the invoice through `SubscriptionLifecycle::markInvoicePaid` (a second paid event for the same invoice settles nothing).
  `pending`/`failed` are stored and ignored, so a late `expire` cannot undo a payment.
- Always answered 200 once verified, even for problems, so the provider does not retry forever. Problems are stored with an outcome and logged:
  `invoice_not_found`, `amount_mismatch`, `invoice_not_payable` (void invoice), `reference_conflict` (provider reference already on another invoice).

```bash
docker compose exec app php artisan subscriptions:reconcile   # exit 1 when there is an error finding
```

| Finding | Severity | Meaning |
|---|---|---|
| `problem_event` | error | a notification could not be applied (outcomes above): check with the provider, then settle by hand with `subscriptions:mark-paid` or void |
| `paid_without_event` | error | invoice has a provider reference but no stored paid notification |
| `applied_but_not_paid` | error | a notification is marked applied but its invoice is not paid |
| `paid_event_unapplied` | error | a paid notification with the right amount exists but the invoice is still open |
| `manual_payment` | info | paid by hand (no provider reference) |
| `redelivered` | info | the provider delivered the same event more than once; handled once |
