# ADR-0004: Tenant-Level Profile dan Outlet-Level Profile Override

- **Status:** Approved
- **Tanggal:** 2026-12-06
- **Disetujui:** 2026-12-09, Achmad (open decisions diresolusi dengan rekomendasi di bagian akhir)
- **Terkait:** PRD.md §2.2–§3.4, §11.3, §13.2, ADR-0002, ADR-0003
- **Scope:** Profile bisnis pada tenant multi-outlet

## Konteks

Tenant PO-keun adalah client/business account, sedangkan outlet adalah unit operasional di dalam tenant. Sebagian client hanya memiliki satu jenis bisnis, tetapi client lain dapat memiliki cafe dan merchandise store, atau beberapa outlet dengan kebutuhan capability berbeda. Profile tenant-only terlalu kaku; profile outlet-only tanpa default membuat onboarding, billing, dan policy sulit dipahami.

## Keputusan

PO-keun menggunakan model **tenant default profile + optional outlet profile override**.

### Tenant profile

- Tenant memiliki satu `default_business_profile` untuk onboarding dan default behavior.
- Tenant menyimpan daftar `enabled_business_profiles` yang disetujui oleh subscription/plan.
- Tenant-level config menetapkan default catalog, pricing, report, dan capability policy.
- Jika tidak ada override, semua outlet mewarisi tenant default profile.

### Outlet profile override

- Outlet dapat memilih profile berbeda hanya dari `enabled_business_profiles` tenant.
- Override membutuhkan permission merchant admin/owner, audit, dan validasi capability.
- Outlet override tidak boleh melewati subscription plan, tenant status, user permission, atau system capability.
- Satu outlet memiliki satu effective profile pada satu waktu; profile history wajib dicatat.
- Perubahan profile berlaku untuk transaksi baru. Historical transaction mempertahankan snapshot profile/capability saat transaksi dibuat.
- Profile change tidak menghapus data lama. Capability yang dinonaktifkan masuk keadaan read-only/migratable sesuai policy, bukan di-drop otomatis.

### Effective capability

```text
system registry
→ tenant enabled profiles
→ tenant default profile
→ outlet override (jika ada)
→ subscription entitlement/limits
→ user permission
→ effective capability
```

Tenant dengan cafe dan merchandise store dapat dimodelkan seperti:

```text
Tenant Business A
├── Outlet Cafe Jakarta       → fnb
└── Outlet Merchandise Jakarta → retail_store
```

Tenant dengan satu profile cukup menggunakan default profile tanpa konfigurasi override.

### Billing dan reporting

- Subscription tetap dimiliki tenant, bukan outlet.
- Plan dapat membatasi jumlah outlet, jumlah profile, dan capability per outlet.
- Report tenant wajib menyimpan/filter `outlet_id` dan `business_profile` agar metric F&B tidak bercampur secara tidak bermakna dengan metric retail.

## Alternatif yang Ditolak

| Alternatif | Alasan ditolak |
|---|---|
| Profile tenant-only | Tidak mendukung client dengan outlet F&B dan retail dalam satu account. |
| Profile outlet-only tanpa default | Onboarding dan policy menjadi ambigu; semua outlet harus dikonfigurasi manual. |
| Satu tenant per outlet/vertical | Menggandakan subscription, user, customer, dan master data; tidak cocok untuk client multi-outlet. |
| Bebas ganti profile tanpa history/migration | Merusak historical report dan membuat field/workflow lama ambigu. |

## Konsekuensi

- Schema membutuhkan tenant profile assignment dan outlet profile assignment/history.
- Capability resolver harus menerima outlet context untuk semua operation yang relevan.
- User access perlu mempertimbangkan outlet assignment dan permission.
- Mixed-profile tenant meningkatkan kompleksitas report dan customer/catalog sharing; default profile tetap disarankan untuk MVP.
- Profile downgrade/suspend harus memiliki read-only/recovery policy.

## Quality Gates

- Outlet tidak dapat memilih profile yang tidak di-enable tenant/plan.
- User pada outlet F&B tidak otomatis mendapat akses outlet Retail.
- Transaction baru memakai effective profile; transaction lama tidak berubah.
- Suspend tenant memblokir semua outlet; suspend capability hanya membatasi capability terkait.
- Audit mencatat actor, old profile, new profile, reason, timestamp, dan affected outlet.

## Keputusan yang Disetujui

1. Apakah mixed profile tersedia pada MVP atau fase setelah single-profile pilot? **Keputusan:** schema mendukung sejak awal, UI mixed profile setelah core pilot.
2. Apakah product/customer catalog shared antar profile? **Keputusan:** shared catalog optional, tetapi price/stock/outlet setting tetap scoped.
3. Bagaimana downgrade profile ditangani? **Keputusan:** block jika ada data aktif yang tidak kompatibel; minta migration/archival, jangan silent drop.
