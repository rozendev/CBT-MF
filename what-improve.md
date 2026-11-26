# Catatan Pengembangan `v2.0.0` — `what-improve.md`

**Tanggal:** 26 November 2026  
**Branch Aktif:** `v2.0.0`  
**Versi Aplikasi:** `2.0.0`

Dokumen ini merangkum seluruh fitur baru, arsitektur keamanan, perbaikan bug, serta peningkatan pengalaman pengguna (UX) yang dikembangkan pada siklus rilis **`v2.0.0`**.

---

## 1. Standarisasi Versi `2.0.0`

Mulai siklus ini, pengembangan menggunakan penamaan versi rilis secara konsisten (`v2.0.0`) menggantikan branch per-fitur yang terpisah-pisah.

- **Migrasi & Seeder Versi:** Menambahkan migrasi database `2026-11-26-000001_BumpAppVersionTo200.php` serta memperbarui `InitialSeeder.php`, `SettingController.php`, `FrontendConfig.php`, dan seluruh layout (`admin`, `student`, `proctor`, `exam`) ke versi **`2.0.0`**.

---

## 2. Brankas Backup & Restore Terisolasi (`/admin/settings/backup`)

Sistem pencadangan dan pemulihan penuh (*database* + berkas media soal/kiosk) yang dirancang agar Admin dapat bereksperimen atau memindahkan server tanpa risiko kehilangan data dan tanpa membuka celah eksekusi perintah shell di container PHP utama.

### Arsitektur & Keamanan
- **Isolated Python Sidecar (`docker/backup-service/`):**
  - Berjalan di container terpisah (`ujian_php_backup` pada port internal `8090`, tidak diekspos ke internet publik).
  - Container `php-fpm` utama tetap mengunci rapat fungsi berbahaya (`exec`, `shell_exec`, `proc_open`, `passthru` tetap *disabled* di `docker/php-fpm/security.ini`).
  - Komunikasi antar-layanan diautentikasi menggunakan tanda tangan `HMAC-SHA256` (`BACKUP_SERVICE_SECRET`) melalui `BackupServiceClient.php`.
- **Format Arsip Terenkripsi & Terverifikasi (`.cbtbak`):**
  - Mengemas dump konsisten MariaDB (`--single-transaction --routines --triggers`) beserta aset gambar soal (`public/uploads/questions`) dan bundle/media pendukung, dilengkapi manifest checksum `SHA-256` dan enkripsi autentik (`AES-256-GCM`).
- **Step-Up Authentication (`BackupStepUpAuth.php`):**
  - Setiap aksi sensitif (buat cadangan, unduh arsip, unggah & *restore*, hapus arsip) mewajibkan verifikasi ulang kata sandi Admin aktif untuk menerbitkan token *step-up* berumur pendek dengan proteksi *rate-limit* di Redis.
- **Mekanisme Pemulihan Aman (*Atomic Restore & Auto-Rollback*):**
  - Mengaktifkan *Maintenance Flag* otomatis selama proses *restore* berlangsung agar tidak ada transaksi ujian yang bertabrakan.
  - Membuat **Pre-Restore Safety Snapshot** secara otomatis sebelum menimpa database; apabila berkas rusak atau proses gagal di tengah jalan, sistem memulihkan kondisi semula secara otomatis.
- **Chunked Multipart Upload (`111d591`):**
  - Pengunggahan berkas `.cbtbak` berukuran besar dipecah per potongan (*chunk*) menggunakan `multipart/form-data` sehingga lolos dari batas body proxy/Cloudflare dan tidak memicu mutasi body mentah pada filter CSRF CodeIgniter 4.

---

## 3. Wizard Migrasi Penuh TMF / TCExam (`/admin/settings/tmf-migration`)

Alat migrasi satu pintu untuk memindahkan Bank Soal, Grup Kelas, Akun Siswa, dan Akun Guru dari sistem lama berbasis **TMF / TCExam** tanpa perlu menyalin satu per satu.

### A. Parser Multi-Format Tanpa Eksekusi SQL (`TmfArchiveParser.php`)
- Mendukung 3 format ekspor TMF/TCExam sekaligus:
  1. **`.xml`** (`<tcexamquestions>` & `<tcexamusers>`) — dilengkapi pertahanan anti-XXE (`LIBXML_NONET` + penolakan eksplisit `DOCTYPE`/`ENTITY`).
  2. **`.json`** (hasil ekspor JSON TMF hingga 32 MB).
  3. **`.sql`** (dump database MySQL/MariaDB TMF hingga 128 MB) — dibaca murni sebagai teks menggunakan **State-Machine Literal Tuple Tokenizer** di memori PHP (**Zero SQL Execution** ke MariaDB).

### B. Pemetaan Cerdas 5 Tipe Soal & Deduplikasi Lintas Mode (`TmfQuestionMapper.php`)
- Memetakan tipe soal & tag khusus TMF langsung ke skema CBT-MF dalam **satu kali jalan** (*single-pass import*):
  - `single` (`1`) $\rightarrow$ **Tipe 1: Pilihan Ganda Tunggal**
  - `multiple` (`2`) dengan tag `[[TMF_CHECKBOX]]` $\rightarrow$ **Tipe 2: Pilihan Ganda Kompleks (Checkbox)**
  - `multiple` (`2`) tanpa tag (default TMF) $\rightarrow$ **Tipe 5: Benar / Salah per Pernyataan**
  - `text` (`3`) tanpa tag eksak $\rightarrow$ **Tipe 3: Esai / Uraian**
  - `text` (`3`) dengan tag `[[SHORT_EXACT]]` $\rightarrow$ **Tipe 4: Jawaban Singkat ( dinilai otomatis )**
  - Mengekstrak atribut metadata TMF seperti `[[DIFFICULTY=..]]`, `[[QTIMER=..]]`, dan `[[AUTONEXT]]`.
- **Deduplikasi Ganda (`fingerprint` + `contentSignature`):**
  - Mencegah soal ganda baik di dalam berkas yang sama maupun saat mengimpor ulang ke subjek yang sudah ada, termasuk mendeteksi soal yang sama meskipun sebelumnya pernah diuji coba dengan mode MCMA berbeda (Tipe 2 $\leftrightarrow$ Tipe 5).

### C. Sanitasi HTML & Perbaikan Entitas Berlapis (`TmfHtmlSanitizer.php`)
- **Multi-Pass Safe Entity Decoder (`c0f6866`):**
  - Memperbaiki teks soal TMF yang mengalami *double/triple-encoding* seperti `&amp;amp;quot;` $\rightarrow$ `"` dan `&amp;#39;` $\rightarrow$ `'` tanpa mengubah `&lt;` atau `&gt;` menjadi tag HTML palsu (sehingga soal pertidaksamaan matematika seperti `x < 5` tetap utuh).
- **Pembersihan XSS & Kompatibilitas Dark Mode:**
  - Menghapus elemen/atribut berbahaya (`<script>`, `<iframe>`, `on*`, URL `javascript:`) dan membersihkan inline style warna hitam bawaan (`color: #000000` / `rgb(0,0,0)`) agar teks soal tetap terbaca jelas pada mode gelap (*Dark Mode*).

### D. Penempatan Grup Bersama & Grup Kondisional Siswa/Guru (`3ef3b4e`, `73bc12b`)
- **Ekstraksi Grup Pintar:**
  - Menangani format grup skalar JSON (`"group": "KELAS XII TKR"`), array grup, objek XML `<group>`, maupun relasi `tce_usrgroups` pada `.sql`.
  - Merapikan spasi ganda (`"KELAS  XI TKJ 1"` $\rightarrow$ `KELAS XI TKJ 1`), membuang tanda kutip nyasar (`"MGMP TKR\""` $\rightarrow$ `MGMP TKR`), dan mengabaikan grup kosong (`{"@attributes":{"id":"18"}}`).
- **Berbagi State Tabel `groups` CBT-MF:**
  - Admin dapat memilih: *(1)* membuat & memakai otomatis grup asli dari TMF, *(2)* menggabungkan ke grup yang sudah ada, atau *(3)* membuat grup kelas baru langsung dari form migrasi. Semua grup baru dipastikan aktif (`is_active = 1`).
- **Pemisahan Level Akun & Grup Kondisional:**
  - `level 1–4` dipetakan menjadi **Siswa** (`role = siswa`).
  - `level 5–9` secara opsional dapat ikut dimigrasikan menjadi **Guru** (`role = guru`).
  - **Grup Kondisional:** Jika hanya Siswa yang dicentang, hanya grup kelas siswa (`KELAS ...`) yang dibuat. Jika saklar Guru ikut dicentang, grup `MGMP/MBMP` guru juga otomatis dibuat dan dihubungkan ke masing-masing guru.
  - Akun sistem/superadmin TMF (`level >= 10`, `admin`, `anonymous`, `livescore`) dilewati otomatis.

### E. Simulasi *Dry-Run*, Background Worker, & Pengamanan Aksi Destruktif
- Seluruh proses unggah (per potongan 1,5 MB) dan pemrosesan dijalankan asinkron melalui `ImportQueue` (`kind = tmf`) dan `ujian_php_import_worker` lengkap dengan laporan simulasi **Dry-Run** sebelum menulis ke database.
- **Penghapusan Tombol Purge Global (`24f01cc`):** Menghapus tombol hapus massal seluruh Bank Soal dari UI & route demi mencegah penghapusan tak sengaja di lingkungan produksi.

---

## 4. Generator Sandi Acak Terkontrol, Auto-Download `.xlsx`, & Reset Cepat 1-Klik (`5b56446`)

Solusi pengelolaan kata sandi peserta ujian dengan usaha minimal bagi Admin/Panitia namun tetap menjaga standar keamanan hash satu arah.

### A. Generator Kata Sandi CSPRNG Terkontrol (`PasswordGenerator.php`)
Tersedia baik saat **Migrasi TMF** maupun di halaman **Manajemen Pengguna (`/admin/users`)** dengan 3 variabel kontrol penuh + pratinjau langsung:
1. **Pola Karakter (`pw_pattern`):**
   - `letters_digits` — Huruf kapital diikuti angka mudah baca (contoh: `MLP633`), otomatis mengecualikan karakter mirip/membingungkan (`I`, `O`, `0`, `1`).
   - `alnum_easy` — Campuran huruf kapital & angka mudah baca (tanpa `0`, `O`, `1`, `I`).
   - `numeric_pin` — PIN angka `0–9`.
2. **Panjang Karakter Acak (`pw_length`):** Dapat diatur antara `6` s.d. `12` karakter.
3. **Awalan / Prefix Opsional (`pw_prefix`):** Maksimal 12 karakter aman (contoh: `SAS-` atau `UTS-` $\rightarrow$ menghasilkan `SAS-MLP633`).

*(Catatan: Untuk berkas TMF yang memiliki sandi kartu asli pada kolom `ssn` Base64, Admin juga tetap bisa memilih mode **Sandi asli Kartu Peserta TMF** agar kartu lama tetap berlaku).*

### B. Ekspor `.xlsx` Sementara Berikat Pemilik & Siap Cetak Kartu (`CredentialSheetExporter.php`)
- **Zero Plaintext in Database:** Kata sandi teks biasa **tidak pernah** disimpan di tabel MariaDB (`users.password` hanya menyimpan hash satu arah *Argon2id/Bcrypt*).
- **Owner-Bound `0600` Temporary Spool:** Daftar sandi yang baru dibuat disimpan sementara di ruang tunggu privat (`writable/imports/credential_exports/`) dengan izin berkas `0600`, hanya dapat diunduh oleh Admin pembuatnya, dan otomatis dibersihkan setelah **15 menit**.
- **Kompatibel 1:1 dengan Cetak Kartu Peserta (`/admin/users/print-cards`):**
  - Sel ditulis eksplisit sebagai `DataType::TYPE_STRING` sehingga angka `0` di depan NISN/PIN tidak terpotong oleh Excel.
  - Berkas `.xlsx` otomatis terunduh begitu proses selesai dan dapat langsung diunggah ke menu **Cetak Kartu Peserta**, yang kini juga menampilkan baris **`Kelas : <Nama Grup>`** pada kartu ujian tercetak (`print_cards_layout.php`).

### C. Reset Sandi Cepat 1-Klik & Generate Massal (`/admin/users`)
- **Tombol `🔑` Reset Sandi Cepat per Baris (`POST /admin/users/quick-reset-password/{id}`):**
  - Mereset sandi siswa/guru/proctor hanya dengan 1 klik (akun `admin` dilindungi `403`), langsung menampilkan sandi baru di modal dengan tombol **Salin Sandi**.
  - Otomatis membuka kunci akun (*failed login lockout* & *IP rate-limit* di Redis).
  - Menghormati **jeda aman 10 menit (`cred_grace_until`)** bagi siswa yang sedang aktif mengerjakan ujian agar jawaban tidak hilang.
- **Modal Generate Sandi Massal (`POST /admin/users/bulk-generate-passwords`):**
  - Mendukung cakupan **Per Grup / Kelas** (baik kelas Siswa maupun grup MGMP Guru), **Pengguna Terpilih di Tabel**, atau **Seluruh Akun Siswa Aktif**, dioptimasi dengan parameter *batch Argon2id OWASP* sehingga ratusan akun selesai dalam hitungan detik disertai unduhan `.xlsx` otomatis.

---

## 5. Kartu Ringkasan Real-Time pada Dashboard Admin (`73e5bef`)

Penambahan 3 kartu ringkasan utama pada bagian atas **Dashboard Admin (`/admin/dashboard`)** (`DashboardController.php` & `Views/admin/dashboard.php`):
1. **Bank Soal:** Menampilkan jumlah total butir soal aktif beserta rincian jumlah **Modul** dan **Subjek**.
2. **Ujian:** Menampilkan jumlah total jadwal ujian beserta rincian ujian **Aktif** dan **Draf**.
3. **Jumlah Siswa:** Menampilkan total akun siswa terdaftar beserta rincian siswa berstatus **Aktif**.

*(Terintegrasi dengan cache dashboard yang otomatis di-invalidasi saat terjadi impor soal/pengguna baru).*

---

## 6. Riwayat Commit pada Branch `v2.0.0`

| Commit | Ringkasan Perubahan |
| :--- | :--- |
| `26cbe68` | `feat(backup)`: Mikroservis Python backup/restore terisolasi & brankas Admin dengan Step-Up Auth |
| `111d591` | `fix(backup)`: Unggahan potongan `.cbtbak` via multipart `FormData` agar aman terhadap mutasi body CSRF CI4 |
| `c46c1fa` | `feat(v2.0.0)`: Bump versi aplikasi ke `2.0.0` & Wizard Migrasi TMF/TCExam (`.xml`, `.json`, `.sql` zero-exec) |
| `73e5bef` | `feat(dashboard)`: Kartu statistik *Bank Soal*, *Ujian*, dan *Jumlah Siswa* pada Dashboard Admin |
| `c0f6866` | `fix(tmf)`: Dekode berlapis entitas HTML (`&amp;quot;` $\rightarrow$ `"`) dengan aman & pembersihan warna teks hitam |
| `24f01cc` | `security(tmf)`: Penghapusan tombol & endpoint purge global Bank Soal demi keamanan data |
| `3ef3b4e` | `feat(tmf)`: Ekstraksi grup skalar JSON, pemilih grup bersama, hash sandi kartu TMF (`ssn`), & dedup lintas mode |
| `5b56446` | `feat(users,tmf)`: Generator sandi acak terkontrol, auto-download `.xlsx` siap cetak kartu, & reset cepat 1-klik |
| `73bc12b` | `feat(tmf)`: Impor kondisional grup `MGMP` guru ketika opsi migrasi akun Guru diaktifkan |

---

## 7. Cakupan Pengujian & Verifikasi

- **Unit Tests (`src/tests/Resilience/`):**
  - `BackupVaultUnitTest.php` — Validasi kriptografi token, tanda tangan HMAC, dan aturan keamanan brankas cadangan.
  - `TmfMigrationUnitTest.php` — Sanitasi XSS, dekode entitas bertingkat, ekstraksi marker TMF, pemetaan 5 tipe soal, deduplikasi lintas mode, ekstraksi grup skalar JSON, hash sandi kartu `ssn`, dan parser tuple `.sql`.
  - `PasswordGeneratorUnitTest.php` — Pembatasan panjang & sanitasi prefix, ketiadaan karakter ambigu (`I/O/0/1`), isolasi kepemilikan berkas `.xlsx` (`0600`), serta pelestarian angka nol di depan (*leading zeros*).
- **End-to-End (E2E) Runtime Verification:**
  - Pengujian penuh *Backup $\rightarrow$ Reinstall $\rightarrow$ Restore* pada lingkungan Docker aktif.
  - Pengujian HTTP + Worker untuk impor soal TMF (`1.408` soal pada `35` modul/subjek), grup kondisional (`477` siswa pada `17` kelas + `29` guru pada `17` grup MGMP), unduhan `.xlsx` otomatis, *Quick Reset* 1-klik, dan uji cetak kartu langsung di `/admin/users/print-cards`.
