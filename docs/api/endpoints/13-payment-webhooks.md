# Webhook pembayaran

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

Notifikasi Midtrans dan Xendit untuk transaksi tenant. Script koleksi menghitung signature Midtrans dari `midtrans_server_key` (harus sama dengan server key di Pengaturan Pembayaran tenant).

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| POST | `/api/webhooks/midtrans` | Notifikasi pembayaran Midtrans | provider pembayaran (signature/token) |
| POST | `/api/webhooks/xendit` | Callback pembayaran Xendit | provider pembayaran (signature/token) |

## POST /api/webhooks/midtrans

Notifikasi pembayaran Midtrans

- **URL:** `{tenant_url}/api/webhooks/midtrans`
- **Route:** `webhooks.midtrans` · `PaymentWebhookController@midtrans`
- **Akses:** provider pembayaran (signature/token)
- **Respon:** JSON

`signature_key` dihitung script: `sha512(order_id + status_code + gross_amount + midtrans_server_key)`. Isi `midtrans_server_key` sama dengan server key di Pengaturan Pembayaran tenant dan aktifkan Midtrans. Kirim ulang request yang sama: tetap 200, status `paid` tidak berubah (idempoten).

Contoh body (JSON):

```json
{
    "order_id": "{{invoice}}",
    "status_code": "200",
    "gross_amount": "{{gross_amount}}",
    "transaction_status": "settlement",
    "fraud_status": "accept",
    "transaction_id": "midtrans-test-1",
    "signature_key": "{{midtrans_signature}}"
}
```

## POST /api/webhooks/xendit

Callback pembayaran Xendit

- **URL:** `{tenant_url}/api/webhooks/xendit`
- **Route:** `webhooks.xendit` · `PaymentWebhookController@xendit`
- **Akses:** provider pembayaran (signature/token)
- **Respon:** JSON

Header `X-CALLBACK-TOKEN` harus sama dengan callback token Xendit di Pengaturan Pembayaran tenant.

Contoh body (JSON):

```json
{
    "id": "xendit-test-1",
    "external_id": "{{invoice}}",
    "status": "PAID",
    "paid_amount": "{{gross_amount}}"
}
```
