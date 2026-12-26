# Laporan dan audit

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

Laporan penjualan, laba, insight, laporan retail dan audit log tenant.

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| GET | `/dashboard/audit-logs` | Daftar Audit Logs | login tenant (sesi) · permission `audit-logs-access` · capability `core.reports.view` |
| GET | `/dashboard/audit-logs/{auditLog}` | Detail Audit Logs | login tenant (sesi) · permission `audit-logs-access` · capability `core.reports.view` |
| GET | `/dashboard/reports/insights` | Daftar Insights | login tenant (sesi) · permission `reports-access` · capability `core.pos.checkout` · capability `core.reports.view` |
| GET | `/dashboard/reports/profits` | Daftar Profits | login tenant (sesi) · permission `profits-access` · capability `core.pos.checkout` · capability `core.reports.view` |
| GET | `/dashboard/reports/retail` | Daftar Retail | login tenant (sesi) · permission `retail-reports-access` · capability `retail.reports.view` |
| GET | `/dashboard/reports/sales` | Daftar Sales | login tenant (sesi) · permission `reports-access` · capability `core.pos.checkout` · capability `core.reports.view` |

## GET /dashboard/audit-logs

Daftar Audit Logs

- **URL:** `{tenant_url}/dashboard/audit-logs`
- **Route:** `audit-logs.index` · `AuditLogController@index`
- **Akses:** login tenant (sesi) · permission `audit-logs-access` · capability `core.reports.view` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/audit-logs/{auditLog}

Detail Audit Logs

- **URL:** `{tenant_url}/dashboard/audit-logs/{auditLog}`
- **Route:** `audit-logs.show` · `AuditLogController@show`
- **Akses:** login tenant (sesi) · permission `audit-logs-access` · capability `core.reports.view` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `auditLog`

## GET /dashboard/reports/insights

Daftar Insights

- **URL:** `{tenant_url}/dashboard/reports/insights`
- **Route:** `reports.insights.index` · `AdvancedSalesInsightsController@index`
- **Akses:** login tenant (sesi) · permission `reports-access` · capability `core.pos.checkout` · capability `core.reports.view` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/reports/profits

Daftar Profits

- **URL:** `{tenant_url}/dashboard/reports/profits`
- **Route:** `reports.profits.index` · `ProfitReportController@index`
- **Akses:** login tenant (sesi) · permission `profits-access` · capability `core.pos.checkout` · capability `core.reports.view` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/reports/retail

Daftar Retail

- **URL:** `{tenant_url}/dashboard/reports/retail`
- **Route:** `reports.retail.index` · `RetailReportController@index`
- **Akses:** login tenant (sesi) · permission `retail-reports-access` · capability `retail.reports.view` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/reports/sales

Daftar Sales

- **URL:** `{tenant_url}/dashboard/reports/sales`
- **Route:** `reports.sales.index` · `SalesReportController@index`
- **Akses:** login tenant (sesi) · permission `reports-access` · capability `core.pos.checkout` · capability `core.reports.view` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
