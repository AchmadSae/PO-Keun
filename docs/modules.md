# Module Map (ADR-0001)

Modular monolith: one Laravel deployment, explicit module boundaries under `app/Domain/`.
The rules below are enforced by `tests/Architecture/ModuleBoundaryTest.php` (run with
`php artisan test --testsuite=Architecture`).

## Layout

```text
app/Domain/
├── Platform/          tenancy, provisioning, platform users, registry (central DB)
│   ├── Models/        Tenant, Domain, PlatformUser, Plan, Subscription, ... (connection: central)
│   ├── Provisioning/  TenantProvisioner (tenant:create)
│   ├── Http/Controllers/  platform operator console (/platform)
│   └── Console/       tenant:* commands
├── Core/              business contexts shared by every vertical
│   ├── Catalog/       products, categories, pricing rules
│   ├── Sales/         transactions, carts, sales returns, profit, stock commit (TransactionPaid), sales reports
│   ├── Payment/       payment settings, bank accounts, gateways, payment webhooks
│   ├── Inventory/     stock opname, stock mutation, goods receiving
│   ├── Purchasing/    suppliers, purchase orders, supplier returns, payables
│   ├── Customer/      customers, members, vouchers, segments, CRM campaigns, loyalty, receivables, aging
│   ├── Cashier/       cashier shifts, EnsureActiveCashierShift middleware
│   ├── Outlet/        outlets, outlet access, ResolveCurrentOutlet middleware (ADR-0004); stock/price per outlet live in Catalog (product_outlet_settings)
│   ├── Audit/         audit log
│   └── Settings/      store settings, targets, loyalty settings
├── Fnb/               table (per outlet), table session, QR order, F&B snapshot + order queue (ADR-0005), for QR and cashier orders
├── Retail/            skeleton only; retail features (SKU, variant, UOM, transfer, traceability) are not built yet
└── Shared/            cross-module contracts only (Capabilities/CapabilityChecker resolved by Platform; Outlet/CurrentOutlet + BelongsToOutlet implemented by Core/Outlet; Catalog/VariantLookup + UnitLookup implemented by Retail; Sales/LineExtras + OrderContext implemented by Fnb)
```

Each context uses the same sub-folders where needed: `Models/`, `Services/`, `Repositories/`,
`Http/Controllers/`, `Http/Requests/`, `Http/Middleware/`, `Events/`, `Listeners/`, `Jobs/`, `Console/`,
`Exceptions/`, plus `routes.php` (dashboard routes, loaded from `routes/tenant/web.php`) and
`api.php` (public API routes, loaded from `routes/tenant/api.php`).

### Stays outside the modules (platform-wide)

- `App\Models\User` — Spatie permissions, auth and factories depend on it.
- `App\Models\Region\*` — Indonesian region reference data in the central database (ADR-0002, decision 4).
- `App\Http\Controllers\{Auth,Profile,User,Role,Permission,Dashboard,Document,Notification,Region}*`
- `app/Support`, `app/Providers`, shared middleware in `app/Http/Middleware`.

## Dependency rules

| From \ To | Platform | Core | Fnb | Retail | Shared |
|---|---|---|---|---|---|
| Platform | — | no | no | no | yes |
| Core | no | between contexts (ratcheted) | **no** | **no** | yes |
| Fnb | no | yes (contracts) | — | **no** | yes |
| Retail | no | yes (contracts) | **no** | — | yes |
| Shared | no | no | no | no | — |

- Controllers are used only by their module's `routes.php`/`api.php`.
- Business invariants belong in services, not controllers (ADR-0001 rule 5). Existing fat controllers
  (`TransactionController`, `SalesReturnController`, `PricingRuleController`) are a known follow-up.
- Cross-context references inside `Core` are counted in `tests/Architecture/core-context-baseline.json`.
  The test fails if a count grows. To shrink the baseline after removing a dependency, regenerate it:

  ```bash
  docker compose exec -e ARCH_WRITE_BASELINE=1 app php artisan test --testsuite=Architecture
  ```

  Only regenerate for an intentional, reviewed change. Growing the baseline is an architecture decision.

## Routes and listeners

- Dashboard routes: `routes/tenant/web.php` is the shell. It `require`s each module's
  `app/Domain/<Module>/<Context>/routes.php` inside the `dashboard` group, so auth, verified,
  password-changed and permission middleware still apply. Route names and URIs are a contract with the
  React pages (Ziggy) and must not change when a module moves.
- API routes: `routes/tenant/api.php` requires `Payment/api.php` (webhooks) and `Fnb/api.php` (QR). These paths are public and unversioned.
- The API for the separate frontend is `/api/v1` ([ADR-0008](adr/0008-api-v1-login-dan-alamat-fe.md), `routes/tenant/api_v1.php`): session and CSRF,
  not the stateless `api` group. Module routes are in `app/Domain/<Module>/<Context>/api_v1.php`, controllers in `Http/Controllers/Api/V1`,
  and they call the same services as the Inertia controllers. Platform-wide pieces: `app/Support/{Api,Auth,Bootstrap}`.
- Listeners and commands are not auto-discovered outside `app/Listeners` and `app/Console/Commands`.
  Module directories are registered in `bootstrap/app.php` (`withEvents`, `withCommands`).

## Data and polymorphism

- Operational tables are created by `database/migrations/tenant/*` and are not split per module
  (migrations stay in one folder; ownership is by the model that writes the table).
- Polymorphic `*_type` columns store morph aliases from `AppServiceProvider::registerMorphMap()`
  (for example `transaction`, `product`), never class names. Add an alias for each new polymorphic model.
  Never rename an alias that is already stored.

## Deploying a module move

- Queued jobs are serialized with their class name. Drain the queue before deploying a release that
  moves a job class (for example `CommitTransactionStockJob`), or queued jobs fail with "class not found".
- Run `php artisan optimize:clear` after the deploy so cached event and route data point at the new classes.

## Adding a module or context

1. Create `app/Domain/<Module>/<Context>/` with the sub-folders it needs.
2. Add `routes.php` (and `api.php` if it has public endpoints) and require them from the shell route file.
3. Register listeners/commands through `bootstrap/app.php` if they live outside the default folders.
4. Add a morph alias for any model stored polymorphically.
5. Add tests under `tests/Feature/<Module>/...`, including a tenant isolation test for each feature that reads or writes tenant data (AGENTS.md gotcha 5).
6. Update this file and the module table in `AGENTS.md`.
