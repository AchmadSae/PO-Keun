# Architecture Overview

Kembali ke indeks dokumentasi: `docs/README.md`

## Stack

- backend: Laravel
- transport web: Inertia.js
- frontend dashboard: React
- styling: Tailwind CSS
- authorization: Spatie Laravel Permission
- database: PostgreSQL 17 — central `pos_central` + satu database per tenant `pos_t_<slug>` (ADR-0002)
- tenancy: `stancl/tenancy` 3.10, tenant ditentukan dari domain request

## Tenancy (ADR-0002)

```text
host localhost (CENTRAL_DOMAINS)         host <slug>.localhost (tabel central `domains`)
  routes/web.php                           routes/tenant.php
  ├─ /            landing                  ├─ routes/tenant/web.php  (dashboard, POS, auth)
  └─ /platform    operator (guard          └─ routes/tenant/api.php  (/api/qr/*, /api/webhooks/*)
                  `platform`)
        │                                        │ InitializeTenancyByDomain → EnsureTenantIsActive
        ▼                                        ▼
  pos_central                              pos_t_<slug>
  tenants, domains, platform_users,        users/roles, products, transactions, stock,
  plans, capabilities, business_profiles,  payment_settings, sessions, audit_logs, ...
  subscriptions, provisioning_runs,
  platform_audit_events, sessions,
  indonesia_* (referensi read-only)
```

- Model operasional (modul `app/Domain/Core/*` dan `app/Domain/Fnb/*`) memakai default connection; setelah tenancy diinisialisasi default connection = database tenant.
- Struktur kode mengikuti modular monolith (ADR-0001): `Platform`, `Core` (Catalog, Sales, Payment, Inventory, Purchasing, Customer, Cashier, Audit, Settings), `Fnb`, `Retail` (skeleton), `Shared`. Aturan dependency dan peta lengkap ada di [modules.md](modules.md); ditegakkan oleh `tests/Architecture`.
- Model platform ada di `app/Domain/Platform/Models` dan selalu memakai connection `central`.
- Tenant-aware: session (tabel `sessions` di DB tenant + `ScopeSessionToTenant`), cache (tag per tenant, butuh redis), queue (payload membawa `tenant_id`), file (`storage/tenant<slug>/app/public`, URL lewat `tenant_asset()` / `App\Support\TenantStorage`), Spatie permission cache key, log context `tenant`.
- Provisioning: `php artisan tenant:create` → `App\Domain\Platform\Provisioning\TenantProvisioner`. Runbook: `docs/runbooks/tenancy.md`.

## Struktur Area Penting

- `routes/tenant/web.php` — shell dashboard (identitas, RBAC, profil); setiap modul memuat `routes.php`-nya sendiri dari `app/Domain/<Module>/<Context>/routes.php`
- `routes/tenant/api.php` — memuat `api.php` milik modul (webhook pembayaran, QR order)
- `routes/web.php` — route central/platform saja
- `app/Domain/Core/<Context>/Http/Controllers` — controller per konteks bisnis
- `resources/js/Pages/Dashboard` — halaman Inertia per modul
- `app/Http/Middleware/HandleInertiaRequests.php` — shared props global seperti auth, permissions, notifications, store profile
- `database/seeders` — seeder central (registry platform, operator); `database/seeders/Tenant` — permission, role, user, sample data per tenant
- `app/Domain/Core/<Context>/Services` — service logic per konteks, misalnya stock mutation (Inventory), cashier shift (Cashier), audit log (Audit)

## Alur Request Umum

1. route dashboard diproteksi `auth` dan permission middleware
2. controller menyiapkan data
3. Inertia merender page React di `resources/js/Pages/Dashboard`
4. permission user dishare ke frontend lewat middleware Inertia

## Middleware Penting

- `permission` — proteksi akses route berbasis Spatie
- `active_shift` — mewajibkan kasir punya shift aktif untuk aksi transaksi tertentu

`active_shift` dipakai pada:

- search product
- add/update/destroy cart
- hold/resume/clear hold
- store transaksi

## Pola Integrasi Modul

- transaksi menjadi pusat banyak relasi: detail, profit, receivable, sales return
- product menjadi pusat inventory: stock opname item, stock mutation, sales return item
- audit log dipakai untuk mencatat perubahan penting lintas modul

## Pola Dokumentasi Fitur

Setiap modul fitur di `docs/features/` menjelaskan:

- tujuan modul
- route / halaman utama
- permission
- alur user
- integrasi data
- batasan implementasi saat ini
