# ADR-0008: Bentuk API `/api/v1`, Login, dan Alamat FE

- **Status:** Approved
- **Tanggal:** 2027-01-01
- **Disetujui:** 2027-01-01, Ahmad
- **Terkait:** PRD.md §7.2, §17, §23, ADR-0001, ADR-0002, ADR-0003, ADR-0004; kartu P7-06.1 (#144)
- **Scope:** Kontrak antara backend dan FE di repo `AchmadSae/PO-keun-FE`

## Konteks

FE dipindah ke repo terpisah, sedangkan backend hampir seluruhnya membalas halaman Inertia atau redirect. JSON yang ada hanya endpoint publik QR, antrean, dan webhook. Login memakai sesi cookie per tenant (`ScopeSessionToTenant`), dan tenant dikenali dari host (ADR-0002). Bentuk API, cara login, dan alamat FE mahal untuk diubah setelah puluhan layar dibangun di atasnya.

## Keputusan

### 1. Satu alamat untuk FE dan backend

FE disajikan di `<toko>.domain/`, API di `<toko>.domain/api/v1`. Tidak ada CORS dan tidak ada cookie lintas domain; tenant tetap dikenali dari host. Area operator memakai aturan yang sama di domain pusat (`/api/v1/platform/*`, guard `platform`, dibangun di P7-09.1).

Reverse proxy membagi berdasarkan path. Diteruskan ke Laravel: `/api/*`, `/tenancy/*`, `/verify-email/*`, `/docs/api*`, `/up`. Selebihnya disajikan FE.

FE wajib melayani path yang sudah tercetak atau dikirim backend, tanpa mengubahnya:

| Path | Dipakai oleh |
|---|---|
| `/order/{qr_uuid}` | QR meja yang sudah dicetak |
| `/order-status/{token}` | halaman kembali dari pembayaran, link struk publik |
| `/queue-display/{display_token}` | layar antrean |
| `/reset-password/{token}` | email lupa password |
| `/share/transactions/{invoice}` | link invoice yang dibagikan |

Halaman lain yang sekarang dibuat backend (mis. PDF di `/dashboard/documents/*`) harus tersedia di `/api/v1` sebelum peralihan.

### 2. Login: cookie sesi dan CSRF

- `/api/v1` memakai sesi Laravel per tenant yang sudah ada, dengan proteksi CSRF. Tidak ada token di JavaScript, dan tidak ada Sanctum token.
- Urutan middleware: identifikasi tenant, sesi, `ScopeSessionToTenant`, CSRF, `auth`, `outlet`, `subscription`, `password.changed`, `capability`, `permission`, lalu `active_shift` bila perlu. Sama dengan dashboard.
- Batas sesi tetap: 60 menit tanpa aktivitas (`SESSION_LIFETIME`) dan 12 jam absolut.
- FE memanggil `GET /api/v1/auth/form` sebelum login atau lupa password. Endpoint ini memasang cookie `XSRF-TOKEN` dan mengembalikan data bot guard. FE mengirim isi cookie itu di header `X-XSRF-TOKEN` pada setiap `POST`, `PUT`, `PATCH`, dan `DELETE`.
- Token perangkat (mis. untuk aplikasi pembungkus Android) hanya ditambahkan lewat ADR baru.

### 3. Versi

- Versi ada di path: `/api/v1`. Semua endpoint baru untuk FE ada di sana.
- Endpoint publik yang sudah ada (`/api/qr/*`, `/api/order-status/*`, `/api/queue-display/*`) dan webhook (`/api/webhooks/*`) **tidak dipindah** dan bentuk responsnya tidak diubah. Aturan perubahan di bagian 6 berlaku juga untuk mereka.
- FE baru memakai padanannya di `/api/v1/public/*` (P7-06.8): tanpa login, format ADR ini, dan `404` bila capability tidak aktif.

### 4. Format respons

Semua `/api/v1/*` dibalas JSON, dengan atau tanpa header `Accept`, dan **tidak pernah redirect**.

- Satu data: `{"data": {...}}`. Daftar: `{"data": [...], "meta": {...}, "links": {...}}` (format resource Laravel).
- Nama field `snake_case`. Uang berupa integer rupiah. Waktu berupa ISO 8601 dengan offset. Enum berupa string, bukan label tampilan.
- Status: `200` baca/ubah, `201` data baru, `204` tanpa isi.
- Paginasi: `?page=1&per_page=20`, maksimum `per_page` 100. `meta` memuat `current_page`, `per_page`, `total`, `last_page`.
- Total uang selalu dihitung server (PRD §17.2).

### 5. Format error

Bentuk: `{"message": "...", "code": "...", "errors": {...}}`. `message` untuk ditampilkan, `code` untuk logika FE, `errors` hanya pada validasi. FE tidak boleh bercabang berdasarkan teks `message`.

| Status | `code` | Arti | Tindakan FE |
|---|---|---|---|
| 401 | `unauthenticated` | belum login atau sesi habis | ke layar masuk |
| 419 | `csrf_token_mismatch` | token CSRF hilang atau usang | panggil `auth/form`, ulangi sekali |
| 403 | `forbidden` | tidak punya permission | tampilkan pesan |
| 403 | `capability_unavailable` | di luar paket atau profil bisnis | sembunyikan fitur, muat ulang `me` |
| 403 | `password_change_required` | password sekali pakai belum diganti | ke layar ganti password |
| 403 | `subscription_inactive` | langganan tidak memberi akses | ke layar langganan |
| 423 | `password_confirmation_required` | aksi sensitif | minta password, ulangi |
| 404 | `not_found` | tidak ada, atau milik outlet lain | tampilkan pesan |
| 422 | `validation_failed` | input salah | tandai field |
| 422 | `shift_required` | shift kasir belum dibuka | ke layar buka shift |
| 429 | `too_many_requests` | kena rate limit (`Retry-After`) | tunggu |
| 500 | `server_error` | kesalahan server, tanpa detail internal | tampilkan pesan |
| 503 | `tenant_inactive` | toko dinonaktifkan | tampilkan pesan |

Kode tambahan dari kartu modul, semuanya untuk ditampilkan lewat `message`:

| Status | `code` | Arti | Kartu |
|---|---|---|---|
| 422 | `cart_empty` | tidak ada barang untuk dibayar atau ditahan (juga pada klik bayar kedua) | P7-06.3 |
| 422 | `active_cart_exists` | keranjang aktif harus diselesaikan atau ditahan dulu | P7-06.3 |
| 422 | `product_unavailable` | produk, varian, atau satuan tidak bisa dijual di outlet ini | P7-06.3 |
| 422 | `insufficient_stock` | stok kurang, juga bila berubah saat checkout; keranjang tetap ada | P7-06.3 |
| 422 | `payment_gateway_unavailable` | metode pembayaran belum dikonfigurasi; transaksi tidak dibuat | P7-06.3 |
| 422 | `already_paid` | transaksi sudah dibayar | P7-06.3 |
| 410 | `table_session_expired` | sesi meja sudah berakhir; pindai ulang QR | P7-06.8 |
| 422 | `table_session_closed` | sesi meja tidak menerima pesanan baru | P7-06.8 |

Berbeda dengan dashboard dan endpoint publik: di `/api/v1`, capability yang tidak aktif membalas `403`, bukan `404`, karena pengguna sudah dikenal. Endpoint publik tetap `404`.

Sekarang `EnforceAbsoluteSessionLifetime` dan `EnsureRecentPasswordConfirmation` selalu redirect, dan `EnsureCapability` membalas 404 untuk semua `api/*`. P7-06.2 harus menyesuaikan ketiganya.

#### Contoh

Sukses:

```http
GET /api/v1/auth/form

200 OK
Set-Cookie: XSRF-TOKEN=...
{"data": {"bot_guard": {"token_field": "bot_guard_token", "token": "eyJpdiI6...", "honeypot_field": "company_website"}}}
```

```http
POST /api/v1/auth/login
X-XSRF-TOKEN: ...
Content-Type: application/json

{"email": "kasir@toko.test", "password": "rahasia-kasir", "bot_guard_token": "eyJpdiI6...", "company_website": ""}

200 OK
{"data": {"user": {"id": 3, "name": "Kasir", "email": "kasir@toko.test"}, "must_change_password": false}}
```

Validasi gagal:

```http
POST /api/v1/auth/login
{"email": "kasir@toko.test", "password": "salah", "bot_guard_token": "eyJpdiI6...", "company_website": ""}

422 Unprocessable Content
{"message": "Email atau password salah.", "code": "validation_failed", "errors": {"email": ["Email atau password salah."]}}
```

Tidak berizin:

```http
PATCH /api/v1/transactions/41/confirm-payment
X-XSRF-TOKEN: ...

403 Forbidden
{"message": "Anda tidak memiliki izin untuk mengakses halaman tersebut.", "code": "forbidden"}
```

Sesi habis:

```http
GET /api/v1/me

401 Unauthorized
{"message": "Sesi Anda sudah berakhir. Silakan masuk kembali.", "code": "unauthenticated"}
```

```http
POST /api/v1/carts
X-XSRF-TOKEN: token-lama

419
{"message": "Sesi Anda sudah berakhir. Muat ulang lalu coba lagi.", "code": "csrf_token_mismatch"}
```

Path selain `auth/*` di contoh hanya ilustrasi; path finalnya ditetapkan kartu modul (P7-06.3 sampai P7-06.8).

### 6. Perubahan yang tidak kompatibel

Tidak kompatibel: menghapus atau mengganti nama path atau field, mengubah tipe atau arti field, menambah field wajib pada permintaan, memperketat validasi, atau mengubah status dan `code` error. Menambah endpoint, field respons, atau field permintaan opsional adalah kompatibel; FE harus mengabaikan field yang tidak dikenal.

- Sampai FE baru dipakai pilot: perubahan tidak kompatibel boleh di `v1`, disebut di PR backend, dan salinan OpenAPI serta kode FE diperbarui sebelum di-deploy.
- Sesudahnya: perubahan tidak kompatibel masuk `/api/v2`. `v1` dipertahankan sampai tidak ada pemakai.
- `docs/api/openapi.json` adalah sumber client FE (`php artisan docs:api`).

### 7. Kapan halaman Inertia dihapus

1. Selama backend dan FE dibangun, Inertia tetap berjalan seperti sekarang. FE baru diuji di lingkungan terpisah.
2. Setelah uji alur P7-15.7 lolos, proxy mengarahkan `/` ke FE. Rollback: kembalikan aturan proxy ke Laravel. Kedua UI tidak disajikan bersamaan di satu host.
3. Setelah pilot (P7-05) dinyatakan stabil oleh Ahmad, halaman Inertia, rutenya, dan middleware-nya dihapus lewat kartu tersendiri.

Layar baru tidak dibuat di Inertia. Perbaikan bug tetap dilakukan sampai dihapus.

## Alternatif yang ditolak

| Alternatif | Alasan ditolak |
|---|---|
| FE di subdomain sendiri | Butuh CORS, pengaturan domain cookie, dan pemetaan host FE ke tenant, tanpa manfaat untuk satu FE milik sendiri. |
| Token Bearer | Token tersimpan di browser, butuh tabel token per tenant dan alur pencabutan; belum ada klien selain browser. |
| Menambah JSON ke controller Inertia lewat `expectsJson()` | Bentuk data mengikuti halaman lama, tidak berversi, dan mengunci dua UI pada satu kontrak. |
| API tanpa versi | Perubahan tidak kompatibel tidak punya jalan keluar setelah pilot. |

## Konsekuensi

- Deploy FE dan backend harus berada di belakang satu reverse proxy per host tenant. Konfigurasi server belum punya kartu dan dibutuhkan sebelum pilot.
- Controller `/api/v1` terpisah dari controller Inertia, tetapi memakai service yang sama. Logic yang masih di controller lama dipindah ke service di kartu modulnya.
- `SESSION_DOMAIN` tetap kosong, sehingga cookie hanya berlaku di host tenant itu.

## Quality gates

- Tes: tamu mendapat 401 (bukan redirect), sesi tenant A ditolak di host tenant B, record outlet lain 404.
- Setiap `code` error di tabel punya tes.
- OpenAPI, Postman, dan skenario API diperbarui di setiap kartu API.

## Keputusan yang Disetujui

| Pertanyaan | Keputusan |
|---|---|
| Alamat FE | Satu alamat dengan API: `<toko>.domain/` dan `/api/v1` |
| Cara login | Cookie sesi + CSRF |
| Penghapusan Inertia | Setelah pilot dinyatakan stabil, lewat kartu tersendiri |

## Ditunda

- Token untuk aplikasi Android (ADR baru).
- Idempotency key untuk permintaan mutasi: diputuskan di kartu yang membutuhkannya.
