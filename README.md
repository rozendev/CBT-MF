# CBT-MF

![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)
![CodeIgniter](https://img.shields.io/badge/CodeIgniter-4.7-EF4223?logo=codeigniter&logoColor=white)
![Docker](https://img.shields.io/badge/Docker-Compose-2496ED?logo=docker&logoColor=white)
![Lisensi](https://img.shields.io/badge/Lisensi-AGPL--3.0--or--later-blue)

Aplikasi ujian berbasis komputer untuk sekolah dan madrasah, dibangun di atas
CodeIgniter 4 dan berjalan sepenuhnya di dalam Docker.

Komunikasi real-time ditangani daemon WebSocket terpisah, sehingga ratusan
peserta serentak tidak menghabiskan worker PHP-FPM. Halaman soal juga bisa
dibekukan menjadi berkas statis supaya tahan lonjakan akses di menit-menit
pertama ujian.

![Dashboard admin](docs/images/admin-dashboard.png)

## Fitur utama

- **Bank soal enam tipe.** Pilihan ganda satu jawaban, pilihan ganda kompleks,
  esai atau teks singkat, menjodohkan, benar/salah, dan mengurutkan.
- **Import dari Word.** Soal ditulis di `.docx` dengan penomoran biasa, tanpa
  kode format khusus seperti `Q:` atau `RIGHT:`. Gambar yang tertanam di dokumen
  ikut terbawa.
- **Mode ujian statis.** Generator yang membekukan halaman soal menjadi HTML,
  sehingga tidak ada pekerjaan PHP per permintaan saat beban puncak.
- **Live proctoring.** Pengawas melihat peserta yang sedang mengerjakan, lalu
  bisa memberi tambahan waktu, mengeluarkan, atau memblokir sesi tanpa memuat
  ulang halaman.
- **EXAMBRO.** Aplikasi Android pengunci layar untuk skema BYOD, dengan sirine
  saat peserta memaksa keluar, overlay guard, blokir clipboard, pemaksaan home
  launcher, dan deteksi perangkat ter-root atau emulator.
- **Deteksi kecurangan di browser.** Peringatan otomatis saat peserta keluar
  dari fullscreen atau berpindah tab. Ambang pelanggarannya diatur administrator.
- **Antrean slot dan rem login.** Batas peserta serentak dengan halaman antrean,
  serta throttling login per-IP yang dirancang tidak menghukum sekolah di balik
  CGNAT.
- **Analisis butir soal.** Tingkat kesukaran, daya beda, dan rincian pengecoh
  per butir, dapat diekspor ke CSV.
- **Audit trail dan pelaporan.** Riwayat aktivitas dengan daftar pengguna online
  real-time, serta export laporan ke `.xls`.

## Tampilan

### Panel administrator

| | |
| --- | --- |
| ![Daftar ujian](docs/images/daftar-ujian.png) <br> Manajemen ujian: jadwal, durasi, dan mode pelaksanaan | ![Import Word](docs/images/import-word.png) <br> Import soal dari `.docx` beserta panduan formatnya |
| ![Akses siswa](docs/images/akses-siswa.png) <br> Kontrol pengawas: ban, reset sesi, dan reset ujian | ![EXAMBRO](docs/images/exambro.png) <br> Konfigurasi penguncian layar perangkat Android |

### Sisi peserta

Halaman mulai ujian di desktop:

![Halaman mulai ujian di desktop](docs/images/ujian-desktop.png)

Pengerjaan soal di ponsel. Tata letak menyesuaikan layar kecil, sehingga skema
BYOD bisa berjalan tanpa aplikasi terpisah.

<img src="docs/images/ujian-mobile.png" alt="Pengerjaan soal di ponsel" width="260">

## Instalasi

### Prasyarat

- **Docker** + Compose V2 (**rootful** atau **rootless**), **atau Podman** (**rootful** atau **rootless**) + **`docker-compose` V2** lewat `podman.socket` (disarankan; di Ubuntu/Debian `podman` saja belum menyertakan Compose — `podman-compose` tetap didukung sebagai alternatif, tetapi `docker-compose` V2 menghindari bug *dependency graph* saat recreate parsial container yang memakai `depends_on`)
- Host Linux (untuk mode rootless: `subuid`/`subgid` terkonfigurasi dan hard limit `nofile` >= `65536` untuk daemon WebSocket)
- Tidak wajib dijalankan sebagai `root`/`sudo` (kecuali bila daemon Docker hanya dapat diakses melalui socket root)

### Pemasangan

```bash
git clone https://github.com/rozendev/CBT-MF.git && cd CBT-MF && ./install.sh --auto
```

Perintah 1 baris di atas menjalankan pemasangan otomatis penuh tanpa prompt:
mendeteksi `docker` atau `podman` (dapat dipaksa lewat `CBT_CONTAINER_CLI=podman`)
serta IP LAN server secara otomatis, men-generate seluruh kredensial kuat secara
acak (database, root MariaDB, Redis, token keamanan, dan password admin 16
karakter — tanpa kredensial default/lemah), menulis `.env` akar (`0600`) dan
`src/.env` (`0600` di host), menyinkronkan konfigurasi aplikasi ke named volume
internal `/var/www/cbt-config/.env` (tersembunyi dari Nginx), membangun dan
menyalakan seluruh container, menginisialisasi named volumes dengan kepemilikan
`33:33` (`www-data`), menjalankan `composer install`, migrasi database, lalu
mencetak URL serta kredensial login Admin di akhir.

Opsi mode lain dari dalam direktori `CBT-MF`:
- `./install.sh` — mode cepat interaktif (hanya menanyakan Base URL, akun Admin, dan Cloudflare Tunnel opsional; kredensial DB/Redis tetap otomatis).
- `./install.sh --auto --url https://cbt.sekolah.sch.id/` — mode otomatis dengan Base URL kustom.
- `./install.sh --custom` — mode kustom penuh (nama DB, user DB, prefix container, sandi manual).

> [!NOTE]
> Direktori tulis-runtime (`vendor/`, `writable/`, `public/uploads/`,
> `public/static/`, `public/ui-bundle/`) disimpan di **named volumes** Docker/Podman
> (bukan langsung di `./src/` host) agar user biasa tetap bisa menjalankan
> container tanpa error kepemilikan. Lihat [Troubleshooting.md](Troubleshooting.md)
> untuk cara mengakses log, menyalin berkas upload, sinkronisasi edit manual
> `src/.env` (`bash scripts/cbt.sh config sync`), dan migrasi data instalasi lama.

### Layanan yang berjalan

| Layanan | Alamat | Keterangan |
| --- | --- | --- |
| Aplikasi (Nginx) | `http://localhost:8080` | Satu-satunya port yang terekspos ke jaringan |
| WebSocket | Internal `websocket:8060` | Klien memakai port aplikasi lewat `/ws` atau `/ws/` |
| MariaDB | Internal | Hanya di dalam jaringan Docker |
| Redis | Internal | Hanya di dalam jaringan Docker |

Karena MariaDB dan Redis tidak dipublikasikan ke host, keduanya dibuka lewat
`scripts/cbt.sh db shell` dan `scripts/cbt.sh redis shell`.

## Penggunaan

`scripts/cbt.sh` adalah satu-satunya pintu operasional. Dijalankan tanpa
argumen, ia membuka menu interaktif:

```bash
bash scripts/cbt.sh
```

Atau langsung sebagai subperintah:

```bash
bash scripts/cbt.sh <grup> <perintah>
```

| Grup | Perintah |
| --- | --- |
| `docker` | `up`, `down`, `restart`, `logs`, `status` |
| `config` | `show`, `cloudflare`, `base-url`, `cors`, `kiosk-secret`, `sync` |
| `app` | `shell`, `php`, `composer` |
| `db` | `shell`, `root`, `export`, `import`, `reset-password`, `unban-admin` |
| `redis` | `shell`, `flush` |
| `bundle` | `build`, `status` |
| `data` | `images`, `optimize`, `cache-clear`, `finalize`, `prune-kiosk` |
| `migrate` | `up`, `status`, `rollback` |
| `tune` | `show`, `set` |
| `android` | `doctor`, `setup`, `build` (build APK; tanpa server/docker — lihat di bawah) |

Perintah tingkat atas tanpa grup: `backup`, `log-rotate`, `reset-install`,
`test-k6`, `install`, `help`, `build-app`.

Perintah yang merusak data (`db import`, `redis flush`, `data optimize`,
`migrate rollback`, `reset-install`) menuntut Anda mengetik ulang nama
perintahnya sebelum dijalankan.

Yang sering dipakai sehari-hari:

```bash
bash scripts/cbt.sh docker status      # periksa kondisi seluruh container
bash scripts/cbt.sh docker logs        # ikuti log semua layanan
bash scripts/cbt.sh backup             # backup database dan Redis
bash scripts/cbt.sh db reset-password  # setel ulang password admin
bash scripts/cbt.sh data finalize      # tutup attempt yang lewat batas waktu
bash scripts/cbt.sh config sync        # sinkronkan edit manual src/.env ke container
```

Setelah mengubah UI ujian, bundle kiosk wajib dibangun ulang. Langkah ini mudah
terlewat:

```bash
bash scripts/cbt.sh bundle build
```

Tanpa langkah itu, perangkat yang memakai EXAMBRO tetap menerima artefak lama,
dan sistem tidak memunculkan pesan galat apa pun yang memberi tahu Anda. Gunakan
`bundle status` untuk membandingkan versi bundle lokal, server, dan zip publik.

Login, daftar ujian, persiapan/soal, hasil, dan review kios berasal dari
`src/app/Views/bundle/`, dengan gaya khusus di
`src/public/assets/kiosk-bundle.css`. Setelah build bundle di server, gunakan
**Perbarui tampilan** pada layar persiapan aplikasi (bernama **Update UI** pada
APK lama). Perubahan halaman tersebut tidak memerlukan APK baru. Perubahan
layar native, toolbar perangkat, dialog pengawas, atau overlay Android memerlukan
rebuild dan pemasangan APK. Jangan mengedit HTML/ZIP hasil generate secara manual.

## Build APK Android

Kios Android (`cbt-kiosk-app/`) dibangun native di host Linux x86_64 tanpa
Docker dan tanpa memasang layanan server. Perintah yang tersedia:

```bash
bash scripts/cbt.sh android doctor   # hitung dependensi; hanya laporan, tanpa memasang
bash scripts/cbt.sh android setup    # pasang yang belum ada: Python 3, JDK 21, SDK, Gradle
bash scripts/cbt.sh android build    # bangun APK rilis bertanda tangan lokal
bash scripts/cbt.sh build-app       # pintasan langsung ke android build
```

Jalankan perintah build langsung sebagai user biasa. Perintah memerlukan Python 3.9+,
dan saat tidak ada python memakai package manager (apt/dnf/pacman/zypper)
untuk memasangnya — hanya pada `setup` dan `build`, tidak pada `doctor`.

### Build melalui menu interaktif

1. Dari direktori repo, buka menu dengan `bash scripts/cbt.sh`.
2. Pada **AKSI CEPAT**, pilih nomor entri **build-app — Build App Android**.
3. Masukkan nama aplikasi dan path icon PNG/JPEG/WebP. Tekan Enter untuk
   memakai nilai default yang ditampilkan; isi `default` pada prompt icon
   untuk kembali ke icon bawaan.
4. Builder memasang dependensi yang kurang. Ikuti penerimaan lisensi bila
   SDK perlu dipasang. Setelah build berhasil, lokasi APK final ditampilkan.

Saat menu dibuka melalui `sudo`, builder dijalankan sebagai user pemanggil.
Submenu **Build Android** juga menyediakan `doctor`, `setup`, dan `build`.

### Build langsung dengan nama dan icon sendiri

```bash
bash scripts/cbt.sh build-app \
  --name "Ujian Sekolah Mandiri" \
  --icon "/home/user/Gambar/icon-sekolah.webp" \
  --output "dist/android/ujian-sekolah-release.apk" \
  --yes
```

Ganti path icon dengan berkas milik Anda. Alias `build-app` menerima opsi
yang sama dengan `android build`. `--yes` menerima lisensi SDK saat
pemasangan otomatis, termasuk ketika perintah dijalankan tanpa interaksi.

Nama dan icon aplikasi disesuaikan lewat opsi, atau prompt interaktif saat
terminal tersedia:

| Opsi | Peran |
| --- | --- |
| `--name NAMA` | Nama aplikasi (1–80 karakter, tanpa karakter kontrol); ikut mengganti judul halaman setup dan pesan launcher |
| `--icon BERKAS` | Icon PNG/JPEG/WebP maksimal 10 MiB untuk icon launcher, round, dan ikon halaman setup |
| `--output FILE.apk` | Lokasi APK final; tanpa opsi ini: `dist/android/<nama-slug>-release.apk` |
| `--yes` | Menerima lisensi Android SDK bila SDK perlu dipasang; tanpa opsi ini, pelaksanaan non-interaktif berhenti sebelum lisensi |

Nilai `--name`/`--icon` tersimpan setelah build sukses dan dipakai sebagai
default build berikutnya. `--icon default` mengembalikan icon bawaan. Package
ID tidak berubah: tetap `id.sch.cbt.kiosk`.

Builder menyimpan seluruh state build di `.android-build/` relatif repo
(override dengan `CBT_ANDROID_STATE_DIR`); folder itu diabaikan Git dan tidak
untuk dicommit. Isinya salinan proyek (`.android-build/project`), resource
branding generated, cache unduhan JDK/SDK/Gradle ber-checksum, serta hasil
build. Unduhan tool dari Google diuji SHA-256 sebelum dipakai; Gradle selalu
diambil pada versi wrapper proyek.

### Validasi hasil build

Sebelum menerbitkan APK final, builder memeriksa alignment, signature,
package ID, label aplikasi, icon terkemas, dan status debuggable dari
penanda metadata APK. Nama yang memuat `application-debuggable` tetap
diterima sebagai nama aplikasi selama APK tidak memiliki flag debug.

Dimensi icon PNG/JPEG/WebP, termasuk WebP lossy dan lossless, dibandingkan
dengan gambar pilihan Anda. Pemeriksaan ini menerima nama resource hasil
shrink dan gambar hasil re-encode; kesamaan dimensi belum membuktikan
kesamaan piksel. Jika kompilasi atau verifikasi gagal, APK final lama
dipertahankan dan branding baru tidak disimpan.

### Kunci signing lokal

Build pertama membuat pasangan kunci PKCS12 (store alias `cbt-local`) di
`.android-build/signing/release.p12` dan berkas passwordnya di
`.android-build/signing/password`, masing-masing berpermission `600` di
direktori `700`, dan menolak menimpa kunci yang sudah ada. **Backup keduanya bersama** bila APK berikutnya masih perlu
terpasang sebagai upgrade di perangkat yang sama: Android menolak pembaruan
yang ditandatangani kunci berbeda, meskipun package ID sama. Bila pasangan
key/password ketinggal satu saja, builder berhenti dan tidak membuat kunci
baru; pulihkan dari backup, jangan hapus manual.

### Batas dan kebutuhan

- Unduhan pertama membutuhkan internet (toolchain sekitar 2 GB) dan beberapa
  GB ruang disk; cache mempercepat build berikutnya. RAM 4 GB cukup.
- Target host build: Linux x86_64. APK diuji host-side lewat zipalign,
  `apksigner verify`, dan pembacaan metadata `aapt` (package, label terkemas,
  icon terkemas, bukan debuggable).
- Pemasangan dan perilaku launcher/perangkat fisik, penambahan waktu, serta
  upgrade antar-versi dengan kunci tersimpan belum diuji oleh builder ini —
  lakukan uji perangkat sebelum disebarkan ke siswa.

## Arsitektur

```mermaid
flowchart LR
    B["Browser peserta"] --> N["Nginx"]
    E["EXAMBRO Android"] --> N
    N -->|"HTTP"| P["PHP-FPM<br/>CodeIgniter 4"]
    N -->|"/ws/"| W["Daemon WebSocket<br/>ReactPHP dan Ratchet"]
    P --> R[("Redis")]
    W --> R
    P --> M[("MariaDB")]
    C["Cron"] --> M
    C --> R
```

Alasan bentuk di atas:

**Daemon WebSocket terpisah.** Komunikasi server-ke-klien tidak lewat PHP-FPM.
Daemon single-thread berbasis ReactPHP mendengarkan Redis Pub/Sub dan menyiarkan
perintah pengawas ke peserta. Satu proses kecil menggantikan ratusan worker yang
tertahan, sehingga jumlah peserta serentak tidak lagi dibatasi jumlah worker.
Konsekuensinya, tidak boleh ada operasi sinkronus yang memblokir event loop di
dalam daemon, termasuk koneksi PDO ke MariaDB.

**Autosave ke Redis, flush ke MariaDB.** Aplikasi menulis jawaban peserta ke
Redis selama ujian berlangsung, lalu memindahkannya ke MariaDB secara massal di
akhir. Ujian karenanya tidak menghasilkan satu penulisan database per jawaban.
Retry dibatasi tiga kali dengan jeda eksponensial dan variasi deterministik per
attempt/operasi. Setelah gagal, pengiriman otomatis berhenti dan siswa dapat
mencoba simpan ulang tanpa memuat ulang halaman. Detail kebijakan dan verifikasi
ada di [perlindungan retry storm](docs/retry-storm.md).

**Impor admin di latar belakang.** Impor siswa dan soal dikerjakan satu worker
terpisah dengan batas CPU/RAM; browser hanya mengunggah file dan membaca progres.
Antrean memakai berkas privat tanpa tabel baru. Jalankan service `import-worker`
untuk memproses job. Panduan dan pengujiannya ada di
[worker impor admin](docs/admin-import-worker.md).

**Mode ujian statis.** Halaman soal dibekukan menjadi HTML, sehingga
pembacaannya tidak memerlukan pekerjaan PHP maupun kueri database per
permintaan.

Delapan service di `docker-compose.yml`:

| Service | Peran |
| --- | --- |
| `nginx` | Reverse proxy dan penyaji berkas statis |
| `php` | PHP-FPM menjalankan aplikasi CodeIgniter 4 |
| `websocket` | Daemon `spark websocket:serve` |
| `import-worker` | Memproses antrean impor siswa/soal; tanpanya impor berhenti di "Menunggu giliran" |
| `cron` | Menutup attempt kedaluwarsa, probe dependensi, membersihkan kunci kiosk basi |
| `cloudflared` | Cloudflare Tunnel, aktif bila `CF_TUNNEL_TOKEN` diisi |
| `mariadb` | Basis data |
| `redis` | Sesi, cache, autosave, dan Pub/Sub |

**WebSocket melalui Nginx.** Klien memakai `/ws` pada port aplikasi (contoh
`ws://localhost:8080/ws`), diteruskan ke service internal `websocket:8060`.
Port `8060` tidak dipublikasikan. Periksa `php spark cbt:ws-url` setelah upgrade;
kosongkan/koreksi setting URL lama yang langsung menuju port tersebut, lalu
regenerasi halaman statis dan bundle kiosk yang menyimpan URL lama.

Daemon berjalan sebagai `33:33`, PHP dibatasi 256 MB, dan container secara
bawaan 320 MB (`WEBSOCKET_MEMORY`, tanpa tambahan swap). Frame dan total pesan
masuk dibatasi 64 KB; event aplikasi tetap 4 KB. `ext-ev` dan slot Nginx yang
lebih besar memberi ruang koneksi, tetapi kapasitas tetap bergantung RAM/CPU.
Pastikan direktori serta daily log aktif dapat ditulis UID 33, termasuk saat
cron root membuat berkas lebih dulu atau tanggal log berganti. Perubahan daemon
ini tidak memperbaiki otomatis berkas lama maupun seluruh writer root.

Origin handshake wajib cocok dengan origin aplikasi, origin kiosk, atau
`CORS_ALLOWED_ORIGINS`. Origin kosong/null ditolak. TLS di Cloudflare Tunnel
memakai `app.baseURL` HTTPS sebagai origin kanonis; daftarkan alias tambahan
secara eksplisit. Token tetap wajib, termasuk untuk klien non-browser yang
dapat memalsukan Origin.

Resolver Redis aplikasi dan daemon memakai `redis.*` → `REDIS_*` → default.
Hapus override lama yang tidak dimaksudkan; session/cache memiliki override
terpisah. Log error Redis mencatat jenis kegagalan tanpa kredensial. Log request
dan error per-koneksi Nginx untuk `/ws` dimatikan agar query token tidak
tercatat; trade-off-nya diagnosis memakai log startup/lifecycle daemon.

Tes integrasi opsional: setelah build image Compose, jalankan
`node src/tests/Realtime/websocket-infra-smoke.cjs`. Tes ini memakai project
Docker sementara dengan Redis dan port lokal tersendiri; mencakup handshake,
Origin, batas payload, penolakan SUBSCRIBE, restart Redis, dan pengiriman event.
Container serta data fixture dibersihkan sesudahnya. Pemeriksaan cgroup pada
tes ini memerlukan Docker Linux dengan cgroup v2.

## Struktur repositori

| Direktori | Isi |
| --- | --- |
| `src/` | Aplikasi CodeIgniter 4 |
| `docker/` | Dockerfile dan konfigurasi Nginx, PHP-FPM, MariaDB |
| `scripts/` | `cbt.sh` dan utilitas pendukung |
| `cbt-kiosk-app/` | Sumber aplikasi Android EXAMBRO |
| `docs/` | Panduan Cloudflare, Nginx, dan rancangan fitur |
| `docker-compose.yml` | Orkestrasi container |
| `Dockerfile.railway`, `railway.json`, `docker/railway/` | Berkas pendukung deploy ke Railway |

Selain pemasangan Docker di atas, tersedia jalur deploy ke Railway untuk
lingkungan uji yang bisa diakses dari mana saja tanpa menyiapkan VPS.
Panduannya di [RAILWAY.md](RAILWAY.md).

## Keamanan produksi

Repositori ini publik, jadi apa pun yang tertulis di dalamnya diketahui semua
orang. Tidak ada satu pun rahasia bawaan yang bisa dipakai; semuanya harus Anda
isi sendiri.

**`INTRUDER_TOKEN` sudah diurus installer.** `scripts/cbt.sh install`
membangkitkan token acak, menulisnya ke `src/.env`, lalu menyulihkannya ke
halaman honeypot `403.html` dan `404.html`. Nilainya dipertahankan kalau
installer dijalankan ulang.

Yang perlu Anda kerjakan sendiri hanya kalau memasang secara manual tanpa
installer. Selama token kosong, endpoint laporan penyusup menolak semua
permintaan dengan status 503 dan kedua halaman honeypot tidak mencatat apa pun.

```bash
openssl rand -hex 32
```

Isikan hasilnya ke `INTRUDER_TOKEN` di `src/.env`, bukan di `.env` akar.
Docker Compose hanya menyuntikkan `DB_*` dan `REDIS_*` ke container php, jadi
token yang ditulis di `.env` akar tidak akan terbaca aplikasi. Lalu ganti nilai
`TOKEN` di `docker/nginx/html/errors/403.html` dan
`docker/nginx/html/errors/404.html` dengan token yang sama, karena sisi klien
dan sisi server harus memakai nilai yang identik.

**Isi `DB_PASSWORD` dan `MYSQL_ROOT_PASSWORD`.** Berkas `.env.example` sengaja
memuat penanda `GANTI_...`, bukan sandi yang bisa dipakai. Bila Anda memasang
lewat `scripts/cbt.sh install`, keduanya sudah ditanyakan saat instalasi.

**Isi `KIOSK_APP_SECRET`.** Ini opsional, tetapi tanpanya endpoint verifikasi
keluar kiosk hanya dilindungi rate-limit per-IP.

**Setel `CI_ENVIRONMENT = production` di `src/.env`.** Nilai ini menonaktifkan
tampilan galat yang membocorkan jalur berkas dan kueri.

**Batasi port 8080.** Bila Anda memakai Cloudflare Tunnel atau reverse proxy
terpisah, ubah pemetaan port Nginx di `docker-compose.yml` menjadi
`127.0.0.1:8080:80`, supaya aplikasi tidak dapat dijangkau langsung dari
internet.

## Pemecahan masalah

Kasus yang paling sering menimpa pemasangan baru. Selebihnya ada di
[Troubleshooting.md](Troubleshooting.md).

### WebSocket tidak terhubung

Gejala: peringatan "Reconnecting WebSocket..." muncul terus menerus di halaman
ujian.

1. Periksa container WebSocket berjalan: `bash scripts/cbt.sh docker status`.
2. Bila statusnya *restarting* atau *exited*, baca lognya:
   `bash scripts/cbt.sh docker logs`.
3. Muat ulang konfigurasi proxy: `bash scripts/cbt.sh docker restart`.
4. Bila hanya terjadi pada halaman mode statis, hapus halaman statis itu dari
   menu admin lalu buat ulang. Halaman lama mungkin tidak membawa parameter
   `user_id` pada URL WebSocket-nya.

### Gagal generate halaman statis atau upload gambar

Gejala: pesan tidak dapat menulis berkas HTML, atau
`Could not move file "..." to "/var/www/html/public/uploads/"`.

Direktori `writable/`, `public/static/`, dan `public/uploads/` di dalam named
volumes (`writable_data`, `static_data`, `uploads_data`) harus dimiliki
`www-data` (`33:33`). Entrypoint container `php` menormalisasi kepemilikan ini
otomatis tiap kali container `php` dinyalakan. Restart layanan atau betulkan
dari dalam container tanpa `chmod 777`:

```bash
bash scripts/cbt.sh docker restart
```

### Migrasi gagal dengan "Access denied for user"

Gejala: `Unable to connect to the database ... Access denied for user`, padahal
password yang dimasukkan sudah benar.

MariaDB hanya menetapkan username dan password satu kali, yaitu saat volume
dibuat pertama kali. Bila Anda pernah memasang dengan kredensial lama, volume
lama tetap dipakai. Volume itu harus dihapus agar MariaDB terinisialisasi ulang.

Perintah berikut menghapus seluruh data di database.

```bash
docker compose down -v   # atau: podman compose down -v
bash scripts/cbt.sh install
```

## Berkontribusi

Laporan bug dan usulan fitur dibuka lewat
[GitHub Issues](https://github.com/rozendev/CBT-MF/issues).

Untuk perubahan kode, buat branch dari `main` dan ajukan pull request. Jalankan
pengujian di dalam container PHP:

```bash
bash scripts/cbt.sh app shell
composer test
```

Suite Throttling memakai bootstrap terpisah karena membutuhkan framework yang
dimuat penuh, dan sengaja tidak dimasukkan ke `composer test`. Jalankan
terpisah:

```bash
vendor/bin/phpunit -c phpunit.throttling.xml.dist
```

Bila perubahan Anda menyentuh UI ujian, jalankan `scripts/cbt.sh bundle build`
dan sertakan hasilnya, karena perangkat kiosk memuat bundle itu, bukan berkas
sumbernya.

## Dukungan

Pertanyaan dan laporan masalah lewat
[GitHub Issues](https://github.com/rozendev/CBT-MF/issues). Sertakan keluaran
`scripts/cbt.sh docker status` dan potongan log yang relevan, karena keduanya
mempersingkat penelusuran.

## Status proyek

Aktif dikembangkan. Versi aplikasi saat ini 1.30.

## Lisensi

Perangkat lunak ini dilisensikan di bawah GNU Affero General Public License v3.0
atau versi setelahnya (AGPL-3.0-or-later). Teks lengkapnya ada di berkas
[`LICENSE`](LICENSE).

Yang perlu diketahui sebelum memakainya:

- Anda bebas memakai, mempelajari, mengubah, dan menyebarkan aplikasi ini.
- Setiap turunan yang Anda sebarkan harus memakai lisensi yang sama.
- Pasal 13 AGPL adalah yang membedakannya dari GPL biasa. Jika Anda mengubah
  aplikasi ini lalu menjalankannya sebagai layanan yang diakses lewat jaringan,
  Anda wajib menawarkan kode sumber versi Anda kepada para penggunanya,
  meskipun Anda tidak pernah membagikan berkasnya. Karena CBT ini memang dipakai
  lewat jaringan, pasal itu berlaku pada pemakaian yang paling lazim.

Menjalankan aplikasi ini apa adanya untuk ujian di sekolah Anda tidak
mewajibkan apa pun. Kewajiban pasal 13 baru muncul kalau Anda mengubah kodenya
dan menyajikan hasil ubahannya kepada pengguna lain lewat jaringan.

Ringkasan ini ditulis untuk memudahkan, bukan sebagai nasihat hukum. Yang
mengikat adalah teks di `LICENSE`.

### Lisensi dependensi

Seluruh dependensi Composer berlisensi permisif dan sejalan dengan AGPL-3.0:
34 paket MIT, 27 paket BSD-3-Clause, dan satu paket LGPL-3.0-only
(`phpoffice/phpword`). Daftar terkini bisa dilihat dengan:

```bash
bash scripts/cbt.sh app composer licenses
```
