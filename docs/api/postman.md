# Uji API dengan Postman dan Newman

Uji otomatis: [bagian 6](#6-test-api-otomatis-newman). Bagian 1 sampai 5 untuk uji manual.

Koleksi Postman dan dokumentasi endpoint dibuat dari kode oleh `php artisan docs:api`:

| File | Isi |
|---|---|
| [`postman/PO-Keun.postman_collection.json`](../../postman/PO-Keun.postman_collection.json) | Semua endpoint (satu folder per fitur), contoh body, script CSRF/Inertia |
| [`postman/PO-Keun.tests.postman_collection.json`](../../postman/PO-Keun.tests.postman_collection.json) | Test otomatis: skenario berurutan dengan assertion (bagian 6) |
| [`postman/PO-Keun.local.postman_environment.json`](../../postman/PO-Keun.local.postman_environment.json) | Host lokal, akun demo, variabel id |
| [`docs/api/endpoints/`](endpoints/README.md) | Dokumentasi per fitur: akses (permission, capability, syarat), aturan validasi, contoh body |
| [`docs/api/openapi.json`](openapi.json) | OpenAPI 3.1 semua endpoint, tampil di `/docs/api` ([panduan](../api.md)) |
| [`docs/api/catalog.json`](catalog.json) | Ditulis tangan: pengelompokan fitur, ringkasan, catatan dan contoh body kurasi |
| [`docs/api/scenarios.json`](scenarios.json) | Ditulis tangan: skenario test otomatis |

Jangan edit file hasil generate. Ubah kode atau `catalog.json`, lalu jalankan `docker compose run --rm app php artisan docs:api`. Test `tests/Feature/Docs/ApiDocsCatalogTest.php` gagal bila hasilnya basi.

## 1. Siapkan aplikasi

```bash
docker compose up -d
docker compose exec app php artisan migrate --seed          # cetak password operator platform sekali
docker compose exec app php artisan tenant:create demo "Demo Cafe" --admin-email=owner@demo.test --sample
npm run dev                                                  # Vite, agar versi aset Inertia stabil
```

`--sample` membuat akun demo `arya@gmail.com` / `password` (super-admin) dan `cashier@gmail.com` / `password`. Email keduanya belum terverifikasi (P6-18, #125), jadi dashboard mengarah ke `/verify-email`. Tandai terverifikasi dulu:

```bash
docker compose exec app php artisan tenants:run --tenants=demo tinker --option="execute=App\\Models\\User::whereIn('email', ['arya@gmail.com', 'cashier@gmail.com'])->update(['email_verified_at' => now()]);"
```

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

- **Bot guard.** `POST /login` butuh token dari `GET /login` dan jeda 2 detik. Script koleksi mengurus keduanya, asalkan `GET /login` dikirim tepat sebelumnya. Tanpa token: `422 errors.human`.
- **Sesi.** Login lewat `POST /login` (tenant) atau `POST /platform/login` (pusat). Cookie sesi disimpan Postman per host.
- **CSRF.** Laravel mengirim cookie `XSRF-TOKEN`. Script koleksi menyimpannya per host dan mengisi header `X-XSRF-TOKEN` di setiap request yang mengubah data. Kirim `GET /login` (atau `GET /platform/login`) sekali sebelum login. Respon `419` berarti token kedaluwarsa: kirim `GET /login` lagi.
- **Halaman (GET).** Request halaman membawa `X-Inertia: true` dan `X-Inertia-Version`. Laravel lalu menjawab JSON `{component, props, url, version}` dan tidak mengirim HTML. Script mengambil versi aset otomatis. Respon `409` berarti versi berubah (misalnya setelah `npm run build`): kirim ulang.
- **Aksi (POST/PUT/PATCH/DELETE).** Header `Accept: application/json`. Error validasi menjawab `422` JSON `{message, errors}`. Sukses biasanya `302` ke halaman berikutnya. Pesan sukses dan error dari redirect belum sampai ke halaman (P6-17, #124).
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
1. Buat meja: `POST /dashboard/tables` (folder F&B, login sebagai admin tenant). Script menyimpan `qr_uuid`. Tenant `--sample` sudah punya Meja 1–4 (`GET /dashboard/tables`). Gambar QR: `GET /dashboard/tables/{{table}}/qr?format=png`.
2. `GET /api/qr/{{qr_uuid}}` → `GET /api/qr/{{session}}/menu`.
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

## 6. Test API otomatis (Newman)

```bash
scripts/ci/api-test.sh                        # semua folder, sekitar 1,5 menit
scripts/ci/api-test.sh "Retail" "Platform"    # folder tertentu
```

Script ini memakai koleksi `PO-Keun.tests`, membuat tenant `apitest` dan `apitest-retail` bila belum ada, dan menyalakan server sendiri di port 8099 (`API_TEST_PORT`). Tenant lain tidak disentuh. Data uji bernama unik per run, jadi script bisa dijalankan berulang. Laporan JUnit dan log ada di `tests/api/reports/`; di CI (job **API tests (Newman)**) laporan diunggah sebagai artifact `api-test-reports`. Hasil terakhir: [test-report.md](test-report.md).

| Folder | Isi |
|---|---|
| Akses tanpa login (baca/ubah) | Setiap endpoint yang butuh login menjawab 401 |
| Akses kasir | Halaman dan aksi di luar permission kasir menjawab 403 |
| Halaman | Semua GET tanpa parameter: status dan komponen Inertia |
| Folder lain | Alur per bagian aplikasi, termasuk kasus yang harus ditolak |

Tiga folder pertama dibuat otomatis dari route. Folder lain dari `scenarios.json`, satu langkah per baris:

```json
{"call": "POST /dashboard/tables", "title": "kapasitas nol", "body": {"name": "x", "capacity": 0}, "status": 422, "errors": ["capacity"]}
```

`call` adalah kunci endpoint di katalog. Field lain: `body`, `query`, `params`, `status`, `location`, `errors`, `check` (nilai di respon), `save` (simpan ke variabel), `known_issue`. Penjelasannya ada di `app/Support/ApiDocs/ScenarioRenderer.php`.

- **Endpoint baru** wajib punya langkah, atau alasan di `excluded`. `tests/Feature/Docs/ApiScenariosTest.php` menjaganya.
- **`known_issue`** berarti langkah itu mencatat perilaku yang salah beserta kartunya. Saat bug diperbaiki, langkah itu gagal dan harus diubah ke perilaku yang benar.
- **Di aplikasi Postman**, koleksi ini bisa dijalankan lewat Collection Runner, satu folder per run. Jalankan `scripts/ci/api-test.sh` sekali agar tenant tersedia. Folder yang login sebagai owner atau operator butuh `owner_password` dan `platform_password`, yang diganti acak oleh setiap run script.
