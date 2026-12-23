<?php
/**
 * Banner Panduan "Bagaimana Cara Mengerjakan Ujian?" untuk Siswa.
 * Selaras dengan peningkatan UX mobile & navigasi ujian v2.0.0 (what-improve.md).
 * Tampil otomatis pada kunjungan pertama per versi & per akun (localStorage).
 */
$htVersion    = (string) \App\Libraries\FrontendConfig::value('app_version', '2.0.0');
$htUserId     = (int) (session('user_id') ?? 0);
$htStorageKey = 'cbt_student_howto_dismissed_v' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $htVersion) . '_u' . $htUserId;

$htSteps = [
    [
        'num'   => '01',
        'icon'  => 'bi-play-circle',
        'title' => lang('App.howto_step1_title'),
        'desc'  => lang('App.howto_step1_desc'),
    ],
    [
        'num'   => '02',
        'icon'  => 'bi-grid-3x3-gap',
        'title' => lang('App.howto_step2_title'),
        'desc'  => lang('App.howto_step2_desc'),
    ],
    [
        'num'   => '03',
        'icon'  => 'bi-fonts',
        'title' => lang('App.howto_step3_title'),
        'desc'  => lang('App.howto_step3_desc'),
    ],
    [
        'num'   => '04',
        'icon'  => 'bi-check2-circle',
        'title' => lang('App.howto_step4_title'),
        'desc'  => lang('App.howto_step4_desc'),
    ],
];
?>
<section id="studentHowToBanner"
         class="sd-howto"
         role="region"
         aria-labelledby="studentHowToTitle"
         data-storage-key="<?= esc($htStorageKey, 'attr') ?>"
         hidden>
    <div class="sd-howto-head">
        <div>
            <span class="sd-howto-pill">
                <i class="bi bi-compass" aria-hidden="true"></i>
                <span><?= esc(lang('App.howto_eyebrow')) ?></span>
            </span>
            <h2 class="sd-howto-title" id="studentHowToTitle"><?= esc(lang('App.howto_title')) ?></h2>
            <p class="sd-howto-sub"><?= esc(lang('App.howto_subtitle')) ?></p>
        </div>
        <button type="button"
                class="sd-howto-close"
                data-howto-dismiss
                aria-label="<?= esc(lang('App.howto_close_aria'), 'attr') ?>"
                title="<?= esc(lang('App.howto_close_aria'), 'attr') ?>">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    </div>

    <ol class="sd-howto-grid">
        <?php foreach ($htSteps as $step): ?>
        <li class="sd-howto-step">
            <div class="sd-howto-step-top">
                <span class="sd-howto-num num"><?= esc($step['num']) ?></span>
                <span class="sd-howto-icon" aria-hidden="true"><i class="bi <?= esc($step['icon'], 'attr') ?>"></i></span>
            </div>
            <h3 class="sd-howto-step-title"><?= esc($step['title']) ?></h3>
            <p class="sd-howto-step-desc"><?= esc($step['desc']) ?></p>
        </li>
        <?php endforeach; ?>
    </ol>

    <div class="sd-howto-foot">
        <span class="sd-howto-note">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <span><?= esc(lang('App.howto_once_note')) ?></span>
        </span>
        <button type="button" class="sd-btn is-primary sd-howto-ack" data-howto-dismiss>
            <i class="bi bi-check2" aria-hidden="true"></i>
            <span><?= esc(lang('App.howto_dismiss')) ?></span>
        </button>
    </div>
</section>
<script>
(function () {
    var banner = document.getElementById('studentHowToBanner');
    if (!banner) return;
    var key = banner.getAttribute('data-storage-key') || 'cbt_student_howto_dismissed_v2.0.0';
    var reopenBtn = document.getElementById('btnOpenStudentHowTo');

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

    banner.querySelectorAll('[data-howto-dismiss]').forEach(function (btn) {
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
