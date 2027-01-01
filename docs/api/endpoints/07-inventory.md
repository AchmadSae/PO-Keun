# Stok

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

Stock opname, mutasi stok, transfer antar outlet dan batch produk. Stok hanya berubah lewat `StockMutationService`.

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| GET | `/dashboard/product-batches` | Daftar Product Batches | login tenant (sesi) · permission `product-batches-access` · capability `core.inventory.manage` |
| GET | `/dashboard/stock-mutations` | Daftar Stock Mutations | login tenant (sesi) · permission `stock-mutations-access` · capability `core.inventory.manage` |
| POST | `/dashboard/stock-opnames` | Simpan Stock Opnames baru | login tenant (sesi) · permission `stock-opnames-create` · capability `core.inventory.manage` |
| GET | `/dashboard/stock-opnames` | Daftar Stock Opnames | login tenant (sesi) · permission `stock-opnames-access` · capability `core.inventory.manage` |
| GET | `/dashboard/stock-opnames/create` | Form tambah Stock Opnames | login tenant (sesi) · permission `stock-opnames-create` · capability `core.inventory.manage` |
| PATCH | `/dashboard/stock-opnames/{stockOpname}` | Ubah Stock Opnames | login tenant (sesi) · permission `stock-opnames-create` · capability `core.inventory.manage` |
| GET | `/dashboard/stock-opnames/{stockOpname}` | Detail Stock Opnames | login tenant (sesi) · permission `stock-opnames-access` · capability `core.inventory.manage` |
| POST | `/dashboard/stock-opnames/{stockOpname}/finalize` | Finalize | login tenant (sesi) · permission `stock-opnames-finalize` · capability `core.inventory.manage` |
| POST | `/dashboard/stock-opnames/{stockOpname}/items` | Store Item | login tenant (sesi) · permission `stock-opnames-create` · capability `core.inventory.manage` |
| PATCH | `/dashboard/stock-opnames/{stockOpname}/items/{item}` | Update Item | login tenant (sesi) · permission `stock-opnames-create` · capability `core.inventory.manage` |
| POST | `/dashboard/stock-transfers` | Simpan Stock Transfers baru | login tenant (sesi) · permission `stock-transfers-create` · capability `core.inventory.manage` |
| GET | `/dashboard/stock-transfers` | Daftar Stock Transfers | login tenant (sesi) · permission `stock-transfers-access` · capability `core.inventory.manage` |
| GET | `/dashboard/stock-transfers/create` | Form tambah Stock Transfers | login tenant (sesi) · permission `stock-transfers-create` · capability `core.inventory.manage` |
| GET | `/dashboard/stock-transfers/{stockTransfer}` | Detail Stock Transfers | login tenant (sesi) · permission `stock-transfers-access` · capability `core.inventory.manage` |
| POST | `/dashboard/stock-transfers/{stockTransfer}/cancel` | Cancel | login tenant (sesi) · permission `stock-transfers-cancel` · capability `core.inventory.manage` |
| POST | `/dashboard/stock-transfers/{stockTransfer}/receive` | Receive | login tenant (sesi) · permission `stock-transfers-receive` · capability `core.inventory.manage` |
| POST | `/dashboard/stock-transfers/{stockTransfer}/send` | Send | login tenant (sesi) · permission `stock-transfers-send` · capability `core.inventory.manage` |

## GET /dashboard/product-batches

Daftar Product Batches

- **URL:** `{tenant_url}/dashboard/product-batches`
- **Route:** `product-batches.index` · `ProductBatchController@index`
- **Akses:** login tenant (sesi) · permission `product-batches-access` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/stock-mutations

Daftar Stock Mutations

- **URL:** `{tenant_url}/dashboard/stock-mutations`
- **Route:** `stock-mutations.index` · `StockMutationController@index`
- **Akses:** login tenant (sesi) · permission `stock-mutations-access` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## POST /dashboard/stock-opnames

Simpan Stock Opnames baru

- **URL:** `{tenant_url}/dashboard/stock-opnames`
- **Route:** `stock-opnames.store` · `StockOpnameController@store`
- **Akses:** login tenant (sesi) · permission `stock-opnames-create` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `StoreStockOpnameRequest`

| Field | Aturan |
|---|---|
| `notes` | nullable, string, max:1000 |

Contoh body (JSON):

```json
{
    "notes": null
}
```

## GET /dashboard/stock-opnames

Daftar Stock Opnames

- **URL:** `{tenant_url}/dashboard/stock-opnames`
- **Route:** `stock-opnames.index` · `StockOpnameController@index`
- **Akses:** login tenant (sesi) · permission `stock-opnames-access` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/stock-opnames/create

Form tambah Stock Opnames

- **URL:** `{tenant_url}/dashboard/stock-opnames/create`
- **Route:** `stock-opnames.create` · `StockOpnameController@create`
- **Akses:** login tenant (sesi) · permission `stock-opnames-create` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## PATCH /dashboard/stock-opnames/{stockOpname}

Ubah Stock Opnames

- **URL:** `{tenant_url}/dashboard/stock-opnames/{stockOpname}`
- **Route:** `stock-opnames.update` · `StockOpnameController@update`
- **Akses:** login tenant (sesi) · permission `stock-opnames-create` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `stockOpname`
- **Validasi:** `UpdateStockOpnameRequest`

| Field | Aturan |
|---|---|
| `notes` | nullable, string, max:1000 |

Contoh body (JSON):

```json
{
    "notes": null
}
```

## GET /dashboard/stock-opnames/{stockOpname}

Detail Stock Opnames

- **URL:** `{tenant_url}/dashboard/stock-opnames/{stockOpname}`
- **Route:** `stock-opnames.show` · `StockOpnameController@show`
- **Akses:** login tenant (sesi) · permission `stock-opnames-access` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `stockOpname`

## POST /dashboard/stock-opnames/{stockOpname}/finalize

Finalize

- **URL:** `{tenant_url}/dashboard/stock-opnames/{stockOpname}/finalize`
- **Route:** `stock-opnames.finalize` · `StockOpnameController@finalize`
- **Akses:** login tenant (sesi) · permission `stock-opnames-finalize` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `stockOpname`

## POST /dashboard/stock-opnames/{stockOpname}/items

Store Item

- **URL:** `{tenant_url}/dashboard/stock-opnames/{stockOpname}/items`
- **Route:** `stock-opnames.items.store` · `StockOpnameController@storeItem`
- **Akses:** login tenant (sesi) · permission `stock-opnames-create` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `stockOpname`
- **Validasi:** `StoreStockOpnameItemRequest`

| Field | Aturan |
|---|---|
| `product_id` | required, integer, exists:products,id |

Contoh body (JSON):

```json
{
    "product_id": "{{product}}"
}
```

## PATCH /dashboard/stock-opnames/{stockOpname}/items/{item}

Update Item

- **URL:** `{tenant_url}/dashboard/stock-opnames/{stockOpname}/items/{item}`
- **Route:** `stock-opnames.items.update` · `StockOpnameController@updateItem`
- **Akses:** login tenant (sesi) · permission `stock-opnames-create` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `stockOpname`, `item`
- **Validasi:** `UpdateStockOpnameItemRequest`

| Field | Aturan |
|---|---|
| `adjustment_reason` | nullable, string, max:255 |
| `physical_stock` | nullable, integer, min:0 |

Contoh body (JSON):

```json
{
    "adjustment_reason": null,
    "physical_stock": null
}
```

## POST /dashboard/stock-transfers

Simpan Stock Transfers baru

- **URL:** `{tenant_url}/dashboard/stock-transfers`
- **Route:** `stock-transfers.store` · `StockTransferController@store`
- **Akses:** login tenant (sesi) · permission `stock-transfers-create` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `StoreStockTransferRequest`

| Field | Aturan |
|---|---|
| `items` | required, array, min:1 |
| `items.*.product_id` | required, integer, exists:products,id |
| `items.*.qty` | required, integer, min:1 |
| `notes` | nullable, string, max:1000 |
| `to_outlet_id` | required, integer, exists:outlets,id |

Contoh body (JSON):

```json
{
    "items": [
        {
            "product_id": "{{product}}",
            "qty": 1
        }
    ],
    "notes": null,
    "to_outlet_id": "{{outlet}}"
}
```

## GET /dashboard/stock-transfers

Daftar Stock Transfers

- **URL:** `{tenant_url}/dashboard/stock-transfers`
- **Route:** `stock-transfers.index` · `StockTransferController@index`
- **Akses:** login tenant (sesi) · permission `stock-transfers-access` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/stock-transfers/create

Form tambah Stock Transfers

- **URL:** `{tenant_url}/dashboard/stock-transfers/create`
- **Route:** `stock-transfers.create` · `StockTransferController@create`
- **Akses:** login tenant (sesi) · permission `stock-transfers-create` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/stock-transfers/{stockTransfer}

Detail Stock Transfers

- **URL:** `{tenant_url}/dashboard/stock-transfers/{stockTransfer}`
- **Route:** `stock-transfers.show` · `StockTransferController@show`
- **Akses:** login tenant (sesi) · permission `stock-transfers-access` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `stockTransfer`

## POST /dashboard/stock-transfers/{stockTransfer}/cancel

Cancel

- **URL:** `{tenant_url}/dashboard/stock-transfers/{stockTransfer}/cancel`
- **Route:** `stock-transfers.cancel` · `StockTransferController@cancel`
- **Akses:** login tenant (sesi) · permission `stock-transfers-cancel` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `stockTransfer`

## POST /dashboard/stock-transfers/{stockTransfer}/receive

Receive

- **URL:** `{tenant_url}/dashboard/stock-transfers/{stockTransfer}/receive`
- **Route:** `stock-transfers.receive` · `StockTransferController@receive`
- **Akses:** login tenant (sesi) · permission `stock-transfers-receive` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `stockTransfer`

## POST /dashboard/stock-transfers/{stockTransfer}/send

Send

- **URL:** `{tenant_url}/dashboard/stock-transfers/{stockTransfer}/send`
- **Route:** `stock-transfers.send` · `StockTransferController@send`
- **Akses:** login tenant (sesi) · permission `stock-transfers-send` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `stockTransfer`
