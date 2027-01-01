# Receivables

Kembali ke indeks dokumentasi: `docs/README.md`

## Tujuan

Mencatat piutang pelanggan yang berasal dari transaksi `pay_later` dan menyediakan alur pelunasan bertahap.

## Fitur Saat Ini

- list piutang
- filter status, customer, invoice, due date
- detail piutang
- pembayaran parsial
- status `unpaid`, `partial`, `paid`, `overdue`
- PDF receivable

## Halaman dan Route

- `dashboard/receivables`
- `receivables.show`
- `receivables.pay`
- `pdf.receivables.show`

## Permission

- `receivables-access`
- `receivables-pay`

## Alur User

1. checkout `pay_later` membuat receivable
2. user memantau daftar piutang
3. user mencatat pembayaran
4. sistem memperbarui nilai `paid`, `remaining`, dan `status`

## Integrasi Data

- `receivables`
- `receivable_payments`
- `transactions`
- `customers`
- `bank_accounts`

## Efek Bisnis Penting

- pembayaran tidak bisa melebihi sisa piutang, juga bila dikirim dua kali
- umur piutang dihitung dari hari setelah jatuh tempo: `current`, `0-30`, `31-60`, `61-90`, `90+`
- FE baru memakai `/api/v1/receivables` dengan aturan yang sama
- pembayaran receivable ikut memengaruhi `payment_status` transaksi terkait
- sales return dapat mengoreksi total receivable jika retur berasal dari transaksi piutang

## Batasan Saat Ini

- belum ada reminder otomatis eksternal
- belum ada approval flow pembayaran

## File Sentral

- `app/Domain/Core/Customer/Http/Controllers/ReceivableController.php`
- `resources/js/Pages/Dashboard/Receivables`
