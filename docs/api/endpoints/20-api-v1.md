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
| GET | `/api/v1/cart` | Isi keranjang dan totalnya | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| POST | `/api/v1/cart/items` | Tambah barang ke keranjang | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| PATCH | `/api/v1/cart/items/{cartItem}` | Ubah jumlah satu item | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| DELETE | `/api/v1/cart/items/{cartItem}` | Hapus satu item | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| POST | `/api/v1/cart/preview` | Pratinjau harga: promo, voucher, poin, diskon, dan total yang harus dibayar | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| POST | `/api/v1/cashier-shifts` | Buka shift kasir | login tenant (sesi) · permission `cashier-shifts-open` · capability `core.pos.checkout` |
| GET | `/api/v1/cashier-shifts` | Daftar shift kasir | login tenant (sesi) · permission `cashier-shifts-access` · capability `core.pos.checkout` |
| GET | `/api/v1/cashier-shifts/{cashierShift}` | Ringkasan satu shift | login tenant (sesi) · permission `cashier-shifts-access` · capability `core.pos.checkout` |
| POST | `/api/v1/cashier-shifts/{cashierShift}/close` | Tutup shift sendiri, atau tutup paksa shift kasir lain | login tenant (sesi) · permission `cashier-shifts-close` · capability `core.pos.checkout` |
| POST | `/api/v1/categories` | Tambah kategori | login tenant (sesi) · permission `categories-create` · capability `core.catalog.manage` |
| GET | `/api/v1/categories` | Daftar kategori | login tenant (sesi) · permission `categories-access` · permission `products-access` · permission `products-create` · permission `products-edit` · capability `core.catalog.manage` |
| PUT/PATCH | `/api/v1/categories/{category}` | Ubah kategori | login tenant (sesi) · permission `categories-edit` · capability `core.catalog.manage` |
| DELETE | `/api/v1/categories/{category}` | Hapus kategori | login tenant (sesi) · permission `categories-delete` · capability `core.catalog.manage` |
| GET | `/api/v1/categories/{category}` | Detail kategori | login tenant (sesi) · permission `categories-access` · permission `categories-edit` · capability `core.catalog.manage` |
| POST | `/api/v1/crm-campaign-logs/{log}/mark-sent` | Tandai pesan sudah dikirim | login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` |
| POST | `/api/v1/crm-campaign-logs/{log}/skip` | Lewati pesan | login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` |
| POST | `/api/v1/crm-campaigns` | Buat kampanye, dan langsung diproses kecuali disimpan sebagai draft | login tenant (sesi) · permission `crm-campaigns-create` · capability `core.customer.manage` |
| GET | `/api/v1/crm-campaigns` | Daftar kampanye | login tenant (sesi) · permission `crm-campaigns-access` · capability `core.customer.manage` |
| GET | `/api/v1/crm-campaigns/audience-options` | Pilihan sasaran kampanye | login tenant (sesi) · permission `crm-campaigns-create` · permission `crm-campaigns-update` · capability `core.customer.manage` |
| POST | `/api/v1/crm-campaigns/{crmCampaign}/cancel` | Batalkan kampanye | login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` |
| GET | `/api/v1/crm-campaigns/{crmCampaign}/logs` | Pesan satu kampanye | login tenant (sesi) · permission `crm-campaigns-access` · permission `crm-reminders-access` · capability `core.customer.manage` |
| POST | `/api/v1/crm-campaigns/{crmCampaign}/process` | Proses kampanye: buat ulang pesan untuk sasarannya | login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` |
| PUT/PATCH | `/api/v1/crm-campaigns/{crm_campaign}` | Ubah kampanye | login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` |
| DELETE | `/api/v1/crm-campaigns/{crm_campaign}` | Hapus kampanye | login tenant (sesi) · permission `crm-campaigns-delete` · capability `core.customer.manage` |
| GET | `/api/v1/crm-campaigns/{crm_campaign}` | Detail kampanye | login tenant (sesi) · permission `crm-campaigns-access` · capability `core.customer.manage` |
| GET | `/api/v1/crm-reminders` | Daftar pengingat dan kampanye, yang terakhir diproses lebih dulu | login tenant (sesi) · permission `crm-reminders-access` · capability `core.customer.manage` |
| POST | `/api/v1/customer-segments` | Buat segmen | login tenant (sesi) · permission `customer-segments-create` · capability `core.customer.manage` |
| GET | `/api/v1/customer-segments` | Daftar segmen pelanggan | login tenant (sesi) · permission `customer-segments-access` · capability `core.customer.manage` |
| GET | `/api/v1/customer-segments/options` | Pilihan segmen aktif | login tenant (sesi) · permission `customer-segments-access` · permission `customers-edit` · capability `core.customer.manage` |
| POST | `/api/v1/customer-segments/{customerSegment}/members` | Tambah pelanggan ke segmen manual | login tenant (sesi) · permission `customer-segments-update` · capability `core.customer.manage` |
| GET | `/api/v1/customer-segments/{customerSegment}/members` | Pelanggan dalam satu segmen | login tenant (sesi) · permission `customer-segments-access` · capability `core.customer.manage` |
| DELETE | `/api/v1/customer-segments/{customerSegment}/members/{customer}` | Keluarkan pelanggan dari segmen manual | login tenant (sesi) · permission `customer-segments-update` · capability `core.customer.manage` |
| PUT/PATCH | `/api/v1/customer-segments/{customer_segment}` | Ubah segmen | login tenant (sesi) · permission `customer-segments-update` · capability `core.customer.manage` |
| DELETE | `/api/v1/customer-segments/{customer_segment}` | Hapus segmen | login tenant (sesi) · permission `customer-segments-delete` · capability `core.customer.manage` |
| GET | `/api/v1/customer-segments/{customer_segment}` | Detail segmen | login tenant (sesi) · permission `customer-segments-access` · capability `core.customer.manage` |
| POST | `/api/v1/customer-vouchers` | Buat voucher pelanggan | login tenant (sesi) · permission `customer-vouchers-create` · capability `core.customer.manage` |
| GET | `/api/v1/customer-vouchers` | Daftar voucher pelanggan | login tenant (sesi) · permission `customer-vouchers-access` · capability `core.customer.manage` |
| PUT/PATCH | `/api/v1/customer-vouchers/{customer_voucher}` | Ubah voucher pelanggan | login tenant (sesi) · permission `customer-vouchers-update` · capability `core.customer.manage` |
| DELETE | `/api/v1/customer-vouchers/{customer_voucher}` | Hapus voucher pelanggan | login tenant (sesi) · permission `customer-vouchers-delete` · capability `core.customer.manage` |
| GET | `/api/v1/customer-vouchers/{customer_voucher}` | Detail voucher pelanggan | login tenant (sesi) · permission `customer-vouchers-access` · capability `core.customer.manage` |
| POST | `/api/v1/customers` | Tambah pelanggan atau member | login tenant (sesi) · permission `customers-create` · capability `core.customer.manage` |
| GET | `/api/v1/customers` | Daftar pelanggan | login tenant (sesi) · permission `customers-access` · capability `core.customer.manage` |
| GET | `/api/v1/customers/options` | Pilihan pelanggan untuk kasir, voucher, dan segmen | login tenant (sesi) · permission `customers-access` · permission `transactions-access` · permission `customer-vouchers-create` · permission `customer-vouchers-update` · permission `customer-segments-update` · capability `core.customer.manage` |
| PUT/PATCH | `/api/v1/customers/{customer}` | Ubah pelanggan | login tenant (sesi) · permission `customers-edit` · capability `core.customer.manage` |
| DELETE | `/api/v1/customers/{customer}` | Hapus pelanggan | login tenant (sesi) · permission `customers-delete` · capability `core.customer.manage` |
| GET | `/api/v1/customers/{customer}` | Detail pelanggan dan segmennya | login tenant (sesi) · permission `customers-access` · capability `core.customer.manage` |
| GET | `/api/v1/customers/{customer}/history` | Riwayat belanja di outlet aktif, poin, dan voucher | login tenant (sesi) · permission `customers-access` · permission `transactions-access` · capability `core.customer.manage` |
| PUT | `/api/v1/customers/{customer}/membership` | Aktifkan atau nonaktifkan member | login tenant (sesi) · permission `customers-edit` · capability `core.customer.manage` |
| PUT | `/api/v1/customers/{customer}/segments` | Atur segmen manual pelanggan | login tenant (sesi) · permission `customers-edit` · capability `core.customer.manage` |
| GET | `/api/v1/documents/receivables/{receivable}` | Receivable | login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` |
| GET | `/api/v1/documents/transactions/{invoice}/invoice` | Invoice | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| GET | `/api/v1/documents/transactions/{invoice}/receipt/{size?}` | Receipt | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| GET | `/api/v1/documents/transactions/{invoice}/shipping` | Shipping | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| POST | `/api/v1/held-carts` | Tahan keranjang aktif | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| GET | `/api/v1/held-carts` | Daftar pesanan yang ditahan kasir ini | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| DELETE | `/api/v1/held-carts/{holdId}` | Hapus pesanan yang ditahan | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| POST | `/api/v1/held-carts/{holdId}/resume` | Lanjutkan pesanan yang ditahan | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| GET | `/api/v1/me` | Pengguna, izin, capability, outlet, shift aktif, langganan dan profil toko | login tenant (sesi) |
| GET | `/api/v1/members` | Daftar member, aktif dan nonaktif | login tenant (sesi) · permission `customers-access` · capability `core.customer.manage` |
| GET | `/api/v1/members/summary` | Ringkasan member; omzet dari outlet aktif | login tenant (sesi) · permission `customers-access` · capability `core.customer.manage` |
| GET | `/api/v1/members/tiers` | Pilihan tier member | login tenant (sesi) · permission `customers-access` · permission `customers-create` · permission `customers-edit` · capability `core.customer.manage` |
| GET | `/api/v1/notifications` | Notifikasi stok habis, piutang dan hutang jatuh tempo | login tenant (sesi) |
| POST | `/api/v1/notifications/low-stock/read` | Tandai satu notifikasi stok sudah dibaca | login tenant (sesi) |
| POST | `/api/v1/notifications/low-stock/read-all` | Tandai semua notifikasi stok sudah dibaca | login tenant (sesi) |
| POST | `/api/v1/outlets/switch` | Ganti outlet aktif | login tenant (sesi) |
| GET | `/api/v1/pos/context` | Data layar kasir: kategori, metode pembayaran, rekening, dan ringkasan shift | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| GET | `/api/v1/pos/products` | Cari produk di outlet aktif (nama, barcode, atau SKU) | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| GET | `/api/v1/pos/products/lookup` | Cari satu barang dari kode yang dipindai (produk, varian, atau satuan) | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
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
| GET | `/api/v1/receivables` | Daftar piutang outlet aktif | login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` |
| GET | `/api/v1/receivables/aging` | Umur piutang, pelanggan dengan piutang terbesar, dan tingkat penagihan | login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` |
| GET | `/api/v1/receivables/bank-accounts` | Rekening untuk menerima pembayaran piutang | login tenant (sesi) · permission `receivables-pay` · capability `core.customer.manage` |
| GET | `/api/v1/receivables/customer-statement` | Rekap piutang satu pelanggan | login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` |
| GET | `/api/v1/receivables/{receivable}` | Detail piutang dan pembayarannya | login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` |
| PATCH | `/api/v1/receivables/{receivable}/collection-notes` | Simpan catatan penagihan | login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` |
| POST | `/api/v1/receivables/{receivable}/pay` | Catat pembayaran piutang | login tenant (sesi) · permission `receivables-pay` · capability `core.customer.manage` |
| POST | `/api/v1/receivables/{receivable}/share-campaign` | Bagikan tagihan piutang lewat WhatsApp | login tenant (sesi) · permission `crm-campaigns-create` · capability `core.customer.manage` |
| GET | `/api/v1/regions/districts` | Daftar kecamatan satu kabupaten/kota | login tenant (sesi) |
| GET | `/api/v1/regions/provinces` | Daftar provinsi | login tenant (sesi) |
| GET | `/api/v1/regions/regencies` | Daftar kabupaten/kota satu provinsi | login tenant (sesi) |
| GET | `/api/v1/regions/villages` | Daftar desa/kelurahan satu kecamatan | login tenant (sesi) |
| GET | `/api/v1/sales-returns` | Daftar retur penjualan | login tenant (sesi) · permission `sales-returns-access` · capability `core.pos.checkout` · capability `core.returns.manage` |
| PATCH | `/api/v1/sales-returns/{salesReturn}` | Ubah draft retur | login tenant (sesi) · permission `sales-returns-create` · capability `core.pos.checkout` · capability `core.returns.manage` |
| GET | `/api/v1/sales-returns/{salesReturn}` | Detail retur dan transaksi asalnya | login tenant (sesi) · permission `sales-returns-access` · capability `core.pos.checkout` · capability `core.returns.manage` |
| POST | `/api/v1/sales-returns/{salesReturn}/complete` | Selesaikan retur: stok kembali dan uang atau kredit dicatat | login tenant (sesi) · permission `sales-returns-complete` · capability `core.pos.checkout` · capability `core.returns.manage` · shift kasir aktif |
| POST | `/api/v1/transactions` | Checkout keranjang aktif | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| GET | `/api/v1/transactions` | Riwayat transaksi kasir ini (super-admin: semua kasir) | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| GET | `/api/v1/transactions/{transaction}` | Detail transaksi | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| PATCH | `/api/v1/transactions/{transaction}/confirm-payment` | Konfirmasi pembayaran transfer bank atau QR tunai | login tenant (sesi) · permission `transactions-confirm-payment` · capability `core.pos.checkout` |
| GET | `/api/v1/transactions/{transaction}/exchange-products` | Cari barang pengganti untuk tukar barang (profil retail_store) | login tenant (sesi) · permission `sales-returns-create` · capability `core.pos.checkout` · capability `core.returns.manage` |
| POST | `/api/v1/transactions/{transaction}/sales-returns` | Buat draft retur atau tukar barang | login tenant (sesi) · permission `sales-returns-create` · capability `core.pos.checkout` · capability `core.returns.manage` |
| POST | `/api/v1/transactions/{transaction}/share-campaign` | Bagikan invoice transaksi lewat WhatsApp | login tenant (sesi) · permission `crm-campaigns-create` · capability `core.customer.manage` |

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

## GET /api/v1/cart

Isi keranjang dan totalnya

- **URL:** `{tenant_url}/api/v1/cart`
- **Route:** `api.v1.cart.show` · `CartController@show`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** lihat controller

## POST /api/v1/cart/items

Tambah barang ke keranjang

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

Ubah jumlah satu item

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

Hapus satu item

- **URL:** `{tenant_url}/api/v1/cart/items/{cartItem}`
- **Route:** `api.v1.cart.items.destroy` · `CartController@destroy`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** lihat controller
- **Parameter path:** `cartItem`

## POST /api/v1/cart/preview

Pratinjau harga: promo, voucher, poin, diskon, dan total yang harus dibayar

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

Buka shift kasir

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

Daftar shift kasir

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

Ringkasan satu shift

- **URL:** `{tenant_url}/api/v1/cashier-shifts/{cashierShift}`
- **Route:** `api.v1.cashier-shifts.show` · `CashierShiftController@show`
- **Akses:** login tenant (sesi) · permission `cashier-shifts-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Parameter path:** `cashierShift`

## POST /api/v1/cashier-shifts/{cashierShift}/close

Tutup shift sendiri, atau tutup paksa shift kasir lain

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

## POST /api/v1/crm-campaign-logs/{log}/mark-sent

Tandai pesan sudah dikirim

- **URL:** `{tenant_url}/api/v1/crm-campaign-logs/{log}/mark-sent`
- **Route:** `api.v1.crm-campaign-logs.mark-sent` · `CrmCampaignController@markSent`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `log`

## POST /api/v1/crm-campaign-logs/{log}/skip

Lewati pesan

- **URL:** `{tenant_url}/api/v1/crm-campaign-logs/{log}/skip`
- **Route:** `api.v1.crm-campaign-logs.skip` · `CrmCampaignController@skip`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `log`

## POST /api/v1/crm-campaigns

Buat kampanye, dan langsung diproses kecuali disimpan sebagai draft

- **URL:** `{tenant_url}/api/v1/crm-campaigns`
- **Route:** `api.v1.crm-campaigns.store` · `CrmCampaignController@store`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-create` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Validasi:** `CrmCampaignRequest`

Langsung diproses (pesan dibuat) kecuali `save_as_draft: true`.

| Field | Aturan |
|---|---|
| `audience_filters` | nullable, array |
| `audience_filters.customer_type` | nullable, in:all,member,non_member |
| `audience_filters.receivable_status` | nullable, in:all,has_receivable,overdue,due_soon |
| `audience_filters.segment_ids` | nullable, array |
| `audience_filters.segment_ids.*` | integer, exists:customer_segments,id |
| `audience_filters.voucher_filter` | nullable, in:all,has_active_voucher,no_active_voucher |
| `channel` | required, in:internal,whatsapp_link |
| `message_template` | nullable, string, max:4000 |
| `name` | required, string, max:255 |
| `save_as_draft` | nullable, boolean |
| `type` | required, in:promo_broadcast,invoice_share,due_date_reminder,repeat_order_reminder |

Contoh body (JSON):

```json
{
    "audience_filters": {
        "customer_type": null,
        "receivable_status": null,
        "segment_ids": [
            "{{customer_segment}}"
        ],
        "voucher_filter": null
    },
    "channel": "internal",
    "message_template": null,
    "name": "Contoh Name",
    "save_as_draft": null,
    "type": "promo_broadcast"
}
```

## GET /api/v1/crm-campaigns

Daftar kampanye

- **URL:** `{tenant_url}/api/v1/crm-campaigns`
- **Route:** `api.v1.crm-campaigns.index` · `CrmCampaignController@index`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `status` | nullable, in:draft,ready,processed,cancelled |
| `type` | nullable, in:promo_broadcast,invoice_share,due_date_reminder,repeat_order_reminder |

## GET /api/v1/crm-campaigns/audience-options

Pilihan sasaran kampanye

- **URL:** `{tenant_url}/api/v1/crm-campaigns/audience-options`
- **Route:** `api.v1.crm-campaigns.audience-options` · `CrmCampaignController@audienceOptions`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-create` · permission `crm-campaigns-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

## POST /api/v1/crm-campaigns/{crmCampaign}/cancel

Batalkan kampanye

- **URL:** `{tenant_url}/api/v1/crm-campaigns/{crmCampaign}/cancel`
- **Route:** `api.v1.crm-campaigns.cancel` · `CrmCampaignController@cancel`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `crmCampaign`

## GET /api/v1/crm-campaigns/{crmCampaign}/logs

Pesan satu kampanye

- **URL:** `{tenant_url}/api/v1/crm-campaigns/{crmCampaign}/logs`
- **Route:** `api.v1.crm-campaigns.logs` · `CrmCampaignController@logs`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-access` · permission `crm-reminders-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Parameter path:** `crmCampaign`

## POST /api/v1/crm-campaigns/{crmCampaign}/process

Proses kampanye: buat ulang pesan untuk sasarannya

- **URL:** `{tenant_url}/api/v1/crm-campaigns/{crmCampaign}/process`
- **Route:** `api.v1.crm-campaigns.process` · `CrmCampaignController@process`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `crmCampaign`

Pesan lama kampanye ini diganti dengan pesan baru.

## PUT|PATCH /api/v1/crm-campaigns/{crm_campaign}

Ubah kampanye

- **URL:** `{tenant_url}/api/v1/crm-campaigns/{crm_campaign}`
- **Route:** `api.v1.crm-campaigns.update` · `CrmCampaignController@update`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `crm_campaign`
- **Validasi:** `CrmCampaignRequest`

| Field | Aturan |
|---|---|
| `audience_filters` | nullable, array |
| `audience_filters.customer_type` | nullable, in:all,member,non_member |
| `audience_filters.receivable_status` | nullable, in:all,has_receivable,overdue,due_soon |
| `audience_filters.segment_ids` | nullable, array |
| `audience_filters.segment_ids.*` | integer, exists:customer_segments,id |
| `audience_filters.voucher_filter` | nullable, in:all,has_active_voucher,no_active_voucher |
| `channel` | required, in:internal,whatsapp_link |
| `message_template` | nullable, string, max:4000 |
| `name` | required, string, max:255 |
| `save_as_draft` | nullable, boolean |
| `type` | required, in:promo_broadcast,invoice_share,due_date_reminder,repeat_order_reminder |

Contoh body (JSON):

```json
{
    "audience_filters": {
        "customer_type": null,
        "receivable_status": null,
        "segment_ids": [
            "{{customer_segment}}"
        ],
        "voucher_filter": null
    },
    "channel": "internal",
    "message_template": null,
    "name": "Contoh Name",
    "save_as_draft": null,
    "type": "promo_broadcast"
}
```

## DELETE /api/v1/crm-campaigns/{crm_campaign}

Hapus kampanye

- **URL:** `{tenant_url}/api/v1/crm-campaigns/{crm_campaign}`
- **Route:** `api.v1.crm-campaigns.destroy` · `CrmCampaignController@destroy`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-delete` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `crm_campaign`

## GET /api/v1/crm-campaigns/{crm_campaign}

Detail kampanye

- **URL:** `{tenant_url}/api/v1/crm-campaigns/{crm_campaign}`
- **Route:** `api.v1.crm-campaigns.show` · `CrmCampaignController@show`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `crm_campaign`

## GET /api/v1/crm-reminders

Daftar pengingat dan kampanye, yang terakhir diproses lebih dulu

- **URL:** `{tenant_url}/api/v1/crm-reminders`
- **Route:** `api.v1.crm-reminders.index` · `CrmCampaignController@reminders`
- **Akses:** login tenant (sesi) · permission `crm-reminders-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `status` | nullable, in:draft,ready,processed,cancelled |
| `type` | nullable, in:promo_broadcast,invoice_share,due_date_reminder,repeat_order_reminder |

## POST /api/v1/customer-segments

Buat segmen

- **URL:** `{tenant_url}/api/v1/customer-segments`
- **Route:** `api.v1.customer-segments.store` · `CustomerSegmentController@store`
- **Akses:** login tenant (sesi) · permission `customer-segments-create` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Validasi:** `CustomerSegmentRequest`

| Field | Aturan |
|---|---|
| `auto_rule_type` | nullable, in:spending,purchase_frequency,receivable_behavior |
| `description` | nullable, string, max:1000 |
| `is_active` | nullable, boolean |
| `name` | required, string, max:255 |
| `rule_config` | nullable, array |
| `rule_config.inactivity_days_min` | nullable, integer, min:1 |
| `rule_config.min_total_spent` | nullable, integer, min:0 |
| `rule_config.min_transaction_count` | nullable, integer, min:0 |
| `rule_config.overdue_only` | nullable, boolean |
| `rule_config.recent_days` | nullable, integer, min:1 |
| `rule_config.require_outstanding_receivable` | nullable, boolean |
| `type` | required, in:manual,auto |

Contoh body (JSON):

```json
{
    "auto_rule_type": null,
    "description": null,
    "is_active": null,
    "name": "Contoh Name",
    "rule_config": {
        "inactivity_days_min": null,
        "min_total_spent": null,
        "min_transaction_count": null,
        "overdue_only": null,
        "recent_days": null,
        "require_outstanding_receivable": null
    },
    "type": "manual"
}
```

## GET /api/v1/customer-segments

Daftar segmen pelanggan

- **URL:** `{tenant_url}/api/v1/customer-segments`
- **Route:** `api.v1.customer-segments.index` · `CustomerSegmentController@index`
- **Akses:** login tenant (sesi) · permission `customer-segments-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `search` | nullable, string, max:255 |
| `type` | nullable, in:manual,auto |

## GET /api/v1/customer-segments/options

Pilihan segmen aktif

- **URL:** `{tenant_url}/api/v1/customer-segments/options`
- **Route:** `api.v1.customer-segments.options` · `CustomerSegmentController@options`
- **Akses:** login tenant (sesi) · permission `customer-segments-access` · permission `customers-edit` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

## POST /api/v1/customer-segments/{customerSegment}/members

Tambah pelanggan ke segmen manual

- **URL:** `{tenant_url}/api/v1/customer-segments/{customerSegment}/members`
- **Route:** `api.v1.customer-segments.members.store` · `CustomerSegmentController@storeMember`
- **Akses:** login tenant (sesi) · permission `customer-segments-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `customerSegment`

Hanya untuk segmen manual; segmen otomatis: 422.

| Field | Aturan |
|---|---|
| `customer_id` | required, integer, exists:customers,id |

Contoh body (JSON):

```json
{
    "customer_id": "{{customer}}"
}
```

## GET /api/v1/customer-segments/{customerSegment}/members

Pelanggan dalam satu segmen

- **URL:** `{tenant_url}/api/v1/customer-segments/{customerSegment}/members`
- **Route:** `api.v1.customer-segments.members.index` · `CustomerSegmentController@members`
- **Akses:** login tenant (sesi) · permission `customer-segments-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Parameter path:** `customerSegment`

## DELETE /api/v1/customer-segments/{customerSegment}/members/{customer}

Keluarkan pelanggan dari segmen manual

- **URL:** `{tenant_url}/api/v1/customer-segments/{customerSegment}/members/{customer}`
- **Route:** `api.v1.customer-segments.members.destroy` · `CustomerSegmentController@destroyMember`
- **Akses:** login tenant (sesi) · permission `customer-segments-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `customerSegment`, `customer`

## PUT|PATCH /api/v1/customer-segments/{customer_segment}

Ubah segmen

- **URL:** `{tenant_url}/api/v1/customer-segments/{customer_segment}`
- **Route:** `api.v1.customer-segments.update` · `CustomerSegmentController@update`
- **Akses:** login tenant (sesi) · permission `customer-segments-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `customer_segment`
- **Validasi:** `CustomerSegmentRequest`

| Field | Aturan |
|---|---|
| `auto_rule_type` | nullable, in:spending,purchase_frequency,receivable_behavior |
| `description` | nullable, string, max:1000 |
| `is_active` | nullable, boolean |
| `name` | required, string, max:255 |
| `rule_config` | nullable, array |
| `rule_config.inactivity_days_min` | nullable, integer, min:1 |
| `rule_config.min_total_spent` | nullable, integer, min:0 |
| `rule_config.min_transaction_count` | nullable, integer, min:0 |
| `rule_config.overdue_only` | nullable, boolean |
| `rule_config.recent_days` | nullable, integer, min:1 |
| `rule_config.require_outstanding_receivable` | nullable, boolean |
| `type` | required, in:manual,auto |

Contoh body (JSON):

```json
{
    "auto_rule_type": null,
    "description": null,
    "is_active": null,
    "name": "Contoh Name",
    "rule_config": {
        "inactivity_days_min": null,
        "min_total_spent": null,
        "min_transaction_count": null,
        "overdue_only": null,
        "recent_days": null,
        "require_outstanding_receivable": null
    },
    "type": "manual"
}
```

## DELETE /api/v1/customer-segments/{customer_segment}

Hapus segmen

- **URL:** `{tenant_url}/api/v1/customer-segments/{customer_segment}`
- **Route:** `api.v1.customer-segments.destroy` · `CustomerSegmentController@destroy`
- **Akses:** login tenant (sesi) · permission `customer-segments-delete` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `customer_segment`

## GET /api/v1/customer-segments/{customer_segment}

Detail segmen

- **URL:** `{tenant_url}/api/v1/customer-segments/{customer_segment}`
- **Route:** `api.v1.customer-segments.show` · `CustomerSegmentController@show`
- **Akses:** login tenant (sesi) · permission `customer-segments-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `customer_segment`

## POST /api/v1/customer-vouchers

Buat voucher pelanggan

- **URL:** `{tenant_url}/api/v1/customer-vouchers`
- **Route:** `api.v1.customer-vouchers.store` · `CustomerVoucherController@store`
- **Akses:** login tenant (sesi) · permission `customer-vouchers-create` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Validasi:** `CustomerVoucherRequest`

`code` yang tidak dikirim dibuat otomatis. Diskon persen maksimal 100.

| Field | Aturan |
|---|---|
| `code` | nullable, string, max:50, Rule::unique('customer_vouchers', 'code')->ignore($this->route('customer_voucher')) |
| `customer_id` | required, integer, exists:customers,id |
| `discount_type` | required, in:fixed_amount,percentage |
| `discount_value` | required, numeric, min:0.01 |
| `expires_at` | nullable, date, after_or_equal:starts_at |
| `is_active` | nullable, boolean |
| `minimum_order` | nullable, integer, min:0 |
| `name` | required, string, max:255 |
| `notes` | nullable, string, max:1000 |
| `starts_at` | nullable, date |

Contoh body (JSON):

```json
{
    "code": null,
    "customer_id": "{{customer}}",
    "discount_type": "fixed_amount",
    "discount_value": 1000,
    "expires_at": null,
    "is_active": null,
    "minimum_order": null,
    "name": "Contoh Name",
    "notes": null,
    "starts_at": null
}
```

## GET /api/v1/customer-vouchers

Daftar voucher pelanggan

- **URL:** `{tenant_url}/api/v1/customer-vouchers`
- **Route:** `api.v1.customer-vouchers.index` · `CustomerVoucherController@index`
- **Akses:** login tenant (sesi) · permission `customer-vouchers-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `search` | nullable, string, max:255 |
| `status` | nullable, in:active,scheduled,expired,used,inactive |

## PUT|PATCH /api/v1/customer-vouchers/{customer_voucher}

Ubah voucher pelanggan

- **URL:** `{tenant_url}/api/v1/customer-vouchers/{customer_voucher}`
- **Route:** `api.v1.customer-vouchers.update` · `CustomerVoucherController@update`
- **Akses:** login tenant (sesi) · permission `customer-vouchers-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `customer_voucher`
- **Validasi:** `CustomerVoucherRequest`

| Field | Aturan |
|---|---|
| `code` | nullable, string, max:50, Rule::unique('customer_vouchers', 'code')->ignore($this->route('customer_voucher')) |
| `customer_id` | required, integer, exists:customers,id |
| `discount_type` | required, in:fixed_amount,percentage |
| `discount_value` | required, numeric, min:0.01 |
| `expires_at` | nullable, date, after_or_equal:starts_at |
| `is_active` | nullable, boolean |
| `minimum_order` | nullable, integer, min:0 |
| `name` | required, string, max:255 |
| `notes` | nullable, string, max:1000 |
| `starts_at` | nullable, date |

Contoh body (JSON):

```json
{
    "code": null,
    "customer_id": "{{customer}}",
    "discount_type": "fixed_amount",
    "discount_value": 1000,
    "expires_at": null,
    "is_active": null,
    "minimum_order": null,
    "name": "Contoh Name",
    "notes": null,
    "starts_at": null
}
```

## DELETE /api/v1/customer-vouchers/{customer_voucher}

Hapus voucher pelanggan

- **URL:** `{tenant_url}/api/v1/customer-vouchers/{customer_voucher}`
- **Route:** `api.v1.customer-vouchers.destroy` · `CustomerVoucherController@destroy`
- **Akses:** login tenant (sesi) · permission `customer-vouchers-delete` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `customer_voucher`

## GET /api/v1/customer-vouchers/{customer_voucher}

Detail voucher pelanggan

- **URL:** `{tenant_url}/api/v1/customer-vouchers/{customer_voucher}`
- **Route:** `api.v1.customer-vouchers.show` · `CustomerVoucherController@show`
- **Akses:** login tenant (sesi) · permission `customer-vouchers-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `customer_voucher`

## POST /api/v1/customers

Tambah pelanggan atau member

- **URL:** `{tenant_url}/api/v1/customers`
- **Route:** `api.v1.customers.store` · `CustomerController@store`
- **Akses:** login tenant (sesi) · permission `customers-create` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Validasi:** `CustomerRequest`

`no_telp` hanya angka (5-18 digit) dan unik. Wilayah opsional.

| Field | Aturan |
|---|---|
| `address` | required, string |
| `district_id` | nullable, string |
| `is_loyalty_member` | nullable, boolean |
| `loyalty_tier` | nullable, string, Rule::in(array_keys(app(LoyaltyService::class)->tiers())) |
| `name` | required, string, max:255 |
| `no_telp` | required, regex:/^[0-9]{5,18}$/, Rule::unique('customers', 'no_telp')->ignore($this->route('customer')) |
| `province_id` | nullable, string |
| `regency_id` | nullable, string |
| `village_id` | nullable, string |

Contoh body (JSON):

```json
{
    "address": "contoh",
    "district_id": null,
    "is_loyalty_member": null,
    "loyalty_tier": null,
    "name": "Contoh Name",
    "no_telp": "081234567890",
    "province_id": null,
    "regency_id": null,
    "village_id": null
}
```

## GET /api/v1/customers

Daftar pelanggan

- **URL:** `{tenant_url}/api/v1/customers`
- **Route:** `api.v1.customers.index` · `CustomerController@index`
- **Akses:** login tenant (sesi) · permission `customers-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

`search` mencari di nama, nomor telepon, dan kode member. Pelanggan milik toko, bukan outlet.

| Field | Aturan |
|---|---|
| `search` | nullable, string, max:255 |

## GET /api/v1/customers/options

Pilihan pelanggan untuk kasir, voucher, dan segmen

- **URL:** `{tenant_url}/api/v1/customers/options`
- **Route:** `api.v1.customers.options` · `CustomerController@options`
- **Akses:** login tenant (sesi) · permission `customers-access` · permission `transactions-access` · permission `customer-vouchers-create` · permission `customer-vouchers-update` · permission `customer-segments-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

Data ringkas untuk memilih pelanggan, juga untuk kasir tanpa izin daftar pelanggan.

| Field | Aturan |
|---|---|
| `search` | nullable, string, max:255 |

## PUT|PATCH /api/v1/customers/{customer}

Ubah pelanggan

- **URL:** `{tenant_url}/api/v1/customers/{customer}`
- **Route:** `api.v1.customers.update` · `CustomerController@update`
- **Akses:** login tenant (sesi) · permission `customers-edit` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `customer`
- **Validasi:** `CustomerRequest`

`is_loyalty_member` yang tidak dikirim tidak mengubah status member.

| Field | Aturan |
|---|---|
| `address` | required, string |
| `district_id` | nullable, string |
| `is_loyalty_member` | nullable, boolean |
| `loyalty_tier` | nullable, string, Rule::in(array_keys(app(LoyaltyService::class)->tiers())) |
| `name` | required, string, max:255 |
| `no_telp` | required, regex:/^[0-9]{5,18}$/, Rule::unique('customers', 'no_telp')->ignore($this->route('customer')) |
| `province_id` | nullable, string |
| `regency_id` | nullable, string |
| `village_id` | nullable, string |

Contoh body (JSON):

```json
{
    "address": "contoh",
    "district_id": null,
    "is_loyalty_member": null,
    "loyalty_tier": null,
    "name": "Contoh Name",
    "no_telp": "081234567890",
    "province_id": null,
    "regency_id": null,
    "village_id": null
}
```

## DELETE /api/v1/customers/{customer}

Hapus pelanggan

- **URL:** `{tenant_url}/api/v1/customers/{customer}`
- **Route:** `api.v1.customers.destroy` · `CustomerController@destroy`
- **Akses:** login tenant (sesi) · permission `customers-delete` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `customer`

422 bila pelanggan punya transaksi atau piutang, di outlet mana pun.

## GET /api/v1/customers/{customer}

Detail pelanggan dan segmennya

- **URL:** `{tenant_url}/api/v1/customers/{customer}`
- **Route:** `api.v1.customers.show` · `CustomerController@show`
- **Akses:** login tenant (sesi) · permission `customers-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `customer`

## GET /api/v1/customers/{customer}/history

Riwayat belanja di outlet aktif, poin, dan voucher

- **URL:** `{tenant_url}/api/v1/customers/{customer}/history`
- **Route:** `api.v1.customers.history` · `CustomerController@history`
- **Akses:** login tenant (sesi) · permission `customers-access` · permission `transactions-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Parameter path:** `customer`

`stats`, `recent_transactions`, dan `frequent_products` hanya dari outlet aktif; poin dan voucher milik toko.

## PUT /api/v1/customers/{customer}/membership

Aktifkan atau nonaktifkan member

- **URL:** `{tenant_url}/api/v1/customers/{customer}/membership`
- **Route:** `api.v1.customers.membership` · `CustomerController@membership`
- **Akses:** login tenant (sesi) · permission `customers-edit` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `customer`

`active: false` menonaktifkan member; kode dan poinnya tetap tersimpan.

| Field | Aturan |
|---|---|
| `active` | required, boolean |
| `loyalty_tier` | nullable, string, Rule::in(array_keys($this->loyalty->tiers())) |

Contoh body (JSON):

```json
{
    "active": true,
    "loyalty_tier": null
}
```

## PUT /api/v1/customers/{customer}/segments

Atur segmen manual pelanggan

- **URL:** `{tenant_url}/api/v1/customers/{customer}/segments`
- **Route:** `api.v1.customers.segments` · `CustomerController@syncSegments`
- **Akses:** login tenant (sesi) · permission `customers-edit` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `customer`

Mengganti semua segmen manual pelanggan; array kosong mengeluarkannya dari semua segmen manual.

| Field | Aturan |
|---|---|
| `segment_ids` | present, array |
| `segment_ids.*` | integer, exists:customer_segments,id |

Contoh body (JSON):

```json
{
    "segment_ids": [
        "{{customer_segment}}"
    ]
}
```

## GET /api/v1/documents/receivables/{receivable}

Receivable

- **URL:** `{tenant_url}/api/v1/documents/receivables/{receivable}`
- **Route:** `api.v1.documents.receivables` · `DocumentController@receivable`
- **Akses:** login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** file (PDF/unduhan)
- **Parameter path:** `receivable`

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

Tahan keranjang aktif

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

Daftar pesanan yang ditahan kasir ini

- **URL:** `{tenant_url}/api/v1/held-carts`
- **Route:** `api.v1.held-carts.index` · `HeldCartController@index`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** JSON

## DELETE /api/v1/held-carts/{holdId}

Hapus pesanan yang ditahan

- **URL:** `{tenant_url}/api/v1/held-carts/{holdId}`
- **Route:** `api.v1.held-carts.destroy` · `HeldCartController@destroy`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** lihat controller
- **Parameter path:** `holdId`

## POST /api/v1/held-carts/{holdId}/resume

Lanjutkan pesanan yang ditahan

- **URL:** `{tenant_url}/api/v1/held-carts/{holdId}/resume`
- **Route:** `api.v1.held-carts.resume` · `HeldCartController@resume`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** lihat controller
- **Parameter path:** `holdId`

## GET /api/v1/me

Pengguna, izin, capability, outlet, shift aktif, langganan dan profil toko

- **URL:** `{tenant_url}/api/v1/me`
- **Route:** `api.v1.me` · `MeController@__invoke`
- **Akses:** login tenant (sesi)
- **Respon:** JSON

## GET /api/v1/members

Daftar member, aktif dan nonaktif

- **URL:** `{tenant_url}/api/v1/members`
- **Route:** `api.v1.members.index` · `MemberController@index`
- **Akses:** login tenant (sesi) · permission `customers-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `search` | nullable, string, max:255 |
| `status` | nullable, in:active,inactive |
| `tier` | nullable, string, max:30 |

## GET /api/v1/members/summary

Ringkasan member; omzet dari outlet aktif

- **URL:** `{tenant_url}/api/v1/members/summary`
- **Route:** `api.v1.members.summary` · `MemberController@summary`
- **Akses:** login tenant (sesi) · permission `customers-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

## GET /api/v1/members/tiers

Pilihan tier member

- **URL:** `{tenant_url}/api/v1/members/tiers`
- **Route:** `api.v1.members.tiers` · `MemberController@tiers`
- **Akses:** login tenant (sesi) · permission `customers-access` · permission `customers-create` · permission `customers-edit` · capability `core.customer.manage` · email terverifikasi · langganan aktif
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

## GET /api/v1/pos/context

Data layar kasir: kategori, metode pembayaran, rekening, dan ringkasan shift

- **URL:** `{tenant_url}/api/v1/pos/context`
- **Route:** `api.v1.pos.context` · `PosController@context`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** JSON

## GET /api/v1/pos/products

Cari produk di outlet aktif (nama, barcode, atau SKU)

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

Cari satu barang dari kode yang dipindai (produk, varian, atau satuan)

- **URL:** `{tenant_url}/api/v1/pos/products/lookup`
- **Route:** `api.v1.pos.products.lookup` · `PosController@lookup`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `code` | required, string, max:100 |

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

## GET /api/v1/receivables

Daftar piutang outlet aktif

- **URL:** `{tenant_url}/api/v1/receivables`
- **Route:** `api.v1.receivables.index` · `ReceivableController@index`
- **Akses:** login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

Piutang outlet aktif. `status=overdue` berarti belum lunas dan lewat jatuh tempo.

| Field | Aturan |
|---|---|
| `customer` | nullable, integer |
| `due_from` | nullable, date |
| `due_to` | nullable, date |
| `invoice` | nullable, string, max:100 |
| `status` | nullable, in:unpaid,partial,paid,overdue |

## GET /api/v1/receivables/aging

Umur piutang, pelanggan dengan piutang terbesar, dan tingkat penagihan

- **URL:** `{tenant_url}/api/v1/receivables/aging`
- **Route:** `api.v1.receivables.aging` · `ReceivableController@aging`
- **Akses:** login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

Kelompok `current`, `0-30`, `31-60`, `61-90`, dan `90+` hari setelah jatuh tempo.

## GET /api/v1/receivables/bank-accounts

Rekening untuk menerima pembayaran piutang

- **URL:** `{tenant_url}/api/v1/receivables/bank-accounts`
- **Route:** `api.v1.receivables.bank-accounts` · `ReceivableController@bankAccounts`
- **Akses:** login tenant (sesi) · permission `receivables-pay` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

## GET /api/v1/receivables/customer-statement

Rekap piutang satu pelanggan

- **URL:** `{tenant_url}/api/v1/receivables/customer-statement`
- **Route:** `api.v1.receivables.customer-statement` · `ReceivableController@customerStatement`
- **Akses:** login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `customer_id` | required, integer, exists:customers,id |

## GET /api/v1/receivables/{receivable}

Detail piutang dan pembayarannya

- **URL:** `{tenant_url}/api/v1/receivables/{receivable}`
- **Route:** `api.v1.receivables.show` · `ReceivableController@show`
- **Akses:** login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `receivable`

## PATCH /api/v1/receivables/{receivable}/collection-notes

Simpan catatan penagihan

- **URL:** `{tenant_url}/api/v1/receivables/{receivable}/collection-notes`
- **Route:** `api.v1.receivables.collection-notes` · `ReceivableController@updateCollectionNotes`
- **Akses:** login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `receivable`

| Field | Aturan |
|---|---|
| `collection_notes` | nullable, string, max:2000 |

Contoh body (JSON):

```json
{
    "collection_notes": null
}
```

## POST /api/v1/receivables/{receivable}/pay

Catat pembayaran piutang

- **URL:** `{tenant_url}/api/v1/receivables/{receivable}/pay`
- **Route:** `api.v1.receivables.pay` · `ReceivableController@pay`
- **Akses:** login tenant (sesi) · permission `receivables-pay` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `receivable`
- **Validasi:** `PayReceivableRequest`

422 pada `amount` bila melebihi sisa piutang. Transaksinya menjadi `paid` saat piutang lunas.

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

## POST /api/v1/receivables/{receivable}/share-campaign

Bagikan tagihan piutang lewat WhatsApp

- **URL:** `{tenant_url}/api/v1/receivables/{receivable}/share-campaign`
- **Route:** `api.v1.receivables.share-campaign` · `CrmCampaignController@shareReceivable`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-create` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `receivable`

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

## GET /api/v1/sales-returns

Daftar retur penjualan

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

Ubah draft retur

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

Detail retur dan transaksi asalnya

- **URL:** `{tenant_url}/api/v1/sales-returns/{salesReturn}`
- **Route:** `api.v1.sales-returns.show` · `SalesReturnController@show`
- **Akses:** login tenant (sesi) · permission `sales-returns-access` · capability `core.pos.checkout` · capability `core.returns.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `salesReturn`

## POST /api/v1/sales-returns/{salesReturn}/complete

Selesaikan retur: stok kembali dan uang atau kredit dicatat

- **URL:** `{tenant_url}/api/v1/sales-returns/{salesReturn}/complete`
- **Route:** `api.v1.sales-returns.complete` · `SalesReturnController@complete`
- **Akses:** login tenant (sesi) · permission `sales-returns-complete` · capability `core.pos.checkout` · capability `core.returns.manage` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** lihat controller
- **Parameter path:** `salesReturn`

## POST /api/v1/transactions

Checkout keranjang aktif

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

Riwayat transaksi kasir ini (super-admin: semua kasir)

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

Detail transaksi

- **URL:** `{tenant_url}/api/v1/transactions/{transaction}`
- **Route:** `api.v1.transactions.show` · `TransactionController@show`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `transaction`

## PATCH /api/v1/transactions/{transaction}/confirm-payment

Konfirmasi pembayaran transfer bank atau QR tunai

- **URL:** `{tenant_url}/api/v1/transactions/{transaction}/confirm-payment`
- **Route:** `api.v1.transactions.confirm-payment` · `TransactionController@confirmPayment`
- **Akses:** login tenant (sesi) · permission `transactions-confirm-payment` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `transaction`

## GET /api/v1/transactions/{transaction}/exchange-products

Cari barang pengganti untuk tukar barang (profil retail_store)

- **URL:** `{tenant_url}/api/v1/transactions/{transaction}/exchange-products`
- **Route:** `api.v1.sales-returns.exchange-products` · `SalesReturnController@exchangeProducts`
- **Akses:** login tenant (sesi) · permission `sales-returns-create` · capability `core.pos.checkout` · capability `core.returns.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Parameter path:** `transaction`

| Field | Aturan |
|---|---|
| `search` | required, string, max:100 |

## POST /api/v1/transactions/{transaction}/sales-returns

Buat draft retur atau tukar barang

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

## POST /api/v1/transactions/{transaction}/share-campaign

Bagikan invoice transaksi lewat WhatsApp

- **URL:** `{tenant_url}/api/v1/transactions/{transaction}/share-campaign`
- **Route:** `api.v1.transactions.share-campaign` · `CrmCampaignController@shareTransaction`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-create` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `transaction`
