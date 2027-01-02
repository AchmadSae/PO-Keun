# POS & Transactions

Kembali ke indeks dokumentasi: `docs/README.md`

## Daftar Isi

- Tujuan
- Fitur Saat Ini
- Halaman dan Route
- Permission
- Alur User
- Integrasi Data
- Batasan Saat Ini
- File Sentral

## Tujuan

Menyediakan alur kasir cepat untuk pencarian produk, pengelolaan cart, checkout, hold/resume, dan distribusi dokumen transaksi.

## Fitur Saat Ini

- cari produk via barcode / pencarian
- cart multi-item
- update qty cart
- hold transaction
- resume held cart
- clear held cart
- checkout tunai, bank transfer, Midtrans, Xendit, pay later
- print invoice / receipt / shipping label
- share invoice publik
- add customer langsung dari POS
- F&B lewat `/api/v1` (P7-07.2): modifier dan catatan per item, tipe pesanan (makan di tempat atau bawa pulang) dan meja; ikut ditahan, dilanjutkan, dan disimpan di transaksi. Halaman dashboard tidak punya pemilih modifier, jadi di sana grup wajib tidak ditagih
- F&B (P7-07.3): setiap penjualan kasir mendapat nomor antrean di transaksi database yang sama dan masuk ke layar dapur dan layar antrean. Yang tampil: pesanan lunas dan pesanan "bayar nanti". Transfer bank dan pembayaran online tampil setelah lunas. Nomor antrean ada di respons transaksi dan struk PDF. Toko retail tidak memakai antrean

## Halaman dan Route

- `dashboard/transactions`
- `dashboard/transactions/history`
- `transactions.searchProduct`
- `transactions.addToCart`
- `transactions.updateCart`
- `transactions.destroyCart`
- `transactions.hold`
- `transactions.resume`
- `transactions.clearHold`
- `transactions.held`
- `transactions.store`
- `transactions.print`
- `transactions.public`

## Permission

- `transactions-access`

Operasi transaksional tertentu juga mewajibkan middleware `active_shift`.

## Alur User

1. kasir membuka halaman transaksi
2. jika shift aktif, kasir dapat cari produk dan membangun cart
3. cart dapat di-hold lalu di-resume
4. checkout membuat transaksi, detail, profit, dan pengurangan stok
5. jika `pay_later`, sistem membuat receivable
6. user diarahkan ke dokumen print / invoice

## Integrasi Data

- `transactions`
- `transaction_details`
- `profits`
- `receivables`
- `bank_accounts`
- `payment_settings`
- `fnb_cart_lines`, `fnb_cart_orders` (keranjang F&B), `transaction_detail_modifiers`, `fnb_transaction_detail_notes`, `fnb_transaction_snapshots` (penjualan F&B)

## Batasan Saat Ini

- operasi cart dan checkout bergantung pada shift aktif
- payment gateway bergantung pada konfigurasi valid
- checkout masih menjadi pusat perubahan stok penjualan
- promo (aturan harga) hanya menghitung harga produk; harga modifier ditambahkan sesudahnya. Voucher, poin, dan diskon manual berlaku untuk seluruh tagihan
- harga modifier di pesanan yang ditahan mengikuti harga saat dibayar; modifier yang sudah nonaktif membuat checkout ditolak

## File Sentral

- `routes/web.php`
- `app/Domain/Core/Sales/Http/Controllers/TransactionController.php`
- `resources/js/Pages/Dashboard/Transactions`
