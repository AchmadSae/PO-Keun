# PRD — PO-keun
## Platform POS SaaS Multi-Tenant untuk F&B, Retail, dan Store Business

> **Status:** Draft arsitektur awal  
> **Versi dokumen:** 0.3.8  
> **Tanggal:** 2027-01-01  
> **Pemilik:** Product & Architecture — PO-keun  
> **Repository:** `D:/development/eazy_pos`  
> **Sumber konteks:** `RW/Projects/PO-keun/Background PO-keun.md`  
> **Dokumen terkait:** `TECHNICAL_PRD.md`, `prd-business.md`, `database_design.md`, `docs/architecture-overview.md`

---

## 0. Cara Membaca Dokumen Ini

Dokumen ini adalah **Product Requirements Document sekaligus baseline arsitektur backend** PO-keun. Dokumen menjadi referensi bersama untuk developer, agent AI, product owner, dan operator ketika bekerja dari perangkat berbeda.

Dokumen membedakan tiga jenis informasi:

- **Current state** — kondisi yang sudah terverifikasi di codebase saat dokumen dibuat.
- **Target state** — rancangan yang harus dibangun.
- **Open decision** — hal yang belum boleh dianggap final sebelum disetujui melalui ADR atau review product/architecture.

PRD ini tidak menggantikan ADR. Keputusan yang mahal untuk dibalik, terutama tenancy, database, authentication boundary, provisioning, dan subscription lifecycle, harus memiliki ADR tersendiri di `docs/adr/` sebelum implementasi.

### 0.1 Aturan Version History

Setiap perubahan **major** harus memperbarui:

1. `Versi dokumen` dan tanggal.
2. tabel version history.
3. bagian yang berubah dan alasan perubahan.
4. dampak terhadap schema, API, migration, security, subscription, dan rollback.
5. status ADR terkait.
6. acceptance criteria atau roadmap jika scope ikut berubah.

Riwayat lama tidak dihapus. Jika keputusan arsitektur yang telah disetujui berubah setelah sistem memiliki data, buat ADR baru yang superseding ADR lama dan catat tautannya di PRD.

### 0.2 Versioning Policy

- **0.x** — draft/desain yang masih dapat berubah.
- **1.0.0** — baseline MVP yang telah disetujui dan siap menjadi kontrak implementasi.
- **MAJOR** — perubahan boundary tenant, model billing, database topology, API breaking change, perubahan scope produk, atau perubahan security model.
- **MINOR** — fitur atau requirement baru yang backward-compatible.
- **PATCH** — koreksi dokumentasi, typo, klarifikasi tanpa perubahan keputusan.

### 0.3 Version History

| Versi | Tanggal | Status | Perubahan |
|---|---|---|---|
| 0.1.0 | 2026-12-06 | Superseded | Baseline awal yang berfokus pada POS F&B; dipertahankan sebagai referensi historis. |
| 0.2.0 | 2026-12-06 | Draft | Memperluas product model menjadi platform POS dengan vertical F&B dan Retail/Store; menambahkan capability matrix, vertical profile, schema mapping, use case, dan roadmap lintas lini bisnis. |
| 0.2.1 | 2026-12-06 | Draft | Menambahkan ADR-0001 sampai ADR-0007 sebagai keputusan arsitektur Proposed untuk modular monolith, database boundary, capability, profile scope, transaction snapshot, PostgreSQL migration, dan service extraction threshold. |
| 0.3.0 | 2026-12-09 | Draft | **ADR-0002 Approved** dan diimplementasikan: central PostgreSQL + database per tenant (`pos_t_<slug>`) via `stancl/tenancy` 3.10, resolusi tenant dari domain, `platform_users` + guard `platform`, `tenant:create`/`--resume` yang idempotent, session/cache/queue/file/log tenant-aware, isolation suite di CI test. Engine pindah ke PostgreSQL 17 (bagian engine dari ADR-0006). Dampak: schema dipisah central/tenant (`database/migrations/tenant`), semua route merchant di `routes/tenant.php`, webhook kini per subdomain tenant, test wajib PostgreSQL. Rollback: belum ada data produksi; kembali ke commit sebelum branch. ADR lain tetap Proposed. |
| 0.3.1 | 2026-12-09 | Draft | **ADR-0001 Approved** dan diterapkan pada struktur kode: layout modular monolith `app/Domain/{Platform,Core,Fnb,Retail,Shared}` melalui pemindahan mekanis bertahap tanpa perubahan logic. Architecture test (`tests/Architecture`) menegakkan dependency rule dan ratchet baseline untuk dependency antar context di `Core`. Morph map polymorphic diaktifkan agar pemindahan kelas tidak mengubah data. Dokumentasi module di `docs/modules.md`. ADR-0003 sampai ADR-0007 tetap Proposed. |
| 0.3.2 | 2026-12-09 | Draft | **ADR-0003 sampai ADR-0007 Approved** (open decisions diresolusi dengan rekomendasi); Phase 0 exit gate terpenuhi. |
| 0.3.4 | 2026-12-13 | Draft | **Phase 3 diimplementasikan (menunggu merge)**: ADR-0003 (`tenant_profiles`, `CapabilityResolver`, middleware `capability:<code>`, kode `<vertical>.<module>.<action>`), ADR-0004 (outlet, `outlet_id` scope, stok/harga per outlet di `product_outlet_settings`, override profile per outlet, QR mengikuti outlet meja), ADR-0005 (`business_profile` dan snapshot produk di transaksi; `fnb_transaction_snapshots`, `fnb_order_queues`), laporan/dashboard per outlet hanya menghitung penjualan selesai, worker/queue/cache tenant-aware diverifikasi. Exit gate diuji `tests/Feature/Platform/PhaseThreeExitGateTest.php`. Dampak: angka laporan berubah (pending/failed tidak dihitung, per outlet); registry central perlu di-seed ulang setelah deploy. |
| 0.3.3 | 2026-12-09 | Draft | **CI dan penutupan Phase 2**: GitHub Actions (Pint, seluruh test di PostgreSQL 17, build frontend, backup/restore per tenant), invariant rekonsiliasi eksekutabel (`docs/runbooks/reconciliation.md`), draft `docs/runbooks/cutover-recovery.md` menunggu persetujuan. Temuan: F1 profit retur memakai total baris, F2 ledger stok belum mencatat penjualan. |
| 0.3.5 | 2026-12-31 | Draft | **UI reference (P7-01)**: bagian 18 menunjuk ke wireframe di `docs/ui/` untuk 8 surface di 18.2, memakai AntTech Design System 3.0 opsi C. Tidak ada dampak ke schema, API, migration, security, subscription, atau rollback; ADR tidak berubah. |
| 0.3.6 | 2027-01-01 | Draft | **Frontend pindah ke repo `AchmadSae/PO-keun-FE`**: React 18 + Vite + Tailwind CSS 3 tetap, ditambah TypeScript, dan memakai backend lewat API JSON `/api/v1`. Bagian 7.2, 10, 18.1, 19, dan 22 disesuaikan. Dampak API: endpoint `/api/v1` baru (Epic P7-06); alamat FE, cara login, dan format respons ditetapkan ADR-0008 yang belum disetujui. Tidak ada dampak ke schema, migration, atau subscription. Rollback: halaman Inertia tetap berjalan sampai FE baru setara. |
| 0.3.7 | 2027-01-01 | Draft | **ADR-0008 Approved**: kontrak FE terpisah: satu alamat per toko, `/api/v1`, login cookie sesi + CSRF, format respons/error/paginasi, dan jadwal penghapusan Inertia setelah pilot. Bagian 7.2, 10, 17, dan 23 disesuaikan. Dampak: API dan security model untuk `/api/v1` (kode mulai P7-06.2); server produksi butuh reverse proxy per path. Tidak ada dampak ke schema, migration, atau subscription. Rollback: proxy kembali ke halaman Inertia. |
| 0.3.8 | 2027-01-01 | Draft | **UI reference dilengkapi (P7-15.6)**: 13 layar baru untuk printer dan laci uang, promo dan voucher, impor CSV, dan toko online, serta pajak dan biaya layanan di M-05, M-08, M-09, dan M-23. Bagian 18.1 dan 18.2 disesuaikan: butir 2, 3, dan 8 dilengkapi, butir 9 sampai 11 baru. Isi yang bergantung pada keputusan terbuka di P7-08, P7-11, dan P7-13 ditandai di wireframe. Tidak ada dampak ke schema, API, migration, security, subscription, atau rollback; ADR tidak berubah. |
| 0.4.0 | TBD | Planned | Setelah ADR-0001, 0003–0007 disetujui: mengunci keputusan yang masih open dan menyelaraskan migration plan. |
| 1.0.0 | TBD | Planned | Baseline MVP backend disetujui untuk implementasi/pilot. |

---

# 1. Ringkasan Eksekutif

PO-keun adalah platform POS berbasis SaaS untuk F&B, retail, dan store business. Produk menggabungkan core kasir, pembayaran, catalog, inventory, purchasing, laporan, CRM/loyalty, dan back-office dengan capability vertical seperti QR self-order, antrean, kitchen workflow, barcode/SKU, variant, stock transfer, reservation, dan pre-order.

Diferensiasi utama yang dituju:

- **Satu core POS yang dapat dipakai lintas lini bisnis**, bukan aplikasi terpisah atau fork kode per industri.
- **F&B experience**: antrean dan nomor pesanan gaya fast-casual, self-order QR, table session, dan kitchen workflow.
- **Retail/Store flexibility**: barcode/SKU, variant, multi-price, UOM, stock transfer, return/exchange, dan capability serial/batch/expiry bila diperlukan.
- **Back-office kuat**: purchasing, stock audit, retur, receivable/payable, audit log, dan RBAC.
- **SaaS multi-tenant yang aman** dengan isolasi database per client, bukan sekadar `tenant_id` pada tabel bersama.
- **Subscription transparan** dengan feature entitlement yang sesuai business profile dan tidak memaksa merchant membeli fork aplikasi baru.

Arsitektur tenancy mengikuti pola keamanan SIAKAD/EDU-ant yang telah dirancang: `stancl/tenancy`, database per tenant, database sentral untuk metadata platform dan billing, provisioning idempotent/resumable, serta automated isolation test sebagai merge gate.

> **Status 0.3.0:** fondasi tenancy (ADR-0002) sudah diimplementasikan di PostgreSQL: database central + database per tenant, provisioning, dan isolation suite. Outlet scope, capability resolver, dan billing masih **target state**.

---

# 2. Visi, Positioning, dan Prinsip Produk

## 2.1 Visi

Menjadi platform POS yang mudah diadopsi oleh merchant kecil hingga multi-outlet, fleksibel untuk berbagai lini bisnis, cepat saat operasional ramai, aman untuk data bisnis, dan tidak mengorbankan capability inti hanya karena merchant memilih paket entry.

## 2.2 Product Model: Core POS + Business Vertical

PO-keun tidak diperlakukan sebagai dua aplikasi terpisah. Produk dibangun sebagai satu **POS Core Engine** dengan capability yang dapat diaktifkan melalui `business_profile`, `vertical_config`, plan entitlement, dan outlet configuration.

```text
PO-keun Platform
├── POS Core Engine
│   ├── catalog, price, cart, checkout, payment
│   ├── inventory, purchasing, supplier, stock mutation
│   ├── customer, report, shift, audit, RBAC
│   ├── subscription, tenant, outlet, integration
│   └── return, refund, receipt, notification
├── F&B Vertical
│   ├── modifier/recipe, dine-in table, QR self-order
│   ├── queue/order number, kitchen/KDS
│   └── reservation, pre-order, service charge
└── Retail/Store Vertical
    ├── barcode-first checkout, SKU/variant
    ├── multi-price, unit/UOM, stock transfer
    ├── supplier/purchase/reorder, return/exchange
    └── optional serial/batch/expiry and customer order
```

Satu tenant memilih satu default business profile pada onboarding, tetapi platform harus memungkinkan profile lebih dari satu dan profile tambahan pada fase berikutnya. Satu tenant multi-outlet dapat memiliki profile tenant-level dan konfigurasi capability per outlet selama tidak melanggar batas subscription dan domain model.

## 2.3 Business Verticals Awal

### F&B

Target: restoran, cafe, coffee shop, fast-casual, bakery, cloud kitchen, dan merchant makanan/minuman.

Pola kerja utama:

- menu dan kategori makanan/minuman;
- modifier/opsi (level pedas, topping, ukuran, add-on);
- dine-in table dan table session;
- QR self-order dan order number/antrean;
- kitchen queue/KDS, preparation status, service/packaging;
- reservation/pre-order pada phase lanjutan;
- resep/ingredient costing sebagai perluasan inventory, bukan asumsi core MVP.

### Retail/Store

Target: toko umum dan lini bisnis yang dapat memakai engine eazy-pos, misalnya fashion, elektronik/accessories, kosmetik, toko oleh-oleh, stationery, minimarket skala kecil, spare part sederhana, dan specialty store.

Pola kerja utama:

- barcode/SKU-first checkout;
- product variant (ukuran, warna, model) dan atribut;
- price list, promo, membership, dan customer history;
- unit of measure (pcs, box, pack, kg, liter sesuai kebutuhan);
- stock per outlet, stock transfer, receiving, purchase order, supplier return;
- exchange/return dengan aturan retail;
- serial number, batch, expiry, atau warranty hanya bila capability diaktifkan;
- optional customer order/quotation/reservation item untuk bisnis non-F&B.

Retail/Store adalah **vertical yang dapat digunakan lintas lini bisnis**, bukan klaim bahwa seluruh kebutuhan industri sudah tercakup. Setiap lini baru wajib melalui capability fit-gap review sebelum diaktifkan sebagai profile resmi.

### Profile Lain di Masa Depan

Profile seperti service business, wholesale/distributor ringan, salon/barbershop, atau pharmacy-lite dapat ditambahkan hanya dengan memperluas capability dan domain rules. Profile baru tidak boleh mengubah semantics transaksi lama secara diam-diam dan harus memiliki migration, permission, acceptance criteria, serta isolation test.

## 2.4 Positioning

> **PO-keun adalah platform POS SaaS multi-tenant yang memiliki core operasional bersama dan profile bisnis fleksibel untuk F&B serta Retail/Store, dengan subscription transparan dan capability yang dapat diaktifkan tanpa fork kode.**

## 2.5 Prinsip

1. **Operational first** — alur kasir, dapur, antrean, dan stok harus menyelesaikan pekerjaan harian.
2. **Secure by tenancy boundary** — isolasi tenant harus enforced oleh arsitektur, bukan hanya disiplin query.
3. **Financial accuracy** — transaksi, payment, stok, profit, dan billing harus idempotent dan dapat diaudit.
4. **Config over fork** — kustomisasi menu, promo, outlet, dan tier dilakukan melalui data/config, bukan fork kode.
5. **Graceful degradation** — kegagalan payment/provider/queue harus terlihat dan memiliki fallback operasional.
6. **Evidence before claim** — feature dianggap tersedia hanya jika kode, test, dan dokumentasinya sudah diverifikasi.
7. **Reversible delivery** — perubahan schema dan provisioning memiliki migration/rollback plan.

---

# 3. Masalah yang Diselesaikan

## 3.1 Masalah Merchant

- Antrean kasir dan kesalahan pencatatan saat jam ramai.
- Pesanan dari kasir, QR, waiter, dan dapur tidak berada dalam satu alur.
- Pemilik sulit melihat stok, cash closing, profit, piutang, dan performa outlet secara konsisten.
- Fitur F&B kompetitor sering dikunci pada tier mahal atau add-on terpisah.
- Merchant membutuhkan SaaS yang dapat dimulai dari satu outlet lalu berkembang ke banyak outlet.
- Data antar client harus benar-benar terisolasi, terutama transaksi dan kredensial payment.

## 3.2 Solusi Produk

- POS Core dan cart multi-item dengan hold/resume.
- Pembayaran cash, transfer, Midtrans, Xendit, dan opsi pay later sesuai konfigurasi.
- Catalog, pricing, customer, inventory, purchasing, supplier, return, report, shift, audit, dan RBAC yang reusable lintas vertical.
- F&B capability: self-order QR, table session, antrean/nomor order, kitchen workflow, reservation, dan pre-order.
- Retail/Store capability: barcode/SKU, variant, multi-price, UOM, stock transfer, return/exchange, dan optional serial/batch/expiry.
- Tenant isolation melalui database per tenant.
- Subscription di database sentral dengan entitlement yang ditegakkan pada platform dan tenant.

## 3.3 Capability Matrix Lintas Vertical

Legenda: **Core** = tersedia untuk semua profile; **F&B** = capability khas F&B; **Retail** = capability khas retail/store; **Optional** = diaktifkan melalui config/plan dan tidak boleh dipaksakan ke semua tenant.

| Capability | POS Core | F&B | Retail/Store | Aturan fleksibilitas |
|---|---:|---:|---:|---|
| Tenant, outlet, user, role, permission | Core | Core | Core | Selalu aktif; scope outlet tetap wajib. |
| Catalog/category/product | Core | Core | Core | Field vertical tambahan tidak boleh merusak catalog dasar. |
| SKU/barcode | Core | Optional | Core | F&B dapat memakai SKU; retail barcode-first. |
| Product variant/attribute | Optional | Optional | Core | Variant tidak dibuat wajib untuk produk sederhana. |
| Price list/promo/discount | Core | Core | Core | Pricing rule harus menyimpan historical price snapshot. |
| UOM/conversion | Optional | Optional | Core | Aktif untuk pack/box/kg/liter; conversion harus auditable. |
| Cart/checkout/payment/receipt | Core | Core | Core | Payment total selalu dihitung server-side. |
| Customer/history/loyalty | Core | Core | Core | Retensi dan visibility mengikuti tenant/outlet policy. |
| Inventory/stock mutation/opname | Core | Core | Core | Stock ledger append-oriented. |
| Purchasing/supplier/receiving | Core | Core | Core | Detail bahan/produk dapat berbeda per profile. |
| Stock transfer antar outlet | Optional | Optional | Core | Memerlukan multi-outlet entitlement dan approval. |
| Table/table session | Optional | Core | Optional | F&B default; retail hanya bila store punya counter/table service. |
| QR self-order | Optional | Core | Optional | F&B default; retail dapat memakai customer order/catalog QR. |
| Queue/order number/display | Optional | Core | Optional | F&B queue default; retail bisa memakai queue service bila relevan. |
| Kitchen/KDS/preparation state | Optional | Core | ❌ | Retail memakai fulfillment/picking workflow, bukan kitchen semantics. |
| Modifier/add-on | Optional | Core | Optional | F&B modifier utama; retail bisa memakai bundle/accessory selection. |
| Recipe/ingredient costing | Optional | Optional | ❌ | Jangan memasukkan recipe ke core sebelum domain rule matang. |
| Reservation/pre-order | Optional | Core | Optional | Reservation table atau customer order; semantics profile-specific. |
| Serial/batch/expiry/warranty | Optional | Optional | Optional/Core sesuai lini | Hanya aktif bila traceability diperlukan. |
| Return/refund/exchange | Core | Core | Core | Exchange retail dapat menjadi workflow tambahan di atas return core. |
| Reports/profit/audit | Core | Core | Core | Metric per profile harus memakai definisi yang terdokumentasi. |

## 3.4 Aturan Fleksibilitas Lini Bisnis

1. **Core domain stabil:** `Product`, `Cart`, `Transaction`, `TransactionDetail`, `Payment`, `StockMutation`, `Customer`, `Outlet`, `User`, `AuditLog`, dan `Report` adalah domain reusable.
2. **Profile tidak membuat fork:** F&B dan Retail memakai aggregate transaksi yang sama; perbedaan ditambahkan melalui capability, policy, workflow state, dan metadata/snapshot yang eksplisit.
3. **Vertical profile tersimpan sebagai data:** tenant menyimpan `business_profile` dan konfigurasi capability yang tervalidasi. Jangan mengambil profile dari hidden frontend field.
4. **Config tidak boleh menghapus invariants:** profile bebas mengatur label, modifier, workflow, dan fitur; tetapi tidak boleh menonaktifkan authorization, audit, payment idempotency, stock integrity, atau tenant boundary.
5. **Tidak memaksakan fitur lintas domain:** kitchen status tidak boleh menjadi required field untuk retail; serial number tidak boleh menjadi required field untuk cafe sederhana.
6. **Capability registry:** setiap capability memiliki code stabil, permission, plan entitlement, migration impact, UI surface, test, dan owner domain.
7. **Business profile bukan security boundary:** profile hanya memilih behavior; security tetap enforced oleh tenant context, outlet scope, permission, dan backend policy.
8. **New vertical gate:** lini baru wajib menjawab capability fit-gap, data ownership, workflow/state machine, report/KPI, migration, pricing/entitlement, dan isolation test sebelum disebut supported.

---

# 4. Target Pengguna dan Persona

| Persona | Kebutuhan utama | Risiko yang harus dicegah |
|---|---|---|
| Platform Operator | Provisioning tenant, plan, subscription, support, audit platform | Operator platform tanpa sengaja membaca data operasional tenant |
| Merchant Owner | Penjualan, profit, stok, user, subscription, multi-outlet | Data laporan salah atau akses staf terlalu luas |
| Outlet Manager | Operasional outlet, shift, profile/capability, order, stok | Outlet atau capability outlet lain tercampur |
| Cashier | Checkout cepat, barcode/QR, shift, pembayaran, print/share receipt | Duplicate payment, cash mismatch, transaksi tanpa shift |
| Kitchen Staff | Ticket order, modifier, timer, status preparation | Pesanan hilang atau status tidak sinkron |
| Retail Staff | Scan barcode, variant, stock lookup, exchange/return | SKU/variant salah atau stok tidak akurat |
| Waiter/Staff | Table session, bantu order, fulfillment, release table | Memanipulasi transaksi tanpa audit |
| Customer | Scan QR/catalog, browse menu/produk, order, bayar, lihat status | QR abuse, receipt enumeration, pembayaran ganda |
| Finance/Admin Merchant | Purchasing, payable/receivable, reconciliation, margin | Financial record berubah tanpa jejak |
| Vertical/Product Admin | Mengatur business profile, capability, modifier/variant, workflow | Mengaktifkan capability yang tidak didukung plan/schema |

---

# 5. Tujuan dan Indikator Keberhasilan

## 5.1 Tujuan MVP

1. Merchant dapat dibuat, diaktifkan, dan diisolasi melalui provisioning otomatis.
2. Merchant dapat mengelola minimal satu outlet dan user berbasis role.
3. Kasir dapat melakukan transaksi dan closing shift.
4. Customer dapat melakukan QR order sampai payment dan receipt.
5. Order berbayar dapat masuk ke cashier/kitchen workflow tanpa double stock commit.
6. Owner dapat melihat laporan dasar, stok, profit, dan audit log.
7. Platform dapat mengelola plan, subscription, entitlement, grace period, dan status suspend.

## 5.2 KPI Awal Pilot

Target di bawah adalah hipotesis yang perlu divalidasi saat pilot:

- Payment success rate: ≥95% untuk payment provider yang aktif.
- Webhook duplicate tidak menghasilkan duplicate transaction atau stock decrement.
- Tenant A tidak pernah dapat membaca atau mengubah record Tenant B dalam isolation suite.
- Provisioning tenant baru dapat diulang/resume setelah kegagalan tanpa membuat data ganda.
- Waktu dari payment confirmation sampai order terlihat di kitchen queue: beberapa detik pada kondisi normal.
- Merchant dapat menyelesaikan setup outlet, menu, user, dan payment tanpa bantuan developer.

---

# 6. Scope Produk

## 6.1 In Scope — Baseline MVP

### Platform dan SaaS

- Tenant onboarding dan provisioning database.
- Tenant/domain resolution melalui subdomain.
- Plan, subscription, invoice, payment status, trial/grace period.
- Feature entitlement dan limit per plan.
- Platform operator area yang terpisah dari merchant area.

### Merchant Operations

- Outlet, user, role, permission, dan audit log.
- Product, category, price, modifier/opsi menu, availability.
- Table, QR, table session, dine-in order.
- POS cart, hold/resume, checkout, receipt, refund/void sesuai permission.
- Cashier shift dan cash closing.
- Inventory, stock mutation/opname, purchasing, supplier, returns.
- Customer, loyalty/voucher/segmentasi sesuai phase.
- Receivable/payable dan laporan dasar.

### F&B Flow

- Public menu dan QR self-order mobile-first.
- Nomor order/antrean.
- Kitchen queue/KDS sederhana.
- Status order: queued, preparing, ready, served/cancelled.
- Pre-order/reservasi sederhana setelah core tenancy stabil.

### Retail/Store Flow

- Barcode/SKU-first product lookup dan checkout.
- Variant/attribute, price list, promo, dan customer history.
- UOM/conversion bila produk dijual dalam pack, box, atau unit berbeda.
- Stock per outlet, receiving, purchase order, stock transfer, dan supplier return.
- Return/exchange retail dengan historical price dan audit trail.
- Optional serial/batch/expiry/warranty tracking sesuai profile/plan.
- Optional customer order, quotation, atau pickup workflow untuk store yang membutuhkannya.

### Cross-Vertical Configuration

- Tenant memilih `business_profile` minimal `fnb` atau `retail_store` saat onboarding.
- Capability dapat aktif/nonaktif berdasarkan profile, plan entitlement, outlet config, dan validasi backend.
- Setiap capability memiliki permission, API contract, migration impact, test, dan fallback state.
- Core transaction/payment/inventory invariants berlaku untuk semua profile.

### Reliability dan Security

- Idempotent payment webhook.
- Idempotent stock commit.
- Rate limiting public QR API.
- Tenant isolation test.
- Backup dan restore tenant secara terpisah.
- Audit untuk operasi sensitif.

## 6.2 Out of Scope Baseline

- Marketplace delivery aggregator yang kompleks.
- Payroll dan HR.
- Accounting ledger penuh pengganti software akuntansi.
- Custom domain tenant pada fase awal.
- Native mobile app; public ordering dimulai dari browser/PWA-ready.
- Offline sync penuh dengan conflict resolution kompleks.
- Franchise royalty dan intercompany accounting.
- Custom code fork per merchant.

---

# 7. Current State Codebase vs Target State

## 7.1 Current State Terverifikasi

Repository `D:/development/eazy_pos` saat PRD dibuat memiliki:

- Laravel 12, PHP `^8.2`.
- Inertia.js 2 + React 18 + Vite 5 + Tailwind CSS 3.
- Spatie Laravel Permission, Laravel Breeze, Sanctum.
- ~~Default database MySQL; test configuration menggunakan SQLite in-memory.~~ (sampai 0.2.x)
- **Sejak 0.3.0:** PostgreSQL 17 (Docker Compose) untuk database central `pos_central` dan database tenant `pos_t_<slug>`; `stancl/tenancy` 3.10; test berjalan di PostgreSQL.
- Payment gateway Midtrans dan Xendit.
- Modul POS, customer, inventory, purchasing, receivable, payable, sales return, cashier shift, audit log, reports, RBAC.
- Model `Table` dan `TableSession` serta `QrOrderService`/API QR pada working tree.
- Existing documents: `TECHNICAL_PRD.md`, `prd-business.md`, `database_design.md`, dan dokumen modul di `docs/`.

## 7.2 Target State Arsitektur

- PostgreSQL sebagai database platform dan database tenant.
- `stancl/tenancy` untuk database-per-tenant dan tenant identification.
- Database sentral untuk metadata tenant, domain, platform user, provisioning, plan, subscription, dan invoice.
- Satu database operasional per tenant/client: `pos_t_<slug>`.
- Frontend berada di repo terpisah (`AchmadSae/PO-keun-FE`) dan memakai backend lewat `/api/v1`, satu alamat per toko (ADR-0008). Backend tetap satu modular monolith (ADR-0001).
- Outlet berada di dalam tenant. Subscription dimiliki tenant; limit dapat diterapkan per outlet.
- Business profile (`fnb`, `retail_store`) dan capability registry menjadi konfigurasi tervalidasi, bukan fork aplikasi.
- POS Core memakai aggregate transaksi/catalog/inventory yang sama; vertical menambahkan workflow, policy, dan entity optional.
- Redis untuk queue/cache/lock; object storage untuk backup dan asset yang sesuai.
- Docker Compose sebagai baseline local/staging; deployment dan observability disiapkan bertahap.

## 7.3 Gap yang Harus Ditutup

1. ~~Package dan konfigurasi `stancl/tenancy` belum ada di `composer.json`.~~ Selesai 0.3.0.
2. ~~Migration saat ini single-database dan belum dipisahkan menjadi central/tenant migration.~~ Selesai 0.3.0 (`database/migrations` = central, `database/migrations/tenant` = tenant).
3. ~~Model dan route belum memiliki tenant bootstrap yang enforced.~~ Selesai 0.3.0 (`routes/tenant.php`, domain identification, `PreventAccessFromCentralDomains`).
4. ~~Belum ada `tenant:create` yang idempotent dan resumable.~~ Selesai 0.3.0.
5. Central subscription/billing **schema** sudah ada (0.3.0); lifecycle/billing logic belum (Phase 6).
6. Isolation suite sudah ada (`tests/Feature/Tenancy`); belum dipasang sebagai CI merge gate karena CI belum dikonfigurasi.
7. Belum ada public customer UI untuk melengkapi QR API.
8. Belum ada antrean, reservasi, pre-order, dan KDS end-to-end.
9. ~~Kompatibilitas seluruh migration/model dengan PostgreSQL belum diverifikasi.~~ Migration, seeder, dan seluruh feature test lulus di PostgreSQL (0.3.0).
10. Outlet (`outlets`, `outlet_id`) belum ada; tenant saat ini setara satu outlet (ADR-0004).
11. `business_profile` tersimpan di metadata tenant (central `tenants.data`) sebagai interim sampai ADR-0003/0004.

---

# 8. Functional Requirements

ID requirement bersifat stabil. Jangan mengganti ID ketika wording diperjelas; buat catatan perubahan pada version history.

## 8.1 Tenancy dan Platform

| ID | Requirement | Acceptance criteria |
|---|---|---|
| TEN-001 | Sistem membuat tenant baru dengan slug valid dan immutable. | Slug memenuhi regex `^[a-z][a-z0-9-]{2,29}$`, duplicate/reserved slug ditolak sebelum side effect. |
| TEN-002 | Provisioning tenant bersifat idempotent dan resumable. | Kegagalan pada langkah tertentu tercatat; `--resume <slug>` melanjutkan tanpa drop data tenant yang valid. |
| TEN-003 | Setiap tenant memiliki database operasional sendiri. | Tenant A dan B memiliki database berbeda; tidak ada tabel operasional bersama. |
| TEN-004 | Tenant di-resolve dari host/domain yang terdaftar. | Host tidak dikenal ditolak; tenant tidak boleh dipilih dari `tenant_id` request body. |
| TEN-005 | Platform operator terpisah dari merchant user. | Platform route dan merchant route memiliki auth/authorization boundary yang berbeda. |
| TEN-006 | Migration tenant dapat dijalankan untuk seluruh tenant aktif. | Deployment tidak dinyatakan sukses sebelum seluruh tenant migration selesai atau failure terlaporkan. |
| TEN-007 | Tenant dapat di-backup dan direstore secara independen. | Restore ke environment terisolasi menghasilkan data tenant yang konsisten tanpa tenant lain. |

## 8.2 Subscription dan Entitlement

| ID | Requirement | Acceptance criteria |
|---|---|---|
| SUB-001 | Platform memiliki plan dengan harga, interval, feature, dan limit. | Plan dapat dibaca sebagai config/data; perubahan tidak mengubah historical invoice. |
| SUB-002 | Tenant memiliki subscription lifecycle. | Status minimal: trialing, active, past_due, grace, suspended, cancelled, expired. |
| SUB-003 | Feature gate berlaku konsisten di backend. | User tidak dapat melewati gate hanya dengan menyembunyikan UI atau memanggil API langsung. |
| SUB-004 | Payment subscription diproses idempotently. | Callback/event yang sama tidak menggandakan invoice atau memperpanjang periode dua kali. |
| SUB-005 | Grace period dapat dikonfigurasi. | Merchant menerima status jelas dan akses dibatasi sesuai policy ketika subscription overdue. |
| SUB-006 | Subscription tenant tidak bercampur dengan payment setting transaksi merchant. | Kredensial billing platform dan payment gateway merchant berada di boundary penyimpanan yang berbeda. |

## 8.3 Business Profile dan Capability

| ID | Requirement | Acceptance criteria |
|---|---|---|
| VRT-001 | Tenant memiliki `business_profile` yang tervalidasi. | Onboarding hanya menerima profile yang terdaftar, minimal `fnb` dan `retail_store`; profile invalid ditolak. |
| VRT-002 | Capability dapat diaktifkan berdasarkan profile, plan, dan outlet config. | Backend resolver menghasilkan keputusan yang sama pada UI, API, job, dan report; entitlement tidak dapat dilewati dari client. |
| VRT-003 | Core transaction tidak memaksa field vertical-specific. | Retail dapat checkout tanpa kitchen state/table; F&B sederhana dapat menjual item tanpa serial/batch/expiry. |
| VRT-004 | Product mendukung optional variant dan UOM. | Product sederhana tetap dapat dijual; variant/conversion memiliki validasi dan historical snapshot saat transaksi. |
| VRT-005 | Retail mendukung barcode/SKU, stock transfer, return/exchange, dan optional traceability. | SKU/variant/stock movement tidak cross-outlet; exchange/traceability tercatat dan dapat diaudit. |
| VRT-006 | F&B mendukung modifier, table/QR, queue, dan kitchen workflow. | Modifier tersnapshot ke transaction detail; QR/order/kitchen status tetap tenant/outlet-scoped. |
| VRT-007 | Vertical baru memiliki fit-gap review sebelum supported. | Review mendokumentasikan capability, state machine, schema, permission, report, plan, migration, dan isolation test. |

## 8.4 POS dan Transaksi

| ID | Requirement | Acceptance criteria |
|---|---|---|
| POS-001 | Cashier dapat membuka/menutup shift. | Transaksi yang membutuhkan shift ditolak tanpa active shift. |
| POS-002 | Cashier dapat membuat cart, hold/resume, checkout, dan receipt. | Total, discount, tax/service charge, payment, change, dan receipt konsisten. |
| POS-003 | Transaksi memiliki origin dan outlet context. | Origin minimal `pos` atau `qr`; setiap transaksi memiliki tenant dan outlet dari server context. |
| POS-004 | Refund/void membutuhkan permission dan audit. | Record original tidak dihapus; reversal/return tercatat. |
| POS-005 | Stock decrement aman dari duplicate commit. | `stock_committed`/idempotency guard dan transaction lock mencegah double decrement. |

## 8.4 QR, Antrean, dan Kitchen

| ID | Requirement | Acceptance criteria |
|---|---|---|
| FNB-001 | Customer dapat membuka QR table session. | QR hanya membuka table milik tenant yang resolved; QR tenant lain tidak dapat digunakan. |
| FNB-002 | Customer dapat melihat menu sesuai availability dan outlet. | Harga dan availability berasal dari server; client tidak dapat mengubah total final. |
| FNB-003 | Customer dapat checkout via payment provider. | Draft order, payment reference, webhook, dan receipt memiliki korelasi unik. |
| FNB-004 | Sistem menghasilkan nomor antrean/order. | Nomor unik sesuai policy outlet dan tidak collision pada concurrent request. |
| FNB-005 | Kitchen menerima paid/confirmed order. | Ticket menampilkan item, modifier, note, waktu, nomor order, dan table/order context. |
| FNB-006 | Staff dapat mengubah kitchen status sesuai permission. | Transition ilegal ditolak dan perubahan diaudit. |
| FNB-007 | Public endpoint terlindungi. | Rate limit, signed/unguessable token, validation, dan abuse logging diterapkan. |

## 8.5 Retail/Store

| ID | Requirement | Acceptance criteria |
|---|---|---|
| RET-001 | Retail staff dapat mencari produk melalui barcode, SKU, nama, atau variant. | Hasil lookup hanya berasal dari tenant/outlet context dan menampilkan availability yang benar. |
| RET-002 | Product dapat memiliki variant dan atribut optional. | Variant SKU/barcode, harga, dan stock dapat dibedakan; product sederhana tetap dapat dijual tanpa variant. |
| RET-003 | Sistem mendukung UOM dan conversion optional. | Conversion factor tervalidasi, tidak menghasilkan stock negatif karena pembulatan diam-diam, dan tersnapshot pada transaksi. |
| RET-004 | Merchant dapat memindahkan stock antar outlet. | Transfer memiliki source/destination, status, actor, approval policy, dan mutation history. |
| RET-005 | Retail mendukung return dan exchange. | Original transaction tetap immutable; exchange menghasilkan reversal/new sale relation dan audit. |
| RET-006 | Traceability serial/batch/expiry/warranty dapat diaktifkan per profile/plan. | Data trace hanya diwajibkan saat capability aktif dan tidak bocor ke tenant/outlet lain. |
| RET-007 | Retail report dapat membedakan SKU, variant, UOM, margin, stock, return, dan outlet. | Metric memakai definisi yang konsisten dan tidak memaksakan kitchen/table metric. |

## 8.6 Back-office

| ID | Requirement | Acceptance criteria |
|---|---|---|
| OPS-001 | Merchant dapat mengelola product/category/menu. | Perubahan menu tidak merusak historical transaction price. |
| OPS-002 | Merchant dapat mengelola inventory/purchasing/supplier. | Receiving, mutation, opname, dan return menghasilkan audit/stock history. |
| OPS-003 | Merchant dapat mengelola customer/loyalty/voucher sesuai phase. | Data customer hanya terlihat pada tenant dan outlet scope yang diizinkan. |
| OPS-004 | Owner dapat melihat sales/profit/stock report. | Report mencerminkan outlet filter, business profile, dan periode secara konsisten. |
| OPS-005 | User/role/permission dapat dikelola merchant admin. | Platform permission tidak dapat diubah dari tenant area. |

---

# 9. Non-Functional Requirements

## 9.1 Security

- **Tenant boundary:** database per tenant; tidak menggunakan `tenant_id` sebagai satu-satunya kontrol isolasi.
- **Host-derived context:** tenant ditentukan dari verified domain/host atau trusted server context, bukan input user.
- **Authorization:** semua action sensitif diperiksa di backend; UI hiding bukan security control.
- **Credential handling:** secret payment dan secret integration terenkripsi; tidak masuk log, response, PRD, fixture, atau error message.
- **Authentication:** platform user dan tenant user dipisahkan. Session/token harus memiliki tenant context yang jelas.
- **Public QR:** gunakan UUID/token yang tidak mudah ditebak, signed URL bila relevan, rate limit, request validation, dan anti-enumeration response.
- **Auditability:** operasi payment, refund, void, stock adjustment, subscription, user/permission, provisioning, dan tenant access diaudit.
- **Webhook:** signature validation, idempotency key/reference, replay protection, dan safe retry.
- **Least privilege:** database role aplikasi, worker, migration/provisioner, dan operator dipisahkan sejauh feasible.
- **Data export/deletion:** harus memiliki authorization, audit, retention policy, dan dry-run sebelum destructive action.

## 9.2 Reliability

- Queue job memiliki retry/backoff, failure record, dan operational alert.
- Stock commit, payment callback, provisioning, dan subscription callback harus idempotent.
- Backup tenant harian dengan restore drill berkala.
- Tidak ada deploy tenant migration parsial yang diam-diam dianggap sukses.

## 9.3 Performance

- Dashboard/report berat menggunakan query terukur atau background job.
- Public menu dan QR checkout memakai cache yang tenant-aware dan tidak boleh bocor antar tenant.
- Indeks disiapkan untuk invoice/order number, status, outlet, created_at, payment reference, dan foreign key.
- Concurrency test diperlukan untuk stock terbatas, order number, webhook, dan subscription renewal.

## 9.4 Observability

Minimal log/metric/alert untuk:

- tenant resolution failure;
- provisioning step dan duration;
- migration success/failure per tenant;
- payment/webhook failure dan duplicate callback;
- stock commit failure;
- queue backlog/failure;
- subscription status transition;
- suspicious public QR activity;
- backup/restore result.

---

# 10. Target Technical Stack

| Layer | Target | Current state / note |
|---|---|---|
| Language/runtime | PHP 8.2+ | Sudah dipakai (`composer.json`). |
| Backend | Laravel 12 modular monolith | Sudah dipakai. |
| Tenant engine | `stancl/tenancy` | Terpasang v3.10 (0.3.0). |
| Database | PostgreSQL | PostgreSQL 17 untuk central + tenant (0.3.0); tests juga PostgreSQL. |
| Frontend | React 18 + Vite + TypeScript di repo `AchmadSae/PO-keun-FE`, client dibuat dari OpenAPI | Target (P7-15, P7-02 sampai P7-04). Sekarang Inertia.js 2 + React 18 di repo ini; tetap jalan sampai FE baru setara. |
| Styling | Tailwind CSS 3 | Sudah dipakai. |
| Auth/RBAC | Laravel Breeze + Spatie Permission | Sudah dipakai; perlu tenant-aware scope. |
| API auth | Cookie sesi + CSRF, satu alamat dengan FE (ADR-0008) | Target (P7-06.2). Sanctum terpasang, tokennya tidak dipakai. |
| Queue/cache/locks | Redis + Laravel Queue | Target; operational setup belum lengkap. |
| Payment transaction | Midtrans + Xendit via gateway manager | Sudah ada. |
| Platform billing | Reuse gateway abstraction dengan credential platform terpisah | Target; subscription flow belum ada. |
| Edge/routing | Reverse proxy + wildcard domain | Target; dev memakai `*.localhost`/test domain. |
| Object storage | S3-compatible storage untuk backup/assets | Target. |
| Local/staging | Docker Compose | Target baseline. |
| CI quality gate | PHPUnit/feature tests, isolation suite, lint/build | Sebagian tersedia; isolation gate belum ada. |

## 10.1 Keputusan Environment dan Domain

- `CENTRAL_DOMAIN` berasal dari environment, bukan hardcode.
- Development: `tenant-a.localhost` bila browser/OS mendukung wildcard localhost.
- Test: `tenant-a.test`, `tenant-b.test`, atau host override yang setara.
- Production: wildcard domain platform.
- Custom domain merchant ditunda fase berikutnya; tabel `domains` sejak awal mendukung lebih dari satu domain per tenant.

---

# 11. Arsitektur Sistem

## 11.1 Boundary Tingkat Tinggi

```mermaid
flowchart LR
    Customer[Customer mobile browser]
    Merchant[Merchant staff browser]
    Platform[Platform operator browser]
    Edge[Edge / reverse proxy / TLS]
    App[Laravel modular monolith]
    Central[(Central PostgreSQL\nplatform + billing)]
    TenantA[(Tenant DB A\npos_t_merchant_a)]
    TenantB[(Tenant DB B\npos_t_merchant_b)]
    Redis[(Redis\nqueue cache lock)]
    Object[(Object storage\nbackup assets)]
    Pay[Midtrans / Xendit]
    Worker[Queue workers]

    Customer --> Edge
    Merchant --> Edge
    Platform --> Edge
    Edge --> App
    App --> Central
    App --> TenantA
    App --> TenantB
    App --> Redis
    App --> Pay
    Pay -->|webhook| App
    Redis --> Worker
    Worker --> TenantA
    Worker --> TenantB
    Central --> Object
    TenantA --> Object
    TenantB --> Object
```

## 11.2 Aturan Central Database vs Tenant Database

### Central database — platform-owned

Berisi data lintas tenant yang dibutuhkan untuk routing, provisioning, dan subscription:

- `tenants`
- `domains`
- `platform_users`
- `plans`
- `subscriptions`
- `subscription_invoices`
- `provisioning_runs`
- platform audit/security events yang tidak menyimpan detail operasional tenant secara berlebihan

Central database **tidak** menjadi tempat transaksi, product, customer, stock, atau payment setting operasional merchant.

### Tenant database — merchant-owned

Berisi seluruh data operasional satu client/business:

- outlet dan outlet settings;
- users, roles, permissions;
- product, category, modifier, price/availability;
- customers, loyalty, vouchers, campaign;
- tables, table sessions, reservations;
- carts, transactions, transaction details, order queue;
- cashier shifts, payment settings, bank accounts;
- stock, purchasing, suppliers, returns;
- receivable, payable, profit, reports, audit logs;
- encrypted integration credentials milik merchant.

### 11.3 Tenant Boundary

Dalam PO-keun, **tenant = satu client/business account**, bukan satu outlet. Satu tenant dapat memiliki beberapa outlet. Subscription berada pada tenant; plan dapat membatasi jumlah outlet, user, transaksi, atau fitur.

Implikasi:

- semua operational table yang perlu dipisahkan antar outlet memiliki `outlet_id`;
- tenant database tetap menjadi boundary keamanan utama;
- outlet scope menjadi boundary authorization dan reporting kedua;
- user dapat diberi akses satu atau beberapa outlet sesuai role/policy;
- tidak ada cross-tenant foreign key atau query domain biasa ke database tenant lain.

---

# 12. Provisioning dan Tenant Lifecycle

## 12.1 Command Contract

Target command:

```bash
php artisan tenant:create <slug> "<Business Name>" \
  [--plan=<plan-code>] \
  [--admin-email=<email>] \
  [--domain=<domain>]
```

Resume:

```bash
php artisan tenant:create --resume <slug>
```

## 12.2 Provisioning Steps

1. Validasi slug, reserved words, domain, plan, dan admin input.
2. Buat central `tenants` row dengan status `provisioning`.
3. Buat `domains` row dan database `pos_t_<slug>`.
4. Jalankan seluruh tenant migrations.
5. Seed baseline: outlet pertama, settings, role/permission, plan entitlements yang relevan.
6. Buat admin tenant dengan secret awal yang tidak masuk log; wajib ganti password.
7. Set tenant `active` dan tulis hasil provisioning.
8. Kirim onboarding result tanpa mengekspos secret ke log atau response yang tidak perlu.

Setiap step dicatat pada `provisioning_runs` dengan status, timestamp, error-safe summary, dan retry/resume marker.

## 12.3 Tenant Lifecycle

```text
provisioning -> active -> past_due/grace -> suspended -> cancelled/archived
                 |             |
                 +-------------+--> reactivated setelah payment/review
```

Status subscription dan status tenant tidak identik. Tenant dapat tetap ada untuk backup/export walaupun akses operasional suspended.

---

# 13. Database Schema

> Schema di bawah adalah **representative target schema**, bukan migration siap eksekusi. Nama dan kolom final dikunci dalam ADR/schema review sebelum implementasi. Semua monetary value menggunakan integer unit terkecil yang disepakati (untuk IDR biasanya rupiah integer), bukan floating point.

## 13.1 Central Schema — Relation Table

| Entity/Class | Table | Key fields | Relation |
|---|---|---|---|
| `Tenant` | `tenants` | `id`, `slug`, `name`, `status`, `tier`, `timezone`, `locale`, `metadata`, timestamps | 1:N `Domain`; 1:1/N `Subscription`; 1:N `ProvisioningRun` |
| `Domain` | `domains` | `id`, `tenant_id`, `domain`, `type`, `is_primary` | N:1 `Tenant`; unique domain |
| `PlatformUser` | `platform_users` | `id`, `email`, `role`, `status`, `password_hash` | Platform-only; tidak memiliki relation ke operational tenant records |
| `Plan` | `plans` | `id`, `code`, `name`, `price`, `interval`, `features`, `limits`, `supported_verticals`, `active` | 1:N `Subscription`; N:M `Capability` entitlement |
| `BusinessProfile` | `business_profiles` | `id`, `code`, `version`, `config_schema`, `active` | N:M `Capability`; referenced by tenant profile assignment |
| `Capability` | `capabilities` | `id`, `code`, `vertical`, `config_schema`, `active` | N:M `BusinessProfile`; N:M `Plan` entitlement |
| `ProfileCapability` | `profile_capabilities` | `business_profile_id`, `capability_id` | N:1 `BusinessProfile`; N:1 `Capability` |
| `PlanCapability` | `plan_capabilities` | `plan_id`, `capability_id`, `limit_override` | N:1 `Plan`; N:1 `Capability` |
| `Subscription` | `subscriptions` | `id`, `tenant_id`, `plan_id`, `status`, `provider`, `provider_ref`, period fields | N:1 `Tenant`; N:1 `Plan`; 1:N `SubscriptionInvoice` |
| `SubscriptionInvoice` | `subscription_invoices` | `id`, `subscription_id`, `tenant_id`, `number`, `amount`, `status`, `provider_ref`, due/paid fields | N:1 `Subscription`; invoice history immutable setelah final |
| `ProvisioningRun` | `provisioning_runs` | `id`, `tenant_id`, `run_key`, `step`, `status`, `error_code`, timestamps | N:1 `Tenant`; resumable/idempotent |

### Central ERD

```mermaid
erDiagram
    TENANTS ||--o{ DOMAINS : owns
    TENANTS ||--o{ SUBSCRIPTIONS : has_history
    PLANS ||--o{ SUBSCRIPTIONS : selected_by
    PLANS ||--o{ PLAN_CAPABILITIES : grants
    CAPABILITIES ||--o{ PLAN_CAPABILITIES : included
    BUSINESS_PROFILES ||--o{ PROFILE_CAPABILITIES : supports
    CAPABILITIES ||--o{ PROFILE_CAPABILITIES : enabled_by
    SUBSCRIPTIONS ||--o{ SUBSCRIPTION_INVOICES : produces
    TENANTS ||--o{ SUBSCRIPTION_INVOICES : billed_to
    TENANTS ||--o{ PROVISIONING_RUNS : records
    PLATFORM_USERS {
        bigint id PK
        string email UK
        string role
        string status
    }
    TENANTS {
        string id PK
        string slug UK
        string name
        string status
        string timezone
        json metadata
    }
    DOMAINS {
        bigint id PK
        string tenant_id FK
        string domain UK
        string type
        boolean is_primary
    }
    PLANS {
        bigint id PK
        string code UK
        string name
        bigint price
        string interval
        json features
        json limits
        json supported_verticals
        boolean active
    }
    BUSINESS_PROFILES {
        bigint id PK
        string code UK
        string version
        json config_schema
        boolean active
    }
    CAPABILITIES {
        bigint id PK
        string code UK
        string vertical
        json config_schema
        boolean active
    }
    PLAN_CAPABILITIES {
        bigint plan_id FK
        bigint capability_id FK
        json limit_override
    }
    PROFILE_CAPABILITIES {
        bigint business_profile_id FK
        bigint capability_id FK
    }
    SUBSCRIPTIONS {
        bigint id PK
        string tenant_id FK
        bigint plan_id FK
        string status
        string provider
        string provider_ref
        datetime current_period_end
    }
    SUBSCRIPTION_INVOICES {
        bigint id PK
        bigint subscription_id FK
        string tenant_id FK
        string number UK
        bigint amount
        string status
        datetime paid_at
    }
    PROVISIONING_RUNS {
        bigint id PK
        string tenant_id FK
        string run_key UK
        string last_step
        string status
    }
```

> Foreign key notation di diagram central hanya berlaku di central database. Tidak ada FK dari central database langsung ke tabel tenant database.

## 13.2 Tenant Schema — Core Relation Table

| Entity/Class | Table | Key fields | Relation |
|---|---|---|---|
| `TenantProfile` | `tenant_profiles` | `business_profile_code`, `config`, `version` | Tenant-level selected profile and validated config; profile registry resides centrally |
| `ModifierGroup` | `modifier_groups` | `id`, `product_id`, `name`, `required`, `min_select`, `max_select` | F&B product modifier group; optional capability |
| `ModifierOption` | `modifier_options` | `id`, `modifier_group_id`, `name`, `price_delta`, `active` | N:1 `ModifierGroup`; snapshotted at transaction time |
| `Outlet` | `outlets` | `id`, `code`, `name`, `timezone`, `status`, address, profile override | 1:N `UserOutlet`; 1:N `Table`; 1:N `Transaction`; 1:N `CashierShift`; optional profile override |
| `User` | `users` | `id`, `name`, `email`, `password_hash`, `status` | N:M roles; N:M outlets; 1:N transactions/shifts/audits |
| `Role` / `Permission` | Spatie tables | package-managed keys | User authorization inside tenant database |
| `Category` | `categories` | `id`, `name`, `sort_order`, `active` | 1:N `Product` |
| `Product` | `products` | `id`, `category_id`, `sku`, `barcode`, `title`, `product_kind`, `buy_price`, `sell_price`, `active` | N:1 `Category`; 1:N `ProductVariant`; 1:N `TransactionDetail`; 1:N `StockMutation` |
| `ProductVariant` | `product_variants` | `id`, `product_id`, `sku`, `barcode`, `attributes`, `price_delta`, `active` | N:1 `Product`; optional for retail size/color/model |
| `UnitOfMeasure` | `units_of_measure` | `id`, `code`, `name`, `precision` | Used by product/stock; conversion rules optional |
| `UomConversion` | `uom_conversions` | `from_uom`, `to_uom`, `factor` | Converts pack/box/kg/liter; must be audited |
| `ProductOutletSetting` | `product_outlet_settings` | `product_id`, `outlet_id`, `price`, `stock`, `available` | N:1 `Product`; N:1 `Outlet`; unique pair |
| `ProductTrace` | `product_traces` | `product_id`, `outlet_id`, `serial_no`, `batch_no`, `expiry_at`, `warranty_until` | Optional serial/batch/expiry/warranty capability |
| `Table` | `tables` | `id`, `outlet_id`, `name`, `qr_uuid`, `capacity`, `status` | N:1 `Outlet`; 1:N `TableSession`; 1:N `Reservation` |
| `TableSession` | `table_sessions` | `id`, `table_id`, `session_uuid`, `status`, `customer_meta`, `expires_at` | N:1 `Table`; 1:N `Transaction`/order links |
| `Customer` | `customers` | `id`, contact/profile fields, loyalty fields | 1:N `Transaction`; 1:N voucher/segment records |
| `Cart` | `carts` | `id`, `user_id`, `outlet_id`, `product_id`, `qty`, `price`, hold fields | N:1 user/product/outlet |
| `Transaction` | `transactions` | `id`, `outlet_id`, `invoice`, `origin`, totals, payment status, `stock_committed` | N:1 outlet/customer/cashier; 1:N details; 1:N profit/returns |
| `TransactionDetail` | `transaction_details` | `id`, `transaction_id`, `product_id`, qty, historical price, modifier snapshot, `kitchen_status` | N:1 transaction/product |
| `OrderQueue` | `order_queues` | `id`, `outlet_id`, `transaction_id`, `order_number`, `status`, timestamps | 1:1/N transaction; drives display/KDS |
| `Reservation` | `reservations` | `id`, `outlet_id`, `table_id`, customer fields, slot, status, deposit ref | N:1 outlet/table; optional transaction/pre-order |
| `CashierShift` | `cashier_shifts` | `id`, `outlet_id`, `user_id`, open/close cash, status | N:1 outlet/user; 1:N transactions |
| `PaymentSetting` | `payment_settings` | provider config, encrypted secrets, active flags | Tenant-owned; optional outlet override |
| `StockMutation` | `stock_mutations` | product/outlet, type, qty, source, actor | N:1 product/outlet; immutable audit trail |
| `PurchaseOrder` | `purchase_orders` | outlet, supplier, status, totals | 1:N receiving/items/payables |
| `Supplier` | `suppliers` | supplier profile | 1:N purchase orders/payables |
| `AuditLog` | `audit_logs` | actor, action, subject, before/after, request metadata | Tenant-scoped; no secrets |
| `Profit` | `profits` | transaction, outlet, revenue/cost/margin | N:1 transaction/outlet |

### Tenant ERD — Core POS + Optional F&B/Retail Capabilities

```mermaid
erDiagram
    OUTLETS ||--o{ USERS_OUTLETS : grants
    USERS ||--o{ USERS_OUTLETS : assigned
    OUTLETS ||--o{ TABLES : contains
    TABLES ||--o{ TABLE_SESSIONS : opens
    TABLE_SESSIONS ||--o{ TRANSACTIONS : links
    OUTLETS ||--o{ TRANSACTIONS : records
    USERS ||--o{ TRANSACTIONS : cashiers
    CUSTOMERS ||--o{ TRANSACTIONS : places
    TRANSACTIONS ||--|{ TRANSACTION_DETAILS : contains
    PRODUCTS ||--o{ TRANSACTION_DETAILS : sold_as
    CATEGORIES ||--o{ PRODUCTS : groups
    PRODUCTS ||--o{ PRODUCT_OUTLET_SETTINGS : configured
    OUTLETS ||--o{ PRODUCT_OUTLET_SETTINGS : sells
    TRANSACTIONS ||--o| ORDER_QUEUES : receives_number
    OUTLETS ||--o{ ORDER_QUEUES : sequences
    TABLES ||--o{ RESERVATIONS : booked
    OUTLETS ||--o{ RESERVATIONS : manages
    USERS ||--o{ CASHIER_SHIFTS : opens
    OUTLETS ||--o{ CASHIER_SHIFTS : operates
    CASHIER_SHIFTS ||--o{ TRANSACTIONS : scopes
    TRANSACTIONS ||--o{ PROFITS : generates
    PRODUCTS ||--o{ STOCK_MUTATIONS : changes
    OUTLETS ||--o{ STOCK_MUTATIONS : scopes
    PRODUCTS ||--o{ PRODUCT_VARIANTS : has
    PRODUCTS ||--o{ PRODUCT_TRACES : tracks
    PRODUCTS ||--o{ MODIFIER_GROUPS : offers
    MODIFIER_GROUPS ||--o{ MODIFIER_OPTIONS : contains
    PRODUCTS ||--o{ PRODUCT_OUTLET_SETTINGS : configured
    OUTLETS ||--o{ PRODUCT_OUTLET_SETTINGS : sells
    TENANT_PROFILES ||--o{ OUTLETS : configures

    OUTLETS {
        bigint id PK
        string code UK
        string name
        string status
    }
    USERS {
        bigint id PK
        string email UK
        string name
        string status
    }
    TABLES {
        bigint id PK
        bigint outlet_id FK
        uuid qr_uuid UK
        string name
        int capacity
        string status
    }
    TABLE_SESSIONS {
        bigint id PK
        bigint table_id FK
        uuid session_uuid UK
        string status
        json customer_meta
        datetime expires_at
    }
    TRANSACTIONS {
        bigint id PK
        bigint outlet_id FK
        bigint customer_id FK
        bigint cashier_id FK
        string invoice UK
        string origin
        bigint grand_total
        string payment_status
        boolean stock_committed
    }
    TRANSACTION_DETAILS {
        bigint id PK
        bigint transaction_id FK
        bigint product_id FK
        int qty
        bigint unit_price
        string kitchen_status
        json modifier_snapshot
    }
    PRODUCTS {
        bigint id PK
        bigint category_id FK
        string sku UK
        string title
        bigint buy_price
        bigint sell_price
        boolean active
    }
    ORDER_QUEUES {
        bigint id PK
        bigint outlet_id FK
        bigint transaction_id FK
        string order_number
        string status
    }
```

### 13.2.1 Vertical Profile Mapping

```mermaid
flowchart TD
    Tenant[Tenant / Business Account] --> Profile[TenantProfile\nbusiness_profile + validated config]
    Profile --> FNB[F&B capabilities\nmodifier, table, QR, queue, kitchen]
    Profile --> Retail[Retail/Store capabilities\nbarcode, variant, UOM, transfer, exchange]
    Profile --> Core[POS Core capabilities\ncatalog, cart, payment, stock, report, audit]
    Plan[Plan Entitlement] --> Resolver[Capability Resolver]
    Outlet[Outlet Override] --> Resolver
    Profile --> Resolver
    Resolver --> API[Backend API / Policy]
    Resolver --> UI[UI composition]
    Resolver --> Job[Queue jobs / reports]
    Product[Product] --> Variant[Optional ProductVariant]
    Product --> Uom[Optional UOM conversion]
    Product --> Trace[Optional serial/batch/expiry]
    Variant --> Tx[Transaction snapshot]
    Uom --> Tx
    Trace --> Tx
```

Rules:

- `CapabilityResolver` adalah satu sumber keputusan backend untuk profile, plan, outlet override, permission, dan feature state.
- UI boleh membaca resolved capability untuk composition, tetapi API/service/job wajib resolve ulang.
- `product_kind`, `modifier_snapshot`, `variant_snapshot`, `uom_snapshot`, dan `trace_snapshot` menjaga historical transaction tanpa membaca konfigurasi live.
- Capability registry boleh berada di central config/registry, sedangkan assignment dan profile config berada di tenant DB; detail final ditetapkan dalam ADR schema.

## 13.3 Entity/Class Relation Matrix

Matrix ini menjadi referensi implementasi model/domain service. Model final harus mengikuti tenant connection yang aktif dan tidak melakukan query lintas tenant.

| Class | Aggregate owner | Relations | Boundary rule |
|---|---|---|---|
| `Tenant` | Central platform | `domains`, `subscriptions`, `provisioningRuns` | Central only; bukan model transaksi |
| `Subscription` | Central platform | `tenant`, `plan`, `invoices` | Billing platform; credential terpisah dari merchant payment |
| `Outlet` | Tenant | `users`, `tables`, `transactions`, `shifts`, `stock` | Selalu tenant-scoped; outlet filter wajib untuk operational action |
| `User` | Tenant | `roles`, `permissions`, `outlets`, `transactions`, `auditLogs` | Tidak boleh cross-tenant; platform user class terpisah |
| `Product` | Tenant | `category`, `outletSettings`, `transactionDetails`, `stockMutations` | Historical price disnapshot di detail transaksi |
| `TableSession` | Tenant | `table`, `transactions`, optional `reservation` | QR token hanya valid pada tenant/outlet context yang benar |
| `Transaction` | Tenant | `outlet`, `customer`, `cashier`, `details`, `payment`, `queue`, `profit`, `returns` | Aggregate financial; jangan delete untuk void/refund |
| `TransactionDetail` | Transaction | `product`, modifier snapshot, kitchen state | Tidak boleh membaca harga live untuk historical receipt |
| `OrderQueue` | Transaction/Outlet | `transaction`, `outlet`, display state | Order number unik per policy outlet/period |
| `Reservation` | Outlet | `table`, customer, pre-order transaction | Slot conflict dicek server-side dengan lock/constraint |
| `PaymentSetting` | Tenant | provider adapters | Secret encrypted, tidak dikirim ke frontend |
| `StockMutation` | Product/Outlet | product, outlet, source transaction/receiving/opname | Append-oriented; koreksi melalui mutation baru |
| `AuditLog` | Tenant/Platform | actor, subject, request context | Redact secret/PII; immutable untuk operasi sensitif |

## 13.4 Data Ownership dan Deletion

- Invoice, transaction, payment event, stock mutation, profit, dan audit log bersifat append-oriented dan tidak dihapus oleh UI biasa.
- Void/refund/return membuat reversal record dan audit event.
- Soft delete hanya untuk master data yang tidak merusak historical relation.
- Penghapusan tenant adalah operasi terpisah dengan confirmation, export/backup, retention, dan approval; tidak termasuk MVP self-service.

---

# 14. Use Case Diagram

```mermaid
flowchart LR
    Customer([Customer])
    Cashier([Cashier])
    Kitchen([Kitchen Staff])
    Manager([Outlet Manager])
    Owner([Merchant Owner])
    PlatformOps([Platform Operator])
    Payment([Payment Provider])
    Worker([Queue Worker])
    RetailStaff([Retail Staff])

    UC1((Scan QR / open menu))
    UC2((Create order / checkout))
    UC18((Scan barcode / select variant))
    UC19((Transfer stock / exchange item))
    UC20((Configure business profile / capabilities))
    UC3((Pay order))
    UC4((View receipt / order status))
    UC5((Manage POS transaction))
    UC6((Open / close shift))
    UC7((Process kitchen ticket))
    UC8((Call order number))
    UC9((Manage menu / table / outlet))
    UC10((Manage stock / purchasing))
    UC11((View reports / audit))
    UC12((Manage users / permissions))
    UC13((Create tenant / provision DB))
    UC14((Manage plan / subscription))
    UC15((Run backup / restore))
    UC16((Deliver webhook / payment event))
    UC17((Commit stock / notify systems))

    Customer --> UC1
    Customer --> UC2
    RetailStaff --> UC18
    RetailStaff --> UC19
    RetailStaff --> UC5
    Manager --> UC20
    Customer --> UC3
    Customer --> UC4
    Cashier --> UC5
    Cashier --> UC6
    Kitchen --> UC7
    Kitchen --> UC8
    Manager --> UC5
    Manager --> UC7
    Manager --> UC9
    Manager --> UC10
    Owner --> UC9
    Owner --> UC10
    Owner --> UC11
    Owner --> UC12
    PlatformOps --> UC13
    PlatformOps --> UC14
    PlatformOps --> UC15
    Payment --> UC16
    UC16 --> UC17
    Worker --> UC17
    UC2 --> UC3
    UC3 --> UC16
    UC17 --> UC7
```

---

# 15. Sequence Diagrams

## 15.1 Tenant Onboarding dan Subscription

```mermaid
sequenceDiagram
    actor Ops as Platform Operator
    participant App as Platform App
    participant Central as Central DB
    participant Provisioner as Tenant Provisioner
    participant TenantDB as New Tenant DB
    participant Mail as Notification Service

    Ops->>App: Submit tenant + plan + admin data
    App->>App: Validate slug/domain/plan
    App->>Central: Create tenants(status=provisioning)
    App->>Central: Create domains + provisioning_runs
    App->>Provisioner: Create pos_t_<slug>
    Provisioner->>TenantDB: Run tenant migrations
    Provisioner->>TenantDB: Seed outlet/settings/roles/admin
    Provisioner->>Central: Record completed steps
    Provisioner->>Central: Set tenant status=active
    App->>Central: Create subscription(trialing/active)
    App->>Mail: Send onboarding result without secret in logs
    Mail-->>Ops: URL + safe next steps

    alt Step failure
        Provisioner->>Central: Set provisioning status=failed + last_step
        Ops->>App: Resume tenant provisioning
        App->>Provisioner: Resume from last successful step
    end
```

## 15.2 QR Order sampai Kitchen

```mermaid
sequenceDiagram
    actor Customer
    participant Edge as Tenant-aware Edge
    participant API as Laravel API
    participant TenantDB as Tenant DB
    participant Payment as Midtrans/Xendit
    participant Queue as Redis Queue
    participant Kitchen as Kitchen Display

    Customer->>Edge: Open tenant domain + table QR
    Edge->>API: Resolve domain and QR uuid
    API->>TenantDB: Find table and active session
    TenantDB-->>API: Table/session/menu context
    API-->>Customer: Public menu + session token
    Customer->>API: Submit cart + checkout request
    API->>TenantDB: Validate price/availability/modifier
    API->>TenantDB: Create draft transaction + idempotency key
    API->>Payment: Create hosted payment
    Payment-->>API: payment reference/url
    API->>TenantDB: Save payment reference
    API-->>Customer: Payment URL
    Customer->>Payment: Complete payment
    Payment->>API: Signed webhook
    API->>API: Verify signature + idempotency
    API->>TenantDB: Mark payment paid
    API->>Queue: Dispatch stock commit/order routing
    Queue->>TenantDB: Lock and commit stock once
    Queue->>TenantDB: Create order queue number
    Queue->>Kitchen: Publish kitchen ticket
    Kitchen-->>API: Update item/order status
    API-->>Customer: Receipt/order status
```

## 15.3 Subscription Payment Event

```mermaid
sequenceDiagram
    participant Provider as Billing Provider
    participant App as Platform Billing Service
    participant Central as Central DB
    participant Entitlement as Entitlement Resolver
    participant TenantApp as Tenant API

    Provider->>App: Signed subscription webhook
    App->>App: Verify signature + deduplicate event
    App->>Central: Update invoice and subscription status
    App->>Central: Append platform audit event
    TenantApp->>Entitlement: Check tenant feature/limit
    Entitlement->>Central: Read active subscription snapshot
    Central-->>Entitlement: Plan + status + grace policy
    Entitlement-->>TenantApp: Allow, restrict, or suspend feature
```

---

# 16. Security Architecture dan Quality Gates

## 16.1 Mandatory Isolation Rules

1. Tidak ada operational query sebelum tenant context berhasil di-resolve.
2. Tidak menerima `tenant_id` dari client sebagai sumber kebenaran.
3. Tidak ada model tenant yang memakai central connection secara tidak sengaja.
4. Tidak ada query ke tenant database lain dari application domain biasa.
5. Tidak ada foreign key lintas database.
6. Cache key, queue payload, broadcast channel, file path, dan log context harus tenant-aware.
7. Worker harus memulihkan tenant context secara eksplisit sebelum menjalankan job.
8. Public QR token tidak boleh memungkinkan enumeration tenant/table/session.
9. Subscription entitlement wajib dicek di backend pada route/service yang dilindungi.
10. Secret tidak boleh berada dalam log, test output, screenshot, PRD, atau fixture.

## 16.2 Isolation Test Suite

Minimal test scenario:

- Tenant A dapat login ke domain A; domain B tidak dapat dipakai untuk session A.
- Product/customer/transaction/table Tenant A tidak muncul pada query Tenant B.
- ID yang sama atau token yang ditebak dari Tenant A tidak mengembalikan record Tenant B.
- QR order Tenant A tidak dapat checkout ke Table Tenant B.
- Queue worker Tenant A tidak menulis stock Tenant B.
- Cache, broadcast, notification, export, dan report tidak cross-tenant.
- Platform operator hanya dapat melakukan operasi yang secara eksplisit diizinkan dan seluruh akses diaudit.
- Subscription suspended pada Tenant A tidak membatasi Tenant B.

Fitur baru yang menyentuh data tenant **tidak boleh merge** tanpa test isolasi yang sesuai.

## 16.3 Operational Security Gates

- SAST/dependency audit di CI.
- Secret scanning.
- Migration review untuk destructive change.
- Payment webhook contract test.
- Restore drill terjadwal.
- Review rate-limit dan abuse telemetry untuk public endpoint.

---

# 17. API dan Integration Contract Awal

## 17.1 Domain Groups

| Group | Contoh endpoint target | Auth/boundary |
|---|---|---|
| Platform | `/platform/tenants`, `/platform/plans`, `/platform/subscriptions` | Platform user only |
| Merchant | `/dashboard/*` (Inertia), `/api/v1/*` (FE baru, ADR-0008) | Tenant user + role/permission |
| Public QR | `/api/qr/{qr_uuid}`, `/api/qr/{session}/checkout` | Tenant resolved from domain + public token/rate limit |
| Payment webhook | `/api/webhooks/{provider}` | Provider signature; no browser session |
| Kitchen/display | `/api/kitchen/*`, display token/channel | Tenant + outlet scoped; F&B capability |
| Retail/catalog | `/api/catalog/*`, `/api/stock/transfers`, `/api/returns/*` | Tenant + outlet scoped; retail capability |
| Capability/profile | `/api/merchant/profile`, `/api/merchant/capabilities` | Tenant admin + plan entitlement |

## 17.2 API Rules

Capability-specific API must fail closed when profile/plan/outlet configuration does not permit the capability. Generic POS endpoints remain available only for the core contract.

- Input validation server-side.
- Monetary total dihitung ulang server-side.
- Semua mutation penting memiliki idempotency strategy.
- Response error tidak membocorkan apakah record tenant lain ada.
- API versioning diperlukan saat ada breaking change. Versi, format respons dan error, paginasi, dan aturan kompatibilitas: ADR-0008.
- Webhook menerima event duplicate dan out-of-order secara aman.

---

# 18. UI Reference

## 18.1 Status

**Wireframe low-fidelity tersedia di [`docs/ui/`](docs/ui/README.md) (P7-01 dan P7-15.6, 54 layar) dan menjadi referensi beku saat PR P7-01 di-merge.** Design system: AntTech 3.0 opsi C (Modul). Uji dengan persona sungguhan belum dilakukan, dan kebutuhan layar yang belum didukung backend didaftar di `docs/ui/wireframes/index.html`.

Referensi UI tetap di repo ini. Implementasinya di `AchmadSae/PO-keun-FE`. Layar untuk printer, promo, impor CSV, dan toko online ditambahkan di P7-15.6 (M-27 sampai M-34, C-06 sampai C-10).

UI harus dikomposisikan dari resolved business profile/capability:

- F&B: menu/modifier/table/QR/queue/KDS/reservation surfaces.
- Retail/Store: barcode/SKU/variant/UOM/stock transfer/return-exchange/traceability surfaces.
- Core: catalog, cart, payment, stock, customer, report, shift, audit, subscription surfaces.

Satu shell aplikasi boleh dipakai bersama, tetapi navigation, field, workflow, validation, dan empty state tidak boleh menampilkan capability yang tidak aktif.

## 18.2 UI Surface yang Akan Ditentukan

1. Platform operator: tenant list, provisioning status, plans, subscriptions, invoices, audit.
2. Merchant onboarding: setup outlet, menu, user, payment, QR/table, impor data awal dari CSV.
3. POS cashier: product grid, cart, tax/service charge, payment, shift, hold/resume.
4. Kitchen display: ticket lanes, timer, order number, item status.
5. Queue display: now serving, ready, recall, branding outlet.
6. Customer QR: menu, modifier, cart, payment, receipt, order status.
7. Owner dashboard: sales, profit, stock, outlet comparison, subscription status.
8. Settings: profile, outlet, payment, tax/service charge, printer dan laci uang, roles, integrations.
9. Promo: kampanye berjadwal, kuota, kode voucher umum.
10. Online store management (retail, add-on): profil, produk online, tautan marketplace, tarif kirim, pesanan dan pengiriman.
11. Online store (pembeli): katalog, detail produk, checkout dengan ongkir, status pengiriman.

## 18.3 UI Acceptance Gate

UI reference baru masuk PRD setelah:

- tenant/outlet context dan permission matrix sudah final;
- API contract minimal sudah stabil;
- error/loading/empty/offline state sudah didefinisikan;
- mobile customer flow dan desktop staff flow diuji terhadap persona;
- tidak ada UI yang mengandalkan security dari hidden field atau hidden button saja.

---

# 19. Migration dan Delivery Roadmap

## Phase 0 — Architecture Freeze

- Review PRD.
- Review dan approve ADR-0001 sampai ADR-0007:
  - [ADR-0001 — Modular Monolith Boundary](docs/adr/0001-modular-monolith-boundary.md)
  - [ADR-0002 — Central vs Tenant Database](docs/adr/0002-central-vs-tenant-database.md)
  - [ADR-0003 — Business Profile & Capability Registry](docs/adr/0003-business-profile-capability-registry.md)
  - [ADR-0004 — Tenant vs Outlet Profile](docs/adr/0004-tenant-vs-outlet-profile.md)
  - [ADR-0005 — Core Transaction & Optional Vertical Snapshot](docs/adr/0005-core-transaction-optional-vertical-snapshot.md)
  - [ADR-0006 — PostgreSQL Migration from MySQL](docs/adr/0006-postgresql-migration-from-mysql.md)
  - [ADR-0007 — Service Extraction Threshold](docs/adr/0007-service-extraction-threshold.md)
- Inventaris migration/model/route existing.
- Putuskan PostgreSQL version, local Docker profile, dan backup target.

**Exit gate:** ADR-0001 sampai ADR-0007 approved atau memiliki keputusan eksplisit yang ditunda; belum menulis feature vertical baru di atas tenancy/module boundary yang belum jelas.

**Status 2026-12-09:** ADR-0001 sampai ADR-0007 Approved (Achmad). Exit gate Phase 0 terpenuhi.

## Phase 1 — Platform/Tenancy Foundation

- Pasang dan konfigurasi `stancl/tenancy`.
- Pisahkan central migrations dan tenant migrations.
- Implement domain resolution, tenant context, central/platform auth boundary.
- Implement `tenant:create`, resume, provisioning audit.
- Implement first tenant DB dan baseline seed.
- Implement isolation test harness.

**Exit gate:** Tenant A/B provisioned; isolation suite hijau; failure/resume teruji.

**Status 2026-12-09:** exit gate terpenuhi untuk ADR-0002; CI gate (`.github/workflows/ci.yml`) sudah ada, tinggal dijadikan required check di branch protection dan persetujuan isolation gate oleh Ahmad. Domain resolution memakai full domain di tabel `domains` (`<slug>.<TENANT_BASE_DOMAIN>`).

## Phase 2 — MySQL to PostgreSQL Compatibility

- Buat PostgreSQL Docker environment.
- Verifikasi data types, JSON/JSONB, UUID, indexes, constraints, enum/status strategy.
- Port existing tenant migrations.
- Data migration rehearsal dari fixture/snapshot non-production.
- Reconcile current uncommitted QR scaffold dengan schema target.

**Exit gate:** migration fresh + seeded + representative data migration + tests berhasil di PostgreSQL.

**Status 2026-12-09:** fresh migration, seed, dan seluruh test lulus di PostgreSQL (kini juga di CI). Rekonsiliasi terdokumentasi dan diuji (`docs/runbooks/reconciliation.md`), backup/restore per tenant otomatis (`scripts/ci/tenant-backup-restore-check.sh`). Sisa: persetujuan Ahmad atas `docs/runbooks/cutover-recovery.md`; fixture Retail menunggu ADR-0003 (Phase 3). Data migration tidak diperlukan (belum ada data produksi). QR scaffold sudah menjadi tenant migration.

## Phase 3 — Core POS in Tenant Context

- Pindahkan transaction/cart/product/customer/inventory/shift/payment settings ke tenant DB.
- Tambahkan outlet scope.
- Tambahkan `business_profile`, capability registry, `CapabilityResolver`, dan plan entitlement.
- Audit, permission, report, receipt, refund/return.
- Pastikan worker dan cache tenant-aware.

**Exit gate:** POS daily operation berjalan dalam tenant A/B tanpa cross-read; profile F&B dan Retail dapat memakai core flow tanpa fork.

**Status 2026-12-13:** semua kartu P3-01 sampai P3-10 selesai dan menunggu merge (PR bertumpuk). Exit gate dieksekusi oleh `PhaseThreeExitGateTest`: tenant `fnb` dan `retail_store`, masing-masing dua outlet, menjalankan shift → keranjang → checkout → (QR + pembayaran untuk F&B; QR ditolak untuk Retail) → retur → laporan outlet → tutup shift lewat route yang sama, tanpa data tenant/outlet lain terbaca. Backlog terbuka dari temuan Phase 3: P3-11 sampai P3-14.

## Phase 4 — F&B Vertical Experience

- Public QR menu dan table session.
- Modifier/add-on snapshot, checkout/payment webhook/receipt.
- Order number dan queue display.
- Kitchen queue/status.
- Reservation/pre-order setelah order core stabil.

**Exit gate:** end-to-end F&B QR → payment → stock → queue → kitchen → receipt.

## Phase 5 — Retail/Store Vertical Experience

- Barcode/SKU lookup dan variant/attribute.
- Price list/promo dan optional UOM/conversion.
- Stock transfer antar outlet.
- Return/exchange retail.
- Optional serial/batch/expiry/warranty tracking.
- Retail report: SKU, variant, margin, stock, return, dan outlet.

**Exit gate:** end-to-end Retail scan → checkout → stock mutation → transfer/return → report, tanpa kitchen/table dependency.

## Phase 6 — Subscription dan Platform Operations

- Plans, subscriptions, invoices, entitlement, grace/suspend.
- Platform billing provider integration dengan idempotency.
- Backup/restore, monitoring, operator audit.

**Exit gate:** trial → active → past_due → grace → suspended → reactivated teruji.

## Phase 7 — UI Reference dan Pilot

- Finalisasi UI reference/wireframe.
- Lengkapi backend dan API `/api/v1` (P7-06 sampai P7-14).
- Implement merchant/customer/platform UI berdasarkan API yang stabil, di repo `AchmadSae/PO-keun-FE` (P7-15, P7-02, P7-03, P7-04).
- Pilot 1–3 merchant/outlet.
- Ukur KPI dan catat perubahan major pada PRD/ADR.

---

# 20. Definition of Done

Sebuah modul dianggap selesai jika:

1. Requirement ID yang relevan memiliki acceptance test.
2. Kode berjalan pada target PostgreSQL environment.
3. Tenant context, outlet scope, permission, audit, dan rate limit sesuai kebutuhan.
4. Isolation test tersedia untuk fitur yang menyentuh data tenant.
5. Unit/integration/feature test lulus.
6. Migration forward dan rollback/recovery plan direview.
7. Queue/webhook operation idempotent jika relevan.
8. Tidak ada secret dalam code/log/test artifact.
9. Dokumentasi modul, API, dan operational runbook diperbarui.
10. PRD/ADR/version history diperbarui bila keputusan atau scope berubah.

---

# 21. Risiko dan Mitigasi

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Retrofit MySQL ke PostgreSQL terlambat | Feature code dibangun di atas schema yang salah | Jadikan Phase 0–2 gate; jangan menambah banyak feature sebelum compatibility pass |
| `stancl/tenancy` belum terpasang | Arsitektur target belum executable | Buat ADR + spike kecil sebelum migrasi besar |
| Existing migrations single-tenant | Data dan model sulit dipisah | Inventaris tabel central/tenant; buat tenant migration set baru, bukan blind copy |
| Cross-tenant leak dari cache/queue | Insiden keamanan berat | Tenant-aware key/payload + isolation suite + CI merge gate |
| Payment webhook duplicate/out-of-order | Double charge/stock/profit | Signature, idempotency, unique references, transaction lock |
| Provisioning gagal di tengah | Tenant setengah jadi | `provisioning_runs`, resumable command, status explicit |
| Subscription gate hanya di frontend | Merchant bypass plan lewat API | Entitlement backend service + authorization test |
| Query report berat | Downtime/lambat saat merchant tumbuh | Index, async report, tenant-aware caching, load test |
| Secret payment masuk log | Credential compromise | Encryption, redaction, secret scanning, log review |
| Scope F&B terlalu luas untuk Januari 2027 | MVP tidak selesai | Prioritaskan tenancy + POS + QR/order queue; reservation/KDS bertahap |
| Working tree memiliki scaffold belum terintegrasi | Konflik schema/ownership | Audit file, test, dan keputusan merge sebelum Phase 2 selesai |

---

# 22. Open Decisions

Item berikut harus dijawab dalam review arsitektur dan/atau ADR, bukan diimprovisasi saat coding:

1. **Subscription provider:** Midtrans, Xendit, atau provider khusus recurring; rekomendasi awal: abstraction yang mendukung invoice/manual renewal sebelum recurring penuh.
2. **Tenant DB lifecycle:** database per tenant di satu PostgreSQL cluster atau instance/cluster terpisah untuk tier enterprise; rekomendasi MVP: satu cluster dengan database terpisah.
3. **Tenant identifier:** slug sebagai identifier publik immutable, UUID internal sebagai identifier tambahan; rekomendasi: slug immutable + central ID.
4. **Outlet pricing/stock:** shared product catalog dengan `product_outlet_settings` atau product copy per outlet; rekomendasi: shared catalog + outlet settings untuk menghindari duplikasi.
5. **Auth strategy:** session untuk staff dan token/signed session untuk public QR; rekomendasi: pisahkan public flow dari staff session. Cara login FE terpisah: cookie sesi + CSRF (ADR-0008).
6. **Offline mode:** PWA queue/sync terbatas atau manual fallback; rekomendasi: manual fallback dulu, offline sync penuh setelah data model stabil.
7. **Custom domain:** ditunda sampai fase 2; tabel `domains` mendukung sejak awal.
8. **Data residency/retention:** policy final untuk tenant export, deletion, invoice, audit, dan backup retention.

---

# 23. Referensi Repository dan Vault

## Repository

- `AGENTS.md` — current stack, commands, middleware, gotchas.
- `README.md` — current product/module overview.
- `docs/architecture-overview.md` — current application flow.
- `docs/feature-index.md` — current feature map.
- `docs/features/` — module details and limitations.
- `TECHNICAL_PRD.md` — prior QR/self-order technical draft; retained as historical reference.
- `prd-business.md` — prior stakeholder/business PRD; retained as historical reference.
- `database_design.md` — prior QR schema summary; retained as historical reference.

## Vault

- `RW/Projects/PO-keun/Background PO-keun.md` — product background, codebase assessment, market-derived priorities, and tenancy direction.
- `RW/Projects/PO-keun/Riset Pasar POS-keun.md` — market/competitor analysis and positioning.
- `RW/Projects/SIAKAD/Phase 1 - Foundation.md` — tenancy/security pattern to mirror.
- SIAKAD ADR reference: `D:/development/SIAKAD/docs/adr/0001-multi-tenancy-db-per-tenant.md` and `0004-tenancy-schema-and-provisioning.md`.

---

# 24. Approval Checklist

PRD versi 0.3.0 siap menjadi dasar diskusi, tetapi belum menjadi kontrak implementasi sampai checklist berikut direview:

- [ ] Product scope dan target persona disetujui.
- [ ] Tenant boundary = client/business, outlet sebagai entity di dalam tenant, disetujui.
- [x] Database-per-tenant dan central/tenant split disetujui (ADR-0002, 2026-12-09).
- [x] PostgreSQL sebagai target database disetujui (ADR-0002 keputusan 1).
- [x] `stancl/tenancy` sebagai target library disetujui setelah spike kompatibilitas (v3.10 terpasang, test lulus).
- [ ] Subscription lifecycle dan entitlement minimum disetujui.
- [ ] Isolation test sebagai merge gate disetujui.
- [ ] Migration/rollback plan disetujui.
- [ ] UI reference memang ditunda sampai backend stack/API baseline stabil.
- [x] ADR-0001 Modular Monolith Boundary direview dan disetujui (2026-12-09).
- [x] ADR-0002 Central vs Tenant Database direview dan disetujui (2026-12-09).
- [x] ADR-0003 Business Profile & Capability Registry direview dan disetujui.
- [x] ADR-0004 Tenant vs Outlet Profile direview dan disetujui.
- [x] ADR-0005 Core Transaction & Optional Vertical Snapshot direview dan disetujui.
- [x] ADR-0006 PostgreSQL Migration from MySQL direview dan disetujui.
- [x] ADR-0007 Service Extraction Threshold direview dan disetujui.

**Status approval saat ini:** Draft — ADR-0001 sampai ADR-0007 Approved (2026-12-09). ADR-0001 dan ADR-0002 sudah diimplementasikan (0.3.0, 0.3.1); ADR-0003 sampai ADR-0005 dan ADR-0007 menunggu implementasi di Phase 3 dan sesudahnya (ADR-0006 engine sudah berjalan).
