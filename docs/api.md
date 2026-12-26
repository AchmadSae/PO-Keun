# API Documentation (OpenAPI / Swagger-style)

HTTP API tenant didokumentasikan otomatis dari route dan controller dengan [dedoc/scramble](https://scramble.dedoc.co). Provider: `app/Providers/ApiDocsServiceProvider.php`.

| Apa | Di mana |
|---|---|
| UI interaktif | `http://localhost:8000/docs/api` |
| Spec OpenAPI 3.1 (live) | `http://localhost:8000/docs/api.json` |
| Spec yang di-commit | [docs/api/openapi.json](api/openapi.json) |

UI hanya terbuka di environment `local`/`staging`. Untuk production set `app.api_docs_public` secara eksplisit (jangan default).

## Endpoint saat ini

| Method | Path | Modul | Auth |
|---|---|---|---|
| GET | `/api/qr/{qr_uuid}` | Fnb | publik (QR UUID = capability) |
| GET | `/api/qr/{session}/menu` | Fnb | publik (session UUID) |
| POST | `/api/qr/{session}/checkout` | Fnb | publik (session UUID) |
| GET | `/api/order-status/{token}` | Fnb | publik (token acak transaksi) |
| GET | `/api/queue-display/{display_token}` | Fnb | publik (token acak layar, capability `fnb.queue.manage`) |
| POST | `/api/webhooks/midtrans` | Core/Payment | signature `sha512(order_id+status_code+gross_amount+server_key)` |
| POST | `/api/webhooks/xendit` | Core/Payment | header `X-CALLBACK-TOKEN` |

Webhook billing langganan platform (P6-02) bukan bagian dari API tenant: dilayani di **domain pusat** (tanpa tenant, tanpa sesi/CSRF) dan tidak ada di `openapi.json`.

| Method | Path | Modul | Auth |
|---|---|---|---|
| POST | `/billing/webhooks/midtrans` | Platform | signature `sha512(order_id+status_code+gross_amount+MIDTRANS_BILLING_SERVER_KEY)` |
| POST | `/billing/webhooks/xendit` | Platform | header `X-CALLBACK-TOKEN` = `XENDIT_BILLING_CALLBACK_TOKEN` |

Kredensial billing platform terpisah dari `PaymentSetting` tenant. Notifikasi terverifikasi selalu dijawab 200 (idempoten per provider + id event); signature salah 403, provider belum dikonfigurasi 503. Detail: [runbook subscription](runbooks/subscription.md).

Semua request di-resolve ke tenant dari host (`https://<slug>.<domain>/api/...`); tidak ada tenant id di request (ADR-0002). Dashboard merchant adalah aplikasi Inertia dan bukan bagian dari API ini.

### QR menu publik (P4-01, modifier P4-02)

```json
GET /api/qr/{session}/menu

200 { "success": true, "data": { "table": {...}, "session": {...}, "categories": [
  { "id": 1, "name": "Minuman", "products": [
    { "id": 12, "title": "Kopi Susu", "price": 15000, "stock": 20, "out_of_stock": false,
      "modifier_groups": [
        { "id": 1, "name": "Level Gula", "min_select": 1, "max_select": 1, "is_required": true,
          "modifiers": [{ "id": 1, "name": "Normal", "price_delta": 0 }, { "id": 2, "name": "Tanpa Gula", "price_delta": 0 }] }
      ] }
  ] }
] } }
```

Produk diambil dari outlet meja (harga dan stok per outlet; stok 0 tampil `out_of_stock: true`, bukan disembunyikan). Sesi harus ada (404), dan belum kedaluwarsa/ditutup (410). Masa berlaku sesi diatur server, bawaan 3600 detik, dapat diubah lewat `tenant_profiles.config.fnb.qr_session_ttl_seconds`. `modifier_groups` hanya tampil bila profil efektif tenant punya capability `fnb.modifier.manage` (mis. profil `retail_store` tidak pernah melihatnya); array kosong bila tidak.

### QR checkout (P3-04, modifier P4-02, bayar P4-03)

```json
POST /api/qr/{session}/checkout
{ "items": [{ "product_id": 12, "qty": 2, "modifier_ids": [2] }], "customer_id": null, "payment_method": "midtrans", "pickup_at": null }

200 { "success": true, "data": { "invoice": "QR-AB12CD34", "grand_total": 36000, "payment_url": "https://...", "status_url": "https://.../order-status/{token}" } }
```

Harga dan total dihitung server dari katalog (harga jual + pricing rule aktif jenis diskon standar/grosir + selisih harga modifier terpilih). Klien hanya mengirim produk, jumlah dan `modifier_ids`; harga modifier, `grand_total` atau `discount` dari klien diabaikan. Server menolak (422) bila grup modifier wajib tidak dipilih, jumlah pilihan di luar rentang min/maks grup, atau modifier bukan milik produk tersebut. Pilihan modifier disalin ke `transaction_detail_modifiers` saat baris dibuat (ADR-0005): mengubah atau menghapus modifier setelahnya tidak mengubah pesanan lama. Sesi harus ada (404), belum kedaluwarsa/ditutup (410), dan masih terbuka untuk pesanan baru, status `ordering`/`waiting_payment` (422 bila sudah dibayar/sedang disajikan).

`payment_method` adalah `cash` atau gateway yang aktif di `PaymentSetting` tenant (`midtrans`/`xendit`); transaksi dibuat dengan status `pending`. Untuk gateway, tautan/token bayar dibuat pada request yang sama (di dalam transaksi DB yang sama dengan pesanan): bila gateway gagal atau belum dikonfigurasi, seluruh checkout dibatalkan (502), tidak ada pesanan yang tertinggal tanpa cara dibayar. Webhook `paid` (P3-05) mengurangi stok lewat `CommitTransactionStockJob` persis sekali; webhook yang sama dikirim ulang atau `failed`/`expired` tidak mengubah stok atau status `paid` yang sudah tercapai.

`pickup_at` (opsional, P4-06) menjadikan pesanan pre-order: harus berupa waktu di masa depan, ditafsirkan sebagai jam dinding tenant (zona waktu tenant), bukan UTC/server. Pesanan tetap dibuat dan bernomor antrean seperti biasa sekarang juga, tetapi disembunyikan dari layar dapur (P4-05) dan layar antrean publik (di atas) sampai `pickup_at` tiba.

### Status pesanan dan struk publik (P4-03)

```json
GET /api/order-status/{token}

200 { "success": true, "data": { "invoice": "QR-AB12CD34", "payment_status": "paid", "payment_method": "midtrans",
  "payment_url": null, "grand_total": 36000, "queue_number": "INV-005", "outlet": { "name": "...", "address": "..." },
  "items": [{ "product_title": "Kopi Susu", "qty": 2, "price": 36000, "modifiers": [{ "group_name": "Level Gula", "modifier_name": "Tanpa Gula", "price_delta": 0, "qty": 2 }] }] } }
```

`{token}` adalah `public_receipt_token` acak (40 karakter) yang dibuat saat checkout QR, bukan id transaksi atau invoice; tidak ada jalur untuk membuka pesanan lewat id/invoice di endpoint ini. Halaman publik (`GET /order-status/{token}`, Inertia, tanpa login) polling endpoint ini selama status `pending`; `payment_url` hanya tampil selagi menunggu bayar. Setelah `paid`, data yang sama berfungsi sebagai struk (nama/alamat outlet, item, modifier, total, nomor antrean). `queue_number` adalah nomor tampilan ("INV-001" bawaan), bukan integer mentah; format (awalan dan jumlah digit) dapat diubah per tenant lewat `tenant_profiles.config.fnb.queue_number_prefix`/`fnb.queue_number_pad`.

### Layar antrean publik (P4-04)

```json
GET /api/queue-display/{display_token}

200 { "success": true, "data": { "outlet_name": "Outlet Utama",
  "processing": ["INV-001", "INV-002"], "ready": ["INV-003"] } }
```

`{display_token}` identifikasi layar TV/monitor outlet, acak (40 karakter), dibuat sekali lewat `php artisan tenants:run <slug> -- "fnb:queue-display {outlet_id}"` (mencetak URL layarnya); bukan id outlet, jadi tidak bisa ditebak. Di balik capability `fnb.queue.manage` (404 bila tenant tidak mengaktifkannya). Hanya pesanan yang **sudah dibayar** (`payment_status=paid`) pada hari berjalan (zona waktu tenant) yang tampil, dikelompokkan `processing` (`queued`/`preparing`) dan `ready`; pesanan `pending`/`failed`/`served`/`cancelled` tidak pernah tampil. Halaman publik (`GET /queue-display/{display_token}`, Inertia, tanpa login, tanpa WebSocket) polling endpoint ini tiap beberapa detik.

Penomoran antrean atomik per outlet per hari (kunci unik `outlet_id+queue_date+queue_number`, dikunci saat mengambil nomor berikutnya agar pesanan paralel tidak pernah mendapat nomor yang sama); nomor kembali ke 1 pada hari berikutnya menurut zona waktu tenant (`tenants.timezone`), bukan zona waktu server.

Semua endpoint QR publik dibatasi laju (`FNB_QR_RATE_LIMIT`, bawaan 60 request/menit per IP).

## Memperbarui dokumentasi

```bash
docker compose exec app php artisan scramble:export --path=docs/api/openapi.json
```

`tests/Feature/Platform/ApiDocsTest` gagal jika spec yang di-commit tidak sama dengan route `/api/*` yang terdaftar, sehingga dokumentasi tidak bisa tertinggal diam-diam.

Menambah endpoint baru: letakkan route di `app/Domain/<Module>/api.php`, pakai `$request->validate()` atau FormRequest dan return type/JSON yang jelas agar Scramble dapat menyimpulkan skema. Endpoint yang membaca `$request->input()` langsung (seperti webhook) harus dideskripsikan di `ApiDocsServiceProvider`.

## Keterbatasan yang diketahui

- Export dijalankan dari konteks central; kolom model tenant belum terbaca (warning `MD001`), tidak memengaruhi isi spec.
