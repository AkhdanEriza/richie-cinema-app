# Richie Cinema

Aplikasi web agregator tiket bioskop untuk proyek portofolio, menampilkan 3 bioskop demo di wilayah Cikarang dengan data film fiktif. Seluruh proses pembayaran disimulasikan tanpa transaksi uang nyata.

Aplikasi ini tidak berafiliasi dengan XXI, CGV, maupun Cinépolis.

## Stack Teknologi

- **Backend:** PHP 8.4, Laravel 13, Laravel Fortify, Pest, Laravel Pint, Larastan
- **Frontend:** Vue 3, TypeScript, Inertia 3, Tailwind CSS 4, shadcn-vue, Laravel Wayfinder
- **Data & Infrastruktur (bertahap):** MySQL 8.4, Redis, Docker Compose, GitHub Actions

## Struktur Direktori Utama

- `app/Actions/` : logika use case aplikasi per domain (`Fortify`, `Booking`, `Payment`, `Ticket`, `Admin`)
- `app/Authorization/` : pembatasan cakupan bioskop dan pencarian model ter-scope
- `app/Contracts/` : kontrak interface layanan domain dan integrasi eksternal
- `app/Enums/` : backed enum untuk peran dan status domain
- `app/Exceptions/` : domain exception aplikasi
- `app/Http/` : controller (`Customer`, `Admin`, `Validator`, `Webhook`, `Settings`), middleware, FormRequest, dan Resource
- `app/Infrastructure/` : implementasi kontrak pembayaran simulasi dan penerbitan tiket
- `app/Policies/` & `app/Pricing/` : otorisasi per model serta kalkulator aturan harga
- `resources/js/pages/` : halaman Vue per area (`public`, `customer`, `admin`, `validator`, `auth`, `settings`)
- `tests/` : `Unit`, `Feature`, `Architecture`, dan `Contract`

## Menjalankan Secara Lokal

Proyek masih berada pada tahap inisialisasi awal. Untuk menjalankan di lingkungan lokal sementara sebelum konfigurasi Docker Compose tersedia:

1. Salin berkas lingkungan: `cp .env.example .env`
2. Pasang dependensi backend dan frontend: `composer install && npm install`
3. Siapkan kunci aplikasi, migrasi lokal, dan build aset: `php artisan key:generate && php artisan migrate && npm run build`
4. Jalankan server pengembangan lokal: `php artisan serve`, lalu buka `http://127.0.0.1:8000`
5. Jalankan seluruh pengujian dan pemeriksaan kode:
    - `php artisan test`
    - `vendor/bin/pint --test`
    - `vendor/bin/phpstan analyse`
    - `npm run check && npm run types:check`
