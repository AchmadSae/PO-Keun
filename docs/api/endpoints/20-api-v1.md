# API v1 (FE terpisah)

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

API JSON untuk FE di repo PO-keun-FE (ADR-0008): sesi dan CSRF, tanpa redirect, error berbentuk `{message, code, errors?}`. Kirim `GET /api/v1/auth/form` dulu untuk cookie `XSRF-TOKEN` dan token bot guard, lalu `POST /api/v1/auth/login`.

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| POST | `/api/v1/auth/confirm-password` | Konfirmasi password sebelum aksi sensitif */ | login tenant (sesi) |
| POST | `/api/v1/auth/forgot-password` | Minta link reset password; jawabannya sama untuk email yang tidak punya akun */ | publik · throttle:forgot-password · bot guard |
| GET | `/api/v1/auth/form` | Data awal form masuk dan lupa password (cookie XSRF-TOKEN dan bot guard) */ | publik |
| POST | `/api/v1/auth/login` | Masuk */ | publik · bot guard |
| POST | `/api/v1/auth/logout` | Keluar */ | login tenant (sesi) |
| PUT | `/api/v1/auth/password` | Ganti password sendiri, termasuk password sekali pakai */ | login tenant (sesi) |
| POST | `/api/v1/auth/reset-password` | Buat password baru dengan token dari email */ | publik · throttle:forgot-password |
| GET | `/api/v1/me` | Pengguna, izin, capability, outlet, shift aktif, langganan dan profil toko */ | login tenant (sesi) |
| GET | `/api/v1/notifications` | Notifikasi stok habis, piutang dan hutang jatuh tempo */ | login tenant (sesi) |
| POST | `/api/v1/notifications/low-stock/read` | Tandai satu notifikasi stok sudah dibaca */ | login tenant (sesi) |
| POST | `/api/v1/notifications/low-stock/read-all` | Tandai semua notifikasi stok sudah dibaca */ | login tenant (sesi) |
| POST | `/api/v1/outlets/switch` | Ganti outlet aktif */ | login tenant (sesi) |
| PATCH | `/api/v1/profile` | Ubah profil sendiri (multipart bila mengunggah avatar) */ | login tenant (sesi) |
| GET | `/api/v1/profile` | Profil sendiri */ | login tenant (sesi) |
| GET | `/api/v1/regions/districts` | Daftar kecamatan satu kabupaten/kota */ | login tenant (sesi) |
| GET | `/api/v1/regions/provinces` | Daftar provinsi */ | login tenant (sesi) |
| GET | `/api/v1/regions/regencies` | Daftar kabupaten/kota satu provinsi */ | login tenant (sesi) |
| GET | `/api/v1/regions/villages` | Daftar desa/kelurahan satu kecamatan */ | login tenant (sesi) |

## POST /api/v1/auth/confirm-password

Konfirmasi password sebelum aksi sensitif */

- **URL:** `{tenant_url}/api/v1/auth/confirm-password`
- **Route:** `api.v1.auth.confirm-password` · `AuthController@confirmPassword`
- **Akses:** login tenant (sesi)
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `password` | required, string |

Contoh body (JSON):

```json
{
    "password": "Password123!"
}
```

## POST /api/v1/auth/forgot-password

Minta link reset password; jawabannya sama untuk email yang tidak punya akun */

- **URL:** `{tenant_url}/api/v1/auth/forgot-password`
- **Route:** `api.v1.auth.forgot-password` · `AuthController@forgotPassword`
- **Akses:** publik · throttle:forgot-password · bot guard
- **Respon:** lihat controller

Jawaban sama (204) untuk email yang tidak punya akun. Butuh token bot guard.

| Field | Aturan |
|---|---|
| `email` | required, email |

Contoh body (JSON):

```json
{
    "email": "{{tenant_email}}",
    "bot_guard_token": "{{bot_guard_token}}"
}
```

## GET /api/v1/auth/form

Data awal form masuk dan lupa password (cookie XSRF-TOKEN dan bot guard) */

- **URL:** `{tenant_url}/api/v1/auth/form`
- **Route:** `api.v1.auth.form` · `AuthController@form`
- **Akses:** publik
- **Respon:** JSON

## POST /api/v1/auth/login

Masuk */

- **URL:** `{tenant_url}/api/v1/auth/login`
- **Route:** `api.v1.auth.login` · `AuthController@login`
- **Akses:** publik · bot guard
- **Respon:** JSON
- **Validasi:** `ApiLoginRequest`

Ambil `bot_guard_token` dari `GET /api/v1/auth/form`, tunggu minimal 2 detik. Terlalu banyak percobaan: 429 dengan `Retry-After`.

| Field | Aturan |
|---|---|
| `email` | required, string, email |
| `password` | required, string |

Contoh body (JSON):

```json
{
    "email": "{{tenant_email}}",
    "password": "{{tenant_password}}",
    "bot_guard_token": "{{bot_guard_token}}"
}
```

## POST /api/v1/auth/logout

Keluar */

- **URL:** `{tenant_url}/api/v1/auth/logout`
- **Route:** `api.v1.auth.logout` · `AuthController@logout`
- **Akses:** login tenant (sesi)
- **Respon:** lihat controller

## PUT /api/v1/auth/password

Ganti password sendiri, termasuk password sekali pakai */

- **URL:** `{tenant_url}/api/v1/auth/password`
- **Route:** `api.v1.auth.password` · `AuthController@changePassword`
- **Akses:** login tenant (sesi)
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `current_password` | required, current_password |
| `password` | required, Password::defaults(), confirmed |

Contoh body (JSON):

```json
{
    "current_password": "Password123!",
    "password": "Password123!",
    "password_confirmation": "Password123!"
}
```

## POST /api/v1/auth/reset-password

Buat password baru dengan token dari email */

- **URL:** `{tenant_url}/api/v1/auth/reset-password`
- **Route:** `api.v1.auth.reset-password` · `AuthController@resetPassword`
- **Akses:** publik · throttle:forgot-password
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `email` | required, email |
| `password` | required, confirmed, Password::defaults() |
| `token` | required, string |

Contoh body (JSON):

```json
{
    "email": "user@example.test",
    "password": "Password123!",
    "password_confirmation": "Password123!",
    "token": "contoh"
}
```

## GET /api/v1/me

Pengguna, izin, capability, outlet, shift aktif, langganan dan profil toko */

- **URL:** `{tenant_url}/api/v1/me`
- **Route:** `api.v1.me` · `MeController@__invoke`
- **Akses:** login tenant (sesi)
- **Respon:** JSON

## GET /api/v1/notifications

Notifikasi stok habis, piutang dan hutang jatuh tempo */

- **URL:** `{tenant_url}/api/v1/notifications`
- **Route:** `api.v1.notifications.index` · `NotificationController@index`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** JSON

## POST /api/v1/notifications/low-stock/read

Tandai satu notifikasi stok sudah dibaca */

- **URL:** `{tenant_url}/api/v1/notifications/low-stock/read`
- **Route:** `api.v1.notifications.stock.read` · `NotificationController@readLowStock`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `product_id` | required, integer, exists:products,id |

Contoh body (JSON):

```json
{
    "product_id": "{{product}}"
}
```

## POST /api/v1/notifications/low-stock/read-all

Tandai semua notifikasi stok sudah dibaca */

- **URL:** `{tenant_url}/api/v1/notifications/low-stock/read-all`
- **Route:** `api.v1.notifications.stock.read-all` · `NotificationController@readAllLowStock`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** lihat controller

## POST /api/v1/outlets/switch

Ganti outlet aktif */

- **URL:** `{tenant_url}/api/v1/outlets/switch`
- **Route:** `api.v1.outlets.switch` · `OutletSwitchController@__invoke`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `outlet_id` | required, integer |

Contoh body (JSON):

```json
{
    "outlet_id": 1
}
```

## PATCH /api/v1/profile

Ubah profil sendiri (multipart bila mengunggah avatar) */

- **URL:** `{tenant_url}/api/v1/profile`
- **Route:** `api.v1.profile.update` · `ProfileController@update`
- **Akses:** login tenant (sesi) · email terverifikasi
- **Respon:** file (PDF/unduhan)
- **Validasi:** `ProfileUpdateRequest`

Untuk mengunggah avatar kirim `POST` multipart dengan `_method=PATCH`.

| Field | Aturan |
|---|---|
| `avatar` | nullable, image, max:2048 |
| `email` | required, string, lowercase, email, max:255, Rule::unique(User::class)->ignore($this->user()->id) |
| `name` | required, string, max:255 |

Contoh body (JSON):

```json
{
    "avatar": null,
    "email": "user@example.test",
    "name": "Contoh Name"
}
```

## GET /api/v1/profile

Profil sendiri */

- **URL:** `{tenant_url}/api/v1/profile`
- **Route:** `api.v1.profile.show` · `ProfileController@show`
- **Akses:** login tenant (sesi) · email terverifikasi
- **Respon:** lihat controller

## GET /api/v1/regions/districts

Daftar kecamatan satu kabupaten/kota */

- **URL:** `{tenant_url}/api/v1/regions/districts`
- **Route:** `api.v1.regions.districts` · `RegionController@districts`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `regency_id` | required, string |

## GET /api/v1/regions/provinces

Daftar provinsi */

- **URL:** `{tenant_url}/api/v1/regions/provinces`
- **Route:** `api.v1.regions.provinces` · `RegionController@provinces`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** lihat controller

## GET /api/v1/regions/regencies

Daftar kabupaten/kota satu provinsi */

- **URL:** `{tenant_url}/api/v1/regions/regencies`
- **Route:** `api.v1.regions.regencies` · `RegionController@regencies`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `province_id` | required, string |

## GET /api/v1/regions/villages

Daftar desa/kelurahan satu kecamatan */

- **URL:** `{tenant_url}/api/v1/regions/villages`
- **Route:** `api.v1.regions.villages` · `RegionController@villages`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `district_id` | required, string |
