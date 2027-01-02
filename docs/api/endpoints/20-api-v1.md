# API v1 (FE terpisah)

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

API JSON untuk FE di repo PO-keun-FE (ADR-0008): sesi dan CSRF, tanpa redirect, error berbentuk `{message, code, errors?}`. Kirim `GET /api/v1/auth/form` dulu untuk cookie `XSRF-TOKEN` dan token bot guard, lalu `POST /api/v1/auth/login`.

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| GET | `/api/v1/audit-logs` | Daftar audit log seluruh toko | login tenant (sesi) · permission `audit-logs-access` · capability `core.reports.view` |
| GET | `/api/v1/audit-logs/options` | Pilihan filter audit log | login tenant (sesi) · permission `audit-logs-access` · capability `core.reports.view` |
| GET | `/api/v1/audit-logs/{auditLog}` | Detail audit log, dengan data sebelum dan sesudah | login tenant (sesi) · permission `audit-logs-access` · capability `core.reports.view` |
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
| PUT | `/api/v1/cart/order` | Pilih tipe pesanan dan meja (F&B) | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · capability `fnb.table.manage` · shift kasir aktif |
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
| GET | `/api/v1/customers/options` | Pilihan pelanggan untuk kasir, voucher, dan segmen | login tenant (sesi) · permission `customers-access` · permission `transactions-access` · permission `customer-vouchers-create` · permission `customer-vouchers-update` · permission `customer-segments-update` · permission `reports-access` · permission `profits-access` · capability `core.customer.manage` |
| PUT/PATCH | `/api/v1/customers/{customer}` | Ubah pelanggan | login tenant (sesi) · permission `customers-edit` · capability `core.customer.manage` |
| DELETE | `/api/v1/customers/{customer}` | Hapus pelanggan | login tenant (sesi) · permission `customers-delete` · capability `core.customer.manage` |
| GET | `/api/v1/customers/{customer}` | Detail pelanggan dan segmennya | login tenant (sesi) · permission `customers-access` · capability `core.customer.manage` |
| GET | `/api/v1/customers/{customer}/history` | Riwayat belanja di outlet aktif, poin, dan voucher | login tenant (sesi) · permission `customers-access` · permission `transactions-access` · capability `core.customer.manage` |
| PUT | `/api/v1/customers/{customer}/membership` | Aktifkan atau nonaktifkan member | login tenant (sesi) · permission `customers-edit` · capability `core.customer.manage` |
| PUT | `/api/v1/customers/{customer}/segments` | Atur segmen manual pelanggan | login tenant (sesi) · permission `customers-edit` · capability `core.customer.manage` |
| GET | `/api/v1/dashboard` | Ringkasan dashboard: penjualan, laba, target, produk, stok, pelanggan, dan shift aktif | login tenant (sesi) · permission `dashboard-access` |
| GET | `/api/v1/documents/payables/{payable}` | Payable | login tenant (sesi) · permission `payables-access` · capability `core.purchasing.manage` |
| GET | `/api/v1/documents/receivables/{receivable}` | Receivable | login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` |
| GET | `/api/v1/documents/transactions/{invoice}/invoice` | Invoice | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| GET | `/api/v1/documents/transactions/{invoice}/receipt/{size?}` | Receipt | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| GET | `/api/v1/documents/transactions/{invoice}/shipping` | Shipping | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| POST | `/api/v1/goods-receivings` | Terima barang dari PO | login tenant (sesi) · permission `goods-receivings-create` · capability `core.inventory.manage` |
| GET | `/api/v1/goods-receivings` | Daftar penerimaan barang outlet aktif | login tenant (sesi) · permission `goods-receivings-access` · permission `supplier-returns-create` · capability `core.inventory.manage` |
| GET | `/api/v1/goods-receivings/{goodsReceiving}` | Detail penerimaan barang | login tenant (sesi) · permission `goods-receivings-access` · permission `supplier-returns-create` · capability `core.inventory.manage` |
| POST | `/api/v1/held-carts` | Tahan keranjang aktif | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| GET | `/api/v1/held-carts` | Daftar pesanan yang ditahan kasir ini | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| DELETE | `/api/v1/held-carts/{holdId}` | Hapus pesanan yang ditahan | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| POST | `/api/v1/held-carts/{holdId}/resume` | Lanjutkan pesanan yang ditahan | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| GET | `/api/v1/inventory/products` | Cari produk untuk dokumen stok, dengan stok di outlet aktif | login tenant (sesi) · permission `stock-opnames-create` · permission `stock-transfers-create` · permission `stock-mutations-access` · permission `product-batches-access` · capability `core.inventory.manage` |
| GET | `/api/v1/kitchen/orders` | Pesanan dapur yang belum selesai di outlet aktif | login tenant (sesi) · permission `kitchen-access` · capability `fnb.kitchen.manage` |
| PATCH | `/api/v1/kitchen/orders/{fnbOrderQueue}/status` | Ubah status pesanan dapur | login tenant (sesi) · permission `kitchen-access` · capability `fnb.kitchen.manage` |
| GET | `/api/v1/me` | Pengguna, izin, capability, outlet, shift aktif, langganan dan profil toko | login tenant (sesi) |
| GET | `/api/v1/members` | Daftar member, aktif dan nonaktif | login tenant (sesi) · permission `customers-access` · capability `core.customer.manage` |
| GET | `/api/v1/members/summary` | Ringkasan member; omzet dari outlet aktif | login tenant (sesi) · permission `customers-access` · capability `core.customer.manage` |
| GET | `/api/v1/members/tiers` | Pilihan tier member | login tenant (sesi) · permission `customers-access` · permission `customers-create` · permission `customers-edit` · capability `core.customer.manage` |
| POST | `/api/v1/modifier-groups` | Tambah grup modifier | login tenant (sesi) · permission `modifiers-create` · capability `fnb.modifier.manage` |
| GET | `/api/v1/modifier-groups` | Daftar grup modifier | login tenant (sesi) · permission `modifiers-access` · capability `fnb.modifier.manage` |
| GET | `/api/v1/modifier-groups/products` | Cari produk untuk grup modifier | login tenant (sesi) · permission `modifiers-create` · permission `modifiers-update` · capability `fnb.modifier.manage` |
| PUT | `/api/v1/modifier-groups/{modifierGroup}` | Ubah grup modifier | login tenant (sesi) · permission `modifiers-update` · capability `fnb.modifier.manage` |
| DELETE | `/api/v1/modifier-groups/{modifierGroup}` | Hapus grup modifier | login tenant (sesi) · permission `modifiers-delete` · capability `fnb.modifier.manage` |
| GET | `/api/v1/modifier-groups/{modifierGroup}` | Detail grup modifier | login tenant (sesi) · permission `modifiers-access` · permission `modifiers-update` · capability `fnb.modifier.manage` |
| GET | `/api/v1/notifications` | Notifikasi stok habis, piutang dan hutang jatuh tempo | login tenant (sesi) |
| POST | `/api/v1/notifications/low-stock/read` | Tandai satu notifikasi stok sudah dibaca | login tenant (sesi) |
| POST | `/api/v1/notifications/low-stock/read-all` | Tandai semua notifikasi stok sudah dibaca | login tenant (sesi) |
| POST | `/api/v1/outlets` | Tambah outlet | login tenant (sesi) · permission `outlets-create` · capability `core.outlet.manage` |
| GET | `/api/v1/outlets` | Daftar outlet toko | login tenant (sesi) · permission `outlets-access` · capability `core.outlet.manage` |
| GET | `/api/v1/outlets/options` | Pilihan pengguna dan profil bisnis untuk form outlet | login tenant (sesi) · permission `outlets-create` · permission `outlets-update` · capability `core.outlet.manage` |
| POST | `/api/v1/outlets/switch` | Ganti outlet aktif | login tenant (sesi) |
| PUT/PATCH | `/api/v1/outlets/{outlet}` | Ubah outlet | login tenant (sesi) · permission `outlets-update` · capability `core.outlet.manage` |
| DELETE | `/api/v1/outlets/{outlet}` | Hapus outlet | login tenant (sesi) · permission `outlets-delete` · capability `core.outlet.manage` |
| GET | `/api/v1/outlets/{outlet}` | Detail outlet, penggunanya, dan riwayat profil bisnis | login tenant (sesi) · permission `outlets-access` · capability `core.outlet.manage` |
| POST | `/api/v1/payables` | Catat hutang manual | login tenant (sesi) · permission `payables-access` · capability `core.purchasing.manage` |
| GET | `/api/v1/payables` | Daftar hutang | login tenant (sesi) · permission `payables-access` · capability `core.purchasing.manage` |
| GET | `/api/v1/payables/bank-accounts` | Rekening untuk membayar hutang | login tenant (sesi) · permission `payables-pay` · capability `core.purchasing.manage` |
| GET | `/api/v1/payables/supplier-statement` | Rekap hutang satu supplier | login tenant (sesi) · permission `payables-access` · capability `core.purchasing.manage` |
| GET | `/api/v1/payables/{payable}` | Detail hutang dan pembayarannya | login tenant (sesi) · permission `payables-access` · capability `core.purchasing.manage` |
| POST | `/api/v1/payables/{payable}/pay` | Bayar hutang | login tenant (sesi) · permission `payables-pay` · capability `core.purchasing.manage` |
| GET | `/api/v1/permissions` | Semua izin yang bisa diberikan ke peran | login tenant (sesi) · permission `permissions-access` · permission `roles-access` |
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
| GET | `/api/v1/product-batches` | Batch dan tanggal kedaluwarsa barang yang diterima | login tenant (sesi) · permission `product-batches-access` · capability `core.inventory.manage` |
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
| GET | `/api/v1/public/orders/{token}` | Status pesanan dan struk | publik · capability `fnb.qr_order.checkout` · throttle:qr-order |
| GET | `/api/v1/public/qr/{qr_uuid}` | Buka sesi meja dari QR | publik · capability `fnb.qr_order.checkout` · throttle:qr-order |
| GET | `/api/v1/public/queue-display/{display_token}` | Isi layar antrean | publik · capability `fnb.queue.manage` · throttle:queue-display |
| POST | `/api/v1/public/table-sessions/{session}/checkout` | Kirim pesanan dari sesi meja | publik · capability `fnb.qr_order.checkout` · throttle:qr-order |
| GET | `/api/v1/public/table-sessions/{session}/menu` | Menu untuk sesi meja | publik · capability `fnb.qr_order.checkout` · throttle:qr-order |
| POST | `/api/v1/purchase-orders` | Buat PO | login tenant (sesi) · permission `purchase-orders-create` · capability `core.purchasing.manage` |
| GET | `/api/v1/purchase-orders` | Daftar PO | login tenant (sesi) · permission `purchase-orders-access` · permission `goods-receivings-create` · capability `core.purchasing.manage` |
| GET | `/api/v1/purchase-orders/{purchaseOrder}` | Detail PO, dengan sisa yang belum diterima dan hutangnya | login tenant (sesi) · permission `purchase-orders-access` · permission `goods-receivings-create` · capability `core.purchasing.manage` |
| POST | `/api/v1/purchase-orders/{purchaseOrder}/cancel` | Batalkan PO | login tenant (sesi) · permission `purchase-orders-update` · capability `core.purchasing.manage` |
| POST | `/api/v1/purchase-orders/{purchaseOrder}/place` | Pesan PO ke supplier | login tenant (sesi) · permission `purchase-orders-update` · capability `core.purchasing.manage` |
| GET | `/api/v1/purchasing/products` | Pilihan produk untuk PO dan retur supplier | login tenant (sesi) · permission `purchase-orders-create` · permission `supplier-returns-create` · capability `core.purchasing.manage` |
| GET | `/api/v1/purchasing/suppliers` | Pilihan supplier untuk form dan filter pembelian | login tenant (sesi) · permission `purchase-orders-access` · permission `purchase-orders-create` · permission `supplier-returns-access` · permission `supplier-returns-create` · permission `payables-access` · capability `core.purchasing.manage` |
| GET | `/api/v1/queue-display` | Link layar antrean outlet aktif | login tenant (sesi) · permission `kitchen-access` · permission `tables-update` · capability `fnb.queue.manage` |
| POST | `/api/v1/queue-display/token` | Buat token layar antrean baru | login tenant (sesi) · permission `tables-update` · capability `fnb.queue.manage` |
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
| GET | `/api/v1/reports/insights` | Wawasan penjualan: jam ramai, produk, margin, kasir, stok, promo, loyalti, dan CRM | login tenant (sesi) · permission `reports-access` · capability `core.pos.checkout` · capability `core.reports.view` |
| GET | `/api/v1/reports/options` | Pilihan filter laporan | login tenant (sesi) · permission `reports-access` · permission `profits-access` · permission `retail-reports-access` · capability `core.pos.checkout` · capability `core.reports.view` |
| GET | `/api/v1/reports/profits` | Ringkasan laporan laba | login tenant (sesi) · permission `profits-access` · capability `core.pos.checkout` · capability `core.reports.view` |
| GET | `/api/v1/reports/profits/transactions` | Transaksi di laporan laba | login tenant (sesi) · permission `profits-access` · capability `core.pos.checkout` · capability `core.reports.view` |
| GET | `/api/v1/reports/retail` | Ringkasan laporan retail dan perbandingan outlet | login tenant (sesi) · permission `retail-reports-access` · capability `retail.reports.view` |
| GET | `/api/v1/reports/retail/items` | Penjualan, margin, dan retur per SKU atau varian | login tenant (sesi) · permission `retail-reports-access` · capability `retail.reports.view` |
| GET | `/api/v1/reports/sales` | Ringkasan laporan penjualan | login tenant (sesi) · permission `reports-access` · capability `core.pos.checkout` · capability `core.reports.view` |
| GET | `/api/v1/reports/sales/transactions` | Transaksi di laporan penjualan | login tenant (sesi) · permission `reports-access` · capability `core.pos.checkout` · capability `core.reports.view` |
| POST | `/api/v1/reservations` | Tambah reservasi | login tenant (sesi) · permission `reservations-access` · permission `reservations-create` · capability `fnb.reservation.manage` |
| GET | `/api/v1/reservations` | Daftar reservasi di outlet aktif | login tenant (sesi) · permission `reservations-access` · capability `fnb.reservation.manage` |
| GET | `/api/v1/reservations/tables` | Pilihan meja untuk reservasi | login tenant (sesi) · permission `reservations-access` · capability `fnb.reservation.manage` |
| PATCH | `/api/v1/reservations/{fnbReservation}/status` | Ubah status reservasi | login tenant (sesi) · permission `reservations-access` · permission `reservations-update` · capability `fnb.reservation.manage` |
| POST | `/api/v1/roles` | Tambah peran | login tenant (sesi) · permission `roles-create` · konfirmasi password terbaru |
| GET | `/api/v1/roles` | Daftar peran dan izinnya | login tenant (sesi) · permission `roles-access` |
| GET | `/api/v1/roles/options` | Pilihan peran untuk form pengguna | login tenant (sesi) · permission `roles-access` · permission `users-create` · permission `users-update` |
| PUT/PATCH | `/api/v1/roles/{role}` | Ubah peran dan izinnya | login tenant (sesi) · permission `roles-update` · konfirmasi password terbaru |
| DELETE | `/api/v1/roles/{role}` | Hapus peran | login tenant (sesi) · permission `roles-delete` · konfirmasi password terbaru |
| GET | `/api/v1/roles/{role}` | Detail peran | login tenant (sesi) · permission `roles-access` |
| GET | `/api/v1/sales-returns` | Daftar retur penjualan | login tenant (sesi) · permission `sales-returns-access` · capability `core.pos.checkout` · capability `core.returns.manage` |
| PATCH | `/api/v1/sales-returns/{salesReturn}` | Ubah draft retur | login tenant (sesi) · permission `sales-returns-create` · capability `core.pos.checkout` · capability `core.returns.manage` |
| GET | `/api/v1/sales-returns/{salesReturn}` | Detail retur dan transaksi asalnya | login tenant (sesi) · permission `sales-returns-access` · capability `core.pos.checkout` · capability `core.returns.manage` |
| POST | `/api/v1/sales-returns/{salesReturn}/complete` | Selesaikan retur: stok kembali dan uang atau kredit dicatat | login tenant (sesi) · permission `sales-returns-complete` · capability `core.pos.checkout` · capability `core.returns.manage` · shift kasir aktif |
| POST | `/api/v1/settings/bank-accounts` | Tambah rekening bank | login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · konfirmasi password terbaru |
| GET | `/api/v1/settings/bank-accounts` | Daftar rekening bank, sesuai urutan tampil | login tenant (sesi) · permission `payment-settings-access` · capability `core.pos.checkout` |
| PUT | `/api/v1/settings/bank-accounts/order` | Atur urutan tampil rekening bank | login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · konfirmasi password terbaru |
| PUT | `/api/v1/settings/bank-accounts/{bankAccount}` | Ubah rekening bank | login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · konfirmasi password terbaru |
| DELETE | `/api/v1/settings/bank-accounts/{bankAccount}` | Hapus rekening bank | login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · konfirmasi password terbaru |
| GET | `/api/v1/settings/bank-accounts/{bankAccount}` | Detail rekening bank | login tenant (sesi) · permission `payment-settings-access` · capability `core.pos.checkout` |
| PATCH | `/api/v1/settings/bank-accounts/{bankAccount}/toggle` | Aktifkan atau nonaktifkan rekening bank | login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · konfirmasi password terbaru |
| PUT | `/api/v1/settings/loyalty` | Ubah pengaturan loyalti dan hitung ulang tier member | login tenant (sesi) · permission `settings-update` |
| GET | `/api/v1/settings/loyalty` | Pengaturan loyalti | login tenant (sesi) · permission `settings-access` |
| PUT | `/api/v1/settings/payments` | Ubah pengaturan pembayaran | login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · konfirmasi password terbaru |
| GET | `/api/v1/settings/payments` | Pengaturan pembayaran, tanpa rahasia gateway | login tenant (sesi) · permission `payment-settings-access` · capability `core.pos.checkout` |
| PUT | `/api/v1/settings/store` | Ubah profil toko | login tenant (sesi) · permission `settings-update` |
| GET | `/api/v1/settings/store` | Profil toko | login tenant (sesi) · permission `settings-access` |
| PUT | `/api/v1/settings/target` | Ubah target penjualan bulanan | login tenant (sesi) · permission `settings-update` |
| GET | `/api/v1/settings/target` | Target penjualan bulanan | login tenant (sesi) · permission `settings-access` |
| GET | `/api/v1/stock-mutations` | Riwayat mutasi stok outlet aktif | login tenant (sesi) · permission `stock-mutations-access` · capability `core.inventory.manage` |
| POST | `/api/v1/stock-opnames` | Mulai stock opname | login tenant (sesi) · permission `stock-opnames-create` · capability `core.inventory.manage` |
| GET | `/api/v1/stock-opnames` | Daftar stock opname outlet aktif | login tenant (sesi) · permission `stock-opnames-access` · capability `core.inventory.manage` |
| PATCH | `/api/v1/stock-opnames/{stockOpname}` | Ubah catatan stock opname | login tenant (sesi) · permission `stock-opnames-create` · capability `core.inventory.manage` |
| GET | `/api/v1/stock-opnames/{stockOpname}` | Detail stock opname | login tenant (sesi) · permission `stock-opnames-access` · capability `core.inventory.manage` |
| POST | `/api/v1/stock-opnames/{stockOpname}/finalize` | Selesaikan stock opname | login tenant (sesi) · permission `stock-opnames-finalize` · capability `core.inventory.manage` |
| POST | `/api/v1/stock-opnames/{stockOpname}/items` | Tambah produk ke stock opname | login tenant (sesi) · permission `stock-opnames-create` · capability `core.inventory.manage` |
| PATCH | `/api/v1/stock-opnames/{stockOpname}/items/{item}` | Isi hitungan fisik satu produk | login tenant (sesi) · permission `stock-opnames-create` · capability `core.inventory.manage` |
| POST | `/api/v1/stock-transfers` | Buat transfer stok dari outlet aktif | login tenant (sesi) · permission `stock-transfers-create` · capability `core.inventory.manage` |
| GET | `/api/v1/stock-transfers` | Daftar transfer stok dari dan ke outlet aktif | login tenant (sesi) · permission `stock-transfers-access` · capability `core.inventory.manage` |
| GET | `/api/v1/stock-transfers/outlets` | Outlet tujuan yang bisa dipilih | login tenant (sesi) · permission `stock-transfers-create` · capability `core.inventory.manage` |
| GET | `/api/v1/stock-transfers/{stockTransfer}` | Detail transfer stok | login tenant (sesi) · permission `stock-transfers-access` · capability `core.inventory.manage` |
| POST | `/api/v1/stock-transfers/{stockTransfer}/cancel` | Batalkan transfer yang belum dikirim | login tenant (sesi) · permission `stock-transfers-cancel` · capability `core.inventory.manage` |
| POST | `/api/v1/stock-transfers/{stockTransfer}/receive` | Terima transfer: stok masuk ke outlet tujuan | login tenant (sesi) · permission `stock-transfers-receive` · capability `core.inventory.manage` |
| POST | `/api/v1/stock-transfers/{stockTransfer}/send` | Kirim transfer: stok keluar dari outlet asal | login tenant (sesi) · permission `stock-transfers-send` · capability `core.inventory.manage` |
| GET | `/api/v1/subscription` | Status langganan toko dan batas paketnya | login tenant (sesi) |
| POST | `/api/v1/supplier-returns` | Buat retur supplier | login tenant (sesi) · permission `supplier-returns-create` · capability `core.purchasing.manage` |
| GET | `/api/v1/supplier-returns` | Daftar retur supplier outlet aktif | login tenant (sesi) · permission `supplier-returns-access` · capability `core.purchasing.manage` |
| GET | `/api/v1/supplier-returns/{supplierReturn}` | Detail retur supplier | login tenant (sesi) · permission `supplier-returns-access` · capability `core.purchasing.manage` |
| POST | `/api/v1/supplier-returns/{supplierReturn}/cancel` | Batalkan retur yang masih draft | login tenant (sesi) · permission `supplier-returns-update` · capability `core.purchasing.manage` |
| POST | `/api/v1/supplier-returns/{supplierReturn}/complete` | Selesaikan retur: stok keluar dan hutang berkurang | login tenant (sesi) · permission `supplier-returns-update` · capability `core.purchasing.manage` |
| POST | `/api/v1/suppliers` | Tambah supplier | login tenant (sesi) · permission `suppliers-access` · capability `core.purchasing.manage` |
| GET | `/api/v1/suppliers` | Daftar supplier | login tenant (sesi) · permission `suppliers-access` · capability `core.purchasing.manage` |
| PUT/PATCH | `/api/v1/suppliers/{supplier}` | Ubah supplier | login tenant (sesi) · permission `suppliers-access` · capability `core.purchasing.manage` |
| DELETE | `/api/v1/suppliers/{supplier}` | Hapus supplier | login tenant (sesi) · permission `suppliers-access` · capability `core.purchasing.manage` |
| GET | `/api/v1/suppliers/{supplier}` | Detail supplier | login tenant (sesi) · permission `suppliers-access` · capability `core.purchasing.manage` |
| POST | `/api/v1/tables` | Tambah meja dengan QR baru | login tenant (sesi) · permission `tables-create` · capability `fnb.table.manage` |
| GET | `/api/v1/tables` | Daftar meja di outlet aktif | login tenant (sesi) · permission `tables-access` · capability `fnb.table.manage` |
| PUT | `/api/v1/tables/{table}` | Ubah nama, kapasitas, dan lokasi meja | login tenant (sesi) · permission `tables-update` · capability `fnb.table.manage` |
| POST | `/api/v1/tables/{table}/activate` | Aktifkan kembali meja | login tenant (sesi) · permission `tables-update` · capability `fnb.table.manage` |
| POST | `/api/v1/tables/{table}/deactivate` | Nonaktifkan meja | login tenant (sesi) · permission `tables-update` · capability `fnb.table.manage` |
| GET | `/api/v1/tables/{table}/qr` | Unduh gambar QR meja (SVG atau PNG) | login tenant (sesi) · permission `tables-access` · capability `fnb.table.manage` |
| POST | `/api/v1/tables/{table}/regenerate-qr` | Buat QR baru untuk meja | login tenant (sesi) · permission `tables-update` · capability `fnb.table.manage` |
| POST | `/api/v1/transactions` | Checkout keranjang aktif | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · shift kasir aktif |
| GET | `/api/v1/transactions` | Riwayat transaksi kasir ini (super-admin: semua kasir) | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| GET | `/api/v1/transactions/{transaction}` | Detail transaksi | login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` |
| PATCH | `/api/v1/transactions/{transaction}/confirm-payment` | Konfirmasi pembayaran transfer bank atau QR tunai | login tenant (sesi) · permission `transactions-confirm-payment` · capability `core.pos.checkout` · konfirmasi password terbaru |
| GET | `/api/v1/transactions/{transaction}/exchange-products` | Cari barang pengganti untuk tukar barang (profil retail_store) | login tenant (sesi) · permission `sales-returns-create` · capability `core.pos.checkout` · capability `core.returns.manage` |
| POST | `/api/v1/transactions/{transaction}/sales-returns` | Buat draft retur atau tukar barang | login tenant (sesi) · permission `sales-returns-create` · capability `core.pos.checkout` · capability `core.returns.manage` |
| POST | `/api/v1/transactions/{transaction}/share-campaign` | Bagikan invoice transaksi lewat WhatsApp | login tenant (sesi) · permission `crm-campaigns-create` · capability `core.customer.manage` |
| POST | `/api/v1/users` | Tambah pengguna | login tenant (sesi) · permission `users-create` · konfirmasi password terbaru |
| GET | `/api/v1/users` | Daftar pengguna | login tenant (sesi) · permission `users-access` |
| PUT/PATCH | `/api/v1/users/{user}` | Ubah pengguna | login tenant (sesi) · permission `users-update` · konfirmasi password terbaru |
| DELETE | `/api/v1/users/{user}` | Hapus pengguna | login tenant (sesi) · permission `users-delete` · konfirmasi password terbaru |
| GET | `/api/v1/users/{user}` | Detail pengguna | login tenant (sesi) · permission `users-access` |

## GET /api/v1/audit-logs

Daftar audit log seluruh toko

- **URL:** `{tenant_url}/api/v1/audit-logs`
- **Route:** `api.v1.audit-logs.index` · `AuditLogController@index`
- **Akses:** login tenant (sesi) · permission `audit-logs-access` · capability `core.reports.view` · email terverifikasi · langganan aktif
- **Respon:** JSON

Catatan seluruh toko, bukan per outlet.

| Field | Aturan |
|---|---|
| `date_from` | nullable, date_format:Y-m-d |
| `date_to` | nullable, date_format:Y-m-d, after_or_equal:date_from |
| `event` | nullable, string, max:100 |
| `module` | nullable, string, max:100 |
| `search` | nullable, string, max:255 |
| `user_id` | nullable, integer |

## GET /api/v1/audit-logs/options

Pilihan filter audit log

- **URL:** `{tenant_url}/api/v1/audit-logs/options`
- **Route:** `api.v1.audit-logs.options` · `AuditLogController@options`
- **Akses:** login tenant (sesi) · permission `audit-logs-access` · capability `core.reports.view` · email terverifikasi · langganan aktif
- **Respon:** JSON

## GET /api/v1/audit-logs/{auditLog}

Detail audit log, dengan data sebelum dan sesudah

- **URL:** `{tenant_url}/api/v1/audit-logs/{auditLog}`
- **Route:** `api.v1.audit-logs.show` · `AuditLogController@show`
- **Akses:** login tenant (sesi) · permission `audit-logs-access` · capability `core.reports.view` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Parameter path:** `auditLog`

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

Harga selalu dari server. `product_variant_id` dan `product_unit_id` berasal dari `GET /api/v1/pos/products/lookup` atau `units` di `GET /api/v1/pos/products`. F&B: `modifier_ids` berasal dari `modifier_groups` produk (grup wajib harus dipilih), `note` paling panjang 200 karakter. Produk yang sama dengan modifier atau catatan berbeda menjadi baris berbeda. Toko retail: mengirim `modifier_ids` atau `note` dijawab 403 `capability_unavailable`.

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

## PUT /api/v1/cart/order

Pilih tipe pesanan dan meja (F&B)

- **URL:** `{tenant_url}/api/v1/cart/order`
- **Route:** `api.v1.cart.order` · `CartController@order`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · capability `fnb.table.manage` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** lihat controller

Tipe pesanan dan meja keranjang aktif, hanya F&B. `order_type`: `dine_in`, `takeaway`, atau `null` untuk mengosongkan. `table_id` opsional, hanya untuk `dine_in`, dan harus meja aktif di outlet ini (`tables` di `GET /api/v1/pos/context`). Ikut ditahan dan dilanjutkan bersama keranjang, lalu disimpan di transaksi.

| Field | Aturan |
|---|---|
| `order_type` | present, nullable, string, in:dine_in,takeaway |
| `table_id` | nullable, integer |

Contoh body (JSON):

```json
{
    "order_type": "dine_in",
    "table_id": 1
}
```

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
- **Respon:** lihat controller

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
- **Respon:** lihat controller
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
- **Akses:** login tenant (sesi) · permission `customers-access` · permission `transactions-access` · permission `customer-vouchers-create` · permission `customer-vouchers-update` · permission `customer-segments-update` · permission `reports-access` · permission `profits-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller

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

## GET /api/v1/dashboard

Ringkasan dashboard: penjualan, laba, target, produk, stok, pelanggan, dan shift aktif

- **URL:** `{tenant_url}/api/v1/dashboard`
- **Route:** `api.v1.dashboard` · `DashboardController@__invoke`
- **Akses:** login tenant (sesi) · permission `dashboard-access` · email terverifikasi · langganan aktif
- **Respon:** JSON

Angka outlet aktif. `outlet=all` hanya berlaku untuk super-admin; untuk pengguna lain diabaikan.

| Field | Aturan |
|---|---|
| `business_profile` | nullable, string, max:50 |
| `outlet` | nullable, in:all |

## GET /api/v1/documents/payables/{payable}

Payable

- **URL:** `{tenant_url}/api/v1/documents/payables/{payable}`
- **Route:** `api.v1.documents.payables` · `DocumentController@payable`
- **Akses:** login tenant (sesi) · permission `payables-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** file (PDF/unduhan)
- **Parameter path:** `payable`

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

## POST /api/v1/goods-receivings

Terima barang dari PO

- **URL:** `{tenant_url}/api/v1/goods-receivings`
- **Route:** `api.v1.goods-receivings.store` · `GoodsReceivingController@store`
- **Akses:** login tenant (sesi) · permission `goods-receivings-create` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Validasi:** `StoreGoodsReceivingRequest`

PO harus `ordered` atau `partial_received`. Jumlah melebihi sisa pesanan: 422. Satu item PO boleh ditulis beberapa kali untuk batch yang berbeda. Stok masuk ke outlet aktif dan nilainya menambah hutang PO.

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

## GET /api/v1/goods-receivings

Daftar penerimaan barang outlet aktif

- **URL:** `{tenant_url}/api/v1/goods-receivings`
- **Route:** `api.v1.goods-receivings.index` · `GoodsReceivingController@index`
- **Akses:** login tenant (sesi) · permission `goods-receivings-access` · permission `supplier-returns-create` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `purchase_order_id` | nullable, integer |
| `search` | nullable, string, max:255 |
| `supplier_id` | nullable, integer |

## GET /api/v1/goods-receivings/{goodsReceiving}

Detail penerimaan barang

- **URL:** `{tenant_url}/api/v1/goods-receivings/{goodsReceiving}`
- **Route:** `api.v1.goods-receivings.show` · `GoodsReceivingController@show`
- **Akses:** login tenant (sesi) · permission `goods-receivings-access` · permission `supplier-returns-create` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `goodsReceiving`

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

## GET /api/v1/inventory/products

Cari produk untuk dokumen stok, dengan stok di outlet aktif

- **URL:** `{tenant_url}/api/v1/inventory/products`
- **Route:** `api.v1.inventory.products` · `InventoryProductController@index`
- **Akses:** login tenant (sesi) · permission `stock-opnames-create` · permission `stock-transfers-create` · permission `stock-mutations-access` · permission `product-batches-access` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller

`stock` adalah stok di outlet aktif. Untuk produk yang dicatat per batch, `requires_batch_tracking` bernilai true.

| Field | Aturan |
|---|---|
| `search` | nullable, string, max:255 |

## GET /api/v1/kitchen/orders

Pesanan dapur yang belum selesai di outlet aktif

- **URL:** `{tenant_url}/api/v1/kitchen/orders`
- **Route:** `api.v1.kitchen.orders.index` · `KitchenController@index`
- **Akses:** login tenant (sesi) · permission `kitchen-access` · capability `fnb.kitchen.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

Pesanan QR dan kasir yang belum selesai di outlet aktif: yang sudah dibayar, dan yang dijual kasir sebagai "bayar nanti". `order_type` hanya terisi untuk pesanan kasir. Dipanggil berkala oleh layar dapur.

## PATCH /api/v1/kitchen/orders/{fnbOrderQueue}/status

Ubah status pesanan dapur

- **URL:** `{tenant_url}/api/v1/kitchen/orders/{fnbOrderQueue}/status`
- **Route:** `api.v1.kitchen.orders.status.update` · `KitchenController@updateStatus`
- **Akses:** login tenant (sesi) · permission `kitchen-access` · capability `fnb.kitchen.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Parameter path:** `fnbOrderQueue`

Urutan: `queued`, `preparing`, `ready`, `served`; `cancelled` dari status mana pun yang belum selesai. Melompat: 422.

| Field | Aturan |
|---|---|
| `status` | required, in:queued,preparing,ready,served,cancelled |

Contoh body (JSON):

```json
{
    "status": "queued"
}
```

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

## POST /api/v1/modifier-groups

Tambah grup modifier

- **URL:** `{tenant_url}/api/v1/modifier-groups`
- **Route:** `api.v1.modifier-groups.store` · `ModifierGroupController@store`
- **Akses:** login tenant (sesi) · permission `modifiers-create` · capability `fnb.modifier.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Validasi:** `ModifierGroupRequest`

| Field | Aturan |
|---|---|
| `is_required` | nullable, boolean |
| `max_select` | required, integer, min:1, max:1000, gte:min_select |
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

## GET /api/v1/modifier-groups

Daftar grup modifier

- **URL:** `{tenant_url}/api/v1/modifier-groups`
- **Route:** `api.v1.modifier-groups.index` · `ModifierGroupController@index`
- **Akses:** login tenant (sesi) · permission `modifiers-access` · capability `fnb.modifier.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `search` | nullable, string, max:255 |

## GET /api/v1/modifier-groups/products

Cari produk untuk grup modifier

- **URL:** `{tenant_url}/api/v1/modifier-groups/products`
- **Route:** `api.v1.modifier-groups.products` · `ModifierGroupController@products`
- **Akses:** login tenant (sesi) · permission `modifiers-create` · permission `modifiers-update` · capability `fnb.modifier.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `search` | nullable, string, max:255 |

## PUT /api/v1/modifier-groups/{modifierGroup}

Ubah grup modifier

- **URL:** `{tenant_url}/api/v1/modifier-groups/{modifierGroup}`
- **Route:** `api.v1.modifier-groups.update` · `ModifierGroupController@update`
- **Akses:** login tenant (sesi) · permission `modifiers-update` · capability `fnb.modifier.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `modifierGroup`
- **Validasi:** `ModifierGroupRequest`

Mengganti seluruh isi grup. Pilihan dengan nama yang sama mempertahankan `id`-nya, jadi keranjang dan pesanan yang ditahan memakai harga baru; pilihan yang dihapus atau dinonaktifkan membuat checkout-nya ditolak. Pesanan lama tidak berubah.

| Field | Aturan |
|---|---|
| `is_required` | nullable, boolean |
| `max_select` | required, integer, min:1, max:1000, gte:min_select |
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

## DELETE /api/v1/modifier-groups/{modifierGroup}

Hapus grup modifier

- **URL:** `{tenant_url}/api/v1/modifier-groups/{modifierGroup}`
- **Route:** `api.v1.modifier-groups.destroy` · `ModifierGroupController@destroy`
- **Akses:** login tenant (sesi) · permission `modifiers-delete` · capability `fnb.modifier.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `modifierGroup`

## GET /api/v1/modifier-groups/{modifierGroup}

Detail grup modifier

- **URL:** `{tenant_url}/api/v1/modifier-groups/{modifierGroup}`
- **Route:** `api.v1.modifier-groups.show` · `ModifierGroupController@show`
- **Akses:** login tenant (sesi) · permission `modifiers-access` · permission `modifiers-update` · capability `fnb.modifier.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `modifierGroup`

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

## POST /api/v1/outlets

Tambah outlet

- **URL:** `{tenant_url}/api/v1/outlets`
- **Route:** `api.v1.outlets.store` · `OutletController@store`
- **Akses:** login tenant (sesi) · permission `outlets-create` · capability `core.outlet.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Validasi:** `OutletRequest`

422 pada `name` bila batas outlet paket tercapai.

| Field | Aturan |
|---|---|
| `active` | boolean |
| `address` | nullable, string, max:1000 |
| `business_profile` | nullable, string, Rule::in(app(OutletService::class)->enabledProfiles()) |
| `code` | required, string, max:32, alpha_dash, Rule::unique('outlets', 'code')->ignore($outlet?->id) |
| `name` | required, string, max:255 |
| `phone` | nullable, string, max:32 |
| `user_ids` | nullable, array |
| `user_ids.*` | integer, exists:users,id |

Contoh body (JSON):

```json
{
    "active": true,
    "address": null,
    "business_profile": null,
    "code": "TEST-001",
    "name": "Contoh Name",
    "phone": null,
    "user_ids": [
        "{{user}}"
    ]
}
```

## GET /api/v1/outlets

Daftar outlet toko

- **URL:** `{tenant_url}/api/v1/outlets`
- **Route:** `api.v1.outlets.index` · `OutletController@index`
- **Akses:** login tenant (sesi) · permission `outlets-access` · capability `core.outlet.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

## GET /api/v1/outlets/options

Pilihan pengguna dan profil bisnis untuk form outlet

- **URL:** `{tenant_url}/api/v1/outlets/options`
- **Route:** `api.v1.outlets.options` · `OutletController@options`
- **Akses:** login tenant (sesi) · permission `outlets-create` · permission `outlets-update` · capability `core.outlet.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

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

## PUT|PATCH /api/v1/outlets/{outlet}

Ubah outlet

- **URL:** `{tenant_url}/api/v1/outlets/{outlet}`
- **Route:** `api.v1.outlets.update` · `OutletController@update`
- **Akses:** login tenant (sesi) · permission `outlets-update` · capability `core.outlet.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `outlet`
- **Validasi:** `OutletRequest`

`user_ids` dan `active` yang tidak dikirim tidak berubah; `business_profile` yang tidak dikirim kembali mengikuti profil toko.

| Field | Aturan |
|---|---|
| `active` | boolean |
| `address` | nullable, string, max:1000 |
| `business_profile` | nullable, string, Rule::in(app(OutletService::class)->enabledProfiles()) |
| `code` | required, string, max:32, alpha_dash, Rule::unique('outlets', 'code')->ignore($outlet?->id) |
| `name` | required, string, max:255 |
| `phone` | nullable, string, max:32 |
| `user_ids` | nullable, array |
| `user_ids.*` | integer, exists:users,id |

Contoh body (JSON):

```json
{
    "active": true,
    "address": null,
    "business_profile": null,
    "code": "TEST-001",
    "name": "Contoh Name",
    "phone": null,
    "user_ids": [
        "{{user}}"
    ]
}
```

## DELETE /api/v1/outlets/{outlet}

Hapus outlet

- **URL:** `{tenant_url}/api/v1/outlets/{outlet}`
- **Route:** `api.v1.outlets.destroy` · `OutletController@destroy`
- **Akses:** login tenant (sesi) · permission `outlets-delete` · capability `core.outlet.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `outlet`

## GET /api/v1/outlets/{outlet}

Detail outlet, penggunanya, dan riwayat profil bisnis

- **URL:** `{tenant_url}/api/v1/outlets/{outlet}`
- **Route:** `api.v1.outlets.show` · `OutletController@show`
- **Akses:** login tenant (sesi) · permission `outlets-access` · capability `core.outlet.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `outlet`

## POST /api/v1/payables

Catat hutang manual

- **URL:** `{tenant_url}/api/v1/payables`
- **Route:** `api.v1.payables.store` · `PayableController@store`
- **Akses:** login tenant (sesi) · permission `payables-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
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

## GET /api/v1/payables

Daftar hutang

- **URL:** `{tenant_url}/api/v1/payables`
- **Route:** `api.v1.payables.index` · `PayableController@index`
- **Akses:** login tenant (sesi) · permission `payables-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

Hutang milik toko, sama di semua outlet. `status` mengikuti jatuh tempo: hutang yang belum lunas menjadi `overdue` dengan sendirinya.

| Field | Aturan |
|---|---|
| `due_from` | nullable, date |
| `due_to` | nullable, date |
| `invoice` | nullable, string, max:100 |
| `status` | nullable, in:unpaid,partial,paid,overdue |
| `supplier` | nullable, integer |

## GET /api/v1/payables/bank-accounts

Rekening untuk membayar hutang

- **URL:** `{tenant_url}/api/v1/payables/bank-accounts`
- **Route:** `api.v1.payables.bank-accounts` · `PayableController@bankAccounts`
- **Akses:** login tenant (sesi) · permission `payables-pay` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

## GET /api/v1/payables/supplier-statement

Rekap hutang satu supplier

- **URL:** `{tenant_url}/api/v1/payables/supplier-statement`
- **Route:** `api.v1.payables.supplier-statement` · `PayableController@supplierStatement`
- **Akses:** login tenant (sesi) · permission `payables-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `supplier_id` | required, integer, exists:suppliers,id |

## GET /api/v1/payables/{payable}

Detail hutang dan pembayarannya

- **URL:** `{tenant_url}/api/v1/payables/{payable}`
- **Route:** `api.v1.payables.show` · `PayableController@show`
- **Akses:** login tenant (sesi) · permission `payables-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `payable`

## POST /api/v1/payables/{payable}/pay

Bayar hutang

- **URL:** `{tenant_url}/api/v1/payables/{payable}/pay`
- **Route:** `api.v1.payables.pay` · `PayableController@pay`
- **Akses:** login tenant (sesi) · permission `payables-pay` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `payable`
- **Validasi:** `PayPayableRequest`

Nominal melebihi sisa hutang: 422. Respons berisi hutang setelah pembayaran.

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

## GET /api/v1/permissions

Semua izin yang bisa diberikan ke peran

- **URL:** `{tenant_url}/api/v1/permissions`
- **Route:** `api.v1.permissions.index` · `RoleController@permissions`
- **Akses:** login tenant (sesi) · permission `permissions-access` · permission `roles-access` · email terverifikasi · langganan aktif
- **Respon:** JSON

Semua izin tanpa halaman, untuk form peran.

| Field | Aturan |
|---|---|
| `search` | nullable, string, max:255 |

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
- **Respon:** lihat controller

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
- **Respon:** lihat controller

## DELETE /api/v1/product-attributes/{productAttribute}

Hapus atribut varian

- **URL:** `{tenant_url}/api/v1/product-attributes/{productAttribute}`
- **Route:** `api.v1.product-attributes.destroy` · `ProductAttributeController@destroy`
- **Akses:** login tenant (sesi) · permission `products-delete` · capability `retail.variant.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `productAttribute`

## GET /api/v1/product-batches

Batch dan tanggal kedaluwarsa barang yang diterima

- **URL:** `{tenant_url}/api/v1/product-batches`
- **Route:** `api.v1.product-batches.index` · `ProductBatchController@index`
- **Akses:** login tenant (sesi) · permission `product-batches-access` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `product_id` | nullable, integer |
| `status` | nullable, in:expired,expiring_soon |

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

## GET /api/v1/public/orders/{token}

Status pesanan dan struk

- **URL:** `{tenant_url}/api/v1/public/orders/{token}`
- **Route:** `api.v1.public.orders.show` · `PublicController@order`
- **Akses:** publik · capability `fnb.qr_order.checkout` · throttle:qr-order
- **Respon:** JSON
- **Parameter path:** `token`

Tanpa login. Status pesanan dan isi struk.

## GET /api/v1/public/qr/{qr_uuid}

Buka sesi meja dari QR

- **URL:** `{tenant_url}/api/v1/public/qr/{qr_uuid}`
- **Route:** `api.v1.public.qr.open` · `PublicController@open`
- **Akses:** publik · capability `fnb.qr_order.checkout` · throttle:qr-order
- **Respon:** JSON
- **Parameter path:** `qr_uuid`

Tanpa login. Membuka sesi meja, atau memakai sesi yang masih berjalan, dan memasang cookie `XSRF-TOKEN` untuk checkout. Kirim `session.session_uuid` ke endpoint `table-sessions`.

## GET /api/v1/public/queue-display/{display_token}

Isi layar antrean

- **URL:** `{tenant_url}/api/v1/public/queue-display/{display_token}`
- **Route:** `api.v1.public.queue-display` · `PublicController@queueDisplay`
- **Akses:** publik · capability `fnb.queue.manage` · throttle:queue-display
- **Respon:** JSON
- **Parameter path:** `display_token`

Tanpa login. Nomor antrean hari ini, dari QR dan kasir: yang sudah dibayar, dan yang dijual kasir sebagai "bayar nanti".

## POST /api/v1/public/table-sessions/{session}/checkout

Kirim pesanan dari sesi meja

- **URL:** `{tenant_url}/api/v1/public/table-sessions/{session}/checkout`
- **Route:** `api.v1.public.table-sessions.checkout` · `PublicController@checkout`
- **Akses:** publik · capability `fnb.qr_order.checkout` · throttle:qr-order
- **Respon:** JSON
- **Parameter path:** `session`
- **Validasi:** `PublicCheckoutRequest`

Tanpa login, dengan CSRF. Harga dan total dihitung server. `payment_method`: `cash` (dibayar di kasir) atau gateway dari `payment_gateways`. `items.*.note` adalah catatan untuk dapur (maksimal 200 karakter). `queue_number` adalah nomor antrean pesanan. `order_token` dipakai untuk `GET /api/v1/public/orders/{token}` dan halaman `/order-status/{token}`.

| Field | Aturan |
|---|---|
| `items` | required, array, min:1, max:100 |
| `items.*.modifier_ids` | nullable, array |
| `items.*.modifier_ids.*` | integer, exists:modifiers,id |
| `items.*.note` | nullable, string, max:200 |
| `items.*.product_id` | required, integer, exists:products,id |
| `items.*.qty` | required, integer, min:1, max:999 |
| `payment_method` | required, Rule::in(['cash', ...array_column(app(QrOrderService::class)->onlineGateways(), 'value')]) |
| `pickup_at` | nullable, date, after:now |

Contoh body (JSON):

```json
{
    "items": [
        {
            "modifier_ids": [
                "{{modifier}}"
            ],
            "note": null,
            "product_id": "{{product}}",
            "qty": 1
        }
    ],
    "payment_method": "cash",
    "pickup_at": null
}
```

## GET /api/v1/public/table-sessions/{session}/menu

Menu untuk sesi meja

- **URL:** `{tenant_url}/api/v1/public/table-sessions/{session}/menu`
- **Route:** `api.v1.public.table-sessions.menu` · `PublicController@menu`
- **Akses:** publik · capability `fnb.qr_order.checkout` · throttle:qr-order
- **Respon:** JSON
- **Parameter path:** `session`

Tanpa login. Sesi berakhir: 410 `table_session_expired`, pindai ulang QR.

## POST /api/v1/purchase-orders

Buat PO

- **URL:** `{tenant_url}/api/v1/purchase-orders`
- **Route:** `api.v1.purchase-orders.store` · `PurchaseOrderController@store`
- **Akses:** login tenant (sesi) · permission `purchase-orders-create` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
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

## GET /api/v1/purchase-orders

Daftar PO

- **URL:** `{tenant_url}/api/v1/purchase-orders`
- **Route:** `api.v1.purchase-orders.index` · `PurchaseOrderController@index`
- **Akses:** login tenant (sesi) · permission `purchase-orders-access` · permission `goods-receivings-create` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

PO milik toko, sama di semua outlet. `receivable=1` hanya menampilkan PO yang masih bisa diterima.

| Field | Aturan |
|---|---|
| `receivable` | nullable, boolean |
| `search` | nullable, string, max:255 |
| `status` | nullable, in:draft,ordered,partial_received,completed,cancelled |
| `supplier` | nullable, integer |

## GET /api/v1/purchase-orders/{purchaseOrder}

Detail PO, dengan sisa yang belum diterima dan hutangnya

- **URL:** `{tenant_url}/api/v1/purchase-orders/{purchaseOrder}`
- **Route:** `api.v1.purchase-orders.show` · `PurchaseOrderController@show`
- **Akses:** login tenant (sesi) · permission `purchase-orders-access` · permission `goods-receivings-create` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `purchaseOrder`

## POST /api/v1/purchase-orders/{purchaseOrder}/cancel

Batalkan PO

- **URL:** `{tenant_url}/api/v1/purchase-orders/{purchaseOrder}/cancel`
- **Route:** `api.v1.purchase-orders.cancel` · `PurchaseOrderController@cancel`
- **Akses:** login tenant (sesi) · permission `purchase-orders-update` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `purchaseOrder`

## POST /api/v1/purchase-orders/{purchaseOrder}/place

Pesan PO ke supplier

- **URL:** `{tenant_url}/api/v1/purchase-orders/{purchaseOrder}/place`
- **Route:** `api.v1.purchase-orders.place` · `PurchaseOrderController@place`
- **Akses:** login tenant (sesi) · permission `purchase-orders-update` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `purchaseOrder`

## GET /api/v1/purchasing/products

Pilihan produk untuk PO dan retur supplier

- **URL:** `{tenant_url}/api/v1/purchasing/products`
- **Route:** `api.v1.purchasing.products` · `PurchasingOptionsController@products`
- **Akses:** login tenant (sesi) · permission `purchase-orders-create` · permission `supplier-returns-create` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `search` | nullable, string, max:255 |

## GET /api/v1/purchasing/suppliers

Pilihan supplier untuk form dan filter pembelian

- **URL:** `{tenant_url}/api/v1/purchasing/suppliers`
- **Route:** `api.v1.purchasing.suppliers` · `PurchasingOptionsController@suppliers`
- **Akses:** login tenant (sesi) · permission `purchase-orders-access` · permission `purchase-orders-create` · permission `supplier-returns-access` · permission `supplier-returns-create` · permission `payables-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `search` | nullable, string, max:255 |

## GET /api/v1/queue-display

Link layar antrean outlet aktif

- **URL:** `{tenant_url}/api/v1/queue-display`
- **Route:** `api.v1.queue-display.show` · `QueueDisplayController@show`
- **Akses:** login tenant (sesi) · permission `kitchen-access` · permission `tables-update` · capability `fnb.queue.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller

`token` dan `url` kosong bila belum pernah dibuat.

## POST /api/v1/queue-display/token

Buat token layar antrean baru

- **URL:** `{tenant_url}/api/v1/queue-display/token`
- **Route:** `api.v1.queue-display.token` · `QueueDisplayController@issue`
- **Akses:** login tenant (sesi) · permission `tables-update` · capability `fnb.queue.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller

Membuat token baru untuk outlet aktif. Layar yang memakai token lama berhenti menampilkan data.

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

## GET /api/v1/reports/insights

Wawasan penjualan: jam ramai, produk, margin, kasir, stok, promo, loyalti, dan CRM

- **URL:** `{tenant_url}/api/v1/reports/insights`
- **Route:** `api.v1.reports.insights` · `ReportController@insights`
- **Akses:** login tenant (sesi) · permission `reports-access` · capability `core.pos.checkout` · capability `core.reports.view` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Validasi:** `ReportRequest`

| Field | Aturan |
|---|---|
| `business_profile` | nullable, string, max:50 |
| `cashier_id` | nullable, integer |
| `category_id` | nullable, integer |
| `customer_id` | nullable, integer |
| `end_date` | nullable, date_format:Y-m-d, after_or_equal:start_date |
| `invoice` | nullable, string, max:100 |
| `outlet` | nullable, in:all |
| `search` | nullable, string, max:255 |
| `start_date` | nullable, date_format:Y-m-d |

## GET /api/v1/reports/options

Pilihan filter laporan

- **URL:** `{tenant_url}/api/v1/reports/options`
- **Route:** `api.v1.reports.options` · `ReportController@options`
- **Akses:** login tenant (sesi) · permission `reports-access` · permission `profits-access` · permission `retail-reports-access` · capability `core.pos.checkout` · capability `core.reports.view` · email terverifikasi · langganan aktif
- **Respon:** JSON

## GET /api/v1/reports/profits

Ringkasan laporan laba

- **URL:** `{tenant_url}/api/v1/reports/profits`
- **Route:** `api.v1.reports.profits` · `ReportController@profits`
- **Akses:** login tenant (sesi) · permission `profits-access` · capability `core.pos.checkout` · capability `core.reports.view` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Validasi:** `ReportRequest`

| Field | Aturan |
|---|---|
| `business_profile` | nullable, string, max:50 |
| `cashier_id` | nullable, integer |
| `category_id` | nullable, integer |
| `customer_id` | nullable, integer |
| `end_date` | nullable, date_format:Y-m-d, after_or_equal:start_date |
| `invoice` | nullable, string, max:100 |
| `outlet` | nullable, in:all |
| `search` | nullable, string, max:255 |
| `start_date` | nullable, date_format:Y-m-d |

## GET /api/v1/reports/profits/transactions

Transaksi di laporan laba

- **URL:** `{tenant_url}/api/v1/reports/profits/transactions`
- **Route:** `api.v1.reports.profits.transactions` · `ReportController@profitTransactions`
- **Akses:** login tenant (sesi) · permission `profits-access` · capability `core.pos.checkout` · capability `core.reports.view` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Validasi:** `ReportRequest`

| Field | Aturan |
|---|---|
| `business_profile` | nullable, string, max:50 |
| `cashier_id` | nullable, integer |
| `category_id` | nullable, integer |
| `customer_id` | nullable, integer |
| `end_date` | nullable, date_format:Y-m-d, after_or_equal:start_date |
| `invoice` | nullable, string, max:100 |
| `outlet` | nullable, in:all |
| `search` | nullable, string, max:255 |
| `start_date` | nullable, date_format:Y-m-d |

## GET /api/v1/reports/retail

Ringkasan laporan retail dan perbandingan outlet

- **URL:** `{tenant_url}/api/v1/reports/retail`
- **Route:** `api.v1.reports.retail.show` · `RetailReportController@show`
- **Akses:** login tenant (sesi) · permission `retail-reports-access` · capability `retail.reports.view` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Validasi:** `ReportRequest`

`outlet_comparison` hanya terisi dengan `outlet=all`.

| Field | Aturan |
|---|---|
| `business_profile` | nullable, string, max:50 |
| `cashier_id` | nullable, integer |
| `category_id` | nullable, integer |
| `customer_id` | nullable, integer |
| `end_date` | nullable, date_format:Y-m-d, after_or_equal:start_date |
| `invoice` | nullable, string, max:100 |
| `outlet` | nullable, in:all |
| `search` | nullable, string, max:255 |
| `start_date` | nullable, date_format:Y-m-d |

## GET /api/v1/reports/retail/items

Penjualan, margin, dan retur per SKU atau varian

- **URL:** `{tenant_url}/api/v1/reports/retail/items`
- **Route:** `api.v1.reports.retail.items` · `RetailReportController@items`
- **Akses:** login tenant (sesi) · permission `retail-reports-access` · capability `retail.reports.view` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Validasi:** `ReportRequest`

| Field | Aturan |
|---|---|
| `business_profile` | nullable, string, max:50 |
| `cashier_id` | nullable, integer |
| `category_id` | nullable, integer |
| `customer_id` | nullable, integer |
| `end_date` | nullable, date_format:Y-m-d, after_or_equal:start_date |
| `invoice` | nullable, string, max:100 |
| `outlet` | nullable, in:all |
| `search` | nullable, string, max:255 |
| `start_date` | nullable, date_format:Y-m-d |

## GET /api/v1/reports/sales

Ringkasan laporan penjualan

- **URL:** `{tenant_url}/api/v1/reports/sales`
- **Route:** `api.v1.reports.sales` · `ReportController@sales`
- **Akses:** login tenant (sesi) · permission `reports-access` · capability `core.pos.checkout` · capability `core.reports.view` · email terverifikasi · langganan aktif
- **Respon:** JSON
- **Validasi:** `ReportRequest`

Menghitung penjualan lunas dan bayar nanti di outlet aktif. `outlet=all` hanya berlaku untuk super-admin; untuk pengguna lain diabaikan.

| Field | Aturan |
|---|---|
| `business_profile` | nullable, string, max:50 |
| `cashier_id` | nullable, integer |
| `category_id` | nullable, integer |
| `customer_id` | nullable, integer |
| `end_date` | nullable, date_format:Y-m-d, after_or_equal:start_date |
| `invoice` | nullable, string, max:100 |
| `outlet` | nullable, in:all |
| `search` | nullable, string, max:255 |
| `start_date` | nullable, date_format:Y-m-d |

## GET /api/v1/reports/sales/transactions

Transaksi di laporan penjualan

- **URL:** `{tenant_url}/api/v1/reports/sales/transactions`
- **Route:** `api.v1.reports.sales.transactions` · `ReportController@salesTransactions`
- **Akses:** login tenant (sesi) · permission `reports-access` · capability `core.pos.checkout` · capability `core.reports.view` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Validasi:** `ReportRequest`

| Field | Aturan |
|---|---|
| `business_profile` | nullable, string, max:50 |
| `cashier_id` | nullable, integer |
| `category_id` | nullable, integer |
| `customer_id` | nullable, integer |
| `end_date` | nullable, date_format:Y-m-d, after_or_equal:start_date |
| `invoice` | nullable, string, max:100 |
| `outlet` | nullable, in:all |
| `search` | nullable, string, max:255 |
| `start_date` | nullable, date_format:Y-m-d |

## POST /api/v1/reservations

Tambah reservasi

- **URL:** `{tenant_url}/api/v1/reservations`
- **Route:** `api.v1.reservations.store` · `ReservationController@store`
- **Akses:** login tenant (sesi) · permission `reservations-access` · permission `reservations-create` · capability `fnb.reservation.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Validasi:** `ReservationRequest`

`reserved_at` tanpa offset dibaca dalam zona waktu toko. Bentrok dengan reservasi lain di meja yang sama: 422.

| Field | Aturan |
|---|---|
| `customer_name` | required, string, max:255 |
| `party_size` | required, integer, min:1, max:1000 |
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

## GET /api/v1/reservations

Daftar reservasi di outlet aktif

- **URL:** `{tenant_url}/api/v1/reservations`
- **Route:** `api.v1.reservations.index` · `ReservationController@index`
- **Akses:** login tenant (sesi) · permission `reservations-access` · capability `fnb.reservation.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

`from` dan `to` adalah hari di zona waktu toko. Urut dari waktu reservasi paling awal.

| Field | Aturan |
|---|---|
| `from` | nullable, date_format:Y-m-d |
| `status` | nullable, in:booked,seated,cancelled,no_show |
| `table_id` | nullable, integer |
| `to` | nullable, date_format:Y-m-d |

## GET /api/v1/reservations/tables

Pilihan meja untuk reservasi

- **URL:** `{tenant_url}/api/v1/reservations/tables`
- **Route:** `api.v1.reservations.tables` · `ReservationController@tables`
- **Akses:** login tenant (sesi) · permission `reservations-access` · capability `fnb.reservation.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller

## PATCH /api/v1/reservations/{fnbReservation}/status

Ubah status reservasi

- **URL:** `{tenant_url}/api/v1/reservations/{fnbReservation}/status`
- **Route:** `api.v1.reservations.status.update` · `ReservationController@updateStatus`
- **Akses:** login tenant (sesi) · permission `reservations-access` · permission `reservations-update` · capability `fnb.reservation.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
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

## POST /api/v1/roles

Tambah peran

- **URL:** `{tenant_url}/api/v1/roles`
- **Route:** `api.v1.roles.store` · `RoleController@store`
- **Akses:** login tenant (sesi) · permission `roles-create` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** lihat controller
- **Validasi:** `RoleRequest`

`permissions` berisi nama atau id izin. Selain super-admin, pengguna hanya bisa memberi izin yang ia miliki (422).

| Field | Aturan |
|---|---|
| `"{$this->field}.*"` | required, (closure) |
| `$this->field` | present, array |
| `name` | required, string, max:255, Rule::unique('roles', 'name')->where('guard_name', 'web')->ignore($roleId) |

Contoh body (JSON):

```json
{
    "name": "Contoh Name"
}
```

## GET /api/v1/roles

Daftar peran dan izinnya

- **URL:** `{tenant_url}/api/v1/roles`
- **Route:** `api.v1.roles.index` · `RoleController@index`
- **Akses:** login tenant (sesi) · permission `roles-access` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `search` | nullable, string, max:255 |

## GET /api/v1/roles/options

Pilihan peran untuk form pengguna

- **URL:** `{tenant_url}/api/v1/roles/options`
- **Route:** `api.v1.roles.options` · `RoleController@options`
- **Akses:** login tenant (sesi) · permission `roles-access` · permission `users-create` · permission `users-update` · email terverifikasi · langganan aktif
- **Respon:** JSON

## PUT|PATCH /api/v1/roles/{role}

Ubah peran dan izinnya

- **URL:** `{tenant_url}/api/v1/roles/{role}`
- **Route:** `api.v1.roles.update` · `RoleController@update`
- **Akses:** login tenant (sesi) · permission `roles-update` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** lihat controller
- **Parameter path:** `role`
- **Validasi:** `RoleRequest`

Mengganti semua izin peran. Izin baru harus dimiliki pengguna; izin yang sudah ada boleh tetap. Peran `super-admin`: 403.

| Field | Aturan |
|---|---|
| `"{$this->field}.*"` | required, (closure) |
| `$this->field` | present, array |
| `name` | required, string, max:255, Rule::unique('roles', 'name')->where('guard_name', 'web')->ignore($roleId) |

Contoh body (JSON):

```json
{
    "name": "Contoh Name"
}
```

## DELETE /api/v1/roles/{role}

Hapus peran

- **URL:** `{tenant_url}/api/v1/roles/{role}`
- **Route:** `api.v1.roles.destroy` · `RoleController@destroy`
- **Akses:** login tenant (sesi) · permission `roles-delete` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** lihat controller
- **Parameter path:** `role`

422 bila peran masih dipakai pengguna. Peran `super-admin`: 403.

## GET /api/v1/roles/{role}

Detail peran

- **URL:** `{tenant_url}/api/v1/roles/{role}`
- **Route:** `api.v1.roles.show` · `RoleController@show`
- **Akses:** login tenant (sesi) · permission `roles-access` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `role`

## GET /api/v1/sales-returns

Daftar retur penjualan

- **URL:** `{tenant_url}/api/v1/sales-returns`
- **Route:** `api.v1.sales-returns.index` · `SalesReturnController@index`
- **Akses:** login tenant (sesi) · permission `sales-returns-access` · capability `core.pos.checkout` · capability `core.returns.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller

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

## POST /api/v1/settings/bank-accounts

Tambah rekening bank

- **URL:** `{tenant_url}/api/v1/settings/bank-accounts`
- **Route:** `api.v1.settings.bank-accounts.store` · `BankAccountController@store`
- **Akses:** login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** lihat controller
- **Validasi:** `BankAccountRequest`

`is_active` bawaan `true`. `logo` opsional (gambar, maksimal 1 MB, multipart).

| Field | Aturan |
|---|---|
| `account_name` | required, string, max:100 |
| `account_number` | required, string, max:50 |
| `bank_name` | required, string, max:100 |
| `is_active` | nullable, boolean |
| `logo` | nullable, image, mimes:png,jpg,jpeg,svg, max:1024 |

Contoh body (JSON):

```json
{
    "account_name": "Contoh Account Name",
    "account_number": "TEST-001",
    "bank_name": "Contoh Bank Name",
    "is_active": null,
    "logo": null
}
```

## GET /api/v1/settings/bank-accounts

Daftar rekening bank, sesuai urutan tampil

- **URL:** `{tenant_url}/api/v1/settings/bank-accounts`
- **Route:** `api.v1.settings.bank-accounts.index` · `BankAccountController@index`
- **Akses:** login tenant (sesi) · permission `payment-settings-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** JSON

## PUT /api/v1/settings/bank-accounts/order

Atur urutan tampil rekening bank

- **URL:** `{tenant_url}/api/v1/settings/bank-accounts/order`
- **Route:** `api.v1.settings.bank-accounts.order` · `BankAccountController@reorder`
- **Akses:** login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** lihat controller

| Field | Aturan |
|---|---|
| `order` | required, array |
| `order.*` | integer, distinct, exists:bank_accounts,id |

Contoh body (JSON):

```json
{
    "order": [
        "{{bank_account}}"
    ]
}
```

## PUT /api/v1/settings/bank-accounts/{bankAccount}

Ubah rekening bank

- **URL:** `{tenant_url}/api/v1/settings/bank-accounts/{bankAccount}`
- **Route:** `api.v1.settings.bank-accounts.update` · `BankAccountController@update`
- **Akses:** login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** lihat controller
- **Parameter path:** `bankAccount`
- **Validasi:** `BankAccountRequest`

`is_active` dan `logo` yang tidak dikirim tidak berubah. Untuk mengganti gambar kirim `POST` multipart dengan `_method=PUT`.

| Field | Aturan |
|---|---|
| `account_name` | required, string, max:100 |
| `account_number` | required, string, max:50 |
| `bank_name` | required, string, max:100 |
| `is_active` | nullable, boolean |
| `logo` | nullable, image, mimes:png,jpg,jpeg,svg, max:1024 |

Contoh body (JSON):

```json
{
    "account_name": "Contoh Account Name",
    "account_number": "TEST-001",
    "bank_name": "Contoh Bank Name",
    "is_active": null,
    "logo": null
}
```

## DELETE /api/v1/settings/bank-accounts/{bankAccount}

Hapus rekening bank

- **URL:** `{tenant_url}/api/v1/settings/bank-accounts/{bankAccount}`
- **Route:** `api.v1.settings.bank-accounts.destroy` · `BankAccountController@destroy`
- **Akses:** login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** lihat controller
- **Parameter path:** `bankAccount`

422 bila rekening sudah dipakai di transaksi; nonaktifkan saja.

## GET /api/v1/settings/bank-accounts/{bankAccount}

Detail rekening bank

- **URL:** `{tenant_url}/api/v1/settings/bank-accounts/{bankAccount}`
- **Route:** `api.v1.settings.bank-accounts.show` · `BankAccountController@show`
- **Akses:** login tenant (sesi) · permission `payment-settings-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `bankAccount`

## PATCH /api/v1/settings/bank-accounts/{bankAccount}/toggle

Aktifkan atau nonaktifkan rekening bank

- **URL:** `{tenant_url}/api/v1/settings/bank-accounts/{bankAccount}/toggle`
- **Route:** `api.v1.settings.bank-accounts.toggle` · `BankAccountController@toggle`
- **Akses:** login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** lihat controller
- **Parameter path:** `bankAccount`

## PUT /api/v1/settings/loyalty

Ubah pengaturan loyalti dan hitung ulang tier member

- **URL:** `{tenant_url}/api/v1/settings/loyalty`
- **Route:** `api.v1.settings.loyalty.update` · `SettingController@updateLoyalty`
- **Akses:** login tenant (sesi) · permission `settings-update` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Validasi:** `LoyaltySettingsRequest`

Nilai `tiers` harus berurutan dari `regular` ke `platinum`. Tier semua member dihitung ulang.

| Field | Aturan |
|---|---|
| `earn_rate_amount` | required, integer, min:1 |
| `enable_earn` | required, boolean |
| `enable_redeem` | required, boolean |
| `redeem_point_value` | required, integer, min:1 |
| `tiers` | required, array |
| `tiers.gold` | required, integer, min:0 |
| `tiers.platinum` | required, integer, min:0 |
| `tiers.regular` | required, integer, min:0 |
| `tiers.silver` | required, integer, min:0 |

Contoh body (JSON):

```json
{
    "earn_rate_amount": 1,
    "enable_earn": true,
    "enable_redeem": true,
    "redeem_point_value": 1,
    "tiers": {
        "gold": 1,
        "platinum": 1,
        "regular": 1,
        "silver": 1
    }
}
```

## GET /api/v1/settings/loyalty

Pengaturan loyalti

- **URL:** `{tenant_url}/api/v1/settings/loyalty`
- **Route:** `api.v1.settings.loyalty` · `SettingController@loyalty`
- **Akses:** login tenant (sesi) · permission `settings-access` · email terverifikasi · langganan aktif
- **Respon:** JSON

## PUT /api/v1/settings/payments

Ubah pengaturan pembayaran

- **URL:** `{tenant_url}/api/v1/settings/payments`
- **Route:** `api.v1.settings.payments.update` · `PaymentSettingController@update`
- **Akses:** login tenant (sesi) · permission `payment-settings-update` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** lihat controller
- **Validasi:** `PaymentSettingRequest`

Rahasia yang kosong atau tidak dikirim tidak mengubah yang tersimpan. Rahasia dengan `managed_by_environment: true` tidak bisa diubah di sini.

| Field | Aturan |
|---|---|
| `bank_transfer_enabled` | boolean |
| `default_gateway` | required, in:cash,bank_transfer,midtrans,xendit |
| `midtrans_client_key` | nullable, string |
| `midtrans_enabled` | boolean |
| `midtrans_production` | boolean |
| `midtrans_server_key` | nullable, string |
| `xendit_callback_token` | nullable, string, max:255 |
| `xendit_enabled` | boolean |
| `xendit_production` | boolean |
| `xendit_public_key` | nullable, string |
| `xendit_secret_key` | nullable, string |

Contoh body (JSON):

```json
{
    "bank_transfer_enabled": true,
    "default_gateway": "cash",
    "midtrans_client_key": null,
    "midtrans_enabled": true,
    "midtrans_production": true,
    "midtrans_server_key": null,
    "xendit_callback_token": null,
    "xendit_enabled": true,
    "xendit_production": true,
    "xendit_public_key": null,
    "xendit_secret_key": null
}
```

## GET /api/v1/settings/payments

Pengaturan pembayaran, tanpa rahasia gateway

- **URL:** `{tenant_url}/api/v1/settings/payments`
- **Route:** `api.v1.settings.payments` · `PaymentSettingController@show`
- **Akses:** login tenant (sesi) · permission `payment-settings-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif
- **Respon:** lihat controller

Rahasia gateway (`midtrans_server_key`, `xendit_secret_key`, `xendit_callback_token`) tidak pernah dikirim; `secrets` hanya menyebut sudah terisi atau belum.

## PUT /api/v1/settings/store

Ubah profil toko

- **URL:** `{tenant_url}/api/v1/settings/store`
- **Route:** `api.v1.settings.store.update` · `SettingController@updateStoreProfile`
- **Akses:** login tenant (sesi) · permission `settings-update` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Validasi:** `StoreProfileRequest`

`store_logo` opsional (gambar, maksimal 2 MB); tanpa `store_logo`, logo lama dipertahankan. Untuk mengganti gambar kirim `POST` multipart dengan `_method=PUT`.

| Field | Aturan |
|---|---|
| `store_address` | required, string, max:500 |
| `store_city` | nullable, string, max:255 |
| `store_email` | nullable, email, max:255 |
| `store_logo` | nullable, image, max:2048 |
| `store_name` | required, string, max:255 |
| `store_phone` | nullable, string, max:50 |
| `store_website` | nullable, string, max:255 |

Contoh body (JSON):

```json
{
    "store_address": "contoh",
    "store_city": null,
    "store_email": null,
    "store_logo": null,
    "store_name": "Contoh Store Name",
    "store_phone": null,
    "store_website": null
}
```

## GET /api/v1/settings/store

Profil toko

- **URL:** `{tenant_url}/api/v1/settings/store`
- **Route:** `api.v1.settings.store` · `SettingController@storeProfile`
- **Akses:** login tenant (sesi) · permission `settings-access` · email terverifikasi · langganan aktif
- **Respon:** JSON

## PUT /api/v1/settings/target

Ubah target penjualan bulanan

- **URL:** `{tenant_url}/api/v1/settings/target`
- **Route:** `api.v1.settings.target.update` · `SettingController@updateTarget`
- **Akses:** login tenant (sesi) · permission `settings-update` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Validasi:** `SalesTargetRequest`

| Field | Aturan |
|---|---|
| `monthly_sales_target` | required, numeric, min:0 |

Contoh body (JSON):

```json
{
    "monthly_sales_target": 1000
}
```

## GET /api/v1/settings/target

Target penjualan bulanan

- **URL:** `{tenant_url}/api/v1/settings/target`
- **Route:** `api.v1.settings.target` · `SettingController@target`
- **Akses:** login tenant (sesi) · permission `settings-access` · email terverifikasi · langganan aktif
- **Respon:** JSON

## GET /api/v1/stock-mutations

Riwayat mutasi stok outlet aktif

- **URL:** `{tenant_url}/api/v1/stock-mutations`
- **Route:** `api.v1.stock-mutations.index` · `StockMutationController@index`
- **Akses:** login tenant (sesi) · permission `stock-mutations-access` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `date_from` | nullable, date |
| `date_to` | nullable, date |
| `mutation_type` | nullable, in:in,out,adjustment |
| `product_id` | nullable, integer |

## POST /api/v1/stock-opnames

Mulai stock opname

- **URL:** `{tenant_url}/api/v1/stock-opnames`
- **Route:** `api.v1.stock-opnames.store` · `StockOpnameController@store`
- **Akses:** login tenant (sesi) · permission `stock-opnames-create` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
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

## GET /api/v1/stock-opnames

Daftar stock opname outlet aktif

- **URL:** `{tenant_url}/api/v1/stock-opnames`
- **Route:** `api.v1.stock-opnames.index` · `StockOpnameController@index`
- **Akses:** login tenant (sesi) · permission `stock-opnames-access` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

Hanya stock opname outlet aktif. Detail di outlet lain: 404.

| Field | Aturan |
|---|---|
| `date_from` | nullable, date |
| `date_to` | nullable, date |
| `search` | nullable, string, max:255 |
| `status` | nullable, in:draft,finalized |

## PATCH /api/v1/stock-opnames/{stockOpname}

Ubah catatan stock opname

- **URL:** `{tenant_url}/api/v1/stock-opnames/{stockOpname}`
- **Route:** `api.v1.stock-opnames.update` · `StockOpnameController@update`
- **Akses:** login tenant (sesi) · permission `stock-opnames-create` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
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

## GET /api/v1/stock-opnames/{stockOpname}

Detail stock opname

- **URL:** `{tenant_url}/api/v1/stock-opnames/{stockOpname}`
- **Route:** `api.v1.stock-opnames.show` · `StockOpnameController@show`
- **Akses:** login tenant (sesi) · permission `stock-opnames-access` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `stockOpname`

## POST /api/v1/stock-opnames/{stockOpname}/finalize

Selesaikan stock opname

- **URL:** `{tenant_url}/api/v1/stock-opnames/{stockOpname}/finalize`
- **Route:** `api.v1.stock-opnames.finalize` · `StockOpnameController@finalize`
- **Akses:** login tenant (sesi) · permission `stock-opnames-finalize` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `stockOpname`

Menyamakan stok outlet dengan hitungan fisik. Hanya bisa sekali; berikutnya 422.

## POST /api/v1/stock-opnames/{stockOpname}/items

Tambah produk ke stock opname

- **URL:** `{tenant_url}/api/v1/stock-opnames/{stockOpname}/items`
- **Route:** `api.v1.stock-opnames.items.store` · `StockOpnameController@storeItem`
- **Akses:** login tenant (sesi) · permission `stock-opnames-create` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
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

## PATCH /api/v1/stock-opnames/{stockOpname}/items/{item}

Isi hitungan fisik satu produk

- **URL:** `{tenant_url}/api/v1/stock-opnames/{stockOpname}/items/{item}`
- **Route:** `api.v1.stock-opnames.items.update` · `StockOpnameController@updateItem`
- **Akses:** login tenant (sesi) · permission `stock-opnames-create` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `stockOpname`, `item`
- **Validasi:** `UpdateStockOpnameItemRequest`

`adjustment_reason` wajib bila hitungan fisik berbeda dari stok sistem. `physical_stock: null` mengosongkan hitungan.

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

## POST /api/v1/stock-transfers

Buat transfer stok dari outlet aktif

- **URL:** `{tenant_url}/api/v1/stock-transfers`
- **Route:** `api.v1.stock-transfers.store` · `StockTransferController@store`
- **Akses:** login tenant (sesi) · permission `stock-transfers-create` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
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

## GET /api/v1/stock-transfers

Daftar transfer stok dari dan ke outlet aktif

- **URL:** `{tenant_url}/api/v1/stock-transfers`
- **Route:** `api.v1.stock-transfers.index` · `StockTransferController@index`
- **Akses:** login tenant (sesi) · permission `stock-transfers-access` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

Transfer dari atau ke outlet aktif. Transfer antara dua outlet lain: 404.

| Field | Aturan |
|---|---|
| `search` | nullable, string, max:255 |
| `status` | nullable, in:draft,in_transit,completed,cancelled |

## GET /api/v1/stock-transfers/outlets

Outlet tujuan yang bisa dipilih

- **URL:** `{tenant_url}/api/v1/stock-transfers/outlets`
- **Route:** `api.v1.stock-transfers.outlets` · `StockTransferController@outlets`
- **Akses:** login tenant (sesi) · permission `stock-transfers-create` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

## GET /api/v1/stock-transfers/{stockTransfer}

Detail transfer stok

- **URL:** `{tenant_url}/api/v1/stock-transfers/{stockTransfer}`
- **Route:** `api.v1.stock-transfers.show` · `StockTransferController@show`
- **Akses:** login tenant (sesi) · permission `stock-transfers-access` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `stockTransfer`

## POST /api/v1/stock-transfers/{stockTransfer}/cancel

Batalkan transfer yang belum dikirim

- **URL:** `{tenant_url}/api/v1/stock-transfers/{stockTransfer}/cancel`
- **Route:** `api.v1.stock-transfers.cancel` · `StockTransferController@cancel`
- **Akses:** login tenant (sesi) · permission `stock-transfers-cancel` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `stockTransfer`

## POST /api/v1/stock-transfers/{stockTransfer}/receive

Terima transfer: stok masuk ke outlet tujuan

- **URL:** `{tenant_url}/api/v1/stock-transfers/{stockTransfer}/receive`
- **Route:** `api.v1.stock-transfers.receive` · `StockTransferController@receive`
- **Akses:** login tenant (sesi) · permission `stock-transfers-receive` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `stockTransfer`

Hanya dari outlet tujuan (403 dari outlet asal).

## POST /api/v1/stock-transfers/{stockTransfer}/send

Kirim transfer: stok keluar dari outlet asal

- **URL:** `{tenant_url}/api/v1/stock-transfers/{stockTransfer}/send`
- **Route:** `api.v1.stock-transfers.send` · `StockTransferController@send`
- **Akses:** login tenant (sesi) · permission `stock-transfers-send` · capability `core.inventory.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `stockTransfer`

Hanya dari outlet asal (403 dari outlet tujuan). Stok outlet asal tidak cukup: 422.

## GET /api/v1/subscription

Status langganan toko dan batas paketnya

- **URL:** `{tenant_url}/api/v1/subscription`
- **Route:** `api.v1.subscription.show` · `SubscriptionController@__invoke`
- **Akses:** login tenant (sesi) · email terverifikasi
- **Respon:** JSON

Bisa dibuka tanpa langganan aktif. `invoice` hanya untuk super-admin. `limits` null berarti tanpa batas.

## POST /api/v1/supplier-returns

Buat retur supplier

- **URL:** `{tenant_url}/api/v1/supplier-returns`
- **Route:** `api.v1.supplier-returns.store` · `SupplierReturnController@store`
- **Akses:** login tenant (sesi) · permission `supplier-returns-create` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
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

## GET /api/v1/supplier-returns

Daftar retur supplier outlet aktif

- **URL:** `{tenant_url}/api/v1/supplier-returns`
- **Route:** `api.v1.supplier-returns.index` · `SupplierReturnController@index`
- **Akses:** login tenant (sesi) · permission `supplier-returns-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `search` | nullable, string, max:255 |
| `status` | nullable, in:draft,completed,cancelled |
| `supplier` | nullable, integer |

## GET /api/v1/supplier-returns/{supplierReturn}

Detail retur supplier

- **URL:** `{tenant_url}/api/v1/supplier-returns/{supplierReturn}`
- **Route:** `api.v1.supplier-returns.show` · `SupplierReturnController@show`
- **Akses:** login tenant (sesi) · permission `supplier-returns-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `supplierReturn`

## POST /api/v1/supplier-returns/{supplierReturn}/cancel

Batalkan retur yang masih draft

- **URL:** `{tenant_url}/api/v1/supplier-returns/{supplierReturn}/cancel`
- **Route:** `api.v1.supplier-returns.cancel` · `SupplierReturnController@cancel`
- **Akses:** login tenant (sesi) · permission `supplier-returns-update` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `supplierReturn`

## POST /api/v1/supplier-returns/{supplierReturn}/complete

Selesaikan retur: stok keluar dan hutang berkurang

- **URL:** `{tenant_url}/api/v1/supplier-returns/{supplierReturn}/complete`
- **Route:** `api.v1.supplier-returns.complete` · `SupplierReturnController@complete`
- **Akses:** login tenant (sesi) · permission `supplier-returns-update` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `supplierReturn`

Mengurangi stok outlet aktif dan total hutang di `payable_id`. Hanya bisa sekali.

## POST /api/v1/suppliers

Tambah supplier

- **URL:** `{tenant_url}/api/v1/suppliers`
- **Route:** `api.v1.suppliers.store` · `SupplierController@store`
- **Akses:** login tenant (sesi) · permission `suppliers-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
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

## GET /api/v1/suppliers

Daftar supplier

- **URL:** `{tenant_url}/api/v1/suppliers`
- **Route:** `api.v1.suppliers.index` · `SupplierController@index`
- **Akses:** login tenant (sesi) · permission `suppliers-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `search` | nullable, string, max:255 |

## PUT|PATCH /api/v1/suppliers/{supplier}

Ubah supplier

- **URL:** `{tenant_url}/api/v1/suppliers/{supplier}`
- **Route:** `api.v1.suppliers.update` · `SupplierController@update`
- **Akses:** login tenant (sesi) · permission `suppliers-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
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

## DELETE /api/v1/suppliers/{supplier}

Hapus supplier

- **URL:** `{tenant_url}/api/v1/suppliers/{supplier}`
- **Route:** `api.v1.suppliers.destroy` · `SupplierController@destroy`
- **Akses:** login tenant (sesi) · permission `suppliers-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `supplier`

Supplier yang memiliki hutang tidak bisa dihapus: 422.

## GET /api/v1/suppliers/{supplier}

Detail supplier

- **URL:** `{tenant_url}/api/v1/suppliers/{supplier}`
- **Route:** `api.v1.suppliers.show` · `SupplierController@show`
- **Akses:** login tenant (sesi) · permission `suppliers-access` · capability `core.purchasing.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `supplier`

## POST /api/v1/tables

Tambah meja dengan QR baru

- **URL:** `{tenant_url}/api/v1/tables`
- **Route:** `api.v1.tables.store` · `TableController@store`
- **Akses:** login tenant (sesi) · permission `tables-create` · capability `fnb.table.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Validasi:** `TableRequest`

| Field | Aturan |
|---|---|
| `capacity` | nullable, integer, min:1, max:100 |
| `location` | nullable, string, max:100 |
| `name` | required, string, max:100, Rule::unique('tables', 'name')->where('outlet_id', $outletId)->ignore($tableId) |

Contoh body (JSON):

```json
{
    "capacity": null,
    "location": null,
    "name": "Contoh Name"
}
```

## GET /api/v1/tables

Daftar meja di outlet aktif

- **URL:** `{tenant_url}/api/v1/tables`
- **Route:** `api.v1.tables.index` · `TableController@index`
- **Akses:** login tenant (sesi) · permission `tables-access` · capability `fnb.table.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `active` | nullable, boolean |
| `search` | nullable, string, max:100 |

## PUT /api/v1/tables/{table}

Ubah nama, kapasitas, dan lokasi meja

- **URL:** `{tenant_url}/api/v1/tables/{table}`
- **Route:** `api.v1.tables.update` · `TableController@update`
- **Akses:** login tenant (sesi) · permission `tables-update` · capability `fnb.table.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `table`
- **Validasi:** `TableRequest`

| Field | Aturan |
|---|---|
| `capacity` | nullable, integer, min:1, max:100 |
| `location` | nullable, string, max:100 |
| `name` | required, string, max:100, Rule::unique('tables', 'name')->where('outlet_id', $outletId)->ignore($tableId) |

Contoh body (JSON):

```json
{
    "capacity": null,
    "location": null,
    "name": "Contoh Name"
}
```

## POST /api/v1/tables/{table}/activate

Aktifkan kembali meja

- **URL:** `{tenant_url}/api/v1/tables/{table}/activate`
- **Route:** `api.v1.tables.activate` · `TableController@activate`
- **Akses:** login tenant (sesi) · permission `tables-update` · capability `fnb.table.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `table`

## POST /api/v1/tables/{table}/deactivate

Nonaktifkan meja

- **URL:** `{tenant_url}/api/v1/tables/{table}/deactivate`
- **Route:** `api.v1.tables.deactivate` · `TableController@deactivate`
- **Akses:** login tenant (sesi) · permission `tables-update` · capability `fnb.table.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `table`

QR meja nonaktif tidak membuka menu (404). Ditolak 422 selama meja masih punya sesi pesanan terbuka.

## GET /api/v1/tables/{table}/qr

Unduh gambar QR meja (SVG atau PNG)

- **URL:** `{tenant_url}/api/v1/tables/{table}/qr`
- **Route:** `api.v1.tables.qr` · `TableController@qr`
- **Akses:** login tenant (sesi) · permission `tables-access` · capability `fnb.table.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `table`

Gambar, bukan JSON. `format`: `svg` (default) atau `png`; `size` 100 sampai 2000.

| Field | Aturan |
|---|---|
| `format` | nullable, in:svg,png |
| `size` | nullable, integer, min:100, max:2000 |

## POST /api/v1/tables/{table}/regenerate-qr

Buat QR baru untuk meja

- **URL:** `{tenant_url}/api/v1/tables/{table}/regenerate-qr`
- **Route:** `api.v1.tables.regenerate-qr` · `TableController@regenerateQr`
- **Akses:** login tenant (sesi) · permission `tables-update` · capability `fnb.table.manage` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `table`

QR yang sudah dicetak tidak berlaku lagi. Sesi yang sedang berjalan tidak terputus.

## POST /api/v1/transactions

Checkout keranjang aktif

- **URL:** `{tenant_url}/api/v1/transactions`
- **Route:** `api.v1.transactions.store` · `TransactionController@store`
- **Akses:** login tenant (sesi) · permission `transactions-access` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · shift kasir aktif
- **Respon:** lihat controller
- **Validasi:** `ApiCheckoutRequest`

Membayar seluruh keranjang aktif. Total dihitung server, sama dengan `POST /api/v1/cart/preview` dengan isian yang sama. Transaksi tetap tersimpan bila gateway gagal: `payment_error` berisi alasannya dan `payment_url` kosong. Klik kedua: 422 `cart_empty`. `queue_number` hanya terisi di outlet F&B.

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
- **Akses:** login tenant (sesi) · permission `transactions-confirm-payment` · capability `core.pos.checkout` · email terverifikasi · langganan aktif · konfirmasi password terbaru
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

## POST /api/v1/users

Tambah pengguna

- **URL:** `{tenant_url}/api/v1/users`
- **Route:** `api.v1.users.store` · `UserController@store`
- **Akses:** login tenant (sesi) · permission `users-create` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** lihat controller
- **Validasi:** `UserRequest`

`roles` berisi nama peran. 422 pada `email` bila batas pengguna paket tercapai. Hanya super-admin yang bisa memberi peran `super-admin`; izin di peran baru harus dimiliki pemberinya.

| Field | Aturan |
|---|---|
| `"{$this->field}.*"` | string, Rule::exists('roles', 'name')->where('guard_name', 'web') |
| `$this->field` | required, array, min:1 |
| `avatar` | nullable, image, max:2048 |
| `email` | required, email, max:255, Rule::unique('users', 'email')->ignore($userId) |
| `name` | required, string, max:255 |
| `password` | $isCreate ? 'required' : 'nullable', string, min:8, confirmed |

Contoh body (JSON):

```json
{
    "avatar": null,
    "email": "user@example.test",
    "name": "Contoh Name",
    "password": "Password123!",
    "password_confirmation": "Password123!"
}
```

## GET /api/v1/users

Daftar pengguna

- **URL:** `{tenant_url}/api/v1/users`
- **Route:** `api.v1.users.index` · `UserController@index`
- **Akses:** login tenant (sesi) · permission `users-access` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `search` | nullable, string, max:255 |

## PUT|PATCH /api/v1/users/{user}

Ubah pengguna

- **URL:** `{tenant_url}/api/v1/users/{user}`
- **Route:** `api.v1.users.update` · `UserController@update`
- **Akses:** login tenant (sesi) · permission `users-update` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** lihat controller
- **Parameter path:** `user`
- **Validasi:** `UserRequest`

`password` opsional. Super-admin hanya bisa diubah super-admin (403), dan super-admin terakhir tidak bisa diturunkan (422). Untuk mengganti avatar kirim `POST` multipart dengan `_method=PUT`.

| Field | Aturan |
|---|---|
| `"{$this->field}.*"` | string, Rule::exists('roles', 'name')->where('guard_name', 'web') |
| `$this->field` | required, array, min:1 |
| `avatar` | nullable, image, max:2048 |
| `email` | required, email, max:255, Rule::unique('users', 'email')->ignore($userId) |
| `name` | required, string, max:255 |
| `password` | $isCreate ? 'required' : 'nullable', string, min:8, confirmed |

Contoh body (JSON):

```json
{
    "avatar": null,
    "email": "user@example.test",
    "name": "Contoh Name",
    "password": "Password123!",
    "password_confirmation": "Password123!"
}
```

## DELETE /api/v1/users/{user}

Hapus pengguna

- **URL:** `{tenant_url}/api/v1/users/{user}`
- **Route:** `api.v1.users.destroy` · `UserController@destroy`
- **Akses:** login tenant (sesi) · permission `users-delete` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** lihat controller
- **Parameter path:** `user`

422 bila pengguna punya transaksi atau shift, atau merupakan super-admin terakhir.

## GET /api/v1/users/{user}

Detail pengguna

- **URL:** `{tenant_url}/api/v1/users/{user}`
- **Route:** `api.v1.users.show` · `UserController@show`
- **Akses:** login tenant (sesi) · permission `users-access` · email terverifikasi · langganan aktif
- **Respon:** lihat controller
- **Parameter path:** `user`
