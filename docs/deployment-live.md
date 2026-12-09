# Panduan Deployment Live KopSync

Dokumen ini berisi panduan lengkap dari tahap simulasi lokal, preview HTTPS sementara (sebelum VPS dan domain tersedia), pengadaan infrastruktur, hingga eksekusi deployment live di VPS.

## Arsitektur Produksi

Stack produksi didefinisikan di [`Dockerfile`](../Dockerfile) dan [`compose.yaml`](../compose.yaml):
- **app**: PHP 8.3-FPM + OPcache + Redis extension (`kopsync-app:local`).
- **web**: Nginx serving aset statis (`/build/`) dan meneruskan request PHP ke `app:9000` (`kopsync-web:local`).
- **caddy**: Reverse proxy dengan TLS/HTTPS otomatis saat `APP_DOMAIN` diisi domain publik.
- **redis**: Penyimpanan `SESSION_DRIVER=redis` dan `CACHE_STORE=redis`.
- **worker**: Menjalankan `php artisan queue:work` untuk memproses antrean job di background.
- **Database**: Supabase PostgreSQL (`aws-0-ap-northeast-1.pooler.supabase.com:6543`).
- **Storage Gambar Menu**: Supabase Storage (`MENU_IMAGE_DISK=s3`).

---

## 1. Simulasi Produksi Lokal (Tanpa VPS dan Domain)

Gunakan langkah ini untuk memastikan image Docker, Redis, worker, dan Nginx/Caddy berjalan normal di mesin lokal:

1. Pastikan Docker Desktop aktif dan `.env` sudah terisi `APP_KEY` serta koneksi database Supabase yang valid.
2. Untuk uji lokal tanpa HTTPS, pastikan variabel berikut tidak mengunci domain produksi di `.env`:
   - `APP_URL=http://localhost:8080`
   - `APP_DOMAIN=:80` (default di `compose.yaml` jika tidak diset)
   - `WEB_HTTP_PORT=8080` (default di `compose.yaml`)
   - `SESSION_SECURE_COOKIE=false` (default di `compose.yaml`)
3. Build dan jalankan seluruh container:
   ```bash
   docker compose up -d --build
   ```
4. Periksa status container dan healthcheck:
   ```bash
   docker compose ps
   ```
5. Uji endpoint healthcheck `http://localhost:8080/up` dan halaman login `http://localhost:8080/login`.
6. Untuk melihat log aplikasi/worker secara real-time:
   ```bash
   docker compose logs -f --tail=100 app worker web caddy
   ```

---

## 2. Preview HTTPS Sementara via Cloudflare Tunnel (Opsional)

Jika tim membutuhkan URL HTTPS publik sementara sebelum membeli VPS dan domain (misalnya untuk demo ke stakeholder atau menguji webhook Midtrans Sandbox):

1. Pastikan stack Docker lokal sudah berjalan di `http://localhost:8080`.
2. Jalankan Cloudflare Quick Tunnel:
   ```bash
   cloudflared tunnel --url http://localhost:8080
   ```
3. Salin URL HTTPS acak yang muncul (format `https://<subdomain>.trycloudflare.com`).
4. Jika menguji webhook Midtrans Sandbox, atur URL webhook di dashboard Midtrans ke:
   `https://<subdomain>.trycloudflare.com/midtrans/webhook`
   (Route `/midtrans/webhook` dan `/api/midtrans/webhook` sudah dikecualikan dari CSRF di [`bootstrap/app.php`](../bootstrap/app.php)).
5. Catatan: URL Quick Tunnel bersifat sementara dan berubah setiap kali `cloudflared` dijalankan ulang. Hentikan tunnel dengan `Ctrl+C` setelah selesai.

---

## 2B. Skema Live Laptop 24/7 + Domain + Cloudflare Named Tunnel (Tanpa VPS)

Jika menggunakan satu laptop yang menyala 24/7 sebagai server dengan domain sendiri (tanpa menyewa VPS):

### A. Persiapan Host Windows 24/7
1. **Power & Sleep**: Buka *Settings -> System -> Power & battery*, atur *Screen and sleep* ke **Never** saat laptop terhubung ke charger.
2. **Docker Desktop Autostart**: Buka *Docker Desktop -> Settings -> General*, centang **Start Docker Desktop when you sign in to your computer**.
3. **Windows Update**: Atur *Active Hours* di *Settings -> Windows Update* agar Windows tidak melakukan restart mendadak di jam operasional.
4. **Koneksi & Pendinginan**: Gunakan koneksi internet stabil (disarankan kabel LAN jika ada) dan pastikan sirkulasi udara laptop tidak terhalang.

### B. Registrasi Domain dan Setup DNS Cloudflare
1. Beli domain di registrar pilihan Anda (misalnya ekstensi `.my.id`, `.web.id`, `.id`, atau `.com`).
2. Buat akun gratis di [Cloudflare](https://dash.cloudflare.com) dan klik **Add a site**, masukkan nama domain Anda, lalu pilih paket **Free**.
3. Cloudflare akan menampilkan 2 alamat **Nameserver** (misalnya `*.ns.cloudflare.com`).
4. Masuk ke panel registrar domain Anda, ganti Nameserver lama dengan Nameserver dari Cloudflare, lalu tunggu hingga status domain di Cloudflare berubah menjadi **Active** (biasanya beberapa menit hingga beberapa jam).
5. Di menu **SSL/TLS -> Overview** pada Cloudflare, pastikan mode enkripsi disetel ke **Flexible** (karena tunnel mengirim traffic HTTP lokal ke `web:80`, sedangkan koneksi dari browser ke Cloudflare tetap HTTPS penuh).

### C. Membuat Cloudflare Named Tunnel
1. Buka [Cloudflare Zero Trust](https://one.dash.cloudflare.com) -> **Networks** -> **Tunnels** -> **Create a tunnel**.
2. Pilih tipe konektor **Cloudflared**, beri nama tunnel (misalnya `kopsync-laptop`), lalu simpan.
3. Pada halaman konfigurasi konektor, salin nilai token tunnel (string panjang setelah `--token`) ke variabel `CLOUDFLARE_TUNNEL_TOKEN` di file `.env`.
4. Pada tab **Public Hostname**, klik **Add a public hostname**:
   - **Subdomain / Domain**: pilih domain Anda (atau isi subdomain seperti `app`).
   - **Service Type**: `HTTP`
   - **URL**: `web:80`
5. Simpan konfigurasi hostname.

### D. Menjalankan Stack Live di Laptop 24/7
1. Pastikan variabel berikut di `.env` sudah disesuaikan:
   ```env
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://<domain-anda>
   APP_DOMAIN=:80
   WEB_HTTP_PORT=8080
   WEB_HTTPS_PORT=8443
   SESSION_SECURE_COOKIE=true
   CLOUDFLARE_TUNNEL_TOKEN=<token-tunnel-anda>
   MIDTRANS_WEBHOOK_URL=https://<domain-anda>/midtrans/webhook
   ```
   (`AppServiceProvider` otomatis memaksa skema URL Laravel ke `https://` saat `APP_URL` diawali `https://`).
2. Jalankan seluruh container termasuk service `tunnel`:
   ```powershell
   docker compose --profile tunnel up -d --build
   ```
3. Cek status container dengan `docker compose --profile tunnel ps` dan pastikan container `tunnel` berstatus `Up`.
4. Atur URL Webhook di Dashboard Midtrans ke `https://<domain-anda>/midtrans/webhook`.
5. Uji akses `https://<domain-anda>/up` dan `https://<domain-anda>/login` dari HP menggunakan jaringan seluler (di luar WiFi lokal).

---

## 3. Checklist Pengadaan VPS, Domain, dan Layanan Eksternal

Saat tim siap melakukan pembelian/pengadaan:

### A. Spesifikasi VPS
- **OS**: Ubuntu 24.04 LTS (64-bit).
- **Resource minimal**: 2 vCPU, 2 GB RAM, 20-40 GB SSD.
- **Region**: Pilih **Tokyo** atau **Singapura** agar dekat dengan Supabase (`ap-northeast-1` / Tokyo) untuk meminimalkan latency query database.

### B. Domain dan DNS
- Siapkan domain atau subdomain (misalnya `app.domainanda.com`).
- Buat DNS **A Record** mengarah ke IP publik VPS dengan TTL rendah saat awal setup (misalnya `300` detik).
- Pastikan tidak ada proxy/orange-cloud yang memblokir tantangan ACME jika ingin Caddy mengelola sertifikat SSL langsung, atau atur SSL mode ke **Full (strict)** jika memakai proxy Cloudflare.

### C. Supabase (Database & Storage)
- **Database**: Siapkan kredensial PostgreSQL Supabase Production (terpisah dari database development jika memungkinkan).
- **Storage (`s3`)**:
  - Buat bucket publik di Supabase Storage untuk gambar menu.
  - Buat S3 Access Keys di pengaturan Storage Supabase (`AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`).
  - Catat `AWS_ENDPOINT`, `AWS_URL`, `AWS_BUCKET`, dan `AWS_DEFAULT_REGION=ap-northeast-1`.

### D. Midtrans Production
- Aktifkan mode Production di Midtrans Dashboard.
- Siapkan `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`, `MIDTRANS_MERCHANT_ID`, dan set `MIDTRANS_IS_PRODUCTION=true`.
- Siapkan endpoint webhook: `https://<domain>/midtrans/webhook`.

---

## 4. Setup Awal VPS dan Keamanan Dasar

Jalankan langkah berikut di VPS baru (via SSH):

1. Update sistem dan pasang paket dasar:
   ```bash
   sudo apt update && sudo apt upgrade -y
   ```
2. Pasang Docker Engine dan Docker Compose plugin (mengikuti dokumentasi resmi Docker untuk Ubuntu).
3. Aktifkan firewall UFW dan hanya buka port yang diperlukan:
   ```bash
   sudo ufw allow OpenSSH
   sudo ufw allow 80/tcp
   sudo ufw allow 443/tcp
   sudo ufw enable
   sudo ufw status
   ```
4. Buat user non-root untuk operasional deploy dan tambahkan ke grup `docker`:
   ```bash
   sudo adduser deploy
   sudo usermod -aG docker deploy
   ```

---

## 5. Eksekusi Live Deployment di VPS

1. Login sebagai user `deploy` dan clone repository ke direktori aplikasi (misalnya `/var/www/kopsync`):
   ```bash
   git clone <url-repo-anda> /var/www/kopsync
   cd /var/www/kopsync
   ```
2. Salin template environment produksi:
   ```bash
   cp .env.production.example .env
   ```
3. Generate `APP_KEY` baru (jangan pernah menggunakan key development lokal di produksi):
   ```bash
   docker compose run --rm --no-deps --entrypoint php app artisan key:generate --show
   ```
   Salin output `base64:...` ke variabel `APP_KEY` di `.env`.
4. Lengkapi isi `.env` produksi:
   - `APP_URL=https://<domain>`
   - `APP_DOMAIN=<domain>`
   - `WEB_HTTP_PORT=80`
   - `WEB_HTTPS_PORT=443`
   - `SESSION_SECURE_COOKIE=true`
   - Kredensial Supabase PostgreSQL (`DB_*`)
   - Kredensial Supabase Storage S3 (`MENU_IMAGE_DISK=s3`, `AWS_*`)
   - Kredensial Midtrans Production (`MIDTRANS_*`)
5. Build dan jalankan seluruh container di background:
   ```bash
   docker compose up -d --build
   ```
6. Jalankan migrasi database secara eksplisit setelah memastikan backup tersedia:
   ```bash
   docker compose run --rm app php artisan migrate --force
   ```
7. Verifikasi deployment:
   - Cek status container: `docker compose ps` (semua service berstatus `Up` / `healthy`).
   - Akses `https://<domain>/up` dan pastikan status `200 OK` dengan sertifikat HTTPS valid dari Caddy.
   - Uji login aplikasi, upload gambar menu ke Supabase Storage, serta simulasi transaksi/webhook Midtrans.

---

## 6. Pemeliharaan, Backup, dan Rollback

### Update Rilis Baru
```bash
git pull origin main
docker compose build
docker compose up -d
docker compose run --rm app php artisan migrate --force
```

### Backup
- **Database**: Buat snapshot/backup di dashboard Supabase sebelum menjalankan migrasi skema baru.
- **Storage**: Karena gambar menu menggunakan Supabase Storage (`s3`), pastikan kebijakan backup/replikasi bucket aktif.

### Rollback Cepat
Jika rilis baru mengalami kendala setelah deploy:
```bash
git checkout <commit-sebelumnya>
docker compose up -d --build
```
Jika migrasi sudah terlanjur berjalan dan perlu dibatalkan, lakukan restore database dari snapshot Supabase atau jalankan `migrate:rollback` secara hati-hati sesuai dampak skema.
