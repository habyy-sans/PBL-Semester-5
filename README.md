<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Menjalankan dengan Docker

Docker Compose menjalankan PHP-FPM, Nginx, Caddy, dan Redis. PostgreSQL tetap menggunakan Supabase; Redis dipakai untuk cache dan session. File unggahan disimpan di Docker volume.

1. Pastikan Docker Engine dan Docker Compose tersedia.
2. Siapkan `.env` dari `.env.production.example` di VPS atau gunakan konfigurasi development terpisah untuk uji lokal. Isi `APP_KEY`, URL/domain, kredensial Supabase, dan kunci Midtrans; jangan commit `.env` atau gunakan kredensial produksi untuk uji lokal.
3. Build image: `docker compose build`.
4. Jika belum memiliki `APP_KEY`, jalankan `docker compose run --rm --no-deps --entrypoint php app artisan key:generate --show`, lalu salin hasilnya ke `APP_KEY` di `.env`. Jangan mengganti key setelah pengguna mulai memakai aplikasi.
5. Jalankan `docker compose up -d`.
6. Untuk pengujian lokal tanpa domain, buka `http://localhost:8080`. Untuk VPS, atur `APP_DOMAIN`, `APP_URL`, port `80`/`443`, arahkan DNS domain ke VPS, dan izinkan port tersebut di firewall. Caddy akan mengurus HTTPS setelah DNS mengarah dengan benar.
7. Periksa layanan dengan `docker compose ps` dan log dengan `docker compose logs -f --tail=100`.

Jalankan migrasi secara terpisah hanya setelah memastikan `.env` menunjuk ke database yang benar dan backup tersedia: `docker compose run --rm app php artisan migrate --force`. Migrasi tidak dijalankan otomatis saat container mulai. Letakkan VPS sedekat mungkin dengan region Supabase (Tokyo) untuk mengurangi latency database.

Container mengaktifkan cache konfigurasi dan view saat mulai, PHP OPcache, dan cache aset Vite. Route cache tidak diaktifkan karena aplikasi memiliki route berbasis closure. Optimasi mengurangi pekerjaan berulang, tetapi waktu respons tetap bergantung pada VPS, jaringan, dan query database.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
