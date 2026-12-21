# IB Grup

Web **membership** untuk seluruh toko retail Indobismar — satu akun member
berlaku di semua toko cabang.

> Dokumentasi proyek ada di [`docs/`](docs/):
> - [`docs/01_.md`](docs/01_.md) — konteks & keputusan arsitektur
> - [`docs/02_.md`](docs/02_.md) — panduan teknis untuk karyawan
> - [`docs/golden_rules.md`](docs/golden_rules.md) — aturan emas pengembangan
>
> Catatan kerja harian (plan, riset, log) ada di `docs/dev_notes/` dan
> sengaja **tidak** ikut commit.

## Kebutuhan

- PHP 8.4+
- Composer 2
- Node.js 20+ (untuk Vite/Tailwind)
- SQLite (bawaan, untuk pengembangan & test)

## Menjalankan secara lokal

```sh
composer install
npm install
cp .env.example .env          # lalu isi APP_KEY (php artisan key:generate)
php artisan migrate
php artisan serve
```

Frontend (Vite + Tailwind 4):

```sh
npm run dev       # pengembangan
npm run build     # build produksi
```

## Menjalankan test

```sh
php artisan test
```

Status: **L1 (scaffold) selesai** — seluruh test bawaan hijau.

## Struktur

Laravel 13 dengan struktur ringkas (tanpa `app/Http/Kernel.php`);
registrasi middleware/exception/rute di `bootstrap/app.php`, service provider
di `bootstrap/providers.php`.
