# Dokumentasi Point of Sales

Dokumentasi ini ditujukan untuk developer yang ingin setup, memahami alur modul, dan melakukan maintenance aplikasi.

## Daftar Isi

### Onboarding

- `docs/getting-started.md`
- `docs/configuration.md`

### Arsitektur

- `PRD.md` — product dan target architecture baseline
- `docs/architecture-overview.md` — current application flow
- `docs/modules.md` — module map, dependency rules, and how to add a module (ADR-0001)
- API (OpenAPI/Swagger, semua endpoint di `/docs/api`): [api.md](api.md)
- Semua endpoint per fitur + Postman: [api/endpoints/README.md](api/endpoints/README.md), panduan uji: [api/postman.md](api/postman.md)
- Alur kerja board dan approval: [workflow.md](workflow.md)
- Referensi UI dan wireframe (merchant, pelanggan, platform): [ui/README.md](ui/README.md), dan endpoint per layar: [ui/screens.md](ui/screens.md)
- Menjalankan backend untuk FE: [runbooks/frontend-local.md](runbooks/frontend-local.md)
- `docs/runbooks/` — tenancy, [reconciliation](runbooks/reconciliation.md), [cutover-recovery](runbooks/cutover-recovery.md)
- `docs/adr/README.md` — architecture decision records
- `docs/feature-index.md`

### Fitur Operasional

- `docs/features/pos-transactions.md`
- `docs/features/customers-regions.md`
- `docs/features/member-management.md`
- `docs/features/sales-returns.md`
- `docs/features/cashier-shifts.md`

### Fitur Inventory

- `docs/features/inventory-stock.md`

### Fitur Keuangan

- `docs/features/receivables.md`
- `docs/features/payables-suppliers.md`
- `docs/features/settings-payments.md`
- `docs/features/reports-documents.md`

### Admin & Observability

- `docs/features/rbac-users-roles.md`
- `docs/features/audit-logs.md`

## Cara Membaca Dokumentasi

- Jika baru pertama kali menjalankan repo, mulai dari `docs/getting-started.md`
- Jika ingin memahami struktur aplikasi, baca `docs/architecture-overview.md`
- Jika ingin bekerja pada modul tertentu, buka `docs/feature-index.md` lalu masuk ke dokumen fitur terkait
- Jika menemui masalah akses, selalu cek `docs/features/rbac-users-roles.md`

## Catatan

- Dokumentasi fokus pada fitur yang sudah ada di repo saat ini
- Dokumen roadmap tetap terpisah di `planning/improvement-planning.md`
