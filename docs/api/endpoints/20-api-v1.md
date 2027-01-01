# API v1 (FE terpisah)

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

API JSON untuk FE di repo PO-keun-FE (ADR-0008): sesi dan CSRF, tanpa redirect, error berbentuk `{message, code, errors?}`. Kirim `GET /api/v1/auth/form` dulu untuk cookie `XSRF-TOKEN` dan token bot guard, lalu `POST /api/v1/auth/login`.

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| POST | `/api/v1/auth/confirm-password` | Konfirmasi password sebelum aksi sensitif */ | login tenant (sesi) |
| POST | `/api/v1/auth/forgot-password` | Minta link reset password; jawabannya sama untuk email yang tidak punya akun */ | publik · throttle:forgot-password · bot guard |
| GET | `/api/v1/auth/form` | Data awal form masuk dan lupa password (cookie XSRF-TOKEN dan bot guard) */ | publik |
| POST | `/api/v1/auth/login` | Masuk */ | publik · bot guard |
| POST | `/api/v1/auth/logout` | Keluar */ | login tenant (sesi) |
| PUT | `/api/v1/auth/password` | Ganti password sendiri, termasuk password sekali pakai */ | login tenant (sesi) |
| POST | `/api/v1/auth/reset-password` | Buat password baru dengan token dari email */ | publik · throttle:forgot-password |
| GET | `/api/v1/cart` | Isi keranjang dan totalnya */ | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| POST | `/api/v1/cart/items` | Tambah barang ke keranjang */ | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| PATCH | `/api/v1/cart/items/{cartItem}` | Ubah jumlah satu item */ | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| DELETE | `/api/v1/cart/items/{cartItem}` | Hapus satu item */ | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| POST | `/api/v1/cart/preview` | Pratinjau harga: promo, voucher, poin, diskon, dan total yang harus dibayar */ | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| POST | `/api/v1/cashier-shifts` | Buka shift kasir */ | login tenant (sesi) · permission `cashier-shifts-open` · capability `core.pos.checkout` |
| GET | `/api/v1/cashier-shifts` | Daftar shift kasir */ | login tenant (sesi) · permission `cashier-shifts-access` · capability `core.pos.checkout` |
| GET | `/api/v1/cashier-shifts/{cashierShift}` | Ringkasan satu shift */ | login tenant (sesi) · permission `cashier-shifts-access` · capability `core.pos.checkout` |
| POST | `/api/v1/cashier-shifts/{cashierShift}/close` | Tutup shift sendiri, atau tutup paksa shift kasir lain */ | login tenant (sesi) · permission `cashier-shifts-close` · capability `core.pos.checkout` |
| GET | `/api/v1/documents/transactions/{invoice}/invoice` | Invoice | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| GET | `/api/v1/documents/transactions/{invoice}/receipt/{size?}` | Receipt | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| GET | `/api/v1/documents/transactions/{invoice}/shipping` | Shipping | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| POST | `/api/v1/held-carts` | Tahan keranjang aktif */ | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| GET | `/api/v1/held-carts` | Daftar pesanan yang ditahan kasir ini */ | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| DELETE | `/api/v1/held-carts/{holdId}` | Hapus pesanan yang ditahan */ | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| POST | `/api/v1/held-carts/{holdId}/resume` | Lanjutkan pesanan yang ditahan */ | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| GET | `/api/v1/me` | Pengguna, izin, capability, outlet, shift aktif, langganan dan profil toko */ | login tenant (sesi) |
| GET | `/api/v1/notifications` | Notifikasi stok habis, piutang dan hutang jatuh tempo */ | login tenant (sesi) |
| POST | `/api/v1/notifications/low-stock/read` | Tandai satu notifikasi stok sudah dibaca */ | login tenant (sesi) |
| POST | `/api/v1/notifications/low-stock/read-all` | Tandai semua notifikasi stok sudah dibaca */ | login tenant (sesi) |
| POST | `/api/v1/outlets/switch` | Ganti outlet aktif */ | login tenant (sesi) |
| GET | `/api/v1/pos/context` | Data layar kasir: kategori, metode pembayaran, rekening, dan ringkasan shift */ | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| GET | `/api/v1/pos/products` | Cari produk di outlet aktif (nama, barcode, atau SKU) */ | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| GET | `/api/v1/pos/products/lookup` | Cari satu barang dari kode yang dipindai (produk, varian, atau satuan) */ | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| PATCH | `/api/v1/profile` | Ubah profil sendiri (multipart bila mengunggah avatar) */ | login tenant (sesi) |
| GET | `/api/v1/profile` | Profil sendiri */ | login tenant (sesi) |
| GET | `/api/v1/regions/districts` | Daftar kecamatan satu kabupaten/kota */ | login tenant (sesi) |
| GET | `/api/v1/regions/provinces` | Daftar provinsi */ | login tenant (sesi) |
| GET | `/api/v1/regions/regencies` | Daftar kabupaten/kota satu provinsi */ | login tenant (sesi) |
| GET | `/api/v1/regions/villages` | Daftar desa/kelurahan satu kecamatan */ | login tenant (sesi) |
| GET | `/api/v1/sales-returns` | Daftar retur penjualan */ | login tenant (sesi) · permission `sales-returns-access` · capability `core.pos.checkout` · capability `core.returns.manage` |
| PATCH | `/api/v1/sales-returns/{salesReturn}` | Ubah draft retur */ | login tenant (sesi) · permission `sales-returns-create` · capability `core.pos.checkout` · capability `core.returns.manage` |
| GET | `/api/v1/sales-returns/{salesReturn}` | Detail retur dan transaksi asalnya */ | login tenant (sesi) · permission `sales-returns-access` · capability `core.pos.checkout` · capability `core.returns.manage` |
| POST | `/api/v1/sales-returns/{salesReturn}/complete` | Selesaikan retur: stok kembali dan uang atau kredit dicatat */ | login tenant (sesi) · permission `sales-returns-complete` · capability `core.pos.checkout` · capability `core.returns.manage` · shift kasir aktif |
| POST | `/api/v1/transactions` | Checkout keranjang aktif */ | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| GET | `/api/v1/transactions` | Riwayat transaksi kasir ini (super-admin: semua kasir) */ | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| GET | `/api/v1/transactions/{transaction}` | Detail transaksi */ | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| PATCH | `/api/v1/transactions/{transaction}/confirm-payment` | Konfirmasi pembayaran transfer bank atau QR tunai */ | login tenant (sesi) · permission `transactions-confirm-payment` · capability `core.pos.checkout` |
| GET | `/api/v1/transactions/{transaction}/exchange-products` | Cari barang pengganti untuk tukar barang (profil retail_store) */ | login tenant (sesi) · permission `sales-returns-create` · capability `core.pos.checkout` · capability `core.returns.manage` |
| POST | `/api/v1/transactions/{transaction}/sales-returns` | Buat draft retur atau tukar barang */ | login tenant (sesi) · permission `sales-returns-create` · capability `core.pos.checkout` · capability `core.returns.manage` |

## POST /api/v1/auth/confirm-password

Konfirmasi password sebelum aksi sensitif */

- **URL:** `{tenant_url}/api/v1/auth/confirm-password`
- **Route:** `api.v1.auth.confirm-password` · `AuthController@confirmPassword`
- **Akses:** login tenant (sesi)
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `password` | required, string |

Contoh body (JSON):

```json
{
    "password": "Password123!"
}
```

## POST /api/v1/auth/forgot-password

Minta link reset password; jawabannya sama untuk email yang tidak punya akun */

- **URL:** `{tenant_url}/api/v1/auth/forgot-password`
- **Route:** `api.v1.auth.forgot-password` · `AuthController@forgotPassword`
- **Akses:** publik · throttle:forgot-password · bot guard
- **Respon:** lihat controller

Jawaban sama (204) untuk email yang tidak punya akun. Butuh token bot guard.

| Field | Aturan |
|---|---|
| `email` | required, email |

Contoh body (JSON):

```json
{
    "email": "{{tenant_email}}",
    "bot_guard_token": "{{bot_guard_token}}"
}
```

## GET /api/v1/auth/form

Data awal form masuk dan lupa password (cookie XSRF-TOKEN dan bot guard) */

- **URL:** `{tenant_url}/api/v1/auth/form`
- **Route:** `api.v1.auth.form` · `AuthController@form`
- **Akses:** publik
- **Respon:** JSON

## POST /api/v1/auth/login

Masuk */

- **URL:** `{tenant_url}/api/v1/auth/login`
- **Route:** `api.v1.auth.login` · `AuthController@login`
- **Akses:** publik · bot guard
- **Respon:** JSON
- **Validasi:** `ApiLoginRequest`

Ambil `bot_guard_token` dari `GET /api/v1/auth/form`, tunggu minimal 2 detik. Terlalu banyak percobaan: 429 dengan `Retry-After`.

| Field | Aturan |
|---|---|
| `email` | required, string, email |
| `password` | required, string |

Contoh body (JSON):

```json
{
    "email": "{{tenant_email}}",
    "password": "{{tenant_password}}",
    "bot_guard_token": "{{bot_guard_token}}"
}
```

## POST /api/v1/auth/logout

Keluar */

- **URL:** `{tenant_url}/api/v1/auth/logout`
- **Route:** `api.v1.auth.logout` · `AuthController@logout`
- **Akses:** login tenant (sesi)
- **Respon:** lihat controller

## PUT /api/v1/auth/password

Ganti password sendiri, termasuk password sekali pakai */

- **URL:** `{tenant_url}/api/v1/auth/password`
- **Route:** `api.v1.auth.password` · `AuthController@changePassword`
- **Akses:** login tenant (sesi)
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `current_password` | required, current_password |
| `password` | required, Password::defaults(), confirmed |

Contoh body (JSON):

```json
{
    "current_password": "Password123!",
    "password": "Password123!",
    "password_confirmation": "Password123!"
}
```

## POST /api/v1/auth/reset-password

Buat password baru dengan token dari email */

- **URL:** `{tenant_url}/api/v1/auth/reset-password`
- **Route:** `api.v1.auth.reset-password` · `AuthController@resetPassword`
- **Akses:** publik · throttle:forgot-password
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `email` | required, email |
| `password` | required, confirmed, Password::defaults() |
| `token` | required, string |

Contoh body (JSON):

```json
{
    "email": "user@example.test",
    "password": "Password123!",
    "password_confirmation": "Password123!",
    "token": "contoh"
}
```

## GET /api/v1/cart

Isi keranjang dan totalnya */

- **URL:** `{tenant_url}/api/v1/cart`
- **Route:** `api.v1.cart.show` · `CartController@show`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** lihat controller

## POST /api/v1/cart/items

Tambah barang ke keranjang */

- **URL:** `{tenant_url}/api/v1/cart/items`
- **Route:** `api.v1.cart.items.store` · `CartController@store`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** lihat controller
- **Validasi:** `AddCartItemRequest`

Harga selalu dari server. `product_variant_id` dan `product_unit_id` berasal dari `GET /api/v1/pos/products/lookup` atau `units` di `GET /api/v1/pos/products`.

| Field | Aturan |
|---|---|
| `product_id` | required, integer |
| `product_unit_id` | nullable, integer |
| `product_variant_id` | nullable, integer |
| `qty` | required, integer, min:1 |

Contoh body (JSON):

```json
{
    "product_id": 1,
    "qty": 1
}
```

## PATCH /api/v1/cart/items/{cartItem}

Ubah jumlah satu item */

- **URL:** `{tenant_url}/api/v1/cart/items/{cartItem}`
- **Route:** `api.v1.cart.items.update` · `CartController@update`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** lihat controller
- **Parameter path:** `cartItem`

| Field | Aturan |
|---|---|
| `qty` | required, integer, min:1 |

Contoh body (JSON):

```json
{
    "qty": 1
}
```

## DELETE /api/v1/cart/items/{cartItem}

Hapus satu item */

- **URL:** `{tenant_url}/api/v1/cart/items/{cartItem}`
- **Route:** `api.v1.cart.items.destroy` · `CartController@destroy`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** lihat controller
- **Parameter path:** `cartItem`

## POST /api/v1/cart/preview

Pratinjau harga: promo, voucher, poin, diskon, dan total yang harus dibayar */

- **URL:** `{tenant_url}/api/v1/cart/preview`
- **Route:** `api.v1.cart.preview` · `CartController@preview`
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

## POST /api/v1/cashier-shifts

Buka shift kasir */

- **URL:** `{tenant_url}/api/v1/cashier-shifts`
- **Route:** `api.v1.cashier-shifts.store` · `CashierShiftController@store`
- **Akses:** login tenant (sesi) · permission `cashier-shifts-open` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** JSON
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

## GET /api/v1/cashier-shifts

Daftar shift kasir */

- **URL:** `{tenant_url}/api/v1/cashier-shifts`
- **Route:** `api.v1.cashier-shifts.index` · `CashierShiftController@index`
- **Akses:** login tenant (sesi) · permission `cashier-shifts-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `cashier_id` | nullable, integer |
| `opened_from` | nullable, date |
| `opened_to` | nullable, date |
| `status` | nullable, in:open,closed,force_closed |

## GET /api/v1/cashier-shifts/{cashierShift}

Ringkasan satu shift */

- **URL:** `{tenant_url}/api/v1/cashier-shifts/{cashierShift}`
- **Route:** `api.v1.cashier-shifts.show` · `CashierShiftController@show`
- **Akses:** login tenant (sesi) · permission `cashier-shifts-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Parameter path:** `cashierShift`

## POST /api/v1/cashier-shifts/{cashierShift}/close

Tutup shift sendiri, atau tutup paksa shift kasir lain */

- **URL:** `{tenant_url}/api/v1/cashier-shifts/{cashierShift}/close`
- **Route:** `api.v1.cashier-shifts.close` · `CashierShiftController@close`
- **Akses:** login tenant (sesi) · permission `cashier-shifts-close` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Parameter path:** `cashierShift`
- **Validasi:** `CloseCashierShiftRequest`

Menutup shift kasir lain butuh permission `cashier-shifts-force-close` dan konfirmasi password (423 tanpa itu).

| Field | Aturan |
|---|---|
| `actual_cash` | required, integer, min:0 |
| `close_notes` | nullable, string, max:1000 |

Contoh body (JSON):

```json
{
    "actual_cash": 100000
}
```

## GET /api/v1/documents/transactions/{invoice}/invoice

Invoice

- **URL:** `{tenant_url}/api/v1/documents/transactions/{invoice}/invoice`
- **Route:** `api.v1.documents.transactions.invoice` · `DocumentController@invoice`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** file (PDF/unduhan)
- **Parameter path:** `invoice`

## GET /api/v1/documents/transactions/{invoice}/receipt/{size?}

Receipt

- **URL:** `{tenant_url}/api/v1/documents/transactions/{invoice}/receipt/{size?}`
- **Route:** `api.v1.documents.transactions.receipt` · `DocumentController@receipt`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** file (PDF/unduhan)
- **Parameter path:** `invoice`, `size` (opsional)

## GET /api/v1/documents/transactions/{invoice}/shipping

Shipping

- **URL:** `{tenant_url}/api/v1/documents/transactions/{invoice}/shipping`
- **Route:** `api.v1.documents.transactions.shipping` · `DocumentController@shipping`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** file (PDF/unduhan)
- **Parameter path:** `invoice`

## POST /api/v1/held-carts

Tahan keranjang aktif */

- **URL:** `{tenant_url}/api/v1/held-carts`
- **Route:** `api.v1.held-carts.store` · `HeldCartController@store`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `label` | nullable, string, max:50 |

Contoh body (JSON):

```json
{
    "label": null
}
```

## GET /api/v1/held-carts

Daftar pesanan yang ditahan kasir ini */

- **URL:** `{tenant_url}/api/v1/held-carts`
- **Route:** `api.v1.held-carts.index` · `HeldCartController@index`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** JSON

## DELETE /api/v1/held-carts/{holdId}

Hapus pesanan yang ditahan */

- **URL:** `{tenant_url}/api/v1/held-carts/{holdId}`
- **Route:** `api.v1.held-carts.destroy` · `HeldCartController@destroy`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** lihat controller
- **Parameter path:** `holdId`

## POST /api/v1/held-carts/{holdId}/resume

Lanjutkan pesanan yang ditahan */

- **URL:** `{tenant_url}/api/v1/held-carts/{holdId}/resume`
- **Route:** `api.v1.held-carts.resume` · `HeldCartController@resume`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** lihat controller
- **Parameter path:** `holdId`

## GET /api/v1/me

Pengguna, izin, capability, outlet, shift aktif, langganan dan profil toko */

- **URL:** `{tenant_url}/api/v1/me`
- **Route:** `api.v1.me` · `MeController@__invoke`
- **Akses:** login tenant (sesi)
- **Respon:** JSON

## GET /api/v1/notifications

Notifikasi stok habis, piutang dan hutang jatuh tempo */

- **URL:** `{tenant_url}/api/v1/notifications`
- **Route:** `api.v1.notifications.index` · `NotificationController@index`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** JSON

## POST /api/v1/notifications/low-stock/read

Tandai satu notifikasi stok sudah dibaca */

- **URL:** `{tenant_url}/api/v1/notifications/low-stock/read`
- **Route:** `api.v1.notifications.stock.read` · `NotificationController@readLowStock`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `product_id` | required, integer, exists:products,id |

Contoh body (JSON):

```json
{
    "product_id": "{{product}}"
}
```

## POST /api/v1/notifications/low-stock/read-all

Tandai semua notifikasi stok sudah dibaca */

- **URL:** `{tenant_url}/api/v1/notifications/low-stock/read-all`
- **Route:** `api.v1.notifications.stock.read-all` · `NotificationController@readAllLowStock`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** lihat controller

## POST /api/v1/outlets/switch

Ganti outlet aktif */

- **URL:** `{tenant_url}/api/v1/outlets/switch`
- **Route:** `api.v1.outlets.switch` · `OutletSwitchController@__invoke`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `outlet_id` | required, integer |

Contoh body (JSON):

```json
{
    "outlet_id": 1
}
```

## GET /api/v1/pos/context

Data layar kasir: kategori, metode pembayaran, rekening, dan ringkasan shift */

- **URL:** `{tenant_url}/api/v1/pos/context`
- **Route:** `api.v1.pos.context` · `PosController@context`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** JSON

## GET /api/v1/pos/products

Cari produk di outlet aktif (nama, barcode, atau SKU) */

- **URL:** `{tenant_url}/api/v1/pos/products`
- **Route:** `api.v1.pos.products` · `PosController@products`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `category_id` | nullable, integer |
| `in_stock` | nullable, boolean |
| `search` | nullable, string, max:100 |

## GET /api/v1/pos/products/lookup

Cari satu barang dari kode yang dipindai (produk, varian, atau satuan) */

- **URL:** `{tenant_url}/api/v1/pos/products/lookup`
- **Route:** `api.v1.pos.products.lookup` · `PosController@lookup`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `code` | required, string, max:100 |

## PATCH /api/v1/profile

Ubah profil sendiri (multipart bila mengunggah avatar) */

- **URL:** `{tenant_url}/api/v1/profile`
- **Route:** `api.v1.profile.update` · `ProfileController@update`
- **Akses:** login tenant (sesi) · email terverifikasi
- **Respon:** file (PDF/unduhan)
- **Validasi:** `ProfileUpdateRequest`

Untuk mengunggah avatar kirim `POST` multipart dengan `_method=PATCH`.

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

## GET /api/v1/profile

Profil sendiri */

- **URL:** `{tenant_url}/api/v1/profile`
- **Route:** `api.v1.profile.show` · `ProfileController@show`
- **Akses:** login tenant (sesi) · email terverifikasi
- **Respon:** lihat controller

## GET /api/v1/regions/districts

Daftar kecamatan satu kabupaten/kota */

- **URL:** `{tenant_url}/api/v1/regions/districts`
- **Route:** `api.v1.regions.districts` · `RegionController@districts`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `regency_id` | required, string |

## GET /api/v1/regions/provinces

Daftar provinsi */

- **URL:** `{tenant_url}/api/v1/regions/provinces`
- **Route:** `api.v1.regions.provinces` · `RegionController@provinces`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** lihat controller

## GET /api/v1/regions/regencies

Daftar kabupaten/kota satu provinsi */

- **URL:** `{tenant_url}/api/v1/regions/regencies`
- **Route:** `api.v1.regions.regencies` · `RegionController@regencies`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `province_id` | required, string |

## GET /api/v1/regions/villages

Daftar desa/kelurahan satu kecamatan */

- **URL:** `{tenant_url}/api/v1/regions/villages`
- **Route:** `api.v1.regions.villages` · `RegionController@villages`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `district_id` | required, string |

## GET /api/v1/sales-returns

Daftar retur penjualan */

- **URL:** `{tenant_url}/api/v1/sales-returns`
- **Route:** `api.v1.sales-returns.index` · `SalesReturnController@index`
- **Akses:** login tenant (sesi) · permission `sales-returns-access` · capability `core.pos.checkout` · capability `core.returns.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `code` | nullable, string, max:100 |
| `date_from` | nullable, date |
| `date_to` | nullable, date |
| `invoice` | nullable, string, max:100 |
| `return_type` | nullable, in:refund_cash,store_credit,exchange |

## PATCH /api/v1/sales-returns/{salesReturn}

Ubah draft retur */

- **URL:** `{tenant_url}/api/v1/sales-returns/{salesReturn}`
- **Route:** `api.v1.sales-returns.update` · `SalesReturnController@update`
- **Akses:** login tenant (sesi) · permission `sales-returns-create` · capability `core.pos.checkout` · capability `core.returns.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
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

## GET /api/v1/sales-returns/{salesReturn}

Detail retur dan transaksi asalnya */

- **URL:** `{tenant_url}/api/v1/sales-returns/{salesReturn}`
- **Route:** `api.v1.sales-returns.show` · `SalesReturnController@show`
- **Akses:** login tenant (sesi) · permission `sales-returns-access` · capability `core.pos.checkout` · capability `core.returns.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `salesReturn`

## POST /api/v1/sales-returns/{salesReturn}/complete

Selesaikan retur: stok kembali dan uang atau kredit dicatat */

- **URL:** `{tenant_url}/api/v1/sales-returns/{salesReturn}/complete`
- **Route:** `api.v1.sales-returns.complete` · `SalesReturnController@complete`
- **Akses:** login tenant (sesi) · permission `sales-returns-complete` · capability `core.pos.checkout` · capability `core.returns.manage` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** lihat controller
- **Parameter path:** `salesReturn`

## POST /api/v1/transactions

Checkout keranjang aktif */

- **URL:** `{tenant_url}/api/v1/transactions`
- **Route:** `api.v1.transactions.store` · `TransactionController@store`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** lihat controller
- **Validasi:** `ApiCheckoutRequest`

Membayar seluruh keranjang aktif. Total dihitung server, sama dengan `POST /api/v1/cart/preview` dengan isian yang sama. Transaksi tetap tersimpan bila gateway gagal: `payment_error` berisi alasannya dan `payment_url` kosong. Klik kedua: 422 `cart_empty`.

| Field | Aturan |
|---|---|
| `due_date` | required_if_accepted:pay_later, nullable, date |

Contoh body (JSON):

```json
{
    "cash": 100000,
    "discount": 0,
    "shipping_cost": 0
}
```

## GET /api/v1/transactions

Riwayat transaksi kasir ini (super-admin: semua kasir) */

- **URL:** `{tenant_url}/api/v1/transactions`
- **Route:** `api.v1.transactions.index` · `TransactionController@index`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `end_date` | nullable, date |
| `invoice` | nullable, string, max:100 |
| `start_date` | nullable, date |

## GET /api/v1/transactions/{transaction}

Detail transaksi */

- **URL:** `{tenant_url}/api/v1/transactions/{transaction}`
- **Route:** `api.v1.transactions.show` · `TransactionController@show`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `transaction`

## PATCH /api/v1/transactions/{transaction}/confirm-payment

Konfirmasi pembayaran transfer bank atau QR tunai */

- **URL:** `{tenant_url}/api/v1/transactions/{transaction}/confirm-payment`
- **Route:** `api.v1.transactions.confirm-payment` · `TransactionController@confirmPayment`
- **Akses:** login tenant (sesi) · permission `transactions-confirm-payment` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `transaction`

## GET /api/v1/transactions/{transaction}/exchange-products

Cari barang pengganti untuk tukar barang (profil retail_store) */

- **URL:** `{tenant_url}/api/v1/transactions/{transaction}/exchange-products`
- **Route:** `api.v1.sales-returns.exchange-products` · `SalesReturnController@exchangeProducts`
- **Akses:** login tenant (sesi) · permission `sales-returns-create` · capability `core.pos.checkout` · capability `core.returns.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Parameter path:** `transaction`

| Field | Aturan |
|---|---|
| `search` | required, string, max:100 |

## POST /api/v1/transactions/{transaction}/sales-returns

Buat draft retur atau tukar barang */

- **URL:** `{tenant_url}/api/v1/transactions/{transaction}/sales-returns`
- **Route:** `api.v1.sales-returns.store` · `SalesReturnController@store`
- **Akses:** login tenant (sesi) · permission `sales-returns-create` · capability `core.pos.checkout` · capability `core.returns.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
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
