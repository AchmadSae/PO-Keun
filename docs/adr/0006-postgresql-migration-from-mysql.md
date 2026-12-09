# ADR-0006: Migrasi PostgreSQL dari Baseline MySQL

- **Status:** Approved
- **Tanggal:** 2026-12-06
- **Disetujui:** 2026-12-09, Achmad (open decisions diresolusi dengan rekomendasi di bagian akhir)
- **Terkait:** PRD.md §7, §10, §19, ADR-0002, ADR-0005
- **Scope:** Database engine target dan strategi migrasi

## Konteks

Codebase saat ini menggunakan MySQL sebagai default dan SQLite in-memory untuk test configuration. Target multi-tenant yang mengikuti SIAKAD membutuhkan PostgreSQL database-per-tenant, JSONB/UUID/indexing yang konsisten, backup/restore per tenant, dan test isolation pada database yang menyerupai production.

Mengembangkan banyak feature baru di MySQL sebelum topology tenancy dan PostgreSQL compatibility stabil akan membuat migration cost meningkat dan berisiko menghasilkan perbedaan behavior.

## Keputusan

**PostgreSQL menjadi database target untuk central database dan seluruh tenant database PO-keun.** MySQL hanya menjadi bridge selama fase migration/cutover dan tidak menjadi target production multi-tenant.

### Strategy

1. Audit seluruh existing migration, model cast, query, raw SQL, index, constraint, seeder, dan test untuk portability.
2. Siapkan PostgreSQL Docker environment sebagai development/staging baseline.
3. Pisahkan central migrations dan tenant migrations sebelum data migration production.
4. Buat fresh PostgreSQL schema dari migration target; jangan mengandalkan blind conversion dari tabel MySQL.
5. Buat fixture representative untuk POS, inventory, payment, F&B, Retail, dan multi-tenant isolation.
6. Jalankan rehearsal data migration berulang sampai row count, totals, stock, profit, relationship, dan audit cocok.
7. Lakukan cutover dengan freeze window, final backup, validation, dan rollback checkpoint.
8. Setelah cutover tervalidasi, new tenancy/vertical code hanya diuji terhadap PostgreSQL target.

### Conventions

- Monetary values memakai integer smallest agreed currency unit untuk IDR, bukan floating point.
- UUID dibuat di application/database secara konsisten dan memiliki index yang tepat.
- JSONB dipakai untuk metadata/snapshot yang sesuai; relation/invariant penting tetap typed.
- Timestamp/timezone policy ditetapkan konsisten; tenant memiliki timezone untuk display/report.
- Status workflow menggunakan string + validation/check strategy yang portable, bukan enum database yang sulit diubah tanpa migration terkoordinasi.
- SQLite hanya boleh dipakai untuk test yang benar-benar tidak bergantung pada PostgreSQL behavior; integration/isolation/transaction tests wajib PostgreSQL container.

### Rollback

Sebelum cutover, simpan MySQL backup immutable dan hasil rehearsal. Jika validation gagal, rollback berarti kembali ke MySQL application release/traffic, bukan melakukan reverse mutation parsial pada production data. Setelah PostgreSQL menjadi system of record, perubahan harus melalui migration forward/recovery plan; tidak ada dual-write default.

## Alternatif yang Ditolak

| Alternatif | Alasan ditolak |
|---|---|
| Tetap MySQL | Tidak mengikuti target tenancy SIAKAD dan menunda masalah topology/backup/isolation. |
| SQLite untuk tenant | Tidak setara production dan tidak aman untuk concurrency/feature SQL yang dibutuhkan. |
| Dual-write MySQL + PostgreSQL sejak awal | Menambah conflict/reconciliation risk tanpa kebutuhan migration yang terbukti; bukan baseline. |
| Blind dump/import lalu menambal error | Relasi, type, index, timezone, dan financial integrity dapat rusak tanpa rehearsal terukur. |

## Konsekuensi

- Tim perlu PostgreSQL di local/CI/staging; setup lebih berat dari SQLite.
- Query/migration MySQL-specific harus dihapus atau diisolasi.
- Existing uncommitted QR scaffold harus direconcile dengan target schema, bukan langsung dianggap production-ready.
- Migration runner per tenant dan rollback/recovery runbook wajib ada.
- Sebagian test lama perlu dipisah: unit, portability, PostgreSQL integration, isolation, dan end-to-end.

## Quality Gates

- Fresh central + tenant migration berhasil di PostgreSQL.
- Seed baseline dan representative fixtures berhasil.
- Existing POS regression tests lulus terhadap PostgreSQL.
- Data migration rehearsal menghasilkan rekonsiliasi transaction, stock, profit, payment, dan audit.
- Isolation test Tenant A/B hijau.
- Restore backup PostgreSQL per tenant berhasil di environment terpisah.

## Catatan Implementasi (2026-12-09)

Pergantian engine dijalankan bersamaan dengan ADR-0002 (Approved). Belum ada data produksi, sehingga **tidak diperlukan data cutover/rehearsal** saat ini: database central dan tenant dibuat fresh dari migration di PostgreSQL 17. Yang sudah dilakukan:

- Seluruh migration central + tenant dan seluruh seeder berjalan di PostgreSQL.
- Seluruh feature test berjalan di PostgreSQL (container `app`); SQLite tidak lagi dipakai untuk test.
- Perbaikan portability: `HOUR()` → `EXTRACT(HOUR ...)` untuk pgsql; pencarian `like` di controller diganti `whereLike()` (case-insensitive `ILIKE`) agar perilaku sama dengan collation MySQL.

Status ADR ini tetap **Proposed** sampai owner menyetujui open decisions di bawah.

## Keputusan yang Disetujui

1. PostgreSQL major version final. **Keputusan:** PostgreSQL 17, dipin di Docker (`docker-compose.yml`).
2. Cutover dilakukan sekaligus atau per tenant. **Keputusan:** pilot tenant dulu, lalu batch cutover dengan rollback checkpoint.
3. Apakah MySQL support dipertahankan setelah cutover? **Keputusan:** tidak untuk target multi-tenant; dokumentasikan migration path saja.
