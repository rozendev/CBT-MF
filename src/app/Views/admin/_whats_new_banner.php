<?php
/**
 * Banner "What's New — Apa yang Baru" untuk Admin & Guru.
 * Sumber ringkasan: what-improve.md (rilis v2.0.0).
 * Tampil otomatis pada kunjungan pertama per versi & per akun (localStorage).
 */
$wnVersion   = (string) \App\Libraries\FrontendConfig::value('app_version', '2.0.0');
$wnUserId    = (int) (session('user_id') ?? 0);
$wnRole      = (string) (session('role') ?? 'guru');
$wnIsAdmin   = $wnRole === 'admin';
$wnLang      = (string) (session('lang') ?: (config('App')->defaultLocale ?? 'id'));
$wnIsEn      = $wnLang === 'en';
$wnStorageKey = 'cbt_whats_new_dismissed_v' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $wnVersion) . '_u' . $wnUserId;

if ($wnIsAdmin) {
    $wnItems = $wnIsEn ? [
        [
            'icon'  => 'bi-database-fill-lock',
            'title' => 'Isolated Backup & Restore Vault',
            'desc'  => 'Encrypted .cbtbak archives (DB + question media), Step-Up password auth, chunked upload, and automatic rollback.',
            'href'  => base_url('/admin/settings/backup'),
            'cta'   => 'Backup Vault',
        ],
        [
            'icon'  => 'bi-box-arrow-in-down',
            'title' => 'Full TMF / TCExam Migration Wizard',
            'desc'  => 'Import .xml, .json, or .sql (zero SQL execution) with 5-type question mapping, HTML sanitization, and conditional class/MGMP groups.',
            'href'  => base_url('/admin/settings/tmf-migration'),
            'cta'   => 'TMF Migration',
        ],
        [
            'icon'  => 'bi-person-vcard',
            'title' => 'CSPRNG Passwords, Auto-Group & A4 Cards',
            'desc'  => 'Controlled password generator with auto-download .xlsx, 1-click reset, GROUP column auto-grouping, and interactive A4 Exam Card Studio.',
            'href'  => base_url('/admin/users/print-cards'),
            'cta'   => 'Print Cards',
        ],
        [
            'icon'  => 'bi-clock-history',
            'title' => '24h Scheduler, No-Reload Flow & 0% CDN',
            'desc'  => 'Explicit 00-23 schedule picker, dirty-form guard, async user/question filters, Save & Next essay grading, and 100% local assets.',
            'href'  => base_url('/admin/tests'),
            'cta'   => 'Manage Exams',
        ],
    ] : [
        [
            'icon'  => 'bi-database-fill-lock',
            'title' => 'Brankas Backup & Restore Terisolasi',
            'desc'  => 'Arsip terenkripsi .cbtbak (DB + media soal), Step-Up Auth, unggah bertahap, dan auto-rollback bila pemulihan gagal.',
            'href'  => base_url('/admin/settings/backup'),
            'cta'   => 'Brankas Backup',
        ],
        [
            'icon'  => 'bi-box-arrow-in-down',
            'title' => 'Wizard Migrasi TMF / TCExam',
            'desc'  => 'Impor .xml, .json, atau .sql tanpa eksekusi SQL, pemetaan 5 tipe soal, sanitasi HTML, dan grup kelas/MGMP otomatis.',
            'href'  => base_url('/admin/settings/tmf-migration'),
            'cta'   => 'Migrasi TMF',
        ],
        [
            'icon'  => 'bi-person-vcard',
            'title' => 'Sandi Acak, Auto-Group & Kartu A4',
            'desc'  => 'Generator sandi CSPRNG + unduh .xlsx otomatis, reset 1-klik, auto-grouping kolom GROUP, serta Studio Cetak Kartu A4.',
            'href'  => base_url('/admin/users/print-cards'),
            'cta'   => 'Cetak Kartu',
        ],
        [
            'icon'  => 'bi-clock-history',
            'title' => 'Jadwal 24 Jam, Tanpa Reload & 0% CDN',
            'desc'  => 'Pemilih jam 00–23, pelindung form, filter tanpa refresh, koreksi esai Simpan & Lanjut, dan 100% aset lokal siap LAN.',
            'href'  => base_url('/admin/tests'),
            'cta'   => 'Kelola Ujian',
        ],
    ];
} else {
    $wnItems = $wnIsEn ? [
        [
            'icon'  => 'bi-clock-history',
            'title' => '24-Hour Schedule Picker & Form Guard',
            'desc'  => 'Explicit 00-23 time selection with live schedule preview plus unsaved-changes guard on exam and question forms.',
            'href'  => base_url('/admin/tests'),
            'cta'   => 'Manage Exams',
        ],
        [
            'icon'  => 'bi-journal-check',
            'title' => 'Faster Question Bank & Essay Grading',
            'desc'  => 'Switch subject filters and pages without full reload, and grade essays faster with Save & Next.',
            'href'  => base_url('/admin/questions'),
            'cta'   => 'Question Bank',
        ],
        [
            'icon'  => 'bi-phone',
            'title' => 'Mobile-Friendly Exams & 0% External CDN',
            'desc'  => 'Font scale controls (A-/A/A+), responsive True/False cards, scrollable formulas, and full offline LAN compatibility.',
            'href'  => base_url('/admin/results'),
            'cta'   => 'Exam Results',
        ],
        [
            'icon'  => 'bi-moon-stars',
            'title' => 'Consistent Ink & Moss Dark Mode',
            'desc'  => 'Quill question editor, previews, and Live Proctoring are aligned across Light and Dark themes without browser pop-ups.',
            'href'  => base_url('/proctor'),
            'cta'   => 'Live Proctoring',
        ],
    ] : [
        [
            'icon'  => 'bi-clock-history',
            'title' => 'Pemilih Jadwal 24 Jam & Pelindung Form',
            'desc'  => 'Format jam 00–23 dengan pratinjau rentang waktu otomatis serta pelindung perubahan belum disimpan di form ujian & soal.',
            'href'  => base_url('/admin/tests'),
            'cta'   => 'Kelola Ujian',
        ],
        [
            'icon'  => 'bi-journal-check',
            'title' => 'Bank Soal & Koreksi Esai Lebih Cepat',
            'desc'  => 'Filter subjek dan paginasi berjalan tanpa reload halaman, ditambah tombol Simpan & Lanjut saat koreksi esai.',
            'href'  => base_url('/admin/questions'),
            'cta'   => 'Bank Soal',
        ],
        [
            'icon'  => 'bi-phone',
            'title' => 'Ujian Mobile-Friendly & 0% CDN Eksternal',
            'desc'  => 'Kontrol ukuran huruf A-/A/A+, kartu Benar/Salah responsif, proteksi rumus/tabel, dan 100% aset lokal siap LAN.',
            'href'  => base_url('/admin/results'),
            'cta'   => 'Hasil Ujian',
        ],
        [
            'icon'  => 'bi-moon-stars',
            'title' => 'Harmonisasi Dark Mode & UI Ink & Moss',
            'desc'  => 'Editor soal Quill, pratinjau soal, dan Live Proctoring kini selaras di Mode Terang & Gelap tanpa pop-up kaku.',
            'href'  => base_url('/proctor'),
            'cta'   => 'Live Proctoring',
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
