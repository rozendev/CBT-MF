<?php
/**
 * Banner "What's New — Apa yang Baru" untuk Admin & Guru.
 * Sumber ringkasan: what-improve.md & hardening state rilis v2.0.0.
 * Tampil otomatis pada kunjungan pertama per versi/revisi & per akun (localStorage).
 */
$wnVersion   = (string) \App\Libraries\FrontendConfig::value('app_version', '2.0.0');
$wnUserId    = (int) (session('user_id') ?? 0);
$wnRole      = (string) (session('role') ?? 'guru');
$wnIsAdmin   = $wnRole === 'admin';
$wnLang      = (string) (session('lang') ?: (config('App')->defaultLocale ?? 'id'));
$wnIsEn      = $wnLang === 'en';
$wnStorageKey = 'cbt_whats_new_dismissed_v' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $wnVersion) . '_r4_u' . $wnUserId;

if ($wnIsAdmin) {
    $wnItems = $wnIsEn ? [
        [
            'icon'  => 'bi-cpu-fill',
            'title' => 'Protobuf v3 Binary Transport & Faster Real-Time Monitoring',
            'desc'  => 'All student exam APIs, binary WebSocket frames, Kiosk APK, and live dashboards now use Protobuf v3 without gzip overhead for multi-year scaling—with 5s Kiosk heartbeats and 4s live/fallback polling. Regenerate static HTML, UI Bundle & APK.',
            'href'  => base_url('/admin/kiosk/live'),
            'cta'   => 'Kiosk Monitor',
        ],
        [
            'icon'  => 'bi-lightning-charge-fill',
            'title' => 'Snappy UX: Async Lists, Fast Skeletons & Zero Sudden Reloads',
            'desc'  => 'Users, Question Bank, Modules, Subjects & Exams filter/paginate asynchronously with a top progress bar; entrance fade-ins & slow ripples are replaced by disciplined fast skeletons.',
            'href'  => base_url('/admin/tests'),
            'cta'   => 'Manage Exams',
        ],
        [
            'icon'  => 'bi-moon-stars-fill',
            'title' => 'Unified Dark Mode Across Admin, Proctor, Student & Kiosk',
            'desc'  => 'Single Source of Truth theme tokens (cbt-theme.css) bring native dark mode to Student web & exams, fix SweetAlert2 contrast, and sync Kiosk EXAMBRO.',
            'href'  => base_url('/admin/settings/appearance'),
            'cta'   => 'Appearance Settings',
        ],
        [
            'icon'  => 'bi-people-fill',
            'title' => 'Inline Group Creation, No-Group Filter & Bulk Assign',
            'desc'  => 'Create groups directly inside Student Import or User Form, filter unassigned students, and bulk-assign groups (add or replace) without leaving the page.',
            'href'  => base_url('/admin/users'),
            'cta'   => 'Manage Users',
        ],
        [
            'icon'  => 'bi-search',
            'title' => 'Smart Module-Aware Search & Archive Scope Switcher',
            'desc'  => 'Searching a module name in Select2 now displays all its subjects (plus combined module + subject queries); archive old modules/exams and switch Mine/All scopes.',
            'href'  => base_url('/admin/questions'),
            'cta'   => 'Question Bank',
        ],
        [
            'icon'  => 'bi-database-fill-lock',
            'title' => 'Hardened Backup Vault, Safe TMF Import & 0% CDN',
            'desc'  => 'Encrypted .cbtbak DB vault with manual re-unlock banner on expiry, zero-SQL TMF parser, A4 Exam Card Studio, and 100% local LAN assets.',
            'href'  => base_url('/admin/settings/backup'),
            'cta'   => 'Backup Vault',
        ],
    ] : [
        [
            'icon'  => 'bi-cpu-fill',
            'title' => 'Protokol Biner Protobuf v3 & Real-Time Lebih Responsif',
            'desc'  => 'Seluruh komunikasi ujian siswa, WebSocket biner, Kiosk APK, dan monitoring live kini memakai Protobuf v3 tanpa beban gzip untuk ketahanan skala bertahun-tahun—heartbeat Kiosk 5 dtk & polling live/fallback 4 dtk. Perbarui HTML statis, UI Bundle & APK.',
            'href'  => base_url('/admin/kiosk/live'),
            'cta'   => 'Monitoring Kiosk',
        ],
        [
            'icon'  => 'bi-lightning-charge-fill',
            'title' => 'UX Lebih Snappy: Filter Asinkron, Fast Skeleton & Anti-Reload Mendadak',
            'desc'  => 'Filter/halaman Pengguna, Bank Soal, Modul, Subjek & Ujian kini asinkron dengan progress bar tipis; animasi fade-in & ripple lambat diganti fast skeleton yang rapi.',
            'href'  => base_url('/admin/tests'),
            'cta'   => 'Kelola Ujian',
        ],
        [
            'icon'  => 'bi-moon-stars-fill',
            'title' => 'Dark Mode Terpadu (Admin, Pengawas, Siswa & Kiosk EXAMBRO)',
            'desc'  => 'Satu sumber kebenaran tema (cbt-theme.css) menghadirkan dark mode native di halaman & ruang ujian siswa, memperbaiki kontras SweetAlert2, serta menyelaraskan Kiosk EXAMBRO.',
            'href'  => base_url('/admin/settings/appearance'),
            'cta'   => 'Tampilan & Logo',
        ],
        [
            'icon'  => 'bi-people-fill',
            'title' => 'Buat Grup Inline, Filter Tanpa Grup & Bulk Assign Grup',
            'desc'  => 'Buat grup langsung dari modal Impor Siswa atau Form Pengguna, saring siswa tanpa grup, dan masukkan banyak siswa ke grup sekaligus (tambah/ganti) tanpa pindah halaman.',
            'href'  => base_url('/admin/users'),
            'cta'   => 'Manajemen Pengguna',
        ],
        [
            'icon'  => 'bi-search',
            'title' => 'Pencarian Modul→Subjek Pintar & Arsip Skala Besar',
            'desc'  => 'Cari nama modul di dropdown komposisi/bank soal kini otomatis memunculkan semua subjek di dalamnya (mendukung cari "modul subjek"), plus fitur Arsip & Scope Milik Saya/Semua.',
            'href'  => base_url('/admin/questions'),
            'cta'   => 'Bank Soal',
        ],
        [
            'icon'  => 'bi-database-fill-lock',
            'title' => 'Brankas Backup DB, Impor TMF/Word Aman & 0% CDN',
            'desc'  => 'Arsip .cbtbak terenkripsi tanpa auto-reload mendadak saat timer vault habis, parser TMF tanpa SQL, Studio Kartu Ujian A4, dan 100% aset lokal.',
            'href'  => base_url('/admin/settings/backup'),
            'cta'   => 'Brankas Backup',
        ],
    ];
} else {
    $wnItems = $wnIsEn ? [
        [
            'icon'  => 'bi-broadcast-pin',
            'title' => 'Faster Live Proctoring (Protobuf v3 & Binary WebSocket)',
            'desc'  => 'Student exam and live monitoring traffic now run on compact binary Protobuf v3 for long-term scaling—4s live/fallback polling, faster Kiosk offline detection (15s/45s), plus auto-resync on WS recovery.',
            'href'  => base_url('/proctor'),
            'cta'   => 'Live Proctoring',
        ],
        [
            'icon'  => 'bi-lightning-charge-fill',
            'title' => 'Snappy Navigation: Async Filters & Fast Skeletons',
            'desc'  => 'Modules, Subjects, Question Bank & Exams now filter and paginate without full page reloads, with instant rendering and fast skeleton loading states.',
            'href'  => base_url('/admin/tests'),
            'cta'   => 'Manage Exams',
        ],
        [
            'icon'  => 'bi-search',
            'title' => 'Module-Aware Subject Search in Exam Composition',
            'desc'  => 'Searching a module name in Select2 dropdowns immediately shows all subjects under that module and supports combined module + subject keywords.',
            'href'  => base_url('/admin/questions'),
            'cta'   => 'Question Bank',
        ],
        [
            'icon'  => 'bi-moon-stars-fill',
            'title' => 'Unified Dark Mode for Staff, Students & Kiosk',
            'desc'  => 'Consistent Light/Dark theme across Admin, Live Proctoring, Student Dashboard, Exam rooms, and SweetAlert2 dialogs with instant toggle.',
            'href'  => base_url('/proctor'),
            'cta'   => 'Live Proctoring',
        ],
        [
            'icon'  => 'bi-journal-check',
            'title' => 'Safe Word Import, Archive & Quick Essay Grading',
            'desc'  => 'Fail-closed Word merged-table checks, archive for old modules/exams, and Save & Next essay grading with fast skeleton previews.',
            'href'  => base_url('/admin/results'),
            'cta'   => 'Exam Results',
        ],
        [
            'icon'  => 'bi-clock-history',
            'title' => '24-Hour Server-TZ Picker, Form Guard & 0% CDN',
            'desc'  => 'Explicit 00-23 schedule picker with server timezone hint, unsaved-changes confirmation, and 100% local LAN assets.',
            'href'  => base_url('/admin/tests'),
            'cta'   => 'Manage Exams',
        ],
    ] : [
        [
            'icon'  => 'bi-broadcast-pin',
            'title' => 'Proctor Live Lebih Real-Time (Protobuf v3 & WebSocket Biner)',
            'desc'  => 'Komunikasi ujian siswa & pengawasan live kini memakai Protobuf v3 biner yang ringan untuk skala jangka panjang—polling live/fallback 4 dtk, deteksi offline Kiosk lebih cepat (15/45 dtk), plus auto-resync WS.',
            'href'  => base_url('/proctor'),
            'cta'   => 'Live Proctoring',
        ],
        [
            'icon'  => 'bi-lightning-charge-fill',
            'title' => 'Navigasi Lebih Snappy: Filter Asinkron & Fast Skeleton',
            'desc'  => 'Filter dan pagination di Modul, Subjek, Bank Soal & Ujian kini berjalan mulus tanpa reload penuh, tanpa delay fade-in, dan memakai fast skeleton.',
            'href'  => base_url('/admin/tests'),
            'cta'   => 'Kelola Ujian',
        ],
        [
            'icon'  => 'bi-search',
            'title' => 'Pencarian Nama Modul Langsung Tampilkan Subjek',
            'desc'  => 'Mengetik nama modul di komposisi bank soal/dropdown Select2 kini langsung menampilkan semua subjek di dalamnya (mendukung gabungan "modul subjek").',
            'href'  => base_url('/admin/questions'),
            'cta'   => 'Bank Soal',
        ],
        [
            'icon'  => 'bi-moon-stars-fill',
            'title' => 'Dark Mode Seragam di Guru, Pengawas, Siswa & Kiosk',
            'desc'  => 'Mode Terang & Gelap kini seragam dan instan di seluruh panel, ruang ujian siswa, hingga dialog SweetAlert2 tanpa kotak putih nyasar.',
            'href'  => base_url('/proctor'),
            'cta'   => 'Live Proctoring',
        ],
        [
            'icon'  => 'bi-journal-check',
            'title' => 'Impor Word Aman, Arsip & Koreksi Esai Cepat',
            'desc'  => 'Validasi tabel merge Word lebih ketat, arsip modul/ujian lama agar daftar tetap bersih, serta koreksi esai cepat dengan Simpan & Lanjut.',
            'href'  => base_url('/admin/results'),
            'cta'   => 'Hasil Ujian',
        ],
        [
            'icon'  => 'bi-clock-history',
            'title' => 'Jadwal 24 Jam, Pelindung Form & 0% CDN Eksternal',
            'desc'  => 'Pemilih jam 00–23 dengan petunjuk zona waktu server, konfirmasi perubahan belum disimpan, dan 100% aset lokal siap ujian LAN.',
            'href'  => base_url('/admin/tests'),
            'cta'   => 'Kelola Ujian',
        ],
    ];
}
?>
<section id="adminWhatsNewBanner"
         class="dash-surface wn-banner rise"
         role="region"
         aria-labelledby="wnBannerTitle"
         data-storage-key="<?= esc($wnStorageKey, 'attr') ?>"
         hidden>
    <div class="wn-head">
        <div class="wn-head-copy">
            <span class="wn-pill">
                <i class="bi bi-stars" aria-hidden="true"></i>
                <span><?= esc(lang('App.wn_eyebrow')) ?> · v<?= esc($wnVersion) ?></span>
            </span>
            <h2 class="wn-title" id="wnBannerTitle"><?= esc(lang('App.wn_title')) ?></h2>
            <p class="wn-sub"><?= esc($wnIsAdmin ? lang('App.wn_subtitle_admin') : lang('App.wn_subtitle_guru')) ?></p>
        </div>
        <button type="button"
                class="wn-close"
                data-wn-dismiss
                aria-label="<?= esc(lang('App.wn_close_aria'), 'attr') ?>"
                title="<?= esc(lang('App.wn_close_aria'), 'attr') ?>">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    </div>

    <div class="wn-grid">
        <?php foreach ($wnItems as $item): ?>
        <article class="wn-item">
            <div class="wn-item-icon" aria-hidden="true">
                <i class="bi <?= esc($item['icon'], 'attr') ?>"></i>
            </div>
            <div class="wn-item-body">
                <h3 class="wn-item-title"><?= esc($item['title']) ?></h3>
                <p class="wn-item-desc"><?= esc($item['desc']) ?></p>
                <a href="<?= esc($item['href'], 'attr') ?>" class="wn-item-link">
                    <span><?= esc($item['cta']) ?></span>
                    <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
                </a>
            </div>
        </article>
        <?php endforeach; ?>
    </div>

    <footer class="wn-foot">
        <span class="wn-note">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <span><?= esc(lang('App.wn_once_note')) ?></span>
        </span>
        <button type="button" class="btn btn-accent btn-sm wn-ack" data-wn-dismiss>
            <i class="bi bi-check2" aria-hidden="true"></i>
            <span><?= esc(lang('App.wn_dismiss')) ?></span>
        </button>
    </footer>
</section>
<script>
(function () {
    var banner = document.getElementById('adminWhatsNewBanner');
    if (!banner) return;
    var key = banner.getAttribute('data-storage-key') || 'cbt_whats_new_dismissed_v2.0.0';
    var reopenBtn = document.getElementById('btnOpenWhatsNew');

    function isDismissed() {
        try { return window.localStorage && localStorage.getItem(key) === '1'; } catch (e) { return false; }
    }
    function setDismissed(val) {
        try {
            if (!window.localStorage) return;
            if (val) localStorage.setItem(key, '1');
            else localStorage.removeItem(key);
        } catch (e) {}
    }
    function syncVisibility(open) {
        banner.hidden = !open;
        if (reopenBtn) reopenBtn.hidden = open;
    }

    syncVisibility(!isDismissed());

    banner.querySelectorAll('[data-wn-dismiss]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            setDismissed(true);
            syncVisibility(false);
        });
    });

    if (reopenBtn) {
        reopenBtn.addEventListener('click', function () {
            setDismissed(false);
            syncVisibility(true);
            banner.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'nearest' });
        });
    }
})();
</script>
