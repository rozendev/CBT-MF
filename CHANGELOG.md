# Changelog

Semua perubahan penting pada **CBT-MF** didokumentasikan di berkas ini.

Format mengacu pada [Keep a Changelog](https://keepachangelog.com/id-ID/1.1.0/) dan penomoran versi mengikuti [Semantic Versioning](https://semver.org/).

---

## [2.0.0] - 2026-11-27

Rilis mayor **`v2.0.0`** menghadirkan brankas Backup & Restore terisolasi, Wizard Migrasi penuh TMF/TCExam, generator sandi peserta + cetak kartu institusional, penyeragaman UI *Ink & Moss*, serta peningkatan ergonomi ujian mobile tanpa ketergantungan CDN eksternal.

### Ditambahkan
- **Standarisasi Versi `2.0.0` & Nama Aplikasi `CBT-MF`:**
  - Migrasi database `2026-11-26-000001_BumpAppVersionTo200` dan `2026-11-26-000002_SetDefaultAppNameToCbtMf` beserta pembaruan seeder, konfigurasi frontend, UI bundle, dan seluruh view lintas peran ke versi `2.0.0`.
- **Brankas Backup & Restore Terisolasi (`/admin/settings/backup`):**
  - Sidecar Python terisolasi (`docker/backup-service/`) dengan autentikasi `HMAC-SHA256` (`BackupServiceClient`), menjaga fungsi berbahaya tetap nonaktif di container `php-fpm`.
  - Format arsip terenkripsi `.cbtbak` (`AES-256-GCM` + manifest checksum `SHA-256`) mencakup dump MariaDB konsisten serta aset media soal/kiosk.
  - *Step-Up Authentication* berbasis verifikasi ulang sandi Admin dengan rate-limit Redis.
  - *Atomic Restore & Auto-Rollback* dengan *Maintenance Flag* otomatis dan *Pre-Restore Safety Snapshot*.
  - Unggahan `.cbtbak` ukuran besar berbasis *chunked multipart upload* (`FormData`).
- **Wizard Migrasi Penuh TMF / TCExam (`/admin/settings/tmf-migration`):**
  - Parser multi-format (`.xml` anti-XXE, `.json` hingga 32 MB, dan `.sql` hingga 128 MB dengan *Zero SQL Execution* via *State-Machine Literal Tuple Tokenizer*).
  - Pemetaan *single-pass* 5 tipe soal CBT-MF (PG Tunggal, PG Kompleks `[[TMF_CHECKBOX]]`, Esai, Jawaban Singkat `[[SHORT_EXACT]]`, dan Benar/Salah) beserta metadata `[[DIFFICULTY]]`, `[[QTIMER]]`, `[[AUTONEXT]]` dan deduplikasi ganda lintas mode.
  - Penempatan grup pintar (ekstraksi grup skalar/array JSON, XML, & relasi `tce_usrgroups`), berbagi tabel `groups`, pemisahan akun Siswa (`level 1–4`) & Guru (`level 5–9`), serta impor kondisional grup `MGMP` guru.
  - Simulasi *Dry-Run* dan pemrosesan asinkron melalui `ImportQueue` (`kind = tmf`).
- **Generator Sandi Acak Terkontrol, Auto-Download `.xlsx`, & Reset Cepat 1-Klik (`/admin/users`):**
  - Generator sandi CSPRNG (`PasswordGenerator`) dengan pilihan pola (`letters_digits`, `alnum_easy`, `numeric_pin`), panjang `6–12`, dan prefix opsional.
  - Ekspor `.xlsx` sementara berikat pemilik (`0600`, auto-hapus 15 menit, tanpa menyimpan plaintext di DB) yang kompatibel 1:1 dengan Cetak Kartu Peserta dan menjaga angka `0` di depan NISN/PIN.
  - Tombol reset sandi cepat 1-klik per baris (membuka lockout Redis & menghormati *grace period* 10 menit bagi siswa yang sedang ujian) serta *Generate Sandi Massal* per kelas/pilihan/seluruh siswa.
- **Kartu Ringkasan Real-Time Dashboard Admin (`/admin/dashboard`):**
  - 3 kartu ringkasan utama (*Bank Soal*, *Ujian*, dan *Jumlah Siswa*) terintegrasi dengan invalidasi cache otomatis.
- **Standarisasi Auto-Grouping Kolom `GROUP` / `Kelas` pada Impor Siswa:**
  - Deteksi header grup *case-insensitive* mulai kolom `F`, dukungan multi-grup (koma/titik-koma), pembuatan/reaktivasi grup otomatis, fallback dropdown manual, serta pembaruan `Template_Import_Siswa.xlsx`.
- **Desain Institusional & Studio Cetak Kartu Peserta (`/admin/users/print-cards`):**
  - Tata letak A4 presisi (`2×4` atau `2×5`) dengan kop resmi, logo/monogram, *Credential Vault Box* tabular monospace, kotak pas foto `3×4`, garis potong, dan blok pengesahan pejabat.
  - Toolbar pratinjau interaktif (*screen-only*) untuk filter kelas + re-paginasi otomatis, tema kop (*Emerald*, *Navy*, *Hitam-Putih*), serta pratinjau langsung pada form konfigurasi.
- **Pemilih Jadwal 24 Jam & Pelindung Form (`/admin/tests`, `/admin/questions`):**
  - Pemilih Tanggal + Jam `00–23` : Menit `00–59` dengan pratinjau hari Indonesia dan rentang durasi otomatis (termasuk lintas tengah malam).
  - *Dirty-Form Guard* (`beforeunload`) untuk mencegah kehilangan perubahan di form ujian & editor soal.

### Diubah & Ditingkatkan
- **Harmonisasi UI *Ink & Moss* Lintas Peran:**
  - Penyeragaman `.page-head`, `.eyebrow`, `.chip`, *empty state*, judul tab, serta penghapusan flash alert ganda dan dialog `alert()`/`confirm()`/`prompt()` bawaan browser.
  - Kepatuhan penuh *Dark Mode* pada editor Quill, pratinjau soal, form pengguna, dan halaman error (`403`, `404`, `500`).
- **Ergonomi Mobile Ujian (Web, *Static Mode*, & Kiosk Bundle):**
  - **0% ketergantungan CDN eksternal** — seluruh aset (`bootstrap-icons`, `katex`, `sweetalert2`, `chart.js`, `select2`, `jquery`) dipindah lokal ke `public/vendor/` untuk jaringan LAN offline.
  - Navigasi bawah mobile dengan label teks eksplisit, dukungan `viewport-fit=cover` & `env(safe-area-inset-bottom)`, kontrol ukuran huruf `A- / A / A+`, scroll horizontal rumus KaTeX/tabel, kartu responsif Benar/Salah, dan anti auto-zoom iOS Safari (`font-size: 16px`).
- **Alur Harian Tanpa Refresh & Percepatan Koreksi Guru:**
  - Filter peran & paginasi asinkron di `/admin/users` serta filter subjek & paginasi asinkron di `/admin/questions` (mendukung *Back/Forward* browser).
  - Input nilai eksak + tombol **Simpan & Lanjut** (`Enter` / `Ctrl+Enter`) pada koreksi esai (`/admin/results/grade`).
  - Perbaikan ketinggian *Action Sheet* ujian (`tests/index.php`) agar tidak terpotong di desktop maupun mobile.

### Diperbaiki & Keamanan
- **Sanitasi HTML TMF (`TmfHtmlSanitizer`):** Dekode berlapis entitas HTML (`&amp;quot;` → `"`) secara aman tanpa merusak simbol pertidaksamaan matematika (`<`/`>`), pembersihan XSS, dan penghapusan warna teks hitam permanen untuk *Dark Mode*.
- **Penghapusan Purge Global Bank Soal:** Menghapus tombol dan endpoint hapus massal seluruh Bank Soal demi mencegah kehilangan data tidak disengaja.
- **Perbaikan Form Pengguna:** Memperbaiki `<form>` bersarang (`unlockForm-{id}`) dan preservasi `old('is_active')`.

---

## [1.0.0] - 2026-11-20

### Ditambahkan
- **CBT-MF Windows x64 Portable Release (`windows-launcher`):**
  - Binary Go tunggal `cbt-server.exe` sebagai HTTP + FastCGI + WebSocket Reverse Proxy, health-aware `php-cgi.exe` pool, process supervisor (MariaDB, Redis 7.x, WebSocket daemon, opsional `cloudflared.exe`), dan scheduler internal.
  - Integrasi native Windows: Win32 Job Object (`KILL_ON_JOB_CLOSE`), *graceful shutdown*, NTFS directory junction (`data/writable` & `data/uploads`), NTFS ACL, dan dukungan Windows Service (`install|start|stop|uninstall`).
  - Web Control Panel khusus `localhost` (`http://127.0.0.1:9999`) dengan Setup Wizard, kontrol layanan, live log, dan backup database `.sql`.
