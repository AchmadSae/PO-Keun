# AGENTS.md — Point of Sales

## Stack

- **Backend**: Laravel 12 (PHP 8.2+)
- **Frontend**: Inertia.js 2.0 + React 18, Vite 5
- **Styling**: Tailwind CSS 3 (custom theme in `tailwind.config.js`)
- **Auth/RBAC**: Spatie Laravel Permission + Laravel Breeze
- **DB**: PostgreSQL 17 — central `pos_central` + one database per tenant `pos_t_<slug>` (ADR-0002). Tests also run on PostgreSQL.
- **Tenancy**: `stancl/tenancy` 3.10, tenant resolved from the request host (`domains` table)
- **Payment webhooks**: Midtrans, Xendit (`routes/tenant/api.php`, per tenant subdomain)

## Developer Commands

PHP commands run in the `app` container (its PHP has `pdo_pgsql`; Herd Lite's PHP does not).

```bash
# Initial setup (run in order)
cp .env.example .env
docker compose up -d                                   # postgres, redis, app (:8000), queue worker
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed     # CENTRAL db only; prints platform operator password once
docker compose exec app php artisan tenant:create demo "Demo Cafe" --admin-email=owner@demo.test --sample
npm install && npm run dev                             # Vite on the host

# URLs
#   http://localhost:8000/platform   platform operator
#   http://demo.localhost:8000       tenant "demo" (admin one-time password printed by tenant:create)

# Tenancy
docker compose exec app php artisan tenant:create --resume <slug>   # continue a failed provisioning
docker compose exec app php artisan tenants:migrate                 # migrate every tenant DB

# Testing (PostgreSQL)
docker compose run --rm app php artisan test
docker compose run --rm app php artisan test --filter=FooTest

# Formatting
docker compose run --rm app vendor/bin/pint
```

Runbook: `docs/runbooks/tenancy.md`.

## Repo frontend

UI baru dikerjakan di `AchmadSae/PO-keun-FE` (lokal: `D:\development\eazy-pos-fe`), dengan [board sendiri](https://github.com/users/AchmadSae/projects/9) dan induk Phase 7 sendiri (`AchmadSae/PO-keun-FE#37`). Jangan membuat kartu UI di repo ini. Halaman Inertia di repo ini tetap dirawat sampai FE baru setara, tetapi layar baru tidak dibuat di sini.

Kontrak FE dan backend ada di [ADR-0008](docs/adr/0008-api-v1-login-dan-alamat-fe.md): `/api/v1`, satu alamat per toko, cookie sesi + CSRF, format error dengan `code`, dan aturan perubahan yang tidak kompatibel. Ikuti ADR itu saat membuat atau mengubah endpoint.

## Board dan alur kerja

- Board: https://github.com/users/AchmadSae/projects/6, repo `AchmadSae/PO-Keun`. Selalu pakai `-R AchmadSae/PO-Keun` pada perintah `gh` (jangan mengandalkan repo default).
- Fitur = sub-issue dari issue phase (`[PHASE n]`, #10 sampai #16), judul berkode `Pn-nn · …`. Fitur besar = Epic (label `epic`, `Pn-nn · …`) dengan sub-kartu `Pn-nn.k · …`. Status: `Backlog` (menunggu approve Ahmad) → `Spec approved` → `In progress` → `In review` → `Done`.
- **Hanya kerjakan kartu `Spec approved`** saat diminta ("kerjakan Phase N"). Jangan mengerjakan `Backlog`. Satu branch dan satu PR per kartu: branch `feature/po-keun/<issue>-<kode>-<slug>-<pct>` (mis. `feature/po-keun/24-p1-03-wajibkan-ci-check-0`), commit dan judul PR `<Kode> · <judul kartu> (#<issue>)` (mis. `P1-03 · Gate: wajibkan CI check (branch protection) (#24)`). Tandai `In review` setelah PR terbuka dan CI hijau; jangan menandai `Done` sebelum Ahmad merge.
- **Plan AntOi yang di-approve Ahmad = `Spec approved`** untuk issue yang tercantum di Plan itu, walaupun kartunya di board masih `Backlog`. Issue lain di board tetap mengikuti aturan di atas.
- Agent tidak pernah merge PR, tidak merge ke `main` di lokal, dan tidak force-push. Ahmad squash merge di GitHub; setelahnya `main` lokal hanya di-`pull --ff-only`.
- Perintah Claude Code `/dev` (skill global) menjalankan alur ini: `/dev <kode>`, `/dev rencana <ide>`, `/dev approve`, `/dev sync`, `/dev status`. Config repo ini: `.claude/dev.yml`.
- Detail lengkap: `docs/workflow.md`.

## CI

`.github/workflows/ci.yml` runs on every pull request and on pushes to `main` (PostgreSQL 17 + Redis service containers):

- **php** — `vendor/bin/pint --test`, then the whole test suite (Unit, Feature incl. tenant isolation and reconciliation, Architecture, API docs drift) on PostgreSQL; `composer audit` is informational only.
- **frontend** — `npm ci && npm run build`.
- **tenant-backup-restore** — `scripts/ci/tenant-backup-restore-check.sh` (dump one tenant, restore elsewhere, assert identical counts and no other tenant's data).
- **api-tests** — `scripts/ci/api-test.sh` (P6-13): Newman runs `postman/PO-Keun.tests.postman_collection.json` against a real server, then compares the `/api/v1` responses with OpenAPI. Not part of the merge gate.

Reproduce locally (same commands as CI):

```bash
docker compose run --rm app vendor/bin/pint --test
docker compose run --rm app php artisan test
PG_RUNNER=compose ARTISAN_RUNNER=compose PGHOST=127.0.0.1 scripts/ci/tenant-backup-restore-check.sh
scripts/ci/api-test.sh                                 # or only some folders: scripts/ci/api-test.sh "Retail"
```

The first three checks are the merge gate: repository ruleset `main-ci-gate` (P1-03) requires a pull request and all three checks green before anything lands on `main`, blocks force-push and deletion of `main`, and has no bypass, admins included. Runbooks: `docs/runbooks/` (tenancy, reconciliation, cutover-recovery).

## Architecture

- **Modular monolith (ADR-0001)**: business code lives in `app/Domain/<Module>/<Context>/` — `Platform` (tenancy, provisioning), `Core` (Catalog, Sales, Payment, Inventory, Purchasing, Customer, Cashier, Audit, Settings), `Fnb` (tables, QR order), `Retail` (skeleton), `Shared` (only truly common contracts). Each context has `Models/ Services/ Http/{Controllers,Requests,Middleware}/ Events/ Listeners/ Jobs/ Console/` as needed. **Put new code there, never in `app/Models`, `app/Services`, or `app/Http/Controllers/Apps`.** Full map and dependency rules: [docs/modules.md](docs/modules.md).
- **Dependency rules (enforced by `tests/Architecture`)**: Core must not import Fnb/Retail; Fnb and Retail must not import each other; Shared imports nothing; Platform must not import business modules; controllers are used only inside their module. Cross-context references inside `Core` are ratcheted by `tests/Architecture/core-context-baseline.json` — they may not grow.
- **Platform-wide code stays put**: `App\Models\User` (Spatie and auth depend on it), `App\Models\Region\*` (central reference data), `app/Http/Controllers/{Auth,Profile,User,Role,Permission,Dashboard,Document,Notification,Region}*`, `app/Support`, `app/Providers`, shared middleware.
- **Central vs tenant (ADR-0002)**: central DB holds only platform data (`app/Domain/Platform/Models`, connection `central`). Everything operational (the module models) uses the default connection, which is the tenant DB once tenancy is initialized. Never add operational tables to central, never take a tenant id from request input, and never query another tenant's DB.
- **Migrations**: `database/migrations` = central, `database/migrations/tenant` = tenant. Seeders: `database/seeders` = central, `database/seeders/Tenant` = tenant. Migrations are not moved by module.
- **Polymorphic types**: stored `*_type` columns use morph aliases from `AppServiceProvider::registerMorphMap()`, never class names, so classes can move without rewriting data.
- **React pages**: `resources/js/Pages/Dashboard/` — Inertia page components
- **Entry point**: `resources/js/app.jsx` — bootstraps Inertia + React
- **Middleware**: `app/Http/Middleware/` — shared middleware; `EnsureActiveCashierShift` lives in `app/Domain/Core/Cashier/Http/Middleware/`
- **Inertia shared props**: `app/Http/Middleware/HandleInertiaRequests.php` — shares auth, permissions, notifications, store profile to all pages
- **Routes**: `routes/tenant.php` loads `routes/tenant/web.php` (dashboard shell + `require` of each module's `routes.php`), `routes/tenant/api.php` (requires module `api.php`: Payment webhooks, Fnb QR), `routes/tenant/auth.php` (Breeze auth), `routes/tenant/api_v1.php` (`/api/v1`, ADR-0008: `api.v1` middleware group with session and CSRF; module routes in `api_v1.php`, controllers in `Http/Controllers/Api/V1`; throw `App\Support\Api\ApiException` for an error with its own `code`; lists use `App\Support\Api\Pagination`). `routes/web.php` is central only (landing + `/platform`).
- **Listeners and commands**: Laravel only auto-discovers `app/Listeners` and `app/Console/Commands`. Module paths are registered in `bootstrap/app.php` (`withEvents`, `withCommands`). Add new module listener/command directories there.

## Middleware & Access Control

- **`permission`** (Spatie): every dashboard route is protected by a specific permission string
- **`capability:<code>`** (ADR-0003, P3-01): each module route group also needs a tenant capability, e.g. `core.pos.checkout`, `core.returns.manage`, `fnb.qr_order.checkout` (codes `<vertical>.<module>.<action>`). Capabilities = registry ∩ business profile (`tenant_profiles` in the tenant DB) ∩ subscription plan, deny by default; super-admin does **not** bypass them. Denied: 403 on dashboard routes and on `/api/v1` (`code: capability_unavailable`), 404 on `/api/v1/public/*` (no login) and the other `/api/*`. Business code asks `App\Domain\Shared\Capabilities\CapabilityChecker`; React uses `useCapabilities()` (`resources/js/Utils/Capability.jsx`) and menu items carry `capability`. Payment webhooks are not gated (they settle existing payments). Tenants created before P3-01: `php artisan tenants:migrate && php artisan tenant:backfill-profile`.
- **`outlet`** (ADR-0004, P3-02): runs on every dashboard route after `auth` and before `capability`. Sets the current outlet: the outlet of the user's open shift, else the one chosen in the header switcher (session), else the default outlet. Super-admin may use every active outlet; other users the outlets assigned in `outlet_user`, or only the default outlet when none is assigned. Models with `App\Domain\Shared\Outlet\BelongsToOutlet` are filtered to that outlet; jobs, webhooks and console have no outlet context and are not filtered. The middleware is in the priority list before `SubstituteBindings`, so route-model binding already uses the scope (another outlet's record is a 404). Shared props that read outlet data must be lazy closures (`share()` runs before the outlet is set). Stock and selling price are per outlet (`product_outlet_settings`; `products.stock` is the total) and change only through `StockMutationService`. Public QR routes take the outlet of the table (`Fnb\Http\Middleware\ResolveTableOutlet`, before `capability`). An outlet's `business_profile` overrides the tenant default in the capability check and must be one of the tenant's enabled profiles, otherwise everything is denied at that outlet.
- **`subscription`** (P6-03): dashboard group gate. When the subscription grants nothing (suspended, cancelled, expired, none) every dashboard page redirects to `/dashboard/subscription`; `past_due`/`grace` keep full access with a warning banner. Plan limits (`outlets`, `users`) are checked through `Shared\Capabilities\PlanLimits` when adding. See `docs/runbooks/subscription.md`.
- **`active_shift`**: required for all POS transaction actions (search product, cart CRUD, hold/resume, store). Blocks if cashier has no open shift
- **`bot.guard`**: applied on login/register/forgot-password for throttle protection
- **Rate limits** (P6-14): public tenant endpoints use named limiters from `AppServiceProvider::registerRateLimiters()` (`register`, `forgot-password`, `email-verification`, `qr-order`, `queue-display`), keyed by tenant + IP (or user). Use one of them, or add one, instead of a bare `throttle:x,y`, which shares one counter per IP across every route and tenant
- **`registration.enabled`**: public registration is **off by default** (`AUTH_PUBLIC_REGISTRATION=false`)
- **Tenant middleware** (`routes/tenant.php`): `InitializeTenancyByDomain`, `PreventAccessFromCentralDomains`, `EnsureTenantIsActive`. `ScopeSessionToTenant` binds sessions to their tenant.
- **`password.changed`**: provisioned admins must replace their one-time password before using the dashboard

## Backups and monitoring (P6-04)

Nightly `backups:run` (02:00, scheduler) dumps the central DB and every tenant DB to the `backups` disk and records `backup_runs`; `backups:run --tenant=<slug>` before `tenants:migrate`; `backups:drill <slug>` restores the newest backup into a throwaway DB; hourly `ops:check` alerts (log, and e-mail with `OPS_ALERT_EMAIL`). The scheduler (`schedule:run`) must run in production. Runbook: `docs/runbooks/backups.md`.

## Platform operator audit (P6-05)

Every state-changing platform action (operator login/logout, `tenant:*`, `subscriptions:mark-paid`, manual `backups:run --tenant` / `backups:drill`) is recorded in the append-only `platform_audit_events` (model and DB trigger refuse update/delete; secrets redacted). Record new operator actions with `PlatformAuditEvent::record()`; commands take `--operator=<email>` through the `IdentifiesOperator` trait, otherwise the actor is the OS `user@host`. Read at `/platform/audit`. Runbook: `docs/runbooks/platform-audit.md`.

## Critical Gotchas

1. **Permission cache stale after seeding** — after seeding a tenant, logout + login again to refresh Spatie's permission cache (the cache key is per tenant)
2. **Webhooks are per tenant** — configure Midtrans/Xendit to call `https://<slug>.<domain>/api/webhooks/...`; they will not work on `localhost`
3. **Tenant files** — uploads live in `storage/tenant<slug>/app/public` and are served through `tenant_asset()` (`/tenancy/assets/...`); use `App\Support\TenantStorage::url()`, not `asset('storage/...')`
4. **Tenant migrations** — `php artisan migrate` only touches central; run `php artisan tenants:migrate` for tenant schema changes
5. **Tests use PostgreSQL** — run them in the `app` container. `tests/TestCase.php` creates `test-a`/`test-b` tenants per run and wraps each test in transactions. Tests that touch tenant data need an isolation test (`tests/Feature/Tenancy`).
6. **Both dev servers required** — Inertia needs Vite running for HMR and asset serving.
7. **Cache store must support tags** — tenant cache isolation needs `CACHE_STORE=redis` (or `array` in tests), not `database`/`file`
8. **Dispatching jobs inside `$tenant->run()`** — dispatch as a statement; returning a `PendingDispatch` from the closure pushes the job after tenancy ends, without `tenant_id`

## Frontend Conventions

- **Routing**: use Ziggy `route()` helper in React components (Ziggy is installed)
- **Styling**: Tailwind with semantic color tokens — `primary`, `accent`, `success`, `warning`, `danger` (see `tailwind.config.js`)
- **Icons**: `@tabler/icons-react`
- **Alerts**: `react-hot-toast` and `sweetalert2` (both installed). Server messages (`with('success')` / `with('error')`) arrive as `props.flash` and are shown on every page by `resources/js/Utils/flash.js`; do not toast them again in `onSuccess`
- **Charts**: `chart.js`

## Database & Seeding

- `php artisan migrate --seed` seeds **central** only: platform registry (profiles `fnb`, `retail_store`, capabilities, plans) and the first platform operator
- `tenant:create` seeds the tenant baseline (permissions, roles, payment settings) and creates the tenant admin
- `tenant:create ... --sample` also loads demo data, including the demo users `arya@gmail.com` / `password` and `cashier@gmail.com` / `password` (development only)
- Indonesia region data is reference data in **central** (`php artisan laravolt:indonesia:seed`), accessed via `App\Models\Region\*`

## Module Map (dashboard routes)

| Path | Purpose |
|------|---------|
| `/dashboard` | Main dashboard (permission: `dashboard-access`) |
| `/transactions` | POS — cart, hold/resume, checkout, print |
| `/transactions/history` | Transaction history + sales return entry |
| `/sales-returns` | Sales return management |
| `/customers` | Customer CRUD + Indonesia region data |
| `/receivables` | Customer receivables (piutang) |
| `/suppliers` | Supplier CRUD |
| `/payables` | Supplier payables (hutang) |
| `/stock-opnames` | Stock opname (audit inventory) |
| `/stock-mutations` | Stock mutation history |
| `/cashier-shifts` | Open/close cashier shifts |
| `/tables` | F&B tables and QR codes (JSON, P6-11; capability `fnb.table.manage`) |
| `/outlets` | Outlets, outlet access, outlet profile override (switcher in the header) |
| `/audit-logs` | Activity audit trail |
| `/settings/*` | Payments, bank accounts, store profile, targets |
| `/reports/sales` | Sales report |
| `/reports/profits` | Profit report |

## Docs

- Module docs: `docs/README.md` (index), `docs/features/` (per-module)
- Endpoints + Swagger + Postman (P6-06, P6-12): `docs/api/endpoints/`, `docs/api/openapi.json` (every endpoint, served at `/docs/api`) and `postman/` are generated by `php artisan docs:api` from routes, middleware, validation rules and the hand-written `docs/api/catalog.json` (feature groups, curated notes/bodies). Never edit the generated files; after changing a route, middleware or validation run `docs:api` (`tests/Feature/Docs/ApiDocsCatalogTest` fails when stale; a new route prefix needs a feature `match` in the catalog). API scenarios (P6-13): every endpoint needs a step in the hand-written `docs/api/scenarios.json` or a reason under `excluded` (`tests/Feature/Docs/ApiScenariosTest`). Response shapes (P7-06.9): every `/api/v1` endpoint must document a typed success response (`tests/Feature/Docs/ApiResponseShapesTest`); return lists through `Pagination::collection()` or `Pagination::rows()`, and where Scramble cannot infer a type add `/** @var … */` above the array key, `@scramble-return` on the service method, or `@response` on the action. Error codes live in `OpenApiRenderer::API_ERRORS`; `scripts/ci/api-test.sh` compares every real `/api/v1` response with the document. Screens and their endpoints: `docs/ui/screens.md` (update it when adding an endpoint). Testing guide: `docs/api/postman.md`. Claude Code: `/dev sync_docs`.
- Architecture: `docs/architecture-overview.md`
- Planning: `planning/improvement-planning.md`
