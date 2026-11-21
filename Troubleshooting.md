# Troubleshooting

Berkas ini memuat dua hal. Bagian pertama, **Masalah Umum & Solusi**, adalah
panduan untuk masalah yang berulang. Bagian kedua, **Troubleshooting Log**,
adalah catatan insiden bertanggal beserta akar masalah dan perbaikannya.

Tiga masalah tersering pada pemasangan baru ada di
[README.md](README.md#pemecahan-masalah).

## Masalah Umum & Solusi

### Composer: "Could not find a matching version of package"

Periksa dulu nama paketnya benar — misalnya `clue/redis-react`, bukan
`clue/reactphp-redis`. Jalankan Composer lewat container, bukan dari host:

```bash
bash scripts/cbt.sh app composer require <nama-paket>
```

### WebSocket terputus periodik di belakang Cloudflare

Gejala: tidak ada pesan galat, tetapi Cloudflare Tunnel memutus koneksi
WebSocket setelah kira-kira 100 detik tanpa aktivitas.

Sistem sudah memiliki heartbeat 30 detik; daemon mengirim ping ke seluruh klien.
Bila pemutusan masih sering terjadi, periksa apakah loop timer di
`WebSocketServe.php` benar-benar tereksekusi dan tidak diblokir pemrosesan
sinkronus. Koneksi PDO ke MariaDB di dalam daemon adalah penyebab paling umum:
ia memblokir event loop sehingga heartbeat tidak pernah terkirim. Jangan
memakai PDO sinkronus di dalam daemon WebSocket.

### Progress jawaban tidak tersimpan

Seluruh autosave ditulis ke Redis (`exam_answers:attemptId`) selama ujian
berlangsung, lalu dipindahkan ke MariaDB secara massal di akhir. Bila Redis
mati, autosave ikut gagal.

```bash
bash scripts/cbt.sh docker status
bash scripts/cbt.sh docker logs
```

### Mengakses log, unggahan, dan halaman statis (Named Volumes)

Sejak dukungan rootless Docker/Podman diaktifkan, direktori tulis-runtime (`vendor/`, `writable/`, `public/uploads/`, `public/static/`, `public/ui-bundle/`) disimpan di **named volumes** alih-alih bind-mount langsung di `./src/`, agar user biasa di host tetap dapat menjalankan container tanpa bentrok kepemilikan UID/GID `33:33` (`www-data`).

- **Melihat log aplikasi** (ada di volume `writable_data`):
  ```bash
  bash scripts/cbt.sh docker status   # cek nama container php (mis. cbt_php)
  docker exec -u 33:33 cbt_php ls -lh writable/logs
  docker exec -u 33:33 cbt_php tail -n 100 writable/logs/log-$(date +%Y-%m-%d).log
  # Di Podman: ganti 'docker' dengan 'podman'
  ```
- **Menyalin file keluar/masuk volume** (uploads, static, ui-bundle):
  ```bash
  docker cp cbt_php:/var/www/html/public/uploads ./backup-uploads
  # Atau untuk Podman:
  podman cp cbt_php:/var/www/html/public/uploads ./backup-uploads
  ```
- **Sinkronisasi edit manual `src/.env`**:
  Host `src/.env` memakai izin `0600` dan disalin ke volume internal `/var/www/cbt-config/.env` (`0:33`, `0640`). Bila mengedit `src/.env` secara manual di host, jalankan:
  ```bash
  bash scripts/cbt.sh config sync
  ```
- **Error `looking up compose provider failed` atau provider Compose untuk Podman belum terpasang**:
  Di Ubuntu/Debian, paket `podman` 4.x tidak menyertakan backend Compose secara bawaan. Cara yang disarankan adalah memakai `docker-compose` v2 melalui socket Podman rootless:
  ```bash
  systemctl --user enable --now podman.socket
  sudo loginctl enable-linger "$USER"   # agar container tidak mati saat logout SSH
  # pasang binary docker-compose v2 di PATH (atau export DOCKER_HOST="unix:///run/user/$(id -u)/podman/podman.sock")
  ```
  Sebagai alternatif, Anda tetap dapat memasang `podman-compose`:
  ```bash
  sudo apt-get update && sudo apt-get install -y podman-compose
  ```
- **Error `generating dependency graph for container ... depends on container ... not found in input list: no such container` di Podman**:
  Terjadi ketika memakai `podman-compose` (Python) lalu salah satu container di rantai `depends_on` direcreate/dihapus parsial (atau deploy gagal di tengah jalan). `podman-compose` menerjemahkan `depends_on` menjadi `--requires` yang mengikat ke ID container lama di state DB Podman.
  Solusi (tanpa menghapus named volume data):
  ```bash
  # 1. Cek container yang tersangkut agar tidak salah hapus container proyek lain
  podman ps -a --format "table {{.ID}}\t{{.Names}}\t{{.Status}}"

  # 2. Turunkan stack (jangan pakai -v agar volume DB/uploads tidak ikut terhapus)
  podman compose down
  # Jika 'down' ikut gagal dengan error yang sama, hapus paksa container yang nyangkut:
  podman rm -f --depend <id_container_bermasalah>

  # 3. Jalankan ulang (disarankan memakai docker-compose v2 + podman.socket)
  podman compose up -d
  ```
- **Error `ulimit` / `RLIMIT_NOFILE` saat start service `websocket` di rootless Podman/Docker**:
  `docker-compose.yml` menyetel `nofile: 65536` untuk daemon WebSocket. Jika host user dibatasi di bawah `65536`, naikkan hard limit `nofile` di `/etc/security/limits.d/` atau systemd user slice host.
- **Migrasi data dari instalasi lama (bind-mount `./src/...`) ke named volumes**:
  Saat container `php` berjalan (atau memakai `docker cp` / `podman cp`), salin data lama dari host lalu betulkan ownership menjadi `33:33`:
  ```bash
  tar -C src/public/uploads -cf - . | docker exec -i cbt_php tar -C /var/www/html/public/uploads -xf -
  tar -C src/writable -cf - . | docker exec -i cbt_php tar -C /var/www/html/writable -xf -
  docker exec cbt_php chown -R 33:33 /var/www/html/public/uploads /var/www/html/writable
  docker exec cbt_php chmod 700 /var/www/html/writable/imports /var/www/html/writable/imports/jobs /var/www/html/writable/imports/uploads
  ```

### Sesi cepat berakhir atau sesi menumpuk

Pastikan session handler di `src/.env` tidak ter-override ke handler berkas.
Untuk Docker, gunakan Redis:

```
app.sessionDriver = 'CodeIgniter\Session\Handlers\RedisHandler'
app.sessionSavePath = 'tcp://redis:6379'
```

Sesuaikan nama host bila prefix container Anda berbeda dari bawaan.

### PHP-FPM kehabisan sumber daya, server terasa lambat

Terjadi bila pemasangan masih menyisakan jalur Server-Sent Events lama dan
daemon WebSocket belum sepenuhnya dipakai. Buka tab Network di DevTools browser
saat ujian berlangsung. Yang benar adalah satu koneksi ke `wss://domain/ws/`
dengan status `101 Switching Protocols`. Bila yang terlihat adalah permintaan
yang terus menerus berstatus *pending*, itu sisa SSE yang masih menahan worker
PHP-FPM.

## Troubleshooting Log

### [2026-07-30] HTTPS detection failure behind Cloudflare Tunnel
- **Symptom**: "too many redirects" loop when `forceGlobalSecureRequests` is true, and `SecurityException: Attempted to send a secure cookie over a non-secure connection`.
- **Root cause**: PHP-FPM and CodeIgniter 4 could not detect the secure connection because Nginx did not forward any HTTPS signal when receiving plain HTTP from the Cloudflare Tunnel.
- **Fix**: Added `fastcgi_param HTTPS on;` to `docker/nginx/default.conf` and reverted `forceGlobalSecureRequests` to `true` in `src/app/Config/App.php`.
- **Status**: [ ] Unverified

### [2026-07-30] 500 Internal Server Error / Unable to write to cache
- **Symptom**: Application returns HTTP 500 error, sometimes perceived as 502 Bad Gateway by the proxy, with underlying errors stating "Unable to write to cache".
- **Root cause**: The `src/writable` directories lacked the proper ownership and permissions for the `www-data` PHP-FPM user to write files (cache, logs, sessions).
- **Fix**: Set ownership to `www-data:www-data` and permissions to `775` on `writable`, `public/static`, and `public/uploads` inside the PHP container via `docker compose exec php` as per `README.md` guidelines.
- **Status**: [ ] Unverified

### [2026-07-30] Installer script (cbt.sh) permission setup fails
- **Symptom**: `cbt.sh` attempts to run `mkdir`, `chown`, and `chmod` inside the container using `docker exec` but can encounter permission errors or fail to properly apply host-level permissions.
- **Root cause**: Executing permission changes inside the container is less robust than setting them on the host, especially since `cbt.sh` is already required to be run as root (`sudo`).
- **Fix**: Modified `scripts/cbt.sh` to execute `mkdir`, `chown -R :33`, and `chmod -R 775` directly on the host targeting `$PROJECT_DIR/src/...` instead of using `docker exec`.
- **Status**: [ ] Unverified

### [2026-07-30] Bootstrap CSS fails to load with strict MIME checking
- **Symptom**: Requesting `/vendor/bootstrap/css/bootstrap.min.css` returns `Content-Type: text/html` causing the browser to reject it, resulting in an unstyled dashboard UI.
- **Root cause**: The `src/public/vendor/` directory (which contains Bootstrap and other frontend static assets) was accidentally excluded from version control by a `vendor/` rule in the root `.gitignore`. As a result, the files were missing in fresh deployments. When Nginx encounters a missing static file, it returns its default 404 error page, which is HTML format (`text/html`), causing the MIME type mismatch in the browser.
- **Fix**: Replaced the overly broad `vendor/` rule in the root `.gitignore` with `src/vendor/` to correctly ignore only Composer dependencies. This allowed the missing `src/public/vendor/` assets to be tracked by Git and deployed.
- **Status**: [ ] Unverified

### [2026-07-30] PHP Fatal Error in WordImportController
- **Symptom**: `ErrorException: 'continue' not in the 'loop' or 'switch' context` occurs at `APPPATH/Controllers/Admin/WordImportController.php` on line 324 when importing Word documents.
- **Root cause**: A `continue` statement was incorrectly placed inside an `if` block within a standalone function (`processPhpWordElement`), instead of being inside a loop (`foreach`, `for`, `while`). PHP strictly enforces that `continue` can only be used inside loops or switch statements.
- **Fix**: Replaced `continue;` with `return $blocks;` to safely exit the function early and skip the invalid image embedded object without triggering a PHP parsing error.
- **Status**: [ ] Unverified

### [2026-07-30] Maximum execution time exceeded during Bulk Import
- **Symptom**: Importing a large number of students (e.g. 100 rows) causes a `Maximum execution time of 30 seconds exceeded` error at `UserModel.php` because Argon2id password hashing is slow and synchronous.
- **Root cause**: The previous implementation looped over all imported rows and inserted them sequentially within a single HTTP request, causing the script to exceed the default 30s timeout on larger files.
- **Fix**: Migrated to a Redis-backed batch processing architecture. The initial file upload now merely parses rows into a Redis List (`RPUSH`) with a 1-hour TTL, and the frontend sequentially issues AJAX requests to a new `/admin/users/import-batch` endpoint to process users in chunks of 5. Added 3-strike frontend timeout abort logic to handle network or execution delays without race conditions.
- **Status**: [ ] Unverified

### [2026-07-30] Batch Import Frontend Timeout (403 Forbidden CSRF)
- **Symptom**: The new batch import logic fails abruptly with a "timeout" message even on fast systems. The backend Nginx logs show `403` responses for `POST /index.php`.
- **Root cause**: The frontend `fetch` request was sending the CSRF token using the input name (`csrf_test_name`) as the header key, but CodeIgniter's Security component strictly requires the header name to be `X-CSRF-TOKEN` (defined in `Config\Security.php`). This caused CI4 to reject the request with a 403 Forbidden, which triggered the `catch` block in JS, eventually accumulating 3 strikes and aborting as a "timeout".
- **Fix**: Updated `index.php` to use `<?= csrf_header() ?>` (which outputs `X-CSRF-TOKEN`) for the header key in the `fetch` request. Additionally, lowered the batch size from 10 to 5 in `UserController.php` to provide an extra safety buffer against PHP 30s timeouts on slower hardware.
- **Status**: [ ] Unverified
