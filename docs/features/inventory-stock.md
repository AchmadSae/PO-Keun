# Inventory & Stock

Kembali ke indeks dokumentasi: `docs/README.md`

## Tujuan

Menjaga akurasi stok melalui master produk, stock opname, dan histori mutasi stok.

## Fitur Saat Ini

- CRUD produk
- initial stock saat create product
- stock tidak bisa diubah langsung dari edit product
- stock opname draft → finalized
- stock mutation list
- low stock notification
- transfer stok antar outlet dengan status draft → in_transit → completed (atau cancelled selagi draft), P5-03
- pelacakan batch/lot dan tanggal kedaluwarsa opsional per produk (`requires_batch_tracking`); dicatat saat penerimaan barang, murni metadata (tidak ada ledger qty per batch, checkout tidak berubah), terlihat lewat halaman "Batch & Kedaluwarsa", P5-05

## Halaman dan Route

- `dashboard/products`
- `dashboard/stock-opnames`
- `dashboard/stock-mutations`
- `dashboard/stock-transfers`
- `dashboard/product-batches`

## Permission

- `products-access`, `products-create`, `products-edit`, `products-delete`
- `stock-opnames-access`, `stock-opnames-create`, `stock-opnames-finalize`
- `stock-mutations-access`
- `stock-transfers-access`, `stock-transfers-create`, `stock-transfers-send`, `stock-transfers-receive`, `stock-transfers-cancel`
- `product-batches-access`

## Alur User

1. produk dibuat dengan initial stock
2. initial stock menghasilkan stock mutation awal
3. stock opname dibuat sebagai draft
4. produk ditambahkan ke sesi opname
5. stok fisik diisi per item
6. finalize mengubah stok produk dan membuat stock mutation adjustment

## Integrasi Data

- `products`
- `stock_opnames`
- `stock_opname_items`
- `stock_mutations`
- `product_notification_reads`
- `stock_transfers`
- `stock_transfer_items`
- `goods_receiving_items` (`batch_number`, `expiry_date`)
- `products` (`requires_batch_tracking`)

## Efek Bisnis Penting

- edit product tidak lagi menjadi jalur mutasi stok
- sales return dan stock opname dapat menambah stok kembali
- histori mutasi adalah audit trail inventory utama
- transfer stok: hanya outlet asal yang bisa mengirim (butuh stok cukup di outlet itu) dan hanya outlet tujuan yang bisa menerima; selagi `in_transit`, `products.stock` (total tenant) turun sejumlah yang dikirim karena stok itu sedang tidak berada di ledger outlet manapun
- penerimaan barang untuk produk `requires_batch_tracking` wajib mengisi nomor batch dan tanggal kedaluwarsa; stok tetap satu angka per outlet seperti biasa (tidak ada ledger qty per batch)

## Batasan Saat Ini

- belum multi warehouse
- mutasi stok belum mencakup semua sumber operasional secara penuh
- transfer stok hanya untuk produk biasa (bukan varian Retail atau unit UOM); hanya transfer berstatus draft yang bisa dibatalkan, tidak ada reversal untuk transfer yang sudah dikirim
- batch/kedaluwarsa: hanya batch/lot + tanggal kedaluwarsa (tidak ada serial number atau garansi); kasir/checkout tidak berubah sama sekali, pelacakan murni dicatat di penerimaan barang dan terlihat lewat halaman "Batch & Kedaluwarsa"

## File Sentral

- `app/Domain/Core/Catalog/Http/Controllers/ProductController.php`
- `app/Domain/Core/Inventory/Http/Controllers/StockOpnameController.php`
- `app/Domain/Core/Inventory/Http/Controllers/StockMutationController.php`
- `app/Domain/Core/Inventory/Http/Controllers/StockTransferController.php`
- `app/Domain/Core/Inventory/Services/StockMutationService.php`
- `app/Domain/Core/Inventory/Services/StockTransferService.php`
- `app/Domain/Core/Inventory/Services/GoodsReceivingService.php`
- `app/Domain/Core/Inventory/Http/Controllers/GoodsReceivingController.php`
- `app/Domain/Core/Inventory/Http/Controllers/ProductBatchController.php`
