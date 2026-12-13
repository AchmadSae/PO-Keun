# Shared (ADR-0001)

Cross-module primitives only: value objects, clock, idempotency keys, and contracts that every module genuinely needs.

Rules:
- Shared imports nothing from other modules (enforced by `tests/Architecture`).
- Do not put business logic here. If a class is used by one context, it belongs in that context.
- Current contents:
  - `Capabilities/CapabilityChecker`: what the current tenant may use (ADR-0003). Bound to `Platform\Capabilities\CapabilityResolver` in `TenancyServiceProvider`, so Core/Fnb/Retail can ask without importing Platform.
