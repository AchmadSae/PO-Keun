# Retail (ADR-0001)

Planned scope from ADR-0001: barcode/SKU, variant, UOM, transfer, exchange, traceability.

Built so far (Phase 5): barcode/SKU-first POS search, product variants/attributes (P5-01), and
optional alternate selling units (UOM, P5-02) — see `app/Domain/Retail/Catalog/`. A per-outlet
price list covering both plain products and variants lives in Core (`PriceListController`), since
the underlying per-outlet price override (ADR-0004) is tenant-wide, not Retail-specific.

Not built yet: stock transfer, exchange, traceability.

Rules:
- Retail uses Core contracts. It must not import `App\Domain\Fnb` and Fnb must not import this module.
- Retail checkout must work without table or kitchen data (proven by `tests/Feature/Core/Sales/VerticalNeutralCheckoutTest.php`).
- Serial, batch and expiry requirements belong to Retail only. F&B checkout must not require them.
