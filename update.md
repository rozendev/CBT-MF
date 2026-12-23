# Panduan Pembaruan Aplikasi (`update.md`)

Panduan ini disusun khusus untuk pembaruan besar pada **`v2.0.0`** yang menyentuh skema database (termasuk kolom unik virtual soft-delete dan pengerasan state `test_attempts`/`test_logs`), service container (`cron` healthcheck, `backup` sidecar, `websocket`, `import-worker`, Nginx), aset UI/bundle kiosk, serta aplikasi Android Kiosk.

> **Penting:** Jangan memperbarui container hanya dengan `restart` saat melakukan pembaruan besar ini. Matikan seluruh layanan secara eksplisit dengan `down` terlebih dahulu agar tidak ada worker, cron, koneksi WebSocket, atau request ujian aktif yang menyisakan state/lock setengah jalan selama perubahan skema dan container.

---

## 1. Prasyarat Sebelum Memulai

1. Pastikan **tidak ada sesi ujian yang sedang berlangsung**.
2. Jika aplikasi sebelumnya berjalan di luar jadwal ujian, pertimbangkan mengaktifkan **Mode Maintenance** dari panel Admin terlebih dahulu agar tidak ada peserta yang membuka halaman ujian saat proses berlangsung.
3. Siapkan cadangan (backup) sebelum menyentuh kode maupun database.

---

## 2. Langkah Pembaruan Standar (Direkomendasikan)

Jalankan perintah berikut dari direktori root proyek (`/path/to/CBT-MF`):

### Langkah 1 — Cadangkan Database & Redis Saat Server Masih Aktif

```bash
./scripts/cbt.sh backup
```

> Catatan: `./scripts/cbt.sh backup` membuat cadangan MariaDB dan Redis sebelum container dimatikan.

### Langkah 2 — Matikan Seluruh Container Secara Eksplisit (`down`)

```bash
./scripts/cbt.sh docker down
```

- Perintah ini menjalankan Compose `down` (**tanpa** flag `-v`), sehingga named volume (`mariadb`, Redis, `uploads_data`, `writable_data`, `ui_bundle_data`, `static_data`, `app_config_data`) **tidak dihapus**.
- Pastikan seluruh service (`nginx`, `php`, `import-worker`, `websocket`, `cron`, `backup`, `mariadb`, `redis`) benar-benar berhenti sebelum melanjutkan agar `websocket` membersihkan state runtime dan tidak ada query/cron yang menulis ke database saat kode & skema berubah.

### Langkah 3 — Ambil / Terapkan Kode Terbaru

Sesuaikan dengan cara distribusi kode di server Anda (mis. `git pull` pada branch rilis atau menyalin arsip pembaruan ke direktori proyek), lalu pastikan branch/kode sudah berada pada versi target.

### Langkah 4 — Nyalakan & Build Ulang Container

```bash
./scripts/cbt.sh docker up
```

Perintah `docker up` pada `scripts/cbt.sh` otomatis menjalankan:
- Compose `up -d --build` (membangun ulang image `php`, `import-worker`, `cron`, `backup`, serta menerapkan `healthcheck` baru di `cron` dan konfigurasi `nginx`).
- Sinkronisasi `src/.env` ke volume `/var/www/cbt-config/.env` (`cbt_sync_app_env`).
- Penyesuaian status `cloudflared` (otomatis dihentikan bila `CF_TUNNEL_TOKEN` kosong).

Tunggu beberapa saat sampai seluruh container berada pada status `healthy` / `running`.

### Langkah 5 — Jalankan Ulang & Verifikasi Migrasi Database

Cek daftar migrasi yang tertunda terlebih dahulu, lalu jalankan migrasi ulang:

```bash
./scripts/cbt.sh migrate status
./scripts/cbt.sh migrate up
```

Pastikan tidak ada migrasi yang berstatus belum dijalankan (`---`), termasuk migrasi baru pada rilis ini:
- `2026-11-27-000001_HardenAttemptSnapshotsAndNullability`
- `2026-11-27-000002_VirtualUniqueOnSoftDeleteTables`

> **Catatan tentang data existing sebelum `VirtualUniqueOnSoftDeleteTables`:**  
> Migrasi `2026-11-27-000002` menambahkan kolom virtual (`active_name`) dan index unik untuk entri aktif (`deleted_at IS NULL`) pada `modules`, `subjects`, `groups`, dan `tests`. Jika sebelumnya di database sudah ada **lebih dari satu entri aktif dengan nama persis sama**, migrasi indeks unik akan menolak duplikat tersebut — rapikan/rename salah satu entri aktif yang kembar di DB, lalu jalankan `./scripts/cbt.sh migrate up` ulang.

### Langkah 6 — Bersihkan Cache Aplikasi & Sinkronkan `.env`

```bash
./scripts/cbt.sh data cache-clear
./scripts/cbt.sh config sync
```

### Langkah 7 — Bangun Ulang UI Bundle Kiosk (Wajib bila Memakai Kiosk Android)

Karena ada pembaruan di template bundle ujian & script (`bundle/exam.php`, `bundle/dashboard.php`, `exam-app.js`), bangun ulang UI bundle di server agar perangkat kiosk mendapat versi terbaru:

```bash
./scripts/cbt.sh bundle build
./scripts/cbt.sh bundle status
```

- Jika sekolah juga mendistribusikan file **Ujian HTML Statis**, regenerasi ulang HTML statis untuk paket ujian terkait dari panel Admin agar template `static_exam_template.php` terbaru ikut terpasang.
- Untuk perangkat **Android Kiosk**, bangun APK rilis terbaru jika ingin menyertakan perbaikan native di `cbt-kiosk-app/`:
  ```bash
  ./scripts/cbt.sh android build
  ```

### Langkah 8 — Verifikasi Akhir

```bash
./scripts/cbt.sh docker status
./scripts/cbt.sh migrate status
```

Periksa bahwa:
1. Semua container inti (`nginx`, `php`, `import-worker`, `websocket`, `cron`, `backup`, `mariadb`, `redis`) berjalan dan sehat (`cron` kini memiliki status `healthy`).
2. Tidak ada peringatan drift antara `src/.env` dan `/var/www/cbt-config/.env` (ditampilkan oleh `docker status`).
3. Login Admin/Guru/Siswa, halaman **Pengaturan**, dan **Monitoring Proctor Live** terbuka normal tanpa error di log (`./scripts/cbt.sh docker logs`).

---

## 3. Catatan Pemulihan / Restore Setelah Pembaruan

- Apabila sewaktu-waktu memulihkan arsip `.cbtbak` dari server versi lebih lama lewat `/admin/settings/backup`, sistem otomatis menulis penanda `.post_restore_migrate` yang akan menjalankan migrasi forward satu kali (`PostRestoreMigrator`) saat Admin membuka aplikasi kembali.
- Anda tetap dapat memverifikasi konsistensi skema setelah restore kapan saja melalui:
  ```bash
  ./scripts/cbt.sh migrate status
  ./scripts/cbt.sh migrate up
  ```
