<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?><?= $subject ? 'Edit Subjek' : 'Tambah Subjek Baru' ?><?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       SUBJECT FORM (create & edit) — scoped tokens
       Spacing: 4 · 8 · 12 · 16 · 24 · 32
       Radius: micro 4px · control 8px · inner concentric · surface --sf-r
       ════════════════════════════════════════════════════════════ */
    .sf {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --sf-r: var(--radius-lg, 20px);
        --sf-ctl-r: 8px;
        --sf-micro-r: 4px;
        --sf-ctl-h: 38px;
        --sf-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .sf {
        --sf-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .sf-alert {
        border-radius: var(--sf-r);
        padding: var(--s-4) var(--s-5);
        margin-bottom: var(--s-5);
        display: flex;
        align-items: flex-start;
        gap: var(--s-3);
    }
    .sf-alert i { font-size: 1.0625rem; line-height: 1.4; flex: 0 0 auto; }
    .sf-alert-title { font-size: 0.875rem; font-weight: 700; line-height: 1.35; margin: 0 0 var(--s-1); }
    .sf-alert ul { margin: 0; padding-left: 1.1rem; font-size: 0.8125rem; line-height: 1.5; }

    /* Topologi asimetris: 8fr workspace + 4fr inspector */
    .sf-grid {
        display: grid;
        grid-template-columns: minmax(0, 8fr) minmax(min(100%, 300px), 4fr);
        gap: var(--s-5);
        align-items: start;
    }
    @media (max-width: 991.98px) {
        .sf-grid { grid-template-columns: minmax(0, 1fr); }
    }

    .sf-rail { display: grid; gap: var(--s-4); }

    .sf-surface {
        background: var(--bg-surface);
        border-radius: var(--sf-r);
        box-shadow: var(--sf-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .sf-surface { background: var(--bg-raised); }

    .sf-kicker {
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
    .sf-kicker i { font-size: 0.8125rem; line-height: 1; color: var(--text-secondary); }

    .sf-sec { padding: var(--s-5); }
    .sf-sec-head { margin-bottom: var(--s-4); }
    .sf-sec-title {
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        letter-spacing: -0.01em;
        color: var(--text-primary);
        margin: var(--s-1) 0 0;
        text-wrap: balance;
    }
    .sf-sec-desc {
        font-size: 0.8125rem;
        line-height: 1.5;
        color: var(--text-secondary);
        margin: var(--s-1) 0 0;
        max-width: 62ch;
        text-wrap: pretty;
    }

    .sf-fields {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: var(--s-4);
    }
    @media (max-width: 575.98px) {
        .sf-sec { padding: var(--s-4); }
    }

    .sf-label-row {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: var(--s-2);
        margin-bottom: 6px;
    }
    .sf-field .form-label {
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
        margin: 0;
    }
    .sf-req { color: var(--danger); margin-left: 2px; }
    .sf-opt {
        font-family: var(--mono);
        font-size: 0.6875rem;
        color: var(--text-tertiary);
    }

    .sf .form-control,
    .sf .form-select {
        border-radius: var(--sf-ctl-r);
        font-size: 0.875rem;
        line-height: 1.4;
    }
    .sf input.form-control,
    .sf .form-select {
        height: var(--sf-ctl-h);
        padding: 0 var(--s-3);
    }
    .sf textarea.form-control {
        min-height: 108px;
        padding: 10px var(--s-3);
        resize: vertical;
    }
    .sf .form-control.is-invalid,
    .sf .form-select.is-invalid {
        border-color: var(--danger);
        background-image: none;
    }
    .sf .form-control.is-invalid:focus,
    .sf .form-select.is-invalid:focus {
        box-shadow: 0 0 0 3px var(--danger-soft);
    }

    .sf-hint {
        font-size: 0.75rem;
        line-height: 1.45;
        color: var(--text-tertiary);
        margin-top: 6px;
        max-width: 62ch;
        text-wrap: pretty;
    }
    .sf-err {
        font-size: 0.75rem;
        font-weight: 500;
        line-height: 1.4;
        color: var(--danger);
        margin-top: 6px;
        display: flex;
        align-items: center;
        gap: var(--s-1);
    }

    /* Footer menyatu dengan workspace */
    .sf-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--s-3) var(--s-5);
        border-top: 1px solid var(--border-color);
        background: var(--bg-raised);
    }
    [data-theme="dark"] .sf-foot { background: var(--bg-soft); }
    .sf-foot-note { font-size: 0.75rem; color: var(--text-tertiary); }
    .sf-foot-actions { display: flex; align-items: center; gap: var(--s-2); margin-left: auto; }
    .sf-foot-actions .btn {
        height: var(--sf-ctl-h);
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        padding-inline: 14px 16px;
        border-radius: var(--sf-ctl-r);
        font-size: 0.875rem;
    }

    /* ── Inspector kanan: ringkasan & status ── */
    .sf-side-pad { --sp: var(--s-3); padding: var(--sp); }
    .sf-id-card {
        display: flex;
        align-items: center;
        gap: var(--s-3);
        padding: var(--s-3);
        border-radius: max(0px, calc(var(--sf-r) - var(--sp)));
        background: var(--bg-soft);
        margin-bottom: var(--s-2);
    }
    .sf-id-tile {
        width: 40px;
        height: 40px;
        border-radius: var(--sf-ctl-r);
        background: var(--bg-surface);
        border: 1px solid var(--border-color);
        display: inline-grid;
        place-items: center;
        color: var(--text-secondary);
        font-size: 1rem;
        line-height: 1;
        flex: 0 0 auto;
    }
    [data-theme="dark"] .sf-id-tile { background: var(--bg-body); }
    .sf-id-name {
        font-size: 0.9375rem;
        font-weight: 700;
        line-height: 1.25;
        color: var(--text-primary);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .sf-id-meta {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        line-height: 1.4;
        color: var(--text-secondary);
        margin-top: 2px;
    }

    .sf-switch-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        padding: var(--s-3);
        border-radius: max(0px, calc(var(--sf-r) - var(--sp)));
        cursor: pointer;
        transition: background-color 0.15s var(--ease);
        margin: 0;
    }
    .sf-switch-row:hover { background: var(--bg-soft); }
    .sf-switch-title { display: block; font-size: 0.875rem; font-weight: 600; line-height: 1.3; color: var(--text-primary); }
    .sf-switch-sub {
        display: block;
        font-size: 0.75rem;
        line-height: 1.45;
        color: var(--text-tertiary);
        margin-top: 2px;
        text-wrap: pretty;
    }
    .sf-switch-row .form-switch { padding: 0; margin: 0; flex: 0 0 auto; }
    .sf-switch-row .form-switch .form-check-input { margin: 0; float: none; cursor: pointer; }
    [data-theme="dark"] .sf-switch-row .form-check-input:not(:checked) {
        background-color: var(--bg-body);
        border-color: var(--border-strong);
    }

    .sf-side-note {
        padding: var(--s-4);
        display: grid;
        gap: var(--s-3);
    }
    .sf-side-note p {
        margin: 0;
        font-size: 0.8125rem;
        line-height: 1.5;
        color: var(--text-secondary);
        max-width: 60ch;
        text-wrap: pretty;
    }
    .sf-side-link {
        height: 34px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: var(--s-2);
        border-radius: var(--sf-ctl-r);
        font-size: 0.8125rem;
    }

    @media (prefers-reduced-motion: reduce) {
        .sf-switch-row { transition: none; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$isEdit      = !empty($subject);
$rawErrors   = session('errors');
$fieldErrors = is_array($rawErrors) ? $rawErrors : (is_string($rawErrors) && $rawErrors !== '' ? [$rawErrors] : []);
$errOf       = static fn (string $f): ?string => isset($fieldErrors[$f]) && is_string($fieldErrors[$f]) ? $fieldErrors[$f] : null;

$hasOldInput      = session()->has('_ci_old_input');
$isEnabledChecked = $hasOldInput
    ? ((string) old('is_enabled') === '1')
    : ((string) ($subject->is_enabled ?? '1') === '1');

$selectedModule = old('module_id', $subject->module_id ?? request()->getGet('module_id') ?? '');
?>
<div class="sf">

<!-- Page Head -->
<div class="page-head rise">
    <div>
        <div class="eyebrow">Bank Soal · <?= $isEdit ? 'Subjek #' . (int) $subject->id : 'Subjek Baru' ?></div>
        <h1><?= $isEdit ? 'Edit Data Subjek' : 'Tambah Subjek Baru' ?></h1>
        <p class="sub">Kelola topik atau mata pelajaran di bawah modul induk sebagai wadah penyimpanan butir soal.</p>
    </div>
    <div class="actions">
        <a href="<?= base_url('/admin/subjects') ?>" class="btn btn-ghost btn-sm">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Kembali ke Subjek
        </a>
    </div>
</div>

<?php if (!empty($fieldErrors)): ?>
<div class="alert alert-danger sf-alert rise" role="alert">
    <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
    <div>
        <p class="sf-alert-title">Periksa kembali isian formulir</p>
        <ul>
            <?php foreach ($fieldErrors as $error): ?>
                <li><?= esc($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
<?php endif; ?>

<form action="<?= base_url('/admin/subjects/' . ($isEdit ? 'update/' . (int) $subject->id : 'store')) ?>" method="POST">
    <?= csrf_field() ?>

    <div class="sf-grid">

        <!-- Workspace utama -->
        <div class="sf-surface rise" style="--d:60ms">
            <section class="sf-sec" aria-labelledby="secSubjectTitle">
                <div class="sf-sec-head">
                    <p class="sf-kicker">
                        <i class="bi bi-<?= $isEdit ? 'pencil-square' : 'bookmark-plus' ?>" aria-hidden="true"></i>
                        <?= $isEdit ? 'Edit Data Subjek' : 'Detail Subjek Topik' ?>
                    </p>
                    <h2 class="sf-sec-title" id="secSubjectTitle">Identitas &amp; Penempatan Modul</h2>
                    <p class="sf-sec-desc">Tentukan modul induk, nama subjek yang ringkas, dan deskripsi cakupan materi.</p>
                </div>

                <div class="sf-fields">
                    <div class="sf-field">
                        <div class="sf-label-row">
                            <label for="module_id" class="form-label">Pilih Modul Induk<span class="sf-req" aria-hidden="true">*</span></label>
                        </div>
                        <select class="form-select<?= $errOf('module_id') ? ' is-invalid' : '' ?>"
                                id="module_id" name="module_id" required
                                <?= $errOf('module_id') ? 'aria-invalid="true" aria-describedby="err-module_id"' : '' ?>>
                            <option value="">-- Pilih Modul --</option>
                            <?php foreach ($modules as $mod): ?>
                                <option value="<?= (int) $mod->id ?>" <?= $selectedModule == $mod->id ? 'selected' : '' ?>>
                                    <?= esc($mod->name) ?><?= !empty($mod->archived_at) ? ' (Arsip)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($e = $errOf('module_id')): ?>
                            <div class="sf-err" id="err-module_id"><?= esc($e) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="sf-field">
                        <div class="sf-label-row">
                            <label for="name" class="form-label">Nama Subjek / Topik<span class="sf-req" aria-hidden="true">*</span></label>
                        </div>
                        <input type="text"
                               class="form-control<?= $errOf('name') ? ' is-invalid' : '' ?>"
                               id="name" name="name"
                               value="<?= esc(old('name', $subject->name ?? '')) ?>" required
                               placeholder="Contoh: Aljabar, Trigonometri"
                               <?= $errOf('name') ? 'aria-invalid="true" aria-describedby="err-name"' : '' ?>>
                        <?php if ($e = $errOf('name')): ?>
                            <div class="sf-err" id="err-name"><?= esc($e) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="sf-field">
                        <div class="sf-label-row">
                            <label for="description" class="form-label">Deskripsi</label>
                            <span class="sf-opt">opsional</span>
                        </div>
                        <textarea class="form-control<?= $errOf('description') ? ' is-invalid' : '' ?>"
                                  id="description" name="description" rows="3"
                                  placeholder="Keterangan opsional tentang subjek ini"
                                  <?= $errOf('description') ? 'aria-invalid="true" aria-describedby="err-description"' : '' ?>><?= esc(old('description', $subject->description ?? '')) ?></textarea>
                        <?php if ($e = $errOf('description')): ?>
                            <div class="sf-err" id="err-description"><?= esc($e) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <footer class="sf-foot">
                <span class="sf-foot-note"><span class="sf-req" aria-hidden="true">*</span> Wajib diisi</span>
                <div class="sf-foot-actions">
                    <a href="<?= base_url('/admin/subjects') ?>" class="btn btn-ghost">Batal</a>
                    <button type="submit" class="btn btn-accent">
                        <i class="bi bi-check2" aria-hidden="true"></i> Simpan Subjek
                    </button>
                </div>
            </footer>
        </div>

        <!-- Inspector kanan: Status & pintasan terkait -->
        <aside class="sf-rail rise" style="--d:120ms" aria-label="Status dan informasi subjek">
            <div class="sf-surface sf-side-pad">
                <?php if ($isEdit): ?>
                <div class="sf-id-card">
                    <div class="sf-id-tile" aria-hidden="true">
                        <i class="bi bi-bookmark"></i>
                    </div>
                    <div style="min-width: 0;">
                        <div class="sf-id-name"><?= esc($subject->name) ?></div>
                        <div class="sf-id-meta">ID #<?= (int) $subject->id ?></div>
                    </div>
                </div>
                <?php endif; ?>

                <label class="sf-switch-row" for="is_enabled">
                    <span>
                        <span class="sf-switch-title">Subjek Aktif</span>
                        <span class="sf-switch-sub">Jika dinonaktifkan, subjek ini dan semua soal di dalamnya tidak akan muncul dalam ujian.</span>
                    </span>
                    <span class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_enabled" name="is_enabled" value="1"
                               <?= $isEnabledChecked ? 'checked' : '' ?>>
                    </span>
                </label>
            </div>

            <?php if ($isEdit): ?>
            <div class="sf-surface sf-side-note">
                <p class="sf-kicker"><i class="bi bi-card-list" aria-hidden="true"></i> Bank Soal Terkait</p>
                <p>Kelola butir soal yang tersimpan di dalam subjek topik ini secara langsung.</p>
                <a href="<?= base_url('/admin/questions?subject_id=' . (int) $subject->id) ?>" class="btn btn-ghost sf-side-link">
                    <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> Lihat Soal Subjek Ini
                </a>
            </div>
            <?php endif; ?>
        </aside>

    </div>
</form>

</div>
<?= $this->endSection() ?>
