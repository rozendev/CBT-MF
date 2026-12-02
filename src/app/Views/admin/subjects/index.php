<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Manajemen Subjek Topik<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       SUBJECTS — scoped tokens
       Spacing: 4 · 8 · 12 · 16 · 24 · 32 · Radius: 4 · 8 · surface
       ════════════════════════════════════════════════════════════ */
    .sj {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --sj-r: var(--radius-lg, 20px);
        --sj-ctl-r: 8px;
        --sj-micro-r: 4px;
        --sj-ctl-h: 36px;
        --sj-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .sj {
        --sj-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .sj-surface {
        background: var(--bg-surface);
        border-radius: var(--sj-r);
        box-shadow: var(--sj-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .sj-surface { background: var(--bg-raised); }

    /* ── Toolbar filter modul (konsentris: R_inner = R - 8px) ── */
    .sj-toolbar {
        --tb-p: var(--s-2);
        --tb-inner-r: max(0px, calc(var(--sj-r) - var(--tb-p)));
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--tb-p);
        margin-bottom: var(--s-5);
    }
    .sj-filter {
        display: flex;
        align-items: center;
        gap: var(--s-2);
        flex: 1 1 320px;
        flex-wrap: wrap;
    }
    .sj-filter-wrap {
        display: inline-flex;
        align-items: center;
        flex: 0 1 360px;
        min-width: min(100%, 220px);
        height: var(--sj-ctl-h);
        padding-left: var(--s-3);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        border-radius: var(--tb-inner-r);
        overflow: clip;
        transition: border-color 0.15s var(--ease);
    }
    .sj-filter-wrap:focus-within {
        border-color: var(--brand-color);
        box-shadow: 0 0 0 3px var(--brand-ring);
    }
    .sj-filter-label {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 0.75rem;
        font-weight: 600;
        color: var(--text-tertiary);
        white-space: nowrap;
        padding-right: var(--s-2);
        margin: 0;
        border-right: 1px solid var(--border-color);
    }
    .sj-filter-label i { font-size: 0.8125rem; line-height: 1; }
    .sj-filter-wrap .form-select {
        height: 100%;
        border: 0;
        border-radius: 0;
        background-color: transparent;
        font-size: 0.84375rem;
        font-weight: 500;
        color: var(--text-primary);
        padding-left: var(--s-3);
        box-shadow: none !important;
        cursor: pointer;
    }
    .sj-filter-wrap .select2-container {
        flex: 1 1 auto;
        min-width: 0;
        width: auto !important;
    }
    .sj-filter-wrap .select2-container--bootstrap-5 .select2-selection {
        min-height: 34px;
        height: 34px;
        border: 0 !important;
        border-radius: 0 !important;
        background-color: transparent !important;
        box-shadow: none !important;
        padding: 0 2rem 0 var(--s-3);
        font-size: 0.84375rem;
        font-weight: 500;
    }
    .sj-reset {
        height: var(--sj-ctl-h);
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding-inline: var(--s-3);
        border-radius: var(--tb-inner-r);
        font-size: 0.8125rem;
    }
    .sj-seg {
        display: inline-flex;
        align-items: center;
        padding: 3px;
        gap: 2px;
        border-radius: var(--tb-inner-r);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
    }
    [data-theme="dark"] .sj-seg { background: var(--bg-body); }
    .sj-seg a {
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
    .sj-seg a:hover { color: var(--text-primary); }
    .sj-seg a.is-active {
        background: var(--bg-surface);
        color: var(--text-primary);
        box-shadow: 0 1px 2px rgba(16, 24, 40, 0.08);
    }
    [data-theme="dark"] .sj-seg a.is-active { background: var(--bg-raised); }
    .sj-search {
        position: relative;
        flex: 0 1 240px;
        min-width: min(100%, 190px);
    }
    .sj-search i {
        position: absolute;
        left: 11px;
        top: 50%;
        transform: translateY(-50%);
        font-size: 0.85rem;
        color: var(--text-tertiary);
        pointer-events: none;
    }
    .sj-search .form-control {
        height: var(--sj-ctl-h);
        padding-left: 32px;
        padding-right: 10px;
        font-size: 0.84375rem;
        border-radius: var(--tb-inner-r);
    }
    .sj-owner-wrap {
        flex: 0 0 auto;
        width: 184px;
    }
    .sj-owner-select {
        height: var(--sj-ctl-h);
        font-size: 0.84375rem;
        border-radius: var(--tb-inner-r);
        width: 100%;
    }
    .sj-owner-wrap .select2-container {
        width: 100% !important;
    }
    .sj-owner-wrap .select2-container--bootstrap-5 .select2-selection {
        min-height: var(--sj-ctl-h);
        height: var(--sj-ctl-h);
        padding: 0 2rem 0 0.7rem;
        font-size: 0.84375rem;
        border-radius: var(--tb-inner-r);
    }

    /* ── List card header & operational table ── */
    .sj-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        min-height: 60px;
        padding: var(--s-3) var(--s-5);
        border-bottom: 1px solid var(--border-color);
    }
    .sj-title {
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
    .sj-count {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        font-weight: 500;
        color: var(--text-tertiary);
    }

    .sj-table { margin: 0; }
    .sj-table thead th {
        padding: 10px var(--s-4);
        font-size: 0.6875rem;
        letter-spacing: 0.06em;
        background: var(--bg-raised) !important;
    }
    [data-theme="dark"] .sj-table thead th { background: var(--bg-soft) !important; }
    .sj-table td { padding: 10px var(--s-4); }
    .sj-table th:first-child, .sj-table td:first-child { padding-left: var(--s-5); }
    .sj-table th:last-child, .sj-table td:last-child { padding-right: var(--s-5); }

    .sj-mod-tag {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 24px;
        padding-inline: var(--s-2);
        border: 1px solid var(--border-color);
        border-radius: var(--sj-micro-r);
        background: var(--bg-soft);
        font-size: 0.75rem;
        font-weight: 500;
        line-height: 1;
        color: var(--text-secondary);
        white-space: nowrap;
        max-width: 24ch;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .sj-mod-tag i { font-size: 0.75rem; line-height: 1; color: var(--text-tertiary); flex: 0 0 auto; }

    .sj-name {
        font-size: 0.875rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
    }
    .sj-id {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        line-height: 1.35;
        color: var(--text-tertiary);
        margin-top: 2px;
    }
    .sj-desc {
        font-size: 0.8125rem;
        line-height: 1.45;
        color: var(--text-secondary);
        max-width: 34ch;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .sj-author {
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
        border-radius: var(--sj-ctl-r);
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

    /* Footer & pagination tabular-nums */
    .sj-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--s-3) var(--s-5);
        border-top: 1px solid var(--border-color);
    }
    .sj-foot .range {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        color: var(--text-tertiary);
    }
    .sj-foot .pagination { margin: 0; }
    .sj-foot .page-link {
        font-variant-numeric: tabular-nums;
        min-width: 32px;
        text-align: center;
        border-radius: var(--sj-ctl-r) !important;
    }

    /* Delete modal */
    .sj-modal-content {
        border-radius: var(--sj-r);
        overflow: clip;
        border: 1px solid var(--border-color);
        background: var(--bg-surface);
    }
    [data-theme="dark"] .sj-modal-content { background: var(--bg-raised); }
    .sj-modal-sub {
        font-size: 0.8125rem;
        line-height: 1.5;
        color: var(--text-secondary);
        max-width: 44ch;
        margin-inline: auto;
        text-wrap: pretty;
    }
    .sj-modal-foot .btn {
        height: var(--sj-ctl-h);
        display: inline-flex;
        align-items: center;
        padding-inline: var(--s-4);
        border-radius: var(--sj-ctl-r);
        font-size: 0.875rem;
    }

    @media (max-width: 767.98px) {
        .sj-head, .sj-foot { padding-inline: var(--s-4); }
        .sj-table th:first-child, .sj-table td:first-child { padding-left: var(--s-4); }
        .sj-table th:last-child, .sj-table td:last-child { padding-right: var(--s-4); }
        .sj-seg {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            width: 100%;
        }
        .sj-seg a { justify-content: center; padding-inline: 8px; }
        .sj-search { order: 1; flex: 1 1 0; min-width: 140px; width: auto; }
        .sj-filter button[type="submit"] { order: 2; }
        .sj-filter-wrap, .sj-owner-wrap { order: 3; flex: 1 1 100%; width: 100%; }
        .sj-filter a.sj-reset { order: 4; width: 100%; justify-content: center; }
    }
    @media (prefers-reduced-motion: reduce) {
        .icon-btn, .sj-filter-wrap { transition: none; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$totalSubjects = $pager ? (int) $pager->getTotal() : count($subjects);
$isGuru        = (bool) ($isGuru ?? false);
$scope         = (string) ($scope ?? 'mine');
$ownerFilter   = $ownerFilter ?? null;
$owners        = is_array($owners ?? null) ? $owners : [];
$search        = (string) ($search ?? '');
$actorUserId   = (int) ($actorUserId ?? (session('user_id') ?? 0));
$fmtNum        = static fn ($n): string => number_format((int) $n, 0, ',', '.');

$buildUrl = static function (array $overrides = []) use ($isGuru, $scope, $ownerFilter, $search, $moduleId): string {
    $params    = [];
    $nextScope = $overrides['scope'] ?? $scope;
    if (!$isGuru && $nextScope === 'all') {
        $params['scope'] = 'all';
    }
    $nextOwner = array_key_exists('owner_id', $overrides) ? $overrides['owner_id'] : $ownerFilter;
    if (!$isGuru && $nextScope === 'all' && $nextOwner !== null && (int) $nextOwner > 0) {
        $params['owner_id'] = (int) $nextOwner;
    }
    $nextModule = array_key_exists('module_id', $overrides) ? $overrides['module_id'] : $moduleId;
    if ($nextModule !== null && $nextModule !== '' && (int) $nextModule > 0) {
        $params['module_id'] = (int) $nextModule;
    }
    $nextSearch = array_key_exists('q', $overrides) ? (string) $overrides['q'] : $search;
    if ($nextSearch !== '') {
        $params['q'] = $nextSearch;
    }
    return base_url('/admin/subjects') . ($params ? '?' . http_build_query($params) : '');
};
$hasActiveFilter = (!empty($moduleId) || $search !== '' || (!$isGuru && $ownerFilter !== null && (int) $ownerFilter > 0));
?>
<div class="sj">

<!-- Page Head -->
<div class="page-head rise">
    <div>
        <div class="eyebrow">Struktur Kurikulum</div>
        <h1>Subjek Topik</h1>
        <p class="sub">Daftar subjek atau topik mata pelajaran di dalam modul.</p>
    </div>
    <div class="actions">
        <a href="<?= base_url('/admin/subjects/create') ?><?= $moduleId ? '?module_id=' . (int) $moduleId : '' ?>" class="btn btn-accent btn-sm">
            <i class="bi bi-plus-circle me-1" aria-hidden="true"></i> Tambah Subjek
        </a>
    </div>
</div>

<!-- Toolbar Filter Modul, Scope & Pencarian -->
<div id="subjectsAsyncRegion" style="transition: opacity 0.15s ease;">
<div class="sj-surface sj-toolbar rise" style="--d:60ms">
    <form action="<?= base_url('/admin/subjects') ?>" method="GET" class="sj-filter" role="search" aria-label="Cari dan filter subjek">
        <?php if (!$isGuru && $scope === 'all'): ?>
            <input type="hidden" name="scope" value="all">
        <?php endif; ?>
        <label class="sj-search mb-0">
            <span class="visually-hidden">Cari subjek</span>
            <i class="bi bi-search" aria-hidden="true"></i>
            <input type="search" class="form-control" name="q" value="<?= esc($search) ?>"
                   placeholder="<?= (!$isGuru && $scope === 'all') ? 'Cari subjek, modul, atau pembuat…' : 'Cari subjek atau modul…' ?>"
                   autocomplete="off">
        </label>
        <div class="sj-filter-wrap">
            <label for="filterModuleId" class="sj-filter-label">
                <i class="bi bi-funnel" aria-hidden="true"></i>
                <span>Modul</span>
            </label>
            <select id="filterModuleId" name="module_id" class="form-select">
                <option value="">Semua Modul</option>
                <?php foreach ($modules as $mod): ?>
                    <option value="<?= (int) $mod->id ?>" <?= ($moduleId == $mod->id) ? 'selected' : '' ?>>
                        <?= esc($mod->name) ?><?= !empty($mod->archived_at) ? ' (Arsip)' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if (!$isGuru && $scope === 'all' && !empty($owners)): ?>
            <div class="sj-owner-wrap">
                <select class="form-select sj-owner-select" name="owner_id" aria-label="Filter pembuat subjek">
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
        <button type="submit" class="btn btn-ghost sj-reset">
            <i class="bi bi-funnel" aria-hidden="true"></i> Cari
        </button>
        <?php if ($hasActiveFilter): ?>
            <a href="<?= esc($buildUrl(['module_id' => null, 'q' => '', 'owner_id' => null]), 'attr') ?>" class="btn btn-ghost sj-reset" data-async-nav>
                <i class="bi bi-x-lg" aria-hidden="true"></i> Reset Filter
            </a>
        <?php endif; ?>
    </form>

    <?php if (!$isGuru): ?>
        <nav class="sj-seg" aria-label="Cakupan pembuat subjek">
            <a href="<?= esc($buildUrl(['scope' => 'mine', 'owner_id' => null, 'module_id' => null]), 'attr') ?>" class="<?= $scope === 'mine' ? 'is-active' : '' ?>">
                <i class="bi bi-person" aria-hidden="true"></i>
                <span>Milik Saya</span>
            </a>
            <a href="<?= esc($buildUrl(['scope' => 'all', 'owner_id' => null, 'module_id' => null]), 'attr') ?>" class="<?= $scope === 'all' ? 'is-active' : '' ?>">
                <i class="bi bi-people" aria-hidden="true"></i>
                <span>Semua Pembuat</span>
            </a>
        </nav>
    <?php endif; ?>
</div>

<!-- Daftar Subjek -->
<section class="sj-surface rise" style="--d:120ms" aria-labelledby="subjectsListTitle">
    <header class="sj-head">
        <h2 class="sj-title" id="subjectsListTitle">
            Daftar Subjek Topik
            <span class="sj-count"><?= $fmtNum($totalSubjects) ?></span>
        </h2>
    </header>

    <div class="table-responsive" style="border-radius: 0;">
        <table class="table table-hover align-middle sj-table">
            <thead>
                <tr>
                    <th scope="col">Modul</th>
                    <th scope="col">Subjek Topik</th>
                    <th scope="col">Deskripsi</th>
                    <th scope="col">Pembuat</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($subjects)): ?>
                    <tr>
                        <td colspan="6">
                            <div class="empty">
                                <div class="empty-icon"><i class="bi bi-bookmark-x" aria-hidden="true"></i></div>
                                <h6>Tidak ada subjek ditemukan</h6>
                                <p>Ubah filter modul atau tambahkan subjek topik baru.</p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($subjects as $subject):
                        $authorDisplay = trim((string) (($subject->author_name ?? '') . ' ' . ($subject->author_lastname ?? '')));
                        if ($authorDisplay === '') {
                            $authorDisplay = (string) ($subject->author_username ?? 'System');
                        }
                        $qLinkParams = ['subject_id' => (int) $subject->id];
                        if (!$isGuru && ($scope === 'all' || (int) ($subject->user_id ?? 0) !== $actorUserId)) {
                            $qLinkParams['scope'] = 'all';
                            if ((int) ($subject->user_id ?? 0) > 0) {
                                $qLinkParams['owner_id'] = (int) $subject->user_id;
                            }
                        }
                    ?>
                        <tr>
                            <td>
                                <span class="sj-mod-tag" title="<?= esc($subject->module_name . (!empty($subject->module_archived_at) ? ' (Arsip)' : ''), 'attr') ?>">
                                    <i class="bi <?= !empty($subject->module_archived_at) ? 'bi-archive' : 'bi-folder' ?>" aria-hidden="true"></i>
                                    <span><?= esc($subject->module_name) ?><?= !empty($subject->module_archived_at) ? ' (Arsip)' : '' ?></span>
                                </span>
                            </td>
                            <td>
                                <div class="sj-name"><?= esc($subject->name) ?></div>
                                <div class="sj-id">#<?= (int) $subject->id ?></div>
                            </td>
                            <td>
                                <div class="sj-desc" title="<?= esc($subject->description ?? '', 'attr') ?>">
                                    <?= esc(!empty($subject->description) ? $subject->description : '—') ?>
                                </div>
                            </td>
                            <td>
                                <span class="sj-author"><?= esc($authorDisplay) ?></span>
                            </td>
                            <td>
                                <?php if ($subject->is_enabled): ?>
                                    <span class="st ok"><span class="st-dot" aria-hidden="true"></span> Aktif</span>
                                <?php else: ?>
                                    <span class="st off"><span class="st-dot" aria-hidden="true"></span> Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="row-actions">
                                    <a href="<?= base_url('/admin/questions?' . http_build_query($qLinkParams)) ?>"
                                       class="icon-btn"
                                       title="Lihat Soal"
                                       aria-label="Lihat soal <?= esc($subject->name, 'attr') ?>">
                                        <i class="bi bi-card-list" aria-hidden="true"></i>
                                    </a>
                                    <a href="<?= base_url('/admin/subjects/edit/' . (int) $subject->id) ?>"
                                       class="icon-btn"
                                       title="Edit"
                                       aria-label="Edit <?= esc($subject->name, 'attr') ?>">
                                        <i class="bi bi-pencil" aria-hidden="true"></i>
                                    </a>
                                    <button type="button"
                                            class="icon-btn is-danger"
                                            title="Hapus"
                                            aria-label="Hapus <?= esc($subject->name, 'attr') ?>"
                                            onclick="confirmDelete(<?= (int) $subject->id ?>, '<?= esc(addslashes((string) $subject->name)) ?>')">
                                        <i class="bi bi-trash" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($pager && $totalSubjects > 0): ?>
        <?php
            $perPage = max(1, (int) $pager->getPerPage());
            $page    = max(1, (int) $pager->getCurrentPage());
            $from    = (($page - 1) * $perPage) + 1;
            $to      = min($totalSubjects, $from + count($subjects) - 1);
        ?>
        <footer class="sj-foot">
            <span class="range"><?php if (count($subjects) > 0): ?><?= $fmtNum($from) ?>–<?= $fmtNum($to) ?> dari <?= $fmtNum($totalSubjects) ?><?php else: ?><?= $fmtNum($totalSubjects) ?> subjek<?php endif; ?></span>
            <?= $pager->links('default', 'bootstrap_pagination') ?>
        </footer>
    <?php endif; ?>
</section>
</div><!-- /#subjectsAsyncRegion -->

</div>

<!-- Delete Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteSubjectModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content sj-modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-danger" id="deleteSubjectModalTitle">
                    <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>Konfirmasi Hapus
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body py-4 text-center">
                <p class="mb-0">Apakah Anda yakin ingin menghapus subjek<br><strong id="deleteSubjectName" class="fs-5 mt-2 d-block"></strong></p>
                <p class="sj-modal-sub mt-2 mb-0">Semua soal di dalam subjek ini juga akan ikut terhapus secara permanen.</p>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center sj-modal-foot">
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
            regionId: 'subjectsAsyncRegion',
            csrfName: '<?= esc(csrf_token()) ?>'
        });
    }

    function confirmDelete(id, name) {
        document.getElementById('deleteSubjectName').textContent = name;
        document.getElementById('deleteForm').action = '<?= base_url('/admin/subjects/delete/') ?>' + id;
        new bootstrap.Modal(document.getElementById('deleteModal')).show();
    }
</script>
<?= $this->endSection() ?>
