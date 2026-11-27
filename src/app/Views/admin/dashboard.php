<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Dashboard<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       DASHBOARD — scoped tokens (tidak mengubah token global layout)
       Spacing scale geometris: 4 · 8 · 12 · 16 · 24 · 32 · 48
       Radius tier: micro 4px · control (layout .btn) · surface --dash-r · pill
       ════════════════════════════════════════════════════════════ */
    .dash {
        --s-1: 4px;  --s-2: 8px;  --s-3: 12px; --s-4: 16px;
        --s-5: 24px; --s-6: 32px; --s-7: 48px;
        --dash-r: var(--radius-lg, 20px);
        --rail-p: var(--s-2);
        --r-micro: 4px;
        --dash-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .dash {
        /* Dark mode: elevasi via surface lebih terang + highlight tepi atas, bukan bayangan hitam tebal */
        --dash-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .dash-alert { border-radius: var(--dash-r); }

    /* Topologi asimetris: workspace 8fr + inspector 4fr (bukan 3 kartu setara) */
    .dash-grid {
        display: grid;
        grid-template-columns: minmax(0, 8fr) minmax(min(100%, 280px), 4fr);
        gap: var(--s-5);
        align-items: start;
    }
    @media (max-width: 991.98px) {
        .dash-grid { grid-template-columns: minmax(0, 1fr); }
    }

    .dash-surface {
        background: var(--bg-surface);
        border-radius: var(--dash-r);
        box-shadow: var(--dash-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .dash-surface { background: var(--bg-raised); }

    /* Micro-label: uppercase 11px, tracking positif moderat */
    .dash-label {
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
    .dash-label i { font-size: 0.8125rem; line-height: 1; color: var(--text-secondary); }

    /* ── Panel partisipasi ─────────────────────────────── */
    .part { container-type: inline-size; container-name: part; }
    .part-head {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        gap: var(--s-4);
        flex-wrap: wrap;
        padding: var(--s-5) var(--s-5) 0;
    }
    .part-title {
        font-size: 1.125rem;
        font-weight: 700;
        line-height: 1.25;
        letter-spacing: -0.01em;
        margin: var(--s-1) 0 0;
        color: var(--text-primary);
        text-wrap: balance;
    }
    .part-total {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        line-height: 1.3;
        color: var(--text-secondary);
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
    }
    .part-total strong { color: var(--text-primary); font-weight: 600; }

    .part-body {
        display: grid;
        grid-template-columns: minmax(200px, 260px) minmax(0, 1fr);
        gap: var(--s-6);
        align-items: center;
        padding: var(--s-5);
    }
    @container part (max-width: 560px) {
        .part-body { grid-template-columns: minmax(0, 1fr); gap: var(--s-5); }
        .chart-wrap { max-width: 240px; }
    }

    .chart-wrap {
        position: relative;
        width: 100%;
        max-width: 260px;
        aspect-ratio: 1 / 1;
        margin-inline: auto;
    }
    .chart-center {
        position: absolute;
        inset: 0;
        display: grid;
        place-content: center;
        text-align: center;
        pointer-events: none;
    }
    .chart-center .pct {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 2.5rem;
        font-weight: 700;
        line-height: 1.05;
        letter-spacing: -0.03em;
        color: var(--text-primary);
    }
    .chart-center .pct small { font-size: 0.5em; font-weight: 600; letter-spacing: 0; color: var(--text-secondary); }
    .chart-center .dash-label { justify-content: center; margin-top: var(--s-1); }

    /* Legend: intra-row gap (8–12px) < pemisah antar-row (16px + hairline) */
    .legend { list-style: none; margin: 0; padding: 0; }
    .legend-item { padding-block: var(--s-4); }
    .legend-item + .legend-item { border-top: 1px solid var(--border-color); }
    .legend-item:first-child { padding-top: 0; }
    .legend-item:last-child { padding-bottom: 0; }
    .legend-line {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        align-items: center;
        column-gap: var(--s-3);
    }
    .legend-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--dot); }
    .legend-name { font-size: 0.9375rem; font-weight: 600; line-height: 1.3; color: var(--text-primary); }
    .legend-desc { font-size: 0.8125rem; line-height: 1.35; color: var(--text-tertiary); }
    .legend-figs { text-align: right; font-family: var(--mono); font-variant-numeric: tabular-nums; line-height: 1.2; }
    .legend-count { display: block; font-size: 1.25rem; font-weight: 600; letter-spacing: -0.01em; color: var(--text-primary); }
    .legend-share { display: block; font-size: 0.75rem; color: var(--text-tertiary); }
    .meter {
        grid-column: 2 / -1;
        height: 4px;
        margin-top: var(--s-2);
        border-radius: var(--r-micro);
        background: var(--bg-soft);
        overflow: clip;
    }
    .meter > span {
        display: block;
        height: 100%;
        width: var(--w, 0%);
        border-radius: inherit;
        background: var(--dot);
        transition: width 0.8s var(--ease);
    }

    .part-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--s-3) var(--s-5);
        border-top: 1px solid var(--border-color);
        background: var(--bg-raised);
    }
    [data-theme="dark"] .part-foot { background: var(--bg-soft); }
    .part-foot .note { font-size: 0.8125rem; line-height: 1.35; color: var(--text-tertiary); }
    .part-foot .links { display: flex; gap: var(--s-1); }

    /* Tombol tersier (ghost tanpa isi) — CTA utama tetap satu: "Buat Ujian" */
    .btn-quiet {
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        padding: 6px var(--s-3);
        font-size: 0.8125rem;
        line-height: 1.3;
        color: var(--text-secondary);
        background: transparent;
        border: 1px solid transparent;
    }
    .btn-quiet:hover { color: var(--text-primary); background: var(--bg-soft); }

    /* ── Rail KPI (inspector) ──────────────────────────── */
    .rail { padding: var(--rail-p); display: grid; gap: var(--s-1); }
    .rail-head { padding: var(--s-3) var(--s-4) var(--s-1); }
    .kpi {
        /* Radius konsentris: R_inner = R_outer − padding rail */
        --kpi-r: max(0px, calc(var(--dash-r) - var(--rail-p)));
        position: relative;
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        align-items: end;
        column-gap: var(--s-3);
        row-gap: var(--s-1);
        padding: var(--s-3) var(--s-4);
        border-radius: var(--kpi-r);
        color: inherit;
        text-decoration: none;
        transition: background-color 0.2s var(--ease);
    }
    .kpi + .kpi::before {
        content: "";
        position: absolute;
        top: calc(-1 * var(--s-1) / 2);
        left: var(--s-4);
        right: var(--s-4);
        height: 1px;
        background: var(--border-color);
    }
    a.kpi:hover { background: var(--bg-soft); }
    a.kpi:hover::before, a.kpi:hover + .kpi::before { opacity: 0; }
    a.kpi:focus-visible {
        outline: 2px solid var(--brand-ring);
        outline-offset: -2px;
    }
    .kpi .dash-label { grid-column: 1 / -1; }
    .kpi-value {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 1.75rem;
        font-weight: 600;
        line-height: 1.1;
        letter-spacing: -0.02em;
        color: var(--text-primary);
    }
    .kpi-meta {
        grid-column: 1 / -1;
        font-size: 0.8125rem;
        line-height: 1.35;
        color: var(--text-secondary);
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
    }
    .kpi-meta .num { color: var(--text-primary); font-weight: 600; }
    .kpi-go {
        align-self: center;
        width: 28px;
        height: 28px;
        display: inline-grid;
        place-items: center;
        border-radius: max(0px, calc(var(--kpi-r) - var(--s-3)));
        color: var(--text-tertiary);
        font-size: 0.875rem;
        transition: color 0.2s var(--ease), transform 0.2s var(--ease);
    }
    /* Chevron: geser ~7% ke arah apex agar centroid optis di tengah */
    .kpi-go i { transform: translateX(1px); }
    a.kpi:hover .kpi-go, a.kpi:focus-visible .kpi-go { color: var(--text-primary); transform: translateX(2px); }

    /* Semantic color hanya untuk sinyal live */
    .live-dot {
        width: 6px; height: 6px; border-radius: 50%;
        background: var(--ok);
        box-shadow: 0 0 0 3px var(--ok-soft);
        flex: 0 0 auto;
    }
    .live-dot.is-idle { background: var(--border-strong); box-shadow: none; }

    /* ── Banner "What's New — Apa yang Baru" (first-visit localStorage) ── */
    .wn-banner[hidden], #btnOpenWhatsNew[hidden] { display: none !important; }
    .wn-banner {
        --wn-p: var(--s-5);
        --wn-item-r: max(8px, calc(var(--dash-r) - 8px));
        position: relative;
        margin-bottom: var(--s-5);
        border-top: 3px solid var(--brand-color);
    }
    .wn-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: var(--s-4);
        padding: var(--wn-p) var(--wn-p) 0;
    }
    .wn-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 12px 4px 10px;
        border-radius: 9999px;
        background: var(--brand-soft);
        color: var(--brand-strong);
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        font-variant-numeric: tabular-nums;
    }
    .wn-title {
        font-size: 1.25rem;
        font-weight: 700;
        line-height: 1.2;
        letter-spacing: -0.02em;
        color: var(--text-primary);
        margin: var(--s-2) 0 0;
    }
    .wn-sub {
        font-size: 0.875rem;
        line-height: 1.5;
        color: var(--text-secondary);
        margin: var(--s-1) 0 0;
        max-width: 66ch;
        text-wrap: pretty;
    }
    .wn-close {
        flex: 0 0 auto;
        width: 34px;
        height: 34px;
        display: inline-grid;
        place-items: center;
        border-radius: var(--radius-sm, 10px);
        border: 1px solid var(--border-color);
        background: transparent;
        color: var(--text-secondary);
        cursor: pointer;
        transition: background-color 0.15s var(--ease), color 0.15s var(--ease), border-color 0.15s var(--ease);
    }
    .wn-close:hover {
        background: var(--bg-soft);
        border-color: var(--border-strong);
        color: var(--text-primary);
    }
    .wn-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: var(--s-3);
        padding: var(--s-4) var(--wn-p);
    }
    @media (max-width: 767.98px) {
        .wn-grid { grid-template-columns: minmax(0, 1fr); }
        .wn-banner { --wn-p: var(--s-4); }
    }
    .wn-item {
        display: flex;
        align-items: flex-start;
        gap: var(--s-3);
        padding: var(--s-4);
        border-radius: var(--wn-item-r);
        border: 1px solid var(--border-color);
        background: var(--bg-raised);
        transition: border-color 0.2s var(--ease), background-color 0.2s var(--ease);
    }
    [data-theme="dark"] .wn-item { background: var(--bg-surface); }
    .wn-item:hover { border-color: var(--border-strong); }
    .wn-item-icon {
        flex: 0 0 auto;
        width: 36px;
        height: 36px;
        display: grid;
        place-items: center;
        border-radius: max(6px, calc(var(--wn-item-r) - 4px));
        background: var(--brand-soft);
        color: var(--brand-color);
        font-size: 1rem;
    }
    .wn-item-body { min-width: 0; flex: 1; }
    .wn-item-title {
        font-size: 0.9375rem;
        font-weight: 650;
        line-height: 1.3;
        color: var(--text-primary);
        margin: 0;
    }
    .wn-item-desc {
        font-size: 0.8125rem;
        line-height: 1.5;
        color: var(--text-secondary);
        margin: var(--s-1) 0 0;
        text-wrap: pretty;
    }
    .wn-item-link {
        display: inline-flex;
        align-items: center;
        gap: 2px;
        margin-top: var(--s-2);
        font-size: 0.8125rem;
        font-weight: 600;
        color: var(--brand-strong);
        text-decoration: none;
    }
    .wn-item-link i { font-size: 1.05rem; transition: transform 0.15s var(--ease); }
    .wn-item-link:hover { text-decoration: underline; }
    .wn-item-link:hover i { transform: translateX(2px); }
    .wn-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--s-3) var(--wn-p);
        border-top: 1px solid var(--border-color);
        background: var(--bg-raised);
    }
    [data-theme="dark"] .wn-foot { background: var(--bg-soft); }
    .wn-note {
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        font-size: 0.8125rem;
        color: var(--text-tertiary);
    }
    .wn-ack { display: inline-flex; align-items: center; gap: 6px; }

    @media (prefers-reduced-motion: reduce) {
        .meter > span, .kpi, .kpi-go, .wn-close, .wn-item, .wn-item-link i { transition: none; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php
$chartArr    = json_decode($chartData ?? '', true);
$chartVals   = array_map('intval', array_pad(array_slice($chartArr['data'] ?? [], 0, 3), 3, 0));
$chartTotal  = array_sum($chartVals);
$summary     = $stats ?? [];
$isAdminRole = session('role') === 'admin';
$fmt         = static fn ($n): string => number_format((int) $n, 0, ',', '.');
$share       = static fn (int $n): float => $chartTotal > 0 ? round(($n / $chartTotal) * 100, 1) : 0.0;
$testsActive = (int) ($summary['tests_active'] ?? 0);

$legend = [
    ['name' => 'Sudah Mengerjakan',  'desc' => 'Attempt selesai dinilai',    'color' => 'var(--brand-color)',   'value' => $chartVals[0]],
    ['name' => 'Sedang Mengerjakan', 'desc' => 'Dalam sesi aktif / paused',  'color' => 'var(--warn)',          'value' => $chartVals[1]],
    ['name' => 'Belum Mengerjakan',  'desc' => 'Belum ada attempt aktif',    'color' => 'var(--border-strong)', 'value' => $chartVals[2]],
];
?>

<div class="dash">

<?php if (isset($redis_down) && $redis_down): ?>
<div class="alert alert-danger d-flex align-items-center dash-alert rise" role="alert">
    <i class="bi bi-exclamation-triangle-fill fs-5 me-3" aria-hidden="true"></i>
    <div>
        <strong class="d-block mb-1">Sistem anda tidak memiliki Redis!</strong>
        Performa akan turun signifikan dan beberapa fitur keamanan mungkin tidak berfungsi secara optimal.
    </div>
</div>
<?php endif; ?>

<!-- Page Head -->
<div class="page-head rise">
    <div>
        <div class="eyebrow">Overview · Partisipasi</div>
        <h1>Dashboard</h1>
        <p class="sub">Sebaran partisipasi siswa terhadap ujian secara langsung.</p>
    </div>
    <div class="actions">
        <button type="button" id="btnOpenWhatsNew" class="btn btn-ghost btn-sm" hidden>
            <i class="bi bi-stars me-1" aria-hidden="true"></i> <?= esc(lang('App.wn_reopen')) ?>
        </button>
        <a href="<?= base_url('/admin/logging') ?>" class="btn btn-ghost btn-sm">
            <i class="bi bi-journal-richtext me-1" aria-hidden="true"></i> Logging Aktivitas
        </a>
        <a href="<?= base_url('/admin/tests/create') ?>" class="btn btn-accent btn-sm">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Buat Ujian
        </a>
    </div>
</div>

<?= $this->include('admin/_whats_new_banner') ?>

<div class="dash-grid">

    <!-- Workspace: partisipasi (donut + legend) -->
    <section class="dash-surface part rise" style="--d:60ms" aria-labelledby="partTitle">
        <header class="part-head">
            <div>
                <p class="dash-label"><i class="bi bi-pie-chart" aria-hidden="true"></i> Rasio Partisipasi</p>
                <h2 class="part-title" id="partTitle">Status Pengerjaan Ujian</h2>
            </div>
            <span class="part-total">
                <i class="bi bi-people" aria-hidden="true"></i>
                <span><strong><?= $fmt($chartTotal) ?></strong> siswa terdaftar</span>
            </span>
        </header>

        <div class="part-body">
            <div class="chart-wrap">
                <canvas id="examChart" role="img"
                        aria-label="Diagram donat: <?= esc($fmt($chartVals[0])) ?> sudah, <?= esc($fmt($chartVals[1])) ?> sedang, <?= esc($fmt($chartVals[2])) ?> belum mengerjakan"></canvas>
                <div class="chart-center">
                    <div class="pct"><?= (int) $participationPercent ?><small>%</small></div>
                    <span class="dash-label">Tuntas</span>
                </div>
            </div>

            <ul class="legend">
                <?php foreach ($legend as $row): $pct = $share($row['value']); ?>
                <li class="legend-item" style="--dot: <?= $row['color'] ?>;">
                    <div class="legend-line">
                        <span class="legend-dot" aria-hidden="true"></span>
                        <div>
                            <div class="legend-name"><?= esc($row['name']) ?></div>
                            <div class="legend-desc"><?= esc($row['desc']) ?></div>
                        </div>
                        <div class="legend-figs">
                            <span class="legend-count"><?= $fmt($row['value']) ?></span>
                            <span class="legend-share"><?= number_format($pct, 1, ',', '.') ?>%</span>
                        </div>
                        <div class="meter" aria-hidden="true"><span style="--w: <?= $pct ?>%;"></span></div>
                    </div>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>

        <footer class="part-foot">
            <span class="note">Data partisipasi di-cache maks. 2 menit.</span>
            <div class="links">
                <a href="<?= base_url('/admin/results') ?>" class="btn btn-quiet"><i class="bi bi-bar-chart" aria-hidden="true"></i> Hasil</a>
                <a href="<?= base_url('/admin/reports') ?>" class="btn btn-quiet"><i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i> Export</a>
            </div>
        </footer>
    </section>

    <!-- Inspector: ringkasan KPI -->
    <aside class="dash-surface rail rise" style="--d:120ms" aria-label="Ringkasan">
        <div class="rail-head"><p class="dash-label">Ringkasan</p></div>

        <a href="<?= base_url('/admin/questions') ?>" class="kpi">
            <span class="dash-label"><i class="bi bi-journal-text" aria-hidden="true"></i> Bank Soal</span>
            <span class="kpi-value"><?= $fmt($summary['questions_total'] ?? 0) ?></span>
            <span class="kpi-go" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
            <span class="kpi-meta"><span><span class="num"><?= $fmt($summary['subjects_total'] ?? 0) ?></span> subjek terdaftar</span></span>
        </a>

        <a href="<?= base_url('/admin/tests') ?>" class="kpi">
            <span class="dash-label"><i class="bi bi-file-earmark-text" aria-hidden="true"></i> Ujian</span>
            <span class="kpi-value"><?= $fmt($summary['tests_total'] ?? 0) ?></span>
            <span class="kpi-go" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
            <span class="kpi-meta">
                <span class="live-dot<?= $testsActive > 0 ? '' : ' is-idle' ?>" aria-hidden="true"></span>
                <span><span class="num"><?= $fmt($testsActive) ?></span> sedang berlangsung</span>
            </span>
        </a>

        <?php if ($isAdminRole): ?>
        <a href="<?= base_url('/admin/users?role=siswa') ?>" class="kpi">
        <?php else: ?>
        <div class="kpi">
        <?php endif; ?>
            <span class="dash-label"><i class="bi bi-people" aria-hidden="true"></i> Jumlah Siswa</span>
            <span class="kpi-value"><?= $fmt($summary['students_total'] ?? $chartTotal) ?></span>
            <?php if ($isAdminRole): ?>
            <span class="kpi-go" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
            <span class="kpi-meta"><span><span class="num"><?= $fmt($summary['groups_total'] ?? 0) ?></span> grup kelas</span></span>
        </a>
            <?php else: ?>
            <span class="kpi-meta"><span>peserta ujian Anda</span></span>
        </div>
            <?php endif; ?>
    </aside>

</div>
</div>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('vendor/chartjs/chart.umd.min.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const chartDataRaw = <?= $chartData ?? 'null' ?>;
    const canvas = document.getElementById('examChart');
    if (!chartDataRaw || !canvas || typeof Chart === 'undefined') return;

    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // Warna diambil dari token CSS agar mengikuti tema aktif
    function palette() {
        const s = getComputedStyle(document.documentElement);
        const v = (name, fb) => s.getPropertyValue(name).trim() || fb;
        return {
            slices: [v('--brand-color', '#0e8a6b'), v('--warn', '#b07d1f'), v('--border-strong', '#d7dade')],
            // Pemisah antar-slice = warna permukaan panel aktual (dark mode memakai --bg-raised)
            surface: getComputedStyle(canvas.closest('.dash-surface') || document.body).backgroundColor || v('--bg-surface', '#ffffff'),
            muted: v('--text-tertiary', '#9aa0a8'),
        };
    }

    const p = palette();
    const nf = new Intl.NumberFormat('id-ID');
    const chart = new Chart(canvas.getContext('2d'), {
        type: 'doughnut',
        data: {
            labels: chartDataRaw.labels,
            datasets: [{
                data: chartDataRaw.data,
                backgroundColor: p.slices,
                borderColor: p.surface,
                borderWidth: 2,
                borderRadius: 4,
                hoverOffset: 4,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '78%',
            animation: reduceMotion ? false : { animateRotate: true, duration: 900, easing: 'easeOutQuart' },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: 'rgba(16, 18, 20, 0.94)',
                    titleColor: '#f2f4f6',
                    bodyColor: '#c9ced4',
                    borderColor: 'rgba(255, 255, 255, 0.08)',
                    borderWidth: 1,
                    padding: 12,
                    cornerRadius: 8,
                    usePointStyle: true,
                    bodyFont: { family: getComputedStyle(document.documentElement).getPropertyValue('--mono').trim() || 'monospace' },
                    callbacks: {
                        label: (ctx) => ' ' + nf.format(ctx.parsed ?? 0) + ' siswa',
                    },
                },
            },
        },
    });

    // Sinkronkan warna chart saat tema di-toggle (atribut data-theme pada <html>)
    new MutationObserver(function () {
        const np = palette();
        const ds = chart.data.datasets[0];
        ds.backgroundColor = np.slices;
        ds.borderColor = np.surface;
        chart.update('none');
    }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
});
</script>
<?= $this->endSection() ?>
