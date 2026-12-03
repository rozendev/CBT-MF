<?= $this->extend('layouts/student') ?>

<?= $this->section('page_title') ?><?= lang('App.dashboard_student') ?><?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       STUDENT DASHBOARD — scoped tokens
       Spacing: 4 · 8 · 12 · 16 · 24 · 32 · 48
       Radius: surface --sd-r · control = --sd-r − foot padding (konsentris) · micro 4px · pill (badge)
       Densitas: spacious (CTA 48px) — tugas jarang, sering di layar sentuh/kiosk
       ════════════════════════════════════════════════════════════ */
    .sd {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px; --s-7: 48px;
        --sd-r: calc(var(--custom-radius, 12px) + 4px);
        --sd-foot-p: 6px;
        --sd-ctl-r: max(0px, calc(var(--sd-r) - var(--sd-foot-p)));
        --sd-ink: var(--text-primary, var(--color-text, #131517));
        --sd-ink-2: var(--text-secondary, #5c626a);
        --sd-ink-3: var(--text-tertiary, #8a9099);
        --sd-line: var(--border-color, #e6e8ea);
        --sd-line-strong: var(--border-strong, #d7dade);
        --sd-soft: var(--bg-soft, #f3f4f6);
        --sd-raised: var(--bg-raised, #fafbfb);
        --sd-surface: var(--bg-surface, var(--color-surface, #fff));
        /* Sinyal semantik — merujuk ke cbt-theme.css SSOT */
        --sd-warn: var(--warn, #a16207);     --sd-warn-soft: var(--warn-soft, #fef3c7);
        --sd-ok: var(--ok, #15803d);         --sd-ok-soft: var(--ok-soft, #dcfce7);
        --sd-danger: var(--danger, #b91c1c); --sd-danger-soft: var(--danger-soft, #fee2e2);
        --sd-brand-soft: rgba(var(--color-primary-rgb), 0.10);
        --sd-accent: var(--color-primary);
        --sd-shadow: 0 0 0 1px var(--sd-line), 0 1px 2px rgba(16, 24, 40, 0.05), 0 12px 28px -20px rgba(16, 24, 40, 0.22);
        --sd-ease: cubic-bezier(0.16, 1, 0.3, 1);
        max-width: 1120px;
        margin-inline: auto;
    }
    [data-theme="dark"] .sd {
        --sd-accent: color-mix(in srgb, var(--color-primary) 48%, #ffffff);
    }
    .sd .num { font-variant-numeric: tabular-nums; }

    /* ── Notifikasi sistem (SEB / kiosk) — tanpa :has() agar aman di WebView lama ── */
    .sd-notices > .alert { margin: 0 0 var(--s-4); border-radius: var(--sd-r); box-shadow: none; }
    .sd-notices > .alert .btn { border-radius: max(0px, calc(var(--sd-r) - var(--s-4))); }

    /* ── Header sapaan: tanpa gradient dekoratif ─────────── */
    .sd-hero {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        gap: var(--s-5);
        flex-wrap: wrap;
        margin-bottom: var(--s-6);
    }
    .sd-date {
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1.3;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--sd-accent);
        margin: 0 0 var(--s-2);
    }
    .sd-hello {
        font-size: clamp(1.625rem, 1.2rem + 1.6vw, 2.25rem);
        font-weight: 700;
        line-height: 1.1;
        letter-spacing: -0.025em;
        color: var(--sd-ink);
        margin: 0;
    }
    .sd-sub {
        font-size: 0.9375rem;
        line-height: 1.55;
        color: var(--sd-ink-2);
        margin: var(--s-2) 0 0;
        max-width: 60ch;
    }

    /* Ringkasan: hairline-separated, bukan 3 kartu */
    .sd-tally {
        display: flex;
        background: var(--sd-surface);
        border-radius: var(--sd-r);
        box-shadow: var(--sd-shadow);
        overflow: clip;
    }
    .sd-tally > div { padding: var(--s-3) var(--s-5); min-width: 96px; }
    .sd-tally > div + div { border-left: 1px solid var(--sd-line); }
    .sd-tally dt {
        font-size: 0.6875rem; font-weight: 600; line-height: 1.3;
        letter-spacing: 0.06em; text-transform: uppercase; color: var(--sd-ink-3);
    }
    .sd-tally dd {
        margin: var(--s-1) 0 0;
        font-size: 1.5rem; font-weight: 700; line-height: 1.1; letter-spacing: -0.02em;
        font-variant-numeric: tabular-nums; color: var(--sd-ink);
    }
    .sd-tally .is-live dd { color: var(--sd-warn); }

    /* ── Section ─────────────────────────────────────────── */
    .sd-section + .sd-section { margin-top: var(--s-7); }
    .sd-section-head {
        display: flex; align-items: baseline; gap: var(--s-2);
        margin-bottom: var(--s-4);
    }
    .sd-section-title {
        font-size: 1.0625rem; font-weight: 700; line-height: 1.25; letter-spacing: -0.01em;
        color: var(--sd-ink); margin: 0;
    }
    .sd-section-count { font-size: 0.875rem; font-weight: 600; color: var(--sd-ink-3); font-variant-numeric: tabular-nums; }
    .sd-section-hint { font-size: 0.8125rem; color: var(--sd-ink-3); margin-left: auto; }

    /* ── Grid kartu: intrinsic + subgrid agar header/body/footer sejajar ── */
    .sd-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr));
        gap: var(--s-4);
    }
    .sd-card {
        display: flex;
        flex-direction: column;
        background: var(--sd-surface);
        border-radius: var(--sd-r);
        box-shadow: var(--sd-shadow);
        overflow: clip;
        transition: box-shadow 0.2s var(--sd-ease);
    }
    .sd-card:hover { box-shadow: 0 0 0 1px var(--sd-line-strong), 0 1px 2px rgba(16, 24, 40, 0.06), 0 16px 32px -20px rgba(16, 24, 40, 0.28); }
    @supports (grid-template-rows: subgrid) {
        .sd-card { display: grid; grid-template-rows: subgrid; grid-row: span 4; row-gap: 0; }
    }
    .sd-card.is-ongoing { box-shadow: 0 0 0 1.5px color-mix(in srgb, var(--sd-warn) 55%, transparent), 0 12px 28px -20px rgba(161, 98, 7, 0.35); }
    .sd-card.is-locked  { box-shadow: 0 0 0 1.5px color-mix(in srgb, var(--sd-danger) 45%, transparent), 0 12px 28px -20px rgba(185, 28, 28, 0.3); }

    .sd-card-top {
        display: flex; align-items: center; justify-content: space-between; gap: var(--s-3);
        padding: var(--s-5) var(--s-5) 0;
    }
    .sd-badge {
        display: inline-flex; align-items: center; gap: 6px;
        height: 24px; padding-inline: 8px 10px;
        border-radius: 9999px;
        font-size: 0.75rem; font-weight: 600; line-height: 1;
        background: var(--sd-soft); color: var(--sd-ink-2);
        white-space: nowrap;
    }
    .sd-badge::before { content: ""; width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
    .sd-badge.is-ongoing { background: var(--sd-warn-soft); color: var(--sd-warn); }
    .sd-badge.is-ongoing::before { animation: sd-pulse 1.8s ease-in-out infinite; }
    .sd-badge.is-locked  { background: var(--sd-danger-soft); color: var(--sd-danger); }
    .sd-badge.is-ready   { background: var(--sd-brand-soft); color: var(--color-primary); }
    .sd-badge.is-done    { background: var(--sd-ok-soft); color: var(--sd-ok); }
    .sd-badge.is-closed::before, .sd-badge.is-upcoming::before { background: var(--sd-ink-3); }
    @keyframes sd-pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.35; } }

    .sd-dur {
        display: inline-flex; align-items: center; gap: 6px;
        font-size: 0.8125rem; font-weight: 600; line-height: 1;
        color: var(--sd-ink-2); font-variant-numeric: tabular-nums;
    }
    .sd-dur i { font-size: 0.875rem; color: var(--sd-ink-3); }

    .sd-card-title {
        font-size: 1.125rem; font-weight: 700; line-height: 1.25; letter-spacing: -0.01em;
        color: var(--sd-ink);
        margin: 0;
        padding: var(--s-3) var(--s-5) 0;
        overflow-wrap: anywhere;
    }
    .sd-card-body { padding: var(--s-2) var(--s-5) var(--s-5); display: flex; flex-direction: column; gap: var(--s-4); }
    .sd-desc {
        font-size: 0.875rem; line-height: 1.55; color: var(--sd-ink-2); margin: 0;
        display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
    }
    .sd-desc.is-empty { color: var(--sd-ink-3); font-style: italic; }
    .sd-meta { display: grid; gap: var(--s-2); margin: 0; }
    .sd-meta-row {
        display: flex; align-items: center; gap: var(--s-2);
        font-size: 0.8125rem; line-height: 1.35; color: var(--sd-ink-2);
    }
    .sd-meta-row i { font-size: 0.875rem; line-height: 1; color: var(--sd-ink-3); flex: 0 0 auto; }
    .sd-meta-row time, .sd-meta-row .num { font-variant-numeric: tabular-nums; color: var(--sd-ink); font-weight: 600; }
    .sd-meta-row.is-urgent, .sd-meta-row.is-urgent i, .sd-meta-row.is-urgent .num { color: var(--sd-warn); }

    /* Footer: padding kecil → tombol radius konsentris dengan kartu */
    .sd-card-foot {
        align-self: end;
        padding: var(--sd-foot-p);
        border-top: 1px solid var(--sd-line);
        background: var(--sd-raised);
        display: grid;
        grid-auto-flow: column;
        grid-auto-columns: 1fr;
        gap: var(--sd-foot-p);
        margin-top: auto;
    }
    @supports (grid-template-rows: subgrid) { .sd-card-foot { margin-top: 0; } }

    .sd-btn {
        display: inline-flex; align-items: center; justify-content: center; gap: var(--s-2);
        height: 48px;
        padding-inline: 16px 20px;
        border: 1px solid transparent;
        border-radius: var(--sd-ctl-r);
        font-size: 0.9375rem; font-weight: 600; line-height: 1;
        text-decoration: none;
        white-space: nowrap;
        cursor: pointer;
        transition: background-color 0.15s var(--sd-ease), border-color 0.15s var(--sd-ease), color 0.15s var(--sd-ease), transform 0.1s var(--sd-ease);
    }
    .sd-btn:active { transform: scale(0.985); }
    .sd-btn i { font-size: 1.0625rem; line-height: 1; }
    .sd-btn .bi-play-fill { transform: translateX(1px); } /* centroid optis segitiga */
    .sd-btn.is-primary { background: var(--color-primary); color: #fff; }
    .sd-btn.is-primary:hover { background: var(--color-primary-dark); color: #fff; }
    .sd-btn.is-secondary { background: var(--sd-surface); border-color: var(--sd-line-strong); color: var(--sd-ink); }
    .sd-btn.is-secondary:hover { background: var(--sd-soft); border-color: var(--sd-ink-3); color: var(--sd-ink); }
    .sd-btn.is-ghost { background: transparent; color: var(--color-primary); }
    .sd-btn.is-ghost:hover { background: var(--sd-brand-soft); color: var(--color-primary); }
    .sd-btn:focus-visible { outline: 3px solid rgba(var(--color-primary-rgb), 0.35); outline-offset: 2px; border-radius: var(--sd-ctl-r); }

    /* Status non-aksi: bukan tombol disabled palsu */
    .sd-note {
        display: flex; align-items: center; gap: var(--s-2);
        min-height: 48px; padding: var(--s-2) var(--s-3);
        font-size: 0.8125rem; font-weight: 500; line-height: 1.35;
        color: var(--sd-ink-2);
    }
    .sd-note i { font-size: 1rem; line-height: 1; color: var(--sd-ink-3); flex: 0 0 auto; }
    .sd-note.is-locked, .sd-note.is-locked i { color: var(--sd-danger); }

    /* Empty state */
    .sd-empty {
        display: grid; justify-items: center; gap: var(--s-2);
        text-align: center;
        padding: var(--s-7) var(--s-5);
        background: var(--sd-surface);
        border-radius: var(--sd-r);
        box-shadow: var(--sd-shadow);
    }
    .sd-empty-icon {
        width: 56px; height: 56px; display: grid; place-items: center;
        border-radius: max(0px, calc(var(--sd-r) - 4px));
        background: var(--sd-soft); color: var(--sd-ink-3);
        font-size: 1.5rem; margin-bottom: var(--s-2);
    }
    .sd-empty h2 { font-size: 1.125rem; font-weight: 700; line-height: 1.25; letter-spacing: -0.01em; color: var(--sd-ink); margin: 0; }
    .sd-empty p { font-size: 0.875rem; line-height: 1.55; color: var(--sd-ink-2); margin: 0; max-width: 44ch; }

    /* ── Banner Panduan "Bagaimana Cara Mengerjakan Ujian?" (first-visit localStorage) ── */
    .sd-howto[hidden], .sd-howto-reopen[hidden] { display: none !important; }
    .sd-howto-reopen {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        margin-top: var(--s-3);
        padding: 6px 14px 6px 10px;
        border-radius: 9999px;
        border: 1px solid var(--sd-line-strong);
        background: var(--sd-surface);
        color: var(--sd-accent);
        font-size: 0.8125rem;
        font-weight: 600;
        cursor: pointer;
        transition: background-color 0.15s var(--sd-ease), border-color 0.15s var(--sd-ease);
    }
    .sd-howto-reopen:hover {
        background: var(--sd-brand-soft);
        border-color: var(--color-primary);
    }
    .sd-howto {
        --ht-p: var(--s-5);
        --ht-step-r: max(8px, calc(var(--sd-r) - 6px));
        background: var(--sd-surface);
        border-radius: var(--sd-r);
        box-shadow: var(--sd-shadow);
        border-top: 3px solid var(--color-primary);
        overflow: clip;
        margin-bottom: var(--s-6);
    }
    .sd-howto-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: var(--s-4);
        padding: var(--ht-p) var(--ht-p) 0;
    }
    .sd-howto-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 12px 4px 10px;
        border-radius: 9999px;
        background: var(--sd-brand-soft);
        color: var(--color-primary);
        font-size: 0.72rem;
        font-weight: 700;
        letter-spacing: 0.05em;
        text-transform: uppercase;
    }
    .sd-howto-title {
        font-size: 1.25rem;
        font-weight: 700;
        line-height: 1.2;
        letter-spacing: -0.02em;
        color: var(--sd-ink);
        margin: var(--s-2) 0 0;
    }
    .sd-howto-sub {
        font-size: 0.875rem;
        line-height: 1.5;
        color: var(--sd-ink-2);
        margin: var(--s-1) 0 0;
        max-width: 60ch;
    }
    .sd-howto-close {
        flex: 0 0 auto;
        width: 36px;
        height: 36px;
        display: inline-grid;
        place-items: center;
        border-radius: var(--sd-ctl-r);
        border: 1px solid var(--sd-line);
        background: transparent;
        color: var(--sd-ink-2);
        cursor: pointer;
        transition: background-color 0.15s var(--sd-ease), color 0.15s var(--sd-ease);
    }
    .sd-howto-close:hover { background: var(--sd-soft); color: var(--sd-ink); }
    .sd-howto-grid {
        list-style: none;
        margin: 0;
        padding: var(--s-4) var(--ht-p);
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: var(--s-3);
    }
    @media (max-width: 991.98px) {
        .sd-howto-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    .sd-howto-step {
        padding: var(--s-4);
        border-radius: var(--ht-step-r);
        border: 1px solid var(--sd-line);
        background: var(--sd-raised);
        display: flex;
        flex-direction: column;
        gap: var(--s-2);
    }
    .sd-howto-step-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-2);
    }
    .sd-howto-num {
        font-size: 0.75rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        color: var(--color-primary);
        background: var(--sd-brand-soft);
        padding: 3px 8px;
        border-radius: 6px;
    }
    .sd-howto-icon {
        color: var(--sd-ink-3);
        font-size: 1.05rem;
        line-height: 1;
    }
    .sd-howto-step-title {
        font-size: 0.9375rem;
        font-weight: 700;
        line-height: 1.3;
        color: var(--sd-ink);
        margin: 0;
    }
    .sd-howto-step-desc {
        font-size: 0.8125rem;
        line-height: 1.5;
        color: var(--sd-ink-2);
        margin: 0;
    }
    .sd-howto-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--s-3) var(--ht-p);
        border-top: 1px solid var(--sd-line);
        background: var(--sd-raised);
    }
    .sd-howto-note {
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        font-size: 0.8125rem;
        color: var(--sd-ink-3);
    }
    .sd-howto-ack { height: 42px; font-size: 0.875rem; padding-inline: 16px 20px; }

    @media (max-width: 575.98px) {
        .sd-howto { --ht-p: var(--s-4); margin-bottom: var(--s-5); }
        .sd-howto-grid { grid-template-columns: minmax(0, 1fr); }
        .sd-howto-ack { width: 100%; }
        .sd-hero { margin-bottom: var(--s-5); }
        .sd-tally {
            width: 100%;
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .sd-tally > div { min-width: 0; padding: var(--s-3) var(--s-4); }
        .sd-tally > div + div { border-left: 0; }
        .sd-tally > div:nth-child(even) { border-left: 1px solid var(--sd-line); }
        .sd-tally > div:nth-child(n+3) { border-top: 1px solid var(--sd-line); }
        .sd-card-top, .sd-card-title, .sd-card-body { padding-inline: var(--s-4); }
        .sd-card-top { padding-top: var(--s-4); }
        .sd-section-hint { display: none; }
    }
    @media (prefers-reduced-motion: reduce) {
        .sd-badge.is-ongoing::before { animation: none; }
        .sd-btn, .sd-card { transition: none; }
        .sd-btn:active { transform: none; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="sd">

<div class="sd-notices">
<?php if (session()->has('error')): ?>
    <div class="alert alert-danger">
        <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= esc(session('error')) ?>
    </div>
<?php endif; ?>

<?php
    $sebOfferSsr = \App\Libraries\SebService::shouldOfferLaunch(service('request'));
    $sebCanShowBanner = $sebOfferSsr || (\App\Libraries\SebService::isEnabled() && !\App\Libraries\SebService::isSebRequest(service('request')));
?>
<?php if ($sebCanShowBanner): ?>
    <div id="sebLaunchBanner" data-ipados-check="<?= $sebOfferSsr ? '0' : '1' ?>" class="<?= $sebOfferSsr ? '' : 'd-none ' ?>alert alert-primary border-primary-subtle p-3">
        <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
            <div>
                <h6 class="fw-bold mb-1"><i class="bi bi-shield-lock-fill me-1"></i> Gunakan Safe Exam Browser (SEB) untuk iPhone/iPad</h6>
                <p class="small mb-0 text-dark">
                    Untuk mengerjakan ujian yang mewajibkan aplikasi, buka konfigurasi sekolah langsung di aplikasi <strong>Safe Exam Browser</strong> (tersedia di App Store). Jika membuka SEB langsung dan diminta <em>Institution URL</em>, cukup ketik <code class="user-select-all"><?= esc(\App\Libraries\SebService::institutionUrl()) ?></code>.
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                <a href="<?= esc(\App\Libraries\SebService::launchUrl()) ?>" class="btn btn-primary fw-bold px-4">
                    <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i> Buka di Safe Exam Browser
                </a>
                <a href="<?= esc(\App\Libraries\SebService::configUrl()) ?>" class="btn btn-outline-primary fw-semibold px-3">
                    <i class="bi bi-download me-1" aria-hidden="true"></i> Unduh .seb
                </a>
            </div>
        </div>
    </div>
    <?php if (!$sebOfferSsr): ?>
    <script>
    (function () {
        var el = document.getElementById('sebLaunchBanner');
        if (!el) return;
        var ua = navigator.userAgent || '';
        var isIpadDesktop = /Macintosh/i.test(ua) && Number(navigator.maxTouchPoints || 0) > 1;
        var inLockedApp = !!(window.CommsBridge || window.SafeExamBrowser || /\bSEB\//i.test(ua));
        if (isIpadDesktop && !inLockedApp) {
            el.classList.remove('d-none');
        }
    })();
    </script>
    <?php endif; ?>
<?php elseif (\App\Libraries\SebService::isEnabled() && \App\Libraries\SebService::isSebRequest(service('request')) && !\App\Libraries\SebService::hasPendingAttempts((int) session('user_id'))): ?>
    <div class="alert alert-success border-success-subtle p-3 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2">
        <div class="small fw-medium text-dark">
            <i class="bi bi-check-circle-fill text-success me-1"></i> Tidak ada sesi ujian aktif. Anda dapat keluar dari Safe Exam Browser dengan aman.
        </div>
        <a href="<?= esc(\App\Libraries\SebService::quitUrl(\App\Libraries\SebService::getOrCreateQuitToken())) ?>" class="btn btn-outline-danger btn-sm fw-bold px-3 flex-shrink-0">
            <i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i> Keluar dari SEB
        </a>
    </div>
<?php endif; ?>

<?php if (\App\Libraries\SebService::isEnabled() && \App\Libraries\SebService::isSebRequest(service('request')) && !\App\Libraries\SebService::isVerifiedRequest(service('request'), (int) session('user_id'))): ?>
    <div id="sebDashVerifyBanner" class="alert alert-warning border-warning-subtle p-3 d-none">
        <div class="small fw-medium text-dark" id="sebDashVerifyMsg"></div>
    </div>
    <script>
    (function () {
        var verifyUrl = '<?= base_url('api/seb/verify') ?>';
        var csrfName = '<?= esc(csrf_token()) ?>';
        var csrfToken = '<?= esc(csrf_hash()) ?>';
        var banner = document.getElementById('sebDashVerifyBanner');
        var msgEl = document.getElementById('sebDashVerifyMsg');

        function updateCsrfInputs(tok) {
            if (!tok) return;
            csrfToken = tok;
            var els = document.querySelectorAll('input[name="' + csrfName + '"]');
            for (var i = 0; i < els.length; i++) els[i].value = tok;
        }

        function sendVerify(attempt) {
            var seb = window.SafeExamBrowser;
            if (!seb || !seb.security) {
                if (attempt < 5) setTimeout(function () { sendVerify(attempt + 1); }, 350);
                return;
            }
            var submitted = false;
            function submitHash() {
                if (submitted) return;
                var hash = (seb.security && seb.security.configKey) ? String(seb.security.configKey).trim() : '';
                if (!hash) return;
                submitted = true;
                var body = new URLSearchParams();
                body.set('url', window.location.href.split('#')[0]);
                body.set('config_key_hash', hash);
                if (csrfName && csrfToken) body.set(csrfName, csrfToken);
                fetch(verifyUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-SafeExamBrowser-ConfigKeyHash': hash,
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: body.toString()
                }).then(function (r) {
                    return r.json().catch(function () { return null; }).then(function (j) { return { ok: r.ok, j: j }; });
                }).then(function (res) {
                    if (res && res.j && res.j.csrf_token) updateCsrfInputs(res.j.csrf_token);
                    if (res && !res.ok && res.j && res.j.message && banner && msgEl) {
                        msgEl.textContent = res.j.message;
                        banner.classList.remove('d-none');
                    }
                }).catch(function () {});
            }

            if (typeof seb.security.updateKeys === 'function') {
                // Named global function wajib untuk SEB iOS/macOS WKWebView
                window.__cbtSebDashKeysReady = function __cbtSebDashKeysReady() {
                    submitHash();
                };
                try {
                    seb.security.updateKeys(window.__cbtSebDashKeysReady);
                } catch (e) {}
                setTimeout(submitHash, 1200);
            } else {
                submitHash();
            }
        }

        if (document.readyState === 'complete') {
            sendVerify(0);
        } else {
            window.addEventListener('load', function () { sendVerify(0); });
        }
    })();
    </script>
<?php endif; ?>

<?php if (!\App\Libraries\SebService::hasPendingAttempts((int) session('user_id'))): ?>
    <div id="webKioskDashExitWrap" class="d-none alert alert-light border p-3">
        <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2">
            <div class="small fw-medium text-dark">
                <i class="bi bi-door-open-fill text-danger me-1"></i> Tidak ada ujian aktif. Anda dapat keluar dari Aplikasi Kiosk sekarang.
                <div id="webKioskDashExitErr" class="text-danger small mt-1 d-none"></div>
            </div>
            <button type="button" id="btnWebKioskDashExit" class="btn btn-outline-danger btn-sm fw-bold px-3 flex-shrink-0">
                <i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i> Keluar dari Aplikasi Kiosk
            </button>
        </div>
    </div>
    <script>
    (function () {
        var wrap = document.getElementById('webKioskDashExitWrap');
        var btn = document.getElementById('btnWebKioskDashExit');
        var err = document.getElementById('webKioskDashExitErr');
        if (!wrap || !btn || !window.CommsBridge || typeof window.CommsBridge.requestExit !== 'function') return;
        wrap.classList.remove('d-none');
        var usedFinishedExit = false;
        var fallbackTried = false;
        function clearStaleFinishedState() {
            try {
                if (window.CBTKioskClearExamState) window.CBTKioskClearExamState();
                else if (window.sessionStorage) {
                    sessionStorage.removeItem('cbt_kiosk_exam_finished');
                    sessionStorage.removeItem('cbt_kiosk_ws_token');
                }
            } catch (e) {}
            usedFinishedExit = false;
        }
        function requestLoginExitToken() {
            var devId = '';
            try {
                if (typeof window.CommsBridge.getDeviceId === 'function') devId = window.CommsBridge.getDeviceId() || '';
            } catch (e) {}
            btn.disabled = true;
            btn.textContent = 'Memeriksa…';
            if (err) err.classList.add('d-none');
            fetch('<?= base_url('api/kiosk/login-exit-token') ?>', {
                method: 'POST',
                credentials: 'include',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'kiosk-bundle'
                },
                body: 'device_id=' + encodeURIComponent(devId)
            }).then(function (r) {
                return r.json().catch(function () { return null; }).then(function (j) { return { ok: r.ok, j: j }; });
            }).then(function (res) {
                if (res && res.ok && res.j && res.j.status === 'ok' && res.j.token) {
                    btn.textContent = 'Melepas kunci…';
                    window.CommsBridge.requestExit(res.j.token);
                } else {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="bi bi-box-arrow-right me-1"></i> Keluar dari Aplikasi Kiosk';
                    if (err) {
                        err.textContent = (res && res.j && res.j.message) ? res.j.message : 'Kunci kiosk belum bisa dilepas.';
                        err.classList.remove('d-none');
                    }
                }
            }).catch(function () {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-box-arrow-right me-1"></i> Keluar dari Aplikasi Kiosk';
                if (err) {
                    err.textContent = 'Gagal terhubung ke server.';
                    err.classList.remove('d-none');
                }
            });
        }
        window.addEventListener('exit_denied', function () {
            if (usedFinishedExit && !fallbackTried) {
                fallbackTried = true;
                clearStaleFinishedState();
                requestLoginExitToken();
                return;
            }
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-box-arrow-right me-1"></i> Keluar dari Aplikasi Kiosk';
            if (err) {
                err.textContent = 'Kunci kiosk belum bisa dilepas. Hubungi pengawas.';
                err.classList.remove('d-none');
            }
        });
        btn.addEventListener('click', async function () {
            if (window.CBTKioskHasFinishedExam && window.CBTKioskHasFinishedExam() && window.CBTKioskRequestExit) {
                if (window.CBTKioskRequestExit()) {
                    usedFinishedExit = true;
                    btn.disabled = true;
                    btn.textContent = 'Melepas kunci…';
                }
                return;
            }
            if (typeof Swal !== 'undefined') {
                const res = await Swal.fire({
                    title: 'Keluar dari Aplikasi Kiosk?',
                    text: 'Pastikan Anda tidak sedang memiliki sesi ujian aktif.',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Keluar',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#0e8a6b'
                });
                if (!res.isConfirmed) return;
            }
            requestLoginExitToken();
        });
    })();
    </script>
<?php endif; ?>
</div>

<?php
/* ── Klasifikasi status ujian (urutan prioritas identik dengan logika lama) ── */
$nowTs   = time();
$locale  = (string) (session('lang') ?: (config('App')->defaultLocale ?? 'id'));
$tz      = date_default_timezone_get();
$fmtDate = static function (int $ts, string $pattern, string $fallback) use ($locale, $tz): string {
    if (class_exists(\IntlDateFormatter::class)) {
        $f = new \IntlDateFormatter($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $tz, null, $pattern);
        $out = $f->format($ts);
        if ($out !== false) {
            return $out;
        }
    }
    return date($fallback, $ts);
};
$fmtWindow = static function (?int $b, ?int $e) use ($fmtDate): string {
    if ($b && $e) {
        return date('Y-m-d', $b) === date('Y-m-d', $e)
            ? $fmtDate($b, 'EEE, d MMM', 'D, d M') . ' · ' . date('H:i', $b) . '–' . date('H:i', $e)
            : $fmtDate($b, 'd MMM', 'd M') . ' ' . date('H:i', $b) . ' – ' . $fmtDate($e, 'd MMM', 'd M') . ' ' . date('H:i', $e);
    }
    if ($b) {
        return $fmtDate($b, 'EEE, d MMM', 'D, d M') . ' · ' . date('H:i', $b);
    }
    return lang('App.now') . ' – ' . $fmtDate((int) $e, 'EEE, d MMM', 'D, d M') . ' · ' . date('H:i', (int) $e);
};

$groups = ['ongoing' => [], 'ready' => [], 'upcoming' => [], 'history' => []];
foreach (($availableTests ?? []) as $test) {
    $beginTs = $test->begin_time ? strtotime($test->begin_time) : null;
    $endTs   = $test->end_time ? strtotime($test->end_time) : null;
    $isExpired  = $endTs !== null && $nowTs > $endTs;
    $isUpcoming = $beginTs !== null && $nowTs < $beginTs;
    $attemptEnum = \App\Libraries\AttemptStatus::fromRaw($test->attempt_status ?? null);

    if ($attemptEnum === \App\Libraries\AttemptStatus::COMPLETED) {
        $state = 'done';
    } elseif ($attemptEnum !== null && $attemptEnum->blocksResumption()) {
        $state = 'locked';
    } elseif ($isExpired) {
        $state = 'closed';
    } elseif ($isUpcoming) {
        $state = 'upcoming';
    } elseif ($attemptEnum !== null && $attemptEnum->canAcceptWork()) {
        $state = 'ongoing';
    } else {
        $state = 'ready';
    }

    $desc = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) ($test->description ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

    $item = [
        'test'      => $test,
        'state'     => $state,
        'beginTs'   => $beginTs,
        'endTs'     => $endTs,
        'isExpired' => $isExpired,
        'desc'      => $desc,
    ];
    $bucket = match ($state) {
        'ongoing', 'locked' => 'ongoing',
        'ready'             => 'ready',
        'upcoming'          => 'upcoming',
        default             => 'history',
    };
    $groups[$bucket][] = $item;
}
// Urutan dalam grup: yang paling mendesak dulu
$byEnd   = static fn ($a, $b) => ($a['endTs'] ?? PHP_INT_MAX) <=> ($b['endTs'] ?? PHP_INT_MAX);
usort($groups['ongoing'], static fn ($a, $b) => [$a['state'] === 'locked', $a['endTs'] ?? PHP_INT_MAX] <=> [$b['state'] === 'locked', $b['endTs'] ?? PHP_INT_MAX]);
usort($groups['ready'], $byEnd);
usort($groups['upcoming'], static fn ($a, $b) => ($a['beginTs'] ?? 0) <=> ($b['beginTs'] ?? 0));
usort($groups['history'], static fn ($a, $b) => [$a['state'] !== 'done', -($a['endTs'] ?? 0)] <=> [$b['state'] !== 'done', -($b['endTs'] ?? 0)]);

$hasContinue = (bool) array_filter($groups['ongoing'], static fn ($i) => $i['state'] === 'ongoing');
$doneCount   = count(array_filter($groups['history'], static fn ($i) => $i['state'] === 'done'));
$totalTests  = count($availableTests ?? []);

$sections = [
    'ongoing'  => ['title' => lang('App.sd_section_ongoing'),  'hint' => ''],
    'ready'    => ['title' => lang('App.sd_section_ready'),    'hint' => $hasContinue ? lang('App.sd_finish_first') : ''],
    'upcoming' => ['title' => lang('App.sd_section_upcoming'), 'hint' => ''],
    'history'  => ['title' => lang('App.sd_section_history'),  'hint' => ''],
];
$badgeLabel = [
    'ongoing'  => lang('App.sd_status_ongoing'),
    'locked'   => lang('App.sd_status_locked'),
    'ready'    => lang('App.sd_status_ready'),
    'upcoming' => lang('App.sd_status_upcoming'),
    'done'     => lang('App.sd_status_done'),
    'closed'   => lang('App.sd_status_closed'),
];
$urgentWindow = 30 * 60;
$primaryAssigned = false;
?>

<header class="sd-hero">
    <div>
        <p class="sd-date"><?= esc($fmtDate($nowTs, 'EEEE, d MMMM y', 'l, d F Y')) ?></p>
        <h1 class="sd-hello"><?= lang('App.hello') ?>, <?= esc(session('firstname')) ?></h1>
        <p class="sd-sub"><?= lang('App.greeting_subtitle') ?></p>
        <button type="button" id="btnOpenStudentHowTo" class="sd-howto-reopen" hidden>
            <i class="bi bi-compass" aria-hidden="true"></i>
            <span><?= esc(lang('App.howto_reopen')) ?></span>
        </button>
    </div>
    <?php if ($totalTests > 0): ?>
    <dl class="sd-tally" aria-label="<?= esc(lang('App.sd_summary'), 'attr') ?>">
        <?php if ($groups['ongoing']): ?>
        <div class="is-live"><dt><?= lang('App.sd_status_ongoing') ?></dt><dd><?= count($groups['ongoing']) ?></dd></div>
        <?php endif; ?>
        <div><dt><?= lang('App.sd_stat_ready') ?></dt><dd><?= count($groups['ready']) ?></dd></div>
        <div><dt><?= lang('App.sd_section_upcoming') ?></dt><dd><?= count($groups['upcoming']) ?></dd></div>
        <div><dt><?= lang('App.sd_status_done') ?></dt><dd><?= $doneCount ?></dd></div>
    </dl>
    <?php endif; ?>
</header>

<?= $this->include('student/_howto_banner') ?>

<?php if ($totalTests === 0): ?>
    <div class="sd-empty">
        <div class="sd-empty-icon" aria-hidden="true"><i class="bi bi-calendar-x"></i></div>
        <h2><?= lang('App.no_active_exam') ?></h2>
        <p><?= lang('App.no_active_exam_desc') ?></p>
    </div>
<?php else: ?>
    <?php foreach ($sections as $key => $meta): ?>
        <?php if (empty($groups[$key])) continue; ?>
        <section class="sd-section" aria-labelledby="sd-sec-<?= $key ?>">
            <div class="sd-section-head">
                <h2 class="sd-section-title" id="sd-sec-<?= $key ?>"><?= esc($meta['title']) ?></h2>
                <span class="sd-section-count"><?= count($groups[$key]) ?></span>
                <?php if ($meta['hint'] !== ''): ?><span class="sd-section-hint"><?= esc($meta['hint']) ?></span><?php endif; ?>
            </div>

            <div class="sd-grid">
            <?php foreach ($groups[$key] as $item):
                $test  = $item['test'];
                $state = $item['state'];
                $toStart = $item['beginTs'] ? $item['beginTs'] - $nowTs : null;
                $toEnd   = $item['endTs'] ? $item['endTs'] - $nowTs : null;
                $showEnding = in_array($state, ['ongoing', 'ready'], true) && $toEnd !== null && $toEnd > 0 && $toEnd <= 6 * 3600;
            ?>
                <article class="sd-card is-<?= $state ?>">
                    <div class="sd-card-top">
                        <span class="sd-badge is-<?= $state ?>"><?= esc($badgeLabel[$state]) ?></span>
                        <?php if ((int) $test->duration_minutes > 0): ?>
                            <span class="sd-dur"><i class="bi bi-hourglass-split" aria-hidden="true"></i><?= (int) $test->duration_minutes ?> <?= lang('App.minutes_abbr') ?></span>
                        <?php endif; ?>
                    </div>

                    <h3 class="sd-card-title"><?= esc($test->name) ?></h3>

                    <div class="sd-card-body">
                        <p class="sd-desc<?= $item['desc'] === '' ? ' is-empty' : '' ?>"><?= esc($item['desc'] !== '' ? $item['desc'] : lang('App.no_description')) ?></p>
                        <div class="sd-meta">
                            <div class="sd-meta-row">
                                <i class="bi bi-calendar2-event" aria-hidden="true"></i>
                                <?php if ($item['beginTs'] || $item['endTs']): ?>
                                    <time class="num"<?= $item['beginTs'] ? ' datetime="' . esc(date('c', $item['beginTs']), 'attr') . '"' : '' ?>><?= esc($fmtWindow($item['beginTs'], $item['endTs'])) ?></time>
                                <?php else: ?>
                                    <span><?= lang('App.available_anytime') ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if ($state === 'upcoming' && $toStart !== null): ?>
                                <div class="sd-meta-row">
                                    <i class="bi bi-alarm" aria-hidden="true"></i>
                                    <span><?= lang('App.sd_starts_in') ?> <span class="num" data-countdown="<?= (int) $toStart ?>" data-mode="start"></span></span>
                                </div>
                            <?php elseif ($showEnding): ?>
                                <div class="sd-meta-row<?= $toEnd <= $urgentWindow ? ' is-urgent' : '' ?>" data-urgent-at="<?= $urgentWindow ?>">
                                    <i class="bi bi-stopwatch" aria-hidden="true"></i>
                                    <span><?= lang('App.sd_ends_in') ?> <span class="num" data-countdown="<?= (int) $toEnd ?>" data-mode="end"></span></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="sd-card-foot">
                    <?php if ($state === 'done'):
                        $canShowScore   = !empty($test->can_show_score);
                        $canAllowReview = !empty($test->can_allow_review);
                        $isRepeatable   = !empty($test->is_repeatable) && !$item['isExpired'];
                    ?>
                        <?php if ($canShowScore): ?>
                            <a href="<?= base_url('/student/results/view/' . $test->id) ?>" class="sd-btn is-secondary">
                                <i class="bi bi-award" aria-hidden="true"></i> <?= lang('App.view_score') ?>
                            </a>
                        <?php elseif ($canAllowReview): ?>
                            <a href="<?= base_url('/student/results/view/' . $test->id) ?>" class="sd-btn is-secondary">
                                <i class="bi bi-journal-check" aria-hidden="true"></i> <?= lang('App.review_questions') ?>
                            </a>
                        <?php endif; ?>
                        <?php if ($isRepeatable): ?>
                            <a href="<?= base_url('/student/exam/prepare/' . $test->id) ?>" class="sd-btn is-ghost">
                                <i class="bi bi-arrow-repeat" aria-hidden="true"></i> <?= lang('App.retry_exam') ?>
                            </a>
                        <?php endif; ?>
                        <?php if (!$canShowScore && !$canAllowReview && !$isRepeatable): ?>
                            <div class="sd-note"><i class="bi bi-check2-circle" aria-hidden="true"></i> <?= lang('App.sd_done_note') ?></div>
                        <?php endif; ?>
                    <?php elseif ($state === 'locked'): ?>
                        <div class="sd-note is-locked"><i class="bi bi-shield-lock" aria-hidden="true"></i> <?= lang('App.sd_locked_note') ?></div>
                    <?php elseif ($state === 'closed'): ?>
                        <div class="sd-note"><i class="bi bi-lock" aria-hidden="true"></i> <?= lang('App.locked_time_up') ?></div>
                    <?php elseif ($state === 'upcoming'): ?>
                        <div class="sd-note" data-ready-slot><i class="bi bi-clock" aria-hidden="true"></i> <?= lang('App.not_started_yet') ?></div>
                    <?php elseif ($state === 'ongoing'):
                        $btnTier = !$primaryAssigned ? 'is-primary' : 'is-secondary';
                        $primaryAssigned = true;
                    ?>
                        <a href="<?= base_url('/student/exam/take/' . $test->id) ?>" class="sd-btn <?= $btnTier ?>">
                            <i class="bi bi-play-fill" aria-hidden="true"></i> <?= lang('App.continue_exam') ?>
                        </a>
                    <?php else:
                        $btnTier = !$primaryAssigned ? 'is-primary' : 'is-secondary';
                        $primaryAssigned = true;
                    ?>
                        <a href="<?= base_url('/student/exam/prepare/' . $test->id) ?>" class="sd-btn <?= $btnTier ?>">
                            <i class="bi bi-play-fill" aria-hidden="true"></i> <?= lang('App.start_exam') ?>
                        </a>
                    <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
<?php endif; ?>

</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
    'use strict';
    var nodes = document.querySelectorAll('[data-countdown]');
    if (!nodes.length) return;
    // Hitung mundur dari selisih yang dihitung server → kebal terhadap jam perangkat yang salah
    var t0 = (window.performance && performance.now) ? performance.now() : Date.now();
    var DAY = <?= json_encode(lang('App.sd_days')) ?>;
    var READY = <?= json_encode(lang('App.sd_reload_ready')) ?>;
    var pad = function (n) { return n < 10 ? '0' + n : String(n); };
    function fmt(s) {
        if (s >= 86400) {
            var d = Math.floor(s / 86400);
            return d + ' ' + DAY + ' ' + pad(Math.floor((s % 86400) / 3600)) + ':' + pad(Math.floor((s % 3600) / 60));
        }
        return pad(Math.floor(s / 3600)) + ':' + pad(Math.floor((s % 3600) / 60)) + ':' + pad(s % 60);
    }
    function tick() {
        var now = (window.performance && performance.now) ? performance.now() : Date.now();
        var elapsed = Math.floor((now - t0) / 1000);
        var alive = 0;
        nodes.forEach(function (el) {
            if (el.dataset.done) return;
            var left = Math.max(0, parseInt(el.dataset.countdown, 10) - elapsed);
            el.textContent = fmt(left);
            var row = el.closest('[data-urgent-at]');
            if (row) row.classList.toggle('is-urgent', left <= parseInt(row.dataset.urgentAt, 10));
            if (left > 0) { alive++; return; }
            el.dataset.done = '1';
            if (el.dataset.mode === 'start') {
                var slot = el.closest('.sd-card').querySelector('[data-ready-slot]');
                if (slot) {
                    var a = document.createElement('a');
                    a.href = window.location.href.split('#')[0];
                    a.className = 'sd-btn is-secondary';
                    a.innerHTML = '<i class="bi bi-arrow-clockwise" aria-hidden="true"></i> ';
                    a.appendChild(document.createTextNode(READY));
                    slot.replaceWith(a);
                }
            }
        });
        if (alive) setTimeout(tick, 1000 - (Math.floor(now - t0) % 1000));
    }
    tick();
})();
</script>
<?= $this->endSection() ?>
