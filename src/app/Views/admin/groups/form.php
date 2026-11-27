<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?><?= $group ? 'Edit Grup' : 'Tambah Grup Baru' ?><?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       GROUP FORM (create & edit) — scoped tokens
       Spacing: 4 · 8 · 12 · 16 · 24 · 32
       Radius: micro 4px · control 8px · inner concentric · surface --gf-r
       ════════════════════════════════════════════════════════════ */
    .gf {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --gf-r: var(--radius-lg, 20px);
        --gf-ctl-r: 8px;
        --gf-micro-r: 4px;
        --gf-ctl-h: 38px;
        --gf-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .gf {
        --gf-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .gf-alert {
        border-radius: var(--gf-r);
        padding: var(--s-4) var(--s-5);
        margin-bottom: var(--s-5);
        display: flex;
        align-items: flex-start;
        gap: var(--s-3);
    }
    .gf-alert i { font-size: 1.0625rem; line-height: 1.4; flex: 0 0 auto; }
    .gf-alert-title { font-size: 0.875rem; font-weight: 700; line-height: 1.35; margin: 0 0 var(--s-1); }
    .gf-alert ul { margin: 0; padding-left: 1.1rem; font-size: 0.8125rem; line-height: 1.5; }

    /* Topologi asimetris: 8fr workspace + 4fr inspector */
    .gf-grid {
        display: grid;
        grid-template-columns: minmax(0, 8fr) minmax(min(100%, 300px), 4fr);
        gap: var(--s-5);
        align-items: start;
    }
    @media (max-width: 991.98px) {
        .gf-grid { grid-template-columns: minmax(0, 1fr); }
    }

    .gf-rail { display: grid; gap: var(--s-4); }

    .gf-surface {
        background: var(--bg-surface);
        border-radius: var(--gf-r);
        box-shadow: var(--gf-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .gf-surface { background: var(--bg-raised); }

    .gf-kicker {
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
    .gf-kicker i { font-size: 0.8125rem; line-height: 1; color: var(--text-secondary); }

    .gf-sec { padding: var(--s-5); }
    .gf-sec-head { margin-bottom: var(--s-4); }
    .gf-sec-title {
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        letter-spacing: -0.01em;
        color: var(--text-primary);
        margin: var(--s-1) 0 0;
        text-wrap: balance;
    }
    .gf-sec-desc {
        font-size: 0.8125rem;
        line-height: 1.5;
        color: var(--text-secondary);
        margin: var(--s-1) 0 0;
        max-width: 62ch;
        text-wrap: pretty;
    }

    .gf-fields {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: var(--s-4);
    }
    @media (max-width: 575.98px) {
        .gf-sec { padding: var(--s-4); }
    }

    .gf-label-row {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: var(--s-2);
        margin-bottom: 6px;
    }
    .gf-field .form-label {
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
        margin: 0;
    }
    .gf-req { color: var(--danger); margin-left: 2px; }
    .gf-opt {
        font-family: var(--mono);
        font-size: 0.6875rem;
        color: var(--text-tertiary);
    }

    .gf .form-control {
        border-radius: var(--gf-ctl-r);
        font-size: 0.875rem;
        line-height: 1.4;
    }
    .gf input.form-control {
        height: var(--gf-ctl-h);
        padding: 0 var(--s-3);
    }
    .gf textarea.form-control {
        min-height: 108px;
        padding: 10px var(--s-3);
        resize: vertical;
    }
    .gf .form-control.is-invalid {
        border-color: var(--danger);
        background-image: none;
    }
    .gf .form-control.is-invalid:focus {
        box-shadow: 0 0 0 3px var(--danger-soft);
    }

    .gf-err {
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
    .gf-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--s-3) var(--s-5);
        border-top: 1px solid var(--border-color);
        background: var(--bg-raised);
    }
    [data-theme="dark"] .gf-foot { background: var(--bg-soft); }
    .gf-foot-note { font-size: 0.75rem; color: var(--text-tertiary); }
    .gf-foot-actions { display: flex; align-items: center; gap: var(--s-2); margin-left: auto; }
    .gf-foot-actions .btn {
        height: var(--gf-ctl-h);
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        padding-inline: 14px 16px;
        border-radius: var(--gf-ctl-r);
        font-size: 0.875rem;
    }

    /* Inspector kanan */
    .gf-side-pad { --sp: var(--s-3); padding: var(--sp); }
    .gf-id-card {
        display: flex;
        align-items: center;
        gap: var(--s-3);
        padding: var(--s-3);
        border-radius: max(0px, calc(var(--gf-r) - var(--sp)));
        background: var(--bg-soft);
        margin-bottom: var(--s-2);
    }
    .gf-id-tile {
        width: 40px;
        height: 40px;
        border-radius: var(--gf-ctl-r);
        background: var(--bg-surface);
        border: 1px solid var(--border-color);
        display: inline-grid;
        place-items: center;
        color: var(--text-secondary);
        font-size: 1rem;
        line-height: 1;
        flex: 0 0 auto;
    }
    [data-theme="dark"] .gf-id-tile { background: var(--bg-body); }
    .gf-id-name {
        font-size: 0.9375rem;
        font-weight: 700;
        line-height: 1.25;
        color: var(--text-primary);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .gf-id-meta {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        line-height: 1.4;
        color: var(--text-secondary);
        margin-top: 2px;
    }

    .gf-switch-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        padding: var(--s-3);
        border-radius: max(0px, calc(var(--gf-r) - var(--sp)));
        cursor: pointer;
        transition: background-color 0.15s var(--ease);
        margin: 0;
    }
    .gf-switch-row:hover { background: var(--bg-soft); }
    .gf-switch-title { display: block; font-size: 0.875rem; font-weight: 600; line-height: 1.3; color: var(--text-primary); }
    .gf-switch-sub {
        display: block;
        font-size: 0.75rem;
        line-height: 1.45;
        color: var(--text-tertiary);
        margin-top: 2px;
        text-wrap: pretty;
    }
    .gf-switch-row .form-switch { padding: 0; margin: 0; flex: 0 0 auto; }
    .gf-switch-row .form-switch .form-check-input { margin: 0; float: none; cursor: pointer; }
    [data-theme="dark"] .gf-switch-row .form-check-input:not(:checked) {
        background-color: var(--bg-body);
        border-color: var(--border-strong);
    }

    .gf-side-note {
        padding: var(--s-4);
        display: grid;
        gap: var(--s-2);
    }
    .gf-side-note p {
        margin: 0;
        font-size: 0.8125rem;
        line-height: 1.5;
        color: var(--text-secondary);
        max-width: 60ch;
        text-wrap: pretty;
    }

    @media (prefers-reduced-motion: reduce) {
        .gf-switch-row { transition: none; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$isEdit      = !empty($group);
$rawErrors   = session('errors');
$fieldErrors = is_array($rawErrors) ? $rawErrors : (is_string($rawErrors) && $rawErrors !== '' ? [$rawErrors] : []);
$errOf       = static fn (string $f): ?string => isset($fieldErrors[$f]) && is_string($fieldErrors[$f]) ? $fieldErrors[$f] : null;

$hasOldInput     = session()->has('_ci_old_input');
$isActiveChecked = $hasOldInput
    ? ((string) old('is_active') === '1')
    : ((string) ($group->is_active ?? '1') === '1');
?>
<div class="gf">

<!-- Page Head -->
<div class="page-head rise">
    <div>
        <div class="eyebrow">Manajemen Grup &amp; Kelas · <?= $isEdit ? 'Grup #' . (int) $group->id : 'Grup Baru' ?></div>
        <h1><?= $isEdit ? 'Edit Data Grup' : 'Tambah Grup Baru' ?></h1>
        <p class="sub">Kelola kelompok kelas siswa atau MGMP guru untuk pembagian akses jadwal ujian.</p>
    </div>
    <div class="actions">
        <a href="<?= base_url('/admin/groups') ?>" class="btn btn-ghost btn-sm">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Kembali ke Grup
        </a>
    </div>
</div>

<?php if (!empty($fieldErrors)): ?>
<div class="alert alert-danger gf-alert rise" role="alert">
    <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
    <div>
        <p class="gf-alert-title">Periksa kembali isian formulir</p>
        <ul>
            <?php foreach ($fieldErrors as $error): ?>
                <li><?= esc($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
<?php endif; ?>

<form action="<?= base_url('/admin/groups/' . ($isEdit ? 'update/' . (int) $group->id : 'store')) ?>" method="POST">
    <?= csrf_field() ?>

    <div class="gf-grid">

        <!-- Workspace utama -->
        <div class="gf-surface rise" style="--d:60ms">
            <section class="gf-sec" aria-labelledby="secGroupTitle">
                <div class="gf-sec-head">
                    <p class="gf-kicker">
                        <i class="bi bi-<?= $isEdit ? 'pencil-square' : 'collection' ?>" aria-hidden="true"></i>
                        <?= $isEdit ? 'Edit Data Grup' : 'Identitas Grup' ?>
                    </p>
                    <h2 class="gf-sec-title" id="secGroupTitle">Informasi Kelas / Rombel</h2>
                    <p class="gf-sec-desc">Nama grup dipakai pada penjadwalan ujian, filter peserta, dan cetak kartu ujian.</p>
                </div>

                <div class="gf-fields">
                    <div class="gf-field">
                        <div class="gf-label-row">
                            <label for="name" class="form-label">Nama Grup<span class="gf-req" aria-hidden="true">*</span></label>
                        </div>
                        <input type="text"
                               class="form-control<?= $errOf('name') ? ' is-invalid' : '' ?>"
                               id="name" name="name"
                               value="<?= esc(old('name', $group->name ?? '')) ?>" required
                               placeholder="Contoh: Kelas X IPA 1, Guru Matematika"
                               <?= $errOf('name') ? 'aria-invalid="true" aria-describedby="err-name"' : '' ?>>
                        <?php if ($e = $errOf('name')): ?>
                            <div class="gf-err" id="err-name"><?= esc($e) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="gf-field">
                        <div class="gf-label-row">
                            <label for="description" class="form-label">Deskripsi</label>
                            <span class="gf-opt">opsional</span>
                        </div>
                        <textarea class="form-control<?= $errOf('description') ? ' is-invalid' : '' ?>"
                                  id="description" name="description" rows="3"
                                  placeholder="Keterangan opsional mengenai grup ini"
                                  <?= $errOf('description') ? 'aria-invalid="true" aria-describedby="err-description"' : '' ?>><?= esc(old('description', $group->description ?? '')) ?></textarea>
                        <?php if ($e = $errOf('description')): ?>
                            <div class="gf-err" id="err-description"><?= esc($e) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <footer class="gf-foot">
                <span class="gf-foot-note"><span class="gf-req" aria-hidden="true">*</span> Wajib diisi</span>
                <div class="gf-foot-actions">
                    <a href="<?= base_url('/admin/groups') ?>" class="btn btn-ghost">Batal</a>
                    <button type="submit" class="btn btn-accent">
                        <i class="bi bi-check2" aria-hidden="true"></i> Simpan Grup
                    </button>
                </div>
            </footer>
        </div>

        <!-- Inspector kanan -->
        <aside class="gf-rail rise" style="--d:120ms" aria-label="Status dan informasi grup">
            <div class="gf-surface gf-side-pad">
                <?php if ($isEdit): ?>
                <div class="gf-id-card">
                    <div class="gf-id-tile" aria-hidden="true">
                        <i class="bi bi-collection"></i>
                    </div>
                    <div style="min-width: 0;">
                        <div class="gf-id-name"><?= esc($group->name) ?></div>
                        <div class="gf-id-meta">ID #<?= (int) $group->id ?></div>
                    </div>
                </div>
                <?php endif; ?>

                <label class="gf-switch-row" for="is_active">
                    <span>
                        <span class="gf-switch-title">Grup Aktif</span>
                        <span class="gf-switch-sub">Jika dinonaktifkan, grup ini tidak akan muncul dalam opsi ujian.</span>
                    </span>
                    <span class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1"
                               <?= $isActiveChecked ? 'checked' : '' ?>>
                    </span>
                </label>
            </div>

            <div class="gf-surface gf-side-note">
                <p class="gf-kicker"><i class="bi bi-people" aria-hidden="true"></i> Keanggotaan</p>
                <p>Anggota siswa atau guru dapat ditautkan ke grup ini melalui formulir pengguna atau impor Excel siswa.</p>
            </div>
        </aside>

    </div>
</form>

</div>
<?= $this->endSection() ?>
