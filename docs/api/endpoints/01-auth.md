# Autentikasi tenant

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

Login, logout, registrasi (mati secara bawaan), reset dan ganti password, verifikasi email. Kirim `GET /login` dulu untuk mendapat cookie sesi dan `XSRF-TOKEN`.

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| POST | `/confirm-password` | Konfirmasi password (syarat endpoint bertanda konfirmasi password terbaru) | login tenant (sesi) |
| GET | `/confirm-password` | Detail Password | login tenant (sesi) |
| POST | `/email/verification-notification` | Simpan Verification baru | login tenant (sesi) · throttle:email-verification · bot guard |
| POST | `/forgot-password` | Simpan Password baru | tamu (belum login) · throttle:forgot-password · bot guard |
| GET | `/forgot-password` | Form tambah Password | tamu (belum login) |
| POST | `/login` | Login pengguna tenant | tamu (belum login) · bot guard |
| GET | `/login` | Halaman login (ambil cookie sesi dan XSRF-TOKEN) | tamu (belum login) |
| POST | `/logout` | Logout | login tenant (sesi) |
| PUT | `/password` | Ubah Password | login tenant (sesi) |
| POST | `/register` | Simpan  baru | tamu (belum login) · throttle:register · registrasi publik aktif · bot guard |
| GET | `/register` | Form tambah Register | tamu (belum login) · registrasi publik aktif |
| POST | `/reset-password` | Simpan Password baru | tamu (belum login) |
| GET | `/reset-password/{token}` | Form tambah Password | tamu (belum login) |
| GET | `/sanctum/csrf-cookie` | Return an empty response simply to trigger the storage of the CSRF cookie in the browser | publik |
| GET | `/verify-email` | Invoke | login tenant (sesi) |
| GET | `/verify-email/{id}/{hash}` | Invoke | login tenant (sesi) · throttle:email-verification · signed URL |

## POST /confirm-password

Konfirmasi password (syarat endpoint bertanda konfirmasi password terbaru)

- **URL:** `{tenant_url}/confirm-password`
- **Route:** (tanpa nama) · `ConfirmablePasswordController@store`
- **Akses:** login tenant (sesi)
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`

Berlaku sesuai `auth.password_timeout` (bawaan 3 jam). Dibutuhkan untuk peran, pengaturan pembayaran dan rekening bank.

| Field | Aturan |
|---|---|
| `email` | $request->user()->email |
| `password` | $request->password |

Contoh body (JSON):

```json
{
    "password": "{{tenant_password}}"
}
```

## GET /confirm-password

Detail Password

- **URL:** `{tenant_url}/confirm-password`
- **Route:** `password.confirm` · `ConfirmablePasswordController@show`
- **Akses:** login tenant (sesi)
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## POST /email/verification-notification

Simpan Verification baru

- **URL:** `{tenant_url}/email/verification-notification`
- **Route:** `verification.send` · `EmailVerificationNotificationController@store`
- **Akses:** login tenant (sesi) · throttle:email-verification · bot guard
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`

## POST /forgot-password

Simpan Password baru

- **URL:** `{tenant_url}/forgot-password`
- **Route:** `password.email` · `PasswordResetLinkController@store`
- **Akses:** tamu (belum login) · throttle:forgot-password · bot guard
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`

| Field | Aturan |
|---|---|
| `email` | required, email |

Contoh body (JSON):

```json
{
    "email": "user@example.test"
}
```

## GET /forgot-password

Form tambah Password

- **URL:** `{tenant_url}/forgot-password`
- **Route:** `password.request` · `PasswordResetLinkController@create`
- **Akses:** tamu (belum login)
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## POST /login

Login pengguna tenant

- **URL:** `{tenant_url}/login`
- **Route:** (tanpa nama) · `AuthenticatedSessionController@store`
- **Akses:** tamu (belum login) · bot guard
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `LoginRequest`

Kirim `GET /login` dulu: tanpa token bot guard jawabannya 422 `errors.human`. Berhasil: 302 ke `/dashboard`, cookie sesi baru. Gagal: 422 JSON `errors.email`. Setelah login kirim `GET /login` lagi bila mendapat 419.

| Field | Aturan |
|---|---|
| `email` | required, string, email |
| `password` | required, string |

Contoh body (JSON):

```json
{
    "email": "{{tenant_email}}",
    "password": "{{tenant_password}}",
    "remember": false,
    "bot_guard_token": "{{bot_guard_token}}"
}
```

## GET /login

Halaman login (ambil cookie sesi dan XSRF-TOKEN)

- **URL:** `{tenant_url}/login`
- **Route:** `login` · `AuthenticatedSessionController@create`
- **Akses:** tamu (belum login)
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

Kirim ini pertama kali. Script koleksi menyimpan `XSRF-TOKEN` dan token bot guard (`props.botGuard.token`) dari respon untuk request berikutnya.

## POST /logout

Logout

- **URL:** `{tenant_url}/logout`
- **Route:** `logout` · `AuthenticatedSessionController@destroy`
- **Akses:** login tenant (sesi)
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`

## PUT /password

Ubah Password

- **URL:** `{tenant_url}/password`
- **Route:** `password.update` · `PasswordController@update`
- **Akses:** login tenant (sesi)
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`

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

## POST /register

Simpan  baru

- **URL:** `{tenant_url}/register`
- **Route:** (tanpa nama) · `RegisteredUserController@store`
- **Akses:** tamu (belum login) · throttle:register · registrasi publik aktif · bot guard
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`

| Field | Aturan |
|---|---|
| `email` | required, string, lowercase, email, max:255, unique:App\Models\User |
| `name` | required, string, max:255 |
| `password` | required, confirmed, Password::defaults() |

Contoh body (JSON):

```json
{
    "email": "user@example.test",
    "name": "Contoh Name",
    "password": "Password123!",
    "password_confirmation": "Password123!"
}
```

## GET /register

Form tambah Register

- **URL:** `{tenant_url}/register`
- **Route:** `register` · `RegisteredUserController@create`
- **Akses:** tamu (belum login) · registrasi publik aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## POST /reset-password

Simpan Password baru

- **URL:** `{tenant_url}/reset-password`
- **Route:** `password.store` · `NewPasswordController@store`
- **Akses:** tamu (belum login)
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`

| Field | Aturan |
|---|---|
| `email` | required, email |
| `password` | required, confirmed, Password::defaults() |
| `token` | required |

Contoh body (JSON):

```json
{
    "email": "user@example.test",
    "password": "Password123!",
    "password_confirmation": "Password123!",
    "token": "contoh"
}
```

## GET /reset-password/{token}

Form tambah Password

- **URL:** `{tenant_url}/reset-password/{token}`
- **Route:** `password.reset` · `NewPasswordController@create`
- **Akses:** tamu (belum login)
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `token`

## GET /sanctum/csrf-cookie

Return an empty response simply to trigger the storage of the CSRF cookie in the browser

- **URL:** `{tenant_url}/sanctum/csrf-cookie`
- **Route:** `sanctum.csrf-cookie` · `CsrfCookieController@show`
- **Akses:** publik
- **Respon:** JSON

## GET /verify-email

Invoke

- **URL:** `{tenant_url}/verify-email`
- **Route:** `verification.notice` · `EmailVerificationPromptController@__invoke`
- **Akses:** login tenant (sesi)
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /verify-email/{id}/{hash}

Invoke

- **URL:** `{tenant_url}/verify-email/{id}/{hash}`
- **Route:** `verification.verify` · `VerifyEmailController@__invoke`
- **Akses:** login tenant (sesi) · throttle:email-verification · signed URL
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `id`, `hash`
- **Validasi:** `EmailVerificationRequest`
