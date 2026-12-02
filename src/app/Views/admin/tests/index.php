<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Manajemen Ujian<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       TESTS INDEX — scoped tokens
       Spacing: 4 · 8 · 12 · 16 · 24 · 32 · Radius: 4 · 8 · surface · pill
       ════════════════════════════════════════════════════════════ */
    .tests-page {
        --s-1: 4px;  --s-2: 8px;  --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --t-r: var(--radius-lg, 20px);
        --t-ctl-r: 8px;
        --t-micro-r: 4px;
        --t-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .tests-page {
        --t-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .t-surface {
        background: var(--bg-surface);
        border-radius: var(--t-r);
        box-shadow: var(--t-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .t-surface { background: var(--bg-raised); }

    .t-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        min-height: 58px;
        padding: var(--s-3) var(--s-5);
        border-bottom: 1px solid var(--border-color);
    }
    .t-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--s-2) var(--s-5);
        border-bottom: 1px solid var(--border-color);
        background: var(--bg-raised);
    }
    [data-theme="dark"] .t-bar { background: var(--bg-soft); }
    .t-seg-group {
        display: flex;
        align-items: center;
        gap: var(--s-3);
        flex-wrap: wrap;
    }
    .t-seg {
        display: inline-flex;
        align-items: center;
        padding: 3px;
        gap: 2px;
        border-radius: var(--t-ctl-r);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
    }
    [data-theme="dark"] .t-seg { background: var(--bg-body); }
    .t-seg a {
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
    .t-seg a:hover { color: var(--text-primary); }
    .t-seg a.is-active {
        background: var(--bg-surface);
        color: var(--text-primary);
        box-shadow: 0 1px 2px rgba(16, 24, 40, 0.08);
    }
    [data-theme="dark"] .t-seg a.is-active { background: var(--bg-raised); }
    .t-seg .pill-n {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.7rem;
        padding: 1px 6px;
        border-radius: 9999px;
        background: var(--bg-soft);
        color: var(--text-tertiary);
    }
    .t-seg a.is-active .pill-n {
        background: var(--brand-softer);
        color: var(--brand-strong);
    }
    .st.arch { color: var(--text-secondary); }
    .st.arch .st-dot { background: #d97706; box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.16); }
    .t-filters {
        display: flex;
        align-items: center;
        gap: var(--s-2);
        flex-wrap: wrap;
        justify-content: flex-end;
    }
    .t-search {
        position: relative;
        width: 220px;
        flex: 0 1 220px;
    }
    .t-search i {
        position: absolute;
        left: 11px;
        top: 50%;
        transform: translateY(-50%);
        font-size: 0.85rem;
        color: var(--text-tertiary);
        pointer-events: none;
    }
    .t-search .form-control {
        height: 34px;
        padding-left: 32px;
        padding-right: 10px;
        font-size: 0.8125rem;
        border-radius: var(--t-ctl-r);
    }
    .t-select-wrap {
        flex: 0 0 auto;
        width: 152px;
    }
    .t-select-wrap.is-owner {
        width: 184px;
    }
    .t-filters .form-select {
        height: 34px;
        font-size: 0.8125rem;
        border-radius: var(--t-ctl-r);
        width: 100%;
    }
    .t-filters .select2-container {
        width: 100% !important;
    }
    .t-filters .select2-container--bootstrap-5 .select2-selection {
        min-height: 34px;
        height: 34px;
        padding: 0 2rem 0 0.65rem;
        font-size: 0.8125rem;
        border-radius: var(--t-ctl-r);
    }
    .t-filters .btn {
        height: 34px;
        border-radius: var(--t-ctl-r);
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 0.8125rem;
        padding-inline: 12px;
        flex: 0 0 auto;
    }
    .t-owner-tag {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        font-size: 0.72rem;
        color: var(--text-secondary);
        white-space: nowrap;
    }
    .t-owner-tag i { font-size: 0.72rem; color: var(--text-tertiary); }
    .t-title {
        display: flex;
        align-items: baseline;
        gap: var(--s-2);
        margin: 0;
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        color: var(--text-primary);
    }
    .t-count {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        font-weight: 500;
        color: var(--text-tertiary);
    }

    /* Operational table: compact density */
    .t-table { margin: 0; }
    .t-table thead th {
        padding: 10px var(--s-4);
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        background: var(--bg-raised) !important;
        border-bottom: 1px solid var(--border-color);
        white-space: nowrap;
    }
    [data-theme="dark"] .t-table thead th { background: var(--bg-soft) !important; }
    .t-table td {
        padding: 10px var(--s-4);
        border-bottom: 1px solid var(--border-color);
        vertical-align: middle;
    }
    .t-table tbody tr:last-child td { border-bottom: 0; }
    .t-table th:first-child, .t-table td:first-child { padding-left: var(--s-5); }
    .t-table th:last-child, .t-table td:last-child { padding-right: var(--s-5); }

    .t-item { display: flex; align-items: center; gap: var(--s-3); min-width: 0; }
    .t-item .avatar-tile {
        width: 34px;
        height: 34px;
        border-radius: var(--t-ctl-r);
        font-size: 0.9375rem;
        flex: 0 0 auto;
    }
    .t-name {
        font-size: 0.875rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
    }
    .t-meta {
        display: flex;
        align-items: center;
        gap: var(--s-2);
        flex-wrap: wrap;
        margin-top: 2px;
        font-size: 0.75rem;
        line-height: 1.35;
        color: var(--text-tertiary);
    }
    .t-id {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        color: var(--text-tertiary);
    }
    .t-meta .sep {
        width: 3px;
        height: 3px;
        border-radius: 50%;
        background: var(--border-strong);
        flex: 0 0 auto;
    }

    /* Mode ujian: struktural netral, bukan pelangi warna */
    .mode-tag {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: 0.75rem;
        font-weight: 500;
        line-height: 1.25;
        color: var(--text-secondary);
        white-space: nowrap;
    }
    .mode-tag i { font-size: 0.75rem; line-height: 1; color: var(--text-tertiary); }
    .mode-tag.is-static { color: var(--text-primary); font-weight: 600; }
    .mode-tag.is-static i { color: var(--brand-color); }

    /* Jadwal & durasi: tabular-nums */
    .t-sched {
        display: grid;
        gap: 2px;
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        line-height: 1.4;
        color: var(--text-secondary);
        white-space: nowrap;
    }
    .t-sched-row { display: inline-flex; align-items: center; gap: 6px; }
    .t-sched-row i { font-size: 0.75rem; line-height: 1; color: var(--text-tertiary); }
    .t-sched-muted { color: var(--text-tertiary); font-size: 0.8125rem; }

    .t-dur {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        font-weight: 600;
        color: var(--text-primary);
        white-space: nowrap;
    }
    .t-dur i { font-size: 0.8125rem; line-height: 1; color: var(--text-tertiary); }
    .t-dur.is-open { font-family: inherit; font-weight: 500; color: var(--text-tertiary); }

    /* Status: warna semantik hanya untuk sinyal live/nonaktif */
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

    /* Aksi baris seragam .icon-btn 32px */
    .row-actions { display: inline-flex; align-items: center; justify-content: flex-end; gap: 2px; }
    .icon-btn {
        width: 32px;
        height: 32px;
        display: inline-grid;
        place-items: center;
        padding: 0;
        border: 1px solid transparent;
        border-radius: var(--t-ctl-r);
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

    /* Pagination footer */
    .t-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--s-3) var(--s-5);
        border-top: 1px solid var(--border-color);
    }
    .t-foot .range {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        color: var(--text-tertiary);
    }
    .t-foot .pagination { margin: 0; }
    .t-foot .page-link {
        font-variant-numeric: tabular-nums;
        min-width: 32px;
        text-align: center;
        border-radius: var(--t-ctl-r) !important;
    }

    /* Offcanvas Action Sheet — override Bootstrap .offcanvas.offcanvas-bottom (30vh) specificity */
    .offcanvas.offcanvas-bottom.t-sheet {
        --sh-r: var(--t-r);
        --bs-offcanvas-height: auto;
        height: auto;
        max-height: min(85dvh, 720px);
        background: var(--bg-surface);
        color: var(--text-primary);
        border-top: 1px solid var(--border-color);
        border-top-left-radius: var(--sh-r);
        border-top-right-radius: var(--sh-r);
        box-shadow: 0 -12px 40px -12px rgba(16, 24, 40, 0.22);
        overflow: hidden;
    }
    @media (min-width: 768px) {
        .offcanvas.offcanvas-bottom.t-sheet {
            max-width: 720px;
            margin-inline: auto;
            border-inline: 1px solid var(--border-color);
        }
    }
    [data-theme="dark"] .offcanvas.offcanvas-bottom.t-sheet {
        background: var(--bg-raised);
        box-shadow: 0 -16px 48px -12px rgba(0, 0, 0, 0.55);
    }
    .t-sheet-handle {
        width: 40px;
        height: 4px;
        margin: var(--s-2) auto var(--s-1);
        border-radius: 9999px;
        background: var(--border-strong);
        flex: 0 0 auto;
    }
    .t-sheet-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        padding: var(--s-2) var(--s-5) var(--s-3);
        border-bottom: 1px solid var(--border-color);
        flex: 0 0 auto;
    }
    .t-sheet-eyebrow {
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
    }
    .t-sheet-title {
        margin: 2px 0 0;
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        color: var(--text-primary);
    }
    .t-sheet-body {
        flex: 1 1 auto;
        min-height: 0;
        padding: var(--s-4) var(--s-5) calc(var(--s-5) + env(safe-area-inset-bottom, 0px));
        overflow-y: auto;
        -webkit-overflow-scrolling: touch;
    }
    .t-sheet-wrap { max-width: 660px; margin: 0 auto; display: grid; gap: var(--s-4); }
    .t-sheet-group-label {
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        margin: 0 0 var(--s-2);
    }
    .t-sheet-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: var(--s-2);
    }
    .t-sheet-grid.is-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .t-sheet-tile {
        display: flex;
        align-items: center;
        gap: var(--s-3);
        width: 100%;
        padding: var(--s-3);
        border: 1px solid var(--border-color);
        border-radius: var(--t-ctl-r);
        background: var(--bg-soft);
        color: var(--text-primary);
        text-decoration: none;
        text-align: left;
        cursor: pointer;
        transition: background-color 0.15s var(--ease), border-color 0.15s var(--ease);
    }
    .t-sheet-tile:hover {
        background: var(--bg-surface);
        border-color: var(--border-strong);
        color: var(--text-primary);
    }
    [data-theme="dark"] .t-sheet-tile:hover { background: var(--bg-body); }
    .t-sheet-tile:focus-visible { outline: 2px solid var(--brand-ring); outline-offset: 1px; }
    .t-sheet-tile.is-full { grid-column: 1 / -1; }
    .t-sheet-tile.is-danger:hover {
        border-color: color-mix(in srgb, var(--danger) 45%, transparent);
        background: var(--danger-soft);
        color: var(--danger);
    }
    .t-sheet-tile.is-danger:hover .t-sheet-ico { color: var(--danger); }
    .t-sheet-ico {
        width: 36px;
        height: 36px;
        border-radius: var(--t-micro-r);
        background: var(--bg-surface);
        border: 1px solid var(--border-color);
        color: var(--text-secondary);
        display: inline-grid;
        place-items: center;
        font-size: 1rem;
        flex: 0 0 auto;
    }
    [data-theme="dark"] .t-sheet-ico { background: var(--bg-raised); }
    .t-sheet-tile-title { font-size: 0.84375rem; font-weight: 600; line-height: 1.25; }
    .t-sheet-tile-sub { font-size: 0.75rem; line-height: 1.3; color: var(--text-tertiary); margin-top: 2px; }

    /* Modal surface */
    .t-modal .modal-content {
        background: var(--bg-surface);
        color: var(--text-primary);
        border: 1px solid var(--border-color);
        border-radius: var(--t-r);
        overflow: clip;
    }
    [data-theme="dark"] .t-modal .modal-content { background: var(--bg-raised); }
    .t-modal .btn { border-radius: var(--t-ctl-r); height: 36px; display: inline-flex; align-items: center; padding-inline: 16px; }

    /* Peringatan ujian statis lama (sebelum update aset/template terbaru) */
    .t-stale-banner {
        display: flex;
        align-items: flex-start;
        gap: var(--s-3);
        padding: var(--s-3) var(--s-4);
        margin-bottom: var(--s-4);
        border-radius: var(--t-r);
        border: 1px solid rgba(217, 119, 6, 0.35);
        background: rgba(245, 158, 11, 0.10);
        color: var(--text-primary);
        font-size: 0.84rem;
        line-height: 1.5;
    }
    .t-stale-banner > i {
        color: #d97706;
        font-size: 1.1rem;
        margin-top: 2px;
        flex: 0 0 auto;
    }
    .mode-tag.is-stale {
        background: rgba(245, 158, 11, 0.14);
        border: 1px solid rgba(217, 119, 6, 0.35);
        color: #b45309;
    }
    [data-theme="dark"] .mode-tag.is-stale { color: #fbbf24; }
    .t-sheet-stale-note {
        display: flex;
        align-items: flex-start;
        gap: var(--s-2);
        padding: var(--s-2) var(--s-3);
        margin-bottom: var(--s-2);
        border-radius: var(--t-ctl-r);
        border: 1px solid rgba(217, 119, 6, 0.35);
        background: rgba(245, 158, 11, 0.10);
        color: var(--text-primary);
        font-size: 0.78rem;
        line-height: 1.45;
    }
    .t-sheet-stale-note i { color: #d97706; margin-top: 2px; flex: 0 0 auto; }

    @media (max-width: 767.98px) {
        .t-head, .t-bar, .t-foot { padding-inline: var(--s-4); }
        .t-seg-group { width: 100%; gap: var(--s-2); }
        .t-seg {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            width: 100%;
        }
        .t-seg a { justify-content: center; padding-inline: 8px; }
        .t-filters { width: 100%; justify-content: flex-start; }
        .t-search { order: 1; flex: 1 1 0; min-width: 140px; width: auto; }
        .t-filters button[type="submit"] { order: 2; }
        .t-select-wrap, .t-select-wrap.is-owner { order: 3; flex: 1 1 100%; width: 100%; }
        .t-filters a.btn { order: 4; width: 100%; justify-content: center; }
        .t-table th:first-child, .t-table td:first-child { padding-left: var(--s-4); }
        .t-table td:first-child { min-width: 248px; }
        .t-table th:last-child, .t-table td:last-child { padding-right: var(--s-4); }
        .t-meta { gap: 4px 10px; }
        .t-meta .sep { display: none; }
        .t-sheet-head, .t-sheet-body { padding-inline: var(--s-4); }
        .t-sheet-grid, .t-sheet-grid.is-3 { grid-template-columns: minmax(0, 1fr); }
    }
    @media (prefers-reduced-motion: reduce) {
        .icon-btn, .t-sheet-tile { transition: none; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$totalTests          = $pager ? (int) $pager->getTotal() : count($tests);
$outdatedStaticIds   = is_array($outdatedStaticIds ?? null) ? $outdatedStaticIds : [];
$outdatedStaticTotal = (int) ($outdatedStaticTotal ?? count($outdatedStaticIds));
$search              = (string) ($search ?? '');
$statusFilter        = (string) ($statusFilter ?? '');
$ownerFilter         = $ownerFilter ?? null;
$owners              = is_array($owners ?? null) ? $owners : [];
$isGuru              = (bool) ($isGuru ?? false);
$scope               = (string) ($scope ?? 'mine');
$isArchived          = (bool) ($isArchived ?? false);
$activeCount         = (int) ($activeCount ?? 0);
$archivedCount       = (int) ($archivedCount ?? 0);
$hasActiveFilter     = ($search !== '' || $statusFilter !== '' || (!$isGuru && $ownerFilter !== null && (int) $ownerFilter > 0));
$fmtNum = static fn ($n): string => number_format((int) $n, 0, ',', '.');

$buildUrl = static function (array $overrides = []) use ($isGuru, $scope, $ownerFilter, $search, $statusFilter, $isArchived): string {
    $params    = [];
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
    $nextStatus = array_key_exists('status', $overrides) ? (string) $overrides['status'] : $statusFilter;
    if (!$nextArchived && $nextStatus !== '') {
        $params['status'] = $nextStatus;
    }
    $nextSearch = array_key_exists('q', $overrides) ? (string) $overrides['q'] : $search;
    if ($nextSearch !== '') {
        $params['q'] = $nextSearch;
    }
    return base_url('/admin/tests') . ($params ? '?' . http_build_query($params) : '');
};
?>
<div class="tests-page">

<!-- Page Head (1 Primary CTA) -->
<div class="page-head rise">
    <div>
        <div class="eyebrow">Manajemen Ujian</div>
        <h1>Daftar Ujian</h1>
        <p class="sub">Atur definisi ujian, jadwal pelaksanaan, durasi, dan mode pelaksanaan di satu tempat.</p>
    </div>
    <div class="actions">
        <a href="<?= base_url('/admin/tests/create') ?>" class="btn btn-accent btn-sm">
            <i class="bi bi-plus-circle me-1" aria-hidden="true"></i> Buat Ujian Baru
        </a>
    </div>
</div>

<?php if (!$isArchived && $outdatedStaticTotal > 0): ?>
<div class="t-stale-banner rise" role="alert" style="--d:40ms">
    <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
    <div>
        <strong><?= $fmtNum($outdatedStaticTotal) ?> ujian Mode Statis dibuat sebelum pembaruan terbaru.</strong>
        Berkas HTML statis lama masih memuat aset/template versi sebelumnya. Klik tombol aksi (<i class="bi bi-three-dots-vertical" aria-hidden="true"></i>) lalu pilih <strong>Update HTML</strong> pada ujian bertanda <strong>Perlu Update HTML</strong> agar peserta memakai perbaikan timer, performa mobile, dan font terbaru.
    </div>
</div>
<?php endif; ?>

<div id="testsAsyncRegion" style="transition: opacity 0.15s ease;">
<section class="t-surface rise" style="--d:80ms" aria-labelledby="testsListTitle">
    <header class="t-head">
        <h2 class="t-title" id="testsListTitle">
            <?= $isArchived ? 'Arsip Ujian' : 'Daftar Ujian' ?>
            <span class="t-count"><?= $fmtNum($totalTests) ?></span>
        </h2>
        <form action="<?= base_url('/admin/tests') ?>" method="GET" class="t-filters" role="search" aria-label="Cari dan filter ujian">
            <?php if (!$isGuru && $scope === 'all'): ?>
                <input type="hidden" name="scope" value="all">
            <?php endif; ?>
            <?php if ($isArchived): ?>
                <input type="hidden" name="archived" value="1">
            <?php endif; ?>
            <label class="t-search mb-0">
                <span class="visually-hidden">Cari nama ujian</span>
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" class="form-control" name="q" value="<?= esc($search) ?>"
                       placeholder="<?= (!$isGuru && $scope === 'all') ? 'Cari nama ujian atau pembuat…' : 'Cari nama ujian…' ?>"
                       autocomplete="off">
            </label>
            <?php if (!$isGuru && $scope === 'all' && !empty($owners)): ?>
                <div class="t-select-wrap is-owner">
                    <select class="form-select" name="owner_id" aria-label="Filter pembuat ujian">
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
            <?php if (!$isArchived): ?>
                <div class="t-select-wrap">
                    <select class="form-select" name="status" aria-label="Filter status ujian">
                        <option value="">Semua Status</option>
                        <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Aktif</option>
                        <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
                    </select>
                </div>
            <?php endif; ?>
            <button type="submit" class="btn btn-ghost">
                <i class="bi bi-funnel" aria-hidden="true"></i> Cari
            </button>
            <?php if ($hasActiveFilter): ?>
                <a href="<?= esc($buildUrl(['q' => '', 'status' => '', 'owner_id' => null]), 'attr') ?>" class="btn btn-ghost" title="Reset filter" data-async-nav>
                    <i class="bi bi-x-lg" aria-hidden="true"></i> Reset
                </a>
            <?php endif; ?>
        </form>
    </header>

    <div class="t-bar">
        <div class="t-seg-group">
            <nav class="t-seg" aria-label="Status arsip ujian">
                <a href="<?= esc($buildUrl(['archived' => false]), 'attr') ?>" class="<?= !$isArchived ? 'is-active' : '' ?>">
                    <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                    <span>Aktif</span>
                    <span class="pill-n"><?= $fmtNum($activeCount) ?></span>
                </a>
                <a href="<?= esc($buildUrl(['archived' => true, 'status' => '']), 'attr') ?>" class="<?= $isArchived ? 'is-active' : '' ?>">
                    <i class="bi bi-archive" aria-hidden="true"></i>
                    <span>Arsip</span>
                    <span class="pill-n"><?= $fmtNum($archivedCount) ?></span>
                </a>
            </nav>

            <?php if (!$isGuru): ?>
                <nav class="t-seg" aria-label="Cakupan pembuat ujian">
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
        <table class="table table-hover align-middle t-table">
            <thead>
                <tr>
                    <th scope="col">Nama Ujian</th>
                    <th scope="col">Jadwal Pelaksanaan</th>
                    <th scope="col">Durasi</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($tests)): ?>
                    <tr>
                        <td colspan="5">
                            <div class="empty">
                                <?php if ($hasActiveFilter): ?>
                                    <div class="empty-icon"><i class="bi bi-search" aria-hidden="true"></i></div>
                                    <h6>Tidak ada ujian yang cocok</h6>
                                    <p>Coba ubah kata kunci pencarian atau reset filter untuk melihat ujian lainnya.</p>
                                    <a href="<?= esc($buildUrl(['q' => '', 'status' => '', 'owner_id' => null]), 'attr') ?>" class="btn btn-ghost btn-sm mt-2">
                                        <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i> Reset Filter
                                    </a>
                                <?php elseif ($isArchived): ?>
                                    <div class="empty-icon"><i class="bi bi-archive" aria-hidden="true"></i></div>
                                    <h6>Tidak ada ujian di arsip</h6>
                                    <p>Ujian yang diarsipkan akan tersimpan rapi di sini tanpa menghapus riwayat nilai dan laporan.</p>
                                <?php else: ?>
                                    <div class="empty-icon"><i class="bi bi-calendar-x" aria-hidden="true"></i></div>
                                    <h6>Belum ada ujian yang dibuat</h6>
                                    <p><?= (!$isGuru && $scope === 'mine') ? 'Buat ujian pertama Anda, atau beralih ke Semua Pembuat untuk melihat ujian milik guru lain.' : 'Buat ujian pertama Anda untuk mulai menjadwalkan pelaksanaan dan mengundang peserta.' ?></p>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($tests as $t): ?>
                        <tr>
                            <td>
                                <div class="t-item">
                                    <div class="avatar-tile ink" aria-hidden="true"><i class="bi bi-file-earmark-text"></i></div>
                                    <div style="min-width: 0;">
                                        <div class="t-name"><?= esc($t->name) ?></div>
                                        <div class="t-meta">
                                            <span class="t-id">#<?= (int) $t->id ?></span>
                                            <?php if (!$isGuru):
                                                $ownerDisplay = trim((string) (($t->owner_firstname ?? '') . ' ' . ($t->owner_lastname ?? '')));
                                                if ($ownerDisplay === '') {
                                                    $ownerDisplay = (string) ($t->owner_username ?? '');
                                                }
                                            ?>
                                                <?php if ($ownerDisplay !== ''): ?>
                                                    <span class="sep" aria-hidden="true"></span>
                                                    <span class="t-owner-tag" title="Pembuat ujian"><i class="bi bi-person" aria-hidden="true"></i><?= esc($ownerDisplay) ?></span>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                            <span class="sep" aria-hidden="true"></span>
                                            <?php $isStaticOutdated = !empty($outdatedStaticIds[(int) $t->id]); ?>
                                            <?php if ($t->exam_mode == 'static'): ?>
                                                <span class="mode-tag is-static"><i class="bi bi-lightning-charge-fill" aria-hidden="true"></i> Static Mode</span>
                                                <?php if ($isStaticOutdated): ?>
                                                    <span class="mode-tag is-stale" title="Dibuat sebelum pembaruan aset/template terbaru — klik menu aksi (⋮) lalu Update HTML">
                                                        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i> Perlu Update HTML
                                                    </span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="mode-tag"><i class="bi bi-sliders2" aria-hidden="true"></i> Normal Mode</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php if ($t->begin_time || $t->end_time): ?>
                                    <div class="t-sched">
                                        <span class="t-sched-row">
                                            <i class="bi bi-play-circle" aria-hidden="true"></i>
                                            <?= $t->begin_time ? esc(date('d/m/Y H:i', strtotime($t->begin_time))) : 'Kapan saja' ?>
                                        </span>
                                        <span class="t-sched-row">
                                            <i class="bi bi-stop-circle" aria-hidden="true"></i>
                                            <?= $t->end_time ? esc(date('d/m/Y H:i', strtotime($t->end_time))) : 'Tanpa batas' ?>
                                        </span>
                                    </div>
                                <?php else: ?>
                                    <span class="t-sched-muted">Kapan saja</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($t->duration_minutes > 0): ?>
                                    <span class="t-dur">
                                        <i class="bi bi-hourglass-split" aria-hidden="true"></i>
                                        <?= (int) $t->duration_minutes ?> menit
                                    </span>
                                <?php else: ?>
                                    <span class="t-dur is-open">Tanpa batas</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php $testIsArchived = !empty($t->archived_at); ?>
                                <?php if ($testIsArchived): ?>
                                    <span class="st arch" title="Diarsipkan pada <?= esc($t->archived_at, 'attr') ?>">
                                        <span class="st-dot" aria-hidden="true"></span> Diarsipkan
                                    </span>
                                <?php elseif ($t->is_enabled): ?>
                                    <span class="st ok"><span class="st-dot" aria-hidden="true"></span> Aktif</span>
                                <?php else: ?>
                                    <span class="st off"><span class="st-dot" aria-hidden="true"></span> Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="row-actions">
                                    <?php if ($testIsArchived): ?>
                                        <button type="button"
                                                class="icon-btn"
                                                title="Pulihkan dari Arsip"
                                                aria-label="Pulihkan <?= esc($t->name, 'attr') ?>"
                                                onclick="archiveTest(<?= (int) $t->id ?>, '<?= esc(addslashes((string) $t->name)) ?>', false)">
                                            <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                                        </button>
                                    <?php else: ?>
                                        <button type="button"
                                                class="icon-btn"
                                                title="Arsipkan Ujian"
                                                aria-label="Arsipkan <?= esc($t->name, 'attr') ?>"
                                                onclick="archiveTest(<?= (int) $t->id ?>, '<?= esc(addslashes((string) $t->name)) ?>', true)">
                                            <i class="bi bi-archive" aria-hidden="true"></i>
                                        </button>
                                    <?php endif; ?>
                                    <a href="<?= base_url('/admin/tests/config/' . $t->id) ?>"
                                       class="icon-btn"
                                       title="Konfigurasi Soal &amp; Peserta"
                                       aria-label="Konfigurasi <?= esc($t->name, 'attr') ?>">
                                        <i class="bi bi-gear" aria-hidden="true"></i>
                                    </a>
                                    <a href="<?= base_url('/admin/tests/edit/' . $t->id) ?>"
                                       class="icon-btn"
                                       title="Edit Dasar"
                                       aria-label="Edit <?= esc($t->name, 'attr') ?>">
                                        <i class="bi bi-pencil" aria-hidden="true"></i>
                                    </a>
                                    <button type="button"
                                            class="icon-btn"
                                            data-bs-toggle="offcanvas"
                                            data-bs-target="#actionSheet"
                                            data-id="<?= (int) $t->id ?>"
                                            data-name="<?= esc($t->name, 'attr') ?>"
                                            data-mode="<?= esc($t->exam_mode, 'attr') ?>"
                                            data-archived="<?= $testIsArchived ? '1' : '0' ?>"
                                            data-static-url="<?= $t->exam_mode == 'static' ? esc(base_url($t->static_page_path), 'attr') : '' ?>"
                                            data-static-outdated="<?= $isStaticOutdated ? '1' : '0' ?>"
                                            title="Aksi Lainnya"
                                            aria-label="Aksi lainnya untuk <?= esc($t->name, 'attr') ?>">
                                        <i class="bi bi-three-dots-vertical" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($pager && $totalTests > 0): ?>
        <?php
            $perPage = max(1, (int) $pager->getPerPage());
            $page    = max(1, (int) $pager->getCurrentPage());
            $from    = (($page - 1) * $perPage) + 1;
            $to      = min($totalTests, $from + count($tests) - 1);
        ?>
        <footer class="t-foot">
            <span class="range"><?php if (count($tests) > 0): ?><?= $fmtNum($from) ?>–<?= $fmtNum($to) ?> dari <?= $fmtNum($totalTests) ?><?php else: ?><?= $fmtNum($totalTests) ?> ujian<?php endif; ?></span>
            <?= $pager->links('default', 'bootstrap_pagination') ?>
        </footer>
    <?php endif; ?>
</section>
</div><!-- /#testsAsyncRegion -->

<!-- Offcanvas Action Sheet (outside surface to avoid overflow clipping) -->
<div class="offcanvas offcanvas-bottom t-sheet" tabindex="-1" id="actionSheet" aria-labelledby="actionSheetTitle">
    <div class="t-sheet-handle" aria-hidden="true"></div>
    <div class="t-sheet-head">
        <div>
            <div class="t-sheet-eyebrow">Aksi untuk ujian</div>
            <h5 class="t-sheet-title" id="actionSheetTitle">—</h5>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Tutup"></button>
    </div>
    <div class="t-sheet-body">
        <div class="t-sheet-wrap">
            <div>
                <div class="t-sheet-group-label">Pengelolaan &amp; Pengawasan</div>
                <div class="t-sheet-grid">
                    <a id="actionEdit" href="#" class="t-sheet-tile">
                        <span class="t-sheet-ico"><i class="bi bi-pencil-square" aria-hidden="true"></i></span>
                        <div>
                            <div class="t-sheet-tile-title">Edit Dasar</div>
                            <div class="t-sheet-tile-sub">Pengaturan ujian</div>
                        </div>
                    </a>
                    <a id="actionProctor" href="#" target="_blank" class="t-sheet-tile">
                        <span class="t-sheet-ico"><i class="bi bi-broadcast" aria-hidden="true"></i></span>
                        <div>
                            <div class="t-sheet-tile-title">Live Proctor</div>
                            <div class="t-sheet-tile-sub">Pantau real-time</div>
                        </div>
                    </a>
                    <a id="actionPreview" href="#" target="_blank" class="t-sheet-tile is-full">
                        <span class="t-sheet-ico"><i class="bi bi-play-circle" aria-hidden="true"></i></span>
                        <div>
                            <div class="t-sheet-tile-title">Ikuti / Pratinjau Ujian</div>
                            <div class="t-sheet-tile-sub">Simulasi ujian sebagai peserta</div>
                        </div>
                    </a>
                </div>
            </div>

            <div>
                <div class="t-sheet-group-label">Mode Statis</div>
                <div id="actionStaticOutdatedAlert" class="t-sheet-stale-note" style="display: none;" role="alert">
                    <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                    <span>Halaman statis ujian ini dibuat sebelum pembaruan terbaru. Klik <strong>Update HTML</strong> untuk memperbarui ke aset &amp; perbaikan terbaru.</span>
                </div>
                <div class="t-sheet-grid">
                    <div id="actionStaticOpen">
                        <a href="#" target="_blank" class="t-sheet-tile h-100">
                            <span class="t-sheet-ico"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></span>
                            <div>
                                <div class="t-sheet-tile-title">Buka Halaman</div>
                                <div class="t-sheet-tile-sub">Tab baru</div>
                            </div>
                        </a>
                    </div>
                    <div id="actionStaticGenerate">
                        <button type="button" onclick="doStaticAction('generate')" class="t-sheet-tile h-100">
                            <span class="t-sheet-ico"><i class="bi bi-lightning-charge-fill" id="staticGenerateIcon" aria-hidden="true"></i></span>
                            <div>
                                <div class="t-sheet-tile-title" id="staticGenerateLabel">Generate</div>
                                <div class="t-sheet-tile-sub" id="staticGenerateDesc">Buat HTML statis</div>
                            </div>
                        </button>
                    </div>
                    <div class="is-full" style="grid-column: 1 / -1;" id="actionStaticDelete">
                        <button type="button" onclick="doStaticAction('delete')" class="t-sheet-tile">
                            <span class="t-sheet-ico"><i class="bi bi-x-circle" aria-hidden="true"></i></span>
                            <div>
                                <div class="t-sheet-tile-title">Matikan Mode Statis</div>
                                <div class="t-sheet-tile-sub">Hapus file HTML, kembali ke Normal</div>
                            </div>
                        </button>
                    </div>
                </div>
            </div>

            <div>
                <div class="t-sheet-group-label">Lainnya</div>
                <div class="t-sheet-grid">
                    <button type="button" onclick="doExtendTime()" class="t-sheet-tile">
                        <span class="t-sheet-ico"><i class="bi bi-clock-history" aria-hidden="true"></i></span>
                        <div>
                            <div class="t-sheet-tile-title">Tambah Waktu</div>
                            <div class="t-sheet-tile-sub">Perpanjang</div>
                        </div>
                    </button>
                    <button type="button" onclick="doResetAttempts()" class="t-sheet-tile">
                        <span class="t-sheet-ico"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i></span>
                        <div>
                            <div class="t-sheet-tile-title">Reset Peserta</div>
                            <div class="t-sheet-tile-sub">Ulangi ujian</div>
                        </div>
                    </button>
                    <button type="button" id="actionArchiveTile" onclick="doArchiveFromSheet()" class="t-sheet-tile">
                        <span class="t-sheet-ico"><i class="bi bi-archive" id="actionArchiveIcon" aria-hidden="true"></i></span>
                        <div>
                            <div class="t-sheet-tile-title" id="actionArchiveTitle">Arsipkan Ujian</div>
                            <div class="t-sheet-tile-sub" id="actionArchiveSub">Nonaktif &amp; simpan riwayat</div>
                        </div>
                    </button>
                    <button type="button" onclick="doDelete()" class="t-sheet-tile is-danger">
                        <span class="t-sheet-ico"><i class="bi bi-trash" aria-hidden="true"></i></span>
                        <div>
                            <div class="t-sheet-tile-title">Hapus Ujian</div>
                            <div class="t-sheet-tile-sub">Hapus permanen</div>
                        </div>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Delete Modal -->
<div class="modal fade t-modal" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-danger" id="deleteModalTitle">
                    <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>Konfirmasi Hapus
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body py-4 text-center">
                <p class="mb-0">Apakah Anda yakin ingin menghapus ujian <br><strong id="deleteTestName" class="fs-5 mt-2 d-block"></strong></p>
                <p class="text-muted small mt-2 mb-0">Data nilai ujian dan log ujian untuk peserta akan ikut terhapus.</p>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center gap-2">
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

<form id="generateStaticForm" method="POST" class="d-none">
    <?= csrf_field() ?>
</form>

<form id="deleteStaticForm" method="POST" class="d-none">
    <?= csrf_field() ?>
</form>
<form id="extendTimeForm" method="POST" class="d-none">
    <?= csrf_field() ?>
    <input type="hidden" name="minutes" id="extendTimeMinutes">
    <input type="hidden" name="reopen_expired_attempts" id="extendTimeReopenExpired" value="0">
</form>
<form id="resetAttemptsForm" method="POST" class="d-none">
    <?= csrf_field() ?>
</form>
<form id="archiveTestForm" method="POST" class="d-none">
    <?= csrf_field() ?>
</form>

</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
    let ctx = { id: null, name: '', mode: 'normal', staticUrl: '', archived: false };

    const actionSheet = document.getElementById('actionSheet');
    actionSheet.addEventListener('show.bs.offcanvas', function (e) {
        const btn = e.relatedTarget;
        ctx.id = btn.dataset.id;
        ctx.name = btn.dataset.name;
        ctx.mode = btn.dataset.mode;
        ctx.staticUrl = btn.dataset.staticUrl;
        ctx.archived = btn.dataset.archived === '1';

        const archIcon = document.getElementById('actionArchiveIcon');
        const archTitle = document.getElementById('actionArchiveTitle');
        const archSub = document.getElementById('actionArchiveSub');
        if (archIcon && archTitle && archSub) {
            if (ctx.archived) {
                archIcon.className = 'bi bi-arrow-counterclockwise';
                archTitle.textContent = 'Pulihkan dari Arsip';
                archSub.textContent = 'Kembalikan ke daftar aktif';
            } else {
                archIcon.className = 'bi bi-archive';
                archTitle.textContent = 'Arsipkan Ujian';
                archSub.textContent = 'Nonaktif & simpan riwayat';
            }
        }

        document.getElementById('actionSheetTitle').textContent = ctx.name;
        document.getElementById('actionEdit').href = '<?= base_url('/admin/tests/edit') ?>/' + ctx.id;
        document.getElementById('actionProctor').href = '<?= base_url('/proctor/live') ?>/' + ctx.id;
        document.getElementById('actionPreview').href = '<?= base_url('/student/exam/prepare') ?>/' + ctx.id;

        const isStatic = ctx.mode === 'static';
        const isStaticOutdated = isStatic && btn.dataset.staticOutdated === '1';
        const outdatedAlertEl = document.getElementById('actionStaticOutdatedAlert');
        if (outdatedAlertEl) {
            outdatedAlertEl.style.display = isStaticOutdated ? 'flex' : 'none';
        }
        document.getElementById('actionStaticOpen').style.display = isStatic ? '' : 'none';
        document.getElementById('actionStaticDelete').style.display = isStatic ? '' : 'none';
        document.getElementById('actionStaticGenerate').style.gridColumn = isStatic ? '' : '1 / -1';
        if (isStatic) {
            document.getElementById('actionStaticOpen').querySelector('a').href = ctx.staticUrl;
        }

        const genIcon = document.getElementById('staticGenerateIcon');
        const genLabel = document.getElementById('staticGenerateLabel');
        const genDesc = document.getElementById('staticGenerateDesc');
        if (isStatic) {
            genIcon.className = 'bi bi-arrow-repeat';
            genLabel.textContent = 'Update HTML';
            genDesc.textContent = 'Generate ulang';
        } else {
            genIcon.className = 'bi bi-lightning-charge-fill';
            genLabel.textContent = 'Generate Statis';
            genDesc.textContent = 'Buat HTML statis';
        }
    });

    function closeSheet() {
        bootstrap.Offcanvas.getInstance(actionSheet)?.hide();
    }

    async function doStaticAction(action) {
        closeSheet();
        const url = action === 'generate'
            ? '<?= base_url('/admin/tests/static/generate') ?>/' + ctx.id
            : '<?= base_url('/admin/tests/static/delete') ?>/' + ctx.id;

        Swal.fire({ title: 'Memproses...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });

        try {
            const csrfName = '<?= esc(csrf_token()) ?>';
            const csrfVal = document.querySelector('input[name="' + csrfName + '"]')?.value || '<?= csrf_hash() ?>';
            const formData = new FormData();
            formData.append(csrfName, csrfVal);

            const res = await fetch(url, {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });
            const nextCsrf = res.headers.get('X-CSRF-TOKEN');
            if (nextCsrf && window.__testsAsyncRegion) {
                window.__testsAsyncRegion.syncCsrf(nextCsrf);
            }
            const data = await res.json();

            if (data.status === 'success') {
                Swal.fire({
                    title: 'Berhasil',
                    text: data.message,
                    icon: 'success',
                    timer: 1500,
                    showConfirmButton: false
                }).then(() => {
                    if (window.__testsAsyncRegion) {
                        window.__testsAsyncRegion.refresh();
                    } else {
                        window.location.reload();
                    }
                });
            } else {
                Swal.fire('Gagal', data.message || 'Terjadi kesalahan', 'error');
            }
        } catch (e) {
            Swal.fire('Error', 'Gagal menghubungi server', 'error');
        }
    }

    function doExtendTime() {
        closeSheet();
        extendTime(ctx.id, ctx.name);
    }

    function doResetAttempts() {
        closeSheet();
        const safeName = String(ctx.name || '').replace(/[&<>"']/g, c => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        })[c]);
        Swal.fire({
            title: 'Reset Seluruh Peserta Ujian Ini?',
            html: `Seluruh sesi, nilai, dan log jawaban peserta pada ujian <b>${safeName}</b> akan dihapus.<br><br><span class="text-muted small">Pengaturan ujian, jadwal, dan paket soal <b>tetap tersimpan</b> sehingga ujian siap dikerjakan ulang dari awal.</span>`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, Reset Peserta',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#f59e0b'
        }).then((result) => {
            if (result.isConfirmed) {
                const form = document.getElementById('resetAttemptsForm');
                form.action = '<?= base_url('/admin/tests/reset-attempts') ?>/' + ctx.id;
                form.submit();
            }
        });
    }

    function doArchiveFromSheet() {
        closeSheet();
        archiveTest(ctx.id, ctx.name, !ctx.archived);
    }

    function archiveTest(id, name, toArchive) {
        const safeName = String(name || '').replace(/[&<>"']/g, c => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        })[c]);
        Swal.fire({
            title: toArchive ? 'Arsipkan Ujian Ini?' : 'Pulihkan Ujian dari Arsip?',
            html: toArchive
                ? `Ujian <b>${safeName}</b> akan dipindahkan ke tab Arsip dan <b>dinonaktifkan otomatis</b> agar tidak muncul di dashboard siswa baru.<br><br><span class="text-muted small">Seluruh riwayat nilai, attempt, dan laporan tetap utuh dan dapat dibuka kapan saja.</span>`
                : `Ujian <b>${safeName}</b> akan dipulihkan ke daftar Aktif.<br><br><span class="text-muted small">Status ujian tetap Nonaktif hingga Anda mengaktifkannya kembali.</span>`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: toArchive ? 'Ya, Arsipkan' : 'Ya, Pulihkan',
            cancelButtonText: 'Batal',
        }).then((result) => {
            if (result.isConfirmed) {
                const form = document.getElementById('archiveTestForm');
                form.action = (toArchive
                    ? '<?= base_url('/admin/tests/archive') ?>/'
                    : '<?= base_url('/admin/tests/unarchive') ?>/') + id;
                form.submit();
            }
        });
    }

    function doDelete() {
        closeSheet();
        confirmDelete(ctx.id, ctx.name);
    }

    function extendTime(id, name) {
        const safeName = String(name || '').replace(/[&<>"']/g, c => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        })[c]);
        Swal.fire({
            title: 'Tambah Waktu Ujian',
            html: `Tambahkan waktu ekstra untuk ujian <b>${safeName}</b>.<br><br>Pilih jumlah tambahan waktu:
                   <select id="swalExtendTime" class="form-select mt-3">
                       <option value="5">+5 Menit</option>
                       <option value="10" selected>+10 Menit</option>
                       <option value="15">+15 Menit</option>
                       <option value="30">+30 Menit</option>
                       <option value="60">+60 Menit</option>
                   </select>
                   <div class="form-check text-start mt-3">
                       <input class="form-check-input" type="checkbox" id="swalReopenExpired" value="1">
                       <label class="form-check-label small" for="swalReopenExpired">
                           Buka kembali peserta yang selesai otomatis karena waktu habis (<code>expiry_cron</code>)
                       </label>
                   </div>`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Tambahkan',
            cancelButtonText: 'Batal',
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById('extendTimeMinutes').value = document.getElementById('swalExtendTime').value;
                document.getElementById('extendTimeReopenExpired').value = document.getElementById('swalReopenExpired')?.checked ? '1' : '0';
                const form = document.getElementById('extendTimeForm');
                form.action = '<?= base_url('/admin/tests/extend-time') ?>/' + id;
                form.submit();
            }
        });
    }

    function confirmDelete(id, name) {
        document.getElementById('deleteTestName').textContent = name;
        document.getElementById('deleteForm').action = '<?= base_url('/admin/tests/delete') ?>/' + id;
        new bootstrap.Modal(document.getElementById('deleteModal')).show();
    }

    function submitStaticAction(url, action) {
        Swal.fire({ title: 'Memproses...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
        const formId = action === 'generate' ? 'generateStaticForm' : 'deleteStaticForm';
        document.getElementById(formId).action = url;
        document.getElementById(formId).submit();
    }
</script>
<script src="<?= base_url('assets/admin-async-region.js?v=' . (@filemtime(FCPATH . 'assets/admin-async-region.js') ?: '1')) ?>"></script>
<script>
    if (window.CbtAdminAsyncRegion) {
        window.__testsAsyncRegion = window.CbtAdminAsyncRegion.bind({
            regionId: 'testsAsyncRegion',
            csrfName: '<?= esc(csrf_token()) ?>'
        });
    }
</script>
<?= $this->endSection() ?>
