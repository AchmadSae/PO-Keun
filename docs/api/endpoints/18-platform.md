# Platform operator

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

Konsol operator di host pusat: login, daftar tenant, audit operator.

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| GET | `/` | Central.home | publik |
| GET | `/platform` | Daftar Tenants | login operator platform (sesi) |
| GET | `/platform/audit` | Daftar Audit | login operator platform (sesi) |
| POST | `/platform/login` | Login operator platform | tamu (belum login) · throttle:5,1 |
| GET | `/platform/login` | Halaman login operator (ambil cookie sesi dan XSRF-TOKEN) | tamu (belum login) |
| POST | `/platform/logout` | Logout operator | login operator platform (sesi) |

## GET /

Central.home

- **URL:** `{central_url}/`
- **Route:** `central.home` · `Closure`
- **Akses:** publik
- **Respon:** lihat controller

## GET /platform

Daftar Tenants

- **URL:** `{central_url}/platform`
- **Route:** `platform.tenants.index` · `TenantController@index`
- **Akses:** login operator platform (sesi)
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /platform/audit

Daftar Audit

- **URL:** `{central_url}/platform/audit`
- **Route:** `platform.audit.index` · `PlatformAuditController@index`
- **Akses:** login operator platform (sesi)
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

| Field | Aturan |
|---|---|
| `actor` | nullable, string, max:64 |
| `event` | nullable, string, max:96 |
| `from` | nullable, date |
| `tenant` | nullable, string, max:30 |
| `to` | nullable, date, after_or_equal:from |

Contoh query:

```
?event=&tenant=demo&actor=&from=&to=
```

## POST /platform/login

Login operator platform

- **URL:** `{central_url}/platform/login`
- **Route:** `platform.login.store` · `PlatformAuthController@store`
- **Akses:** tamu (belum login) · throttle:5,1
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`

Password operator pertama dicetak sekali oleh `php artisan migrate --seed`. Kirim `GET /platform/login` dulu untuk cookie sesi.

| Field | Aturan |
|---|---|
| `email` | required, email |
| `password` | required, string |

Contoh body (JSON):

```json
{
    "email": "{{platform_email}}",
    "password": "{{platform_password}}"
}
```

## GET /platform/login

Halaman login operator (ambil cookie sesi dan XSRF-TOKEN)

- **URL:** `{central_url}/platform/login`
- **Route:** `platform.login` · `PlatformAuthController@create`
- **Akses:** tamu (belum login)
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## POST /platform/logout

Logout operator

- **URL:** `{central_url}/platform/logout`
- **Route:** `platform.logout` · `PlatformAuthController@destroy`
- **Akses:** login operator platform (sesi)
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
