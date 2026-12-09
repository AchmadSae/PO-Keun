# Retail (ADR-0001)

Skeleton only. Retail/store features are not built yet.

Planned scope from ADR-0001: barcode/SKU, variant, UOM, transfer, exchange, traceability.

Rules:
- Retail uses Core contracts. It must not import `App\Domain\Fnb` and Fnb must not import this module.
- Retail checkout must work without table or kitchen data (proven by `tests/Feature/Core/Sales/VerticalNeutralCheckoutTest.php`).
- Serial, batch and expiry requirements belong to Retail only. F&B checkout must not require them.
