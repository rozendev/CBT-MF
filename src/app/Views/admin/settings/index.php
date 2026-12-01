<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Pengaturan Sistem<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       PENGATURAN SISTEM (.sp) — Scoped Design Tokens
       Spacing: 4 · 8 · 12 · 16 · 24 · 32
       Concentric Radii: micro 4px · control 8px · inner 12px · surface --sp-r
       ════════════════════════════════════════════════════════════ */
    .sp {
        --s-1: 4px;  --s-2: 8px;  --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --sp-r: var(--radius-lg, 20px);
        --sp-inner-r: max(0px, calc(var(--sp-r) - var(--s-2)));
        --sp-ctl-r: 8px;
        --sp-micro-r: 4px;
        --sp-ctl-h: 38px;
        --sp-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
        --sp-shadow-float:
            0 0 0 1px var(--border-color),
            0 12px 32px -8px rgba(16, 24, 40, 0.24);
    }
    [data-theme="dark"] .sp {
        --sp-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
        --sp-shadow-float:
            0 0 0 1px var(--border-strong),
            0 16px 36px -12px rgba(0, 0, 0, 0.55),
            inset 0 1px 0 rgba(255, 255, 255, 0.05);
    }

    .sp .sp-num,
    .sp input[type="number"],
    .sp .hex,
    .sp .range-value,
    .sp .sys-tile .st-value {
        font-variant-numeric: tabular-nums;
    }

    .sp .settings-grid {
        display: grid;
        grid-template-columns: minmax(220px, 260px) minmax(0, 1fr);
        gap: var(--s-5);
        align-items: start;
    }
    .sp .settings-grid > * { min-width: 0; }

    /* ── Left rail ─────────────────────────────────────────── */
    .sp .settings-rail {
        position: sticky;
        top: calc(var(--topbar-height) + var(--s-5));
    }
    .sp .rail-card {
        background: var(--bg-surface);
        border-radius: var(--sp-r);
        box-shadow: var(--sp-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .sp .rail-card { background: var(--bg-raised); }

    .sp .rail-card .rail-head {
        padding: var(--s-4) var(--s-5);
        border-bottom: 1px solid var(--border-color);
        display: flex;
        align-items: center;
        gap: var(--s-2);
    }
    .sp .rail-card .rail-head i { color: var(--brand-color); font-size: 0.9375rem; line-height: 1; }
    .sp .rail-card .rail-head span {
        font-family: var(--mono);
        font-size: 0.6875rem;
        line-height: 1.3;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        font-weight: 600;
    }
    .sp .rail-nav {
        padding: var(--s-2);
        display: flex;
        flex-direction: column;
        gap: var(--s-1);
    }
    .sp .rail-divider {
        height: 1px;
        background: var(--border-color);
        margin: var(--s-1) var(--s-2);
    }
    .sp .rail-item {
        width: 100%;
        display: flex;
        align-items: center;
        gap: var(--s-3);
        padding: var(--s-2) var(--s-3);
        border: 0;
        background: transparent;
        border-radius: var(--sp-inner-r);
        color: var(--text-secondary);
        font-weight: 500;
        font-size: 0.875rem;
        line-height: 1.3;
        text-align: left;
        cursor: pointer;
        position: relative;
        transition: background-color 0.18s var(--ease), color 0.18s var(--ease);
    }
    .sp .rail-item::before {
        content: "";
        position: absolute;
        left: 0; top: 50%;
        transform: translateY(-50%) scaleY(0);
        width: 3px; height: 55%;
        border-radius: var(--sp-micro-r);
        background: var(--brand-color);
        transition: transform 0.22s var(--ease);
    }
    .sp .rail-item:hover { background: var(--bg-soft); color: var(--text-primary); }
    .sp .rail-item:focus-visible { outline: 2px solid var(--brand-ring); outline-offset: -2px; }
    .sp .rail-item.active { background: var(--brand-softer); color: var(--brand-strong); font-weight: 600; }
    .sp .rail-item.active::before { transform: translateY(-50%) scaleY(1); }
    .sp .rail-item .ri-icon {
        width: 34px; height: 34px;
        border-radius: var(--sp-ctl-r);
        display: grid;
        place-items: center;
        font-size: 0.9375rem;
        background: var(--bg-soft);
        color: var(--text-secondary);
        flex-shrink: 0;
        transition: background-color 0.18s var(--ease), color 0.18s var(--ease);
    }
    .sp .rail-item.active .ri-icon {
        background: var(--brand-color);
        color: #fff;
    }
    .sp .rail-item .ri-text { flex: 1; min-width: 0; line-height: 1.2; }
    .sp .rail-item .ri-text b { display: block; font-weight: 600; font-size: 0.84375rem; }
    .sp .rail-item .ri-text small {
        display: block;
        font-size: 0.6875rem;
        font-weight: 500;
        color: var(--text-tertiary);
        margin-top: 2px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .sp .rail-item.active .ri-text small { color: var(--brand-strong); opacity: 0.85; }
    .sp .rail-item .ri-dot {
        width: 8px; height: 8px;
        border-radius: 50%;
        background: transparent;
        flex-shrink: 0;
        transition: background-color 0.2s, box-shadow 0.2s;
    }
    .sp .rail-item.dirty .ri-dot {
        background: var(--warn);
        box-shadow: 0 0 8px rgba(176, 125, 31, 0.55);
    }
    .sp .rail-ext-icon {
        font-size: 0.75rem;
        color: var(--text-tertiary);
        flex-shrink: 0;
    }
    .sp .rail-foot {
        padding: var(--s-3) var(--s-4);
        border-top: 1px solid var(--border-color);
        font-size: 0.75rem;
        line-height: 1.35;
        color: var(--text-tertiary);
        display: flex;
        align-items: center;
        gap: var(--s-2);
    }
    .sp .rail-foot .dot {
        width: 7px; height: 7px;
        border-radius: 50%;
        background: var(--ok);
        flex-shrink: 0;
    }

    /* ── Stage / pane head ─────────────────────────────────── */
    .sp .pane-head { margin-bottom: var(--s-5); }
    .sp .pane-kicker {
        font-family: var(--mono);
        font-size: 0.6875rem;
        line-height: 1.3;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: var(--brand-color);
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: var(--s-2);
        margin-bottom: var(--s-2);
    }
    .sp .pane-kicker::after { content: ""; width: 24px; height: 1px; background: var(--brand-color); opacity: 0.4; }
    .sp .pane-title {
        font-size: 1.375rem;
        font-weight: 700;
        line-height: 1.2;
        letter-spacing: -0.025em;
        margin: 0;
        color: var(--text-primary);
        text-wrap: balance;
    }
    .sp .pane-desc {
        color: var(--text-secondary);
        font-size: 0.875rem;
        line-height: 1.55;
        margin: var(--s-2) 0 0;
        max-width: 65ch;
        text-wrap: pretty;
    }

    /* ── Panels & rows ─────────────────────────────────────── */
    .sp .s-panel {
        background: var(--bg-surface);
        border-radius: var(--sp-r);
        box-shadow: var(--sp-shadow);
        margin-bottom: var(--s-5);
        overflow: clip;
    }
    [data-theme="dark"] .sp .s-panel { background: var(--bg-raised); }

    .sp .s-panel-head {
        display: flex;
        align-items: flex-start;
        gap: var(--s-3);
        padding: var(--s-4) var(--s-5);
        border-bottom: 1px solid var(--border-color);
        background: var(--bg-raised);
    }
    [data-theme="dark"] .sp .s-panel-head { background: var(--bg-soft); }

    .sp .s-panel-head .ph-icon {
        width: 36px; height: 36px;
        border-radius: var(--sp-ctl-r);
        display: grid;
        place-items: center;
        background: var(--brand-softer);
        color: var(--brand-color);
        font-size: 1rem;
        flex-shrink: 0;
    }
    .sp .s-panel-head h6 {
        font-weight: 700;
        font-size: 0.9375rem;
        line-height: 1.25;
        margin: 0;
        color: var(--text-primary);
        letter-spacing: -0.01em;
    }
    .sp .s-panel-head p {
        margin: var(--s-1) 0 0;
        font-size: 0.8125rem;
        color: var(--text-secondary);
        line-height: 1.45;
        max-width: 65ch;
        text-wrap: pretty;
    }

    .sp .s-row {
        display: flex;
        align-items: center;
        gap: var(--s-5);
        padding: var(--s-4) var(--s-5);
        border-top: 1px solid var(--border-color);
        position: relative;
        transition: background-color 0.15s ease;
    }
    .sp .s-row:first-child { border-top: 0; }
    .sp .s-row:hover { background: var(--bg-raised); }
    [data-theme="dark"] .sp .s-row:hover { background: rgba(255, 255, 255, 0.02); }
    .sp .s-row.stack { flex-direction: column; align-items: stretch; gap: var(--s-3); }
    .sp .s-row.is-dirty { box-shadow: inset 3px 0 0 var(--warn); }
    .sp .s-row.is-dirty .s-label::after {
        content: "";
        display: inline-block;
        width: 6px; height: 6px;
        border-radius: 50%;
        background: var(--warn);
        margin-left: var(--s-2);
        vertical-align: middle;
    }
    .sp .s-main { flex: 1; min-width: 0; }
    .sp .s-label {
        font-weight: 600;
        font-size: 0.9rem;
        line-height: 1.35;
        color: var(--text-primary);
        display: block;
    }
    .sp .s-desc {
        font-size: 0.8125rem;
        color: var(--text-secondary);
        margin: var(--s-1) 0 0;
        line-height: 1.5;
        max-width: 65ch;
        text-wrap: pretty;
    }
    .sp .s-ctrl { flex-shrink: 0; display: flex; align-items: center; gap: var(--s-2); }
    .sp .s-grid-3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--s-3); }
    .sp .s-grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--s-4); }
    .sp .s-field label {
        display: block;
        font-family: var(--mono);
        font-size: 0.6875rem;
        line-height: 1.3;
        font-weight: 600;
        color: var(--text-tertiary);
        margin-bottom: 6px;
        text-transform: uppercase;
        letter-spacing: 0.06em;
    }
    .sp .form-control,
    .sp .form-select {
        height: var(--sp-ctl-h);
        border-radius: var(--sp-ctl-r);
        font-size: 0.875rem;
        line-height: 1.35;
    }
    .sp textarea.form-control {
        height: auto;
        padding-block: var(--s-2);
        line-height: 1.5;
    }
    .sp input[type="file"].form-control {
        height: auto;
        min-height: var(--sp-ctl-h);
        padding-block: 6px;
    }
    .sp .s-ctrl .btn {
        height: var(--sp-ctl-h);
        border-radius: var(--sp-ctl-r);
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        font-size: 0.875rem;
    }

    /* Number input with unit suffix */
    .sp .s-unit { position: relative; }
    .sp .s-unit .form-control { padding-right: 3.4rem; }
    .sp .s-unit .unit {
        position: absolute;
        right: var(--s-3); top: 50%;
        translate: 0 -50%;
        font-family: var(--mono);
        font-size: 0.72rem;
        color: var(--text-tertiary);
        pointer-events: none;
    }

    /* ── Toggle switch (pill reserved for switches) ────────── */
    .sp .toggle { position: relative; width: 48px; height: 26px; flex-shrink: 0; }
    .sp .toggle input {
        position: absolute; inset: 0;
        width: 100%; height: 100%;
        opacity: 0; margin: 0;
        cursor: pointer; z-index: 1;
    }
    .sp .toggle .track {
        position: absolute; inset: 0;
        background: var(--border-strong);
        border-radius: 9999px;
        transition: background-color 0.2s var(--ease), box-shadow 0.2s var(--ease);
    }
    [data-theme="dark"] .sp .toggle input:not(:checked) ~ .track {
        background: var(--bg-body);
        box-shadow: inset 0 0 0 1px var(--border-strong);
    }
    .sp .toggle .track::after {
        content: "";
        position: absolute;
        top: 3px; left: 3px;
        width: 20px; height: 20px;
        border-radius: 50%;
        background: #fff;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.28);
        transition: transform 0.2s var(--ease);
    }
    .sp .toggle input:checked ~ .track { background: var(--brand-color); }
    .sp .toggle input:checked ~ .track::after { transform: translateX(22px); }
    .sp .toggle input:focus-visible ~ .track { box-shadow: 0 0 0 3px var(--brand-ring); }
    .sp .toggle input:disabled ~ .track { opacity: 0.5; cursor: not-allowed; }

    /* ── Color fields ──────────────────────────────────────── */
    .sp .swatch-row { display: flex; align-items: center; gap: var(--s-2); }
    .sp .swatch-row input[type="color"] {
        width: var(--sp-ctl-h);
        height: var(--sp-ctl-h);
        border: 1px solid var(--border-color);
        border-radius: var(--sp-ctl-r);
        padding: 3px;
        background: var(--bg-surface);
        cursor: pointer;
        flex-shrink: 0;
        transition: border-color 0.2s, box-shadow 0.2s;
    }
    [data-theme="dark"] .sp .swatch-row input[type="color"] { background: var(--bg-soft); }
    .sp .swatch-row input[type="color"]:hover { border-color: var(--brand-color); }
    .sp .swatch-row input[type="color"]:focus-visible { box-shadow: 0 0 0 3px var(--brand-ring); outline: none; }
    .sp .swatch-row .hex {
        font-family: var(--mono);
        font-size: 0.8125rem;
        height: var(--sp-ctl-h);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        border-radius: var(--sp-ctl-r);
        padding: 0 var(--s-2);
        color: var(--text-secondary);
        width: 92px;
        text-align: center;
    }

    /* ── Range slider ──────────────────────────────────────── */
    .sp .range-wrap { flex: 1; }
    .sp .range-value {
        font-family: var(--mono);
        font-size: 0.78rem;
        font-weight: 600;
        color: var(--brand-strong);
        background: var(--brand-softer);
        border-radius: 9999px;
        padding: 4px 12px;
        min-width: 58px;
        text-align: center;
    }

    /* ── Upload tiles ──────────────────────────────────────── */
    .sp .upload-tile {
        border: 1px dashed var(--border-strong);
        border-radius: var(--sp-inner-r);
        padding: var(--s-4);
        text-align: center;
        background: var(--bg-raised);
        transition: border-color 0.2s var(--ease), background-color 0.2s var(--ease);
    }
    [data-theme="dark"] .sp .upload-tile { background: var(--bg-soft); }
    .sp .upload-tile:hover { border-color: var(--brand-color); background: var(--brand-softer); }
    .sp .upload-tile .ut-preview {
        height: 68px;
        display: grid;
        place-items: center;
        margin-bottom: var(--s-3);
    }
    .sp .upload-tile .ut-preview img { max-height: 68px; max-width: 100%; object-fit: contain; }
    .sp .upload-tile .ut-placeholder {
        width: 44px; height: 44px;
        border-radius: var(--sp-ctl-r);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        color: var(--text-tertiary);
        display: grid;
        place-items: center;
        font-size: 1.2rem;
    }
    .sp .upload-tile .ut-name { font-weight: 600; font-size: 0.85rem; line-height: 1.3; color: var(--text-primary); margin-bottom: var(--s-1); }
    .sp .upload-tile .ut-desc { font-size: 0.75rem; line-height: 1.4; color: var(--text-tertiary); margin-bottom: var(--s-3); }
    .sp .upload-tile .form-control { font-size: 0.75rem; min-height: 34px; padding: 5px var(--s-2); }

    /* ── Anti-cheat SVG preview & About mark ───────────────── */
    .sp .ac-logo-preview {
        padding: var(--s-2);
        border-radius: var(--sp-ctl-r);
        border: 1px solid var(--border-color);
        background: var(--bg-soft);
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    .sp .about-mark {
        width: 48px; height: 48px;
        border-radius: var(--sp-inner-r);
        background: var(--brand-softer);
        color: var(--brand-color);
        display: grid;
        place-items: center;
        font-size: 1.4rem;
        flex-shrink: 0;
    }

    /* ── System metrics ────────────────────────────────────── */
    .sp .sys-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 175px), 1fr));
        gap: var(--s-3);
        width: 100%;
    }
    .sp .sys-tile {
        background: var(--bg-raised);
        border: 1px solid var(--border-color);
        border-radius: var(--sp-inner-r);
        padding: var(--s-4);
        display: flex;
        flex-direction: column;
        gap: var(--s-2);
    }
    [data-theme="dark"] .sp .sys-tile { background: var(--bg-soft); }
    .sp .sys-tile .st-value {
        font-family: var(--mono);
        font-size: 1.125rem;
        line-height: 1.25;
        font-weight: 600;
        letter-spacing: -0.01em;
        color: var(--text-primary);
        display: flex;
        align-items: center;
        gap: var(--s-2);
        min-height: 1.5rem;
    }
    .sp .sys-tile .st-label {
        font-family: var(--mono);
        font-size: 0.6875rem;
        line-height: 1.3;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .sp .sys-tile .st-label i { font-size: 0.8125rem; color: var(--brand-color); }
    .sp .status-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; }
    .sp .status-dot.online { background: var(--ok); }
    .sp .status-dot.offline { background: var(--danger); }
    .sp .status-dot.loading { background: var(--text-tertiary); animation: sp-pulse 1s infinite; }
    @keyframes sp-pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.35; } }

    /* ── Live preview frame ────────────────────────────────── */
    .sp .preview-frame {
        border-radius: var(--sp-r);
        background: var(--bg-surface);
        box-shadow: var(--sp-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .sp .preview-frame { background: var(--bg-raised); }
    .sp .preview-frame .pf-bar {
        display: flex;
        align-items: center;
        gap: 6px;
        padding: var(--s-3) var(--s-4);
        border-bottom: 1px solid var(--border-color);
    }
    .sp .preview-frame .pf-bar .dot { width: 9px; height: 9px; border-radius: 50%; }
    .sp .preview-frame .pf-bar .dot:nth-child(1) { background: #f2695d; }
    .sp .preview-frame .pf-bar .dot:nth-child(2) { background: #f2b84b; }
    .sp .preview-frame .pf-bar .dot:nth-child(3) { background: #58bb74; }
    .sp .preview-frame .pf-bar span { margin-left: auto; font-family: var(--mono); font-size: 0.65rem; letter-spacing: 0.06em; color: var(--text-tertiary); text-transform: uppercase; }
    .sp .preview-frame .pf-body { padding: var(--s-3); }
    .sp .pf-viewport {
        border: 1px solid var(--border-color);
        border-radius: max(0px, calc(var(--sp-r) - var(--s-3)));
        overflow: clip;
    }
    .sp .pf-sim-card {
        background: #ffffff;
        padding: var(--s-3);
        box-shadow: 0 1px 3px rgba(16, 24, 40, 0.08);
    }
    .sp .pf-sim-note {
        color: var(--text-tertiary);
        font-size: 0.75rem;
        margin: var(--s-2) 0 0;
        text-align: center;
    }

    /* ── Floating save bar (surface-based, dark-mode safe, concentric 16px/8px) ── */
    .sp .savebar {
        position: fixed;
        left: 50%;
        bottom: var(--s-5);
        transform: translateX(-50%) translateY(12px);
        z-index: 1050;
        display: flex;
        align-items: center;
        gap: var(--s-4);
        padding: var(--s-2) var(--s-2) var(--s-2) var(--s-4);
        background: var(--bg-surface);
        border-radius: 16px;
        box-shadow: var(--sp-shadow-float);
        opacity: 0;
        pointer-events: none;
        transition: opacity 0.22s var(--ease), transform 0.22s var(--ease);
    }
    [data-theme="dark"] .sp .savebar { background: var(--bg-raised); }
    .sp .savebar.visible { opacity: 1; pointer-events: auto; transform: translateX(-50%) translateY(0); }
    .sp .savebar .sb-status {
        display: flex;
        align-items: center;
        gap: var(--s-2);
        font-size: 0.8125rem;
        font-weight: 600;
        color: var(--text-secondary);
        white-space: nowrap;
    }
    .sp .savebar .sb-status .dot {
        width: 8px; height: 8px;
        border-radius: 50%;
        background: var(--warn);
        animation: sp-pulse 1.2s infinite;
    }
    .sp .savebar .btn {
        height: var(--sp-ctl-h);
        border-radius: var(--sp-ctl-r);
        padding: 0 var(--s-4);
        font-weight: 600;
        font-size: 0.875rem;
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
    }

    /* ── Responsive ────────────────────────────────────────── */
    @media (max-width: 991.98px) {
        .sp .settings-grid { grid-template-columns: minmax(0, 1fr); gap: var(--s-4); }
        .sp .settings-rail { position: sticky; top: calc(var(--topbar-height) + var(--s-2)); z-index: 40; }
        .sp .rail-card { border-radius: var(--s-4); }
        .sp .rail-card .rail-head, .sp .rail-card .rail-foot, .sp .rail-divider { display: none; }
        .sp .rail-nav {
            flex-direction: row;
            overflow-x: auto;
            padding: 6px;
            gap: 6px;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: none;
        }
        .sp .rail-nav::-webkit-scrollbar { display: none; }
        .sp .rail-item {
            flex: 0 0 auto;
            width: auto;
            gap: var(--s-2);
            padding: 6px 10px 6px 6px;
            border: 1px solid var(--border-color);
            background: var(--bg-raised);
            border-radius: 10px;
        }
        [data-theme="dark"] .sp .rail-item { background: var(--bg-soft); }
        .sp .rail-item::before { display: none; }
        .sp .rail-item .ri-icon { width: 26px; height: 26px; font-size: 0.8125rem; border-radius: var(--sp-micro-r); }
        .sp .rail-item.active {
            background: var(--brand-color);
            border-color: var(--brand-color);
            color: #fff;
        }
        .sp .rail-item.active .ri-icon { background: rgba(255, 255, 255, 0.2); color: #fff; }
        .sp .rail-item .ri-text small { display: none; }
        .sp .rail-item .ri-text b { font-size: 0.8125rem; white-space: nowrap; }
        .sp .rail-item .ri-dot { display: none; }
        .sp .pane-head { margin-bottom: var(--s-4); }
        .sp .pane-title { font-size: 1.25rem; }
        .sp .s-grid-3, .sp .s-grid-2 { grid-template-columns: minmax(0, 1fr); }
        .sp .s-panel-head { padding: var(--s-4); }
        .sp .s-row { padding: var(--s-4); }
        .sp .savebar { width: calc(100% - var(--s-6)); justify-content: space-between; bottom: var(--s-4); }
        .sp .savebar .sb-status { font-size: 0.75rem; }
    }

    @media (max-width: 575.98px) {
        .sp .s-row { flex-direction: column; align-items: stretch; gap: var(--s-3); }
        .sp .s-ctrl { width: 100%; flex-wrap: wrap; }
        .sp .s-ctrl .form-control, .sp .s-ctrl .form-select { width: 100%; }
        .sp .range-wrap .form-range { width: 100%; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php
    function settingVal($grouped, $group, $key, $default = '') {
        return isset($grouped[$group][$key]) ? $grouped[$group][$key]['value'] : $default;
    }
    function settingChecked($grouped, $group, $key) {
        return isset($grouped[$group][$key]) && $grouped[$group][$key]['value'] == '1' ? 'checked' : '';
    }
?>

<div class="sp">
<form action="<?= base_url('/admin/settings/update') ?>" method="POST" enctype="multipart/form-data" id="settingsForm">
    <?= csrf_field() ?>

    <div class="settings-grid">

        <!-- ══════════ LEFT RAIL ══════════ -->
        <aside class="settings-rail">
            <div class="rail-card">
                <div class="rail-head">
                    <i class="bi bi-sliders2-vertical" aria-hidden="true"></i>
                    <span>Konfigurasi</span>
                </div>
                <nav class="rail-nav" aria-label="Bagian pengaturan">
                    <button type="button" class="rail-item active" data-bs-target="#tab-website" aria-controls="tab-website">
                        <span class="ri-icon"><i class="bi bi-globe2" aria-hidden="true"></i></span>
                        <span class="ri-text"><b>Website</b><small>Identitas &amp; zona waktu</small></span>
                        <span class="ri-dot"></span>
                    </button>
                    <button type="button" class="rail-item" data-bs-target="#tab-appearance" aria-controls="tab-appearance">
                        <span class="ri-icon"><i class="bi bi-palette2" aria-hidden="true"></i></span>
                        <span class="ri-text"><b>Logo &amp; Tampilan</b><small>Warna, font &amp; pratinjau</small></span>
                        <span class="ri-dot"></span>
                    </button>
                    <button type="button" class="rail-item" data-bs-target="#tab-exam" aria-controls="tab-exam">
                        <span class="ri-icon"><i class="bi bi-card-checklist" aria-hidden="true"></i></span>
                        <span class="ri-text"><b>Ujian</b><small>Durasi, skor &amp; pengacakan</small></span>
                        <span class="ri-dot"></span>
                    </button>
                    <button type="button" class="rail-item" data-bs-target="#tab-security" aria-controls="tab-security">
                        <span class="ri-icon"><i class="bi bi-shield-lock" aria-hidden="true"></i></span>
                        <span class="ri-text"><b>Keamanan</b><small>Anti-cheat &amp; akses</small></span>
                        <span class="ri-dot"></span>
                    </button>
                    <button type="button" class="rail-item" data-bs-target="#tab-system" aria-controls="tab-system">
                        <span class="ri-icon"><i class="bi bi-cpu" aria-hidden="true"></i></span>
                        <span class="ri-text"><b>Sistem</b><small>Status server &amp; pemeliharaan</small></span>
                        <span class="ri-dot"></span>
                    </button>
                    <?php if (session()->get('role') === 'admin'): ?>
                    <div class="rail-divider" role="separator"></div>
                    <a href="<?= base_url('/admin/settings/tmf-migration') ?>" class="rail-item text-decoration-none">
                        <span class="ri-icon"><i class="bi bi-box-arrow-in-down" aria-hidden="true"></i></span>
                        <span class="ri-text"><b>Migrasi TMF</b><small>Impor .xml, .json &amp; .sql</small></span>
                        <i class="bi bi-arrow-up-right rail-ext-icon" aria-hidden="true"></i>
                    </a>
                    <a href="<?= base_url('/admin/settings/backup') ?>" class="rail-item text-decoration-none">
                        <span class="ri-icon"><i class="bi bi-database-fill-lock" aria-hidden="true"></i></span>
                        <span class="ri-text"><b>Cadangan DB</b><small>Terkunci sandi Admin</small></span>
                        <i class="bi bi-lock-fill rail-ext-icon" aria-hidden="true"></i>
                    </a>
                    <?php endif; ?>
                </nav>
                <div class="rail-foot">
                    <span class="dot"></span>
                    <span>Perubahan tersimpan otomatis saat disimpan</span>
                </div>
            </div>
        </aside>

        <!-- ══════════ STAGE ══════════ -->
        <div class="tab-content">

            <!-- ─────────── TAB: WEBSITE ─────────── -->
            <div class="tab-pane fade show active" id="tab-website">
                <div class="pane-head">
                    <div class="pane-kicker">Website</div>
                    <h4 class="pane-title">Pengaturan Website</h4>
                    <p class="pane-desc">Identitas aplikasi dan institusi yang tampil di header, tab browser, dan footer.</p>
                </div>

                <div class="s-panel">
                    <div class="s-panel-head">
                        <div class="ph-icon"><i class="bi bi-building"></i></div>
                        <div>
                            <h6>Identitas Aplikasi</h6>
                            <p>Informasi dasar yang ditampilkan ke seluruh pengguna.</p>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="appName">Nama Aplikasi</label>
                            <p class="s-desc">Tampil di header halaman, tab browser, dan logo sidebar.</p>
                        </div>
                        <div class="s-ctrl">
                            <input type="text" class="form-control" id="appName" name="settings[app_name]" value="<?= esc(settingVal($groupedSettings, 'general', 'app_name', 'CBT-MF')) ?>"  maxlength="60">
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="appDesc">Deskripsi Aplikasi</label>
                            <p class="s-desc">Penjelasan singkat tentang sistem, muncul di footer halaman.</p>
                        </div>
                        <div class="s-ctrl">
                            <input type="text" class="form-control" id="appDesc" name="settings[app_description]" value="<?= esc(settingVal($groupedSettings, 'general', 'app_description', 'Aplikasi Ujian Berbasis Komputer (CBT)')) ?>"  maxlength="120">
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="siteAuthor">Nama Institusi / Penyelenggara</label>
                            <p class="s-desc">Nama lembaga penyelenggara untuk hak cipta di footer.</p>
                        </div>
                        <div class="s-ctrl">
                            <input type="text" class="form-control" id="siteAuthor" name="settings[site_author]" value="<?= esc(settingVal($groupedSettings, 'general', 'site_author', 'Sekolah/Lembaga')) ?>"  maxlength="80">
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="timezone">Zona Waktu</label>
                            <p class="s-desc">Zona waktu yang digunakan untuk semua timestamp di sistem.</p>
                        </div>
                        <div class="s-ctrl">
                            <select class="form-select" id="timezone" name="settings[timezone]" >
                                <option value="Asia/Jakarta" <?= settingVal($groupedSettings, 'general', 'timezone') == 'Asia/Jakarta' ? 'selected' : '' ?>>WIB (Asia/Jakarta)</option>
                                <option value="Asia/Makassar" <?= settingVal($groupedSettings, 'general', 'timezone') == 'Asia/Makassar' ? 'selected' : '' ?>>WITA (Asia/Makassar)</option>
                                <option value="Asia/Jayapura" <?= settingVal($groupedSettings, 'general', 'timezone') == 'Asia/Jayapura' ? 'selected' : '' ?>>WIT (Asia/Jayapura)</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ─────────── TAB: LOGO & TAMPILAN ─────────── -->
            <div class="tab-pane fade" id="tab-appearance">
                <div class="pane-head">
                    <div class="pane-kicker">Logo &amp; Tampilan</div>
                    <h4 class="pane-title">Tampilan Halaman Peserta</h4>
                    <p class="pane-desc">Kustomisasi visual untuk halaman login dan ujian. Perubahan berlaku real-time pada pratinjau.</p>
                </div>

                <div class="row g-4">
                    <div class="col-xl-7">
                        <div class="s-panel">
                            <div class="s-panel-head">
                                <div class="ph-icon"><i class="bi bi-image"></i></div>
                                <div>
                                    <h6>Gambar &amp; Logo</h6>
                                    <p>Aset yang dipakai di seluruh halaman publik.</p>
                                </div>
                            </div>
                            <div class="s-row">
                                <div class="s-grid-3 w-100">
                                    <div class="upload-tile">
                                        <?php $logoPath = settingVal($groupedSettings, 'logo', 'app_logo'); ?>
                                        <div class="ut-preview">
                                            <?php if ($logoPath): ?>
                                                <img src="<?= base_url($logoPath) ?>" alt="Logo utama">
                                            <?php else: ?>
                                                <div class="ut-placeholder"><i class="bi bi-image"></i></div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="ut-name">Logo Utama</div>
                                        <div class="ut-desc">Tampil di header aplikasi &amp; sidebar</div>
                                        <input type="file" class="form-control" name="app_logo" accept="image/png, image/jpeg, image/jpg, image/svg+xml">
                                    </div>
                                    <div class="upload-tile">
                                        <?php $faviconPath = settingVal($groupedSettings, 'logo', 'app_favicon'); ?>
                                        <div class="ut-preview">
                                            <?php if ($faviconPath): ?>
                                                <img src="<?= base_url($faviconPath) ?>" alt="Favicon">
                                            <?php else: ?>
                                                <div class="ut-placeholder"><i class="bi bi-star"></i></div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="ut-name">Favicon</div>
                                        <div class="ut-desc">Icon tab browser (.ico, .png, .svg)</div>
                                        <input type="file" class="form-control" name="app_favicon" accept="image/x-icon, image/png, image/jpeg, image/jpg, image/svg+xml">
                                    </div>
                                    <div class="upload-tile">
                                        <?php $bgPath = settingVal($groupedSettings, 'logo', 'login_background'); ?>
                                        <div class="ut-preview">
                                            <?php if ($bgPath): ?>
                                                <img src="<?= base_url($bgPath) ?>" alt="Background login">
                                            <?php else: ?>
                                                <div class="ut-placeholder"><i class="bi bi-card-image"></i></div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="ut-name">Background Login</div>
                                        <div class="ut-desc">Gambar latar halaman login</div>
                                        <input type="file" class="form-control" name="login_background" accept="image/png, image/jpeg, image/jpg">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="s-panel">
                            <div class="s-panel-head">
                                <div class="ph-icon"><i class="bi bi-palette"></i></div>
                                <div>
                                    <h6>Theme Customizer</h6>
                                    <p>Warna dan tipografi halaman ujian peserta.</p>
                                </div>
                            </div>
                            <?php
                                $pColor = settingVal($groupedSettings, 'logo', 'primary_color', '#0d6efd');
                                $sColor = settingVal($groupedSettings, 'logo', 'secondary_color', '#f4f6f9');
                                $tColor = settingVal($groupedSettings, 'logo', 'text_color', '#212529');
                            ?>
                            <div class="s-row">
                                <div class="s-main">
                                    <label class="s-label" for="customFont">Jenis Huruf</label>
                                    <p class="s-desc">Font yang digunakan di halaman ujian peserta.</p>
                                </div>
                                <div class="s-ctrl">
                                    <select class="form-select" id="customFont" name="settings[font_family]" >
                                        <?php $currentFont = settingVal($groupedSettings, 'logo', 'font_family', 'Inter'); ?>
                                        <option value="Inter" <?= $currentFont=='Inter'?'selected':'' ?>>Inter (Clean)</option>
                                        <option value="Outfit" <?= $currentFont=='Outfit'?'selected':'' ?>>Outfit (Modern)</option>
                                    </select>
                                </div>
                            </div>
                            <div class="s-row">
                                <div class="s-main">
                                    <label class="s-label" for="customRadius">Lengkungan Sudut</label>
                                    <p class="s-desc">Seberapa bulat sudut elemen UI di halaman peserta.</p>
                                </div>
                                <div class="s-ctrl range-wrap">
                                    <input type="range" class="form-range" id="customRadius" name="settings[border_radius]" min="0" max="24" value="<?= esc(settingVal($groupedSettings, 'logo', 'border_radius', '8')) ?>" >
                                </div>
                                <div class="s-ctrl">
                                    <span id="radiusValue" class="range-value"><?= esc(settingVal($groupedSettings, 'logo', 'border_radius', '8')) ?>px</span>
                                </div>
                            </div>
                            <div class="s-row stack">
                                <div class="s-grid-3 w-100">
                                    <div class="s-field">
                                        <label for="customPrimary">Warna Utama</label>
                                        <div class="swatch-row">
                                            <input type="color" id="customPrimary" class="form-control form-control-color" name="settings[primary_color]" value="<?= esc($pColor) ?>">
                                            <input type="text" class="hex" id="primaryHex" value="<?= esc($pColor) ?>" disabled>
                                        </div>
                                    </div>
                                    <div class="s-field">
                                        <label for="customSecondary">Warna Latar</label>
                                        <div class="swatch-row">
                                            <input type="color" id="customSecondary" class="form-control form-control-color" name="settings[secondary_color]" value="<?= esc($sColor) ?>">
                                            <input type="text" class="hex" id="secondaryHex" value="<?= esc($sColor) ?>" disabled>
                                        </div>
                                    </div>
                                    <div class="s-field">
                                        <label for="customTextColor">Warna Teks</label>
                                        <div class="swatch-row">
                                            <input type="color" id="customTextColor" class="form-control form-control-color" name="settings[text_color]" value="<?= esc($tColor) ?>">
                                            <input type="text" class="hex" id="textHex" value="<?= esc($tColor) ?>" disabled>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-5">
                        <div class="position-sticky" style="top: calc(var(--topbar-height) + 1.5rem);">
                            <div class="preview-frame">
                                <div class="pf-bar">
                                    <span class="dot"></span><span class="dot"></span><span class="dot"></span>
                                    <span>pratinjau langsung</span>
                                </div>
                                <div class="pf-body">
                                    <div id="livePreviewBox" class="pf-viewport" style="--bs-primary: <?= esc($pColor) ?>; --bs-secondary: <?= esc($sColor) ?>; --custom-font: '<?= esc($currentFont) ?>', sans-serif; --custom-radius: <?= esc(settingVal($groupedSettings, 'logo', 'border_radius', '8')) ?>px; --custom-text: <?= esc($tColor) ?>; color: var(--custom-text);">
                                        <div id="previewNavbar" class="d-flex justify-content-between align-items-center px-3 py-2 text-white" style="background: var(--bs-primary); transition: background 0.3s;">
                                            <div class="d-flex align-items-center gap-2 fw-bold" style="font-size:0.85rem; font-family: var(--custom-font);">
                                                <i class="bi bi-mortarboard-fill" aria-hidden="true"></i> <?= esc(settingVal($groupedSettings, 'general', 'app_name', 'CBT-MF')) ?>
                                            </div>
                                            <div style="font-size: 0.75rem; font-family: var(--custom-font);">
                                                <i class="bi bi-person-circle" aria-hidden="true"></i> Siswa
                                            </div>
                                        </div>
                                        <div id="previewBody" class="p-3" style="background: var(--bs-secondary); min-height: 200px; transition: background 0.3s;">
                                            <div class="pf-sim-card mb-2" style="border-radius: var(--custom-radius); transition: border-radius 0.3s;">
                                                <h6 class="fw-bold mb-1" style="font-size:0.8rem; font-family: var(--custom-font); color: var(--custom-text);">Ujian Akhir Semester</h6>
                                                <p class="small mb-2 sp-num" style="font-family: var(--custom-font); opacity: 0.7; font-size:0.7rem;">Durasi: 90 Menit</p>
                                                <button type="button" class="btn btn-sm text-white w-100 fw-bold border-0" style="background: var(--bs-primary); border-radius: var(--custom-radius); font-family: var(--custom-font); font-size:0.75rem;">Mulai Ujian</button>
                                            </div>
                                        </div>
                                    </div>
                                    <p class="pf-sim-note"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Perubahan tampil secara real-time</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ─────────── TAB: UJIAN ─────────── -->
            <div class="tab-pane fade" id="tab-exam">
                <div class="pane-head">
                    <div class="pane-kicker">Ujian</div>
                    <h4 class="pane-title">Pengaturan Ujian</h4>
                    <p class="pane-desc">Nilai default yang dipakai saat membuat ujian baru. Setiap ujian tetap bisa menimpa pengaturan ini.</p>
                </div>

                <div class="s-panel">
                    <div class="s-panel-head">
                        <div class="ph-icon"><i class="bi bi-clock-history"></i></div>
                        <div>
                            <h6>Durasi &amp; Waktu</h6>
                            <p>Kontrol waktu pengerjaan ujian.</p>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="defaultDuration">Durasi Default Ujian</label>
                            <p class="s-desc">Durasi ujian default jika tidak diatur manual saat membuat ujian baru.</p>
                        </div>
                        <div class="s-ctrl">
                            <div class="s-unit">
                                <input type="number" class="form-control text-center" id="defaultDuration" name="settings[default_duration]" value="<?= esc(settingVal($groupedSettings, 'exam', 'default_duration', '90')) ?>" min="5" max="600" style="width: 120px;">
                                <span class="unit">menit</span>
                            </div>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="autoSubmit">Auto-Submit Saat Waktu Habis</label>
                            <p class="s-desc">Otomatis kumpulkan ujian ketika timer mencapai nol. Jawaban yang sudah tersimpan akan dinilai.</p>
                        </div>
                        <div class="s-ctrl">
                            <label class="toggle">
                                <input type="checkbox" id="autoSubmit" name="settings[auto_submit]" value="1" <?= settingChecked($groupedSettings, 'exam', 'auto_submit') ?>>
                                <span class="track"></span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="s-panel">
                    <div class="s-panel-head">
                        <div class="ph-icon"><i class="bi bi-star"></i></div>
                        <div>
                            <h6>Skor &amp; Penilaian</h6>
                            <p>Aturan perhitungan nilai dan kelulusan.</p>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="passingGrade">Passing Grade (KKM) Default</label>
                            <p class="s-desc">Nilai minimum untuk dinyatakan lulus. Ujian bisa override nilai ini.</p>
                        </div>
                        <div class="s-ctrl">
                            <div class="s-unit">
                                <input type="number" class="form-control text-center" id="passingGrade" name="settings[default_passing_grade]" value="<?= esc(settingVal($groupedSettings, 'exam', 'default_passing_grade', '75')) ?>" min="0" max="100" style="width: 110px;">
                                <span class="unit">%</span>
                            </div>
                        </div>
                    </div>
                    <div class="s-row stack">
                        <div class="s-grid-3 w-100">
                            <div class="s-field">
                                <label for="scoreRight">Poin Jawaban Benar</label>
                                <input type="number" class="form-control" id="scoreRight" name="settings[default_score_right]" value="<?= esc(settingVal($groupedSettings, 'exam', 'default_score_right', '1')) ?>" min="0" max="100" step="0.5">
                            </div>
                            <div class="s-field">
                                <label for="scoreWrong">Poin Jawaban Salah</label>
                                <input type="number" class="form-control" id="scoreWrong" name="settings[default_score_wrong]" value="<?= esc(settingVal($groupedSettings, 'exam', 'default_score_wrong', '0')) ?>" min="-100" max="0" step="0.5">
                            </div>
                            <div class="s-field">
                                <label for="scoreUnanswered">Poin Tidak Dijawab</label>
                                <input type="number" class="form-control" id="scoreUnanswered" name="settings[default_score_unanswered]" value="<?= esc(settingVal($groupedSettings, 'exam', 'default_score_unanswered', '0')) ?>" min="-100" max="0" step="0.5">
                            </div>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="partialScore">Skor Parsial (Pilihan Ganda Kompleks)</label>
                            <p class="s-desc">Siswa mendapat poin sebagian untuk setiap opsi benar yang dipilih pada soal multiple-correct. Jika nonaktif, harus memilih semua jawaban benar untuk poin penuh.</p>
                        </div>
                        <div class="s-ctrl">
                            <label class="toggle">
                                <input type="checkbox" id="partialScore" name="settings[mcma_partial_score]" value="1" <?= settingChecked($groupedSettings, 'exam', 'mcma_partial_score') ?>>
                                <span class="track"></span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="s-panel">
                    <div class="s-panel-head">
                        <div class="ph-icon"><i class="bi bi-shuffle"></i></div>
                        <div>
                            <h6>Pengacakan Soal</h6>
                            <p>Mengurangi peluang kecurangan antar peserta.</p>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="randomQuestions">Acak Urutan Soal Secara Default</label>
                            <p class="s-desc">Setiap siswa mendapat urutan soal yang berbeda. Bisa di-override per ujian.</p>
                        </div>
                        <div class="s-ctrl">
                            <label class="toggle">
                                <input type="checkbox" id="randomQuestions" name="settings[default_random_questions]" value="1" <?= settingChecked($groupedSettings, 'exam', 'default_random_questions') ?>>
                                <span class="track"></span>
                            </label>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="randomAnswers">Acak Urutan Jawaban Secara Default</label>
                            <p class="s-desc">Opsi jawaban pilihan ganda diacak urutannya. Bisa di-override per ujian.</p>
                        </div>
                        <div class="s-ctrl">
                            <label class="toggle">
                                <input type="checkbox" id="randomAnswers" name="settings[default_random_answers]" value="1" <?= settingChecked($groupedSettings, 'exam', 'default_random_answers') ?>>
                                <span class="track"></span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="s-panel">
                    <div class="s-panel-head">
                        <div class="ph-icon"><i class="bi bi-eye"></i></div>
                        <div>
                            <h6>Setelah Ujian Selesai</h6>
                            <p>Informasi yang boleh dilihat peserta pasca pengumpulan.</p>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="showScore">Tampilkan Skor Setelah Selesai</label>
                            <p class="s-desc">Siswa langsung melihat skor mereka setelah mengumpulkan ujian.</p>
                        </div>
                        <div class="s-ctrl">
                            <label class="toggle">
                                <input type="checkbox" id="showScore" name="settings[show_score_after_exam]" value="1" <?= settingChecked($groupedSettings, 'exam', 'show_score_after_exam') ?>>
                                <span class="track"></span>
                            </label>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="showCorrect">Tampilkan Kunci Jawaban</label>
                            <p class="s-desc">Siswa bisa melihat jawaban yang benar saat review hasil ujian.</p>
                        </div>
                        <div class="s-ctrl">
                            <label class="toggle">
                                <input type="checkbox" id="showCorrect" name="settings[show_correct_answers]" value="1" <?= settingChecked($groupedSettings, 'exam', 'show_correct_answers') ?>>
                                <span class="track"></span>
                            </label>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="allowReview">Izinkan Review Ujian</label>
                            <p class="s-desc">Siswa bisa membuka kembali halaman review untuk melihat soal dan jawaban mereka.</p>
                        </div>
                        <div class="s-ctrl">
                            <label class="toggle">
                                <input type="checkbox" id="allowReview" name="settings[allow_review]" value="1" <?= settingChecked($groupedSettings, 'exam', 'allow_review') ?>>
                                <span class="track"></span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ─────────── TAB: KEAMANAN ─────────── -->
            <div class="tab-pane fade" id="tab-security">
                <div class="pane-head">
                    <div class="pane-kicker">Keamanan</div>
                    <h4 class="pane-title">Keamanan &amp; Anti-Cheat</h4>
                    <p class="pane-desc">Proteksi ujian dari kecurangan dan kontrol akses ke sistem.</p>
                </div>

                <div class="s-panel">
                    <div class="s-panel-head">
                        <div class="ph-icon"><i class="bi bi-shield-check"></i></div>
                        <div>
                            <h6>Proteksi Dasar</h6>
                            <p>Lapisan pertama pengamanan sesi ujian.</p>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="antiCheatToggle">Deteksi Kecurangan Sederhana</label>
                            <p class="s-desc">Kunci halaman ujian jika peserta berpindah tab/aplikasi lain atau keluar dari mode fullscreen.</p>
                        </div>
                        <div class="s-ctrl">
                            <label class="toggle">
                                <input type="checkbox" id="antiCheatToggle" name="settings[anti_cheat_enabled]" value="1" <?= settingChecked($groupedSettings, 'security', 'anti_cheat_enabled') ?>>
                                <span class="track"></span>
                            </label>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="multiLoginToggle">Cegah Multi-Login</label>
                            <p class="s-desc">Satu akun hanya bisa login di satu perangkat. Login di tempat lain akan ditolak selama sesi aktif.</p>
                        </div>
                        <div class="s-ctrl">
                            <label class="toggle">
                                <input type="checkbox" id="multiLoginToggle" name="settings[prevent_multi_login]" value="1" <?= settingChecked($groupedSettings, 'security', 'prevent_multi_login') ?>>
                                <span class="track"></span>
                            </label>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="sessionMatchIpToggle">Cocokkan Alamat IP Sesi</label>
                            <p class="s-desc">Menolak cookie sesi jika IP berubah di tengah sesi. Default nonaktif karena Cloudflare (IPv4/IPv6) dan data seluler/CGNAT sering mengubah IP klien; aktifkan hanya di LAN tertutup dengan IP statis.</p>
                        </div>
                        <div class="s-ctrl">
                            <label class="toggle">
                                <input type="checkbox" id="sessionMatchIpToggle" name="settings[session_match_ip]" value="1" <?= !empty($sessionMatchIpActive) ? 'checked' : '' ?>>
                                <span class="track"></span>
                            </label>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="allowProctorForceFinishToggle">Izinkan Proktor Paksa Kumpul Ujian</label>
                            <p class="s-desc">Default nonaktif (proktor hanya mengajukan lewat Lapor Admin). Jika aktif, proktor dapat memaksa kumpul ujian <strong>per peserta</strong> (wajib konfirmasi &amp; alasan, tanpa tombol massal). Admin tetap dapat membatalkan (Undo) bila terjadi salah klik.</p>
                        </div>
                        <div class="s-ctrl">
                            <label class="toggle">
                                <input type="checkbox" id="allowProctorForceFinishToggle" name="settings[allow_proctor_force_finish]" value="1" <?= settingVal($groupedSettings, 'security', 'allow_proctor_force_finish', '0') == '1' ? 'checked' : '' ?>>
                                <span class="track"></span>
                            </label>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="forceLogoutToggle">Paksa Logout &amp; Kunci Akun</label>
                            <p class="s-desc">Pelanggaran langsung menyebabkan logout paksa dan akun dikunci. Memerlukan reset manual oleh admin.</p>
                        </div>
                        <div class="s-ctrl">
                            <label class="toggle">
                                <input type="checkbox" id="forceLogoutToggle" name="settings[anti_cheat_force_logout]" value="1" <?= settingChecked($groupedSettings, 'security', 'anti_cheat_force_logout') ?>>
                                <span class="track"></span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="s-panel" id="acPanel">
                    <div class="s-panel-head">
                        <div class="ph-icon"><i class="bi bi-sliders2"></i></div>
                        <div>
                            <h6>Konfigurasi Anti-Cheat</h6>
                            <p>Toleransi, penalti, dan pesan yang ditampilkan saat pelanggaran.</p>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-grid-2 w-100">
                            <div class="s-field">
                                <label for="maxStrikes">Toleransi Pelanggaran</label>
                                <input type="number" class="form-control" id="maxStrikes" name="settings[max_cheat_strikes]" value="<?= esc(settingVal($groupedSettings, 'security', 'max_cheat_strikes', '2')) ?>" min="1" max="10">
                            </div>
                            <div class="s-field">
                                <label for="suspendTimer">Waktu Suspend</label>
                                <div class="s-unit">
                                    <input type="number" class="form-control" id="suspendTimer" name="settings[suspend_timer_seconds]" value="<?= esc(settingVal($groupedSettings, 'security', 'suspend_timer_seconds', '180')) ?>" min="10" max="600">
                                    <span class="unit">detik</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="s-row stack">
                        <div class="s-grid-2 w-100">
                            <div class="s-field">
                                <label for="antiCheatTitle">Judul Peringatan</label>
                                <input type="text" class="form-control" id="antiCheatTitle" name="settings[anti_cheat_title]" value="<?= esc(settingVal($groupedSettings, 'security', 'anti_cheat_title', 'Maaf ya')) ?>">
                            </div>
                            <div class="s-field">
                                <label for="antiCheatMessage">Isi Pesan</label>
                                <input type="text" class="form-control" id="antiCheatMessage" name="settings[anti_cheat_message]" value="<?= esc(settingVal($groupedSettings, 'security', 'anti_cheat_message', 'Halaman ujian sementara waktu ditutup karena kami mendeteksi adanya pelanggaran pada akun Anda. Halaman ujian akan kembali terbuka setelah hitungan mundur selesai.')) ?>">
                            </div>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label">Logo Peringatan (SVG)</label>
                            <p class="s-desc">Logo SVG yang tampil di atas pesan peringatan kecurangan.</p>
                        </div>
                        <div class="s-ctrl">
                            <?php $cheatLogoPath = settingVal($groupedSettings, 'security', 'anti_cheat_logo'); ?>
                            <?php if ($cheatLogoPath): ?>
                                <div class="ac-logo-preview">
                                    <img src="<?= base_url($cheatLogoPath) ?>" alt="Logo peringatan" style="max-height: 44px;">
                                </div>
                            <?php endif; ?>
                            <input type="file" class="form-control form-control-sm" name="anti_cheat_logo" accept="image/svg+xml" style="max-width: 240px;">
                        </div>
                    </div>
                </div>

                <div class="s-panel">
                    <div class="s-panel-head">
                        <div class="ph-icon"><i class="bi bi-people"></i></div>
                        <div>
                            <h6>Kapasitas &amp; Antrean</h6>
                            <p>Manajemen beban server saat ujian berlangsung.</p>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="maxConcurrentSlots">Maksimal Slot Ujian</label>
                            <p class="s-desc">Batas jumlah user login bersamaan.</p>
                        </div>
                        <div class="s-ctrl">
                            <div class="s-unit">
                                <input type="number" class="form-control text-center" id="maxConcurrentSlots" name="settings[max_concurrent_connections]" value="<?= esc(settingVal($groupedSettings, 'security', 'max_concurrent_connections', '1000')) ?>" min="1" max="10000" style="width: 120px;">
                                <span class="unit">user</span>
                            </div>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="loginIpMaxAttempts">Batas Percobaan Login per IP</label>
                            <p class="s-desc">Percobaan login gagal per koneksi dalam 15 menit sebelum diblokir sementara. Naikkan untuk sekolah ber-CGNAT (banyak siswa satu IP publik). Default 50.</p>
                        </div>
                        <div class="s-ctrl">
                            <div class="s-unit">
                                <input type="number" class="form-control text-center" id="loginIpMaxAttempts" name="settings[login_ip_max_attempts]" value="<?= esc(settingVal($groupedSettings, 'security', 'login_ip_max_attempts', '50')) ?>" min="5" max="10000" style="width: 120px;">
                                <span class="unit">/ 15 mnt</span>
                            </div>
                        </div>
                    </div>

                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="queueMessage">Pesan Antrean Slot</label>
                            <p class="s-desc">Pesan yang tampil pada peserta yang sedang menunggu slot kosong.</p>
                        </div>
                    </div>
                    <div class="s-row stack">
                        <input type="text" class="form-control" id="queueMessage" name="settings[queue_waiting_message]" value="<?= esc(settingVal($groupedSettings, 'security', 'queue_waiting_message', 'Server sedang penuh. Anda berada dalam antrean. Mohon tunggu tanpa menutup halaman ini.')) ?>">
                    </div>
                </div>

                <div class="s-panel">
                    <div class="s-panel-head">
                        <div class="ph-icon"><i class="bi bi-tools"></i></div>
                        <div>
                            <h6>Akses Sistem</h6>
                            <p>Kunci akses teknis dan mode pemeliharaan.</p>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <span class="s-label">Kunci Akses Web Installer</span>
                            <p class="s-desc">Dikunci otomatis melalui CLI <code>./scripts/cbt.sh</code> demi keamanan berkas <code>.env</code> read-only di container.</p>
                        </div>
                        <div class="s-ctrl">
                            <?php
                                $envGate = \App\Libraries\EnvironmentGate::resolve();
                                $installerLocked = ($envGate['state'] === \App\Libraries\EnvironmentGate::STATE_LOCKED_READY);
                            ?>
                            <span class="chip <?= $installerLocked ? 'ok' : 'warn' ?>">
                                <span class="dot"></span>
                                <?= $installerLocked ? 'Terkunci (Aktif)' : 'Belum Terkunci' ?>
                            </span>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="maintenanceToggle">Aktifkan Mode Maintenance</label>
                            <p class="s-desc">Semua siswa dialihkan ke halaman maintenance. Admin tetap bisa login normal.</p>
                        </div>
                        <div class="s-ctrl">
                            <label class="toggle">
                                <input type="checkbox" id="maintenanceToggle" name="settings[maintenance_mode]" value="1" <?= settingChecked($groupedSettings, 'security', 'maintenance_mode') ?>>
                                <span class="track"></span>
                            </label>
                        </div>
                    </div>
                    <div class="s-row stack" id="maintenanceMsgRow" style="display: none;">
                        <label class="s-label" for="maintenanceMessage">Pesan Maintenance</label>
                        <textarea class="form-control" id="maintenanceMessage" name="settings[maintenance_message]" rows="2" placeholder="Sistem sedang dalam pemeliharaan. Silakan coba lagi nanti."><?= esc(settingVal($groupedSettings, 'security', 'maintenance_message', 'Sistem sedang dalam pemeliharaan. Silakan coba lagi beberapa saat lagi.')) ?></textarea>
                    </div>
                </div>
            </div>

            <!-- ─────────── TAB: SISTEM ─────────── -->
            <div class="tab-pane fade" id="tab-system">
                <div class="pane-head">
                    <div class="pane-kicker">Sistem</div>
                    <h4 class="pane-title">Sistem &amp; Maintenance</h4>
                    <p class="pane-desc">Informasi server, status layanan, dan alat pemeliharaan.</p>
                </div>

                <div class="s-panel">
                    <div class="s-panel-head">
                        <div class="ph-icon"><i class="bi bi-broadcast"></i></div>
                        <div>
                            <h6>Real-Time</h6>
                            <p>Kanal WebSocket untuk halaman ujian, EXAMBRO, dan dashboard pengawas.</p>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label" for="websocket_url">URL WebSocket</label>
                            <p class="s-desc">
                                <strong>Kosongkan</strong> agar diturunkan otomatis dari alamat aplikasi.
                                Isi hanya kalau server WebSocket berada di host atau path yang berbeda.
                                Nilai yang dipakai saat ini:
                                <code><?= esc(\App\Libraries\WebSocketUrl::resolve()) ?></code>
                            </p>
                        </div>
                        <div class="s-ctrl">
                            <input type="text" class="form-control" id="websocket_url" name="settings[websocket_url]"
                                   value="<?= esc(settingVal($groupedSettings, 'system', 'websocket_url', '')) ?>"
                                   placeholder="<?= esc(\App\Libraries\WebSocketUrl::derive((string) base_url())) ?>"
                                   maxlength="255">
                        </div>
                    </div>
                </div>

                <div class="s-panel">
                    <div class="s-panel-head">
                        <div class="ph-icon"><i class="bi bi-speedometer2"></i></div>
                        <div>
                            <h6>Status Layanan</h6>
                            <p>Kesehatan komponen yang menopang aplikasi.</p>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="sys-grid w-100">
                            <div class="sys-tile">
                                <div class="st-value" id="infoPhp"><span class="status-dot loading"></span>...</div>
                                <div class="st-label"><i class="bi bi-braces"></i> PHP Version</div>
                            </div>
                            <div class="sys-tile">
                                <div class="st-value" id="infoCi"><span class="status-dot loading"></span>...</div>
                                <div class="st-label"><i class="bi bi-stack"></i> CodeIgniter</div>
                            </div>
                            <div class="sys-tile">
                                <div class="st-value" id="infoDb"><span class="status-dot loading"></span>...</div>
                                <div class="st-label"><i class="bi bi-database"></i> Database</div>
                            </div>
                            <div class="sys-tile">
                                <div class="st-value" id="infoRedis"><span class="status-dot loading"></span>...</div>
                                <div class="st-label"><i class="bi bi-lightning-charge"></i> Redis</div>
                            </div>
                            <div class="sys-tile">
                                <div class="st-value" id="infoSessions"><span class="status-dot loading"></span>...</div>
                                <div class="st-label"><i class="bi bi-people"></i> Sesi Aktif</div>
                            </div>
                            <div class="sys-tile">
                                <div class="st-value" id="infoDisk"><span class="status-dot loading"></span>...</div>
                                <div class="st-label"><i class="bi bi-hdd"></i> Disk Usage</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="s-panel">
                    <div class="s-panel-head">
                        <div class="ph-icon"><i class="bi bi-wrench-adjustable"></i></div>
                        <div>
                            <h6>Aksi Sistem</h6>
                            <p>Operasi pemeliharaan yang memengaruhi seluruh aplikasi.</p>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="s-main">
                            <label class="s-label">Bersihkan Cache</label>
                            <p class="s-desc">Hapus semua cache CI dan Redis. Berguna setelah update atau perubahan konfigurasi.</p>
                        </div>
                        <div class="s-ctrl">
                            <button type="button" class="btn btn-ghost fw-semibold" id="btnClearCache">
                                <i class="bi bi-trash3 me-1"></i> Bersihkan
                            </button>
                        </div>
                    </div>
                    <div class="s-row" style="border-top: 1px dashed var(--border-color);">
                        <div class="s-main">
                            <label class="s-label" style="color: var(--danger);">Reset ke Pengaturan Default</label>
                            <p class="s-desc">Kembalikan semua pengaturan ke nilai awal instalasi. Tindakan ini tidak bisa dibatalkan.</p>
                        </div>
                        <div class="s-ctrl">
                            <button type="button" class="btn btn-outline-danger fw-semibold" id="btnResetSettings">
                                <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Semua
                            </button>
                        </div>
                    </div>
                </div>

                <div class="s-panel">
                    <div class="s-panel-head">
                        <div class="ph-icon"><i class="bi bi-hexagon"></i></div>
                        <div>
                            <h6>Tentang Aplikasi</h6>
                            <p>Informasi rilis dan lingkungan berjalan.</p>
                        </div>
                    </div>
                    <div class="s-row">
                        <div class="d-flex align-items-center gap-3 w-100">
                            <div class="about-mark">
                                <i class="bi bi-hexagon-fill" aria-hidden="true"></i>
                            </div>
                            <div class="s-main">
                                <h6 class="fw-bold mb-1" style="font-size: 0.95rem;"><?= esc(settingVal($groupedSettings, 'general', 'app_name', 'CBT-MF')) ?></h6>
                                <p class="s-desc mb-1 sp-num">Versi <?= esc(settingVal($groupedSettings, 'general', 'app_version', '2.0.0')) ?> &middot; PHP <?= PHP_VERSION ?> &middot; CodeIgniter <?= \CodeIgniter\CodeIgniter::CI_VERSION ?></p>
                                <p class="s-desc mb-0">Aplikasi ujian berbasis komputer dengan fitur bank soal, anti-cheat, dan scoring otomatis.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ══════════ FLOATING SAVE BAR ══════════ -->
    <div class="savebar" id="saveBar" role="status" aria-live="polite">
        <span class="sb-status"><span class="dot"></span><span id="saveStatusText">Ada perubahan yang belum disimpan</span></span>
        <button type="submit" class="btn btn-accent" id="btnSave">
            <i class="bi bi-check2" aria-hidden="true"></i> Simpan Perubahan
        </button>
    </div>
</form>
</div>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function() {
    const formEl = document.getElementById('settingsForm');
    const saveBar = document.getElementById('saveBar');
    const btnSave = document.getElementById('btnSave');

    // ── Rail tab switching ──
    // Rail is a custom component (not Bootstrap .nav), so tabs are handled
    // manually instead of relying on data-bs-toggle="pill".
    const railButtons = document.querySelectorAll('.rail-item[data-bs-target]');
    railButtons.forEach(function(btn) {
        btn.addEventListener('click', function() {
            const pane = document.querySelector(this.dataset.bsTarget);
            if (!pane) return;
            document.querySelectorAll('.rail-item').forEach(function(b) {
                b.classList.toggle('active', b === btn);
            });
            document.querySelectorAll('.tab-pane').forEach(function(p) {
                p.classList.toggle('active', p === pane);
                p.classList.toggle('show', p === pane);
            });
            btn.dispatchEvent(new Event('shown.bs.tab'));
        });
    });

    // ── Dirty tracking: row highlight + rail dot + save bar ──
    let dirty = false;
    function markDirty(target) {
        if (!target) return;
        if (!dirty) {
            dirty = true;
            saveBar.classList.add('visible');
        }
        const row = target.closest('.s-row');
        if (row) row.classList.add('is-dirty');
        const pane = target.closest('.tab-pane');
        if (pane) {
            const railItem = document.querySelector('.rail-item[data-bs-target="#' + pane.id + '"]');
            if (railItem) railItem.classList.add('dirty');
        }
    }
    formEl.addEventListener('input', function(e) {
        if (e.target.matches('input, select, textarea')) markDirty(e.target);
    });
    formEl.addEventListener('change', function(e) {
        if (e.target.matches('input[type="checkbox"], input[type="file"]')) markDirty(e.target);
    });

    // ── Save button feedback ──
    formEl.addEventListener('submit', function() {
        btnSave.disabled = true;
        btnSave.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Menyimpan...';
    });

    // ── Conditional blocks ──
    const acToggle = document.getElementById('antiCheatToggle');
    const acPanel = document.getElementById('acPanel');
    if (acToggle && acPanel) {
        const syncAC = () => acPanel.classList.toggle('d-none', !acToggle.checked);
        acToggle.addEventListener('change', syncAC);
        syncAC();
    }
    const mntToggle = document.getElementById('maintenanceToggle');
    const mntRow = document.getElementById('maintenanceMsgRow');
    if (mntToggle && mntRow) {
        const syncMnt = () => mntRow.style.display = mntToggle.checked ? '' : 'none';
        mntToggle.addEventListener('change', syncMnt);
        syncMnt();
    }

    // ── Color Picker Sync ──
    document.querySelectorAll('input[type="color"]').forEach(function(picker) {
        picker.addEventListener('input', function() {
            const hexInput = this.parentElement.querySelector('input[type="text"]');
            if (hexInput) hexInput.value = this.value;
            updatePreview();
        });
    });

    // ── Radius Slider ──
    const radiusInput = document.getElementById('customRadius');
    const radiusValue = document.getElementById('radiusValue');
    if (radiusInput && radiusValue) {
        radiusInput.addEventListener('input', function() {
            radiusValue.textContent = this.value + 'px';
            updatePreview();
        });
    }

    // ── Font Selector ──
    const fontSelect = document.getElementById('customFont');
    if (fontSelect) fontSelect.addEventListener('change', updatePreview);

    // ── Live Preview ──
    const previewBox = document.getElementById('livePreviewBox');
    function updatePreview() {
        if (!previewBox) return;
        const font = fontSelect ? fontSelect.value : 'Inter';
        previewBox.style.setProperty('--custom-font', font + ', sans-serif');
        const radius = radiusInput ? radiusInput.value + 'px' : '8px';
        previewBox.style.setProperty('--custom-radius', radius);
        const primary = document.getElementById('customPrimary');
        const secondary = document.getElementById('customSecondary');
        const textColor = document.getElementById('customTextColor');
        if (primary) previewBox.style.setProperty('--bs-primary', primary.value);
        if (secondary) previewBox.style.setProperty('--bs-secondary', secondary.value);
        if (textColor) previewBox.style.setProperty('--custom-text', textColor.value);
    }

    // ── System Info (AJAX) ──
    let sysLoaded = false;
    document.querySelector('[data-bs-target="#tab-system"]')?.addEventListener('shown.bs.tab', function() {
        if (sysLoaded) return;
        sysLoaded = true;
        fetch('<?= base_url('/admin/settings/system-info') ?>', {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(r => r.json())
        .then(data => {
            document.getElementById('infoPhp').innerHTML = '<span class="status-dot online"></span>' + data.php_version;
            document.getElementById('infoCi').innerHTML = '<span class="status-dot online"></span>' + data.ci_version;
            document.getElementById('infoDb').innerHTML = '<span class="status-dot ' + (data.db_connected ? 'online' : 'offline') + '"></span>' + (data.db_connected ? 'Connected' : 'Error');
            document.getElementById('infoRedis').innerHTML = '<span class="status-dot ' + (data.redis_connected ? 'online' : 'offline') + '"></span>' + (data.redis_connected ? 'Connected' : 'Offline');
            document.getElementById('infoSessions').innerHTML = '<span class="status-dot online"></span>' + data.active_sessions;
            document.getElementById('infoDisk').innerHTML = '<span class="status-dot online"></span>' + data.disk_usage;
        })
        .catch(() => {
            document.querySelectorAll('.sys-grid .st-value').forEach(el => {
                el.innerHTML = '<span class="status-dot offline"></span>Error';
            });
        });
    });

    // ── Clear Cache ──
    document.getElementById('btnClearCache')?.addEventListener('click', function() {
        Swal.fire({
            title: 'Bersihkan Cache?',
            text: 'Semua cache CI dan Redis akan dihapus.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Ya, bersihkan',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#0e8a6b'
        }).then(result => {
            if (result.isConfirmed) {
                const btn = this;
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Membersihkan...';
                fetch('<?= base_url('/admin/settings/clear-cache') ?>', {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': document.querySelector('input[name="<?= csrf_token() ?>"]').value
                    }
                })
                .then(r => r.json())
                .then(data => {
                    Swal.fire({
                        icon: data.status === 'success' ? 'success' : 'error',
                        title: data.status === 'success' ? 'Berhasil' : 'Gagal',
                        text: data.message,
                        confirmButtonColor: '#0e8a6b'
                    });
                })
                .finally(() => {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="bi bi-trash3 me-1"></i> Bersihkan';
                });
            }
        });
    });

    // ── Reset Settings ──
    document.getElementById('btnResetSettings')?.addEventListener('click', function() {
        Swal.fire({
            title: 'Reset Semua Pengaturan?',
            html: 'Semua pengaturan akan dikembalikan ke nilai default.<br><strong class="text-danger">Tindakan ini tidak bisa dibatalkan.</strong>',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, reset semua',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#d64550'
        }).then(result => {
            if (result.isConfirmed) {
                const btn = this;
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Mereset...';
                fetch('<?= base_url('/admin/settings/reset') ?>', {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': document.querySelector('input[name="<?= csrf_token() ?>"]').value
                    }
                })
                .then(r => r.json())
                .then(data => {
                    Swal.fire({
                        icon: data.status === 'success' ? 'success' : 'error',
                        title: data.status === 'success' ? 'Berhasil' : 'Gagal',
                        text: data.message,
                        confirmButtonColor: '#0e8a6b'
                    }).then(() => {
                        if (data.status === 'success') window.location.reload();
                    });
                })
                .finally(() => {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="bi bi-arrow-counterclockwise me-1"></i> Reset Semua';
                });
            }
        });
    });

    updatePreview();
})();
</script>
<?= $this->endSection() ?>
