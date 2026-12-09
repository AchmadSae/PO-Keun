# ADR-0007: Threshold Ekstraksi Module menjadi Service Terpisah

- **Status:** Approved
- **Tanggal:** 2026-12-06
- **Disetujui:** 2026-12-09, Achmad (open decisions diresolusi dengan rekomendasi di bagian akhir)
- **Terkait:** PRD.md §11, §16, §19, ADR-0001
- **Scope:** Kapan dan bagaimana module modular monolith boleh diekstrak

## Konteks

Modular monolith adalah baseline PO-keun karena transaction, payment, stock, audit, dan core POS membutuhkan consistency serta product delivery cepat. Namun multi-tenant dan multi-vertical dapat menghasilkan beban yang berbeda: public QR ordering bisa bursty, report bisa berat, billing memiliki security boundary berbeda, dan provisioning/backup memiliki workload operational tersendiri.

Ekstraksi terlalu dini mengubah method call menjadi network call dan database transaction menjadi distributed workflow. Ekstraksi tanpa contract, metric, dan owner hanya memindahkan kompleksitas.

## Keputusan

Module tetap berada di Laravel modular monolith sampai terdapat **bukti operasional dan boundary ownership** yang memenuhi threshold. Microservice bukan tujuan default dan tidak boleh dibuat hanya karena jumlah module bertambah.

### Threshold wajib

Ekstraksi baru dipertimbangkan jika semua item berikut memiliki bukti:

1. **Autonomous domain:** module memiliki data ownership, state machine, API/event contract, permission, dan failure policy sendiri.
2. **Independent scaling need:** metric menunjukkan bottleneck module tidak dapat diselesaikan dengan worker/queue/cache/read model di monolith.
3. **Independent availability need:** failure/deployment module perlu diisolasi dari core transaction.
4. **Independent release cadence:** perubahan module membutuhkan release berbeda secara berulang, bukan sekali-sekali.
5. **Clear owner:** ada tim/operator yang bertanggung jawab atas on-call, security patch, capacity, backup, dan incident response.
6. **Data boundary:** tidak bergantung pada synchronous cross-service transaction untuk setiap checkout/payment/stock mutation.
7. **Operational readiness:** monitoring, tracing, retry, idempotency, DLQ, contract test, secret management, dan rollback sudah tersedia.
8. **Cost justified:** latency, infra, deployment, dan operational cost dapat diterima oleh revenue/risk reduction yang dihasilkan.

### Kandidat ekstraksi awal

Jika threshold terpenuhi, kandidat lebih aman diekstrak bertahap:

1. Report/analytics read model.
2. Public QR/order edge yang stateless.
3. Notification/integration worker.
4. Platform billing/subscription.
5. Provisioning/backup worker.

Core sales/payment/stock tidak diekstrak pertama kali karena membutuhkan consistency dan reconciliation paling sensitif.

### Mekanisme ekstraksi

1. Stabilkan module contract di monolith.
2. Tambahkan metrics dan contract tests.
3. Pisahkan asynchronous workload melalui queue/outbox.
4. Buat service baru dengan ownership database dan API yang jelas.
5. Jalankan shadow/read-only mode.
6. Canary per tenant/outlet atau capability.
7. Cutover bertahap dengan rollback ke monolith.
8. Hapus implementation lama hanya setelah observability dan reconciliation melewati acceptance period.

Tidak ada shared database table sebagai shortcut antar service. Bila service membutuhkan data, gunakan API/event/read model yang memiliki owner jelas.

## Alternatif yang Ditolak

| Alternatif | Alasan ditolak |
|---|---|
| Microservices sejak hari pertama | Cost dan failure mode distributed tidak sebanding dengan kebutuhan MVP. |
| Tidak pernah mengekstrak service | Mengabaikan bukti bottleneck atau security/availability boundary yang mungkin muncul. |
| Memisahkan setiap vertical menjadi service | F&B dan Retail masih berbagi core transaction/inventory/customer; pemisahan prematur menciptakan distributed workflow. |
| Shared database antar service | Menghilangkan ownership boundary dan membuat migration/incident coupling tetap tinggi. |

## Konsekuensi

- Modular monolith harus memiliki contract yang dapat menjadi seam ekstraksi.
- Observability dan performance metric harus ada sebelum keputusan ekstraksi.
- Beberapa workload akan tetap memakai queue worker dalam monolith tanpa disebut microservice.
- Ekstraksi memerlukan ADR baru per service, termasuk data ownership, API, event, SLO, security, cost, migration, dan rollback.

## Quality Gates

- ADR ekstraksi baru menyertakan metric baseline dan alasan threshold terpenuhi.
- Contract/API/event test hijau.
- Idempotency, retry, outbox/DLQ, observability, dan rollback teruji.
- Tidak ada cross-service shared database write.
- Pilot cutover tidak mengubah historical transaction atau menimbulkan duplicate payment/stock.

## Keputusan yang Disetujui

1. SLO dan metric baseline final per module. **Keputusan:** tetapkan setelah pilot, bukan mengarang target tanpa traffic.
2. Event transport jika service pertama diekstrak. **Keputusan:** Laravel queue/outbox dulu; broker khusus hanya setelah volume/operasi menuntut.
3. Platform deployment model. **Keputusan:** tetap satu deployment sampai threshold pertama terpenuhi.
