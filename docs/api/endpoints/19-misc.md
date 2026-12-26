# Lain-lain

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

Aset file tenant.

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| GET | `/tenancy/assets/{path?}` | Asset | publik |

## GET /tenancy/assets/{path?}

Asset

- **URL:** `{tenant_url}/tenancy/assets/{path?}`
- **Route:** `stancl.tenancy.asset` · `TenantAssetsController@asset`
- **Akses:** publik
- **Respon:** file (PDF/unduhan)
- **Parameter path:** `path` (opsional)
