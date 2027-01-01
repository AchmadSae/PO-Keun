# Architecture Decision Records — PO-keun

ADR mencatat keputusan arsitektur yang mahal untuk dibalik. Setiap ADR berdiri sendiri agar dapat direview, disetujui, atau disupersede secara independen.

## Status

ADR berstatus **Proposed** kecuali disebut lain. Tidak ada implementasi kode yang boleh menganggap keputusan sudah final sebelum status ADR diubah menjadi **Approved** dengan tanggal dan approver.

| ADR | Status |
|---|---|
| 0001 | **Approved** (2026-12-09) |
| 0002 | **Approved** (2026-12-09) |
| 0003 | **Approved** (2026-12-09) |
| 0004 | **Approved** (2026-12-09) |
| 0005 | **Approved** (2026-12-09) |
| 0006 | **Approved** (2026-12-09); engine switch sudah dijalankan bersama ADR-0002 |
| 0007 | **Approved** (2026-12-09) |
| 0008 | **Approved** (2027-01-01) |

## Daftar ADR

1. [ADR-0001 — Modular Monolith Boundary](0001-modular-monolith-boundary.md)
2. [ADR-0002 — Central vs Tenant Database](0002-central-vs-tenant-database.md)
3. [ADR-0003 — Business Profile & Capability Registry](0003-business-profile-capability-registry.md)
4. [ADR-0004 — Tenant vs Outlet Profile](0004-tenant-vs-outlet-profile.md)
5. [ADR-0005 — Core Transaction & Optional Vertical Snapshot](0005-core-transaction-optional-vertical-snapshot.md)
6. [ADR-0006 — PostgreSQL Migration from MySQL](0006-postgresql-migration-from-mysql.md)
7. [ADR-0007 — Service Extraction Threshold](0007-service-extraction-threshold.md)
8. [ADR-0008 — Bentuk API, Login, dan Alamat FE](0008-api-v1-login-dan-alamat-fe.md)

## Workflow

1. Tulis satu keputusan per ADR.
2. Review konteks, keputusan, alternatif, konsekuensi, quality gate, dan open decisions.
3. Ubah `Proposed` menjadi `Approved` hanya setelah owner menyetujui secara eksplisit.
4. Saat approved, tambahkan tanggal, approver, decision table, dan item yang ditunda.
5. Setelah sistem menyimpan data, jangan mengedit keputusan approved secara in-place; buat ADR baru yang superseding.
6. Sinkronkan `PRD.md`, roadmap, board/issue, migration plan, dan test gate setelah approval.
