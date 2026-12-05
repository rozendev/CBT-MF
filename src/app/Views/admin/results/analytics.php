<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Analitik Hasil: <?= esc($test->name) ?><?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    .result-analytics {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --an-r: var(--radius-lg, 16px);
        --an-inner-r: 10px;
        --an-ctl-r: 8px;
        --an-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.16);
    }
    [data-theme="dark"] .result-analytics {
        --an-shadow: 0 0 0 1px var(--border-color), inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .an-surface {
        background: var(--bg-surface);
        border-radius: var(--an-r);
        box-shadow: var(--an-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .an-surface { background: var(--bg-raised); }

    .an-num {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
    }
    .is-pass { color: var(--ok) !important; }
    .is-fail { color: var(--danger) !important; }
    .is-brand { color: var(--brand-color) !important; }
    .is-warn { color: var(--warn) !important; }

    /* ── Controls Bar (Exam Context + Class Filter + KKM Simulation) ── */
    .an-controls {
        display: grid;
        grid-template-columns: minmax(0, 1.35fr) minmax(280px, 1fr);
        gap: var(--s-4);
        padding: var(--s-4) var(--s-5);
        margin-bottom: var(--s-5);
        align-items: center;
    }
    .an-context-meta {
        font-size: 0.8125rem;
        color: var(--text-secondary);
        line-height: 1.45;
        font-variant-numeric: tabular-nums;
    }
    .an-group-ctl {
        margin-top: var(--s-3);
        display: flex;
        align-items: center;
        gap: var(--s-2);
        flex-wrap: wrap;
    }
    .an-group-ctl label {
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: var(--text-tertiary);
    }
    .an-select {
        height: 34px;
        border-radius: var(--an-ctl-r);
        font-size: 0.8125rem;
        padding: 0 var(--s-6) 0 var(--s-3);
        width: auto;
        min-width: 11.5rem;
    }

    .an-kkm-box {
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        border-radius: var(--an-inner-r);
        padding: var(--s-3) var(--s-4);
    }
    [data-theme="dark"] .an-kkm-box { background: var(--bg-soft); }
    .an-kkm-top {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: var(--s-2);
        margin-bottom: var(--s-2);
    }
    .an-kkm-label {
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: var(--text-secondary);
    }
    .an-kkm-val {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.875rem;
        font-weight: 700;
        color: var(--brand-color);
    }
    .an-kkm-slider {
        width: 100%;
        accent-color: var(--brand-color);
        cursor: pointer;
    }
    .an-kkm-presets {
        display: flex;
        align-items: center;
        gap: 6px;
        margin-top: var(--s-2);
        flex-wrap: wrap;
    }
    .an-preset-btn {
        height: 26px;
        padding: 0 9px;
        border-radius: 6px;
        border: 1px solid var(--border-color);
        background: var(--bg-surface);
        color: var(--text-secondary);
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.72rem;
        font-weight: 600;
        cursor: pointer;
        transition: border-color 0.15s var(--ease), background-color 0.15s var(--ease), color 0.15s var(--ease);
    }
    [data-theme="dark"] .an-preset-btn { background: var(--bg-raised); }
    .an-preset-btn:hover { border-color: var(--brand-color); color: var(--text-primary); }
    .an-preset-btn.is-active {
        border-color: var(--brand-color);
        background: var(--brand-soft);
        color: var(--brand-strong);
    }
    .an-kkm-note {
        margin-top: 6px;
        font-size: 0.7rem;
        color: var(--text-tertiary);
    }

    /* ── 6-Metric Hairline Strip ── */
    .an-kpi-strip {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        margin-bottom: var(--s-4);
    }
    .an-kpi {
        padding: var(--s-4);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 6px;
        min-width: 0;
    }
    .an-kpi + .an-kpi { border-left: 1px solid var(--border-color); }
    .an-kpi-label {
        font-family: var(--mono);
        font-size: 0.65rem;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .an-kpi-val-row {
        display: flex;
        align-items: baseline;
        gap: 6px;
        flex-wrap: wrap;
    }
    .an-kpi-val {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 1.45rem;
        font-weight: 700;
        line-height: 1.15;
        letter-spacing: -0.02em;
        color: var(--text-primary);
    }
    .an-kpi-tag {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.72rem;
        font-weight: 600;
        color: var(--brand-color);
    }
    .an-kpi-sub {
        font-size: 0.75rem;
        color: var(--text-secondary);
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .an-progress {
        width: 100%;
        height: 5px;
        border-radius: 9999px;
        background: var(--bg-soft);
        overflow: hidden;
    }
    .an-progress-fill {
        height: 100%;
        border-radius: 9999px;
        background: var(--ok);
    }

    /* ── Box-Plot & Percentiles Strip ── */
    .an-bp-card {
        padding: var(--s-4) var(--s-5);
        margin-bottom: var(--s-5);
    }
    .an-bp-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        margin-bottom: var(--s-3);
    }
    .an-bp-title {
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        font-family: var(--mono);
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: var(--text-primary);
        margin: 0;
    }
    .an-bp-legend {
        display: flex;
        align-items: center;
        gap: var(--s-3);
        flex-wrap: wrap;
        font-size: 0.72rem;
        color: var(--text-secondary);
    }
    .an-bp-legend span { display: inline-flex; align-items: center; gap: 5px; }
    .an-leg-iqr { width: 12px; height: 10px; border-radius: 3px; background: var(--brand-soft); border: 1px solid var(--brand-color); }
    .an-leg-med { width: 9px; height: 9px; border-radius: 9999px; background: var(--brand-color); }
    .an-leg-mean { width: 9px; height: 9px; border-radius: 9999px; background: var(--warn); }
    .an-leg-kkm { width: 2px; height: 12px; background: var(--danger); }

    .an-bp-track-wrap {
        position: relative;
        height: 30px;
        display: flex;
        align-items: center;
        user-select: none;
    }
    .an-bp-track {
        position: relative;
        width: 100%;
        height: 6px;
        border-radius: 9999px;
        background: var(--bg-soft);
    }
    .an-bp-whisker {
        position: absolute;
        top: 50%;
        transform: translateY(-50%);
        height: 2px;
        background: var(--text-tertiary);
    }
    .an-bp-cap {
        position: absolute;
        top: 50%;
        transform: translateY(-50%);
        width: 2px;
        height: 12px;
        background: var(--text-tertiary);
    }
    .an-bp-iqr {
        position: absolute;
        top: 50%;
        transform: translateY(-50%);
        height: 18px;
        border-radius: 5px;
        background: var(--brand-soft);
        border: 1px solid var(--brand-color);
    }
    .an-bp-kkm {
        position: absolute;
        top: 50%;
        transform: translateY(-50%);
        width: 2px;
        height: 26px;
        background: var(--danger);
        z-index: 2;
    }
    .an-bp-dot {
        position: absolute;
        top: 50%;
        transform: translate(-50%, -50%);
        width: 11px;
        height: 11px;
        border-radius: 9999px;
        border: 2px solid var(--bg-surface);
        z-index: 3;
    }
    [data-theme="dark"] .an-bp-dot { border-color: var(--bg-raised); }
    .an-bp-dot.is-mean { background: var(--warn); }
    .an-bp-dot.is-median { background: var(--brand-color); }
    .an-bp-ticks {
        display: flex;
        justify-content: space-between;
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.68rem;
        color: var(--text-tertiary);
        margin-top: 2px;
    }
    .an-pct-grid {
        margin-top: var(--s-3);
        display: grid;
        grid-template-columns: repeat(8, minmax(0, 1fr));
        gap: var(--s-2);
    }
    .an-pct-pill {
        border-radius: var(--an-ctl-r);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        padding: 6px var(--s-2);
        text-align: center;
        display: grid;
        gap: 2px;
    }
    .an-pct-k { font-size: 0.68rem; color: var(--text-tertiary); }
    .an-pct-v {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        font-weight: 700;
        color: var(--text-primary);
    }

    /* ── Tabs ── */
    .an-tabs {
        display: flex;
        align-items: center;
        gap: var(--s-2);
        border-bottom: 1px solid var(--border-color);
        margin-bottom: var(--s-5);
        overflow-x: auto;
    }
    .an-tab-btn {
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        padding: var(--s-3) var(--s-4);
        background: transparent;
        border: none;
        border-bottom: 2px solid transparent;
        color: var(--text-secondary);
        font-size: 0.875rem;
        font-weight: 600;
        white-space: nowrap;
        cursor: pointer;
        transition: color 0.15s var(--ease), border-color 0.15s var(--ease);
    }
    .an-tab-btn:hover { color: var(--text-primary); }
    .an-tab-btn.is-active {
        color: var(--brand-color);
        border-bottom-color: var(--brand-color);
    }
    .an-tab-count {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.72rem;
        padding: 1px 7px;
        border-radius: 9999px;
        background: var(--bg-soft);
        color: var(--text-secondary);
    }

    /* ── Proctoring Signal Cards ── */
    .an-signals {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(195px, 1fr));
        gap: var(--s-3);
        margin-bottom: var(--s-5);
    }
    .an-sig-card {
        text-align: left;
        background: var(--bg-surface);
        border: 1px solid var(--border-color);
        border-radius: var(--an-inner-r);
        padding: var(--s-3) var(--s-4);
        display: grid;
        gap: var(--s-2);
        cursor: pointer;
        transition: border-color 0.15s var(--ease), background-color 0.15s var(--ease);
    }
    [data-theme="dark"] .an-sig-card { background: var(--bg-raised); }
    .an-sig-card:hover { border-color: var(--brand-color); }
    .an-sig-card.is-warn { box-shadow: inset 3px 0 0 var(--warn); }
    .an-sig-card.is-danger { box-shadow: inset 3px 0 0 var(--danger); }
    .an-sig-card.is-info { box-shadow: inset 3px 0 0 var(--info); }
    .an-sig-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-2);
        color: var(--text-secondary);
    }
    .an-sig-label {
        font-family: var(--mono);
        font-size: 0.68rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }
    .an-sig-card.is-warn .an-sig-top i { color: var(--warn); }
    .an-sig-card.is-danger .an-sig-top i { color: var(--danger); }
    .an-sig-card.is-info .an-sig-top i { color: var(--info); }
    .an-sig-bot {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: var(--s-2);
    }
    .an-sig-val {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 1.35rem;
        font-weight: 700;
        color: var(--text-primary);
    }
    .an-sig-link {
        font-size: 0.72rem;
        color: var(--text-tertiary);
        text-align: right;
    }

    /* ── Grade Matrix ── */
    .an-section {
        padding: var(--s-4) var(--s-5);
        margin-bottom: var(--s-5);
    }
    .an-sec-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        margin-bottom: var(--s-3);
    }
    .an-sec-title {
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--text-primary);
        margin: 0;
    }
    .an-sec-sub {
        font-size: 0.78rem;
        color: var(--text-secondary);
        margin: 2px 0 0;
    }
    .an-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 10px;
        border-radius: 9999px;
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.72rem;
        font-weight: 600;
        color: var(--text-secondary);
    }
    .an-grade-bar {
        display: flex;
        height: 10px;
        border-radius: 9999px;
        background: var(--bg-soft);
        overflow: hidden;
        margin-bottom: var(--s-3);
    }
    .an-grade-seg.is-a { background: var(--ok); }
    .an-grade-seg.is-b { background: var(--brand-color); }
    .an-grade-seg.is-c { background: var(--info); }
    .an-grade-seg.is-d { background: var(--warn); }
    .an-grade-seg.is-e { background: var(--danger); }

    .an-grade-grid {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: var(--s-2);
    }
    .an-grade-card {
        text-align: left;
        padding: var(--s-3);
        border-radius: var(--an-inner-r);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        display: grid;
        gap: 6px;
        cursor: pointer;
        transition: border-color 0.15s var(--ease);
    }
    .an-grade-card:hover { border-color: var(--brand-color); }
    .an-grade-top, .an-grade-mid {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: var(--s-2);
    }
    .an-grade-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 24px;
        height: 22px;
        padding: 0 6px;
        border-radius: 5px;
        font-family: var(--mono);
        font-size: 0.72rem;
        font-weight: 700;
    }
    .an-grade-badge.is-a { background: var(--ok-soft); color: var(--ok); }
    .an-grade-badge.is-b { background: var(--brand-soft); color: var(--brand-strong); }
    .an-grade-badge.is-c { background: var(--info-soft); color: var(--info); }
    .an-grade-badge.is-d { background: var(--warn-soft); color: var(--warn); }
    .an-grade-badge.is-e { background: var(--danger-soft); color: var(--danger); }
    .an-grade-range { font-family: var(--mono); font-size: 0.68rem; color: var(--text-tertiary); }
    .an-grade-cnt { font-family: var(--mono); font-variant-numeric: tabular-nums; font-size: 1.15rem; font-weight: 700; color: var(--text-primary); }
    .an-grade-pct { font-family: var(--mono); font-variant-numeric: tabular-nums; font-size: 0.75rem; font-weight: 600; color: var(--text-secondary); }
    .an-grade-sub { font-size: 0.7rem; color: var(--text-tertiary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

    /* ── Group Comparison (Asymmetric Chart + Compact Table) ── */
    .an-group-layout {
        display: grid;
        grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr);
        gap: var(--s-4);
        align-items: start;
    }
    .an-group-row { cursor: pointer; }
    .an-group-row.is-selected > td {
        background-color: var(--brand-softer) !important;
    }
    .an-group-row.is-selected > td:first-child {
        box-shadow: inset 3px 0 0 var(--brand-color);
    }

    /* ── 2x2 Charts Grid ── */
    .an-charts-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: var(--s-4);
        margin-bottom: var(--s-5);
    }
    .an-chart-card { padding: var(--s-4) var(--s-5); }
    .an-chart-wrap { position: relative; height: 270px; }
    .an-decimation-note {
        margin-top: var(--s-2);
        font-size: 0.72rem;
        color: var(--warn);
        font-variant-numeric: tabular-nums;
    }

    /* ── Spotlights (Top 5 & Bottom 5) ── */
    .an-spot-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: var(--s-4);
        margin-bottom: var(--s-5);
    }
    .an-spot-list { display: grid; }
    .an-spot-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        padding: 10px var(--s-2);
        margin: 0 calc(var(--s-2) * -1);
        border: none;
        border-top: 1px solid var(--border-color);
        background: transparent;
        border-radius: var(--an-ctl-r);
        text-align: left;
        cursor: pointer;
        transition: background-color 0.12s var(--ease);
    }
    .an-spot-row:first-child { border-top: none; }
    .an-spot-row:hover { background: var(--bg-soft); }
    .an-spot-left { display: flex; align-items: center; gap: var(--s-3); min-width: 0; }
    .an-spot-rank {
        width: 28px;
        height: 28px;
        border-radius: 9999px;
        display: inline-grid;
        place-items: center;
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.72rem;
        font-weight: 700;
        background: var(--bg-soft);
        color: var(--text-secondary);
        flex-shrink: 0;
    }
    .an-spot-rank.is-gold { background: var(--warn-soft); color: var(--warn); }
    .an-spot-rank.is-low { background: var(--danger-soft); color: var(--danger); }
    .an-spot-info { min-width: 0; }
    .an-spot-name {
        font-size: 0.875rem;
        font-weight: 600;
        color: var(--text-primary);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .an-spot-sub {
        font-family: var(--mono);
        font-size: 0.72rem;
        color: var(--text-tertiary);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .an-spot-right { text-align: right; flex-shrink: 0; display: grid; }
    .an-spot-score { font-family: var(--mono); font-variant-numeric: tabular-nums; font-size: 0.9rem; font-weight: 700; }
    .an-spot-pct { font-family: var(--mono); font-variant-numeric: tabular-nums; font-size: 0.7rem; color: var(--text-tertiary); }

    /* ── 18-Metric Descriptive Stats Grid ── */
    .an-stats-grid {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: var(--s-2);
    }
    .an-stat-tile {
        border-radius: var(--an-inner-r);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        padding: var(--s-3);
        display: grid;
        gap: 3px;
    }
    .an-stat-tile-k { font-size: 0.7rem; color: var(--text-secondary); font-weight: 500; }
    .an-stat-tile-v { font-family: var(--mono); font-variant-numeric: tabular-nums; font-size: 1rem; font-weight: 700; color: var(--text-primary); }
    .an-stat-tile-h { font-size: 0.66rem; color: var(--text-tertiary); }

    /* ── Students Table Panel ── */
    .an-toolbar {
        padding: var(--s-4);
        margin-bottom: var(--s-4);
        display: grid;
        gap: var(--s-3);
    }
    .an-toolbar-row {
        display: flex;
        align-items: center;
        gap: var(--s-2);
        flex-wrap: wrap;
    }
    .an-search-wrap {
        position: relative;
        flex: 1 1 240px;
    }
    .an-search-wrap i {
        position: absolute;
        left: 11px;
        top: 50%;
        transform: translateY(-50%);
        color: var(--text-tertiary);
        pointer-events: none;
    }
    .an-search-input {
        height: 36px;
        padding-left: 34px;
        border-radius: var(--an-ctl-r);
        font-size: 0.85rem;
    }
    .an-toolbar-meta {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-2);
        flex-wrap: wrap;
        font-size: 0.78rem;
        color: var(--text-secondary);
    }
    .an-table { margin: 0; }
    .an-table thead th {
        padding: 10px var(--s-3);
        font-size: 0.6875rem;
        letter-spacing: 0.06em;
        background: var(--bg-raised) !important;
    }
    [data-theme="dark"] .an-table thead th { background: var(--bg-soft) !important; }
    .an-table td { padding: 10px var(--s-3); vertical-align: middle; }
    .an-table th:first-child, .an-table td:first-child { padding-left: var(--s-5); }
    .an-table th:last-child, .an-table td:last-child { padding-right: var(--s-5); }
    .an-student-row { cursor: pointer; }
    .an-stu-name {
        display: flex;
        align-items: center;
        gap: 6px;
        font-size: 0.875rem;
        font-weight: 600;
        color: var(--text-primary);
        flex-wrap: wrap;
    }
    .an-stu-sub {
        font-family: var(--mono);
        font-size: 0.72rem;
        color: var(--text-tertiary);
    }
    .an-flag {
        display: inline-flex;
        align-items: center;
        gap: 3px;
        height: 18px;
        padding: 0 5px;
        border-radius: 4px;
        font-family: var(--mono);
        font-size: 0.65rem;
        font-weight: 700;
    }
    .an-flag.is-warn { background: var(--warn-soft); color: var(--warn); }
    .an-flag.is-danger { background: var(--danger-soft); color: var(--danger); }
    .an-flag.is-info { background: var(--info-soft); color: var(--info); }

    .an-score-cell { min-width: 112px; max-width: 145px; }
    .an-score-top { display: flex; justify-content: space-between; font-size: 0.78rem; margin-bottom: 4px; }
    .an-bar-track { width: 100%; height: 5px; border-radius: 9999px; background: var(--bg-soft); overflow: hidden; }
    .an-bar-fill { height: 100%; border-radius: 9999px; }
    .an-bar-fill.is-ok { background: var(--ok); }
    .an-bar-fill.is-brand { background: var(--brand-color); }
    .an-bar-fill.is-danger { background: var(--danger); }

    .an-pill {
        display: inline-flex;
        align-items: center;
        padding: 3px 9px;
        border-radius: 9999px;
        font-size: 0.72rem;
        font-weight: 600;
    }
    .an-pill.is-ok { background: var(--ok-soft); color: var(--ok); }
    .an-pill.is-warn { background: var(--warn-soft); color: var(--warn); }
    .an-pill.is-danger { background: var(--danger-soft); color: var(--danger); }
    .an-device-tag {
        display: inline-flex;
        padding: 2px 7px;
        border-radius: 4px;
        border: 1px solid var(--border-color);
        font-family: var(--mono);
        font-size: 0.7rem;
        color: var(--text-secondary);
    }

    .an-pag-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: var(--s-3) var(--s-5);
        border-top: 1px solid var(--border-color);
        background: var(--bg-raised);
        font-size: 0.78rem;
        color: var(--text-secondary);
    }
    [data-theme="dark"] .an-pag-bar { background: var(--bg-soft); }

    /* ── Modal Student Detail ── */
    .an-modal-avatar {
        width: 40px;
        height: 40px;
        border-radius: var(--an-inner-r);
        background: var(--brand-soft);
        color: var(--brand-strong);
        font-family: var(--mono);
        font-size: 0.85rem;
        font-weight: 700;
        display: inline-grid;
        place-items: center;
        flex-shrink: 0;
    }
    .an-modal-kpis {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: var(--s-2);
        margin-bottom: var(--s-4);
    }
    .an-modal-kpi {
        border-radius: var(--an-inner-r);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        padding: var(--s-3);
        text-align: center;
        display: grid;
        gap: 2px;
    }
    .an-modal-kpi-k { font-size: 0.7rem; color: var(--text-secondary); }
    .an-modal-kpi-v { font-family: var(--mono); font-variant-numeric: tabular-nums; font-size: 1.35rem; font-weight: 700; color: var(--text-primary); }
    .an-modal-kpi-v.is-sm { font-size: 1.05rem; padding-top: 4px; }
    .an-modal-kpi-s { font-size: 0.68rem; color: var(--text-tertiary); }
    .an-modal-dl {
        margin: 0;
        border: 1px solid var(--border-color);
        border-radius: var(--an-inner-r);
        overflow: hidden;
    }
    .an-modal-dl > div {
        display: flex;
        justify-content: space-between;
        gap: var(--s-3);
        padding: 9px var(--s-3);
        font-size: 0.8rem;
        border-top: 1px solid var(--border-color);
    }
    .an-modal-dl > div:first-child { border-top: none; }
    .an-modal-dl dt { font-weight: 500; color: var(--text-secondary); margin: 0; }
    .an-modal-dl dd { font-weight: 600; color: var(--text-primary); margin: 0; text-align: right; }

    /* ── Inline Toast ── */
    .an-toast {
        position: fixed;
        right: 20px;
        bottom: 20px;
        z-index: 1080;
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        padding: 10px 14px;
        border-radius: var(--an-inner-r);
        background: var(--bg-surface);
        color: var(--text-primary);
        border: 1px solid var(--border-strong);
        box-shadow: var(--card-shadow);
        font-size: 0.82rem;
        font-weight: 600;
        opacity: 0;
        transform: translateY(10px);
        pointer-events: none;
        transition: opacity 0.16s var(--ease), transform 0.16s var(--ease);
    }
    .an-toast.is-visible { opacity: 1; transform: translateY(0); }

    /* ── Responsive ── */
    @media (max-width: 1199.98px) {
        .an-kpi-strip { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .an-kpi:nth-child(4) { border-left: none; }
        .an-kpi:nth-child(n+4) { border-top: 1px solid var(--border-color); }
        .an-stats-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
    @media (max-width: 991.98px) {
        .an-controls { grid-template-columns: minmax(0, 1fr); }
        .an-group-layout, .an-charts-grid, .an-spot-grid { grid-template-columns: minmax(0, 1fr); }
        .an-pct-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        .an-grade-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
    @media (max-width: 575.98px) {
        .an-kpi-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .an-kpi { border-left: none !important; border-top: 1px solid var(--border-color); }
        .an-kpi:nth-child(1), .an-kpi:nth-child(2) { border-top: none; }
        .an-kpi:nth-child(even) { border-left: 1px solid var(--border-color) !important; }
        .an-grade-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .an-stats-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .an-modal-kpis { grid-template-columns: minmax(0, 1fr); }
        .an-controls, .an-bp-card, .an-section, .an-chart-card { padding-inline: var(--s-4); }
        .an-table th:first-child, .an-table td:first-child { padding-left: var(--s-4); }
        .an-table th:last-child, .an-table td:last-child { padding-right: var(--s-4); }
    }

    /* ── Print Stylesheet ── */
    @media print {
        .sidebar, .sidebar-overlay, .topbar, .main-footer, .no-print, .an-tabs, .an-toast {
            display: none !important;
        }
        .main-content {
            margin-left: 0 !important;
            padding: 0 !important;
            width: 100% !important;
        }
        body, .result-analytics {
            background: #ffffff !important;
            color: #131517 !important;
        }
        .an-surface, .an-sig-card, .an-stat-tile, .an-pct-pill {
            background: #ffffff !important;
            box-shadow: none !important;
            border: 1px solid #d7dade !important;
            break-inside: avoid;
        }
        .an-kpi-strip { grid-template-columns: repeat(3, minmax(0, 1fr)) !important; }
        .an-charts-grid { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; }
        .an-chart-wrap { height: 220px !important; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div id="resultAnalyticsRoot" class="result-analytics pb-5">

    <div class="page-head">
        <div>
            <div class="eyebrow">Hasil Ujian · Analitik Distribusi</div>
            <h1>Analitik Hasil Ujian</h1>
            <p class="sub"><?= esc($test->name) ?></p>
        </div>
        <div class="actions no-print">
            <button type="button" id="anBtnExportCsv" class="btn btn-accent btn-sm" hidden>
                <i class="bi bi-download me-1" aria-hidden="true"></i>Unduh CSV
            </button>
            <button type="button" id="anBtnPrint" class="btn btn-ghost btn-sm" hidden>
                <i class="bi bi-printer me-1" aria-hidden="true"></i>Cetak
            </button>
            <a href="<?= base_url('/admin/results/analysis/' . $test->id) ?>" class="btn btn-ghost btn-sm">
                <i class="bi bi-clipboard-data me-1" aria-hidden="true"></i>Analisis Butir
            </a>
            <a href="<?= base_url('/admin/results/view/' . $test->id) ?>" class="btn btn-ghost btn-sm">
                <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Daftar Nilai
            </a>
        </div>
    </div>

    <!-- Fast Skeleton while fetching compact payload -->
    <div id="anSkeleton" class="cbt-skel-stack" role="status" aria-label="Memuat analitik hasil ujian">
        <div class="cbt-skel-card">
            <div class="row g-3">
                <div class="col-6 col-md-2"><span class="cbt-skel cbt-skel-line is-sm mb-2" style="width:55%;"></span><span class="cbt-skel cbt-skel-line is-lg" style="width:70%;"></span></div>
                <div class="col-6 col-md-2"><span class="cbt-skel cbt-skel-line is-sm mb-2" style="width:50%;"></span><span class="cbt-skel cbt-skel-line is-lg" style="width:65%;"></span></div>
                <div class="col-6 col-md-2"><span class="cbt-skel cbt-skel-line is-sm mb-2" style="width:60%;"></span><span class="cbt-skel cbt-skel-line is-lg" style="width:75%;"></span></div>
                <div class="col-6 col-md-2"><span class="cbt-skel cbt-skel-line is-sm mb-2" style="width:55%;"></span><span class="cbt-skel cbt-skel-line is-lg" style="width:60%;"></span></div>
                <div class="col-6 col-md-2"><span class="cbt-skel cbt-skel-line is-sm mb-2" style="width:50%;"></span><span class="cbt-skel cbt-skel-line is-lg" style="width:70%;"></span></div>
                <div class="col-6 col-md-2"><span class="cbt-skel cbt-skel-line is-sm mb-2" style="width:55%;"></span><span class="cbt-skel cbt-skel-line is-lg" style="width:65%;"></span></div>
            </div>
        </div>
        <div class="cbt-skel-card cbt-skel-stack">
            <span class="cbt-skel cbt-skel-line is-lg" style="width:36%;"></span>
            <span class="cbt-skel cbt-skel-block" style="height:220px;"></span>
        </div>
        <span class="visually-hidden">Memuat data analitik hasil ujian…</span>
    </div>

    <div id="anErrorBox" class="alert alert-danger" hidden></div>

    <div id="anEmptyData" class="an-surface p-5 text-center" hidden>
        <i class="bi bi-bar-chart fs-1 text-secondary d-block mb-2" aria-hidden="true"></i>
        <h2 class="h6 fw-bold mb-1">Belum Ada Peserta pada Ujian Ini</h2>
        <p class="text-secondary small mb-0">Grafik distribusi dan statistik deskriptif akan muncul setelah peserta mulai atau menyelesaikan ujian.</p>
    </div>

    <!-- Main Analytics Stage -->
    <div id="anStage" hidden>
        <!-- Context + Class Filter + Interactive KKM Simulation -->
        <section class="an-surface an-controls">
            <div>
                <div id="anHeroMeta" class="an-context-meta">—</div>
                <div class="an-group-ctl no-print" hidden>
                    <label for="anGroupFilter">Filter Kelas:</label>
                    <select id="anGroupFilter" class="form-select an-select" aria-label="Filter menurut kelas"></select>
                </div>
            </div>
            <div class="an-kkm-box no-print">
                <div class="an-kkm-top">
                    <label for="anKkmInput" class="an-kkm-label">Simulasi Ambang KKM</label>
                    <span id="anKkmDisplay" class="an-kkm-val">75 / 100</span>
                </div>
                <input id="anKkmInput" type="range" min="0" max="100" step="1" value="75" class="an-kkm-slider">
                <div id="anKkmPresets" class="an-kkm-presets"></div>
                <div class="an-kkm-note">Simulasi tampilan (what-if) — tidak mengubah KKM resmi ujian di database.</div>
            </div>
        </section>

        <!-- 6-Metric Hairline Summary Strip -->
        <section class="an-surface an-kpi-strip" aria-label="Ringkasan statistik hasil ujian">
            <div class="an-kpi">
                <span class="an-kpi-label">Peserta Selesai</span>
                <div class="an-kpi-val-row">
                    <span id="anKpiTotal" class="an-kpi-val">0</span>
                </div>
                <span id="anKpiTotalMeta" class="an-kpi-sub">—</span>
            </div>
            <div class="an-kpi">
                <span class="an-kpi-label">Rata-Rata</span>
                <div class="an-kpi-val-row">
                    <span id="anKpiMean" class="an-kpi-val">—</span>
                    <span id="anKpiTrim" class="an-kpi-tag"></span>
                </div>
                <span id="anKpiMedMod" class="an-kpi-sub">—</span>
            </div>
            <div class="an-kpi">
                <span id="anKpiPassLabel" class="an-kpi-label">Tuntas (≥ 75)</span>
                <div class="an-kpi-val-row">
                    <span id="anKpiPassPct" class="an-kpi-val is-pass">—</span>
                    <span id="anKpiPassCount" class="an-kpi-sub">(0/0)</span>
                </div>
                <div class="an-progress"><div id="anKpiPassBar" class="an-progress-fill" style="width:0%"></div></div>
                <span id="anKpiPassGap" class="an-kpi-sub">—</span>
            </div>
            <div class="an-kpi">
                <span class="an-kpi-label">Kuartil (IQR)</span>
                <div class="an-kpi-val-row">
                    <span id="anKpiIqr" class="an-kpi-val">—</span>
                </div>
                <span id="anKpiQuartiles" class="an-kpi-sub">Q1 — · Q3 —</span>
            </div>
            <div class="an-kpi">
                <span class="an-kpi-label">Rentang &amp; SD</span>
                <div class="an-kpi-val-row">
                    <span id="anKpiRange" class="an-kpi-val" style="font-size:1.25rem;">—</span>
                </div>
                <span id="anKpiStd" class="an-kpi-sub">—</span>
            </div>
            <div class="an-kpi">
                <span class="an-kpi-label">Durasi &amp; Kuota</span>
                <div class="an-kpi-val-row">
                    <span id="anKpiDur" class="an-kpi-val">—</span>
                    <span id="anKpiQuota" class="an-kpi-tag"></span>
                </div>
                <span id="anKpiDurSub" class="an-kpi-sub">—</span>
            </div>
        </section>

        <!-- Visual Box-Plot & Percentile Strip -->
        <section class="an-surface an-bp-card">
            <div class="an-bp-head">
                <h2 class="an-bp-title">
                    <i class="bi bi-sliders2 text-primary" aria-hidden="true"></i>
                    <span id="anBoxplotTitle">Peta Sebaran Persentil &amp; Kuartil</span>
                </h2>
                <div class="an-bp-legend">
                    <span><i class="an-leg-iqr"></i>IQR (Q1–Q3)</span>
                    <span><i class="an-leg-med"></i>Median</span>
                    <span><i class="an-leg-mean"></i>Mean</span>
                    <span><i class="an-leg-kkm"></i>KKM</span>
                </div>
            </div>
            <div id="anBoxplotVisual"></div>
            <div id="anPercentilePills" class="an-pct-grid"></div>
        </section>

        <!-- Navigation Tabs -->
        <nav class="an-tabs no-print" role="tablist" aria-label="Tampilan analitik">
            <button type="button" class="an-tab-btn is-active" data-tab="overview" role="tab" aria-selected="true">
                <i class="bi bi-grid-1x2" aria-hidden="true"></i>
                <span>Ringkasan &amp; Grafik</span>
            </button>
            <button type="button" class="an-tab-btn" data-tab="students" role="tab" aria-selected="false">
                <i class="bi bi-table" aria-hidden="true"></i>
                <span>Daftar Peserta</span>
                <span id="anTabCountBadge" class="an-tab-count">0</span>
            </button>
        </nav>

        <!-- TAB 1: OVERVIEW & CHARTS -->
        <div id="anPanel-overview" class="an-tab-panel">
            <!-- Proctoring & Anomaly Signals -->
            <div id="anSignalsGrid" class="an-signals" aria-label="Sinyal proctoring dan anomali"></div>

            <!-- Grade Distribution Matrix -->
            <section class="an-surface an-section">
                <div class="an-sec-head">
                    <div>
                        <h3 class="an-sec-title">Komposisi Predikat Nilai (A – E)</h3>
                        <p class="an-sec-sub">Klik kartu predikat untuk langsung menyaring daftar peserta</p>
                    </div>
                    <span id="anPearsonBadge" class="an-chip">Korelasi Durasi–Nilai (r): —</span>
                </div>
                <div id="anGradeStackedBar" class="an-grade-bar"></div>
                <div id="anGradeCardsGrid" class="an-grade-grid"></div>
            </section>

            <!-- Class/Group Comparison (shown when >= 2 groups exist) -->
            <section id="anGroupComparisonSection" class="an-surface an-section" hidden>
                <div class="an-sec-head">
                    <div>
                        <h3 class="an-sec-title">Perbandingan Antar Kelas / Rombel</h3>
                        <p class="an-sec-sub">Klik batang grafik atau baris kelas untuk menyaring seluruh dashboard ke kelas tersebut</p>
                    </div>
                </div>
                <div class="an-group-layout">
                    <div class="an-chart-wrap" style="height:260px;">
                        <canvas id="anGroupChart"></canvas>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover table-sm align-middle an-table">
                            <thead>
                                <tr>
                                    <th>Kelas</th>
                                    <th class="text-end">Selesai</th>
                                    <th class="text-end">Mean</th>
                                    <th class="text-end">Med</th>
                                    <th class="text-end">Tuntas</th>
                                    <th class="text-end">Durasi</th>
                                    <th class="text-end">Strike</th>
                                </tr>
                            </thead>
                            <tbody id="anGroupTableBody"></tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- 2x2 Charts Grid -->
            <div class="an-charts-grid">
                <section class="an-surface an-chart-card">
                    <div class="an-sec-head">
                        <div>
                            <h3 class="an-sec-title">Distribusi Nilai Peserta</h3>
                            <p class="an-sec-sub">Klik batang untuk menyaring peserta pada rentang tersebut</p>
                        </div>
                    </div>
                    <div class="an-chart-wrap"><canvas id="anDistChart"></canvas></div>
                </section>

                <section class="an-surface an-chart-card">
                    <div class="an-sec-head">
                        <div>
                            <h3 class="an-sec-title">Korelasi Durasi Pengerjaan vs Nilai</h3>
                            <p class="an-sec-sub">Klik titik peserta untuk membuka profil detail</p>
                        </div>
                        <span id="anAvgDurPill" class="an-chip">Rata-rata: —</span>
                    </div>
                    <div class="an-chart-wrap"><canvas id="anScatterChart"></canvas></div>
                    <div id="anScatterDecimationNote" class="an-decimation-note" hidden></div>
                </section>

                <section class="an-surface an-chart-card">
                    <div class="an-sec-head">
                        <div>
                            <h3 class="an-sec-title">Gelombang Waktu Mulai &amp; Rata-Rata Nilai</h3>
                            <p class="an-sec-sub">Volume peserta masuk per interval 15 menit dibanding rata-rata nilai</p>
                        </div>
                        <span id="anPeakWavePill" class="an-chip">Puncak: —</span>
                    </div>
                    <div class="an-chart-wrap"><canvas id="anWaveChart"></canvas></div>
                </section>

                <section class="an-surface an-chart-card">
                    <div class="an-sec-head">
                        <div>
                            <h3 class="an-sec-title">Distribusi Durasi Pengerjaan</h3>
                            <p class="an-sec-sub">Jumlah siswa dan rata-rata nilai berdasarkan lama pengerjaan</p>
                        </div>
                        <span id="anMedDurPill" class="an-chip">Median: —</span>
                    </div>
                    <div class="an-chart-wrap"><canvas id="anDurChart"></canvas></div>
                </section>
            </div>

            <!-- Top 5 & Bottom 5 Spotlights -->
            <div class="an-spot-grid">
                <section class="an-surface an-section mb-0">
                    <div class="an-sec-head">
                        <h3 class="an-sec-title"><i class="bi bi-trophy text-warning me-2" aria-hidden="true"></i>5 Nilai Tertinggi</h3>
                        <button type="button" id="anBtnViewTop" class="btn btn-ghost btn-sm no-print">Lihat semua</button>
                    </div>
                    <div id="anTopList" class="an-spot-list"></div>
                </section>

                <section class="an-surface an-section mb-0">
                    <div class="an-sec-head">
                        <h3 class="an-sec-title"><i class="bi bi-exclamation-circle text-danger me-2" aria-hidden="true"></i>5 Nilai Terendah (Perlu Perhatian)</h3>
                        <button type="button" id="anBtnViewLow" class="btn btn-ghost btn-sm no-print">Lihat semua</button>
                    </div>
                    <div id="anLowList" class="an-spot-list"></div>
                </section>
            </div>

            <!-- 18-Metric Descriptive Statistics -->
            <section class="an-surface an-section mt-4">
                <div class="an-sec-head">
                    <div>
                        <h3 class="an-sec-title">Ringkasan Statistik Deskriptif</h3>
                        <p class="an-sec-sub">Parameter statistik lengkap dari peserta yang telah menyelesaikan ujian</p>
                    </div>
                </div>
                <div id="anStatsGrid" class="an-stats-grid"></div>
            </section>
        </div>

        <!-- TAB 2: STUDENT RESULTS TABLE -->
        <div id="anPanel-students" class="an-tab-panel" hidden>
            <div class="an-surface an-toolbar no-print">
                <div class="an-toolbar-row">
                    <div class="an-search-wrap">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <input id="anSearchInput" type="text" class="form-control an-search-input" placeholder="Cari nama, username, NIS, atau kelas...">
                    </div>
                    <select id="anStatusFilter" class="form-select an-select" aria-label="Saring status peserta">
                        <option value="all">Semua Status</option>
                        <option value="pass">Tuntas (≥ KKM)</option>
                        <option value="fail">Belum Tuntas (&lt; KKM)</option>
                        <option value="fast">Selesai Ekspres</option>
                        <option value="cheat">Pelanggaran / Strikes</option>
                        <option value="forced_timeout">Timeout / Paksa Kumpul</option>
                        <option value="outlier">Outlier Rendah (Z &lt; -2)</option>
                        <option value="unfinished">Belum Selesai / Terkunci</option>
                    </select>
                    <select id="anBracketFilter" class="form-select an-select" aria-label="Saring predikat nilai">
                        <option value="all">Semua Predikat</option>
                        <option value="90-100">A · ≥ 90%</option>
                        <option value="80-89">B · 80% – 89.9%</option>
                        <option value="70-79">C · 70% – 79.9%</option>
                        <option value="60-69">D · 60% – 69.9%</option>
                        <option value="0-59">E · &lt; 60%</option>
                    </select>
                    <select id="anSortSelect" class="form-select an-select" aria-label="Urutkan peserta">
                        <option value="score_desc">Nilai Tertinggi</option>
                        <option value="score_asc">Nilai Terendah</option>
                        <option value="name_asc">Nama (A – Z)</option>
                        <option value="name_desc">Nama (Z – A)</option>
                        <option value="time_asc">Durasi Tercepat</option>
                        <option value="time_desc">Durasi Terlama</option>
                        <option value="start_asc">Waktu Mulai (Awal)</option>
                        <option value="strikes_desc">Cheat Strikes Terbanyak</option>
                    </select>
                </div>
                <div class="an-toolbar-meta">
                    <span id="anTableSummary" class="an-num">Menampilkan 0 peserta</span>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" id="anBtnResetFilters" class="btn btn-ghost btn-sm" hidden>Reset Filter</button>
                        <label for="anPageSizeSelect" class="small text-secondary mb-0">Baris:</label>
                        <select id="anPageSizeSelect" class="form-select form-select-sm" style="width:auto;">
                            <option value="25" selected>25</option>
                            <option value="50">50</option>
                            <option value="100">100</option>
                            <option value="all">Semua</option>
                        </select>
                    </div>
                </div>
            </div>

            <section class="an-surface">
                <div class="table-responsive">
                    <table class="table table-hover align-middle an-table">
                        <thead>
                            <tr>
                                <th style="width:64px;">Rank</th>
                                <th>Peserta &amp; Kelas</th>
                                <th style="width:155px;">Nilai &amp; Skor</th>
                                <th class="text-center d-none d-sm-table-cell">Grade</th>
                                <th class="text-end d-none d-lg-table-cell">Z-Score</th>
                                <th>Durasi &amp; Pace</th>
                                <th class="d-none d-xl-table-cell">Perangkat</th>
                                <th class="text-end">Status</th>
                            </tr>
                        </thead>
                        <tbody id="anTableBody"></tbody>
                    </table>
                </div>

                <div id="anEmptyTable" class="p-5 text-center" hidden>
                    <i class="bi bi-funnel fs-2 text-secondary d-block mb-2" aria-hidden="true"></i>
                    <p class="fw-semibold mb-1">Tidak ada peserta yang cocok</p>
                    <p class="text-secondary small mb-0">Ubah kata kunci pencarian atau reset filter yang aktif.</p>
                </div>

                <div id="anPaginationBar" class="an-pag-bar no-print">
                    <span id="anPageInfo" class="an-num">Halaman 1 dari 1</span>
                    <div class="d-flex gap-2">
                        <button type="button" id="anBtnPrevPage" class="btn btn-ghost btn-sm">Sebelumnya</button>
                        <button type="button" id="anBtnNextPage" class="btn btn-ghost btn-sm">Berikutnya</button>
                    </div>
                </div>
            </section>
        </div>
    </div>

    <!-- Bootstrap 5 Modal: Student Detail -->
    <div class="modal fade no-print" id="anStudentModal" tabindex="-1" aria-labelledby="anModalName" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div class="d-flex align-items-center gap-3 min-w-0">
                        <div id="anModalAvatar" class="an-modal-avatar">--</div>
                        <div class="min-w-0">
                            <h2 id="anModalName" class="modal-title h6 fw-bold mb-0 text-truncate">—</h2>
                            <div id="anModalSub" class="an-stu-sub text-truncate">—</div>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div id="anModalBody" class="modal-body"></div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-ghost btn-sm" data-bs-dismiss="modal">Tutup</button>
                    <a id="anModalDetailLink" href="#" class="btn btn-accent btn-sm" hidden>
                        <i class="bi bi-file-text me-1" aria-hidden="true"></i>Buka Lembar Jawaban
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Inline Toast -->
    <div id="anToast" class="an-toast no-print" role="status" aria-live="polite">
        <i class="bi bi-check-circle-fill text-success" aria-hidden="true"></i>
        <span id="anToastMsg"></span>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('vendor/chartjs/chart.umd.min.js?v=' . (@filemtime(FCPATH . 'vendor/chartjs/chart.umd.min.js') ?: '1')) ?>"></script>
<script src="<?= base_url('assets/result-analytics.js?v=' . (@filemtime(FCPATH . 'assets/result-analytics.js') ?: '1')) ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.CbtResultAnalytics && typeof window.CbtResultAnalytics.mount === 'function') {
        window.CbtResultAnalytics.mount({
            rootId: 'resultAnalyticsRoot',
            dataUrl: <?= json_encode(base_url('/admin/results/analytics-data/' . (int) $test->id)) ?>,
            detailBaseUrl: <?= json_encode(base_url('/admin/results/detail')) ?>,
        });
    }
});
</script>
<?= $this->endSection() ?>
