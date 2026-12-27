# Review backend Phase 1–6 (P6-06, 2026-12-26)

Review dilakukan sebelum integrasi UI (Phase 7) dan sebelum Ahmad menguji manual lewat Postman. Bug di sini **belum diperbaiki**. Tiap temuan diusulkan menjadi kartu terpisah.

## Cara review

- **Inventaris semua 256 endpoint** dari route terdaftar (generator `docs:api`): autentikasi, permission, capability, syarat tambahan (shift kasir, konfirmasi password, throttle), dan aturan validasi (FormRequest, `validate()` di controller dan helper privat).
- **Smoke test** semua halaman GET dashboard tanpa parameter sebagai super-admin di tenant test (PostgreSQL), lewat test sementara yang tidak di-commit.
- **Probe terarah** untuk dugaan bug: peran, pengaturan oleh kasir, checkout tunai.
- **Baca kode** untuk alur yang validasinya ada di service: checkout POS (`CheckoutService`), webhook Midtrans/Xendit, QR checkout, pengaturan.

## Temuan

| # | Tingkat | Endpoint | Temuan | Bukti | Usulan |
|---|---|---|---|---|---|
| 1 | kritis | `POST /dashboard/roles`, `PUT /dashboard/roles/{role}` | `RoleController` memakai `App\Http\Requests\RoleRequest`, tetapi class itu tidak ada (tidak pernah ada di riwayat git). Peran tidak bisa dibuat atau diubah. | Probe: `500 Class "App\Http\Requests\RoleRequest" does not exist` | **Diperbaiki di P6-07 (#108):** `RoleRequest` dibuat, peran `super-admin` tidak bisa diubah atau dihapus (403). |
| 2 | penting | `GET /dashboard/receivables/aging` | Error 500 di PostgreSQL. Query `ORDER BY COALESCE(total_receivable, …)` memakai alias kolom di dalam ekspresi, dan PostgreSQL tidak mengizinkannya. | Probe: `SQLSTATE[42703] column "total_receivable" does not exist` | **Diperbaiki di P6-08 (#109):** urutan memakai subquery; sisa pelanggan teratas kini hanya dari piutang belum lunas (sebelumnya pembayaran piutang lunas ikut dikurangkan). Sama untuk hutang supplier. |
| 3 | penting | `POST /dashboard/settings/target`, `/settings/loyalty`, `/settings/store` | Hanya dijaga permission `dashboard-access`, yang dimiliki peran `cashier`. Kasir bisa mengubah target penjualan, aturan loyalti, dan profil toko. | Probe: kasir `POST /dashboard/settings/target` → 302 sukses. Loyalti lolos otorisasi, hanya kena validasi. | **Diperbaiki di P6-09 (#110):** permission `settings-access` (lihat) dan `settings-update` (ubah); kasir tidak mendapat keduanya. Tenant lama: migrasi memberikannya ke peran lain yang punya `dashboard-access`. |
| 4 | penting | `POST /dashboard/transactions/store` | Checkout tunai tidak menolak uang kurang dari total: transaksi tercatat `paid` dengan `cash` di bawah `grand_total`, kembalian 0. Tidak ada validasi request sama sekali (`cash`, `customer_id`, `bank_account_id`, `due_date`). | Probe: `cash=0`, total 50.000 → `payment_status: paid` | **Diperbaiki di P6-10 (#111):** tunai dengan `cash` di bawah total ditolak 422 (field `cash`) tanpa menulis apa pun; input divalidasi `CheckoutRequest`. |
| 5 | penting | F&B QR order | Belum ada endpoint pengelolaan meja (`tables`) dan QR-nya, dan seeder `--sample` tidak membuat meja. Alur QR hanya bisa diuji dengan membuat meja lewat tinker. | `grep`: tidak ada route/controller yang membuat `Table`. | **Diperbaiki di P6-11 (#112):** endpoint `/dashboard/tables` (buat, ubah, nonaktifkan/aktifkan, QR baru, unduh QR SVG/PNG) dan meja contoh di `--sample`. Halaman UI menyusul di Phase 7. |
| 6 | minor | `POST /api/webhooks/midtrans`, `/xendit` | Pada error tak terduga, respon 500 menyertakan `$e->getMessage()` ke pemanggil (bisa membuka detail SQL/internal). | `PaymentWebhookController`: `'message' => $e->getMessage()` | Pesan umum ke luar, detail hanya di log. |
| 7 | minor | `POST /api/webhooks/midtrans` | `gross_amount` notifikasi tidak dibandingkan dengan `grand_total` transaksi. Signature mengikat nominal, jadi risikonya rendah selama server key aman. | Baca kode webhook. | Tolak/log selisih nominal (seperti rekonsiliasi P6-02 yang di-revert). |

## Bukan bug, tetapi perlu diketahui saat uji

- Halaman `dashboard/product-attributes` dan `reports/retail` menjawab 403 di tenant F&B: memang capability profil retail.
- `regions/*`, `receivables/customer-statement`, `payables/supplier-statement` butuh query (`province_id`, `customer_id`, ...). Contoh query ada di koleksi.
- Endpoint peran, pengaturan pembayaran, dan rekening bank butuh `POST /confirm-password` lebih dulu.
- Semua route dashboard butuh email terverifikasi dan password sementara sudah diganti. Akun demo `--sample` sudah memenuhi keduanya (sejak P6-18; tenant yang dibuat sebelumnya: jalankan ulang `UserSeeder` atau verifikasi manual). Admin dari `tenant:create` harus ganti password dulu.

## Yang belum di-review

- Logika bisnis setiap service secara mendalam (perhitungan harga, stok, piutang). Area ini dicakup test suite (410 test) dan akan diuji manual lewat Postman.
- Halaman GET dengan parameter (detail/edit) tidak ikut smoke test otomatis.
- Tampilan UI (Phase 7).
