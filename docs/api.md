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
| POST | `/api/webhooks/midtrans` | Core/Payment | signature `sha512(order_id+status_code+gross_amount+server_key)` |
| POST | `/api/webhooks/xendit` | Core/Payment | header `X-CALLBACK-TOKEN` |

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

### QR checkout (P3-04, modifier P4-02)

```json
POST /api/qr/{session}/checkout
{ "items": [{ "product_id": 12, "qty": 2, "modifier_ids": [2] }], "customer_id": null, "payment_method": "midtrans" }

200 { "success": true, "data": { "invoice": "QR-AB12CD34", "grand_total": 36000, "payment_url": "https://..." } }
```

Harga dan total dihitung server dari katalog (harga jual + pricing rule aktif jenis diskon standar/grosir + selisih harga modifier terpilih). Klien hanya mengirim produk, jumlah dan `modifier_ids`; harga modifier, `grand_total` atau `discount` dari klien diabaikan. Server menolak (422) bila grup modifier wajib tidak dipilih, jumlah pilihan di luar rentang min/maks grup, atau modifier bukan milik produk tersebut. Pilihan modifier disalin ke `transaction_detail_modifiers` saat baris dibuat (ADR-0005): mengubah atau menghapus modifier setelahnya tidak mengubah pesanan lama. Sesi harus ada (404), belum kedaluwarsa/ditutup (410), dan masih terbuka untuk pesanan baru, status `ordering`/`waiting_payment` (422 bila sudah dibayar/sedang disajikan).

Semua endpoint QR publik dibatasi laju (`FNB_QR_RATE_LIMIT`, bawaan 60 request/menit per IP).

## Memperbarui dokumentasi

```bash
docker compose exec app php artisan scramble:export --path=docs/api/openapi.json
```

`tests/Feature/Platform/ApiDocsTest` gagal jika spec yang di-commit tidak sama dengan route `/api/*` yang terdaftar, sehingga dokumentasi tidak bisa tertinggal diam-diam.

Menambah endpoint baru: letakkan route di `app/Domain/<Module>/api.php`, pakai `$request->validate()` atau FormRequest dan return type/JSON yang jelas agar Scramble dapat menyimpulkan skema. Endpoint yang membaca `$request->input()` langsung (seperti webhook) harus dideskripsikan di `ApiDocsServiceProvider`.

## Keterbatasan yang diketahui

- Export dijalankan dari konteks central; kolom model tenant belum terbaca (warning `MD001`), tidak memengaruhi isi spec.
