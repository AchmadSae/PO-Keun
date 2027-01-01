# Katalog dan harga

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

Kategori, produk, varian dan satuan (retail), atribut produk, aturan harga dan daftar harga per outlet.

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| POST | `/dashboard/categories` | Simpan Categories baru | login tenant (sesi) · permission `categories-create` · capability `core.catalog.manage` |
| GET | `/dashboard/categories` | Daftar Categories | login tenant (sesi) · permission `categories-access` · capability `core.catalog.manage` |
| GET | `/dashboard/categories/create` | Form tambah Categories | login tenant (sesi) · permission `categories-create` · capability `core.catalog.manage` |
| PUT/PATCH | `/dashboard/categories/{category}` | Ubah Categories | login tenant (sesi) · permission `categories-edit` · capability `core.catalog.manage` |
| DELETE | `/dashboard/categories/{category}` | Hapus Categories | login tenant (sesi) · permission `categories-delete` · capability `core.catalog.manage` |
| GET | `/dashboard/categories/{category}/edit` | Form ubah Categories | login tenant (sesi) · permission `categories-edit` · capability `core.catalog.manage` |
| PUT | `/dashboard/price-lists` | Ubah Price Lists | login tenant (sesi) · permission `price-lists-edit` · capability `core.catalog.manage` |
| GET | `/dashboard/price-lists` | Daftar Price Lists | login tenant (sesi) · permission `price-lists-access` · capability `core.catalog.manage` |
| POST | `/dashboard/pricing-rules` | Simpan Pricing Rules baru | login tenant (sesi) · permission `pricing-rules-create` · capability `core.catalog.manage` |
| GET | `/dashboard/pricing-rules` | Daftar Pricing Rules | login tenant (sesi) · permission `pricing-rules-access` · capability `core.catalog.manage` |
| GET | `/dashboard/pricing-rules/create` | Form tambah Pricing Rules | login tenant (sesi) · permission `pricing-rules-create` · capability `core.catalog.manage` |
| POST | `/dashboard/pricing-rules/preview` | Preview | login tenant (sesi) · permission `pricing-rules-access` · capability `core.catalog.manage` |
| PUT/PATCH | `/dashboard/pricing-rules/{pricing_rule}` | Ubah Pricing Rules | login tenant (sesi) · permission `pricing-rules-update` · capability `core.catalog.manage` |
| DELETE | `/dashboard/pricing-rules/{pricing_rule}` | Hapus Pricing Rules | login tenant (sesi) · permission `pricing-rules-delete` · capability `core.catalog.manage` |
| GET | `/dashboard/pricing-rules/{pricing_rule}/edit` | Form ubah Pricing Rules | login tenant (sesi) · permission `pricing-rules-update` · capability `core.catalog.manage` |
| POST | `/dashboard/product-attributes` | Simpan Product Attributes baru | login tenant (sesi) · permission `products-create` · capability `retail.variant.manage` |
| GET | `/dashboard/product-attributes` | Daftar Product Attributes | login tenant (sesi) · permission `products-access` · capability `retail.variant.manage` |
| DELETE | `/dashboard/product-attributes/{productAttribute}` | Hapus Product Attributes | login tenant (sesi) · permission `products-delete` · capability `retail.variant.manage` |
| POST | `/dashboard/products` | Simpan Products baru | login tenant (sesi) · permission `products-create` · capability `core.catalog.manage` |
| GET | `/dashboard/products` | Daftar Products | login tenant (sesi) · permission `products-access` · capability `core.catalog.manage` |
| GET | `/dashboard/products/create` | Form tambah Products | login tenant (sesi) · permission `products-create` · capability `core.catalog.manage` |
| PUT/PATCH | `/dashboard/products/{product}` | Ubah Products | login tenant (sesi) · permission `products-edit` · capability `core.catalog.manage` |
| DELETE | `/dashboard/products/{product}` | Hapus Products | login tenant (sesi) · permission `products-delete` · capability `core.catalog.manage` |
| GET | `/dashboard/products/{product}/edit` | Form ubah Products | login tenant (sesi) · permission `products-edit` · capability `core.catalog.manage` |
| POST | `/dashboard/products/{product}/units` | Simpan Units baru | login tenant (sesi) · permission `products-create` · capability `retail.uom.manage` |
| GET | `/dashboard/products/{product}/units` | Daftar Units | login tenant (sesi) · permission `products-access` · capability `retail.uom.manage` |
| PUT | `/dashboard/products/{product}/units/{productUnit}` | Ubah Units | login tenant (sesi) · permission `products-edit` · capability `retail.uom.manage` |
| DELETE | `/dashboard/products/{product}/units/{productUnit}` | Hapus Units | login tenant (sesi) · permission `products-delete` · capability `retail.uom.manage` |
| POST | `/dashboard/products/{product}/variants` | Simpan Variants baru | login tenant (sesi) · permission `products-create` · capability `retail.variant.manage` |
| GET | `/dashboard/products/{product}/variants` | Daftar Variants | login tenant (sesi) · permission `products-access` · capability `retail.variant.manage` |
| PUT | `/dashboard/products/{product}/variants/{productVariant}` | Ubah Variants | login tenant (sesi) · permission `products-edit` · capability `retail.variant.manage` |
| DELETE | `/dashboard/products/{product}/variants/{productVariant}` | Hapus Variants | login tenant (sesi) · permission `products-delete` · capability `retail.variant.manage` |

## POST /dashboard/categories

Simpan Categories baru

- **URL:** `{tenant_url}/dashboard/categories`
- **Route:** `categories.store` · `CategoryController@store`
- **Akses:** login tenant (sesi) · permission `categories-create` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `StoreCategoryRequest`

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

## GET /dashboard/categories

Daftar Categories

- **URL:** `{tenant_url}/dashboard/categories`
- **Route:** `categories.index` · `CategoryController@index`
- **Akses:** login tenant (sesi) · permission `categories-access` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/categories/create

Form tambah Categories

- **URL:** `{tenant_url}/dashboard/categories/create`
- **Route:** `categories.create` · `CategoryController@create`
- **Akses:** login tenant (sesi) · permission `categories-create` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## PUT|PATCH /dashboard/categories/{category}

Ubah Categories

- **URL:** `{tenant_url}/dashboard/categories/{category}`
- **Route:** `categories.update` · `CategoryController@update`
- **Akses:** login tenant (sesi) · permission `categories-edit` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `category`
- **Validasi:** `CategoryRequest`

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

## DELETE /dashboard/categories/{category}

Hapus Categories

- **URL:** `{tenant_url}/dashboard/categories/{category}`
- **Route:** `categories.destroy` · `CategoryController@destroy`
- **Akses:** login tenant (sesi) · permission `categories-delete` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `category`

## GET /dashboard/categories/{category}/edit

Form ubah Categories

- **URL:** `{tenant_url}/dashboard/categories/{category}/edit`
- **Route:** `categories.edit` · `CategoryController@edit`
- **Akses:** login tenant (sesi) · permission `categories-edit` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `category`

## PUT /dashboard/price-lists

Ubah Price Lists

- **URL:** `{tenant_url}/dashboard/price-lists`
- **Route:** `price-lists.update` · `PriceListController@update`
- **Akses:** login tenant (sesi) · permission `price-lists-edit` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`

| Field | Aturan |
|---|---|
| `id` | required, integer |
| `kind` | required, in:product,variant |
| `outlet_id` | required, integer, exists:outlets,id |
| `sell_price` | required, integer, min:0 |

Contoh body (JSON):

```json
{
    "id": 1,
    "kind": "product",
    "outlet_id": "{{outlet}}",
    "sell_price": 1
}
```

## GET /dashboard/price-lists

Daftar Price Lists

- **URL:** `{tenant_url}/dashboard/price-lists`
- **Route:** `price-lists.index` · `PriceListController@index`
- **Akses:** login tenant (sesi) · permission `price-lists-access` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## POST /dashboard/pricing-rules

Simpan Pricing Rules baru

- **URL:** `{tenant_url}/dashboard/pricing-rules`
- **Route:** `pricing-rules.store` · `PricingRuleController@store`
- **Akses:** login tenant (sesi) · permission `pricing-rules-create` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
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

## GET /dashboard/pricing-rules

Daftar Pricing Rules

- **URL:** `{tenant_url}/dashboard/pricing-rules`
- **Route:** `pricing-rules.index` · `PricingRuleController@index`
- **Akses:** login tenant (sesi) · permission `pricing-rules-access` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/pricing-rules/create

Form tambah Pricing Rules

- **URL:** `{tenant_url}/dashboard/pricing-rules/create`
- **Route:** `pricing-rules.create` · `PricingRuleController@create`
- **Akses:** login tenant (sesi) · permission `pricing-rules-create` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## POST /dashboard/pricing-rules/preview

Preview

- **URL:** `{tenant_url}/dashboard/pricing-rules/preview`
- **Route:** `pricing-rules.preview` · `PricingRuleController@preview`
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

## PUT|PATCH /dashboard/pricing-rules/{pricing_rule}

Ubah Pricing Rules

- **URL:** `{tenant_url}/dashboard/pricing-rules/{pricing_rule}`
- **Route:** `pricing-rules.update` · `PricingRuleController@update`
- **Akses:** login tenant (sesi) · permission `pricing-rules-update` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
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

## DELETE /dashboard/pricing-rules/{pricing_rule}

Hapus Pricing Rules

- **URL:** `{tenant_url}/dashboard/pricing-rules/{pricing_rule}`
- **Route:** `pricing-rules.destroy` · `PricingRuleController@destroy`
- **Akses:** login tenant (sesi) · permission `pricing-rules-delete` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `pricing_rule`

## GET /dashboard/pricing-rules/{pricing_rule}/edit

Form ubah Pricing Rules

- **URL:** `{tenant_url}/dashboard/pricing-rules/{pricing_rule}/edit`
- **Route:** `pricing-rules.edit` · `PricingRuleController@edit`
- **Akses:** login tenant (sesi) · permission `pricing-rules-update` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `pricing_rule`

## POST /dashboard/product-attributes

Simpan Product Attributes baru

- **URL:** `{tenant_url}/dashboard/product-attributes`
- **Route:** `product-attributes.store` · `ProductAttributeController@store`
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

## GET /dashboard/product-attributes

Daftar Product Attributes

- **URL:** `{tenant_url}/dashboard/product-attributes`
- **Route:** `product-attributes.index` · `ProductAttributeController@index`
- **Akses:** login tenant (sesi) · permission `products-access` · capability `retail.variant.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

## DELETE /dashboard/product-attributes/{productAttribute}

Hapus Product Attributes

- **URL:** `{tenant_url}/dashboard/product-attributes/{productAttribute}`
- **Route:** `product-attributes.destroy` · `ProductAttributeController@destroy`
- **Akses:** login tenant (sesi) · permission `products-delete` · capability `retail.variant.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Parameter path:** `productAttribute`

## POST /dashboard/products

Simpan Products baru

- **URL:** `{tenant_url}/dashboard/products`
- **Route:** `products.store` · `ProductController@store`
- **Akses:** login tenant (sesi) · permission `products-create` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `StoreProductRequest`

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

## GET /dashboard/products

Daftar Products

- **URL:** `{tenant_url}/dashboard/products`
- **Route:** `products.index` · `ProductController@index`
- **Akses:** login tenant (sesi) · permission `products-access` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/products/create

Form tambah Products

- **URL:** `{tenant_url}/dashboard/products/create`
- **Route:** `products.create` · `ProductController@create`
- **Akses:** login tenant (sesi) · permission `products-create` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## PUT|PATCH /dashboard/products/{product}

Ubah Products

- **URL:** `{tenant_url}/dashboard/products/{product}`
- **Route:** `products.update` · `ProductController@update`
- **Akses:** login tenant (sesi) · permission `products-edit` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `product`
- **Validasi:** `ProductRequest`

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

## DELETE /dashboard/products/{product}

Hapus Products

- **URL:** `{tenant_url}/dashboard/products/{product}`
- **Route:** `products.destroy` · `ProductController@destroy`
- **Akses:** login tenant (sesi) · permission `products-delete` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `product`

## GET /dashboard/products/{product}/edit

Form ubah Products

- **URL:** `{tenant_url}/dashboard/products/{product}/edit`
- **Route:** `products.edit` · `ProductController@edit`
- **Akses:** login tenant (sesi) · permission `products-edit` · capability `core.catalog.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `product`

## POST /dashboard/products/{product}/units

Simpan Units baru

- **URL:** `{tenant_url}/dashboard/products/{product}/units`
- **Route:** `products.units.store` · `ProductUnitController@store`
- **Akses:** login tenant (sesi) · permission `products-create` · capability `retail.uom.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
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

## GET /dashboard/products/{product}/units

Daftar Units

- **URL:** `{tenant_url}/dashboard/products/{product}/units`
- **Route:** `products.units.index` · `ProductUnitController@index`
- **Akses:** login tenant (sesi) · permission `products-access` · capability `retail.uom.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Parameter path:** `product`

## PUT /dashboard/products/{product}/units/{productUnit}

Ubah Units

- **URL:** `{tenant_url}/dashboard/products/{product}/units/{productUnit}`
- **Route:** `products.units.update` · `ProductUnitController@update`
- **Akses:** login tenant (sesi) · permission `products-edit` · capability `retail.uom.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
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

## DELETE /dashboard/products/{product}/units/{productUnit}

Hapus Units

- **URL:** `{tenant_url}/dashboard/products/{product}/units/{productUnit}`
- **Route:** `products.units.destroy` · `ProductUnitController@destroy`
- **Akses:** login tenant (sesi) · permission `products-delete` · capability `retail.uom.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Parameter path:** `product`, `productUnit`

## POST /dashboard/products/{product}/variants

Simpan Variants baru

- **URL:** `{tenant_url}/dashboard/products/{product}/variants`
- **Route:** `products.variants.store` · `ProductVariantController@store`
- **Akses:** login tenant (sesi) · permission `products-create` · capability `retail.variant.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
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

## GET /dashboard/products/{product}/variants

Daftar Variants

- **URL:** `{tenant_url}/dashboard/products/{product}/variants`
- **Route:** `products.variants.index` · `ProductVariantController@index`
- **Akses:** login tenant (sesi) · permission `products-access` · capability `retail.variant.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Parameter path:** `product`

## PUT /dashboard/products/{product}/variants/{productVariant}

Ubah Variants

- **URL:** `{tenant_url}/dashboard/products/{product}/variants/{productVariant}`
- **Route:** `products.variants.update` · `ProductVariantController@update`
- **Akses:** login tenant (sesi) · permission `products-edit` · capability `retail.variant.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Parameter path:** `product`, `productVariant`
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

## DELETE /dashboard/products/{product}/variants/{productVariant}

Hapus Variants

- **URL:** `{tenant_url}/dashboard/products/{product}/variants/{productVariant}`
- **Route:** `products.variants.destroy` · `ProductVariantController@destroy`
- **Akses:** login tenant (sesi) · permission `products-delete` · capability `retail.variant.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Parameter path:** `product`, `productVariant`
