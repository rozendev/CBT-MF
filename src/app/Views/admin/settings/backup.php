<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Cadangan &amp; Pemulihan Basis Data<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       CADANGAN & PEMULIHAN BASIS DATA (.bk) — Scoped Tokens
       Spacing: 4 · 8 · 12 · 16 · 24 · 32
       Concentric Radii: micro 4px · control 8px · inner 12px · surface --bk-r
       ════════════════════════════════════════════════════════════ */
    .bk {
        --s-1: 4px;  --s-2: 8px;  --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --bk-r: var(--radius-lg, 20px);
        --bk-inner-r: max(0px, calc(var(--bk-r) - var(--s-2)));
        --bk-ctl-r: 8px;
        --bk-micro-r: 4px;
        --bk-ctl-h: 38px;
        --bk-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
        max-width: 1080px;
        margin: 0 auto;
    }
    [data-theme="dark"] .bk {
        --bk-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .bk .bk-num,
    .bk .mono {
        font-variant-numeric: tabular-nums;
    }

    .bk .form-label {
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
        margin-bottom: 6px;
    }
    .bk .form-control {
        height: var(--bk-ctl-h);
        padding: 0 var(--s-3);
        border-radius: var(--bk-ctl-r);
        font-size: 0.875rem;
        line-height: 1.35;
    }
    .bk input[type="file"].form-control {
        height: auto;
        min-height: var(--bk-ctl-h);
        padding-block: 6px;
    }
    .bk .form-text {
        font-size: 0.75rem;
        line-height: 1.45;
        color: var(--text-tertiary);
        margin-top: 6px;
    }
    [data-theme="dark"] .bk .form-check-input:not(:checked) {
        background-color: var(--bg-body);
        border-color: var(--border-strong);
    }
    .bk .bk-back-btn {
        height: 34px;
        border-radius: var(--bk-ctl-r);
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
    }

    /* ── Locked Gate Card ───────────────────────────────────── */
    .bk .vault-gate-wrap {
        max-width: 460px;
        margin: var(--s-6) auto;
    }
    .bk .vault-gate-card {
        background: var(--bg-surface);
        border-radius: var(--bk-r);
        box-shadow: var(--bk-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .bk .vault-gate-card { background: var(--bg-raised); }

    .bk .vault-gate-head {
        padding: var(--s-6) var(--s-5) var(--s-5);
        border-bottom: 1px solid var(--border-color);
        text-align: center;
    }
    .bk .vault-gate-head h4 {
        font-size: 1.25rem;
        font-weight: 700;
        line-height: 1.2;
        letter-spacing: -0.02em;
        margin: 0 0 var(--s-2);
        text-wrap: balance;
    }
    .bk .vault-gate-head p {
        font-size: 0.84375rem;
        line-height: 1.5;
        color: var(--text-secondary);
        margin: 0 auto;
        max-width: 42ch;
        text-wrap: pretty;
    }
    .bk .vault-shield {
        width: 52px;
        height: 52px;
        margin: 0 auto var(--s-4);
        border-radius: var(--bk-inner-r);
        background: var(--brand-softer);
        color: var(--brand-color);
        display: grid;
        place-items: center;
        font-size: 1.4rem;
    }
    .bk .vault-gate-body {
        padding: var(--s-5);
    }
    .bk .vault-pill-note {
        display: flex;
        align-items: flex-start;
        gap: var(--s-3);
        padding: var(--s-3) var(--s-4);
        border-radius: var(--bk-ctl-r);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        font-size: 0.8125rem;
        line-height: 1.45;
        color: var(--text-secondary);
        margin-bottom: var(--s-4);
    }
    .bk .vault-pill-note i {
        color: var(--brand-color);
        font-size: 1rem;
        margin-top: 2px;
        flex-shrink: 0;
    }
    .bk .bk-gate-submit {
        height: 44px;
        border-radius: var(--bk-ctl-r);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: var(--s-2);
        font-weight: 600;
        font-size: 0.9rem;
    }

    /* ── Unlocked Vault Surface ─────────────────────────────── */
    .bk .vault-topbar {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: var(--s-4);
        margin-bottom: var(--s-5);
    }
    .bk .vault-topbar h4 {
        font-size: 1.375rem;
        font-weight: 700;
        line-height: 1.2;
        letter-spacing: -0.025em;
        margin: 0 0 var(--s-1);
        text-wrap: balance;
    }
    .bk .vault-topbar p {
        font-size: 0.875rem;
        line-height: 1.5;
        color: var(--text-secondary);
        max-width: 65ch;
        text-wrap: pretty;
        margin: 0;
    }
    .bk .vault-kicker {
        font-family: var(--mono);
        font-size: 0.6875rem;
        line-height: 1.3;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: var(--brand-color);
        font-weight: 600;
        margin-bottom: var(--s-1);
    }
    .bk .vault-lock-btn {
        height: 34px;
        border-radius: var(--bk-ctl-r);
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    /* Hairline-divided 4-col status strip */
    .bk .vault-status-strip {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        background: var(--bg-surface);
        border-radius: var(--bk-r);
        box-shadow: var(--bk-shadow);
        overflow: clip;
        margin-bottom: var(--s-5);
    }
    [data-theme="dark"] .bk .vault-status-strip { background: var(--bg-raised); }
    .bk .vs-tile {
        padding: var(--s-4) var(--s-5);
        min-width: 0;
    }
    .bk .vs-tile + .vs-tile {
        border-left: 1px solid var(--border-color);
    }
    .bk .vs-label {
        font-family: var(--mono);
        font-size: 0.6875rem;
        line-height: 1.3;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        margin-bottom: var(--s-1);
    }
    .bk .vs-val {
        font-weight: 700;
        font-size: 0.9375rem;
        line-height: 1.3;
        color: var(--text-primary);
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .bk .status-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; }
    .bk .status-dot.online { background: var(--ok); }
    .bk .status-dot.offline { background: var(--danger); }

    /* Cards */
    .bk .vault-card {
        background: var(--bg-surface);
        border-radius: var(--bk-r);
        box-shadow: var(--bk-shadow);
        margin-bottom: var(--s-5);
        overflow: clip;
    }
    [data-theme="dark"] .bk .vault-card { background: var(--bg-raised); }

    .bk .vault-card-head {
        padding: var(--s-4) var(--s-5);
        border-bottom: 1px solid var(--border-color);
        background: var(--bg-raised);
        display: flex;
        align-items: flex-start;
        gap: var(--s-3);
    }
    [data-theme="dark"] .bk .vault-card-head { background: var(--bg-soft); }

    .bk .vc-icon {
        width: 36px;
        height: 36px;
        border-radius: var(--bk-ctl-r);
        display: grid;
        place-items: center;
        font-size: 1rem;
        background: var(--brand-softer);
        color: var(--brand-color);
        flex-shrink: 0;
    }
    .bk .vc-icon.danger {
        background: var(--danger-soft);
        color: var(--danger);
    }
    .bk .vc-icon.info {
        background: var(--info-soft);
        color: var(--info);
    }
    .bk .vault-card-head h6 {
        margin: 0;
        font-weight: 700;
        font-size: 0.9375rem;
        line-height: 1.25;
        letter-spacing: -0.01em;
    }
    .bk .vault-card-head p {
        margin: var(--s-1) 0 0;
        font-size: 0.8125rem;
        line-height: 1.45;
        color: var(--text-secondary);
        max-width: 62ch;
        text-wrap: pretty;
    }
    .bk .vault-card-body {
        padding: var(--s-5);
    }
    .bk .bk-submit-btn {
        height: 40px;
        border-radius: var(--bk-ctl-r);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: var(--s-2);
        font-weight: 600;
        font-size: 0.875rem;
    }

    .bk .bk-warn-box {
        border-radius: var(--bk-ctl-r);
        padding: var(--s-3) var(--s-4);
        margin-bottom: var(--s-3);
        font-size: 0.8125rem;
        line-height: 1.45;
    }

    /* Password field eye button: concentric R = max(0, 8px - 4px) = 4px */
    .bk .pw-field-wrap { position: relative; }
    .bk .pw-field-wrap .form-control { padding-right: 40px; }
    .bk .pw-eye-btn {
        position: absolute;
        top: 4px;
        right: 4px;
        bottom: 4px;
        width: 30px;
        display: inline-grid;
        place-items: center;
        padding: 0;
        border: 0;
        background: transparent;
        color: var(--text-tertiary);
        border-radius: max(0px, calc(var(--bk-ctl-r) - 4px));
        font-size: 0.9375rem;
        line-height: 1;
        cursor: pointer;
        transition: color 0.15s var(--ease), background-color 0.15s var(--ease);
    }
    .bk .pw-eye-btn:hover { color: var(--text-primary); background: var(--bg-soft); }
    .bk .pw-eye-btn:focus-visible { outline: 2px solid var(--brand-ring); outline-offset: 0; }

    /* Operational Snapshot Table */
    .bk .bk-table {
        margin: 0;
        font-size: 0.84375rem;
    }
    .bk .bk-table thead th {
        background: var(--bg-soft);
        color: var(--text-tertiary);
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        padding: 10px var(--s-4);
        border-bottom: 1px solid var(--border-color);
        white-space: nowrap;
    }
    .bk .bk-table tbody td {
        padding: 10px var(--s-4);
        border-color: var(--border-color);
        vertical-align: middle;
    }
    .bk .bk-row-btn {
        height: 32px;
        border-radius: var(--bk-ctl-r);
        padding: 0 var(--s-3);
        font-size: 0.8125rem;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .bk .bk-icon-btn {
        width: 32px;
        height: 32px;
        border-radius: var(--bk-ctl-r);
        border: 1px solid var(--border-color);
        background: transparent;
        color: var(--text-secondary);
        display: inline-grid;
        place-items: center;
        padding: 0;
        cursor: pointer;
        transition: background-color 0.15s var(--ease), color 0.15s var(--ease), border-color 0.15s var(--ease);
    }
    .bk .bk-icon-btn:hover,
    .bk .bk-icon-btn:focus-visible {
        background: var(--danger-soft);
        color: var(--danger);
        border-color: transparent;
        outline: none;
    }

    /* Restore Progress Modal */
    .bk .bk-modal-content {
        background: var(--bg-surface);
        border: 0;
        border-radius: var(--bk-r);
        box-shadow: var(--bk-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .bk .bk-modal-content { background: var(--bg-raised); }
    .bk .bk-modal-content .modal-header,
    .bk .bk-modal-content .modal-footer {
        border-color: var(--border-color);
        padding: var(--s-4) var(--s-5);
    }
    .bk .bk-modal-content .modal-body {
        padding: var(--s-5);
    }
    .bk .bk-progress {
        height: 8px;
        border-radius: 9999px;
        background: var(--bg-soft);
        overflow: clip;
    }
    .bk .phase-step {
        display: flex;
        align-items: center;
        gap: var(--s-3);
        padding: 6px 0;
        font-size: 0.84375rem;
        line-height: 1.35;
        color: var(--text-tertiary);
        font-variant-numeric: tabular-nums;
    }
    .bk .phase-step.active { color: var(--brand-color); font-weight: 600; }
    .bk .phase-step.done { color: var(--ok); }
    .bk .phase-step.failed { color: var(--danger); font-weight: 600; }

    @media (max-width: 991.98px) {
        .bk .vault-status-strip {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .bk .vs-tile:nth-child(odd) { border-left: 0; }
        .bk .vs-tile:nth-child(n+3) { border-top: 1px solid var(--border-color); }
    }
    @media (max-width: 575.98px) {
        .bk .vault-status-strip {
            grid-template-columns: minmax(0, 1fr);
        }
        .bk .vs-tile + .vs-tile {
            border-left: 0;
            border-top: 1px solid var(--border-color);
        }
        .bk .vault-card-head,
        .bk .vault-card-body { padding: var(--s-4); }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="vault-shell bk">

    <div class="mb-3">
        <a href="<?= base_url('/admin/settings') ?>" class="btn btn-ghost btn-sm bk-back-btn">
            <i class="bi bi-arrow-left" aria-hidden="true"></i> Kembali ke Pengaturan
        </a>
    </div>

    <?php if (! $unlocked): ?>
        <!-- ══════════ LOCKED STEP-UP AUTH GATE ══════════ -->
        <div class="vault-gate-wrap">
            <div class="vault-gate-card">
                <div class="vault-gate-head">
                    <div class="vault-shield">
                        <i class="bi bi-database-fill-lock" aria-hidden="true"></i>
                    </div>
                    <div class="vault-kicker">Zona Terproteksi &middot; Admin Only</div>
                    <h4>Verifikasi Ulang Administrator</h4>
                    <p>
                        Masukkan ulang username dan kata sandi akun Administrator aktif (<code>@<?= esc($adminUsername) ?></code>) untuk membuka Brankas Cadangan &amp; Pemulihan selama <span class="bk-num">5</span> menit.
                    </p>
                </div>

                <div class="vault-gate-body">
                    <div class="vault-pill-note">
                        <i class="bi bi-shield-check" aria-hidden="true"></i>
                        <div>
                            <strong>Isolasi Non-PHP:</strong> Eksekusi perintah shell di PHP tetap dinonaktifkan. Ekspor &amp; pemulihan dijalankan oleh layanan Python terisolasi melalui autentikasi HMAC internal.
                        </div>
                    </div>

                    <form action="<?= base_url('/admin/settings/backup/unlock') ?>" method="POST" autocomplete="off">
                        <?= csrf_field() ?>
                        <div class="mb-3">
                            <label class="form-label" for="stepupUsername">Username Administrator</label>
                            <input type="text" class="form-control" id="stepupUsername" name="username" required autocomplete="off" placeholder="Masukkan username admin Anda" autofocus>
                        </div>
                        <div class="mb-4">
                            <label class="form-label" for="stepupPassword">Kata Sandi Administrator</label>
                            <div class="pw-field-wrap">
                                <input type="password" class="form-control" id="stepupPassword" name="password" required autocomplete="current-password" placeholder="Masukkan kata sandi saat ini">
                                <button type="button" class="pw-eye-btn" data-pw-toggle="stepupPassword" aria-label="Tampilkan sandi">
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-accent w-100 bk-gate-submit">
                            <i class="bi bi-unlock-fill" aria-hidden="true"></i> Buka Brankas Database
                        </button>
                    </form>
                </div>
            </div>
        </div>

    <?php else: ?>
        <!-- ══════════ UNLOCKED DATABASE VAULT ══════════ -->
        <?php
            $sidecarOk      = is_array($sidecar) && ($sidecar['status'] ?? '') === 'ok';
            $activeAttempts = (int) ($sidecar['active_exam_attempts'] ?? 0);
            $diskFreeBytes  = (int) ($sidecar['disk_free_bytes'] ?? 0);
            $diskFreeGb     = $diskFreeBytes > 0 ? number_format($diskFreeBytes / 1073741824, 2) . ' GB' : 'N/A';
            $rollbacks      = is_array($sidecar['rollbacks'] ?? null) ? $sidecar['rollbacks'] : [];
        ?>

        <div class="vault-topbar">
            <div>
                <div class="vault-kicker">Pengaturan Sistem &middot; Brankas Basis Data</div>
                <h4>Cadangan &amp; Pemulihan Terenkripsi</h4>
                <p>
                    Arsip <code>.cbtbak</code> dilindungi enkripsi <strong>AES-256-CTR + HMAC-SHA256</strong> dan diuji pada Shadow Database sebelum diterapkan.
                </p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="chip ok" id="vaultTimerChip">
                    <span class="dot"></span>
                    <span>Terbuka &middot; <strong class="mono bk-num" id="vaultCountdown">--:--</strong></span>
                </span>
                <form action="<?= base_url('/admin/settings/backup/lock') ?>" method="POST" class="d-inline">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-ghost btn-sm vault-lock-btn">
                        <i class="bi bi-lock-fill" aria-hidden="true"></i> Kunci Sekarang
                    </button>
                </form>
            </div>
        </div>

        <div id="vaultExpiredBanner" class="alert alert-warning d-none align-items-center justify-content-between gap-3 mb-4" role="status" style="border-radius: var(--bk-inner-r);">
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-lock-fill fs-5" aria-hidden="true"></i>
                <div>
                    <strong>Sesi Vault Berakhir:</strong> Waktu otorisasi brankas telah habis. Buka ulang vault untuk melanjutkan ekspor atau pemulihan.
                </div>
            </div>
            <a href="<?= current_url() ?>" class="btn btn-sm btn-warning fw-semibold flex-shrink-0">
                <i class="bi bi-unlock-fill me-1" aria-hidden="true"></i>Buka Ulang Vault
            </a>
        </div>

        <?php if ($sidecarError !== null): ?>
            <div class="alert alert-danger d-flex align-items-center gap-2 mb-4" style="border-radius: var(--bk-inner-r);">
                <i class="bi bi-exclamation-octagon-fill fs-5" aria-hidden="true"></i>
                <div>
                    <strong>Layanan Sidecar Backup Belum Terjangkau:</strong> <?= esc($sidecarError) ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="vault-status-strip">
            <div class="vs-tile">
                <div class="vs-label">Python Sidecar</div>
                <div class="vs-val">
                    <span class="status-dot <?= $sidecarOk ? 'online' : 'offline' ?>"></span>
                    <?= $sidecarOk ? 'Aktif & Terisolasi' : 'Tidak Terjangkau' ?>
                </div>
            </div>
            <div class="vs-tile">
                <div class="vs-label">Ujian Sedang Berjalan</div>
                <div class="vs-val bk-num">
                    <?php if ($activeAttempts === 0): ?>
                        <span class="text-success"><i class="bi bi-check-circle-fill me-1" aria-hidden="true"></i>0 Peserta Aktif</span>
                    <?php else: ?>
                        <span class="text-warning"><i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i><?= $activeAttempts ?> Peserta Aktif</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="vs-tile">
                <div class="vs-label">Ruang Disk Tersedia</div>
                <div class="vs-val mono bk-num"><?= esc($diskFreeGb) ?></div>
            </div>
            <div class="vs-tile">
                <div class="vs-label">Isolasi Eksekusi PHP</div>
                <div class="vs-val text-success"><i class="bi bi-shield-lock-fill" aria-hidden="true"></i> Non-Exec (IPC)</div>
            </div>
        </div>

        <div class="row g-4">
            <!-- ── PANEL 1: EXPORT BACKUP ── -->
            <div class="col-lg-6">
                <div class="vault-card h-100 mb-0">
                    <div class="vault-card-head">
                        <div class="vc-icon"><i class="bi bi-cloud-arrow-down-fill" aria-hidden="true"></i></div>
                        <div>
                            <h6>Buat &amp; Unduh Cadangan (<code>.cbtbak</code>)</h6>
                            <p>Snapshot konsisten tanpa mengunci tabel ujian (<code>--single-transaction</code>).</p>
                        </div>
                    </div>
                    <div class="vault-card-body">
                        <form action="<?= base_url('/admin/settings/backup/export') ?>" method="POST" id="exportBackupForm" autocomplete="off">
                            <?= csrf_field() ?>

                            <div class="vault-pill-note">
                                <i class="bi bi-key-fill" aria-hidden="true"></i>
                                <div>
                                    <strong>Penting bila hardisk mati:</strong> Simpan Passphrase Cadangan ini baik-baik. Anda akan membutuhkannya saat memulihkan berkas <code>.cbtbak</code> di server baru.<br>
                                    <span class="text-secondary">Catatan cakupan: arsip <code>.cbtbak</code> hanya berisi <strong>basis data</strong> (tidak menyertakan berkas gambar/media di folder <code>uploads/</code>).</span>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label" for="exportPassphrase">Passphrase Enkripsi Cadangan</label>
                                <div class="pw-field-wrap">
                                    <input type="password" class="form-control" id="exportPassphrase" name="backup_passphrase" minlength="8" maxlength="256" required autocomplete="new-password" placeholder="Minimal 8 karakter">
                                    <button type="button" class="pw-eye-btn" data-pw-toggle="exportPassphrase" aria-label="Tampilkan passphrase">
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="mb-4">
                                <label class="form-label" for="exportPassphraseConfirm">Ulangi Passphrase Cadangan</label>
                                <div class="pw-field-wrap">
                                    <input type="password" class="form-control" id="exportPassphraseConfirm" name="backup_passphrase_confirm" minlength="8" maxlength="256" required autocomplete="new-password" placeholder="Ketik ulang passphrase yang sama">
                                    <button type="button" class="pw-eye-btn" data-pw-toggle="exportPassphraseConfirm" aria-label="Tampilkan konfirmasi passphrase">
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-accent w-100 bk-submit-btn" id="btnExportBackup" <?= ! $sidecarOk ? 'disabled' : '' ?>>
                                <i class="bi bi-download" aria-hidden="true"></i> Buat &amp; Unduh Cadangan Terenkripsi
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- ── PANEL 2: ATOMIC SHADOW-DB RESTORE ── -->
            <div class="col-lg-6">
                <div class="vault-card h-100 mb-0">
                    <div class="vault-card-head">
                        <div class="vc-icon danger"><i class="bi bi-cloud-arrow-up-fill" aria-hidden="true"></i></div>
                        <div>
                            <h6>Pulihkan Basis Data dari <code>.cbtbak</code></h6>
                            <p>Verifikasi HMAC &rarr; Uji di Shadow DB &rarr; Snapshot Undo &rarr; Swap &amp; Flush Redis.</p>
                        </div>
                    </div>
                    <div class="vault-card-body">
                        <form id="restoreBackupForm" autocomplete="off">
                            <input type="hidden" id="csrfTokenInput" name="<?= esc(csrf_token()) ?>" value="<?= esc(csrf_hash()) ?>">

                            <div class="mb-3">
                                <label class="form-label" for="restoreFile">Berkas Cadangan Resmi (<code>.cbtbak</code>)</label>
                                <input type="file" class="form-control" id="restoreFile" accept=".cbtbak" required>
                                <div class="form-text">Berkas <code>.sql</code> mentah ditolak otomatis demi mencegah injeksi SQL.</div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label" for="restorePassphrase">Passphrase Dekripsi Cadangan</label>
                                <div class="pw-field-wrap">
                                    <input type="password" class="form-control" id="restorePassphrase" minlength="8" maxlength="256" required autocomplete="off" placeholder="Masukkan passphrase saat cadangan dibuat">
                                    <button type="button" class="pw-eye-btn" data-pw-toggle="restorePassphrase" aria-label="Tampilkan passphrase">
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>

                            <?php if ($activeAttempts > 0): ?>
                                <div class="alert alert-warning bk-warn-box">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input" type="checkbox" id="forceAbortActive" value="1">
                                        <label class="form-check-label fw-semibold bk-num" for="forceAbortActive">
                                            Paksa pulihkan meskipun ada <?= $activeAttempts ?> peserta sedang mengerjakan ujian
                                        </label>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <div class="form-check mb-4">
                                <input class="form-check-input" type="checkbox" id="confirmReplace" value="1" required>
                                <label class="form-check-label" for="confirmReplace" style="font-size: 0.8125rem; line-height: 1.45;">
                                    Saya memahami seluruh data saat ini akan digantikan oleh isi cadangan ini (snapshot cadangan darurat dibuat otomatis sebelum penggantian).
                                </label>
                            </div>

                            <button type="submit" class="btn btn-danger w-100 bk-submit-btn" id="btnRestoreBackup" <?= ! $sidecarOk ? 'disabled' : '' ?>>
                                <i class="bi bi-arrow-repeat" aria-hidden="true"></i> Verifikasi &amp; Pulihkan Basis Data
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- ── PANEL 3: AUTO PRE-RESTORE SNAPSHOTS ── -->
        <div class="vault-card mt-4">
            <div class="vault-card-head">
                <div class="vc-icon info"><i class="bi bi-clock-history" aria-hidden="true"></i></div>
                <div>
                    <h6>Titik Pemulihan Otomatis (Pre-Restore Snapshots)</h6>
                    <p>Dibuat otomatis tepat sebelum setiap pemulihan menggunakan passphrase yang sama (maksimal <span class="bk-num">3</span> terbaru disimpan di server).</p>
                </div>
            </div>
            <div class="vault-card-body p-0">
                <?php if (empty($rollbacks)): ?>
                    <div class="p-4 text-center text-secondary" style="font-size: 0.875rem;">
                        Belum ada snapshot pra-pemulihan lokal di server ini.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover bk-table mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th>Nama Berkas Snapshot</th>
                                    <th>Waktu Dibuat</th>
                                    <th class="text-end">Ukuran</th>
                                    <th class="text-end">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rollbacks as $rb): ?>
                                    <?php
                                        $sizeBytes = (int) $rb['size_bytes'];
                                        $sizeLabel = $sizeBytes >= 1048576
                                            ? number_format($sizeBytes / 1048576, 2) . ' MB'
                                            : number_format($sizeBytes / 1024, 1) . ' KB';
                                    ?>
                                    <tr>
                                        <td class="mono bk-num" style="font-size: 0.8125rem;"><?= esc($rb['filename']) ?></td>
                                        <td class="bk-num" style="font-size: 0.84375rem;"><?= esc(date('d M Y · H:i:s', (int) $rb['created_at'])) ?></td>
                                        <td class="mono bk-num text-end" style="font-size: 0.8125rem;"><?= esc($sizeLabel) ?></td>
                                        <td class="text-end">
                                            <div class="d-inline-flex align-items-center gap-2">
                                                <a href="<?= base_url('/admin/settings/backup/rollback/' . rawurlencode((string) $rb['filename'])) ?>" class="btn btn-ghost btn-sm bk-row-btn">
                                                    <i class="bi bi-download" aria-hidden="true"></i> Unduh
                                                </a>
                                                <button type="button" class="btn btn-outline-primary btn-sm bk-row-btn btn-restore-snapshot" data-filename="<?= esc($rb['filename']) ?>">
                                                    <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Pulihkan
                                                </button>
                                                <form action="<?= base_url('/admin/settings/backup/rollback/delete') ?>" method="POST" class="d-inline form-delete-rb">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="filename" value="<?= esc($rb['filename']) ?>">
                                                    <button type="submit" class="bk-icon-btn" title="Hapus snapshot" aria-label="Hapus snapshot">
                                                        <i class="bi bi-trash3" aria-hidden="true"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ── NON-DISMISSIBLE LIVE RESTORE MODAL ── -->
        <div class="modal fade" id="restoreProgressModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content bk-modal-content">
                    <div class="modal-header">
                        <h6 class="modal-title fw-bold" id="restoreModalTitle">
                            <span class="spinner-border spinner-border-sm text-primary me-2" id="restoreModalSpinner"></span>
                            Memproses Pemulihan Basis Data
                        </h6>
                    </div>
                    <div class="modal-body">
                        <div class="progress bk-progress mb-3">
                            <div class="progress-bar progress-bar-striped progress-bar-animated" id="restoreProgressBar" role="progressbar" style="width: 5%"></div>
                        </div>
                        <p class="fw-semibold mb-3" id="restoreStatusMsg" style="font-size: 0.875rem;">Mengunggah berkas cadangan...</p>

                        <div id="restorePhaseList" class="border-top pt-2" style="border-color: var(--border-color) !important;">
                            <div class="phase-step" data-phase="uploading"><i class="bi bi-circle" aria-hidden="true"></i> <span>1. Unggah arsip terenkripsi (<code>.cbtbak</code>)</span></div>
                            <div class="phase-step" data-phase="verifying"><i class="bi bi-circle" aria-hidden="true"></i> <span>2. Verifikasi segel kriptografi HMAC &amp; dekripsi</span></div>
                            <div class="phase-step" data-phase="staging_import"><i class="bi bi-circle" aria-hidden="true"></i> <span>3. Uji impor penuh pada Shadow Database</span></div>
                            <div class="phase-step" data-phase="snapshot"><i class="bi bi-circle" aria-hidden="true"></i> <span>4. Simpan titik pemulihan darurat (Undo Point)</span></div>
                            <div class="phase-step" data-phase="applying"><i class="bi bi-circle" aria-hidden="true"></i> <span>5. Terapkan basis data &amp; sinkronkan Redis</span></div>
                        </div>
                    </div>
                    <div class="modal-footer d-none" id="restoreModalFooter">
                        <button type="button" class="btn btn-ghost bk-row-btn" data-bs-dismiss="modal">Tutup</button>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function() {
    // Password eye toggles
    document.querySelectorAll('[data-pw-toggle]').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const input = document.getElementById(this.getAttribute('data-pw-toggle'));
            if (!input) return;
            const icon = this.querySelector('i');
            if (input.type === 'password') {
                input.type = 'text';
                if (icon) icon.className = 'bi bi-eye-slash';
            } else {
                input.type = 'password';
                if (icon) icon.className = 'bi bi-eye';
            }
        });
    });

    <?php if ($unlocked): ?>
    // Live Step-Up Vault Countdown (tanpa auto-reload mendadak agar input tidak hilang)
    let remaining = <?= (int) $remainingSeconds ?>;
    const countdownEl = document.getElementById('vaultCountdown');
    const timerChipEl = document.getElementById('vaultTimerChip');
    const expiredBannerEl = document.getElementById('vaultExpiredBanner');
    let vaultInterval = null;
    function renderCountdown() {
        if (!countdownEl) return;
        const clamped = Math.max(0, remaining);
        const m = String(Math.floor(clamped / 60)).padStart(2, '0');
        const s = String(clamped % 60).padStart(2, '0');
        countdownEl.textContent = m + ':' + s;
        if (remaining <= 0) {
            if (vaultInterval) {
                clearInterval(vaultInterval);
                vaultInterval = null;
            }
            if (timerChipEl) {
                timerChipEl.classList.remove('ok');
                timerChipEl.classList.add('warn');
            }
            if (expiredBannerEl) {
                expiredBannerEl.classList.remove('d-none');
                expiredBannerEl.classList.add('d-flex');
            }
            return;
        }
        remaining--;
    }
    renderCountdown();
    if (remaining >= 0) {
        vaultInterval = setInterval(renderCountdown, 1000);
    }

    // Validate export passphrase match client-side
    const exportForm = document.getElementById('exportBackupForm');
    exportForm?.addEventListener('submit', function(e) {
        const p1 = document.getElementById('exportPassphrase').value;
        const p2 = document.getElementById('exportPassphraseConfirm').value;
        if (p1 !== p2) {
            e.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: 'Passphrase Tidak Cocok',
                text: 'Pastikan kedua kolom passphrase cadangan berisi teks yang persis sama.',
                confirmButtonColor: '#0e8a6b'
            });
            return;
        }
        const btn = document.getElementById('btnExportBackup');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Mengenkripsi & Mengunduh...';
            setTimeout(function() {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-download me-1"></i> Buat & Unduh Cadangan Terenkripsi';
            }, 8000);
        }
    });

    // Confirm rollback delete
    document.querySelectorAll('.form-delete-rb').forEach(function(f) {
        f.addEventListener('submit', function(e) {
            e.preventDefault();
            Swal.fire({
                title: 'Hapus Snapshot Ini?',
                text: 'Berkas titik pemulihan lokal ini akan dihapus dari disk server.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, hapus',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#d64550'
            }).then(function(res) {
                if (res.isConfirmed) f.submit();
            });
        });
    });

    // Restore Progress Modal Helpers
    const csrfTokenName = '<?= esc(csrf_token()) ?>';
    let currentCsrf = document.getElementById('csrfTokenInput')?.value || '<?= esc(csrf_hash()) ?>';
    const modalEl = document.getElementById('restoreProgressModal');
    const progressBar = document.getElementById('restoreProgressBar');
    const statusMsg = document.getElementById('restoreStatusMsg');
    const modalFooter = document.getElementById('restoreModalFooter');
    const modalSpinner = document.getElementById('restoreModalSpinner');

    const phaseOrder = ['uploading', 'verifying', 'staging_import', 'snapshot', 'applying'];
    function setPhaseState(currentPhase, failed) {
        let normalized = currentPhase;
        if (currentPhase === 'guard_check') normalized = 'verifying';
        if (currentPhase === 'flushing_cache' || currentPhase === 'completed') normalized = 'applying';

        const activeIdx = phaseOrder.indexOf(normalized);
        document.querySelectorAll('#restorePhaseList .phase-step').forEach(function(row) {
            const p = row.getAttribute('data-phase');
            const idx = phaseOrder.indexOf(p);
            const icon = row.querySelector('i');
            row.classList.remove('active', 'done', 'failed');
            if (currentPhase === 'completed') {
                row.classList.add('done');
                if (icon) icon.className = 'bi bi-check-circle-fill';
            } else if (idx < activeIdx) {
                row.classList.add('done');
                if (icon) icon.className = 'bi bi-check-circle-fill';
            } else if (idx === activeIdx) {
                if (failed) {
                    row.classList.add('failed');
                    if (icon) icon.className = 'bi bi-x-circle-fill';
                } else {
                    row.classList.add('active');
                    if (icon) icon.className = 'bi bi-arrow-right-circle-fill';
                }
            } else {
                if (icon) icon.className = 'bi bi-circle';
            }
        });
    }

    async function uploadArchiveInChunks(file) {
        const CHUNK_SIZE = 4 * 1024 * 1024; // 4 MiB chunks (Cloudflare & Nginx friendly)
        const totalChunks = Math.max(1, Math.ceil(file.size / CHUNK_SIZE));
        let uploadId = '';

        for (let idx = 0; idx < totalChunks; idx++) {
            const start = idx * CHUNK_SIZE;
            const end = Math.min(file.size, start + CHUNK_SIZE);
            const blob = file.slice(start, end);

            const pct = Math.round(((idx) / totalChunks) * 18) + 2;
            progressBar.style.width = pct + '%';
            statusMsg.textContent = 'Mengunggah berkas cadangan (' + Math.round((end / file.size) * 100) + '%)...';

            const fd = new FormData();
            fd.append(csrfTokenName, currentCsrf);
            fd.append('chunk_index', String(idx));
            fd.append('total_chunks', String(totalChunks));
            fd.append('total_size', String(file.size));
            fd.append('upload_id', uploadId);
            fd.append('chunk', blob, 'chunk.bin');

            const resp = await fetch('<?= base_url('/admin/settings/backup/upload-chunk') ?>', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: fd
            });

            const data = await resp.json().catch(() => ({}));
            if (data.csrf_hash) currentCsrf = data.csrf_hash;
            if (!resp.ok || data.status !== 'ok') {
                throw new Error(data.message || ('Gagal mengunggah berkas (HTTP ' + resp.status + ')'));
            }
            uploadId = data.upload_id;
        }
        return uploadId;
    }

    const BACKUP_POLL_KEY = 'cbt_active_backup_restore';

    function pollRestoreJob(jobId, pollToken) {
        clearInterval(vaultInterval); // pause vault auto-reload while restore is running
        try {
            localStorage.setItem(BACKUP_POLL_KEY, JSON.stringify({
                jobId: jobId,
                pollToken: pollToken,
                ts: Date.now()
            }));
        } catch (_) {}
        const timer = setInterval(async function() {
            try {
                const resp = await fetch('<?= base_url('/admin/backup-restore-status') ?>/' + encodeURIComponent(jobId), {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-Restore-Poll-Token': pollToken
                    }
                });
                if (resp.status === 404 || resp.status === 410 || resp.status === 401) {
                    clearInterval(timer);
                    try { localStorage.removeItem(BACKUP_POLL_KEY); } catch (_) {}
                    return;
                }
                const data = await resp.json().catch(() => null);
                if (!data || data.status !== 'ok') return;

                progressBar.style.width = Math.max(20, Number(data.progress || 20)) + '%';
                statusMsg.textContent = data.message || 'Memproses...';

                if (data.state === 'completed') {
                    clearInterval(timer);
                    try { localStorage.removeItem(BACKUP_POLL_KEY); } catch (_) {}
                    setPhaseState('completed', false);
                    progressBar.classList.remove('progress-bar-animated');
                    progressBar.classList.add('bg-success');
                    if (modalSpinner) modalSpinner.classList.add('d-none');
                    setTimeout(function() {
                        window.location.href = data.redirect || '<?= base_url('/login') ?>';
                    }, 1500);
                } else if (data.state === 'failed') {
                    clearInterval(timer);
                    try { localStorage.removeItem(BACKUP_POLL_KEY); } catch (_) {}
                    setPhaseState(data.phase || 'verifying', true);
                    progressBar.classList.remove('progress-bar-animated');
                    progressBar.classList.add('bg-danger');
                    if (modalSpinner) modalSpinner.classList.add('d-none');
                    modalFooter.classList.remove('d-none');
                } else {
                    setPhaseState(data.phase || 'verifying', false);
                }
            } catch (e) {
                // Transient network blip during swap — keep polling
            }
        }, 1200);
    }

    // Lanjutkan pemantauan restore jika halaman ter-refresh saat proses berjalan
    try {
        const savedRestore = JSON.parse(localStorage.getItem(BACKUP_POLL_KEY) || 'null');
        if (savedRestore && savedRestore.jobId && savedRestore.pollToken && (Date.now() - Number(savedRestore.ts || 0)) < 1800000) {
            const bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
            modalFooter.classList.add('d-none');
            if (modalSpinner) modalSpinner.classList.remove('d-none');
            progressBar.className = 'progress-bar progress-bar-striped progress-bar-animated';
            progressBar.style.width = '25%';
            statusMsg.textContent = 'Melanjutkan pemantauan pemulihan basis data...';
            bsModal.show();
            pollRestoreJob(savedRestore.jobId, savedRestore.pollToken);
        }
    } catch (_) {}

    async function executeRestoreFlow(options) {
        const bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modalFooter.classList.add('d-none');
        if (modalSpinner) modalSpinner.classList.remove('d-none');
        progressBar.className = 'progress-bar progress-bar-striped progress-bar-animated';
        progressBar.style.width = '5%';
        let activeStage = 'uploading';
        setPhaseState('uploading', false);
        bsModal.show();

        try {
            let uploadId = '';
            if (options.file) {
                uploadId = await uploadArchiveInChunks(options.file);
            }

            activeStage = 'verifying';
            setPhaseState('verifying', false);
            progressBar.style.width = '20%';
            statusMsg.textContent = 'Memverifikasi tanda tangan kriptografi & passphrase...';

            const formData = new URLSearchParams();
            formData.set(csrfTokenName, currentCsrf);
            formData.set('restore_passphrase', options.passphrase);
            formData.set('confirm_replace', '1');
            formData.set('force_abort_active', options.forceAbort ? '1' : '0');
            if (options.sourceRollback) {
                formData.set('source_rollback', options.sourceRollback);
            } else {
                formData.set('upload_id', uploadId);
            }

            const startResp = await fetch('<?= base_url('/admin/settings/backup/restore') ?>', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': currentCsrf
                },
                body: formData.toString()
            });

            const startData = await startResp.json().catch(() => ({}));
            if (startData.csrf_hash) currentCsrf = startData.csrf_hash;

            if (!startResp.ok || startData.status !== 'accepted') {
                throw new Error(startData.message || 'Pemulihan ditolak.');
            }

            pollRestoreJob(startData.job_id, startData.poll_token);
        } catch (err) {
            setPhaseState(activeStage, true);
            progressBar.classList.remove('progress-bar-animated');
            progressBar.classList.add('bg-danger');
            statusMsg.textContent = err.message || 'Terjadi kesalahan saat memulai pemulihan.';
            if (modalSpinner) modalSpinner.classList.add('d-none');
            modalFooter.classList.remove('d-none');
        }
    }

    // Main Restore Form Submit
    document.getElementById('restoreBackupForm')?.addEventListener('submit', function(e) {
        e.preventDefault();
        const fileInput = document.getElementById('restoreFile');
        const passInput = document.getElementById('restorePassphrase');
        const confirmChk = document.getElementById('confirmReplace');
        const forceChk = document.getElementById('forceAbortActive');

        if (!fileInput.files || !fileInput.files[0]) {
            Swal.fire({ icon: 'warning', title: 'Pilih Berkas', text: 'Silakan pilih berkas .cbtbak terlebih dahulu.' });
            return;
        }
        if (!confirmChk.checked) return;

        Swal.fire({
            title: 'Mulai Pemulihan Basis Data?',
            html: 'Arsip akan diuji terlebih dahulu di <strong>Shadow Database</strong>. Jika valid, data saat ini akan disalin ke titik pemulihan darurat lalu digantikan.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, Verifikasi & Pulihkan',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#d64550'
        }).then(function(res) {
            if (res.isConfirmed) {
                executeRestoreFlow({
                    file: fileInput.files[0],
                    passphrase: passInput.value,
                    forceAbort: !!(forceChk && forceChk.checked),
                    sourceRollback: ''
                });
            }
        });
    });

    // Restore from local Pre-Restore Snapshot
    function escHtml(str) {
        const d = document.createElement('div');
        d.textContent = str == null ? '' : String(str);
        return d.innerHTML;
    }
    document.querySelectorAll('.btn-restore-snapshot').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const fname = this.getAttribute('data-filename');
            Swal.fire({
                title: 'Pulihkan dari Snapshot Ini?',
                html: '<p class="mb-2" style="font-size:0.86rem;">Masukkan passphrase enkripsi untuk membuka <code>' + escHtml(fname) + '</code>:</p>',
                input: 'password',
                inputPlaceholder: 'Passphrase cadangan (min. 8 karakter)',
                inputAttributes: { autocapitalize: 'off', autocorrect: 'off' },
                showCancelButton: true,
                confirmButtonText: 'Verifikasi & Pulihkan',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#0e8a6b',
                preConfirm: (val) => {
                    if (!val || val.length < 8) {
                        Swal.showValidationMessage('Passphrase minimal 8 karakter');
                    }
                    return val;
                }
            }).then(function(res) {
                if (res.isConfirmed && res.value) {
                    const forceChk = document.getElementById('forceAbortActive');
                    executeRestoreFlow({
                        file: null,
                        passphrase: res.value,
                        forceAbort: !!(forceChk && forceChk.checked),
                        sourceRollback: fname
                    });
                }
            });
        });
    });
    <?php endif; ?>
})();
</script>
<?= $this->endSection() ?>
