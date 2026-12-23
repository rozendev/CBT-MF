<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Manajemen Pengguna<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       USERS — scoped tokens (tidak mengubah token global layout)
       Spacing: 4 · 8 · 12 · 16 · 24 · 32 · Radius: 4 · 8 · surface · pill
       ════════════════════════════════════════════════════════════ */
    .users {
        --s-1: 4px;  --s-2: 8px;  --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --u-r: var(--radius-lg, 20px);
        --u-ctl-r: 8px;
        --u-ctl-h: 36px;
        --u-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .users { --u-shadow: 0 0 0 1px var(--border-color), inset 0 1px 0 rgba(255, 255, 255, 0.04); }

    .u-surface {
        background: var(--bg-surface);
        border-radius: var(--u-r);
        box-shadow: var(--u-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .u-surface { background: var(--bg-raised); }

    /* ── Toolbar: segmented role + search ─────────────── */
    .u-toolbar {
        --tb-p: var(--s-2);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--tb-p);
        margin-bottom: var(--s-5);
    }
    .seg {
        /* Radius konsentris terhadap toolbar: R − padding */
        --seg-r: max(0px, calc(var(--u-r) - var(--tb-p)));
        --seg-p: 3px;
        position: relative;
        display: inline-flex;
        gap: 2px;
        padding: var(--seg-p);
        background: var(--bg-soft);
        border-radius: var(--seg-r);
        overflow-x: auto;
        max-width: 100%;
        scrollbar-width: none;
    }
    .seg::-webkit-scrollbar { display: none; }
    .seg-thumb {
        position: absolute;
        top: var(--seg-p);
        left: 0;
        height: 30px;
        width: var(--tw, 0px);
        transform: translate3d(var(--tx, 0px), 0, 0);
        border-radius: max(0px, calc(var(--seg-r) - var(--seg-p)));
        background: var(--bg-surface);
        box-shadow: 0 0 0 1px var(--border-color), 0 1px 2px rgba(16, 24, 40, 0.06);
        pointer-events: none;
        z-index: 0;
        opacity: 0;
        transition: transform 0.24s var(--ease), width 0.24s var(--ease);
    }
    [data-theme="dark"] .seg-thumb { background: var(--bg-body); }
    .seg.has-thumb .seg-thumb { opacity: 1; }
    .seg.no-anim .seg-thumb { transition: none; }
    .seg a {
        position: relative;
        z-index: 1;
        display: inline-flex;
        align-items: center;
        height: 30px;
        padding-inline: var(--s-3);
        border-radius: max(0px, calc(var(--seg-r) - var(--seg-p)));
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-secondary);
        text-decoration: none;
        white-space: nowrap;
        transition: color 0.15s var(--ease), background-color 0.15s var(--ease);
    }
    .seg a:hover { color: var(--text-primary); }
    .seg a:focus-visible { outline: 2px solid var(--brand-ring); outline-offset: -2px; }
    .seg a[aria-current="page"] {
        background: var(--bg-surface);
        color: var(--text-primary);
        box-shadow: 0 0 0 1px var(--border-color), 0 1px 2px rgba(16, 24, 40, 0.06);
    }
    [data-theme="dark"] .seg a[aria-current="page"] { background: var(--bg-body); }
    .seg.has-thumb a[aria-current="page"] {
        background: transparent;
        box-shadow: none;
    }

    #usersAsyncRegion { transition: opacity 0.15s var(--ease); }
    #usersAsyncRegion.is-loading { opacity: 0.55; pointer-events: none; }

    .u-search { display: flex; align-items: center; gap: var(--s-2); flex: 1 1 280px; justify-content: flex-end; }
    .u-search-field { position: relative; flex: 0 1 340px; min-width: 0; }
    .u-search-field i {
        position: absolute; left: var(--s-3); top: 50%; transform: translateY(-50%);
        font-size: 0.875rem; line-height: 1; color: var(--text-tertiary); pointer-events: none;
    }
    .u-search-field .form-control {
        height: var(--u-ctl-h);
        padding: 0 var(--s-3) 0 calc(var(--s-3) + 14px + var(--s-2));
        border-radius: max(0px, calc(var(--u-r) - var(--tb-p) - 2px));
        font-size: 0.875rem;
    }
    .u-search .btn { height: var(--u-ctl-h); display: inline-flex; align-items: center; gap: var(--s-2); padding-inline: 12px 14px; font-size: 0.8125rem; }

    /* ── List card ─────────────────────────────────────── */
    .u-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        min-height: 60px;
        padding: var(--s-3) var(--s-5);
        border-bottom: 1px solid var(--border-color);
    }
    .u-title { display: flex; align-items: baseline; gap: var(--s-2); margin: 0; font-size: 1rem; font-weight: 700; line-height: 1.25; color: var(--text-primary); }
    .u-count { font-family: var(--mono); font-variant-numeric: tabular-nums; font-size: 0.8125rem; font-weight: 500; color: var(--text-tertiary); }
    .u-bulk { display: flex; align-items: center; gap: var(--s-2); }
    .u-bulk .btn { height: 32px; display: inline-flex; align-items: center; padding-inline: 10px 12px; font-size: 0.8125rem; }
    .u-bulk .num { font-variant-numeric: tabular-nums; }

    /* Tabel operasional: densitas kompak */
    .u-table { margin: 0; }
    .u-table thead th {
        padding: 10px var(--s-4);
        font-size: 0.6875rem;
        letter-spacing: 0.06em;
        background: var(--bg-raised) !important;
    }
    [data-theme="dark"] .u-table thead th { background: var(--bg-soft) !important; }
    .u-table td { padding: 10px var(--s-4); }
    .u-table th:first-child, .u-table td:first-child { width: 48px; padding-left: var(--s-5); padding-right: 0; }
    .u-table th:last-child, .u-table td:last-child { padding-right: var(--s-5); }
    .u-table .form-check-input { margin: 0; width: 16px; height: 16px; border-radius: 4px; cursor: pointer; }
    [data-theme="dark"] .u-table .form-check-input:not(:checked) { background-color: var(--bg-body); border-color: var(--border-strong); }
    .u-table tbody tr:has(.user-checkbox:checked) > * { background-color: var(--brand-softer) !important; }

    .who { display: flex; align-items: center; gap: var(--s-3); min-width: 0; }
    .who .avatar-tile { width: 32px; height: 32px; border-radius: var(--u-ctl-r); font-size: 0.8125rem; }
    .who-name { font-size: 0.875rem; font-weight: 600; line-height: 1.3; color: var(--text-primary); }
    .who-meta {
        display: flex; align-items: center; gap: var(--s-2); flex-wrap: wrap;
        font-size: 0.75rem; line-height: 1.35; color: var(--text-tertiary);
    }
    .who-meta .mono { color: var(--text-secondary); }
    .who-meta .sep { width: 3px; height: 3px; border-radius: 50%; background: var(--border-strong); }

    /* Role: struktural → netral, bukan pelangi warna */
    .role-tag {
        display: inline-flex; align-items: center; gap: 6px;
        font-size: 0.8125rem; font-weight: 500; line-height: 1.3;
        color: var(--text-secondary);
        white-space: nowrap;
    }
    .role-tag i { font-size: 0.875rem; line-height: 1; color: var(--text-tertiary); }
    .role-tag.is-admin { color: var(--text-primary); font-weight: 600; }
    .role-tag.is-admin i { color: var(--text-primary); }

    .grp-list { display: flex; flex-wrap: wrap; gap: var(--s-1); }
    .grp {
        display: inline-flex; align-items: center;
        height: 22px; padding-inline: var(--s-2);
        border: 1px solid var(--border-color);
        border-radius: 4px;
        font-size: 0.75rem; line-height: 1; color: var(--text-secondary);
        white-space: nowrap; max-width: 16ch; overflow: hidden; text-overflow: ellipsis;
    }
    .grp.more { font-family: var(--mono); font-variant-numeric: tabular-nums; color: var(--text-tertiary); }

    /* Status: warna semantik hanya untuk sinyal */
    .st { display: inline-flex; align-items: center; gap: var(--s-2); font-size: 0.8125rem; font-weight: 500; line-height: 1.3; white-space: nowrap; }
    .st-dot { width: 6px; height: 6px; border-radius: 50%; flex: 0 0 auto; }
    .st.ok { color: var(--text-primary); }
    .st.ok .st-dot { background: var(--ok); box-shadow: 0 0 0 3px var(--ok-soft); }
    .st.off { color: var(--text-tertiary); }
    .st.off .st-dot { background: var(--border-strong); }
    .st.lock { color: var(--warn); }
    .st.lock i { font-size: 0.75rem; line-height: 1; }

    /* Aksi baris: tombol ikon seragam, warna hanya saat intent */
    .row-actions { display: inline-flex; align-items: center; justify-content: flex-end; gap: 2px; }
    .icon-btn {
        width: 32px; height: 32px;
        display: inline-grid; place-items: center;
        padding: 0;
        border: 1px solid transparent;
        border-radius: var(--u-ctl-r);
        background: transparent;
        color: var(--text-tertiary);
        font-size: 0.9375rem; line-height: 1;
        text-decoration: none;
        cursor: pointer;
        transition: color 0.15s var(--ease), background-color 0.15s var(--ease), border-color 0.15s var(--ease);
    }
    .icon-btn:hover { color: var(--text-primary); background: var(--bg-soft); }
    .icon-btn:focus-visible { outline: 2px solid var(--brand-ring); outline-offset: 1px; }
    .icon-btn:disabled { opacity: 0.5; cursor: progress; }
    .icon-btn.is-danger:hover { color: var(--danger); background: var(--danger-soft); }
    .icon-btn.is-warn { color: var(--warn); border-color: color-mix(in srgb, var(--warn) 35%, transparent); background: var(--warn-soft); }
    .icon-btn.is-warn:hover { color: var(--warn); border-color: var(--warn); }

    .u-foot {
        display: flex; align-items: center; justify-content: space-between; gap: var(--s-3); flex-wrap: wrap;
        padding: var(--s-3) var(--s-5);
        border-top: 1px solid var(--border-color);
    }
    .u-foot .range { font-family: var(--mono); font-variant-numeric: tabular-nums; font-size: 0.75rem; color: var(--text-tertiary); }
    .u-foot .pagination { margin: 0; }
    .u-foot .page-link { font-variant-numeric: tabular-nums; min-width: 32px; text-align: center; border-radius: var(--u-ctl-r) !important; }

    .u-group-wrap {
        flex: 0 0 auto;
        width: 175px;
    }
    .u-group-wrap .form-select {
        height: var(--u-ctl-h);
        border-radius: max(0px, calc(var(--u-r) - var(--tb-p)));
        font-size: 0.8125rem;
        width: 100%;
    }
    .u-group-wrap .select2-container { width: 100% !important; }
    .u-group-wrap .select2-container--bootstrap-5 .select2-selection {
        min-height: var(--u-ctl-h);
        height: var(--u-ctl-h);
        padding: 0 2rem 0 0.7rem;
        font-size: 0.8125rem;
        border-radius: max(0px, calc(var(--u-r) - var(--tb-p)));
    }

    @media (max-width: 767.98px) {
        .u-search { justify-content: stretch; }
        .u-search-field, .u-group-wrap { flex: 1 1 100%; width: 100%; }
        .u-head, .u-foot { padding-inline: var(--s-4); }
        .u-table th:first-child, .u-table td:first-child { padding-left: var(--s-4); }
        .u-table th:last-child, .u-table td:last-child { padding-right: var(--s-4); }
    }
    @media (prefers-reduced-motion: reduce) {
        .seg a, .seg-thumb, .icon-btn, #usersAsyncRegion { transition: none; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$roleTabs = [
    ''        => 'Semua',
    'siswa'   => 'Siswa',
    'guru'    => 'Guru',
    'proctor' => 'Proctor',
    'admin'   => 'Admin',
];
$activeRole  = array_key_exists((string) ($role ?? ''), $roleTabs) ? (string) ($role ?? '') : '';
$groupFilter = (string) ($groupFilter ?? '');
$roleUrl = static function (string $r) use ($search, $groupFilter): string {
    $q = array_filter([
        'role'         => $r,
        'search'       => (string) ($search ?? ''),
        'group_filter' => $groupFilter,
    ], static fn ($v) => $v !== '');
    return base_url('/admin/users') . ($q ? '?' . http_build_query($q) : '');
};
$roleIcon = [
    'admin'   => 'bi-shield-lock',
    'guru'    => 'bi-person-workspace',
    'proctor' => 'bi-eye',
    'siswa'   => 'bi-mortarboard',
];
$totalUsers = $pager ? (int) $pager->getTotal() : count($users);
$fmtNum = static fn ($n): string => number_format((int) $n, 0, ',', '.');
$lockedUsers = [];
?>
<div class="users">

<!-- Page Head -->
<div class="page-head rise">
    <div>
        <div class="eyebrow">Manajemen Pengguna</div>
        <h1>Pengguna</h1>
        <p class="sub">Kelola akun admin, guru, proctor, dan siswa — filter, impor massal, atau cetak kartu ujian.</p>
    </div>
    <div class="actions">
        <button type="button" class="btn btn-ghost btn-sm" onclick="openBulkPasswordModal('group')">
            <i class="bi bi-key me-1" aria-hidden="true"></i> Generate Sandi
        </button>
        <button type="button" class="btn btn-ghost btn-sm" data-bs-toggle="modal" data-bs-target="#importModal">
            <i class="bi bi-file-earmark-arrow-up me-1" aria-hidden="true"></i> Import
        </button>
        <a href="<?= base_url('/admin/users/print-cards') ?>" class="btn btn-ghost btn-sm">
            <i class="bi bi-printer me-1" aria-hidden="true"></i> Cetak Kartu
        </a>
        <a href="<?= base_url('/admin/users/create') ?>" class="btn btn-accent btn-sm">
            <i class="bi bi-person-plus me-1" aria-hidden="true"></i> Tambah Pengguna
        </a>
    </div>
</div>

<!-- Toolbar: filter role (segmented) + pencarian -->
<div class="u-surface u-toolbar rise" style="--d:60ms">
    <nav class="seg no-anim" id="roleSegNav" aria-label="Filter role">
        <span class="seg-thumb" id="roleSegThumb" aria-hidden="true"></span>
        <?php foreach ($roleTabs as $key => $label): ?>
            <a href="<?= esc($roleUrl($key), 'attr') ?>" data-role="<?= esc($key, 'attr') ?>"<?= $activeRole === $key ? ' aria-current="page"' : '' ?>><?= esc($label) ?></a>
        <?php endforeach; ?>
    </nav>

    <form action="<?= base_url('/admin/users') ?>" method="GET" class="u-search" id="usersSearchForm" role="search">
        <input type="hidden" name="role" id="usersRoleInput" value="<?= esc($activeRole) ?>"<?= $activeRole === '' ? ' disabled' : '' ?>>
        <div class="u-group-wrap">
            <select id="usersGroupSelect" name="group_filter" class="form-select" aria-label="Filter berdasarkan grup">
                <option value="">Semua Grup</option>
                <option value="none" <?= $groupFilter === 'none' ? 'selected' : '' ?>>Tanpa Grup</option>
                <?php foreach ($allGroups as $g): ?>
                    <option value="<?= (int) $g->id ?>" <?= $groupFilter === (string) $g->id ? 'selected' : '' ?>>
                        <?= esc($g->name) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <label class="u-search-field mb-0">
            <span class="visually-hidden">Cari pengguna</span>
            <i class="bi bi-search" aria-hidden="true"></i>
            <input type="search" class="form-control" id="usersSearchInput" name="search" value="<?= esc($search ?? '') ?>" placeholder="Cari username, nama, email…" autocomplete="off">
        </label>
        <button type="submit" class="btn btn-ghost">Cari</button>
        <a href="<?= base_url('/admin/users') ?>" id="usersResetLink" data-users-reset class="btn btn-link text-decoration-none<?= (empty($search) && empty($role) && $groupFilter === '') ? ' d-none' : '' ?>" style="color: var(--text-secondary);">Reset</a>
    </form>
</div>

<div id="usersAsyncRegion">
<form action="<?= base_url('/admin/users/bulk-delete') ?>" method="POST" id="bulkDeleteForm">
    <?= csrf_field() ?>
    <section class="u-surface rise" style="--d:120ms" aria-labelledby="usersListTitle">
        <header class="u-head">
            <h2 class="u-title" id="usersListTitle">
                <?= $activeRole !== '' ? esc($roleTabs[$activeRole]) : 'Daftar Pengguna' ?>
                <span class="u-count"><?= $fmtNum($totalUsers) ?></span>
            </h2>
            <div class="u-bulk">
                <button type="button" class="btn btn-ghost d-none" id="btnBulkAssignGroup" onclick="openBulkAssignGroupModal()">
                    <i class="bi bi-collection me-1" aria-hidden="true"></i> Masukkan ke Grup (<span id="bulkGrpCount" class="num">0</span>)
                </button>
                <button type="button" class="btn btn-ghost d-none" id="btnBulkResetPw" onclick="openBulkPasswordModal('selected')">
                    <i class="bi bi-key me-1" aria-hidden="true"></i> Reset Sandi (<span id="bulkPwCount" class="num">0</span>)
                </button>
                <button type="button" class="btn btn-danger-soft d-none" id="btnBulkDelete" onclick="confirmBulkDelete()">
                    <i class="bi bi-trash me-1" aria-hidden="true"></i> Hapus (<span id="bulkCount" class="num">0</span>)
                </button>
            </div>
        </header>

        <div class="table-responsive" style="border-radius: 0;">
            <table class="table table-hover align-middle u-table">
                <thead>
                    <tr>
                        <th scope="col">
                            <input class="form-check-input" type="checkbox" id="checkAll" aria-label="Pilih semua pengguna di halaman ini">
                        </th>
                        <th scope="col">Pengguna</th>
                        <th scope="col">Role</th>
                        <th scope="col">Grup</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($users)): ?>
                        <tr>
                            <td colspan="6">
                                <div class="empty">
                                    <div class="empty-icon"><i class="bi bi-person-x" aria-hidden="true"></i></div>
                                    <h6>Tidak ada pengguna ditemukan</h6>
                                    <p>Coba ubah kata kunci pencarian atau filter role, atau buat akun pengguna baru.</p>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($users as $user): ?>
                            <?php
                                $fullName = trim(($user->firstname ?? '') . ' ' . ($user->lastname ?? ''));
                                $canSelect = $user->id != 1 && $user->id != session('user_id');
                                if ($user->is_locked) {
                                    $lockedUsers[] = (int) $user->id;
                                }
                            ?>
                            <tr>
                                <td>
                                    <?php if ($canSelect): ?>
                                        <input class="form-check-input user-checkbox" type="checkbox" name="user_ids[]" value="<?= (int) $user->id ?>" aria-label="Pilih <?= esc($user->username, 'attr') ?>">
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="who">
                                        <div class="avatar-tile ink" aria-hidden="true">
                                            <?= esc(strtoupper(substr($user->firstname ?: $user->username, 0, 1))) ?>
                                        </div>
                                        <div style="min-width:0;">
                                            <div class="who-name"><?= esc($fullName !== '' ? $fullName : $user->username) ?></div>
                                            <div class="who-meta">
                                                <span class="mono">@<?= esc($user->username) ?></span>
                                                <?php if (!empty($user->email)): ?>
                                                    <span class="sep" aria-hidden="true"></span>
                                                    <span><?= esc($user->email) ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="role-tag<?= $user->role === 'admin' ? ' is-admin' : '' ?>">
                                        <i class="bi <?= $roleIcon[$user->role] ?? 'bi-person' ?>" aria-hidden="true"></i>
                                        <?= esc(ucfirst((string) $user->role)) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($user->groups)): ?>
                                        <div class="grp-list">
                                            <?php foreach (array_slice($user->groups, 0, 2) as $g): ?>
                                                <span class="grp" title="<?= esc($g->name, 'attr') ?>"><?= esc($g->name) ?></span>
                                            <?php endforeach; ?>
                                            <?php if (count($user->groups) > 2): ?>
                                                <span class="grp more" title="<?= esc(implode(', ', array_map(static fn ($x) => $x->name, array_slice($user->groups, 2))), 'attr') ?>">+<?= count($user->groups) - 2 ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="row-meta">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($user->is_locked): ?>
                                        <span class="st lock" title="Terkunci hingga <?= esc(date('H:i', strtotime((string) $user->locked_until)), 'attr') ?>">
                                            <i class="bi bi-lock-fill" aria-hidden="true"></i> Terkunci
                                        </span>
                                    <?php elseif ($user->is_active): ?>
                                        <span class="st ok"><span class="st-dot" aria-hidden="true"></span> Aktif</span>
                                    <?php else: ?>
                                        <span class="st off"><span class="st-dot" aria-hidden="true"></span> Nonaktif</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <div class="row-actions">
                                        <?php if ($user->is_locked): ?>
                                            <?php /* Form unlock dirender di luar #bulkDeleteForm (nested form tidak valid → tombol akan submit bulk-delete) */ ?>
                                            <button type="submit" form="unlockForm-<?= (int) $user->id ?>" class="icon-btn is-warn" title="Buka Kunci" aria-label="Buka kunci @<?= esc($user->username, 'attr') ?>">
                                                <i class="bi bi-unlock" aria-hidden="true"></i>
                                            </button>
                                        <?php endif; ?>

                                        <?php if ($user->role !== 'admin' && $user->id != 1): ?>
                                            <button type="button" class="icon-btn" title="Reset Sandi Cepat (1 Klik)" aria-label="Reset sandi @<?= esc($user->username, 'attr') ?>"
                                                    onclick="quickResetUserPassword(<?= (int) $user->id ?>, '<?= esc(addslashes($user->username)) ?>', '<?= esc(addslashes($fullName)) ?>', this)">
                                                <i class="bi bi-key" aria-hidden="true"></i>
                                            </button>
                                        <?php endif; ?>

                                        <a href="<?= base_url('/admin/users/edit/' . $user->id) ?>" class="icon-btn" title="Edit" aria-label="Edit @<?= esc($user->username, 'attr') ?>">
                                            <i class="bi bi-pencil" aria-hidden="true"></i>
                                        </a>

                                        <?php if ($canSelect): ?>
                                            <button type="button" class="icon-btn is-danger" title="Hapus" aria-label="Hapus @<?= esc($user->username, 'attr') ?>"
                                                    onclick="confirmDelete(<?= (int) $user->id ?>, '<?= esc(addslashes($user->username)) ?>')">
                                                <i class="bi bi-trash" aria-hidden="true"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($pager && $totalUsers > 0): ?>
            <?php
                $perPage = max(1, (int) $pager->getPerPage());
                $page    = max(1, (int) $pager->getCurrentPage());
                $from    = (($page - 1) * $perPage) + 1;
                $to      = min($totalUsers, $from + count($users) - 1);
            ?>
            <footer class="u-foot">
                <span class="range"><?php if (count($users) > 0): ?><?= $fmtNum($from) ?>–<?= $fmtNum($to) ?> dari <?= $fmtNum($totalUsers) ?><?php else: ?><?= $fmtNum($totalUsers) ?> pengguna<?php endif; ?></span>
                <?= $pager->links('default', 'bootstrap_pagination') ?>
            </footer>
        <?php endif; ?>
    </section>
</form>

<?php foreach ($lockedUsers as $lockedId): ?>
<form id="unlockForm-<?= $lockedId ?>" action="<?= base_url('/admin/users/unlock/' . $lockedId) ?>" method="POST" class="d-none">
    <?= csrf_field() ?>
</form>
<?php endforeach; ?>
</div>

</div>

<!-- Delete Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-danger"><i class="bi bi-exclamation-triangle-fill me-2"></i>Konfirmasi Hapus</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-4 text-center">
                <p class="mb-0">Apakah Anda yakin ingin menghapus pengguna <br><strong id="deleteUserName" class="fs-5 mt-2 d-block"></strong></p>
                <p class="text-muted small mt-2">Data nilai ujian dan log aktivitas pengguna ini juga akan terhapus secara permanen.</p>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center">
                <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Batal</button>
                <form id="deleteForm" method="POST" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="_method" value="DELETE">
                    <button type="submit" class="btn btn-danger px-4">Ya, Hapus</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Bulk Delete Modal -->
<div class="modal fade" id="bulkDeleteModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-danger"><i class="bi bi-exclamation-triangle-fill me-2"></i>Konfirmasi Bulk Delete</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-4 text-center">
                <p class="mb-0">Apakah Anda yakin ingin menghapus <strong id="bulkDeleteCountText"></strong> pengguna sekaligus?</p>
                <p class="text-muted small mt-2">Data nilai ujian dan log aktivitas pengguna terpilih juga akan terhapus secara permanen. Tindakan ini tidak bisa dibatalkan.</p>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center">
                <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-danger px-4" onclick="document.getElementById('bulkDeleteForm').submit()">Ya, Hapus Semua</button>
            </div>
        </div>
    </div>
</div>

<!-- Import Modal -->
<div class="modal fade" id="importModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="<?= base_url('/admin/users/import') ?>" method="POST" enctype="multipart/form-data" id="importForm">
                <?= csrf_field() ?>
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold text-success"><i class="bi bi-file-earmark-excel me-2"></i>Import Siswa</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body py-4">
                    <div id="importFormInputs">
                        <div class="mb-4 text-center">
                            <a href="<?= base_url('/admin/users/template') ?>" class="btn btn-outline-primary btn-sm rounded-pill">
                                <i class="bi bi-download me-1"></i> Unduh Template Excel
                            </a>
                            <p class="text-muted small mt-2 mb-0">Kolom ke-6 (<code>GROUP</code> / <code>Kelas</code>) bersifat opsional: jika diisi, grup otomatis dibuat &amp; dihubungkan ke siswa tanpa perlu membuat grup manual.</p>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold" for="importGroupSelect">Pilih Grup / Kelas Cadangan (Opsional)</label>
                            <select name="group_id" id="importGroupSelect" class="form-select">
                                <option value="">-- Tanpa grup cadangan (ikuti kolom GROUP jika ada) --</option>
                                <option value="new">+ Buat Grup / Kelas Baru...</option>
                                <?php foreach ($allGroups as $g): ?>
                                    <option value="<?= (int) $g->id ?>"><?= esc($g->name) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div id="importNewGroupWrap" class="mt-2 d-none">
                                <label class="form-label small fw-semibold mb-1" for="importNewGroupName">Nama Grup / Kelas Baru</label>
                                <input type="text" name="new_group_name" id="importNewGroupName" class="form-control" maxlength="255" placeholder="Contoh: XII IPA 3 atau Kelas 9A" autocomplete="off">
                                <div class="form-text small text-muted">Grup akan dibuat otomatis (atau dipakai jika nama sama sudah ada) lalu ditetapkan sebagai grup cadangan impor ini.</div>
                            </div>
                            <div id="importNoGroupHint" class="form-text small text-muted">
                                <i class="bi bi-info-circle me-1" aria-hidden="true"></i>Tanpa grup cadangan, siswa hanya akan masuk grup jika file Excel memiliki kolom <code>GROUP</code>/<code>Kelas</code>.
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">File Excel (.xls/.xlsx, maksimal 10 MiB)</label>
                            <input type="file" name="excel_file" class="form-control" accept=".xlsx, .xls" required>
                        </div>
                    </div>
                    
                    <div id="importProgressContainer" class="d-none text-center py-2">
                        <div class="mb-2" style="font-size: 1.8rem; color: var(--brand-color);">
                            <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                        </div>
                        <h6 class="fw-bold mb-3" id="importProgressHeading">Sedang Memproses Impor...</h6>
                        <div class="progress mb-2" style="height: 12px; border-radius: 999px; background: var(--bg-soft);">
                            <div id="importProgressBar" class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 0%; background-color: var(--brand-color);"></div>
                        </div>
                        <div class="mono small fw-semibold mb-1" id="importProgressPct" style="color: var(--brand-color);">0%</div>
                        <p id="importProgressText" class="text-muted small mb-0">Menginisialisasi import...</p>
                        <div id="importErrorAlert" class="alert alert-danger d-none mt-3 mb-0 py-2 small text-start"></div>
                    </div>

                    <div id="importResultContainer" class="d-none py-1">
                        <div class="text-center mb-3">
                            <div id="importResultIcon" class="mb-1" style="font-size: 2.3rem; color: var(--ok);">
                                <i class="bi bi-check-circle-fill"></i>
                            </div>
                            <h6 class="fw-bold mb-1" id="importResultTitle">Impor Siswa Selesai</h6>
                            <p class="small mb-0" style="color: var(--text-secondary);" id="importResultSub">
                                Seluruh baris pada berkas Excel telah selesai diproses.
                            </p>
                        </div>

                        <div class="row g-2 mb-3 text-center">
                            <div class="col-6 col-sm-3">
                                <div class="p-2 rounded-3 h-100" style="background: var(--ok-soft); border: 1px solid rgba(14, 138, 107, 0.22);">
                                    <div class="mono fw-bold fs-5" id="impResSuccess" style="color: var(--ok);">0</div>
                                    <div style="font-size: 0.7rem; font-weight: 600; color: var(--text-secondary);">Berhasil</div>
                                </div>
                            </div>
                            <div class="col-6 col-sm-3">
                                <div class="p-2 rounded-3 h-100" style="background: var(--info-soft); border: 1px solid rgba(20, 121, 168, 0.22);">
                                    <div class="mono fw-bold fs-5" id="impResGroups" style="color: var(--info);">0</div>
                                    <div style="font-size: 0.7rem; font-weight: 600; color: var(--text-secondary);">Grup Baru</div>
                                </div>
                            </div>
                            <div class="col-6 col-sm-3">
                                <div class="p-2 rounded-3 h-100" style="background: var(--bg-soft); border: 1px solid var(--border-color);">
                                    <div class="mono fw-bold fs-5" id="impResDuplicates" style="color: var(--text-primary);">0</div>
                                    <div style="font-size: 0.7rem; font-weight: 600; color: var(--text-secondary);">Duplikat</div>
                                </div>
                            </div>
                            <div class="col-6 col-sm-3">
                                <div class="p-2 rounded-3 h-100" id="impResFailedCard" style="background: var(--bg-soft); border: 1px solid var(--border-color);">
                                    <div class="mono fw-bold fs-5" id="impResFailed" style="color: var(--text-primary);">0</div>
                                    <div style="font-size: 0.7rem; font-weight: 600; color: var(--text-secondary);">Gagal</div>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex justify-content-center flex-wrap gap-2 pt-2">
                            <a href="<?= base_url('/admin/users/print-cards') ?>" class="btn btn-ghost btn-sm px-3">
                                <i class="bi bi-printer me-1"></i> Buka Cetak Kartu
                            </a>
                            <button type="button" class="btn btn-accent btn-sm px-4 fw-semibold" id="btnImportDone">
                                <i class="bi bi-check2 me-1"></i> Selesai &amp; Muat Ulang
                            </button>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0 justify-content-center" id="importModalFooter">
                    <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal" id="btnImportCancel">Batal</button>
                    <button type="submit" class="btn btn-accent px-4" id="btnImportSubmit"><i class="bi bi-upload me-2"></i>Mulai Import</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Bulk Assign Group Modal -->
<div class="modal fade" id="bulkAssignGroupModal" tabindex="-1" aria-labelledby="bulkAssignGroupTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold" id="bulkAssignGroupTitle">
                    <i class="bi bi-collection me-2" style="color: var(--brand-color);" aria-hidden="true"></i>Masukkan ke Grup
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body py-3">
                <p class="small text-secondary mb-3">
                    Tetapkan grup untuk <strong id="bgSelectedCountText" class="mono">0</strong> pengguna terpilih tanpa perlu membuka menu Grup.
                </p>

                <div class="mb-3">
                    <label class="form-label fw-semibold" for="bgGroupSelect">Pilih Grup / Kelas Tujuan</label>
                    <select class="form-select" id="bgGroupSelect">
                        <option value="">-- Pilih Grup / Kelas --</option>
                        <option value="new">+ Buat Grup / Kelas Baru...</option>
                        <?php foreach ($allGroups as $g): ?>
                            <option value="<?= (int) $g->id ?>"><?= esc($g->name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3 d-none" id="bgNewGroupWrap">
                    <label class="form-label small fw-semibold mb-1" for="bgNewGroupName">Nama Grup / Kelas Baru</label>
                    <input type="text" class="form-control" id="bgNewGroupName" maxlength="255" placeholder="Contoh: XII IPA 3 atau Kelas 9A" autocomplete="off">
                </div>

                <div class="mb-2">
                    <label class="form-label fw-semibold small mb-2">Perilaku terhadap grup lama pengguna</label>
                    <div class="d-grid gap-2">
                        <label class="p-2 rounded-3 d-flex align-items-start gap-2 mb-0" style="background: var(--bg-soft); border: 1px solid var(--border-color); cursor: pointer;">
                            <input class="form-check-input mt-1" type="radio" name="bg_mode" value="add" checked>
                            <span class="small">
                                <strong class="d-block">Tambahkan ke grup (Default)</strong>
                                <span class="text-secondary">Grup lama pengguna tetap dipertahankan.</span>
                            </span>
                        </label>
                        <label class="p-2 rounded-3 d-flex align-items-start gap-2 mb-0" style="background: var(--bg-soft); border: 1px solid var(--border-color); cursor: pointer;">
                            <input class="form-check-input mt-1" type="radio" name="bg_mode" value="replace">
                            <span class="small">
                                <strong class="d-block">Ganti grup lama</strong>
                                <span class="text-secondary">Lepas semua grup lama lalu pindahkan ke grup tujuan ini.</span>
                            </span>
                        </label>
                    </div>
                </div>

                <div class="alert alert-danger d-none py-2 small mt-3 mb-0" id="bgErrorAlert"></div>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-between">
                <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-accent px-4" id="btnBgSubmit">
                    <i class="bi bi-check2 me-1" aria-hidden="true"></i> Simpan ke Grup
                </button>
            </div>
        </div>
    </div>
</div>

<!-- 1-Click Quick Reset Result Modal -->
<div class="modal fade" id="quickResetResultModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-key-fill text-success me-2"></i>Sandi Baru Berhasil Dibuat
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-3">
                <div class="p-3 rounded-3 mb-3 text-center" style="background: var(--bg-soft); border: 1px solid var(--border-color);">
                    <div class="small text-secondary mb-1">
                        <span id="qrFullName" class="fw-semibold text-primary"></span>
                        <span class="mono">(@<span id="qrUsername"></span>)</span>
                    </div>
                    <div class="mono fw-bold my-2" id="qrNewPassword" style="font-size: 1.85rem; letter-spacing: 0.12em; color: var(--brand-color);">------</div>
                    <button type="button" class="btn btn-accent btn-sm px-3" id="btnCopyQuickPw">
                        <i class="bi bi-clipboard me-1"></i> Salin Sandi
                    </button>
                </div>
                <div class="small text-secondary mb-0">
                    <i class="bi bi-shield-check text-success me-1"></i>
                    Sandi ini hanya ditampilkan satu kali (tersimpan sebagai hash di database). Jika siswa sedang mengerjakan ujian, sesi aktifnya tetap aman selama jeda 10 menit.
                </div>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-end">
                <button type="button" class="btn btn-ghost btn-sm px-4" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- Controlled Bulk Password Generator Modal -->
<div class="modal fade" id="bulkPasswordModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-key me-2" style="color: var(--brand-color);"></i>Generate Sandi Acak &amp; Unduh Excel
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-3">
                <div id="bpFormSection">
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="bpScopeSelect">Cakupan Akun Peserta</label>
                        <select class="form-select" id="bpScopeSelect">
                            <option value="group">Per Grup / Kelas Siswa</option>
                            <option value="selected">Pengguna Terpilih di Tabel (<span id="bpSelectedCountOpt">0</span> dipilih)</option>
                            <option value="all_siswa">Seluruh Akun Siswa Aktif</option>
                        </select>
                    </div>

                    <div class="mb-3" id="bpGroupSelectWrap">
                        <label class="form-label fw-semibold" for="bpGroupSelect">Pilih Grup / Kelas</label>
                        <select class="form-select" id="bpGroupSelect">
                            <option value="">-- Pilih Grup / Kelas --</option>
                            <?php foreach ($allGroups as $g): ?>
                                <option value="<?= (int) $g->id ?>"><?= esc($g->name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="p-3 rounded-3 mb-3" style="background: var(--bg-soft); border: 1px solid var(--border-color);">
                        <div class="fw-semibold small mb-2">Pengaturan Generator Sandi Terkontrol</div>
                        <div class="row g-2">
                            <div class="col-12">
                                <label class="form-label small mb-1" for="bpPatternSelect">Pola Karakter</label>
                                <select class="form-select form-select-sm" id="bpPatternSelect">
                                    <option value="letters_digits" selected>Huruf + Angka Mudah Baca (mis. MLP633 — tanpa I/O/0/1)</option>
                                    <option value="alnum_easy">Alfanumerik Acak Mudah Baca (tanpa 0/O/1/I)</option>
                                    <option value="numeric_pin">PIN Angka Saja (0–9)</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1" for="bpLengthInput">Panjang Karakter Acak (6–12)</label>
                                <input type="number" class="form-control form-control-sm mono" id="bpLengthInput" min="6" max="12" value="6">
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1" for="bpPrefixInput">Awalan / Prefix (Opsional)</label>
                                <input type="text" class="form-control form-control-sm mono" id="bpPrefixInput" maxlength="12" placeholder="mis. SAS-">
                            </div>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top small" style="border-color: var(--border-color) !important;">
                            <span class="text-secondary">Contoh hasil: <code class="fw-bold" id="bpSampleText">MLP633</code></span>
                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="btnBpSampleRefresh" style="font-size: 0.78rem;">
                                <i class="bi bi-arrow-clockwise"></i> Acak contoh
                            </button>
                        </div>
                    </div>

                    <div class="alert alert-danger d-none py-2 small mb-0" id="bpErrorAlert"></div>
                </div>

                <div id="bpSuccessSection" class="d-none text-center py-2">
                    <div class="mb-2 text-success" style="font-size: 2.2rem;"><i class="bi bi-check-circle-fill"></i></div>
                    <h6 class="fw-bold mb-1"><span id="bpDoneCount">0</span> Sandi Baru Berhasil Dibuat!</h6>
                    <p class="small text-secondary mb-3">
                        Berkas <code>.xlsx</code> sedang diunduh otomatis. Anda dapat langsung mengunggah berkas tersebut ke menu <strong>Cetak Kartu Peserta</strong>.
                    </p>
                    <div class="d-flex justify-content-center flex-wrap gap-2">
                        <a href="#" class="btn btn-accent btn-sm" id="btnBpRedownload">
                            <i class="bi bi-download me-1"></i> Unduh Ulang (.xlsx)
                        </a>
                        <a href="<?= base_url('/admin/users/print-cards') ?>" class="btn btn-ghost btn-sm">
                            <i class="bi bi-printer me-1"></i> Buka Cetak Kartu Peserta
                        </a>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-between" id="bpModalFooter">
                <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-accent px-4" id="btnBpSubmit">
                    <i class="bi bi-lightning-charge me-1"></i> Generate &amp; Unduh .xlsx
                </button>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/admin-import.js?v=' . filemtime(FCPATH . 'assets/admin-import.js')) ?>"></script>
<script>
    function confirmDelete(id, username) {
        document.getElementById('deleteUserName').textContent = username;
        document.getElementById('deleteForm').action = '<?= base_url('/admin/users/delete/') ?>' + id;
        new bootstrap.Modal(document.getElementById('deleteModal')).show();
    }

    // Bulk Selection + Quick/Bulk Password Reset Logic
    const usersCsrfName = '<?= esc(csrf_token(), 'js') ?>';
    let usersCsrfHash   = '<?= esc(csrf_hash(), 'js') ?>';

    function syncPageCsrf(newHash) {
        if (!newHash || typeof newHash !== 'string') return;
        usersCsrfHash = newHash;
        document.querySelectorAll('input[name="' + usersCsrfName + '"]').forEach(el => {
            el.value = newHash;
        });
    }

    const usersAsyncRegion = document.getElementById('usersAsyncRegion');

    function updateBulkDeleteButton() {
        const checkAllEl = document.getElementById('checkAll');
        const btnDel = document.getElementById('btnBulkDelete');
        const btnPw  = document.getElementById('btnBulkResetPw');
        const btnGrp = document.getElementById('btnBulkAssignGroup');
        const cntDel = document.getElementById('bulkCount');
        const cntPw  = document.getElementById('bulkPwCount');
        const cntGrp = document.getElementById('bulkGrpCount');
        const allBoxes = document.querySelectorAll('#usersAsyncRegion .user-checkbox');
        const checkedCount = document.querySelectorAll('#usersAsyncRegion .user-checkbox:checked').length;

        if (cntDel) cntDel.textContent = String(checkedCount);
        if (cntPw) cntPw.textContent = String(checkedCount);
        if (cntGrp) cntGrp.textContent = String(checkedCount);

        if (checkedCount > 0) {
            if (btnDel) btnDel.classList.remove('d-none');
            if (btnPw) btnPw.classList.remove('d-none');
            if (btnGrp) btnGrp.classList.remove('d-none');
        } else {
            if (btnDel) btnDel.classList.add('d-none');
            if (btnPw) btnPw.classList.add('d-none');
            if (btnGrp) btnGrp.classList.add('d-none');
        }
        if (checkAllEl) {
            checkAllEl.checked = allBoxes.length > 0 && checkedCount === allBoxes.length;
            checkAllEl.indeterminate = checkedCount > 0 && checkedCount < allBoxes.length;
        }
    }

    if (usersAsyncRegion) {
        usersAsyncRegion.addEventListener('change', function (e) {
            const t = e.target;
            if (!t) return;
            if (t.id === 'checkAll') {
                usersAsyncRegion.querySelectorAll('.user-checkbox').forEach(cb => { cb.checked = t.checked; });
                updateBulkDeleteButton();
            } else if (t.classList && t.classList.contains('user-checkbox')) {
                updateBulkDeleteButton();
            }
        });
    }

    // ── Perpindahan tab role, pencarian & paginasi tanpa refresh halaman ──
    (function initUsersSeamlessNav() {
        const segNav     = document.getElementById('roleSegNav');
        const segThumb   = document.getElementById('roleSegThumb');
        const searchForm = document.getElementById('usersSearchForm');
        const roleInput  = document.getElementById('usersRoleInput');
        const searchInp  = document.getElementById('usersSearchInput');
        const groupSel   = document.getElementById('usersGroupSelect');
        const resetLink  = document.getElementById('usersResetLink');
        if (!segNav || !usersAsyncRegion) return;

        let activeCtrl = null;
        let dimTimer   = null;

        function positionThumb(instant) {
            if (!segThumb) return;
            const activeTab = segNav.querySelector('a[aria-current="page"]');
            if (!activeTab) {
                segNav.classList.remove('has-thumb');
                return;
            }
            if (instant) segNav.classList.add('no-anim');
            segThumb.style.setProperty('--tx', activeTab.offsetLeft + 'px');
            segThumb.style.setProperty('--tw', activeTab.offsetWidth + 'px');
            segNav.classList.add('has-thumb');
            if (instant) {
                void segThumb.offsetWidth;
                requestAnimationFrame(() => segNav.classList.remove('no-anim'));
            }
        }

        function setActiveRoleTab(roleVal, instant) {
            const norm = roleVal || '';
            segNav.querySelectorAll('a[data-role]').forEach(a => {
                if ((a.getAttribute('data-role') || '') === norm) {
                    a.setAttribute('aria-current', 'page');
                } else {
                    a.removeAttribute('aria-current');
                }
            });
            positionThumb(Boolean(instant));
        }

        function syncTabHrefs(searchVal, groupVal) {
            const base = '<?= base_url('/admin/users') ?>';
            const s = (searchVal || '').trim();
            const g = (groupVal || '').trim();
            segNav.querySelectorAll('a[data-role]').forEach(a => {
                const r = a.getAttribute('data-role') || '';
                const params = new URLSearchParams();
                if (r !== '') params.set('role', r);
                if (s !== '') params.set('search', s);
                if (g !== '') params.set('group_filter', g);
                const qs = params.toString();
                a.href = qs ? (base + '?' + qs) : base;
            });
        }

        function syncToolbarFromUrl(urlObj, preserveSearchFocus) {
            const r = urlObj.searchParams.get('role') || '';
            const s = urlObj.searchParams.get('search') || '';
            const g = urlObj.searchParams.get('group_filter') || '';
            const validRoles = ['', 'siswa', 'guru', 'proctor', 'admin'];
            const activeR = validRoles.includes(r) ? r : '';

            setActiveRoleTab(activeR, false);
            syncTabHrefs(s, g);

            if (roleInput) {
                roleInput.value = activeR;
                roleInput.disabled = (activeR === '');
            }
            if (searchInp && (!preserveSearchFocus || document.activeElement !== searchInp)) {
                searchInp.value = s;
            }
            if (groupSel && groupSel.value !== g) {
                groupSel.value = g;
            }
            if (resetLink) {
                resetLink.classList.toggle('d-none', activeR === '' && s.trim() === '' && g.trim() === '');
            }
        }

        async function navigateUsers(targetHref, opts) {
            const options = opts || {};
            let urlObj;
            try {
                urlObj = new URL(targetHref, window.location.origin);
            } catch (_) {
                window.location.href = targetHref;
                return;
            }

            if (activeCtrl) activeCtrl.abort();
            const ctrl = new AbortController();
            activeCtrl = ctrl;

            // Geser indikator pill seketika sebelum jaringan selesai agar terasa instan
            syncToolbarFromUrl(urlObj, Boolean(options.preserveSearchFocus));

            clearTimeout(dimTimer);
            dimTimer = setTimeout(() => {
                usersAsyncRegion.classList.add('is-loading');
                usersAsyncRegion.setAttribute('aria-busy', 'true');
            }, 80);

            try {
                const res = await fetch(urlObj.toString(), {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'text/html' },
                    signal: ctrl.signal,
                });
                if (res.redirected || !res.ok) {
                    window.location.href = res.url || urlObj.toString();
                    return;
                }
                const html = await res.text();
                if (ctrl.signal.aborted) return;

                const doc = new DOMParser().parseFromString(html, 'text/html');
                const nextRegion = doc.getElementById('usersAsyncRegion');
                if (!nextRegion) {
                    window.location.href = urlObj.toString();
                    return;
                }

                usersAsyncRegion.innerHTML = nextRegion.innerHTML;

                if (options.syncGroupSelects) {
                    ['usersGroupFilter', 'bgGroupSelect', 'importGroupSelect'].forEach(selId => {
                        const cur = document.getElementById(selId);
                        const nxt = doc.getElementById(selId);
                        if (cur && nxt) {
                            const prevVal = cur.value;
                            cur.innerHTML = nxt.innerHTML;
                            if (Array.from(cur.options).some(o => o.value === prevVal)) {
                                cur.value = prevVal;
                            }
                        }
                    });
                }

                const freshCsrf = doc.querySelector('input[name="' + usersCsrfName + '"]')?.value;
                if (freshCsrf) syncPageCsrf(freshCsrf);

                updateBulkDeleteButton();
                if (typeof refreshBpScopeUi === 'function') refreshBpScopeUi();

                if (!options.fromPopState && window.location.href !== urlObj.toString()) {
                    history.pushState({ usersAjax: true }, '', urlObj.toString());
                }
            } catch (err) {
                if (err && err.name === 'AbortError') return;
                window.location.href = urlObj.toString();
            } finally {
                if (activeCtrl === ctrl) {
                    clearTimeout(dimTimer);
                    usersAsyncRegion.classList.remove('is-loading');
                    usersAsyncRegion.removeAttribute('aria-busy');
                    activeCtrl = null;
                }
            }
        }

        window.__refreshUsersAsyncRegion = function (extraOpts) {
            return navigateUsers(window.location.href, Object.assign({ fromPopState: true }, extraOpts || {}));
        };

        positionThumb(true);
        if (typeof ResizeObserver !== 'undefined') {
            new ResizeObserver(() => positionThumb(true)).observe(segNav);
        }
        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(() => positionThumb(true)).catch(() => {});
        }

        segNav.addEventListener('click', function (e) {
            if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            const link = e.target.closest('a[data-role]');
            if (!link) return;
            e.preventDefault();
            // Pertahankan isi kotak cari & filter grup terkini saat klik tab role
            const curSearch = searchInp ? searchInp.value.trim() : '';
            const curGroup  = groupSel ? groupSel.value.trim() : '';
            syncTabHrefs(curSearch, curGroup);
            navigateUsers(link.href);
        });

        function buildFilterUrl() {
            const urlObj = new URL(searchForm.action, window.location.origin);
            const r = (roleInput && !roleInput.disabled) ? roleInput.value.trim() : '';
            const s = searchInp ? searchInp.value.trim() : '';
            const g = groupSel ? groupSel.value.trim() : '';
            if (r !== '') urlObj.searchParams.set('role', r);
            if (s !== '') urlObj.searchParams.set('search', s);
            if (g !== '') urlObj.searchParams.set('group_filter', g);
            return urlObj.toString();
        }

        if (searchForm) {
            searchForm.addEventListener('submit', function (e) {
                e.preventDefault();
                navigateUsers(buildFilterUrl(), { preserveSearchFocus: true });
            });
        }

        if (groupSel) {
            groupSel.addEventListener('change', function () {
                navigateUsers(buildFilterUrl(), { preserveSearchFocus: false });
            });
        }

        if (resetLink) {
            resetLink.addEventListener('click', function (e) {
                if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
                e.preventDefault();
                if (searchInp) searchInp.value = '';
                if (groupSel) groupSel.value = '';
                navigateUsers(resetLink.href);
            });
        }

        usersAsyncRegion.addEventListener('click', function (e) {
            if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            const pageLink = e.target.closest('.pagination a.page-link, .cbt-pagination a.page-link');
            if (!pageLink || !pageLink.href) return;
            e.preventDefault();
            navigateUsers(pageLink.href);
        });

        window.addEventListener('popstate', function () {
            navigateUsers(window.location.href, { fromPopState: true });
        });
    })();

    function confirmBulkDelete() {
        const count = document.querySelectorAll('.user-checkbox:checked').length;
        if (count === 0) return;
        document.getElementById('bulkDeleteCountText').textContent = count;
        new bootstrap.Modal(document.getElementById('bulkDeleteModal')).show();
    }

    // ── Bulk Assign Group Modal Logic ──
    const bgModalEl      = document.getElementById('bulkAssignGroupModal');
    const bgGroupSelect  = document.getElementById('bgGroupSelect');
    const bgNewGroupWrap = document.getElementById('bgNewGroupWrap');
    const bgNewGroupName = document.getElementById('bgNewGroupName');
    const bgErrorAlert   = document.getElementById('bgErrorAlert');
    const btnBgSubmit    = document.getElementById('btnBgSubmit');

    function syncBgGroupInput() {
        const isNew = bgGroupSelect && bgGroupSelect.value === 'new';
        if (bgNewGroupWrap) bgNewGroupWrap.classList.toggle('d-none', !isNew);
        if (isNew && bgNewGroupName) {
            setTimeout(() => bgNewGroupName.focus(), 60);
        }
    }

    if (bgGroupSelect) {
        bgGroupSelect.addEventListener('change', syncBgGroupInput);
    }

    function openBulkAssignGroupModal() {
        const ids = Array.from(document.querySelectorAll('#usersAsyncRegion .user-checkbox:checked'))
            .map(cb => Number(cb.value))
            .filter(n => n > 0);
        if (ids.length === 0) return;

        const cntEl = document.getElementById('bgSelectedCountText');
        if (cntEl) cntEl.textContent = String(ids.length);
        if (bgErrorAlert) { bgErrorAlert.classList.add('d-none'); bgErrorAlert.textContent = ''; }
        if (bgGroupSelect) bgGroupSelect.value = '';
        if (bgNewGroupName) bgNewGroupName.value = '';
        const addRadio = document.querySelector('input[name="bg_mode"][value="add"]');
        if (addRadio) addRadio.checked = true;
        syncBgGroupInput();
        bootstrap.Modal.getOrCreateInstance(bgModalEl).show();
    }

    if (btnBgSubmit) {
        btnBgSubmit.addEventListener('click', async function () {
            const ids = Array.from(document.querySelectorAll('#usersAsyncRegion .user-checkbox:checked'))
                .map(cb => Number(cb.value))
                .filter(n => n > 0);
            const groupVal = bgGroupSelect ? bgGroupSelect.value : '';
            const newName  = bgNewGroupName ? bgNewGroupName.value.trim() : '';
            const modeVal  = document.querySelector('input[name="bg_mode"]:checked')?.value || 'add';

            if (bgErrorAlert) bgErrorAlert.classList.add('d-none');

            if (ids.length === 0) {
                if (bgErrorAlert) { bgErrorAlert.textContent = 'Pilih minimal satu pengguna terlebih dahulu.'; bgErrorAlert.classList.remove('d-none'); }
                return;
            }
            if (!groupVal) {
                if (bgErrorAlert) { bgErrorAlert.textContent = 'Pilih grup tujuan atau "+ Buat Grup / Kelas Baru..." terlebih dahulu.'; bgErrorAlert.classList.remove('d-none'); }
                return;
            }
            if (groupVal === 'new' && !newName) {
                if (bgErrorAlert) { bgErrorAlert.textContent = 'Masukkan nama grup baru terlebih dahulu.'; bgErrorAlert.classList.remove('d-none'); }
                bgNewGroupName?.focus();
                return;
            }

            const origHtml = btnBgSubmit.innerHTML;
            btnBgSubmit.disabled = true;
            btnBgSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Menyimpan...';

            try {
                const fd = new FormData();
                fd.append(usersCsrfName, usersCsrfHash);
                fd.append('group_id', groupVal);
                fd.append('new_group_name', newName);
                fd.append('mode', modeVal);
                ids.forEach(id => fd.append('user_ids[]', String(id)));

                const res = await fetch('<?= base_url('/admin/users/bulk-assign-group') ?>', {
                    method: 'POST',
                    body: fd,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await res.json().catch(() => ({}));
                if (data.csrf_token) syncPageCsrf(data.csrf_token);

                if (!res.ok || data.status !== 'success') {
                    throw new Error(data.message || 'Gagal menetapkan grup pengguna.');
                }

                bootstrap.Modal.getInstance(bgModalEl)?.hide();
                if (typeof Swal !== 'undefined') {
                    await Swal.fire({
                        icon: 'success',
                        title: 'Berhasil',
                        text: data.message,
                        timer: 1600,
                        showConfirmButton: false
                    });
                }
                if (typeof window.__refreshUsersAsyncRegion === 'function') {
                    await window.__refreshUsersAsyncRegion({ syncGroupSelects: true });
                } else {
                    window.location.reload();
                }
            } catch (err) {
                if (bgErrorAlert) {
                    bgErrorAlert.textContent = err.message || 'Terjadi kesalahan saat menyimpan grup.';
                    bgErrorAlert.classList.remove('d-none');
                }
            } finally {
                btnBgSubmit.disabled = false;
                btnBgSubmit.innerHTML = origHtml;
            }
        });
    }

    // ── Import Modal inline "+ Buat Grup Baru" toggle ──
    const importGroupSelect  = document.getElementById('importGroupSelect');
    const importNewGroupWrap = document.getElementById('importNewGroupWrap');
    const importNewGroupName = document.getElementById('importNewGroupName');
    const importNoGroupHint  = document.getElementById('importNoGroupHint');

    function syncImportGroupField() {
        const val = importGroupSelect ? importGroupSelect.value : '';
        const isNew = val === 'new';
        if (importNewGroupWrap) importNewGroupWrap.classList.toggle('d-none', !isNew);
        if (importNewGroupName) {
            importNewGroupName.required = isNew;
            if (isNew) {
                setTimeout(() => importNewGroupName.focus(), 60);
            }
        }
        if (importNoGroupHint) importNoGroupHint.classList.toggle('d-none', val !== '');
    }

    if (importGroupSelect) {
        importGroupSelect.addEventListener('change', syncImportGroupField);
        syncImportGroupField();
    }

    function triggerSheetDownload(url) {
        let dlFrame = document.getElementById('usersCredAutoDlFrame');
        if (!dlFrame) {
            dlFrame = document.createElement('iframe');
            dlFrame.id = 'usersCredAutoDlFrame';
            dlFrame.style.display = 'none';
            document.body.appendChild(dlFrame);
        }
        dlFrame.src = url;
    }

    async function quickResetUserPassword(userId, username, fullName, btnEl) {
        const ask = await Swal.fire({
            title: 'Reset Sandi Cepat?',
            text: 'Buat kata sandi acak baru untuk @' + username + ' (' + (fullName || username) + ')?',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Ya, Reset Sandi',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#0e8a6b'
        });
        if (!ask.isConfirmed) {
            return;
        }
        if (btnEl) btnEl.disabled = true;
        try {
            const fd = new FormData();
            fd.append(usersCsrfName, usersCsrfHash);

            const res = await fetch('<?= base_url('/admin/users/quick-reset-password/') ?>' + userId, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: fd
            });
            let data = null;
            try { data = await res.json(); } catch (_) {}
            if (data && data.csrf_hash) syncPageCsrf(data.csrf_hash);

            if (!res.ok || !data || data.status !== 'ok') {
                await Swal.fire({
                    title: 'Reset Sandi Gagal',
                    text: (data && data.message) ? data.message : 'Gagal mereset kata sandi pengguna.',
                    icon: 'error',
                    confirmButtonColor: '#0e8a6b'
                });
                return;
            }

            document.getElementById('qrUsername').textContent    = data.username;
            document.getElementById('qrFullName').textContent    = data.full_name || data.username;
            const pwNode = document.getElementById('qrNewPassword');
            pwNode.textContent = data.new_password;

            const copyBtn = document.getElementById('btnCopyQuickPw');
            copyBtn.innerHTML = '<i class="bi bi-clipboard me-1"></i> Salin Sandi';
            copyBtn.onclick = async function () {
                try {
                    await navigator.clipboard.writeText(data.new_password);
                    copyBtn.innerHTML = '<i class="bi bi-check2 me-1"></i> Tersalin!';
                } catch (_) {
                    const range = document.createRange();
                    range.selectNodeContents(pwNode);
                    const sel = window.getSelection();
                    sel.removeAllRanges();
                    sel.addRange(range);
                    document.execCommand('copy');
                    copyBtn.innerHTML = '<i class="bi bi-check2 me-1"></i> Tersalin!';
                }
            };

            new bootstrap.Modal(document.getElementById('quickResetResultModal')).show();
        } catch (err) {
            await Swal.fire({
                title: 'Kendala Koneksi',
                text: 'Gagal menghubungi server saat mereset sandi.',
                icon: 'error',
                confirmButtonColor: '#0e8a6b'
            });
        } finally {
            if (btnEl) btnEl.disabled = false;
        }
    }

    const bpScopeSelect   = document.getElementById('bpScopeSelect');
    const bpGroupWrap     = document.getElementById('bpGroupSelectWrap');
    const bpGroupSelect   = document.getElementById('bpGroupSelect');
    const bpPatternSelect = document.getElementById('bpPatternSelect');
    const bpLengthInput   = document.getElementById('bpLengthInput');
    const bpPrefixInput   = document.getElementById('bpPrefixInput');
    const bpSampleText    = document.getElementById('bpSampleText');
    const bpErrorAlert    = document.getElementById('bpErrorAlert');
    const bpFormSection   = document.getElementById('bpFormSection');
    const bpSuccessSec    = document.getElementById('bpSuccessSection');
    const bpModalFooter   = document.getElementById('bpModalFooter');
    const btnBpSubmit     = document.getElementById('btnBpSubmit');

    function updateBpSample() {
        const letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        const digits  = '23456789';
        const alnum   = letters + digits;
        const pin     = '0123456789';
        const len     = Math.max(6, Math.min(12, parseInt(bpLengthInput.value || '6', 10) || 6));
        const prefix  = (bpPrefixInput.value || '').replace(/[^A-Za-z0-9_-]/g, '').slice(0, 12);
        const pick    = (alpha, n) => {
            let s = '';
            const buf = new Uint32Array(n);
            (window.crypto || window.msCrypto).getRandomValues(buf);
            for (let i = 0; i < n; i++) s += alpha[buf[i] % alpha.length];
            return s;
        };
        let body = '';
        if (bpPatternSelect.value === 'numeric_pin') {
            body = pick(pin, len);
        } else if (bpPatternSelect.value === 'alnum_easy') {
            body = pick(alnum, len);
        } else {
            const lc = Math.ceil(len / 2);
            body = pick(letters, lc) + pick(digits, len - lc);
        }
        bpSampleText.textContent = prefix + body;
    }

    function refreshBpScopeUi() {
        const checkedCount = document.querySelectorAll('.user-checkbox:checked').length;
        const selOpt = bpScopeSelect.querySelector('option[value="selected"]');
        if (selOpt) {
            selOpt.textContent = 'Pengguna Terpilih di Tabel (' + checkedCount + ' dipilih)';
        }
        bpGroupWrap.style.display = bpScopeSelect.value === 'group' ? 'block' : 'none';
    }

    function openBulkPasswordModal(defaultScope) {
        bpErrorAlert.classList.add('d-none');
        bpFormSection.classList.remove('d-none');
        bpSuccessSec.classList.add('d-none');
        bpModalFooter.classList.remove('d-none');
        bpScopeSelect.value = defaultScope || 'group';
        refreshBpScopeUi();
        updateBpSample();
        new bootstrap.Modal(document.getElementById('bulkPasswordModal')).show();
    }

    bpScopeSelect.addEventListener('change', refreshBpScopeUi);
    bpPatternSelect.addEventListener('change', updateBpSample);
    bpLengthInput.addEventListener('input', updateBpSample);
    bpPrefixInput.addEventListener('input', updateBpSample);
    document.getElementById('btnBpSampleRefresh').addEventListener('click', updateBpSample);

    btnBpSubmit.addEventListener('click', async function () {
        bpErrorAlert.classList.add('d-none');
        const scope = bpScopeSelect.value;

        if (scope === 'group' && !bpGroupSelect.value) {
            bpErrorAlert.textContent = 'Pilih Grup / Kelas terlebih dahulu.';
            bpErrorAlert.classList.remove('d-none');
            return;
        }

        const checkedIds = Array.from(document.querySelectorAll('.user-checkbox:checked')).map(cb => cb.value);
        if (scope === 'selected' && checkedIds.length === 0) {
            bpErrorAlert.textContent = 'Centang minimal satu pengguna non-admin di tabel terlebih dahulu.';
            bpErrorAlert.classList.remove('d-none');
            return;
        }

        if (scope === 'all_siswa') {
            const askAll = await Swal.fire({
                title: 'Reset Sandi Seluruh Siswa?',
                text: 'Sandi baru akan dibuat untuk SELURUH akun siswa aktif dan menggantikan sandi lama.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, Generate Semua',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#d64550'
            });
            if (!askAll.isConfirmed) return;
        }

        btnBpSubmit.disabled = true;
        const origHtml = btnBpSubmit.innerHTML;
        btnBpSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Memproses...';

        try {
            const fd = new FormData();
            fd.append(usersCsrfName, usersCsrfHash);
            fd.append('scope', scope);
            fd.append('group_id', bpGroupSelect.value || '');
            checkedIds.forEach(id => fd.append('user_ids[]', id));
            fd.append('pw_pattern', bpPatternSelect.value);
            fd.append('pw_length', String(Math.max(6, Math.min(12, parseInt(bpLengthInput.value || '6', 10) || 6))));
            fd.append('pw_prefix', (bpPrefixInput.value || '').replace(/[^A-Za-z0-9_-]/g, '').slice(0, 12));

            const res = await fetch('<?= base_url('/admin/users/bulk-generate-passwords') ?>', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: fd
            });
            let data = null;
            try { data = await res.json(); } catch (_) {}
            if (data && data.csrf_hash) syncPageCsrf(data.csrf_hash);

            if (!res.ok || !data || data.status !== 'ok') {
                bpErrorAlert.textContent = (data && data.message) ? data.message : 'Gagal membuat sandi massal.';
                bpErrorAlert.classList.remove('d-none');
                return;
            }

            document.getElementById('bpDoneCount').textContent = String(data.count || 0);
            document.getElementById('btnBpRedownload').href    = data.download_url;
            bpFormSection.classList.add('d-none');
            bpModalFooter.classList.add('d-none');
            bpSuccessSec.classList.remove('d-none');
            triggerSheetDownload(data.download_url);
        } catch (err) {
            bpErrorAlert.textContent = 'Gagal menghubungi server saat memproses sandi massal.';
            bpErrorAlert.classList.remove('d-none');
        } finally {
            btnBpSubmit.disabled = false;
            btnBpSubmit.innerHTML = origHtml;
        }
    });

    const importForm = document.getElementById('importForm');
    if (importForm) {
        const importModalEl = document.getElementById('importModal');
        const jobKey = 'cbt-import:<?= (int) session('user_id') ?>:students';
        const statusBase = '<?= base_url('admin/imports/status') ?>/';
        const btnSubmit = document.getElementById('btnImportSubmit');
        const btnCancel = document.getElementById('btnImportCancel');
        const btnDone = document.getElementById('btnImportDone');
        const modalFooter = document.getElementById('importModalFooter');
        const inputsDiv = document.getElementById('importFormInputs');
        const progressDiv = document.getElementById('importProgressContainer');
        const resultDiv = document.getElementById('importResultContainer');
        const progressBar = document.getElementById('importProgressBar');
        const progressPct = document.getElementById('importProgressPct');
        const progressText = document.getElementById('importProgressText');
        const errorAlert = document.getElementById('importErrorAlert');
        let importBusy = false;
        let importCompleted = false;

        function showProgress(job) {
            const p = job.progress || {};
            const percent = p.total ? Math.round((p.processed || 0) / p.total * 100) : 0;
            progressBar.style.width = percent + '%';
            if (progressPct) progressPct.textContent = percent + '%';
            // Worker mati: modal tidak boleh mengunci halaman. Job tetap antre dan terpantau ulang saat halaman dibuka.
            btnCancel.disabled = job.worker_alive !== false;
            progressText.textContent = job.status === 'running' && p.total
                ? `Memproses ${p.processed || 0} dari ${p.total} baris. Proses tetap berjalan jika halaman ditutup.`
                : (job.message || 'Menunggu giliran impor.');
        }

        function renderImportSummary(result) {
            const okCount   = Number(result.success || 0);
            const grpCount  = Number(result.groups_created || 0);
            const dupCount  = Number(result.duplicates || 0);
            const failCount = Number(result.failed || 0);

            document.getElementById('impResSuccess').textContent    = String(okCount);
            document.getElementById('impResGroups').textContent     = String(grpCount);
            document.getElementById('impResDuplicates').textContent = String(dupCount);
            document.getElementById('impResFailed').textContent     = String(failCount);

            const failedCard = document.getElementById('impResFailedCard');
            const failedVal  = document.getElementById('impResFailed');
            if (failCount > 0) {
                failedCard.style.background = 'var(--danger-soft)';
                failedCard.style.borderColor = 'rgba(214, 69, 80, 0.28)';
                failedVal.style.color = 'var(--danger)';
            } else {
                failedCard.style.background = 'var(--bg-soft)';
                failedCard.style.borderColor = 'var(--border-color)';
                failedVal.style.color = 'var(--text-primary)';
            }

            const iconWrap = document.getElementById('importResultIcon');
            const subEl    = document.getElementById('importResultSub');
            if (okCount === 0 && (failCount > 0 || dupCount > 0)) {
                iconWrap.style.color = 'var(--warn)';
                iconWrap.innerHTML = '<i class="bi bi-exclamation-circle-fill"></i>';
                subEl.textContent = failCount > 0
                    ? 'Tidak ada akun baru yang tersimpan. Periksa kelengkapan kolom Username, Password, dan Nama Depan.'
                    : 'Seluruh baris pada berkas sudah terdaftar sebelumnya (dilewati sebagai duplikat).';
            } else {
                iconWrap.style.color = 'var(--ok)';
                iconWrap.innerHTML = '<i class="bi bi-check-circle-fill"></i>';
                subEl.textContent = grpCount > 0
                    ? `${okCount} akun siswa berhasil diimpor beserta ${grpCount} grup kelas baru otomatis.`
                    : `${okCount} akun siswa berhasil diimpor ke sistem.`;
            }

            inputsDiv.classList.add('d-none');
            progressDiv.classList.add('d-none');
            modalFooter.classList.add('d-none');
            resultDiv.classList.remove('d-none');
        }

        async function runImport(resume) {
            if (importBusy) return;
            importBusy = true;
            importCompleted = false;
            btnSubmit.disabled = true;
            btnCancel.disabled = true;
            errorAlert.classList.add('d-none');
            resultDiv.classList.add('d-none');
            modalFooter.classList.remove('d-none');
            inputsDiv.classList.add('d-none');
            progressDiv.classList.remove('d-none');
            progressText.textContent = resume ? 'Membaca progres impor...' : 'Mengunggah file...';
            try {
                const result = resume
                    ? await AdminImport.resume(statusBase, jobKey, showProgress)
                    : await AdminImport.submit(importForm.action, new FormData(importForm), statusBase, jobKey, showProgress);
                if (!result) return;
                importCompleted = true;
                renderImportSummary(result);
            } catch (error) {
                const pending = AdminImport.pending(jobKey);
                errorAlert.textContent = error.message + (pending ? ' Job tetap tersimpan. Tekan Lanjutkan Memantau untuk membaca progres kembali.' : '');
                errorAlert.classList.remove('d-none');
                progressText.textContent = pending ? 'Menunggu pemantauan dilanjutkan.' : 'Proses impor dihentikan.';
            } finally {
                importBusy = false;
                btnSubmit.disabled = false;
                btnCancel.disabled = false;
                if (!importCompleted) {
                    const pending = AdminImport.pending(jobKey);
                    importForm.noValidate = pending;
                    inputsDiv.classList.toggle('d-none', pending);
                    if (!pending && errorAlert.classList.contains('d-none')) {
                        progressDiv.classList.add('d-none');
                    }
                    btnSubmit.innerHTML = pending
                        ? '<i class="bi bi-arrow-repeat me-2"></i>Lanjutkan Memantau'
                        : '<i class="bi bi-upload me-2"></i>Mulai Import';
                }
            }
        }

        function resetImportModalUi() {
            errorAlert.classList.add('d-none');
            progressDiv.classList.add('d-none');
            resultDiv.classList.add('d-none');
            inputsDiv.classList.remove('d-none');
            modalFooter.classList.remove('d-none');
            importForm.reset();
        }

        if (btnDone) {
            btnDone.addEventListener('click', function () {
                bootstrap.Modal.getInstance(importModalEl)?.hide();
            });
        }

        if (importModalEl) {
            importModalEl.addEventListener('hidden.bs.modal', function () {
                if (importCompleted) {
                    importCompleted = false;
                    resetImportModalUi();
                    if (typeof window.__refreshUsersAsyncRegion === 'function') {
                        window.__refreshUsersAsyncRegion({ syncGroupSelects: true });
                    } else {
                        window.location.reload();
                    }
                    return;
                }
                if (!importBusy && !AdminImport.pending(jobKey)) {
                    resetImportModalUi();
                }
            });
        }

        importForm.addEventListener('submit', function (event) {
            event.preventDefault();
            runImport(AdminImport.pending(jobKey));
        });
        if (AdminImport.pending(jobKey)) {
            new bootstrap.Modal(importModalEl).show();
            runImport(true);
        }
    }
</script>
<?= $this->endSection() ?>
