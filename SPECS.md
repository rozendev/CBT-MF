# Optimasi & Konsolidasi Log (*Journald* + *Sleep Mechanism*) — disetujui 2026-12-06

- **Tujuan**: mencegah pembengkakan tak terkendali pada `test_logs`, `test_log_answers`, `activity_logs`, `exam_kiosk_events`, dan `intruder_reports` dengan menggabungkan *dual-bound vacuuming* ala `systemd-journald` (batas umur + batas ukuran MB + *burst coalescing*) dan mekanisme *sleep consolidation* otak manusia (*glymphatic sleep gate* saat idle/malam hari, deduplikasi+kompresi snapshot *lossless*, *salience tagging*, serta *daily roll-up* sebelum pemangkasan) pada branch fitur baru (`feat/sleep-log-consolidation`, commit lokal saja).
- **Keputusan Desain (disetujui user 2026-12-06)**:
  1. **Skema Baru & Migrasi Aman untuk Sekolah Eksisting (1 Migrasi)**:
     - Tabel `content_snapshots` (`id`, `sha256` UNIQUE, `content_gz` MEDIUMBLOB, `raw_bytes`, `gz_bytes`, `created_at`) sebagai kamus konten terdeduplikasi & terkompresi `gzip`.
     - Kolom nullable `question_snapshot_id` (di akhir tabel, tanpa `AFTER`, agar MariaDB 10.4+ memakai `ALGORITHM=INSTANT` tanpa *full table copy*) + index terpisah (`INPLACE`) di `test_logs`; pola yang sama untuk `answer_snapshot_id` di `test_log_answers` dan `logs_pruned_at` DATETIME NULL di `test_attempts`. Migrasi tidak melakukan *backfill* atau kompresi data agar upgrade selesai dalam hitungan detik.
     - Tabel `log_daily_rollups` (`rollup_date`, `source_table`, `event_key`, `salience`, `event_count`, `unique_users`, `meta_json`, `updated_at`, UNIQUE per hari+tabel+event) untuk menyimpan ringkasan jangka panjang sebelum baris mentah *low-salience* dipangkas.
     - Tabel `log_consolidation_runs` untuk mencatat riwayat & metrik penghematan per siklus tidur.
  2. **Glymphatic Sleep Gate & Incremental Catch-Up (`App\Libraries\SleepLogConsolidator`)**:
     - Eksekusi otomatis hanya berjalan bila **0 attempt ujian aktif** (`test_attempts.status = 1`) **DAN** waktu server berada di jendela tidur (`log_sleep_window_start`–`log_sleep_window_end`, default `01:00`–`05:00`), dilindungi distributed lock Redis (`cbt:sleep_consolidate_lock`, fallback aman jika Redis down).
     - Seluruh operasi berjalan dalam batch kecil berbatas (*bounded work per cycle*, default `500` baris/batch, maks `20` batch/siklus) agar backlog sekolah eksisting yang sudah memiliki ratusan ribu/juta baris tersicil bertahap antar siklus tidur tanpa memicu *table lock* atau lonjakan I/O.
     - Eksekusi manual dari Admin tetap menolak berjalan bila masih ada attempt `status = 1` (kecuali mode dry-run).
  3. **Hybrid Konsolidasi `test_logs` & `test_log_answers`**:
     - **Tier-1 (Lossless — default ON)**: untuk attempt selesai (`status = 3`) yang melewati masa dingin (`log_snapshot_cool_days`, default `7` hari), pindahkan `test_logs.question_text` dan `test_log_answers.answer_text` ke `content_snapshots` (SHA-256 + `gzencode`), simpan pointer ID, lalu set kolom teks duplikat ke `NULL`. Kolom `test_logs.answer_text` (jawaban esai/isian milik siswa) **tidak diubah**.
     - **Transparansi Pembacaan (*Mixed State Safe*, `App\Libraries\SnapshotHydrator`)**: hidrasi otomatis per baris (`question_text IS NULL AND question_snapshot_id IS NOT NULL`, 1 batch query `WHERE id IN (...)` + `gzdecode`) di 5 pembaca hasil: `Admin\ResultController`, `Admin\ReportController`, `Admin\ItemAnalysisController`, `Student\ResultController`, dan `Api\StudentApiController`. Baris lama yang belum dikonsolidasi tetap dibaca normal tanpa gangguan. Jalur ujian aktif (`Student\ExamController`, `Api\ExamApiController`) tidak tersentuh.
     - **Tier-2 (Opt-In Raw Pruning — default OFF)**: bila `log_prune_archived_test_logs = 1`, pangkas baris mentah `test_log_answers` & `test_logs` hanya untuk attempt `status = 3` dari ujian yang sudah diarsipkan/dihapus (`tests.archived_at IS NOT NULL OR tests.deleted_at IS NOT NULL`) dan berumur > `log_prune_archived_days` (default `180` hari); skor final di `test_attempts` tetap utuh dan ditandai `logs_pruned_at = NOW()`. Termasuk *orphan GC* untuk baris `content_snapshots` yang tak lagi dirujuk.
  4. **Salience-Aware Vacuum & Journald Cap (`activity_logs`, `exam_kiosk_events`, `intruder_reports`)**:
     - **Salience Classifier (`App\Libraries\LogSalienceClassifier`)**: memisahkan *high-salience* (keamanan/proctor/audit kritis: `cheat*`, `kiosk_bypass`, `force_finish`, `eject`, `ban*`, `unban*`, `lock*`, `unlock*`, `suspend*`, `backup*`, `restore*`, `delete*`, `role*`, `security*`, `intruder*` — retensi default `180` hari) vs *low-salience* (aktivitas rutin / `kiosk_offline` — retensi default `30` hari, `intruder_reports` default `90` hari).
     - Sebelum menghapus baris *low-salience*, agregasikan jumlah & pengguna unik ke `log_daily_rollups`.
     - **Size-Cap ala `journald`**: jika ukuran tabel (`DATA_LENGTH + INDEX_LENGTH` dari `information_schema.TABLES`) melebihi batas MB (`log_max_mb_activity = 128`, `log_max_mb_kiosk = 128`, `log_max_mb_intruder = 64`), pangkas batch *low-salience* tertua lebih dulu (tetap lewat *roll-up*).
     - **Write-Time Burst Coalescing**: pada `ActivityLogModel::log()`, event *low-salience* identik (`user_id` + `action` + `entity_type` + `entity_id` + `ip`) dalam jendela `5` detik di-skip lewat Redis key singkat; event *high-salience* tidak pernah di-coalesce.
     - **Reclaim Space InnoDB (Opt-In — default OFF)**: `OPTIMIZE TABLE` hanya berjalan saat `log_auto_optimize_tables = 1`, dalam *sleep window*, 0 ujian aktif, `DATA_FREE > 32 MB` serta `> 20%` ukuran tabel, **dan** *free disk space* pada filesystem host/data terverifikasi memadai (minimal ≥ 2× estimasi ukuran tabel hasil + margin `256 MB`).
  5. **CLI, Cron & Panel Admin**:
     - Command Spark `php spark logs:consolidate [--dry-run] [--force] [--max-batches=20] [--optimize]`.
     - Ditambahkan ke container `cron` di `docker-compose.yml` (berjalan periodik tiap 15 menit; di luar jam tidur / saat ujian aktif langsung keluar cepat tanpa beban DB).
     - Panel **Optimasi & Retensi Log** di `/admin/settings/system` (eksklusif `admin`): tampilkan ukuran tabel aktual, **indikator progres catch-up backlog** (persentase & jumlah baris `test_logs`/`test_log_answers` selesai yang sudah vs belum terkompresi), metrik penghematan snapshot, 5 riwayat siklus terakhir, pengaturan retensi/cap/jendela tidur, serta tombol **Dry-Run** & **Jalankan Konsolidasi Sekarang**.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `TestLogModel`, `TestLogAnswerModel`, `ActivityLogModel`, `Admin\ResultController`, `Admin\ReportController`, `Admin\ItemAnalysisController`, `Student\ResultController`, `Api\StudentApiController`, `Admin\SettingController`, `Admin\LoggingController`, `Config\Routes`, `docker-compose.yml`, serta library/command baru (`SleepLogConsolidator`, `SnapshotHydrator`, `LogSalienceClassifier`, `LogsConsolidate`).
  - *Shared state*: 3 tabel baru (`content_snapshots`, `log_daily_rollups`, `log_consolidation_runs`), 3 kolom baru nullable (`test_logs.question_snapshot_id`, `test_log_answers.answer_snapshot_id`, `test_attempts.logs_pruned_at`), kunci setting `log_*` di tabel `settings`, dan Redis lock/coalesce keys. Tidak mengubah jalur ujian aktif (`ExamController`, `ExamApiController`, `ScoringEngine` saat ujian berjalan).
  - *Kompatibilitas*: `SnapshotHydrator` toleran jika kolom snapshot belum dimigrasi atau baris masih berupa teks mentah (`question_text IS NOT NULL`). Jika `test_attempts.logs_pruned_at IS NOT NULL`, halaman detail lembar jawaban menampilkan keterangan bahwa detail mentah telah diarsipkan/dipangkas sementara nilai final tetap utuh.
- **Trade-off & Batasan Validasi**:
  - Deduplikasi + gzip memotong ukuran `test_logs`/`test_log_answers` secara signifikan dengan kompensasi 1 query tambahan (`WHERE id IN (...)`) + `gzdecode` ringan saat membuka halaman hasil/laporan ujian lama; tidak memengaruhi performa siswa saat mengerjakan ujian.
  - Tanpa `OPTIMIZE TABLE`, `DELETE` InnoDB hanya membebaskan halaman internal untuk dipakai ulang (*reuse*) tanpa langsung mengecilkan ukuran file `.ibd` di disk; sebaliknya menyalakan `OPTIMIZE TABLE` memperkecil file `.ibd` namun melakukan *table rebuild* singkat saat jam tidur.
  - Validasi akan dilakukan lewat `php -l` (cek sintaks saja), PHPUnit (uji `SleepLogConsolidator`, `SnapshotHydrator`, `LogSalienceClassifier`, sleep gate saat ada ujian aktif, lossless round-trip deduplikasi, Tier-2 pruning ujian arsip, roll-up & size-cap, burst coalescing, dan guard role admin); verifikasi efek ukuran `.ibd` nyata dan eksekusi container `cron` tetap perlu diuji di lingkungan Docker nyata.
---

# Modul Pembelajaran Fase 1: Beranda Harian Siswa, Pengumuman, Materi & Tugas (Opt-In) — disetujui 2026-12-06

- **Tujuan**: memperluas CBT-MF agar dapat dipakai untuk kegiatan belajar harian sekolah (Pengumuman, Materi, Tugas + Penilaian Guru, dan Beranda Harian Siswa *mobile-first*) secara **modular & opt-in** di belakang sakelar `enable_learning_module` (default `0` / OFF, sehingga sekolah *CBT-Only* tidak terpengaruh sama sekali) pada branch fitur `feat/learning-portal` dari `v2.0.0` (commit lokal saja).
- **Keputusan Desain (disetujui user 2026-12-06)**:
  1. **Sakelar Master Opt-In (`enable_learning_module`)**:
     - Didaftarkan di `Admin\SettingController` (section `system`, default `0` / OFF).
     - Saat OFF: menu Pembelajaran di sidebar Admin/Guru tersembunyi, rute `/admin/{announcements,materials,assignments}*` dan `/student/{announcements,materials,assignments}*` menolak akses secara rapi (redirect / 404), dan `/student/dashboard` mempertahankan tampilan CBT-Only 100%.
  2. **Skema Database (1 Migrasi Tunggal, kompatibel MariaDB & SQLite)**:
     - `announcements` (`id`, `user_id`, `title`, `content`, `is_pinned`, `published_at`, `expires_at`, `is_published`, `created_at`, `updated_at`, `deleted_at`) + `announcement_groups` (`announcement_id`, `group_id` — kosong = berlaku untuk semua kelas).
     - `learning_materials` (`id`, `user_id`, `subject_id` nullable, `title`, `content`, `external_url`, `attachment_path`, `attachment_name`, `attachment_size`, `attachment_mime`, `is_published`, `created_at`, `updated_at`, `deleted_at`) + `learning_material_groups` (`material_id`, `group_id`).
     - `assignments` (`id`, `user_id`, `subject_id` nullable, `linked_test_id` nullable ke `tests`, `title`, `description`, `external_url`, `attachment_path`, `attachment_name`, `attachment_size`, `attachment_mime`, `allow_text_submission`, `allow_file_submission`, `max_score`, `due_at`, `is_published`, `created_at`, `updated_at`, `deleted_at`) + `assignment_groups` (`assignment_id`, `group_id`).
     - `assignment_submissions` (`id`, `assignment_id`, `user_id`, `answer_text`, `external_url`, `attachment_path`, `attachment_name`, `attachment_size`, `attachment_mime`, `status` [`1=submitted`, `2=graded`], `score`, `feedback`, `graded_by`, `graded_at`, `submitted_at`, `updated_at`, `UNIQUE(assignment_id, user_id)`).
  3. **Keamanan Upload, Sanitasi & Isolasi Akses (`App\Libraries\LearningAttachmentGuard`)**:
     - Upload lampiran materi/tugas/pengumpulan siswa dibatasi **maks 5 MB** (`5242880` byte), hanya ekstensi & MIME nyata (`finfo`) `pdf`, `jpg`, `jpeg`, `png`, `docx`, disimpan dengan nama acak kriptografis di folder terpisah `writable/uploads/assignments/YYYY/MM/` (di luar webroot publik!).
     - Unduhan lampiran selalu melalui endpoint terautentikasi (`Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`) yang memverifikasi keanggotaan kelas siswa / kepemilikan guru, sehingga file tugas siswa tidak pernah bisa diakses publik atau ditebak URL-nya.
     - Validasi ketat `external_url` hanya menerima skema `http://` atau `https://` (menolak `javascript:` / `data:`).
     - Isolasi role `guru`: `canAccessOwnedResource($row->user_id)` diterapkan pada seluruh edit/hapus/penilaian materi, tugas, dan pengumuman; role `proctor` tidak diberi akses manajemen pembelajaran.
     - Isolasi Kiosk: seluruh halaman pembelajaran siswa berjalan di browser/PWA biasa tanpa memicu aturan *require kiosk* ujian.
  4. **Antarmuka Admin/Guru & Beranda Harian Siswa (0% CDN, Tema *Ink & Moss*)**:
     - **Admin/Guru** (`role:admin,guru`):
       - `/admin/announcements`: daftar, buat, edit, pin, hapus pengumuman (target semua / multi-kelas).
       - `/admin/materials`: daftar, buat, edit, hapus materi per mapel & kelas (teks, tautan, lampiran maks 5 MB).
       - `/admin/assignments`: daftar, buat, edit, hapus tugas per mapel & kelas (opsional tautkan ke ujian CBT sebagai latihan mandiri), plus halaman **Pengumpulan & Penilaian** (`/admin/assignments/submissions/{id}`) dengan input skor & umpan balik cepat per siswa.
     - **Siswa** (`role:student`):
       - **Beranda Harian** (`/student/dashboard` saat modul ON): header sapaan & tanggal, pill status cepat (*Tugas Tertunda*, *CBT Tersedia*), kartu **Pengumuman Terbaru** (pinned di atas), **Tugas Aktif & Tenggat**, **Materi Terbaru**, serta bagian **Ujian CBT** eksisting — disertai tab/navigasi ringkas (*Beranda*, *Tugas*, *Materi*, *Pengumuman*).
       - `/student/assignments` & `/student/assignments/{id}`: detail tugas, unduh lampiran guru, form kumpul/perbarui jawaban (teks, tautan, dan/atau upload file ≤ 5 MB) sebelum dikunci/dinilai, serta tampilan skor & umpan balik guru.
       - `/student/materials` & `/student/materials/{id}`: daftar materi terfilter kelas/mapel, baca materi, buka tautan, unduh lampiran.
       - `/student/announcements`: papan pengumuman lengkap terfilter kelas siswa.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `Config\Routes`, `Admin\SettingController`, `Student\DashboardController`, `views/layouts/admin.php`, `views/layouts/student.php`, `views/student/dashboard.php`, serta controller/model/library baru (`Admin\{Announcement,Material,Assignment}Controller`, `Student\LearningController`, `LearningAttachmentGuard`, `AnnouncementModel`, `LearningMaterialModel`, `AssignmentModel`, `AssignmentSubmissionModel`).
  - *Shared state*: 7 tabel baru (`announcements`, `announcement_groups`, `learning_materials`, `learning_material_groups`, `assignments`, `assignment_groups`, `assignment_submissions`), 1 kunci setting `enable_learning_module`, dan direktori file baru `writable/uploads/assignments/`. Tidak mengubah tabel ujian (`tests`, `test_attempts`, `test_logs`), sesi ujian aktif, maupun alur Kiosk/WebSocket.
  - *Kompatibilitas*: default `enable_learning_module = 0` menjaga perilaku & UI lama 100% identik untuk sekolah *CBT-Only*.
- **Trade-off & Batasan Validasi**:
  - Menyimpan lampiran tugas di `writable/uploads/assignments/` (di luar `public/`) menutup celah akses langsung tanpa login antar-siswa, dengan kompensasi setiap unduhan melewati 1 request PHP (`readfile`/streaming CI4) — masih sangat ringan untuk batas file ≤ 5 MB.
  - Ruang disk tetap akan bertambah seiring jumlah file tugas siswa yang diunggah; di fase berikutnya dapat ditambahkan pembersihan otomatis lampiran tugas lama pada menu Optimasi Log.
  - Validasi akan dilakukan lewat `php -l` (cek sintaks saja) dan PHPUnit (uji migrasi, isolasi toggle OFF/ON, isolasi grup siswa & kepemilikan guru, validasi MIME/ukuran upload, pengumpulan & penilaian tugas, serta validasi URL eksternal); verifikasi tampilan responsif mobile & dark mode tetap perlu dicek di browser nyata.

---

# Dashboard Analitik Hasil Ujian (`/admin/results/analytics/{id}`) — disetujui 2026-12-05

- **Tujuan**: menyediakan dashboard analitik distribusi nilai, statistik deskriptif, simulasi KKM interaktif (*what-if*), perbandingan per kelas/rombel, dan sinyal proctoring nyata pada halaman tersendiri yang terhubung langsung dari `/admin/results/view/{id}` (di sebelah tombol **Analisis Butir**), dengan 0% CDN eksternal dan tetap selaras dengan desain *Ink & Moss* (`cbt-theme.css`) pada branch aktif (`feat/protobuf-http`, commit lokal saja).
- **Keputusan Desain (disetujui user 2026-12-05)**:
  1. **Jalur Read-Only & Isolasi Guru (`Admin\ResultAnalyticsController` + `App\Libraries\ResultAnalytics`)**:
     - Rute di dalam grup `admin` (`role:admin,guru`):
       - `GET /admin/results/analytics/(:num)` → shell halaman view `admin/results/analytics.php`.
       - `GET /admin/results/analytics-data/(:num)` → payload JSON ringkas (*compact tuple rows*) hasil pembacaan DB (`test_attempts`, `users`, `user_groups`/`groups`, serta `DeviceFlagService::hydrateForTest()`).
     - Seluruh jalur murni `SELECT` (tanpa penulisan ke DB/session/cache), menegakkan `$this->canAccessOwnedResource($test->user_id)` (isolasi role `guru`), dan memakai `AttemptReasonSchema::hasColumns($db)` agar toleran terhadap instalasi sebelum migrasi kolom `pause_reason`/`completion_reason`.
     - Statistik nilai (Mean, Trimmed Mean 10%, Median, Modus, Q1/Q3/IQR, P10/P90, SD, CV%, Skewness, Kurtosis, Pearson `r`, Pass Rate, Box-Plot, Grade A–E, Top/Bottom 5, Perbandingan per Kelas) dihitung khusus dari attempt selesai (`status = 3`), sedangkan attempt belum selesai (`status IN (1, 2, 4)`) ditampilkan terpisah pada metrik status, kartu Sinyal Proctoring, dan filter tabel tanpa mendistorsi rata-rata nilai.
  2. **Pendekatan Hybrid Performa & Visualisasi (`public/assets/result-analytics.js` + `views/admin/results/analytics.php`)**:
     - Payload baris memakai array tuple ringkas sehingga ukuran transfer tetap kecil untuk ribuan siswa; slider KKM (*what-if*, tidak mengubah `tests.passing_score` di DB), filter kelas/rombel, klik-bar histogram, klik-kartu grade, dan sort/search tabel berjalan instan di browser.
     - **Decimation otomatis scatter plot**: bila peserta selesai pada filter aktif melebihi `1.500`, titik scatter durasi-vs-nilai disampling secara deterministik berstrata (mempertahankan ekstrem min/maks, outlier, dan distribusi merata hingga ~`1.500` titik) disertai indikator keterangan sampling agar canvas browser tidak macet.
     - **Sinyal Proctoring Nyata CBT-MF**: 4 kartu filter cepat — (1) *Selesai Ekspres* (`< 10 menit` atau `< 15%` kuota jika durasi ujian `< 30 menit`), (2) *Pelanggaran / Cheat Strikes* (`cheat_strikes > 0`, `kiosk_bypass = 1`, atau `auto_submit_cheat`), (3) *Timeout / Paksa Kumpul* (`expiry_cron` / `force_finish`), dan (4) *Outlier Rendah / Belum Selesai* (`Z < -2` atau attempt aktif/dipause/terkunci).
     - **Perbandingan per Kelas/Rombel**: filter kelas global (memperbarui seluruh KPI, Box-Plot, 4 grafik Chart.js, perbandingan kelas, dan tabel secara sinkron) + grafik/ringkasan perbandingan rata-rata & tingkat ketuntasan antar kelas.
     - **Ekspor CSV & Mode Cetak (`@media print`)**: unduh CSV mengikuti filter aktif & KKM simulasi (dengan BOM UTF-8 untuk Excel) dan stylesheet cetak yang menyembunyikan sidebar/topbar admin serta menjaga blok grafik tidak terpotong.
     - **Modal Detail Peserta**: menampilkan skor, peringkat, persentil, grade, Z-score, selisih terhadap rata-rata, efisiensi (`pt/m`), kuota waktu, kelas, perangkat (`device_class`), catatan proctoring (`cheat_strikes`, `completion_reason`), dan tautan langsung ke **Lembar Jawaban** (`/admin/results/detail/{attemptId}`).
  3. **Kepatuhan Aset Lokal & Tema**:
     - 100% aset lokal (`vendor/chartjs/chart.umd.min.js`, Bootstrap Icons, token `cbt-theme.css`), `animation: false` pada Chart.js, pembaruan warna grafik otomatis saat toggle Light/Dark mode (`MutationObserver` pada `html[data-theme]`), tanpa emoji fungsional dan tanpa `window.alert`/`confirm`.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `Config\Routes`, `Admin\ResultAnalyticsController` (baru), `App\Libraries\ResultAnalytics` (baru), `views/admin/results/analytics.php` (baru), `public/assets/result-analytics.js` (baru), tombol navigasi tambahan di `views/admin/results/view.php`, serta pemakaian read-only `DeviceFlagService::hydrateForTest()` & `AttemptReasonSchema::hasColumns()`.
  - *Shared state*: tidak mengubah skema DB, tidak menulis ke Redis/session/cache, tidak mengubah alur ujian siswa maupun endpoint `ItemAnalysisController` / `ResultController`.
  - *Kompatibilitas*: `ResultController::view()` hanya menambah tombol `Analitik Hasil` saat `$hasAnalysis` aktif; seluruh fitur eksisting (`Koreksi Cepat`, `Analisis Butir`, `Export Nilai`, `Reset Semua Hasil`) tidak berubah perilakunya.
- **Trade-off & Batasan Validasi**:
  - Menghitung statistik ulang di browser saat menggeser slider KKM atau mengganti filter kelas membuat eksplorasi instan tanpa beban query DB berulang, dengan kompensasi data baris peserta dimuat sekali dalam satu request AJAX (`analytics-data/{id}`) — nyaman hingga ribuan peserta lewat format tuple + decimation scatter plot, namun pada skala ekstrem puluhan ribu peserta per satu ujian tetap lebih ideal memakai agregasi server berpaginasi.
  - Deteksi `device_class` bergantung pada catatan Redis / `exam_kiosk_events`; untuk attempt lama sebelum pencatatan `DeviceFlagService` aktif, kolom perangkat akan tampil netral (`—`) tanpa gagal.
  - Validasi dilakukan lewat `php -l` (cek sintaks saja), PHPUnit (`ResultAnalyticsTest` menguji `ResultAnalytics::buildPayload()`, kompatibilitas skala skor non-100, penanganan attempt aktif vs selesai, rute/guard kepemilikan, serta kepatuhan 0% CDN), dan Node.js unit test yang mengeksekusi langsung engine statistik, simulasi KKM, filter kelas, sinyal proctoring, serta decimation scatter plot di `result-analytics.js`; verifikasi visual cetak (`@media print`) dan interaksi DOM penuh tetap perlu dicek di browser nyata.

---

# Strategi Cache Berjenjang: TTL Panjang untuk Master Data Statis & TTL Singkat untuk Data Dinamis — disetujui 2026-12-03

- **Tujuan**: menaikkan *cache hit rate* pada data master admin yang sangat jarang berubah namun sering diakses di setiap halaman (`modules`, `subjects`/bank soal, `topics`, `groups`, `settings`, metadata `tests`) menggunakan **TTL panjang (`86400` detik / 24 jam) + invalidasi otomatis di setiap mutasi**, sambil memperpendek TTL data dinamis (`30`–`60` detik) agar tidak terjadi *stale data* pada branch `v2.0.0` (commit lokal saja).
- **Keputusan Desain (disetujui user 2026-12-03)**:
  1. **Master Data Statis — TTL Panjang `86400` detik (24 jam) + Event-Driven Invalidation**:
     - `ModuleModel`: tambah helper cache terpusat `getAllCached()` (key `master_modules_all`, TTL `86400`s) serta filter PHP (`getEnabledCached()`, dll.); invalidasi otomatis di `afterInsert`, `afterUpdate`, `afterDelete`, dan `reuseDeletedModule()` (sekaligus meng-invalidate cache `SubjectModel` karena `subjects` me-join `modules.name` & `modules.archived_at`).
     - `SubjectModel` (Bank Soal): tambah `getAllWithModuleCached()` (key `master_subjects_all`, TTL `86400`s) + helper filter per `module_id` / `user_id` di PHP; invalidasi otomatis di `afterInsert`, `afterUpdate`, `afterDelete`, dan `reuseDeletedSubject()` (sekaligus meng-invalidate cache `TopicModel`).
     - `TopicModel`: tambah `getAllCached()` (key `master_topics_all`, TTL `86400`s) sehingga `getTopicsBySubject(int $subjectId)` menyaring dari 1 key kanonis (invalidasi cukup 1 key); invalidasi di `afterInsert`, `afterUpdate`, `afterDelete`, dan `reuseDeletedTopic()`.
     - `GroupModel`: tambah `getAllCached()` dan `getActiveCached()` (key `master_groups_all`, TTL `86400`s); invalidasi di `afterInsert`, `afterUpdate`, `afterDelete`, serta jalur reaktivasi query builder di `findOrCreateByName()`.
     - `SettingModel`: naikkan TTL `setting_{key}` dari `3600`s → `86400`s + tambah *in-process static cache* (`$localCache`) agar panggilan berulang dalam 1 HTTP request tidak melakukan round-trip Redis berulang; bersihkan `$localCache` di `clearCacheByKey()`, `setValue()`, dan tambah `clearLocalCache()` untuk reset/test.
     - `TestModel::findCached()`: naikkan TTL `test_details_{id}` dari `300`s → `86400`s (sudah memiliki invalidasi `afterUpdate`/`afterDelete`).
  2. **Data Dinamis — TTL Sangat Singkat (Anti-Stale)**:
     - `Admin\DashboardController`: turunkan TTL `admin_dashboard_chart` / `admin_dashboard_chart_guru_{id}` dari `120`s → **`30` detik**. Hitungan statis `groups_total` & `subjects_total` (untuk admin) mengambil langsung dari master cache (`GroupModel::getAllCached()`, `SubjectModel::getAllWithModuleCached()`) tanpa query ulang.
     - `Admin\AnalyticsController`: turunkan TTL `analytics_summary_*` dari `300`s → **`60` detik**.
  3. **Pemakaian Master Cache di Controller Admin**:
     - Arahkan pembacaan daftar/dropdown master data yang sering dipanggil (`SubjectController`, `QuestionController`, `TopicController`, `TestController`, `UserController`, `ReportController`, `TmfMigrationController`, `DashboardController`) agar menggunakan helper `*Cached()` dari model terkait tanpa mengubah struktur respons/tampilan.
  4. **Kelengkapan Jalur Invalidasi**:
     - Seluruh mutasi melalui Model (`insert`, `update`, `delete`), metode bypass query builder (`reuseDeletedModule`, `reuseDeletedSubject`, `reuseDeletedTopic`, `findOrCreateByName`), dan reset pengaturan (`SettingController::resetToDefaults` yang sudah memanggil `cache()->clean()` + `SettingModel::clearLocalCache()`) membersihkan cache terkait secara konsisten.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `ModuleModel`, `SubjectModel`, `TopicModel`, `GroupModel`, `SettingModel`, `TestModel`, `Admin\{Dashboard,Subject,Question,Topic,Test,User,Report,TmfMigration,Setting,Analytics}Controller`, serta importer (`TmfImporter`, `WordImporter`, `StudentImporter`) yang memanggil model-model tersebut.
  - *Shared state*: Redis key baru `master_modules_all`, `master_subjects_all`, `master_topics_all`, `master_groups_all` (via `Config\Cache` prefix `cbt_cache:`), `setting_*`, `test_details_*`, dan *in-process* `SettingModel::$localCache`. Tidak ada perubahan skema DB maupun session/ujian siswa (`exam_answers:*`).
  - *Kompatibilitas*: `AnswerModel` / `QuestionModel` / jalur ujian siswa tidak diubah kontraknya; jika Redis gagal sementara, fallback langsung ke query MariaDB seperti sebelumnya.
- **Trade-off & Batasan Validasi**:
  - Cache 1 key kanonis per tabel master (`master_*_all`) memaksimalkan *hit rate* dan membuat invalidasi sangat sederhana (O(1) delete tanpa `KEYS`/`SCAN`), dengan kompensasi ukuran payload tumbuh linear terhadap jumlah baris master (masih sangat kecil—puluhan hingga ratusan baris—tidak diterapkan pada tabel besar seperti `questions` atau `users`).
  - Menurunkan TTL data dinamis (`30`s–`60`s) sedikit menambah query agregasi saat dashboard/analitik dibuka berkala, namun mencegah angka peserta ujian terlihat basi saat ujian berlangsung.
  - Validasi akan dilakukan lewat `php -l` (cek sintaks saja) dan pengujian PHPUnit baru yang mengeksekusi cache hit/miss, invalidasi pada `insert`/`update`/`delete`/`reuseDeleted*`/`findOrCreateByName`, serta isolasi `SettingModel::$localCache`.

---

# Isolasi Ruang/Grup Pengawas (`ProctorScope`) & Delegasi Keamanan Pengawas Berbasis Toggle — disetujui 2026-12-03

- **Tujuan**: memperbaiki kebocoran peserta lintas ruang pada akun `proctor` yang telah ditugaskan ke grup/ruang tertentu (mis. Pengawas `6A` masih melihat siswa `6B`), serta mendelegasikan kewenangan operasional keamanan ujian (Paksa Kumpul, Eject, Suspend & Lock, dan Buka Kunci Perangkat Kiosk) ke role `proctor` secara *toggleable* di `/admin/settings/security` — sekaligus mencabut tombol Paksa Kumpul default dari role `guru` (dengan toggle opsional) pada branch `v2.0.0` (commit lokal saja).
- **Keputusan Desain (disetujui user 2026-12-03)**:
  1. **Single Source of Truth Cakupan Ruang/Grup Pengawas (`App\Libraries\ProctorScope`)**:
     - Untuk role `proctor`: membaca penugasan grup di tabel `user_groups`. Jika memiliki ≥ 1 grup (mis. `6A`), cakupan dibatasi ketat hanya ke grup tersebut; jika kosong (0 grup), berlaku sebagai **Pengawas Umum (Semua Ruang/Grup)** demi kompatibilitas mundur. Untuk `admin`/`guru`, tidak menerapkan filter grup proktor.
     - Diterapkan konsisten di:
       - `Proctor\DashboardController::index()` (hanya ujian aktif yang terhubung ke grup proktor via `test_groups` atau memiliki attempt peserta grup proktor),
       - `Proctor\LiveController::monitor()`, `snapshot()`, `buildParticipantsSnapshot()`, serta guard HTTP 403 pada `ejectStudent()`, `unbanStudent()`, `forceFinishStudent()`, dan `reportStudent()`,
       - `Admin\SuspendController` (`/proctor/suspend*` — daftar siswa, bulk action, ban/release/reset-login/reset-strikes/reset-attempt ter-scope ketat ke siswa dalam grup proktor; blokir IP global tetap dibatasi ke Admin/Pengawas Umum),
       - `Admin\KioskDeviceController` (`/proctor/kiosk/devices*` — daftar & unlock perangkat terkunci ter-scope ke `last_user_id` dalam grup proktor atau perangkat tanpa pemilik).
     - `proctor/live.php` menambahkan throttle `syncSnapshot()` untuk event WS `student_connected`/`student_started` dari `user_id` di luar daftar peserta saat ini agar aktivitas ruang lain (`6B`) tidak memicu lonjakan polling maupun membocorkan baris siswa ke layar Pengawas `6A`.
  2. **Sakelar Kewenangan Pengawas & Guru di `/admin/settings/security` (`RolePolicy` & `SettingController`)**:
     - Seluruh kewenangan dapat dinyalakan/dimatikan per sekolah di panel **Kewenangan Pengawas (Proctor) & Guru**:
       - `allow_proctor_force_finish` (default **`1` / ON**): Pengawas boleh Paksa Kumpul per peserta di Live Proctor (wajib alasan).
       - `allow_guru_force_finish` (default **`0` / OFF**): mencabut tombol Paksa Kumpul dari role `guru` secara default, tetap bisa dinyalakan Admin lewat toggle.
       - `allow_proctor_eject` (default **`1` / ON**): Pengawas boleh Eject/mengeluarkan peserta di Live Proctor (ter-scope grup).
       - `allow_proctor_suspend` (default **`1` / ON**): Pengawas boleh mengakses menu **Suspend & Lock** (`/proctor/suspend`, ter-scope grup).
       - `allow_proctor_kiosk_unlock` (default **`1` / ON**): Pengawas boleh mengakses **Perangkat Kiosk Terkunci** (`/proctor/kiosk/devices`, ter-scope grup).
     - Pengaturan Keamanan Global (`/admin/settings/security`) tetap eksklusif **Admin**.
  3. **Navigasi & Indikator Ruang di Layout Pengawas (`layouts/proctor.php`, `proctor/dashboard.php`, `proctor/live.php`, `suspend/index.php`, `kiosk/devices.php`)**:
     - Tambahkan tautan navigasi **Suspend & Lock** dan **Perangkat Kiosk** pada topbar & dropdown `layouts/proctor.php` (muncul hanya bila toggle aktif).
     - Tampilkan badge cakupan ruang/grup aktif (mis. `Ruang/Grup: 6A`) pada Dashboard Pengawas, Live Proctor, Suspend & Lock, dan Perangkat Kiosk.
     - View `admin/suspend/index.php` dan `admin/kiosk/devices.php` dibuat adaptif (`$layout`, `$basePath`) sehingga dipakai bersama antara `/admin/*` dan `/proctor/*` tanpa duplikasi UI.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `ProctorScope` (baru), `RolePolicy`, `SettingController`, `Config\Routes`, `Proctor\DashboardController`, `Proctor\LiveController`, `Admin\SuspendController`, `Admin\KioskDeviceController`, `views/layouts/proctor.php`, `views/proctor/{dashboard,live}.php`, `views/admin/suspend/index.php`, `views/admin/kiosk/devices.php`, `views/admin/settings/sections/security.php`.
  - *Shared state*: tabel `settings` (5 kunci boolean kewenangan), `user_groups`, `test_groups`, `test_attempts`, cache `setting_*` di `SettingModel`, dan Redis presence/ban/session keys.
  - *Kompatibilitas*: Admin mempertahankan seluruh kontrol penuh; sekolah dengan Pengawas tanpa grup tetap melihat semua ruang; instalasi yang belum menyimpan 4 kunci setting baru di DB otomatis mengikuti nilai default (`allow_proctor_* = 1`, `allow_guru_force_finish = 0`).
- **Trade-off & Batasan Validasi**:
  - Menjadikan kewenangan keamanan Proktor default ON mempercepat adopsi di sekolah yang memisahkan tugas Admin & Pengawas, dengan kompensasi setiap aksi tetap dilindungi *group scoping* + audit log dan dapat dimatikan satu per satu lewat `/admin/settings/security`.
  - Pengawas ruang yang ter-scope ke grup tetap dapat membuka kunci perangkat Kiosk ber-`last_user_id = NULL` (perangkat bergilir tanpa catatan siswa terakhir) agar perangkat tidak terkunci buntu di ruang ujian.
  - Validasi dilakukan lewat `php -l` (cek sintaks saja) dan PHPUnit (`RolePolicyTest`, `StateRegistryTest`, serta pengujian baru untuk `ProctorScope`, `LiveController` group isolation, dan toggle kewenangan); uji browser end-to-end dengan WebSocket aktif di 2 ruang (`6A` & `6B`) tetap perlu diverifikasi di lingkungan nyata.

---

# Multi-Instance Out-of-the-Box, Zero-Default Credentials, Auto Port Allocation & Cloudflare Host-Port Isolation — disetujui 2026-12-03

- **Tujuan**: memungkinkan pemasangan beberapa instance CBT-MF secara paralel di satu mesin Linux secara *out-of-the-box* tanpa konflik volume/container/port, menghilangkan seluruh *default environment* dan *default credentials* dengan pembangkitan acak penuh (termasuk nama database huruf+angka+simbol), menambahkan *auto port allocation* mulai `8080`, serta menutup total port host saat Cloudflare Tunnel aktif untuk memperkecil permukaan serangan (*attack surface*) pada branch `v2.0.0` (commit lokal saja).
- **Keputusan Desain (disetujui user 2026-12-03)**:
  1. **Isolasi Multi-Instance & Compose Fail-Closed (`docker-compose.yml`, `docker-compose.host-port.yml`, `scripts/cbt.sh`)**:
     - Hapus `name: cbt-mf` hardcoded dan blok `ports: ["8080:80"]` dari `docker-compose.yml` sehingga konfigurasi dasar bersifat *fail-closed* (0 port terbuka ke host).
     - Tambahkan berkas tipis `docker-compose.host-port.yml` yang hanya mendefinisikan `services.nginx.ports: ["${APP_PORT}:80"]`.
     - `cbt_compose()` selalu meneruskan `-p "$COMPOSE_PROJECT_NAME"` secara eksplisit dan memilih `-f docker-compose.yml` saja saat Cloudflare Tunnel aktif, atau `-f docker-compose.yml -f docker-compose.host-port.yml` saat Cloudflare Tunnel nonaktif/sementara dimatikan. `.env` juga menulis `COMPOSE_PROJECT_NAME` dan `COMPOSE_FILE` agar perintah `docker compose` langsung di direktori proyek tetap konsisten.
     - *Kompatibilitas upgrade*: bila `.env` instalasi lama sudah ada tanpa `COMPOSE_PROJECT_NAME`, `cbt_compose()` dan re-install mempertahankan nama project lama `cbt-mf` agar volume produksi lama tidak terputus; instalasi baru selalu membangkitkan `COMPOSE_PROJECT_NAME` acak unik.
  2. **Zero Default Environment & Zero Default Credentials (`scripts/cbt.sh`, `.env.example`, `docker/backup-service/server.py`)**:
     - Kosongkan seluruh nilai default kredensial/nama/port di `.env.example` dan hapus fallback `load_env "$PROJECT_DIR/.env.example"` di `scripts/cbt.sh` agar tidak ada default environment yang pernah termuat diam-diam.
     - Pada instalasi baru (`./install.sh` / `cbt.sh install`), seluruh identitas & rahasia dibangkitkan secara acak kriptografis:
       - `COMPOSE_PROJECT_NAME`: acak lowercase valid Compose (`cbt-<10 hex>`, mematuhi `^[a-z0-9][a-z0-9_-]*$`) → mengisolasi 8 *named volume*, network, dan image build per instance.
       - Prefix container (`CONTAINER_*`): acak unik per instance (mis. `cbt_<10 hex>`) → mencegah bentrok nama container lintas instance.
       - `DB_DATABASE`: string acak 20–24 karakter diawali huruf (`[A-Za-z]`) yang dijamin memuat **huruf besar, huruf kecil, angka, dan simbol** dari himpunan simbol aman lintas-layer (`-`, `_`, `+`, `@`, `^`), panjang ≤ 54 karakter (memenuhi batas 64 karakter MariaDB untuk `<DB>__staging` di sidecar backup). Simbol yang dikecualikan secara sengaja: `$` (interpolasi `.env` Compose), `'`, `"`, `\`, `` ` ``, `#`, `/`, `.`, `%` (wildcard `GRANT`), spasi, dan metakarakter glob shell.
       - `DB_USERNAME`: acak unik (`u_<14 alnum>`, ≤ 32 karakter MariaDB).
       - `DB_PASSWORD`, `MYSQL_ROOT_PASSWORD`, `REDIS_PASSWORD`, `INTRUDER_TOKEN`, `BACKUP_SERVICE_SECRET`: acak kriptografis berentropi tinggi.
       - Akun Admin awal: tanpa default `admin`; bila tidak diisi eksplisit (`--admin-user` / prompt), baik **username Admin** (mis. `adm_<8 alnum acak>`) maupun **password Admin** (16 karakter acak: huruf besar, kecil, angka, simbol aman) dibangkitkan otomatis dan ditampilkan sekali di ringkasan akhir.
     - Perbarui validasi nama DB di `scripts/cbt.sh` (`run_install`, `run_reset`), gunakan escape `\_` pada `GRANT` & `sql_quote` pada query `mysql.db`, serta perbarui `SAFE_DB_NAME_RE` di `docker/backup-service/server.py` (`^[A-Za-z0-9_+@^-]{1,54}$`) agar fitur backup/restore terenkripsi tetap kompatibel penuh dengan simbol di `DB_DATABASE`.
     - Re-install pada folder yang sama tetap idempoten: mempertahankan `COMPOSE_PROJECT_NAME`, prefix container, `DB_DATABASE`, `DB_USERNAME`, kredensial DB/Redis, token, dan `APP_PORT` dari `.env` yang ada.
  3. **Auto Port Allocation (`allocate_free_port` di `scripts/cbt.sh`)**:
     - Saat instalasi baru (tanpa `--port`) atau saat membuka kembali port host sesudah Cloudflare dimatikan, pemindai mulai dari `8080` dan naik (`8081`, `8082`, ..., maks `8999`) hingga menemukan port TCP bebas.
     - Deteksi port terpakai menggabungkan pembacaan soket listen lokal (`ss -H -ltn` / `/proc/net/tcp{,6}` / uji bind `python3`) dan port publikasi container aktif (`$CONTAINER_CLI ps --format '{{.Ports}}'`).
     - Mendukung override `--port <PORT>` dengan validasi rentang dan pemeriksaan bentrok; `detect_default_base_url` otomatis memakai port hasil alokasi (`http://<IP_LAN>:<APP_PORT>/`).
     - Pada re-install di folder yang sama, `APP_PORT` lama tetap dipakai (tidak melompat port karena container Nginx miliknya sendiri sedang listen).
  4. **Isolasi Port Host Berbasis Status Cloudflare Tunnel (`scripts/cbt.sh`)**:
     - **Cloudflare aktif** (`CF_TUNNEL_TOKEN` terisi dan tidak di-pause): `nginx` dijalankan hanya dari `docker-compose.yml` (**0 port dibuka ke host**); `cloudflared` meneruskan trafik internal ke `http://nginx:80`.
     - **Cloudflare tidak dipakai atau dimatikan sementara** (`CF_TUNNEL_TOKEN` kosong, atau perintah `cbt.sh config cloudflare off` / `pause`): `APP_PORT` dipastikan bebas (auto-allocate bila kosong atau bentrok), `cloudflared` dihentikan/dihapus, dan `nginx` di-recreate bersama `docker-compose.host-port.yml` sehingga port host langsung terbuka. Saat diaktifkan kembali (`cbt.sh config cloudflare` / `resume`), `nginx` ikut di-recreate tanpa override host-port sehingga port host segera tertutup kembali.
     - **Panduan Endpoint Cloudflare siap-copy**: saat instalasi dengan Cloudflare, `cbt.sh config cloudflare` (set/resume), dan `cbt.sh config show`, tampilkan dengan jelas URL origin internal Docker siap-copy (`http://<CONTAINER_NGINX>:80`, network `<COMPOSE_PROJECT_NAME>_ujian_network`, alias `http://nginx:80`) beserta peringatan agar tidak mengarahkannya ke `localhost:8080`/IP host (menghindari *connection timed out*).
     - `cbt.sh config show` menampilkan ID project/instance, status port host (`Tertutup (via Cloudflare Tunnel)` vs `<APP_PORT> (terbuka ke host)`), dan `CF Origin URL` saat Cloudflare aktif.
  5. **Rename Username Superadmin Khusus Default Admin (`cbt.sh db rename-admin`)**:
     - Tambahkan perintah `./scripts/cbt.sh db rename-admin [username_baru]` yang **hanya** mengubah username akun superadmin default (`ORDER BY id ASC LIMIT 1` pada `role = 'admin' AND deleted_at IS NULL`, `UPDATE ... WHERE id = <id> AND role = 'admin' LIMIT 1`), **bukan** seluruh akun admin lainnya.
     - Memvalidasi format & keunikan username, menaikkan `auth_version` (invalidasi sesi lama), dan membersihkan cache auth Redis (`user_auth_state:<id>`, `user_login_token:<id>`). `db reset-password` juga membaca username default admin dari DB alih-alih mengasumsikan `admin`.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `docker-compose.yml`, `docker-compose.host-port.yml` (baru), `.env.example`, `install.sh`, `scripts/cbt.sh` (`cbt_compose`, `load_env`, `do_docker_*`, `do_config_show`, `do_config_cloudflare`, `run_install`, `run_reset`, `run_backup`, `detect_default_base_url`), `docker/backup-service/server.py` (`SAFE_DB_NAME_RE`), serta suite test `scripts/tests/test_cbt_install.py` & `scripts/tests/test_rootless_podman_volumes.py`.
  - *Shared state*: `.env` akar (`0600`, memuat `COMPOSE_PROJECT_NAME`, `COMPOSE_FILE`, `APP_PORT`, `CF_TUNNEL_PAUSED`, kredensial acak), `src/.env` (`0600`), 8 *named volume* & bridge network per project Compose, serta port TCP host saat Cloudflare nonaktif.
  - *Kompatibilitas*: jalur backup/restore sidecar Python, PHP-FPM, Nginx, WebSocket, Cron, dan Podman rootless tetap bekerja identik; instalasi lama tetap terbaca karena fallback migrasi `cbt-mf` hanya aktif untuk `.env` pra-fitur.
- **Trade-off & Batasan Validasi**:
  - Membatasi simbol `DB_DATABASE` pada himpunan `-_+@^` (bukan seluruh ASCII seperti `$`, `'`, `/`, `%`, `` ` ``) sedikit mengurangi ruang simbol demi mencegah kerusakan interpolasi `.env` Docker Compose, wildcard `GRANT`, path berkas backup, dan injeksi sintaks tanpa menambah kerumitan escaping rapuh.
  - Auto port allocation hanya mendeteksi port yang sedang listen/aktif saat instalasi; jika instance lain di mesin yang sama sedang dalam keadaan *stopped* (mati), portnya terbaca bebas dan berpotensi bentrok saat instance tersebut dinyalakan kembali (dapat dicegah dengan menyalakan instance eksisting sebelum instalasi baru atau memakai `--port`).
  - Menutup port host saat Cloudflare aktif memperkecil permukaan serangan lokal/publik, tetapi membuat akses langsung via `http://<IP_LAN>:<APP_PORT>` tidak tersedia selama tunnel aktif (hingga tunnel di-pause/dimatikan sementara); serta tidak menggantikan firewall host/pengamanan akun Cloudflare.
  - Menjalankan beberapa instance di satu host menggandakan kebutuhan RAM/CPU (perlu penyesuaian `cbt.sh tune set` sesuai kapasitas mesin).
  - Validasi akan dilakukan melalui `bash -n`, suite Python `unittest` (stub + verifikasi `docker/backup-service/server.py` regex & uji multi-instance / port allocation / toggle Cloudflare), dan bila daemon container aktif, verifikasi langsung `compose config` serta operasi MariaDB dengan `DB_DATABASE` bersimbol.

---

# Sinkronisasi Dashboard & Layout Admin dengan Pengaturan Tampilan (`/admin/settings/appearance`) — disetujui 2026-12-03

- **Tujuan**: menghilangkan *hardcode* warna/font/radius pada `views/layouts/admin.php` (`#0e8a6b`, `#f4f5f6`, `#131517`, `Outfit`, `20px/14px/10px`) agar seluruh panel & dashboard Admin mengikuti Pengaturan Tampilan (`primary_color`, `secondary_color`, `text_color`, `font_family`, `border_radius`) secara konsisten dengan `layouts/proctor.php` & `layouts/student.php` pada branch `v2.0.0` (commit lokal saja).
- **Keputusan Desain (usulan)**:
  1. **Single Source of Truth Resolusi Tema (`AppearanceHelper::resolveTheme()`)**:
     - Tambahkan helper terpusat di `src/app/Libraries/AppearanceHelper.php` yang mengembalikan array siap pakai untuk layout (`primary_color`, `primary_rgb`, `brand_on_color` berbasis luminance WCAG, `secondary_color`, `text_color`, `font_family`, `font_css`, `border_radius`).
     - Seluruh layout (`layouts/admin.php`, opsional juga merapikan duplikasi `$sanitizeHex` di `layouts/proctor.php` & `layouts/student.php`) membaca dari 1 sumber yang sama.
  2. **Penerapan Token Dinamis di `views/layouts/admin.php`**:
     - **Font**: muat `assets/css/inter.css` atau `assets/css/outfit.css` sesuai `font_family` dan terapkan `--font-sans` pada `body` serta `.swal2-popup`.
     - **Warna Mode Terang (`:root`)**:
       - `--brand-base`, `--brand-rgb`, `--brand-color`, `--brand-strong` (`color-mix` 84% + hitam), `--brand-soft`, `--brand-softer`, `--brand-ring`, `--brand-on` (teks putih/gelap otomatis berdasarkan kontras warna primer), serta aksen sidebar (`--rail-hover`, `--rail-active`, `--rail-active-text`, `--rail-accent`).
       - `--bg-body` ← `secondary_color`, `--text-primary` ← `text_color`.
     - **Warna Mode Gelap (`[data-theme="dark"]`)**:
       - Pertahankan permukaan gelap netral (`#0a0b0d` / `#121417`) dan teks terang (`#eceef0`) agar keterbacaan dark mode tidak rusak bila `secondary_color`/`text_color` diatur untuk mode terang; aksen `--brand-color` / `--rail-accent` dicerahkan otomatis via `color-mix(in srgb, var(--brand-base) 78%, #ffffff)` sehingga tetap nyaman dibaca di latar gelap.
     - **Radius**: `--custom-radius` ← `border_radius`, menurunkan skala konsentris `--radius-sm` (`calc(var(--custom-radius) * 0.75)`), `--radius-md` (`var(--custom-radius)`), `--radius-lg` (`calc(var(--custom-radius) * 1.35)`).
  3. **Komponen & Grafik Dashboard (`views/admin/dashboard.php`)**:
     - Pastikan warna tombol `.btn-accent` / `.btn-primary` memakai `color: var(--brand-on, #ffffff)` agar tombol tetap terbaca bila admin memilih warna primer terang.
     - Pastikan grafik Chart.js di `admin/dashboard.php` membaca `getComputedStyle(document.documentElement).getPropertyValue('--brand-color')` sehingga ikut berubah mengikuti warna primer.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `AppearanceHelper`, `views/layouts/admin.php`, `views/admin/dashboard.php`, serta seluruh halaman turunan `extends('layouts/admin')` (termasuk `users`, `tests`, `questions`, `results`, `settings`, `kiosk`, `suspend`, `logging`).
  - *Shared state*: tabel `settings` (`primary_color`, `secondary_color`, `text_color`, `font_family`, `border_radius`), cache `setting_*` di `SettingModel`, dan CSS custom properties global (`--brand-*`, `--bg-body`, `--text-primary`, `--radius-*`, `--font-sans`).
  - *Kompatibilitas*: nilai default (`#0e8a6b`, `#f4f5f6`, `#131517`, `Outfit`, `12px`) menghasilkan tampilan identik dengan tema *"Ink & Moss"* saat ini bila admin belum mengubah Pengaturan Tampilan.
- **Trade-off & Batasan Validasi**:
  - Di mode gelap, `secondary_color` & `text_color` sengaja tidak menimpa latar/teks gelap (hanya aksen `--brand-color` yang disesuaikan) agar pilihan warna mode terang tidak merusak kontras mode gelap.
  - `color-mix()` didukung seluruh browser modern (Chrome 111+, Safari 16.2+, Firefox 113+); disediakan deklarasi fallback tepat di atasnya untuk WebView lama.
  - Pengujian otomatis (PHPUnit) akan memverifikasi `AppearanceHelper::resolveTheme()`, penyuntikan token dinamis di `layouts/admin.php`, serta ketiadaan hardcode `#0e8a6b`/`Outfit` di definisi token utama; verifikasi visual kontras di beberapa preset warna (terang & gelap) tetap perlu dicek langsung di browser.

---

# PWA-Lite Khusus Staf (Admin & Pengawas) — disetujui 2026-12-03

- **Tujuan**: menyediakan pengalaman aplikasi *installable* (`display: standalone`) untuk Admin, Guru, dan Pengawas tanpa membuat aplikasi native terpisah, tanpa overhead SSL baru, dan **0% menyentuh halaman siswa/ujian** pada branch `v2.0.0` (commit lokal saja).
- **Keputusan Desain (disetujui user 2026-12-03)**:
  1. **Manifest Dinamis (`GET /manifest-staff.webmanifest` → `PwaController::staffManifest()`)**:
     - Publik (dikecualikan dari `sessionguard` & `multilogin` di `Config\Filters`) agar browser/iOS tetap bisa membaca manifest meski sesi berakhir.
     - Membaca `app_name`, `app_description`, `primary_color`, `app_logo`/`app_favicon` dari `SettingModel` (Single Source of Truth) dengan fallback ikon PNG lokal `192x192` & `512x512` (`public/assets/icons/pwa-staff-{192,512}.png`).
     - `start_url: '/login'` (otomatis mengarahkan sesuai role `admin`/`guru`/`proctor`), `scope: '/'`, `display: 'standalone'`, `background_color: '#0b0d0f'`.
  2. **Service Worker Ultra-Tipis *Network-Only* (`src/public/sw-staff.js`)**:
     - **0% caching** untuk HTML, `/api/*`, `/student/*`, `/static/*`, token CSRF, dan sesi — menghilangkan risiko *implicit state* cache basi.
     - Hanya mencegat `request.mode === 'navigate'` untuk prefix `/admin`, `/proctor`, `/login` secara *network-only* dengan fallback halaman offline singkat (tombol manual *Coba Lagi*) bila Wi-Fi/LAN terputus; seluruh request lain dilewatkan langsung oleh browser tanpa campur tangan SW.
  3. **Registrasi & Tombol "Pasang Aplikasi" Khusus Layout Staf (`src/public/assets/cbt-pwa-staff.js`)**:
     - Hanya dimuat di `views/layouts/admin.php` dan `views/layouts/proctor.php` (tidak pernah dimuat di `student.php`, `take.php`, `static_exam_template.php`, atau `bundle/*`).
     - Mendaftarkan `/sw-staff.js` hanya bila `window.isSecureContext && 'serviceWorker' in navigator` (silent no-op di HTTP LAN), menampilkan menu **"Pasang Aplikasi"** hanya saat `beforeinstallprompt` tersedia, serta menyinkronkan `<meta name="theme-color">` dan meta `apple-mobile-web-app-*` untuk iOS.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `Config\Routes`, `Config\Filters`, `PwaController`, `public/sw-staff.js`, `public/assets/cbt-pwa-staff.js`, `public/assets/icons/pwa-staff-{192,512}.png`, `views/layouts/admin.php`, `views/layouts/proctor.php`.
  - *Shared state*: registrasi Service Worker pada origin HTTPS (terbatas pada navigasi `/admin`, `/proctor`, `/login`; `caches` sengaja tidak diisi), `SettingModel` untuk metadata manifest.
  - *Kompatibilitas*: di HTTP LAN biasa, fitur *install prompt* tidak aktif dan web berjalan identik seperti sebelumnya tanpa error; halaman siswa & Kiosk EXAMBRO 100% terisolasi.
- **Trade-off & Batasan Validasi**:
  - Memilih SW *network-only* mengorbankan *offline browsing* demi 0% risiko token CSRF basi & data ujian/monitoring stale — sesuai karakter CBT real-time.
  - Pengujian otomatis (PHPUnit) memverifikasi respons JSON/header `/manifest-staff.webmanifest`, pengecualian filter, isi *network-only* `sw-staff.js`, dan keterbatasan muat hanya di layout staf; uji *Install App* (`beforeinstallprompt` & mode `standalone`) tetap membutuhkan pengujian di browser nyata pada origin HTTPS.

---

# Standarisasi Snappy UX: Matikan Fade-In & Disiplin Skeleton Loading — disetujui 2026-12-02

- **Tujuan**: menghilangkan animasi *fade-in / staggered entrance* (`.rise`, `.animate-in*`) di seluruh dashboard Admin, Proctor, dan halaman Siswa agar perpindahan halaman terasa instan (*snappy*), serta menyediakan primitif *skeleton loading* yang cepat & disiplin di `cbt-theme.css` untuk kebutuhan pemuatan asinkron berikutnya pada branch `v2.0.0` (commit lokal saja).
- **Keputusan Desain (disetujui user 2026-12-02)**:
  1. **Matikan Semua Entrance Fade-In Animation**:
     - Di `src/public/assets/css/cbt-theme.css`: tetapkan aturan global `.rise, .animate-in, .animate-in-delay, .animate-in-delay-2 { animation: none !important; opacity: 1 !important; transform: none !important; }`.
     - Hapus `@keyframes rise` dari `views/layouts/admin.php` & `views/layouts/proctor.php`, serta `@keyframes resFadeIn` dari `views/student/exam/result.php`.
  2. **Primitif Skeleton Loading Cepat & Disiplin (`cbt-theme.css`)**:
     - Sediakan kelas utilitas `.cbt-skel`, `.cbt-skel-line`, `.cbt-skel-block`, `.cbt-skel-row`, `.cbt-skel-card` dengan sweep cepat (`1.1s`), kontras lembut adaptif light/dark (`--bg-soft` / `--bg-raised`), dan otomatis statis pada `prefers-reduced-motion: reduce`.
     - Disiplin pemakaian: hanya untuk pemuatan data asinkron nyata (bukan *fake delay* atau animasi masuk konten SSR yang sudah siap).
  3. **Penerapan Fast Skeleton, Hapus Animasi Lambat & Kebersihan Dark Mode Siswa (disetujui user 2026-12-02)**:
     - **Admin async spinners → fast skeleton**: ganti spinner pemuatan konten pada `views/admin/results/analysis.php`, `views/admin/questions/index.php` (modal preview soal), `views/admin/suspend/index.php` (modal progress), dan `views/admin/analytics.php` ke `.cbt-skel-*` yang meniru struktur kartu/tabelnya.
     - **Siswa / Ujian Statis / Kiosk Bundle → fast skeleton**: ganti spinner awal pada `views/admin/static/static_exam_template.php` dan `views/bundle/{dashboard,exam,results,review}.php` (plus primitif `.cbt-skel*` di `kiosk-bundle.css`) dengan skeleton layout cepat.
     - **Matikan animasi lambat/dekoratif**: set Chart.js `animation: false` pada `views/admin/dashboard.php`, ganti toggle tema di `views/layouts/admin.php` & `views/layouts/proctor.php` menjadi instan tanpa ripple 1,4 detik (`@keyframes ripple-expand`), serta hapus `@keyframes breathe` (`admin.php`) dan `@keyframes orb` (`logging/index.php`); pertahankan dot live-status kecil (`pulse`).
     - **Async Region progress bar**: pertahankan dim cepat (`opacity: 0.55` setelah 80ms) dan tambahkan progress bar tipis (`2px`) di atas region aktif (`[data-cbt-async-region].is-loading`, `#usersAsyncRegion.is-loading`, `.qb-async-region.is-loading`) tanpa mengganti tabel menjadi skeleton.
     - **Kebersihan dark mode siswa**: bersihkan warna terang hardcoded (`#fafbfb`, `#f3f4f6`, `#fef3c7`, `#fee2e2`) di `views/student/dashboard.php` agar merujuk ke token semantik `cbt-theme.css`.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `cbt-theme.css`, `layouts/admin.php`, `layouts/proctor.php`, `student/exam/result.php`, serta seluruh 30+ view Admin/Proctor yang masih membawa class `.rise` di markup (tetap kompatibel tanpa error karena `.rise` menjadi no-op).
  - *Trade-off & Batasan Validasi*: menghilangkan efek masuk bertahap (*staggered choreography*) mengorbankan estetika transisi lambat demi responsivitas instan (hemat hingga ~600–780ms *perceived latency* pada tiap navigasi); verifikasi visual di browser nyata tetap dibutuhkan untuk melihat hasil render langsung.

---

# Standarisasi Theme & Dark Mode Single Source of Truth (`cbt-theme.css` / `cbt-theme.js`) — disetujui 2026-12-02

- **Tujuan**: menghilangkan *implicit state* tema/dark-mode yang tersebar di 4 sistem terpisah (Admin, Proctor, Siswa Web/Ujian, Kiosk EXAMBRO) sehingga seluruh permukaan membaca 1 sumber kebenaran token & skin komponen, siswa mendapatkan dark mode native yang rapi, dan Kiosk EXAMBRO tidak lagi mengalami kontras rusak pada dialog SweetAlert2/komponen global pada branch `v2.0.0` (commit lokal saja).
- **Keputusan Desain (disetujui user 2026-12-02)**:
  1. **Single Source of Truth Token & Skin (`src/public/assets/css/cbt-theme.css` + `src/public/assets/cbt-theme.js`)**:
     - `cbt-theme.css` mendefinisikan token semantik tunggal untuk `:root` (light) dan `:root[data-theme="dark"], :root[data-kiosk-theme="dark"]` (dark), memetakan alias token lama siswa (`--color-background`, `--color-surface`, `--color-text`, `--color-text-muted`) dan kiosk (`--kiosk-bg`, `--kiosk-card`, `--kiosk-ink`, `--kiosk-muted`, `--kiosk-border`, `--kiosk-surface-2`), serta menyatukan skin komponen global (`.swal2-*`, Bootstrap dark surfaces `.card`/`.modal-content`/`.dropdown-menu`/`.form-control`/`.form-select`/`.btn-close`, dan backdrop putih aman untuk `<img>` soal/opsi di dark mode).
     - `cbt-theme.js` menyediakan helper tunggal `window.CbtTheme` (`get`, `apply`, `toggle`, `bindToggle`) yang menyinkronkan `localStorage` (`theme`), atribut `data-theme`, dan event `kiosk_theme_changed` dari APK.
  2. **Integrasi Lintas Permukaan Web & Dark Mode Siswa**:
     - Muat `cbt-theme.css` di `views/layouts/admin.php`, `views/layouts/proctor.php`, `views/layouts/student.php`, `views/student/exam/take.php`, dan `views/admin/static/static_exam_template.php`; hapus duplikasi aturan `.swal2-*` di `admin.php` & `proctor.php`.
     - Tambahkan toggle dark mode ringan pada navbar `views/layouts/student.php` dan header ruang ujian `views/student/exam/take.php` (serta dukungan token dark mode pada `public/assets/exam-app.css`).
  3. **Penyelarasan Kiosk EXAMBRO (`kiosk-bundle.css` & `KioskAccessibility.kt`)**:
     - Tambahkan dukungan token `[data-theme="dark"], [data-kiosk-theme="dark"]` serta skin `.swal2-*` yang konsisten di `public/assets/kiosk-bundle.css` (sehingga APK lama maupun baru otomatis konsisten saat bundle disinkronkan).
     - Perbarui `cbt-kiosk-app/.../KioskAccessibility.kt`: `buildWebViewThemeScript(isDark)` menyetel **kedua** atribut `data-theme` dan `data-kiosk-theme`, serta melengkapi `.swal2-popup` gelap di `WEBVIEW_DARK_CSS` sebagai fallback aman.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `cbt-theme.css`, `cbt-theme.js`, `views/layouts/admin.php`, `views/layouts/proctor.php`, `views/layouts/student.php`, `views/student/exam/take.php`, `views/admin/static/static_exam_template.php`, `public/assets/exam-app.css`, `public/assets/kiosk-bundle.css`, `cbt-kiosk-app/.../KioskAccessibility.kt`.
  - *Shared state*: `localStorage.theme`, atribut DOM `html[data-theme]` & `html[data-kiosk-theme]`, custom event `kiosk_theme_changed`, serta CSS custom properties global (`--bg-*`, `--text-*`, `--color-*`, `--kiosk-*`).
  - *Kompatibilitas*: warna brand dinamis dari `SettingModel` (`--color-primary`, `--brand-color`, `--custom-radius`) tetap menimpa default `cbt-theme.css` karena disuntik di `<style>` inline setelah `<link cbt-theme.css>`; APK Kiosk lama yang hanya menyetel `data-kiosk-theme="dark"` tetap langsung ter-cover.
- **Trade-off & Batasan Validasi**:
  - Memusatkan skin SweetAlert2 & Bootstrap dark surface di `cbt-theme.css` memakai `!important` pada properti warna/surface tertentu agar menang atas stylesheet bawaan SweetAlert2 & `WEBVIEW_DARK_CSS` APK lama; urutan `<link>` harus selalu setelah Bootstrap/SweetAlert2 dan sebelum `<style>` halaman.
  - Pengujian otomatis (PHPUnit) memverifikasi keterhubungan `cbt-theme.css`/`cbt-theme.js` di seluruh layout, ketiadaan duplikasi `.swal2-popup` tanpa `background`, serta konsistensi atribut `data-theme` + `data-kiosk-theme` di `kiosk-bundle.css` & `KioskAccessibility.kt`; verifikasi visual kontras di browser & WebView Android nyata tetap perlu dicek langsung.

---

# Standarisasi Page Refresh, Auto-Reload & Async Region — disetujui 2026-12-02

- **Tujuan**: menghilangkan *auto-reload* mendadak tanpa aksi user, menyamakan pola pembaruan halaman Admin (in-place / async region tanpa full reload), dan menstandarisasi transisi reload/redirect yang memang wajib di ruang ujian agar UX konsisten pada branch `v2.0.0` (commit lokal saja).
- **Keputusan Desain (disetujui user 2026-12-02)**:
  1. **Hapus Auto-Reload Mendadak (Kategori 1)**:
     - `views/admin/suspend/index.php`: hapus `setTimeout(() => window.location.reload(), 1500)` saat `fetchAttempts()` mengembalikan array kosong (`data.length === 0`); tampilkan empty-state di modal secara tenang. Jika terjadi mutasi di modal (`resetAttemptStrikes` / `deleteAttempt`), tandai dirty agar ringkasan baris terkait bisa disegarkan tanpa reload mendadak saat membuka modal.
     - `views/admin/settings/backup.php`: saat timer countdown Step-Up Vault mencapai `00:00`, hentikan interval tanpa `window.location.reload()`, tampilkan banner/state *"Sesi Vault Berakhir"* + tombol manual **"Buka Ulang Vault"** (server tetap menegakkan otorisasi step-up pada submit).
  2. **Konversi Aksi AJAX ke In-Place / Async Region (Kategori 2a)**:
     - `views/admin/users/index.php`: ganti `window.location.reload()` pada *Bulk Assign Grup* dan pasca-*Import Siswa* (tombol Selesai & event `hidden.bs.modal`) dengan `navigateUsers(window.location.href, { fromPopState: true })` (plus sinkronkan `<option>` dropdown filter grup bila membuat grup baru) serta reset state modal import.
     - `views/admin/kiosk/devices.php`: ganti `setTimeout(() => window.location.reload(), 800)` setelah *Buka Kunci Perangkat* dengan penghapusan baris perangkat & pembaruan counter secara in-place di Alpine (menampilkan empty-state saat 0).
     - `views/admin/tests/index.php`: ganti `window.location.reload()` setelah AJAX *Generate / Hapus Halaman Statis* dengan pembaruan async region (`navigateTests(window.location.href, { fromPopState: true })`) agar scroll, filter, dan notifikasi sukses tetap utuh.
  3. **Standarisasi Async Region di Halaman Daftar Admin (Kategori 2b)**:
     - Migrasikan filter dropdown `onchange="this.form.submit()"`, pencarian, reset filter, dan pagination pada `views/admin/modules/index.php`, `views/admin/subjects/index.php`, dan `views/admin/tests/index.php` ke pola async partial swap (`#modulesAsyncRegion`, `#subjectsAsyncRegion`, `#testsAsyncRegion` + `history.pushState` + `popstate` + fallback navigasi penuh bila fetch gagal) konsisten dengan `users/index.php` & `questions/index.php`.
  4. **Standarisasi Transisi Wajib di Ruang Ujian & Maintenance (Kategori 3 & 4)**:
     - Seragamkan jeda reload pasca-unban (`approved` / `superseded` / `already_resolved`) menjadi `1200ms` dan set `window.isSubmitting = true` sebelum `window.location.reload()` di `views/student/exam/take.php`, `public/assets/exam-app.js`, dan `views/bundle/exam.php` agar anti-cheat tidak terpicu saat transisi.
     - Saat *mode drift* (`dynamic` ↔ `static`) pada `take.php`, `exam-app.js`, dan `static_exam_template.php`, tampilkan indikator transisi singkat (*"Mode ujian diperbarui, mengalihkan..."*, ~`800ms`) + `window.isSubmitting = true` sebelum redirect.
     - Pertahankan `docker/nginx/html/errors/maintenance.html` auto-redirect saat pulih (dengan pesan jelas) dan `views/auth/maintenance.php` tetap manual (tombol *Kembali ke Login*), serta pertahankan tombol manual reload pada error page, `student/dashboard.php`, dan `settings/index.php` (Reset Sistem).
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `views/admin/suspend/index.php`, `views/admin/settings/backup.php`, `views/admin/users/index.php`, `views/admin/kiosk/devices.php`, `views/admin/tests/index.php`, `views/admin/modules/index.php`, `views/admin/subjects/index.php`, `views/student/exam/take.php`, `public/assets/exam-app.js`, `views/bundle/exam.php`, dan `views/admin/static/static_exam_template.php`.
  - *Shared state*: `history.pushState` / `popstate` URL query filter di halaman daftar Admin, state modal & CSRF token halaman saat mutasi AJAX, state Alpine `kioskDevices`, serta guard `window.isSubmitting` dan anti-cheat di ruang ujian.
  - *Kompatibilitas*: seluruh endpoint controller tetap mengembalikan HTML/JSON yang sama; bila fetch async region gagal (mis. 401/network/redirect ke login), fallback langsung ke navigasi penuh `window.location.href` sehingga tidak ada jalan buntu.
- **Trade-off & Batasan Validasi**:
  - Menunda redirect *mode drift* ~800ms demi notifikasi visual menambah latensi transisi sub-detik, tetapi mencegah siswa mengira halaman mengalami crash/glitch; menahan auto-reload vault di `backup.php` menjaga input admin tetap utuh, dengan jaminan keamanan tetap di sisi server.
  - Pengujian otomatis (PHPUnit) memverifikasi kontrak perilaku view/JS (ketiadaan reload terlarang di `suspend`/`backup`/`users`/`devices`/`tests`, keberadaan async region di `modules`/`subjects`/`tests`, serta guard `isSubmitting` & transisi di ruang ujian); interaksi DOM riil & *history navigation* di browser tetap membutuhkan verifikasi manual di browser nyata.

---

# Standarisasi Implicit State Presence, Polling & Header API (`/api/*`) — disetujui 2026-12-02

- **Tujuan**: menghilangkan *implicit state*, *double-write* Redis `active_sessions`, *magic number* interval/TTL yang tersebar, serta duplikasi/pembengkakan header HTTP (~1,5 KB) pada `/api/keep-alive` & `/api/*` agar margin skalabilitas 500 → 1.500+ siswa serentak jauh lebih lega pada branch `v2.0.0` (commit lokal saja).
- **Keputusan Desain (disetujui user 2026-12-02)**:
  1. **Single Source of Truth Backend (`src/app/Libraries/PresencePolicy.php`) & Hapus Double-Write `AuthFilter`**:
     - Satukan seluruh konstanta presence/online ke `PresencePolicy`: `ONLINE_WINDOW_SECONDS = 300`, `SESSION_TOUCH_INTERVAL_SECONDS = 60`, `DB_SYNC_INTERVAL_SECONDS = 30`, `WS_PRESENCE_FRESH_SECONDS = 90`, `KIOSK_ONLINE_FRESH_SECONDS = 30`, `KIOSK_STALE_FRESH_SECONDS = 75`, `QUEUE_DEAD_SECONDS = 45`.
     - Ganti seluruh literal hardcoded pada `SessionGuardFilter`, `SyncController`, `AuthController`, `QueueController`, `LiveController`, `LoggingController`, dan `StateRegistry` agar merujuk ke `PresencePolicy`.
     - Hapus `zAdd('active_sessions')` dan `zRemRangeByScore('active_sessions', ...)` per-request dari `AuthFilter.php` karena `SessionGuardFilter` sudah men-throttle update tiap 60 detik; pindahkan cleanup `zRemRangeByScore` terpusat ke dalam lock 30 detik di `SyncController::keepAlive()` (selain pengecekan kapasitas login di `AuthController` & `QueueController`). Perbaiki komentar usang di `SyncController.php:21`.
  2. **Standarisasi Interval Polling di `FrontendConfig` (`window.APP_CONFIG.polling`) sesuai Profil Beban**:
     - **High fan-out (siswa)**: `keep_alive_student_ms = 60000` (seragam di dashboard & halaman lain; menurunkan beban puncak 1.500 siswa di dashboard dari 150 RPS → 25 RPS), `exam_fallback_status_ms = 15000`, `exam_fallback_sync_ms = 60000`, `queue_poll_ms = 5000`.
     - **Low fan-out (admin/pengawas)**: `keep_alive_staff_ms = 60000`, `access_request_dashboard_ms = 10000`, `access_request_default_ms = 20000`, `proctor_live_fallback_ms = 10000`, `proctor_periodic_resync_ms = 45000`, `kiosk_live_poll_ms = 10000`, `kiosk_outage_poll_ms = 60000`.
     - **Ambang staleness & scheduler defaults**: ekspos `kiosk_online_fresh_ms` (`30000`) & `kiosk_stale_fresh_ms` (`75000`) dari `PresencePolicy`, serta `hidden_ms = 180000` & `idle_after_ms = 120000`. Pertahankan key flat lama (`keep_alive_ms`, `queue_poll_ms`, `proctor_poll_ms`) untuk kompatibilitas file HTML statis lama.
     - Perbarui seluruh pemanggil agar membaca `window.APP_CONFIG` (dengan fallback aman): `views/layouts/student.php`, `views/layouts/admin.php`, `views/layouts/proctor.php`, `views/layouts/_access_request_notifier.php`, `views/proctor/live.php`, `views/admin/kiosk/live.php`, `views/admin/static/static_exam_template.php`, `views/auth/queue.php`, dan `public/assets/activity-polling.js`.
  3. **Perampingan & Penghapusan Duplikasi Header HTTP Khusus `/api/*` (LAN, Windows Launcher, & Cloudflare-friendly)**:
     - Di `src/app/Config/Filters.php`: kecualikan `api/*` dari filter `secureheaders` HTML penuh (yang menduplikasi header Nginx dan menyebabkan konflik `Referrer-Policy`), namun tetap jaga header minimal JSON (`X-Content-Type-Options: nosniff`, `Cache-Control: no-store` pada `/api/keep-alive`, serta `X-CSRF-TOKEN` dari `csrfheader`) agar jalur tanpa Nginx seperti Windows Launcher tetap terlindungi.
     - Di `docker/nginx/default.conf`: tambahkan blok `location ^~ /api/` (mempertahankan maintenance flag gate `.maintenance_deps` & `.maintenance_manual` sama seperti `location /`) yang langsung `fastcgi_pass php:9000` ke `index.php` dengan header minimal (`X-Content-Type-Options: nosniff`, `Content-Security-Policy: default-src 'none'`, `Referrer-Policy: strict-origin-when-cross-origin`), sehingga CSP halaman HTML (~450 byte) & header duplikat tidak lagi dikirim di setiap request `/api/*`.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `PresencePolicy`, `AuthFilter`, `SessionGuardFilter`, `SyncController`, `AuthController`, `QueueController`, `LiveController`, `LoggingController`, `StateRegistry`, `FrontendConfig`, `Config\Filters`, `docker/nginx/default.conf`, serta 8 file view/JS layout & live monitoring.
  - *Shared state*: Redis sorted set `active_sessions`, `last_db_sync_time`, `sync_lock`, session `active_session_synced_at`, tabel `users.last_active_at`, `window.APP_CONFIG`, serta header response Nginx/CI4.
  - *Kompatibilitas*: perilaku antrean login (`max_concurrent_connections`), daftar User Online di Log, fallback `http_recent` di Pengawas Live, serta rotasi `X-CSRF-TOKEN` di `activity-polling.js` tetap dipertahankan; file HTML ujian statis lama tetap berfungsi melalui fallback literal JS.
- **Trade-off & Batasan Validasi**:
  - Interval `keep-alive` dashboard siswa 60 detik menurunkan beban puncak PHP-FPM 6x, dengan trade-off deteksi pasif saat siswa diam total di dashboard (tanpa klik) bila akunnya di-ban/multi-login bergeser dari maks 10 detik menjadi maks 60 detik (saat klik tetap terdeteksi instan).
  - Pengujian otomatis (PHPUnit) harus memverifikasi konstanta `PresencePolicy`, ketiadaan write `active_sessions` per-request di `AuthFilter`, cleanup terpusat di `SyncController`, struktur `FrontendConfig::get()['polling']`, dan header response `/api/keep-alive` di CI4; verifikasi ukuran header riil di wire LAN (`curl -i`) & Nginx container tetap membutuhkan uji pada runtime Docker/browser nyata.

---

# Pembuatan Grup Inline & Bulk Assign Grup pada Manajemen Pengguna — disetujui 2026-12-02

- **Tujuan**: menghilangkan kebutuhan bolak-balik ke `/admin/groups` ketika admin lupa membuat grup sebelum mengimpor atau menambah siswa, sekaligus memudahkan pengelompokan siswa yang sudah terlanjur diimpor tanpa grup pada branch `v2.0.0` (commit lokal saja).
- **Keputusan Desain (disetujui user 2026-12-02)**:
  1. **Buat Grup Langsung di Modal Import Siswa (`#importModal` & `UserController::import()`)**:
     - Tambah opsi `+ Buat Grup / Kelas Baru...` (`group_id = "new"`) beserta input `new_group_name` di modal impor siswa.
     - `UserController::import()` memanggil `GroupModel::findOrCreateByName()` (normalisasi spasi, pencocokan *case-insensitive*, reaktivasi grup soft-deleted/nonaktif, + audit log `ActivityLogModel`) lalu memakai ID grup tersebut sebagai grup cadangan `StudentImporter`.
     - Saat `group_id` dikosongkan, tampilkan pengingat ringan non-blokir di modal (admin tetap bisa langsung klik Mulai Impor bila Excel sudah memakai kolom `GROUP`).
  2. **Aksi Massal "Masukkan ke Grup" + Filter "Tanpa Grup" (`/admin/users`)**:
     - Tambah filter `group_filter` (`''`, `'none'` untuk *Tanpa Grup*, atau ID grup) pada `UserController::index()` dan toolbar `/admin/users` (terintegrasi dengan navigasi asinkron `#usersAsyncRegion`).
     - Tambah endpoint `POST /admin/users/bulk-assign-group` (`UserController::bulkAssignGroup()`) dengan dukungan memilih grup yang ada atau `+ Buat Grup Baru` (`group_id = "new"`), pilihan mode **`add` (default: tambahkan ke grup)** atau **`replace` (ganti grup lama)**, transaksi DB, invalidasi cache `student_dashboard_tests_{uid}`, dan audit log `ActivityLogModel`.
  3. **Quick-Create Grup AJAX di Form Tambah/Edit User (`views/admin/users/form.php`)**:
     - Tambah endpoint Admin-only `POST /admin/groups/quick-store` (`GroupController::quickStore()`) yang mengembalikan JSON grup baru/reaktif + token CSRF terbaru.
     - Tombol `+ Grup Baru` di panel Keanggotaan Grup membuka dialog SweetAlert2, langsung menambahkan & mencentang grup baru di checklist tanpa meninggalkan form.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `Config\Routes`, `GroupModel`, `Admin\GroupController`, `Admin\UserController`, `views/admin/users/index.php`, `views/admin/users/form.php`, dan `ActivityLogModel`.
  - *Shared state*: MariaDB (`groups`, `user_groups`, `activity_logs`), CI4 cache (`student_dashboard_tests_*`), serta token CSRF halaman saat permintaan AJAX.
  - *Kompatibilitas*: seluruh alur impor siswa lama (kolom `GROUP` di `.xlsx`, grup cadangan existing, maupun tanpa grup) tetap kompatibel penuh; seluruh rute berada di dalam grup `role:admin`.
- **Trade-off & Batasan Validasi**:
  - Pencocokan nama grup secara *case-insensitive* + normalisasi spasi mencegah duplikat seperti `XII IPA 1` vs `xii  ipa 1`, namun variasi tanda baca (mis. `XII-IPA-1` vs `XII IPA 1`) tetap dianggap nama berbeda.
  - Validasi dilakukan dengan PHPUnit SQLite3 in-memory untuk `GroupModel::findOrCreateByName()`, `GroupController::quickStore()`, `UserController::index()` (filter `Tanpa Grup` & per-grup), `UserController::import()` (`group_id=new`), dan `UserController::bulkAssignGroup()` (mode `add`/`replace` + cache invalidation + audit log); interaksi SweetAlert2/Select2 dan navigasi asinkron perlu diverifikasi di browser fisik.

---

# Automasi Installer Linux Terminal (`install.sh` & `cbt.sh install`) — disetujui 2026-12-02

- **Tujuan**: menyetarakan kemudahan instalasi Linux dengan Windows Portable melalui terminal (tanpa input kredensial DB/Redis/container manual berulang) sekaligus menghilangkan risiko *default/weak credentials* dengan auto-generate sandi kriptografis yang tersimpan di `.env` & `src/.env` (`chmod 0600`) pada branch `v2.0.0` (commit lokal saja).
- **Keputusan Desain (disetujui user 2026-12-02)**:
  1. **Automasi Penuh Kredensial Internal & Pencegahan Sandi Lemah (`scripts/cbt.sh`)**:
     - Nilai teknis (`DB_DATABASE=cbt-mf`, `DB_USERNAME=cbt_user`, `CONTAINER_PREFIX=ujian`, `DB_PASSWORD`, `MYSQL_ROOT_PASSWORD`, `REDIS_PASSWORD`, `INTRUDER_TOKEN`, `BACKUP_SERVICE_SECRET`) otomatis di-generate secara kriptografis (48–64 hex) saat instalasi baru dan otomatis dipertahankan dari `.env` lama saat re-install.
     - Sandi Admin yang diketik manual divalidasi minimal 8 karakter, tidak boleh sama dengan username Admin, dan menolak daftar sandi lemah/default umum (`admin`, `admin123`, `password`, `12345678`, dll.). Mengosongkan input sandi Admin otomatis men-generate sandi kuat 16 karakter (huruf besar, kecil, angka tanpa karakter ambigu) dan menampilkannya di ringkasan akhir.
     - Auto-detect IP LAN server sebagai default `app.baseURL` (fallback `http://localhost:8080/` atau nilai `src/.env` lama) serta normalisasi trailing slash `/`.
  2. **Tiga Mode Instalasi di `scripts/cbt.sh install`**:
     - **Default (Mode Cepat)**: 0 pertanyaan DB/Redis/prefix; hanya menanyakan Base URL (Enter = default auto-detect), akun Admin (Enter pada sandi = auto-generate kuat), dan Cloudflare Tunnel Token (opsional).
     - **Zero-Prompt (`--auto` / `-y`)**: tanpa prompt sama sekali dan tanpa `pause`, mendukung flag opsional `--url`, `--admin-user`, `--admin-pass`, `--cf-token`, `--prefix`, `--dbname`, `--dbuser`.
     - **Mode Kustom (`--custom`)**: mempertahankan seluruh prompt manual (nama DB, user DB, prefix container, sandi DB [Enter = auto-generate], Redis, Cloudflare, Base URL, Admin) untuk kebutuhan multi-instance/sysadmin.
  3. **Entrypoint Root (`./install.sh`)**:
     - Skrip tipis di root repositori yang memeriksa ketersediaan runtime container (`docker`/`podman` + compose); jika belum terpasang memberi panduan instalasi singkat tanpa mengeksekusi skrip eksternal diam-diam, lalu meneruskan seluruh argumen ke `scripts/cbt.sh install "$@"`.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `install.sh`, `scripts/cbt.sh` (`run_install`, registry `CMD`), serta pengujian `scripts/tests/test_cbt_install.py`, `test_cbt_db_unban.py`, dan `test_rootless_podman_volumes.py`.
  - *Shared state*: `.env` akar (`0600`), `src/.env` (`0600`), `.runtime/nginx/html/errors/{403,404}.html`, dan volume MariaDB/Redis/config container.
  - *Kompatibilitas*: seluruh subperintah `scripts/cbt.sh` lain (`docker`, `config`, `db`, `migrate`, `tune`, `backup`, `reset-install`) dan jalur Podman rootless tetap menggunakan struktur `.env` yang sama.
- **Trade-off & Batasan Validasi**:
  - Memilih installer terminal (bukan Web Setup Wizard) tetap membutuhkan akses shell Linux, tetapi menutup risiko jendela setup terbuka di jaringan LAN/publik/VPS sebelum akun Admin terbentuk.
  - Menolak sandi Admin < 8 karakter atau sandi umum menambah sedikit syarat saat input manual, tetapi menekan risiko kompromi akun Admin sejak hari pertama pemasangan.
  - Validasi dilakukan dengan `bash -n` (cek sintaks saja) dan suite Python `unittest` dengan stub `docker` untuk menguji mode `--auto`, mode cepat, mode `--custom`, penolakan sandi lemah, normalisasi URL, izin file `0600`, dan reuse `.env`; pemasangan penuh terhadap daemon Docker/Podman & MariaDB live tetap perlu diverifikasi di host ber-container.

---

# Optimasi & Peningkatan Pengaturan Logo & Tampilan (`/admin/settings/appearance`) — disetujui 2026-12-02

- **Tujuan**: mempercepat muat aset visual di perangkat siswa (optimasi gambar otomatis & dukungan WebP), mencegah konfigurasi warna/tipografi rusak via validasi ketat server + sanitasi render, serta meningkatkan pengalaman kustomisasi tema dengan preset 1-klik, indikator kontras WCAG AA, dan pratinjau langsung 2-tab (`Login` | `Ujian`) pada branch `v2.0.0` (commit lokal saja).
- **Keputusan Desain (disetujui user 2026-12-02)**:
  1. **Optimasi Gambar Otomatis & Validasi Server (`App\Libraries\AppearanceHelper`, `Admin\SettingController`)**:
     - Izinkan format `.webp` untuk `app_logo`, `app_favicon`, dan `login_background`.
     - Resize & kompresi gambar raster otomatis via PHP GD saat upload (SVG & ICO tetap utuh; SVG tetap melalui `sanitizeSvg()`): `login_background` maks `1920px` (kualitas 82), `app_logo` maks `512px` (transparansi dipertahankan), `app_favicon` maks `128px` (transparansi dipertahankan), dengan fallback aman menyimpan file asli bila GD tidak tersedia/gagal.
     - Validasi & sanitasi server pada section `appearance`: `primary_color`/`secondary_color`/`text_color` wajib `#RRGGBB` (fallback default *Ink & Moss* `#0b7d60`, `#f4f5f6`, `#131517` agar lolos WCAG AA ≥ 4.5:1 terhadap teks putih), `border_radius` di-clamp `[0..24]`, `font_family` whitelist `['Inter', 'Outfit']`.
     - Sanitasi nilai warna sebelum `sscanf` di `views/layouts/student.php` dan `views/auth/login.php` via `AppearanceHelper`.
  2. **Theme Customizer, Preset & Cek Kontras WCAG (`views/admin/settings/sections/appearance.php`)**:
     - 5 preset tema 1-klik (*Ink & Moss* [default], *Biru Akademik*, *Indigo*, *Marun*, *Slate*) + tombol lokal **Default Tampilan** (hanya mengisi ulang input tema tanpa mereset grup sistem lain).
     - Input kode warna HEX editable 2-arah (sinkron dengan color picker & dirty tracker).
     - Indikator kontras **WCAG AA** real-time untuk *Teks vs Latar* (≥ 4.5:1) dan *Tombol Utama vs Teks Putih* (≥ 4.5:1).
  3. **Upload Tile & Pratinjau Langsung 2-Tab (`Login` | `Ujian`)**:
     - Pratinjau file lokal instan (`URL.createObjectURL`) saat memilih file pada tile upload + info ukuran file & validasi ukuran awal di klien.
     - Pratinjau langsung 2-tab (**Halaman Ujian** | **Halaman Login**) yang menampilkan `app_logo` asli, `login_background` asli, `app_name`, `font_family` asli (muat `inter.css` khusus di section `appearance`), `border_radius`, dan ketiga warna secara real-time.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `App\Libraries\AppearanceHelper`, `Admin\SettingController`, `views/admin/settings/index.php`, `views/admin/settings/sections/appearance.php`, `views/layouts/student.php`, dan `views/auth/login.php`.
  - *Shared state*: MariaDB (`settings`, `activity_logs`), CI4 cache (`setting_*`), filesystem (`public/uploads/*`).
  - *Kompatibilitas*: nilai warna/aset lama yang sudah tersimpan di DB tetap dipakai apa adanya; default *Ink & Moss* hanya berlaku untuk instalasi baru, nilai invalid, atau klik reset tampilan.
- **Trade-off & Batasan Validasi**:
  - Kompresi GD menambah sedikit beban CPU (~50–200 ms) hanya pada saat admin mengunggah gambar, tetapi memangkas ukuran berkas secara signifikan untuk ratusan siswa yang memuat halaman login/ujian.
  - Validasi PHPUnit mencakup sanitasi warna/font/radius, kalkulasi kontras WCAG, resize & kompresi nyata PHP GD (JPEG/PNG/WebP), serta `SettingController::update('appearance')`; tampilan pratinjau 2-tab, instant file preview, dan responsivitas CSS perlu diverifikasi di browser fisik.

---

# Admin Anti-Overload & Skala Besar (Scope Switcher, Arsip & Index DB) — disetujui 2026-12-02

- **Tujuan**: mencegah *information overload* bagi Admin ketika jumlah ujian, modul, dan soal tumbuh hingga puluhan ribu (akibat *strict ownership* antar-guru dan akumulasi lintas semester) sekaligus menyiapkan performa query database pada branch `v2.0.0` (commit lokal saja).
- **Keputusan Desain (disetujui user 2026-12-02)**:
  1. **Scope Switcher & Filter Guru khusus Admin (default: `Milik Saya`)**:
     - Berlaku pada 4 menu: **Modul** (`/admin/modules`), **Subjek** (`/admin/subjects`), **Bank Soal** (`/admin/questions`), dan **Ujian** (`/admin/tests`).
     - Admin mendapatkan toggle **`Milik Saya` (`scope=mine`, default)** | **`Semua Pembuat` (`scope=all`)** plus dropdown filter pembuat (`owner_id`) saat `scope=all` (dan pencarian `q` yang konsisten di keempat menu).
     - Saat `owner_id` dipilih secara eksplisit, otomatis aktifkan `scope=all` untuk `owner_id` tersebut.
     - Role `guru` tetap terkunci keras (*strict ownership*) ke `actorUserId()` dan mengabaikan parameter `scope` / `owner_id` dari query string.
  2. **Fitur Arsip (`archived_at`) pada Ujian & Modul**:
     - Tambah migrasi kolom nullable `archived_at DATETIME NULL` pada tabel `tests` dan `modules` (plus `allowedFields` di `TestModel` & `ModuleModel`).
     - Tambah aksi **Arsipkan** (`POST /admin/tests/archive/{id}`, `POST /admin/modules/archive/{id}`) dan **Pulihkan dari Arsip** (`POST /admin/tests/unarchive/{id}`, `POST /admin/modules/unarchive/{id}`) dengan pemeriksaan `canAccessOwnedResource()` + audit log `ActivityLogModel`.
     - Tab/filter **`Aktif` (default, `archived_at IS NULL`)** vs **`Arsip` (`archived_at IS NOT NULL`)** pada Daftar Ujian & Daftar Modul.
     - **Guardrail perilaku data terarsip**:
       - Ujian yang diarsipkan otomatis dinonaktifkan (`is_enabled = 0`) agar tidak muncul di dashboard siswa baru, namun seluruh `test_attempts`, `test_logs`, nilai, dan laporan di `ReportController` / `ResultController` tetap utuh dan dapat dibuka.
       - Modul yang diarsipkan tidak muncul di dropdown pembuatan subjek/set soal baru, namun soal & ujian lama yang sudah memakainya tetap utuh dan tidak rusak.
  3. **Optimasi Index Database untuk Puluhan Ribu Soal**:
     - Tambah migrasi index komposit idempoten (cek `information_schema.STATISTICS` dulu):
       - `tests`: `idx_tests_owner_active_archived (user_id, deleted_at, archived_at, id)`
       - `modules`: `idx_modules_owner_active_archived (user_id, deleted_at, archived_at, id)`
       - `subjects`: `idx_subjects_owner_deleted (user_id, deleted_at, id)`
       - `questions`: `idx_questions_subject_deleted (subject_id, deleted_at, id)`
     - Tambah `FULLTEXT INDEX ft_questions_text (description)` pada kolom teks soal aktual (`questions.description`, bukan `question_text` yang ada di `test_logs`), dan gunakan pencarian `MATCH(questions.description) AGAINST(? IN BOOLEAN MODE)` (dengan fallback aman ke `LIKE` untuk kata < 3 karakter, simbol khusus, atau driver non-MySQL/SQLite saat test) di `QuestionController::index()`.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `Config\Routes`, `Admin\ModuleController`, `Admin\SubjectController`, `Admin\QuestionController`, `Admin\TestController`, `ModuleModel`, `TestModel`, `views/admin/modules/index.php`, `views/admin/subjects/index.php`, `views/admin/questions/index.php`, `views/admin/tests/index.php`, serta `ActivityLogModel`.
  - *Shared state*: MariaDB (`tests`, `modules`, `subjects`, `questions`, `activity_logs`), CI4 cache (`test_details_*`, `student_dashboard_tests_*` diinvalidasi saat `archive`/`unarchive` ujian).
  - *Kompatibilitas*: `ReportController`, `ResultController`, `ItemAnalysisController`, dan riwayat siswa tetap membaca ujian terarsip (karena `archived_at` terpisah dari `deleted_at`).
- **Trade-off & Batasan Validasi**:
  - Default `scope=mine` bagi Admin membuat layar harian bersih tanpa banjir data guru lain, dengan *trade-off* Admin butuh 1 klik ke `Semua Pembuat` ketika ingin mengaudit/mencari ujian milik guru lain.
  - `FULLTEXT INDEX` MariaDB mempercepat pencarian pada puluhan ribu `LONGTEXT` soal secara drastis dibanding `LIKE '%...%'`, namun kata pendek (< 3 karakter) atau simbol khusus tetap memerlukan fallback `LIKE`.
  - Validasi dilakukan dengan PHPUnit (isolasi `scope`/`owner_id` Admin vs Guru, siklus `archive`/`unarchive` + invalidasi cache + audit log, serta fallback pencarian) dan verifikasi migrasi di MariaDB live saat container aktif.

---

# Refactor Menu Pengaturan Sub-Pages & Hardening Implicit State — disetujui 2026-12-02

- **Tujuan**: memecah halaman monolitik `/admin/settings` menjadi sub-page terisolasi per kategori, menyambungkan opsi pengaturan yang sebelumnya tidak terbaca/tersembunyi, serta menuntaskan *implicit state* pada simpan, upload, reset, dan clear cache.
- **Keputusan Desain**:
  1. **Struktur Navigasi Sub-Page (`/admin/settings/{section}`)**:
     - Pecah ke 5 sub-page dengan sidebar rail yang sama: `website`, `appearance`, `exam`, `security`, `system` (konsisten dengan `tmf-migration` dan `backup` yang sudah sub-page). `/admin/settings` mengarah ke `website` (atau merender `website` sebagai default).
     - `POST /admin/settings/{section}` hanya memvalidasi dan menyimpan key milik `{section}` tersebut (`SECTION_KEYS` & `BOOLEAN_KEYS` terisolasi per section), lalu redirect kembali ke `/admin/settings/{section}` yang sama.
     - View dipecah menjadi layout wrapper/rail bersama + 5 view parsial per section (menggantikan 1 file 1.718 baris).
  2. **Perbaikan & Penambahan Opsi**:
     - **Default Ujian (`exam`)**: tambah dukungan tipe `float` di `SettingModel::getValue()`/`KEY_META` untuk `default_score_right`, `default_score_wrong`, `default_score_unanswered` (agar nilai `step="0.5"` tidak terpotong menjadi `int`); sambungkan seluruh default ujian (`default_duration`, `default_passing_grade`, `default_score_*`, `mcma_partial_score`, `default_random_questions`, `default_random_answers`, `auto_submit`) ke `TestController::create()` dan prefill `views/admin/tests/form.php`.
     - **Keamanan Login (`security`)**: tampilkan 3 opsi yang sudah aktif di `AuthController` & `LoginThrottle` namun sebelumnya tersembunyi di UI: `max_login_attempts`, `lockout_duration` (menit), dan `login_pair_max_attempts`.
     - **Zona Waktu (`website`)**: jadikan **read-only** menampilkan timezone aktif dari `Config\App::$appTimezone` / `.env` (`APP_TIMEZONE`) dengan catatan penjelas agar tidak memberi ilusi perubahan runtime.
     - **Manajemen Aset Gambar (`appearance` & `security`)**: tambah opsi hapus untuk `app_logo`, `app_favicon`, `login_background`, dan `anti_cheat_logo`; otomatis hapus file lama di `FCPATH . 'uploads/'` (dengan validasi path aman di dalam `uploads/`) saat file diganti atau dihapus.
  3. **Perbaikan Implicit State**:
     - **`resetSettings()`**: berhenti memakai `TRUNCATE TABLE settings`; hanya hapus & isi ulang 5 grup Pengaturan Sistem (`general`, `logo`, `exam`, `security`, `system`), **tidak menyentuh** grup `kiosk` (EXAMBRO/SEB), sertakan `websocket_url` (`''`) di defaults, hapus file upload lama milik `app_logo`/`app_favicon`/`login_background`/`anti_cheat_logo`, serta bersihkan cache & flag `.session_match_ip_*` / `MaintenanceFlag::MODE_MANUAL`.
     - **Audit Log**: catat perubahan pengaturan (`update_settings`) beserta section & daftar key berubah, serta `reset_settings` ke `ActivityLogModel`.
     - **Upload Error Flash**: kumpulkan error validasi upload di `handleFileUpload()` dan jangan timpa dengan flash `success` polos (tampilkan `warning`/`error` eksplisit jika ada upload gagal).
     - **`clearCache()`**: jangan telan exception menjadi `status: success`; kembalikan status error HTTP 500 + pesan jujur bila `service('cache')->clean()` gagal, serta perjelas teks UI bahwa yang dibersihkan adalah cache aplikasi CI4 (termasuk cache setting/dashboard).
     - **Dirty-state Guard**: tambah `beforeunload` warning (dan konfirmasi saat klik link rail lain) bila form sub-page memiliki perubahan yang belum disimpan.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `Config\Routes`, `Admin\SettingController`, `SettingModel`, `Admin\TestController::create()`, `views/admin/tests/form.php`, `views/layouts/admin.php` (active state sidebar), `views/admin/settings/*`, serta `ActivityLogModel`.
  - *Shared state*: MariaDB (`settings`, `activity_logs`), CI4 cache (`setting_*`), filesystem (`public/uploads/*`, `writable/.session_match_ip_*`, `writable/.maintenance_manual`).
  - *Kompatibilitas*: `KioskSettingsController` (grup `kiosk` & SEB) tidak berubah jalur dan tidak lagi terdampak oleh `resetSettings()`; `AuthController` & `LoginThrottle` tetap membaca key yang sama (`max_login_attempts`, `lockout_duration`, `login_pair_max_attempts`).
- **Trade-off & Batasan Validasi**:
  - Memecah ke sub-page berarti perpindahan kategori memerlukan request halaman baru dan perubahan lintas kategori disimpan per kategori, tetapi menghilangkan risiko *cross-tab boolean overwrite* dan membuat URL dapat di-bookmark/refresh.
  - Membuat `timezone` read-only menghilangkan fleksibilitas ubah zona waktu dari UI, namun mencegah pergeseran mendadak jadwal/timestamp ujian yang sedang aktif.
  - Validasi dilakukan dengan unit/integration test PHP untuk isolasi section update, `float` casting `SettingModel`, `resetSettings()` tanpa menyentuh `kiosk`, penghapusan file upload lama, error handling `clearCache()`, dan prefill `TestController::create()`.

---

# Live Proctor Unban, Paksa Kumpul & Undo Paksa Kumpul — disetujui 2026-12-01

- **Tujuan**: memberi pengawas kemampuan melepas ban ujian / reset sesi langsung di Live Proctor (`/proctor/live/{id}`) serta fitur **Paksa Kumpul (Force Finish)** dengan *guardrail* berlapis dan pemulihan **Undo Kumpul** khusus Admin pada branch `v2.0.0` (commit lokal saja).
- **Keputusan Desain (disetujui user 2026-12-01)**:
  1. **Unban & Reset Sesi di Live Proctor (`POST /proctor/live/unban-student`)**:
     - Role `proctor`, `guru` (pemilik ujian), dan `admin` dapat melepas **ban ujian saja** (`pause_reason` = `cheat_ban` atau `proctor_eject`) dan/atau melakukan **Reset Sesi** multi-login pada peserta `role = 'siswa'` yang memiliki attempt di `test_id` terpantau.
     - Ban manual akun oleh Admin (`account_ban`) dan ban perangkat EXAMBRO (`device_ban_eject`) **ditolak keras** untuk non-Admin (ban perangkat tetap khusus menu Live EXAMBRO / Perangkat Diblokir).
     - Wajib isi alasan singkat minimal 5 karakter, dicatat di `activity_logs` (`proctor_unban_exam` / `proctor_reset_session`), dan mem-broadcast `proctor_alert: attempt_released`.
  2. **Paksa Kumpul / Force Finish (`POST /proctor/live/force-finish`)**:
     - **Admin** & **Guru (pemilik ujian)** dapat melakukan Paksa Kumpul langsung **per siswa** (tidak ada tombol massal).
     - **Proktor** secara default mengajukan permintaan lewat modal **Lapor Admin** (`action = 'force_finish'`). Admin dapat mengaktifkan izin Paksa Kumpul langsung per-siswa untuk Proktor secara *opt-in* melalui Pengaturan Keamanan (`allow_proctor_force_finish`, default `'0'` / OFF).
     - Alur *fail-closed*: wajib alasan minimal 5 karakter → `ExamService::flushRedisAnswersToDb()` (gagal/abort bila Redis tidak terjangkau atau sinkronisasi gagal agar jawaban di buffer Redis tidak hilang) → `ScoringEngine::calculateAndSaveScore($attemptId, 'force_finish')` → invalidasi cache attempt/dashboard → audit log `proctor_force_finish` → broadcast WS `finished` ke siswa & `proctor_alert: student_finished` (`completion_reason = 'force_finish'`).
  3. **Admin Undo Paksa Kumpul (`POST /proctor/live/undo-force-finish`)**:
     - **Khusus Admin** (`RolePolicy::canUndoForceFinish`): hanya dapat membuka kembali attempt berstatus `COMPLETED (3)` dengan `completion_reason = 'force_finish'` (menolak keras `manual_submit`, `auto_submit_cheat`, `expiry_cron`) kembali ke `ACTIVE (1)` (`completion_reason = 'none'`, `finished_at = NULL`), selama akun siswa masih aktif (`is_active = 1`). Dicatat di `activity_logs` (`admin_undo_force_finish`) dan mem-broadcast `proctor_alert: attempt_released`.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `RolePolicy`, `AttemptStatus`, `StateRegistry`, `ProctorAction` (`unbanExamStudent`, `forceFinish`, `undoForceFinish`), `Proctor\LiveController`, `Admin\SettingController`, `Config\Routes`, `views/proctor/live.php`, dan `views/admin/settings/index.php`.
  - *Shared state*: MariaDB (`test_attempts`, `users`, `activity_logs`, `settings`), Redis (`exam_answers:*`, `active_sessions`, `user_auth_state:*`, `user_idle_state:*`, `user_login_device:*`, `exam_events`), dan CI4 cache (`attempt_*`, `active_attempt_*`, `student_dashboard_tests_*`, `setting_allow_proctor_force_finish`).
- **Trade-off & Batasan Validasi**:
  - Membatasi Force Finish hanya *per-siswa* dengan alasan wajib + *opt-in* Proktor menambah satu langkah klik dibanding tombol massal, namun menurunkan drastis risiko salah klik yang menghentikan ujian satu ruangan sekaligus.
  - Alur *fail-closed* `flushRedisAnswersToDb()` mencegah kehilangan jawaban siswa ketika Redis bermasalah, dengan *trade-off* tombol Paksa Kumpul akan mengembalikan error hingga Redis pulih.
  - `Undo Kumpul` mengembalikan status ke `ACTIVE (1)` tanpa menambah waktu ujian secara otomatis; jika batas waktu ujian (`end_time` atau durasi) sudah habis, Admin tetap perlu memakai fitur Tambah Waktu bila ingin siswa melanjutkan.

---

# Implicit State Hardening `v2.0.0` (`#1`–`#38`) — disetujui 2026-11-27

- **Tujuan & Batasan**: menuntaskan seluruh *implicit state* lintas lapisan (`#1`–`#38` di `version-2.0.0.0-implicit.md`) sesuai keputusan user pada branch **`v2.0.0`** saja (tanpa branch baru, tanpa menyentuh Railway).
- **Keputusan Desain Inti (Ringkas, Padat, Sesuai Kondisi Lapangan)**:
  1. **Alur Ujian, Attempt, Skoring, Laporan & Cache (`#1`–`#10`)**:
     - `#1`: Hapus fallback tebak-tebakan lama `pause_reason` / `classifyPausedSemantics()` ketika kolom eksplisit tersedia, luruskan pesan `PAUSED` vs `LOCKED` mengikuti `pause_reason` & `StateRegistry`, cek `is_banned` dari status `LOCKED`/`is_active`/flag resmi, dan jangan fallback status null di `LiveController` ke `CREATED`.
     - `#2`: Pensiunkan `CREATED (0)` (normalisasi pemetaan ke `1..4`, hilangkan dari query aktif/cheat, sinkronkan `AttemptStatus` & `StateRegistry`).
     - `#3`: `is_repeatable = 1` membuat baris baru dengan `attempt_number + 1` (preserve history) + invalidasi cache pasca-commit + bersihkan Redis `exam_answers:{old}` & `kiosk_hb_ctx:{old}` bila perlu.
     - `#4`: `releaseSuspendedUser()` & `resetStrikes*` hanya mereset `cheat_strikes` pada attempt non-`COMPLETED` (`status != 3`), dan `unbanned_at` hanya ditulis saat akun benar-benar dibuka dari status banned/nonaktif.
     - `#5`: `tests.end_time` jadi *hard cap* mutlak (termasuk saat ujian aktif & `FinalizeExams`, serta dukung `duration_minutes = 0` / `LOCKED` di `extendTime`), dan `FinalizeExams` menunda finalisasi (`sync_pending_retry` / skip) saat Redis tak terjangkau alih-alih skor DB-only.
     - `#6`: `ScoringEngine` memberi skor `0` / `score_unanswered` untuk esai manual yang benar-benar kosong (hanya yang berisi jawaban yang berstatus `NULL`/pending), snapshot `answer_mode` & bobot skor ke `test_logs`/`test_attempts`, serta kunci validasi `status = 3`, rentang `[0, score_right]`, & transaksi di `ResultController::updateManualScore()`/`gradeSave()`.
     - `#7`: Perbaiki `ReportController`: indeks detail Excel pakai `question_id` (konsisten saat `random_questions = 1`), samakan kode tipe soal (`4 = Menjodohkan`, `5 = Benar/Salah`), buka `TestController::addSubjectSet()` ke `in_list[0..5]`, dan kembalikan kolom `test_logs.question_text`/`answer_text`/`test_log_answers.answer_text` menjadi `NULL`-able + deteksi jawaban kosong berbasis JSON/string kosong.
     - `#8`: `StudentApiController::results()` & `review()` terapkan `ExamVisibility` penuh (sensor skor & status benar/salah saat `show_score = false`), serta sinkronkan/rapikan kolom legacy `results_visible`/`report_visible`.
     - `#9`: Otorisasi `question_type` dari `$log->question_type`, hentikan `strip_tags()` yang memotong `<` pada esai (simpan mentah, escape saat render), simpan `answered_at` di payload Redis (tulis ke DB saat flush), dan simpan `is_unsure` ke server (`TestLogModel::$allowedFields` + payload autosave).
     - `#10`: Pisahkan cache soal `attempt_questions_*` dari mutasi jawaban, invalidasi `student_dashboard_tests_*` / cache tes saat admin mengubah ujian/peserta, dan cache koneksi `RedisClient::getInstance()` per-request tanpa `PING` berulang.
  2. **Auth, Sesi, Antrean, Reset Sandi `v2.0.0`, Maintenance & Pengaturan (`#11`–`#19`)**:
     - `#11`: `UserController::update()` (`is_active = 1`) membersihkan sentinel `'BANNED'` & `user_idle_state` di Redis (via jalur pelepasan terpadu).
     - `#12`: Perbarui `active_sessions` secara merata pada request halaman terautentikasi (`RoleFilter` / `SessionGuardFilter` untuk request non-pasif).
     - `#13`: Kecualikan `admin`/`guru`/`proctor` dari kuota antrean `/queue`, mulai timer idle 30 menit baru setelah dequeue di `QueueController::ping()`, pakai cek/admit atomik (Lua), arahkan `Home`/`login` saat `is_queued`, dan beri respons JSON untuk klien API/Kiosk.
     - `#14`: Tambah setting `session_match_ip` (bawaan `'1'` / aktif, bisa dimatikan dari Pengaturan untuk siswa pengguna paket data seluler) dan samakan tracking idle saat `prevent_multi_login = 0`.
     - `#15`: `quickResetPassword()` & `bulkGeneratePasswords()` lewati / jangan beri `cred_grace_until` + sinyal WS ke akun `is_active = 0`, bungkus mutasi DB bulk dalam transaksi (atau rollback jika `.xlsx` gagal), dan samakan sumber baca `cred_grace_until` (`UserAuthState` + DB).
     - `#16`: `UserModel::reuseDeletedUser()` reset `login_attempts = 0`, `locked_until = null`, `unbanned_at = null`, `cred_version = 1`, dan bersihkan kunci throttle/idle Redis lama.
     - `#17`: Satukan definisi key di `SettingController` (termasuk `allow_registration`, `max_login_attempts`, `lockout_duration`, `login_pair_max_attempts`, `school_name`, `session_match_ip`), dan `resetSettings()` bersihkan cache Redis `setting_*` serta `MaintenanceFlag::MODE_MANUAL`.
     - `#18`: Saat `.maintenance_manual` aktif, kecualikan `/login`, `/admin*`, & asetnya di Nginx agar admin dapat mematikannya lewat web; cegat `/queue`, `POST /login`, dan `/ws` saat maintenance; gabungkan info `deps` di `maintenance-check.php`.
     - `#19`: `UserController::unlock()` pakai `clearForPair()` (bukan `clearUserIpLockout()` satu lab), `SuspendController::_doResetLogin()` ikut reset kolom DB lockout, pisahkan kuota `submitAccessRequest()`, samakan `KIOSK_CORS_ORIGIN` di `CorsApiFilter` + `KioskOriginCsrfFilter`, serta samakan `api/keep-alive` & `api/seb/verify`.
  3. **Backup Vault `v2.0.0`, Migrasi TMF, Worker, Word Rich-Content & Skema DB (`#20`–`#27`)**:
     - `#20`: Startup recovery di `docker/backup-service/server.py`: bersihkan `work/`, tandai job `running` yang terputus jadi `failed`, dan bersihkan/sinkronkan `.maintenance_manual`.
     - `#21`: Pindahkan `migrations()->latest()` pasca-restore dari `GET jobStatus()` ke gerbang satu-kali terlock pasca-restore (mis. saat startup/request admin terautentikasi berikutnya / flag `.post_restore_migrate`).
     - `#22`: Pertahankan `.cbtbak` **DB-only** (lebih cepat & ringan), tampilkan keterangan eksplisit di UI Backup bahwa gambar `uploads/` tidak termasuk, perketat guard restore (`status IN (1, 2, 4)`), dan validasi urutan/offset chunk di `BackupController::uploadChunk()`.
     - `#23`: `TmfImporter` samakan perilaku Dry-Run vs Commit (jangan hidupkan diam-diam modul/mapel/akun soft-deleted; laporkan konflik username/email/NIS di hasil migrasi).
     - `#24`: Tahan penulisan gambar base64 TMF sampai sebelum commit (rollback bersih bila gagal), tunda `@unlink($stagedPath)` hingga worker sukses (atau TTL 1 jam), dan ketatkan parsing/batas memori `.sql` di `TmfArchiveParser`.
     - `#25`: Pertahankan `usleep(50000)` di `StudentImporter` agar DB santai, tambah callback `beat()` berkala di parser file besar (`WordBlockExtractor`/`TmfArchiveParser`), dan invalidasi cache chart guru saat impor siswa/grup.
     - `#26`: Saat `CBT_WORD_RICH_CONTENT=0`, tetap jalankan cek error `E008` pada tabel pasangan yang memakai merge cell dan tampilkan status kill-switch secara eksplisit di pratinjau.
     - `#27`: Tambah migrasi virtual column `active_name` untuk `modules`, `subjects`, `groups`, `tests` (seperti `users`),lookup dinamis FK `test_logs` via `information_schema`, dan samakan kapasitas teks snapshot `test_logs.question_text` (`LONGTEXT`).
  4. **Frontend Ujian, HTML Statis, Kiosk Bundle & UI `v2.0.0` (`#28`–`#32`)**:
     - `#28`: Sinkronkan `take.php` & `static_exam_template.php`: tambah `flushPendingSaves()` sebelum `submitFinish()`, pakai `serverTimeOffsetMs`, perbaiki `restoreLocalBackup` ke `log_id`, tambah banner error simpan menetap, samakan pesan `ejected` vs `kick`, dan amankan `sendBeacon` + `logoutAndRedirect` CSRF.
     - `#29`: Hapus `localStorage` per-attempt (`cbt_backup_attempt_*`, `current_question_index_*`) setelah `submitFinish()` sukses, dan implementasikan toggle `showMenu` / `show_menu` di semua klien ujian.
     - `#30`: Perbaiki deteksi lazy-load KaTeX (`\\(`, `\\[`) di `static_exam_template.php` dan bug `.classList.add('show')` pada shim `bootstrap.Modal` di `bundle/exam.php` (tetap andalkan MathML Core native di Kiosk Bundle `< 300 KB`).
     - `#31`: Hapus `data-client` Admin di `static_exam_template.php` (biarkan UUID acak per siswa), hydrate `passingScore`/`allowNoanswer`/`wsUrl`/`APP_CONFIG` terbaru dari `/api/exam/init` untuk statis & Kiosk Bundle.
     - `#32`: Tambah persistensi `localStorage` progres job Backup & TMF (tahan F5 seperti `AdminImport`), catatan zona waktu server pada picker 24 jam di `tests/form.php`, dan tambah banner panduan siswa (`_howto_banner`) ke `bundle/dashboard.php` jika muat anggaran bundle.
  5. **Realtime WS, Proctor Live, Android Kiosk & Infra (`#33`–`#38`)**:
     - `#33`: Tambah `syncSnapshot()` saat `proctor/live.php` kembali ke `live_ws` setelah `pubsub_degraded`, shutdown hook `SIGTERM`/`SIGINT` bersihkan `ws_presence` di `WebSocketServe`, dan perbaiki argumen ganda di `WebSocketServerHandler::validateStudentSessionsAsync()`.
     - `#34`: Tambah resync snapshot ringan berkala (`30–60s`) di `proctor/live.php` + timer penurun status kiosk, dan tandai kedaluwarsa secara eksplisit untuk `student_access_requests` > 2 jam.
     - `#35`: Satukan konstanta threshold Kiosk (`30s` online, `75s` stale/tolak, `120s` prune/audit, `240s` TTL Redis), kecualikan `api/kiosk/*` dari `multilogin`, bind `device_id` di `kiosk_hb_token` / `kiosk-heartbeat.php` bila tersedia, dan bersihkan binding `kiosk_device_user` saat attempt siswa selesai/dirilis.
     - `#36`: Android Kiosk: reset `UiBundleManager.examActive` saat cold-start `onCreate()`, baca/simpan `clipboardGuardEnabled` & waiver izin di `prefs`/`savedInstanceState`, tambah generation counter pada `fetchServerKioskConfig()`, ganti `"TOKEN"` dengan nullable `token: String?`, dan pisahkan peredam sirene dari warning beep tombol.
     - `#37`: Android Kiosk: pisahkan error jaringan dari lockout `OfflineExitCode` (10 menit), hapus entri `OfflineExitAudit` per-ID yang terkirim, pertahankan wajib `expectedZipSha` untuk sideload offline, dan hapus `PREF_SAVED_FILTER` hanya bila `setFilter()` sukses.
     - `#38`: Tambah healthcheck `cron` (`docker-compose.yml`), samakan pembacaan `app.trustedProxyIPs` + cleanup rate-limit di `public/maintenance-check.php`, dan tambah deteksi/peringatan drift `.env` di `scripts/cbt.sh`.

---

# Banner First-Visit: "What's New / Apa yang Baru" (Admin) & "Bagaimana" (Siswa) — 2026-11-27

- **Tujuan**: menampilkan banner onboarding berbasis `what-improve.md` (`v2.0.0`) saat pengguna pertama kali masuk setelah login, menggunakan `localStorage` ter-versi & per-user agar tidak muncul berulang setelah ditutup namun tetap dapat dibuka kembali sewaktu-waktu, tanpa mengubah skema DB, Redis, autentikasi, atau Railway.
- **Keputusan Desain**:
  1. **Banner Admin/Guru — "What's New · Apa yang Baru" (`views/admin/_whats_new_banner.php`, `views/admin/dashboard.php`)**:
     - Disimpan di `localStorage` dengan kunci `cbt_whats_new_dismissed_v{app_version}_u{user_id}` (fallback aman jika storage diblokir).
     - Anti-flicker: elemen di-render `hidden` secara default lalu langsung dievaluasi lewat skrip inline sinkron sebelum paint; tombol ghost **Apa yang Baru** di `.page-head .actions` muncul saat banner ditutup agar bisa dibuka ulang.
     - Konten *role-aware* dari `what-improve.md`: role `admin` menampilkan 4 highlight utama + tautan cepat (Brankas Backup & Restore, Wizard Migrasi TMF/TCExam, Sandi Acak/Auto-Group/Kartu A4, Jadwal 24 Jam & Ujian Mobile 0% CDN); role `guru` hanya menampilkan 4 highlight sesuai hak aksesnya tanpa tautan khusus admin agar tidak memicu `403`.
     - Selaras desain *Ink & Moss* (Light & Dark Mode, radius konsentris, Bootstrap Icons tanpa emoji).
  2. **Banner Siswa — "Bagaimana Cara Mengerjakan Ujian?" (`views/student/_howto_banner.php`, `views/student/dashboard.php`)**:
     - Disimpan di `localStorage` dengan kunci `cbt_student_howto_dismissed_v{app_version}_u{user_id}`.
     - Menyajikan 4 langkah praktis bernomor (`01`–`04`, `tabular-nums`) yang mencerminkan UX ujian `v2.0.0`: (1) Pilih & Mulai Ujian, (2) Navigasi Bawah & Daftar Soal `1/N`, (3) Atur Ukuran Huruf `A-/A/A+` & Geser Rumus/Tabel, (4) Menjawab 5 Tipe Soal & Mengakhiri Ujian.
     - Tombol pemicu ringan **Panduan Ujian** di `.sd-hero` saat banner ditutup; selaras token `--sd-*` & warna tema kustom `--color-primary`, nyaman di layar ponsel (`360px+`).
  3. **Lokalisasi (`Language/id/App.php`, `Language/en/App.php`)**:
     - Menambahkan kunci terjemahan ID & EN untuk judul, subjudul, tombol tutup/buka ulang, dan konten kedua banner.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: hanya di-include pada `views/admin/dashboard.php` (dipanggil `Admin\DashboardController::index()`) dan `views/student/dashboard.php` (dipanggil `Student\DashboardController::index()`). Tidak menyentuh controller, model, route, skema DB, Redis, autentikasi, ujian (`take.php`), Kiosk APK, maupun Railway.
  - *Shared state*: hanya membaca `session('role')`, `session('user_id')`, `FrontendConfig::value('app_version')`, serta menulis 1 kunci `localStorage` terisolasi per versi & per user di browser klien.
- **Trade-off & Batasan Validasi**:
  - Memakai `localStorage` di sisi klien membuat fitur 0-overhead pada database/server, dengan *trade-off* banner akan muncul kembali jika pengguna berpindah perangkat/browser atau menghapus data situs (perilaku yang wajar untuk panduan onboarding).
  - Validasi dilakukan via `php -l` (hanya memeriksa sintaks parser PHP, bukan eksekusi runtime browser), inspeksi manual alur logika & lokalisasi, serta pengujian rendering/DOM jika runtime tersedia; verifikasi visual akhir di browser fisik (Light/Dark Mode & mobile) tetap disarankan.

---

# Library Terisolasi Konten Kaya Word (OMML → MathML & Table Span) + Explicit State + Guard Quill + AI Prompt — disetujui 2026-11-25

- **Tujuan**: menambahkan dukungan rumus MS Word (`<m:oMath>` / `<m:oMathPara>` → MathML Core native) dan sel gabungan tabel referensi (`w:gridSpan` / `w:vMerge` → `colspan` / `rowspan`) sebagai library mandiri terisolasi berbasis `ext-dom` murni (0 `ext-xsl`, 0 berkas `.xsl` eksternal, 0 JS tambahan di klien), ber-state eksplisit & *fail-closed* tanpa memicu *cascade* HTTP `503`, dilengkapi pelindung konten kaya pada editor soal manual serta pembaruan AI Prompt Optimizer, pada branch fitur lokal `feat/word-rich-content-lib` dari `main` (commit lokal saja).
- **Keputusan Desain (disetujui user 2026-11-25 melalui 3 putaran review arsitektur)**:
  1. **Library Mandiri Berbasis `ext-dom` Murni & Explicit State (`app/Libraries/WordImport/RichContent/`, `StateRegistry.php`)**:
     - `OmmlMathConverter` mentranslasi ~18 konstruksi OMML standar sekolah (`m:oMath`, `m:oMathPara`, `m:r`/`m:t`, pecahan `m:f` termasuk `bar`/`lin`/`noBar`, pangkat & indeks `m:sSup`/`m:sSub`/`m:sSubSup`/`m:sPre` isotop, akar `m:rad` pangkat-2 & pangkat-n, operator besar `m:nary` dengan penempatan limit `undOvr`/`subSup`, fungsi `m:func`, limit `m:limLow`/`m:limUpp`, kurung/delimiter `m:d`, matriks `m:m`, sistem persamaan `m:eqArr`, aksen/bar/kurung kurawal/kotak `m:acc`/`m:bar`/`m:groupChr`/`m:box`/`m:borderBox`, dan `m:phant`) langsung menggunakan `DOMDocument::createElementNS` pada allowlist elemen MathML Core murni (menolak `<script>`, `<annotation-xml>`, `href`, `xlink:href`, `on*`, dan atribut `style` bebas).
     - Batas keras anti-exhaustion per rumus (`MAX_MATH_DEPTH = 24`, `MAX_MATH_NODES = 500`) dan *per-document circuit breaker* (`TRIP_THRESHOLD = 3` kegagalan dalam 1 dokumen → state `tripped` sehingga sisa rumus berhenti membebani CPU/RAM).
     - `RichContentState` terdaftar di `StateRegistry` (`word_rich_content_state`: `ready`, `disabled_by_config`, `unavailable_missing_ext`, `tripped`). Env `CBT_WORD_RICH_CONTENT=0` mengaktifkan `disabled_by_config` sebagai *kill-switch* darurat yang mengembalikan ekstraksi ke teks datar legacy (`extractOfficeMathText` + tabel datar).
     - **Kebijakan Fail-Closed Ketat (`E011` & `E008`)**: saat fitur aktif (`!== disabled_by_config`), setiap `<m:oMath>` yang gagal dikonversi penuh atau melampaui batas ditolak keras melalui diagnostik terstruktur `E011` di `WordImportDiagnostics` sebelum menulis gambar/DB (0 rumus terdegradasi diam-diam). `DocxTableSpanHelper` merender `colspan`/`rowspan` (clamp `1..32`) untuk tabel referensi di badan soal, namun menolak tabel pasangan `Menjodohkan` / `Benar/Salah` yang memakai merge cell melalui `E008`.
  2. **Resolusi Nonce Kontekstual Per-Slot & Sidik Jari Duplikat (`MathTokenVault`, `WordBlockExtractor`, `WordImporter`, `WordImportTriage`)**:
     - Selama tahap parsing `WordQuestionParser`, hasil konversi disimpan di `MathTokenVault` dengan token bernonce kriptografis per-dokumen (`@@CBT_MATH_<nonce>_<idx>@@`) sehingga heuristik delimiter `/ ... \`, nomor soal, dan huruf opsi di `WordQuestionParser` tidak terganggu oleh tag `</math>`.
     - Pasca-parse, token di-resolve sesuai konteks slot: menjadi `<math ...>...</math>` pada badan soal (`question`) dan pilihan PG (`options`), tetapi menjadi teks linear bersih (mis. `1/2`, `x^2`, `√(x)`) pada `answer_key` (`Jawaban:`) dan pasangan `matches` (`Menjodohkan` / `Benar/Salah`) agar pencocokan `ScoringEngine` dan `<option>` dropdown siswa tetap konsisten.
     - `WordImportTriage::questionFingerprint()` menyertakan tanda tangan struktural elemen `<math>` di samping teks & gambar agar soal yang hanya berbeda struktur pangkat vs indeks (`x²` vs `x₂`) tidak salah diklasifikasikan sebagai soal kembar oleh `strip_tags()`.
  3. **Guard Pelindung Konten Kaya terhadap Quill 1.x (`views/admin/questions/form.php`)**:
     - Saat halaman Edit Soal memuat `description` atau `explanation` yang mengandung `<math>` atau `<table>`, editor mengaktifkan mode pratinjau terkunci secara default sehingga penyimpanan perubahan metadata/topik/opsi tidak melucuti struktur MathML dan `colspan`/`rowspan` oleh Parchment Quill 1.x; tersedia tombol eksplisit untuk mengedit HTML mentah atau membuka kunci ke editor visual dengan peringatan.
  4. **Penyesuaian AI Prompt Optimizer (`public/assets/word-import-prompts.js`)**:
     - Perbarui template **Claude**, **ChatGPT**, **Gemini**, dan **Universal**: gunakan simbol Unicode matematika bersih (`²`, `³`, `√`, `≤`, `≥`, `×`, `÷`, `π`, `°`) untuk ekspresi sebaris sederhana, gunakan objek Word Equation native (OMML) hanya untuk rumus bertingkat kompleks yang valid, larang keras meninggalkan sintaks LaTeX mentah (`$...$`, `$$...$$`, `\frac`, `\sum`) di dokumen, serta tegaskan tabel pasangan `Menjodohkan`/`Benar/Salah` wajib 2 kolom datar tanpa merge cell.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: library baru di `app/Libraries/WordImport/RichContent/*`, definisi & verifikasi mesin state di `StateRegistry`, hook ekstraksi/diagnostik di `WordBlockExtractor`, `WordImporter`, `WordQuestionParser` (hanya penanda merge tabel pasangan), `WordImportDiagnostics` (`E011` & cek merge `E008`), `WordImportTriage` (sidik jari `<math>`), guard editor di `views/admin/questions/form.php`, dan `public/assets/word-import-prompts.js`.
  - *Shared state*: nol perubahan skema database, Redis, autentikasi, `ScoringEngine`, `ExamService`, `ui-bundle` Kiosk siswa, Dockerfile, Windows Portable launcher, maupun Railway.
- **Trade-off & Batasan Validasi**:
  - Kebijakan *fail-closed* `E011` mencegah masuknya rumus setengah jadi ke bank soal, dengan *trade-off* satu konstruksi OMML langka di luar cakupan akan menolak seluruh dokumen hingga diperbaiki guru (atau di-bypass operator via `CBT_WORD_RICH_CONTENT=0` yang mengembalikan perilaku teks datar legacy).
  - Mengandalkan MathML Core native browser menjaga ukuran aset JS siswa tetap 0 KB tambahan, dengan *trade-off* perangkat Android lama ber-System WebView < v109 (pra-2023) tidak merender layout pecahan/akar sebaik browser modern.
  - Sanitasi konstruktif DOM MathML menutup injeksi tag/atribut HTML berbahaya dari `.docx` pada jalur impor Word selama penyimpanan tidak dimodifikasi ulang tanpa filter, namun halaman Edit HTML mentah di panel admin tetap mengikuti model kepercayaan aktor `admin`/`guru` pemilik soal sebagaimana editor soal existing.

---

# Delimiter Soal Panjang (`/ ... \`), Diagnostik Gaya `rustc`, Deteksi Anomali & Konfirmasi Impor Word — disetujui 2026-11-23

- **Tujuan**: membuat soal paragraf panjang/berantakan di `.docx` (wacana multi-paragraf, sub-poin `1) 2)`, bullet, dialog `A. Yani`, tabel di tengah soal) terbaca secara konsisten tanpa menambah kompleksitas format bagi guru, dengan validasi *fail-closed* bergaya `rustc`, deteksi anomali ber-threshold tinggi, dan gerbang konfirmasi jumlah soal sebelum disimpan ke DB, pada branch fitur lokal `feat/word-import-delimiter-diagnostics` dari `main` (commit lokal saja).
- **Keputusan Desain (disetujui user 2026-11-23)**:
  1. **Delimiter Ringan & Opsional Per-Soal (`/ ... \`) + Eliminasi Defense-in-Depth (`WordQuestionParser.php`)**:
     - Soal pendek/biasa tetap memakai format humane lama (`1. ...`, `A. ...`, `*B. ...`). Untuk soal paragraf panjang/berantakan, guru cukup membungkus badan soal dengan `/` (pembuka) dan `\` (penutup) — *forgiving* (boleh di baris sendiri maupun menempel di awal/akhir paragraf, termasuk satu baris `1. /... \`).
     - Di dalam `/ ... \`, seluruh paragraf, nomor `1) 2)`, bullet, huruf `A. Yani`, `Tipe:`, `Jawaban:`, dan tabel dimasukkan 100% literal ke badan soal.
     - Eliminasi tabrakan inline: `/` di tengah kalimat (`1/2`, `km/jam`, `dan/atau`, `https://`) dan pasangan inline (`/fonetik/`) diabaikan; `\` hanya menutup jika berdiri sendiri di satu baris atau di ujung akhir paragraf (bukan path Windows seperti `C:\Users\`).
     - Perbaiki bug eksisting pada tabel data referensi di luar delimiter: hanya reset `$section = 'none'` saat tabel dikonsumsi sebagai tabel pasangan (`declared_pair_type !== null`), sehingga paragraf pertanyaan sesudah tabel referensi tidak terbuang.
  2. **Validasi Fail-Closed Gaya `rustc` & Deteksi Anomali Threshold Tinggi (`WordImportDiagnostics.php`, `WordImporter.php`)**:
     - **Hard Error (`E001..E010`, TOLAK seluruh dokumen sebelum tulis gambar/DB)**: pembuka `/` tanpa penutup `\` (`E001`), penutup `\` yatim (`E002`), dokumen tanpa soal (`E003`), PG < 2 opsi (`E004`), PG tanpa `*` (`E005`), huruf opsi duplikat (`E006`), opsi kosong (`E007`), tabel pasangan kosong/tak lengkap/memuat `|::|` (`E008`), nilai Benar/Salah tidak valid (`E009`), blok `/ ... \` kosong (`E010`). Setiap error memuat `code`, `paragraph`, `snippet`, `message`, dan `help`.
     - **Deteksi Anomali Threshold Tinggi (`W001..W005`)**: opsi `A..` ikut terbungkus di dalam `/ ... \` (`W001`), opsi terakhir menelan soal berikutnya (ekstrem panjang >= 220 char & >= 5× rata-rata opsi lain + `?`/nomor baru, `W002`), indikasi 2 soal tergabung (`W003`), outlier jumlah opsi PG dalam dokumen (`W004`), dan teks substansial yatim sebelum soal pertama (`W005`).
  3. **Gerbang Konfirmasi 2-Tahap (*Dry-Run Preview → Confirm*) (`WordImporter.php`, `WordImportController.php`, `views/admin/questions/word_import.php`)**:
     - `WordImportController::process()` meneruskan flag `dry_run` ke job `word`. Pada `dry_run=1`, `WordImporter::process()` mem-parse, memvalidasi, mendeteksi anomali, dan menjalankan triage duplikat secara *read-only* (tanpa flush gambar & tanpa transaksi DB) lalu mengembalikan `status: 'preview'` (atau `status: 'validation_error'` beserta `diagnostics` jika ada error).
     - UI `word_import.php` menampilkan ringkasan konfirmasi (*"Terdeteksi N soal siap masuk (rincian tipe)..."*) bersama catatan anomali, duplikat, dan cuplikan soal; commit (`dry_run=0`) hanya berjalan setelah pengguna menekan konfirmasi (dan server tetap menegakkan validasi *fail-closed* pada tahap commit).
     - Pembaruan template `WordImportController::downloadTemplate()` dan panduan singkat di `word_import.php` menambahkan contoh soal paragraf panjang memakai `/ ... \`.
  4. **AI Prompt Optimizer Siap Upload (`public/assets/word-import-prompts.js`, `views/admin/questions/word_import.php`)**:
     - Mengganti panel utama "Panduan Format Penulisan Word" di sisi kanan dengan **AI Prompt Siap Upload (.docx)** 4 tab yang dioptimalkan per arsitektur model (**Claude** XML spec, **ChatGPT** Markdown + `python-docx`, **Gemini** command-oriented + end-anchored task, dan **Universal** plain Markdown), sementara panduan format manual diringkas di accordion opsional di bawahnya.
     - Menyediakan kontrol ringan opsional (Jumlah Soal, Jenjang, Kesulitan) yang langsung menyuntik ke prompt berbahasa Inggris, dengan instruksi ketat: bahasa isi otomatis mengikuti bahasa materi lampiran (sementara keyword parser `Jawaban:`, `Tipe: Menjodohkan`, `Tipe: Benar/Salah`, `Tipe: Esai`, `Benar`/`Salah` tetap verbatim), *strict source grounding* + kreativitas pedagogis (anti copy-paste pasif), adaptif terhadap Esai & PG Kompleks, kepatuhan penuh format `/ ... \` & `*`, serta instruksi generate `.docx` langsung (fallback teks siap paste ke Word).
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `WordQuestionParser` (dipanggil `WordImporter`), `WordImportDiagnostics` (baru, dipanggil `WordImporter`), `WordImportValidator` & `WordImportTriage` (kontrak lama dipertahankan penuh untuk kompatibilitas tes existing), `WordImportController::process()` & `downloadTemplate()`, dan `views/admin/questions/word_import.php`. Tidak menyentuh skema DB, Redis, autentikasi, ujian siswa, Android APK, Windows launcher, maupun Railway.
  - *Shared state*: tidak ada perubahan skema tabel `questions`/`answers` maupun format job `ImportQueue` (hanya menambah key opsional `dry_run` pada `options` job).
- **Trade-off & Batasan Validasi**:
  - Validasi *fail-closed* (all-or-nothing pada `WordImporter::process()`) menolak seluruh file bila ada 1 soal bermasalah/kurang delimiter agar tidak terjadi impor setengah-setengah, dengan *trade-off* guru harus memperbaiki baris yang ditunjuk pesan `rustc` sebelum mengunggah ulang.
  - Konfirmasi 2-tahap menambah 1 klik & 1 siklus job ringan pada alur impor, namun menutup celah *silent error* halus lewat verifikasi jumlah soal oleh guru.
  - Validasi akan dijalankan lewat PHPUnit/shim pada suite `WordImport` + integrasi `hardening-word-import.integration.php` (termasuk `--database`) + tes skenario delimiter/anomali/dry-run/fail-closed + syntax check JS; interaksi modal SweetAlert2 di browser fisik tetap perlu verifikasi manual.

---

# Konsistensi Suara Kiosk (Layer Alarm) & Pemblokiran Floating Window — disetujui 2026-11-20

- **Tujuan**: menghilangkan ketidakkonsistenan suara pada APK Android (`cbt-kiosk-app`) agar seluruh bunyi peringatan dan sirene berjalan pada satu layer audio terpisah (`USAGE_ALARM` / `STREAM_ALARM`) yang tidak terpengaruh volume HP maupun mode silent/getar, serta memblokir seluruh *floating window* / overlay / pop-up / split-screen kecuali *in-app modal window* milik aplikasi, pada branch fitur `fix/kiosk-audio-and-floating-guard` dari `origin/main` (commit lokal saja tanpa push/PR sebelum verifikasi dunia nyata).
- **Keputusan Desain (disetujui user 2026-11-20)**:
  1. **Mesin Suara Kiosk Terpadu (`SirenAudioPolicy.kt`, `SirenAlarmManager.kt`, `MainActivity.kt`)**:
     - Ganti mekanisme campuran (`ToneGenerator` + `AudioTrack MODE_STATIC`) dengan satu jalur `AudioTrack MODE_STREAM` pada layer `AudioAttributes.USAGE_ALARM` + `CONTENT_TYPE_SONIFICATION` untuk sirene maupun warning beep.
     - Bangun PCM warning beep dengan *pre-roll silence* (~45 ms), dua nada tegas (`1180 Hz` 95 ms + jeda 35 ms + `820 Hz` 140 ms, amplitudo 0.95 dengan anti-click fade), dan *tail silence* (~80 ms) agar tidak terpotong *DSP wake-up delay* lintas OEM.
     - Paksa routing speaker fisik (`AudioDeviceInfo.TYPE_BUILTIN_SPEAKER` via `setPreferredDevice`), `setVolume(AudioTrack.getMaxVolume())`, dan `AudioFocusRequest` (`USAGE_ALARM`).
     - Terapkan volume override tetap pada `STREAM_ALARM` (sirene `100%` max saat `siren_max_volume=true` atau `75%` saat `false`; warning beep `85%` max, minimal `1`), lakukan `ADJUST_UNMUTE`, hentikan pengubahan `STREAM_MUSIC`, alihkan sementara DND `INTERRUPTION_FILTER_NONE` → `FILTER_ALARMS` jika izin tersedia, re-enforce volume tiap ~250 ms selama sirene aktif, cegat tombol fisik `KEYCODE_VOLUME_DOWN`/`VOLUME_UP`/`VOLUME_MUTE` di `MainActivity.dispatchKeyEvent()` saat kiosk atau suara kiosk aktif, dan pulihkan volume/mute/DND asli secara *ref-counted* & *thread-safe* sesudah playback selesai.
  2. **Pemblokiran Floating Window Kecuali In-App Modal Window (`AndroidManifest.xml`, `FloatingWindowGuard.kt`, `SecurityManager.kt`, `MainActivity.kt`, `activity_main.xml`, `strings.xml`)**:
     - Deklarasikan `<uses-permission android:name="android.permission.HIDE_OVERLAY_WINDOWS" />` dan aktifkan `window.setHideOverlayWindows(true)` (API 31+) pada `MainActivity` serta seluruh in-app `AlertDialog` saat kiosk aktif untuk menyembunyikan `TYPE_APPLICATION_OVERLAY` pihak ketiga di level OS.
     - Lindungi *in-app modal window* sah (`AlertDialog` aplikasi & dialog JS `WebChromeClient` `onJsAlert`/`onJsConfirm`/`onJsPrompt`) lewat `InAppModalTracker` + helper `showInAppDialog(...)` (memasang `FLAG_SECURE` & `setHideOverlayWindows(true)`), dan tegakkan `javaScriptCanOpenWindowsAutomatically = false` bersama `setSupportMultipleWindows(false)`.
     - Aktifkan 3 lapis proteksi aktif selama kiosk berjalan:
       - *Touch obscuration guard (API 28–36)*: `filterTouchesWhenObscured = true` pada root/WebView + tolak event dengan `FLAG_WINDOW_IS_OBSCURED` / `FLAG_WINDOW_IS_PARTIALLY_OBSCURED` di `dispatchTouchEvent()` → tampilkan *in-app blocking shield* (`floatingWindowShield`), bunyikan beep, kirim `security_alert` (`FLOATING_WINDOW_OBSCURED`).
       - *Window focus guard (`onWindowFocusChanged`)*: kehilangan fokus saat tidak sedang `LOCK_REQUESTED` dan tidak ada in-app modal aktif langsung menutup WebView dengan *blocking shield* + warning beep, lalu eskalasi pada `>=1.5 s` (kirim `security_alert` `FLOATING_WINDOW_DETECTED`, tarik `MainActivity` ke depan, tampilkan `KioskOverlay`) dan `>=3 s` (sirene penuh) hingga fokus kembali.
       - *Freeform / Multi-window / PiP guard*: deteksi `isInMultiWindowMode`, `isInPictureInPictureMode`, dan penyusutan bounds window (<85% dari layar penuh via `WindowMetrics`/`DisplayMetrics` yang aman terhadap IME) → tampilkan shield, bunyikan peringatan, kirim `security_alert`.
  3. **In-App Embedded Keyboard Native — Latin QWERTY, Angka/Simbol, & Bahasa Arab (`KioskKeyboardLayout.kt`, `KioskWebView.kt`, `InAppKeyboardView.kt`, `CommsBridge.kt`, `MainActivity.kt`, `activity_main.xml`, `dialog_exit_password.xml`)**:
     - Tanam keyboard native langsung di dalam window `MainActivity` (tepat di bawah `KioskWebView` pada `examContainer`) serta di dalam dialog keluar pengawas (`dialog_exit_password.xml`) dan JS `prompt`, sehingga 100% bebas floating window / `TYPE_INPUT_METHOD` dan menutup seluruh *attack vector* IME eksternal (Gboard Clipboard, Translate, Search/AI, Voice, Settings, floating mode).
     - `KioskWebView` meng-override `onCheckIsTextEditor()` (`false`) & `onCreateInputConnection()` (`null`), dipadukan injeksi `inputmode="none"` (sejak `onPageCommitVisible` + `onPageFinished` + `MutationObserver` + `pointerdown`/`touchstart` capture agar Chromium Blink tidak pernah meminta IME OS), `SOFT_INPUT_STATE_ALWAYS_HIDDEN` pada `MainActivity` & in-app modal dialog sebelum `show()`, serta auto-hide `WindowInsetsCompat.Type.ime()` pada `NativeKioskPresentation`; layar setup tetap dapat memakai IME normal.
     - Deteksi fokus `<input>`/`<textarea>`/`[contenteditable]` di WebView melalui skrip injeksi `focusin`/`focusout` (`CommsBridge.setInAppKeyboardVisible`), lalu sisipkan karakter/backspace/enter ke posisi kursor dengan native value setter + dispatch `input`/`change` agar Alpine.js `x-model` dan autosave ujian tetap sinkron.
     - Mendukung 5 mode layout: **Latin QWERTY** (huruf kecil/besar, Shift one-shot & CapsLock, baris angka cepat), **Simbol & Matematika** (`123` & `=\<`), **Numeric keypad** (otomatis untuk input numerik), serta **Bahasa Arab (`العربية`)** lengkap (seluruh 28 huruf hijaiyah + `ة ى ء ئ ؤ` + layer Shift berisi harakat lengkap `َ ِ ُ ً ٍ ٌ ْ ّ`, variasi alif/lam-alif `أ إ آ لا لأ لإ`, tanda baca Arab `، ؛ ؟`, dan angka Arab-Timur `٠-٩`), lengkap dengan Backspace *hold-to-repeat* dan sinkronisasi Dark/Light Mode.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: perubahan terbatas pada modul Android `cbt-kiosk-app` (`SirenAlarmManager` dipanggil oleh `MainActivity`, `KioskManager`, `KioskGuardService`; `SecurityManager` dipanggil oleh `MainActivity` & `KioskManager`; event `security_alert` dikirim via `CommsBridge.sendEventToJS` menuju listener existing di `src/public/js/kiosk-integration.js`). Tidak mengubah backend PHP (`src/`), database, Redis, bundle JS, Docker, maupun Railway.
  - *Shared state*: volume/mute `AudioManager.STREAM_ALARM` & filter `NotificationManager` perangkat (disimpan dan dipulihkan via *ref-counted* tracker + `DndGuard` existing), serta `Window` flags `MainActivity` & in-app `AlertDialog`.
- **Trade-off & Batasan Validasi**:
  - Di Android non-root / non-Device-Owner, jika pengguna menyalakan DND *Total Silence* (`INTERRUPTION_FILTER_NONE`) **tanpa** memberi izin `ACCESS_NOTIFICATION_POLICY`, sebagian ROM dapat tetap membungkam `STREAM_ALARM` atau menolak `setStreamVolume()`. Selain kasus tersebut, suara tetap konsisten menembus silent/vibrate & volume HP 0.
  - Mencegat tombol volume fisik selama kiosk aktif mencegah siswa membungkam alarm, dengan *trade-off* tombol volume tidak mengubah volume media jika kelak fitur soal listening ditambahkan.
  - Jendela sistem internal OEM (`INTERNAL_SYSTEM_WINDOW`) tidak disembunyikan oleh `setHideOverlayWindows(true)`, namun tetap dicegat secara reaktif-aktif lewat *blocking shield*, penolakan sentuhan, tarik fokus, sirene, dan `security_alert`.
  - Unit test JVM & Robolectric memverifikasi policy audio, ref-counting volume, state machine floating guard, manifest, layout, dan flag window; perilaku audio hardware & floating window OEM spesifik tetap perlu diverifikasi di perangkat Android fisik.

---

# Windows Portable `.zip` (Go Proxy + Supervisor + `.env`) — disetujui 2026-11-19

- **Tujuan**: menyediakan rilis portable `.zip` native Windows x64 (tanpa WSL, Docker, maupun Podman) dengan `src/` terpisah dari `runtime/` dan `data/`, memakai `data/.env` standar, serta **tanpa mengubah alur Linux Docker, Android APK, maupun Railway**, pada branch fitur `feat/windows-portable-launcher` dari `main` (commit lokal saja tanpa push/PR sebelum verifikasi dunia nyata).
- **Keputusan Desain (disetujui user 2026-11-19)**:
  1. **Go Single Binary Supervisor (`windows-launcher/` → `cbt-server.exe`)**:
     - **Go HTTP + FastCGI Reverse Proxy** (menggantikan `nginx.exe` Windows agar bebas limit 1024 koneksi `select()` & risiko 502 pool `php-cgi.exe`): parity penuh terhadap `docker/nginx/default.conf` (security headers, gzip, batas upload 50 MB, maintenance gate `data/writable/.maintenance_deps` & `.maintenance_manual` → 503, blokir dotfile kecuali `/.well-known/SEBClientSettings.seb`, file statis `/assets/` immutable, `/ui-bundle/` must-revalidate, `.svg` sandbox CSP, paksa `/static/*` lewat `index.php` + intercept `X-Accel-Redirect: /_internal_static/...`, direct FastCGI untuk `/maintenance-check.php` & `/kiosk-heartbeat.php`, serta WebSocket proxy `/ws` → `127.0.0.1:18060`).
     - **Health-aware `php-cgi.exe` Pool Manager**: worker adaptif (`min(16, max(4, 2*CPU))` pada loopback `127.0.0.1:19001..`), antrean ke worker idle, auto-respawn sebelum/sesudah `PHP_FCGI_MAX_REQUESTS`, mendukung upload multipart 50 MB dan multiple `Set-Cookie` headers.
     - **Process Supervisor & Scheduler Internal**: mengelola `mysqld.exe` (`127.0.0.1:13306`), `redis-server.exe` (`127.0.0.1:16379`, sandi lewat berkas config `data/redis.conf` — bukan argumen CLI `--requirepass`), pool `php-cgi.exe`, WebSocket PHP daemon (`127.0.0.1:18060` via wrapper `data/runtime-scripts/ws-serve.php` agar zero-change terhadap `src/` yang mem-hardcode `0.0.0.0:8060`), opsional `cloudflared.exe`, dan scheduler pengganti container `cron` + `import-worker` (`finalize:expired` 60s, `deps:probe` 10s, `kiosk:prune` 60s, `imports:work --once` 2s).
     - **Integrasi Windows & Isolasi Data**: mengikat proses ke Windows Job Object (`KILL_ON_JOB_CLOSE`), *graceful shutdown* MariaDB (`SHUTDOWN`) & Redis (`SHUTDOWN SAVE`), pemetaan `data/writable` & `data/uploads` lewat NTFS directory junction (tanpa hak Admin) agar update folder `src/` tidak menimpa data, serta subcommand Windows Service (`install|start|stop|uninstall`).
  2. **Konfigurasi `.env` & Zero-Change pada `src/`**:
     - Menyimpan konfigurasi & kredensial di `data/.env` (di luar `src/public/`, dengan pembatasan NTFS ACL folder `data/`).
     - `cbt-server.exe` menyuntikkan `CBT_ENV_DIR=<install_dir>\data` beserta `DB_*` & `REDIS_*` ke environment setiap proses `php-cgi.exe` dan `spark` agar CI4 (`EnvironmentGate` / `Config\Paths`) maupun endpoint *framework-free* (`public/kiosk-heartbeat.php`, `public/maintenance-check.php`) berjalan tanpa mengubah kode `src/`.
  3. **Web Control Panel Khusus `localhost` (`http://127.0.0.1:9999`)**:
     - Antarmuka operator berbasis web browser (otomatis membuka browser lokal saat `cbt-server.exe` diklik ganda) untuk wizard setup pertama (pilih port HTTP default `8080`, base URL, kredensial admin CBT, opsional `CF_TUNNEL_TOKEN`, generate sandi acak DB/Redis/`encryption.key`/`INTRUDER_TOKEN`, tulis `data/.env` dengan `INSTALLER_LOCKED=true`, bootstrap MariaDB + `spark migrate` + `InitialSeeder` + `cbt:build-ui-bundle`) serta panel runtime (status service, start/stop/restart, log live, backup DB).
     - **Wajib hanya dapat diakses dari `localhost`**: listener bind eksklusif ke `127.0.0.1:<adminPort>` (dilarang `0.0.0.0`), middleware verifikasi `RemoteAddr` loopback (`127.0.0.1`/`::1`) + validasi header `Host` (anti DNS rebinding), serta pemeriksaan token CSRF / `Origin` & `Sec-Fetch-Site: same-origin` pada seluruh aksi mutasi `POST`.
  4. **Skrip Packager Rilis `.zip` (`scripts/build-windows-release.sh`)**:
     - Cross-compile `cbt-server.exe` (`GOOS=windows GOARCH=amd64`, memakai `go` lokal atau container `golang`), unduh binary portable `runtime/` terpin versi + verifikasi SHA-256 (MariaDB 10.11.11 Win64, Redis 7.4.11 Win64 MSYS2, PHP 8.3.36-1 NTS Win64 + `php_redis.dll` 6.3.0, opsional `cloudflared` 2026.11.1), lalu kemas `cbt-server.exe`, `runtime/`, dan `src/` (+ `vendor/`) terpisah ke 1 `.zip` di `dist/` tanpa memasukkan binary besar ke git.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: seluruh kode baru terisolasi di `windows-launcher/` dan `scripts/build-windows-release.sh`; memanfaatkan jalur yang sudah ada di `src/app/Libraries/EnvironmentGate.php`, `src/app/Config/Paths.php` (`CBT_ENV_DIR`), `src/app/Controllers/Student/StaticAssetController.php` (`SERVER_SOFTWARE` / `X-Accel-Redirect`), `src/public/kiosk-heartbeat.php`, dan `src/public/maintenance-check.php` tanpa mengubah alur Linux Docker, Android APK, maupun Railway.
  - *Shared state*: di mesin target Windows, seluruh state persisten berada di `data/` (`.env`, `mariadb/`, `redis/`, `writable/`, `uploads/`); port internal terikat loopback non-default (`13306`, `16379`, `18060`, `19001..`, `9999`) untuk mencegah bentrok layanan lokal lain.
- **Trade-off & Batasan Validasi**:
  - Memilih `data/.env` biasa menyederhanakan reproduksi bug klien dan auto-boot tanpa unlock manual, dengan *trade-off* file kredensial berformat teks di disk (dimitigasi dengan posisi di luar webroot + NTFS ACL `data/`, namun tetap dapat dibaca akun Local Administrator Windows).
  - Mengganti `nginx.exe` dengan Go proxy menghilangkan limit 1024 koneksi Nginx Windows dan 502 pool `php-cgi.exe`, dengan *trade-off* aturan baru di `docker/nginx/default.conf` ke depan perlu disinkronkan ke Go proxy (dijaga lewat unit test parity).
  - Karena `src/app/Commands/WebSocketServe.php` mem-hardcode bind `0.0.0.0:8060`, launcher menghasilkan wrapper `data/runtime-scripts/ws-serve.php` agar tetap zero-change pada `src/` sekaligus mem-bind ketat `127.0.0.1:18060` (perubahan mendatang pada `WebSocketServe.php` perlu disinkronkan ke template wrapper ini).
  - Pembatasan panel kontrol hanya ke `localhost` (loopback bind + cek `Host` + proteksi CSRF/Origin) menutup akses dari jaringan LAN selama tidak ada port-forwarding lokal atau akun Administrator/malware lokal di mesin yang sama.
  - Kompilasi `.exe` dan unit/integration test Go (proxy parity, FastCGI, parser `.env`, scheduler, guard localhost) dapat dijalankan di Linux, tetapi verifikasi perilaku native Windows (Win32 Job Object, Windows Service, NTFS junction & ACL, stabilitas pool `php-cgi.exe`, Redis Win64, batas `FD_SETSIZE` WebSocket PHP di Windows, serta Windows Defender) wajib diuji langsung di Windows 10/11 fisik.

---

# Konsistensi UI/UX & Theme Customizer Halaman Proctor — disetujui 2026-11-19

- **Tujuan**: menyelaraskan seluruh elemen UI/UX halaman Proctor (`/proctor`, `/proctor/live/{id}`) dengan sistem desain modern `layouts/admin.php` (Ink & Moss) sekaligus mengikatnya penuh ke seluruh setelan kustomisasi tampilan (`/admin/settings`) dan Dark/Light Mode, pada branch aktif `fix/exambro-seb-explicit-state` (commit lokal saja).
- **Keputusan Desain (disetujui user 2026-11-19)**:
  1. **Navigasi Topbar Glass Konsisten (`views/layouts/proctor.php`)**:
     - Ganti navbar Bootstrap lama berwarna ungu (`#4318ff`) dengan topbar glass sticky (`height: 72px`) setara `layouts/admin.php`: logo/ikon & nama aplikasi dinamis + sub-label `Live Proctor`, tautan cepat `Daftar Ujian`, pemilih bahasa (`Indonesia`/`English`), tombol toggle Dark/Light Mode (tersinkron `localStorage.getItem('theme')` + View Transition ripple + `prefers-reduced-motion`), tombol `Panel Admin` bagi role `admin`/`guru`, dan dropdown profil pengguna (avatar inisial, username/role, logout via POST CSRF).
     - Footer konsisten memakai `site_author` / `app_name`, `app_description`, dan versi aplikasi.
  2. **Sinkronisasi Penuh Theme Customizer (`SettingModel`) + Dark Mode Adaptif**:
     - Baca dan sanitasi di server: `app_name`, `app_description`, `site_author`, `app_logo`, `app_favicon`, `primary_color` (validasi hex `#RRGGBB`), `secondary_color` (`#RRGGBB`), `text_color` (`#RRGGBB`), `font_family` (whitelist `Inter` | `Outfit`, muat CSS lokal), dan `border_radius` (clamp `0..24` px).
     - Mode Light menerapkan warna utama (`--brand-color` + turunan `color-mix()` untuk `--brand-strong`, `--brand-soft`, `--brand-softer`, `--brand-ring`, serta teks kontras otomatis `--brand-on` berbasis luminansi), warna latar (`--bg-body`), warna teks (`--text-primary`), font, dan skala radius (`--radius-sm/md/lg`).
     - Mode Dark (`[data-theme="dark"]`) memakai permukaan gelap kontras tinggi (`#0a0b0d`, `#121417`, `#eceef0`) dengan aksen `--brand-color` turunan `color-mix(in srgb, var(--brand-base) 74%, #ffffff)` agar identitas warna sekolah tetap hadir dan terbaca jelas.
  3. **Penyelarasan Komponen `proctor/dashboard.php` & `proctor/live.php`**:
     - Terapkan `.page-head` (`.eyebrow`, `h1`, `.sub`, `.actions`), `.empty` state, kartu ujian dengan radius & tipografi `.mono` konsisten, dan `.statgrid` 4-kolom hairline menggantikan 4 kartu gradien neon (kartu *Flag Perangkat/Layar* tetap tombol/keyboard filter interaktif).
     - Terapkan tabel hairline + filter pill + modal `Lapor Admin` + highlight baris berbasis token (`--danger-soft`, `--warn-soft`, `--ok-soft`) agar terbaca di Light maupun Dark Mode tanpa mengubah logika Alpine.js, event WS/polling, label tombol RBAC (`Eject`, `Suspend Menu`, `Lapor Admin`), maupun aset lokal tanpa CDN.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `Proctor\DashboardController::index()` (`views/proctor/dashboard.php`) dan `Proctor\LiveController::monitor()` (`views/proctor/live.php`), keduanya mewarisi `views/layouts/proctor.php` yang meng-include `_frontend_config.php` dan `_access_request_notifier.php`.
  - *Shared state*: baca read-only dari `SettingModel` (`settings` table/cache) dan `localStorage['theme']` (shared dengan `layouts/admin.php`); tidak mengubah rute, skema DB, Redis, API JSON, atau perilaku role `proctor` vs `admin`/`guru`.
- **Trade-off & Batasan Validasi**:
  - `color-mix()` menuntut browser modern (Chromium 111+, Firefox 113+, Safari 16.2+); fallback warna dasar tetap dideklarasikan sebelum `color-mix()` agar browser lama tidak kehilangan warna.
  - Uji otomatis memverifikasi HTML/CSS ter-render, sanitasi setting kustom, DOM Lightpanda, serta regresi PHP/Node proctor; inspeksi visual akhir di browser desktop/mobile tetap disarankan.

---

# Explicit State Live EXAMBRO, Integrasi EXAMBRO & Integrasi SEB — disetujui 2026-11-17

- **Tujuan**: memisahkan state & aksi **Live EXAMBRO** (sesi kiosk & perangkat) dari **Keamanan / Suspend** (akun), memutus deadlock *"ujian selesai + tambah waktu (`extendTime`) -> error wajib EXAMBRO"*, menyingkirkan *implicit state* pada integrasi **EXAMBRO** & **SEB**, serta memperbaiki pembacaan Redis Hash `kiosk_live` di `Proctor\LiveController` pada **satu branch fitur baru dari `main` pasca-merge `feat/proctor-explicit-state`**, tanpa mengubah konfigurasi Railway.
- **Keputusan Arsitektur & UX / DX / AX (disetujui user 2026-11-17)**:
  1. **Pemisahan Live EXAMBRO vs Keamanan (`Suspend`) & Aksi Dua-Arah (`KioskLiveController`, `AttemptTransition`, `DeviceBan`, `views/admin/kiosk/{live,devices}.php`, `StateRegistry`)**:
     - Pisahkan **Live EXAMBRO (`/admin/kiosk/live`)** khusus untuk state sesi kiosk & perangkat: hapus aksi akun `lock` / `eject_lock` (`ProctorAction::lockAccount()`) dari Live EXAMBRO agar ban/unban akun tetap satu pintu di `/admin/suspend` (di Live EXAMBRO tampilkan status `account_banned` read-only + tautan ke `/admin/suspend`).
     - Ekspos state eksplisit di `KioskLiveController::data()`: `kiosk_presence_state` (`online` <=30s, `stale` 31–90s, `offline` saat Redis sehat tapi kunci absen, `redis_degraded` saat Redis tak terjangkau — dilarang menyamar menjadi `'offline'`), `attempt_id`, `attempt_status` (`0|1|2|4`), `pause_reason`, `user_is_active`, dan `device_ban_state` (`active|none`) dengan fallback `device_id` dari audit/sesi bila `kiosk_live` sudah terprune.
     - Sediakan 4 aksi kiosk/perangkat eksplisit dua-arah pada `POST /admin/kiosk/live/action`: `eject` (`PAUSED`, `pause_reason = 'proctor_eject'`), `resume_kiosk` (helper baru `AttemptTransition::resumeKioskPausedAttempt()` yang memulihkan `PAUSED` ber-alasan `proctor_eject`/`device_ban_eject` ke `ACTIVE` hanya bila `users.is_active = 1`, **tanpa** membuka blokir akun & **tanpa** mereset `cheat_strikes`), `ban_device`, dan `unlock_device` (memanggil `DeviceBan::unlock()` langsung dari Live EXAMBRO selain `/admin/kiosk/devices`).
     - Perbaiki filter `KioskLiveController::index()` (`tests.deleted_at IS NULL`), `data()` (`users.deleted_at IS NULL` + deduplikasi per `user_id`), serta ganti `<script>` CDN `alpinejs` di `admin/kiosk/live.php` dan `admin/kiosk/devices.php` ke aset lokal `vendor/alpinejs/alpine.min.js` agar berjalan di jaringan sekolah tanpa internet.
  2. **Perbaikan Bug `extendTime` Pasca-Ujian Selesai (`TestController::extendTime`, `views/admin/tests/index.php`, `exam-app.js`, `take.php`, `bundle/exam.php`)**:
     - Hitung ulang `$newEndTime` berbasis `max(time(), $currentEndTs) + ($extraMinutes * 60)` (tidak lagi terpaku `$test->begin_time + $newDuration` yang membuat `end_time` tetap di masa lalu saat jadwal sudah lewat), sinkronkan `duration_minutes` bila perlu, dan sertakan `end_time_ms` dalam broadcast Redis `extend_time` serta pembaruan timer di `exam-app.js` dan `take.php`.
     - Tambahkan opsi eksplisit di modal Tambah Waktu (`/admin/tests`): checkbox opsional *"Buka kembali peserta yang selesai otomatis karena waktu habis (`expiry_cron`)"* (`reopen_expired_attempts`); bila dicentang, buka **hanya** `COMPLETED (3)` ber-alasan `completion_reason = 'expiry_cron'` kembali ke `ACTIVE (1)` (`completion_reason = 'none'`, `finished_at = NULL`, clear cache attempt), tanpa pernah membuka `manual_submit` maupun `auto_submit_cheat`.
  3. **Memutus Deadlock `KioskPresence` / Bundle EXAMBRO (`KioskPresence`, `ExamApiController`, `ExamController`, `views/bundle/exam.php`, `kiosk-integration.js`)**:
     - Pisahkan fase **`entry`** (`init`, `take`, `prepare`) dari fase **`work`** (`autosave`, `autoSync`, `finish`, `saveAnswer`): ketika `kiosk_live` kosong/kedaluwarsa sesudah `started_at + 120s`, fase `entry` mengizinkan masuk dengan kunci grace baru `kiosk_entry_grace:{testId}:{userId}` (TTL 120s, juga dipasang pada `extendTime` reopen & `resume_kiosk`) apabila request membawa konteks APK Kiosk yang terverifikasi (`DeviceFlagService::isKioskAppContext()` + kecocokan `SessionTakeover::deviceKey($userId)` bila tersedia). Ini memberi jalan bagi `init()` mengeluarkan `ws_token` agar `HeartbeatManager` langsung menyala 15 detik berikutnya, sementara endpoint `work` (`autosave`/`finish`) tetap wajib memiliki `kiosk_live` segar (<75s).
     - Perbaiki `views/bundle/exam.php`: kirim header `'X-Requested-With': 'kiosk-bundle'` pada `fetch('/api/exam/init')` dan aktifkan kembali `CommsBridge.setExamActive(true)` saat re-entry dari hasil/dashboard setelah penambahan waktu; periksa konteks APK di `Student\ExamController::prepare()`. Opsional terpisah jika APK boleh diupdate: sediakan endpoint pre-heartbeat / recovery 403 di `cbt-kiosk-app` (`MainActivity.kt` tidak terjebak lock `"EXAM_SESSION"`/`"TOKEN"`).
     - Ekspos alasan rinci dari `KioskPresence::check()` (`no_heartbeat`, `stale_heartbeat`, `redis_unavailable`, `no_attempt`, `seb_unverified`, `seb_required`) pada respons `ExamApiController::kioskRequiredJson()` dan `ExamController::kioskBlockedJson()` (`kiosk_reason` / `reason` eksplisit).
  4. **Explicit State Integrasi SEB (`SebService`, `SebController`, `DeviceFlagService`, `ExamApiController`, `ExamController`, `KioskSettingsController`, `views/admin/kiosk/index.php`, `views/layouts/student.php`, `views/student/exam/take.php`, `public/assets/exam-app.js`)**:
     - Hapus kompresi `seb_unverified` menjadi `kiosk_required`/`seb_required` di `ExamApiController::kioskRequiredJson()` & `ExamController::kioskBlockedJson()` (gunakan `SebService::denyAuditReason()`).
     - Tambah mekanisme self-heal `/api/seb/verify` di jalur ujian dinamis (`take.php` / `exam-app.js`, menyamai `static_exam_template.php`) dengan pembacaan CSRF terbaru saat menerima `403` `seb_unverified`/`seb_required` dan `window.SafeExamBrowser.security.updateKeys` tersedia.
     - Perjelas deteksi iPadOS Desktop Mode secara eksplisit pada klien Safari iOS (hindari false-positive macOS desktop asli), bedakan `seb_verified` vs `iphone_safari_fallback` vs `kiosk_native`, dan tampilkan versi/fingerprint `ConfigKey` SEB aktif di `/admin/kiosk` beserta peringatan saat perubahan `kiosk_exit_password` menginvalidasi `.seb` lama (dan bedakan error `seb_config_mismatch` vs belum terverifikasi).
  5. **Perbaikan Terkait & Sinkronisasi Bundle (`Proctor\LiveController`, `StateRegistry`, `UiBundleBuilder`)**:
     - Perbaiki `Proctor\LiveController::buildParticipantsSnapshot()` (`L159-176`) yang memanggil `$redis->mGet()` / `get()` pada `kiosk_live:{$testId}:{$userId}` (seharusnya `hGet($key, 'ts')` karena kunci bertipe Redis Hash).
     - Daftarkan mesin state baru di `StateRegistry.php` & `FrontendConfig::statusCodes()`, serta jalankan `php spark cbt:build-ui-bundle` (`scripts/cbt.sh bundle build`) setelah mengubah `Views/bundle/*` & `exam-app.js`.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `KioskLiveController`, `Proctor\LiveController`, `KioskDeviceController`, `TestController::extendTime`, `AttemptTransition`, `KioskPresence`, `SebService`, `DeviceFlagService`, `ExamApiController`, `ExamController`, `StaticAssetController`, `views/admin/kiosk/*`, `views/admin/tests/index.php`, `views/bundle/exam.php`, `views/layouts/student.php`, `views/student/exam/take.php`, `public/assets/exam-app.js`, dan artefak `public/ui-bundle/*`.
  - *Shared state*: MariaDB (`tests`, `test_attempts`, `users`, `kiosk_banned_devices`, `exam_kiosk_events`, `settings`), Redis DB 0 (`kiosk_live:*`, `kiosk_entry_grace:*`, `kiosk_hb_ctx:*`, `kiosk_device_ban:*`, `seb_verified:*`, `user_login_device:*`, `exam_events`), serta CI4 file/Redis cache (`attempt_*`, `active_attempt_*`, `test_*`).
- **Trade-off & Batasan Validasi**:
  - Jalur `kiosk_entry_grace` berbasis konteks APK + binding sesi memungkinkan APK terpasang langsung pulih tanpa rebuild APK, dengan *trade-off* batas perlindungan `init()` bergantung pada header `X-Requested-With` / `SessionTakeover::deviceKey` sampai heartbeat pertama (<=15s), sementara penulisan jawaban (`autosave`/`finish`) tetap fail-closed mewajibkan `kiosk_live` aktif.
  - Opsi membuka ulang `expiry_cron` saat `extendTime` hanya menyentuh peserta yang waktunya habis tanpa submit manual/auto-submit curang; memerlukan pengecekan runtime pasca-implementasi (`php -l` hanya memeriksa sintaks parser, sehingga wajib dijalankan PHPUnit/integrasi MariaDB sementara + Redis uji, `php spark states:check --json`, `php spark cbt:build-ui-bundle`, dan Node `Resilience` VM tests; uji perangkat APK/SEB iOS fisik tetap berada di luar harness CLI).

---

# Explicit State @/proctor & Role 'proctor' — disetujui 2026-11-17

- **Tujuan**: menghilangkan seluruh *implicit state* dan *silent failure* pada subsistem `@/proctor` beserta seam lintas-layanan terkait pada branch fitur `feat/proctor-explicit-state` dari `main` (`c839ecf`), tanpa mengubah konfigurasi Railway.
- **Keputusan Desain (disetujui user 2026-11-17)**:
  - **Paket Penuh Explicit State `@/proctor`**: pisahkan sinyal kehadiran peserta (`ws_connected`, `kiosk_heartbeat_state`, `web_recent`, `presence_state`), tambahkan endpoint `GET /proctor/live/(:num)/snapshot` + polling fallback saat WS/PubSub terganggu, sinkronkan event real-time seluruh aksi, dedup laporan pengawas dengan ID stabil + `after_id`, perbaiki `WebSocketServe` & `WebSocketToken` proctor, dan daftarkan di `StateRegistry`.
  - **Aktivasi Role `'proctor'` via `RolePolicy`**: akun `proctor` mendapat akses penuh `/proctor/*` & `Lapor Admin` tanpa akses `/admin/*` atau `/student/*`, bebas dari aturan idle/takeover/antrean siswa, melihat seluruh ujian aktif (`is_enabled = 1`), dan tersedia di Manajemen Pengguna (`/admin/users`).
  - **Kolom Eksplisit `test_attempts` + `LOCKED (4)`**: tambah migrasi kolom `pause_reason` & `completion_reason` pada `test_attempts` dengan guard schema aman pra-migrasi (`AttemptReasonSchema`), pakai `AttemptStatus::LOCKED (4)` eksplisit pada `ProctorAction::lockAccount()` (`account_ban`) & final ban `ExamService::handleCheat()` (`cheat_ban`), sementara `PAUSED (2)` khusus untuk jeda sesi tanpa nonaktif akun (`proctor_eject`, `device_ban_eject`).
  - **Tombol Cepat `Eject` Admin di `/proctor/live`**: tambah aksi cepat `POST /proctor/live/eject-student` khusus `admin`; role `guru` (tetap terisolasi A8) dan `proctor` tetap memakai modal `Lapor Admin`.
- **Cakupan Teknis**:
  1. **`RolePolicy` & Aktivasi Role `'proctor'` (`RolePolicy`, `Routes`, `AuthController`, `Home`, `MultiLoginFilter`, `QueueController`, `RoleFilter`, `views/layouts/proctor.php`, `views/admin/users/*`)**:
     - Terapkan `RolePolicy` sebagai sumber kebenaran tunggal untuk `homePath`, `routeScope`, `exemptStudentSession`, `canAccessAdminPanel`, `canEjectInLiveProctor`, `canReportToAdmin`, `canReceiveProctorReports` (`admin` saja), dan `canReceiveAccessRequests` (`admin | guru`).
     - `RoleFilter` mengembalikan JSON `401/403` untuk request AJAX/JSON agar polling/snapshot proctor tidak tertelan redirect HTML.
  2. **Migrasi & Siklus Status Eksplisit (`AddExplicitAttemptReasonsToTestAttempts`, `AttemptReasonSchema`, `AttemptStatus`, `AttemptTransition`, `ProctorAction`, `ExamService`, `ScoringEngine`, `FinalizeExams`, `StudentApiController`, `ExamController`, `ExamApiController`, `ExamStatusController`, `DashboardController`, `SuspendController`, `UserAuthState`, `KioskLiveController`, `SebService`, `KioskController`, `kiosk-heartbeat.php`, `AuthUnbanAdmin`)**:
     - `pause_reason`: `'none' | 'cheat_ban' | 'account_ban' | 'proctor_eject' | 'device_ban_eject'`.
     - `completion_reason`: `'none' | 'manual_submit' | 'auto_submit_cheat' | 'expiry_cron'`.
     - `AttemptStatus::LOCKED (4)` masuk `activeQueryValues()`, `expirySweepRawValues()`, `scoringCompletableRawValues()`, dan `pausedOrLockedRawValues()`; dikeluarkan dari `terminatedOrCompletedRawValues()` serta `StudentApiController::results()` (`status = 3` saja) agar attempt terkunci tidak pernah bisa di-retake atau muncul sebagai hasil ujian selesai, namun tetap dapat dibuka oleh Admin via `release` / `resetStrikes` atau dinilai saat kadaluarsa oleh `finalize:expired`.
     - `ProctorAction::lockAccount()` membersihkan token WS/idle/device/session Redis (kecuali sesi aktif) dan mem-publish event ke seluruh `test_id` terdampak (walau soket siswa offline).
  3. **Realtime WebSocket & Kehadiran Multi-Sinyal (`WebSocketServe`, `WebSocketServerHandler`, `WebSocketToken`, `LiveController`, `views/proctor/*`, `views/layouts/proctor.php`)**:
     - `WebSocketServe`: ganti `$pubSubConnecting` boolean dengan enum state `disconnected | connecting | subscribed` yang selalu reset pada `error`/`close` + perbarui `pubSubHealthy` pada handler dan frame `connected`/`heartbeat`.
     - `WebSocketToken::issueProctorToken()` mengembalikan `null` jika Redis gagal dan mengindeks `user_ws_proctor_tokens:{userId}`; `revokeAllForUser()` & `session_expired` turut mencabut soket proctor.
     - `WebSocketServerHandler`: catat `ws_presence:{testId}` (TTL 120s, refresh saat `pong`), dan hanya kirim `student_disconnected` bila koneksi terakhir user untuk `test_id` tersebut tertutup.
     - `LiveController` (`DashboardController` jadwal eksplisit `scheduled | running | ended_recent | ended`, `monitor`, `snapshot`, `ejectStudent`, `reportStudent`), `proctor/live.php` (fix `POST` logout, non-hardcode `Selesai` & `max_cheat_strikes`, fix `"null"` lastname, resync snapshot + `CbtPolling` fallback + token refresh tanpa auto-kick `/login`, tangani semua event lifecycle & filter `resolved_action`/`exam_test_id`), dan `/api/keep-alive` di `layouts/proctor.php`.
  4. **Dedup & Scoping Laporan (`ActivityLogModel`, `NotificationController`, `views/layouts/_access_request_notifier.php`) & AX (`FrontendConfig`, `StateRegistry`)**:
     - `ActivityLogModel::log()` mengembalikan `int|false` (`insertID`); `NotificationController::proctorReports()` memakai cursor `after_id`, menolak peran `proctor`/`siswa` (`403` via `RolePolicy::canReceiveAccessRequests`), tetap mempertahankan isolasi kepemilikan `guru` (selaras `GuruIsolationTest`), sementara `_access_request_notifier.php` meng-scope `sessionStorage` per `user_id`, memakai dedup `rep_{id}`, mengantrekan laporan supervisor saat modal lain terbuka, dan membatasi modal `"Buka Suspend Menu"` khusus `admin` (`RolePolicy::canReceiveProctorReports`).
     - `AttemptReasonSchema` memeriksa `SHOW COLUMNS FROM test_attempts` (di-cache per objek koneksi DB) agar tidak tertipu `dataCache` CI4 saat pra/pasca-migrasi.
     - Perluas `FrontendConfig::statusCodes()` dan `StateRegistry` dengan mesin state proctor (`proctor_role_policy`, `proctor_connection_state`, `proctor_participant_presence`, `proctor_report_lifecycle`).
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `ProctorAction` (`KioskLiveController`, `SuspendController`, `LiveController::ejectStudent`); `AttemptStatus` & `AttemptTransition` (`ExamService`, `ScoringEngine`, `FinalizeExams`, `AuthUnbanAdmin`, `Student/ExamController`, `Api/ExamApiController`, `Api/StudentApiController`, `Api/ExamStatusController`, `Api/KioskController`, `SebService`, `UserAuthState`, `Admin/DashboardController`); `WebSocketToken` & `WebSocketServerHandler` (`LiveController`, `AuthController`, `MultiLoginFilter`, `WebSocketServe`); `NotificationController` & `_access_request_notifier.php` (`layouts/admin.php`, `layouts/proctor.php`).
  - *Shared state*: tabel `test_attempts` (+ kolom `pause_reason`, `completion_reason` ber-guard `AttemptReasonSchema`), `users`, `activity_logs`, `student_access_requests`; Redis DB 0 (`ws_proctor_token:*`, `user_ws_proctor_tokens:*`, `ws_presence:*`, `kiosk_live:*`, `active_sessions`, `user_auth_state:*`, `exam_events`).
- **Trade-off & Batasan Validasi**:
  - Mengirim event `proctor_alert` (termasuk `cheat_strike`, `student_started`, `student_finished`, `attempt_released`, `strikes_reset`, `attempt_removed`, `ejected`) menambah trafik Pub/Sub ringan per transisi, namun menghilangkan kebutuhan pengawas me-reload manual.
  - Guard `AttemptReasonSchema` mencegah crash SQL pada kontainer live sebelum migrasi dijalankan, namun kolom eksplisit baru terpersisten di DB setelah `php spark migrate` (catatan: tabel `test_attempts` pada MariaDB lokal sudah memiliki kolom tersebut, dan skenario pra-migrasi juga diuji via `DROP COLUMN` pada `TEMPORARY TABLE`).
  - Perubahan daemon WS (`WebSocketServe`, `WebSocketServerHandler`) memerlukan restart kontainer `websocket` saat rollout; proses ReactPHP event loop `WebSocketServe::run()` hanya diverifikasi lewat pemeriksaan sintaks + uji handler (`WebSocketServerHandlerTest`), belum uji soot/reconnect langsung ke daemon hidup.
  - Kontainer `cbtmin1_php` tidak menyertakan `phpunit` (`--no-dev`), sehingga uji kelas `Tests\*` dijalankan via shim PHPUnit ringan + uji integrasi `TEMPORARY TABLE` + uji VM JavaScript `node --test` (catatan: `priority1-silent-failures.integration.php` melewati 75 cek kecuali 1 sub-cek `kiosk-heartbeat.php` yang butuh `proc_open()` yang dinonaktifkan di `php.ini`, dan `exam-retry.test.cjs` memiliki 1 kegagalan pra-ada pada `exam-app.js` yang tidak disentuh branch ini).
  - Hasil validasi terakhir: `php -l` bersih sintaks parser-level, `php spark states:check --json` (`consistency.ok = true`), unit shim (`32/32 pass`), `proctor-explicit-state.integration.php` (`49/49 pass`), `cheat-flow.integration.php` (`157 checks, 0 fail`), `state-core.integration.php` (`21 checks, 0 fail`), `seb-support.integration.php` (`60 checks, 0 fail`), dan 4 suite Node CJS (`proctor-explicit-state`, `websocket-isolation`, `access-request-and-popup`, `seb-support`: `22/22 pass`).

---

# Perbaikan Toggle Password & Pesan Error Login Seragam — disetujui 2026-11-16

- **Tujuan**: memperbaiki bug visual/interaksi ikon mata password pada `/login`, form pengguna Admin, dan form persiapan ujian, serta memperjelas pesan gagal login seragam bagi siswa terblokir pada branch fitur `fix/password-toggle-and-login-error` dari `origin/main` (`472b87b`), tanpa mengubah konfigurasi Railway atau bundle APK.
- **Keputusan Desain (disetujui user 2026-11-16)**:
  - **Pesan Login Seragam (A6)**: ubah pesan gagal login pada `AuthController::attemptLogin()` menjadi `"Username atau password salah, atau akun Anda terblokir."` di kedua cabang kegagalan agar tetap anti-enumerasi sekaligus memberi petunjuk bagi siswa yang terblokir.
  - **Cakupan Toggle Password**: perbaiki `/login` (`views/auth/login.php`), form pengguna Admin (`views/admin/users/form.php`), dan halaman persiapan ujian (`views/student/exam/prepare.php`); biarkan kolom password pada mode edit Admin tetap kosong secara default (karena password tersimpan sebagai hash satu arah Argon2ID) dan biarkan `views/bundle/login.php` tetap tanpa ikon mata.
- **Cakupan Teknis**:
  1. **`views/auth/login.php`**: tambahkan definisi `.d-none { display: none !important; }` (halaman ini tidak memuat Bootstrap CSS), perluas `.password-wrap input[type="password"], .password-wrap input[type="text"]` agar `padding-right: 44px` bertahan saat password ditampilkan, sembunyikan ikon reveal bawaan Edge (`::-ms-reveal`, `::-ms-clear`), serta tambahkan `aria-pressed="false"`.
  2. **`views/admin/users/form.php` & `views/student/exam/prepare.php`**: tambahkan class `toggle-password` yang hilang pada `<button>` toggle password (serta `data-label-show`/`data-label-hide` dan `aria-pressed="false"` pada `prepare.php`), dan sembunyikan `::-ms-reveal`/`::-ms-clear` pada `#password` dan `#exam_password`.
  3. **`views/layouts/_password_toggle.php`**: ekstrak handler JS `.toggle-password` bersama untuk sinkronisasi ikon (`.icon-eye, .bi-eye` / `.icon-eye-slash, .bi-eye-slash`), `input.type`, `aria-label`, dan `aria-pressed` pada inisialisasi, `pageshow`, dan `click`.
  4. **`AuthController::attemptLogin()` & Tes A6 (`AuthHardeningTest`, `cheat-flow.integration.php`, `password-toggle-and-login-error.test.cjs`)**: perbarui pesan error seragam pada baris 90 dan 117 serta tambahkan uji unit/integrasi untuk akun nonaktif (`is_active = 0`), toggle CSS/HTML/JS ketiga view, dan pencegahan false-positive deteksi keyword inline.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `AuthController::attemptLogin()` melayani `/login` (`views/auth/login.php`) dan login API JSON APK Kiosk (`views/bundle/login.php`); `views/layouts/_password_toggle.php` di-include oleh `views/auth/login.php` (sebelum `<script>` utama agar uji `access-request-and-popup.test.cjs` tetap membaca blok `<script>` terakhir), `views/admin/users/form.php` (`/admin/users/create` & `/admin/users/edit/(:num)`), serta `views/student/exam/prepare.php` (`/student/exam/prepare/(:num)`).
  - *Shared state*: tidak mengubah skema DB, kunci Redis, rute, maupun bundle statis APK. Kata `'terblokir'` tidak cocok dengan deteksi inline `'dinonaktifkan' | 'ditangguhkan' | 'diblokir' | 'dikunci'` di `auth/login.php` & `bundle/login.php`, sehingga salah ketik password biasa tidak memunculkan tombol merah Request Unban secara keliru (siswa terblokir tetap dapat memakai tautan `"Minta Bantuan Pengawas"` di bawah form, sedangkan sesi aktif yang di-ban tetap menerima `'Akun Anda telah dinonaktifkan.'` dari `AuthFilter` / `SessionGuardFilter`).
- **Trade-off & Batasan Validasi**:
  - Menyeragamkan pesan `"Username atau password salah, atau akun Anda terblokir."` menjaga proteksi A6 anti-enumerasi akun (pengamat eksternal tetap tidak dapat membedakan password salah vs akun diblokir), dengan *trade-off* siswa terblokir perlu membaca petunjuk akhir kalimat dan menekan tautan `"Minta Bantuan Pengawas"`.
  - Validasi lokal: `php -l` lolos pada 7 berkas PHP yang diubah/ditambah (gate sintaks parser saja); render CI4 `view()` + `vm.Script` lolos pada 11 skrip inline (`auth/login`, `admin/users/form`, `student/exam/prepare`); simulasi runtime `AuthController::attemptLogin()` pada `TEMPORARY TABLE` MariaDB lolos untuk 4 kasus (`missing_user`, `wrong_password`, `banned_valid_pw`, `locked_valid_pw`); `cheat-flow.integration.php` (154/154), `seb-support.integration.php` (60/60), `state-core.integration.php` (21/21), serta Node `Resilience` (151/152 lolos pada 15/16 berkas termasuk 4/4 `password-toggle-and-login-error.test.cjs` & 6/6 `access-request-and-popup.test.cjs`; 1 gagal pra-ada dari `main` pada `exam-retry.test.cjs`: `setExamClientPhase is not defined`). Batas validasi: `vendor/bin/phpunit` tidak terpasang di kontainer `--no-dev` dan Chromium/Playwright fisik tidak tersedia di host, sehingga visibilitas CSS dan klik DOM nyata diverifikasi lewat inspeksi CSS, output HTML CI4, serta harness VM JS.

---

# Dukungan Safe Exam Browser (SEB) untuk Perangkat iPhone/iOS — disetujui 2026-11-16

- **Tujuan**: menggantikan fallback Safari + flagging pada perangkat iPhone dengan dukungan **Safe Exam Browser (SEB)** resmi (App Store) pada branch fitur `feat/ios-seb-support` dari `main` (`c46047e`, diselaraskan dengan `origin/main` `29d48e5`), dengan penambahan minimal tanpa migrasi tabel `tests`, tanpa mengubah APK Android, dan tanpa menyentuh Railway.
- **Keputusan Desain (disetujui user 2026-11-16)**:
  - **Kebijakan Safari iPhone (`require_kiosk = 1`)**: saat `seb_enabled = 1`, Safari iPhone diblokir secara default dan diarahkan ke tombol 1-tap `sebs://.../seb/config.seb` (atau `seb://` pada HTTP), disertai sakelar fallback opsional `seb_allow_safari_fallback` di `/admin/kiosk`. Saat `seb_enabled = 0`, perilaku Safari + flagging lama tetap dipertahankan.
  - **Konfigurasi Global Sekolah**: 1 endpoint publik `GET /seb/config.seb` dengan `startURL` ke `/login`, disimpan di tabel `settings` (`group = 'kiosk'`). Password keluar pengawas memakai `kiosk_exit_password` (`hashedQuitPassword`), ditambah `quitURL` bertoken acak (`seb_quit_token`) yang hanya ditautkan setelah ujian selesai.
  - **Verifikasi Kriptografis `WKWebView` iOS**: SEB 3.x iOS (`WKWebView`) tidak mengirim header `X-SafeExamBrowser-ConfigKeyHash` pada request/AJAX; server mendukung header HTTP (SEB desktop/klasik) sekaligus SEB JS API (`SafeExamBrowser.security.updateKeys()` → `configKey`) melalui login form (`seb_url`, `seb_ck_hash`) dan `POST /api/seb/verify`, lalu mengikat status terverifikasi ke sesi & Redis (`seb_verified:{userId}` terikat `login_token`, `config_key`, dan hash `User-Agent`).
- **Cakupan Teknis**:
  1. **`App\Libraries\SebService` & `App\Controllers\Api\SebController`**:
     - Menyusun XML plist `.seb` (`mobileEnableASAM`, `allowQuit`, `hashedQuitPassword`, `quitURL`, `sendBrowserExamKey`, `startURL`, dll.) dan menghitung **ConfigKey** sesuai spesifikasi SEB (buang `originatorVersion` & dict kosong, urutkan key rekursif *case-insensitive*, JSON `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE`, `sha256`).
     - Rute: `GET /seb/config.seb` (publik, di luar `apiratelimit` agar tidak terkena batas IP NAT sekolah, `Content-Type: application/seb`, `Cache-Control: no-store`), `GET /seb/quit/(:segment)` (validasi token `hash_equals`), dan `POST /api/seb/verify` (grup `api` berfilter `auth` + CSRF + `apiratelimit`).
  2. **Gerbang Kiosk & Telemetry (`KioskPresence`, `DeviceFlagService`, `ExamController`, `ExamApiController`, `StaticAssetController`, `AuthController`, `Proctor\LiveController`, `proctor/live.php`)**:
     - `KioskPresence::check()`, `ExamApiController::verifyKioskStartContext()`, `ExamController::prepare()/start()`, dan `StaticAssetController::serve()` meloloskan sesi SEB terverifikasi (`device_class = 'seb'`, `kiosk_bypass = false`), menolak klaim `SEB/` palsu (`seb_unverified`), dan memblokir Safari iPhone saat `seb_enabled = 1 && seb_allow_safari_fallback = 0`.
     - `AuthController::attemptLogin()` memverifikasi payload/header SEB setelah `session()->regenerate(true)`; `AuthController::logout()` membersihkan kunci `seb_verified:{userId}`.
     - `Proctor\LiveController` & `proctor/live.php` menampilkan badge `SEB` + filter `SEB` tanpa menandai peserta SEB sebagai `Perlu Perhatian`.
  3. **UI Siswa & Admin (`views/admin/kiosk/index.php`, `KioskSettingsController`, `views/auth/login.php`, `views/layouts/student.php`, `views/student/dashboard.php`, `views/student/exam/prepare.php`, `views/student/exam/result.php`, `views/student/exam/take.php`, `views/admin/static/static_exam_template.php`, `public/assets/exam-app.js`)**:
     - Panel SEB di `/admin/kiosk` (toggle aktif, AAC/Assessment Mode, fallback Safari opsional, link/copy URL config & ConfigKey).
     - Tombol `Buka di Safe Exam Browser (SEB)` (`sebs://...`) + unduh `.seb` di `login.php` & `student/dashboard.php` untuk iPhone Safari saat `seb_enabled = 1`; sinkronisasi otomatis `SafeExamBrowser.security.updateKeys()` di `login.php`, `layouts/student.php`, `prepare.php`, `static_exam_template.php`; tombol keluar SEB (`quitURL`) di `result.php` & `dashboard.php` hanya ketika berada di dalam SEB dan tidak ada attempt aktif/paused; serta lewati `fullscreenConsentOverlay` saat berada di dalam SEB (`isSebApp()`) sambil mempertahankan deteksi `visibilitychange`/`blur`.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `SebService::isVerifiedRequest()` dipanggil oleh `KioskPresence::check()` (dipakai `ExamController::{take,saveAnswer,autoSync,finish}` dan `ExamApiController::{init,autosave,autoSync,finish,deviceStatus}`), `ExamApiController::verifyKioskStartContext()`, `ExamController::{prepare,start}`, `StaticAssetController::serve()`, serta `DeviceFlagService::resolveDeviceClass()`. `AuthController::{attemptLogin,logout}` mengelola pembuatan/pencabutan ikatan `seb_verified`; `KioskSettingsController::{index,update}` mengelola setelan SEB di `settings`; `Proctor\LiveController::monitor()` & `proctor/live.php` merender status/filter `SEB`.
  - *Shared state*: tabel `settings` (`seb_enabled`, `seb_enable_aac`, `seb_allow_safari_fallback`, `seb_quit_token`, `kiosk_exit_password`), `exam_kiosk_events`, sesi CI4 (`seb_config_key`, `seb_ua_hash`), kunci Redis `seb_verified:{userId}` (TTL 24 jam) dan `exam_device_flag:{testId}:{userId}`, serta aset statis (`public/assets/exam-app.js` + halaman `public/static/*.html` perlu di-regenerate bila ada ujian statis aktif; `cbt-kiosk-app` Android APK dan konfigurasi Railway tidak disentuh).
- **Trade-off & Batasan Validasi**:
  - Konfigurasi `.seb` global tanpa password dekripsi file memudahkan siswa membuka 1 tautan `sebs://` untuk semua ujian, namun tidak 100% kebal spoofing teknis: pihak di desktop yang mengunduh `/seb/config.seb` dapat menghitung `ConfigKey` dan memalsukan `User-Agent: ... SEB/...` + payload hash; fitur ini menutup efektif jalur termudah siswa iPhone (memakai Safari/Chrome biasa untuk berpindah aplikasi).
  - Penguncian tingkat OS di iPhone bergantung pada dukungan & persetujuan prompt Apple Assessment Mode (AAC/`mobileEnableASAM`) oleh SEB iOS 3.x pada perangkat fisik.
  - Validasi lokal pasca-merge `origin/main` (`29d48e5`): `php -l` lolos pada 23 berkas PHP terkait (*gate* parser sintaks saja), `node --check` pada `exam-app.js` dan parse `vm.Script` skrip inline 9 view lolos, `seb-support.integration.php` (60/60 checks), `state-core.integration.php` (21/21 checks), `cheat-flow.integration.php` (154/154 checks), serta 15 berkas Node `Resilience` (147/148 test lolos; 14/15 berkas lolos penuh termasuk `seb-support.test.cjs` 4/4 & `access-request-and-popup.test.cjs` 6/6; 1 gagal pra-ada dari `origin/main` pada `exam-retry.test.cjs` 21/22: `setExamClientPhase is not defined` di `exam-app.js`). Batas validasi: `vendor/bin/phpunit` tidak tersedia di kontainer `--no-dev`, dan uji perangkat iPhone + aplikasi Safe Exam Browser fisik belum dijalankan.

---

# Perbaikan Verifikasi Request Unban/Reset Sesi & Popup Admin/Proctor — disetujui 2026-11-16

- **Tujuan**: menghilangkan *self-reset* semu tanpa verifikasi pada alur `Request Unban` / `Request Reset Sesi` siswa, mengamankan jalur pasca-ban ujian, serta memastikan popup persetujuan/penolakan muncul andal di halaman `admin` dan `proctor` (`admin` + `guru` terisolasi A8) pada branch fitur baru dari `main` (`c46047e`), tanpa mengubah konfigurasi Railway/demo.
- **Keputusan Desain**:
  - `SessionTakeover::TAKEOVER` (pengambilalihan otomatis pada perangkat kiosk yang sama saat `prevent_multi_login = 1`) dipertahankan untuk pemulihan crash aplikasi, sedangkan seluruh pengajuan lewat `Request Unban` / `Request Reset Sesi` wajib melalui verifikasi identitas siswa dan hanya dapat disetujui/ditolak oleh Admin/Proctor.
  - Role `guru` (Proctor di `/proctor`, `/proctor/live/*`, `/admin/*`) diizinkan melihat dan memutus permintaan siswa yang `test_id`-nya dimiliki guru tersebut (aturan isolasi A8); permintaan tanpa `test_id` atau di luar kepemilikan guru tetap khusus `admin`.
- **Cakupan Teknis**:
  1. **Gerbang Verifikasi & Penghapusan `already_resolved` Semu (`AuthController`, `StudentAccessRequestService`, `LoginThrottle`, `views/auth/login.php`, `views/bundle/login.php`)**:
     - `AuthController::submitAccessRequest()` wajib memverifikasi identitas pemohon **sebelum** memeriksa status ban/sesi atau membuat entri baru: (a) sesi login aktif (`session('user_id')`), ATAU (b) `pending_access_request_user` di sesi hasil verifikasi password `attemptLogin()` (`BUSY`/`FRESH` race), ATAU (c) pasangan `username` + `password` valid via `UserModel::verifyPassword()` (dengan throttle kegagalan per-`(IP, username)` memakai `LoginThrottle::hitPair()` agar tidak menjadi jalur brute-force maupun oracle status ban A6), ATAU (d) `access_request_token` acak bertanda tangan/tersimpan di Redis (TTL terbatas, terikat `user_id` & `attempt_id`) yang diterbitkan server saat sesi ujian dikunci/ejected — menggantikan kepercayaan terhadap `attempt_id` mentah.
     - Hapus pengembalian hijau `already_resolved` pada jalur login di `submitAccessRequest()`: bila pemohon terverifikasi namun tidak sedang diblokir/paused (untuk `unban`), atau `MultiLoginPolicy::isEnabled()` nonaktif / tidak ada `user_login_token` aktif (untuk `reset_session`), kembalikan status informatif non-sukses (`status: 'not_required'`, HTTP `200`/`409`) tanpa pesan seolah reset/unban baru saja berhasil. Permintaan yang valid selalu dibuat/dikembalikan sebagai `pending` hingga Admin/Proctor memutusnya.
     - Lindungi `AuthController::checkAccessRequestStatus()` dengan `poll_token` acak per-request (dikembalikan bersama `request` pada `submitAccessRequest()` / disimpan di `student_access_requests` atau Redis) agar status permintaan tidak dapat dienumerasi lewat `request_id` sekuensial.
     - Perbarui form bantuan di `views/auth/login.php` dan `views/bundle/login.php` agar meminta `Username` dan `Password` pada pengiriman dari halaman login serta membedakan tampilan `pending`, `approved`, `rejected`, dan `not_required`.
  2. **Perbaikan Jalur Pasca-Ban Ujian & CSRF (`ExamController`, `ExamApiController`, `ExamService`, `Filters.php`, `KioskOriginCsrfFilter`, `take.php`, `exam-app.js`, `bundle/exam.php`)**:
     - Terbitkan `access_request_token` di Redis (`access_req_token:{token}` berisi `user_id`, `attempt_id`, `test_id`, TTL 30 menit) dan sertakan pada respons `lock` (`ExamService::notifyCheatBan` / `reportCheat`), `ejected` (`ExamApiController::init` sekaligus menyertakan `attempt_id`), dan `locked` (`nonWorkableAttemptResponse` / `ExamController::autoSync`).
     - Perbaiki penolakan CSRF `403` pasca-`session()->destroy()` pada browser web (`take.php` dan web `exam-app.js`): `KioskOriginCsrfFilter` / `Filters.php` mengizinkan `POST auth/access-request` yang membawa `access_request_token` valid (atau memvalidasi token CSRF hanya bila `access_request_token` valid tidak disertakan, tetap di bawah `CorsApiFilter` strict Origin/Referer dan `ApiRateLimitFilter`).
     - Perbarui `take.php`, `public/assets/exam-app.js`, dan `views/bundle/exam.php` (`promptUnbanOrRedirect` / `submitEjectedUnbanRequest`) untuk menyimpan & mengirim `access_request_token` dan `poll_token` saat polling status.
  3. **Popup Andal di Halaman Admin & Proctor (`Routes.php`, `NotificationController`, `SuspendController`, `views/layouts/_access_request_notifier.php`, `views/layouts/proctor.php`, `views/layouts/admin.php`, `views/proctor/live.php`)**:
     - Pindahkan rute `admin/notifications/proctor-reports` dan `admin/notifications/resolve-request` di `Routes.php` ke grup `role:admin,guru` (memakai isolasi kepemilikan `tests.user_id` yang sudah ada di `NotificationController` untuk `guru`), serta ubah `$notifierRoles = ['admin', 'guru']` di `_access_request_notifier.php`.
     - Ganti CDN `sweetalert2` & `alpinejs` di `views/layouts/proctor.php` dengan aset lokal `vendor/sweetalert2/sweetalert2.min.js` & `vendor/alpinejs/alpine.min.js`, dan hapus `<script>` CDN duplikat di `views/proctor/live.php`.
     - Perbaiki `_access_request_notifier.php`: jangan menekan permanen ID request `pending` ke `sessionStorage.seenAccessRequestIds` sebelum berstatus selesai; kelola penundaan (`Tutup`) hanya per-halaman disertai indikator/lencana *Permintaan Akses Tertunda* yang dapat diklik ulang; perbaiki typo kelas ikon `bi-arrow-repeat`; cegah `Swal.fire({ toast: true })` di `proctor/live.php` menutup modal keputusan yang sedang aktif.
     - Filter event WebSocket `student_access_request` di `proctor/live.php` agar `guru` hanya memproses request dengan `exam_test_id` milik ujian yang dipantau (permintaan lintas ujian miliknya tetap datang via polling `proctorReports`).
     - Perkuat `NotificationController::resolveRequest()` & `SuspendController::executeResetLoginForUser()`: batalkan/tandai gagal jika eksekusi `release` atau pembersihan Redis gagal alih-alih mengembalikan `200` setelah meng-commit `approved`, dan pastikan reset sesi login turut membersihkan `StudentIdleSession::idleKey($userId)`, mencabut token WebSocket (`WebSocketToken::revokeAllForUser`), serta memublikasikan `session_expired`.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `AuthController::submitAccessRequest` & `checkAccessRequestStatus` dipanggil oleh `auth/login.php`, `bundle/login.php`, `bundle/exam.php`, `student/exam/take.php`, dan `public/assets/exam-app.js`; `NotificationController::proctorReports` & `resolveRequest` dipanggil oleh `_access_request_notifier.php` di layout `admin.php` dan `proctor.php`, serta diuji `GuruIsolationTest` dan `cheat-flow.integration.php`; `SuspendController::executeResetLoginForUser` dipakai oleh `SuspendController::resetLogin`, `bulkAction`, dan `NotificationController::resolveRequest`; `ExamService::notifyCheatBan` dan `ExamApiController::init` dipakai seluruh mode ujian web, statis, dan kiosk.
  - *Shared state*: tabel `student_access_requests`, `users`, `test_attempts`, `activity_logs`, kunci Redis `user_login_token:*`, `user_idle_state:*`, `user_login_device:*`, `access_req_token:*`, `login_attempts_pair:*`, kanal pub/sub `exam_events`, filter `CorsApiFilter`/`KioskOriginCsrfFilter`/`ApiRateLimitFilter`, `sessionStorage` browser admin/proctor, serta bundle statis `public/ui-bundle/*` (perlu rebuild via `scripts/cbt.sh bundle build` setelah edit `Views/bundle/*` & `exam-app.js`).
- **Trade-off & Batasan Validasi**:
  - Mewajibkan `username + password` pada form login mencegah pengajuan/enumerasi anonim tanpa verifikasi, dengan *trade-off* siswa yang lupa password harus ditangani pengawas secara langsung.
  - Mengizinkan bypass `KioskOriginCsrfFilter` khusus bagi permintaan yang membawa `access_request_token` Redis valid membuat tombol unban pasca-ban di browser web tetap bekerja meski sesi CI4 sudah dihancurkan, dengan batas keamanan bergantung pada kerahasiaan token acak 32-byte bertanda TTL 30 menit + cek Origin/Referer `CorsApiFilter`.
  - Memindahkan rute notifikasi ke `role:admin,guru` memberi wewenang proctor menyetujui/menolak permintaan pada ujian miliknya tanpa membuka `/admin/suspend`; keamanan lintas guru bergantung pada konsistensi filter `tests.user_id` di `NotificationController` dan pengecekan `exam_test_id` di klien WS.
  - Perubahan pada `Views/bundle/*` dan `exam-app.js` tidak aktif di APK kiosk lama sebelum menjalankan `sudo bash scripts/cbt.sh bundle build` (dan *Update UI* di aplikasi) serta regenerasi file statis bila ada ujian statis aktif.
- **Validasi lokal (cakupan & batas)**:
  - `php -l` lolos pada seluruh file PHP yang diubah (*gate* sintaks parser saja; tidak memvalidasi semantik, tipe, *race condition*, maupun *runtime behavior*), ditambah `node --check` pada `src/public/assets/exam-app.js` dan parse `vm.Script` skrip inline 6 view terkait.
  - Uji integrasi runtime di kontainer `cbtmin1_php`: `tests/Exam/cheat-flow.integration.php` (154 checks, 0 gagal), `tests/Exam/state-core.integration.php` (21/21 lolos), dan verifikasi filter rute CI4 untuk `admin/notifications/*` (`role:admin,guru`) vs `admin/suspend` (`role:admin`).
  - Uji Node `Resilience` (`access-request-and-popup.test.cjs`, `exam-cheat-flow.test.cjs`, `state-core-views.test.cjs`, `websocket-isolation.test.cjs`, `static-and-bundle-hardening.test.cjs`, `websocket-polling.test.cjs`): 73/73 lolos (`exam-retry.test.cjs` gagal 1 kasus pra-ada terkait `setExamClientPhase`).
  - Batas validasi: `vendor/bin/phpunit` tidak tersedia di kontainer `--no-dev`, `priority1-silent-failures.integration.php` belum dapat menyelesaikan kasus `kiosk-heartbeat.php` karena `proc_open()` dinonaktifkan di `php.ini`, dan pengujian E2E browser live/APK kiosk belum dijalankan.

---

# Perbaikan Implicit State & Silent Failure Prioritas 1 — 2026-11-16

- **Tujuan**: memodelkan *explicit state* dan menutup 6 *silent failure* kritis aktif pada branch fitur `fix/implicit-state-priority-1` (dari `main` `f2b87e7`), memperluas `StateRegistry`, tanpa mengubah konfigurasi Railway.
- **Cakupan Teknis (6 Item Prioritas 1)**:
  1. **`EnvironmentGate` & Resolusi `.env` Eksplisit (`EnvironmentGate`, `public/index.php`, `Config\Paths`, `SettingController`, `views/admin/settings/index.php`, `scripts/cbt.sh`)**:
     - Modelkan state `locked_ready | unlocked_needs_install | missing_or_unreadable` di `App\Libraries\EnvironmentGate::resolve()` pada rantai `CBT_ENV_DIR` -> `/var/www/cbt-config/.env` -> `src/.env` dengan syarat `is_file() && is_readable()` serta parser baris env toleran spasi/kutip (menolak baris komentar `#`).
     - Hapus mutasi `.env` (`updateEnv()` / reset `INSTALLER_LOCKED = false` dari POST absen) di `SettingController::update()`, tampilkan status kunci installer read-only di `admin/settings/index.php`, serta normalkan baris `INSTALLER_LOCKED` dan verifikasi keterbacaan UID `33:33` di `cbt_sync_app_env()`.
  2. **Fase Klien Ujian & Anti-Cheat Kiosk Bundle (`public/assets/exam-app.js`, `views/bundle/exam.php`)**:
     - Kenalkan state eksplisit `window.__examPhase` (`booting | preparing | active | submitting | post_submit_review | terminated`) melalui `setExamClientPhase()` yang menyinkronkan `examStarted = (nextPhase === 'active')`.
     - Pada `initExam()` jalur `window.__KIOSK_BUNDLE__`, hidrasi `EXAM_CONFIG.antiCheat` + fallback `auto_submit_on_cheat` dan DOM anti-cheat melalui `hydrateAntiCheatConfig()` lalu aktifkan fase `'active'` (`examStarted = true`).
  3. **Fase `post_submit_review` Heartbeat Kiosk (`public/kiosk-heartbeat.php`, `CommsBridge.kt`, `KioskManager.kt`, `HeartbeatManager.kt`, `views/bundle/results.php`, `views/bundle/review.php`)**:
     - Pada `kiosk-heartbeat.php`, bedakan attempt workable `[0, 1, 2]` (`phase = 'in_exam'`) dari `COMPLETED` (`status = 3`, `phase = 'post_submit_review'`) untuk akun aktif & terautentikasi: hapus `kiosk_live:{testId}:{userId}` dan balas `HTTP 200 {"status":"ok","phase":"post_submit_review"}` alih-alih `401`, sambil tetap menegakkan `DeviceBan` (`403`) dan penolakan akun nonaktif (`401`).
     - `HeartbeatManager.kt` menghentikan loop saat menerima `phase == "post_submit_review"`; `KioskManager::setExamPhaseActive(false)` menghentikan heartbeat sambil menjaga `State.LOCKED` hingga siswa melepas kiosk; `CommsBridge::setExamActive()` memanggilnya dan `results.php`/`review.php` memanggil `setExamActive(false)` secara idempoten.
  4. **Gerbang Kiosk `exam/start` & `DeviceBan::isBanned()` (`Api\ExamApiController`)**:
     - Perbaiki arity `DeviceBan::isBanned($deviceId)` (1 argumen) pada `$incomingDevice` (sebelum blok Redis agar tetap fallback ke MariaDB saat Redis mati) dan `$boundDevice`.
     - Pisahkan `catch (\RedisException)` (terapkan kebijakan `degraded_audited`: wajibkan `$incomingDevice !== ''` dan audit `'redis_degraded_start'` lewat `KioskPresence::audit`) agar `\TypeError` / `\Error` tidak pernah ditelan diam-diam sebagai *fail-open*.
  5. **Isolasi `SettingController::BOOLEAN_KEYS` & Hapus Duplikat Input (`SettingController`, `views/admin/settings/index.php`)**:
     - Batasi `SettingController::BOOLEAN_KEYS` hanya ke 11 kunci boolean yang benar-benar dirender di form `/admin/settings` (menghapus 6 kunci `kiosk_*` milik `KioskSettingsController` dan `allow_registration`).
     - Hapus input duplikat `settings[max_concurrent_connections]` (`#maxConcurrent`) pada panel Anti-Cheat di `admin/settings/index.php` agar `#maxConcurrentSlots` menjadi satu-satunya sumber kebenaran form.
  6. **Kontrak Fail-Closed `flushRedisAnswersToDb()` & Transaksi `ScoringEngine` (`ExamService`, `ScoringEngine`, `Student\ExamController`, `Api\ExamApiController`, `exam-app.js`, `views/student/exam/take.php`)**:
     - Perketat `ExamService::flushRedisAnswersToDb()` (`catch (\Throwable)`) dan wajibkan seluruh pemanggil (`finish`, `autoSync`, `checkCurrentScore`/`checkScore`) memeriksa return `bool`: bila `false`, hentikan proses dan balas `HTTP 503` (`state: 'sync_pending_retry'`) tanpa memfinalisasi attempt.
     - Bungkus `ScoringEngine::calculateAndSaveScore()` dalam transaksi DB (`transBegin`/`transCommit`/`transRollback`, kompatibel dengan nested depth pada `ExamService::autoSubmitCheat`) sehingga kegagalan mid-scoring mengembalikan status attempt dan tidak meninggalkan `status = 3, score = NULL`.
     - Verifikasi `res.status === 'success'` di `.done()` `submitFinish()` pada `exam-app.js` dan `take.php` (serta kembalikan JSON 409/403/503 untuk request AJAX pada `ExamController::finish()`).
  7. **Perluasan `StateRegistry` (`StateRegistry.php`)**:
     - Tambahkan definisi mesin state `environment_installer_gate`, `kiosk_session_phase`, dan `answer_sync_finalization` serta konsistensi `EnvironmentGate::STATES` pada `verifyConsistency()`.
- **Analisis Dampak Lintas Fitur**:
  - *Callers & dependencies*: `EnvironmentGate` dipanggil `public/index.php`, `Config\Paths` (web + CLI `spark`), `views/admin/settings/index.php`, dan `StateRegistry::verifyConsistency()`; `ScoringEngine::calculateAndSaveScore()` dipanggil `Student\ExamController::finish()`, `Api\ExamApiController::finish()`, `FinalizeExams::run()`, dan `ExamService::autoSubmitCheat()`; `ExamService::flushRedisAnswersToDb()` juga dipanggil `autoSync` dan `checkScore`/`checkCurrentScore`; `verifyKioskStartContext()` dipanggil `ExamApiController::start()`; `kiosk-heartbeat.php` & `HeartbeatManager` menjaga `KioskPresence` serta monitor `kiosk_live`.
  - *Shared state*: berkas `.env` (`src/.env` & volume `/var/www/cbt-config/.env`), tabel `settings`, `test_attempts`, `test_logs`, `test_log_answers`, `exam_kiosk_events`, key Redis `exam_answers:{attemptId}`, `kiosk_live:{testId}:{userId}`, `kiosk_hb_ctx:{attemptId}`, `kiosk_device_ban:*`, serta `window.EXAM_CONFIG` / `window.__examPhase` / `KioskManager.state`.
- **Trade-off & Batasan Validasi**:
  - Membuat `finish()` fail-closed terhadap kegagalan flush Redis / transaksi skor mencegah kehilangan jawaban atau skor `NULL` permanen, dengan *trade-off* siswa perlu menekan ulang tombol Selesai saat Redis/DB bermasalah sesaat.
  - Kebijakan `degraded_audited` pada `verifyKioskStartContext()` saat Redis down menjaga ujian di satu ruangan tidak langsung putus serentak selama `device_id` dikirim, namun pengecekan `device_mismatch` berbasis Redis tidak dapat dilakukan sampai Redis pulih (tetap tercatat di `exam_kiosk_events`).
  - Memastikan 100% keandalan antar perangkat/APK nyata memerlukan rebuild bundle (`cbt.sh bundle build`) dan rebuild APK untuk perubahan Kotlin (`HeartbeatManager`, `KioskManager`, `CommsBridge`); perubahan Kotlin tidak teruji langsung di perangkat Android fisik bila Gradle/emulator tidak tersedia di host.

---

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

# Pemulihan sesi terkunci (status=2) dan fitur Reset Strike — diminta langsung 2026-11-09 (diselaraskan dengan `origin/main` 2026-11-15)

- Tujuan: mencegah sesi ujian (`test_attempts.status = 2`) terjebak permanen setelah unban/release atau saat waktu ujian habis, menyediakan aksi Reset Strike tanpa menghapus jawaban siswa, standarisasi laporan instansi, serta alur permintaan akses siswa (`Request Unban` / `Request Reset Sesi`) yang selaras dengan hardening A5/A6/A8, `AttemptTransition`, dan CORS/CSRF kiosk.
- Branch PR: `feat/student-access-requests-official-reports` (disinkronkan dengan `origin/main` `5d68be3`).
- Perbaikan 2 jalur sesi terjebak (`status = 2`):
  1. `SuspendController::_doRelease` mendelegasikan pelepasan ke `AttemptTransition::releaseSuspendedUser` (transaksi atomik + post-commit cache/Redis cleanup), mereset `login_attempts = 0` & `locked_until = null`, mengembalikan `test_attempts.status = 2 -> 1`, mereset `cheat_strikes = 0`, lalu memanggil `supersedePendingForUsers` bila dipicu secara manual.
  2. `FinalizeExams::run` (`php spark finalize:expired`) kini memfilter `WHERE ta.status IN (1, 2)` (sejalan dengan optimistic lock `ScoringEngine::calculateAndSaveScore` pada `status IN (0, 1, 2)`), sehingga sesi `Paused` (`status = 2`) yang telah melewati batas durasi + masa tenggang tetap di-flush dari Redis dan dinilai otomatis (`status = 3`).
- Fitur Reset Strike, Pembersihan Log Ujian & Standarisasi Laporan Instansi:
  - `SuspendController::resetStrikes` (`POST /admin/suspend/reset-strikes/(:num)`), aksi massal `reset_strikes` pada `bulkAction`, dan `SuspendController::resetAttemptStrikes` (`POST /admin/suspend/reset-attempt-strikes/(:num)`) menggunakan `AttemptTransition::resetStrikesForUser` / `resetStrikesForAttempt` plus `supersedePendingForUsers`.
  - Mereset `cheat_strikes = 0` tanpa menghapus `test_logs`/`test_log_answers`, memperbarui `users.unbanned_at`, membuka kembali `status = 2 -> 1` bila akun siswa aktif (`is_active = 1`), menginvalidasi cache auth/attempt/dashboard siswa, dan mencatat audit `reset_strikes`.
  - `TestController::resetAttempts` (`POST /admin/tests/reset-attempts/(:num)`) serta tombol "Reset Peserta" di `/admin/tests` dan "Reset Semua Hasil" di `/admin/results/view/(:num)` menghapus seluruh `test_log_answers`, `test_logs`, dan `test_attempts` pada satu ujian tanpa menghapus konfigurasi ujian sehingga ujian dapat diulang dari awal dan ukuran tabel log kembali bersih.
  - `QuestionModel::forceDeleteWithAnswers` turut menghapus snapshot `test_log_answers` dan `test_logs` saat soal dihapus permanen dari Bank Soal, dan `TestController::delete` menghapus ujian secara permanen beserta relasi dan berkas statisnya.
  - `ReportController` (`POST /admin/reports/export` untuk tipe `student`, `group`, `test`, `test_detail`) diperbarui mengikuti standar laporan instansi sekolah/madrasah: menyematkan Kop Surat resmi dengan logo instansi dari `settings.app_logo` (`Drawing`), nama satuan pendidikan (`settings.site_author`), garis kop ganda (`BORDER_DOUBLE`), blok identitas dokumen dua kolom, format eksplisit string (`DataType::TYPE_STRING`) untuk NIS/NISN berawalan `0`, kolom Predikat (`A`/`B`/`C`/`D`) dan status `TUNTAS`/`BELUM TUNTAS`, baris rekapitulasi bawah tabel, blok pengesahan tanda tangan (`Kepala Madrasah/Sekolah` & `Guru Mata Pelajaran / Panitia Ujian`), pengaturan cetak A4, serta perbaikan bug nama tabel relasi `user_groups` (sebelumnya tertulis `group_users` yang menyebabkan gagal query).
- Fitur Permintaan Akses Siswa (Request Unban & Request Reset Sesi) dengan Resolusi Atomik:
  - Tabel baru `student_access_requests` (`2026-11-09-140000_CreateStudentAccessRequestsTable.php`) dan `StudentAccessRequestService` menyimpan permintaan `unban` atau `reset_session` dari siswa (`POST /auth/access-request`) beserta `strike_count`, `max_strikes`, dan `last_violation` yang diterjemahkan dari `activity_logs` / `exam_kiosk_events`.
  - Selaras A6 (`AuthController::attemptLogin`): login gagal akibat akun nonaktif/terkunci tetap mengembalikan `'Username atau password salah.'` tanpa membocorkan status akun. Siswa tetap dapat mengajukan bantuan melalui tautan bantuan langsung di `Views/auth/login.php` maupun `Views/bundle/login.php` (serta tombol pasca-ban di `take.php` / `bundle/exam.php`), sementara error sesi ganda (`SessionTakeover::BUSY`/`FRESH`, pasca-verifikasi password) tetap menampilkan tombol cepat `can_request_access`.
  - `Filters.php` menempatkan `auth/access-request` di `csrf['except']` + `kioskcsrflogin` (skip CSRF hanya untuk Origin kiosk, tetap memverifikasi CSRF web browser), serta `auth/access-request` dan `auth/access-request-status` di `corsapi`, `sessionguard['except']`, `multilogin['except']`, dan `apiratelimit` (30 req/10 detik).
  - Jaminan anti-spam & nol push notifikasi pasca-jawab: `submitOrGetPending()` menggunakan `SELECT ... FOR UPDATE` sehingga hanya boleh ada maksimal 1 permintaan `pending` per siswa. Endpoint polling `NotificationController::proctorReports()` (`GET /admin/notifications/proctor-reports`) hanya mengembalikan baris berstatus `pending`; begitu dijawab (`approved`/`rejected`/`superseded`), tidak ada push notifikasi yang masuk lagi.
  - Invalidasi atomik bagi perespons terlambat (`HTTP 409`): `claimRequestForResolution()` mengunci baris dengan `SELECT ... FOR UPDATE`. Jika Admin pertama telah menyetujui/menolak (atau me-release manual lewat `SuspendController`), perespons berikutnya menerima `HTTP 409` (`status: 'invalidated'`) dan popup lain berubah ke status sudah ditangani.
  - Isolasi role `guru` (A8) & scope default: `Routes.php` menempatkan `admin/notifications/*` dan `admin/suspend/*` pada grup `role:admin`, `$notifierRoles = ['admin']`, `proctor/live.php` mempertahankan tombol `Suspend Menu` hanya untuk `admin` (`Lapor Admin` untuk `guru`), dan `NotificationController` tetap menambahkan filter kepemilikan `tests.user_id` + `tests.deleted_at IS NULL` bila `$this->isGuruRole()` aktif.
- Dampak lintas fitur: menyentuh `SuspendController`, `AttemptTransition`, `NotificationController`, `AuthController`, `StudentAccessRequestService`, `Filters.php`, `FinalizeExams`, `ProctorAction::lockAccount`, `TestAttemptModel::clearCacheForAttempt`, `TestController`, `ResultController`, `ReportController`, `QuestionModel`, `Routes.php`, `Views/layouts/_access_request_notifier.php`, `Views/layouts/admin.php`, `Views/layouts/proctor.php`, `Views/proctor/live.php`, `Views/auth/login.php`, `Views/bundle/login.php`, `Views/bundle/exam.php`, `Views/student/exam/take.php`, `public/assets/exam-app.js`, `Views/admin/suspend/index.php`, `Views/admin/tests/index.php`, dan `Views/admin/results/view.php`. State bersama: `users`, `user_groups`, `student_access_requests`, `settings`, `tests`, `test_attempts`, `test_logs`, `test_log_answers`, cache `active_attempt_*`/`attempt_*`/`student_dashboard_tests_*`, kanal Redis `exam_events`, filter HTTP `Filters.php`, dan `activity_logs`.
- Trade-off & batasan keamanan: membuka `status = 2 -> 1` saat release/reset strike memungkinkan siswa melanjutkan ujian yang masih dalam batas waktu; bila waktu ujian sudah habis, sesi tersebut akan difinalisasi otomatis oleh `finalize:expired`. Endpoint `POST /auth/access-request` untuk tipe `unban` tetap menerima `username` atau `attempt_id` tanpa sesi login penuh (karena `ExamController::reportCheat` memanggil `session()->destroy()`) sehingga dibatasi rate-limit (`apiratelimit`), namun pengacakan `username`/`attempt_id` secara teoritis masih mungkin kecuali nanti memakai token bertanda tangan pasca-ban. Setelah merge, `php spark migrate` (untuk `student_access_requests`) dan `cbt.sh bundle build` wajib dijalankan saat rollout produksi.
- Validasi lokal: pasca-merge di container `ujian_php`, `php -l` lolos pada seluruh berkas PHP yang diubah; `tests/Exam/cheat-flow.integration.php` (103 pemeriksaan, 0 gagal pada `TEMPORARY TABLE` MariaDB + Redis spy, termasuk fallback `TEMPORARY TABLE student_access_requests` pra-migrasi, reset `login_attempts`/`locked_until` saat `release`, `resetAttemptStrikes` meng-supersede permintaan `pending`, resolusi atomik + `HTTP 409`, dan isolasi kepemilikan `guru` pada `NotificationController`); `tests/Exam/state-core.integration.php` (21 pemeriksaan, 0 gagal); 13 pemeriksaan konfigurasi `Filters` / `CorsApiFilter` / `KioskOriginCsrfFilter` (`KioskOriginCsrfFilter` non-kiosk POST CSRF token check hanya teruji parsial di CLI karena `Security::verify()` nonaktif pada SAPI CLI); serta pemeriksaan keseimbangan delimiter JS `bundle/login.php` lolos. Belum dijalankan pasca-merge: PHPUnit (`vendor/bin/phpunit` tidak terpasang pada image `--no-dev`), suite Node Resilience (`node` tidak tersedia di host), dan uji UI browser/APK end-to-end.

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

# Named Volumes & Dukungan Rootless Docker/Podman — 2026-11-15

- **Target runtime**: Mendukung **Docker (rootful & rootless)** dan **Podman (rootful & rootless)** sambil menjaga proses PHP/worker berjalan dengan identitas `www-data` (`UID/GID 33:33`) tanpa konflik ownership terhadap bind-mount user biasa di host.
- **Isolasi `.env` & konfigurasi**: `src/.env` di host berizin `0600`; container `nginx` hanya me-mount `./src/public` (+ named volumes publik `:ro`) sehingga tidak dapat membaca `.env`. Service PHP (`php`, `import-worker`, `websocket`, `cron`) membaca `/var/www/cbt-config/.env` (named volume `app_config_data`, `0:33` mode `0640`) yang disinkronkan saat startup `php` dan oleh `scripts/cbt.sh`.
- **Named volumes untuk direktori tulis-runtime**: `vendor/` (`vendor_data`), `writable/` (`writable_data`), `public/uploads/` (`uploads_data`), `public/static/` (`static_data`), dan `public/ui-bundle/` (`ui_bundle_data`) disimpan di named volumes yang di-seed dari image saat kosong dan dimigrasi otomatis dari instalasi bind-mount lama pada `cbt.sh docker up/restart`.
- **Docker/Compose & Nginx/Podman**: Image menggunakan nama terkualifikasi `docker.io/...`, label SELinux `:z` (`:ro,z`), init directory `.gitkeep` MariaDB, healthcheck `php`, `user: "33:33"` + `entrypoint: []` pada `cron`, serta `docker/nginx/15-cbt-resolver.sh` untuk mengambil DNS resolver aktif dari `/etc/resolv.conf` (mengatasi hardcoded `127.0.0.11` pada Podman `aardvark-dns`) sambil mempertahankan `docker/nginx/default.conf`.
- **Aplikasi PHP (`src/public/index.php`, `src/app/Config/Paths.php`, `SettingController::updateEnv`)**: Memprioritaskan `CBT_ENV_DIR` / `/var/www/cbt-config` dan jatuh kembali ke `src/.env` untuk lingkungan host/test.
- **`scripts/cbt.sh`**: Meniadakan keharusan `sudo`, mendeteksi `docker`/`podman` + `compose` otomatis (`CBT_CONTAINER_CLI`, `CBT_COMPOSE_CMD`), memperbaiki race `SIGPIPE` di `container_is_running`, menambah `config sync`, menjalankan tulis-volume sebagai `33:33` (`COMPOSER_HOME=/tmp/.composer`), dan menstreaming `--logo`, `log-rotate`, serta `reset-install` ke named volumes.
- **Trade-off & batas validasi**: File runtime (`logs`, `uploads`, `static`, `ui-bundle`) berada di named volumes alih-alih langsung terlihat di `./src/`; edit manual `src/.env` di host memerlukan `cbt.sh config sync` atau restart layanan. Terverifikasi: `bash -n`/`sh -n`, 47 unit test Python ber-stub (46 pass, 1 skip `NativeSigningTest` tanpa JDK21/Android SDK), serta runtime live rootless Podman (8 container Up, `php -l` pada 3 file PHP yang diubah, `Paths::$envDirectory=/var/www/cbt-config/`, `stat` izin volume/config, dan isolasi + resolver `10.89.0.1` pada `ujian_nginx`). Belum dijalankan: Docker engine, PHPUnit (`vendor/bin/phpunit` tidak terpasang dengan `--no-dev`), dan suite Node resilience (`node` tidak terpasang di host). Railway di luar cakupan.


---

# Explicit Kiosk Heartbeat Token & Compact Minimalist Native Kiosk UI — disetujui 2026-11-19

Keputusan user (2026-11-19):
- Gabungkan **Explicit Heartbeat Token (`kiosk_hb_token` + fase `paused`)** dan **UI Native Minimalis + Aksesibilitas** untuk 1x build APK uji lokal (commit lokal saja; tanpa push remote sebelum verifikasi dunia nyata).
- Toolbar atas native: **ramping `40dp`**, semua kontrol 1 baris langsung tap (`baterai + wifi` kiri; `A−`, `A+`, `Tema Dark/Light`, `Refresh`, `Exit` kanan).
- Dark Mode: **Native UI** (halaman setup, toolbar, dialog) **+ WebView dark theme** via injeksi CSS aman-gambar (melindungi `img`/rumus soal agar tidak terbalik warnanya dan tetap terbaca).

## 1. Explicit Heartbeat Token (`kiosk_hb_token` & fase `paused`)
- **Pemisahan lifecycle token (`WebSocketToken`, `ExamApiController::init`, `bundle/exam.php`, `kiosk-integration.js`)**:
  - `ExamApiController::init()` tetap menerbitkan `ws_token` (`ws_student_token:*`, untuk WebSocket & `can-exit`) ditambah `hb_token` (`kiosk_hb_token:*`, khusus heartbeat).
  - `ProctorAction::eject()` mencabut `ws_student_token` untuk memutus WebSocket dan membersihkan `kiosk_hb_ctx:{attemptId}`, **tanpa** mencabut `kiosk_hb_token`.
  - Pencabutan `kiosk_hb_token` tetap mengikuti penegakan keamanan akun/sesi (`user_auth_state` `is_active`/`auth_version`, `user_login_token`, dan `DeviceBan`).
- **Fase eksplisit di `kiosk-heartbeat.php`, `StateRegistry`, dan `HeartbeatManager.kt`**:
  - `kiosk-heartbeat.php` membaca `kiosk_hb_token:{token}` lebih dulu dengan fallback ke `ws_student_token:{token}` (kompatibel mundur untuk APK lama).
  - Respons `200` mengembalikan `phase` eksplisit: `in_exam` (attempt `0|1`), `paused` (attempt `2|4` saat akun masih aktif — menghapus `kiosk_live` tanpa memicu `401`), dan `post_submit_review` (attempt `3`).
  - `HeartbeatManager.kt` mengirim heartbeat pertama segera saat `start()` (tanpa delay 15 detik), menaikkan `generation` saat token berubah, dan menghentikan loop rapi pada `phase == "paused"` maupun `post_submit_review` tanpa memicu dialog *"Sesi ujian diblokir"*.

## 2. UI Native Minimalis (`40dp`) & Aksesibilitas (Dark Mode + Zoom Font)
- **Toolbar atas ramping (`activity_main.xml`, `dimens.xml`, `bg_toolbar_action.xml`)**:
  - `toolbar_height = 40dp`, padding minimal, status baterai & jaringan 1 baris ringkas di kiri, dan 5 tombol langsung `36dp × 36dp` di kanan: `A−` (`btnFontDecrease`), `A+` (`btnFontIncrease`), `Dark/Light` (`btnToggleTheme`), `Refresh` (`btnReloadPage`), dan `Exit Pengawas` (`btnExitKiosk`).
- **Zoom Font WebView (`KioskAccessibilityPrefs`, `MainActivity.kt`)**:
  - Mengatur `webView.settings.textZoom` bertahap (`85, 100, 115, 130, 150`, default `100`), persisten di `SharedPreferences`, long-press pada `A−`/`A+` mengembalikan ke `100%`.
- **Dark Mode Native + WebView tanpa recreate Activity (`NativeKioskPresentation`, `KioskWebTheme`, `AndroidManifest.xml`)**:
  - Tambah `uiMode` pada `android:configChanges`; terapkan palet gelap/terang secara dinamis ke seluruh view native (toolbar, setup, kartu, input, dialog, status/nav bar) agar toggle di tengah ujian **tidak** me-recreate `MainActivity`, tidak memutus `WebView`, dan tidak melepas `LockTask`.
  - Injeksi CSS `<style id="cbt-kiosk-dark-mode">` ke WebView saat toggle & `onPageFinished` (serta atribut `data-kiosk-theme`), dengan proteksi `img, svg, canvas, video { filter: none }` dan latar belakang terang lembut pada gambar soal agar rumus/gambar transparan tetap terbaca.
  - Sediakan juga tombol toggle tema pada header layar setup.

## 3. Trade-off & Batas Validasi
- **Touch target vs ruang soal:** tombol toolbar `36dp × 36dp` sedikit di bawah anjuran `48dp` Android demi toolbar `40dp` minimalis yang memuat 5 kontrol 1 baris bahkan di layar `320dp`; tetap diberi `contentDescription`, `tooltipText`, dan kontras ikon `>= 3:1` di mode terang & gelap.
- **Injeksi CSS WebView:** langsung berlaku tanpa bergantung versi bundle, namun halaman eksternal dengan inline style spesifik mungkin tidak 100% seragam dibanding tema CSS bawaan bundle.
- **Kompatibilitas mundur:** `kiosk-heartbeat.php` mempertahankan fallback `ws_student_token` selama perangkat APK lama masih beredar.

---

# Optimasi Perf Frontend Mobile Entry-Level (Helio G25) — 2026-11-29

- **Tujuan & Batasan**: kurangi beban GPU (blur pass), CPU (tipografi mahal, transisi `all`), render-blocking, dan DOM ganda pada halaman ujian siswa tanpa mengubah backend/DB/Docker/Railway. Branch `perf/mobile-frontend-lite` dari HEAD `v2.0.0` (bukan `main`, karena file target di `main` sudah divergen besar — disetujui user). Hanya `Views` + `public/assets`.
- **Keputusan Desain**:
  1. **Blur**: hapus `backdrop-filter: blur()` di `.topbar` & `.sidebar-overlay` (admin), `.proctor-topbar`, 3 overlay `take.php`, `.image-lightbox` (`exam-app.css`). Ganti dengan latar solid/pekat semi-transparan tanpa blur (`.topbar` = `var(--bg-body)`; proctor = `var(--bg-surface)`; overlay tetap opak 0.88–0.97; lightbox tetap `rgba(0,0,0,0.9)`).
  2. **Tipografi mahal**: hapus `text-rendering: optimizeLegibility` (student, exam, admin, proctor, login, take) dan `static_exam_template.php`; hapus `text-wrap: balance|pretty` di 6 file tugas + `static_exam_template.php`, `student/exam/prepare.php`, `review.php`, dan `result.php`. View admin lain, halaman error, dan `kiosk-bundle.css` tidak disentuh.
  3. **Transisi**: ganti `transition: all` dengan properti spesifik (background-color, border-color, color, transform, opacity, box-shadow, right, left) di `exam-app.css`, `layouts/admin.php`, `layouts/proctor.php`, `take.php`. `exam-app.css` di-copy + di-hash `UiBundleBuilder`/`StaticExamController`, jadi aman untuk kiosk/statis. Animasi `rise`/`breathe`/`status-dot.loading` (admin) dan `rise` (proctor) dihentikan saat `prefers-reduced-motion: reduce`; `sd-pulse` di dashboard sudah punya guard.
  4. **Render-blocking**: `sweetalert2.min.js` di `layouts/student.php` diberi `defer` (semua `Swal.fire` di pemakai layout ini dipicu interaksi/`DOMContentLoaded`). Di `take.php`, SweetAlert dipindah dari `<head>` ke bawah body (sebelum script inline `examApp`). Deteksi PHP `$hasMatching` (`question_type == 4`) → muat select2 CSS/JS hanya saat perlu (dan initialisasi `cbt-select2.js` dijaga `window.jQuery`); deteksi PHP `$hasMath` (`ql-formula`/`$$`/`\(`/`\[` pada soal & jawaban) → muat KaTeX CSS/JS/auto-render hanya saat perlu. `window.renderMath` jadi no-op aman bila KaTeX tidak dimuat. Urutan script inline jQuery/Bootstrap/Alpine tidak diubah.
  5. **DOM & reaktivitas**: grid soal dirender sekali lewat `isDesktop` (`matchMedia('(min-width: 992px)')` + listener `change`) dengan `x-if`: `!isDesktop` → offcanvas mobile, `isDesktop` → drawer desktop; hanya satu `x-for` grid yang ada di DOM pada satu waktu. Saat viewport melebar, offcanvas ditutup dulu agar backdrop Bootstrap tidak tertinggal. Template memakai cache `answeredCount`/`flaggedCount`. `recalcCounts()` penuh hanya dipanggil saat init/restore; setiap `saveAnswer()` memakai `_answeredState` per `log_id` untuk delta `+1/-1`, dan `toggleFlag()` memakai delta yang sama. Gerbang final `confirmFinish()` tetap menghitung dari sumber, bukan cache. Catatan: `getGridButtonClass()` masih memanggil `isQuestionAnswered()` per tombol (O(n²) saat grid dirender ulang); tidak diubah karena di luar cakupan tugas.
  6. **Lintas fitur**: `static_exam_template.php` & `bundle/_head.php` tetap kompatibel — keduanya memakai kelas yang sama (`.image-lightbox`, `.answer-option`, `.btn-nav`) dan sudah mematikan blur di kiosk (`kiosk-bundle.css`). Tidak ada perubahan perilaku Kiosk/SEB.
  7. **Font**: ganti 5 TTF Inter + 5 TTF Outfit dengan variable WOFF2 `latin` + `latin-ext` versi sama (Inter `262210`, Outfit `72090`), `font-weight: 300 700`, `font-display: swap`, dan `unicode-range`. TTF lama disimpan sebagai rollback tetapi tidak direferensikan CSS. Cache-bust URL font memakai `?v=2`. Payload turun dari 1.868.644 B menjadi ±80.548 B (latin) atau ±180.424 B (latin+ext); static exam lama perlu diregenerasi agar memakai URL baru.
- **Verifikasi**: `php -l`, `git diff --check`, dan audit statis. **Batas**: runtime di Chrome/Android WebView dan perangkat Helio G25 diuji manual oleh user; hasil `php -l` bukan bukti perilaku runtime.

---

# Perbaikan Migrasi `subjects` & Logout Spontan Sesi — 2026-12-01

- **Migrasi `2026-11-27-000002_VirtualUniqueOnSoftDeleteTables.php`**:
  - *Akar masalah*: `subjects` memiliki FK `subjects_module_id_foreign (module_id)` yang menumpang pada prefix leftmost `UNIQUE KEY module_id_name (module_id, name)`. InnoDB menolak `DROP INDEX module_id_name` dan juga menolak indeks kolom `VIRTUAL` (`uq_subjects_active_mod_name`) sebagai penopang FK.
  - *Solusi*: tambahkan `INDEX idx_subjects_module_id (module_id)` secara idempoten sebelum mencabut `module_id_name` di `up()`, dan bersihkan kembali di `down()` hanya setelah `module_id_name` pulih.
- **Logout spontan (browser/laptop & lebih parah di siswa)**:
  - *Akar masalah utama*: `Config\Session::$matchIP` sebelumnya default `true`, sehingga `RedisHandler` memasukkan IP klien ke key Redis (`ci_session:ci_session:<ip>:<sid>`). Di balik Cloudflare dual-stack (Happy Eyeballs IPv4↔IPv6) dan terutama jaringan seluler/CGNAT siswa, perubahan IP klien menyebabkan cache miss sesi + `session.use_strict_mode = 1` langsung mengeluarkan sesi kosong (logout spontan).
  - *Faktor sekunder*: `CbtPolling.request()` tidak otomatis menyertakan header `X-Requested-With: XMLHttpRequest`, sehingga polling `fetch()` ikut memicu `session_regenerate_id()` tiap `timeToUpdate` (600 detik).
  - *Solusi*: ubah default `Config\Session::$matchIP = false` (opt-in lewat `.session_match_ip_on` dari Pengaturan Keamanan; tampilan checkbox membaca `config('Session')->matchIP`), naikkan `timeToUpdate` ke `1800` detik (login tetap memanggil `session()->regenerate(true)`), dan injeksikan default `X-Requested-With: XMLHttpRequest` di `CbtPolling.request()` bila belum disetel.
  - *Trade-off*: menonaktifkan `matchIP` secara default mengurangi deteksi pemakaian ulang cookie lintas IP jika cookie dicuri, namun cookie sesi tetap `HttpOnly` + `Secure` (HTTPS), sesi siswa dijaga `MultiLoginFilter` (`login_token`) + `SessionTakeover` (`device_id`), dan semua peran dijaga `SessionGuardFilter` (`auth_version`/`cred_version`). Admin di LAN statis tetap dapat mengaktifkannya manual.
  - *Catatan*: timeout idle siswa 30 menit (`StudentIdleSession::IDLE_TTL_SECONDS = 1800`, di mana `api/keep-alive` dan `api/exam/status/*` bersifat pasif) sengaja tidak diubah karena desain keamanan sebelumnya.

---

# Batas Akhir / Tutup Ujian Opsional (`end_time`) — 2026-12-01

- **Tujuan**: memisahkan secara eksplisit **Durasi Pengerjaan (per peserta)** dari **Batas Akhir / Tutup Ujian (`end_time`, opsional)** agar ujian serentak ketat tetap cepat dikonfigurasi sekaligus mendukung ujian fleksibel/susulan/toleransi keterlambatan tanpa migrasi DB baru.
- **Aturan**:
  - `end_time` kosong (default) → dihitung otomatis `begin_time + duration_minutes` (mode serentak ketat, 100% kompatibel perilaku lama).
  - `end_time` terisi manual → wajib `> begin_time` dan `>= begin_time + duration_minutes` (validasi di `TestController::resolveScheduleEndTime()` + validasi preview di `admin/tests/form.php`).
  - Saat edit ujian lama yang `end_time === begin_time + duration_minutes`, picker manual dibiarkan kosong (mode otomatis) agar perubahan jam mulai/durasi tetap menghitung ulang otomatis; jika custom, picker terisi nilai manual beserta tombol `Gunakan Otomatis`.
- **Konsistensi lintas fitur**:
  - `ExamStatusController::show()` kini memilih `t.end_time` dan mengembalikan `min(started_at + duration_minutes, t.end_time)` agar fallback polling tidak melampaui batas tutup ruang ujian.
  - Event WebSocket `extend_time` di `take.php` dan `exam-app.js` kini menerapkan `Math.min(explicitEnd, startedAt + durationMinutes)` agar perpanjangan waktu pada ujian berjendela panjang (mis. 08:00–16:00, durasi 60 mnt) tidak melonjakkan timer peserta menjadi 8 jam.
- **Trade-off**: `TestController::extendTime()` tetap mempertahankan logika perpanjangan `duration_minutes` + `end_time`; apabila ujian berjendela panjang sudah melewati `end_time` lalu dibuka ulang via `extendTime`, `neededFromBegin` masih dihitung dari `begin_time` (perilaku lama tidak diubah untuk mencegah regresi pada alur reopen).
- **Peringatan ujian statis lama**: `StaticExamController::isStaticExamOutdated()` membandingkan `static_generated_at` dan hash aset (`exam-app.js`, `exam-app.css`, `outfit.css?v=2`) pada berkas HTML statis terhadap versi template/aset terkini. Daftar ujian (`/admin/tests`) menampilkan banner peringatan global, badge `Perlu Update HTML` per baris, serta pengingat di menu aksi (`#actionSheet`) agar admin segera menekan **Update HTML**.

---

# Optimasi Komposisi Soal & Grup Peserta (`/admin/tests/config`) — 2026-12-01

- **Perbaikan bug**:
  1. Tambah `topic_id` ke `TestSubjectSetModel::$allowedFields` agar filter Topik/Bab benar-benar tersimpan.
  2. Perbaiki JS `loadTopics()` di `admin/tests/config.php` dari `this.value[0]` (bug karakter pertama string pada ID >= 10) ke `selectedOptions[0].value` + sync Select2.
  3. Tambahkan opsi tipe soal `4` (Menjodohkan/Isian) & `5` (Benar/Salah) di dropdown `#question_type`.
  4. Perbaiki `TestController::updateGroups()` memakai `->asArray()` saat membaca `oldGroupIds` (`TestGroupModel` bertipe `object`, sebelumnya rawan fatal error PHP 8 saat ujian sudah punya grup).
- **Optimasi DB (tanpa migrasi)**:
  - Hilangkan N+1 di `TestSubjectSetModel::getSetsByTest()` menjadi 2 batch query `whereIn` (`test_subjects` + `topics`).
  - Bungkus `updateGroups()` dan `addSubjectSet()` dalam transaksi + `insertBatch()` + validasi/deduplikasi ID.
- **Optimasi UX ringan**:
  - 1 query `GROUP BY subject_id` menampilkan jumlah soal aktif per subjek di dropdown + indikator/peringatan stok live bila `quantity` melebihi stok subjek terpilih.
  - 1 query `GROUP BY group_id` menampilkan jumlah siswa aktif per grup, total estimasi peserta terpilih, serta tombol **Pilih tampil / Bersihkan** yang mengikuti filter pencarian grup.
- **Trade-off**: estimasi total peserta terpilih adalah penjumlahan jumlah siswa per grup (siswa yang tergabung di lebih dari 1 grup terpilih bisa terhitung ganda pada angka pratinjau UI; otorisasi akses di backend tetap unik per `user_id`). Stok soal di UI menghitung total aktif per subjek sebelum potongan filter topik/tipe/level (tidak memblokir simpan jika admin ingin menambah soal belakangan).


---

# Migrasi Protobuf over HTTP & Binary WebSocket Real-Time — 2026-12-05

- **Branch & Tujuan**: branch `feat/protobuf-http` dari HEAD `v2.0.0` (karena `main` belum mencakup Kiosk APK, `KioskLiveController`, `ProctorScope`, dan `FrontendConfig`). Mengganti serialisasi JSON + Gzip pada **seluruh endpoint sisi siswa**, **WebSocket frames**, serta **Admin/Proctor Tier 1 (traffic tinggi / polling)** menjadi **Protobuf v3 binary penuh (`application/x-protobuf`)** tanpa merombak infrastruktur dasar (Nginx + PHP-FPM + MariaDB + Redis), sekaligus mempercepat responsivitas endpoint yang sebelumnya lambat/non-real-time.
- **Arsitektur & Skema (Opsi 1)**:
  - Sumber kebenaran skema di `proto/cbt/*.proto` (`common.proto`, `exam.proto`, `student.proto`, `kiosk.proto`, `realtime.proto`, `proctor.proto`).
  - **Typed `.proto`** untuk seluruh jalur siswa (ujian, portal/auth/queue/SEB, Kiosk APK, standalone), WebSocket frames, serta Proctor/Kiosk Live; dukungan **`google.protobuf.Struct`/`Value`** standar (wire-compatible resmi) untuk field/payload dinamis (mis. opsi soal heterogen, metadata, dan bagian dinamis Tier 1).
  - **PHP Backend**: `App\Libraries\Protobuf\{ProtoWire, ProtoSchema, ProtoHttp}` yang 100% compliant Protobuf v3 binary wire format, standalone-safe (bisa dipakai langsung oleh `kiosk-heartbeat.php` & `maintenance-check.php` tanpa boot CI4), ditambah `pecl install protobuf` di `docker/php-fpm/Dockerfile`.
  - **Frontend JS**: `src/public/assets/cbt-proto.js` (zero-dependency Protobuf v3 wire encoder/decoder + `CbtProto.fetch/post/get/wsEncode/wsDecode`), ikut dibundel ke `UiBundleBuilder` dan di-hash oleh `StaticExamController`.
  - **Android Kiosk APK**: `cbt-kiosk-app/.../net/ProtobufWire.kt` & `KioskProto.kt` (zero-dependency Protobuf v3 wire format agar build offline Gradle/sidecar tetap jalan tanpa tambahan dependensi Maven eksternal).
  - **Nginx**: `application/x-protobuf` tidak masuk `gzip_types` di `docker/nginx/default.conf` (menghindari kompresi CPU ulang pada payload biner).
- **Cakupan Endpoint (Protobuf Penuh — Tanpa Fallback JSON)**:
  1. **Siswa (100% seluruh endpoint)**:
     - Ujian aktif: `api/exam/{init,start,autosave,auto-sync,finish,check-score,report-cheat,device-status}`, `api/exam/status/{id}`, `student/exam/{autosave,auto-sync,finish/{id},check-score,report-cheat}`.
     - Portal/Auth/Antrean/SEB: `login` & `logout` (mode AJAX/Kiosk), `auth/access-request`, `auth/access-request-status`, `queue/ping`, `api/keep-alive`, `api/student/{exams,results,review}`, `api/seb/verify`.
     - Kiosk APK & Standalone: `kiosk-heartbeat.php`, `maintenance-check.php`, `api/kiosk/{config,verify-exit,login-exit-token,can-exit,offline-exit-log}`, `api/intruder/report`.
  2. **WebSocket (`WebSocketServerHandler.php`)**: seluruh frame masuk/keluar memakai binary frame Protobuf (`WsFrame` di `realtime.proto`).
  3. **Admin & Proctor Tier 1 saja**:
     - `proctor/live/{id}/snapshot` + 5 aksi (`eject-student`, `unban-student`, `force-finish`, `undo-force-finish`, `report-student`).
     - `admin/kiosk/live-data` & `admin/kiosk/live/action`.
     - `admin/notifications/proctor-reports` & `admin/notifications/resolve-request`.
  4. **Tetap JSON**: `GET /health` (Docker healthcheck) dan endpoint Admin Tier 2/3 (CRUD traffic rendah).
- **Peningkatan Real-Time (`FrontendConfig` & Kiosk)**:
  - `exam_fallback_status_ms`: 15s → **4s**; `auto_sync_debounce_ms` / `exam_fallback_sync_ms`: 60s → **12s**; `queue_poll_ms`: 5s → **2s**; `access_request_poll_ms`: **2.5s** (+ push WS); `student_exams_poll_ms`: **8s** (sebelumnya manual refresh); `kiosk-heartbeat.php`: 15s → **5s** (`KIOSK_ONLINE_FRESH_SECONDS`: 30s → **15s**); `proctor_live_fallback_ms` & `kiosk_live_poll_ms`: 10s → **4s**; `access_request_dashboard_ms` / `default_ms`: 10s/20s → **4s/8s**.
- **Trade-off & Batas Validasi**:
  - **Breaking change sengaja (Protobuf penuh)**: APK Kiosk lama, UI Bundle lama, dan berkas HTML ujian statis lama wajib di-build/regenerasi ulang agar selaras dengan protokol biner.
  - Mempercepat interval polling menurunkan latency, namun meningkatkan RPS PHP-FPM/Redis saat WS mati; jalur real-time utama tetap WS push (0 polling ketika WS sehat).
  - Payload biner tidak human-readable di DevTools Network tanpa decoder `.proto`.
  - Validasi otomatis mencakup PHPUnit + Node cross-language wire-format roundtrip tests + `php -l`; uji perangkat Android APK & beban nyata di Docker tetap memerlukan verifikasi runtime oleh user.
