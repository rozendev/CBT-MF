# Instans Demo CBT-MF

Dokumentasi pengoperasian instans demo publik yang terisolasi dari instans produksi (`cbtmin1_*`).

## Ringkasan Konfigurasi Runtime

- **Direktori Kerja Demo:** `/home/ahsani/CBT-MF/demo` (git worktree pada branch `feat/demo-instance`)
- **Port Host Nginx Demo:** `8090` (`0.0.0.0:8090 -> container:80`)
- **Compose Project:** `cbt-mf-demo` (prefix container `cbtdemo_*`)
- **Reset Otomatis:** Setiap `3` jam (`DEMO_RESET_HOURS=3` di `.env.demo`)

## Mengarahkan Subdomain ke Demo

1. Arahkan reverse proxy / Cloudflare Tunnel / Nginx host untuk subdomain demo Anda ke:
   ```
   http://127.0.0.1:8090
   ```
   Pastikan header `X-Forwarded-Proto: https` diteruskan oleh proxy/tunnel.

2. Setelah subdomain aktif (misalnya `https://demo.domain-anda.sch.id`), jalankan perintah berikut untuk memperbarui `app.baseURL`:
   ```bash
   cd /home/ahsani/CBT-MF/demo
   bash scripts/demo.sh set-url https://demo.domain-anda.sch.id/
   ```

## Akun Kredensial Demo

Semua akun contoh menggunakan password yang sama: **`demo1234`**

| Role | Username | Password | Keterangan |
| :--- | :--- | :--- | :--- |
| **Administrator** | `admin` | `demo1234` | Akses penuh manajemen sistem & ujian |
| **Guru** | `guru` | `demo1234` | Pembuat bank soal & pengawas |
| **Siswa** | `siswa01` s/d `siswa10` | `demo1234` | Tergabung di `Kelas X-A` / `Kelas X-B` |

### Data Contoh Bawaan (`DemoSeeder`)
- **Bank Soal:** Matematika (7 soal PG & MCMA), Bahasa Indonesia (5 soal), IPA (5 soal PG & MCMA).
- **Ujian Aktif:**
  1. `Demo: Kuis Matematika` (15 menit, 5 soal)
  2. `Demo: Try Out Gabungan` (30 menit, 9 soal gabungan)
- Setelan `prevent_multi_login` disetel ke `0` agar akun siswa yang sama dapat dicoba oleh beberapa pengunjung secara bersamaan.

## Perintah Operasional (`scripts/demo.sh`)

Jalankan dari dalam `/home/ahsani/CBT-MF/demo`:

```bash
# Cek status container demo
bash scripts/demo.sh status

# Reset manual data demo ke kondisi awal kapan saja
bash scripts/demo.sh reset

# Ganti URL subdomain demo
bash scripts/demo.sh set-url https://demo.domain-anda.sch.id/

# Lihat log (misal log demo-reset)
bash scripts/demo.sh logs demo-reset

# Menyalakan / membangun ulang stack demo
bash scripts/demo.sh up

# Mematikan stack demo
bash scripts/demo.sh down
```
