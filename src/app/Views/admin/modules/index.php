<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Manajemen Modul<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       MODULES — scoped tokens
       Spacing: 4 · 8 · 12 · 16 · 24 · 32 · Radius: 4 · 8 · surface · pill
       ════════════════════════════════════════════════════════════ */
    .md {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --md-r: var(--radius-lg, 20px);
        --md-ctl-r: 8px;
        --md-micro-r: 4px;
        --md-ctl-h: 36px;
        --md-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .md {
        --md-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .md-surface {
        background: var(--bg-surface);
        border-radius: var(--md-r);
        box-shadow: var(--md-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .md-surface { background: var(--bg-raised); }

    .md-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        min-height: 60px;
        padding: var(--s-3) var(--s-5);
        border-bottom: 1px solid var(--border-color);
    }
    .md-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--s-2) var(--s-5);
        border-bottom: 1px solid var(--border-color);
        background: var(--bg-raised);
    }
    [data-theme="dark"] .md-bar { background: var(--bg-soft); }
    .md-seg-group {
        display: flex;
        align-items: center;
        gap: var(--s-3);
        flex-wrap: wrap;
    }
    .md-seg {
        display: inline-flex;
        align-items: center;
        padding: 3px;
        gap: 2px;
        border-radius: var(--md-ctl-r);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
    }
    [data-theme="dark"] .md-seg { background: var(--bg-body); }
    .md-seg a {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 28px;
        padding-inline: 10px;
        border-radius: 6px;
        font-size: 0.78rem;
        font-weight: 600;
        color: var(--text-secondary);
        text-decoration: none;
        white-space: nowrap;
        transition: background-color 0.15s var(--ease), color 0.15s var(--ease);
    }
    .md-seg a:hover { color: var(--text-primary); }
    .md-seg a.is-active {
        background: var(--bg-surface);
        color: var(--text-primary);
        box-shadow: 0 1px 2px rgba(16, 24, 40, 0.08);
    }
    [data-theme="dark"] .md-seg a.is-active { background: var(--bg-raised); }
    .md-seg .pill-n {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.7rem;
        padding: 1px 6px;
        border-radius: 9999px;
        background: var(--bg-soft);
        color: var(--text-tertiary);
    }
    .md-seg a.is-active .pill-n {
        background: var(--brand-softer);
        color: var(--brand-strong);
    }
    .md-filters {
        display: flex;
        align-items: center;
        gap: var(--s-2);
        flex-wrap: wrap;
        justify-content: flex-end;
    }
    .md-search {
        position: relative;
        width: 220px;
        flex: 0 1 220px;
    }
    .md-search i {
        position: absolute;
        left: 11px;
        top: 50%;
        transform: translateY(-50%);
        font-size: 0.85rem;
        color: var(--text-tertiary);
        pointer-events: none;
    }
    .md-search .form-control {
        height: 34px;
        padding-left: 32px;
        padding-right: 10px;
        font-size: 0.8125rem;
        border-radius: var(--md-ctl-r);
    }
    .md-select-wrap {
        flex: 0 0 auto;
        width: 184px;
    }
    .md-filters .form-select {
        height: 34px;
        font-size: 0.8125rem;
        border-radius: var(--md-ctl-r);
        width: 100%;
    }
    .md-filters .select2-container {
        width: 100% !important;
    }
    .md-filters .select2-container--bootstrap-5 .select2-selection {
        min-height: 34px;
        height: 34px;
        padding: 0 2rem 0 0.65rem;
        font-size: 0.8125rem;
        border-radius: var(--md-ctl-r);
    }
    .md-filters .btn {
        height: 34px;
        border-radius: var(--md-ctl-r);
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 0.8125rem;
        padding-inline: 12px;
        flex: 0 0 auto;
    }
    .st.arch { color: var(--text-secondary); }
    .st.arch .st-dot { background: #d97706; box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.16); }
    .md-title {
        display: flex;
        align-items: baseline;
        gap: var(--s-2);
        margin: 0;
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        letter-spacing: -0.01em;
        color: var(--text-primary);
        text-wrap: balance;
    }
    .md-count {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        font-weight: 500;
        color: var(--text-tertiary);
    }

    .md-table { margin: 0; }
    .md-table thead th {
        padding: 10px var(--s-4);
        font-size: 0.6875rem;
        letter-spacing: 0.06em;
        background: var(--bg-raised) !important;
    }
    [data-theme="dark"] .md-table thead th { background: var(--bg-soft) !important; }
    .md-table td { padding: 10px var(--s-4); }
    .md-table th:first-child, .md-table td:first-child { padding-left: var(--s-5); }
    .md-table th:last-child, .md-table td:last-child { padding-right: var(--s-5); }

    .md-item { display: flex; align-items: center; gap: var(--s-3); min-width: 0; }
    .md-icon {
        width: 32px;
        height: 32px;
        border-radius: var(--md-ctl-r);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        display: inline-grid;
        place-items: center;
        color: var(--text-secondary);
        font-size: 0.9375rem;
        line-height: 1;
        flex: 0 0 auto;
    }
    .md-name {
        font-size: 0.875rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
    }
    .md-id {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        line-height: 1.35;
        color: var(--text-tertiary);
        margin-top: 2px;
    }

    .md-sub-link {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 26px;
        padding-inline: 10px 12px;
        border: 1px solid var(--border-color);
        border-radius: 9999px;
        background: var(--bg-soft);
        color: var(--text-primary);
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1;
        text-decoration: none;
        white-space: nowrap;
        transition: border-color 0.15s var(--ease), background-color 0.15s var(--ease), color 0.15s var(--ease);
    }
    .md-sub-link .num {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
    }
    .md-sub-link i { font-size: 0.75rem; color: var(--text-tertiary); line-height: 1; }
    .md-sub-link:hover {
        border-color: var(--brand-color);
        background: var(--brand-softer);
        color: var(--brand-strong);
    }
    .md-sub-link:hover i { color: var(--brand-color); }
    .md-sub-link:focus-visible { outline: 2px solid var(--brand-ring); outline-offset: 2px; }

    .md-author {
        font-size: 0.8125rem;
        line-height: 1.35;
        color: var(--text-secondary);
        white-space: nowrap;
    }

    /* Status: sinyal semantik saja */
    .st {
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        font-size: 0.8125rem;
        font-weight: 500;
        line-height: 1.3;
        white-space: nowrap;
    }
    .st-dot { width: 6px; height: 6px; border-radius: 50%; flex: 0 0 auto; }
    .st.ok { color: var(--text-primary); }
    .st.ok .st-dot { background: var(--ok); box-shadow: 0 0 0 3px var(--ok-soft); }
    .st.off { color: var(--text-tertiary); }
    .st.off .st-dot { background: var(--border-strong); }

    /* Aksi baris: tombol ikon 32x32 netral */
    .row-actions { display: inline-flex; align-items: center; justify-content: flex-end; gap: 2px; }
    .icon-btn {
        width: 32px;
        height: 32px;
        display: inline-grid;
        place-items: center;
        padding: 0;
        border: 1px solid transparent;
        border-radius: var(--md-ctl-r);
        background: transparent;
        color: var(--text-tertiary);
        font-size: 0.9375rem;
        line-height: 1;
        text-decoration: none;
        cursor: pointer;
        transition: color 0.15s var(--ease), background-color 0.15s var(--ease), border-color 0.15s var(--ease);
    }
    .icon-btn:hover { color: var(--text-primary); background: var(--bg-soft); }
    .icon-btn:focus-visible { outline: 2px solid var(--brand-ring); outline-offset: 1px; }
    .icon-btn.is-danger:hover { color: var(--danger); background: var(--danger-soft); }

    /* Footer & pagination */
    .md-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--s-3) var(--s-5);
        border-top: 1px solid var(--border-color);
    }
    .md-foot .range {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        color: var(--text-tertiary);
    }
    .md-foot .pagination { margin: 0; }
    .md-foot .page-link {
        font-variant-numeric: tabular-nums;
        min-width: 32px;
        text-align: center;
        border-radius: var(--md-ctl-r) !important;
    }

    /* Delete modal */
    .md-modal-content {
        border-radius: var(--md-r);
        overflow: clip;
        border: 1px solid var(--border-color);
        background: var(--bg-surface);
    }
    [data-theme="dark"] .md-modal-content { background: var(--bg-raised); }
    .md-modal-sub {
        font-size: 0.8125rem;
        line-height: 1.5;
        color: var(--text-secondary);
        max-width: 44ch;
        margin-inline: auto;
        text-wrap: pretty;
    }
    .md-modal-foot .btn {
        height: var(--md-ctl-h);
        display: inline-flex;
        align-items: center;
        padding-inline: var(--s-4);
        border-radius: var(--md-ctl-r);
        font-size: 0.875rem;
    }

    @media (max-width: 767.98px) {
        .md-head, .md-bar, .md-foot { padding-inline: var(--s-4); }
        .md-seg-group { width: 100%; gap: var(--s-2); }
        .md-seg {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            width: 100%;
        }
        .md-seg a { justify-content: center; padding-inline: 8px; }
        .md-filters { width: 100%; justify-content: flex-start; }
        .md-search { order: 1; flex: 1 1 0; min-width: 140px; width: auto; }
        .md-filters button[type="submit"] { order: 2; }
        .md-select-wrap { order: 3; flex: 1 1 100%; width: 100%; }
        .md-filters a.btn { order: 4; width: 100%; justify-content: center; }
        .md-table th:first-child, .md-table td:first-child { padding-left: var(--s-4); }
        .md-table td:first-child { min-width: 220px; }
        .md-table th:last-child, .md-table td:last-child { padding-right: var(--s-4); }
    }
    @media (prefers-reduced-motion: reduce) {
        .icon-btn, .md-sub-link { transition: none; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$totalModules  = $pager ? (int) $pager->getTotal() : count($modules);
$isGuru        = (bool) ($isGuru ?? false);
$scope         = (string) ($scope ?? 'mine');
$ownerFilter   = $ownerFilter ?? null;
$owners        = is_array($owners ?? null) ? $owners : [];
$search        = (string) ($search ?? '');
$isArchived    = (bool) ($isArchived ?? false);
$activeCount   = (int) ($activeCount ?? 0);
$archivedCount = (int) ($archivedCount ?? 0);
$actorUserId   = (int) ($actorUserId ?? (session('user_id') ?? 0));
$fmtNum        = static fn ($n): string => number_format((int) $n, 0, ',', '.');

$buildUrl = static function (array $overrides = []) use ($isGuru, $scope, $ownerFilter, $search, $isArchived): string {
    $params = [];
    $nextScope = $overrides['scope'] ?? $scope;
    if (!$isGuru && $nextScope === 'all') {
        $params['scope'] = 'all';
    }
    $nextOwner = array_key_exists('owner_id', $overrides) ? $overrides['owner_id'] : $ownerFilter;
    if (!$isGuru && $nextScope === 'all' && $nextOwner !== null && (int) $nextOwner > 0) {
        $params['owner_id'] = (int) $nextOwner;
    }
    $nextArchived = array_key_exists('archived', $overrides) ? (bool) $overrides['archived'] : $isArchived;
    if ($nextArchived) {
        $params['archived'] = '1';
    }
    $nextSearch = array_key_exists('q', $overrides) ? (string) $overrides['q'] : $search;
    if ($nextSearch !== '') {
        $params['q'] = $nextSearch;
    }
    return base_url('/admin/modules') . ($params ? '?' . http_build_query($params) : '');
};
$hasActiveFilter = ($search !== '' || (!$isGuru && $ownerFilter !== null && (int) $ownerFilter > 0));
?>
<div class="md">

<!-- Page Head -->
<div class="page-head rise">
    <div>
        <div class="eyebrow">Struktur Kurikulum</div>
        <h1>Manajemen Modul</h1>
        <p class="sub">Kelompokkan subjek menjadi modul untuk mempermudah pengorganisasian bank soal.</p>
    </div>
    <div class="actions">
        <a href="<?= base_url('/admin/modules/create') ?>" class="btn btn-accent btn-sm">
            <i class="bi bi-plus-circle me-1" aria-hidden="true"></i> Tambah Modul
        </a>
    </div>
</div>

<!-- Daftar Modul -->
<div id="modulesAsyncRegion" style="transition: opacity 0.15s ease;">
<section class="md-surface rise" style="--d:80ms" aria-labelledby="modulesListTitle">
    <header class="md-head">
        <h2 class="md-title" id="modulesListTitle">
            <?= $isArchived ? 'Arsip Modul' : 'Daftar Modul' ?>
            <span class="md-count"><?= $fmtNum($totalModules) ?></span>
        </h2>

        <form action="<?= base_url('/admin/modules') ?>" method="GET" class="md-filters" role="search" aria-label="Cari dan filter modul">
            <?php if (!$isGuru && $scope === 'all'): ?>
                <input type="hidden" name="scope" value="all">
            <?php endif; ?>
            <?php if ($isArchived): ?>
                <input type="hidden" name="archived" value="1">
            <?php endif; ?>
            <label class="md-search mb-0">
                <span class="visually-hidden">Cari nama modul</span>
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" class="form-control" name="q" value="<?= esc($search) ?>"
                       placeholder="<?= (!$isGuru && $scope === 'all') ? 'Cari modul atau pembuat…' : 'Cari nama modul…' ?>"
                       autocomplete="off">
            </label>
            <?php if (!$isGuru && $scope === 'all' && !empty($owners)): ?>
                <div class="md-select-wrap">
                    <select class="form-select" name="owner_id" aria-label="Filter pembuat modul">
                        <option value="">Semua Pembuat</option>
                        <?php foreach ($owners as $own):
                            $ownLabel = trim((string) (($own->firstname ?? '') . ' ' . ($own->lastname ?? '')));
                            if ($ownLabel === '') {
                                $ownLabel = (string) ($own->username ?? ('User #' . $own->id));
                            }
                        ?>
                            <option value="<?= (int) $own->id ?>" <?= (int) $ownerFilter === (int) $own->id ? 'selected' : '' ?>>
                                <?= esc($ownLabel) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <button type="submit" class="btn btn-ghost">
                <i class="bi bi-funnel" aria-hidden="true"></i> Cari
            </button>
            <?php if ($hasActiveFilter): ?>
                <a href="<?= esc($buildUrl(['q' => '', 'owner_id' => null]), 'attr') ?>" class="btn btn-ghost" title="Reset pencarian" data-async-nav>
                    <i class="bi bi-x-lg" aria-hidden="true"></i> Reset
                </a>
            <?php endif; ?>
        </form>
    </header>

    <div class="md-bar">
        <div class="md-seg-group">
            <nav class="md-seg" aria-label="Status arsip modul">
                <a href="<?= esc($buildUrl(['archived' => false]), 'attr') ?>" class="<?= !$isArchived ? 'is-active' : '' ?>">
                    <i class="bi bi-folder2-open" aria-hidden="true"></i>
                    <span>Aktif</span>
                    <span class="pill-n"><?= $fmtNum($activeCount) ?></span>
                </a>
                <a href="<?= esc($buildUrl(['archived' => true]), 'attr') ?>" class="<?= $isArchived ? 'is-active' : '' ?>">
                    <i class="bi bi-archive" aria-hidden="true"></i>
                    <span>Arsip</span>
                    <span class="pill-n"><?= $fmtNum($archivedCount) ?></span>
                </a>
            </nav>

            <?php if (!$isGuru): ?>
                <nav class="md-seg" aria-label="Cakupan pembuat modul">
                    <a href="<?= esc($buildUrl(['scope' => 'mine', 'owner_id' => null]), 'attr') ?>" class="<?= $scope === 'mine' ? 'is-active' : '' ?>">
                        <i class="bi bi-person" aria-hidden="true"></i>
                        <span>Milik Saya</span>
                    </a>
                    <a href="<?= esc($buildUrl(['scope' => 'all', 'owner_id' => null]), 'attr') ?>" class="<?= $scope === 'all' ? 'is-active' : '' ?>">
                        <i class="bi bi-people" aria-hidden="true"></i>
                        <span>Semua Pembuat</span>
                    </a>
                </nav>
            <?php endif; ?>
        </div>
    </div>

    <div class="table-responsive" style="border-radius: 0;">
        <table class="table table-hover align-middle md-table">
            <thead>
                <tr>
                    <th scope="col">Nama Modul</th>
                    <th scope="col">Jumlah Subjek</th>
                    <th scope="col">Pembuat</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($modules)): ?>
                    <tr>
                        <td colspan="5">
                            <div class="empty">
                                <?php if ($isArchived): ?>
                                    <div class="empty-icon"><i class="bi bi-archive" aria-hidden="true"></i></div>
                                    <h6>Tidak ada modul di arsip</h6>
                                    <p>Modul yang Anda arsipkan akan muncul di sini dan dapat dipulihkan kapan saja.</p>
                                <?php elseif ($hasActiveFilter): ?>
                                    <div class="empty-icon"><i class="bi bi-search" aria-hidden="true"></i></div>
                                    <h6>Tidak ada modul yang cocok</h6>
                                    <p>Ubah kata kunci pencarian atau reset filter untuk melihat modul lainnya.</p>
                                <?php else: ?>
                                    <div class="empty-icon"><i class="bi bi-folder2" aria-hidden="true"></i></div>
                                    <h6>Belum ada modul</h6>
                                    <p><?= (!$isGuru && $scope === 'mine') ? 'Buat modul pertama Anda, atau beralih ke Semua Pembuat untuk melihat modul milik guru lain.' : 'Buat modul pertama untuk mulai mengelompokkan subjek dan soal.' ?></p>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($modules as $module):
                        $authorDisplay = trim((string) (($module->author_name ?? '') . ' ' . ($module->author_lastname ?? '')));
                        if ($authorDisplay === '') {
                            $authorDisplay = (string) ($module->author_username ?? 'System');
                        }
                        $subLinkParams = ['module_id' => (int) $module->id];
                        if (!$isGuru && ($scope === 'all' || (int) ($module->user_id ?? 0) !== $actorUserId)) {
                            $subLinkParams['scope'] = 'all';
                            if ((int) ($module->user_id ?? 0) > 0) {
                                $subLinkParams['owner_id'] = (int) $module->user_id;
                            }
                        }
                        $moduleIsArchived = !empty($module->archived_at);
                    ?>
                        <tr>
                            <td>
                                <div class="md-item">
                                    <div class="md-icon" aria-hidden="true">
                                        <i class="bi <?= $moduleIsArchived ? 'bi-archive' : 'bi-folder' ?>"></i>
                                    </div>
                                    <div style="min-width: 0;">
                                        <div class="md-name"><?= esc($module->name) ?></div>
                                        <div class="md-id">#<?= (int) $module->id ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <a href="<?= base_url('/admin/subjects?' . http_build_query($subLinkParams)) ?>"
                                   class="md-sub-link"
                                   title="Lihat daftar subjek di modul ini">
                                    <span class="num"><?= $fmtNum($module->subject_count) ?></span>
                                    <span>Subjek</span>
                                    <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
                                </a>
                            </td>
                            <td>
                                <span class="md-author"><?= esc($authorDisplay) ?></span>
                            </td>
                            <td>
                                <?php if ($moduleIsArchived): ?>
                                    <span class="st arch" title="Diarsipkan pada <?= esc($module->archived_at, 'attr') ?>">
                                        <span class="st-dot" aria-hidden="true"></span> Diarsipkan
                                    </span>
                                <?php elseif ($module->is_enabled): ?>
                                    <span class="st ok"><span class="st-dot" aria-hidden="true"></span> Aktif</span>
                                <?php else: ?>
                                    <span class="st off"><span class="st-dot" aria-hidden="true"></span> Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="row-actions">
                                    <?php if ($moduleIsArchived): ?>
                                        <button type="button"
                                                class="icon-btn"
                                                title="Pulihkan dari Arsip"
                                                aria-label="Pulihkan <?= esc($module->name, 'attr') ?>"
                                                onclick="confirmArchiveModule(<?= (int) $module->id ?>, '<?= esc(addslashes((string) $module->name)) ?>', false)">
                                            <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                                        </button>
                                    <?php else: ?>
                                        <button type="button"
                                                class="icon-btn"
                                                title="Arsipkan"
                                                aria-label="Arsipkan <?= esc($module->name, 'attr') ?>"
                                                onclick="confirmArchiveModule(<?= (int) $module->id ?>, '<?= esc(addslashes((string) $module->name)) ?>', true)">
                                            <i class="bi bi-archive" aria-hidden="true"></i>
                                        </button>
                                    <?php endif; ?>
                                    <a href="<?= base_url('/admin/modules/edit/' . (int) $module->id) ?>"
                                       class="icon-btn"
                                       title="Edit"
                                       aria-label="Edit <?= esc($module->name, 'attr') ?>">
                                        <i class="bi bi-pencil" aria-hidden="true"></i>
                                    </a>
                                    <?php if ($module->id != 1): ?>
                                        <button type="button"
                                                class="icon-btn is-danger"
                                                title="Hapus"
                                                aria-label="Hapus <?= esc($module->name, 'attr') ?>"
                                                onclick="confirmDelete(<?= (int) $module->id ?>, '<?= esc(addslashes((string) $module->name)) ?>')">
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

    <?php if ($pager && $totalModules > 0): ?>
        <?php
            $perPage = max(1, (int) $pager->getPerPage());
            $page    = max(1, (int) $pager->getCurrentPage());
            $from    = (($page - 1) * $perPage) + 1;
            $to      = min($totalModules, $from + count($modules) - 1);
        ?>
        <footer class="md-foot">
            <span class="range"><?php if (count($modules) > 0): ?><?= $fmtNum($from) ?>–<?= $fmtNum($to) ?> dari <?= $fmtNum($totalModules) ?><?php else: ?><?= $fmtNum($totalModules) ?> modul<?php endif; ?></span>
            <?= $pager->links('default', 'bootstrap_pagination') ?>
        </footer>
    <?php endif; ?>
</section>
</div><!-- /#modulesAsyncRegion -->

</div>

<!-- Archive / Unarchive Modal -->
<div class="modal fade" id="archiveModal" tabindex="-1" aria-labelledby="archiveModuleModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content md-modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold" id="archiveModuleModalTitle">
                    <i class="bi bi-archive me-2" aria-hidden="true"></i><span id="archiveModuleActionTitle">Arsipkan Modul</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body py-4 text-center">
                <p class="mb-0" id="archiveModulePrompt">Apakah Anda yakin ingin mengarsipkan modul</p>
                <strong id="archiveModuleName" class="fs-5 mt-2 d-block"></strong>
                <p class="md-modal-sub mt-2 mb-0" id="archiveModuleNote"></p>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center md-modal-foot">
                <button type="button" class="btn btn-ghost" data-bs-dismiss="modal">Batal</button>
                <form id="archiveModuleForm" method="POST" class="d-inline">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-accent" id="archiveModuleSubmitBtn">Ya, Arsipkan</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Delete Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModuleModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content md-modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-danger" id="deleteModuleModalTitle">
                    <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>Konfirmasi Hapus
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body py-4 text-center">
                <p class="mb-0">Apakah Anda yakin ingin menghapus modul<br><strong id="deleteModuleName" class="fs-5 mt-2 d-block"></strong></p>
                <p class="md-modal-sub mt-2 mb-0">Semua subjek dan soal di dalam modul ini juga akan ikut terhapus secara permanen.</p>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center md-modal-foot">
                <button type="button" class="btn btn-ghost" data-bs-dismiss="modal">Batal</button>
                <form id="deleteForm" method="POST" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="_method" value="DELETE">
                    <button type="submit" class="btn btn-danger">Ya, Hapus</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/admin-async-region.js?v=' . (@filemtime(FCPATH . 'assets/admin-async-region.js') ?: '1')) ?>"></script>
<script>
    if (window.CbtAdminAsyncRegion) {
        window.CbtAdminAsyncRegion.bind({
            regionId: 'modulesAsyncRegion',
            csrfName: '<?= esc(csrf_token()) ?>'
        });
    }

    function confirmArchiveModule(id, name, toArchive) {
        document.getElementById('archiveModuleName').textContent = name;
        const form = document.getElementById('archiveModuleForm');
        const titleEl = document.getElementById('archiveModuleActionTitle');
        const promptEl = document.getElementById('archiveModulePrompt');
        const noteEl = document.getElementById('archiveModuleNote');
        const submitBtn = document.getElementById('archiveModuleSubmitBtn');

        if (toArchive) {
            titleEl.textContent = 'Arsipkan Modul';
            promptEl.textContent = 'Apakah Anda yakin ingin mengarsipkan modul berikut?';
            noteEl.textContent = 'Modul terarsip disembunyikan dari dropdown pembuatan subjek/set soal baru, namun soal dan ujian lama yang sudah memakainya tetap utuh.';
            submitBtn.textContent = 'Ya, Arsipkan';
            form.action = '<?= base_url('/admin/modules/archive/') ?>' + id;
        } else {
            titleEl.textContent = 'Pulihkan Modul dari Arsip';
            promptEl.textContent = 'Apakah Anda yakin ingin memulihkan modul berikut?';
            noteEl.textContent = 'Modul akan kembali tampil pada daftar aktif dan tersedia kembali untuk pembuatan subjek/set soal baru.';
            submitBtn.textContent = 'Ya, Pulihkan';
            form.action = '<?= base_url('/admin/modules/unarchive/') ?>' + id;
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('archiveModal')).show();
    }

    function confirmDelete(id, name) {
        document.getElementById('deleteModuleName').textContent = name;
        document.getElementById('deleteForm').action = '<?= base_url('/admin/modules/delete/') ?>' + id;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteModal')).show();
    }
</script>
<?= $this->endSection() ?>
