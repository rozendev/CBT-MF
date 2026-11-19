# Alur kerja proyek

- Patuhi juga [.agents/AGENTS.md](/home/rozen/ARGON/CBT-MF/.agents/AGENTS.md).
- Gunakan [SPECS.md](/home/rozen/ARGON/CBT-MF/SPECS.md) dengan poin singkat, padat, dan jelas. Jangan membuat dokumen implementation plan terpisah.
- Setelah user menyetujui spec, langsung implementasikan, uji perilaku yang berubah, dan perbaiki bug dalam iterasi singkat. Jangan meminta persetujuan ulang untuk cakupan yang sudah disetujui.
- Satu subproyek memakai satu branch fitur dari main. Simpan perubahan sebagai commit lokal saja; jangan push ke remote atau buka PR sebelum diverifikasi berhasil di dunia nyata (real world) oleh user, lalu tunggu user merge (jangan merge sendiri). Ini untuk meminimalkan breaking changes tanpa dokumentasi.
- Railway hanya eksperimen dan di luar use-case asli. Jangan mengubahnya kecuali diminta eksplisit.
- Nyatakan trade-off dan batas validasi; jangan menyimpulkan perilaku runtime dari pemeriksaan sintaks saja.
