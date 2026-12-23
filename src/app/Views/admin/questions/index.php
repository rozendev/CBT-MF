<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Bank Soal<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       QUESTIONS INDEX — scoped tokens (Ink & Moss alignment)
       Spacing: 4 · 8 · 12 · 16 · 24 · 32 · Radius: 4 · 8 · surface · pill
       ════════════════════════════════════════════════════════════ */
    .qb {
        --s-1: 4px;  --s-2: 8px;  --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --qb-r: var(--radius-lg, 20px);
        --qb-ctl-r: 8px;
        --qb-micro-r: 4px;
        --qb-ctl-h: 36px;
        --qb-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .qb {
        --qb-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .qb-surface {
        background: var(--bg-surface);
        border-radius: var(--qb-r);
        box-shadow: var(--qb-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .qb-surface { background: var(--bg-raised); }

    /* ── Toolbar filter konsentris ──────────────────────── */
    .qb-toolbar {
        --tb-p: var(--s-2);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--tb-p);
        margin-bottom: var(--s-5);
    }
    .qb-filter-form {
        display: flex;
        align-items: center;
        gap: var(--s-2);
        flex: 1 1 320px;
        flex-wrap: wrap;
    }
    .qb-select-field {
        position: relative;
        flex: 0 1 400px;
        min-width: 0;
        width: 100%;
    }
    .qb-select-field i {
        position: absolute;
        left: var(--s-3);
        top: 50%;
        transform: translateY(-50%);
        font-size: 0.875rem;
        line-height: 1;
        color: var(--text-tertiary);
        pointer-events: none;
        z-index: 2;
    }
    .qb-select-field .form-select {
        height: var(--qb-ctl-h);
        padding: 0 34px 0 calc(var(--s-3) + 14px + var(--s-2));
        border-radius: max(0px, calc(var(--qb-r) - var(--tb-p)));
        font-size: 0.875rem;
        line-height: 1.3;
    }
    .qb-select-field .select2-container {
        width: 100% !important;
    }
    .qb-select-field .select2-container--bootstrap-5 .select2-selection {
        min-height: var(--qb-ctl-h);
        height: var(--qb-ctl-h);
        padding: 0 2rem 0 calc(var(--s-3) + 14px + var(--s-2));
        border-radius: max(0px, calc(var(--qb-r) - var(--tb-p)));
        font-size: 0.875rem;
    }
    .qb-filter-reset {
        height: var(--qb-ctl-h);
        display: inline-flex;
        align-items: center;
        gap: var(--s-1);
        padding-inline: var(--s-3);
        border-radius: max(0px, calc(var(--qb-r) - var(--tb-p)));
        font-size: 0.8125rem;
        font-weight: 600;
        color: var(--text-secondary);
        text-decoration: none;
    }
    .qb-filter-reset:hover { color: var(--text-primary); background: var(--bg-soft); }
    .qb-seg {
        display: inline-flex;
        align-items: center;
        padding: 3px;
        gap: 2px;
        border-radius: max(0px, calc(var(--qb-r) - var(--tb-p)));
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
    }
    [data-theme="dark"] .qb-seg { background: var(--bg-body); }
    .qb-seg a {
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
    .qb-seg a:hover { color: var(--text-primary); }
    .qb-seg a.is-active {
        background: var(--bg-surface);
        color: var(--text-primary);
        box-shadow: 0 1px 2px rgba(16, 24, 40, 0.08);
    }
    [data-theme="dark"] .qb-seg a.is-active { background: var(--bg-raised); }
    .qb-search-field {
        position: relative;
        flex: 0 1 260px;
        min-width: min(100%, 190px);
    }
    .qb-search-field i {
        position: absolute;
        left: var(--s-3);
        top: 50%;
        transform: translateY(-50%);
        font-size: 0.85rem;
        line-height: 1;
        color: var(--text-tertiary);
        pointer-events: none;
    }
    .qb-search-field .form-control {
        height: var(--qb-ctl-h);
        padding: 0 10px 0 calc(var(--s-3) + 14px + var(--s-2));
        border-radius: max(0px, calc(var(--qb-r) - var(--tb-p)));
        font-size: 0.875rem;
    }
    .qb-owner-wrap {
        flex: 0 0 auto;
        width: 184px;
    }
    .qb-owner-select {
        height: var(--qb-ctl-h);
        border-radius: max(0px, calc(var(--qb-r) - var(--tb-p)));
        font-size: 0.84375rem;
        width: 100%;
    }
    .qb-owner-wrap .select2-container {
        width: 100% !important;
    }
    .qb-owner-wrap .select2-container--bootstrap-5 .select2-selection {
        min-height: var(--qb-ctl-h);
        height: var(--qb-ctl-h);
        padding: 0 2rem 0 0.7rem;
        border-radius: max(0px, calc(var(--qb-r) - var(--tb-p)));
        font-size: 0.84375rem;
    }
    .qb-submit-btn {
        height: var(--qb-ctl-h);
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding-inline: var(--s-3);
        border-radius: max(0px, calc(var(--qb-r) - var(--tb-p)));
        font-size: 0.8125rem;
    }

    .qb-toolbar-meta {
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        padding-inline: var(--s-3);
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        color: var(--text-tertiary);
        margin-left: auto;
    }

    /* ── List card & operational table ─────────────────── */
    .qb-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        min-height: 60px;
        padding: var(--s-3) var(--s-5);
        border-bottom: 1px solid var(--border-color);
    }
    .qb-title {
        display: flex;
        align-items: baseline;
        gap: var(--s-2);
        margin: 0;
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        color: var(--text-primary);
    }
    .qb-count {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        font-weight: 500;
        color: var(--text-tertiary);
    }
    .qb-bulk { display: flex; align-items: center; gap: var(--s-2); }
    .qb-bulk .btn {
        height: 32px;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding-inline: 10px 12px;
        border-radius: var(--qb-ctl-r);
        font-size: 0.8125rem;
    }
    .qb-bulk .num { font-variant-numeric: tabular-nums; }

    .qb-table { margin: 0; }
    .qb-table thead th {
        padding: 10px var(--s-4);
        font-size: 0.6875rem;
        letter-spacing: 0.06em;
        background: var(--bg-raised) !important;
    }
    [data-theme="dark"] .qb-table thead th { background: var(--bg-soft) !important; }
    .qb-table td { padding: 10px var(--s-4); }
    .qb-table th:first-child, .qb-table td:first-child { width: 48px; padding-left: var(--s-5); padding-right: 0; }
    .qb-table th:last-child, .qb-table td:last-child { padding-right: var(--s-5); }
    .qb-table .form-check-input { margin: 0; width: 16px; height: 16px; border-radius: var(--qb-micro-r); cursor: pointer; }
    [data-theme="dark"] .qb-table .form-check-input:not(:checked) {
        background-color: var(--bg-body);
        border-color: var(--border-strong);
    }
    .qb-table tbody tr:has(.question-checkbox:checked) > * { background-color: var(--brand-softer) !important; }

    /* Question stem cell */
    .qb-stem-wrap { min-width: 0; max-width: 60ch; }
    .qb-stem-text {
        font-size: 0.875rem;
        font-weight: 500;
        line-height: 1.45;
        color: var(--text-primary);
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
        text-wrap: pretty;
    }
    .qb-stem-meta {
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        margin-top: 2px;
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.72rem;
        line-height: 1.3;
        color: var(--text-tertiary);
    }

    /* Subject / Module neutral hierarchy */
    .qb-subj {
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
    }
    .qb-mod {
        font-family: var(--mono);
        font-size: 0.72rem;
        line-height: 1.35;
        color: var(--text-tertiary);
        margin-top: 2px;
    }

    /* Tipe soal: struktural netral (bukan pelangi warna) */
    .qb-type-tag {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 24px;
        padding-inline: var(--s-2);
        border: 1px solid var(--border-color);
        border-radius: var(--qb-micro-r);
        background: var(--bg-soft);
        font-size: 0.75rem;
        font-weight: 500;
        line-height: 1;
        color: var(--text-secondary);
        white-space: nowrap;
    }
    .qb-type-tag i { font-size: 0.8125rem; line-height: 1; color: var(--text-tertiary); }

    /* Level kesulitan: tabular-nums netral */
    .qb-level {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        height: 24px;
        padding-inline: var(--s-2);
        border: 1px solid var(--border-color);
        border-radius: var(--qb-micro-r);
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        font-weight: 600;
        color: var(--text-secondary);
        white-space: nowrap;
    }

    /* Status: warna semantik hanya untuk sinyal */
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

    /* Aksi baris: tombol ikon 32px seragam, warna hanya saat hover */
    .row-actions { display: inline-flex; align-items: center; justify-content: flex-end; gap: 2px; }
    .icon-btn {
        width: 32px;
        height: 32px;
        display: inline-grid;
        place-items: center;
        padding: 0;
        border: 1px solid transparent;
        border-radius: var(--qb-ctl-r);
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

    /* Footer pagination */
    .qb-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--s-3) var(--s-5);
        border-top: 1px solid var(--border-color);
    }
    .qb-foot .range {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        color: var(--text-tertiary);
    }
    .qb-foot .pagination { margin: 0; }
    .qb-foot .page-link {
        font-variant-numeric: tabular-nums;
        min-width: 32px;
        text-align: center;
        border-radius: var(--qb-ctl-r) !important;
    }

    @media (max-width: 767.98px) {
        .qb-seg {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            width: 100%;
        }
        .qb-seg a { justify-content: center; padding-inline: 8px; }
        .qb-search-field { order: 1; flex: 1 1 0; min-width: 140px; width: auto; }
        .qb-submit-btn { order: 2; }
        .qb-select-field, .qb-owner-wrap { order: 3; flex: 1 1 100%; width: 100%; }
        .qb-filter-reset { order: 4; width: 100%; justify-content: center; }
        .qb-toolbar-meta { display: none; }
        .qb-head, .qb-foot { padding-inline: var(--s-4); }
        .qb-table th:first-child, .qb-table td:first-child { padding-left: var(--s-4); }
        .qb-table th:last-child, .qb-table td:last-child { padding-right: var(--s-4); }
    }
    @media (prefers-reduced-motion: reduce) {
        .icon-btn { transition: none; }
    }
    .qb-async-region { transition: opacity 0.14s var(--ease); }
    .qb-async-region.is-loading { opacity: 0.55; pointer-events: none; }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$types = [
    1 => ['label' => 'PG Tunggal', 'icon' => 'bi-record-circle'],
    2 => ['label' => 'PG Kompleks', 'icon' => 'bi-check2-square'],
    3 => ['label' => 'Esai / Isian', 'icon' => 'bi-text-paragraph'],
    4 => ['label' => 'Menjodohkan', 'icon' => 'bi-arrow-left-right'],
    5 => ['label' => 'Benar / Salah', 'icon' => 'bi-toggle-on'],
];
$totalQuestions = $pager ? (int) $pager->getTotal() : count($questions);
$isGuru         = (bool) ($isGuru ?? false);
$scope          = (string) ($scope ?? 'mine');
$ownerFilter    = $ownerFilter ?? null;
$owners         = is_array($owners ?? null) ? $owners : [];
$search         = (string) ($search ?? '');
$fmtNum         = static fn ($n): string => number_format((int) $n, 0, ',', '.');

$buildUrl = static function (array $overrides = []) use ($isGuru, $scope, $ownerFilter, $search, $subjectId): string {
    $params    = [];
    $nextScope = $overrides['scope'] ?? $scope;
    if (!$isGuru && $nextScope === 'all') {
        $params['scope'] = 'all';
    }
    $nextOwner = array_key_exists('owner_id', $overrides) ? $overrides['owner_id'] : $ownerFilter;
    if (!$isGuru && $nextScope === 'all' && $nextOwner !== null && (int) $nextOwner > 0) {
        $params['owner_id'] = (int) $nextOwner;
    }
    $nextSubject = array_key_exists('subject_id', $overrides) ? $overrides['subject_id'] : $subjectId;
    if ($nextSubject !== null && $nextSubject !== '' && (int) $nextSubject > 0) {
        $params['subject_id'] = (int) $nextSubject;
    }
    $nextSearch = array_key_exists('q', $overrides) ? (string) $overrides['q'] : $search;
    if ($nextSearch !== '') {
        $params['q'] = $nextSearch;
    }
    return base_url('/admin/questions') . ($params ? '?' . http_build_query($params) : '');
};
$hasActiveFilter = (!empty($subjectId) || $search !== '' || (!$isGuru && $ownerFilter !== null && (int) $ownerFilter > 0));
?>

<div class="qb">

<!-- Page Head: tepat 1 CTA primer di header -->
<div class="page-head rise">
    <div>
        <div class="eyebrow">Bank Soal</div>
        <h1>Daftar Soal</h1>
        <p class="sub">Kelola perpustakaan soal per subjek dan modul — filter, import dari Word, atau buat soal baru.</p>
    </div>
    <div class="actions">
        <?php if (session()->get('role') === 'admin'): ?>
            <a href="<?= base_url('admin/settings/tmf-migration') ?>" class="btn btn-ghost btn-sm" title="Migrasi Bank Soal dari TMF / TCExam (.xml, .json, .sql)">
                <i class="bi bi-box-arrow-in-down me-1" aria-hidden="true"></i> Migrasi TMF
            </a>
        <?php endif; ?>
        <a href="<?= base_url('admin/questions/word-import') ?>" class="btn btn-ghost btn-sm">
            <i class="bi bi-file-earmark-word me-1" aria-hidden="true"></i> Import Word
        </a>
        <a id="qbCreateBtn" href="<?= base_url('/admin/questions/create') ?><?= $subjectId ? '?subject_id=' . urlencode((string) $subjectId) : '' ?>" class="btn btn-accent btn-sm">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Tambah Soal
        </a>
    </div>
</div>

<div id="qbAsyncRegion" class="qb-async-region">
<!-- Toolbar filter konsentris -->
<div class="qb-surface qb-toolbar rise" style="--d:60ms">
    <form id="qbFilterForm" action="<?= base_url('/admin/questions') ?>" method="GET" class="qb-filter-form" role="search" aria-label="Cari dan filter bank soal">
        <?php if (!$isGuru && $scope === 'all'): ?>
            <input type="hidden" name="scope" value="all">
        <?php endif; ?>
        <label class="qb-search-field mb-0">
            <span class="visually-hidden">Cari teks pertanyaan</span>
            <i class="bi bi-search" aria-hidden="true"></i>
            <input type="search" id="qbSearchInput" name="q" class="form-control" value="<?= esc($search) ?>"
                   placeholder="Cari teks pertanyaan…" autocomplete="off">
        </label>
        <label class="qb-select-field mb-0">
            <span class="visually-hidden">Filter subjek soal</span>
            <i class="bi bi-funnel" aria-hidden="true"></i>
            <select id="qbSubjectSelect" name="subject_id" class="form-select" aria-label="Filter berdasarkan subjek">
                <option value="">Semua Subjek</option>
                <?php foreach ($subjectsByModule as $moduleName => $subjects): ?>
                    <optgroup label="<?= esc($moduleName) ?>">
                        <?php foreach ($subjects as $sub): ?>
                            <option value="<?= (int) $sub->id ?>" <?= ((string) $subjectId === (string) $sub->id) ? 'selected' : '' ?>>
                                <?= esc($sub->name) ?>
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select>
        </label>
        <?php if (!$isGuru && $scope === 'all' && !empty($owners)): ?>
            <div class="qb-owner-wrap">
                <select id="qbOwnerSelect" name="owner_id" class="form-select qb-owner-select" aria-label="Filter pembuat soal">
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
        <button type="submit" class="btn btn-ghost qb-submit-btn">
            <i class="bi bi-search" aria-hidden="true"></i> Cari
        </button>
        <?php if ($hasActiveFilter): ?>
            <a href="<?= esc($buildUrl(['subject_id' => null, 'q' => '', 'owner_id' => null]), 'attr') ?>" class="qb-filter-reset">
                <i class="bi bi-x-circle" aria-hidden="true"></i> Reset
            </a>
        <?php endif; ?>
    </form>

    <?php if (!$isGuru): ?>
        <nav class="qb-seg" aria-label="Cakupan pembuat bank soal">
            <a href="<?= esc($buildUrl(['scope' => 'mine', 'owner_id' => null, 'subject_id' => null]), 'attr') ?>" class="qb-scope-link <?= $scope === 'mine' ? 'is-active' : '' ?>">
                <i class="bi bi-person" aria-hidden="true"></i>
                <span>Milik Saya</span>
            </a>
            <a href="<?= esc($buildUrl(['scope' => 'all', 'owner_id' => null, 'subject_id' => null]), 'attr') ?>" class="qb-scope-link <?= $scope === 'all' ? 'is-active' : '' ?>">
                <i class="bi bi-people" aria-hidden="true"></i>
                <span>Semua Pembuat</span>
            </a>
        </nav>
    <?php endif; ?>

    <div class="qb-toolbar-meta" aria-label="Total butir soal">
        <span>Total:</span>
        <strong><?= $fmtNum($totalQuestions) ?> soal</strong>
    </div>
</div>

<!-- Bulk Form membungkus tabel daftar soal saja (0 form bersarang) -->
<form action="<?= base_url('/admin/questions/bulk-delete') ?>" method="POST" id="bulkDeleteForm">
    <?= csrf_field() ?>
    <section class="qb-surface rise" style="--d:120ms" aria-labelledby="questionsListTitle">
        <header class="qb-head">
            <h2 class="qb-title" id="questionsListTitle">
                Daftar Soal
                <span class="qb-count"><?= $fmtNum($totalQuestions) ?></span>
            </h2>
            <div class="qb-bulk">
                <button type="button" class="btn btn-danger-soft d-none" id="btnBulkDelete" onclick="confirmBulkDelete()">
                    <i class="bi bi-trash" aria-hidden="true"></i> Hapus Terpilih (<span id="bulkCount" class="num">0</span>)
                </button>
            </div>
        </header>

        <div class="table-responsive" style="border-radius: 0;">
            <table class="table table-hover align-middle qb-table">
                <thead>
                    <tr>
                        <th scope="col">
                            <input class="form-check-input" type="checkbox" id="checkAll" aria-label="Pilih semua soal di halaman ini">
                        </th>
                        <th scope="col" style="width: 44%;">Pertanyaan</th>
                        <th scope="col">Subjek</th>
                        <th scope="col">Tipe</th>
                        <th scope="col">Level</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($questions)): ?>
                        <tr>
                            <td colspan="7">
                                <div class="empty">
                                    <div class="empty-icon"><i class="bi bi-inbox" aria-hidden="true"></i></div>
                                    <h6>Tidak ada soal ditemukan</h6>
                                    <p>Ubah filter subjek, atau tambahkan soal baru ke bank soal.</p>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($questions as $q): ?>
                            <?php
                                $typeMeta = $types[(int) $q->type] ?? ['label' => 'Lainnya', 'icon' => 'bi-question-circle'];
                                $plainDesc = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $q->description), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                            ?>
                            <tr>
                                <td>
                                    <input class="form-check-input question-checkbox" type="checkbox" name="question_ids[]" value="<?= (int) $q->id ?>" aria-label="Pilih soal #<?= (int) $q->id ?>">
                                </td>
                                <td>
                                    <div class="qb-stem-wrap">
                                        <div class="qb-stem-text">
                                            <?= esc($plainDesc !== '' ? $plainDesc : '(Pertanyaan berisi media/rumus)') ?>
                                        </div>
                                        <div class="qb-stem-meta">
                                            <span>#<?= (int) $q->id ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="qb-subj"><?= esc($q->subject_name) ?></div>
                                    <?php
                                        $qOwnerDisplay = '';
                                        if (!$isGuru && $scope === 'all') {
                                            $qOwnerDisplay = trim((string) (($q->owner_firstname ?? '') . ' ' . ($q->owner_lastname ?? '')));
                                            if ($qOwnerDisplay === '') {
                                                $qOwnerDisplay = (string) ($q->owner_username ?? '');
                                            }
                                        }
                                    ?>
                                    <div class="qb-mod">
                                        <?= esc($q->module_name) ?><?= !empty($q->module_archived_at) ? ' (Arsip)' : '' ?><?= $qOwnerDisplay !== '' ? ' · ' . esc($qOwnerDisplay) : '' ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="qb-type-tag">
                                        <i class="bi <?= $typeMeta['icon'] ?>" aria-hidden="true"></i>
                                        <?= esc($typeMeta['label']) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="qb-level" title="Tingkat kesulitan <?= (int) $q->difficulty ?> dari 10">Lv. <?= (int) $q->difficulty ?></span>
                                </td>
                                <td>
                                    <?php if ($q->is_enabled): ?>
                                        <span class="st ok"><span class="st-dot" aria-hidden="true"></span> Aktif</span>
                                    <?php else: ?>
                                        <span class="st off"><span class="st-dot" aria-hidden="true"></span> Nonaktif</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <div class="row-actions">
                                        <button type="button" class="icon-btn" title="Preview" aria-label="Preview soal #<?= (int) $q->id ?>"
                                                onclick="previewQuestion(<?= (int) $q->id ?>)">
                                            <i class="bi bi-eye" aria-hidden="true"></i>
                                        </button>
                                        <a href="<?= base_url('/admin/questions/edit/' . (int) $q->id) ?>" class="icon-btn" title="Edit" aria-label="Edit soal #<?= (int) $q->id ?>">
                                            <i class="bi bi-pencil" aria-hidden="true"></i>
                                        </a>
                                        <button type="button" class="icon-btn is-danger" title="Hapus" aria-label="Hapus soal #<?= (int) $q->id ?>"
                                                onclick="confirmDelete(<?= (int) $q->id ?>)">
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

        <?php if ($pager && $totalQuestions > 0): ?>
            <?php
                $perPage = max(1, (int) $pager->getPerPage());
                $page    = max(1, (int) $pager->getCurrentPage());
                $from    = (($page - 1) * $perPage) + 1;
                $to      = min($totalQuestions, $from + count($questions) - 1);
            ?>
            <footer class="qb-foot">
                <span class="range"><?php if (count($questions) > 0): ?><?= $fmtNum($from) ?>–<?= $fmtNum($to) ?> dari <?= $fmtNum($totalQuestions) ?><?php else: ?><?= $fmtNum($totalQuestions) ?> soal<?php endif; ?></span>
                <?= $pager->links('default', 'bootstrap_pagination') ?>
            </footer>
        <?php endif; ?>
    </section>
</form>
</div><!-- /#qbAsyncRegion -->

</div>

<!-- Delete Modal (berada di luar #bulkDeleteForm agar tidak ada nested form) -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-danger" id="deleteModalLabel">
                    <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>Konfirmasi Hapus
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body py-4 text-center">
                <p class="mb-0">Apakah Anda yakin ingin menghapus soal ini?</p>
                <p class="small mt-2 mb-0" style="color: var(--text-secondary);">Semua pilihan jawaban untuk soal ini juga akan terhapus secara permanen.</p>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center gap-2">
                <button type="button" class="btn btn-ghost px-4" data-bs-dismiss="modal">Batal</button>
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
<div class="modal fade" id="bulkDeleteModal" tabindex="-1" aria-labelledby="bulkDeleteModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-danger" id="bulkDeleteModalLabel">
                    <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>Konfirmasi Hapus Massal
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body py-4 text-center">
                <p class="mb-0">Apakah Anda yakin ingin menghapus <strong id="bulkDeleteCountText" class="num"></strong> soal sekaligus?</p>
                <p class="small mt-2 mb-0" style="color: var(--text-secondary);">Semua pilihan jawaban untuk soal-soal ini juga akan terhapus secara permanen. Tindakan ini tidak bisa dibatalkan.</p>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center gap-2">
                <button type="button" class="btn btn-ghost px-4" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-danger px-4" onclick="document.getElementById('bulkDeleteForm').submit()">Ya, Hapus Semua</button>
            </div>
        </div>
    </div>
</div>

<!-- Preview Modal -->
<div class="modal fade" id="previewModal" tabindex="-1" aria-labelledby="previewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="previewModalLabel" style="color: var(--text-primary);">
                    <i class="bi bi-eye me-2" style="color: var(--brand-color);" aria-hidden="true"></i>Pratinjau Soal
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-4" id="previewModalBody">
                <div class="cbt-skel-stack" role="status" aria-label="Memuat pratinjau soal">
                    <span class="cbt-skel cbt-skel-line is-lg" style="width: 42%;"></span>
                    <span class="cbt-skel cbt-skel-block"></span>
                    <span class="cbt-skel cbt-skel-line" style="width: 85%;"></span>
                    <span class="cbt-skel cbt-skel-line" style="width: 72%;"></span>
                    <span class="visually-hidden">Memuat...</span>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-ghost px-4" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
    function previewQuestion(id) {
        const modalBody = document.getElementById('previewModalBody');
        modalBody.innerHTML = '<div class="cbt-skel-stack" role="status" aria-label="Memuat pratinjau soal">'
            + '<span class="cbt-skel cbt-skel-line is-lg" style="width:42%;"></span>'
            + '<span class="cbt-skel cbt-skel-block"></span>'
            + '<span class="cbt-skel cbt-skel-line" style="width:85%;"></span>'
            + '<span class="cbt-skel cbt-skel-line" style="width:72%;"></span>'
            + '<span class="visually-hidden">Memuat...</span></div>';

        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('previewModal'));
        modal.show();

        fetch('<?= base_url('/admin/questions/preview/') ?>' + id)
            .then(response => response.text())
            .then(html => {
                modalBody.innerHTML = html;
            })
            .catch(error => {
                console.error(error);
                modalBody.innerHTML = '<div class="alert alert-danger mb-0"><i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>Terjadi kesalahan saat memuat preview soal.</div>';
            });
    }

    function confirmDelete(id) {
        document.getElementById('deleteForm').action = '<?= base_url('/admin/questions/delete/') ?>' + id;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteModal')).show();
    }

    function confirmBulkDelete() {
        bootstrap.Modal.getOrCreateInstance(document.getElementById('bulkDeleteModal')).show();
    }

    document.addEventListener('DOMContentLoaded', function() {
        const region = document.getElementById('qbAsyncRegion');
        const createBtn = document.getElementById('qbCreateBtn');
        const createBase = '<?= base_url('/admin/questions/create') ?>';
        const bulkDeleteCountText = document.getElementById('bulkDeleteCountText');
        let navCtrl = null;

        function updateBulkDeleteButton() {
            const checkAll = document.getElementById('checkAll');
            const checkboxes = document.querySelectorAll('.question-checkbox');
            const btnBulkDelete = document.getElementById('btnBulkDelete');
            const bulkCount = document.getElementById('bulkCount');
            const checkedBoxes = document.querySelectorAll('.question-checkbox:checked');
            const count = checkedBoxes.length;

            if (bulkCount) bulkCount.textContent = count;
            if (bulkDeleteCountText) bulkDeleteCountText.textContent = count;
            if (btnBulkDelete) btnBulkDelete.classList.toggle('d-none', count === 0);
            if (checkAll) checkAll.checked = (count > 0 && count === checkboxes.length);
        }

        function syncCreateHref(urlStr) {
            if (!createBtn) return;
            try {
                const u = new URL(urlStr, window.location.origin);
                const sid = u.searchParams.get('subject_id');
                createBtn.href = sid ? `${createBase}?subject_id=${encodeURIComponent(sid)}` : createBase;
            } catch (_) {}
        }

        async function swapRegion(urlStr, pushHistory = true) {
            if (!region) { window.location.href = urlStr; return; }
            if (navCtrl) navCtrl.abort();
            navCtrl = new AbortController();
            region.classList.add('is-loading');

            try {
                const res = await fetch(urlStr, {
                    signal: navCtrl.signal,
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const html = await res.text();
                const doc = new DOMParser().parseFromString(html, 'text/html');
                const nextRegion = doc.getElementById('qbAsyncRegion');
                if (!nextRegion) throw new Error('Region missing');

                region.innerHTML = nextRegion.innerHTML;
                if (pushHistory) history.pushState({ qbUrl: urlStr }, '', urlStr);
                syncCreateHref(urlStr);
                updateBulkDeleteButton();
            } catch (err) {
                if (err.name === 'AbortError') return;
                window.location.href = urlStr;
            } finally {
                region.classList.remove('is-loading');
            }
        }

        function submitFilterForm(form) {
            const params = new URLSearchParams(new FormData(form));
            ['subject_id', 'q', 'owner_id'].forEach(key => {
                if (!String(params.get(key) || '').trim()) {
                    params.delete(key);
                }
            });
            const qs = params.toString();
            swapRegion(form.action + (qs ? '?' + qs : ''), true);
        }

        if (region) {
            region.addEventListener('change', function(e) {
                if (e.target.id === 'checkAll') {
                    region.querySelectorAll('.question-checkbox').forEach(cb => cb.checked = e.target.checked);
                    updateBulkDeleteButton();
                } else if (e.target.classList.contains('question-checkbox')) {
                    updateBulkDeleteButton();
                } else if (e.target.id === 'qbSubjectSelect' || e.target.id === 'qbOwnerSelect') {
                    const form = e.target.closest('form');
                    if (form) {
                        if (e.target.id === 'qbOwnerSelect') {
                            const subjEl = form.querySelector('#qbSubjectSelect');
                            if (subjEl) subjEl.value = '';
                        }
                        submitFilterForm(form);
                    }
                }
            });

            region.addEventListener('submit', function(e) {
                if (e.target.id === 'qbFilterForm') {
                    e.preventDefault();
                    submitFilterForm(e.target);
                }
            });

            region.addEventListener('click', function(e) {
                const link = e.target.closest('a.qb-scope-link, a.qb-filter-reset, .qb-foot a.page-link');
                if (!link || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
                const href = link.getAttribute('href');
                if (!href || href === '#') return;
                e.preventDefault();
                swapRegion(link.href, true);
            });
        }

        window.addEventListener('popstate', function() {
            swapRegion(window.location.href, false);
        });

        updateBulkDeleteButton();
    });
</script>
<?= $this->endSection() ?>
