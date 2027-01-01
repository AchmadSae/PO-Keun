# Pembelian dan hutang

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

Supplier, purchase order, penerimaan barang, retur ke supplier dan hutang.

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| GET | `/dashboard/documents/payables/{payable}/pdf` | Payable | login tenant (sesi) · permission `payables-access` · capability `core.purchasing.manage` |
| POST | `/dashboard/goods-receivings` | Simpan Goods Receivings baru | login tenant (sesi) · permission `goods-receivings-create` · capability `core.inventory.manage` |
| GET | `/dashboard/goods-receivings` | Daftar Goods Receivings | login tenant (sesi) · permission `goods-receivings-access` · capability `core.inventory.manage` |
| GET | `/dashboard/goods-receivings/create` | Form tambah Goods Receivings | login tenant (sesi) · permission `goods-receivings-create` · capability `core.inventory.manage` |
| GET | `/dashboard/goods-receivings/{goodsReceiving}` | Detail Goods Receivings | login tenant (sesi) · permission `goods-receivings-access` · capability `core.inventory.manage` |
| POST | `/dashboard/payables` | Simpan Payables baru | login tenant (sesi) · permission `payables-access` · capability `core.purchasing.manage` |
| GET | `/dashboard/payables` | Daftar Payables | login tenant (sesi) · permission `payables-access` · capability `core.purchasing.manage` |
| GET | `/dashboard/payables/supplier-statement` | Supplier Statement | login tenant (sesi) · permission `payables-access` · capability `core.purchasing.manage` |
| GET | `/dashboard/payables/{payable}` | Detail Payables | login tenant (sesi) · permission `payables-access` · capability `core.purchasing.manage` |
| POST | `/dashboard/payables/{payable}/pay` | Pay | login tenant (sesi) · permission `payables-pay` · capability `core.purchasing.manage` |
| POST | `/dashboard/purchase-orders` | Simpan Purchase Orders baru | login tenant (sesi) · permission `purchase-orders-create` · capability `core.purchasing.manage` |
| GET | `/dashboard/purchase-orders` | Daftar Purchase Orders | login tenant (sesi) · permission `purchase-orders-access` · capability `core.purchasing.manage` |
| GET | `/dashboard/purchase-orders/create` | Form tambah Purchase Orders | login tenant (sesi) · permission `purchase-orders-create` · capability `core.purchasing.manage` |
| GET | `/dashboard/purchase-orders/{purchaseOrder}` | Detail Purchase Orders | login tenant (sesi) · permission `purchase-orders-access` · capability `core.purchasing.manage` |
| POST | `/dashboard/purchase-orders/{purchaseOrder}/cancel` | Cancel | login tenant (sesi) · permission `purchase-orders-update` · capability `core.purchasing.manage` |
| POST | `/dashboard/purchase-orders/{purchaseOrder}/place` | Place Order | login tenant (sesi) · permission `purchase-orders-update` · capability `core.purchasing.manage` |
| POST | `/dashboard/supplier-returns` | Simpan Supplier Returns baru | login tenant (sesi) · permission `supplier-returns-create` · capability `core.purchasing.manage` |
| GET | `/dashboard/supplier-returns` | Daftar Supplier Returns | login tenant (sesi) · permission `supplier-returns-access` · capability `core.purchasing.manage` |
| GET | `/dashboard/supplier-returns/create` | Form tambah Supplier Returns | login tenant (sesi) · permission `supplier-returns-create` · capability `core.purchasing.manage` |
| GET | `/dashboard/supplier-returns/{supplierReturn}` | Detail Supplier Returns | login tenant (sesi) · permission `supplier-returns-access` · capability `core.purchasing.manage` |
| POST | `/dashboard/supplier-returns/{supplierReturn}/cancel` | Cancel | login tenant (sesi) · permission `supplier-returns-update` · capability `core.purchasing.manage` |
| POST | `/dashboard/supplier-returns/{supplierReturn}/complete` | Complete | login tenant (sesi) · permission `supplier-returns-update` · capability `core.purchasing.manage` |
| POST | `/dashboard/suppliers` | Simpan Suppliers baru | login tenant (sesi) · permission `suppliers-access` · capability `core.purchasing.manage` |
| GET | `/dashboard/suppliers` | Daftar Suppliers | login tenant (sesi) · permission `suppliers-access` · capability `core.purchasing.manage` |
| PUT | `/dashboard/suppliers/{supplier}` | Ubah Suppliers | login tenant (sesi) · permission `suppliers-access` · capability `core.purchasing.manage` |
| DELETE | `/dashboard/suppliers/{supplier}` | Hapus Suppliers | login tenant (sesi) · permission `suppliers-access` · capability `core.purchasing.manage` |

## GET /dashboard/documents/payables/{payable}/pdf

Payable

- **URL:** `{tenant_url}/dashboard/documents/payables/{payable}/pdf`
- **Route:** `pdf.payables.show` · `DocumentController@payable`
- **Akses:** login tenant (sesi) · permission `payables-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** file (PDF/unduhan)
- **Parameter path:** `payable`

## POST /dashboard/goods-receivings

Simpan Goods Receivings baru

- **URL:** `{tenant_url}/dashboard/goods-receivings`
- **Route:** `goods-receivings.store` · `GoodsReceivingController@store`
- **Akses:** login tenant (sesi) · permission `goods-receivings-create` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `StoreGoodsReceivingRequest`

| Field | Aturan |
|---|---|
| `items` | required, array, min:1 |
| `items.*.batch_number` | nullable, string, max:100 |
| `items.*.expiry_date` | nullable, date |
| `items.*.notes` | nullable, string, max:500 |
| `items.*.purchase_order_item_id` | required, integer, exists:purchase_order_items,id |
| `items.*.qty_received` | required, integer, min:1 |
| `notes` | nullable, string, max:1000 |
| `purchase_order_id` | required, integer, exists:purchase_orders,id |

Contoh body (JSON):

```json
{
    "items": [
        {
            "batch_number": null,
            "expiry_date": null,
            "notes": null,
            "purchase_order_item_id": "{{purchase_order_item}}",
            "qty_received": 1
        }
    ],
    "notes": null,
    "purchase_order_id": "{{purchase_order}}"
}
```

## GET /dashboard/goods-receivings

Daftar Goods Receivings

- **URL:** `{tenant_url}/dashboard/goods-receivings`
- **Route:** `goods-receivings.index` · `GoodsReceivingController@index`
- **Akses:** login tenant (sesi) · permission `goods-receivings-access` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/goods-receivings/create

Form tambah Goods Receivings

- **URL:** `{tenant_url}/dashboard/goods-receivings/create`
- **Route:** `goods-receivings.create` · `GoodsReceivingController@create`
- **Akses:** login tenant (sesi) · permission `goods-receivings-create` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/goods-receivings/{goodsReceiving}

Detail Goods Receivings

- **URL:** `{tenant_url}/dashboard/goods-receivings/{goodsReceiving}`
- **Route:** `goods-receivings.show` · `GoodsReceivingController@show`
- **Akses:** login tenant (sesi) · permission `goods-receivings-access` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `goodsReceiving`

## POST /dashboard/payables

Simpan Payables baru

- **URL:** `{tenant_url}/dashboard/payables`
- **Route:** `payables.store` · `PayableController@store`
- **Akses:** login tenant (sesi) · permission `payables-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `StorePayableRequest`

| Field | Aturan |
|---|---|
| `document_number` | nullable, string, max:100 |
| `due_date` | nullable, date |
| `note` | nullable, string |
| `supplier_id` | nullable, integer, exists:suppliers,id |
| `total` | required, numeric, min:1 |

Contoh body (JSON):

```json
{
    "document_number": null,
    "due_date": null,
    "note": null,
    "supplier_id": null,
    "total": 1000
}
```

## GET /dashboard/payables

Daftar Payables

- **URL:** `{tenant_url}/dashboard/payables`
- **Route:** `payables.index` · `PayableController@index`
- **Akses:** login tenant (sesi) · permission `payables-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/payables/supplier-statement

Supplier Statement

- **URL:** `{tenant_url}/dashboard/payables/supplier-statement`
- **Route:** `payables.supplier-statement` · `PayableController@supplierStatement`
- **Akses:** login tenant (sesi) · permission `payables-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `supplier_id` | required, exists:suppliers,id |

Contoh query:

```
?supplier_id=%7B%7Bsupplier%7D%7D
```

## GET /dashboard/payables/{payable}

Detail Payables

- **URL:** `{tenant_url}/dashboard/payables/{payable}`
- **Route:** `payables.show` · `PayableController@show`
- **Akses:** login tenant (sesi) · permission `payables-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `payable`

## POST /dashboard/payables/{payable}/pay

Pay

- **URL:** `{tenant_url}/dashboard/payables/{payable}/pay`
- **Route:** `payables.pay` · `PayableController@pay`
- **Akses:** login tenant (sesi) · permission `payables-pay` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `payable`
- **Validasi:** `PayPayableRequest`

| Field | Aturan |
|---|---|
| `amount` | required, numeric, min:1 |
| `bank_account_id` | nullable, integer, exists:bank_accounts,id |
| `method` | required, string, max:30 |
| `note` | nullable, string, max:500 |
| `paid_at` | required, date |

Contoh body (JSON):

```json
{
    "amount": 1000,
    "bank_account_id": null,
    "method": "contoh",
    "note": null,
    "paid_at": "2027-06-30"
}
```

## POST /dashboard/purchase-orders

Simpan Purchase Orders baru

- **URL:** `{tenant_url}/dashboard/purchase-orders`
- **Route:** `purchase-orders.store` · `PurchaseOrderController@store`
- **Akses:** login tenant (sesi) · permission `purchase-orders-create` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `StorePurchaseOrderRequest`

| Field | Aturan |
|---|---|
| `document_number` | nullable, string, max:100, unique:purchase_orders,document_number |
| `items` | required, array, min:1 |
| `items.*.product_id` | required, integer, exists:products,id |
| `items.*.qty_ordered` | required, integer, min:1 |
| `items.*.unit_price` | required, numeric, min:0 |
| `notes` | nullable, string, max:1000 |
| `supplier_id` | nullable, integer, exists:suppliers,id |

Contoh body (JSON):

```json
{
    "document_number": null,
    "items": [
        {
            "product_id": "{{product}}",
            "qty_ordered": 1,
            "unit_price": 1000
        }
    ],
    "notes": null,
    "supplier_id": null
}
```

## GET /dashboard/purchase-orders

Daftar Purchase Orders

- **URL:** `{tenant_url}/dashboard/purchase-orders`
- **Route:** `purchase-orders.index` · `PurchaseOrderController@index`
- **Akses:** login tenant (sesi) · permission `purchase-orders-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/purchase-orders/create

Form tambah Purchase Orders

- **URL:** `{tenant_url}/dashboard/purchase-orders/create`
- **Route:** `purchase-orders.create` · `PurchaseOrderController@create`
- **Akses:** login tenant (sesi) · permission `purchase-orders-create` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/purchase-orders/{purchaseOrder}

Detail Purchase Orders

- **URL:** `{tenant_url}/dashboard/purchase-orders/{purchaseOrder}`
- **Route:** `purchase-orders.show` · `PurchaseOrderController@show`
- **Akses:** login tenant (sesi) · permission `purchase-orders-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `purchaseOrder`

## POST /dashboard/purchase-orders/{purchaseOrder}/cancel

Cancel

- **URL:** `{tenant_url}/dashboard/purchase-orders/{purchaseOrder}/cancel`
- **Route:** `purchase-orders.cancel` · `PurchaseOrderController@cancel`
- **Akses:** login tenant (sesi) · permission `purchase-orders-update` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `purchaseOrder`

## POST /dashboard/purchase-orders/{purchaseOrder}/place

Place Order

- **URL:** `{tenant_url}/dashboard/purchase-orders/{purchaseOrder}/place`
- **Route:** `purchase-orders.place` · `PurchaseOrderController@placeOrder`
- **Akses:** login tenant (sesi) · permission `purchase-orders-update` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `purchaseOrder`

## POST /dashboard/supplier-returns

Simpan Supplier Returns baru

- **URL:** `{tenant_url}/dashboard/supplier-returns`
- **Route:** `supplier-returns.store` · `SupplierReturnController@store`
- **Akses:** login tenant (sesi) · permission `supplier-returns-create` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `StoreSupplierReturnRequest`

| Field | Aturan |
|---|---|
| `goods_receiving_id` | nullable, integer |
| `items` | required, array, min:1 |
| `items.*.notes` | nullable, string, max:500 |
| `items.*.product_id` | required, integer, exists:products,id |
| `items.*.qty_returned` | required, integer, min:1 |
| `items.*.reason` | nullable, string, max:100 |
| `items.*.unit_price` | nullable, numeric, min:0 |
| `notes` | nullable, string, max:1000 |
| `payable_id` | nullable, integer, exists:payables,id |
| `supplier_id` | nullable, integer, exists:suppliers,id |

Contoh body (JSON):

```json
{
    "goods_receiving_id": null,
    "items": [
        {
            "notes": null,
            "product_id": "{{product}}",
            "qty_returned": 1,
            "reason": null,
            "unit_price": null
        }
    ],
    "notes": null,
    "payable_id": null,
    "supplier_id": null
}
```

## GET /dashboard/supplier-returns

Daftar Supplier Returns

- **URL:** `{tenant_url}/dashboard/supplier-returns`
- **Route:** `supplier-returns.index` · `SupplierReturnController@index`
- **Akses:** login tenant (sesi) · permission `supplier-returns-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/supplier-returns/create

Form tambah Supplier Returns

- **URL:** `{tenant_url}/dashboard/supplier-returns/create`
- **Route:** `supplier-returns.create` · `SupplierReturnController@create`
- **Akses:** login tenant (sesi) · permission `supplier-returns-create` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/supplier-returns/{supplierReturn}

Detail Supplier Returns

- **URL:** `{tenant_url}/dashboard/supplier-returns/{supplierReturn}`
- **Route:** `supplier-returns.show` · `SupplierReturnController@show`
- **Akses:** login tenant (sesi) · permission `supplier-returns-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `supplierReturn`

## POST /dashboard/supplier-returns/{supplierReturn}/cancel

Cancel

- **URL:** `{tenant_url}/dashboard/supplier-returns/{supplierReturn}/cancel`
- **Route:** `supplier-returns.cancel` · `SupplierReturnController@cancel`
- **Akses:** login tenant (sesi) · permission `supplier-returns-update` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `supplierReturn`

## POST /dashboard/supplier-returns/{supplierReturn}/complete

Complete

- **URL:** `{tenant_url}/dashboard/supplier-returns/{supplierReturn}/complete`
- **Route:** `supplier-returns.complete` · `SupplierReturnController@complete`
- **Akses:** login tenant (sesi) · permission `supplier-returns-update` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `supplierReturn`

## POST /dashboard/suppliers

Simpan Suppliers baru

- **URL:** `{tenant_url}/dashboard/suppliers`
- **Route:** `suppliers.store` · `SupplierController@store`
- **Akses:** login tenant (sesi) · permission `suppliers-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `SupplierRequest`

| Field | Aturan |
|---|---|
| `address` | nullable, string |
| `email` | nullable, email, max:150 |
| `name` | required, string, max:150 |
| `phone` | nullable, string, max:50 |

Contoh body (JSON):

```json
{
    "address": null,
    "email": null,
    "name": "Contoh Name",
    "phone": null
}
```

## GET /dashboard/suppliers

Daftar Suppliers

- **URL:** `{tenant_url}/dashboard/suppliers`
- **Route:** `suppliers.index` · `SupplierController@index`
- **Akses:** login tenant (sesi) · permission `suppliers-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## PUT /dashboard/suppliers/{supplier}

Ubah Suppliers

- **URL:** `{tenant_url}/dashboard/suppliers/{supplier}`
- **Route:** `suppliers.update` · `SupplierController@update`
- **Akses:** login tenant (sesi) · permission `suppliers-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `supplier`
- **Validasi:** `SupplierRequest`

| Field | Aturan |
|---|---|
| `address` | nullable, string |
| `email` | nullable, email, max:150 |
| `name` | required, string, max:150 |
| `phone` | nullable, string, max:50 |

Contoh body (JSON):

```json
{
    "address": null,
    "email": null,
    "name": "Contoh Name",
    "phone": null
}
```

## DELETE /dashboard/suppliers/{supplier}

Hapus Suppliers

- **URL:** `{tenant_url}/dashboard/suppliers/{supplier}`
- **Route:** `suppliers.destroy` · `SupplierController@destroy`
- **Akses:** login tenant (sesi) · permission `suppliers-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `supplier`
