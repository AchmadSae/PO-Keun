# ADR-0005: Core Transaction dengan Optional Vertical Snapshot

- **Status:** Approved
- **Tanggal:** 2026-12-06
- **Disetujui:** 2026-12-09, Achmad (open decisions diresolusi dengan rekomendasi di bagian akhir)
- **Terkait:** PRD.md §3.3–§3.4, §8, §13.2, ADR-0001, ADR-0003
- **Scope:** Model transaksi lintas F&B dan Retail

## Konteks

F&B membutuhkan modifier, table/session, queue, dan kitchen status. Retail membutuhkan SKU/variant, UOM, stock transfer, return/exchange, dan optional serial/batch/expiry/warranty. Membuat dua tabel transaksi akan menggandakan payment, stock, profit, report, dan audit. Memaksa semua field vertical ke transaksi core membuat retail wajib memiliki kitchen state atau F&B wajib memiliki serial trace.

Historical transaction juga tidak boleh berubah ketika product, price, modifier, variant, UOM, profile, atau capability configuration berubah.

## Keputusan

PO-keun memakai **satu Core Transaction aggregate** di tenant database dengan **optional normalized vertical records dan immutable snapshots**.

### Core transaction

Core menyimpan invariant yang berlaku lintas vertical:

- tenant context implicit dari database;
- `outlet_id`;
- invoice/order identity;
- origin/channel (`pos`, `qr`, future channels);
- transaction/payment status;
- totals, discount, tax/service charge sesuai policy;
- customer/cashier/shift reference bila relevan;
- idempotency/payment references;
- stock commit state;
- created/void/refund linkage.

`TransactionDetail` menyimpan product reference, quantity, unit price, discount, tax, cost/profit snapshot, dan display snapshot yang dibutuhkan receipt.

### Optional vertical records

- F&B: `table_session`, `order_queue`, `transaction_modifiers`, `kitchen_orders`/`kitchen_items`, reservation/pre-order link.
- Retail: `product_variant`, `transaction_variant_snapshot`, `uom_snapshot`, `stock_transfer`, `transaction_trace`/serial-batch allocation, exchange link.
- Shared core tetap menjadi owner payment, stock mutation, refund/return, profit, and audit relation.

Vertical-specific records memiliki FK ke core transaction/detail **di tenant database yang sama**, nullable/optional sesuai capability. Tidak ada `kitchen_status` atau `serial_no` yang menjadi required field global hanya karena satu vertical membutuhkannya.

### Snapshot rule

Pada saat transaksi dibuat/confirmed, simpan snapshot immutable untuk:

- product title/SKU/barcode/variant;
- selected modifier dan price delta;
- UOM dan conversion factor;
- profile/capability context;
- tax/discount/pricing rule yang diterapkan;
- serial/batch/expiry/warranty assignment bila aktif;
- kitchen/order instruction bila F&B.

Gunakan typed columns/relational rows untuk nilai yang perlu constraint, index, stock allocation, atau report. JSONB hanya untuk display metadata/snapshot yang tidak menjadi invariant utama. Jangan mengandalkan JSONB untuk semua domain relation.

### State separation

- Core transaction state mengatur lifecycle financial/payment.
- F&B kitchen state mengatur preparation/served.
- Retail fulfillment/trace state mengatur picking/transfer/return.
- State machine vertical tidak boleh mengubah payment/stock tanpa application service yang idempotent dan diaudit.

## Alternatif yang Ditolak

| Alternatif | Alasan ditolak |
|---|---|
| Tabel transaksi F&B dan Retail terpisah | Duplikasi payment, stock, profit, report, audit, dan subscription integration. |
| Semua field vertical dimasukkan ke `transactions` | Schema penuh nullable field, invariant ambigu, dan vertical saling memaksakan semantics. |
| Semua data vertical dimasukkan JSONB | Sulit divalidasi, di-index, di-join, dan dijaga integritas stock/report. |
| Membaca harga/product live untuk receipt lama | Historical receipt dan profit berubah ketika master product diedit. |

## Konsekuensi

- Core transaction schema lebih stabil, tetapi membutuhkan table/record optional dan snapshot discipline.
- Refund/return/exchange harus menentukan reversal relation lintas optional vertical context.
- Report membutuhkan adapter/metric per profile tanpa mengubah core financial definition.
- Existing `transaction_details.kitchen_status` perlu dievaluasi saat migrasi; target architecture memindahkan kitchen semantics ke optional kitchen records jika tidak diperlukan core.

## Quality Gates

- Retail transaction berhasil tanpa table/kitchen record.
- F&B transaction berhasil tanpa serial/batch/expiry record.
- Historical receipt tetap sama setelah product/price/profile berubah.
- Duplicate webhook/stock commit tidak menggandakan detail atau mutation.
- Modifier, variant, UOM, dan trace snapshot dapat direkonstruksi untuk audit.

## Keputusan yang Disetujui

1. Apakah snapshot memakai kolom JSONB atau child table typed? **Keputusan:** child table untuk invariant/query, JSONB terbatas untuk display snapshot.
2. Apakah order queue satu aggregate dengan transaction atau record terpisah? **Keputusan:** record terpisah yang mereferensi transaction.
3. Apakah payment split/bill disiapkan MVP? **Keputusan:** pertahankan satu payment aggregate dulu; split bill sebagai extension.
