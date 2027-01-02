# Runbook: menjalankan backend untuk FE

Untuk pengembang `PO-keun-FE` yang butuh backend di komputer sendiri. Syarat: Docker dan Node 22. PHP tidak perlu dipasang.

## Pertama kali

Jalankan di folder repo backend:

```bash
cp .env.example .env
docker compose up -d
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
docker compose exec app php artisan tenant:create demo "Demo Cafe" --admin-email=owner@demo.test --sample
```

`migrate --seed` mencetak password operator platform, dan `tenant:create` mencetak password sekali pakai untuk `owner@demo.test`. Masing-masing hanya tampil sekali.

Dengan `--sample` tersedia dua akun siap pakai (hanya untuk development):

| Akun | Password |
|---|---|
| `arya@gmail.com` (admin) | `password` |
| `cashier@gmail.com` (kasir) | `password` |

Untuk layar retail, buat toko kedua: `tenant:create toko "Demo Toko" --admin-email=owner@toko.test --profile=retail_store --sample`. Daftar wilayah kosong sampai `docker compose exec app php artisan laravolt:indonesia:seed` dijalankan.

## Setiap hari

```bash
docker compose up -d                                       # backend di http://127.0.0.1:8000
docker compose exec app php artisan migrate                # setelah git pull
docker compose exec app php artisan tenants:migrate
```

Lalu di repo FE: `npm run dev`, dan buka <http://demo.localhost:5173>. Vite meneruskan `/api`, `/tenancy`, `/verify-email`, `/docs/api`, dan `/up` ke backend.

## Yang perlu diketahui

- **Toko ditentukan dari host.** Buka `demo.localhost`, bukan `localhost` atau `127.0.0.1`. Proxy harus meneruskan `Host` apa adanya (`changeOrigin: false`).
- **Login memakai cookie sesi.** Ambil `GET /api/v1/auth/form` lebih dulu; responsnya memasang cookie `XSRF-TOKEN`, yang dikirim balik sebagai header `X-XSRF-TOKEN` pada setiap permintaan selain GET. Tanpa itu jawabannya 419.
- **Kasir butuh shift terbuka.** Endpoint keranjang dan transaksi menjawab 422 `shift_required` sampai `POST /api/v1/cashier-shifts` dipanggil.
- **Kontrak API** ada di <http://demo.localhost:8000/docs/api> dan `docs/api/openapi.json`. Setelah kartu backend di-merge, jalankan `npm run api:update` di repo FE.
- **Layar mana memakai endpoint apa:** [docs/ui/screens.md](../ui/screens.md).

## Bila bermasalah

| Gejala | Penyebab |
|---|---|
| 404 untuk semua alamat | Host bukan toko yang terdaftar, atau toko belum dibuat |
| 503 `tenant_inactive` | Pembuatan toko gagal di tengah jalan: `docker compose exec app php artisan tenant:create --resume demo` |
| 403 `password_change_required` | Akun masih memakai password sekali pakai: `PUT /api/v1/auth/password`, atau masuk sebagai `arya@gmail.com` |
| 403 setelah izin diubah | Keluar lalu masuk lagi |
| Pembayaran QR atau stok tidak berubah | Queue worker mati: `docker compose ps`, lalu `docker compose up -d` |
