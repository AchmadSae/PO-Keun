# Referensi UI

Acuan tata letak, isi, dan alur untuk kartu P7-02 (merchant), P7-03 (pelanggan dan QR), dan P7-04 (platform). Ketiganya dikerjakan di repo `AchmadSae/PO-keun-FE`; referensi ini tetap di sini, bersama PRD. Dibuat di P7-01, lalu dilengkapi di P7-15.6.

**Status:** usulan. Menjadi referensi beku saat Ahmad me-merge PR P7-01.

## Membuka wireframe

Buka [`wireframes/index.html`](wireframes/index.html) langsung di browser, tanpa server dan tanpa build. Huruf diambil dari Fontshare dan Google Fonts; tanpa internet, halaman memakai huruf sistem.

| Berkas | Isi |
|---|---|
| `wireframes/index.html` | Alur per persona, cakupan PRD 18.2, tabel keadaan layar, dan celah backend |
| `wireframes/merchant.html` | M-01 sampai M-34: kasir, dapur, meja, back-office, printer, promo, impor, kelola toko online |
| `wireframes/pelanggan.html` | C-01 sampai C-10: pesan dari QR di ponsel, belanja di toko online |
| `wireframes/platform.html` | P-01 sampai P-10: operator platform |
| `wireframes/assets/` | Token, komponen, menu kiri (`NAV` di `wireframe.js`) |

Endpoint yang dipakai tiap layar ada di [`screens.md`](screens.md).

Tautan langsung ke satu layar memakai nomornya, misalnya `merchant.html#m-05`. Sebut nomor itu di kartu, PR, dan review.

## Cara membaca

- **Yang mengikat:** urutan informasi, aksi utama, isi teks, aturan tampil per capability, dan keadaan memuat, kosong, gagal, serta offline.
- **Yang tidak mengikat:** ukuran piksel, foto, dan grafik. Detail visual dikerjakan di Figma.
- Baris **Akses** menyebut permission dan capability yang sudah ada di kode. Yang bertanda *(usulan)* belum ada; namanya ditetapkan di kartu backend-nya. Menyembunyikan menu bukan pengaman; backend tetap memeriksa.
- Baris **Backend** berisi ada, sebagian, belum, atau CLI. Baris **Kartu** di layar M-27 ke atas dan C-06 ke atas menyebut kartu backend-nya.
- Kotak kuning menjelaskan apa yang kurang. "Menunggu keputusan" berarti gambar memakai saran di kartu, dan bisa berubah setelah Ahmad memutuskan.

## Design system

AntTech Design System 3.0, **opsi C (Modul)**, dipilih Ahmad untuk PO-Keun.

- Huruf: Cabinet Grotesk 800 untuk judul, Switzer untuk isi.
- Bidang memakai beda nada warna, tanpa bayangan. Radius tombol 10px, kartu 18px, dialog 22px.
- Satu tombol utama per tugas. Status selalu memakai kata, bukan hanya warna.
- Target sentuh 44px. Tombol 34px hanya untuk baris tabel di desktop, dan 40px untuk pengatur jumlah di ponsel.
- Sapaan "Anda". Pesan gagal menyebut langkah berikutnya, bukan kode kesalahan.

`tailwind.config.js` di repo ini masih memakai palet indigo dan huruf Inter, dan tidak diganti. Token opsi C diterapkan di repo FE (P7-15.3).

## Gerbang penerimaan (PRD 18.3)

| Syarat | Keadaan |
|---|---|
| Konteks tenant/outlet dan matriks permission final | Dipetakan per layar dari kode |
| Kontrak API minimal stabil | Ada untuk layar berstatus "ada". Celahnya didaftar di `index.html` |
| Keadaan gagal, memuat, kosong, dan offline didefinisikan | Selesai: tabel di `index.html`, contoh di M-26, M-34, C-05, C-10, P-10 |
| Alur ponsel pelanggan dan desktop staf diuji terhadap persona | Alur sudah disusun per persona. **Belum diuji dengan orang sungguhan** |
| Tidak mengandalkan tombol tersembunyi sebagai pengaman | Selesai: tiap layar menyebut pemeriksaan backend |

## Mengubah referensi

Setelah beku, perubahan alur atau isi layar lewat PR yang memperbarui wireframe ini lebih dulu. Layar baru mendapat nomor berikutnya, dan nomor lama tidak dipakai ulang.
