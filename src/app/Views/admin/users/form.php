<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?><?= $user ? 'Edit Pengguna' : 'Tambah Pengguna Baru' ?><?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       USER FORM (create & edit) — scoped tokens
       Spacing: 4 · 8 · 12 · 16 · 24 · 32
       Radius: micro 4px · control 8px · inner concentric · surface --uf-r · pill
       ════════════════════════════════════════════════════════════ */
    .uf {
        --s-1: 4px;  --s-2: 8px;  --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --uf-r: var(--radius-lg, 20px);
        --uf-ctl-r: 8px;
        --uf-micro-r: 4px;
        --uf-ctl-h: 38px;
        --uf-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .uf {
        --uf-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    #password::-ms-reveal,
    #password::-ms-clear { display: none; }

    /* Validation banner di puncak form */
    .uf-alert {
        border-radius: var(--uf-r);
        padding: var(--s-4) var(--s-5);
        margin-bottom: var(--s-5);
        display: flex;
        align-items: flex-start;
        gap: var(--s-3);
    }
    .uf-alert i { font-size: 1.0625rem; line-height: 1.4; flex: 0 0 auto; }
    .uf-alert-title { font-size: 0.875rem; font-weight: 700; line-height: 1.35; margin: 0 0 var(--s-1); }
    .uf-alert ul { margin: 0; padding-left: 1.1rem; font-size: 0.8125rem; line-height: 1.5; }

    /* Topologi asimetris: 8fr workspace + 4fr inspector */
    .uf-grid {
        display: grid;
        grid-template-columns: minmax(0, 8fr) minmax(min(100%, 300px), 4fr);
        gap: var(--s-5);
        align-items: start;
    }
    @media (max-width: 991.98px) {
        .uf-grid { grid-template-columns: minmax(0, 1fr); }
    }

    .uf-rail { display: grid; gap: var(--s-4); }

    .uf-surface {
        background: var(--bg-surface);
        border-radius: var(--uf-r);
        box-shadow: var(--uf-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .uf-surface { background: var(--bg-raised); }

    /* Micro-label & section header */
    .uf-kicker {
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
    .uf-kicker i { font-size: 0.8125rem; line-height: 1; color: var(--text-secondary); }

    .uf-sec { padding: var(--s-5); }
    .uf-sec + .uf-sec { border-top: 1px solid var(--border-color); }
    .uf-sec-head { margin-bottom: var(--s-4); }
    .uf-sec-title {
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        letter-spacing: -0.01em;
        color: var(--text-primary);
        margin: var(--s-1) 0 0;
    }
    .uf-sec-desc {
        font-size: 0.8125rem;
        line-height: 1.5;
        color: var(--text-secondary);
        margin: var(--s-1) 0 0;
        max-width: 62ch;
        text-wrap: pretty;
    }

    /* Field grid: intra-field gap (6px) < inter-field gap (16px) < inter-section (24px) */
    .uf-fields {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        column-gap: var(--s-4);
        row-gap: var(--s-4);
    }
    .uf-field.is-full { grid-column: 1 / -1; }
    @media (max-width: 575.98px) {
        .uf-fields { grid-template-columns: minmax(0, 1fr); }
        .uf-sec { padding: var(--s-4); }
    }

    .uf-label-row {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: var(--s-2);
        margin-bottom: 6px;
    }
    .uf-field .form-label {
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
        margin: 0;
    }
    .uf-req { color: var(--danger); margin-left: 2px; }
    .uf-opt {
        font-family: var(--mono);
        font-size: 0.6875rem;
        color: var(--text-tertiary);
    }
    .uf-gen-btn {
        border: 0;
        background: transparent;
        padding: 0;
        font-family: var(--mono);
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1.2;
        color: var(--brand-color);
        display: inline-flex;
        align-items: center;
        gap: var(--s-1);
        cursor: pointer;
    }
    .uf-gen-btn:hover { color: var(--brand-strong); text-decoration: underline; }
    .uf-gen-btn:focus-visible { outline: 2px solid var(--brand-ring); outline-offset: 2px; border-radius: var(--uf-micro-r); }

    .uf .form-control,
    .uf .form-select {
        height: var(--uf-ctl-h);
        padding: 0 var(--s-3);
        border-radius: var(--uf-ctl-r);
        font-size: 0.875rem;
        line-height: 1.35;
    }
    .uf .form-control.mono {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.84375rem;
    }
    .uf .form-control.is-invalid,
    .uf .form-select.is-invalid {
        border-color: var(--danger);
        background-image: none;
    }
    .uf .form-control.is-invalid:focus,
    .uf .form-select.is-invalid:focus {
        box-shadow: 0 0 0 3px var(--danger-soft);
    }

    /* Password wrapper: tombol mata konsentris R_btn = max(0, 8px − 4px) = 4px */
    .uf-pw-wrap { position: relative; }
    .uf-pw-wrap .form-control { padding-right: 40px; }
    .uf-pw-btn {
        position: absolute;
        top: 4px;
        right: 4px;
        bottom: 4px;
        width: 30px;
        display: inline-grid;
        place-items: center;
        padding: 0;
        border: 0;
        border-radius: max(0px, calc(var(--uf-ctl-r) - 4px));
        background: transparent;
        color: var(--text-tertiary);
        font-size: 0.9375rem;
        line-height: 1;
        cursor: pointer;
        transition: color 0.15s var(--ease), background-color 0.15s var(--ease);
    }
    .uf-pw-btn:hover { color: var(--text-primary); background: var(--bg-soft); }
    .uf-pw-btn:focus-visible { outline: 2px solid var(--brand-ring); outline-offset: 0; }

    .uf-hint {
        font-size: 0.75rem;
        line-height: 1.45;
        color: var(--text-tertiary);
        margin-top: 6px;
    }
    .uf-err {
        font-size: 0.75rem;
        font-weight: 500;
        line-height: 1.4;
        color: var(--danger);
        margin-top: 6px;
        display: flex;
        align-items: center;
        gap: var(--s-1);
    }

    /* Footer aksi menempel pada workspace — satu-satunya CTA utama di halaman */
    .uf-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--s-3) var(--s-5);
        border-top: 1px solid var(--border-color);
        background: var(--bg-raised);
    }
    [data-theme="dark"] .uf-foot { background: var(--bg-soft); }
    .uf-foot-note { font-size: 0.75rem; color: var(--text-tertiary); }
    .uf-foot-actions { display: flex; align-items: center; gap: var(--s-2); margin-left: auto; }
    .uf-foot-actions .btn {
        height: var(--uf-ctl-h);
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        padding-inline: 14px 16px;
        border-radius: var(--uf-ctl-r);
        font-size: 0.875rem;
    }

    /* ── Inspector: identitas & status ─────────────────── */
    .uf-side-pad { --sp: var(--s-3); padding: var(--sp); }
    .uf-id-card {
        display: flex;
        align-items: center;
        gap: var(--s-3);
        padding: var(--s-3);
        border-radius: max(0px, calc(var(--uf-r) - var(--sp)));
        background: var(--bg-soft);
        margin-bottom: var(--s-2);
    }
    .uf-id-card .avatar-tile {
        width: 40px;
        height: 40px;
        border-radius: var(--uf-ctl-r);
        font-size: 0.9375rem;
    }
    .uf-id-name {
        font-size: 0.9375rem;
        font-weight: 700;
        line-height: 1.25;
        color: var(--text-primary);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .uf-id-meta {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        line-height: 1.4;
        color: var(--text-secondary);
        display: flex;
        align-items: center;
        gap: var(--s-2);
        flex-wrap: wrap;
    }
    .uf-id-meta .sep { width: 3px; height: 3px; border-radius: 50%; background: var(--border-strong); }

    .uf-lock-note {
        display: flex;
        align-items: flex-start;
        gap: var(--s-2);
        padding: var(--s-2) var(--s-3);
        margin-bottom: var(--s-2);
        border-radius: max(0px, calc(var(--uf-r) - var(--sp)));
        background: var(--warn-soft);
        color: var(--warn);
        font-size: 0.75rem;
        font-weight: 500;
        line-height: 1.45;
    }
    .uf-lock-note i { font-size: 0.8125rem; line-height: 1.35; flex: 0 0 auto; }

    /* Switch row konsentris */
    .uf-switch-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        padding: var(--s-3);
        border-radius: max(0px, calc(var(--uf-r) - var(--sp)));
        cursor: pointer;
        transition: background-color 0.15s var(--ease);
        margin: 0;
    }
    .uf-switch-row:hover { background: var(--bg-soft); }
    .uf-switch-title { display: block; font-size: 0.875rem; font-weight: 600; line-height: 1.3; color: var(--text-primary); }
    .uf-switch-sub { display: block; font-size: 0.75rem; line-height: 1.4; color: var(--text-tertiary); margin-top: 2px; }
    .uf-switch-row .form-switch { padding: 0; margin: 0; flex: 0 0 auto; }
    .uf-switch-row .form-switch .form-check-input { margin: 0; float: none; }

    /* ── Inspector: keanggotaan grup ───────────────────── */
    .uf-grp-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-2);
        padding: var(--s-4) var(--s-4) var(--s-2);
    }
    .uf-grp-count {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        font-weight: 600;
        color: var(--text-secondary);
        padding: 2px var(--s-2);
        border-radius: 9999px;
        background: var(--bg-soft);
    }
    .uf-grp-sub {
        padding: 0 var(--s-4) var(--s-3);
        font-size: 0.75rem;
        line-height: 1.45;
        color: var(--text-tertiary);
    }
    .uf-grp-tools {
        display: flex;
        align-items: center;
        gap: var(--s-2);
        padding: 0 var(--s-3) var(--s-2);
    }
    .uf-grp-search { position: relative; flex: 1 1 auto; min-width: 0; }
    .uf-grp-search i {
        position: absolute; left: 10px; top: 50%; transform: translateY(-50%);
        font-size: 0.8125rem; color: var(--text-tertiary); pointer-events: none;
    }
    .uf-grp-search .form-control {
        height: 32px;
        padding-left: 30px;
        font-size: 0.8125rem;
        border-radius: max(0px, calc(var(--uf-r) - var(--s-3)));
    }
    .uf-grp-clear {
        border: 0; background: transparent; padding: var(--s-1) var(--s-2);
        font-size: 0.75rem; font-weight: 600; color: var(--text-secondary);
        border-radius: var(--uf-micro-r); cursor: pointer; white-space: nowrap;
    }
    .uf-grp-clear:hover { color: var(--text-primary); background: var(--bg-soft); }

    .uf-grp-list {
        --gl-p: var(--s-2);
        max-height: 280px;
        overflow-y: auto;
        padding: var(--gl-p);
        border-top: 1px solid var(--border-color);
        display: grid;
        gap: 2px;
    }
    .uf-grp-item {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: var(--s-2) var(--s-3);
        border-radius: max(0px, calc(var(--uf-r) - var(--gl-p)));
        font-size: 0.84375rem;
        font-weight: 500;
        line-height: 1.3;
        color: var(--text-primary);
        cursor: pointer;
        margin: 0;
        user-select: none;
        transition: background-color 0.12s var(--ease);
    }
    .uf-grp-item:hover { background: var(--bg-soft); }
    .uf-grp-item.is-checked,
    .uf-grp-item:has(.grp-cb:checked) {
        background: var(--brand-softer);
        color: var(--text-primary);
        font-weight: 600;
    }
    .uf-grp-item .form-check-input {
        margin: 0;
        width: 16px;
        height: 16px;
        border-radius: var(--uf-micro-r);
        flex: 0 0 auto;
        cursor: pointer;
    }
    [data-theme="dark"] .uf-grp-item .form-check-input:not(:checked) {
        background-color: var(--bg-body);
        border-color: var(--border-strong);
    }
    .uf-grp-item[hidden] { display: none !important; }
    .uf-grp-empty {
        padding: var(--s-4) var(--s-3);
        text-align: center;
        font-size: 0.8125rem;
        color: var(--text-tertiary);
    }

    @media (prefers-reduced-motion: reduce) {
        .uf-pw-btn, .uf-switch-row, .uf-grp-item { transition: none; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$isEdit      = !empty($user);
$rawErrors   = session('errors');
$fieldErrors = is_array($rawErrors) ? $rawErrors : [];
$errOf       = static fn (string $f): ?string => isset($fieldErrors[$f]) && is_string($fieldErrors[$f]) ? $fieldErrors[$f] : null;

$hasOldInput = session()->has('_ci_old_input');
$isActiveChecked = $hasOldInput
    ? ((string) old('is_active') === '1')
    : ((string) ($user->is_active ?? '1') === '1');

$selectedGroupIds = [];
if ($hasOldInput) {
    $oldGroups = old('groups');
    $selectedGroupIds = is_array($oldGroups) ? array_map('intval', $oldGroups) : [];
} elseif (!empty($userGroups) && is_array($userGroups)) {
    $selectedGroupIds = array_map('intval', $userGroups);
}
$selectedLookup = array_flip($selectedGroupIds);
$totalGroups    = is_array($allGroups ?? null) ? count($allGroups) : 0;

$fullName = $isEdit ? trim(($user->firstname ?? '') . ' ' . ($user->lastname ?? '')) : '';
$initial  = $isEdit ? strtoupper(substr(($user->firstname ?? '') !== '' ? $user->firstname : ($user->username ?? 'U'), 0, 1)) : '';
$lockedUntilTs = ($isEdit && !empty($user->locked_until)) ? strtotime((string) $user->locked_until) : false;
$isCurrentlyLocked = $lockedUntilTs !== false && $lockedUntilTs > time();
$isProtectedDemoAdmin = $isEdit && \App\Libraries\DemoMode::isProtectedPrimaryAdmin($user);
?>

<div class="uf">

<div class="page-head rise">
    <div>
        <div class="eyebrow">Manajemen Pengguna · <?= $isEdit ? 'ID #' . (int) $user->id : 'Akun Baru' ?></div>
        <h1><?= $isEdit ? 'Edit Pengguna' : 'Tambah Pengguna Baru' ?></h1>
        <p class="sub">Atur kredensial masuk, peran akses, biodata identitas, serta penugasan grup kelas.</p>
    </div>
    <div class="actions">
        <a href="<?= base_url('/admin/users') ?>" class="btn btn-ghost btn-sm">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Kembali
        </a>
    </div>
</div>

<?php if (!empty($fieldErrors)): ?>
<div class="alert alert-danger uf-alert rise" role="alert">
    <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
    <div>
        <p class="uf-alert-title">Periksa kembali isian formulir</p>
        <ul>
            <?php foreach ($fieldErrors as $error): ?>
                <li><?= esc($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
<?php endif; ?>

<form action="<?= base_url('/admin/users/' . ($isEdit ? 'update/' . (int) $user->id : 'store')) ?>" method="POST">
    <?= csrf_field() ?>

    <div class="uf-grid">

        <!-- Workspace utama: Kredensial + Biodata + Footer aksi -->
        <div class="uf-surface rise" style="--d:60ms">

            <section class="uf-sec" aria-labelledby="secAuthTitle">
                <div class="uf-sec-head">
                    <p class="uf-kicker"><i class="bi bi-shield-lock" aria-hidden="true"></i> Kredensial &amp; Hak Akses</p>
                    <h2 class="uf-sec-title" id="secAuthTitle">Akun Masuk</h2>
                    <p class="uf-sec-desc">Digunakan untuk autentikasi dan penentuan ruang akses di dalam aplikasi.</p>
                </div>

                <?php if ($isProtectedDemoAdmin): ?>
                <div class="alert alert-warning uf-alert mb-3" role="status">
                    <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
                    <div>
                        <p class="uf-alert-title">Mode Demo — Akun Administrator Utama Terkunci</p>
                        <div style="font-size: 0.8125rem; line-height: 1.5;">
                            Kata sandi, username, role, dan status aktif akun Administrator utama (ID #1) dilindungi dan tidak dapat diubah atau dihapus pada instans demo publik.
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <div class="uf-fields">
                    <div class="uf-field">
                        <div class="uf-label-row">
                            <label for="username" class="form-label">Username<span class="uf-req" aria-hidden="true">*</span></label>
                            <span class="uf-opt"><?= $isProtectedDemoAdmin ? 'terkunci' : 'min. 3 karakter' ?></span>
                        </div>
                        <input type="text"
                               class="form-control mono<?= $errOf('username') ? ' is-invalid' : '' ?>"
                               id="username" name="username" required minlength="3" maxlength="100"
                               autocomplete="off" spellcheck="false"
                               <?= $isProtectedDemoAdmin ? 'readonly ' : '' ?>
                               <?= $errOf('username') ? 'aria-invalid="true" aria-describedby="err-username"' : '' ?>
                               value="<?= esc(old('username', $user->username ?? '')) ?>">
                        <?php if ($e = $errOf('username')): ?>
                            <div class="uf-err" id="err-username"><?= esc($e) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="uf-field">
                        <div class="uf-label-row">
                            <label for="role" class="form-label">Role<span class="uf-req" aria-hidden="true">*</span></label>
                        </div>
                        <?php $curRole = (string) old('role', $user->role ?? 'siswa'); ?>
                        <?php if ($isProtectedDemoAdmin): ?>
                            <input type="hidden" name="role" value="admin">
                        <?php endif; ?>
                        <select class="form-select<?= $errOf('role') ? ' is-invalid' : '' ?>"
                                id="role" name="<?= $isProtectedDemoAdmin ? 'role_locked' : 'role' ?>" required
                                <?= $isProtectedDemoAdmin ? 'disabled ' : '' ?>
                                <?= $errOf('role') ? 'aria-invalid="true" aria-describedby="err-role"' : '' ?>>
                            <option value="siswa" <?= $curRole === 'siswa' ? 'selected' : '' ?>>Siswa (Peserta Ujian)</option>
                            <option value="guru" <?= $curRole === 'guru' ? 'selected' : '' ?>>Guru (Pembuat Soal &amp; Ujian)</option>
                            <option value="proctor" <?= $curRole === 'proctor' ? 'selected' : '' ?>>Proctor (Pengawas Ruangan)</option>
                            <option value="admin" <?= $curRole === 'admin' ? 'selected' : '' ?>>Admin (Pengelola Sistem)</option>
                        </select>
                        <?php if ($e = $errOf('role')): ?>
                            <div class="uf-err" id="err-role"><?= esc($e) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="uf-field">
                        <div class="uf-label-row">
                            <label for="password" class="form-label">
                                Password<?php if (!$isEdit): ?><span class="uf-req" aria-hidden="true">*</span><?php endif; ?>
                            </label>
                            <?php if (!$isProtectedDemoAdmin): ?>
                            <button type="button" class="uf-gen-btn" id="btnGenPw">
                                <i class="bi bi-shuffle" aria-hidden="true"></i> Isi acak
                            </button>
                            <?php else: ?>
                            <span class="uf-opt">terkunci</span>
                            <?php endif; ?>
                        </div>
                        <div class="uf-pw-wrap">
                            <input type="password"
                                   class="form-control mono<?= $errOf('password') ? ' is-invalid' : '' ?>"
                                   id="password" name="<?= $isProtectedDemoAdmin ? 'password_locked' : 'password' ?>" minlength="6" autocomplete="new-password"
                                   placeholder="<?= $isProtectedDemoAdmin ? 'Terkunci pada Mode Demo' : ($isEdit ? 'Biarkan kosong jika tetap' : 'Minimal 6 karakter') ?>"
                                   <?= $isProtectedDemoAdmin ? 'disabled ' : '' ?>
                                   <?= (!$isEdit && !$isProtectedDemoAdmin) ? 'required ' : '' ?><?= $errOf('password') ? 'aria-invalid="true" aria-describedby="err-password"' : 'aria-describedby="hint-password"' ?>>
                            <?php if (!$isProtectedDemoAdmin): ?>
                            <button type="button" class="uf-pw-btn toggle-password" data-target="password" aria-label="Tampilkan password" aria-pressed="false">
                                <i class="bi bi-eye" aria-hidden="true"></i>
                                <i class="bi bi-eye-slash d-none" aria-hidden="true"></i>
                            </button>
                            <?php endif; ?>
                        </div>
                        <?php if ($e = $errOf('password')): ?>
                            <div class="uf-err" id="err-password"><?= esc($e) ?></div>
                        <?php else: ?>
                            <div class="uf-hint" id="hint-password">
                                <?= $isProtectedDemoAdmin ? 'Perubahan kata sandi dinonaktifkan untuk Administrator utama pada mode demo.' : ($isEdit ? 'Kosongkan bila tidak ingin mengganti kata sandi saat ini.' : 'Minimal 6 karakter; gunakan "Isi acak" untuk sandi mudah baca.') ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="uf-field">
                        <div class="uf-label-row">
                            <label for="email" class="form-label">Email</label>
                            <span class="uf-opt">opsional</span>
                        </div>
                        <input type="email"
                               class="form-control<?= $errOf('email') ? ' is-invalid' : '' ?>"
                               id="email" name="email" maxlength="255"
                               placeholder="nama@sekolah.sch.id"
                               <?= $errOf('email') ? 'aria-invalid="true" aria-describedby="err-email"' : '' ?>
                               value="<?= esc(old('email', $user->email ?? '')) ?>">
                        <?php if ($e = $errOf('email')): ?>
                            <div class="uf-err" id="err-email"><?= esc($e) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <section class="uf-sec" aria-labelledby="secBioTitle">
                <div class="uf-sec-head">
                    <p class="uf-kicker"><i class="bi bi-person-vcard" aria-hidden="true"></i> Identitas &amp; Biodata</p>
                    <h2 class="uf-sec-title" id="secBioTitle">Profil Peserta / Staf</h2>
                    <p class="uf-sec-desc">Tercetak pada kartu peserta, daftar hadir, dan laporan hasil ujian.</p>
                </div>

                <div class="uf-fields">
                    <div class="uf-field">
                        <div class="uf-label-row">
                            <label for="firstname" class="form-label">Nama Depan</label>
                        </div>
                        <input type="text" class="form-control" id="firstname" name="firstname"
                               value="<?= esc(old('firstname', $user->firstname ?? '')) ?>">
                    </div>

                    <div class="uf-field">
                        <div class="uf-label-row">
                            <label for="lastname" class="form-label">Nama Belakang</label>
                            <span class="uf-opt">opsional</span>
                        </div>
                        <input type="text" class="form-control" id="lastname" name="lastname"
                               value="<?= esc(old('lastname', $user->lastname ?? '')) ?>">
                    </div>

                    <div class="uf-field">
                        <div class="uf-label-row">
                            <label for="registration_number" class="form-label">Nomor Registrasi / NISN / NIP</label>
                            <span class="uf-opt">unik</span>
                        </div>
                        <input type="text"
                               class="form-control mono<?= $errOf('registration_number') ? ' is-invalid' : '' ?>"
                               id="registration_number" name="registration_number" maxlength="100"
                               <?= $errOf('registration_number') ? 'aria-invalid="true" aria-describedby="err-reg"' : '' ?>
                               value="<?= esc(old('registration_number', $user->registration_number ?? '')) ?>">
                        <?php if ($e = $errOf('registration_number')): ?>
                            <div class="uf-err" id="err-reg"><?= esc($e) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="uf-field">
                        <div class="uf-label-row">
                            <label for="ssn" class="form-label">Nomor Identitas (NIK)</label>
                            <span class="uf-opt">unik</span>
                        </div>
                        <input type="text"
                               class="form-control mono<?= $errOf('ssn') ? ' is-invalid' : '' ?>"
                               id="ssn" name="ssn" maxlength="100"
                               <?= $errOf('ssn') ? 'aria-invalid="true" aria-describedby="err-ssn"' : '' ?>
                               value="<?= esc(old('ssn', $user->ssn ?? '')) ?>">
                        <?php if ($e = $errOf('ssn')): ?>
                            <div class="uf-err" id="err-ssn"><?= esc($e) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="uf-field">
                        <div class="uf-label-row">
                            <label for="birthplace" class="form-label">Tempat Lahir</label>
                            <span class="uf-opt">opsional</span>
                        </div>
                        <input type="text" class="form-control" id="birthplace" name="birthplace"
                               value="<?= esc(old('birthplace', $user->birthplace ?? '')) ?>">
                    </div>

                    <div class="uf-field">
                        <div class="uf-label-row">
                            <label for="birthdate" class="form-label">Tanggal Lahir</label>
                            <span class="uf-opt">opsional</span>
                        </div>
                        <input type="date" class="form-control mono" id="birthdate" name="birthdate"
                               value="<?= esc(old('birthdate', $user->birthdate ?? '')) ?>">
                    </div>
                </div>
            </section>

            <footer class="uf-foot">
                <span class="uf-foot-note"><span class="uf-req" aria-hidden="true">*</span> Wajib diisi</span>
                <div class="uf-foot-actions">
                    <a href="<?= base_url('/admin/users') ?>" class="btn btn-ghost">Batal</a>
                    <button type="submit" class="btn btn-accent">
                        <i class="bi bi-check2" aria-hidden="true"></i>
                        <?= $isEdit ? 'Simpan Perubahan' : 'Tambah Pengguna' ?>
                    </button>
                </div>
            </footer>
        </div>

        <!-- Inspector kanan: Status akun + Keanggotaan grup -->
        <aside class="uf-rail rise" style="--d:120ms" aria-label="Status dan keanggotaan grup">

            <div class="uf-surface uf-side-pad">
                <?php if ($isEdit): ?>
                <div class="uf-id-card">
                    <div class="avatar-tile ink" aria-hidden="true"><?= esc($initial) ?></div>
                    <div style="min-width: 0;">
                        <div class="uf-id-name"><?= esc($fullName !== '' ? $fullName : $user->username) ?></div>
                        <div class="uf-id-meta">
                            <span>@<?= esc($user->username) ?></span>
                            <?php if (!empty($user->last_login_at)): ?>
                                <span class="sep" aria-hidden="true"></span>
                                <span title="Login terakhir"><?= esc(date('d/m/y H:i', strtotime((string) $user->last_login_at))) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <?php if ($isCurrentlyLocked): ?>
                <div class="uf-lock-note" role="status">
                    <i class="bi bi-lock-fill" aria-hidden="true"></i>
                    <span>Akun sedang terkunci sementara hingga <strong class="mono"><?= esc(date('H:i', $lockedUntilTs)) ?></strong> karena batas percobaan login. Buka kunci tersedia dari daftar pengguna.</span>
                </div>
                <?php endif; ?>
                <?php endif; ?>

                <label class="uf-switch-row" for="is_active">
                    <span>
                        <span class="uf-switch-title">Akun Aktif</span>
                        <span class="uf-switch-sub"><?= $isProtectedDemoAdmin ? 'Terkunci aktif pada Mode Demo untuk Administrator utama.' : 'Nonaktifkan untuk menolak login tanpa menghapus riwayat nilai.' ?></span>
                    </span>
                    <span class="form-check form-switch">
                        <?php if ($isProtectedDemoAdmin): ?>
                            <input type="hidden" name="is_active" value="1">
                        <?php endif; ?>
                        <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="<?= $isProtectedDemoAdmin ? 'is_active_locked' : 'is_active' ?>" value="1"
                               <?= ($isProtectedDemoAdmin || $isActiveChecked) ? 'checked' : '' ?>
                               <?= $isProtectedDemoAdmin ? 'disabled' : '' ?>>
                    </span>
                </label>
            </div>

            <section class="uf-surface" aria-labelledby="secGroupsTitle">
                <div class="uf-grp-head">
                    <p class="uf-kicker" id="secGroupsTitle"><i class="bi bi-collection" aria-hidden="true"></i> Keanggotaan Grup</p>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="uf-gen-btn" id="btnQuickCreateGroup" title="Buat grup / kelas baru langsung tanpa meninggalkan form ini">
                            <i class="bi bi-plus-circle" aria-hidden="true"></i> Grup Baru
                        </button>
                        <span class="uf-grp-count" id="grpSelectedCount"><?= count($selectedGroupIds) ?> / <?= $totalGroups ?></span>
                    </div>
                </div>
                <p class="uf-grp-sub mb-0">Menentukan daftar ujian yang tampil pada akun pengguna ini.</p>

                <div class="uf-grp-tools<?= $totalGroups <= 5 ? ' d-none' : '' ?>" id="grpToolsWrap">
                    <label class="uf-grp-search mb-0">
                        <span class="visually-hidden">Filter nama grup</span>
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <input type="search" class="form-control" id="grpFilterInput" placeholder="Cari grup / kelas…" autocomplete="off">
                    </label>
                    <button type="button" class="uf-grp-clear<?= empty($selectedGroupIds) ? ' d-none' : '' ?>" id="btnClearGroups">Reset</button>
                </div>

                <div class="uf-grp-list" id="grpList">
                    <div class="uf-grp-empty<?= $totalGroups > 0 ? ' d-none' : '' ?>" id="grpNoneEmpty">Belum ada grup aktif yang tersedia.</div>
                    <?php foreach ($allGroups as $group):
                        $gid = (int) $group->id;
                        $isChecked = isset($selectedLookup[$gid]);
                    ?>
                        <label class="uf-grp-item<?= $isChecked ? ' is-checked' : '' ?>"
                               for="group_<?= $gid ?>"
                               data-group-name="<?= esc(strtolower((string) $group->name), 'attr') ?>">
                            <input class="form-check-input grp-cb" type="checkbox" name="groups[]"
                                   value="<?= $gid ?>" id="group_<?= $gid ?>" <?= $isChecked ? 'checked' : '' ?>>
                            <span><?= esc($group->name) ?></span>
                        </label>
                    <?php endforeach; ?>
                    <div class="uf-grp-empty d-none" id="grpFilterEmpty">Tidak ada grup yang cocok.</div>
                </div>
            </section>

        </aside>

    </div>
</form>

</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<?php include __DIR__ . '/../../layouts/_password_toggle.php'; ?>
<script>
(function () {
    'use strict';

    // Generator sandi mudah baca (tanpa I/O/0/1) — langsung menampilkan teks agar bisa dicatat/disalin
    var genBtn = document.getElementById('btnGenPw');
    var pwInput = document.getElementById('password');
    if (genBtn && pwInput) {
        genBtn.addEventListener('click', function () {
            var letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
            var digits  = '23456789';
            var buf = new Uint32Array(6);
            (window.crypto || window.msCrypto).getRandomValues(buf);
            var out = '';
            for (var i = 0; i < 3; i++) out += letters[buf[i] % letters.length];
            for (var j = 3; j < 6; j++) out += digits[buf[j] % digits.length];
            pwInput.value = out;
            if (pwInput.type === 'password') {
                var toggle = document.querySelector('.toggle-password[data-target="password"]');
                if (toggle) toggle.click();
                else pwInput.type = 'text';
            }
            pwInput.focus();
            pwInput.select();
        });
    }

    // Checklist grup: sinkronkan penghitung + filter + quick-create grup AJAX tanpa keluar form
    var list = document.getElementById('grpList');
    if (!list) return;
    var countEl = document.getElementById('grpSelectedCount');
    var clearBtn = document.getElementById('btnClearGroups');
    var filterInput = document.getElementById('grpFilterInput');
    var filterEmpty = document.getElementById('grpFilterEmpty');
    var noneEmpty = document.getElementById('grpNoneEmpty');
    var toolsWrap = document.getElementById('grpToolsWrap');
    var quickBtn = document.getElementById('btnQuickCreateGroup');
    var csrfName = '<?= esc(csrf_token(), 'js') ?>';
    var csrfHash = '<?= esc(csrf_hash(), 'js') ?>';

    function getGroupCheckboxes() {
        return Array.prototype.slice.call(list.querySelectorAll('.grp-cb'));
    }

    function syncGroups() {
        var cbs = getGroupCheckboxes();
        var checked = 0;
        cbs.forEach(function (cb) {
            if (cb.checked) checked++;
            var row = cb.closest('.uf-grp-item');
            if (row) row.classList.toggle('is-checked', cb.checked);
        });
        if (countEl) countEl.textContent = checked + ' / ' + cbs.length;
        if (clearBtn) clearBtn.classList.toggle('d-none', checked === 0);
        if (noneEmpty) noneEmpty.classList.toggle('d-none', cbs.length > 0);
        if (toolsWrap) toolsWrap.classList.toggle('d-none', cbs.length <= 5 && checked === 0);
    }

    list.addEventListener('change', function (e) {
        if (e.target && e.target.classList && e.target.classList.contains('grp-cb')) {
            syncGroups();
        }
    });

    if (clearBtn) {
        clearBtn.addEventListener('click', function () {
            getGroupCheckboxes().forEach(function (cb) { cb.checked = false; });
            syncGroups();
        });
    }

    if (filterInput) {
        filterInput.addEventListener('input', function () {
            var q = (filterInput.value || '').trim().toLowerCase();
            var visible = 0;
            getGroupCheckboxes().forEach(function (cb) {
                var row = cb.closest('.uf-grp-item');
                if (!row) return;
                var match = q === '' || (row.getAttribute('data-group-name') || '').indexOf(q) !== -1;
                row.hidden = !match;
                if (match) visible++;
            });
            if (filterEmpty) filterEmpty.classList.toggle('d-none', visible > 0);
        });
    }

    if (quickBtn) {
        quickBtn.addEventListener('click', async function () {
            var groupName = '';
            if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
                var res = await Swal.fire({
                    title: 'Buat Grup / Kelas Baru',
                    input: 'text',
                    inputLabel: 'Nama Grup / Kelas',
                    inputPlaceholder: 'Contoh: XII IPA 3 atau Kelas 9A',
                    showCancelButton: true,
                    confirmButtonText: 'Buat & Pilih',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#0e8a6b',
                    inputValidator: function (value) {
                        if (!value || !value.trim()) return 'Nama grup wajib diisi.';
                    }
                });
                if (!res.isConfirmed) return;
                groupName = String(res.value || '').trim();
            } else {
                var typed = window.prompt('Masukkan nama grup / kelas baru:');
                if (!typed || !typed.trim()) return;
                groupName = typed.trim();
            }

            try {
                var fd = new FormData();
                fd.append(csrfName, csrfHash);
                fd.append('name', groupName);

                var resp = await fetch('<?= base_url('/admin/groups/quick-store') ?>', {
                    method: 'POST',
                    body: fd,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                var data = await resp.json().catch(function () { return {}; });
                if (data.csrf_token) {
                    csrfHash = data.csrf_token;
                    document.querySelectorAll('input[name="' + csrfName + '"]').forEach(function (el) {
                        el.value = csrfHash;
                    });
                }
                if (!resp.ok || data.status !== 'success' || !data.group) {
                    throw new Error(data.message || 'Gagal membuat grup baru.');
                }

                var gid = String(data.group.id);
                var gname = String(data.group.name);
                var existingCb = document.getElementById('group_' + gid);
                if (existingCb) {
                    existingCb.checked = true;
                } else {
                    var label = document.createElement('label');
                    label.className = 'uf-grp-item is-checked';
                    label.setAttribute('for', 'group_' + gid);
                    label.setAttribute('data-group-name', gname.toLowerCase());

                    var cb = document.createElement('input');
                    cb.className = 'form-check-input grp-cb';
                    cb.type = 'checkbox';
                    cb.name = 'groups[]';
                    cb.value = gid;
                    cb.id = 'group_' + gid;
                    cb.checked = true;

                    var span = document.createElement('span');
                    span.textContent = gname;

                    label.appendChild(cb);
                    label.appendChild(span);
                    if (filterEmpty) {
                        list.insertBefore(label, filterEmpty);
                    } else {
                        list.appendChild(label);
                    }
                }
                syncGroups();

                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'success',
                        title: data.message || 'Grup ditambahkan',
                        showConfirmButton: false,
                        timer: 2200
                    });
                }
            } catch (err) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({ icon: 'error', title: 'Gagal', text: err.message || 'Tidak dapat membuat grup baru.' });
                } else {
                    alert(err.message || 'Tidak dapat membuat grup baru.');
                }
            }
        });
    }
})();
</script>
<?= $this->endSection() ?>
