<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?><?= $module ? 'Edit Modul' : 'Tambah Modul Baru' ?><?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       MODULE FORM (create & edit) — scoped tokens
       Spacing: 4 · 8 · 12 · 16 · 24 · 32
       Radius: micro 4px · control 8px · inner concentric · surface --mf-r
       ════════════════════════════════════════════════════════════ */
    .mf {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --mf-r: var(--radius-lg, 20px);
        --mf-ctl-r: 8px;
        --mf-micro-r: 4px;
        --mf-ctl-h: 38px;
        --mf-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .mf {
        --mf-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .mf-alert {
        border-radius: var(--mf-r);
        padding: var(--s-4) var(--s-5);
        margin-bottom: var(--s-5);
        display: flex;
        align-items: flex-start;
        gap: var(--s-3);
    }
    .mf-alert i { font-size: 1.0625rem; line-height: 1.4; flex: 0 0 auto; }
    .mf-alert-title { font-size: 0.875rem; font-weight: 700; line-height: 1.35; margin: 0 0 var(--s-1); }
    .mf-alert ul { margin: 0; padding-left: 1.1rem; font-size: 0.8125rem; line-height: 1.5; }

    /* Topologi asimetris: 8fr workspace + 4fr inspector */
    .mf-grid {
        display: grid;
        grid-template-columns: minmax(0, 8fr) minmax(min(100%, 300px), 4fr);
        gap: var(--s-5);
        align-items: start;
    }
    @media (max-width: 991.98px) {
        .mf-grid { grid-template-columns: minmax(0, 1fr); }
    }

    .mf-rail { display: grid; gap: var(--s-4); }

    .mf-surface {
        background: var(--bg-surface);
        border-radius: var(--mf-r);
        box-shadow: var(--mf-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .mf-surface { background: var(--bg-raised); }

    .mf-kicker {
        font-family: var(--mono);
        font-size: 0.6875rem;
        line-height: 1.3;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        margin: 0;
    }
    .mf-kicker i { font-size: 0.8125rem; line-height: 1; color: var(--text-secondary); }

    .mf-sec { padding: var(--s-5); }
    .mf-sec-head { margin-bottom: var(--s-4); }
    .mf-sec-title {
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        letter-spacing: -0.01em;
        color: var(--text-primary);
        margin: var(--s-1) 0 0;
        text-wrap: balance;
    }
    .mf-sec-desc {
        font-size: 0.8125rem;
        line-height: 1.5;
        color: var(--text-secondary);
        margin: var(--s-1) 0 0;
        max-width: 62ch;
        text-wrap: pretty;
    }
    @media (max-width: 575.98px) {
        .mf-sec { padding: var(--s-4); }
    }

    .mf-label-row {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: var(--s-2);
        margin-bottom: 6px;
    }
    .mf-field .form-label {
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
        margin: 0;
    }
    .mf-req { color: var(--danger); margin-left: 2px; }

    .mf .form-control {
        height: var(--mf-ctl-h);
        padding: 0 var(--s-3);
        border-radius: var(--mf-ctl-r);
        font-size: 0.875rem;
        line-height: 1.4;
    }
    .mf .form-control.is-invalid {
        border-color: var(--danger);
        background-image: none;
    }
    .mf .form-control.is-invalid:focus {
        box-shadow: 0 0 0 3px var(--danger-soft);
    }

    .mf-hint {
        font-size: 0.75rem;
        line-height: 1.45;
        color: var(--text-tertiary);
        margin-top: 6px;
        max-width: 62ch;
        text-wrap: pretty;
    }
    .mf-err {
        font-size: 0.75rem;
        font-weight: 500;
        line-height: 1.4;
        color: var(--danger);
        margin-top: 6px;
        display: flex;
        align-items: center;
        gap: var(--s-1);
    }

    /* Footer menyatu */
    .mf-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--s-3) var(--s-5);
        border-top: 1px solid var(--border-color);
        background: var(--bg-raised);
    }
    [data-theme="dark"] .mf-foot { background: var(--bg-soft); }
    .mf-foot-note { font-size: 0.75rem; color: var(--text-tertiary); }
    .mf-foot-actions { display: flex; align-items: center; gap: var(--s-2); margin-left: auto; }
    .mf-foot-actions .btn {
        height: var(--mf-ctl-h);
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        padding-inline: 14px 16px;
        border-radius: var(--mf-ctl-r);
        font-size: 0.875rem;
    }

    /* Inspector kanan */
    .mf-side-pad { --sp: var(--s-3); padding: var(--sp); }
    .mf-id-card {
        display: flex;
        align-items: center;
        gap: var(--s-3);
        padding: var(--s-3);
        border-radius: max(0px, calc(var(--mf-r) - var(--sp)));
        background: var(--bg-soft);
        margin-bottom: var(--s-2);
    }
    .mf-id-tile {
        width: 40px;
        height: 40px;
        border-radius: var(--mf-ctl-r);
        background: var(--bg-surface);
        border: 1px solid var(--border-color);
        display: inline-grid;
        place-items: center;
        color: var(--text-secondary);
        font-size: 1rem;
        line-height: 1;
        flex: 0 0 auto;
    }
    [data-theme="dark"] .mf-id-tile { background: var(--bg-body); }
    .mf-id-name {
        font-size: 0.9375rem;
        font-weight: 700;
        line-height: 1.25;
        color: var(--text-primary);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .mf-id-meta {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        line-height: 1.4;
        color: var(--text-secondary);
        margin-top: 2px;
    }

    .mf-switch-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        padding: var(--s-3);
        border-radius: max(0px, calc(var(--mf-r) - var(--sp)));
        cursor: pointer;
        transition: background-color 0.15s var(--ease);
        margin: 0;
    }
    .mf-switch-row:hover { background: var(--bg-soft); }
    .mf-switch-title { display: block; font-size: 0.875rem; font-weight: 600; line-height: 1.3; color: var(--text-primary); }
    .mf-switch-sub {
        display: block;
        font-size: 0.75rem;
        line-height: 1.45;
        color: var(--text-tertiary);
        margin-top: 2px;
        text-wrap: pretty;
    }
    .mf-switch-row .form-switch { padding: 0; margin: 0; flex: 0 0 auto; }
    .mf-switch-row .form-switch .form-check-input { margin: 0; float: none; cursor: pointer; }
    [data-theme="dark"] .mf-switch-row .form-check-input:not(:checked) {
        background-color: var(--bg-body);
        border-color: var(--border-strong);
    }

    .mf-side-note {
        padding: var(--s-4);
        display: grid;
        gap: var(--s-3);
    }
    .mf-side-note p {
        margin: 0;
        font-size: 0.8125rem;
        line-height: 1.5;
        color: var(--text-secondary);
        max-width: 60ch;
        text-wrap: pretty;
    }
    .mf-side-link {
        height: 34px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: var(--s-2);
        border-radius: var(--mf-ctl-r);
        font-size: 0.8125rem;
    }

    @media (prefers-reduced-motion: reduce) {
        .mf-switch-row { transition: none; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$isEdit      = !empty($module);
$rawErrors   = session('errors');
$fieldErrors = is_array($rawErrors) ? $rawErrors : (is_string($rawErrors) && $rawErrors !== '' ? [$rawErrors] : []);
$errOf       = static fn (string $f): ?string => isset($fieldErrors[$f]) && is_string($fieldErrors[$f]) ? $fieldErrors[$f] : null;

$hasOldInput      = session()->has('_ci_old_input');
$isEnabledChecked = $hasOldInput
    ? ((string) old('is_enabled') === '1')
    : ((string) ($module->is_enabled ?? '1') === '1');
?>
<div class="mf">

<!-- Page Head -->
<div class="page-head rise">
    <div>
        <div class="eyebrow">Bank Soal · <?= $isEdit ? 'Modul #' . (int) $module->id : 'Modul Baru' ?></div>
        <h1><?= $isEdit ? 'Edit Data Modul' : 'Tambah Modul Baru' ?></h1>
        <p class="sub">Kelompokkan mata pelajaran dan bank soal ke dalam modul induk.</p>
    </div>
    <div class="actions">
        <a href="<?= base_url('/admin/modules') ?>" class="btn btn-ghost btn-sm">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Kembali ke Modul
        </a>
    </div>
</div>

<?php if (!empty($fieldErrors)): ?>
<div class="alert alert-danger mf-alert rise" role="alert">
    <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
    <div>
        <p class="mf-alert-title">Periksa kembali isian formulir</p>
        <ul>
            <?php foreach ($fieldErrors as $error): ?>
                <li><?= esc($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
<?php endif; ?>

<form action="<?= base_url('/admin/modules/' . ($isEdit ? 'update/' . (int) $module->id : 'store')) ?>" method="POST">
    <?= csrf_field() ?>

    <div class="mf-grid">

        <!-- Workspace utama -->
        <div class="mf-surface rise" style="--d:60ms">
            <section class="mf-sec" aria-labelledby="secModuleTitle">
                <div class="mf-sec-head">
                    <p class="mf-kicker">
                        <i class="bi bi-<?= $isEdit ? 'pencil-square' : 'folder-plus' ?>" aria-hidden="true"></i>
                        <?= $isEdit ? 'Edit Data Modul' : 'Detail Modul Induk' ?>
                    </p>
                    <h2 class="mf-sec-title" id="secModuleTitle">Nama Modul</h2>
                    <p class="mf-sec-desc">Gunakan nama bidang studi atau rumpun mata pelajaran agar mudah difilter oleh penyusun soal.</p>
                </div>

                <div class="mf-field">
                    <div class="mf-label-row">
                        <label for="name" class="form-label">Nama Modul<span class="mf-req" aria-hidden="true">*</span></label>
                    </div>
                    <input type="text"
                           class="form-control<?= $errOf('name') ? ' is-invalid' : '' ?>"
                           id="name" name="name"
                           value="<?= esc(old('name', $module->name ?? '')) ?>" required
                           placeholder="Contoh: Matematika, Bahasa Indonesia"
                           <?= $errOf('name') ? 'aria-invalid="true" aria-describedby="err-name"' : '' ?>>
                    <?php if ($e = $errOf('name')): ?>
                        <div class="mf-err" id="err-name"><?= esc($e) ?></div>
                    <?php endif; ?>
                    <p class="mf-hint">Setiap modul dapat menampung banyak subjek topik dan butir soal.</p>
                </div>
            </section>

            <footer class="mf-foot">
                <span class="mf-foot-note"><span class="mf-req" aria-hidden="true">*</span> Wajib diisi</span>
                <div class="mf-foot-actions">
                    <a href="<?= base_url('/admin/modules') ?>" class="btn btn-ghost">Batal</a>
                    <button type="submit" class="btn btn-accent">
                        <i class="bi bi-check2" aria-hidden="true"></i> Simpan Modul
                    </button>
                </div>
            </footer>
        </div>

        <!-- Inspector kanan -->
        <aside class="mf-rail rise" style="--d:120ms" aria-label="Status dan informasi modul">
            <div class="mf-surface mf-side-pad">
                <?php if ($isEdit): ?>
                <div class="mf-id-card">
                    <div class="mf-id-tile" aria-hidden="true">
                        <i class="bi bi-folder"></i>
                    </div>
                    <div style="min-width: 0;">
                        <div class="mf-id-name"><?= esc($module->name) ?></div>
                        <div class="mf-id-meta">ID #<?= (int) $module->id ?></div>
                    </div>
                </div>
                <?php endif; ?>

                <label class="mf-switch-row" for="is_enabled">
                    <span>
                        <span class="mf-switch-title">Modul Aktif</span>
                        <span class="mf-switch-sub">Jika dinonaktifkan, seluruh subjek dan soal dalam modul ini tidak akan muncul dalam ujian.</span>
                    </span>
                    <span class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_enabled" name="is_enabled" value="1"
                               <?= $isEnabledChecked ? 'checked' : '' ?>>
                    </span>
                </label>
            </div>

            <?php if ($isEdit): ?>
            <div class="mf-surface mf-side-note">
                <p class="mf-kicker"><i class="bi bi-diagram-3" aria-hidden="true"></i> Subjek Topik</p>
                <p>Lihat atau tambahkan subjek topik yang berada di bawah modul ini.</p>
                <a href="<?= base_url('/admin/subjects?module_id=' . (int) $module->id) ?>" class="btn btn-ghost mf-side-link">
                    <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> Kelola Subjek Modul Ini
                </a>
            </div>
            <?php endif; ?>
        </aside>

    </div>
</form>

</div>
<?= $this->endSection() ?>
