# Daftar Aturan Tersembunyi (*Implicit State*) — CBT-MF (`v2.0.0`)

Dokumen ini merangkum bagian-bagian aplikasi yang aturannya **tersebar di banyak tempat** atau **masih ditebak-tebak secara tidak langsung**. Semuanya ditulis dengan **bahasa sederhana sehari-hari tanpa istilah teknis**, supaya gampang kita **bahas satu per satu** dan cari keputusan yang paling cocok untuk kondisi sekolah dan server kamu.

> **Catatan:**
> Seluruh isi daftar ini didapat dari **membaca kode program** di versi `v2.0.0` lewat 5 agent peneliti (belum dicoba dijalankan langsung di server ujian maupun HP siswa). Banyak masalah dari catatan audit lama juga sudah beres di versi ini, jadi yang tertulis di bawah adalah hal-hal yang masih tersisa atau baru muncul di fitur `v2.0.0`.
> **Status Diskusi:** Semua 38 poin (`#1`–`#38`) sudah selesai didiskusikan bersama pada **2026-11-27** — ringkasan keputusan resminya ada di bagian paling bawah dokumen ini.

---

## Ringkasan: Yang Sudah Beres di `v2.0.0`

Beberapa masalah besar dari catatan lama sudah diperbaiki di versi ini:
- Status peserta "dikunci karena curang/blokir" sekarang sudah dipakai nyata, dan halaman nilai siswa hanya mengambil ujian yang benar-benar sudah selesai.
- Sudah ada kolom khusus untuk mencatat alasan kenapa ujian siswa dihentikan/selesai.
- Saat siswa menekan tombol Selesai, sistem sekarang menolak menutup ujian kalau penyimpanan jawaban masih bermasalah (tidak lagi diam-diam meloloskan dengan nilai kosong).
- Menyimpan Pengaturan Umum admin tidak lagi diam-diam mematikan pengaturan Kiosk Android.
- Pengecekan perangkat terblokir saat mulai ujian, perpanjangan waktu pada ujian tanpa jam mulai, dan pembatasan halaman pembahasan sudah diperbaiki.
- Aplikasi tidak lagi mengambil aset dari internet luar (semua aset sudah ada di dalam server).

---

## Peta Cepat untuk Diskusi Satu per Satu (38 Poin)

| No | Bagian | Masalah Singkat |
|---|---|---|
| **#1** | A. Ujian & Nilai | Alasan siswa dihentikan masih ditebak-tebak & pesan ke siswa tertukar |
| **#2** | A. Ujian & Nilai | Ada status "belum mulai" yang tidak pernah dibuat, tapi aturannya beda-beda |
| **#3** | A. Ujian & Nilai | Ujian ulang menimpa data nilai lama & bersihkan salinan sementara terlalu cepat |
| **#4** | A. Ujian & Nilai | Tombol reset pelanggaran ikut menghapus catatan ujian yang sudah selesai |
| **#5** | A. Ujian & Nilai | Hitungan batas waktu ujian tidak kompak & penutup otomatis tetap menilai walau penyimpanan cepat bermasalah |
| **#6** | A. Ujian & Nilai | Esai yang dikosongkan siswa membuat nilai sementara terlihat lebih tinggi |
| **#7** | A. Ujian & Nilai | Laporan Excel punya aturan sendiri untuk soal acak, jenis soal baru, & jawaban kosong |
| **#8** | A. Ujian & Nilai | Jalur data aplikasi masih mengirim nilai walau admin sudah menyembunyikannya |
| **#9** | A. Ujian & Nilai | Simpan jawaban percaya jenis soal dari perangkat siswa, memotong tanda `<`, & tanda "ragu-ragu" tidak tersimpan di server |
| **#10** | A. Ujian & Nilai | Daftar ujian di layar siswa telat berubah saat admin mengedit ujian, & pengecekan koneksi diulang-ulang |
| **#11** | B. Login & Akun | Status akun "diblokir" tersebar di 4 tempat dan tidak bersih kalau diaktifkan dari Edit Pengguna |
| **#12** | B. Login & Akun | Hitungan pengguna aktif tidak ikut diperbarui saat membuka halaman web biasa |
| **#13** | B. Login & Akun | Antrean masuk sudah membuat tiket sesi & menghitung batas diam 30 menit saat siswa masih menunggu |
| **#14** | B. Login & Akun | Mematikan aturan "1 perangkat 1 akun" tetap menimpa tiket lama, & penguncian alamat jaringan memutus pengguna paket data HP |
| **#15** | B. Login & Akun | Reset sandi `v2.0.0`: masa tenggang 10 menit cuma satu jam dinding, akun nonaktif ikut diberi sinyal, & reset massal bisa putus sebelum Excel jadi |
| **#16** | B. Login & Akun | Memakai ulang username yang pernah dihapus membawa sisa hukuman salah sandi pemilik lama |
| **#17** | B. Login & Akun | Daftar pengaturan admin tidak sama dengan yang dipakai di fitur lain & tombol reset lupa membersihkan salinan lama |
| **#18** | B. Login & Akun | Mode Perbaikan punya 4 saklar berbeda yang bisa saling menutupi dan mengunci admin sendiri |
| **#19** | B. Login & Akun | Tombol buka blokir akun di jaringan sekolah sama-sama menghapus jatah satu ruangan, & aturan alamat asal Kiosk tidak seragam |
| **#20** | C. Fitur Baru v2.0.0 | Layanan Backup lupa sedang bekerja kalau mati di tengah jalan, dan Mode Perbaikan bisa terkunci terus |
| **#21** | C. Fitur Baru v2.0.0 | Pembaruan struktur data setelah pemulihan Backup menumpang di halaman pengecekan status |
| **#22** | C. Fitur Baru v2.0.0 | Berkas Backup belum membawa gambar soal, lupa mengecek siswa yang dijeda, & unggahan potongan berkas bisa ganda |
| **#23** | C. Fitur Baru v2.0.0 | Migrasi TMF: hasil simulasi beda dengan hasil simpan untuk mapel/akun yang pernah dihapus |
| **#24** | C. Fitur Baru v2.0.0 | Migrasi TMF: gambar gagal dibatalkan kalau simpan error, berkas mentah langsung dihapus, & berkas besar boros memori |
| **#25** | C. Fitur Baru v2.0.0 | Antrean impor cuma satu untuk semua jenis, impor siswa sengaja dijeda tiap baris, & layar admin mengira pekerja mati saat file besar |
| **#26** | C. Fitur Baru v2.0.0 | Saklar darurat rumus Word diam-diam meloloskan tabel rusak dan memotong rumus tanpa peringatan |
| **#27** | C. Fitur Baru v2.0.0 | Nama mapel, modul, kelas, dan ujian yang sudah dihapus tetap mengunci nama agar tidak bisa dipakai lagi |
| **#28** | D. Tampilan Ujian | Empat jenis halaman ujian punya aturan berbeda soal jam, kode soal, simpan ketikan terakhir, & pengawas curang |
| **#29** | D. Tampilan Ujian | Catatan ujian lama menumpuk di browser/tablet bersama & saklar "Tampilkan Daftar Soal" tidak pernah dipakai |
| **#30** | D. Tampilan Ujian | Tampilan rumus di mode ujian hemat kuota melewatkan format tertentu & kotak konfirmasi Kiosk sulit menutup otomatis |
| **#31** | D. Tampilan Ujian | Identitas Admin ikut tercetak ke file ujian statis sehingga semua siswa menembak server bersamaan |
| **#32** | D. Tampilan Ujian | Jadwal 24 jam memakai jam komputer admin, progres Backup/TMF hilang jika di-refresh, & banner panduan per perangkat |
| **#33** | E. Pengawas, HP & Server | Daftar pengawas & siswa yang terhubung langsung cuma ada di memori sementara, & pemulihan siaran langsung tidak menarik data yang terlewat |
| **#34** | E. Pengawas, HP & Server | Layar pengawas menebak status online siswa sendiri saat terhubung langsung & permintaan bantuan >2 jam menghilang |
| **#35** | E. Pengawas, HP & Server | Status Kiosk hidup/mati punya 4 batas waktu berbeda (`30`, `75`, `90`, `180` detik) & HP pinjaman memblokir siswa berikutnya 12 jam |
| **#36** | E. Pengawas, HP & Server | Aplikasi Kiosk Android lupa izin sementara saat layar disegarkan sistem, & dua permintaan aturan beradu saat baru dibuka |
| **#37** | E. Pengawas, HP & Server | Aplikasi Kiosk Android: catatan keluar darurat bisa terhapus sebagian, error WiFi ikut menghitung batas blokir sandi darurat, & impor paket offline butuh cap online dulu |
| **#38** | E. Pengawas, HP & Server | Pengaturan utama tersebar di 3 salinan berkas, tugas berkala tanpa pengawas internal, & daftar perantara jaringan perbaikan belum seragam |

---

## Kelompok A — Ujian, Status Peserta, Nilai, & Laporan

### #1. Alasan siswa dihentikan masih ditebak-tebak & pesan ke siswa tertukar
- **Ceritanya:** Di fitur status pengerjaan ujian, sebenarnya sudah ada catatan khusus untuk menulis kenapa siswa dihentikan (misalnya dikeluarkan pengawas, perangkat diblokir, atau ketahuan curang). Tapi di kode masih ada cara lama yang menebak-nebak alasan dari gabungan status akun dan jumlah peringatan. Selain itu, pesan yang muncul ke siswa terbalik antara "sedang dijeda pengawas" dengan "dikunci karena pelanggaran", dan jalur aplikasi HP masih menilai status blokir hanya dari jumlah peringatan.
- **Efeknya di lapangan:** Kalau seorang siswa pernah dapat 1 peringatan lalu dikeluarkan sementara oleh pengawas, sistem bisa salah mengira dia diblokir karena curang. Pesan di layar siswa pun bisa membuat panik karena bilang dia melanggar padahal cuma dijeda sementara oleh pengawas.
- **Yang perlu kita putuskan:** Apakah cara tebak-tebakan lama ini boleh langsung dibuang saja di versi `v2.0.0`, dan pesan ke layar siswa kita luruskan mengikuti alasan aslinya?
- *Letak berkas:* `src/app/Libraries/AttemptReasonSchema.php` (15–45), `AttemptStatus.php` (174–227, 246–252), `FrontendConfig.php` (69), `StateRegistry.php` (35–52, 72–76), `Controllers/Api/ExamApiController.php` (327, 783–794), `Controllers/Student/ExamController.php` (505–516, 801–812), `Controllers/Proctor/LiveController.php` (186, 198–201).

### #2. Ada status "baru dibuat tapi belum mulai" yang tidak pernah dipakai, tapi aturannya beda-beda
- **Ceritanya:** Dalam daftar status pengerjaan ujian ada status nomor `0` (baru dibuat, belum mulai), nomor `1` (sedang mengerjakan), nomor `2` (dijeda), nomor `3` (selesai), dan nomor `4` (dikunci). Kenyataannya, tidak ada satu pun bagian program yang membuat status `0` — siswa masuk langsung dibuatkan status `1`. Tapi daftar status yang dipakai di pengecekan otomatis, daftar ujian HP, halaman suspend, dan penanganan curang menulis daftar nomor yang berbeda-beda.
- **Efeknya di lapangan:** Kalau suatu saat ada data berstatus `0`, penutup ujian otomatis tidak akan menyentuhnya. Di sisi lain, jalur pengecekan kecurangan menulis daftar `0, 1, 2` secara manual sehingga siswa yang statusnya `4` (dikunci) tidak ikut terjaring dan malah dapat pesan "sesi tidak valid".
- **Yang perlu kita putuskan:** Status `0` ini mau kita pakai sungguhan untuk tahap persiapan sebelum soal dibuka, atau kita pensiunkan saja supaya daftar status cuma `1, 2, 3, 4` dan seragam di semua tempat?
- *Letak berkas:* `src/app/Libraries/ExamService.php` (410, 438, 866, 906), `AttemptStatus.php` (14, 79–112), `Commands/FinalizeExams.php` (57–67), `Controllers/Api/StudentApiController.php` (88, 98), `Controllers/Admin/SuspendController.php` (35).

### #3. Ujian ulang menimpa nilai lama di tempat & bersihkan salinan sementara terlalu cepat
- **Ceritanya:** Kalau sebuah ujian disetel "boleh dikerjakan ulang", saat siswa mengulang sistem tidak membuat catatan percobaan ke-2, melainkan menimpa langsung baris percobaan yang lama (nilai dan jawaban lama dihapus). Selain itu, penghapusan salinan sementara dilakukan sebelum penyimpanan utama benar-benar beres, dan sisa jawaban di penyimpanan cepat tidak ikut dibersihkan.
- **Efeknya di lapangan:** Riwayat nilai dan jawaban percobaan pertama hilang selamanya. Dalam kondisi sangat ramai, permintaan bersamaan bisa sempat membaca sisa salinan sementara atau sisa jawaban percobaan lama.
- **Yang perlu kita putuskan:** Untuk ujian yang boleh diulang di sekolah kamu, memang sengaja cuma menyimpan nilai terakhir (menimpa), atau lebih baik menyimpan riwayat percobaan ke-1, ke-2, dan seterusnya?
- *Letak berkas:* `src/app/Libraries/ExamService.php` (363–433, 471–472), `StateRegistry.php` (56–71).

### #4. Tombol reset pelanggaran ikut menghapus catatan ujian yang sudah selesai
- **Ceritanya:** Saat pengawas atau admin menekan tombol untuk melepas blokir atau mereset hitungan pelanggaran seorang siswa, sistem mengubah hitungan pelanggaran menjadi `0` untuk **semua** riwayat ujian siswa tersebut, tanpa membedakan mana ujian yang masih berjalan dan mana yang sudah lama selesai. Sistem juga mencatat waktu "dibuka blokirnya" meskipun akun siswanya masih berstatus nonaktif.
- **Efeknya di lapangan:** Catatan bahwa siswa pernah melanggar di ujian minggu lalu ikut terhapus menjadi bersih. Selain itu, catatan waktu buka blokir bisa tertulis padahal siswanya belum diaktifkan kembali.
- **Yang perlu kita putuskan:** Apakah reset pelanggaran sebaiknya hanya berlaku untuk ujian yang masih aktif/terkunci saja, supaya riwayat ujian yang sudah selesai tetap utuh sebagai arsip?
- *Letak berkas:* `src/app/Libraries/AttemptTransition.php` (44–64, 82–122, 199–236, 307–335), `Controllers/Admin/SuspendController.php` (35, 132–197, 487–509).

### #5. Hitungan batas waktu ujian tidak kompak & penutup otomatis tetap menilai walau penyimpanan cepat bermasalah
- **Ceritanya:** Aturan "kapan ujian berakhir" dihitung berbeda di empat tempat: saat siswa masuk ujian mengecek jam tutup jadwal; saat sudah di dalam ujian cuma menghitung jam mulai + durasi (mengabaikan jam tutup jadwal); saat admin menyimpan jadwal ujian jam tutup selalu ditimpa menjadi jam mulai + durasi; dan tugas penutup otomatis mengabaikan ujian yang durasinya `0` serta ujian yang berstatus terkunci saat perpanjangan waktu. Yang paling penting: kalau penyimpanan jawaban cepat sedang mati saat tugas penutup otomatis berjalan, tugas ini tetap menutup ujian bermodal jawaban lama saja (berbeda dengan tombol Selesai milik siswa yang sudah aman menolak menutup kalau penyimpanan cepat mati).
- **Efeknya di lapangan:** Kalau penyimpanan cepat sedang berkedip mati pas waktu ujian habis, tugas penutup otomatis bisa mengunci nilai siswa dengan jawaban terakhir yang belum sempat dipindahkan ke penyimpanan utama.
- **Yang perlu kita putuskan:**
  1. Kalau siswa masuk terlambat, mana yang menang: durasi penuh atau jam tutup jadwal ujian?
  2. Kalau penyimpanan jawaban cepat sedang mati saat tugas penutup otomatis jalan, apakah lebih baik menunda penutupan sampai pulih?
- *Letak berkas:* `src/app/Libraries/ExamService.php` (142–185), `Commands/FinalizeExams.php` (57–71, 95–127), `Controllers/Admin/TestController.php` (76–81, 152–157, 323–388).

### #6. Esai yang dikosongkan siswa membuat nilai sementara terlihat lebih tinggi
- **Ceritanya:** Saat menilai otomatis, soal esai yang butuh koreksi guru diberi nilai "kosong/belum dinilai" — termasuk kalau siswa sama sekali **tidak mengisi** jawabannya. Dalam rumus nilai sementara, soal yang "belum dinilai" tidak ikut dihitung sebagai pembagi skor maksimal. Di sisi lain, layar koreksi cepat guru juga membaca aturan cara koreksi langsung dari bank soal (bukan dari salinan saat ujian berlangsung) dan belum mengunci rentang angka input nilai guru.
- **Efeknya di lapangan:** Misal ada 10 pilihan ganda (benar 8) dan 5 esai (semuanya tidak dijawab siswa). Sebelum guru mengetik angka `0` satu per satu di layar koreksi, nilai siswa terlihat `80`, bukan `53`. Di menu analisis butir soal, kalau ada 1 saja siswa yang mengosongkan esai, soal itu langsung dikeluarkan dari analisis seluruh kelas. Dan kalau guru mengubah setelan soal di bank soal setelah ujian, hasil koreksi ujian lama ikut berubah.
- **Yang perlu kita putuskan:** Apakah esai yang benar-benar dikosongkan siswa lebih baik langsung diberi skor `0` (atau skor tidak menjawab) sejak selesai ujian, sehingga status "menunggu koreksi" hanya untuk esai yang memang ada tulisannya?
- *Letak berkas:* `src/app/Libraries/ScoringEngine.php` (66–72, 108–118, 239–245), `QuestionScoreState.php` (31–88), `ItemAnalysis.php` (73–108), `Controllers/Admin/ResultController.php` (82–88, 158–218, 341–351, 497–540).

### #7. Laporan Excel punya aturan sendiri untuk soal acak, jenis soal baru, & jawaban kosong
- **Ceritanya:** Fitur unduh laporan Excel memiliki tiga ketidakcocokan dengan mesin ujian yang sekarang:
  1. Kolom rincian soal (`S1`, `S2`, dst.) diurutkan berdasarkan nomor tampil di layar siswa, bukan berdasarkan identitas soal aslinya.
  2. Penomoran jenis soal di laporan menganggap nomor `4 = Isian`, `5 = Benar/Salah` (dibaca dari tempat pilihan ganda), `6 = Menjodohkan`. Padahal mesin ujian memakai `4 = Menjodohkan` dan `5 = Benar/Salah`. Sementara itu, menu tambah paket soal di pengaturan ujian masih hanya mengizinkan nomor `0` sampai `4`.
  3. Di tabel penyimpanan jawaban, kolom teks jawaban diubah menjadi "tidak boleh kosong sama sekali", sementara laporan masih mencari tanda "belum pernah diisi" untuk menghitung soal yang tidak dijawab.
- **Efeknya di lapangan:** Jika soal diacak (setelan bawaan), kolom `S1` milik Siswa A dan Siswa B di Excel sebenarnya berisi soal yang berbeda. Soal Benar/Salah (tipe `5`) selalu terbaca kosong (`-`) di rincian Excel, dan soal kosong bisa salah terhitung sebagai "Salah".
- **Yang perlu kita putuskan:** Apakah urutan kolom laporan Excel saat soal diacak kita samakan berdasarkan identitas soal aslinya (seperti di Analisis Butir Soal), serta menyamakan penomoran jenis soal dan aturan kosongnya?
- *Letak berkas:* `src/app/Controllers/Admin/ReportController.php` (813–815, 1355–1357, 1705–1837), `Database/Migrations/2026-08-16-000001_EnlargeTestLogsTextColumns.php` (14–21), `Libraries/QuestionScoreState.php` (15–21), `Controllers/Admin/TestController.php` (571).

### #8. Jalur data aplikasi masih mengirim nilai walau admin sudah menyembunyikannya
- **Ceritanya:** Pengaturan apakah siswa boleh melihat nilai diatur oleh tiga saklar baru (tampilkan nilai, tampilkan kunci, boleh lihat ulang). Halaman web sudah mengikuti aturan ini, dan pintu masuk halaman pembahasan di jalur aplikasi HP juga sudah mengecek "boleh lihat ulang". Tapi jalur daftar hasil ujian di aplikasi HP belum mengecek "tampilkan nilai", dan jika "boleh lihat ulang" aktif tapi "tampilkan nilai" mati, rincian nilai per soal tetap ikut terkirim. Selain itu, di tabel ujian masih tersisa dua kolom aturan lama yang sering tidak sama isinya dengan tiga saklar baru.
- **Efeknya di lapangan:** Siswa yang memakai aplikasi HP atau mode bundel tetap bisa melihat angka nilainya walaupun guru sudah mematikan "Tampilkan Nilai".
- **Yang perlu kita putuskan:** Jika "boleh lihat ulang" dinyalakan tapi "tampilkan nilai" dimatikan, apakah siswa hanya boleh melihat jawaban yang ia pilih saja (tanpa angka skor dan tanpa tanda benar/salah)?
- *Letak berkas:* `src/app/Controllers/Api/StudentApiController.php` (126–157, 194–247, 302–310), `Libraries/ExamVisibility.php` (21–70), `Controllers/Admin/TestController.php` (56, 66–74, 132, 142–150).

### #9. Simpan jawaban percaya jenis soal dari perangkat siswa, memotong tanda `<`, & tanda "ragu-ragu" tidak tersimpan di server
- **Ceritanya:** Saat siswa mengklik atau mengetik jawaban, server menerima informasi "jenis soal" dari kiriman perangkat siswa (bukan membaca catatan soal aslinya di server), menyaring teks esai dengan pembersih tag yang memotong kalimat setelah tanda `<`, dan langsung memperbarui kolom "jam dijawab" di penyimpanan utama setiap kali siswa mengklik opsi (walaupun isi jawabannya ditampung dulu di penyimpanan cepat). Sementara itu, tanda "ragu-ragu" dikirim dari server saat awal, tapi hanya disimpan di browser siswa dan tidak pernah ada jalur untuk menyimpannya balik ke server.
- **Efeknya di lapangan:** Jawaban matematika seperti `x < 5` di soal esai terpotong menjadi `x ` saja. Jika siswa pindah perangkat saat ujian, tanda "ragu-ragu" yang sudah ia pasang hilang. Dan saat ratusan siswa mengklik jawaban bersamaan, penyimpanan utama tetap ikut bekerja di setiap klik.
- **Yang perlu kita putuskan:** Apakah tanda "ragu-ragu" memang cukup di perangkat saja atau perlu ikut disimpan ke server, dan apakah pencatatan "jam dijawab" boleh ditampung dulu di penyimpanan cepat bersama isi jawabannya?
- *Letak berkas:* `src/app/Controllers/Student/ExamController.php` (282, 398–404, 443–455, 486), `Controllers/Api/ExamApiController.php` (141, 220–246, 457–482, 540–552, 579), `Models/TestLogModel.php` (18–22).

### #10. Daftar ujian di layar siswa telat berubah saat admin mengedit ujian, & pengecekan koneksi diulang-ulang
- **Ceritanya:** Daftar ujian di dashboard siswa disimpan sebagai salinan cepat selama 60 detik, dan data pengerjaan siswa di web memakai salinan cepat 1 jam (sedangkan jalur aplikasi HP langsung membaca penyimpanan utama). Ketika admin mengubah jadwal, mengaktifkan ujian, atau mengganti kelas peserta, salinan cepat di dashboard siswa tidak ikut dihapus. Sebaliknya, setiap siswa mengklik jawaban, salinan daftar soal milik siswa justru ikut dihapus sehingga kalau siswa me-refresh halaman, server harus mengambil ulang semua soal dan gambar dari penyimpanan utama. Selain itu, pengecekan kesehatan penyimpanan cepat dipanggil berulang kali dalam satu kali muat halaman.
- **Efeknya di lapangan:** Siswa harus menunggu hingga 1 menit baru melihat ujian yang baru diaktifkan admin (kecuali kalau mereka sudah sempat membuka ujiannya). Saat siswa me-refresh halaman ujian di tengah ujian, server bekerja lebih berat mengambil ulang semua soal.
- **Yang perlu kita putuskan:** Apakah salinan daftar soal ujian siswa sebaiknya dipisah dari salinan jawabannya supaya tidak terhapus setiap kali klik jawaban, dan saat admin mengedit ujian ikut menyegarkan daftar ujian?
- *Letak berkas:* `src/app/Controllers/Student/DashboardController.php` (16–48), `Controllers/Admin/TestController.php` (393–427, 544–656), `Controllers/Student/ExamController.php` (275–326, 490–491), `Controllers/Api/ExamApiController.php` (135–171, 583–584), `Libraries/RedisClient.php` (29–70).

---

## Kelompok B — Login, Sesi, Antrean, Reset Sandi (`v2.0.0`), Perbaikan, & Pengaturan

### #11. Status akun "diblokir" tersebar di 4 tempat & tidak bersih kalau diaktifkan dari Edit Pengguna
- **Ceritanya:** Untuk tahu apakah seorang siswa sedang diblokir, aplikasi mengecek 4 tempat terpisah: status aktif di data akun, status terkunci di data ujian, tanda "DIBLOKIR" di tiket login sementara, dan catatan alasan di pengawas waktu diam. Kalau admin membuka blokir lewat menu **Suspend**, keempatnya dibersihkan. Tapi kalau admin mengaktifkan akun lewat menu **Edit Pengguna**, tanda blokir di penyimpanan sementara tidak ikut dibersihkan.
- **Efeknya di lapangan:** Setelah akun diaktifkan lewat Edit Pengguna, kalau siswa mengirim permintaan bantuan login, sistem masih mengira dia sedang terblokir di penyimpanan sementara.
- **Yang perlu kita putuskan:** Apakah mengaktifkan akun lewat Edit Pengguna sebaiknya ikut membersihkan tanda blokir di penyimpanan sementara, atau memang pengaktifan siswa yang kena blokir ujian harus selalu lewat menu Suspend?
- *Letak berkas:* `src/app/Controllers/Auth/AuthController.php` (89, 149–156, 661–674, 706), `Controllers/Admin/UserController.php` (321–323), `Libraries/SessionTakeover.php` (78–80), `StudentIdleSession.php` (106–112, 504–506), `AttemptTransition.php` (142–146).

### #12. Hitungan pengguna aktif tidak ikut diperbarui saat membuka halaman web biasa
- **Ceritanya:** Daftar pengguna yang sedang aktif (dipakai untuk menghitung batas maksimal pengguna bersamaan sebelum masuk antrean) hanya diperbarui saat membuka jalur data aplikasi atau ujian statis — tidak diperbarui saat membuka halaman web biasa (`/admin`, `/student`, `/proctor`), padahal catatan di kode mengira penjaga halaman web ikut memperbaruinya.
- **Efeknya di lapangan:** Admin, guru, atau siswa yang hanya membuka halaman web biasa lebih dari 5 menit tanpa memanggil jalur data akan dianggap sudah keluar dari hitungan pengguna aktif.
- **Yang perlu kita putuskan:** Apakah penghitung pengguna aktif ini mau dipasang merata di semua halaman yang sudah login, atau memang cukup mengandalkan sinyal detak jantung halaman (*keep-alive*)?
- *Letak berkas:* `src/app/Config/Routes.php` (25, 68, 241, 266, 276), `Filters/AuthFilter.php` (38–53), `Filters/RoleFilter.php` (1–63), `Controllers/Api/SyncController.php` (21, 35).

### #13. Antrean masuk sudah membuat tiket sesi & menghitung batas diam 30 menit saat siswa masih menunggu
- **Ceritanya:** Saat server penuh dan siswa dilempar ke ruang tunggu antrean, tiket login dan hitungan batas diam 30 menit sudah telanjur dibuat **sebelum** siswa benar-benar lolos masuk. Penambahan hitungan saat keluar antrean juga tidak dikunci antreannya (dua permintaan bersamaan bisa melampaui batas). Selain itu, kalau siswa menekan tombol kembali ke halaman depan saat di ruang tunggu, dia tidak diarahkan balik ke ruang tunggu, dan aplikasi Kiosk HP mendapat halaman pindah alih-alih pesan data.
- **Efeknya di lapangan:** Jika antrean macet sampai 30 menit, begitu siswa lolos masuk ia bisa langsung dikeluarkan karena dianggap sudah diam terlalu lama. Saat ratusan siswa berebut masuk di saat bersamaan, jumlah yang lolos bisa melebihi batas maksimal.
- **Yang perlu kita putuskan:** Apakah admin, guru, pengawas, dan Kiosk HP memang ikut antrean saat server penuh atau hanya siswa web biasa saja, dan hitungan diam 30 menit baru dimulai setelah lolos dari antrean?
- *Letak berkas:* `src/app/Controllers/Auth/AuthController.php` (241–275, 295–309, 338–341), `Controllers/Auth/QueueController.php` (11–107), `Controllers/Home.php` (7–14), `Filters/MultiLoginFilter.php` (23–25).

### #14. Mematikan aturan "1 perangkat 1 akun" tetap menimpa tiket lama & penguncian alamat jaringan memutus pengguna paket data HP
- **Ceritanya:** Jika admin mematikan fitur pencegahan login ganda, saat login baru masuk sistem tetap menimpa tiket lama di penyimpanan cepat. Akibatnya perangkat pertama beralih memakai penghitung waktu diam di browser/PHP saja, sementara perangkat kedua memakai penghitung di penyimpanan cepat. Di saat bersamaan, sesi login juga dikunci mati pada alamat jaringan (*IP*) awal saat login.
- **Efeknya di lapangan:** Siswa yang memakai paket data HP (alamat jaringannya sering berpindah saat ganti menara sinyal) bisa tiba-tiba terputus dari loginnya, lalu saat mau masuk lagi dari browser biasa malah ditolak karena tiket lamanya masih tertinggal 30 menit di penyimpanan cepat.
- **Yang perlu kita putuskan:** Untuk kondisi siswa di sekolah kamu (WiFi sekolah vs kuota seluler), apakah penguncian ketat alamat jaringan ini masih perlu dipertahankan jika sistem sudah memakai tiket login dan pengenal perangkat?
- *Letak berkas:* `src/app/Config/Session.php` (28, 39, 56, 62), `Filters/MultiLoginFilter.php` (29–31, 43–54, 78–108), `Libraries/StudentIdleSession.php` (23–26, 175–202, 520–524), `Controllers/Auth/AuthController.php` (241–246, 395–406).

### #15. Reset sandi `v2.0.0`: masa tenggang 10 menit cuma satu jam dinding, akun nonaktif ikut diberi sinyal, & reset massal bisa putus sebelum Excel jadi
- **Ceritanya:** Pada fitur Reset Sandi cepat dan massal di `v2.0.0`:
  1. Cuma ada satu kolom batas waktu tenggang 10 menit — tidak dipisah per perubahan sandi.
  2. Reset massal maupun reset 1-klik tetap mengubah versi sandi, memberi masa tenggang 10 menit, dan mengirim pengumuman ke layar siswa meskipun akun tersebut statusnya **nonaktif**.
  3. Pengecekan masa tenggang oleh penjaga halaman memakai salinan cepat, sedangkan penampil status ujian membacanya langsung dari penyimpanan utama.
  4. Saat membuat sandi massal, kata sandi di penyimpanan utama diubah satu per satu dalam perulangan, dan file Excel berisi daftar sandi baru dibuat di paling akhir setelah semua selesai. Selain itu, file Excel sementara yang berisi sandi asli (berlaku 15 menit) baru dihapus kalau ada yang membuat atau mengunduh Excel baru lagi.
- **Efeknya di lapangan:** Kalau admin me-reset sandi siswa yang nonaktif, sistem tetap mengirim sinyal masa tenggang. Dan jika saat membuat sandi massal untuk ratusan siswa server terputus di tengah jalan, sebagian siswa sandinya sudah berubah di server tapi admin tidak mendapatkan file Excel-nya (tidak tahu sandi barunya apa).
- **Yang perlu kita putuskan:** Apakah akun yang sedang nonaktif sebaiknya dilewati (atau tidak diberi masa tenggang), dan bagaimana pengamanannya agar sandi massal tidak berubah di server tanpa keluarnya file Excel?
- *Letak berkas:* `src/app/Controllers/Admin/UserController.php` (444–683, 688–715), `Libraries/SessionInvalidation.php` (52–62, 124–184), `Libraries/UserAuthState.php` (21–38, 87–140, 245–269), `Controllers/Api/ExamStatusController.php` (14, 23–29, 55–62), `Libraries/CredentialSheetExporter.php` (22, 27–30, 83–120).

### #16. Memakai ulang username yang pernah dihapus membawa sisa hukuman salah sandi pemilik lama
- **Ceritanya:** Saat admin membuat akun baru dengan username yang dulunya pernah dihapus sementara, sistem mengaktifkan kembali catatan akun lama itu dan menaikkan versi loginnya, tapi lupa mengembalikan hitungan salah password, jadwal blokir sementara, tanggal buka ban, versi sandi, dan catatan alamat salah login terakhir ke kondisi nol/bersih.
- **Efeknya di lapangan:** Siswa baru yang memakai username bekas siswa lama bisa langsung kena batas tunggu salah sandi sisa pemilik sebelumnya.
- **Yang perlu kita putuskan:** Apakah saat memakai ulang username yang pernah dihapus, semua sisa hukuman salah sandi dan penghitung lamanya dibersihkan total?
- *Letak berkas:* `src/app/Models/UserModel.php` (86–150), `Controllers/Admin/UserController.php` (113–148).

### #17. Daftar pengaturan admin tidak sama dengan yang dipakai di fitur lain & tombol reset lupa membersihkan salinan lama
- **Ceritanya:** Di halaman Pengaturan, ada beberapa daftar nama pengaturan terpisah (daftar saklar, daftar angka, daftar lengkap, dan daftar bawaan saat Reset). Isinya tidak saling cocok: ada pengaturan batas salah login yang tersimpan sebagai teks bukan angka lalu hilang saat di-reset; ada saklar pendaftaran yang tidak ikut kembali ke mati jika tidak dicentang; dan ada nama pengaturan sekolah/pasangan login yang dipakai di tempat lain tapi tidak terdaftar di halaman pengaturan. Selain itu, tombol **Reset ke Bawaan** mengosongkan tabel langsung tanpa menghapus salinan cepat 1 jam dan tanpa menghapus berkas penanda Mode Perbaikan.
- **Efeknya di lapangan:** Setelah menekan Reset Pengaturan, selama 1 jam berikutnya aplikasi masih memakai setelan lama yang tersimpan di salinan cepat, dan kalau sebelumnya Mode Perbaikan aktif, situs tetap terkunci walau tulisan di database sudah mati. Angka "sesi aktif" di info sistem juga menghitung hal yang berbeda dari hitungan antrean masuk.
- **Yang perlu kita putuskan:** Apakah semua daftar pengaturan di pengelola Pengaturan perlu disatukan ke satu daftar induk saja dan tombol Reset ikut membersihkan salinan cepat serta tanda Mode Perbaikan?
- *Letak berkas:* `src/app/Controllers/Admin/SettingController.php` (12–76, 109–160, 169–240, 256–317), `Models/SettingModel.php` (29–76, 112–155), `Libraries/LoginThrottle.php` (75–96), `Controllers/Auth/AuthController.php` (108–110), `Controllers/Admin/UserController.php` (810, 917).

### #18. Mode Perbaikan punya 4 saklar berbeda yang bisa saling menutupi dan mengunci admin sendiri
- **Ceritanya:** Status "situs sedang ditutup/perbaikan" diatur di 4 tempat: kunci instalasi di berkas lingkungan, berkas penanda perbaikan manual, berkas penanda gangguan server otomatis (memakai waktu ubah berkas), dan setelan Mode Perbaikan di database.
- **Efeknya di lapangan:**
  - Begitu admin menyalakan Mode Perbaikan lewat menu Pengaturan, berkas penanda manual dibuat dan gerbang depan server (Nginx) langsung menutup **semua** halaman — termasuk `/login` dan `/admin`. Akibatnya admin sendiri tidak bisa masuk lagi untuk mematikannya lewat web (harus lewat perintah di server).
  - Kalau gerbang depan tidak menghalangi dan cuma mengandalkan setelan di database, penjaga aplikasi hanya menghadang siswa yang sudah masuk, tidak menghadang siswa yang masih menunggu di antrean atau yang baru mau login.
  - Kalau gangguan otomatis dan perbaikan manual aktif bersamaan, layar informasi hanya melaporkan mode manual dan menyembunyikan bagian server mana yang sebenarnya sedang mati. Jalur siaran langsung pengawas juga belum ikut dicegat gerbang perbaikan.
- **Yang perlu kita putuskan:** Saat admin menyalakan Mode Perbaikan dari web, apakah halaman login dan panel admin memang sengaja ikut ditutup (dimatikan dari server saja) atau admin tetap boleh masuk untuk mematikannya?
- *Letak berkas:* `src/public/index.php` (13–31), `Libraries/EnvironmentGate.php`, `MaintenanceFlag.php` (32–135), `Commands/DepsProbe.php` (37–78), `Controllers/Admin/SettingController.php` (147–159), `Filters/MultiLoginFilter.php` (33–41), `public/maintenance-check.php` (33–71, 112–192), `docker/nginx/default.conf` (63–129).

### #19. Tombol buka blokir akun di jaringan sekolah sama-sama menghapus jatah satu ruangan, & aturan alamat asal Kiosk tidak seragam
- **Ceritanya:** Di jaringan sekolah di mana satu ruangan lab memakai 1 alamat jaringan keluar bersama:
  - Tombol **Unlock** di menu Pengguna menghapus jatah batas salah login milik **seluruh alamat jaringan ruangan**, tapi justru lupa menghapus batas khusus milik si siswa (`pasangan jaringan + username`).
  - Sebaliknya tombol **Reset Login** di menu Suspend menghapus catatan di penyimpanan cepat, tapi lupa mereset angka salah login di penyimpanan utama.
  - Formulir "Minta Buka Blokir" di halaman login ikut memakan kuota salah sandi milik halaman login utama.
  - Selain itu, dua penyaring keamanan untuk akses dari aplikasi Kiosk Android memakai sumber alamat asal yang berbeda (satu membaca setelan lingkungan, satu ditulis tetap di kode), dan jalur *keep-alive* serta verifikasi SEB belum disamakan daftar pengecualiannya.
- **Efeknya di lapangan:** Siswa yang sudah salah sandi >10 kali di satu komputer lab masih tertahan tidak bisa login walau sudah di-Unlock dari menu Pengguna; sementara satu kali Unlock malah membebaskan kuota salah login seisi ruangan.
- **Yang perlu kita putuskan:** Apakah tombol Unlock cukup membersihkan catatan khusus milik siswa yang bersangkutan + akunnya saja (tanpa menghapus jatah alamat jaringan satu ruangan)?
- *Letak berkas:* `src/app/Controllers/Admin/UserController.php` (422–436, 717–731), `Controllers/Admin/SuspendController.php` (219–223), `Libraries/LoginThrottle.php` (28–135), `Controllers/Auth/AuthController.php` (624–652), `Config/Filters.php` (74–110), `Filters/CorsApiFilter.php` (21, 102–105), `Filters/KioskOriginCsrfFilter.php` (18–22).

---

## Kelompok C — Fitur Baru `v2.0.0` (Backup, Migrasi TMF, Rumus Word), Pekerja Impor, & Struktur Data

### #20. Layanan Backup lupa sedang bekerja kalau mati di tengah jalan, dan Mode Perbaikan bisa terkunci terus
- **Ceritanya:** Fitur Brankas Backup & Restore di `v2.0.0` memakai layanan pembantu terpisah. Status "sedang bekerja" hanya disimpan di ingatan sementara layanan itu, status pekerjaannya ditulis ke berkas daftar tugas, file sementara ditaruh di folder kerja, dan penanda Mode Perbaikan ditulis langsung ke berkas di luar layanan tersebut. Pembersih otomatis saat menyala membersihkan folder hasil ekspor, kiriman masuk, dan tugas lama, tapi lupa membersihkan folder kerja.
- **Efeknya di lapangan:** Kalau layanan pembantu itu mati mendadak atau di-restart tepat di tengah proses pemulihan data, ingatan sementaranya hilang, berkas tugasnya terus tertulis "sedang berjalan" sampai 1 jam, sisa file data mentah tertinggal di folder kerja, dan berkas Mode Perbaikan tidak pernah dihapus sehingga seluruh situs tetap terkunci.
- **Yang perlu kita putuskan:** Apakah layanan Backup perlu melakukan pembersihan dan pemulihan status otomatis setiap kali baru menyala?
- *Letak berkas:* `docker/backup-service/server.py` (88–89, 647–653, 678–680, 784–812, 927–928, 1090–1112).

### #21. Pembaruan struktur data setelah pemulihan Backup menumpang di halaman pengecekan status
- **Ceritanya:** Supaya layar tunggu pemulihan Backup tetap bisa memantau progres saat sesi login terhapus, jalur pengecekan status dibuka tanpa perlu login admin. Di dalam jalur pengecekan status yang seharusnya cuma "melihat progres" itulah, sistem diam-diam menjalankan pembaruan struktur tabel database ketika proses pemulihan baru selesai.
- **Efeknya di lapangan:** Kalau admin me-restore data versi lama (`v1.x`) ke aplikasi `v2.0.0` lalu tidak sengaja menutup tab browser sebelum bar progres selesai, pembaruan struktur data bisa tidak pernah dijalankan walaupun pemulihan sudah selesai. Sebaliknya, dua permintaan cek status yang datang bersamaan bisa saling balapan memperbarui struktur data.
- **Yang perlu kita putuskan:** Di kondisi aplikasi kamu, apakah pembaruan struktur tabel pasca-restore lebih aman dipicu secara khusus (misalnya saat masuk kembali atau lewat pengunci khusus satu kali) daripada menumpang di halaman cek progres?
- *Letak berkas:* `src/app/Config/Routes.php` (9), `Controllers/Admin/BackupController.php` (406–456, 470–540).

### #22. Berkas Backup belum membawa gambar soal, lupa mengecek siswa yang dijeda, & unggahan potongan berkas bisa ganda
- **Ceritanya:**
  1. Layanan Backup hanya terhubung ke folder penyimpanan internal dan mem-backup isi database — folder tempat gambar-gambar soal tersimpan tidak ikut terpasang ke layanan ini.
  2. Sebelum memulihkan data, penjaga keamanan hanya mengecek apakah ada siswa yang berstatus "sedang mengerjakan (`1`)", padahal siswa yang "dijeda (`2`)" atau "dikunci (`4`)" juga masih punya jawaban tersimpan sementara sebelum semuanya dihapus bersih saat pemulihan.
  3. Pengiriman berkas backup per potongan hanya menempelkan potongan baru ke ujung berkas tanpa memeriksa apakah potongan itu kiriman ulang karena jaringan putus. Selain itu kata kunci rahasia antar layanan punya dua sumber (setelan lingkungan dan berkas `.ipc_secret`) yang bisa beda jika panjangnya kurang.
- **Efeknya di lapangan:** Kalau file `.cbtbak` dipakai untuk pindah ke server baru, gambar-gambar di soal bank soal tidak ikut terbawa (jadi gambar rusak) kecuali folder gambar disalin terpisah. Dan kalau saat unggah file backup koneksi sempat putus lalu browser mengirim ulang potongan yang sama, file backup jadi rusak.
- **Yang perlu kita putuskan:** Apakah `.cbtbak` memang sengaja khusus database saja (cukup diberi tulisan jelas di layar + perbaiki cek status siswa `1, 2, 4` dan nomor urutan potongan), atau sekalian direncanakan membungkus folder gambar soal?
- *Letak berkas:* `docker/backup-service/server.py` (106–114, 254–339, 706–708, 788–810, 883–893, 913), `docker/backup-service/entrypoint.sh` (14–35), `docker-compose.yml` (80–81, 228–253), `src/app/Controllers/Admin/BackupController.php` (250–365), `Libraries/BackupServiceClient.php` (43–59).

### #23. Migrasi TMF: hasil simulasi beda dengan hasil simpan untuk mapel/akun yang pernah dihapus
- **Ceritanya:** Pada fitur baru Migrasi TMF/TCExam:
  - Di tahap **Simulasi**, sistem menganggap modul/mapel yang pernah dihapus sementara sudah tidak ada, sehingga melaporkan akan membuat baru dan tidak mengecek soal ganda di dalamnya. Tetapi saat tombol **Simpan** ditekan, sistem malah mengambil kembali modul/mapel yang pernah dihapus itu dan menghidupkannya lagi beserta soal-soal lamanya.
  - Untuk akun siswa, jika ada username di berkas TMF yang kebetulan sama dengan akun siswa lama yang pernah dihapus sementara, sistem menghidupkan lagi ID akun lama itu (menghapus kelas lamanya, tapi riwayat ujian lamanya tetap menempel). Jika email atau NIS bentrok dengan akun aktif lain, nilainya langsung dikosongkan diam-diam tanpa laporan peringatan.
- **Efeknya di lapangan:** Hasil simulasi bisa meleset dari hasil akhir (soal lama yang sengaja dibuang ikut muncul lagi), dan siswa baru bisa mewarisi riwayat nilai milik siswa lama yang pernah dihapus.
- **Yang perlu kita putuskan:** Saat migrasi TMF, apakah modul/mapel/akun yang pernah dihapus sebaiknya diabaikan/dilaporkan sebagai bentrok saja daripada dihidupkan diam-diam?
- *Letak berkas:* `src/app/Libraries/Import/TmfImporter.php` (123–131, 218–265, 584–596, 639–696, 754–814).

### #24. Migrasi TMF: gambar gagal dibatalkan kalau simpan error, berkas mentah langsung dihapus, & berkas besar boros memori
- **Ceritanya:** Saat mengimpor berkas TMF, gambar dari teks soal langsung ditulis ke folder gambar di tengah proses penyimpanan (berbeda dengan impor Word yang menahannya sampai semua beres). Begitu tombol Simpan ditekan, file unggahan sementara langsung dihapus sebelum pekerja selesai memproses. Selain itu, pembaca file `.sql` TMF memuat seluruh isi tabel ke memori pekerja yang batasnya cuma 224 MB, dan menebak urutan kolom bawaan kalau bentuk perintah tabelnya berbeda.
- **Efeknya di lapangan:** Kalau proses simpan TMF gagal di tengah jalan, gambar soal sudah terlanjur tertinggal memenuhi folder server, dan file mentah TMF ikut terhapus sehingga admin harus mengunggah ulang dari awal.
- **Yang perlu kita putuskan:** Apakah file sementara TMF sebaiknya ditahan dulu sampai impor benar-benar sukses (atau ikut batas bersih otomatis 1 jam), dan gambar baru ditulis setelah proses data siap?
- *Letak berkas:* `src/app/Libraries/Import/TmfImporter.php` (360, 393–454), `Libraries/InlineImageExtractor.php` (81–90), `Controllers/Admin/TmfMigrationController.php` (18, 147–170, 314–316), `Libraries/Import/ImportQueue.php` (141), `Libraries/TmfImport/TmfArchiveParser.php` (15–36, 71, 357–364, 527–590), `docker-compose.yml` (91, 94).

### #25. Antrean impor cuma satu untuk semua jenis, impor siswa sengaja dijeda tiap baris, & layar admin mengira pekerja mati saat file besar
- **Ceritanya:** Impor siswa Excel, impor soal Word, dan migrasi TMF semuanya mengantre di satu jalur pekerja tunggal (maksimal 10 antrean). Di impor siswa masih ada jeda tidur 50 milidetik di setiap baris siswa. Selama tahap awal membaca file Word/TMF yang sangat besar, pekerja tidak mengirim tanda "masih hidup" sampai pembacaan file selesai. Selain itu, hitungan di Dashboard Guru tidak ikut disegarkan saat impor siswa/grup selesai, tanda selesai Word ditulis sebelum simpan final benar-benar beres, dan file gambar dari soal yang dihapus tidak pernah dibersihkan dari folder server.
- **Efeknya di lapangan:** Mengimpor 2.000 siswa memakan waktu ~100 detik hanya untuk jeda tidur (10.000 siswa = ~500 detik) dan membuat guru lain yang mau impor Word harus menunggu. Kalau membaca berkas Word/TMF memakan waktu lebih dari 90 detik, layar admin keliru menampilkan peringatan "layanan pekerja mati" padahal pekerja masih membaca berkas.
- **Yang perlu kita putuskan:** Karena sekarang pekerja impor sudah berjalan di layanan terpisah, apakah jeda 50 milidetik per siswa masih perlu dipertahankan, dan apakah pembaca file besar perlu mengirim tanda "masih hidup" berkala?
- *Letak berkas:* `src/app/Libraries/Import/ImportQueue.php` (10, 80–131), `Libraries/Import/StudentImporter.php` (141, 144–146), `Libraries/Import/WordImporter.php` (53–60, 125–145), `Controllers/Admin/ImportController.php` (31–40), `Controllers/Admin/DashboardController.php` (28–33), `Controllers/Admin/QuestionController.php` (284–377).

### #26. Saklar darurat rumus Word diam-diam meloloskan tabel rusak & memotong rumus tanpa peringatan
- **Ceritanya:** Di `v2.0.0`, ada saklar lingkungan darurat untuk mematikan pengubah rumus Word dan tabel gabungan. Masalahnya, kalau saklar darurat ini dimatikan, pengecekan "apakah tabel soal Menjodohkan/Benar-Salah punya sel yang digabung" ikut dimatikan dan selalu dianggap aman tanpa pesan peringatan ke guru, sementara rumus pecahan turun menjadi huruf-huruf menempel tanpa garis pembagi. Selain itu, pendeteksi soal kembar memakai awalan nama gambar berbeda antara impor Word dengan impor TMF/manual.
- **Efeknya di lapangan:** Kalau suatu hari operator mematikan saklar ini sementara, guru bisa tidak sengaja memasukkan soal dengan tabel tergabung yang rusak saat dikerjakan siswa tanpa ditolak oleh sistem. Dan soal yang sama jika pernah masuk lewat TMF tidak terdeteksi kembar saat masuk lagi lewat Word.
- **Yang perlu kita putuskan:** Jika saklar darurat rumus Word dimatikan, apakah pengecekan error tabel tergabung harus tetap menyala dan ada pemberitahuan jelas di layar pratinjau?
- *Letak berkas:* `src/app/Libraries/WordImport/RichContent/RichContentState.php` (40–66, 98–110), `DocxTableSpanHelper.php` (35–37, 82–88), `WordImport/WordBlockExtractor.php` (153–156, 1064–1088, 1268–1338), `WordImport/WordImportTriage.php` (126–177, 204–247).

### #27. Nama mapel, modul, kelas, dan ujian yang sudah dihapus tetap mengunci nama agar tidak bisa dipakai lagi
- **Ceritanya:** Untuk data Pengguna, sudah ada aturan khusus sehingga jika pengguna dihapus sementara, username-nya bisa dipakai lagi oleh orang baru. Tapi untuk tabel **Modul**, **Mapel**, **Kelas/Grup**, dan **Ujian**, aturan "nama harus unik" di penyimpanan utama masih menempel pada baris yang sudah dihapus sementara. Selain itu, salah satu pembaruan lama mencoba melepas kaitan soal di riwayat ujian dengan menebak nama kaitan tetap di dalam blok "abaikan kalau gagal", dan ruang simpan teks soal di riwayat ujian sedikit lebih kecil daripada ruang simpan teks di bank soal.
- **Efeknya di lapangan:** Jika Guru A menghapus sementara sebuah modul/mapel, lalu Guru B membuat modul/mapel baru dengan nama yang sama, sistem menolak karena menganggap namanya masih dipakai (atau memaksa program menghidupkan baris terhapus milik Guru A).
- **Yang perlu kita putuskan:** Apakah Modul, Mapel, Kelas, dan Ujian mau disamakan dengan Pengguna (nama lama yang sudah dihapus boleh dipakai lagi oleh siapa saja), atau memang sengaja dihidupkan ulang?
- *Letak berkas:* `src/app/Database/Migrations/2026-05-30-000004_CreateModulesTable.php`, `000005_CreateSubjectsTable.php`, `000002_CreateGroupsTable.php`, `000008_CreateTestsTable.php`, `2026-07-21-141200_FixUserSoftDeleteUniqueness.php`, `2026-05-31-073016_AddSnapshotColumnsToTestLogs.php` (15–25), `2026-08-16-000001_EnlargeTestLogsTextColumns.php` (9–26).

---

## Kelompok D — Halaman Ujian Siswa, Mode Statis, Paket Kiosk, & Tampilan `v2.0.0`

### #28. Empat jenis halaman ujian punya aturan berbeda soal jam, kode soal, simpan ketikan terakhir, & pengawas curang
- **Ceritanya:** Siswa bisa mengerjakan ujian lewat 4 jalan (ditambah 1 mode darurat di halaman statis yang menyala kalau skrip utama telat dimuat >4 detik). Kelimanya punya aturan yang tidak seragam:
  - **Hitungan jam mundur:** Mode Kiosk/Statis langsung menyamakan jam dengan server sejak awal, sedangkan halaman ujian web biasa memakai jam perangkat siswa (baru ikut jam server kalau koneksi langsung mati), dan mode darurat statis menghitung dari jam mulai panggangan.
  - **Kode pengenal soal:** Hampir semua memakai nomor catatan ujian siswa, tapi fitur pemulihan cadangan lokal di web biasa salah mencari pakai nomor bank soal, dan mode darurat statis juga memakai nomor bank soal.
  - **Simpan ketikan terakhir sebelum Selesai:** Mode Kiosk/Statis menunggu semua ketikan terakhir terkirim dulu baru menutup ujian; halaman web biasa langsung mengirim perintah Selesai walau ketikan esai <0,5 detik terakhir belum terkirim.
  - **Pesan gagal simpan menetap & kirim saat tutup tab:** Peringatan merah menetap "jawaban belum tersimpan" baru ada di tampilan Kiosk, belum ada di web biasa atau statis; dan kirim cepat saat tab ditutup di web biasa belum menyertakan tanda keamanan formulir.
  - **Anti-curang & keluarkan pengawas:** Mode darurat statis tidak punya pengawas anti-curang sama sekali; dan di web biasa, siswa yang dijeda pengawas diarahkan ke jalur logout yang sama dengan siswa yang diblokir.
- **Efeknya di lapangan:** Perbaikan yang bagus di satu mode ujian belum tentu ada di mode ujian lain; siswa di web biasa yang terburu-buru mengetik esai lalu langsung klik Selesai berisiko kalimat terakhirnya belum masuk, dan kalau HP siswa jamnya ngaco, tampilan sisa waktu di web biasa bisa meleset.
- **Yang perlu kita putuskan:** Mana saja yang paling mendesak disamakan dulu antara halaman ujian web biasa, statis, dan paket Kiosk (misalnya tunggu simpan sebelum Selesai, penyamaan jam server, dan perbaikan pemulihan cadangan lokal)?
- *Letak berkas:* `src/app/Views/student/exam/take.php` (1209–1231, 1368, 1635–1681, 1785–1788, 2438–2450, 2533–2534, 2584–2969), `public/assets/exam-app.js` (453–454, 589–599, 653–656, 768–819, 1007–1042, 1645–1725), `Views/admin/static/static_exam_template.php` (45–66, 1201, 1268–1274, 1528, 1666–1684), `Views/bundle/exam.php` (272–301, 630–642), `Views/bundle/_jquery_shim.php`.

### #29. Catatan ujian lama menumpuk di browser/tablet bersama & saklar "Tampilkan Daftar Soal" tidak pernah dipakai
- **Ceritanya:** Setiap ujian menyimpan cadangan jawaban dan nomor soal terakhir di memori browser perangkat. Setelah siswa selesai menekan Selesai, catatan ujian tersebut tidak pernah dibersihkan. Pengaturan ukuran huruf (`A- / A / A+`) bekerja di web dan statis, tapi belum ada di tampilan paket Kiosk. Sementara itu di formulir Pengaturan Ujian ada saklar "Tampilkan Menu/Daftar Soal" yang ikut tersimpan dan tercetak ke berkas statis/Kiosk, tapi tidak pernah dibaca oleh satu pun layar ujian.
- **Efeknya di lapangan:** Di lab komputer atau tablet pinjaman sekolah yang dipakai bergantian oleh puluhan siswa, memori browser lama-kelamaan penuh oleh sisa ujian lama. Dan guru yang mematikan "Tampilkan Menu" melihat kotak daftar nomor soal tetap tampil.
- **Yang perlu kita putuskan:** Apakah catatan cadangan per ujian langsung dibersihkan begitu siswa berhasil Selesai, dan apakah saklar "Tampilkan Menu Soal" mau difungsikan atau dihapus dari formulir ujian?
- *Letak berkas:* `take.php` (1568, 2016, 2495), `exam-app.js` (224, 719, 1740), `static_exam_template.php` (599, 1055, 1262), `bundle/exam.php` (261, 308–310), `admin/tests/form.php` (568).

### #30. Tampilan rumus di mode ujian hemat kuota melewatkan format tertentu & kotak konfirmasi Kiosk sulit menutup otomatis
- **Ceritanya:** Di halaman ujian statis, penampil rumus matematika baru dimuat kalau halaman mendeteksi penanda `$$` atau kelas khusus editor — penanda rumus sebaris seperti `\(...\)` dan `\[...\]` tidak ikut dicek. Di tampilan paket Kiosk, alat bantu pembuka kotak pop-up lupa memberi tanda "sedang tampil" pada kotak konfirmasi, sehingga saat waktu ujian habis dan layar harus menutup otomatis, penutup otomatis tidak menemukan kotak tersebut. (Paket Kiosk sendiri sengaja tidak membawa pustaka penampil rumus eksternal demi menjaga ukuran paket tetap kecil di bawah 300 KB).
- **Efeknya di lapangan:** Soal dengan rumus `\(x^2\)` di mode ujian statis bisa tampil berupa kode mentah. Dan saat waktu habis di Kiosk HP ketika siswa sedang membuka kotak konfirmasi selesai, kotak itu bisa tetap nongol menghalangi.
- **Yang perlu kita putuskan:** Cukup perbaiki dua celah kecil ini (deteksi rumus statis & penutup kotak pop-up Kiosk), dan untuk Kiosk HP kita tetap andalkan penampil rumus bawaan browser tanpa membebani ukuran paket?
- *Letak berkas:* `src/app/Views/admin/static/static_exam_template.php` (194–196), `Views/bundle/exam.php` (933–953), `public/assets/exam-app.js` (1917–1918).

### #31. Identitas Admin ikut tercetak ke file ujian statis sehingga semua siswa menembak server bersamaan
- **Ceritanya:** Saat admin menekan tombol generate file ujian statis, ID pengguna milik **Admin** yang sedang login ikut tercetak ke dalam file HTML untuk pengacak waktu tunggu (*jitter*) pengecekan otomatis. Selain itu, nilai KKM, izin kosong, durasi di mode darurat, dan alamat koneksi langsung ikut tercetak mati di file HTML; sebaliknya, paket aplikasi Kiosk tidak mendapat kiriman daftar pengaturan waktu dari server sehingga memakai angka bawaan saja.
- **Efeknya di lapangan:** Karena seluruh siswa membuka file statis yang sama dengan ID Admin yang sama, mekanisme penyebar waktu otomatis menghasilkan jeda waktu yang **sama persis** untuk semua siswa — sehingga saat jaringan pulih, ratusan siswa menembak server di detik yang sama. Kalau admin mengubah KKM atau izin kosong setelah file dibuat, file statis tidak ikut berubah sampai di-generate ulang.
- **Yang perlu kita putuskan:** Bagian mana saja dari pengaturan ujian dan pengaturan waktu yang sebaiknya selalu dikirim ulang dari server saat siswa memulai ujian di mode statis/Kiosk (plus menghapus ID Admin dari berkas statis)?
- *Letak berkas:* `src/app/Views/admin/static/static_exam_template.php` (14–20, 226, 593–612), `Controllers/Admin/StaticExamController.php` (34–70), `public/assets/activity-polling.js` (6–19), `Libraries/UiBundleBuilder.php` (25–39, 50–94), `Views/bundle/_head.php` (21–22).

### #32. Jadwal 24 jam memakai jam komputer admin, progres Backup/TMF hilang jika di-refresh, & banner panduan per perangkat
- **Ceritanya:** Beberapa perilaku baru di tampilan `v2.0.0`:
  1. Pratinjau rentang waktu jadwal 24 jam di formulir ujian menghitung pakai jam di komputer/browser admin, bukan jam server.
  2. Halaman Backup dan Migrasi TMF menyimpan progres unggah/proses hanya di ingatan halaman (hilang kalau tab tidak sengaja di-refresh), berbeda dengan Impor Siswa/Word yang menyimpannya di browser supaya tetap lanjut kalau di-refresh. Ukuran potongan unggahan juga beda (`4 MB` di Backup vs `1,5 MB` di TMF).
  3. Di daftar Pengguna, pindah tab peran atau pindah halaman mengosongkan centang kotak yang sudah dipilih.
  4. Alur persiapan ujian dan layar hasil antara web biasa dan paket Kiosk punya langkah yang sedikit berbeda (checklist izin DND/baterai dan tombol "Lihat Nilai").
  5. Banner "Apa yang Baru" (Admin/Guru) dan "Panduan Ujian" (Siswa) menyimpan status "sudah ditutup" di browser masing-masing perangkat (dan panduan siswa belum ada di dashboard paket Kiosk).
- **Efeknya di lapangan:** Kalau admin tidak sengaja me-refresh halaman saat sedang menunggu proses Restore atau Migrasi TMF besar, kotak progresnya menghilang dari layar walau di server masih berjalan. Dan kalau admin berada di zona waktu berbeda dari server, tampilan pratinjau jam ujian bisa bergeser.
- **Yang perlu kita putuskan:** Mana saja yang mau kita samakan (misalnya supaya progres Backup/TMF tahan di-refresh seperti Impor Word/Siswa) dan mana yang dibiarkan apa adanya (misalnya banner panduan per browser)?
- *Letak berkas:* `admin/tests/form.php` (400–435, 675–783), `admin/settings/backup.php` (795–1036), `admin/settings/tmf_migration.php` (856–1273), `admin/users/index.php` (810–1385), `public/assets/admin-import.js`, `admin/_whats_new_banner.php`, `student/_howto_banner.php`, `student/exam/prepare.php` vs `bundle/exam.php`, `result.php` vs `bundle/results.php`.

---

## Kelompok E — Pengawas Langsung, Kiosk Android, & Server/Infra

### #33. Daftar pengawas & siswa yang terhubung langsung cuma ada di memori sementara, & pemulihan siaran langsung tidak menarik data yang terlewat
- **Ceritanya:** Layanan sambungan langsung (*real-time*) mencatat siapa saja siswa dan pengawas yang terhubung serta batas spam pesan di dalam ingatan satu proses server saja. Ketika sambungan siaran internal sempat terputus lalu tersambung lagi, layar pengawas mematikan pengecekan berkala tanpa menarik ulang data terbaru untuk mengejar kejadian yang terlewat saat terputus. Selain itu ada pengecekan ulang sesi tiap 45 detik yang tanpa sengaja membandingkan tiket login dengan dirinya sendiri.
- **Efeknya di lapangan:** Kalau layanan sambungan langsung itu tiba-tiba restart, pengawas masih melihat siswa tampak "terhubung langsung" hingga 90 detik meski sebenarnya sudah putus. Siswa juga bisa me-reset batas spamnya cukup dengan menyambung ulang koneksi.
- **Yang perlu kita putuskan:** Apakah cukup menambahkan "tarik ulang daftar peserta" setiap kali siaran internal pulih + pembersihan daftar hadir saat layanan dimatikan normal?
- *Letak berkas:* `src/app/Libraries/WebSocketServerHandler.php` (14–27, 68–69, 270–302, 513–676, 697–782), `Commands/WebSocketServe.php` (61–155), `Libraries/StudentIdleSession.php` (24, 379–419), `Views/proctor/live.php` (1009–1043, 1214–1243).

### #34. Layar pengawas menebak status online siswa sendiri saat terhubung langsung & permintaan bantuan >2 jam menghilang
- **Ceritanya:** Selama sambungan langsung sehat, layar pengawas mematikan penarikan data berkala sepenuhnya dan menebak sendiri perubahan status online/kiosk siswa di browser dengan aturan yang berbeda dari server. Di sisi lain, permintaan buka blokir dari siswa yang tertunda lebih dari 2 jam hilang otomatis dari jendela peringatan pengawas/admin tanpa diubah statusnya di daftar data utama.
- **Efeknya di lapangan:** Jika sinyal Kiosk HP siswa mati diam-diam tanpa mengirim pesan putus, status Kiosk di layar pengawas tetap terlihat hijau/online terus selama sambungan web-nya belum putus (karena di browser pengawas tidak ada timer yang menurunkannya jadi basi). Dan saat pengawas menyetujui buka blokir, layar langsung menebak status siswa menjadi "sedang mengerjakan" meski bisa saja status aslinya berbeda.
- **Yang perlu kita putuskan:** Apakah layar pengawas mau diberi sinkronisasi ringan berkala (misalnya tiap 30–60 detik) walau sambungan langsung aktif supaya tidak pernah meleset jauh dari keadaan server?
- *Letak berkas:* `src/app/Views/proctor/live.php` (719, 1014–1015, 1136–1162, 1293–1609), `Controllers/Proctor/LiveController.php` (184–250), `Controllers/Admin/NotificationController.php` (35–62, 92, 126).

### #35. Status Kiosk hidup/mati punya 4 batas waktu berbeda (`30`, `75`, `90`, `180` detik) & HP pinjaman memblokir siswa berikutnya 12 jam
- **Ceritanya:** Aturan "Kiosk siswa masih hidup atau sudah putus" punya 4 angka berbeda di 4 tempat: `30` detik (dianggap hijau di layar pengawas), `75` detik (mulai ditolak saat simpan jawaban), `90` detik (dibersihkan & dicatat putus oleh tugas berkala), dan `180` detik (dihapus otomatis dari memori sementara). Selain itu:
  - Pencatat detak jantung Kiosk (yang sengaja dipisah agar tetap jalan saat perbaikan) menyalin sendiri kueri database dan salinan cepat 30 detik, dan tiketnya belum mengikat ID perangkat secara ketat.
  - Untuk mengecek apakah HP di layar login punya ujian tertunda (sebelum boleh keluar Kiosk), sistem mengecek pengguna terakhir di perangkat itu (berlaku 8 jam) ditambah pencarian catatan 12 jam terakhir.
  - Jalur Kiosk belum dimasukkan ke daftar pengecualian penyaring login ganda.
- **Efeknya di lapangan:** Di detik ke-31 sampai ke-90 setelah Kiosk kehilangan sinyal, layar pengawas, penjaga simpan jawaban, dan catatan putus bisa menampilkan status yang berbeda-beda. Pada HP sekolah yang dipakai bergantian: jika Siswa A terkunci di ujian lalu Siswa B login di HP yang sama, Siswa B ikut tertahan tidak bisa keluar dari aplikasi Kiosk selama 12 jam.
- **Yang perlu kita putuskan:**
  1. Batas waktu berapa detik yang mau kita pakai sebagai patokan tunggal untuk status Kiosk hidup vs basi vs putus?
  2. Untuk HP/tablet sekolah yang dipakai bergantian, apakah pemblokiran keluar antar-pengguna selama 12 jam itu memang diinginkan untuk mencegah siswa ganti akun demi keluar Kiosk?
- *Letak berkas:* `src/app/Controllers/Proctor/LiveController.php` (24–25, 207–241), `Libraries/KioskPresence.php` (29–49, 358–422), `Commands/KioskPrune.php` (24, 57–96), `public/kiosk-heartbeat.php` (22–26, 164–195, 236–488), `Controllers/Api/KioskController.php` (550–616), `Config/Filters.php` (111–122).

### #36. Aplikasi Kiosk Android lupa izin sementara saat layar disegarkan sistem, & dua permintaan aturan beradu saat baru dibuka
- **Ceritanya:** Di aplikasi Android `cbt-kiosk-app`:
  - Aturan kunci papan ketik (*clipboard*) tidak pernah membaca ulang setelan tersimpan saat aplikasi baru menyala (selalu menganggap aktif), dan izin lewati dialog "Jangan Ganggu" / *Overlay* hanya disimpan di memori layar yang hilang kalau sistem Android menyegarkan layar.
  - Penanda "ujian sedang aktif" pada pengelola paket bundel disimpan permanen, sedangkan status penguncian layar Kiosk hanya ada di memori sementara.
  - Saat aplikasi baru dibuka lalu siswa cepat menekan "Mulai Ujian", dua permintaan aturan ke server berjalan bersamaan tanpa penanda urutan, dan saat mengunci layar sistem masih mengirim kata sandi pengisi sementara `"TOKEN"`. Selain itu, peredaman suara 24 detik saat menunggu izin pin layar ikut membungkam bunyi peringatan tombol.
- **Efeknya di lapangan:** Kalau siswa keluar sebentar ke Pengaturan HP untuk mengaktifkan izin lalu kembali dan Android menyegarkan aplikasi, dialog permintaan izin bisa muncul lagi. Jika aplikasi dipaksa tutup oleh OS saat ujian, saat dibuka lagi tombol perbarui paket bundel tertahan terkunci.
- **Yang perlu kita putuskan:** Apakah penanda "ujian sedang aktif" di pengelola bundel aman direset saat aplikasi baru dibuka dari mati total, dan izin sementara + setelan papan ketik disinkronkan ke penyimpanan HP?
- *Letak berkas:* `cbt-kiosk-app/.../MainActivity.kt` (114–120, 304–305, 428–485, 1103–1156, 1390, 1657–1747), `security/SecurityManager.kt` (21–26, 92), `kiosk/KioskManager.kt` (25–43, 133–179, 226–227), `kiosk/HeartbeatManager.kt` (56–60), `bundle/UiBundleManager.kt` (27, 37–45).

### #37. Aplikasi Kiosk Android: catatan keluar darurat bisa terhapus sebagian, error WiFi ikut menghitung batas blokir sandi darurat, & impor paket offline butuh cap online dulu
- **Ceritanya:**
  - Saat mengirim catatan penggunaan kode keluar darurat ke server, aplikasi menyalin daftar antrean lalu setelah berhasil langsung menghapus seluruh isi antrean saat itu tanpa mengecek apakah ada catatan baru masuk selama proses pengiriman berlangsung.
  - Ketika pengawas memasukkan sandi keluar dan gagal karena WiFi sekolah putus, kegagalan jaringan itu ikut dihitung sebagai salah mengetik kode keluar offline (5 kali gagal mengunci kode darurat offline selama 10 menit).
  - Mengimpor paket tampilan ujian dari file lokal ditolak jika HP belum pernah terhubung ke server untuk mengambil sidik jari keamanan file tersebut; dan cadangan setelan Jangan Ganggu dihapus sebelum memastikan pemulihan di Android berhasil.
- **Efeknya di lapangan:** Kalau pengawas memakai kode keluar darurat saat aplikasi sedang mengirim laporan di latar belakang, catatan barunya bisa hilang. Jika WiFi mati-nyala saat pengawas mencoba keluar 5 kali, fitur kode darurat offline malah ikut terkunci 10 menit. Dan HP baru yang benar-benar belum pernah menyentuh jaringan server tidak bisa diisi paket tampilan ujian secara offline.
- **Yang perlu kita putuskan:** Apakah kegagalan jaringan saat cek sandi keluar perlu dipisahkan dari hitungan kunci kode darurat offline, serta bagaimana kebijakan isi paket offline untuk HP baru?
- *Letak berkas:* `cbt-kiosk-app/.../security/OfflineExitAudit.kt` (65–126), `security/OfflineExitCode.kt` (34–42, 66–81, 194–231), `MainActivity.kt` (965–1010, 1158–1215, 1874–1933), `bundle/UiBundleManager.kt` (26, 47, 61–69, 213, 237–249), `security/DndGuard.kt` (113–131).

### #38. Pengaturan utama tersebar di 3 salinan berkas, tugas berkala tanpa pengawas internal, & daftar perantara jaringan perbaikan belum seragam
- **Ceritanya:**
  1. Pengaturan server (`.env`) ada di 3 tempat (folder utama, folder `src`, dan folder dalam kontainer); mengubah yang di luar tidak langsung terasa di dalam kontainer sebelum disinkronkan atau di-restart.
  2. Layanan tugas berkala (penutup ujian otomatis, cek kesehatan server, pembersih kiosk) menjalankan 3 perulangan sekaligus tanpa pengecekan kesehatan internal — jika salah satu mati, dari luar layanannya tetap tampak berjalan normal.
  3. Folder-folder data utama (unggahan, berkas statis, paket Kiosk, log) di dalam server sebenarnya disimpan di ruang kontainer terpisah yang menutupi folder di komputer induk.
  4. Penangkap alamat asli siswa di halaman cek perbaikan (`maintenance-check.php`) masih memakai daftar alamat jaringan tetap, belum membaca setelan jaringan perantara resmi seperti yang dipakai di pengecek detak jantung Kiosk (dan tidak membersihkan berkas batas hitungannya).
- **Efeknya di lapangan:** Operator yang mengedit `.env` atau menjalankan perintah langsung di komputer induk bisa bingung karena perubahannya tidak terlihat oleh server yang sedang berjalan. Jika tugas penutup ujian otomatis mati diam-diam, Docker tetap melaporkannya sehat.
- **Yang perlu kita putuskan:** Apakah layanan tugas berkala perlu diberi cek kesehatan ringan, dan pengecek perbaikan disamakan cara membaca alamat jaringan perantaranya?
- *Letak berkas:* `docker-compose.yml` (15–81, 136–194, 319–328), `docker/php-fpm/entrypoint.sh` (6–179), `docker/nginx/default.conf` (160–189), `scripts/cbt.sh` (166–234, 525–544, 860–971, 1261–1290, 1643–1771), `src/public/maintenance-check.php` (63–94).

---

## Ringkasan Keputusan Bersama (Disepakati 2026-11-27)

Berikut keputusan final untuk seluruh **38 poin** setelah didiskusikan satu per satu sesuai kondisi sekolah dan server:

### Kelompok A — Ujian, Status Peserta, Nilai, & Laporan (`#1`–`#10`)
- **#1:** Hapus cara tebak-tebakan lama (andalkan catatan alasan resmi) dan luruskan pesan ke siswa sesuai alasan aslinya.
- **#2:** Pensiunkan status `0` (cukup pakai status aktif, dijeda, selesai, dan dikunci) supaya aturannya seragam di semua tempat.
- **#3:** Untuk ujian yang boleh diulang, simpan sebagai percobaan ke-2, ke-3, dst. agar riwayat nilai dan jawaban sebelumnya tidak hilang.
- **#4:** Reset pelanggaran hanya menyentuh ujian yang masih berjalan atau terkunci (riwayat ujian yang sudah selesai tetap utuh).
- **#5:** Jam tutup jadwal menjadi batas akhir mutlak, dan penutup otomatis ditunda jika penyimpanan cepat sedang mati.
- **#6:** Esai kosong langsung diberi skor `0` saat selesai ujian (hanya esai yang diisi yang menunggu koreksi), kunci batas nilai koreksi guru, dan bekukan aturan soal saat ujian dimulai.
- **#7:** Urutkan kolom laporan Excel berdasarkan identitas soal aslinya (bukan nomor acak siswa), samakan kode jenis soal (`4` = Menjodohkan, `5` = Benar/Salah), dan perbaiki deteksi soal kosong.
- **#8:** Sembunyikan total nilai sekaligus tanda benar/salah di jalur aplikasi HP saat "Tampilkan Nilai" dimatikan, dan rapikan kolom aturan lama.
- **#9:** Pakai jenis soal dari server, jangan potong tanda `<` di esai, tampung "jam dijawab" di penyimpanan cepat bersama jawaban, dan simpan tanda "ragu-ragu" ke server.
- **#10:** Pisahkan salinan daftar soal agar tidak terhapus setiap klik jawaban, dan segarkan daftar ujian siswa saat admin mengubah jadwal atau peserta.

### Kelompok B — Login, Sesi, Antrean, Reset Sandi `v2.0.0`, Perbaikan, & Pengaturan (`#11`–`#19`)
- **#11:** Saat admin mengaktifkan akun lewat Edit Pengguna, ikut bersihkan tanda blokir di penyimpanan sementara.
- **#12:** Perbarui hitungan pengguna aktif di semua halaman yang sudah login (admin, guru, pengawas, siswa) agar kuota akurat.
- **#13:** Kecualikan admin, guru, dan pengawas dari antrean masuk; hitung waktu diam 30 menit baru setelah siswa lolos antrean; dan kunci hitungan kuota agar tidak tembus.
- **#14:** **Tetap pakai penguncian alamat jaringan (IP), tapi tambahkan opsi pengaturan untuk mematikannya** (misalnya jika siswa pakai kuota seluler), dan rapikan timer saat multi-login dimatikan.
- **#15:** Jangan beri masa tenggang 10 menit/sinyal ke akun nonaktif, batalkan semua ubahan sandi massal jika pembuatan file Excel gagal, dan samakan sumber baca masa tenggang.
- **#16:** Saat memakai ulang username yang pernah dihapus, bersihkan total sisa hitungan salah sandi, jadwal blokir, versi sandi lama, dan sisa catatan IP.
- **#17:** Satukan semua nama pengaturan ke satu daftar induk yang sama, dan tombol Reset ikut membersihkan salinan cepat 1 jam serta tanda Mode Perbaikan.
- **#18:** Kecualikan halaman login & panel admin saat Mode Perbaikan manual menyala (supaya admin tetap bisa masuk mematikannya dari web) dan cegat juga jalur antrean serta siaran langsung.
- **#19:** Tombol Unlock cukup membersihkan catatan khusus si siswa + akunnya (tidak menghapus jatah salah sandi satu ruangan lab), samakan Reset Login, dan samakan aturan asal Kiosk.

### Kelompok C — Fitur Baru `v2.0.0`, Pekerja Impor, & Struktur Data (`#20`–`#27`)
- **#20:** Tambahkan pemulihan otomatis saat layanan Backup baru menyala (tandai tugas terputus sebagai gagal, bersihkan folder kerja, dan bereskan tanda Mode Perbaikan).
- **#21:** Pindahkan pembaruan struktur tabel pasca-restore ke mekanisme otomatis satu kali saat aplikasi dibuka/login admin kembali (bukan di halaman cek progres).
- **#22:** **Tetap pakai Backup khusus database saja** (lebih ringan & cepat), cukup beri keterangan jelas di layar, ikut cek siswa dijeda/dikunci sebelum restore, dan validasi urutan potongan unggahan.
- **#23:** Di Migrasi TMF, jangan hidupkan diam-diam modul, mapel, atau akun siswa lama yang sudah dihapus (anggap baru atau laporkan bentrok jika username sama), dan samakan hasil simulasi dengan simpan sungguhan.
- **#24:** Tahan penulisan gambar TMF ke disk sampai simpan data berhasil, jangan hapus file mentah sebelum pekerja selesai, dan perketat batas memori file SQL besar.
- **#25:** **Pertahankan jeda 50ms per siswa** agar database tetap santai saat impor ribuan siswa, tambahkan tanda "masih hidup" berkala saat membaca file besar, dan ikut segarkan ringkasan dashboard guru.
- **#26:** Jika saklar darurat rumus Word dimatikan, tetap tolak tabel tergabung yang rusak pada soal Menjodohkan/Benar-Salah dan tampilkan peringatan jelas di pratinjau.
- **#27:** Samakan Modul, Mapel, Kelas, dan Ujian dengan Pengguna (nama yang sudah dihapus boleh dipakai lagi oleh siapa saja tanpa bentrok).

### Kelompok D — Halaman Ujian, Mode Statis, Paket Kiosk, & Tampilan `v2.0.0` (`#28`–`#32`)
- **#28:** Samakan hal krusial di web biasa & statis: tunggu ketikan terakhir tersimpan sebelum Selesai, pakai jam server, perbaiki kode pemulihan cadangan lokal, tampilkan banner merah jika simpan gagal, dan samakan pesan jeda pengawas vs blokir.
- **#29:** Hapus catatan cadangan ujian lama di browser setelah siswa berhasil Selesai, dan fungsikan saklar "Tampilkan Daftar Soal" di semua layar ujian.
- **#30:** Perbaiki deteksi rumus `\(...\)` di mode statis & perbaikan penutup kotak konfirmasi Kiosk, sambil tetap mengandalkan penampil rumus bawaan browser di paket Kiosk (tanpa melebihi batas 300 KB).
- **#31:** Hapus ID Admin dari file ujian statis (pakai ID acak per siswa), dan muat ulang nilai KKM, izin kosong, alamat siaran langsung, serta setelan waktu dari server saat mulai ujian.
- **#32:** Buat progres Backup & Migrasi TMF tahan saat halaman di-refresh (seperti Impor Word/Siswa), beri keterangan zona waktu server di jadwal 24 jam, dan biarkan banner panduan tetap tersimpan per perangkat (plus tambahkan panduan siswa ke paket Kiosk).

### Kelompok E — Pengawas Langsung, Kiosk Android, & Server/Infra (`#33`–`#38`)
- **#33:** Tetap pakai 1 layanan siaran langsung sederhana, tapi tarik ulang daftar peserta saat siaran internal pulih, bersihkan daftar hadir saat layanan dimatikan normal, dan rapikan cek tiket ganda tiap 45 detik.
- **#34:** Tambahkan penarikan ringkas berkala (tiap 30–60 detik) di layar pengawas walau siaran langsung aktif, dan ubah permintaan bantuan >2 jam menjadi kedaluwarsa secara jelas.
- **#35:** Samakan satu patokan batas waktu Kiosk (`30` detik hijau, `75` detik basi/ditolak, `120` detik putus diaudit, `240` detik dihapus memori), kecualikan jalur Kiosk dari filter multi-login, dan pertahankan blokir keluar 12 jam di 1 HP bersama (bersihkan otomatis saat siswa pertama sudah selesai/dibuka pengawas).
- **#36:** Di Android Kiosk, reset penanda "ujian aktif" paket bundel saat aplikasi baru dibuka dari mati total, simpan izin sementara & aturan papan ketik ke penyimpanan HP, beri nomor urut permintaan aturan, ganti kata pengisi `"TOKEN"`, dan pisahkan peredam sirene dari bunyi tombol.
- **#37:** Di Android Kiosk, pisahkan error jaringan WiFi agar tidak menghitung batas blokir Kode Darurat Offline 10 menit, hapus catatan audit keluar offline per item yang benar-benar terkirim, tetap wajibkan sidik jari online untuk paket offline, dan jaga cadangan setelan Jangan Ganggu sampai pemulihan sukses.
- **#38:** Tambahkan cek kesehatan untuk layanan tugas berkala, samakan pembacaan jaringan perantara di halaman cek perbaikan, dan beri peringatan jelas di skrip operator jika ada perubahan setelan `.env` yang belum disinkronkan.
