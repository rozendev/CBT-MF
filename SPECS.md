# Violation dan ban ujian — disetujui 2026-11-04

- Tujuan: peringatan di bawah batas tidak mengeluarkan siswa; satu kejadian tidak melipatgandakan strike; alert ban sesuai status akun yang tersimpan.
- Branch: `fix/exam-violation-flow`, dari `origin/main` (`85ce9de`). Berkas alur ujian identik dengan checkout awal `d41d85b`. Seluruh investigasi lanjutan, implementasi, dan pengujian dilakukan lokal; user melakukan rollout/uji staging. Railway dan konfigurasi Cloudflare di luar cakupan.
- Bukti lokal Node: `take.php` mengunci/redirect pada respons `success + suspend` strike 1/3; `exam-app.js` mengirim tiga laporan dari burst visibility/blur/fullscreen sebelum respons pertama.
- Bukti lokal Node kedua mode: monitor integritas melaporkan `fullscreen_exit_no_event` setelah 20 detik suspend, meskipun event fullscreen sudah tercatat.
- Bukti lokal PHP + MariaDB sementara: keluar tab/fullscreen dalam 30 detik pertama diubah menjadi `modified_browser` lalu langsung ban; cabang ini mendahului sakelar anticheat. Nilai strike `999` juga melebihi `TINYINT UNSIGNED` (lokal menyimpan 255).
- Bukti lokal PHP + MariaDB sementara: transaksi ban gagal/rollback tetap menerbitkan event `ban` dan sentinel Redis `BANNED`, padahal akun aktif dan strike lama. Simulasi kolom migrasi auth hilang menghasilkan keadaan yang sama. `SessionTakeover` mengizinkan sentinel ditimpa setelah cek akun aktif. Kegagalan SQL/migrasi di staging belum dibuktikan.
- Kebijakan disetujui: seluruh sinyal browser, termasuk heuristik integritas, mengikuti counter server. Hapus eskalasi ban berdasarkan umur attempt 30 detik. Anticheat nonaktif menghasilkan `none`, kecuali opsi per-ujian auto-submit aktif. Bypass admin dipertahankan.
- Opsi eksplisit `anti_cheat_force_logout` tetap mengunci pada pelanggaran pertama; `auto_submit_on_cheat` tetap mengumpulkan/menilai tanpa menonaktifkan akun dan diprioritaskan sebelum counter/force-logout.
- Kedua frontend menyatukan burst event dengan debounce 2 detik dan guard request berjalan/suspend/terminal. Laporan cheat tidak diretry otomatis setelah timeout/5xx karena belum idempoten. Kegagalan jaringan ditampilkan sebagai kegagalan pelaporan, tanpa klaim akun diban.
- Handler normal/static mengikuti `action`: `none` lanjut, `suspend` tampilkan timer lalu lanjut, `auto_submitted` menuju hasil, `lock` tampilkan penjelasan lalu logout. Status `success` saja tidak boleh mengunci.
- Monitor integritas berhenti saat report/suspend/terminal dan tidak menyimpulkan event ditekan hanya karena timestamp event lama. Fokus/fullscreen yang keluar secara normal tetap satu insiden biasa.
- `ExamService` memperbarui counter/status/akun secara konsisten dalam transaksi, memeriksa hasil write dan commit. Gagal menyimpan menghasilkan error; jangan mengirim ban, menulis sentinel, mencabut token, menghancurkan sesi, atau mencatat sukses sebelum commit. Strike memakai hitungan riil dalam rentang skema, tanpa sentinel 999.
- Ban yang sukses menyimpan `is_active=0`, menaikkan `auth_version`, mengunci attempt, menginvalidasi cache, lalu mengirim notifikasi. Login akun tersebut wajib ditolak; akun aktif tidak diblokir hanya karena sentinel lama yang tidak sesuai database.
- Dampak yang ditelusuri: `Student/ExamController::reportCheat` dan `Api/ExamApiController::reportCheat` memanggil `ExamService::handleCheat`; dipakai web normal, static, dan bundle kiosk. State bersama: `users`, `test_attempts`, cache attempt/auth, token login/WS, session, kanal Redis `exam_events`. Regresi mencakup autosave/resume, polling/WS, auto-submit, admin bypass, dan ban manual `ProctorAction`.
- Uji wajib: peringatan 1/3 tanpa redirect; satu burst menjadi satu strike; suspend selesai tanpa laporan integritas palsu; pelanggaran awal; anticheat mati; force logout/auto-submit; batas final menolak login; rollback/kolom auth hilang tanpa ghost ban; event terpisah tetap dihitung. Jalankan Node dan runtime PHP/MariaDB lokal, lalu regresi realtime/auth yang relevan.
- Trade-off: mengurangi ban palsu berarti heuristik browser tidak lagi cukup untuk ban instan; debounce bisa menggabungkan kejadian berjarak kurang dari 2 detik; meniadakan retry otomatis mengurangi laporan ganda tetapi sebagian laporan saat jaringan putus perlu ditangani pengawas. Validasi perangkat/browser nyata serta keadaan data staging tetap diperlukan dari user; reproduksi dengan Redis tiruan belum membuktikan integrasi daemon nyata.

- Batas tambahan dari user: jangan patch HTML ujian hasil generate atau artifact bundle. Setelah pull, user meregenerasi halaman static; bila memakai Android, rebuild UI bundle dari source baru.
- Validasi lokal implementasi: Node 123 tes lulus; suite PHPUnit utama 262 tes / 927 assertion lulus; runtime PHP/MariaDB sementara 60 pemeriksaan lulus, termasuk login ditolak setelah ban commit dan kedua endpoint mengembalikan HTTP 503 saat write gagal. Harness Redis tiruan; daemon/perangkat nyata dan staging belum diuji.
- Perintah regresi khusus: `node src/tests/Resilience/exam-cheat-flow.test.cjs`; dalam container PHP: `php tests/Exam/cheat-flow.integration.php`. Migrasi auth yang sudah ada tetap prasyarat rollout; perbaikan ini tidak menambahkan migrasi baru.
- Review akhir: regresi BFCache diperbaiki dengan memisahkan pause `pagehide` dari terminal stop; tes kedua mode aktif dan sedang suspend gagal sebelum perbaikan lalu lulus. Tes login diperkuat dengan hash/password fixture yang cocok dan pesan akun nonaktif agar 401 karena validasi form/password salah tidak meloloskan tes.
- Batas review: `ProctorAction::lockAccount` manual belum diubah; kegagalan transaksi pada jalur lama itu masih dapat menerbitkan notifikasi keliru dan perlu tindak lanjut terpisah. Suspend tetap ditegakkan klien; idempotency server, outbox DB/Redis, dan cache race lama di luar cakupan yang disetujui, sehingga tidak ada jaminan pengiriman tepat sekali saat kegagalan infrastruktur.

# Import dan editor soal — diminta langsung

- Ukuran font 12–48 px pada import (teks pertanyaan/opsi PG) dan editor pertanyaan/penjelasan, disimpan sebagai style tanpa heading.
- Import mempertahankan teks Arab/harakat, mengenali angka Arab/Persia dan opsi Arab, serta menghindari escape ganda tanda baca. Kunci isian/pasangan disimpan sebagai teks biasa.
- Validasi hanya sintaksis dan perilaku import; pengujian editor dilakukan user. Railway di luar cakupan.
- Trade-off: ukuran import berlaku seragam, bukan menyalin ukuran tiap run Word; data lama tidak diubah massal. Tidak ada migrasi skema/auth/cache.
- Jalur terdampak: form import → WordImportController → antrean → WordImporter → extractor/parser/validator → questions/answers; preview dan form edit mengikuti kontrak HTML PG versus teks biasa isian/pasangan.
- Validasi lokal: 18 cek import DOCX → importer worker → database Docker lulus dengan rollback, serta pemeriksaan sintaksis PHP/JS. Interaksi editor dan tampilan browser belum diuji.

# Redesign aplikasi kios Android — implementasi langsung diminta 2026-11-08

- Branch: `feat/kiosk-visual-redesign`, dari `main` (`ed9878d`). User meminta implementasi tanpa approval spec tambahan dan GPT-6.1 Sol sebagai agen penulis kode.
- Cakupan utama (ditegaskan user): UI aplikasi dikirim melalui bundle. Redesign sumber `Views/bundle` untuk login, dashboard, persiapan/ujian, hasil, dan review; CSS khusus bundle serta packaging asetnya. Tampilan native `cbt-kiosk-app` menjadi pendukung: persiapan/alamat server, alat pengawas, status, toolbar ujian, dialog, dan overlay. Jangan mengedit artefak bundle generated secara manual; Railway di luar cakupan.
- Desain: petroleum `#123F46`, latar `#EDF3F4`, putih `#FFFFFF`, tinta `#17313B`, mint `#DDF3EF`; judul serif lokal, isi sans-serif sistem, semua aset lokal/offline. Identitas aplikasi/branding custom tetap digunakan.
- Tata letak kiri rata; identitas dan pengantar → formulir server/tombol mulai → alat pengawas. Ponsel bertumpuk, layar lebar dua kolom; scroll untuk layar pendek/font besar, target sentuh minimal 48 dp, fokus terlihat.
- Pertahankan kontrak ID/tipe view, validasi URL, izin/launcher/DND, import/update bundle, tes bunyi, reload, password/kode keluar offline, pemblokiran sesi, dan WebView/CommsBridge. Jangan mengubah kebijakan penguncian atau laporan pelanggaran.
- Dampak: `MainActivity` → `NativeKioskPresentation` mengatur layout/inset; `KioskOverlay.show` menginflasi overlay; builder Android mengganti nama/alias ikon. `BuildUiBundle` → `UiBundleBuilder` merender lima template, menyalin aset dan menyusun ZIP/manifest yang diverifikasi `UiBundleManager`. Bundle memakai API login/daftar ujian/init/soal/simpan/hasil, `exam-app.js`, Alpine, polling, dan CommsBridge. CSS baru dibatasi bundle; state auth/session/prefs/cache/DB dan kontrak backend tetap.
- Validasi: build resource/Kotlin/APK, regresi unit Android dan render layout; build bundle di output sementara, cek manifest/hash/anggaran ZIP, browser test lima halaman dengan API fixture dan regresi alur ujian yang relevan. Pemeriksaan sintaksis saja tidak membuktikan perilaku runtime; API fixture tidak membuktikan backend/perangkat nyata.
- Trade-off: aset/font native menjaga penggunaan offline dan ukuran APK, tetapi rendering font mengikuti perangkat; toolbar tetap ringkas agar ruang soal luas. Android/OEM nyata tetap perlu validasi bila emulator/perangkat tidak tersedia.
- Packaging: `kiosk-bundle.css` dan `activity-polling.js` masuk ZIP/manifest; bridge dimuat dari aset bundle lokal, bukan server. Perubahan CSS mengganti versi URL aset. Konfigurasi awal bundle mencegah error listener fullscreen sebelum init selesai; indikator simpan tanpa animasi menghindari rejection transisi Alpine yang dibatalkan.
- Hasil lokal: 65 tes Android lulus (9 baru), APK debug dan release unsigned berhasil; 117 tes Node Resilience lulus; 30 tes builder Android selesai (29 lulus, 1 skip). Browser Chromium: 14 skenario lulus pada lebar 320/390/1280, termasuk lima jenis soal, timer, autosave, offline/reconnect, hasil/review, exit ditolak, ejected, dan finish diblokir saat simpan gagal. Render native memakai Robolectric; WebView asli tidak dirender oleh tes JVM.
- Build fixture menjalankan builder/template PHP asli dengan settings/API/bridge tiruan, memverifikasi 13 berkas ZIP + hash/version, aset shell lokal, dan batas 300 KB (fixture tanpa logo: 95.327 byte). Tidak menguji login/backend produksi, kebijakan perangkat Android/OEM, atau staging. Perintah browser: `node src/tests/Kiosk/bundle-ui.browser.cjs` dengan Playwright/Chromium tersedia; `PLAYWRIGHT_MODULE`/`CHROMIUM_PATH` dapat menentukan lokasi instalasi.
- Rollout: setelah merge, `sudo bash scripts/cbt.sh bundle build`, lalu Perbarui tampilan/Update UI di aplikasi. UI bundle dapat dipakai APK lama; perubahan layar native memerlukan rebuild/pasang APK. Artefak generated dan layanan produksi tidak diubah dalam pekerjaan ini.

---

# Hardening AUTH, DATABASE, & Redis — disetujui 2026-11-14

Keputusan user: patch seluruh temuan disetujui **AUTH (A1–A8)**, **DATABASE (D2–D4)**, dan **Redis (R1–R4)** pada satu feature branch dari `main` (`feat/hardening-auth-db-redis`); `demo/` dan konfigurasi Railway (`Dockerfile.railway`, `railway.json`, `RAILWAY.md`, `docker/railway/`) di luar cakupan dan tidak disentuh.
Keputusan opsi trade-off (disetujui 2026-11-14):
- **A7 (`KIOSK_APP_SECRET`) — Opsi 1**: siapkan `BuildConfig.KIOSK_APP_SECRET` + kirim `app_secret` di `cbt-kiosk-app` serta provisioning di `scripts/cbt.sh`, tetapi biarkan `KIOSK_APP_SECRET=` kosong secara default pada upgrade eksisting agar APK lama tidak langsung ditolak HTTP 403 di `/api/kiosk/verify-exit` sebelum APK baru didistribusikan.
- **A8 (Scope role `guru`) — Opsi 1**: isolasi ketat milik `user_id` sendiri pada `modules`, `subjects`, `questions`, `tests`, `results`, `reports`, `item analysis`, dan `/proctor`.

## 1. Spesifikasi Perubahan Teknis

### AUTH (A1–A8)
- **A1 — Otorisasi & Gerbang Ujian Terpadu (`ExamService`, `ExamController`, `ExamApiController`)**:
  - Tambahkan helper/gate terpusat (di `ExamService`) untuk memvalidasi: `is_enabled = 1`, jendela waktu (`begin_time`/`end_time`, dengan mempertimbangkan grace per-attempt jika relevan pada resume/finish), keanggotaan grup (`test_groups` + `user_groups` atau penugasan grup ujian), serta kecocokan `ip_range` (ketika disetel dan bukan `'*'`, mendukung IP tunggal, CIDR, dan wildcard).
  - Terapkan gate ini pada `ExamService::generateAttempt()`, seluruh aksi siswa web di `Student\ExamController` (`prepare`, `start`, `take`, `saveAnswer`, `finish`, `autoSync`, `checkCurrentScore`), serta `Api\ExamApiController` (`init`, `start`, `autosave`, `finish`, `autoSync`, `ping`).
- **A2 — Penghapusan Data Soal dari HTML Statis Publik (`StaticExamController`, `static_exam_template.php`, `ExamApiController`, `nginx/default.conf`, `exam-app.js`)**:
  - Hapus penyematan `$questionsData` dan `$answersData` dari `src/app/Views/admin/static/static_exam_template.php` agar berkas HTML hasil `StaticExamController::generate()` hanya berisi shell UI & metadata non-sensitif (`questionsData: []`, `answersData: {}`).
  - Mode statis web (`exam-app.js` / `static_exam_template.php`) memuat soal dan opsi jawaban secara dinamis melalui endpoint terautentikasi `POST /api/exam/init` (didukung cache Redis pada server agar beban query DB saat ujian serentak tetap rendah).
  - Tutup akses langsung Nginx tanpa autentikasi pada `^~ /static/` (arah ke CI4 controller/filter `auth` via `X-Accel-Redirect` ke location Nginx `internal;` atau handler terautentikasi, dengan cek grup/attempt/window untuk role `siswa`) sambil mempertahankan URL `static/{Y-m-d_H-i}/{slug}.html` agar `ExamStatusController` & `ExamStatusTest` tidak rusak.
  - Jangan kirim `static_page_path` di `ExamApiController::init()` bagi user yang tidak berhak/di luar jadwal atau ujian tidak aktif. Sertakan pembersihan/regenerasi file `public/static/*.html` lama pada panduan rollout.
- **A3 — Penutupan Bypass Gerbang Kiosk (`ExamApiController`)**:
  - Pada `ExamApiController::autosave()`, pindahkan/ulang pengecekan `$this->passesKioskGate((int) $attempt->id, (int) $userId, 'exam/autosave')` **setelah** `$attempt` ditemukan dari `$log->test_attempt_id` atau `attempt_id` (menutup bypass saat `attempt_id` dihilangkan/`0`).
  - Pada `ExamApiController::start()`, wajibkan verifikasi konteks kiosk (`KioskPresence::isRequired($test)` -> validasi heartbeat `kiosk_live` / binding login perangkat / Origin kiosk + tolak permintaan browser reguler) sebelum memanggil `ExamService::generateAttempt()`. Selaraskan `bundle/exam.php` bila diperlukan header/parameter tambahan tanpa memutus kompatibilitas APK lama setelah `bundle build` + Update UI.
- **A4 — Resolusi IP Klien di Balik Cloudflare Tunnel (`IntruderReportController`, dokumentasi firewall host)**:
  - Ubah `IntruderReportController::detectIp()` (yang juga memproteksi kuota Redis `withinPhotoQuota()`) agar memakai `$this->request->getIPAddress()` sesuai `Config\App::$proxyIPs` daripada membaca `CF-Connecting-IP`/`X-Forwarded-For` mentah secara langsung.
  - Dokumentasikan prasyarat firewall host (tutup port langsung `8080` dari publik agar trafik hanya lewat Cloudflare Tunnel / reverse proxy tepercaya).
- **A5 — Throttle Login Per-`(IP, username)` & Penghapusan Global Reset (`AuthController`, `LoginThrottle`, `LoginRateLimitFilter`)**:
  - Hapus pemanggilan `LoginThrottle::clearForIp()` global dari `AuthController::attemptLogin()` pada login sukses.
  - Pertahankan pembatas global per-IP (`LoginThrottle::key($ip)` / `login_attempts_ip:{$ip}` dengan ambang yang toleran terhadap CGNAT) untuk menahan credential stuffing lintas akun, serta tambahkan penghitung kegagalan per-`(IP, username)` yang **hanya di-reset** untuk pasangan `(IP, username)` yang berhasil login. Pertahankan kontrak publik `LoginThrottle` (`key()`, `hit()`, `activeBlocks()`, `clearAll()`) & CLI `auth:unblock`.
- **A6 — Reset Counter `login_attempts` Kedaluwarsa & Penyeragaman Pesan Error Login (`AuthController`, `UserModel`)**:
  - Ketika percobaan login gagal terjadi setelah `locked_until` sudah lewat (`expired`), reset kolom `login_attempts` menjadi `1` (bukan terus bertambah dari riwayat lama hingga langsung terkunci kembali pada percobaan berikutnya).
  - Seragamkan respons error login di `AuthController::attemptLogin()` (password salah / akun nonaktif / akun terkunci mengembalikan pesan generik yang tidak membocorkan eksistensi username, status aktif, atau sisa waktu kunci kepada klien).
- **A7 — Proteksi Brute-Force `verify-exit`, Penghapusan Fallback `'123456'`, & Sinkronisasi `KIOSK_APP_SECRET` (`KioskController`, `KioskSettingsController`, `SettingController`, `views/admin/kiosk/index.php`, `cbt.sh`, opsional `cbt-kiosk-app`)**:
  - Terapkan rate limit **dua lapis** pada `/api/kiosk/verify-exit`: limit ketat per-`device_id` ditambah limit sekunder per-`IP` (menggantikan skema tunggal `device_id OR ip` yang mudah dirotasi).
  - Hapus nilai fallback/default `'123456'` di `KioskController::config()`, `KioskController::verifyExit()`, `KioskSettingsController::index()`, `SettingController::resetSettings()`, dan view `admin/kiosk/index.php`; `verifyExit()` wajib fail-closed (menolak bila `kiosk_exit_password` belum disetel/kosong) dan panel admin mewajibkan pengaturan sandi eksplisit non-default.
  - Sinkronisasi `KIOSK_APP_SECRET`: tambahkan dukungan `BuildConfig.KIOSK_APP_SECRET` & pengiriman field `app_secret` di `cbt-kiosk-app` (`app/build.gradle.kts`, `MainActivity.kt`) serta provisioning di `scripts/cbt.sh`. **Catatan rollout wajib**: selama APK lama tanpa `app_secret` masih beredar di lapangan, `KIOSK_APP_SECRET` server hanya boleh diaktifkan setelah rebuild & distribusi APK baru (lihat Trade-off A7).
- **A8 — Isolasi Kepemilikan Role `guru` (`TestController`, `StaticExamController`, `ModuleController`, `SubjectController`, `QuestionController`, `WordImportController`, `ResultController`, `ItemAnalysisController`, `ReportController`, `Admin\DashboardController`, `NotificationController`, `Proctor\DashboardController`, `Proctor\LiveController`)**:
  - Role `admin` tetap memiliki akses penuh; role `guru` dibatasi pada resource miliknya (`user_id = session('user_id')`):
    - **Tests & Static Exam**: `TestController` dan `StaticExamController` memvalidasi `tests.user_id === session('user_id')` pada index, create/store (hanya memilih `subjects` milik sendiri), edit, update, delete, `extendTime`, `resetAttempts`, `config`, `updateGroups`, `addSubjectSet`, `deleteSubjectSet`, `generate`, `delete`.
    - **Modules, Subjects, Questions, Word Import**: `ModuleController` (`modules.user_id`), `SubjectController` (`subjects.user_id`), `QuestionController` (`subjects.user_id` via join/lookup `subject_id`), dan `WordImportController` (`process` target `subject_id`) menolak akses lintas pemilik (`403`/redirect).
    - **Results, Analysis, Reports, Notifications, Proctor**: `ResultController` (`index`, `view`, `detail`, `updateManualScore`, `deleteAttempt`, `grade*`), `ItemAnalysisController`, `ReportController` (`exportTestReport`/`exportTestDetailReport` cek kepemilikan tes; `exportStudentReport`/`exportGroupReport` memfilter join `tests.user_id` milik guru), `Admin\DashboardController` & `NotificationController` (filter ke tes milik guru), serta `Proctor\DashboardController` & `Proctor\LiveController` (filter ujian & monitoring/lapor ke `tests.user_id = session('user_id')` — lihat opsi trade-off penugasan pengawas).

### DATABASE (D2–D4)
- **D2 (A9) — Penanganan Race Condition `user_test_attempt_unique` (`ExamService`)**:
  - Tabel `test_attempts` sudah memiliki `UNIQUE INDEX user_test_attempt_unique (user_id, test_id, attempt_number)`. Tangani race condition saat dua request start/init paralel mencoba `INSERT` `attempt_number` sama (SQL `1062` / Duplicate entry) dengan menangkap duplikat key secara deterministik, membersihkan status transaksi bila gagal insert, lalu me-load & mengembalikan attempt aktif yang sudah tercipta (atau retry nomor berikutnya khusus ujian repeatable bila perlu) alih-alih melempar HTTP 500.
- **D3 (A10) — Pemisahan Password Root & Aplikasi MariaDB (`scripts/cbt.sh`)**:
  - Pada `run_install` di `scripts/cbt.sh`, hasilkan password acak yang **berbeda** untuk `MYSQL_ROOT_PASSWORD` dan `DB_PASSWORD`, serta pastikan user DB aplikasi mendapat hak akses hanya ke skema aplikasi dengan `DB_PASSWORD` tersendiri (tanpa mengubah `.env` instalasi lama saat upgrade otomatis).
- **D4 (A11) — Guard Overflow `TINYINT UNSIGNED` & Validasi Duplikat User (`UserModel`, `UserController`, `StudentImporter`)**:
  - Batasi kenaikan `login_attempts` pada `UserModel::incrementLoginAttempts()` menggunakan `LEAST(255, COALESCE(login_attempts, 0) + 1)` agar tidak memicu SQL error `Out of range value` saat melewati `255`.
  - Hapus `->skipValidation(true)` pada `UserController::store()`/`update()` dan tambahkan aturan keunikan untuk field nullable/unik (`active_username`, `active_email`, `active_registration_number`, `active_ssn`) + tangani bentrok duplikat dengan pesan validasi field (422/redirect back with errors) agar tidak muncul unhandled SQL `1062`. Pastikan perilaku `StudentImporter` selaras.

### REDIS (R1–R4)
- **R1 — Isolasi Cache ke Redis DB `1` & Penghapusan `FLUSHDB` (`Config\Cache`, `SettingController`, `.env` / `cbt.sh`)**:
  - Update `Config\Cache::__construct()` agar membaca `cache.redis.database` / `CACHE_REDIS_DB` (default DB `1`) dan prefix cache tersendiri (mis. `cbt_cache:`), sehingga cache CI4 (`setting_*`, `student_dashboard_tests_*`, `active_attempt_*`, `attempt_*`, `kiosk_offline_envelope_*`, rate-limit fallback) terpisah dari state/sesi/jawaban aktif di DB `0`.
  - Hapus pemanggilan `$redis->flushDB()` di `SettingController::clearCache()`, sisakan `service('cache')->clean()` yang hanya mengosongkan DB `1`.
  - Lindungi kunci aktif `exam_answers:{attemptId}` agar tidak rawan ter-evict kebijakan `volatile-lru` di tengah ujian (hindari TTL pendek pada jawaban aktif sebelum ujian selesai/dihapus, tetap hapus bersih pada finish/delete/reset).
- **R2 — WebSocket Auth Fail-Closed, Penyelarasan TTL, & Validasi Berkala Proctor (`SessionInvalidation`, `WebSocketToken`, `WebSocketServerHandler`, `ExamService`, `Tests`)**:
  - Ubah `SessionInvalidation::STATE_TTL_SECONDS` dari `7200` ke minimal `14400` (setara `WebSocketToken::TTL_SECONDS`) agar cache `user_auth_state:*` tidak kedaluwarsa lebih dulu dari token WS.
  - Ubah `WebSocketToken::isTokenAllowedByAuthState()` agar **fail-closed** bila `$authState === null` (miss di Redis = tolak koneksi). Pastikan `WebSocketToken::issueStudentToken()` & `issueProctorToken()` menyegarkan/menjamin adanya `user_auth_state:{userId}` di Redis saat menerbitkan token; perbarui fixture test (`WebSocketTokenTest`, `WebSocketServerHandlerTest`) agar mengisi `user_auth_state:*` dan menambahkan test penolakan saat state absen.
  - Di `WebSocketServerHandler::pruneStaleConnections()` / timer validasi periodik, periksa juga koneksi `proctor` (validasi eksistensi `ws_proctor_token:{token}` dan status `user_auth_state:{userId}`), serta tutup koneksi proctor bila akun dinonaktifkan atau `auth_version` naik.
  - Ubah `ExamService::notifyCheatBan()` agar memanggil `WebSocketToken::revokeAllForUser((int) $userId, $redis, false)` untuk mencabut seluruh token WS aktif pengguna terkait.
- **R3 — Rate Limit & Micro-Cache Endpoint PHP Standalone + Ganti `KEYS` (`kiosk-heartbeat.php`, `maintenance-check.php`, `SettingController`)**:
  - `src/public/kiosk-heartbeat.php`: tambahkan rate limit per `(IP, device_id)` di Redis, cache hasil lookup positif/negatif `kiosk_device_ban` di Redis agar DB tidak dihantam heartbeat tak ter-cache, lakukan validasi konteks user/sesi/attempt yang sah sebelum menulis `kiosk_live:{testId}:{userId}`, dan pastikan setiap penulisan `kiosk_live:{testId}:{userId}` diikuti `EXPIRE` yang konsisten dengan `KioskPrune`.
  - `src/public/maintenance-check.php`: tambahkan micro-cache singkat (mis. Redis/file/APCu 1–2 detik) untuk status konektivitas/maintenance MariaDB + rate limit ringan agar probe berulang tidak membanjiri DB.
  - `SettingController::getSystemInfo()`: ganti `$redis->keys('ci_session:*')` dengan `SCAN` terbatas iterasi (`COUNT 100`) agar loop event Redis tidak terblokir.
- **R4 — Kredensial Redis Default, Penghapusan Password CLI, Backup `LASTSAVE`, & Durabilitas Antrean/Lock (`scripts/cbt.sh`, `docker-compose.yml`, `KioskEventQueue`, `SyncController`)**:
  - `scripts/cbt.sh` (`run_install`): wajib hasilkan `REDIS_PASSWORD` acak otomatis untuk instalasi baru. Ganti seluruh pemanggilan `redis-cli -a "$REDIS_PASSWORD"` di `scripts/cbt.sh` dan healthcheck `docker-compose.yml` agar melewatkan password via variabel lingkungan `REDISCLI_AUTH` bukan argumen CLI (menghindari kebocoran di `ps`).
  - Pada rutinitas backup Redis di `scripts/cbt.sh`, baca `LASTSAVE` sebelum `BGSAVE` lalu polling hingga timestamp berubah (dengan batas timeout tertentu) sebelum menyalin berkas RDB.
  - `KioskEventQueue::drainToDatabase()`: ganti pola `lPop` sebelum `insertBatch` dengan baca batch (`LRANGE`) + hapus terukur (`LTRIM` hanya jika `insertBatch()` sukses) disertai lock drain agar event kiosk tidak hilang diam-diam saat MariaDB sempat gagal.
  - `SyncController::keepAlive()`: ganti `SETNX/DEL sync_lock` tanpa token menjadi lock dengan ownership token acak (`SET sync_lock <token> NX EX 10`) dan pelepasan via Lua compare-and-delete agar timeout tidak menghapus lock milik request lain.

## 2. Analisis Dampak Lintas Fitur
- **State Bersama & Dependensi**:
  - `Config\Cache` (DB `1` + prefix baru) memengaruhi semua pemanggil `service('cache')`: `SettingModel`, `TestModel::findCached`, `TestAttemptModel`, `KioskController::config`/`verifyExit`, `ApiRateLimitFilter`, `LoginThrottle` fallback. Tidak mengganggu `Config\Session` (`ci_session:*`), `WebSocketToken`, `UserAuthState`, `StudentIdleSession`, atau `exam_answers:*` yang tetap berada di DB `0`.
  - Penghapusan JSON soal dari `public/static/*.html` memengaruhi alur web mode statis (`StaticExamController`, `static_exam_template.php`, `exam-app.js`, `ExamController`, `ExamApiController`, `ExamStatusController`) dan memerlukan penyesuaian `nginx/default.conf` agar `/static/...` tidak dilayani mentah tanpa cek sesi.
  - Pembatasan `guru` memengaruhi dashboard admin, bank soal, pembuatan ujian, hasil, analisis butir, laporan ekspor, dan halaman proctor; tidak mengubah hak akses `admin` maupun alur ujian `siswa`.
  - Perubahan `isTokenAllowedByAuthState(null)` memengaruhi `WebSocketServerHandler` handshake dan test unit existing (`WebSocketTokenTest`, `WebSocketServerHandlerTest`).
  - Integrasi `KIOSK_APP_SECRET` menyentuh sisi server (`KioskController::verifyExit`, `scripts/cbt.sh`) dan klien native (`cbt-kiosk-app`).

## 3. Trade-off & Batasan Keamanan (Batas Validasi)
- Tidak ada kontrol yang menjadikan sistem aman 100% secara mutlak; setiap lapisan memiliki batasan operasional:
  - **A2 (Static Exam)**: Menghilangkan kebocoran soal pra-ujian/tanpa login dari file statis, dengan trade-off mode statis tetap bergantung pada PHP-FPM/Redis (`/api/exam/init`) saat pemuatan awal soal (bukan HTML murni tanpa backend). Berkas HTML lama di `public/static/` wajib diregenerasi/dibersihkan setelah merge.
  - **A3 (`exam/start`)**: Memaksa alur kiosk sebelum membuat attempt mencegah eksekusi langsung dari browser umum, dengan trade-off klien APK lama harus melakukan `Update UI` dari bundle terbaru agar mengirim konteks kiosk yang sesuai.
  - **A4 (Proxy IP)**: Kepercayaan `X-Forwarded-For` / `CF-Connecting-IP` via `getIPAddress()` hanya berlaku sepanjang port `8080` host tertutup oleh firewall dari akses internet langsung di luar Cloudflared/Nginx.
  - **A5–A6 (Throttle & Error Login)**: Throttle per-`(IP, username)` menurunkan risiko satu pengguna CGNAT me-reset kuota penyerang maupun sebaliknya, namun pesan error login generik mengurangi detail umpan balik UX bagi akun yang sedang terkunci atau nonaktif.
  - **A7 (`KIOSK_APP_SECRET`)**: Nilai rahasia di dalam APK Android tetap dapat diekstraksi lewat reverse-engineering biner, sehingga berfungsi sebagai friksi berlapis (bukan jaminan keaslian klien secara kriptografis). **Opsi rollout penting**: agar APK lama yang sudah terpasang di siswa tidak langsung ditolak (HTTP 403) pada `/api/kiosk/verify-exit`, apakah `KIOSK_APP_SECRET` dibuat **auto-generate saat `run_install` baru** (sekaligus dikompilasi ke APK rilis) atau **tetap opsional pada `.env` eksisting** sampai administrator mengganti APK? Pada draf ini: fitur kodenya disiapkan di APK & `cbt.sh`, dengan aktivasi `.env` non-kosong dikaitkan ke rebuild APK.
  - **A8 (Scope Role `guru`)**: Isolasi ketat mencegah akses silang antar guru, dengan trade-off dua alur kerja sekolah yang perlu dikonfirmasi: (a) guru **tidak dapat** mengambil soal/mapel buatan admin secara langsung jika kepemilikan ketat diberlakukan pada `modules`/`subjects`/`questions`; dan (b) guru yang hanya ditugaskan mengawas ujian milik guru lain di `/proctor` tidak akan melihat ujian tersebut jika `Proctor\*` difilter `tests.user_id`. (Default draf ini menerapkan isolasi pemilik pada manajemen bank soal, ujian, nilai, laporan, dan `/proctor`; siap dilonggarkan hanya untuk baca-saja/proktor bila disetujui).
  - **R1–R4 (Redis)**: DB `0` dan DB `1` tetap berbagi batas memori proses tunggal (`2gb`, `volatile-lru`); apabila cache DB `1` membesar hingga mendekati batas memori, kunci dengan TTL masih bisa ter-evict lebih cepat dan `kiosk-heartbeat` rate limit ber-NAT ketat berpotensi menahan perangkat di satu IP sekolah jika threshold terlalu rendah (diatasi dengan kombinasi IP + `device_id`).
  - **Batas Validasi**: Implementasi nantinya wajib diverifikasi memakai runtime test PHPUnit (unit & integrasi DB/Redis), Node Resilience (`node --test`), lint shell (`bash -n`), dan Gradle test Android bila APK berubah — pemeriksaan sintaks `php -l` semata tidak pernah cukup untuk membuktikan kebenaran logika maupun perilaku runtime.

## 4. Rencana Pengujian & Rollout Wajib
- Buat satu branch fitur dari `main` setelah spesifikasi ini disetujui, implementasikan perubahan, lalu verifikasi:
  - Test baru/diperbarui untuk A1–A8, D2–D4, dan R1–R4.
  - Seluruh suite relevan di `src/tests/` (PHPUnit Exam, Realtime, RealtimeIntegration, Throttling, Resilience, Analytics, Import, WordImport) + Node Resilience `src/tests/Resilience/*.test.cjs` + `./gradlew testDebugUnitTest` (bila Android berubah) + `bash -n scripts/cbt.sh`.
- Buka PR ke `main` dan tunggu approval/merge dari user.
- **Pasca-merge (operasi server)**: jalankan migrasi bila ada, bersihkan/regenerasi `public/static/*.html` lama, jalankan `sudo bash scripts/cbt.sh bundle build`, restart container PHP/WS/Redis/Nginx bila konfigurasi `.env`/Nginx berubah, dan rebuild/distribusikan APK bila `KIOSK_APP_SECRET` diaktifkan.



---

# Consent Fullscreen Web & Flagging Perangkat iPhone — disetujui 2026-11-14

Keputusan kebijakan user (2026-11-14):
- Tidak membuat codebase aplikasi iOS native baru dan tidak memblokir siswa pengguna iPhone; terima ketidak-konsistenan state fullscreen client dengan tetap memakai consent fullscreen dan meng-offload verifikasi konsistensinya ke pengawas.
- **Opsi disetujui via klarifikasi**:
  1. **iPhone pada `require_kiosk = 1`**: izinkan browser iPhone/iOS sebagai pengecualian ber-flag mencolok (`iPhone (Non-Kiosk)`) di Live Proctor + audit log agar siswa iPhone tetap bisa ujian tanpa APK iOS; batasan UA-spoofing dimitigasi verifikasi fisik oleh pengawas.
  2. **Fallback Consent Fullscreen**: izinkan siswa lanjut dengan flag ke pengawas (`Tanpa Fullscreen`) apabila Fullscreen API tidak didukung (seperti iPhone Safari) maupun bila ditolak/gagal di browser web, lalu nonaktifkan spam/strike fullscreen palsu selama `tab_switch` (`visibilitychange`/`blur`) tetap dipantau.
  3. **Penyimpanan & Tampilan**: Redis live state + audit `exam_kiosk_events` + badge/ringkasan real-time via WebSocket di `/proctor/live` tanpa migrasi skema tabel DB baru.

## 1. Spesifikasi Perubahan Teknis

- **Pengecualian & Deteksi iPhone (`DeviceFlagService`, `KioskPresence`, `ExamController`, `StaticAssetController`, `ExamApiController`)**:
  - Sediakan helper terpusat deteksi UA iPhone/iPod web (mengabaikan token palsu yang memuat `Android` maupun request APK Android Kiosk `kiosk-bundle` / `appassets.androidplatform.net`).
  - Pada ujian `require_kiosk = 1`, `KioskPresence::check()`, `ExamApiController::verifyKioskStartContext()`, `ExamController::prepare()/start()`, dan `StaticAssetController::serve()` mengizinkan pengecualian khusus browser iPhone yang aktif, sambil tetap memblokir browser non-iPhone lain (Desktop/Android web tetap ditolak 403/redirect).
  - Setiap sesi iPhone pada `require_kiosk = 1` otomatis ditandai `kiosk_bypass = true` (`device_class = 'iphone'`), dicatat ke `exam_kiosk_events`, disimpan ke Redis, dan disiarkan real-time ke ruang pengawas.
- **Gerbang Consent Fullscreen Lintas Browser (`take.php`, `static_exam_template.php`, `exam-app.js`, + catatan di `prepare.php`)**:
  - Dukung properti/event prefix WebKit (`fullscreenElement || webkitFullscreenElement || msFullscreenElement`, `fullscreenchange` + `webkitfullscreenchange`, `requestFullscreen || webkitRequestFullscreen`).
  - Saat mode anti-cheat/auto-submit web aktif dan klien **bukan** APK Kiosk (`!window.__KIOSK_BUNDLE__ && !window.CommsBridge`), tampilkan overlay **Consent Fullscreen** sebelum soal berinteraksi (dan sesudah `suspend` berakhir bila sebelumnya memakai fullscreen):
    - Dialog consent menahan laporan `tab_switch` (`blur`/`visibilitychange`) sementara prompt izin berjalan agar tidak memicu strike palsu.
    - Jika Fullscreen berhasil → catat `fullscreen_status = 'active'` ke `/api/exam/device-status` dan mulai/lanjutkan pengerjaan.
    - Jika API tidak tersedia (iPhone Safari) atau izin ditolak/gagal → tampilkan opsi **"Lanjutkan Tanpa Layar Penuh (Dilaporkan ke Pengawas)"** (dan tombol coba lagi bila API tersedia). Setelah diklik, laporkan `unsupported`/`denied` ke server, aktifkan mode tanpa fullscreen (menghentikan popup berulang & `fullscreen_exit_no_event` palsu, sementara `visibilitychange` + `blur` untuk pindah tab/aplikasi tetap aktif).
  - Pertahankan penanda komentar blok IIFE Anti-Cheat agar harness Node `exam-cheat-flow.test.cjs` tetap berjalan identik.
- **Telemetri Status Perangkat & Offload Konsistensi ke Pengawas (`Routes`, `ExamApiController::deviceStatus`, `Proctor\LiveController`, `proctor/live.php`)**:
  - Tambahkan endpoint terautentikasi `POST /api/exam/device-status` (cakupan grup `api` berfilter `auth`, memvalidasi kepemilikan attempt & status aktif `AttemptStatus::isWorkable()` serta gerbang `passesKioskGate`). Server menentukan `device_class` dari HTTP UA & konteks non-kiosk (bukan mempercayai klaim client semata) serta memvalidasi enum status fullscreen (`active|denied|unsupported|exited`).
  - Simpan status live per `(test_id, user_id)` pada Redis (`exam_device_flag:{testId}:{userId}` ber-TTL 24 jam — tidak memengaruhi `volatile-lru` pada `exam_answers:*`), tulis perubahan transisi ke `exam_kiosk_events`, dan publish `proctor_alert` (sub-event `device_flag`) ke channel Redis `exam_events` (diteruskan apa adanya oleh `WebSocketServerHandler`).
  - Perbarui `Proctor\LiveController::monitor()` (hydrate awal dari Redis dengan fallback catatan `exam_kiosk_events` terbaru per siswa dan `kiosk_live`) serta `src/app/Views/proctor/live.php` untuk menampilkan badge mencolok (`iPhone (Non-Kiosk)`, `iPhone`, `Tanpa Fullscreen`, `Layar Penuh`, `Kiosk`), ringkasan jumlah peserta ber-flag, filter cepat, dan notifikasi toast saat ada `device_flag` masuk via WebSocket.

## 2. Dampak Lintas Fitur, Batasan Keamanan, & Trade-off

- **Pemanggil & State Bersama**:
  - Memengaruhi gerbang `KioskPresence::check()` dan `verifyKioskStartContext()` yang dipanggil oleh `ExamController` (`prepare`, `start`, `take`, `saveAnswer`, `finish`, `autoSync`), `StaticAssetController::serve()`, serta `ExamApiController` (`init`, `start`, `autosave`, `autoSync`, `finish`, `deviceStatus`).
  - `ProctorAction` dan `Admin\KioskLiveController` tetap mempertahankan alur kunci/kiosk tanpa perubahan kontrak; state tambahan terpisah di key Redis `exam_device_flag:{testId}:{userId}` dan kolom `event_type = 'device_flag'` pada `exam_kiosk_events`.
  - Memengaruhi view ujian `take.php`, `static_exam_template.php` + `public/assets/exam-app.js` (perlu regenerasi `public/static/*.html` setelah perubahan; bila Android memakai bundle, jalankan `bundle build`, walau UI consent otomatis dilewati di APK), serta `/proctor/live` dan `exam_events` Redis WebSocket.
- **Batasan Keamanan & Trade-off**:
  - **Sistem tidak 100% kebal bypass (`User-Agent` Spoofing)**: HTTP `User-Agent` di browser tidak terverifikasi kriptografis. Perangkat Android atau PC yang memalsukan UA iPhone dapat melewati `require_kiosk = 1`; mitigasi bergantung pada badge mencolok `iPhone (Non-Kiosk)` di `/proctor/live` dan pencocokan fisik perangkat oleh pengawas ruangan.
  - **Konsistensi client vs kelangsungan ujian**: Mode fullscreen berbasis DOM Web tidak pernah seketat Task Lock native APK; bila siswa menolak/keluar fullscreen lalu mengklik fallback, sistem mendahulukan kelangsungan akses ujian dan menandai anomali tersebut ke pengawas agar tidak terjadi strike massal palsu akibat perbedaan perilaku Safari/iOS.
- **Hasil Verifikasi (2026-11-14)**:
  - `phpunit.xml.dist` (termasuk `DeviceFlagServiceUnitTest`): 290/290 tes (1231 assertions) lulus.
  - `phpunit.realtime.xml.dist`: 8/8 tes (94 assertions) lulus.
  - `phpunit.throttling.xml.dist`: 25 tes, 99 assertions (1 skipped bawaan, 0 gagal).
  - `phpunit.hardening.xml.dist` pada MariaDB + Redis terisolasi: `DeviceFlagAndIphoneTest` 4/4 (87 assertions) lulus, `AuthHardeningTest` 8/8 lulus, `GuruIsolationTest` 2/2 lulus; `DatabaseAndRedisHardeningTest` 3/4 lulus dengan 1 kegagalan pra-ada akibat deadlock InnoDB di `ExamService::generateAttempt()` (`testGenerateAttemptRecoversCleanlyFromConcurrentRace`).
  - Skrip integrasi: `cheat-flow.integration.php` (80 checks, 0 gagal) dan `state-core.integration.php` (21 checks, 0 gagal) lulus.
  - Seluruh 13 berkas `src/tests/Resilience/*.test.cjs`: 138/138 tes lulus (0 gagal), termasuk 26/26 pada `exam-cheat-flow.test.cjs` dan 7/7 pada `websocket-isolation.test.cjs`.
  - Batas validasi: uji Node memakai VM mock DOM/WebSocket (bukan Safari/WebKit fisik pada iPhone), dan berkas statis generated `public/static/*.html` serta `public/ui-bundle/*` belum diregenerasi pada branch ini.
