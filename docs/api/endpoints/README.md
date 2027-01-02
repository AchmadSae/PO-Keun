# Dokumentasi endpoint

> Dibuat oleh `php artisan docs:api` dari route, middleware, aturan validasi dan `docs/api/catalog.json`. Jangan diedit manual: ubah kode atau catalog, lalu jalankan ulang (atau `/dev sync_docs`).

Semua endpoint HTTP PO-keun per fitur (Phase 1 sampai 6). Endpoint tenant dipanggil di host tenant (`http://<slug>.localhost:8000`), endpoint platform di host pusat (`http://localhost:8000`). Dashboard adalah route web Laravel + Inertia: login dengan sesi, kirim `X-XSRF-TOKEN` pada request yang mengubah data, dan header `X-Inertia` untuk menerima props halaman sebagai JSON. Panduan uji manual: [`docs/api/postman.md`](../postman.md).

Syarat bersama semua route `/dashboard/*` (tidak diulang di tabel ringkasan): login, email terverifikasi, password sementara sudah diganti, outlet aktif (header switcher), dan langganan memberi akses (`suspended`/`cancelled` dialihkan ke `/dashboard/subscription`). Di atasnya tiap route punya permission (Spatie) dan capability tenant (`<vertical>.<modul>.<aksi>`): super-admin melewati permission, tetapi tidak melewati capability.

Laporan review backend Phase 1–6 (temuan bug yang belum diperbaiki): [`docs/api/review-phase-1-6.md`](../review-phase-1-6.md). Endpoint yang terdampak diberi "Catatan review".

Total: **503 endpoint**. Koleksi Postman: [`postman/PO-Keun.postman_collection.json`](../../../postman/PO-Keun.postman_collection.json), environment: [`postman/PO-Keun.local.postman_environment.json`](../../../postman/PO-Keun.local.postman_environment.json).

| Fitur | Modul | Endpoint |
|---|---|---|
| [Autentikasi tenant](01-auth.md) | Platform-wide (Breeze) | 16 |
| [Dashboard, profil dan notifikasi](02-dashboard.md) | Platform-wide | 12 |
| [POS dan transaksi](03-pos.md) | Core/Sales, Core/Payment | 21 |
| [Shift kasir](04-cashier.md) | Core/Cashier | 4 |
| [Retur penjualan](05-sales-returns.md) | Core/Sales | 4 |
| [Katalog dan harga](06-catalog.md) | Core/Catalog, Retail/Catalog | 32 |
| [Stok](07-inventory.md) | Core/Inventory | 17 |
| [Pembelian dan hutang](08-purchasing.md) | Core/Purchasing | 26 |
| [Pelanggan dan member](09-customers.md) | Core/Customer | 17 |
| [CRM: segmen, voucher dan kampanye](10-crm.md) | Core/Customer | 27 |
| [Piutang](11-receivables.md) | Core/Customer | 9 |
| [F&B: dapur, reservasi, modifier dan QR order](12-fnb.md) | Fnb | 27 |
| [Webhook pembayaran](13-payment-webhooks.md) | Core/Payment | 2 |
| [Laporan dan audit](14-reports.md) | Core/Sales, Core/Audit, Retail | 6 |
| [Pengaturan](15-settings.md) | Core/Settings, Core/Payment | 16 |
| [Outlet](16-outlets.md) | Core/Outlet | 7 |
| [Pengguna, peran dan permission](17-access.md) | Platform-wide (Spatie) | 11 |
| [Platform operator](18-platform.md) | Platform | 6 |
| [Lain-lain](19-misc.md) | - | 1 |
| [API v1 (FE terpisah)](20-api-v1.md) | Platform-wide, Core/Outlet, Core/Cashier, Core/Sales, Core/Catalog, Retail/Catalog, Fnb | 242 |
