<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Integrasi EXAMBRO<?= $this->endSection() ?>

<?php
if (!function_exists('kioskSettingVal')) {
    function kioskSettingVal(array $settings, string $key, string $default = ''): string {
        return isset($settings[$key]) ? (string)$settings[$key]['value'] : $default;
    }
}
if (!function_exists('kioskSettingChecked')) {
    function kioskSettingChecked(array $settings, string $key, bool $default = true): bool {
        if (!isset($settings[$key])) return $default;
        $val = (string)$settings[$key]['value'];
        return $val === '1' || strtolower($val) === 'true';
    }
}
?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       KIOSK CONFIG — scoped tokens
       Spacing: 4 · 8 · 12 · 16 · 24 · 32
       Concentric radii: surface --kc-r (20px) -> padding 12px -> inner 8px
       ════════════════════════════════════════════════════════════ */
    .kiosk-cfg {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --kc-r: var(--radius-lg, 20px);
        --kc-p: var(--s-3);
        --kc-ctl-r: max(0px, calc(var(--kc-r) - var(--kc-p)));
        --kc-micro: 4px;
        --kc-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
        max-width: 100%;
        min-width: 0;
    }
    [data-theme="dark"] .kiosk-cfg {
        --kc-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .kiosk-cfg .kc-grid {
        display: grid;
        grid-template-columns: minmax(0, 8fr) minmax(min(100%, 290px), 4fr);
        gap: var(--s-5);
        align-items: start;
    }
    @media (max-width: 991.98px) {
        .kiosk-cfg .kc-grid { grid-template-columns: minmax(0, 1fr); }
    }
    .kiosk-cfg .kc-main {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: var(--s-5);
        min-width: 0;
    }
    .kiosk-cfg .kc-inspector {
        position: sticky;
        top: 84px;
        min-width: 0;
        display: grid;
        gap: var(--s-4);
    }
    @media (max-width: 991.98px) {
        .kiosk-cfg { padding-bottom: 112px; }
        .kiosk-cfg .kc-inspector { position: static; }
        .kiosk-cfg .kc-inspector .kc-surface { overflow: visible; }
        .kiosk-cfg .kc-submit-wrap {
            position: fixed;
            left: 12px;
            right: 12px;
            bottom: calc(12px + env(safe-area-inset-bottom, 0px));
            z-index: 1040;
            padding: 10px 12px;
            border-radius: 14px;
            background: var(--bg-surface);
            border: 1px solid var(--border-color);
            box-shadow: 0 10px 28px -12px rgba(15, 23, 42, 0.35);
        }
        [data-theme="dark"] .kiosk-cfg .kc-submit-wrap {
            background: var(--bg-raised);
            box-shadow: 0 12px 32px -10px rgba(0, 0, 0, 0.72);
        }
        .kiosk-cfg .kc-submit-btn { min-height: 44px; }
    }

    .kiosk-cfg .kc-surface {
        background: var(--bg-surface);
        border-radius: var(--kc-r);
        box-shadow: var(--kc-shadow);
        overflow: clip;
        min-width: 0;
        max-width: 100%;
    }
    [data-theme="dark"] .kiosk-cfg .kc-surface { background: var(--bg-raised); }

    .kiosk-cfg .kc-head {
        display: flex;
        align-items: center;
        gap: var(--s-3);
        padding: var(--s-4) var(--s-5);
        border-bottom: 1px solid var(--border-color);
        background: var(--bg-raised);
    }
    [data-theme="dark"] .kiosk-cfg .kc-head { background: var(--bg-soft); }

    .kiosk-cfg .kc-head-icon {
        width: 36px;
        height: 36px;
        flex: 0 0 auto;
        border-radius: var(--kc-ctl-r);
        display: inline-grid;
        place-items: center;
        font-size: 1rem;
        line-height: 1;
        background: var(--bg-soft);
        color: var(--text-secondary);
        border: 1px solid var(--border-color);
    }
    .kiosk-cfg .kc-head-icon.is-danger {
        background: var(--danger-soft);
        color: var(--danger);
        border-color: color-mix(in srgb, var(--danger) 25%, transparent);
    }
    .kiosk-cfg .kc-head-icon.is-brand {
        background: var(--brand-soft);
        color: var(--brand-color);
        border-color: color-mix(in srgb, var(--brand-color) 25%, transparent);
    }

    .kiosk-cfg .kc-head-title {
        margin: 0;
        font-size: 0.9375rem;
        font-weight: 700;
        line-height: 1.25;
        letter-spacing: -0.01em;
        color: var(--text-primary);
        text-wrap: balance;
    }
    .kiosk-cfg .kc-head-sub {
        margin: 2px 0 0;
        font-size: 0.8125rem;
        line-height: 1.4;
        color: var(--text-tertiary);
        text-wrap: pretty;
    }

    .kiosk-cfg .kc-form-band {
        padding: var(--s-5);
        border-bottom: 1px solid var(--border-color);
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr));
        gap: var(--s-4);
        min-width: 0;
    }
    .kiosk-cfg .kc-form-band > *,
    .kiosk-cfg .kc-tile > div,
    .kiosk-cfg .kc-head > div {
        min-width: 0;
    }
    .kiosk-cfg .kc-label {
        display: block;
        margin-bottom: var(--s-2);
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
    }
    .kiosk-cfg .kc-help {
        margin-top: var(--s-2);
        font-size: 0.75rem;
        line-height: 1.5;
        color: var(--text-tertiary);
        max-width: 65ch;
        text-wrap: pretty;
    }
    .kiosk-cfg .form-control,
    .kiosk-cfg .form-select {
        min-height: 38px;
        border-radius: var(--kc-ctl-r);
        font-size: 0.875rem;
        background-color: var(--bg-surface);
        border-color: var(--border-color);
        color: var(--text-primary);
    }
    [data-theme="dark"] .kiosk-cfg .form-control,
    [data-theme="dark"] .kiosk-cfg .form-select {
        background-color: var(--bg-body);
        border-color: var(--border-strong);
    }
    .kiosk-cfg .kc-mono-num {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
    }

    .kiosk-cfg .kc-tile-grid {
        padding: var(--kc-p);
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr));
        gap: var(--s-3);
    }
    .kiosk-cfg .kc-tile {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: var(--s-3);
        padding: var(--s-4);
        border-radius: var(--kc-ctl-r);
        border: 1px solid var(--border-color);
        background: var(--bg-raised);
        transition: border-color 0.15s var(--ease);
    }
    [data-theme="dark"] .kiosk-cfg .kc-tile { background: var(--bg-soft); }
    .kiosk-cfg .kc-tile:hover { border-color: var(--border-strong); }
    .kiosk-cfg .kc-tile-title {
        margin: 0 0 var(--s-1);
        font-size: 0.875rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
    }
    .kiosk-cfg .kc-tile-desc {
        margin: 0;
        font-size: 0.78125rem;
        line-height: 1.5;
        color: var(--text-secondary);
        max-width: 60ch;
        text-wrap: pretty;
    }
    .kiosk-cfg .kc-tile.is-stacked {
        flex-direction: column;
        align-items: stretch;
        gap: var(--s-2);
    }
    .kiosk-cfg .form-switch {
        padding-left: 0;
        margin: 0;
        flex: 0 0 auto;
        display: flex;
        align-items: center;
    }
    .kiosk-cfg .form-switch .form-check-input {
        margin: 0;
        width: 2.35rem;
        height: 1.25rem;
        border-radius: 9999px;
        cursor: pointer;
    }
    [data-theme="dark"] .kiosk-cfg .form-check-input:not(:checked) {
        background-color: var(--bg-body);
        border-color: var(--border-strong);
    }

    .kiosk-cfg .kc-note-warn {
        margin-top: var(--s-2);
        padding: var(--s-2) var(--s-3);
        border-radius: var(--kc-ctl-r);
        background: var(--warn-soft);
        border: 1px solid color-mix(in srgb, var(--warn) 30%, transparent);
        color: var(--text-primary);
        font-size: 0.78125rem;
        line-height: 1.5;
    }
    .kiosk-cfg .kc-note-danger {
        margin-top: var(--s-2);
        display: flex;
        align-items: flex-start;
        gap: var(--s-2);
        font-size: 0.78125rem;
        font-weight: 600;
        line-height: 1.4;
        color: var(--danger);
    }

    .kiosk-cfg .kc-seb-box {
        grid-column: 1 / -1;
        padding: var(--s-4);
        border-radius: var(--kc-ctl-r);
        border: 1px solid var(--border-color);
        background: var(--bg-raised);
    }
    [data-theme="dark"] .kiosk-cfg .kc-seb-box { background: var(--bg-soft); }
    .kiosk-cfg .kc-kv-list {
        display: grid;
        gap: var(--s-2);
        margin-top: var(--s-3);
        padding-top: var(--s-3);
        border-top: 1px solid var(--border-color);
        font-size: 0.8125rem;
    }
    .kiosk-cfg .kc-kv-row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-2);
    }
    .kiosk-cfg .kc-kv-key { color: var(--text-tertiary); font-size: 0.75rem; }
    .kiosk-cfg .kc-code-chip {
        display: inline-flex;
        align-items: center;
        max-width: 100%;
        padding: 2px var(--s-2);
        border-radius: var(--kc-micro);
        border: 1px solid var(--border-color);
        background: var(--bg-surface);
        color: var(--text-primary);
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        word-break: break-all;
        overflow-wrap: anywhere;
    }
    [data-theme="dark"] .kiosk-cfg .kc-code-chip { background: var(--bg-body); }

    /* Inspector rail */
    .kiosk-cfg .kc-rail { padding: var(--s-3); display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--s-3); min-width: 0; }
    .kiosk-cfg .kc-rail-head { padding: var(--s-2) var(--s-2) 0; }
    .kiosk-cfg .kc-eyebrow {
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
    }
    .kiosk-cfg .kc-summary-list {
        list-style: none;
        margin: 0;
        padding: 0 var(--s-2);
    }
    .kiosk-cfg .kc-summary-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        padding-block: var(--s-3);
        font-size: 0.8125rem;
    }
    .kiosk-cfg .kc-summary-item + .kc-summary-item {
        border-top: 1px solid var(--border-color);
    }
    .kiosk-cfg .kc-summary-label { color: var(--text-secondary); }
    .kiosk-cfg .kc-summary-val {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-weight: 600;
        font-size: 0.78125rem;
        color: var(--text-primary);
    }
    .kiosk-cfg .kc-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 22px;
        padding-inline: 8px 10px;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1;
    }
    .kiosk-cfg .kc-pill.is-ok { background: var(--ok-soft); color: var(--ok); }
    .kiosk-cfg .kc-pill.is-warn { background: var(--warn-soft); color: var(--warn); }
    .kiosk-cfg .kc-pill.is-danger { background: var(--danger-soft); color: var(--danger); }
    .kiosk-cfg .kc-pill.is-muted { background: var(--bg-soft); color: var(--text-tertiary); }

    .kiosk-cfg .kc-submit-btn {
        min-height: 40px;
        border-radius: var(--kc-ctl-r);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: var(--s-2);
        font-weight: 600;
        font-size: 0.875rem;
    }
    .kiosk-cfg .kc-rail-links {
        display: grid;
        gap: var(--s-1);
        padding-top: var(--s-2);
        border-top: 1px solid var(--border-color);
    }
    .kiosk-cfg .kc-rail-link {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: var(--s-2) var(--s-3);
        border-radius: var(--kc-ctl-r);
        font-size: 0.8125rem;
        font-weight: 500;
        color: var(--text-secondary);
        text-decoration: none;
        transition: background-color 0.15s var(--ease), color 0.15s var(--ease);
    }
    .kiosk-cfg .kc-rail-link:hover {
        background: var(--bg-soft);
        color: var(--text-primary);
    }
    .kiosk-cfg .kc-dl-item {
        padding: var(--s-3);
        border-radius: var(--kc-ctl-r);
        border: 1px solid var(--border-color);
        background: var(--bg-raised);
        display: grid;
        gap: var(--s-2);
    }
    [data-theme="dark"] .kiosk-cfg .kc-dl-item { background: var(--bg-soft); }
    .kiosk-cfg .kc-dl-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-2);
    }
    .kiosk-cfg .kc-dl-name {
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        font-size: 0.8125rem;
        font-weight: 600;
        color: var(--text-primary);
    }
    .kiosk-cfg .kc-dl-meta {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.72rem;
        color: var(--text-tertiary);
        overflow-wrap: anywhere;
    }
    .kiosk-cfg .kc-dl-btn {
        min-height: 36px;
        border-radius: max(0px, calc(var(--kc-ctl-r) - 2px));
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: var(--s-2);
        font-size: 0.8125rem;
        font-weight: 600;
    }
    .kiosk-cfg .kc-dl-actions {
        display: grid;
        gap: var(--s-2);
    }
    .kiosk-cfg .kc-build-details {
        border-top: 1px solid var(--border-color);
        padding-top: var(--s-2);
        margin-top: var(--s-1);
    }
    .kiosk-cfg .kc-build-summary {
        list-style: none;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-2);
        font-size: 0.78125rem;
        font-weight: 600;
        color: var(--text-secondary);
        padding: var(--s-1) 0;
        user-select: none;
    }
    .kiosk-cfg .kc-build-summary::-webkit-details-marker { display: none; }
    .kiosk-cfg .kc-build-summary:hover { color: var(--text-primary); }
    .kiosk-cfg .kc-build-form {
        display: grid;
        gap: var(--s-2);
        padding-top: var(--s-2);
    }
    .kiosk-cfg .kc-build-label {
        display: block;
        font-size: 0.72rem;
        font-weight: 600;
        color: var(--text-secondary);
        margin-bottom: var(--s-1);
    }
    .kiosk-cfg .kc-build-input {
        min-height: 34px;
        font-size: 0.8125rem;
        padding: 4px 10px;
    }
    .kiosk-cfg .kc-build-status {
        font-size: 0.75rem;
        line-height: 1.45;
        color: var(--text-secondary);
    }
    .kiosk-cfg .kc-build-status.is-error { color: var(--danger); font-weight: 600; }
    .kiosk-cfg .kc-build-status.is-ok { color: var(--ok); font-weight: 600; }
    .kiosk-cfg .kc-build-log {
        margin: 0;
        padding: var(--s-2);
        max-height: 150px;
        overflow: auto;
        border-radius: max(0px, calc(var(--kc-ctl-r) - 2px));
        border: 1px solid var(--border-color);
        background: var(--bg-surface);
        color: var(--text-secondary);
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.6875rem;
        line-height: 1.45;
        white-space: pre-wrap;
        word-break: break-word;
    }
    [data-theme="dark"] .kiosk-cfg .kc-build-log { background: var(--bg-body); }

    /* Offline codes table */
    .kiosk-cfg .kc-offline-wrap { margin-top: var(--s-5); }
    .kiosk-cfg .kc-table { margin: 0; }
    .kiosk-cfg .kc-table thead th {
        padding: 10px var(--s-5);
        font-size: 0.6875rem;
        letter-spacing: 0.06em;
        background: var(--bg-raised) !important;
    }
    [data-theme="dark"] .kiosk-cfg .kc-table thead th { background: var(--bg-soft) !important; }
    .kiosk-cfg .kc-table td { padding: 10px var(--s-5); vertical-align: middle; }
    .kiosk-cfg .kc-row-today > * {
        background: var(--warn-soft) !important;
    }
    .kiosk-cfg .kc-offline-code {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 1.0625rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        color: var(--text-primary);
    }

    @media (max-width: 767.98px) {
        .kiosk-cfg .kc-head,
        .kiosk-cfg .kc-form-band { padding-inline: var(--s-4); }
        .kiosk-cfg .kc-table thead th,
        .kiosk-cfg .kc-table td { padding-inline: var(--s-4); }
        .kiosk-cfg .page-head .actions { width: 100%; }
        .kiosk-cfg .page-head .actions .btn {
            max-width: 100%;
            white-space: normal;
            text-align: left;
            overflow-wrap: anywhere;
        }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$currentExitPassword = kioskSettingVal($kioskSettings, 'kiosk_exit_password', '');
$currentMinVersion   = kioskSettingVal($kioskSettings, 'kiosk_min_app_version', '1.0.0');
$hasExitPassword     = trim((string) $currentExitPassword) !== '';
$offlineExitEnabled  = kioskSettingChecked($kioskSettings, 'kiosk_offline_exit_enabled', false);
?>

<div class="kiosk-cfg">
    <div class="page-head rise">
        <div>
            <div class="eyebrow">Enkapsulasi Klien &amp; Anti-Kecurangan</div>
            <h1>Integrasi EXAMBRO</h1>
            <p class="sub">Manajemen konfigurasi pengunci layar perangkat siswa (BYOD), sirine alarm, dan kata sandi keluar pengawas.</p>
        </div>
        <?php if (!empty($apkInfo) || !empty($bundleInfo)): ?>
            <div class="actions d-flex flex-wrap gap-2">
                <?php if (!empty($apkInfo)): ?>
                    <a href="<?= base_url('/admin/kiosk/download-apk') ?>" class="btn btn-ghost btn-sm d-inline-flex align-items-center gap-2">
                        <i class="bi bi-android2" aria-hidden="true"></i>
                        <span class="kc-mono-num">Unduh APK (<?= number_format(($apkInfo['size'] ?? 0) / 1048576, 2) ?> MB)</span>
                    </a>
                <?php endif; ?>
                <?php if (!empty($bundleInfo)): ?>
                    <a href="<?= base_url('/admin/kiosk/download-bundle') ?>" class="btn btn-ghost btn-sm d-inline-flex align-items-center gap-2">
                        <i class="bi bi-file-earmark-zip" aria-hidden="true"></i>
                        <span class="kc-mono-num">Unduh UI Bundle (<?= number_format(($bundleInfo['size'] ?? 0) / 1024, 0) ?> KB)</span>
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <form action="<?= base_url('/admin/kiosk/update') ?>" method="post" id="kioskSettingsForm">
        <?= csrf_field() ?>

        <div class="kc-grid">
            <div class="kc-main">

                <!-- PANEL 1: SIRINE ALARM & KEAMANAN PENGAWAS -->
                <section class="kc-surface rise">
                    <div class="kc-head">
                        <div class="kc-head-icon is-danger" aria-hidden="true">
                            <i class="bi bi-bell-fill"></i>
                        </div>
                        <div>
                            <h2 class="kc-head-title">Sirine Alarm Darurat &amp; Password Pengawas</h2>
                            <p class="kc-head-sub">Konfigurasi tindakan pencegahan saat siswa memaksa keluar aplikasi.</p>
                        </div>
                    </div>

                    <div class="kc-form-band">
                        <div>
                            <label class="kc-label" for="kioskExitPassword">
                                Password Keluar EXAMBRO <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control kc-mono-num" id="kioskExitPassword"
                                   name="settings[kiosk_exit_password]"
                                   value="<?= esc($currentExitPassword) ?>"
                                   maxlength="32" required placeholder="Buat sandi keluar unik (min. 12 karakter, non-default)">
                            <?php if (!$hasExitPassword): ?>
                                <div class="kc-note-danger">
                                    <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                                    <span>Belum dikonfigurasi — verifikasi keluar online &amp; kode offline dinonaktifkan hingga sandi unik disimpan.</span>
                                </div>
                            <?php endif; ?>
                            <div class="kc-help">Password rahasia bagi pengawas/proctor untuk melepaskan Integrasi EXAMBRO pada HP siswa (wajib unik, tidak boleh 123456).</div>
                            <?php if (!empty($sebEnabled)): ?>
                                <div class="kc-note-warn">
                                    <i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>
                                    Mengubah <code>kiosk_exit_password</code> akan merotasi <strong>ConfigKey SEB</strong> aktif. Klien SEB yang memakai file <code>.seb</code> lama akan ditolak dengan status <code>seb_config_mismatch</code> dan wajib mengunduh/membuka ulang konfigurasi SEB terbaru.
                                </div>
                            <?php endif; ?>
                        </div>

                        <div>
                            <label class="kc-label" for="kioskMinVersion">
                                Versi Minimum Aplikasi Android
                            </label>
                            <input type="text" class="form-control kc-mono-num" id="kioskMinVersion"
                                   name="settings[kiosk_min_app_version]"
                                   value="<?= esc($currentMinVersion) ?>"
                                   placeholder="1.0.0">
                            <div class="kc-help">Pesan peringatan jika versi aplikasi Android siswa di bawah nilai ini.</div>
                        </div>
                    </div>

                    <div class="kc-tile-grid">
                        <div class="kc-tile">
                            <div>
                                <h3 class="kc-tile-title">Aktifkan Sirine Alarm Darurat</h3>
                                <p class="kc-tile-desc">Membunyikan suara sirine keras jika siswa memaksa keluar atau salah password.</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="kioskSirenEnabled"
                                       name="settings[kiosk_siren_enabled]" value="1"
                                       <?= kioskSettingChecked($kioskSettings, 'kiosk_siren_enabled') ? 'checked' : '' ?>>
                            </div>
                        </div>

                        <div class="kc-tile">
                            <div>
                                <h3 class="kc-tile-title">Paksa Volume Maksimum (<span class="kc-mono-num">100%</span>)</h3>
                                <p class="kc-tile-desc">Mengunci dan menaikkan volume media/alarm HP ke <span class="kc-mono-num">100%</span> saat sirine berbunyi.</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="kioskSirenMaxVolume"
                                       name="settings[kiosk_siren_max_volume]" value="1"
                                       <?= kioskSettingChecked($kioskSettings, 'kiosk_siren_max_volume') ? 'checked' : '' ?>>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- PANEL 2: ENKAPSULASI NATIVE ANDROID -->
                <section class="kc-surface rise">
                    <div class="kc-head">
                        <div class="kc-head-icon is-brand" aria-hidden="true">
                            <i class="bi bi-shield-lock-fill"></i>
                        </div>
                        <div>
                            <h2 class="kc-head-title">Fitur Penguncian &amp; Anti-Cheat Native</h2>
                            <p class="kc-head-sub">Parameter proteksi sistem operasi Android saat ujian berlangsung.</p>
                        </div>
                    </div>

                    <div class="kc-tile-grid">
                        <div class="kc-tile">
                            <div>
                                <h3 class="kc-tile-title">Paksa Home Launcher (Layer 2)</h3>
                                <p class="kc-tile-desc">Mengarahkan siswa kembali ke aplikasi ujian jika menekan tombol Home.</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="kioskEnforceHome"
                                       name="settings[kiosk_enforce_home_launcher]" value="1"
                                       <?= kioskSettingChecked($kioskSettings, 'kiosk_enforce_home_launcher') ? 'checked' : '' ?>>
                            </div>
                        </div>

                        <div class="kc-tile">
                            <div>
                                <h3 class="kc-tile-title">Blokir Clipboard (Copy-Paste)</h3>
                                <p class="kc-tile-desc">Membersihkan papan klip otomatis saat ujian dan mengunci penempelan teks.</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="kioskBlockClipboard"
                                       name="settings[kiosk_block_clipboard]" value="1"
                                       <?= kioskSettingChecked($kioskSettings, 'kiosk_block_clipboard') ? 'checked' : '' ?>>
                            </div>
                        </div>

                        <div class="kc-tile">
                            <div>
                                <h3 class="kc-tile-title">Aktifkan Overlay Guard (Layer 4)</h3>
                                <p class="kc-tile-desc">Menampilkan overlay layar penuh saat aplikasi terdeteksi di latar belakang.</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="kioskOverlayGuard"
                                       name="settings[kiosk_overlay_guard_enabled]" value="1"
                                       <?= kioskSettingChecked($kioskSettings, 'kiosk_overlay_guard_enabled') ? 'checked' : '' ?>>
                            </div>
                        </div>

                        <div class="kc-tile">
                            <div>
                                <h3 class="kc-tile-title">Kode Keluar Offline</h3>
                                <p class="kc-tile-desc">Mengizinkan pengawas membuka kiosk dengan kode harian saat server tidak terjangkau.</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="kioskOfflineExit"
                                       name="settings[kiosk_offline_exit_enabled]" value="1"
                                       <?= $offlineExitEnabled ? 'checked' : '' ?>>
                            </div>
                        </div>

                        <div class="kc-tile">
                            <div>
                                <h3 class="kc-tile-title">Paksa Mode Jangan Ganggu</h3>
                                <p class="kc-tile-desc">Membungkam notifikasi dan dering selama ujian. Alarm pengawas tetap berbunyi.</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="kioskEnforceDnd"
                                       name="settings[kiosk_enforce_dnd]" value="1"
                                       <?= kioskSettingChecked($kioskSettings, 'kiosk_enforce_dnd') ? 'checked' : '' ?>>
                            </div>
                        </div>

                        <div class="kc-tile is-stacked">
                            <label class="kc-label mb-0" for="kioskRootStrictness">
                                Tingkat Penanganan Root / Emulator
                            </label>
                            <select class="form-select" id="kioskRootStrictness" name="settings[kiosk_root_strictness]">
                                <option value="warning" <?= kioskSettingVal($kioskSettings, 'kiosk_root_strictness', 'warning') === 'warning' ? 'selected' : '' ?>>
                                    Peringatan &amp; Log (Rekomendasi BYOD)
                                </option>
                                <option value="strict_block" <?= kioskSettingVal($kioskSettings, 'kiosk_root_strictness') === 'strict_block' ? 'selected' : '' ?>>
                                    Blokir Total Akses Ujian
                                </option>
                            </select>
                            <p class="kc-tile-desc">Tindakan jika aplikasi mendeteksi perangkat ter-root atau emulator.</p>
                        </div>
                    </div>
                </section>

                <!-- PANEL 3: SAFE EXAM BROWSER (iPHONE / iOS) -->
                <section class="kc-surface rise">
                    <div class="kc-head">
                        <div class="kc-head-icon" aria-hidden="true">
                            <i class="bi bi-apple"></i>
                        </div>
                        <div>
                            <h2 class="kc-head-title">Safe Exam Browser (SEB) — iPhone / iOS</h2>
                            <p class="kc-head-sub">Penguncian perangkat iPhone melalui aplikasi resmi Safe Exam Browser + Apple Assessment Mode (AAC).</p>
                        </div>
                    </div>

                    <div class="kc-tile-grid">
                        <div class="kc-tile">
                            <div>
                                <h3 class="kc-tile-title">Aktifkan Dukungan SEB (iOS)</h3>
                                <p class="kc-tile-desc">Menyediakan endpoint <code>/seb/config.seb</code> dan memverifikasi klien SEB pada ujian wajib EXAMBRO.</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="sebEnabled"
                                       name="settings[seb_enabled]" value="1"
                                       <?= kioskSettingChecked($kioskSettings, 'seb_enabled', false) ? 'checked' : '' ?>>
                            </div>
                        </div>

                        <div class="kc-tile">
                            <div>
                                <h3 class="kc-tile-title">Apple Assessment Mode (AAC)</h3>
                                <p class="kc-tile-desc">Mengaktifkan <code>mobileEnableASAM</code> agar iPhone terkunci ke satu aplikasi tanpa MDM.</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="sebEnableAac"
                                       name="settings[seb_enable_aac]" value="1"
                                       <?= kioskSettingChecked($kioskSettings, 'seb_enable_aac', true) ? 'checked' : '' ?>>
                            </div>
                        </div>

                        <div class="kc-tile">
                            <div>
                                <h3 class="kc-tile-title">Izinkan Fallback Safari iPhone (Transisi)</h3>
                                <p class="kc-tile-desc">Jika mati (rekomendasi), iPhone wajib masuk lewat SEB. Jika aktif, Safari iPhone masih lolos dengan flag pengawas.</p>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="sebAllowSafariFallback"
                                       name="settings[seb_allow_safari_fallback]" value="1"
                                       <?= kioskSettingChecked($kioskSettings, 'seb_allow_safari_fallback', false) ? 'checked' : '' ?>>
                            </div>
                        </div>

                        <div class="kc-seb-box">
                            <h3 class="kc-tile-title">Tautan Peluncur &amp; Berkas Konfigurasi SEB</h3>
                            <p class="kc-tile-desc">
                                Password keluar pengawas otomatis memakai <strong>Password Keluar EXAMBRO</strong> pada Panel 1 (plus tombol keluar otomatis setelah ujian selesai).
                            </p>
                            <?php if (!empty($sebEnabled)): ?>
                                <div class="kc-kv-list">
                                    <div class="kc-kv-row">
                                        <span class="kc-kv-key">URL Institusi SEB (tanpa path)</span>
                                        <code class="kc-code-chip user-select-all"><?= esc($sebInstitutionUrl ?? '') ?></code>
                                    </div>
                                    <div class="kc-kv-row">
                                        <span class="kc-kv-key">Launch URI</span>
                                        <code class="kc-code-chip user-select-all"><?= esc($sebLaunchUrl ?? '') ?></code>
                                    </div>
                                    <div class="kc-kv-row">
                                        <span class="kc-kv-key">Config URL</span>
                                        <a href="<?= esc($sebConfigUrl ?? '') ?>" target="_blank" rel="noopener" class="text-decoration-none">
                                            <code class="kc-code-chip"><?= esc($sebConfigUrl ?? '') ?></code>
                                        </a>
                                    </div>
                                    <div class="kc-kv-row">
                                        <span class="kc-kv-key">Auto-Config Client</span>
                                        <span class="d-inline-flex flex-wrap gap-2">
                                            <a href="<?= esc($sebClientSettingsUrl ?? '') ?>" target="_blank" rel="noopener" class="text-decoration-none">
                                                <code class="kc-code-chip">/safeexambrowser/SEBClientSettings.seb</code>
                                            </a>
                                            <a href="<?= esc(base_url('.well-known/SEBClientSettings.seb')) ?>" target="_blank" rel="noopener" class="text-decoration-none">
                                                <code class="kc-code-chip">/.well-known/SEBClientSettings.seb</code>
                                            </a>
                                        </span>
                                    </div>
                                    <div class="kc-kv-row">
                                        <span class="kc-kv-key">Fingerprint ConfigKey Aktif</span>
                                        <span class="kc-code-chip user-select-all"><?= esc($sebConfigFingerprint ?? '') ?></span>
                                    </div>
                                    <div class="kc-kv-row">
                                        <span class="kc-kv-key">ConfigKey (SHA-256)</span>
                                        <code class="kc-code-chip user-select-all"><?= esc(substr((string) ($sebConfigKey ?? ''), 0, 24)) ?>...</code>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="kc-note-warn mt-3">
                                    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                                    Aktifkan dan simpan dukungan SEB untuk mengaktifkan endpoint konfigurasi.
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>

            </div>

            <!-- INSPECTOR RAIL -->
            <aside class="kc-inspector">
                <div class="kc-surface rise">
                    <div class="kc-rail">
                        <div class="kc-rail-head">
                            <div class="kc-eyebrow">Ringkasan Kiosk</div>
                        </div>

                        <ul class="kc-summary-list">
                            <li class="kc-summary-item">
                                <span class="kc-summary-label">Password Keluar</span>
                                <span class="kc-pill <?= $hasExitPassword ? 'is-ok' : 'is-danger' ?>">
                                    <?= $hasExitPassword ? 'Terkonfigurasi' : 'Belum Diatur' ?>
                                </span>
                            </li>
                            <li class="kc-summary-item">
                                <span class="kc-summary-label">Versi Min Android</span>
                                <span class="kc-summary-val"><?= esc($currentMinVersion) ?></span>
                            </li>
                            <li class="kc-summary-item">
                                <span class="kc-summary-label">Dukungan SEB iOS</span>
                                <span class="kc-pill <?= !empty($sebEnabled) ? 'is-ok' : 'is-muted' ?>">
                                    <?= !empty($sebEnabled) ? 'Aktif' : 'Nonaktif' ?>
                                </span>
                            </li>
                            <li class="kc-summary-item">
                                <span class="kc-summary-label">Kode Keluar Offline</span>
                                <span class="kc-pill <?= $offlineExitEnabled ? 'is-warn' : 'is-muted' ?>">
                                    <?= $offlineExitEnabled ? 'Aktif' : 'Nonaktif' ?>
                                </span>
                            </li>
                        </ul>

                        <div class="kc-submit-wrap">
                            <button type="submit" class="btn btn-accent kc-submit-btn w-100">
                                <i class="bi bi-check2" aria-hidden="true"></i>
                                <span>Simpan Perubahan EXAMBRO</span>
                            </button>
                        </div>

                        <div class="kc-rail-links">
                            <a href="<?= base_url('/admin/kiosk/live') ?>" class="kc-rail-link">
                                <span><i class="bi bi-phone me-2" aria-hidden="true"></i>Monitoring Live</span>
                                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                            </a>
                            <a href="<?= base_url('/admin/kiosk/devices') ?>" class="kc-rail-link">
                                <span><i class="bi bi-shield-slash me-2" aria-hidden="true"></i>Perangkat Terkunci</span>
                                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- DISTRIBUSI APK & UI BUNDLE -->
                <div class="kc-surface rise">
                    <div class="kc-rail">
                        <div class="kc-rail-head">
                            <div class="kc-eyebrow">Distribusi Kiosk</div>
                        </div>

                        <div class="kc-dl-item" id="apkDistCard">
                            <div class="kc-dl-top">
                                <span class="kc-dl-name">
                                    <i class="bi bi-android2" aria-hidden="true"></i>
                                    <span>Aplikasi Android (APK)</span>
                                </span>
                                <span id="apkStatusPill" class="kc-pill <?= !empty($apkInfo) ? 'is-ok' : 'is-muted' ?>">
                                    <?= !empty($apkInfo) ? 'Siap' : 'Belum Dibuild' ?>
                                </span>
                            </div>
                            <div id="apkMetaText" class="kc-dl-meta">
                                <?php if (!empty($apkInfo)): ?>
                                    <?= esc($apkInfo['filename']) ?> &middot; <?= number_format(($apkInfo['size'] ?? 0) / 1048576, 2) ?> MB
                                <?php else: ?>
                                    APK belum tersedia. Bangun langsung di bawah.
                                <?php endif; ?>
                            </div>
                            <div class="kc-dl-actions">
                                <a id="apkDownloadBtn"
                                   href="<?= base_url('/admin/kiosk/download-apk') ?>"
                                   class="btn btn-ghost kc-dl-btn w-100<?= empty($apkInfo) ? ' d-none' : '' ?>">
                                    <i class="bi bi-download" aria-hidden="true"></i>
                                    <span>Unduh APK Android</span>
                                </a>
                            </div>

                            <details class="kc-build-details" id="apkBuildDetails"<?= empty($apkInfo) ? ' open' : '' ?>>
                                <summary class="kc-build-summary">
                                    <span><i class="bi bi-hammer me-1" aria-hidden="true"></i>Build APK via Sidecar</span>
                                    <i class="bi bi-chevron-down" aria-hidden="true"></i>
                                </summary>
                                <div class="kc-build-form">
                                    <div>
                                        <label class="kc-build-label" for="apkBuildName">Nama Aplikasi</label>
                                        <input type="text"
                                               id="apkBuildName"
                                               class="form-control kc-build-input"
                                               maxlength="48"
                                               value="<?= esc(substr(preg_replace('/[^A-Za-z0-9 _.\-()]/', '', (string) ($defaultApkName ?? 'CBT-MF Kiosk')) ?: 'CBT-MF Kiosk', 0, 48)) ?>"
                                               placeholder="CBT-MF Kiosk">
                                    </div>
                                    <div>
                                        <label class="kc-build-label" for="apkBuildIcon">Ikon Aplikasi (opsional, PNG/JPG/WebP &le; 2 MB)</label>
                                        <input type="file"
                                               id="apkBuildIcon"
                                               class="form-control kc-build-input"
                                               accept="image/png,image/jpeg,image/webp">
                                    </div>
                                    <button type="button" id="btnBuildApk" class="btn btn-ghost kc-dl-btn w-100">
                                        <i class="bi bi-cpu" aria-hidden="true"></i>
                                        <span>Build APK Sekarang</span>
                                    </button>
                                    <div id="apkBuildStatus" class="kc-build-status d-none" aria-live="polite"></div>
                                    <pre id="apkBuildLog" class="kc-build-log d-none"></pre>
                                </div>
                            </details>
                        </div>

                        <div class="kc-dl-item" id="bundleDistCard">
                            <div class="kc-dl-top">
                                <span class="kc-dl-name">
                                    <i class="bi bi-file-earmark-zip" aria-hidden="true"></i>
                                    <span>UI Bundle Offline (.zip)</span>
                                </span>
                                <span id="bundleStatusPill" class="kc-pill <?= !empty($bundleInfo) ? 'is-ok' : 'is-muted' ?>">
                                    <?= !empty($bundleInfo) ? 'Siap' : 'Belum Dibuild' ?>
                                </span>
                            </div>
                            <div id="bundleMetaText" class="kc-dl-meta">
                                <?php if (!empty($bundleInfo)): ?>
                                    v<?= esc(substr((string) ($bundleInfo['version'] ?? ''), 0, 12) ?: '-') ?> &middot; <?= number_format(($bundleInfo['size'] ?? 0) / 1024, 0) ?> KB
                                <?php else: ?>
                                    Bundle belum dibangun. Klik Rebuild di bawah.
                                <?php endif; ?>
                            </div>
                            <div class="kc-dl-actions">
                                <a id="bundleDownloadBtn"
                                   href="<?= base_url('/admin/kiosk/download-bundle') ?>"
                                   class="btn btn-ghost kc-dl-btn w-100<?= empty($bundleInfo) ? ' d-none' : '' ?>">
                                    <i class="bi bi-download" aria-hidden="true"></i>
                                    <span>Unduh UI Bundle</span>
                                </a>
                                <button type="button" id="btnRebuildBundle" class="btn btn-ghost kc-dl-btn w-100">
                                    <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                                    <span>Rebuild UI Bundle</span>
                                </button>
                                <div id="bundleBuildStatus" class="kc-build-status d-none" aria-live="polite"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </aside>
        </div>
    </form>

    <?php if ($offlineExitEnabled): ?>
        <section class="kc-surface kc-offline-wrap rise">
            <div class="kc-head">
                <div class="kc-head-icon" aria-hidden="true">
                    <i class="bi bi-key"></i>
                </div>
                <div>
                    <h2 class="kc-head-title">Kode Keluar Offline</h2>
                    <p class="kc-head-sub">Bawa daftar ini saat ujian. Kode berubah otomatis bila password pengawas diganti.</p>
                </div>
            </div>

            <?php if (!empty($passwordWeaknesses)): ?>
                <div class="p-4 pb-0">
                    <div class="alert alert-danger mb-0">
                        <strong>Password pengawas lemah.</strong>
                        Seluruh kekuatan kode di bawah bertumpu pada password ini, dan algoritmanya ada di dalam APK yang bisa dibongkar siapa pun.
                        <ul class="mb-0 mt-2">
                            <?php foreach ($passwordWeaknesses as $reason): ?>
                                <li><?= esc($reason) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>

            <div class="table-responsive">
                <table class="table kc-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Kode</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($offlineCodes as $i => $row): ?>
                            <tr<?= $i === 0 ? ' class="kc-row-today"' : '' ?>>
                                <td class="kc-mono-num">
                                    <?= esc($row['day']) ?>
                                    <?php if ($i === 0): ?>
                                        <span class="kc-pill is-warn ms-2">hari ini</span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="kc-offline-code"><?= esc($row['code']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>
</div>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
    const csrfName = <?= json_encode(csrf_token()) ?>;
    const urls = {
        rebuildBundle: <?= json_encode(base_url('/admin/kiosk/rebuild-bundle')) ?>,
        apkStatus: <?= json_encode(base_url('/admin/kiosk/apk-builder/status')) ?>,
        apkBuild: <?= json_encode(base_url('/admin/kiosk/apk-builder/build')) ?>,
        apkJobBase: <?= json_encode(base_url('/admin/kiosk/apk-builder/jobs/')) ?>
    };

    function getCsrfToken() {
        const input = document.querySelector('#kioskSettingsForm input[name="' + csrfName + '"]');
        return input ? input.value : '';
    }
    function setCsrfToken(hash) {
        if (!hash) return;
        document.querySelectorAll('input[name="' + csrfName + '"]').forEach(function (el) {
            el.value = hash;
        });
    }
    function setStatus(el, text, cls) {
        if (!el) return;
        el.textContent = text;
        el.className = 'kc-build-status' + (cls ? ' ' + cls : '');
    }

    // ── Rebuild UI Bundle (in-app PHP) ───────────────────────────────────
    const btnRebuild = document.getElementById('btnRebuildBundle');
    const bundleStatusEl = document.getElementById('bundleBuildStatus');
    const bundlePill = document.getElementById('bundleStatusPill');
    const bundleMeta = document.getElementById('bundleMetaText');
    const bundleDlBtn = document.getElementById('bundleDownloadBtn');

    if (btnRebuild) {
        btnRebuild.addEventListener('click', async function () {
            btnRebuild.disabled = true;
            setStatus(bundleStatusEl, 'Membangun ulang UI Bundle...', '');
            try {
                const fd = new FormData();
                fd.append(csrfName, getCsrfToken());
                const resp = await fetch(urls.rebuildBundle, {
                    method: 'POST',
                    body: fd,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': getCsrfToken()
                    }
                });
                const raw = await resp.text();
                let data = null;
                try { data = JSON.parse(raw); } catch (_) { data = null; }
                if (data && data.csrf_hash) setCsrfToken(data.csrf_hash);
                if (!resp.ok || !data || data.status !== 'ok') {
                    setStatus(bundleStatusEl, (data && data.message) || ('Gagal membangun UI Bundle (HTTP ' + resp.status + ').'), 'is-error');
                } else {
                    const info = data.bundleInfo;
                    if (info) {
                        const shortVer = (info.version || '').slice(0, 12) || '-';
                        const kb = Math.round((info.size || 0) / 1024);
                        if (bundleMeta) bundleMeta.textContent = 'v' + shortVer + ' · ' + kb + ' KB';
                        if (bundlePill) {
                            bundlePill.textContent = 'Siap';
                            bundlePill.className = 'kc-pill is-ok';
                        }
                        if (bundleDlBtn) bundleDlBtn.classList.remove('d-none');
                    }
                    setStatus(bundleStatusEl, 'UI Bundle diperbarui dan siap diunduh.', 'is-ok');
                }
            } catch (err) {
                setStatus(bundleStatusEl, 'Koneksi gagal saat membangun UI Bundle.', 'is-error');
            } finally {
                btnRebuild.disabled = false;
            }
        });
    }

    // ── Android APK Builder (isolated Python sidecar) ────────────────────
    const btnBuildApk = document.getElementById('btnBuildApk');
    const apkNameInput = document.getElementById('apkBuildName');
    const apkIconInput = document.getElementById('apkBuildIcon');
    const apkStatusEl = document.getElementById('apkBuildStatus');
    const apkLogEl = document.getElementById('apkBuildLog');
    const apkPill = document.getElementById('apkStatusPill');
    const apkMeta = document.getElementById('apkMetaText');
    const apkDlBtn = document.getElementById('apkDownloadBtn');
    const apkDetails = document.getElementById('apkBuildDetails');

    const stageLabels = {
        queued: 'Menunggu antrean build...',
        starting: 'Menyiapkan proses build APK...',
        installing_toolchain: 'Memasang JDK 21 / Android SDK / Gradle (pertama kali)...',
        compiling_apk: 'Mengompilasi aplikasi Kotlin & resource Android...',
        packaging_apk: 'Mengemas & menandatangani APK rilis...',
        verifying_apk: 'Memverifikasi tanda tangan & metadata APK...',
        done: 'Build APK selesai dan siap diunduh.',
        failed: 'Build APK gagal.'
    };

    let pollTimer = null;

    function renderApkInfo(apk) {
        if (!apk) return;
        const mb = ((apk.size || 0) / 1048576).toFixed(2);
        if (apkMeta) apkMeta.textContent = (apk.filename || 'cbt-kiosk.apk') + ' · ' + mb + ' MB';
        if (apkPill) {
            apkPill.textContent = 'Siap';
            apkPill.className = 'kc-pill is-ok';
        }
        if (apkDlBtn) apkDlBtn.classList.remove('d-none');
    }

    function renderJob(job) {
        if (!job) return;
        const label = stageLabels[job.stage] || ('Status: ' + (job.stage || job.status));
        if (job.status === 'running') {
            if (btnBuildApk) btnBuildApk.disabled = true;
            if (apkPill) {
                apkPill.textContent = 'Building';
                apkPill.className = 'kc-pill is-warn';
            }
            setStatus(apkStatusEl, label, '');
        } else if (job.status === 'succeeded') {
            if (btnBuildApk) btnBuildApk.disabled = false;
            setStatus(apkStatusEl, label, 'is-ok');
            renderApkInfo(job.apk);
        } else {
            if (btnBuildApk) btnBuildApk.disabled = false;
            setStatus(apkStatusEl, job.error || label, 'is-error');
        }
        if (Array.isArray(job.log_tail) && job.log_tail.length > 0 && apkLogEl) {
            apkLogEl.textContent = job.log_tail.join('\n');
            apkLogEl.classList.remove('d-none');
            apkLogEl.scrollTop = apkLogEl.scrollHeight;
        }
    }

    async function pollJob(jobId) {
        if (pollTimer) {
            clearTimeout(pollTimer);
            pollTimer = null;
        }
        try {
            const resp = await fetch(urls.apkJobBase + encodeURIComponent(jobId), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await resp.json();
            if (resp.ok && data.job) {
                renderJob(data.job);
                if (data.job.status === 'running') {
                    pollTimer = setTimeout(function () { pollJob(jobId); }, 3000);
                }
            } else {
                if (btnBuildApk) btnBuildApk.disabled = false;
                setStatus(apkStatusEl, data.message || 'Gagal membaca progres build.', 'is-error');
            }
        } catch (err) {
            pollTimer = setTimeout(function () { pollJob(jobId); }, 4000);
        }
    }

    if (btnBuildApk) {
        btnBuildApk.addEventListener('click', async function () {
            btnBuildApk.disabled = true;
            setStatus(apkStatusEl, 'Mengirim permintaan build ke sidecar...', '');
            if (apkLogEl) apkLogEl.classList.add('d-none');
            try {
                const fd = new FormData();
                fd.append(csrfName, getCsrfToken());
                fd.append('app_name', (apkNameInput ? apkNameInput.value : '').trim() || 'CBT-MF Kiosk');
                if (apkIconInput && apkIconInput.files && apkIconInput.files[0]) {
                    fd.append('app_icon', apkIconInput.files[0]);
                }
                const resp = await fetch(urls.apkBuild, {
                    method: 'POST',
                    body: fd,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': getCsrfToken()
                    }
                });
                const raw = await resp.text();
                let data = null;
                try { data = JSON.parse(raw); } catch (_) { data = null; }
                if (data && data.csrf_hash) setCsrfToken(data.csrf_hash);
                if (resp.status === 202 && data && data.job_id) {
                    renderJob(data.job);
                    pollJob(data.job_id);
                } else if (resp.status === 409 && data && data.active_job_id) {
                    setStatus(apkStatusEl, data.message || 'Build lain sedang berjalan.', '');
                    pollJob(data.active_job_id);
                } else {
                    btnBuildApk.disabled = false;
                    setStatus(apkStatusEl, (data && data.message) || ('Gagal memulai build APK (HTTP ' + resp.status + ').'), 'is-error');
                }
            } catch (err) {
                btnBuildApk.disabled = false;
                setStatus(apkStatusEl, 'Sidecar APK Builder tidak terjangkau.', 'is-error');
            }
        });

        // Resume active build automatically if admin reloads the page mid-build
        fetch(urls.apkStatus, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) {
                if (data && data.busy && data.active_job && data.active_job.job_id) {
                    if (apkDetails) apkDetails.open = true;
                    renderJob(data.active_job);
                    pollJob(data.active_job.job_id);
                }
            })
            .catch(function () {});
    }
})();
</script>
<?= $this->endSection() ?>
