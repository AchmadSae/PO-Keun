# Composer audit — triase (P2-02, #26)

**Tanggal:** 2026-12-12 · **Runtime:** PHP 8.4 (Docker `docker/php/Dockerfile` dan CI `PHP_VERSION: "8.4"`)

## Ringkasan

| | Sebelum | Sesudah |
|---|---|---|
| Advisory | 110 pada 17 paket (1 critical, 19 high) | **0** |
| Paket abandoned | 0 | 0 |

Semua advisory hilang dengan `composer update --with-all-dependencies` **di dalam constraint `composer.json` yang ada**. Tidak ada constraint yang diubah dan tidak ada major Laravel atau Inertia yang dinaikkan (Laravel tetap 12, Inertia tetap 2). Test (151 lulus, 1 dilewati sengaja) dan Pint hijau.

## Paket yang punya advisory

Paket langsung = ada di `composer.json` (`require`/`require-dev`); lainnya transitif.

| Paket | Jenis | Advisory (sev. tertinggi) | Versi | Relevansi untuk kita |
|---|---|---|---|---|
| laravel/framework | langsung | 37 (critical) | 12.38.1 → 12.77.0 | Relevan: validasi, JSON body, guard token, rule email. |
| league/commonmark | transitif (framework) | 17 (high) | 2.7.1 → 2.10.12 | Rendah: kita tidak merender Markdown dari pengguna. |
| guzzlehttp/guzzle | transitif | 14 (high) | 7.10.0 → 7.18.0 | Relevan: dipakai `Http::` (gateway pembayaran, unduh gambar seeder). |
| symfony/http-foundation | transitif | 7 (high) | 7.3.7 → 7.4.26 | Relevan: semua request HTTP. |
| dompdf/dompdf | transitif (laravel-dompdf) | 6 (medium) | 3.1.4 → 3.1.6 | Relevan: cetak dokumen/struk PDF. |
| symfony/yaml | transitif | 5 (high) | 7.3.5 → 8.1.14 | Rendah: tidak mem-parse YAML dari pengguna. |
| guzzlehttp/psr7 | transitif | 5 (medium) | 2.8.0 → 2.13.7 | Relevan bersama guzzle. |
| symfony/routing | transitif | 5 (medium) | 7.3.6 → 7.4.26 | Relevan. |
| symfony/mailer, symfony/mime | transitif | 4, 2 (high) | 7.3.x → 7.4.26 | Relevan bila email dikirim (reset password). |
| symfony/http-kernel | transitif | 2 (high) | 7.3.7 → 7.4.26 | Relevan. |
| nesbot/carbon | transitif | 2 (medium) | 3.10.3 → 3.15.2 | Rendah. |
| phpunit/phpunit | langsung (dev) | 1 (high) | 11.5.44 → 11.5.58 | Hanya dev/CI. |
| psy/psysh, symfony/process, symfony/polyfill-intl-idn, league/flysystem | transitif | 1 masing-masing | naik minor/patch | Rendah. |

Tidak ada advisory yang ditunda, jadi tidak ada pengecualian yang perlu dicatat.

## Catatan perubahan lain

- Beberapa komponen Symfony transitif naik ke 8.x (`symfony/clock`, `event-dispatcher`, `string`, `translation`, `yaml`, `css-selector`). Itu diizinkan constraint Laravel 12 dan butuh PHP ≥ 8.4, yang memang runtime kita. `composer.json` masih menulis `php: ^8.2`; menjalankan lockfile ini di PHP < 8.4 tidak didukung.
- Laravel Pint naik 1.25 → 1.32 dan membawa aturan gaya baru (`fully_qualified_strict_types`, urutan import). Perapian otomatisnya dipisah di commit tersendiri, hanya format.

## Mengulang

```bash
docker compose exec app composer audit            # CI juga menjalankannya (informatif)
docker compose exec app composer update --with-all-dependencies
docker compose run --rm app vendor/bin/pint
docker compose run --rm app php artisan test
```

Ulangi triase ini setidaknya sekali per phase, atau segera bila `composer audit` di CI menampilkan advisory high/critical.
