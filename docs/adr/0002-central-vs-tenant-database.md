# ADR-0002: Central Database dan Tenant Database

- **Status:** Approved
- **Tanggal:** 2026-12-06 (proposed) · 2026-12-09 (approved)
- **Approver:** Achmad (product & architecture owner)
- **Terkait:** PRD.md §10–§13, ADR-0001 SIAKAD/EDU-ant, ADR-0004 SIAKAD/EDU-ant
- **Scope:** Topologi database, isolasi data, dan ownership tenant

## Konteks

PO-keun adalah SaaS multi-tenant. Data transaksi, customer, menu, stok, dan kredensial payment merchant bersifat sensitif. Row-level `tenant_id` saja mudah salah ketika query, job, cache, export, atau report lupa memberi filter. SIAKAD/EDU-ant menetapkan database per tenant sebagai isolasi struktural.

PO-keun juga memiliki data platform yang memang lintas tenant, seperti domain routing, plan, subscription, provisioning, dan platform operator.

## Keputusan

PO-keun memakai **central PostgreSQL database + satu database operasional PostgreSQL per tenant** melalui `stancl/tenancy` atau implementation kompatibel yang telah disetujui.

### Central database

Central database hanya menyimpan:

- `tenants` — metadata tenant, slug immutable, status, tier, timezone, locale.
- `domains` — domain/subdomain yang memetakan host ke tenant.
- `platform_users` — operator platform, terpisah dari merchant user.
- `plans`, `capabilities`, `business_profiles`, `plan_capabilities` — registry platform.
- `subscriptions`, `subscription_invoices` — lifecycle billing tenant.
- `provisioning_runs` — audit/resume provisioning.
- Platform security/audit event yang memang lintas tenant dan tidak menyimpan detail operasional berlebihan.

### Tenant database

Setiap tenant memiliki database bernama `pos_t_<slug>`, dengan slug:

- immutable;
- memenuhi `^[a-z][a-z0-9-]{2,29}$`;
- menolak reserved words infrastruktur seperti `www`, `api`, `admin`, `app`, `mail`, `status`, `demo`, dan sejenisnya.

Tenant database menyimpan seluruh data bisnis client: outlet, user/role/permission, catalog, product/variant, pricing, customer, transaction, payment setting merchant, inventory, purchasing, supplier, return, shift, report, audit, serta capability-specific data F&B/Retail.

### Boundary dan resolusi

1. `tenant` berarti satu client/business account; outlet berada di dalam tenant.
2. Tenant ditentukan dari verified host/domain/server context, bukan dari `tenant_id` request body.
3. Tidak ada foreign key lintas database.
4. Tidak ada query ke tenant database lain dari application domain biasa.
5. Tidak ada operational table pada central database hanya demi kemudahan report.
6. Report lintas tenant hanya boleh dijalankan oleh platform operation dengan authorization, audit, dan mekanisme yang disetujui.
7. Cache key, queue payload, broadcast channel, file path, dan log context harus tenant-aware.

### Provisioning dan migration

- `tenant:create` membuat central record, database tenant, migration, baseline seed, dan admin awal secara idempotent/resumable.
- Tenant migrations berada di jalur terpisah dari central migrations.
- Deploy menjalankan migration untuk seluruh tenant aktif sebelum release dianggap selesai.
- Backup dan restore dapat dilakukan per tenant tanpa membawa data tenant lain.
- Development/test memakai `*.localhost`/`*.test` atau host override; domain produksi berasal dari `CENTRAL_DOMAIN`/environment, bukan hardcode.

## Alternatif yang Ditolak

| Alternatif | Alasan ditolak |
|---|---|
| Shared database + `tenant_id` di semua tabel | Isolasi bergantung pada setiap query dan mudah bocor melalui job/report/cache; tidak mengikuti security pattern SIAKAD. |
| PostgreSQL schema per tenant | Lebih baik dari row-level, tetapi boundary backup/restore, permission, dan operasi masih berbagi satu database; bukan baseline SIAKAD. |
| Database/cluster terpisah untuk setiap tenant sejak MVP | Isolasi kuat tetapi biaya dan operasi terlalu tinggi; disiapkan sebagai tier enterprise setelah ada kebutuhan nyata. |
| Tenant = outlet | Menggandakan subscription, user, dan data client untuk bisnis multi-outlet; tidak sesuai model client/business account. |

## Konsekuensi

- Provisioner membutuhkan hak membuat database atau service provisioning terpisah.
- Migration runner, backup, restore, monitoring, dan connection pool lebih kompleks daripada single DB.
- Tidak dapat memakai cross-database FK; relation lintas platform memakai stable tenant ID/slug dan explicit service boundary.
- Query analytics global harus dirancang khusus, bukan query biasa yang membuka seluruh tenant database.
- Semua worker harus menyertakan tenant identifier dan melakukan `tenancy()->initialize(...)`/mekanisme setara sebelum akses tenant.

## Quality Gates

- Tenant A/B provisioned di database berbeda.
- Domain A tidak dapat membaca tenant B.
- ID/token yang sama atau ditebak tidak menembus tenant boundary.
- QR, queue, report, export, cache, job, notification, dan file storage teruji tenant-aware.
- Backup/restore tenant A tidak menyertakan tenant B.
- Tidak ada FK lintas central/tenant database.

## Open Decisions sebelum Approved

1. PostgreSQL major version dan strategi connection pooling. **Rekomendasi:** satu PostgreSQL cluster pada MVP, database per tenant; pgbouncer setelah koneksi menjadi bottleneck.
2. Apakah capability registry disimpan seluruhnya central atau sebagian di tenant? **Rekomendasi:** definisi registry central; assignment/config tenant di tenant DB.
3. Bagaimana platform report lintas tenant dibangun? **Rekomendasi:** asynchronous extraction/aggregated platform metrics, bukan query live ke seluruh tenant.

## Keputusan Approval (2026-12-09)

| # | Keputusan | Catatan |
|---|---|---|
| 1 | **PostgreSQL 17**, satu cluster, satu database per tenant. pgbouncer ditunda sampai koneksi menjadi bottleneck. | Dipin di `docker-compose.yml`. Role aplikasi `pos_app` memiliki `CREATEDB`, bukan superuser. |
| 2 | Definisi registry (`plans`, `business_profiles`, `capabilities`, pivot) berada di **central**. Assignment/config profile tenant berada di tenant DB. | Tabel registry dibuat; resolver/assignment mengikuti ADR-0003/0004. |
| 3 | Report lintas tenant memakai **ekstraksi asynchronous/agregat**, tidak ada query live ke seluruh tenant. | Belum dibangun. Platform UI hanya membaca metadata central. |
| 4 | **Data referensi wilayah Indonesia (`indonesia_*`) disimpan sekali di central** sebagai data referensi read-only. | Pengecualian eksplisit dari aturan "central = platform only": bukan data operasional, tanpa FK dari tabel tenant. Diakses lewat `App\Models\Region\*` (connection `central`). |
| 5 | Tenant `id` = **slug immutable**. Nama database = `pos_t_` + slug dengan `-` diganti `_`. | Injektif karena slug tidak boleh mengandung `_`. |
| 6 | Session tenant disimpan di tabel `sessions` **database tenant**; session platform di central. Session juga diikat ke tenant (`ScopeSessionToTenant`). | Mencegah session satu tenant dipakai di host tenant lain. |
| 7 | Provisioning **tidak** terikat ke model event; `tenant:create` menjalankan langkah eksplisit yang tercatat di `provisioning_runs`. Menghapus row tenant tidak pernah men-drop database. | Sesuai TEN-002 dan PRD §13.4. |

Implementasi: branch `feat/adr-0002-tenancy`. Runbook: [docs/runbooks/tenancy.md](../runbooks/tenancy.md).
