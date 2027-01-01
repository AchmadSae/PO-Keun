# Pelanggan dan member

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

Data pelanggan, member loyalti dan riwayat belanja.

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| POST | `/dashboard/customers` | Simpan Customers baru | login tenant (sesi) · permission `customers-create` · capability `core.customer.manage` |
| GET | `/dashboard/customers` | Daftar Customers | login tenant (sesi) · permission `customers-access` · capability `core.customer.manage` |
| GET | `/dashboard/customers/create` | Form tambah Customers | login tenant (sesi) · permission `customers-create` · capability `core.customer.manage` |
| POST | `/dashboard/customers/store-ajax` | Store Ajax | login tenant (sesi) · permission `customers-create` · capability `core.customer.manage` |
| PUT/PATCH | `/dashboard/customers/{customer}` | Ubah Customers | login tenant (sesi) · permission `customers-edit` · capability `core.customer.manage` |
| DELETE | `/dashboard/customers/{customer}` | Hapus Customers | login tenant (sesi) · permission `customers-delete` · capability `core.customer.manage` |
| GET | `/dashboard/customers/{customer}` | Detail Customers | login tenant (sesi) · permission `customers-access` · capability `core.customer.manage` |
| GET | `/dashboard/customers/{customer}/edit` | Form ubah Customers | login tenant (sesi) · permission `customers-edit` · capability `core.customer.manage` |
| GET | `/dashboard/customers/{customer}/history` | Get customer purchase history | login tenant (sesi) · permission `transactions-access` · capability `core.customer.manage` |
| PUT | `/dashboard/customers/{customer}/segments` | Sync Segments | login tenant (sesi) · permission `customers-edit` · capability `core.customer.manage` |
| POST/PUT | `/dashboard/customers/{customer}/upgrade-member` | Upgrade To Member | login tenant (sesi) · permission `customers-edit` · capability `core.customer.manage` |
| POST | `/dashboard/members` | Simpan Members baru | login tenant (sesi) · permission `customers-create` · capability `core.customer.manage` |
| GET | `/dashboard/members` | Daftar Members | login tenant (sesi) · permission `customers-access` · capability `core.customer.manage` |
| GET | `/dashboard/members/create` | Form tambah Members | login tenant (sesi) · permission `customers-create` · capability `core.customer.manage` |
| PUT/PATCH | `/dashboard/members/{member}` | Ubah Members | login tenant (sesi) · permission `customers-edit` · capability `core.customer.manage` |
| GET | `/dashboard/members/{member}` | Detail Members | login tenant (sesi) · permission `customers-access` · capability `core.customer.manage` |
| GET | `/dashboard/members/{member}/edit` | Form ubah Members | login tenant (sesi) · permission `customers-edit` · capability `core.customer.manage` |

## POST /dashboard/customers

Simpan Customers baru

- **URL:** `{tenant_url}/dashboard/customers`
- **Route:** `customers.store` · `CustomerController@store`
- **Akses:** login tenant (sesi) · permission `customers-create` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `CustomerWithRegionRequest`

| Field | Aturan |
|---|---|
| `address` | required, string |
| `district_id` | required, string |
| `is_loyalty_member` | nullable, boolean |
| `loyalty_tier` | nullable, string, Rule::in(array_keys(app(LoyaltyService::class)->tiers())) |
| `name` | required, string, max:255 |
| `no_telp` | required, regex:/^[0-9]{5,18}$/, Rule::unique('customers', 'no_telp')->ignore($this->route('customer') ?? $this->route('member')) |
| `province_id` | required, string |
| `regency_id` | required, string |
| `village_id` | required, string |

Contoh body (JSON):

```json
{
    "address": "contoh",
    "district_id": "contoh",
    "is_loyalty_member": null,
    "loyalty_tier": null,
    "name": "Contoh Name",
    "no_telp": "081234567890",
    "province_id": "contoh",
    "regency_id": "contoh",
    "village_id": "contoh"
}
```

## GET /dashboard/customers

Daftar Customers

- **URL:** `{tenant_url}/dashboard/customers`
- **Route:** `customers.index` · `CustomerController@index`
- **Akses:** login tenant (sesi) · permission `customers-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/customers/create

Form tambah Customers

- **URL:** `{tenant_url}/dashboard/customers/create`
- **Route:** `customers.create` · `CustomerController@create`
- **Akses:** login tenant (sesi) · permission `customers-create` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## POST /dashboard/customers/store-ajax

Store Ajax

- **URL:** `{tenant_url}/dashboard/customers/store-ajax`
- **Route:** `customers.storeAjax` · `CustomerController@storeAjax`
- **Akses:** login tenant (sesi) · permission `customers-create` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Validasi:** `CustomerRequest`

| Field | Aturan |
|---|---|
| `address` | required, string |
| `district_id` | nullable, string |
| `is_loyalty_member` | nullable, boolean |
| `loyalty_tier` | nullable, string, Rule::in(array_keys(app(LoyaltyService::class)->tiers())) |
| `name` | required, string, max:255 |
| `no_telp` | required, regex:/^[0-9]{5,18}$/, Rule::unique('customers', 'no_telp')->ignore($this->route('customer')) |
| `province_id` | nullable, string |
| `regency_id` | nullable, string |
| `village_id` | nullable, string |

Contoh body (JSON):

```json
{
    "address": "contoh",
    "district_id": null,
    "is_loyalty_member": null,
    "loyalty_tier": null,
    "name": "Contoh Name",
    "no_telp": "081234567890",
    "province_id": null,
    "regency_id": null,
    "village_id": null
}
```

## PUT|PATCH /dashboard/customers/{customer}

Ubah Customers

- **URL:** `{tenant_url}/dashboard/customers/{customer}`
- **Route:** `customers.update` · `CustomerController@update`
- **Akses:** login tenant (sesi) · permission `customers-edit` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `customer`
- **Validasi:** `CustomerWithRegionRequest`

| Field | Aturan |
|---|---|
| `address` | required, string |
| `district_id` | required, string |
| `is_loyalty_member` | nullable, boolean |
| `loyalty_tier` | nullable, string, Rule::in(array_keys(app(LoyaltyService::class)->tiers())) |
| `name` | required, string, max:255 |
| `no_telp` | required, regex:/^[0-9]{5,18}$/, Rule::unique('customers', 'no_telp')->ignore($this->route('customer') ?? $this->route('member')) |
| `province_id` | required, string |
| `regency_id` | required, string |
| `village_id` | required, string |

Contoh body (JSON):

```json
{
    "address": "contoh",
    "district_id": "contoh",
    "is_loyalty_member": null,
    "loyalty_tier": null,
    "name": "Contoh Name",
    "no_telp": "081234567890",
    "province_id": "contoh",
    "regency_id": "contoh",
    "village_id": "contoh"
}
```

## DELETE /dashboard/customers/{customer}

Hapus Customers

- **URL:** `{tenant_url}/dashboard/customers/{customer}`
- **Route:** `customers.destroy` · `CustomerController@destroy`
- **Akses:** login tenant (sesi) · permission `customers-delete` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `customer`

## GET /dashboard/customers/{customer}

Detail Customers

- **URL:** `{tenant_url}/dashboard/customers/{customer}`
- **Route:** `customers.show` · `CustomerController@show`
- **Akses:** login tenant (sesi) · permission `customers-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `customer`

## GET /dashboard/customers/{customer}/edit

Form ubah Customers

- **URL:** `{tenant_url}/dashboard/customers/{customer}/edit`
- **Route:** `customers.edit` · `CustomerController@edit`
- **Akses:** login tenant (sesi) · permission `customers-edit` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `customer`

## GET /dashboard/customers/{customer}/history

Get customer purchase history

- **URL:** `{tenant_url}/dashboard/customers/{customer}/history`
- **Route:** `customers.history` · `CustomerController@getHistory`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Parameter path:** `customer`

## PUT /dashboard/customers/{customer}/segments

Sync Segments

- **URL:** `{tenant_url}/dashboard/customers/{customer}/segments`
- **Route:** `customers.segments.sync` · `CustomerController@syncSegments`
- **Akses:** login tenant (sesi) · permission `customers-edit` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `customer`

| Field | Aturan |
|---|---|
| `segment_ids` | nullable, array |
| `segment_ids.*` | integer, exists:customer_segments,id |

Contoh body (JSON):

```json
{
    "segment_ids": [
        "{{customer_segment}}"
    ]
}
```

## POST|PUT /dashboard/customers/{customer}/upgrade-member

Upgrade To Member

- **URL:** `{tenant_url}/dashboard/customers/{customer}/upgrade-member`
- **Route:** `customers.upgrade-member` · `CustomerController@upgradeToMember`
- **Akses:** login tenant (sesi) · permission `customers-edit` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Parameter path:** `customer`

| Field | Aturan |
|---|---|
| `loyalty_tier` | nullable, string, Rule::in(array_keys($this->loyaltyService->tiers())) |

Contoh body (JSON):

```json
{
    "loyalty_tier": null
}
```

## POST /dashboard/members

Simpan Members baru

- **URL:** `{tenant_url}/dashboard/members`
- **Route:** `members.store` · `MemberController@store`
- **Akses:** login tenant (sesi) · permission `customers-create` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `CustomerWithRegionRequest`

| Field | Aturan |
|---|---|
| `address` | required, string |
| `district_id` | required, string |
| `is_loyalty_member` | nullable, boolean |
| `loyalty_tier` | nullable, string, Rule::in(array_keys(app(LoyaltyService::class)->tiers())) |
| `name` | required, string, max:255 |
| `no_telp` | required, regex:/^[0-9]{5,18}$/, Rule::unique('customers', 'no_telp')->ignore($this->route('customer') ?? $this->route('member')) |
| `province_id` | required, string |
| `regency_id` | required, string |
| `village_id` | required, string |

Contoh body (JSON):

```json
{
    "address": "contoh",
    "district_id": "contoh",
    "is_loyalty_member": null,
    "loyalty_tier": null,
    "name": "Contoh Name",
    "no_telp": "081234567890",
    "province_id": "contoh",
    "regency_id": "contoh",
    "village_id": "contoh"
}
```

## GET /dashboard/members

Daftar Members

- **URL:** `{tenant_url}/dashboard/members`
- **Route:** `members.index` · `MemberController@index`
- **Akses:** login tenant (sesi) · permission `customers-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/members/create

Form tambah Members

- **URL:** `{tenant_url}/dashboard/members/create`
- **Route:** `members.create` · `MemberController@create`
- **Akses:** login tenant (sesi) · permission `customers-create` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## PUT|PATCH /dashboard/members/{member}

Ubah Members

- **URL:** `{tenant_url}/dashboard/members/{member}`
- **Route:** `members.update` · `MemberController@update`
- **Akses:** login tenant (sesi) · permission `customers-edit` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `member`
- **Validasi:** `CustomerWithRegionRequest`

| Field | Aturan |
|---|---|
| `address` | required, string |
| `district_id` | required, string |
| `is_loyalty_member` | nullable, boolean |
| `loyalty_tier` | nullable, string, Rule::in(array_keys(app(LoyaltyService::class)->tiers())) |
| `name` | required, string, max:255 |
| `no_telp` | required, regex:/^[0-9]{5,18}$/, Rule::unique('customers', 'no_telp')->ignore($this->route('customer') ?? $this->route('member')) |
| `province_id` | required, string |
| `regency_id` | required, string |
| `village_id` | required, string |

Contoh body (JSON):

```json
{
    "address": "contoh",
    "district_id": "contoh",
    "is_loyalty_member": null,
    "loyalty_tier": null,
    "name": "Contoh Name",
    "no_telp": "081234567890",
    "province_id": "contoh",
    "regency_id": "contoh",
    "village_id": "contoh"
}
```

## GET /dashboard/members/{member}

Detail Members

- **URL:** `{tenant_url}/dashboard/members/{member}`
- **Route:** `members.show` · `MemberController@show`
- **Akses:** login tenant (sesi) · permission `customers-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `member`

## GET /dashboard/members/{member}/edit

Form ubah Members

- **URL:** `{tenant_url}/dashboard/members/{member}/edit`
- **Route:** `members.edit` · `MemberController@edit`
- **Akses:** login tenant (sesi) · permission `customers-edit` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `member`
