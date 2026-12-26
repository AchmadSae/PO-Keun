# Retur penjualan

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

Retur dan tukar barang dari transaksi yang sudah dibayar.

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| GET | `/dashboard/sales-returns` | Daftar Sales Returns | login tenant (sesi) · permission `sales-returns-access` · capability `core.pos.checkout` · capability `core.returns.manage` |
| PATCH | `/dashboard/sales-returns/{salesReturn}` | Ubah Sales Returns | login tenant (sesi) · permission `sales-returns-create` · capability `core.pos.checkout` · capability `core.returns.manage` |
| GET | `/dashboard/sales-returns/{salesReturn}` | Detail Sales Returns | login tenant (sesi) · permission `sales-returns-access` · capability `core.pos.checkout` · capability `core.returns.manage` |
| POST | `/dashboard/sales-returns/{salesReturn}/complete` | Complete | login tenant (sesi) · permission `sales-returns-complete` · capability `core.pos.checkout` · capability `core.returns.manage` |

## GET /dashboard/sales-returns

Daftar Sales Returns

- **URL:** `{tenant_url}/dashboard/sales-returns`
- **Route:** `sales-returns.index` · `SalesReturnController@index`
- **Akses:** login tenant (sesi) · permission `sales-returns-access` · capability `core.pos.checkout` · capability `core.returns.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## PATCH /dashboard/sales-returns/{salesReturn}

Ubah Sales Returns

- **URL:** `{tenant_url}/dashboard/sales-returns/{salesReturn}`
- **Route:** `sales-returns.update` · `SalesReturnController@update`
- **Akses:** login tenant (sesi) · permission `sales-returns-create` · capability `core.pos.checkout` · capability `core.returns.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `salesReturn`
- **Validasi:** `UpdateSalesReturnRequest`

| Field | Aturan |
|---|---|
| `exchange_items` | required_if:return_type,exchange, array, min:1 |
| `exchange_items.*.product_id` | required, integer, exists:products,id |
| `exchange_items.*.qty` | required, integer, min:1 |
| `exchange_refund_type` | nullable, in:refund_cash,store_credit |
| `items` | required, array, min:1 |
| `items.*.qty_return` | nullable, integer, min:0 |
| `items.*.restock_to_inventory` | nullable, boolean |
| `items.*.return_reason` | nullable, string, max:255 |
| `items.*.transaction_detail_id` | required, integer, exists:transaction_details,id |
| `notes` | nullable, string |
| `return_type` | required, in:refund_cash,store_credit,exchange |

Contoh body (JSON):

```json
{
    "exchange_items": [
        {
            "product_id": "{{product}}",
            "qty": 1
        }
    ],
    "exchange_refund_type": null,
    "items": [
        {
            "qty_return": null,
            "restock_to_inventory": null,
            "return_reason": null,
            "transaction_detail_id": "{{transaction_detail}}"
        }
    ],
    "notes": null,
    "return_type": "refund_cash"
}
```

## GET /dashboard/sales-returns/{salesReturn}

Detail Sales Returns

- **URL:** `{tenant_url}/dashboard/sales-returns/{salesReturn}`
- **Route:** `sales-returns.show` · `SalesReturnController@show`
- **Akses:** login tenant (sesi) · permission `sales-returns-access` · capability `core.pos.checkout` · capability `core.returns.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `salesReturn`

## POST /dashboard/sales-returns/{salesReturn}/complete

Complete

- **URL:** `{tenant_url}/dashboard/sales-returns/{salesReturn}/complete`
- **Route:** `sales-returns.complete` · `SalesReturnController@complete`
- **Akses:** login tenant (sesi) · permission `sales-returns-complete` · capability `core.pos.checkout` · capability `core.returns.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `salesReturn`
