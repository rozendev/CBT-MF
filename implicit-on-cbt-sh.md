# Audit Implicit State — `scripts/cbt.sh`

Tanggal: 2026-11-29 · Branch: v2.0.0 · Berkas: `scripts/cbt.sh` (2048 baris)
Metode: 4 subagent audit paralel (rentang baris 1–440, 440–990, 990–1451, 1451–2048), diperiksa silang terhadap `docker-compose.yml`, `docker/php-fpm/Dockerfile`, `.env.example`, dan semantik `set -euo pipefail`.

> **Batas validasi:** audit statis. Klaim gejala mengikuti semantik bash/compose yang diketahui, bukan pengujian runtime end-to-end. Simtom persis (pesan error docker/podman) bisa berbeda di lapangan.

**Total: 57 temuan — 1 tinggi, 14 sedang, 42 rendah.** Audit juga mencatat kelas asumsi yang **sudah tertangani** dan sengaja tidak dilaporkan (lihat lampiran).

---

## 🔴 TINGGI (1)

### L168/188 — `need_env` + `|| true` + `2>/dev/null` = exit diam-diam
`die()` (baris 27–31) mengirim `kill -TERM $$` ke induk. Pola `c=$(php_container 2>/dev/null || true)` (baris 168, 188 dan turunannya) **tidak menyelamatkan** skrip: TERM tetap membunuh induk dengan status 1, **tanpa satu kata pun** — pesan "CONTAINER_PHP belum ada di .env" yang dikirim `die()` ke stderr justru tidak pernah terbaca karena stderr dialihkan/ditekan pada pemanggilan itu. Gejala: `.env` tanpa `CONTAINER_PHP` + `docker up` → container nyala tapi operator tidak mendapat penjelasan apa pun. Kontras dengan `run_reset` (1414–1419) yang memvalidasi sebelum beraksi.

---

## 🟡 SEDANG (14)

| # | Baris | Fungsi/konteks | Asumsi implisit & cara gagal |
|---|-------|----------------|------------------------------|
| 1 | 36 | `SCRIPT_DIR` | `$0` diasumsikan lokasi fisik; pemanggilan via symlink menunjuk direktori symlink → `.env` "tidak ditemukan" padahal instalasi sehat. Tidak ada `readlink -f`. |
| 2 | 81 | `detect_compose_cmd` | `CBT_COMPOSE_CMD=""` (atau berisi spasi saja) → `read -r -a COMPOSE_ARR` menghasilkan array kosong → baris 110/146 mati "unbound variable" kriptik, bukan `die()` ramah. |
| 3 | 157 | `ensure_host_mountpoints` | `mkdir -p` diasumsikan selalu berhasil. Checkout root-owned / direktori read-only → error mentah tanpa konteks perbaikan. |
| 4 | 171–173 | `cbt_sync_app_env` | `/var/www/cbt-config` diasumsikan ada di container image. Image berubah/Alpine (www-data UID 82, bukan 33) → sync gagal; `2>/dev/null \|\| true` di `do_docker_up` menelannya → **`.env` container usang tanpa sinyal**. |
| 5 | 243–257 | `load_env` | Parser flat: kunci duplikat menang yang terakhir tanpa peringatan; nilai multi-baris (PEM/base64) terpotong di baris pertama; komentar inline `FOO=bar # catatan` ikut ke nilai. |
| 6 | 469–475 | `groups` | Entry terakhir `""\|help\|...` membuat sisi kiri pipeline return 1. Hari ini tertelan process-substitution, tetapi pemanggil future di bawah `set -e` akan mati tanpa pesan (bom waktu). |
| 7 | 517–521 | `ensure_cloudflare_state` | Nama layanan `cloudflared` di-hardcode. Rename/drop layanan di compose → `compose stop` gagal → `return 1` → `docker up` dilaporkan gagal **setelah semua layanan nyala**. |
| 8 | 540 | `do_docker_restart` | `up -d --no-recreate import-worker` mengasumsikan layanan `import-worker` ada. Server dengan compose lama → restart "gagal" padahal container sudah nyala; pembersihan tunnel (541–543) tidak jalan. |
| 9 | 567–569 | `do_app_php/composer` | `exec -it` tanpa deteksi `[ -t 0 ]`. Cron/CI/piped → "the input device is not a TTY", padahal perintahnya semantik non-interaktif. |
| 10 | 579–585 | `db_exec` dkk. | Kredensial DB dibaca dari `.env` akar **tanpa `need_env`**. `.env` parsial/placeholder → `-u""` diteruskan diam → "Access denied" yang menyesatkan (simtom terlihat seperti password salah, bukan `.env` kosong). |
| 11 | 604 | `do_db_export` | Redirect `> "$PROJECT_DIR/$file"` dieksekusi sebelum status dump diketahui: **backup lama yang masih baik ter-truncate** justru saat percobaan backup baru gagal (auth/disk penuh). Tidak ada pola tempfile+rename atomik seperti `env_set`. |
| 12 | 1102 | `app_base_url` | `grep -E "^[# ]*app\.baseURL"` tanpa batas akhir kunci — `app.baseURLX` cocok diam-diam. (Kontras: pola zip di 1177 diberi toleransi format, pola API tidak.) |
| 13 | 1163–1178 | `do_bundle_status` | `curl` diasumsikan terpasang (tidak ada `command -v`); `unzip -p` atas zip CDN tanpa `manifest.json` → unzip exit 1 → **`bundle status` mati diam-diam** di tengah karena pipefail, terkesan "server tidak terjangkau". |
| 14 | 1422–1434 | `run_reset` | Urutan destruktif tanpa rollback: `src/.env` dihapus **sebelum** DROP DATABASE / flush Redis tervalidasi. Kegagalan di tengah → sistem setengah-reset: skrip `cbt.sh` mati via `need_env` (karena `.env` host sudah hilang), DB dan data masih utuh tapi tak terjangkau dari CLI. |

---

## 🟢 RENDAH (42)

### I/O & stderr
- **L16** — `NO_COLOR` hanya menguji fd 1; `warn`/`die` tetap menulis ANSI ke stderr → escape sequence mencemari `2>>err.log`.
- **L477–482** — `confirm_typed`: banner BAHAYA ke stdout (mencemari output terparsing saat dialihkan); pembatalan EOF mengembalikan sukses (0) tanpa pembeda untuk pemanggil/cron.
- **L358–360** — `pause()` membaca stdin tanpa guard interaktif; EOF di menu → `set -e` mati di tengah menu.

### Runtime & binary host
- **L41–42** — `exec bash cbt-android.sh` tanpa cek berkas → exit 127 mentah tanpa pesan ramah.
- **L55/60/65** — docker dipilih hanya dari keberadaan CLI; daemon mati → "Cannot connect to the Docker daemon" mentah (jalur `docker up` tidak memanggil `require_container_and_compose`).
- **L96/98** — `docker-compose` v1 (EOL) diterima tanpa cek versi; semantik flag `up -d --no-recreate` dan format `ps` berbeda dari v2.
- **L556** — `sha256sum` di host diasumsikan tersedia (GNU coreutils); macOS/BSD → `docker status` mati di tengah.
- **L638/678/685** — `chown --reference` / `chmod --reference` GNU-spesifik; semua jalur `config *` tidak terpakai di host non-GNU (gagal keras `|| die`, setidaknya loud).
- **L1126/1134/1137** — `file`, `stat -c`, `sha256sum` di `do_bundle_build` diasumsikan ada dan GNU; host minimal → "command not found" mentah.
- **L1163/1176** — `curl` diasumsikan terpasang di host untuk `bundle status`.

### Portabilitas & versi compose
- **L798/927/952** — `${value,,}` butuh bash ≥ 4 (macOS bash 3.2 → "bad substitution").
- **L848–850** — validator "IPv6" `^\[([0-9A-Fa-f:.]+)\]` menerima bentuk tak valid (`[1:2:3:4:5:6:7:8:9]`, `[:::]`) → baseURL "valid" menurut skrip, gagal saat request.
- **L889** — normalisasi trailing slash hanya menghapus SATU slash: `https://x.example//` lolos validasi dan tersimpan.
- **L1905–1906** — fallback k6 `--net=host`: di Docker Desktop (macOS/Windows) berarti jaringan VM, bukan host fisik — uji beban pasti gagal koneksi.

### Parsing `.env` & fallback example
- **L291** — fallback `.env.example` mengekspor nilai contoh (`ujian_php`, dst.) sebagai env sungguhan; peringatan "belum dikonfigurasi" (292–293) jadi klaim palsu — perintah jalan menentang nama container contoh.
- **L243–257** — (juga tercantum di Sedang #5) duplikat kunci, multiline, komentar inline.

### Interaksi antar-bagian
- **L528–533** — `ok "Layanan siap: ..."` dicetak tanpa health gate; MariaDB boot pertama (inisialisasi datadir) bisa belum siap → `db export`/`db shell` sesaat gagal "access denied", terkesan konfigurasi salah.
- **L540** — (duplikat akar dengan #7) layanan `import-worker` hardcoded di restart.
- **L932/974** — kegagalan `cbt_sync_app_env` ditekan `2>/dev/null \|\| true` lalu `ok` sukses tetap dicetak → operator yakin perubahan sudah berlaku padahal container memegang env lama; drift baru tertangkap bila kebetulan menjalankan `docker status` (551–564).

### Installer (`run_install` + sekitarnya)
- **L1455** — `set +e +u +o pipefail` hanya dipulihkan di jalur normal; dua jalur `exit 1` (1811, 1833) memotong ringkasan "INSTALASI TIDAK SELESAI" dan pemulihan set.
- **L1471–1512** — status `read` tidak pernah diperiksa; EOF (pipe/redirect) → semua prompt memakai default, lalu **dua loop verifikasi password berputar selamanya** (hang + flood output), bukan gagal cepat.
- **L1471/1483/1486** — `read` tanpa `-r`: backslash dalam base URL diluruhkan diam-diam sebelum ditulis ke `app.baseURL`.
- **L1549–1556** — loop validasi kutip/baris-baru melewatkan `input_admin_user`/`input_admin_pass`; tidak ada batasan charset → username dengan spasi/Unicode/kontrol di-INSERT diam.
- **L1784** — `sed "s\|var TOKEN...\|..."` atas `INTRUDER_TOKEN` lama: token lama yang memuat `&` atau `\` (divalidasi hanya terhadap kutip/newline di 1623–1625) menghasilkan halaman 403/404 runtime dengan token rusak, **tanpa pesan galat** (substitusi "berhasil").
- **L1818–1819** — `sleep 15` diasumsikan cukup; compose v1/podman-compose tidak menjamin `condition: service_healthy` → `php spark migrate` (1847) atau INSERT admin (1870) bisa gagal menyalahkan langkah yang salah.
- **L1858** — exit status `exec addslashes` untuk `SAFE_ADMIN_USER` tidak diperiksa; exec gagal → akun admin berusername string kosong dibuat, banner "✅ Selesai" tetap tercetak.
- **L1870–1876** — rerun installer dengan dbname/prefix BARU: volume lama tetap terisi (init script tidak jalan ulang), `--remove-orphans` menghapus container lama → "Unknown database"/"Access denied" yang menyalahkan "akun Admin", bukan penyebab sebenarnya.
- **L993–995** — `do_db_reset_pw`: `read -r -p`/`read -rs` dipanggil di luar kondisi `if`; EOF sebelum prompt → `set -e` mati sebelum pesan ramah "Password tidak boleh kosong" (kontras dengan `do_db_unban_admin` L1051 yang melindungi `if ! read`).
- **L1007** — `db_exec` meneruskan `DB_DATABASE`/`DB_USERNAME` kosong tanpa validasi → error SQL kryptik (kontras: `run_reset` 1414–1419 memvalidasi eksplisit).
- **L1209–1210** — `do_data_optimize` mengasumsikan tabel `test_logs` dkk. sudah termigrasi; instalasi baru sebelum `migrate` → SQL error lalu `set -e` mati.
- **L1266** — `grep -oP` (PCRE) diasumsikan tersedia di container; grep BusyBox (Alpine) menolak `-P` → `Handler cache:` tercetak kosong tanpa peringatan.
- **L1314/1320–1321/1336** — `run_backup` memakai `$DB_DATABASE`, `$DB_PASSWORD`, `$CONTAINER_DB/REDIS` mentah tanpa `need_env`; `.env` tak lengkap → "unbound variable" kryptik di jalur cron.
- **L1359** — `find ... -print -delete` tanpa `\|\| true`; gagal (izin `backups/`) → pipefail mati diam-diam **setelah** backup DB sukses, pembersihan backup kadaluarsa tidak jalan.
- **L1339** — keberadaan container Redis diasumsikan hidup saat backup; redis mati → `LASTSAVE` gagal → `last_before` kosong → jalur BGSAVE salah mendiagnosis "timeout" (simtom menyimpang dari sebab).
- **L206/215** — `find -print -quit` diasumsikan didukung semua find; busybox/BSD find lama menolak → deteksi "direktori kosong" salah → migrasi dilewatkan atau dipicu keliru.
- **L223/227** — `tar --skip-old-files` GNU-spesifik; bsdtar menolak → migrasi uploads/writable gagal sebagian hanya dengan warn generik.

### ✅ Sudah tertangani (tidak dilaporkan sebagai temuan)
- NOAUTH `redis-cli` exit 0 — ditangani cek output "OK" (1081–1093).
- `container_is_running` memakai `grep -Fqx` atas nama penuh — tidak salah cocok prefiks (`${PHP}_cron` vs `php`).
- `confirm_typed` pada EOF → batal arah "Ditola­k" (fail-safe).
- `chown --reference` gagal keras dengan `|| die` (loud, bukan senyap).
- Dedup `mysql_root_pass` vs `input_dbpass` (1588–1590) berhenti pasti.
- openssl/k6 diverifikasi `command -v`; heredoc tidak me-rescan hasil sehingga `$`/backtick dalam password tetap literal.
- `chown --reference` (1713, 1761) memang GNU-spesifik tetapi gagal keras dengan `|| die`.

---

## Prioritas perbaikan yang disarankan

1. **Tinggi #1 (L168/188)** — jadikan kegagalan `need_env` selalu loud: pesan ke stderr **tanpa** `2>/dev/null` pada pemanggil, atau ubah `die()` untuk menghormati mode non-interaktif.
2. **Sedang #4, #10, #11, #13** — sync env container, kredensial DB, truncate backup, curl/unzip tersirat.
3. **Sedang #7–8** — hardcode nama layanan compose (dampak langsung ke `docker up`/`restart` di server lama).
4. **Rendah** — kerjakan bertahap dalam branch yang sama atau tunda; tidak ada yang merusak data secara diam-diam sendirian.

## Lampiran — Batas validasi

- Tidak ada eksekusi runtime; semua temuan dari pembacaan statis + uji semantik bash terisolasi (status `groups` dalam pipeline, propagasi pipefail, konteks `||`/`if` yang menekan `set -e`).
- Simtom runtime persis (pesan error docker/podman/mariadb) dinyatakan pada level pola, bukan verifikasi end-to-end.
- Temuan dari 4 subagent independen; tumpang-tindih antar-rentang sudah dideduplikasi.
