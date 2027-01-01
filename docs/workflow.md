# Alur kerja: board, approval, dan agent

Board: https://github.com/users/AchmadSae/projects/6 (repo `AchmadSae/PO-Keun`). Dashboard satu halaman: issue **#8 [ROADMAP]**.

## Dua repo, dua board

Backend dikerjakan di `AchmadSae/PO-Keun`, frontend di `AchmadSae/PO-keun-FE`. Masing-masing punya board dan issue phase sendiri: backend dan pilot di #16, semua kartu UI (termasuk wireframe P7-01) di `AchmadSae/PO-keun-FE#37` dengan [board FE](https://github.com/users/AchmadSae/projects/9). Kartu UI tidak dibuat di repo ini. Jalankan `/dev` dari folder repo tempat kartunya berada. Rencana frontend: `docs/plan.md` di repo FE.

Kode kartu tetap unik di kedua repo. Sebelum memakai kode baru, periksa keduanya.

## Struktur

- **Phase** (issue `[PHASE n] …`, #10 sampai #16) adalah induk. Setiap fitur adalah **sub-issue** dari phase-nya dan judulnya berkode `Pn-nn · …` (contoh `P3-02 · Outlet dan outlet_id scope`).
- **Epic** (label `epic`) adalah fitur besar di bawah phase: `Pn-nn · <fitur>` berisi PRD ringkas (tujuan, user story, lingkup, risiko). Pecahannya adalah sub-issue Epic berkode `Pn-nn.k · …` (contoh `P4-07.1`, `P4-07.2`). Setiap sub-kartu satu PR. Jadi strukturnya: Phase → Epic → kartu, atau Phase → kartu untuk perubahan kecil.
- Label: `fitur` (dikerjakan agent), `bug` (perbaikan), `gate` (keputusan atau aksi yang hanya bisa dilakukan Ahmad), `epic`.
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

## Perintah `/dev` (Claude Code)

Skill global `/dev` (di `~/.claude/skills/dev/`) menjalankan alur di bawah tanpa perlu dijelaskan ulang. Nilai khusus repo ini (repo, board, status, phase, pola nama, perintah test) ada di [`.claude/dev.yml`](../.claude/dev.yml).

| Ketik | Hasil |
|---|---|
| `/dev P4-01`, `/dev #34`, `/dev Menu QR publik` | Kerjakan kartu itu. Kalau kartunya masih Backlog, agent bertanya dulu apakah di-approve. |
| `/dev P4-07` (Epic) atau `/dev Phase 4` | Kerjakan semua sub-kartu Spec approved, berurutan menurut "Bergantung pada", satu PR per kartu |
| `/dev rencana <ide fitur> [phase n]` | Draf Epic dan sub-kartu ditampilkan dulu. Setelah kamu setujui, dibuat di GitHub sebagai Backlog. |
| `/dev approve P4-07.1 P4-07.2` | Centang Approval, kartu → Spec approved |
| `/dev sync` | Setelah kamu squash merge: pull `main`, hapus branch yang sudah masuk, perbaiki PR yang konflik, kartu → Done |
| `/dev status [phase n]` | Yang perlu kamu merge, perlu kamu approve, siap dikerjakan |
| `/dev review 87` | Review PR secara read-only (sebaiknya di sesi baru). Temuan diurutkan dari yang paling parah, dengan `file:baris` dan label terverifikasi/dugaan. Tidak ada kode yang diubah dan tidak ada komentar ke GitHub. |

Repo ini memakai `profile: board`. Repo kecil lain (mis. portfolio-show) memakai `profile: light`: `/dev #N` langsung menjadi plan di `.ai/scratchpads/`, lalu branch, lalu PR, tanpa board dan tanpa approval. Profil ini menggantikan `/issue N` dan `/review N` dari ai-workflow-kit.

## Meminta agent mengerjakan

Katakan: **`/dev Phase 3`** atau **`kerjakan Phase 3`** (satu kartu: `/dev P3-04`). Agent:

1. Mengambil hanya kartu phase itu yang berstatus **Spec approved**, berurutan menurut kolom "Bergantung pada".
2. Satu branch dan satu PR per kartu, langsung ke `main` dari `main` terbaru. PR tidak ditumpuk kecuali kartu memang butuh kode kartu lain yang belum di-merge. Nama mengikuti kartu:
   - Branch: `feature/po-keun/<issue>-<kode>-<slug>-<progres%>`, misalnya `feature/po-keun/24-p1-03-wajibkan-ci-check-0`. Untuk sub-kartu Epic, titik pada kode menjadi strip: `feature/po-keun/91-p4-07-2-poin-member-100`. Nomor issue harus di depan karena workflow progres membacanya.
   - Commit dan judul PR: `<Kode> · <judul kartu> (#<issue>)`, misalnya `P1-03 · Gate: wajibkan CI check (branch protection) (#24)`.
3. Mengerjakan di PC lokal, menjalankan Pint dan seluruh test (`docker compose run --rm app php artisan test`), lalu membuka PR ke `main`. `main` dilindungi ruleset `main-ci-gate`: perubahan hanya masuk lewat PR, dan PR baru bisa di-merge setelah tiga check CI hijau (`PHP (Pint, tests on PostgreSQL)`, `Frontend build`, `Tenant backup/restore`). Ini juga berlaku untuk admin.
4. Memindahkan kartu ke **In progress** saat mulai dan **In review** saat PR terbuka dan CI hijau.
5. Tidak pernah mengerjakan kartu `Backlog`, tidak menandai `Done` sebelum kamu merge, dan berhenti bertanya bila scope kartu ternyata kurang jelas.
6. Tidak pernah merge PR, tidak merge ke `main` di lokal, dan tidak force-push. Kamu yang **Squash and merge** di GitHub. Setelah itu ketik `/dev sync`.

## Tampilan board (dibuat sekali lewat UI)

- **Roadmap**: layout Roadmap, Start Date → Target Date, group by Phase (timeline utama).
- **Per Phase**: Table, group by Parent issue, filter `-status:Done`.
- **Perlu approve saya**: Table, filter `status:Backlog`, group by Phase.
- **Siap dikerjakan agent**: Board, kolom per Status, filter `status:"Spec approved","In progress","In review"`.
