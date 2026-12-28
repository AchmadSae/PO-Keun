# Laporan test API

Dijalankan 27 Desember 2026 di lokal (`scripts/ci/api-test.sh`, Newman 6.2.3, PostgreSQL 17), dua kali berturut-turut dengan hasil yang sama. Cara menjalankan: [postman.md](postman.md#6-test-api-otomatis-newman).

**Hasil: 809 request, 1.257 assertion, 0 gagal.** Hijau di sini berarti aplikasi berperilaku seperti yang tertulis di skenario, termasuk tujuh langkah yang sengaja mencatat bug yang belum diperbaiki (lihat Temuan).

| Folder | Request | Assertion |
|---|---:|---:|
| Akses tanpa login (baca) | 120 | 121 |
| Akses tanpa login (ubah) | 124 | 125 |
| Akses kasir | 80 | 82 |
| Halaman | 79 | 144 |
| Autentikasi, profil dan akses | 54 | 94 |
| POS, piutang dan CRM | 122 | 251 |
| Katalog, stok dan pembelian | 105 | 207 |
| F&B, QR dan webhook | 60 | 118 |
| Pengaturan | 27 | 52 |
| Retail | 29 | 50 |
| Platform | 9 | 13 |

## Cakupan

Dari 263 endpoint, 259 punya langkah selain cek "tanpa login ditolak". Empat dikecualikan: `GET /verify-email/{id}/{hash}` dan `POST /reset-password` (butuh isi email), serta `GET` dan `POST /register` (registrasi publik mati). Jalur suksesnya dicakup test PHPUnit.

Yang **tidak** diuji di sini: tampilan dan JavaScript, beban, transaksi sungguhan ke Midtrans/Xendit (webhook disimulasikan dengan kunci uji), dan isi PDF (hanya jenis filenya).

## Temuan

| Kartu | Temuan | Dicatat sebagai `known_issue` |
|---|---|---|
| P6-14 (#121) | Rate limit tamu dipakai bersama: polling layar antrean di satu tenant memblokir lupa password di tenant lain untuk IP yang sama | Tidak, ditemukan dari konflik antar folder dan dibuktikan terpisah. Diperbaiki setelah laporan ini |
| P6-15 (#122) | Bayar nanti tanpa pelanggan diterima dan membuat piutang tanpa pelanggan | Tidak lagi. Diperbaiki setelah laporan ini |
| P6-16 (#123) | Error 500: label kirim tanpa pelanggan, hapus varian/atribut yang terpakai, detail kategori/produk, id bukan angka | Tidak lagi. Diperbaiki setelah laporan ini |
| P6-17 (#124) | Pesan sukses dan error (`flash`) tidak pernah sampai ke halaman | Tidak. Diperbaiki setelah laporan ini |
| P6-18 (#125) | Akun demo `--sample` tertahan di verifikasi email | Tidak. Diperbaiki setelah laporan ini |

Diperbaiki di P6-13: `POST /login` di koleksi `PO-Keun.postman_collection.json` selalu ditolak 422 karena token bot guard tidak dikirim. Nilai yang disimpan script (`qr_uuid`, `table`) juga tertutup nilai bawaan environment.
