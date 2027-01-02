# Layar dan endpoint-nya

Untuk pengembang FE: endpoint `/api/v1` yang dipakai tiap layar wireframe, dan kartu backend untuk yang belum ada. Dibuat di P7-06.9 dan diperbarui oleh kartu backend yang menambah endpoint. Bentuk request dan respons ada di [OpenAPI](../api/openapi.json) (`/docs/api`).

`tests/Feature/Docs/ApiResponseShapesTest` memeriksa bahwa setiap endpoint di halaman ini memang ada.

**Dipakai semua layar staf:** `GET /api/v1/me` (pengguna, izin, capability, outlet, langganan, dan zona waktu toko di `store.timezone`), `POST /api/v1/outlets/switch`, `GET /api/v1/notifications`, dan `POST /api/v1/auth/confirm-password` saat respons 423.

## Merchant

| Layar | Endpoint | Belum ada |
|---|---|---|
| M-01 Masuk | `GET /api/v1/auth/form`, `POST /api/v1/auth/login`, `POST /api/v1/auth/logout`, `POST /api/v1/auth/forgot-password`, `POST /api/v1/auth/reset-password`, `PUT /api/v1/auth/password` | |
| M-02 Setup awal | `GET /api/v1/settings/store`, `GET /api/v1/outlets`, `GET /api/v1/products`, `GET /api/v1/settings/payments`, `GET /api/v1/tables`, `GET /api/v1/users` | Ringkasan kesiapan dalam satu panggilan. Status langkah bisa dihitung dari `meta.total` tiap daftar |
| M-03 Kerangka aplikasi | `GET /api/v1/me`, `POST /api/v1/outlets/switch`, `GET /api/v1/notifications` | |
| M-04 Buka shift | `GET /api/v1/pos/context`, `POST /api/v1/cashier-shifts`, `GET /api/v1/cashier-shifts` | |
| M-05 Kasir F&B | `GET /api/v1/pos/context`, `GET /api/v1/pos/products`, `GET /api/v1/cart`, `POST /api/v1/cart/items`, `PATCH /api/v1/cart/items/{cartItem}`, `DELETE /api/v1/cart/items/{cartItem}`, `POST /api/v1/cart/preview` | Meja, modifier, dan tipe pesanan: P7-07.2. Pajak dan biaya layanan: P7-08.1 |
| M-06 Pilih modifier | `GET /api/v1/pos/products` | Modifier di kasir: P7-07.2 |
| M-07 Kasir retail | `GET /api/v1/pos/products/lookup`, `GET /api/v1/pos/products`, `POST /api/v1/cart/items`, `GET /api/v1/customers/options`, `GET /api/v1/customers/{customer}/history` | Pajak: P7-08.1 |
| M-08 Pembayaran | `GET /api/v1/pos/context`, `POST /api/v1/cart/preview`, `POST /api/v1/transactions`, `GET /api/v1/customers/options` | Pajak: P7-08.1. Kode voucher umum: P7-11.2. Email struk: P7-10.4 |
| M-09 Transaksi selesai | `GET /api/v1/transactions/{transaction}`, `GET /api/v1/documents/transactions/{invoice}/receipt/{size}`, `GET /api/v1/documents/transactions/{invoice}/invoice`, `POST /api/v1/transactions/{transaction}/share-campaign` | Nomor antrean: P7-07.3. Pajak di struk: P7-08.2. Struk ESC/POS: P7-10.1 |
| M-10 Pesanan ditahan | `GET /api/v1/held-carts`, `POST /api/v1/held-carts`, `POST /api/v1/held-carts/{holdId}/resume`, `DELETE /api/v1/held-carts/{holdId}` | |
| M-11 Tutup shift | `GET /api/v1/cashier-shifts/{cashierShift}`, `POST /api/v1/cashier-shifts/{cashierShift}/close` | |
| M-12 Riwayat dan retur | `GET /api/v1/transactions`, `PATCH /api/v1/transactions/{transaction}/confirm-payment`, `POST /api/v1/transactions/{transaction}/sales-returns`, `GET /api/v1/transactions/{transaction}/exchange-products`, `GET /api/v1/sales-returns`, `GET /api/v1/sales-returns/{salesReturn}`, `PATCH /api/v1/sales-returns/{salesReturn}`, `POST /api/v1/sales-returns/{salesReturn}/complete` | Pajak di retur: P7-08.2 |
| M-13 Dapur | `GET /api/v1/kitchen/orders`, `PATCH /api/v1/kitchen/orders/{fnbOrderQueue}/status` | Meja, asal, dan catatan di tiket: P7-07.3. Suara: P7-10.3 |
| M-14 Layar antrean | `GET /api/v1/public/queue-display/{display_token}`, `GET /api/v1/queue-display`, `POST /api/v1/queue-display/token` | Panggil ulang dan logo: P7-10.3 |
| M-15 Meja dan QR | `GET /api/v1/tables`, `POST /api/v1/tables`, `PUT /api/v1/tables/{table}`, `GET /api/v1/tables/{table}/qr`, `POST /api/v1/tables/{table}/regenerate-qr`, `POST /api/v1/tables/{table}/activate`, `POST /api/v1/tables/{table}/deactivate` | [Tutup sesi meja](#belum-punya-kartu) |
| M-16 Reservasi | `GET /api/v1/reservations`, `POST /api/v1/reservations`, `PATCH /api/v1/reservations/{fnbReservation}/status`, `GET /api/v1/reservations/tables` | |
| M-17 Beranda | `GET /api/v1/dashboard` | [Perbandingan outlet dan daftar tugas](#belum-punya-kartu) |
| M-18 Produk | `GET /api/v1/products`, `POST /api/v1/products`, `GET /api/v1/products/{product}`, `PUT /api/v1/products/{product}`, `DELETE /api/v1/products/{product}`, `GET /api/v1/categories`, `GET /api/v1/product-attributes`, `GET /api/v1/products/{product}/variants`, `GET /api/v1/products/{product}/units`, `GET /api/v1/price-lists`, `PUT /api/v1/price-lists`, `GET /api/v1/modifier-groups` | |
| M-19 Transfer dan opname | `GET /api/v1/stock-transfers`, `POST /api/v1/stock-transfers`, `GET /api/v1/stock-transfers/outlets`, `POST /api/v1/stock-transfers/{stockTransfer}/send`, `POST /api/v1/stock-transfers/{stockTransfer}/receive`, `POST /api/v1/stock-transfers/{stockTransfer}/cancel`, `GET /api/v1/stock-opnames`, `POST /api/v1/stock-opnames`, `POST /api/v1/stock-opnames/{stockOpname}/items`, `POST /api/v1/stock-opnames/{stockOpname}/finalize`, `GET /api/v1/stock-mutations`, `GET /api/v1/inventory/products` | [Persetujuan transfer, nomor seri, garansi](#belum-punya-kartu) |
| M-20 Pembelian | `GET /api/v1/purchase-orders`, `POST /api/v1/purchase-orders`, `POST /api/v1/purchase-orders/{purchaseOrder}/place`, `GET /api/v1/goods-receivings`, `POST /api/v1/goods-receivings`, `GET /api/v1/suppliers`, `GET /api/v1/payables`, `POST /api/v1/payables/{payable}/pay`, `GET /api/v1/supplier-returns`, `GET /api/v1/purchasing/products`, `GET /api/v1/purchasing/suppliers` | |
| M-21 Pelanggan dan piutang | `GET /api/v1/customers`, `GET /api/v1/customers/{customer}`, `PUT /api/v1/customers/{customer}`, `GET /api/v1/customers/{customer}/history`, `GET /api/v1/receivables`, `GET /api/v1/receivables/customer-statement`, `POST /api/v1/receivables/{receivable}/pay`, `POST /api/v1/receivables/{receivable}/share-campaign`, `GET /api/v1/customer-vouchers`, `GET /api/v1/members` | |
| M-22 Laporan | `GET /api/v1/reports/options`, `GET /api/v1/reports/sales`, `GET /api/v1/reports/sales/transactions`, `GET /api/v1/reports/profits`, `GET /api/v1/reports/profits/transactions`, `GET /api/v1/reports/insights`, `GET /api/v1/reports/retail`, `GET /api/v1/reports/retail/items` | Pajak di laporan: P7-08.2 |
| M-23 Pengaturan | `GET /api/v1/settings/payments`, `PUT /api/v1/settings/payments`, `GET /api/v1/settings/bank-accounts`, `GET /api/v1/settings/store`, `PUT /api/v1/settings/store`, `GET /api/v1/outlets`, `PUT /api/v1/outlets/{outlet}`, `GET /api/v1/users`, `GET /api/v1/roles`, `PUT /api/v1/roles/{role}`, `GET /api/v1/permissions` | Tarif pajak dan biaya layanan: P7-08.1 |
| M-24 Langganan | `GET /api/v1/subscription` | [Bayar invoice dari halaman toko](#belum-punya-kartu) |
| M-25 Audit toko | `GET /api/v1/audit-logs`, `GET /api/v1/audit-logs/options`, `GET /api/v1/audit-logs/{auditLog}` | |
| M-26 Keadaan umum | Format error di OpenAPI: `ApiError`, bercabang pada `code` | |
| M-27 Printer dan laci | | P7-10.1, P7-10.2 |
| M-28 Kampanye promo | `GET /api/v1/pricing-rules`, `POST /api/v1/pricing-rules`, `PUT /api/v1/pricing-rules/{pricing_rule}`, `POST /api/v1/pricing-rules/preview`, `GET /api/v1/pricing-rules/options`, `GET /api/v1/pricing-rules/products` | Kampanye, jadwal, dan kuota: P7-11.1 |
| M-29 Kode voucher umum | | P7-11.2 |
| M-30 Impor CSV | | P7-12.1 sampai P7-12.4 |
| M-31 Profil dan produk online | | P7-13.1 |
| M-32 Tarif kirim | `GET /api/v1/regions/provinces`, `GET /api/v1/regions/regencies`, `GET /api/v1/regions/districts` | P7-13.2 |
| M-33 Pesanan online | | P7-13.3, P7-13.4 |
| M-34 Keadaan layar baru | Mengikuti M-27 sampai M-33 | |

## Pelanggan

Tanpa login. Endpoint lama di `/api/qr/*` tetap berjalan, tetapi FE baru memakai yang di bawah ini.

| Layar | Endpoint | Belum ada |
|---|---|---|
| C-01 Menu meja | `GET /api/v1/public/qr/{qr_uuid}`, `GET /api/v1/public/table-sessions/{session}/menu` | |
| C-02 Pilih modifier | `GET /api/v1/public/table-sessions/{session}/menu` | Catatan item: P7-07.3 |
| C-03 Keranjang dan bayar | `POST /api/v1/public/table-sessions/{session}/checkout` | Pajak: P7-08.1. Email: P7-10.4. Promo dan voucher: P7-11.3 |
| C-04 Status pesanan | `GET /api/v1/public/orders/{token}` | Pajak di rincian: P7-08.2. Kabar pesanan siap: P7-10.4 |
| C-05 Gagal dan offline | Status 404, 410, 422, dan 429 pada endpoint di atas | |
| C-06 Katalog online | | P7-13.1 |
| C-07 Detail produk | | P7-13.1 |
| C-08 Checkout online | | P7-13.2, P7-13.3 |
| C-09 Status pengiriman | | P7-13.3, P7-13.4 |
| C-10 Keadaan toko online | | P7-13.1 sampai P7-13.4 |

## Platform

Belum ada endpoint `/api/v1` untuk operator. Yang ada sekarang halaman Inertia di `/platform` dan perintah artisan.

| Layar | Kartu |
|---|---|
| P-01 Masuk, P-02 Daftar tenant, P-03 Buat tenant, P-04 Detail tenant, P-08 Kesehatan, P-09 Audit | P7-09.1 |
| P-05 Paket | P7-09.2, P7-09.4 |
| P-06 Langganan, P-07 Invoice | P7-09.3 |
| P-10 Keadaan umum | Mengikuti layar di atas |

## Belum punya kartu

Setiap baris perlu keputusan sebelum layarnya dibuat: dibangun (kartu baru), atau dikeluarkan dari layar.

| Kebutuhan | Layar | PRD |
|---|---|---|
| Persetujuan transfer, nomor seri, dan garansi | M-19 | RET-004, RET-006 |
| Perbandingan outlet di beranda | M-17 | 18.2 butir 7 |
| Daftar tugas di beranda | M-17 | 18.2 butir 7 |
| Tutup sesi meja oleh waiter | M-15 | 4 Waiter/Staff |
| Bayar invoice langganan dari halaman toko, dan webhook penyedianya | M-24 | SUB-004 |
