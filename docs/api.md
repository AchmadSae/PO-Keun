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
| POST | `/api/qr/{session}/checkout` | Fnb | publik (session UUID) |
| POST | `/api/webhooks/midtrans` | Core/Payment | signature `sha512(order_id+status_code+gross_amount+server_key)` |
| POST | `/api/webhooks/xendit` | Core/Payment | header `X-CALLBACK-TOKEN` |

Semua request di-resolve ke tenant dari host (`https://<slug>.<domain>/api/...`); tidak ada tenant id di request (ADR-0002). Dashboard merchant adalah aplikasi Inertia dan bukan bagian dari API ini.

### QR checkout (P3-04)

```json
POST /api/qr/{session}/checkout
{ "items": [{ "product_id": 12, "qty": 2 }], "customer_id": null, "payment_method": "midtrans" }

200 { "success": true, "data": { "invoice": "QR-AB12CD34", "grand_total": 36000, "payment_url": "https://..." } }
```

Harga dan total dihitung server dari katalog (harga jual + pricing rule aktif jenis diskon standar/grosir). Klien hanya mengirim produk dan jumlah; `grand_total` atau `discount` dari klien diabaikan. Sesi harus ada (404) dan masih terbuka, status `ordering`/`waiting_payment` (422).

## Memperbarui dokumentasi

```bash
docker compose exec app php artisan scramble:export --path=docs/api/openapi.json
```

`tests/Feature/Platform/ApiDocsTest` gagal jika spec yang di-commit tidak sama dengan route `/api/*` yang terdaftar, sehingga dokumentasi tidak bisa tertinggal diam-diam.

Menambah endpoint baru: letakkan route di `app/Domain/<Module>/api.php`, pakai `$request->validate()` atau FormRequest dan return type/JSON yang jelas agar Scramble dapat menyimpulkan skema. Endpoint yang membaca `$request->input()` langsung (seperti webhook) harus dideskripsikan di `ApiDocsServiceProvider`.

## Keterbatasan yang diketahui

- Export dijalankan dari konteks central; kolom model tenant belum terbaca (3 warning `MD001`), tidak memengaruhi isi spec.
