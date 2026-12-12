# Alur kerja: board, approval, dan agent

Board: https://github.com/users/AchmadSae/projects/6 (repo `AchmadSae/PO-Keun`). Dashboard satu halaman: issue **#8 [ROADMAP]**.

## Struktur

- **Phase** (issue `[PHASE n] …`, #10 sampai #16) adalah induk. Setiap fitur adalah **sub-issue** dari phase-nya dan judulnya berkode `Pn-nn · …` (contoh `P3-02 · Outlet dan outlet_id scope`).
- Label: `fitur` (dikerjakan agent), `bug` (perbaikan), `gate` (keputusan atau aksi yang hanya bisa dilakukan Ahmad).
- Field board: **Phase**, **Status**, **Owner**, **Start Date**, **Target Date**, **Parent issue**, **Sub-issues progress**.

## Arti Status

| Status | Arti | Siapa yang menggeser |
|---|---|---|
| Backlog | Diusulkan agent, **menunggu approve Ahmad** | agent membuat kartu |
| Spec approved | **Sudah disetujui Ahmad**, boleh dikerjakan agent | Ahmad (atau agent atas perintah "approve …") |
| In progress | Agent sedang mengerjakan di PC lokal | agent |
| In review | PR terbuka dan CI hijau, menunggu review/merge Ahmad | agent |
| Done | Sudah di-merge ke `main` (atau gate diputuskan) | Ahmad / otomatis saat issue ditutup |

## Cara approve

1. Buka view **Perlu approve saya** (kartu `Backlog`, dikelompokkan per Phase) dan baca kartunya: apa dan kenapa, scope, di luar scope, kriteria selesai, risiko.
2. Setuju: geser kartu ke **Spec approved**, atau bilang ke agent di chat: `approve P3-01 sampai P3-05`. Agent mencentang kotak Approval di issue dan memindahkan kartu.
3. Tidak setuju atau ingin ubah: tulis komentar di issue atau bilang ke agent. Kartu tetap `Backlog` sampai disetujui.

## Meminta agent mengerjakan

Katakan: **`kerjakan Phase 3`** (atau satu kartu: `kerjakan P3-04`). Agent:

1. Mengambil hanya kartu phase itu yang berstatus **Spec approved**, berurutan menurut kolom "Bergantung pada".
2. Satu branch dan satu PR per kartu, dinamai sesuai kartu:
   - Branch: `feature/po-keun/<issue>-<kode>-<slug>-<progres%>`, misalnya `feature/po-keun/24-p1-03-wajibkan-ci-check-0`. Nomor issue harus di depan karena workflow progres membacanya.
   - Commit dan judul PR: `<Kode> · <judul kartu> (#<issue>)`, misalnya `P1-03 · Gate: wajibkan CI check (branch protection) (#24)`.
3. Mengerjakan di PC lokal, menjalankan Pint dan seluruh test (`docker compose run --rm app php artisan test`), lalu membuka PR ke `main`. `main` dilindungi ruleset `main-ci-gate`: perubahan hanya masuk lewat PR, dan PR baru bisa di-merge setelah tiga check CI hijau (`PHP (Pint, tests on PostgreSQL)`, `Frontend build`, `Tenant backup/restore`). Ini juga berlaku untuk admin.
4. Memindahkan kartu ke **In progress** saat mulai dan **In review** saat PR terbuka dan CI hijau.
5. Tidak pernah mengerjakan kartu `Backlog`, tidak menandai `Done` sebelum kamu merge, dan berhenti bertanya bila scope kartu ternyata kurang jelas.

## Tampilan board (dibuat sekali lewat UI)

- **Roadmap**: layout Roadmap, Start Date → Target Date, group by Phase (timeline utama).
- **Per Phase**: Table, group by Parent issue, filter `-status:Done`.
- **Perlu approve saya**: Table, filter `status:Backlog`, group by Phase.
- **Siap dikerjakan agent**: Board, kolom per Status, filter `status:"Spec approved","In progress","In review"`.
