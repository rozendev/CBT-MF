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
$wnStorageKey = 'cbt_whats_new_dismissed_v' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $wnVersion) . '_r2_u' . $wnUserId;

if ($wnIsAdmin) {
    $wnItems = $wnIsEn ? [
        [
            'icon'  => 'bi-database-fill-lock',
            'title' => 'Hardened DB Backup Vault & Post-Restore Migrate',
            'desc'  => 'Encrypted DB .cbtbak archives, sequential chunk upload validation, startup crash recovery, and locked post-restore schema migrations.',
            'href'  => base_url('/admin/settings/backup'),
            'cta'   => 'Backup Vault',
        ],
        [
            'icon'  => 'bi-box-arrow-in-down',
            'title' => 'Safe TMF/Word Import & Active DB Uniqueness',
            'desc'  => 'Zero-SQL TMF parser, commit-deferred image writes, fail-closed Word table checks, and DB unique indexes for active records.',
            'href'  => base_url('/admin/settings/tmf-migration'),
            'cta'   => 'TMF Migration',
        ],
        [
            'icon'  => 'bi-shield-check',
            'title' => 'Resilient Exam State, Scoring & Batch Exports',
            'desc'  => 'State-validated scoring, 503 retryable exam finish, debounced essay autosave, localStorage cleanup, and memory-safe PDF/Excel exports.',
            'href'  => base_url('/admin/results'),
            'cta'   => 'Exam Results',
        ],
        [
            'icon'  => 'bi-broadcast-pin',
            'title' => 'Unified Kiosk Presence & Proctor Auto-Resync',
            'desc'  => 'Aligned kiosk thresholds (30/75/120/240s), device-bound heartbeat tokens, WS graceful cleanup, Proctor auto-resync, and 2h request expiry.',
            'href'  => base_url('/admin/kiosk/live'),
            'cta'   => 'Kiosk Monitor',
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
            'title' => '24h Server-TZ Scheduler, F5 Resume & 0% CDN',
            'desc'  => '00-23 picker with server timezone hint, dirty-form guard, F5-persistent job polling, cron healthcheck, and 100% local assets.',
            'href'  => base_url('/admin/tests'),
            'cta'   => 'Manage Exams',
        ],
    ] : [
        [
            'icon'  => 'bi-database-fill-lock',
            'title' => 'Brankas Backup DB & Auto-Migrasi Restore',
            'desc'  => 'Arsip .cbtbak DB terenkripsi, validasi urutan chunk, pemulihan status crash startup, serta migrasi skema otomatis pasca-restore.',
            'href'  => base_url('/admin/settings/backup'),
            'cta'   => 'Brankas Backup',
        ],
        [
            'icon'  => 'bi-box-arrow-in-down',
            'title' => 'Impor TMF/Word Aman & Anti-Duplikat Aktif',
            'desc'  => 'Parser TMF tanpa eksekusi SQL, tulis gambar ditunda hingga commit, proteksi merge-cell Word, dan indeks unik entri aktif di DB.',
            'href'  => base_url('/admin/settings/tmf-migration'),
            'cta'   => 'Migrasi TMF',
        ],
        [
            'icon'  => 'bi-shield-check',
            'title' => 'Ketahanan Ujian, Penilaian & Ekspor Laporan',
            'desc'  => 'Kunci status penilaian resmi, retry aman saat finish/sync 503, debounce esai, bersihkan sisa cache lokal, dan ekspor hasil per-batch.',
            'href'  => base_url('/admin/results'),
            'cta'   => 'Hasil Ujian',
        ],
        [
            'icon'  => 'bi-broadcast-pin',
            'title' => 'Kiosk Terpadu, Device Binding & Proctor Resync',
            'desc'  => 'Ambang kiosk seragam (30/75/120/240d), pengikatan device_id di token heartbeat, pembersihan WS saat mati, resync otomatis, dan ekspire 2 jam.',
            'href'  => base_url('/admin/kiosk/live'),
            'cta'   => 'Monitoring Kiosk',
        ],
        [
            'icon'  => 'bi-person-vcard',
            'title' => 'Sandi Acak, Auto-Group & Studio Kartu A4',
            'desc'  => 'Generator sandi CSPRNG + unduh .xlsx otomatis, reset 1-klik, auto-grouping kolom GROUP, serta Studio Cetak Kartu Ujian A4.',
            'href'  => base_url('/admin/users/print-cards'),
            'cta'   => 'Cetak Kartu',
        ],
        [
            'icon'  => 'bi-clock-history',
            'title' => 'Jadwal 24 Jam, Lanjut Job F5 & 0% CDN',
            'desc'  => 'Pemilih jam 00–23 dengan petunjuk zona waktu server, pelindung form, lanjut polling job lintas F5, healthcheck cron, dan aset 100% lokal.',
            'href'  => base_url('/admin/tests'),
            'cta'   => 'Kelola Ujian',
        ],
    ];
} else {
    $wnItems = $wnIsEn ? [
        [
            'icon'  => 'bi-clock-history',
            'title' => '24-Hour Server-TZ Picker & Form Guard',
            'desc'  => 'Explicit 00-23 schedule picker with server timezone hint, live duration preview, and unsaved-changes guard on exam/question forms.',
            'href'  => base_url('/admin/tests'),
            'cta'   => 'Manage Exams',
        ],
        [
            'icon'  => 'bi-journal-check',
            'title' => 'Safe Word Import, Filter & Essay Grading',
            'desc'  => 'Fail-closed Word merged-table validation, deferred inline images, subject filters without reload, and Save & Next essay grading.',
            'href'  => base_url('/admin/questions'),
            'cta'   => 'Question Bank',
        ],
        [
            'icon'  => 'bi-shield-check',
            'title' => 'Resilient Student Autosave & Batch Results',
            'desc'  => 'Debounced essay saving, 503 finish retries without lost answers, clean exam storage on finish, and memory-safe result exports.',
            'href'  => base_url('/admin/results'),
            'cta'   => 'Exam Results',
        ],
        [
            'icon'  => 'bi-broadcast-pin',
            'title' => 'Live Proctoring Auto-Resync & Clear Kiosk Status',
            'desc'  => 'Automatic snapshot resync on WS recovery, 10s client kiosk staleness indicator, and 2-hour expiry for stale access requests.',
            'href'  => base_url('/proctor'),
            'cta'   => 'Live Proctoring',
        ],
        [
            'icon'  => 'bi-phone',
            'title' => 'Mobile-Friendly Exams & 0% External CDN',
            'desc'  => 'Font controls (A-/A/A+), responsive True/False cards, horizontal formula scrolling, student quick-start guide, and full offline LAN readiness.',
            'href'  => base_url('/admin/results'),
            'cta'   => 'Exam Results',
        ],
        [
            'icon'  => 'bi-moon-stars',
            'title' => 'Consistent Ink & Moss Dark Mode',
            'desc'  => 'Quill question editor, previews, and Live Proctoring are aligned across Light and Dark themes without rigid browser pop-ups.',
            'href'  => base_url('/proctor'),
            'cta'   => 'Live Proctoring',
        ],
    ] : [
        [
            'icon'  => 'bi-clock-history',
            'title' => 'Jadwal 24 Jam, Zona Waktu & Pelindung Form',
            'desc'  => 'Jam 00–23 dengan info zona waktu server, pratinjau durasi otomatis, dan pelindung perubahan belum disimpan di form ujian & soal.',
            'href'  => base_url('/admin/tests'),
            'cta'   => 'Kelola Ujian',
        ],
        [
            'icon'  => 'bi-journal-check',
            'title' => 'Impor Word Aman, Filter & Koreksi Esai Cepat',
            'desc'  => 'Validasi tabel merge Word lebih ketat, filter subjek/halaman tanpa reload penuh, serta tombol Simpan & Lanjut saat koreksi esai.',
            'href'  => base_url('/admin/questions'),
            'cta'   => 'Bank Soal',
        ],
        [
            'icon'  => 'bi-shield-check',
            'title' => 'Simpan Jawaban Tangguh & Ekspor Hasil Stabil',
            'desc'  => 'Simpan esai ter-debounce, retry aman saat finish 503, bersihkan cache ujian saat selesai, serta ekspor hasil lebih hemat memori.',
            'href'  => base_url('/admin/results'),
            'cta'   => 'Hasil Ujian',
        ],
        [
            'icon'  => 'bi-broadcast-pin',
            'title' => 'Proctor Live Auto-Resync & Status Kiosk Jelas',
            'desc'  => 'Sinkron ulang otomatis saat koneksi WS pulih, indikator staleness kiosk tiap 10 detik, dan permintaan akses >2 jam otomatis kedaluwarsa.',
            'href'  => base_url('/proctor'),
            'cta'   => 'Live Proctoring',
        ],
        [
            'icon'  => 'bi-phone',
            'title' => 'Ujian Mobile-Friendly & 0% CDN Eksternal',
            'desc'  => 'Kontrol ukuran huruf A-/A/A+, kartu Benar/Salah responsif, panduan ringkas siswa, dan 100% aset lokal siap ujian LAN.',
            'href'  => base_url('/admin/results'),
            'cta'   => 'Hasil Ujian',
        ],
        [
            'icon'  => 'bi-moon-stars',
            'title' => 'Harmonisasi Dark Mode & UI Ink & Moss',
            'desc'  => 'Editor soal Quill, pratinjau soal, dan Live Proctoring kini selaras di Mode Terang & Gelap tanpa pop-up browser kaku.',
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
