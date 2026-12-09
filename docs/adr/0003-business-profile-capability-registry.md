# ADR-0003: Business Profile dan Capability Registry

- **Status:** Approved
- **Tanggal:** 2026-12-06
- **Disetujui:** 2026-12-09, Achmad (open decisions diresolusi dengan rekomendasi di bagian akhir)
- **Terkait:** PRD.md §2–§3, §8.3, §13.2.1, ADR-0001, ADR-0002
- **Scope:** Fleksibilitas F&B, Retail/Store, dan future vertical

## Konteks

PO-keun harus mendukung F&B dan Retail/Store tanpa membuat dua aplikasi atau menyebarkan conditional `if business_type` ke controller, model, job, dan report. Core POS seperti catalog, cart, transaction, payment, inventory, customer, audit, dan report dipakai bersama, sementara table/QR/kitchen dan barcode/variant/UOM/traceability memiliki kebutuhan berbeda.

Business profile juga tidak boleh menjadi security boundary. User tetap harus melewati tenant, outlet, permission, dan subscription entitlement.

## Keputusan

PO-keun menggunakan **registry berbasis capability** dengan profile bisnis sebagai kumpulan capability yang tervalidasi.

### Entitas platform

Central registry menyediakan:

- `business_profiles`: `fnb`, `retail_store`, dan profile masa depan; memiliki versi dan config schema.
- `capabilities`: code stabil seperti `catalog.core`, `fnb.table`, `fnb.qr_order`, `fnb.kitchen`, `retail.barcode`, `retail.variant`, `retail.uom`, `retail.stock_transfer`, `retail.traceability`.
- `profile_capabilities`: capability yang didukung oleh profile.
- `plan_capabilities`: capability yang diberikan plan beserta limit override.

Tenant menyimpan assignment profile dan konfigurasi tervalidasi. Outlet dapat memiliki override sesuai ADR-0004.

### CapabilityResolver

Satu `CapabilityResolver` backend menjadi sumber keputusan untuk:

```text
system capability registry
+ tenant business profile/config
+ outlet override
+ subscription plan/status/limits
+ user permission
= resolved capability decision
```

Resolver dipakai ulang oleh route authorization, application service, queue job, report, notification, API response, dan UI composition. UI boleh memakai hasil resolver untuk menyusun navigation, tetapi API/service/job wajib resolve ulang. Default adalah **deny** jika registry, profile, plan, atau config tidak valid.

### Aturan capability

1. Capability memiliki code stabil, schema/config, permission, owner module, migration impact, API surface, test, dan fallback behavior.
2. Capability tidak mengubah invariant core: tenant isolation, outlet scope, authorization, audit, payment idempotency, stock integrity, dan historical snapshot.
3. Capability vertical-specific bersifat optional; retail tidak wajib memiliki kitchen state dan F&B sederhana tidak wajib memiliki serial/batch/expiry.
4. Feature entitlement tidak hanya disembunyikan di UI; backend memblokir akses yang tidak diizinkan.
5. Profile tidak boleh memilih arbitrary class/route/query dari input merchant. Assignment hanya ke registry code yang terdaftar.
6. Profile version disimpan; perubahan behavior yang breaking membutuhkan migration atau profile version baru.
7. Vertical baru harus melalui fit-gap review: capability, data ownership, state machine, permission, report/KPI, plan, migration, rollback, dan isolation test.

## Alternatif yang Ditolak

| Alternatif | Alasan ditolak |
|---|---|
| Fork aplikasi F&B dan Retail | Menggandakan core, memecah bugfix/security patch, dan memperbesar biaya subscription/deployment. |
| `if/else business_type` di seluruh kode | Tidak terukur dan membuat behavior sulit diuji; conditional harus terkonsentrasi di resolver/policy/module. |
| Semua konfigurasi dimasukkan JSON tanpa registry | Tidak ada validasi capability, permission, ownership, atau contract yang stabil. |
| Capability hanya dikontrol frontend | API dapat dipanggil langsung dan plan/subscription dapat dibypass. |
| Setiap feature selalu aktif untuk semua tenant | Menambah field/workflow tidak relevan dan memperumit UX serta data integrity. |

## Konsekuensi

- Perlu registry seed/migration dan lifecycle versi capability.
- Perlu resolver yang konsisten dan test matrix profile × plan × outlet × permission.
- UI harus composable; tidak boleh mengasumsikan semua tenant memiliki semua module.
- Plan billing perlu memiliki supported vertical/capability entitlement.
- Penambahan vertical lebih terkontrol, tetapi membutuhkan design review sebelum code.

## Quality Gates

- Profile invalid ditolak saat provisioning/configuration.
- Capability denied pada backend ketika plan/profile/outlet/permission tidak cocok.
- F&B checkout tanpa retail traceability requirement.
- Retail checkout tanpa table/kitchen requirement.
- Perubahan profile tidak mengubah historical transaction snapshot.
- Resolver menghasilkan keputusan konsisten pada HTTP request, queue, report, dan UI props.

## Keputusan yang Disetujui

1. Apakah registry capability central table atau versioned config package? **Keputusan:** central metadata table + seed baseline.
2. Apakah satu tenant boleh memiliki mixed profile? **Keputusan:** boleh melalui outlet override jika plan mengizinkan; detail di ADR-0004.
3. Naming code capability final. **Keputusan:** namespace `<vertical>.<module>.<action>`.
