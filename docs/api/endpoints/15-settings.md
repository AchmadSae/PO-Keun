# Pengaturan

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

Profil toko, target penjualan, loyalti, pembayaran dan rekening bank. Mengubah pembayaran dan rekening butuh konfirmasi password terbaru (`POST /confirm-password`).

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| POST | `/dashboard/settings/bank-accounts` | Simpan Bank Accounts baru | login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · konfirmasi password terbaru |
| GET | `/dashboard/settings/bank-accounts` | Daftar Bank Accounts | login tenant (sesi) · permission `payment-settings-access` · capability `core.pos.checkout` |
| GET | `/dashboard/settings/bank-accounts/create` | Form tambah Bank Accounts | login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` |
| POST | `/dashboard/settings/bank-accounts/order` | Update Order | login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · konfirmasi password terbaru |
| PUT | `/dashboard/settings/bank-accounts/{bankAccount}` | Ubah Bank Accounts | login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · konfirmasi password terbaru |
| DELETE | `/dashboard/settings/bank-accounts/{bankAccount}` | Hapus Bank Accounts | login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · konfirmasi password terbaru |
| GET | `/dashboard/settings/bank-accounts/{bankAccount}/edit` | Form ubah Bank Accounts | login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` |
| PATCH | `/dashboard/settings/bank-accounts/{bankAccount}/toggle` | Toggle Active | login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · konfirmasi password terbaru |
| POST | `/dashboard/settings/loyalty` | Update Loyalty | login tenant (sesi) · permission `settings-update` |
| GET | `/dashboard/settings/loyalty` | Loyalty | login tenant (sesi) · permission `settings-access` |
| PUT | `/dashboard/settings/payments` | Ubah Payments | login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · konfirmasi password terbaru |
| GET | `/dashboard/settings/payments` | Form ubah Payments | login tenant (sesi) · permission `payment-settings-access` · capability `core.pos.checkout` |
| POST | `/dashboard/settings/store` | Update Store Profile | login tenant (sesi) · permission `settings-update` |
| GET | `/dashboard/settings/store` | Store Profile | login tenant (sesi) · permission `settings-access` |
| POST | `/dashboard/settings/target` | Update Target | login tenant (sesi) · permission `settings-update` |
| GET | `/dashboard/settings/target` | Target | login tenant (sesi) · permission `settings-access` |

## POST /dashboard/settings/bank-accounts

Simpan Bank Accounts baru

- **URL:** `{tenant_url}/dashboard/settings/bank-accounts`
- **Route:** `settings.bank-accounts.store` · `BankAccountController@store`
- **Akses:** login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** lihat controller
- **Validasi:** `BankAccountRequest`

| Field | Aturan |
|---|---|
| `account_name` | required, string, max:100 |
| `account_number` | required, string, max:50 |
| `bank_name` | required, string, max:100 |
| `is_active` | nullable, boolean |
| `logo` | nullable, image, mimes:png,jpg,jpeg,svg, max:1024 |

Contoh body (JSON):

```json
{
    "account_name": "Contoh Account Name",
    "account_number": "TEST-001",
    "bank_name": "Contoh Bank Name",
    "is_active": null,
    "logo": null
}
```

## GET /dashboard/settings/bank-accounts

Daftar Bank Accounts

- **URL:** `{tenant_url}/dashboard/settings/bank-accounts`
- **Route:** `settings.bank-accounts.index` · `BankAccountController@index`
- **Akses:** login tenant (sesi) · permission `payment-settings-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/settings/bank-accounts/create

Form tambah Bank Accounts

- **URL:** `{tenant_url}/dashboard/settings/bank-accounts/create`
- **Route:** `settings.bank-accounts.create` · `BankAccountController@create`
- **Akses:** login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## POST /dashboard/settings/bank-accounts/order

Update Order

- **URL:** `{tenant_url}/dashboard/settings/bank-accounts/order`
- **Route:** `settings.bank-accounts.order` · `BankAccountController@updateOrder`
- **Akses:** login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `order` | required, array |
| `order.*` | integer, exists:bank_accounts,id |

Contoh body (JSON):

```json
{
    "order": [
        "{{bank_account}}"
    ]
}
```

## PUT /dashboard/settings/bank-accounts/{bankAccount}

Ubah Bank Accounts

- **URL:** `{tenant_url}/dashboard/settings/bank-accounts/{bankAccount}`
- **Route:** `settings.bank-accounts.update` · `BankAccountController@update`
- **Akses:** login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** lihat controller
- **Parameter path:** `bankAccount`
- **Validasi:** `BankAccountRequest`

| Field | Aturan |
|---|---|
| `account_name` | required, string, max:100 |
| `account_number` | required, string, max:50 |
| `bank_name` | required, string, max:100 |
| `is_active` | nullable, boolean |
| `logo` | nullable, image, mimes:png,jpg,jpeg,svg, max:1024 |

Contoh body (JSON):

```json
{
    "account_name": "Contoh Account Name",
    "account_number": "TEST-001",
    "bank_name": "Contoh Bank Name",
    "is_active": null,
    "logo": null
}
```

## DELETE /dashboard/settings/bank-accounts/{bankAccount}

Hapus Bank Accounts

- **URL:** `{tenant_url}/dashboard/settings/bank-accounts/{bankAccount}`
- **Route:** `settings.bank-accounts.destroy` · `BankAccountController@destroy`
- **Akses:** login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** lihat controller
- **Parameter path:** `bankAccount`

## GET /dashboard/settings/bank-accounts/{bankAccount}/edit

Form ubah Bank Accounts

- **URL:** `{tenant_url}/dashboard/settings/bank-accounts/{bankAccount}/edit`
- **Route:** `settings.bank-accounts.edit` · `BankAccountController@edit`
- **Akses:** login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `bankAccount`

## PATCH /dashboard/settings/bank-accounts/{bankAccount}/toggle

Toggle Active

- **URL:** `{tenant_url}/dashboard/settings/bank-accounts/{bankAccount}/toggle`
- **Route:** `settings.bank-accounts.toggle` · `BankAccountController@toggleActive`
- **Akses:** login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** lihat controller
- **Parameter path:** `bankAccount`

## POST /dashboard/settings/loyalty

Update Loyalty

- **URL:** `{tenant_url}/dashboard/settings/loyalty`
- **Route:** `settings.loyalty.update` · `SettingController@updateLoyalty`
- **Akses:** login tenant (sesi) · permission `settings-update` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `LoyaltySettingsRequest`

Butuh `settings-update` (halaman GET butuh `settings-access`). Peran `cashier` tidak mendapat keduanya.

| Field | Aturan |
|---|---|
| `earn_rate_amount` | required, integer, min:1 |
| `enable_earn` | required, boolean |
| `enable_redeem` | required, boolean |
| `redeem_point_value` | required, integer, min:1 |
| `tiers` | required, array |
| `tiers.gold` | required, integer, min:0 |
| `tiers.platinum` | required, integer, min:0 |
| `tiers.regular` | required, integer, min:0 |
| `tiers.silver` | required, integer, min:0 |

Contoh body (JSON):

```json
{
    "earn_rate_amount": 1,
    "enable_earn": true,
    "enable_redeem": true,
    "redeem_point_value": 1,
    "tiers": {
        "gold": 1,
        "platinum": 1,
        "regular": 1,
        "silver": 1
    }
}
```

## GET /dashboard/settings/loyalty

Loyalty

- **URL:** `{tenant_url}/dashboard/settings/loyalty`
- **Route:** `settings.loyalty` · `SettingController@loyalty`
- **Akses:** login tenant (sesi) · permission `settings-access` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## PUT /dashboard/settings/payments

Ubah Payments

- **URL:** `{tenant_url}/dashboard/settings/payments`
- **Route:** `settings.payments.update` · `PaymentSettingController@update`
- **Akses:** login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `PaymentSettingRequest`

| Field | Aturan |
|---|---|
| `bank_transfer_enabled` | boolean |
| `default_gateway` | required, in:cash,bank_transfer,midtrans,xendit |
| `midtrans_client_key` | nullable, string |
| `midtrans_enabled` | boolean |
| `midtrans_production` | boolean |
| `midtrans_server_key` | nullable, string |
| `xendit_callback_token` | nullable, string, max:255 |
| `xendit_enabled` | boolean |
| `xendit_production` | boolean |
| `xendit_public_key` | nullable, string |
| `xendit_secret_key` | nullable, string |

Contoh body (JSON):

```json
{
    "bank_transfer_enabled": true,
    "default_gateway": "cash",
    "midtrans_client_key": null,
    "midtrans_enabled": true,
    "midtrans_production": true,
    "midtrans_server_key": null,
    "xendit_callback_token": null,
    "xendit_enabled": true,
    "xendit_production": true,
    "xendit_public_key": null,
    "xendit_secret_key": null
}
```

## GET /dashboard/settings/payments

Form ubah Payments

- **URL:** `{tenant_url}/dashboard/settings/payments`
- **Route:** `settings.payments.edit` · `PaymentSettingController@edit`
- **Akses:** login tenant (sesi) · permission `payment-settings-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## POST /dashboard/settings/store

Update Store Profile

- **URL:** `{tenant_url}/dashboard/settings/store`
- **Route:** `settings.store.update` · `SettingController@updateStoreProfile`
- **Akses:** login tenant (sesi) · permission `settings-update` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `StoreProfileRequest`

Butuh `settings-update` (halaman GET butuh `settings-access`). Peran `cashier` tidak mendapat keduanya.

| Field | Aturan |
|---|---|
| `store_address` | required, string, max:500 |
| `store_city` | nullable, string, max:255 |
| `store_email` | nullable, email, max:255 |
| `store_logo` | nullable, image, max:2048 |
| `store_name` | required, string, max:255 |
| `store_phone` | nullable, string, max:50 |
| `store_website` | nullable, string, max:255 |

Contoh body (JSON):

```json
{
    "store_address": "contoh",
    "store_city": null,
    "store_email": null,
    "store_logo": null,
    "store_name": "Contoh Store Name",
    "store_phone": null,
    "store_website": null
}
```

## GET /dashboard/settings/store

Store Profile

- **URL:** `{tenant_url}/dashboard/settings/store`
- **Route:** `settings.store` · `SettingController@storeProfile`
- **Akses:** login tenant (sesi) · permission `settings-access` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## POST /dashboard/settings/target

Update Target

- **URL:** `{tenant_url}/dashboard/settings/target`
- **Route:** `settings.target.update` · `SettingController@updateTarget`
- **Akses:** login tenant (sesi) · permission `settings-update` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `SalesTargetRequest`

Butuh `settings-update` (halaman GET butuh `settings-access`). Peran `cashier` tidak mendapat keduanya.

| Field | Aturan |
|---|---|
| `monthly_sales_target` | required, numeric, min:0 |

Contoh body (JSON):

```json
{
    "monthly_sales_target": 1000
}
```

## GET /dashboard/settings/target

Target

- **URL:** `{tenant_url}/dashboard/settings/target`
- **Route:** `settings.target` · `SettingController@target`
- **Akses:** login tenant (sesi) · permission `settings-access` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
