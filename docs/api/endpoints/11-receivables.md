# Piutang

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

Piutang pelanggan (bayar nanti), pembayaran cicilan, umur piutang dan dokumen.

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| GET | `/dashboard/aging` | Daftar Aging | login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` |
| GET | `/dashboard/documents/receivables/{receivable}/pdf` | Receivable | login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` |
| GET | `/dashboard/receivables` | Daftar Receivables | login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` |
| GET | `/dashboard/receivables/aging` | Aging | login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` |
| GET | `/dashboard/receivables/customer-statement` | Customer Statement | login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` |
| GET | `/dashboard/receivables/{receivable}` | Detail Receivables | login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` |
| PATCH | `/dashboard/receivables/{receivable}/collection-notes` | Update Collection Notes | login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` |
| POST | `/dashboard/receivables/{receivable}/pay` | Pay | login tenant (sesi) · permission `receivables-pay` · capability `core.customer.manage` |
| POST | `/dashboard/receivables/{receivable}/share-campaign` | Share Receivable | login tenant (sesi) · permission `crm-campaigns-create` · capability `core.customer.manage` |

## GET /dashboard/aging

Daftar Aging

- **URL:** `{tenant_url}/dashboard/aging`
- **Route:** `aging.index` · `AgingController@index`
- **Akses:** login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/documents/receivables/{receivable}/pdf

Receivable

- **URL:** `{tenant_url}/dashboard/documents/receivables/{receivable}/pdf`
- **Route:** `pdf.receivables.show` · `DocumentController@receivable`
- **Akses:** login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** file (PDF/unduhan)
- **Parameter path:** `receivable`

## GET /dashboard/receivables

Daftar Receivables

- **URL:** `{tenant_url}/dashboard/receivables`
- **Route:** `receivables.index` · `ReceivableController@index`
- **Akses:** login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/receivables/aging

Aging

- **URL:** `{tenant_url}/dashboard/receivables/aging`
- **Route:** `receivables.aging` · `ReceivableController@aging`
- **Akses:** login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

Respon JSON: `aging_summary` (per bucket umur), `top_customers` (10 pelanggan dengan sisa piutang belum lunas terbesar; total dan dibayar hanya dari piutang yang belum lunas), `collection_rate`.

## GET /dashboard/receivables/customer-statement

Customer Statement

- **URL:** `{tenant_url}/dashboard/receivables/customer-statement`
- **Route:** `receivables.customer-statement` · `ReceivableController@customerStatement`
- **Akses:** login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** JSON

| Field | Aturan |
|---|---|
| `customer_id` | required, exists:customers,id |

Contoh query:

```
?customer_id=%7B%7Bcustomer%7D%7D
```

## GET /dashboard/receivables/{receivable}

Detail Receivables

- **URL:** `{tenant_url}/dashboard/receivables/{receivable}`
- **Route:** `receivables.show` · `ReceivableController@show`
- **Akses:** login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `receivable`

## PATCH /dashboard/receivables/{receivable}/collection-notes

Update Collection Notes

- **URL:** `{tenant_url}/dashboard/receivables/{receivable}/collection-notes`
- **Route:** `receivables.collection-notes` · `ReceivableController@updateCollectionNotes`
- **Akses:** login tenant (sesi) · permission `receivables-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `receivable`

| Field | Aturan |
|---|---|
| `collection_notes` | nullable, string, max:2000 |

Contoh body (JSON):

```json
{
    "collection_notes": null
}
```

## POST /dashboard/receivables/{receivable}/pay

Pay

- **URL:** `{tenant_url}/dashboard/receivables/{receivable}/pay`
- **Route:** `receivables.pay` · `ReceivableController@pay`
- **Akses:** login tenant (sesi) · permission `receivables-pay` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `receivable`
- **Validasi:** `PayReceivableRequest`

| Field | Aturan |
|---|---|
| `amount` | required, numeric, min:1 |
| `bank_account_id` | nullable, integer, exists:bank_accounts,id |
| `method` | required, string, max:30 |
| `note` | nullable, string, max:500 |
| `paid_at` | required, date |

Contoh body (JSON):

```json
{
    "amount": 1000,
    "bank_account_id": null,
    "method": "contoh",
    "note": null,
    "paid_at": "2027-06-30"
}
```

## POST /dashboard/receivables/{receivable}/share-campaign

Share Receivable

- **URL:** `{tenant_url}/dashboard/receivables/{receivable}/share-campaign`
- **Route:** `receivables.share-campaign` · `CrmCampaignController@shareReceivable`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-create` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `receivable`
