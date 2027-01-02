# POS dan transaksi

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

Keranjang, hold/resume, checkout, riwayat transaksi, konfirmasi pembayaran dan dokumen transaksi. Aksi transaksi butuh shift kasir terbuka (`/dashboard/cashier-shifts`).

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| GET | `/dashboard/documents/transactions/{invoice}/pdf/invoice` | Invoice | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| GET | `/dashboard/documents/transactions/{invoice}/pdf/receipt/{size?}` | Receipt | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| GET | `/dashboard/documents/transactions/{invoice}/pdf/shipping` | Shipping | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| GET | `/dashboard/transactions` | Daftar Transactions | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| POST | `/dashboard/transactions/addToCart` | Add To Cart | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| GET | `/dashboard/transactions/held` | Get all held carts for current user | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| GET | `/dashboard/transactions/history` | Display transaction history | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| POST | `/dashboard/transactions/history/{transaction}/sales-return` | Simpan Sales Returns baru | login tenant (sesi) · permission `sales-returns-create` · capability `core.pos.checkout` · capability `core.returns.manage` |
| GET | `/dashboard/transactions/history/{transaction}/sales-return/create` | Form tambah Sales Returns | login tenant (sesi) · permission `sales-returns-create` · capability `core.pos.checkout` · capability `core.returns.manage` |
| POST | `/dashboard/transactions/hold` | Hold current cart items for later | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| POST | `/dashboard/transactions/pricing-preview` | Preview Pricing | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| POST | `/dashboard/transactions/searchProduct` | Cari produk dengan barcode (atau SKU/varian bila capability `retail.barcode.scan`) | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| POST | `/dashboard/transactions/store` | Checkout POS dari keranjang kasir yang login | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| DELETE | `/dashboard/transactions/{cart_id}/destroyCart` | Destroy Cart | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| PATCH | `/dashboard/transactions/{cart_id}/updateCart` | Update cart item quantity | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| DELETE | `/dashboard/transactions/{holdId}/clearHold` | Delete a held cart | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| POST | `/dashboard/transactions/{holdId}/resume` | Resume a held cart | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| GET | `/dashboard/transactions/{invoice}/print` | Print | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| PATCH | `/dashboard/transactions/{transaction}/confirm-payment` | Confirm payment for bank transfer transactions | login tenant (sesi) · permission `transactions-confirm-payment` · capability `core.pos.checkout` · konfirmasi password terbaru |
| POST | `/dashboard/transactions/{transaction}/share-campaign` | Share Transaction | login tenant (sesi) · permission `crm-campaigns-create` · capability `core.pos.checkout` |
| GET | `/share/transactions/{invoice}` | Public version of invoice (no auth needed) | publik |

## GET /dashboard/documents/transactions/{invoice}/pdf/invoice

Invoice

- **URL:** `{tenant_url}/dashboard/documents/transactions/{invoice}/pdf/invoice`
- **Route:** `pdf.transactions.invoice` · `DocumentController@invoice`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** file (PDF/unduhan)
- **Parameter path:** `invoice`

## GET /dashboard/documents/transactions/{invoice}/pdf/receipt/{size?}

Receipt

- **URL:** `{tenant_url}/dashboard/documents/transactions/{invoice}/pdf/receipt/{size?}`
- **Route:** `pdf.transactions.receipt` · `DocumentController@receipt`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** file (PDF/unduhan)
- **Parameter path:** `invoice`, `size` (opsional)

## GET /dashboard/documents/transactions/{invoice}/pdf/shipping

Shipping

- **URL:** `{tenant_url}/dashboard/documents/transactions/{invoice}/pdf/shipping`
- **Route:** `pdf.transactions.shipping` · `DocumentController@shipping`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** file (PDF/unduhan)
- **Parameter path:** `invoice`

## GET /dashboard/transactions

Daftar Transactions

- **URL:** `{tenant_url}/dashboard/transactions`
- **Route:** `transactions.index` · `TransactionController@index`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## POST /dashboard/transactions/addToCart

Add To Cart

- **URL:** `{tenant_url}/dashboard/transactions/addToCart`
- **Route:** `transactions.addToCart` · `TransactionController@addToCart`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `AddCartItemRequest`

| Field | Aturan |
|---|---|
| `modifier_ids` | nullable, array, max:50 |
| `modifier_ids.*` | integer |
| `note` | nullable, string, max:200 |
| `product_id` | required, integer |
| `product_unit_id` | nullable, integer |
| `product_variant_id` | nullable, integer |
| `qty` | required, integer, min:1 |

Contoh body (JSON):

```json
{
    "modifier_ids": [
        1
    ],
    "note": null,
    "product_id": 1,
    "product_unit_id": null,
    "product_variant_id": null,
    "qty": 1
}
```

## GET /dashboard/transactions/held

Get all held carts for current user

- **URL:** `{tenant_url}/dashboard/transactions/held`
- **Route:** `transactions.held` · `TransactionController@getHeldCarts`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** JSON

## GET /dashboard/transactions/history

Display transaction history

- **URL:** `{tenant_url}/dashboard/transactions/history`
- **Route:** `transactions.history` · `TransactionController@history`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## POST /dashboard/transactions/history/{transaction}/sales-return

Simpan Sales Returns baru

- **URL:** `{tenant_url}/dashboard/transactions/history/{transaction}/sales-return`
- **Route:** `sales-returns.store` · `SalesReturnController@store`
- **Akses:** login tenant (sesi) · permission `sales-returns-create` · capability `core.pos.checkout` · capability `core.returns.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `transaction`
- **Validasi:** `StoreSalesReturnRequest`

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

## GET /dashboard/transactions/history/{transaction}/sales-return/create

Form tambah Sales Returns

- **URL:** `{tenant_url}/dashboard/transactions/history/{transaction}/sales-return/create`
- **Route:** `sales-returns.create` · `SalesReturnController@create`
- **Akses:** login tenant (sesi) · permission `sales-returns-create` · capability `core.pos.checkout` · capability `core.returns.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `transaction`

## POST /dashboard/transactions/hold

Hold current cart items for later

- **URL:** `{tenant_url}/dashboard/transactions/hold`
- **Route:** `transactions.hold` · `TransactionController@holdCart`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`

| Field | Aturan |
|---|---|
| `label` | nullable, string, max:50 |

Contoh body (JSON):

```json
{
    "label": null
}
```

## POST /dashboard/transactions/pricing-preview

Preview Pricing

- **URL:** `{tenant_url}/dashboard/transactions/pricing-preview`
- **Route:** `transactions.pricing-preview` · `TransactionController@previewPricing`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** JSON
- **Validasi:** `PricingPreviewRequest`

| Field | Aturan |
|---|---|
| `customer_id` | nullable, integer, exists:customers,id |
| `customer_voucher_id` | nullable, integer, exists:customer_vouchers,id |
| `discount` | nullable, integer, min:0 |
| `redeem_points` | nullable, integer, min:0 |
| `shipping_cost` | nullable, integer, min:0 |

Contoh body (JSON):

```json
{
    "customer_id": null,
    "customer_voucher_id": null,
    "discount": null,
    "redeem_points": null,
    "shipping_cost": null
}
```

## POST /dashboard/transactions/searchProduct

Cari produk dengan barcode (atau SKU/varian bila capability `retail.barcode.scan`)

- **URL:** `{tenant_url}/dashboard/transactions/searchProduct`
- **Route:** `transactions.searchProduct` · `TransactionController@searchProduct`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** JSON

Tanpa validasi request: `barcode` kosong atau tidak dikenal menjawab `success: false`. Respon JSON `{success, data}`; harga dan stok dari outlet aktif.

Contoh body (JSON):

```json
{
    "barcode": "{{barcode}}"
}
```

## POST /dashboard/transactions/store

Checkout POS dari keranjang kasir yang login

- **URL:** `{tenant_url}/dashboard/transactions/store`
- **Route:** `transactions.store` · `TransactionController@store`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `CheckoutRequest`

Bentuk input divalidasi `CheckoutRequest`; aturan bisnis di `CheckoutService`. Keranjang kosong 422. Tunai: `cash` harus ≥ total setelah diskon, voucher, dan poin, bila kurang 422 pada field `cash` tanpa menulis apa pun. `payment_gateway`: kosong = tunai, atau `midtrans`/`xendit`/`bank_transfer` yang aktif di pengaturan pembayaran (bila belum siap: redirect dengan error). `pay_later: true` butuh `customer_id` dan `due_date` (nota piutang). Berhasil: 302 ke `/dashboard/transactions/{invoice}/print`; script menyimpan `invoice`.

| Field | Aturan |
|---|---|
| `bank_account_id` | nullable, integer, exists:bank_accounts,id |
| `cash` | nullable, integer, min:0 |
| `customer_id` | required_if_accepted:pay_later, nullable, integer, exists:customers,id |
| `customer_voucher_id` | nullable, integer, exists:customer_vouchers,id |
| `discount` | nullable, integer, min:0 |
| `due_date` | nullable, date |
| `pay_later` | nullable, boolean |
| `payment_gateway` | nullable, string, in:midtrans,xendit,bank_transfer |
| `redeem_points` | nullable, integer, min:0 |
| `shipping_cost` | nullable, integer, min:0 |

Contoh body (JSON):

```json
{
    "cash": 100000,
    "pay_later": false,
    "payment_gateway": null,
    "bank_account_id": null,
    "customer_id": null,
    "customer_voucher_id": null,
    "discount": 0,
    "shipping_cost": 0,
    "redeem_points": 0,
    "due_date": null
}
```

## DELETE /dashboard/transactions/{cart_id}/destroyCart

Destroy Cart

- **URL:** `{tenant_url}/dashboard/transactions/{cart_id}/destroyCart`
- **Route:** `transactions.destroyCart` · `TransactionController@destroyCart`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `cart_id`

## PATCH /dashboard/transactions/{cart_id}/updateCart

Update cart item quantity

- **URL:** `{tenant_url}/dashboard/transactions/{cart_id}/updateCart`
- **Route:** `transactions.updateCart` · `TransactionController@updateCart`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `cart_id`

| Field | Aturan |
|---|---|
| `qty` | required, integer, min:1 |

Contoh body (JSON):

```json
{
    "qty": 1
}
```

## DELETE /dashboard/transactions/{holdId}/clearHold

Delete a held cart

- **URL:** `{tenant_url}/dashboard/transactions/{holdId}/clearHold`
- **Route:** `transactions.clearHold` · `TransactionController@clearHold`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** JSON
- **Parameter path:** `holdId`

## POST /dashboard/transactions/{holdId}/resume

Resume a held cart

- **URL:** `{tenant_url}/dashboard/transactions/{holdId}/resume`
- **Route:** `transactions.resume` · `TransactionController@resumeCart`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `holdId`

## GET /dashboard/transactions/{invoice}/print

Print

- **URL:** `{tenant_url}/dashboard/transactions/{invoice}/print`
- **Route:** `transactions.print` · `TransactionController@print`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `invoice`

## PATCH /dashboard/transactions/{transaction}/confirm-payment

Confirm payment for bank transfer transactions

- **URL:** `{tenant_url}/dashboard/transactions/{transaction}/confirm-payment`
- **Route:** `transactions.confirm-payment` · `TransactionController@confirmPayment`
- **Akses:** login tenant (sesi) · permission `transactions-confirm-payment` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `transaction`

## POST /dashboard/transactions/{transaction}/share-campaign

Share Transaction

- **URL:** `{tenant_url}/dashboard/transactions/{transaction}/share-campaign`
- **Route:** `transactions.share-campaign` · `CrmCampaignController@shareTransaction`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-create` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `transaction`

## GET /share/transactions/{invoice}

Public version of invoice (no auth needed)

- **URL:** `{tenant_url}/share/transactions/{invoice}`
- **Route:** `transactions.public` · `DocumentController@publicInvoice`
- **Akses:** publik
- **Respon:** lihat controller
- **Parameter path:** `invoice`
