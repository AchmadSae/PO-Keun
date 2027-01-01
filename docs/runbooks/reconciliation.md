# Runbook — Reconciliation (PRD Phase 2)

Invariants an operator or auditor can verify on **one tenant database** (`pos_t_<slug>`). Each has the SQL used by the executable version in
[`tests/Feature/Core/Reconciliation/ReconciliationInvariantsTest.php`](../../tests/Feature/Core/Reconciliation/ReconciliationInvariantsTest.php),
which CI runs on PostgreSQL on every change. Run them per tenant (never against the central database; it holds no operational data, ADR-0002).

```bash
docker compose exec postgres psql -U pos_app -d pos_t_demo_cafe   # slug hyphens become underscores in the DB name
```

Amounts are integers in rupiah. Rows of other tenants cannot appear here by construction (one database per tenant).

## Invariants

| # | Area | Invariant | Status |
|---|---|---|---|
| a | Transaction | `grand_total = Σ transaction_details.price − discount + shipping_cost` (detail `price` is the **line total**) | enforced by test |
| b | Stock | Per outlet (ADR-0004, P3-02): `product_outlet_settings.stock = Σ(stock_after − stock_before)` over that outlet's `stock_mutations` — opening (`product_create`), sales (`sale`), returns, receiving, supplier returns, opname (F2 fixed by P3-07); and `products.stock = Σ` outlet stock | enforced by test |
| c | Profit | `Σ profits.total = (Σ line − discount − Σ buy_price·qty) − net margin of returned units` per transaction | enforced by test, incl. multi-unit lines and order discount (F1 fixed by P3-06) |
| d | Stock commit | A paid gateway/QR transaction decrements stock **exactly once**, whether a webhook or the cashier's confirmation settles it, and even if they repeat or arrive together; `stock_committed = true` | enforced by test |
| e | Payment | `payment_status`/`payment_reference` match the outcome; gateway `gross_amount = grand_total`; cash sales are `paid` with no reference | enforced by test |
| f | Audit | every `audit_logs.auditable_type` is a morph alias that resolves to a model class | enforced by test |
| g | Isolation | another tenant's database has no rows of this tenant's flows | enforced by test |
| h | Reports per outlet | sales/profit reports and the dashboard count **completed** sales only (`payment_status = paid`, or pay-later with a receivable; pending/failed/expired QR or gateway orders are not revenue), per outlet; the outlets add up to the tenant total (P3-08, `Sales\Services\ReportScope`) | enforced by test (`OutletReportReconciliationTest`) |

### SQL

```sql
-- (a) transactions whose total does not match their lines (expect 0 rows)
SELECT t.id, t.invoice, t.grand_total, sum(d.price) - t.discount + t.shipping_cost AS expected
FROM transactions t JOIN transaction_details d ON d.transaction_id = t.id
GROUP BY t.id HAVING t.grand_total <> sum(d.price) - t.discount + t.shipping_cost;
-- note: loyalty/pricing-rule promotions change grand_total; for those rows compare against the stored promo snapshot instead.

-- (b) stock per outlet not explained by that outlet's ledger (expect 0 rows; ADR-0004, P3-02)
SELECT s.product_id, s.outlet_id, s.stock,
       COALESCE((SELECT sum(m.stock_after - m.stock_before) FROM stock_mutations m
                 WHERE m.product_id = s.product_id AND m.outlet_id = s.outlet_id), 0) AS ledger
FROM product_outlet_settings s
WHERE s.stock <> COALESCE((SELECT sum(m.stock_after - m.stock_before) FROM stock_mutations m
                           WHERE m.product_id = s.product_id AND m.outlet_id = s.outlet_id), 0);

-- (b1) products.stock is the total over outlets (expect 0 rows)
SELECT p.id, p.title, p.stock FROM products p
WHERE p.stock <> COALESCE((SELECT sum(stock) FROM product_outlet_settings WHERE product_id = p.id), 0);

-- (b2) sold quantities missing from the ledger (expect 0 rows): every sale writes one `sale` row per line
SELECT d.transaction_id, d.product_id, d.qty
FROM transaction_details d JOIN transactions t ON t.id = d.transaction_id AND t.stock_committed
WHERE NOT EXISTS (SELECT 1 FROM stock_mutations m WHERE m.reference_type = 'sale' AND m.reference_id = d.transaction_id AND m.product_id = d.product_id);

-- (c) profit per transaction
SELECT t.id, sum(p.total) AS profit FROM transactions t JOIN profits p ON p.transaction_id = t.id GROUP BY t.id;

-- (d) paid gateway/QR transactions that did not commit stock (expect 0 rows)
SELECT id, invoice FROM transactions WHERE payment_status = 'paid' AND origin = 'qr' AND stock_committed = false;

-- (e) paid non-cash transactions without a provider reference (expect 0 rows)
SELECT id, invoice FROM transactions WHERE payment_status = 'paid' AND payment_method <> 'cash' AND payment_reference IS NULL;

-- (h) completed sales per outlet: what the sales report shows for that outlet (P3-08)
SELECT t.outlet_id, count(*) AS orders, sum(t.grand_total) AS revenue
FROM transactions t
WHERE t.payment_status = 'paid' OR EXISTS (SELECT 1 FROM receivables r WHERE r.transaction_id = t.id)
GROUP BY t.outlet_id;

-- (f) audit rows with a type that is not a morph alias (expect 0 rows; aliases: AppServiceProvider::registerMorphMap)
SELECT DISTINCT auditable_type FROM audit_logs WHERE auditable_type LIKE 'App\\%';
```

## Findings from this work (not fixed here)

**F1 — Sales return reverses profit with the line total.** `SalesReturnController` computes `(detail.price − buy_price) × qty_return`, but
`detail.price` is the line total. Selling 3 units (60.000 / cost 45.000) and returning 1 writes −135.000 instead of −15.000.
One-unit lines (the only case the old tests covered) are right. Reproduction: `test_return_profit_reversal_for_multi_unit_lines`.
The order-level discount is also not reversed proportionally, and the draft return stored the line total as `unit_price` (refund of a whole line per unit).
**Fixed (P3-06, #19):** return items store the per-unit price (`price / qty`) and a subtotal of the returned units; completing a return reverses
`net line × qty_return / qty − buy_price × qty_return`, where net line = line total minus the order discount checkout allocated to it
(same proportional rule). A full return now reverses the sale's profit exactly.

**F2 — The stock ledger does not contain sales.** POS checkout (`TransactionController`) and the QR/webhook commit (`CommitTransactionStockJob`) change
`products.stock` without a `stock_mutations` row, so the ledger alone cannot explain current stock and `stock_before` of the next mutation no longer equals the previous `stock_after`.
Invariant (b) therefore subtracted sold quantities explicitly.
**Fixed (P3-07, #20):** both paths go through `SaleStockService`, which locks the product, takes the stock out and writes one `sale`/`out` row per line
(reference = transaction) in the same database transaction; the deferred commit locks the transaction row so duplicate webhooks write it once. (b) is now ledger-only.
Products created before this change and seeded tenants without an opening `product_create` row show up in (b); no production data existed, so no backfill.

Fixed (P3-04, #17): QR checkout computes prices and the total on the server from the ordered items; a client `grand_total` is ignored (`QrOrderCheckoutTest`).
Fixed (P3-05, #18): webhooks fire `TransactionPaid` only on the transition into `paid`; pending/failed/expired never touch stock, and a paid
transaction is not downgraded by a late notification (`PaymentWebhookStockCommitTest`).

**F3 — QR orders confirmed by the cashier did not take stock out.** `TransactionController::confirmPayment()` only set `payment_status = paid`; the stock
commit ran for webhooks only, so cash QR orders left system stock higher than real stock.
**Fixed (P7-07.1, #152):** webhooks and the manual confirmation share `TransactionPaymentService`, which changes the status under a row lock and fires
`TransactionPaid` once (`QrCashConfirmationStockTest`, `QrPaymentSettlementRaceTest`). Orders confirmed before the fix are **not** corrected automatically;
see below.

### Finding old paid orders without a stock commit (read-only)

Query (d) lists the orders. This one lists what each of them should have taken out, per outlet and product. It only reads; run it per tenant database.

```sql
SELECT t.id, t.invoice, t.created_at, t.payment_method, t.outlet_id, d.product_id, p.title, sum(d.qty) AS qty_not_deducted
FROM transactions t
JOIN transaction_details d ON d.transaction_id = t.id
JOIN products p ON p.id = d.product_id
WHERE t.payment_status = 'paid' AND t.stock_committed = false
  AND NOT EXISTS (SELECT 1 FROM stock_mutations m WHERE m.reference_type = 'sale' AND m.reference_id = t.id)
GROUP BY t.id, d.product_id, p.title
ORDER BY t.created_at, t.id;
```

- An order paid seconds ago can appear until the queue worker has run its job. One that stays listed after the fix means the worker is down or the job
  failed (`php artisan queue:failed`).
- Do not set `stock_committed` or `products.stock` by hand: that bypasses the ledger and breaks (b). Correct the quantity with a stock opname at that
  outlet, which writes an `adjustment` mutation. The listed orders stay listed afterwards, and a later opname may already have absorbed the difference,
  so check the opname date before correcting.

Tracked as F1 = #19 and F2 = #20:
- `[Bug] Sales return reverses profit with line total instead of unit price (multi-unit lines)`
- `[Gap] POS sales and QR stock commits do not write stock_mutations (ledger incomplete)`

## Fixtures

Realistic data, one fixture per business profile:

| Profile | Command | Seeder | Contents |
|---|---|---|---|
| `fnb` (default) | `php artisan tenant:create <slug> "<Name>" --sample` | `TenantDemoSeeder` | F&B-style catalog, customers, suppliers, stock, transactions |
| `retail_store` | `php artisan tenant:create <slug> "<Name>" --profile=retail_store --sample` | `TenantRetailDemoSeeder` → `RetailSampleSeeder` | 20 products with SKU + EAN-13 barcode, opening stock, a restock in `stock_mutations`, 6 cash sales with profit rows; offline and deterministic |

CI uses both in `scripts/ci/tenant-backup-restore-check.sh` (tenants `ci-a` and `ci-c`), and
`tests/Feature/Core/Reconciliation/RetailFixtureReconciliationTest.php` runs invariants (a), (b), (c) and (e) on the Retail fixture.
The seeder follows the tenant's business profile, recorded at provisioning in the tenant DB (`tenant_profiles`, P3-01/ADR-0003).
