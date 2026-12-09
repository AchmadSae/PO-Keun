# ADR-0001: Batas Modular Monolith PO-keun

- **Status:** Approved
- **Tanggal:** 2026-12-06
- **Disetujui:** 2026-12-09, Achmad (keputusan open decisions di bagian akhir sudah diresolusi)
- **Terkait:** PRD.md §2, §7, §10, §19
- **Scope:** Struktur aplikasi dan batas dependency antar modul

## Konteks

PO-keun berkembang dari POS Laravel single-tenant menjadi platform SaaS multi-tenant dengan dua vertical awal: F&B dan Retail/Store. Keduanya memiliki banyak alur berbeda, tetapi tetap berbagi transaksi, pembayaran, catalog, inventory, customer, audit, dan subscription. Memecahnya langsung menjadi microservices akan menambah network failure, distributed transaction, deployment, dan operational overhead sebelum boundary bisnis tervalidasi.

Sebaliknya, flat Laravel app dengan controller/model yang saling mengakses bebas akan menjadi god monolith: logic F&B dan Retail menyebar, perubahan sulit diuji, dan capability/tenant boundary mudah terlewati.

## Keputusan

PO-keun menggunakan **Laravel Modular Monolith** sebagai arsitektur aplikasi awal. Satu aplikasi/deployment Laravel memiliki module boundary eksplisit berikut:

```text
app/Domain/
├── Platform/       # tenancy, provisioning, subscription, billing, platform ops
├── Core/           # catalog, sales, payment, inventory, purchasing, customer, reporting, audit
├── Fnb/            # table, modifier, QR order, queue, kitchen, reservation
├── Retail/         # barcode/SKU, variant, UOM, transfer, exchange, traceability
└── Shared/         # value object, clock, idempotency, domain contracts terbatas
```

### Aturan dependency

1. `Platform` mengatur tenant context dan subscription; tidak membaca transaksi tenant melalui domain query biasa.
2. `Core` menyediakan aggregate dan contract reusable untuk semua vertical.
3. `Fnb` dan `Retail` boleh menggunakan `Core` contract, tetapi tidak boleh saling mengimpor implementation internal.
4. `Shared` hanya berisi primitive/value object/cross-cutting contract yang benar-benar umum; tidak boleh menjadi dumping ground.
5. Controller menerima request, memanggil application service/use case, lalu mengembalikan response. Business invariant tidak diletakkan di controller.
6. Module berkomunikasi melalui application service, interface, command, atau domain event. Akses langsung ke repository/model internal module lain dilarang kecuali dependency contract disetujui.
7. Setiap module memiliki route, policy/permission, migration, event/job, test, dan dokumentasi yang dekat dengan module tersebut. Lokasi teknis final boleh bertahap selama ownership tetap jelas.
8. Semua module yang menyentuh data tenant wajib memulihkan tenant context secara eksplisit pada queue job, cache, broadcast, dan notification.
9. Tidak ada module yang membuat keputusan feature hanya berdasarkan frontend. Capability harus di-resolve di backend.

### Batas awal yang wajib dipertahankan

- `POS Core` tidak boleh mewajibkan kitchen/table untuk transaksi retail.
- `Retail` tidak boleh mewajibkan variant/serial/UOM untuk transaksi F&B sederhana.
- Payment, stock, refund/return, historical price, tenant isolation, authorization, dan audit adalah invariant lintas vertical.
- Extraction menjadi service terpisah bukan bagian dari baseline; lihat ADR-0007.

## Alternatif yang Ditolak

| Alternatif | Alasan ditolak |
|---|---|
| Microservices sejak awal | Terlalu mahal secara operasional; distributed transaction untuk payment-stock-profit belum memberi manfaat yang terbukti. |
| Flat Laravel tanpa module boundary | Dependency menyebar, `if business_type` bertambah di banyak layer, dan test isolation menjadi sulit. |
| Aplikasi F&B dan Retail terpisah | Menggandakan core POS dan membuat bug parity, billing, tenancy, serta security lebih mahal. |
| Package Laravel terpisah untuk setiap module sejak hari pertama | Memperkenalkan versioning/autoloading overhead sebelum public contract stabil; dapat dipertimbangkan setelah module matang. |

## Konsekuensi

### Positif

- Satu deployment dan transaction boundary memudahkan konsistensi payment, stock, profit, dan audit.
- F&B dan Retail dapat berbagi core tanpa fork aplikasi.
- Module dapat diekstrak kemudian melalui contract yang sudah ada.
- Testing dapat dibagi per module sekaligus diuji lintas module pada critical flow.

### Negatif/konsekuensi wajib

- Tim harus disiplin terhadap dependency rule; Laravel tidak otomatis menegakkan semua boundary.
- CI perlu menambahkan architecture/dependency check secara bertahap.
- Shared kernel harus dikurasi agar tidak berubah menjadi tempat semua logic.
- Satu deployment berarti release yang rusak pada core berpotensi mempengaruhi semua vertical; mitigasi dengan feature flag, migration gate, queue isolation, dan rollback.

## Quality Gates

- Unit test per module.
- Contract test antar `Core` dan vertical.
- Tenant isolation test untuk setiap fitur yang membaca/menulis data tenant.
- Test bahwa Retail dapat checkout tanpa kitchen/table dependency.
- Test bahwa F&B dapat checkout tanpa serial/batch/expiry requirement.
- Static/dependency rule untuk mencegah F&B ↔ Retail direct implementation dependency.

## Keputusan yang Disetujui

1. **Struktur fisik:** `app/Domain/*` dipakai sekarang melalui pemindahan mekanis (namespace + folder) tanpa mengubah logic bisnis. Pemindahan dilakukan per modul dan setiap batch dijaga oleh test suite.
2. **Architecture check:** aturan berbasis namespace/import diverifikasi oleh test PHPUnit (`tests/Architecture/ModuleBoundaryTest.php`) tanpa tool tambahan. Pelanggaran baru gagal di CI; pelanggaran yang sudah ada dicatat sebagai baseline dan tidak boleh bertambah (ratchet) untuk dependency antar context di dalam `Core`.
3. **Composer package per module:** ditunda sampai contract dan ownership stabil.

### Layout modul yang berlaku

```text
app/Domain/
├── Platform/     tenancy, provisioning, registry central (sudah ada)
├── Core/         konteks bersama: Catalog, Sales, Payment, Inventory, Purchasing, Customer, Cashier, Audit, Settings
├── Fnb/          table, table session, QR order
├── Retail/       skeleton; fitur retail belum ada
└── Shared/       value object dan contract terbatas; dimulai kosong
```

Kode platform-wide dan framework-coupled tetap di lokasi asalnya: `App\Models\User`, `App\Models\Region\*`, controller auth/profile/user/role/permission/dashboard/document/notification/region, `App\Support\*`, `app/Http/Middleware/*` (kecuali middleware cashier shift), dan `app/Providers`.

### Aturan tambahan dari keputusan

- Aturan dependency di atas bersifat wajib. Dependency antar context di dalam `Core` diizinkan, tetapi jumlahnya di-ratchet terhadap baseline.
- Polymorphic relation memakai morph map dengan alias stabil, sehingga pemindahan kelas tidak mengubah data yang tersimpan.
- Detail file dan ownership ada di [docs/modules.md](../modules.md).
