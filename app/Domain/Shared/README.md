# Shared (ADR-0001)

Cross-module primitives only: value objects, clock, idempotency keys, and contracts that every module genuinely needs.

Rules:
- Shared imports nothing from other modules (enforced by `tests/Architecture`).
- Do not put business logic here. If a class is used by one context, it belongs in that context.
- Current contents:
  - `Capabilities/CapabilityChecker`: what the current tenant may use (ADR-0003). Bound to `Platform\Capabilities\CapabilityResolver` in `TenancyServiceProvider`, so Core/Fnb/Retail can ask without importing Platform.
  - `Outlet/CurrentOutlet`: the outlet of the current request (ADR-0004). Bound to `Core\Outlet\Services\OutletContext` in `TenancyServiceProvider`; reset when tenancy starts/ends and after each request.
  - `Sales/LineExtras`, `Sales/OrderContext`: what F&B adds to a cashier's order (modifiers, note, order type, table; P7-07.2). Bound to `Fnb\Services\CashierLineExtras` and `CashierOrderContext` in `AppServiceProvider`, so the Core cart and checkout do not import Fnb.
  - `Outlet/BelongsToOutlet`: model trait. Fills `outlet_id` on create (current outlet, else the default outlet) and filters queries to the current outlet while one is set. `Model::withoutOutletScope()` reads across outlets on purpose.
