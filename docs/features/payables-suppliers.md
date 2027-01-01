# Payables & Suppliers

Kembali ke indeks dokumentasi: `docs/README.md`

## Tujuan

Menangani master supplier dan pencatatan hutang supplier beserta pelunasannya.

## Fitur Saat Ini

- CRUD supplier
- list payables
- detail payable
- pembayaran hutang supplier
- status hutang
- PDF payable

## Halaman dan Route

- `dashboard/suppliers`
- `dashboard/payables`
- `payables.show`
- `payables.pay`
- `pdf.payables.show`

## Permission

- `suppliers-access`
- `payables-access`
- `payables-pay`

## Alur User

1. admin/kasir mengelola data supplier
2. hutang supplier dicatat pada modul payable
3. pembayaran dicatat bertahap sampai lunas
4. user dapat membuka detail dan dokumen hutang

## Integrasi Data

- `suppliers`
- `payables`
- `payable_payments`
- `bank_accounts`

## Efek Bisnis Penting

- setiap penerimaan barang menambah hutang PO-nya; pembayaran yang sudah masuk, nomor dokumen, dan jatuh tempo dari penerimaan pertama tetap
- supplier yang memiliki hutang tidak bisa dihapus
- payable tidak hanya master data; status hutang menentukan visibilitas kewajiban operasional
- dokumen PDF hutang tersedia untuk kebutuhan administrasi

## Batasan Saat Ini

- supplier, PO, dan hutang milik toko, tidak dibagi per outlet; penerimaan barang dan retur supplier milik outlet

## File Sentral

- `app/Domain/Core/Purchasing/Http/Controllers/SupplierController.php`
- `app/Domain/Core/Purchasing/Http/Controllers/PayableController.php`
- `app/Domain/Core/Purchasing/Services/PayableService.php`
- `app/Domain/Core/Purchasing/api_v1.php` (endpoint `/api/v1`)
- `resources/js/Pages/Dashboard/Suppliers`
- `resources/js/Pages/Dashboard/Payables`
