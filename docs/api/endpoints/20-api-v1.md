# API v1 (FE terpisah)

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

API JSON untuk FE di repo PO-keun-FE (ADR-0008): sesi dan CSRF, tanpa redirect, error berbentuk `{message, code, errors?}`. Kirim `GET /api/v1/auth/form` dulu untuk cookie `XSRF-TOKEN` dan token bot guard, lalu `POST /api/v1/auth/login`.

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| POST | `/api/v1/auth/confirm-password` | Konfirmasi password sebelum aksi sensitif | login tenant (sesi) |
| POST | `/api/v1/auth/forgot-password` | Minta link reset password; jawabannya sama untuk email yang tidak punya akun | publik · throttle:forgot-password · bot guard |
| GET | `/api/v1/auth/form` | Data awal form masuk dan lupa password (cookie XSRF-TOKEN dan bot guard) | publik |
| POST | `/api/v1/auth/login` | Masuk | publik · bot guard |
| POST | `/api/v1/auth/logout` | Keluar | login tenant (sesi) |
| PUT | `/api/v1/auth/password` | Ganti password sendiri, termasuk password sekali pakai | login tenant (sesi) |
| POST | `/api/v1/auth/reset-password` | Buat password baru dengan token dari email | publik · throttle:forgot-password |
| POST | `/api/v1/categories` | Tambah kategori | login tenant (sesi) · permission `categories-create` · capability `core.catalog.manage` |
| GET | `/api/v1/categories` | Daftar kategori | login tenant (sesi) · permission `categories-access` · permission `products-access` · permission `products-create` · permission `products-edit` · capability `core.catalog.manage` |
| PUT/PATCH | `/api/v1/categories/{category}` | Ubah kategori | login tenant (sesi) · permission `categories-edit` · capability `core.catalog.manage` |
| DELETE | `/api/v1/categories/{category}` | Hapus kategori | login tenant (sesi) · permission `categories-delete` · capability `core.catalog.manage` |
| GET | `/api/v1/categories/{category}` | Detail kategori | login tenant (sesi) · permission `categories-access` · permission `categories-edit` · capability `core.catalog.manage` |
| GET | `/api/v1/me` | Pengguna, izin, capability, outlet, shift aktif, langganan dan profil toko | login tenant (sesi) |
| GET | `/api/v1/notifications` | Notifikasi stok habis, piutang dan hutang jatuh tempo | login tenant (sesi) |
| POST | `/api/v1/notifications/low-stock/read` | Tandai satu notifikasi stok sudah dibaca | login tenant (sesi) |
| POST | `/api/v1/notifications/low-stock/read-all` | Tandai semua notifikasi stok sudah dibaca | login tenant (sesi) |
| POST | `/api/v1/outlets/switch` | Ganti outlet aktif | login tenant (sesi) |
| PUT | `/api/v1/price-lists` | Ubah harga jual di satu outlet | login tenant (sesi) · permission `price-lists-edit` · capability `core.catalog.manage` |
| GET | `/api/v1/price-lists` | Daftar harga per outlet | login tenant (sesi) · permission `price-lists-access` · capability `core.catalog.manage` |
| POST | `/api/v1/pricing-rules` | Tambah aturan harga | login tenant (sesi) · permission `pricing-rules-create` · capability `core.catalog.manage` |
| GET | `/api/v1/pricing-rules` | Daftar aturan harga | login tenant (sesi) · permission `pricing-rules-access` · capability `core.catalog.manage` |
| GET | `/api/v1/pricing-rules/options` | Pilihan untuk form aturan harga | login tenant (sesi) · permission `pricing-rules-create` · permission `pricing-rules-update` · capability `core.catalog.manage` |
| POST | `/api/v1/pricing-rules/preview` | Pratinjau aturan harga tanpa menyimpan | login tenant (sesi) · permission `pricing-rules-access` · capability `core.catalog.manage` |
| GET | `/api/v1/pricing-rules/products` | Cari produk untuk form aturan harga | login tenant (sesi) · permission `pricing-rules-create` · permission `pricing-rules-update` · capability `core.catalog.manage` |
| PUT/PATCH | `/api/v1/pricing-rules/{pricing_rule}` | Ubah aturan harga | login tenant (sesi) · permission `pricing-rules-update` · capability `core.catalog.manage` |
| DELETE | `/api/v1/pricing-rules/{pricing_rule}` | Hapus aturan harga | login tenant (sesi) · permission `pricing-rules-delete` · capability `core.catalog.manage` |
| GET | `/api/v1/pricing-rules/{pricing_rule}` | Detail aturan harga | login tenant (sesi) · permission `pricing-rules-access` · permission `pricing-rules-update` · capability `core.catalog.manage` |
| POST | `/api/v1/product-attributes` | Tambah atribut varian | login tenant (sesi) · permission `products-create` · capability `retail.variant.manage` |
| GET | `/api/v1/product-attributes` | Daftar atribut varian | login tenant (sesi) · permission `products-access` · capability `retail.variant.manage` |
| DELETE | `/api/v1/product-attributes/{productAttribute}` | Hapus atribut varian | login tenant (sesi) · permission `products-delete` · capability `retail.variant.manage` |
| POST | `/api/v1/products` | Tambah produk | login tenant (sesi) · permission `products-create` · capability `core.catalog.manage` |
| GET | `/api/v1/products` | Daftar produk | login tenant (sesi) · permission `products-access` · capability `core.catalog.manage` |
| PUT/PATCH | `/api/v1/products/{product}` | Ubah produk | login tenant (sesi) · permission `products-edit` · capability `core.catalog.manage` |
| DELETE | `/api/v1/products/{product}` | Hapus produk | login tenant (sesi) · permission `products-delete` · capability `core.catalog.manage` |
| GET | `/api/v1/products/{product}` | Detail produk | login tenant (sesi) · permission `products-access` · permission `products-edit` · capability `core.catalog.manage` |
| POST | `/api/v1/products/{product}/units` | Tambah satuan jual | login tenant (sesi) · permission `products-create` · capability `retail.uom.manage` |
| GET | `/api/v1/products/{product}/units` | Daftar satuan jual produk | login tenant (sesi) · permission `products-access` · capability `retail.uom.manage` |
| PUT | `/api/v1/products/{product}/units/{productUnit}` | Ubah satuan jual | login tenant (sesi) · permission `products-edit` · capability `retail.uom.manage` |
| DELETE | `/api/v1/products/{product}/units/{productUnit}` | Hapus satuan jual | login tenant (sesi) · permission `products-delete` · capability `retail.uom.manage` |
| POST | `/api/v1/products/{product}/variants` | Tambah varian produk | login tenant (sesi) · permission `products-create` · capability `retail.variant.manage` |
| GET | `/api/v1/products/{product}/variants` | Daftar varian produk | login tenant (sesi) · permission `products-access` · capability `retail.variant.manage` |
| PUT | `/api/v1/products/{product}/variants/{productVariant}` | Ubah varian produk | login tenant (sesi) · permission `products-edit` · capability `retail.variant.manage` |
| DELETE | `/api/v1/products/{product}/variants/{productVariant}` | Hapus varian produk | login tenant (sesi) · permission `products-delete` · capability `retail.variant.manage` |
| PATCH | `/api/v1/profile` | Ubah profil sendiri (multipart bila mengunggah avatar) | login tenant (sesi) |
| GET | `/api/v1/profile` | Profil sendiri | login tenant (sesi) |
| GET | `/api/v1/regions/districts` | Daftar kecamatan satu kabupaten/kota | login tenant (sesi) |
| GET | `/api/v1/regions/provinces` | Daftar provinsi | login tenant (sesi) |
| GET | `/api/v1/regions/regencies` | Daftar kabupaten/kota satu provinsi | login tenant (sesi) |
| GET | `/api/v1/regions/villages` | Daftar desa/kelurahan satu kecamatan | login tenant (sesi) |

## POST /api/v1/auth/confirm-password

Konfirmasi password sebelum aksi sensitif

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

Minta link reset password; jawabannya sama untuk email yang tidak punya akun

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

Data awal form masuk dan lupa password (cookie XSRF-TOKEN dan bot guard)

- **URL:** `{tenant_url}/api/v1/auth/form`
- **Route:** `api.v1.auth.form` · `AuthController@form`
- **Akses:** publik
- **Respon:** JSON

## POST /api/v1/auth/login

Masuk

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

Keluar

- **URL:** `{tenant_url}/api/v1/auth/logout`
- **Route:** `api.v1.auth.logout` · `AuthController@logout`
- **Akses:** login tenant (sesi)
- **Respon:** lihat controller

## PUT /api/v1/auth/password

Ganti password sendiri, termasuk password sekali pakai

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

Buat password baru dengan token dari email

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

## POST /api/v1/categories

Tambah kategori

- **URL:** `{tenant_url}/api/v1/categories`
- **Route:** `api.v1.categories.store` · `CategoryController@store`
- **Akses:** login tenant (sesi) · permission `categories-create` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Validasi:** `StoreCategoryRequest`

Kirim multipart. `image` wajib (jpeg/png, maksimal 2 MB).

| Field | Aturan |
|---|---|
| `description` | required, string |
| `image` | required, image, mimes:jpeg,jpg,png, max:2048 |
| `name` | required, string, max:255 |

Contoh body (multipart/form-data; `__file__` = pilih file):

```json
{
    "description": "contoh",
    "image": "__file__",
    "name": "Contoh Name"
}
```

## GET /api/v1/categories

Daftar kategori

- **URL:** `{tenant_url}/api/v1/categories`
- **Route:** `api.v1.categories.index` · `CategoryController@index`
- **Akses:** login tenant (sesi) · permission `categories-access` · permission `products-access` · permission `products-create` · permission `products-edit` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `search` | nullable, string, max:255 |

## PUT|PATCH /api/v1/categories/{category}

Ubah kategori

- **URL:** `{tenant_url}/api/v1/categories/{category}`
- **Route:** `api.v1.categories.update` · `CategoryController@update`
- **Akses:** login tenant (sesi) · permission `categories-edit` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `category`
- **Validasi:** `CategoryRequest`

Tanpa `image`, gambar lama dipertahankan. Untuk mengganti gambar kirim `POST` multipart dengan `_method=PUT`.

| Field | Aturan |
|---|---|
| `description` | required, string |
| `image` | nullable, image, mimes:jpeg,jpg,png, max:2048 |
| `name` | required, string, max:255 |

Contoh body (JSON):

```json
{
    "description": "contoh",
    "image": null,
    "name": "Contoh Name"
}
```

## DELETE /api/v1/categories/{category}

Hapus kategori

- **URL:** `{tenant_url}/api/v1/categories/{category}`
- **Route:** `api.v1.categories.destroy` · `CategoryController@destroy`
- **Akses:** login tenant (sesi) · permission `categories-delete` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `category`

422 bila kategori masih dipakai produk.

## GET /api/v1/categories/{category}

Detail kategori

- **URL:** `{tenant_url}/api/v1/categories/{category}`
- **Route:** `api.v1.categories.show` · `CategoryController@show`
- **Akses:** login tenant (sesi) · permission `categories-access` · permission `categories-edit` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `category`

## GET /api/v1/me

Pengguna, izin, capability, outlet, shift aktif, langganan dan profil toko

- **URL:** `{tenant_url}/api/v1/me`
- **Route:** `api.v1.me` · `MeController@__invoke`
- **Akses:** login tenant (sesi)
- **Respon:** JSON

## GET /api/v1/notifications

Notifikasi stok habis, piutang dan hutang jatuh tempo

- **URL:** `{tenant_url}/api/v1/notifications`
- **Route:** `api.v1.notifications.index` · `NotificationController@index`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** JSON

## POST /api/v1/notifications/low-stock/read

Tandai satu notifikasi stok sudah dibaca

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

Tandai semua notifikasi stok sudah dibaca

- **URL:** `{tenant_url}/api/v1/notifications/low-stock/read-all`
- **Route:** `api.v1.notifications.stock.read-all` · `NotificationController@readAllLowStock`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** lihat controller

## POST /api/v1/outlets/switch

Ganti outlet aktif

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

## PUT /api/v1/price-lists

Ubah harga jual di satu outlet

- **URL:** `{tenant_url}/api/v1/price-lists`
- **Route:** `api.v1.price-lists.update` · `PriceListController@update`
- **Akses:** login tenant (sesi) · permission `price-lists-edit` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

`kind: variant` butuh capability `retail.variant.manage`. Outlet tanpa akses: 422.

| Field | Aturan |
|---|---|
| `id` | required, integer |
| `kind` | required, in:product,variant |
| `outlet_id` | required, integer |
| `sell_price` | required, integer, min:0 |

Contoh body (JSON):

```json
{
    "id": 1,
    "kind": "product",
    "outlet_id": 1,
    "sell_price": 1
}
```

## GET /api/v1/price-lists

Daftar harga per outlet

- **URL:** `{tenant_url}/api/v1/price-lists`
- **Route:** `api.v1.price-lists.index` · `PriceListController@index`
- **Akses:** login tenant (sesi) · permission `price-lists-access` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

Satu baris per produk, dengan harga di outlet yang boleh diakses pengguna. Produk bervarian: `prices` kosong, harganya ada di `variants`.

| Field | Aturan |
|---|---|
| `category_id` | nullable, integer |
| `outlet_id` | nullable, integer |
| `search` | nullable, string, max:255 |

## POST /api/v1/pricing-rules

Tambah aturan harga

- **URL:** `{tenant_url}/api/v1/pricing-rules`
- **Route:** `api.v1.pricing-rules.store` · `PricingRuleController@store`
- **Akses:** login tenant (sesi) · permission `pricing-rules-create` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Validasi:** `PricingRuleRequest`

| Field | Aturan |
|---|---|
| `bundle_items` | nullable, array |
| `bundle_items.*.product_id` | required_with:bundle_items, integer, exists:products,id |
| `bundle_items.*.quantity` | required_with:bundle_items, integer, min:1 |
| `bundle_items.*.sort_order` | nullable, integer, min:0 |
| `buy_get_items` | nullable, array |
| `buy_get_items.*.product_id` | required_with:buy_get_items, integer, exists:products,id |
| `buy_get_items.*.quantity` | required_with:buy_get_items, integer, min:1 |
| `buy_get_items.*.role` | required_with:buy_get_items, in:buy,get |
| `buy_get_items.*.sort_order` | nullable, integer, min:0 |
| `category_id` | nullable, integer, exists:categories,id |
| `customer_scope` | required, in:all,walk_in,registered,member |
| `discount_type` | required, in:percentage,fixed_amount,fixed_price |
| `discount_value` | required, numeric, min:0.01 |
| `eligible_loyalty_tiers` | nullable, array |
| `eligible_loyalty_tiers.*` | string, Rule::in(app(PricingRuleService::class)->tierCodes()) |
| `ends_at` | nullable, date, after_or_equal:starts_at |
| `is_active` | nullable, boolean |
| `kind` | required, in:standard_discount,qty_break,bundle_price,buy_x_get_y |
| `name` | required, string, max:255 |
| `notes` | nullable, string, max:1000 |
| `outlet_id` | nullable, integer, exists:outlets,id |
| `preview_quantity_multiplier` | nullable, integer, min:1 |
| `priority` | required, integer, min:0 |
| `product_id` | nullable, integer, exists:products,id |
| `qty_breaks` | nullable, array |
| `qty_breaks.*.discount_type` | required_with:qty_breaks, in:percentage,fixed_amount,fixed_price |
| `qty_breaks.*.discount_value` | required_with:qty_breaks, numeric, min:0.01 |
| `qty_breaks.*.min_qty` | required_with:qty_breaks, integer, min:1 |
| `qty_breaks.*.sort_order` | nullable, integer, min:0 |
| `starts_at` | nullable, date |
| `target_type` | required, in:all,product,category |

Contoh body (JSON):

```json
{
    "bundle_items": [
        {
            "product_id": "{{product}}",
            "quantity": 1,
            "sort_order": null
        }
    ],
    "buy_get_items": [
        {
            "product_id": "{{product}}",
            "quantity": 1,
            "role": "buy",
            "sort_order": null
        }
    ],
    "category_id": null,
    "customer_scope": "all",
    "discount_type": "percentage",
    "discount_value": 1000,
    "eligible_loyalty_tiers": [
        "contoh"
    ],
    "ends_at": null,
    "is_active": null,
    "kind": "standard_discount",
    "name": "Contoh Name",
    "notes": null,
    "outlet_id": null,
    "preview_quantity_multiplier": null,
    "priority": 1,
    "product_id": null,
    "qty_breaks": [
        {
            "discount_type": "percentage",
            "discount_value": 1000,
            "min_qty": 1,
            "sort_order": null
        }
    ],
    "starts_at": null,
    "target_type": "all"
}
```

## GET /api/v1/pricing-rules

Daftar aturan harga

- **URL:** `{tenant_url}/api/v1/pricing-rules`
- **Route:** `api.v1.pricing-rules.index` · `PricingRuleController@index`
- **Akses:** login tenant (sesi) · permission `pricing-rules-access` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

Aturan untuk semua outlet (`outlet_id` null) dan untuk outlet yang boleh diakses pengguna. Aturan outlet lain: 404.

| Field | Aturan |
|---|---|
| `kind` | nullable, in:standard_discount,qty_break,bundle_price,buy_x_get_y |
| `search` | nullable, string, max:255 |
| `status` | nullable, in:active,scheduled,expired,inactive |
| `target_type` | nullable, in:all,product,category |

## GET /api/v1/pricing-rules/options

Pilihan untuk form aturan harga

- **URL:** `{tenant_url}/api/v1/pricing-rules/options`
- **Route:** `api.v1.pricing-rules.options` · `PricingRuleController@options`
- **Akses:** login tenant (sesi) · permission `pricing-rules-create` · permission `pricing-rules-update` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

## POST /api/v1/pricing-rules/preview

Pratinjau aturan harga tanpa menyimpan

- **URL:** `{tenant_url}/api/v1/pricing-rules/preview`
- **Route:** `api.v1.pricing-rules.preview` · `PricingRuleController@preview`
- **Akses:** login tenant (sesi) · permission `pricing-rules-access` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Validasi:** `PricingRuleRequest`

| Field | Aturan |
|---|---|
| `bundle_items` | nullable, array |
| `bundle_items.*.product_id` | required_with:bundle_items, integer, exists:products,id |
| `bundle_items.*.quantity` | required_with:bundle_items, integer, min:1 |
| `bundle_items.*.sort_order` | nullable, integer, min:0 |
| `buy_get_items` | nullable, array |
| `buy_get_items.*.product_id` | required_with:buy_get_items, integer, exists:products,id |
| `buy_get_items.*.quantity` | required_with:buy_get_items, integer, min:1 |
| `buy_get_items.*.role` | required_with:buy_get_items, in:buy,get |
| `buy_get_items.*.sort_order` | nullable, integer, min:0 |
| `category_id` | nullable, integer, exists:categories,id |
| `customer_scope` | required, in:all,walk_in,registered,member |
| `discount_type` | required, in:percentage,fixed_amount,fixed_price |
| `discount_value` | required, numeric, min:0.01 |
| `eligible_loyalty_tiers` | nullable, array |
| `eligible_loyalty_tiers.*` | string, Rule::in(app(PricingRuleService::class)->tierCodes()) |
| `ends_at` | nullable, date, after_or_equal:starts_at |
| `is_active` | nullable, boolean |
| `kind` | required, in:standard_discount,qty_break,bundle_price,buy_x_get_y |
| `name` | required, string, max:255 |
| `notes` | nullable, string, max:1000 |
| `outlet_id` | nullable, integer, exists:outlets,id |
| `preview_customer_id` | nullable, integer, exists:customers,id |
| `preview_quantity_multiplier` | nullable, integer, min:1 |
| `priority` | required, integer, min:0 |
| `product_id` | nullable, integer, exists:products,id |
| `qty_breaks` | nullable, array |
| `qty_breaks.*.discount_type` | required_with:qty_breaks, in:percentage,fixed_amount,fixed_price |
| `qty_breaks.*.discount_value` | required_with:qty_breaks, numeric, min:0.01 |
| `qty_breaks.*.min_qty` | required_with:qty_breaks, integer, min:1 |
| `qty_breaks.*.sort_order` | nullable, integer, min:0 |
| `starts_at` | nullable, date |
| `target_type` | required, in:all,product,category |

Contoh body (JSON):

```json
{
    "bundle_items": [
        {
            "product_id": "{{product}}",
            "quantity": 1,
            "sort_order": null
        }
    ],
    "buy_get_items": [
        {
            "product_id": "{{product}}",
            "quantity": 1,
            "role": "buy",
            "sort_order": null
        }
    ],
    "category_id": null,
    "customer_scope": "all",
    "discount_type": "percentage",
    "discount_value": 1000,
    "eligible_loyalty_tiers": [
        "contoh"
    ],
    "ends_at": null,
    "is_active": null,
    "kind": "standard_discount",
    "name": "Contoh Name",
    "notes": null,
    "outlet_id": null,
    "preview_customer_id": null,
    "preview_quantity_multiplier": null,
    "priority": 1,
    "product_id": null,
    "qty_breaks": [
        {
            "discount_type": "percentage",
            "discount_value": 1000,
            "min_qty": 1,
            "sort_order": null
        }
    ],
    "starts_at": null,
    "target_type": "all"
}
```

## GET /api/v1/pricing-rules/products

Cari produk untuk form aturan harga

- **URL:** `{tenant_url}/api/v1/pricing-rules/products`
- **Route:** `api.v1.pricing-rules.products` · `PricingRuleController@products`
- **Akses:** login tenant (sesi) · permission `pricing-rules-create` · permission `pricing-rules-update` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `search` | nullable, string, max:255 |

## PUT|PATCH /api/v1/pricing-rules/{pricing_rule}

Ubah aturan harga

- **URL:** `{tenant_url}/api/v1/pricing-rules/{pricing_rule}`
- **Route:** `api.v1.pricing-rules.update` · `PricingRuleController@update`
- **Akses:** login tenant (sesi) · permission `pricing-rules-update` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `pricing_rule`
- **Validasi:** `PricingRuleRequest`

| Field | Aturan |
|---|---|
| `bundle_items` | nullable, array |
| `bundle_items.*.product_id` | required_with:bundle_items, integer, exists:products,id |
| `bundle_items.*.quantity` | required_with:bundle_items, integer, min:1 |
| `bundle_items.*.sort_order` | nullable, integer, min:0 |
| `buy_get_items` | nullable, array |
| `buy_get_items.*.product_id` | required_with:buy_get_items, integer, exists:products,id |
| `buy_get_items.*.quantity` | required_with:buy_get_items, integer, min:1 |
| `buy_get_items.*.role` | required_with:buy_get_items, in:buy,get |
| `buy_get_items.*.sort_order` | nullable, integer, min:0 |
| `category_id` | nullable, integer, exists:categories,id |
| `customer_scope` | required, in:all,walk_in,registered,member |
| `discount_type` | required, in:percentage,fixed_amount,fixed_price |
| `discount_value` | required, numeric, min:0.01 |
| `eligible_loyalty_tiers` | nullable, array |
| `eligible_loyalty_tiers.*` | string, Rule::in(app(PricingRuleService::class)->tierCodes()) |
| `ends_at` | nullable, date, after_or_equal:starts_at |
| `is_active` | nullable, boolean |
| `kind` | required, in:standard_discount,qty_break,bundle_price,buy_x_get_y |
| `name` | required, string, max:255 |
| `notes` | nullable, string, max:1000 |
| `outlet_id` | nullable, integer, exists:outlets,id |
| `preview_quantity_multiplier` | nullable, integer, min:1 |
| `priority` | required, integer, min:0 |
| `product_id` | nullable, integer, exists:products,id |
| `qty_breaks` | nullable, array |
| `qty_breaks.*.discount_type` | required_with:qty_breaks, in:percentage,fixed_amount,fixed_price |
| `qty_breaks.*.discount_value` | required_with:qty_breaks, numeric, min:0.01 |
| `qty_breaks.*.min_qty` | required_with:qty_breaks, integer, min:1 |
| `qty_breaks.*.sort_order` | nullable, integer, min:0 |
| `starts_at` | nullable, date |
| `target_type` | required, in:all,product,category |

Contoh body (JSON):

```json
{
    "bundle_items": [
        {
            "product_id": "{{product}}",
            "quantity": 1,
            "sort_order": null
        }
    ],
    "buy_get_items": [
        {
            "product_id": "{{product}}",
            "quantity": 1,
            "role": "buy",
            "sort_order": null
        }
    ],
    "category_id": null,
    "customer_scope": "all",
    "discount_type": "percentage",
    "discount_value": 1000,
    "eligible_loyalty_tiers": [
        "contoh"
    ],
    "ends_at": null,
    "is_active": null,
    "kind": "standard_discount",
    "name": "Contoh Name",
    "notes": null,
    "outlet_id": null,
    "preview_quantity_multiplier": null,
    "priority": 1,
    "product_id": null,
    "qty_breaks": [
        {
            "discount_type": "percentage",
            "discount_value": 1000,
            "min_qty": 1,
            "sort_order": null
        }
    ],
    "starts_at": null,
    "target_type": "all"
}
```

## DELETE /api/v1/pricing-rules/{pricing_rule}

Hapus aturan harga

- **URL:** `{tenant_url}/api/v1/pricing-rules/{pricing_rule}`
- **Route:** `api.v1.pricing-rules.destroy` · `PricingRuleController@destroy`
- **Akses:** login tenant (sesi) · permission `pricing-rules-delete` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `pricing_rule`

## GET /api/v1/pricing-rules/{pricing_rule}

Detail aturan harga

- **URL:** `{tenant_url}/api/v1/pricing-rules/{pricing_rule}`
- **Route:** `api.v1.pricing-rules.show` · `PricingRuleController@show`
- **Akses:** login tenant (sesi) · permission `pricing-rules-access` · permission `pricing-rules-update` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `pricing_rule`

## POST /api/v1/product-attributes

Tambah atribut varian

- **URL:** `{tenant_url}/api/v1/product-attributes`
- **Route:** `api.v1.product-attributes.store` · `ProductAttributeController@store`
- **Akses:** login tenant (sesi) · permission `products-create` · capability `retail.variant.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `name` | required, string, max:255, unique:retail_product_attributes,name |

Contoh body (JSON):

```json
{
    "name": "Contoh Name"
}
```

## GET /api/v1/product-attributes

Daftar atribut varian

- **URL:** `{tenant_url}/api/v1/product-attributes`
- **Route:** `api.v1.product-attributes.index` · `ProductAttributeController@index`
- **Akses:** login tenant (sesi) · permission `products-access` · capability `retail.variant.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

## DELETE /api/v1/product-attributes/{productAttribute}

Hapus atribut varian

- **URL:** `{tenant_url}/api/v1/product-attributes/{productAttribute}`
- **Route:** `api.v1.product-attributes.destroy` · `ProductAttributeController@destroy`
- **Akses:** login tenant (sesi) · permission `products-delete` · capability `retail.variant.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `productAttribute`

## POST /api/v1/products

Tambah produk

- **URL:** `{tenant_url}/api/v1/products`
- **Route:** `api.v1.products.store` · `ProductController@store`
- **Akses:** login tenant (sesi) · permission `products-create` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Validasi:** `StoreProductRequest`

`image` (jpeg/png/webp, maksimal 2 MB) dan `description` opsional; kirim multipart bila ada gambar. `stock` adalah stok awal di outlet aktif.

| Field | Aturan |
|---|---|
| `barcode` | required, string, max:255, Rule::unique('products', 'barcode')->ignore($product) |
| `buy_price` | required, integer, min:0 |
| `category_id` | required, integer, exists:categories,id |
| `description` | nullable, string |
| `image` | nullable, image, mimes:jpeg,jpg,png,webp, max:2048 |
| `requires_batch_tracking` | nullable, boolean |
| `sell_price` | required, integer, min:0 |
| `sku` | required, string, max:255, Rule::unique('products', 'sku')->ignore($product) |
| `stock` | required, integer, min:0 |
| `title` | required, string, max:255 |

Contoh body (JSON):

```json
{
    "barcode": "TEST-001",
    "buy_price": 1,
    "category_id": "{{category}}",
    "description": null,
    "image": null,
    "requires_batch_tracking": null,
    "sell_price": 1,
    "sku": "TEST-001",
    "stock": 1,
    "title": "Contoh Title"
}
```

## GET /api/v1/products

Daftar produk

- **URL:** `{tenant_url}/api/v1/products`
- **Route:** `api.v1.products.index` · `ProductController@index`
- **Akses:** login tenant (sesi) · permission `products-access` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

`search` mencari di nama, SKU, dan barcode. `stock` dan `outlet_sell_price` milik outlet aktif; `total_stock` semua outlet.

| Field | Aturan |
|---|---|
| `category_id` | nullable, integer |
| `search` | nullable, string, max:255 |

## PUT|PATCH /api/v1/products/{product}

Ubah produk

- **URL:** `{tenant_url}/api/v1/products/{product}`
- **Route:** `api.v1.products.update` · `ProductController@update`
- **Akses:** login tenant (sesi) · permission `products-edit` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `product`
- **Validasi:** `ProductRequest`

Mengganti semua field: `description` yang tidak dikirim menjadi kosong, gambar yang tidak dikirim dipertahankan. Stok tidak berubah di sini. Untuk mengganti gambar kirim `POST` multipart dengan `_method=PUT`.

| Field | Aturan |
|---|---|
| `barcode` | required, string, max:255, Rule::unique('products', 'barcode')->ignore($product) |
| `buy_price` | required, integer, min:0 |
| `category_id` | required, integer, exists:categories,id |
| `description` | nullable, string |
| `image` | nullable, image, mimes:jpeg,jpg,png,webp, max:2048 |
| `requires_batch_tracking` | nullable, boolean |
| `sell_price` | required, integer, min:0 |
| `sku` | required, string, max:255, Rule::unique('products', 'sku')->ignore($product) |
| `title` | required, string, max:255 |

Contoh body (JSON):

```json
{
    "barcode": "TEST-001",
    "buy_price": 1,
    "category_id": "{{category}}",
    "description": null,
    "image": null,
    "requires_batch_tracking": null,
    "sell_price": 1,
    "sku": "TEST-001",
    "title": "Contoh Title"
}
```

## DELETE /api/v1/products/{product}

Hapus produk

- **URL:** `{tenant_url}/api/v1/products/{product}`
- **Route:** `api.v1.products.destroy` · `ProductController@destroy`
- **Akses:** login tenant (sesi) · permission `products-delete` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `product`

422 bila produk sudah dipakai di transaksi, pembelian, atau stok varian.

## GET /api/v1/products/{product}

Detail produk

- **URL:** `{tenant_url}/api/v1/products/{product}`
- **Route:** `api.v1.products.show` · `ProductController@show`
- **Akses:** login tenant (sesi) · permission `products-access` · permission `products-edit` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `product`

## POST /api/v1/products/{product}/units

Tambah satuan jual

- **URL:** `{tenant_url}/api/v1/products/{product}/units`
- **Route:** `api.v1.products.units.store` · `ProductUnitController@store`
- **Akses:** login tenant (sesi) · permission `products-create` · capability `retail.uom.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `product`
- **Validasi:** `ProductUnitRequest`

| Field | Aturan |
|---|---|
| `barcode` | nullable, string, max:255 |
| `conversion_factor` | required, integer, min:1 |
| `name` | required, string, max:255 |
| `sell_price` | required, integer, min:0 |

Contoh body (JSON):

```json
{
    "barcode": null,
    "conversion_factor": 1,
    "name": "Contoh Name",
    "sell_price": 1
}
```

## GET /api/v1/products/{product}/units

Daftar satuan jual produk

- **URL:** `{tenant_url}/api/v1/products/{product}/units`
- **Route:** `api.v1.products.units.index` · `ProductUnitController@index`
- **Akses:** login tenant (sesi) · permission `products-access` · capability `retail.uom.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Parameter path:** `product`

## PUT /api/v1/products/{product}/units/{productUnit}

Ubah satuan jual

- **URL:** `{tenant_url}/api/v1/products/{product}/units/{productUnit}`
- **Route:** `api.v1.products.units.update` · `ProductUnitController@update`
- **Akses:** login tenant (sesi) · permission `products-edit` · capability `retail.uom.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `product`, `productUnit`
- **Validasi:** `ProductUnitRequest`

| Field | Aturan |
|---|---|
| `barcode` | nullable, string, max:255 |
| `conversion_factor` | required, integer, min:1 |
| `name` | required, string, max:255 |
| `sell_price` | required, integer, min:0 |

Contoh body (JSON):

```json
{
    "barcode": null,
    "conversion_factor": 1,
    "name": "Contoh Name",
    "sell_price": 1
}
```

## DELETE /api/v1/products/{product}/units/{productUnit}

Hapus satuan jual

- **URL:** `{tenant_url}/api/v1/products/{product}/units/{productUnit}`
- **Route:** `api.v1.products.units.destroy` · `ProductUnitController@destroy`
- **Akses:** login tenant (sesi) · permission `products-delete` · capability `retail.uom.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `product`, `productUnit`

## POST /api/v1/products/{product}/variants

Tambah varian produk

- **URL:** `{tenant_url}/api/v1/products/{product}/variants`
- **Route:** `api.v1.products.variants.store` · `ProductVariantController@store`
- **Akses:** login tenant (sesi) · permission `products-create` · capability `retail.variant.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `product`
- **Validasi:** `ProductVariantRequest`

| Field | Aturan |
|---|---|
| `attributes` | required, array, min:1 |
| `attributes.*.product_attribute_id` | required, integer, exists:retail_product_attributes,id |
| `attributes.*.value` | required, string, max:255 |
| `barcode` | nullable, string, max:255 |
| `buy_price` | required, integer, min:0 |
| `is_active` | boolean |
| `sell_price` | required, integer, min:0 |
| `sku` | nullable, string, max:255 |
| `stock` | required, integer, min:0 |

Contoh body (JSON):

```json
{
    "attributes": [
        {
            "product_attribute_id": "{{retail_product_attribute}}",
            "value": "contoh"
        }
    ],
    "barcode": null,
    "buy_price": 1,
    "is_active": true,
    "sell_price": 1,
    "sku": null,
    "stock": 1
}
```

## GET /api/v1/products/{product}/variants

Daftar varian produk

- **URL:** `{tenant_url}/api/v1/products/{product}/variants`
- **Route:** `api.v1.products.variants.index` · `ProductVariantController@index`
- **Akses:** login tenant (sesi) · permission `products-access` · capability `retail.variant.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Parameter path:** `product`

## PUT /api/v1/products/{product}/variants/{productVariant}

Ubah varian produk

- **URL:** `{tenant_url}/api/v1/products/{product}/variants/{productVariant}`
- **Route:** `api.v1.products.variants.update` · `ProductVariantController@update`
- **Akses:** login tenant (sesi) · permission `products-edit` · capability `retail.variant.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `product`, `productVariant`
- **Validasi:** `ProductVariantRequest`

`stock` menyetel stok di outlet aktif dan tercatat di riwayat stok varian.

| Field | Aturan |
|---|---|
| `attributes` | required, array, min:1 |
| `attributes.*.product_attribute_id` | required, integer, exists:retail_product_attributes,id |
| `attributes.*.value` | required, string, max:255 |
| `barcode` | nullable, string, max:255 |
| `buy_price` | required, integer, min:0 |
| `is_active` | boolean |
| `sell_price` | required, integer, min:0 |
| `sku` | nullable, string, max:255 |
| `stock` | required, integer, min:0 |

Contoh body (JSON):

```json
{
    "attributes": [
        {
            "product_attribute_id": "{{retail_product_attribute}}",
            "value": "contoh"
        }
    ],
    "barcode": null,
    "buy_price": 1,
    "is_active": true,
    "sell_price": 1,
    "sku": null,
    "stock": 1
}
```

## DELETE /api/v1/products/{product}/variants/{productVariant}

Hapus varian produk

- **URL:** `{tenant_url}/api/v1/products/{product}/variants/{productVariant}`
- **Route:** `api.v1.products.variants.destroy` · `ProductVariantController@destroy`
- **Akses:** login tenant (sesi) · permission `products-delete` · capability `retail.variant.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `product`, `productVariant`

## PATCH /api/v1/profile

Ubah profil sendiri (multipart bila mengunggah avatar)

- **URL:** `{tenant_url}/api/v1/profile`
- **Route:** `api.v1.profile.update` · `ProfileController@update`
- **Akses:** login tenant (sesi) · email terverifikasi
- **Respon:** lihat controller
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

Profil sendiri

- **URL:** `{tenant_url}/api/v1/profile`
- **Route:** `api.v1.profile.show` · `ProfileController@show`
- **Akses:** login tenant (sesi) · email terverifikasi
- **Respon:** lihat controller

## GET /api/v1/regions/districts

Daftar kecamatan satu kabupaten/kota

- **URL:** `{tenant_url}/api/v1/regions/districts`
- **Route:** `api.v1.regions.districts` · `RegionController@districts`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `regency_id` | required, string |

## GET /api/v1/regions/provinces

Daftar provinsi

- **URL:** `{tenant_url}/api/v1/regions/provinces`
- **Route:** `api.v1.regions.provinces` · `RegionController@provinces`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** lihat controller

## GET /api/v1/regions/regencies

Daftar kabupaten/kota satu provinsi

- **URL:** `{tenant_url}/api/v1/regions/regencies`
- **Route:** `api.v1.regions.regencies` · `RegionController@regencies`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `province_id` | required, string |

## GET /api/v1/regions/villages

Daftar desa/kelurahan satu kecamatan

- **URL:** `{tenant_url}/api/v1/regions/villages`
- **Route:** `api.v1.regions.villages` · `RegionController@villages`
- **Akses:** login tenant (sesi) · email terverifikasi · langganan aktif
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `district_id` | required, string |
