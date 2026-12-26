# Outlet

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

Outlet, akses pengguna per outlet, override profil bisnis dan pindah outlet aktif.

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| POST | `/dashboard/outlets` | Simpan Outlets baru | login tenant (sesi) · permission `outlets-create` · capability `core.outlet.manage` |
| GET | `/dashboard/outlets` | Daftar Outlets | login tenant (sesi) · permission `outlets-access` · capability `core.outlet.manage` |
| GET | `/dashboard/outlets/create` | Form tambah Outlets | login tenant (sesi) · permission `outlets-create` · capability `core.outlet.manage` |
| POST | `/dashboard/outlets/switch` | Switch the dashboard to another outlet the user may access. */ | login tenant (sesi) |
| PUT/PATCH | `/dashboard/outlets/{outlet}` | Ubah Outlets | login tenant (sesi) · permission `outlets-update` · capability `core.outlet.manage` |
| DELETE | `/dashboard/outlets/{outlet}` | Hapus Outlets | login tenant (sesi) · permission `outlets-delete` · capability `core.outlet.manage` |
| GET | `/dashboard/outlets/{outlet}/edit` | Form ubah Outlets | login tenant (sesi) · permission `outlets-update` · capability `core.outlet.manage` |

## POST /dashboard/outlets

Simpan Outlets baru

- **URL:** `{tenant_url}/dashboard/outlets`
- **Route:** `outlets.store` · `OutletController@store`
- **Akses:** login tenant (sesi) · permission `outlets-create` · capability `core.outlet.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `OutletRequest`

| Field | Aturan |
|---|---|
| `active` | boolean |
| `address` | nullable, string, max:1000 |
| `business_profile` | nullable, string, Rule::in(app(OutletService::class)->enabledProfiles()) |
| `code` | required, string, max:32, alpha_dash, Rule::unique('outlets', 'code')->ignore($outlet?->id) |
| `name` | required, string, max:255 |
| `phone` | nullable, string, max:32 |
| `user_ids` | nullable, array |
| `user_ids.*` | integer, exists:users,id |

Contoh body (JSON):

```json
{
    "active": true,
    "address": null,
    "business_profile": null,
    "code": "TEST-001",
    "name": "Contoh Name",
    "phone": null,
    "user_ids": [
        "{{user}}"
    ]
}
```

## GET /dashboard/outlets

Daftar Outlets

- **URL:** `{tenant_url}/dashboard/outlets`
- **Route:** `outlets.index` · `OutletController@index`
- **Akses:** login tenant (sesi) · permission `outlets-access` · capability `core.outlet.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/outlets/create

Form tambah Outlets

- **URL:** `{tenant_url}/dashboard/outlets/create`
- **Route:** `outlets.create` · `OutletController@create`
- **Akses:** login tenant (sesi) · permission `outlets-create` · capability `core.outlet.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## POST /dashboard/outlets/switch

Switch the dashboard to another outlet the user may access. */

- **URL:** `{tenant_url}/dashboard/outlets/switch`
- **Route:** `outlets.switch` · `OutletController@switch`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`

| Field | Aturan |
|---|---|
| `outlet_id` | required, integer |

Contoh body (JSON):

```json
{
    "outlet_id": 1
}
```

## PUT|PATCH /dashboard/outlets/{outlet}

Ubah Outlets

- **URL:** `{tenant_url}/dashboard/outlets/{outlet}`
- **Route:** `outlets.update` · `OutletController@update`
- **Akses:** login tenant (sesi) · permission `outlets-update` · capability `core.outlet.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `outlet`
- **Validasi:** `OutletRequest`

| Field | Aturan |
|---|---|
| `active` | boolean |
| `address` | nullable, string, max:1000 |
| `business_profile` | nullable, string, Rule::in(app(OutletService::class)->enabledProfiles()) |
| `code` | required, string, max:32, alpha_dash, Rule::unique('outlets', 'code')->ignore($outlet?->id) |
| `name` | required, string, max:255 |
| `phone` | nullable, string, max:32 |
| `user_ids` | nullable, array |
| `user_ids.*` | integer, exists:users,id |

Contoh body (JSON):

```json
{
    "active": true,
    "address": null,
    "business_profile": null,
    "code": "TEST-001",
    "name": "Contoh Name",
    "phone": null,
    "user_ids": [
        "{{user}}"
    ]
}
```

## DELETE /dashboard/outlets/{outlet}

Hapus Outlets

- **URL:** `{tenant_url}/dashboard/outlets/{outlet}`
- **Route:** `outlets.destroy` · `OutletController@destroy`
- **Akses:** login tenant (sesi) · permission `outlets-delete` · capability `core.outlet.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `outlet`

## GET /dashboard/outlets/{outlet}/edit

Form ubah Outlets

- **URL:** `{tenant_url}/dashboard/outlets/{outlet}/edit`
- **Route:** `outlets.edit` · `OutletController@edit`
- **Akses:** login tenant (sesi) · permission `outlets-update` · capability `core.outlet.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `outlet`
