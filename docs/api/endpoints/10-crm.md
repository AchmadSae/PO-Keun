# CRM: segmen, voucher dan kampanye

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

Segmen pelanggan, voucher, kampanye pesan dan pengingat.

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| POST | `/dashboard/crm-campaign-logs/{log}/mark-sent` | Mark Log Sent | login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` |
| POST | `/dashboard/crm-campaign-logs/{log}/skip` | Mark Log Skipped | login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` |
| POST | `/dashboard/crm-campaigns` | Simpan Crm Campaigns baru | login tenant (sesi) · permission `crm-campaigns-create` · capability `core.customer.manage` |
| GET | `/dashboard/crm-campaigns` | Daftar Crm Campaigns | login tenant (sesi) · permission `crm-campaigns-access` · capability `core.customer.manage` |
| GET | `/dashboard/crm-campaigns/create` | Form tambah Crm Campaigns | login tenant (sesi) · permission `crm-campaigns-create` · capability `core.customer.manage` |
| POST | `/dashboard/crm-campaigns/{crmCampaign}/cancel` | Cancel | login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` |
| POST | `/dashboard/crm-campaigns/{crmCampaign}/process` | Process | login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` |
| PUT/PATCH | `/dashboard/crm-campaigns/{crm_campaign}` | Ubah Crm Campaigns | login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` |
| DELETE | `/dashboard/crm-campaigns/{crm_campaign}` | Hapus Crm Campaigns | login tenant (sesi) · permission `crm-campaigns-delete` · capability `core.customer.manage` |
| GET | `/dashboard/crm-campaigns/{crm_campaign}` | Detail Crm Campaigns | login tenant (sesi) · permission `crm-campaigns-access` · capability `core.customer.manage` |
| GET | `/dashboard/crm-campaigns/{crm_campaign}/edit` | Form ubah Crm Campaigns | login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` |
| GET | `/dashboard/crm-reminders` | Daftar Crm Reminders | login tenant (sesi) · permission `crm-reminders-access` · capability `core.customer.manage` |
| POST | `/dashboard/customer-segments` | Simpan Customer Segments baru | login tenant (sesi) · permission `customer-segments-create` · capability `core.customer.manage` |
| GET | `/dashboard/customer-segments` | Daftar Customer Segments | login tenant (sesi) · permission `customer-segments-access` · capability `core.customer.manage` |
| GET | `/dashboard/customer-segments/create` | Form tambah Customer Segments | login tenant (sesi) · permission `customer-segments-create` · capability `core.customer.manage` |
| POST | `/dashboard/customer-segments/{customerSegment}/members` | Store Member | login tenant (sesi) · permission `customer-segments-update` · capability `core.customer.manage` |
| DELETE | `/dashboard/customer-segments/{customerSegment}/members/{customer}` | Destroy Member | login tenant (sesi) · permission `customer-segments-update` · capability `core.customer.manage` |
| PUT/PATCH | `/dashboard/customer-segments/{customer_segment}` | Ubah Customer Segments | login tenant (sesi) · permission `customer-segments-update` · capability `core.customer.manage` |
| DELETE | `/dashboard/customer-segments/{customer_segment}` | Hapus Customer Segments | login tenant (sesi) · permission `customer-segments-delete` · capability `core.customer.manage` |
| GET | `/dashboard/customer-segments/{customer_segment}` | Detail Customer Segments | login tenant (sesi) · permission `customer-segments-access` · capability `core.customer.manage` |
| GET | `/dashboard/customer-segments/{customer_segment}/edit` | Form ubah Customer Segments | login tenant (sesi) · permission `customer-segments-update` · capability `core.customer.manage` |
| POST | `/dashboard/customer-vouchers` | Simpan Customer Vouchers baru | login tenant (sesi) · permission `customer-vouchers-create` · capability `core.customer.manage` |
| GET | `/dashboard/customer-vouchers` | Daftar Customer Vouchers | login tenant (sesi) · permission `customer-vouchers-access` · capability `core.customer.manage` |
| GET | `/dashboard/customer-vouchers/create` | Form tambah Customer Vouchers | login tenant (sesi) · permission `customer-vouchers-create` · capability `core.customer.manage` |
| PUT/PATCH | `/dashboard/customer-vouchers/{customer_voucher}` | Ubah Customer Vouchers | login tenant (sesi) · permission `customer-vouchers-update` · capability `core.customer.manage` |
| DELETE | `/dashboard/customer-vouchers/{customer_voucher}` | Hapus Customer Vouchers | login tenant (sesi) · permission `customer-vouchers-delete` · capability `core.customer.manage` |
| GET | `/dashboard/customer-vouchers/{customer_voucher}/edit` | Form ubah Customer Vouchers | login tenant (sesi) · permission `customer-vouchers-update` · capability `core.customer.manage` |

## POST /dashboard/crm-campaign-logs/{log}/mark-sent

Mark Log Sent

- **URL:** `{tenant_url}/dashboard/crm-campaign-logs/{log}/mark-sent`
- **Route:** `crm-campaign-logs.mark-sent` · `CrmCampaignController@markLogSent`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `log`

## POST /dashboard/crm-campaign-logs/{log}/skip

Mark Log Skipped

- **URL:** `{tenant_url}/dashboard/crm-campaign-logs/{log}/skip`
- **Route:** `crm-campaign-logs.skip` · `CrmCampaignController@markLogSkipped`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `log`

## POST /dashboard/crm-campaigns

Simpan Crm Campaigns baru

- **URL:** `{tenant_url}/dashboard/crm-campaigns`
- **Route:** `crm-campaigns.store` · `CrmCampaignController@store`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-create` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `CrmCampaignRequest`

| Field | Aturan |
|---|---|
| `audience_filters` | nullable, array |
| `audience_filters.customer_type` | nullable, in:all,member,non_member |
| `audience_filters.receivable_status` | nullable, in:all,has_receivable,overdue,due_soon |
| `audience_filters.segment_ids` | nullable, array |
| `audience_filters.segment_ids.*` | integer, exists:customer_segments,id |
| `audience_filters.voucher_filter` | nullable, in:all,has_active_voucher,no_active_voucher |
| `channel` | required, in:internal,whatsapp_link |
| `message_template` | nullable, string, max:4000 |
| `name` | required, string, max:255 |
| `save_as_draft` | nullable, boolean |
| `type` | required, in:promo_broadcast,invoice_share,due_date_reminder,repeat_order_reminder |

Contoh body (JSON):

```json
{
    "audience_filters": {
        "customer_type": null,
        "receivable_status": null,
        "segment_ids": [
            "{{customer_segment}}"
        ],
        "voucher_filter": null
    },
    "channel": "internal",
    "message_template": null,
    "name": "Contoh Name",
    "save_as_draft": null,
    "type": "promo_broadcast"
}
```

## GET /dashboard/crm-campaigns

Daftar Crm Campaigns

- **URL:** `{tenant_url}/dashboard/crm-campaigns`
- **Route:** `crm-campaigns.index` · `CrmCampaignController@index`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/crm-campaigns/create

Form tambah Crm Campaigns

- **URL:** `{tenant_url}/dashboard/crm-campaigns/create`
- **Route:** `crm-campaigns.create` · `CrmCampaignController@create`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-create` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## POST /dashboard/crm-campaigns/{crmCampaign}/cancel

Cancel

- **URL:** `{tenant_url}/dashboard/crm-campaigns/{crmCampaign}/cancel`
- **Route:** `crm-campaigns.cancel` · `CrmCampaignController@cancel`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `crmCampaign`

## POST /dashboard/crm-campaigns/{crmCampaign}/process

Process

- **URL:** `{tenant_url}/dashboard/crm-campaigns/{crmCampaign}/process`
- **Route:** `crm-campaigns.process` · `CrmCampaignController@process`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `crmCampaign`

## PUT|PATCH /dashboard/crm-campaigns/{crm_campaign}

Ubah Crm Campaigns

- **URL:** `{tenant_url}/dashboard/crm-campaigns/{crm_campaign}`
- **Route:** `crm-campaigns.update` · `CrmCampaignController@update`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `crm_campaign`
- **Validasi:** `CrmCampaignRequest`

| Field | Aturan |
|---|---|
| `audience_filters` | nullable, array |
| `audience_filters.customer_type` | nullable, in:all,member,non_member |
| `audience_filters.receivable_status` | nullable, in:all,has_receivable,overdue,due_soon |
| `audience_filters.segment_ids` | nullable, array |
| `audience_filters.segment_ids.*` | integer, exists:customer_segments,id |
| `audience_filters.voucher_filter` | nullable, in:all,has_active_voucher,no_active_voucher |
| `channel` | required, in:internal,whatsapp_link |
| `message_template` | nullable, string, max:4000 |
| `name` | required, string, max:255 |
| `save_as_draft` | nullable, boolean |
| `type` | required, in:promo_broadcast,invoice_share,due_date_reminder,repeat_order_reminder |

Contoh body (JSON):

```json
{
    "audience_filters": {
        "customer_type": null,
        "receivable_status": null,
        "segment_ids": [
            "{{customer_segment}}"
        ],
        "voucher_filter": null
    },
    "channel": "internal",
    "message_template": null,
    "name": "Contoh Name",
    "save_as_draft": null,
    "type": "promo_broadcast"
}
```

## DELETE /dashboard/crm-campaigns/{crm_campaign}

Hapus Crm Campaigns

- **URL:** `{tenant_url}/dashboard/crm-campaigns/{crm_campaign}`
- **Route:** `crm-campaigns.destroy` · `CrmCampaignController@destroy`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-delete` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `crm_campaign`

## GET /dashboard/crm-campaigns/{crm_campaign}

Detail Crm Campaigns

- **URL:** `{tenant_url}/dashboard/crm-campaigns/{crm_campaign}`
- **Route:** `crm-campaigns.show` · `CrmCampaignController@show`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `crm_campaign`

## GET /dashboard/crm-campaigns/{crm_campaign}/edit

Form ubah Crm Campaigns

- **URL:** `{tenant_url}/dashboard/crm-campaigns/{crm_campaign}/edit`
- **Route:** `crm-campaigns.edit` · `CrmCampaignController@edit`
- **Akses:** login tenant (sesi) · permission `crm-campaigns-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `crm_campaign`

## GET /dashboard/crm-reminders

Daftar Crm Reminders

- **URL:** `{tenant_url}/dashboard/crm-reminders`
- **Route:** `crm-reminders.index` · `CrmReminderController@index`
- **Akses:** login tenant (sesi) · permission `crm-reminders-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## POST /dashboard/customer-segments

Simpan Customer Segments baru

- **URL:** `{tenant_url}/dashboard/customer-segments`
- **Route:** `customer-segments.store` · `CustomerSegmentController@store`
- **Akses:** login tenant (sesi) · permission `customer-segments-create` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `CustomerSegmentRequest`

| Field | Aturan |
|---|---|
| `auto_rule_type` | nullable, in:spending,purchase_frequency,receivable_behavior |
| `description` | nullable, string, max:1000 |
| `is_active` | nullable, boolean |
| `name` | required, string, max:255 |
| `rule_config` | nullable, array |
| `rule_config.inactivity_days_min` | nullable, integer, min:1 |
| `rule_config.min_total_spent` | nullable, integer, min:0 |
| `rule_config.min_transaction_count` | nullable, integer, min:0 |
| `rule_config.overdue_only` | nullable, boolean |
| `rule_config.recent_days` | nullable, integer, min:1 |
| `rule_config.require_outstanding_receivable` | nullable, boolean |
| `type` | required, in:manual,auto |

Contoh body (JSON):

```json
{
    "auto_rule_type": null,
    "description": null,
    "is_active": null,
    "name": "Contoh Name",
    "rule_config": {
        "inactivity_days_min": null,
        "min_total_spent": null,
        "min_transaction_count": null,
        "overdue_only": null,
        "recent_days": null,
        "require_outstanding_receivable": null
    },
    "type": "manual"
}
```

## GET /dashboard/customer-segments

Daftar Customer Segments

- **URL:** `{tenant_url}/dashboard/customer-segments`
- **Route:** `customer-segments.index` · `CustomerSegmentController@index`
- **Akses:** login tenant (sesi) · permission `customer-segments-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/customer-segments/create

Form tambah Customer Segments

- **URL:** `{tenant_url}/dashboard/customer-segments/create`
- **Route:** `customer-segments.create` · `CustomerSegmentController@create`
- **Akses:** login tenant (sesi) · permission `customer-segments-create` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## POST /dashboard/customer-segments/{customerSegment}/members

Store Member

- **URL:** `{tenant_url}/dashboard/customer-segments/{customerSegment}/members`
- **Route:** `customer-segments.members.store` · `CustomerSegmentController@storeMember`
- **Akses:** login tenant (sesi) · permission `customer-segments-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `customerSegment`

| Field | Aturan |
|---|---|
| `customer_id` | required, integer, exists:customers,id |

Contoh body (JSON):

```json
{
    "customer_id": "{{customer}}"
}
```

## DELETE /dashboard/customer-segments/{customerSegment}/members/{customer}

Destroy Member

- **URL:** `{tenant_url}/dashboard/customer-segments/{customerSegment}/members/{customer}`
- **Route:** `customer-segments.members.destroy` · `CustomerSegmentController@destroyMember`
- **Akses:** login tenant (sesi) · permission `customer-segments-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `customerSegment`, `customer`

## PUT|PATCH /dashboard/customer-segments/{customer_segment}

Ubah Customer Segments

- **URL:** `{tenant_url}/dashboard/customer-segments/{customer_segment}`
- **Route:** `customer-segments.update` · `CustomerSegmentController@update`
- **Akses:** login tenant (sesi) · permission `customer-segments-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `customer_segment`
- **Validasi:** `CustomerSegmentRequest`

| Field | Aturan |
|---|---|
| `auto_rule_type` | nullable, in:spending,purchase_frequency,receivable_behavior |
| `description` | nullable, string, max:1000 |
| `is_active` | nullable, boolean |
| `name` | required, string, max:255 |
| `rule_config` | nullable, array |
| `rule_config.inactivity_days_min` | nullable, integer, min:1 |
| `rule_config.min_total_spent` | nullable, integer, min:0 |
| `rule_config.min_transaction_count` | nullable, integer, min:0 |
| `rule_config.overdue_only` | nullable, boolean |
| `rule_config.recent_days` | nullable, integer, min:1 |
| `rule_config.require_outstanding_receivable` | nullable, boolean |
| `type` | required, in:manual,auto |

Contoh body (JSON):

```json
{
    "auto_rule_type": null,
    "description": null,
    "is_active": null,
    "name": "Contoh Name",
    "rule_config": {
        "inactivity_days_min": null,
        "min_total_spent": null,
        "min_transaction_count": null,
        "overdue_only": null,
        "recent_days": null,
        "require_outstanding_receivable": null
    },
    "type": "manual"
}
```

## DELETE /dashboard/customer-segments/{customer_segment}

Hapus Customer Segments

- **URL:** `{tenant_url}/dashboard/customer-segments/{customer_segment}`
- **Route:** `customer-segments.destroy` · `CustomerSegmentController@destroy`
- **Akses:** login tenant (sesi) · permission `customer-segments-delete` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `customer_segment`

## GET /dashboard/customer-segments/{customer_segment}

Detail Customer Segments

- **URL:** `{tenant_url}/dashboard/customer-segments/{customer_segment}`
- **Route:** `customer-segments.show` · `CustomerSegmentController@show`
- **Akses:** login tenant (sesi) · permission `customer-segments-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `customer_segment`

## GET /dashboard/customer-segments/{customer_segment}/edit

Form ubah Customer Segments

- **URL:** `{tenant_url}/dashboard/customer-segments/{customer_segment}/edit`
- **Route:** `customer-segments.edit` · `CustomerSegmentController@edit`
- **Akses:** login tenant (sesi) · permission `customer-segments-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `customer_segment`

## POST /dashboard/customer-vouchers

Simpan Customer Vouchers baru

- **URL:** `{tenant_url}/dashboard/customer-vouchers`
- **Route:** `customer-vouchers.store` · `CustomerVoucherController@store`
- **Akses:** login tenant (sesi) · permission `customer-vouchers-create` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `CustomerVoucherRequest`

| Field | Aturan |
|---|---|
| `code` | nullable, string, max:50, Rule::unique('customer_vouchers', 'code')->ignore($this->route('customer_voucher')) |
| `customer_id` | required, integer, exists:customers,id |
| `discount_type` | required, in:fixed_amount,percentage |
| `discount_value` | required, numeric, min:0.01 |
| `expires_at` | nullable, date, after_or_equal:starts_at |
| `is_active` | nullable, boolean |
| `minimum_order` | nullable, integer, min:0 |
| `name` | required, string, max:255 |
| `notes` | nullable, string, max:1000 |
| `starts_at` | nullable, date |

Contoh body (JSON):

```json
{
    "code": null,
    "customer_id": "{{customer}}",
    "discount_type": "fixed_amount",
    "discount_value": 1000,
    "expires_at": null,
    "is_active": null,
    "minimum_order": null,
    "name": "Contoh Name",
    "notes": null,
    "starts_at": null
}
```

## GET /dashboard/customer-vouchers

Daftar Customer Vouchers

- **URL:** `{tenant_url}/dashboard/customer-vouchers`
- **Route:** `customer-vouchers.index` · `CustomerVoucherController@index`
- **Akses:** login tenant (sesi) · permission `customer-vouchers-access` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/customer-vouchers/create

Form tambah Customer Vouchers

- **URL:** `{tenant_url}/dashboard/customer-vouchers/create`
- **Route:** `customer-vouchers.create` · `CustomerVoucherController@create`
- **Akses:** login tenant (sesi) · permission `customer-vouchers-create` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## PUT|PATCH /dashboard/customer-vouchers/{customer_voucher}

Ubah Customer Vouchers

- **URL:** `{tenant_url}/dashboard/customer-vouchers/{customer_voucher}`
- **Route:** `customer-vouchers.update` · `CustomerVoucherController@update`
- **Akses:** login tenant (sesi) · permission `customer-vouchers-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `customer_voucher`
- **Validasi:** `CustomerVoucherRequest`

| Field | Aturan |
|---|---|
| `code` | nullable, string, max:50, Rule::unique('customer_vouchers', 'code')->ignore($this->route('customer_voucher')) |
| `customer_id` | required, integer, exists:customers,id |
| `discount_type` | required, in:fixed_amount,percentage |
| `discount_value` | required, numeric, min:0.01 |
| `expires_at` | nullable, date, after_or_equal:starts_at |
| `is_active` | nullable, boolean |
| `minimum_order` | nullable, integer, min:0 |
| `name` | required, string, max:255 |
| `notes` | nullable, string, max:1000 |
| `starts_at` | nullable, date |

Contoh body (JSON):

```json
{
    "code": null,
    "customer_id": "{{customer}}",
    "discount_type": "fixed_amount",
    "discount_value": 1000,
    "expires_at": null,
    "is_active": null,
    "minimum_order": null,
    "name": "Contoh Name",
    "notes": null,
    "starts_at": null
}
```

## DELETE /dashboard/customer-vouchers/{customer_voucher}

Hapus Customer Vouchers

- **URL:** `{tenant_url}/dashboard/customer-vouchers/{customer_voucher}`
- **Route:** `customer-vouchers.destroy` · `CustomerVoucherController@destroy`
- **Akses:** login tenant (sesi) · permission `customer-vouchers-delete` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `customer_voucher`

## GET /dashboard/customer-vouchers/{customer_voucher}/edit

Form ubah Customer Vouchers

- **URL:** `{tenant_url}/dashboard/customer-vouchers/{customer_voucher}/edit`
- **Route:** `customer-vouchers.edit` · `CustomerVoucherController@edit`
- **Akses:** login tenant (sesi) · permission `customer-vouchers-update` · capability `core.customer.manage` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `customer_voucher`
