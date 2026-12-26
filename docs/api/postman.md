# Uji manual dengan Postman

Koleksi Postman dan dokumentasi endpoint dibuat dari kode oleh `php artisan docs:api`:

| File | Isi |
|---|---|
| [`postman/PO-Keun.postman_collection.json`](../../postman/PO-Keun.postman_collection.json) | Semua endpoint (satu folder per fitur), contoh body, script CSRF/Inertia |
| [`postman/PO-Keun.local.postman_environment.json`](../../postman/PO-Keun.local.postman_environment.json) | Host lokal, akun demo, variabel id |
| [`docs/api/endpoints/`](endpoints/README.md) | Dokumentasi per fitur: akses (permission, capability, syarat), aturan validasi, contoh body |
| [`docs/api/catalog.json`](catalog.json) | Satu-satunya file yang ditulis tangan: pengelompokan fitur, ringkasan, catatan dan contoh body kurasi |

Jangan edit file hasil generate. Ubah kode atau `catalog.json`, lalu jalankan `docker compose run --rm app php artisan docs:api`. Test `tests/Feature/Docs/ApiDocsCatalogTest.php` gagal bila hasilnya basi.

## 1. Siapkan aplikasi

```bash
docker compose up -d
docker compose exec app php artisan migrate --seed          # cetak password operator platform sekali
docker compose exec app php artisan tenant:create demo "Demo Cafe" --admin-email=owner@demo.test --sample
npm run dev                                                  # Vite, agar versi aset Inertia stabil
```

`--sample` membuat akun demo `arya@gmail.com` / `password` (super-admin) dan `cashier@gmail.com` / `password`.

**Host tenant.** Postman (Node) di Windows tidak selalu me-resolve `demo.localhost`. Tambahkan ke `C:\Windows\System32\drivers\etc\hosts` (sebagai Administrator):

```
127.0.0.1 demo.localhost
```

## 2. Import ke Postman

1. Import kedua file di folder `postman/`.
2. Pilih environment **PO-Keun local** di kanan atas.
3. Isi variabel yang kosong bila perlu: `platform_email` dan `platform_password` (dari output `migrate --seed`), `midtrans_server_key` dan `xendit_callback_token` (sama dengan isian di Pengaturan Pembayaran tenant).
4. Settings Postman: biarkan cookie aktif (bawaan). Request yang mengubah data sudah diset **tidak mengikuti redirect**, supaya terlihat `302` dan header `Location`.

## 3. Cara kerja sesi, CSRF dan Inertia

Dashboard adalah route web Laravel, bukan API token:

- **Sesi.** Login lewat `POST /login` (tenant) atau `POST /platform/login` (pusat). Cookie sesi disimpan Postman per host.
- **CSRF.** Laravel mengirim cookie `XSRF-TOKEN`. Script koleksi menyimpannya per host dan mengisi header `X-XSRF-TOKEN` di setiap request yang mengubah data. Kirim `GET /login` (atau `GET /platform/login`) sekali sebelum login. Respon `419` berarti token kedaluwarsa: kirim `GET /login` lagi.
- **Halaman (GET).** Request halaman membawa `X-Inertia: true` dan `X-Inertia-Version`. Laravel lalu menjawab JSON `{component, props, url, version}` dan tidak mengirim HTML. Script mengambil versi aset otomatis. Respon `409` berarti versi berubah (misalnya setelah `npm run build`): kirim ulang.
- **Aksi (POST/PUT/PATCH/DELETE).** Header `Accept: application/json`. Error validasi menjawab `422` JSON `{message, errors}`. Sukses biasanya `302` ke halaman berikutnya, dan pesan sukses ada di props `flash` halaman tujuan.
- **Respon lain.** `401`: belum login. `403`: permission atau capability tidak dimiliki (pesan "Fitur ini tidak tersedia…" = capability/plan). Redirect ke `/dashboard/subscription`: langganan tenant suspended. Redirect ke `/confirm-password`: endpoint butuh konfirmasi password terbaru (`POST /confirm-password`).
- **Upload file.** Request multipart memakai `POST` + field `_method` untuk PUT/PATCH (PHP hanya membaca multipart di POST). Pilih file di tab Body.

Variabel id (`{{product}}`, `{{customer}}`, `{{outlet}}`, ...) bawaannya `1`. Ganti dengan id yang ada, yang bisa dilihat di props halaman daftar (misalnya `GET /dashboard/products` → `props.products.data[0].id`). Beberapa request mengisi variabel sendiri: checkout POS menyimpan `invoice`, buka QR menyimpan `session`, checkout QR menyimpan `invoice`, `gross_amount` dan `token`.

## 4. Skenario uji yang disarankan

**A. Login dan akses**
1. `GET /login` → `POST /login` (arya) → `GET /dashboard`: `200`, `component: "Dashboard/Index"`.
2. Login sebagai kasir (`cashier_email`), buka `GET /dashboard/products`: `403` (tidak punya permission).

**B. POS tunai**
1. `POST /dashboard/cashier-shifts` (`opening_cash`) untuk membuka shift.
2. `POST /dashboard/transactions/searchProduct` (`barcode` produk demo) → `POST /dashboard/transactions/addToCart`.
3. `POST /dashboard/transactions/pricing-preview` (total sebelum bayar).
4. `POST /dashboard/transactions/store` (`cash` ≥ total): `302` ke `/dashboard/transactions/{invoice}/print`.
5. `GET /dashboard/documents/transactions/{{invoice}}/pdf/invoice`: PDF.
6. `POST /dashboard/cashier-shifts/{{cashier_shift}}/close` (`actual_cash`).

**C. QR order F&B + webhook**
1. Buat meja (belum ada endpoint pengelolaan meja, lihat laporan review):

   ```bash
   docker compose exec app php artisan tinker --execute="tenancy()->initialize('demo'); echo App\Domain\Fnb\Models\Table::create(['outlet_id' => 1, 'name' => 'Meja 1', 'qr_uuid' => (string) Str::uuid(), 'capacity' => 4])->qr_uuid;"
   ```
2. Isi `qr_uuid` dengan hasilnya → `GET /api/qr/{{qr_uuid}}` → `GET /api/qr/{{session}}/menu`.
3. `POST /api/qr/{{session}}/checkout` dengan `payment_method: "midtrans"` (Midtrans harus aktif di Pengaturan Pembayaran).
4. `POST /api/webhooks/midtrans`: signature dihitung script. Respon `200`, transaksi menjadi `paid`. Kirim ulang: tetap `200`, tidak ada perubahan (idempoten).
5. `GET /api/order-status/{{token}}`.

**D. Platform operator**
1. `GET /platform/login` → `POST /platform/login` → `GET /platform` (daftar tenant) → `GET /platform/audit?tenant=demo`.

## 5. Menjaga sinkron

Setiap perubahan route, middleware atau validasi:

```bash
docker compose run --rm app php artisan docs:api          # tulis ulang docs/api/endpoints dan postman/
docker compose run --rm app php artisan docs:api --check  # gagal bila basi (juga dijalankan test suite)
```

Lalu import ulang koleksi di Postman (Replace). Di Claude Code: `/dev sync_docs`.
