# Shift kasir

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

Buka dan tutup shift kasir. Shift terbuka menjadi syarat semua aksi POS.

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| POST | `/dashboard/cashier-shifts` | Simpan Cashier Shifts baru | login tenant (sesi) · permission `cashier-shifts-open` · capability `core.pos.checkout` |
| GET | `/dashboard/cashier-shifts` | Daftar Cashier Shifts | login tenant (sesi) · permission `cashier-shifts-access` · capability `core.pos.checkout` |
| GET | `/dashboard/cashier-shifts/{cashierShift}` | Detail Cashier Shifts | login tenant (sesi) · permission `cashier-shifts-access` · capability `core.pos.checkout` |
| POST | `/dashboard/cashier-shifts/{cashierShift}/close` | Close | login tenant (sesi) · permission `cashier-shifts-close` · capability `core.pos.checkout` |

## POST /dashboard/cashier-shifts

Simpan Cashier Shifts baru

- **URL:** `{tenant_url}/dashboard/cashier-shifts`
- **Route:** `cashier-shifts.store` · `CashierShiftController@store`
- **Akses:** login tenant (sesi) · permission `cashier-shifts-open` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `StoreCashierShiftRequest`

| Field | Aturan |
|---|---|
| `notes` | nullable, string, max:1000 |
| `opening_cash` | required, integer, min:0 |

Contoh body (JSON):

```json
{
    "notes": null,
    "opening_cash": 1
}
```

## GET /dashboard/cashier-shifts

Daftar Cashier Shifts

- **URL:** `{tenant_url}/dashboard/cashier-shifts`
- **Route:** `cashier-shifts.index` · `CashierShiftController@index`
- **Akses:** login tenant (sesi) · permission `cashier-shifts-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/cashier-shifts/{cashierShift}

Detail Cashier Shifts

- **URL:** `{tenant_url}/dashboard/cashier-shifts/{cashierShift}`
- **Route:** `cashier-shifts.show` · `CashierShiftController@show`
- **Akses:** login tenant (sesi) · permission `cashier-shifts-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `cashierShift`

## POST /dashboard/cashier-shifts/{cashierShift}/close

Close

- **URL:** `{tenant_url}/dashboard/cashier-shifts/{cashierShift}/close`
- **Route:** `cashier-shifts.close` · `CashierShiftController@close`
- **Akses:** login tenant (sesi) · permission `cashier-shifts-close` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `cashierShift`
- **Validasi:** `CloseCashierShiftRequest`

| Field | Aturan |
|---|---|
| `actual_cash` | required, integer, min:0 |
| `close_notes` | nullable, string, max:1000 |

Contoh body (JSON):

```json
{
    "actual_cash": 1,
    "close_notes": null
}
```
