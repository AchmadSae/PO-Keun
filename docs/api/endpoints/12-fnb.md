# F&B: dapur, reservasi, modifier dan QR order

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

Layar dapur, reservasi meja, grup modifier, halaman publik QR order, status pesanan dan layar antrean. Endpoint `/api/qr/*` publik (UUID QR/sesi adalah aksesnya).

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| GET | `/api/order-status/{token}` | Order status and, once paid, receipt data (P4-03): looked up only by the opaque `public_receipt_token`, so a transaction cannot be reached by guessing its id or invoice | publik · capability `fnb.qr_order.checkout` · throttle:60,1 |
| GET | `/api/qr/{qr_uuid}` | Buka sesi meja dari QR | publik · capability `fnb.qr_order.checkout` · throttle:60,1 |
| POST | `/api/qr/{session}/checkout` | Checkout a QR order. The total is computed on the server from the ordered items (P3-04); a client-supplied `grand_total` is not part of the contract and is ignored | publik · capability `fnb.qr_order.checkout` · throttle:60,1 |
| GET | `/api/qr/{session}/menu` | The public menu for a table session (P4-01): products available at the table's outlet, with that outlet's price and stock, grouped by category | publik · capability `fnb.qr_order.checkout` · throttle:60,1 |
| GET | `/api/queue-display/{display_token}` | Polled by the display screen every few seconds. */ | publik · capability `fnb.queue.manage` · throttle:60,1 |
| GET | `/dashboard/kitchen` | Daftar Kitchen | login tenant (sesi) · permission `kitchen-access` · capability `fnb.kitchen.manage` |
| GET | `/dashboard/kitchen/data` | Polled every few seconds by the kitchen screen (P4-05); no sockets. */ | login tenant (sesi) · permission `kitchen-access` · capability `fnb.kitchen.manage` |
| PATCH | `/dashboard/kitchen/{fnbOrderQueue}/status` | Update Status | login tenant (sesi) · permission `kitchen-access` · capability `fnb.kitchen.manage` |
| POST | `/dashboard/modifier-groups` | Simpan Modifier Groups baru | login tenant (sesi) · permission `modifiers-create` · capability `fnb.modifier.manage` |
| GET | `/dashboard/modifier-groups` | Daftar Modifier Groups | login tenant (sesi) · permission `modifiers-access` · capability `fnb.modifier.manage` |
| GET | `/dashboard/modifier-groups/create` | Form tambah Modifier Groups | login tenant (sesi) · permission `modifiers-create` · capability `fnb.modifier.manage` |
| PUT/PATCH | `/dashboard/modifier-groups/{modifier_group}` | Ubah Modifier Groups | login tenant (sesi) · permission `modifiers-update` · capability `fnb.modifier.manage` |
| DELETE | `/dashboard/modifier-groups/{modifier_group}` | Hapus Modifier Groups | login tenant (sesi) · permission `modifiers-delete` · capability `fnb.modifier.manage` |
| GET | `/dashboard/modifier-groups/{modifier_group}/edit` | Form ubah Modifier Groups | login tenant (sesi) · permission `modifiers-update` · capability `fnb.modifier.manage` |
| POST | `/dashboard/reservations` | Simpan Reservations baru | login tenant (sesi) · permission `reservations-access` · permission `reservations-create` · capability `fnb.reservation.manage` |
| GET | `/dashboard/reservations` | Daftar Reservations | login tenant (sesi) · permission `reservations-access` · capability `fnb.reservation.manage` |
| PATCH | `/dashboard/reservations/{fnbReservation}/status` | Update Status | login tenant (sesi) · permission `reservations-access` · permission `reservations-update` · capability `fnb.reservation.manage` |
| GET | `/order-status/{token}` | The public order-status/receipt page shell (no login). The page itself polls the status API below; an unknown token answers there | publik |
| GET | `/order/{qr_uuid}` | The public QR menu page shell (no login). The page itself fetches the session and menu through the API below; an unknown or disallowed table answers there | publik |
| GET | `/queue-display/{display_token}` | The public queue-display page shell (no login), identified by its opaque token. */ | publik |

## GET /api/order-status/{token}

Order status and, once paid, receipt data (P4-03): looked up only by the opaque `public_receipt_token`, so a transaction cannot be reached by guessing its id or invoice

- **URL:** `{tenant_url}/api/order-status/{token}`
- **Route:** `api.order.status` · `PublicOrderController@status`
- **Akses:** publik · capability `fnb.qr_order.checkout` · throttle:60,1
- **Respon:** JSON
- **Parameter path:** `token`

## GET /api/qr/{qr_uuid}

Buka sesi meja dari QR

- **URL:** `{tenant_url}/api/qr/{qr_uuid}`
- **Route:** `api.qr.open` · `QrOrderController@open`
- **Akses:** publik · capability `fnb.qr_order.checkout` · throttle:60,1
- **Respon:** JSON
- **Parameter path:** `qr_uuid`

`qr_uuid` dari data meja (`fnb_tables.qr_uuid`). Script menyimpan `session` (UUID sesi) untuk menu dan checkout.

## POST /api/qr/{session}/checkout

Checkout a QR order. The total is computed on the server from the ordered items (P3-04); a client-supplied `grand_total` is not part of the contract and is ignored

- **URL:** `{tenant_url}/api/qr/{session}/checkout`
- **Route:** `api.qr.checkout` · `QrOrderController@checkout`
- **Akses:** publik · capability `fnb.qr_order.checkout` · throttle:60,1
- **Respon:** JSON
- **Parameter path:** `session`

`payment_method`: `cash`, atau `midtrans`/`xendit` bila aktif. `pickup_at` opsional (pre-order, waktu tenant). Script menyimpan `invoice`, `gross_amount` dan `token` (status pesanan).

| Field | Aturan |
|---|---|
| `customer_id` | nullable, integer, exists:customers,id |
| `items` | required, array, min:1, max:100 |
| `items.*.modifier_ids` | nullable, array |
| `items.*.modifier_ids.*` | integer, exists:modifiers,id |
| `items.*.product_id` | required, integer, exists:products,id |
| `items.*.qty` | required, integer, min:1, max:999 |
| `payment_method` | required, string, max:50 |
| `pickup_at` | nullable, date, after:now |

Contoh body (JSON):

```json
{
    "items": [
        {
            "product_id": "{{product}}",
            "qty": 1,
            "modifier_ids": []
        }
    ],
    "customer_id": null,
    "payment_method": "cash",
    "pickup_at": null
}
```

## GET /api/qr/{session}/menu

The public menu for a table session (P4-01): products available at the table's outlet, with that outlet's price and stock, grouped by category

- **URL:** `{tenant_url}/api/qr/{session}/menu`
- **Route:** `api.qr.menu` · `QrOrderController@menu`
- **Akses:** publik · capability `fnb.qr_order.checkout` · throttle:60,1
- **Respon:** JSON
- **Parameter path:** `session`

## GET /api/queue-display/{display_token}

Polled by the display screen every few seconds. */

- **URL:** `{tenant_url}/api/queue-display/{display_token}`
- **Route:** `api.queue.display` · `QueueDisplayController@data`
- **Akses:** publik · capability `fnb.queue.manage` · throttle:60,1
- **Respon:** JSON
- **Parameter path:** `display_token`

## GET /dashboard/kitchen

Daftar Kitchen

- **URL:** `{tenant_url}/dashboard/kitchen`
- **Route:** `kitchen.index` · `KitchenController@index`
- **Akses:** login tenant (sesi) · permission `kitchen-access` · capability `fnb.kitchen.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/kitchen/data

Polled every few seconds by the kitchen screen (P4-05); no sockets. */

- **URL:** `{tenant_url}/dashboard/kitchen/data`
- **Route:** `kitchen.data` · `KitchenController@data`
- **Akses:** login tenant (sesi) · permission `kitchen-access` · capability `fnb.kitchen.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

## PATCH /dashboard/kitchen/{fnbOrderQueue}/status

Update Status

- **URL:** `{tenant_url}/dashboard/kitchen/{fnbOrderQueue}/status`
- **Route:** `kitchen.status.update` · `KitchenController@updateStatus`
- **Akses:** login tenant (sesi) · permission `kitchen-access` · capability `fnb.kitchen.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Parameter path:** `fnbOrderQueue`

| Field | Aturan |
|---|---|
| `status` | required, in:queued,preparing,ready,served,cancelled |

Contoh body (JSON):

```json
{
    "status": "queued"
}
```

## POST /dashboard/modifier-groups

Simpan Modifier Groups baru

- **URL:** `{tenant_url}/dashboard/modifier-groups`
- **Route:** `modifier-groups.store` · `ModifierGroupController@store`
- **Akses:** login tenant (sesi) · permission `modifiers-create` · capability `fnb.modifier.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `ModifierGroupRequest`

| Field | Aturan |
|---|---|
| `is_required` | nullable, boolean |
| `max_select` | required, integer, min:1, gte:min_select |
| `min_select` | required, integer, min:0 |
| `modifiers` | required, array, min:1 |
| `modifiers.*.is_active` | nullable, boolean |
| `modifiers.*.name` | required, string, max:255 |
| `modifiers.*.price_delta` | required, integer, between:-100000000,100000000 |
| `name` | required, string, max:255 |
| `product_ids` | nullable, array |
| `product_ids.*` | integer, exists:products,id |

Contoh body (JSON):

```json
{
    "is_required": null,
    "max_select": 1,
    "min_select": 1,
    "modifiers": [
        {
            "is_active": null,
            "name": "Contoh Name",
            "price_delta": 1
        }
    ],
    "name": "Contoh Name",
    "product_ids": [
        "{{product}}"
    ]
}
```

## GET /dashboard/modifier-groups

Daftar Modifier Groups

- **URL:** `{tenant_url}/dashboard/modifier-groups`
- **Route:** `modifier-groups.index` · `ModifierGroupController@index`
- **Akses:** login tenant (sesi) · permission `modifiers-access` · capability `fnb.modifier.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/modifier-groups/create

Form tambah Modifier Groups

- **URL:** `{tenant_url}/dashboard/modifier-groups/create`
- **Route:** `modifier-groups.create` · `ModifierGroupController@create`
- **Akses:** login tenant (sesi) · permission `modifiers-create` · capability `fnb.modifier.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## PUT|PATCH /dashboard/modifier-groups/{modifier_group}

Ubah Modifier Groups

- **URL:** `{tenant_url}/dashboard/modifier-groups/{modifier_group}`
- **Route:** `modifier-groups.update` · `ModifierGroupController@update`
- **Akses:** login tenant (sesi) · permission `modifiers-update` · capability `fnb.modifier.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `modifier_group`
- **Validasi:** `ModifierGroupRequest`

| Field | Aturan |
|---|---|
| `is_required` | nullable, boolean |
| `max_select` | required, integer, min:1, gte:min_select |
| `min_select` | required, integer, min:0 |
| `modifiers` | required, array, min:1 |
| `modifiers.*.is_active` | nullable, boolean |
| `modifiers.*.name` | required, string, max:255 |
| `modifiers.*.price_delta` | required, integer, between:-100000000,100000000 |
| `name` | required, string, max:255 |
| `product_ids` | nullable, array |
| `product_ids.*` | integer, exists:products,id |

Contoh body (JSON):

```json
{
    "is_required": null,
    "max_select": 1,
    "min_select": 1,
    "modifiers": [
        {
            "is_active": null,
            "name": "Contoh Name",
            "price_delta": 1
        }
    ],
    "name": "Contoh Name",
    "product_ids": [
        "{{product}}"
    ]
}
```

## DELETE /dashboard/modifier-groups/{modifier_group}

Hapus Modifier Groups

- **URL:** `{tenant_url}/dashboard/modifier-groups/{modifier_group}`
- **Route:** `modifier-groups.destroy` · `ModifierGroupController@destroy`
- **Akses:** login tenant (sesi) · permission `modifiers-delete` · capability `fnb.modifier.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `modifier_group`

## GET /dashboard/modifier-groups/{modifier_group}/edit

Form ubah Modifier Groups

- **URL:** `{tenant_url}/dashboard/modifier-groups/{modifier_group}/edit`
- **Route:** `modifier-groups.edit` · `ModifierGroupController@edit`
- **Akses:** login tenant (sesi) · permission `modifiers-update` · capability `fnb.modifier.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `modifier_group`

## POST /dashboard/reservations

Simpan Reservations baru

- **URL:** `{tenant_url}/dashboard/reservations`
- **Route:** `reservations.store` · `ReservationController@store`
- **Akses:** login tenant (sesi) · permission `reservations-access` · permission `reservations-create` · capability `fnb.reservation.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`

| Field | Aturan |
|---|---|
| `customer_name` | required, string, max:255 |
| `party_size` | required, integer, min:1 |
| `phone` | required, string, max:30 |
| `reserved_at` | required, date, after:now |
| `table_id` | required, integer |

Contoh body (JSON):

```json
{
    "customer_name": "Contoh Customer Name",
    "party_size": 1,
    "phone": "081234567890",
    "reserved_at": "2027-06-30",
    "table_id": 1
}
```

## GET /dashboard/reservations

Daftar Reservations

- **URL:** `{tenant_url}/dashboard/reservations`
- **Route:** `reservations.index` · `ReservationController@index`
- **Akses:** login tenant (sesi) · permission `reservations-access` · capability `fnb.reservation.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## PATCH /dashboard/reservations/{fnbReservation}/status

Update Status

- **URL:** `{tenant_url}/dashboard/reservations/{fnbReservation}/status`
- **Route:** `reservations.status.update` · `ReservationController@updateStatus`
- **Akses:** login tenant (sesi) · permission `reservations-access` · permission `reservations-update` · capability `fnb.reservation.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `fnbReservation`

| Field | Aturan |
|---|---|
| `status` | required, in:booked,seated,cancelled,no_show |

Contoh body (JSON):

```json
{
    "status": "booked"
}
```

## GET /order-status/{token}

The public order-status/receipt page shell (no login). The page itself polls the status API below; an unknown token answers there

- **URL:** `{tenant_url}/order-status/{token}`
- **Route:** `fnb.order.status` · `PublicOrderController@page`
- **Akses:** publik
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `token`

## GET /order/{qr_uuid}

The public QR menu page shell (no login). The page itself fetches the session and menu through the API below; an unknown or disallowed table answers there

- **URL:** `{tenant_url}/order/{qr_uuid}`
- **Route:** `fnb.qr.page` · `QrOrderController@page`
- **Akses:** publik
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `qr_uuid`

## GET /queue-display/{display_token}

The public queue-display page shell (no login), identified by its opaque token. */

- **URL:** `{tenant_url}/queue-display/{display_token}`
- **Route:** `fnb.queue.display` · `QueueDisplayController@page`
- **Akses:** publik
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `display_token`
