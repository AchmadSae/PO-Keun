# Dashboard, profil dan notifikasi

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

Halaman utama, akses, profil pengguna, notifikasi stok menipis, status langganan dan data wilayah.

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| GET | `/` | Endpoint | publik |
| GET | `/dashboard` | Dashboard utama (ringkasan penjualan dan stok) | login tenant (sesi) · permission `dashboard-access` |
| GET | `/dashboard/access` | Dashboard.access | login tenant (sesi) |
| POST | `/dashboard/notifications/low-stock/read` | Mark a single low-stock notification as read for the current user | login tenant (sesi) |
| POST | `/dashboard/notifications/low-stock/read-all` | Mark all low-stock notifications as read for the current user | login tenant (sesi) |
| PATCH | `/dashboard/profile` | Ubah Profile | login tenant (sesi) |
| DELETE | `/dashboard/profile` | Hapus Profile | login tenant (sesi) |
| GET | `/dashboard/profile` | Form ubah Profile | login tenant (sesi) |
| GET | `/dashboard/regions/districts` | Districts | login tenant (sesi) |
| GET | `/dashboard/regions/regencies` | Regencies | login tenant (sesi) |
| GET | `/dashboard/regions/villages` | Villages | login tenant (sesi) |
| GET | `/dashboard/subscription` | Detail Subscription | login tenant (sesi) |

## GET /

Endpoint

- **URL:** `{tenant_url}/`
- **Route:** (tanpa nama) · `Closure`
- **Akses:** publik
- **Respon:** lihat controller

## GET /dashboard

Dashboard utama (ringkasan penjualan dan stok)

- **URL:** `{tenant_url}/dashboard`
- **Route:** `dashboard` · `DashboardController@index`
- **Akses:** login tenant (sesi) · permission `dashboard-access` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/access

Dashboard.access

- **URL:** `{tenant_url}/dashboard/access`
- **Route:** `dashboard.access` · `Closure`
- **Akses:** login tenant (sesi) · email terverifikasi
- **Respon:** lihat controller

## POST /dashboard/notifications/low-stock/read

Mark a single low-stock notification as read for the current user

- **URL:** `{tenant_url}/dashboard/notifications/low-stock/read`
- **Route:** `notifications.stock.read` · `NotificationController@markLowStockRead`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`

| Field | Aturan |
|---|---|
| `product_id` | required, exists:products,id |

Contoh body (JSON):

```json
{
    "product_id": "{{product}}"
}
```

## POST /dashboard/notifications/low-stock/read-all

Mark all low-stock notifications as read for the current user

- **URL:** `{tenant_url}/dashboard/notifications/low-stock/read-all`
- **Route:** `notifications.stock.readAll` · `NotificationController@markAllLowStockRead`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`

## PATCH /dashboard/profile

Ubah Profile

- **URL:** `{tenant_url}/dashboard/profile`
- **Route:** `profile.update` · `ProfileController@update`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `ProfileUpdateRequest`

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

## DELETE /dashboard/profile

Hapus Profile

- **URL:** `{tenant_url}/dashboard/profile`
- **Route:** `profile.destroy` · `ProfileController@destroy`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`

| Field | Aturan |
|---|---|
| `password` | required, current_password |

Contoh body (JSON):

```json
{
    "password": "Password123!"
}
```

## GET /dashboard/profile

Form ubah Profile

- **URL:** `{tenant_url}/dashboard/profile`
- **Route:** `profile.edit` · `ProfileController@edit`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/regions/districts

Districts

- **URL:** `{tenant_url}/dashboard/regions/districts`
- **Route:** `regions.districts` · `RegionController@districts`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `regency_id` | required, string |

Contoh query:

```
?regency_id=3273
```

## GET /dashboard/regions/regencies

Regencies

- **URL:** `{tenant_url}/dashboard/regions/regencies`
- **Route:** `regions.regencies` · `RegionController@regencies`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `province_id` | required, string |

Contoh query:

```
?province_id=32
```

## GET /dashboard/regions/villages

Villages

- **URL:** `{tenant_url}/dashboard/regions/villages`
- **Route:** `regions.villages` · `RegionController@villages`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `district_id` | required, string |

Contoh query:

```
?district_id=3273010
```

## GET /dashboard/subscription

Detail Subscription

- **URL:** `{tenant_url}/dashboard/subscription`
- **Route:** `subscription.show` · `TenantSubscriptionController@show`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
