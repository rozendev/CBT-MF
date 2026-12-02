<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Pengaturan Sistem<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<?php if (($activeSection ?? '') === 'appearance'): ?>
<link href="<?= base_url('assets/css/inter.css?v=2') ?>" rel="stylesheet">
<?php endif; ?>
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
        background: var(--bg-surface);
        border: 1px solid var(--border-color);
        border-radius: var(--sp-ctl-r);
        padding: 0 var(--s-2);
        color: var(--text-primary);
        width: 96px;
        text-align: center;
        text-transform: lowercase;
        transition: border-color 0.15s var(--ease), box-shadow 0.15s var(--ease);
    }
    [data-theme="dark"] .sp .swatch-row .hex { background: var(--bg-body); }
    .sp .swatch-row .hex:focus { border-color: var(--brand-color); box-shadow: 0 0 0 3px var(--brand-ring); outline: none; }
    .sp .swatch-row .hex.is-invalid { border-color: var(--danger); }

    /* ── Theme presets & WCAG contrast badges ──────────────── */
    .sp .preset-grid {
        display: flex;
        flex-wrap: wrap;
        gap: var(--s-2);
        width: 100%;
    }
    .sp .preset-chip {
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        height: 34px;
        padding: 0 12px 0 8px;
        border: 1px solid var(--border-color);
        border-radius: 9999px;
        background: var(--bg-raised);
        color: var(--text-primary);
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
        transition: border-color 0.15s var(--ease), background-color 0.15s var(--ease), box-shadow 0.15s var(--ease);
    }
    [data-theme="dark"] .sp .preset-chip { background: var(--bg-soft); }
    .sp .preset-chip:hover { border-color: var(--brand-color); }
    .sp .preset-chip.is-active {
        border-color: var(--brand-color);
        background: var(--brand-softer);
        color: var(--brand-strong);
        box-shadow: 0 0 0 2px var(--brand-ring);
    }
    .sp .preset-swatches {
        display: inline-flex;
        align-items: center;
    }
    .sp .preset-swatches span {
        width: 14px;
        height: 14px;
        border-radius: 50%;
        border: 1.5px solid var(--bg-surface);
    }
    .sp .preset-swatches span + span { margin-left: -4px; }
    .sp .wcag-bar {
        display: flex;
        flex-wrap: wrap;
        gap: var(--s-2);
        width: 100%;
        padding-top: var(--s-1);
    }
    .sp .wcag-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 10px;
        border-radius: 9999px;
        font-size: 0.74rem;
        font-weight: 500;
        border: 1px solid transparent;
    }
    .sp .wcag-pill.is-pass {
        background: var(--ok-soft, rgba(22, 163, 74, 0.12));
        border-color: rgba(22, 163, 74, 0.25);
        color: var(--ok, #15803d);
    }
    .sp .wcag-pill.is-warn {
        background: rgba(245, 158, 11, 0.14);
        border-color: rgba(217, 119, 6, 0.35);
        color: #b45309;
    }
    [data-theme="dark"] .sp .wcag-pill.is-warn { color: #fbbf24; }
    .sp .ut-meta {
        font-family: var(--mono);
        font-size: 0.7rem;
        line-height: 1.35;
        color: var(--text-tertiary);
        margin-top: 6px;
        min-height: 1em;
    }
    .sp .ut-meta.is-err { color: var(--danger); font-weight: 600; }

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
    .sp .pf-tabs {
        margin-left: auto;
        display: inline-flex;
        padding: 2px;
        gap: 2px;
        border-radius: 7px;
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
    }
    [data-theme="dark"] .sp .pf-tabs { background: var(--bg-body); }
    .sp .pf-tab {
        border: 0;
        background: transparent;
        color: var(--text-secondary);
        font-size: 0.72rem;
        font-weight: 600;
        padding: 3px 10px;
        border-radius: 5px;
        cursor: pointer;
        transition: background-color 0.15s var(--ease), color 0.15s var(--ease);
    }
    .sp .pf-tab.is-active {
        background: var(--bg-surface);
        color: var(--text-primary);
        box-shadow: 0 1px 2px rgba(16, 24, 40, 0.08);
    }
    [data-theme="dark"] .sp .pf-tab.is-active { background: var(--bg-raised); }
    .sp .pf-brand-logo {
        width: 20px;
        height: 20px;
        object-fit: contain;
        border-radius: 4px;
        background: rgba(255, 255, 255, 0.92);
        padding: 1px;
        flex-shrink: 0;
    }
    .sp .pf-sim-opt {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 5px 8px;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
    }
    .sp .pf-sim-opt.is-picked {
        background: rgba(14, 138, 107, 0.06);
        font-weight: 600;
    }
    .sp .pf-opt-key {
        width: 18px;
        height: 18px;
        border-radius: 50%;
        background: #e2e8f0;
        color: #475569;
        font-size: 0.65rem;
        font-weight: 700;
        display: inline-grid;
        place-items: center;
        flex-shrink: 0;
    }
    .sp .pf-login-stage {
        min-height: 262px;
        padding: var(--s-4);
        display: grid;
        place-items: center;
        background-color: var(--bs-secondary);
        background-size: cover;
        background-position: center;
        transition: background-color 0.25s;
    }
    .sp .pf-login-card {
        width: 100%;
        max-width: 220px;
        background: rgba(255, 255, 255, 0.96);
        padding: var(--s-3);
        box-shadow: 0 10px 28px -10px rgba(15, 23, 42, 0.35);
    }
    .sp .pf-login-logo {
        max-height: 36px;
        max-width: 120px;
        object-fit: contain;
        margin-inline: auto;
        display: block;
    }
    .sp .pf-login-icon {
        width: 34px;
        height: 34px;
        margin-inline: auto;
        color: #fff;
        display: grid;
        place-items: center;
        font-size: 1rem;
    }
    .sp .pf-fake-input {
        border: 1px solid #d7dade;
        background: #f8fafc;
        color: #94a3b8;
        font-size: 0.7rem;
        padding: 5px 8px;
    }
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
        .sp .savebar {
            left: 12px;
            right: 12px;
            width: auto;
            max-width: calc(100vw - 24px);
            bottom: calc(12px + env(safe-area-inset-bottom, 0px));
            transform: translateY(12px);
            justify-content: space-between;
            gap: 10px;
            padding: 10px 12px;
        }
        .sp .savebar.visible { transform: translateY(0); }
        .sp .savebar .sb-status {
            font-size: 0.78rem;
            white-space: normal;
            min-width: 0;
            flex: 1 1 auto;
            line-height: 1.3;
        }
        .sp .savebar .btn {
            flex: 0 0 auto;
            white-space: nowrap;
            height: auto;
            min-height: 40px;
            padding: 8px 14px;
        }
        .sp { padding-bottom: 88px; }
    }

    @media (max-width: 575.98px) {
        .sp .s-row { flex-direction: column; align-items: stretch; gap: var(--s-3); }
        .sp .s-ctrl { width: 100%; flex-wrap: wrap; }
        .sp .s-ctrl .form-control, .sp .s-ctrl .form-select { width: 100%; }
        .sp .range-wrap .form-range { width: 100%; }
    }
    @media (max-width: 420px) {
        .sp .savebar {
            flex-direction: column;
            align-items: stretch;
            gap: 8px;
        }
        .sp .savebar .btn {
            width: 100%;
            justify-content: center;
        }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php
    if (!function_exists('settingVal')) {
        function settingVal($grouped, $group, $key, $default = '') {
            return isset($grouped[$group][$key]) ? $grouped[$group][$key]['value'] : $default;
        }
    }
    if (!function_exists('settingChecked')) {
        function settingChecked($grouped, $group, $key) {
            return isset($grouped[$group][$key]) && $grouped[$group][$key]['value'] == '1' ? 'checked' : '';
        }
    }

    $activeSection = $activeSection ?? 'website';
    $navItems = [
        'website'    => ['label' => 'Website',          'sub' => 'Identitas & zona waktu',      'icon' => 'bi-globe2'],
        'appearance' => ['label' => 'Logo & Tampilan',  'sub' => 'Warna, font & pratinjau',     'icon' => 'bi-palette2'],
        'exam'       => ['label' => 'Ujian',            'sub' => 'Durasi, skor & pengacakan',   'icon' => 'bi-card-checklist'],
        'security'   => ['label' => 'Keamanan',         'sub' => 'Anti-cheat & akses',          'icon' => 'bi-shield-lock'],
        'system'     => ['label' => 'Sistem',           'sub' => 'Status server & pemeliharaan','icon' => 'bi-cpu'],
    ];
?>

<div class="sp">
<form action="<?= base_url('/admin/settings/' . esc($activeSection, 'url')) ?>" method="POST" enctype="multipart/form-data" id="settingsForm">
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
                    <?php foreach ($navItems as $slug => $item): $isActive = ($activeSection === $slug); ?>
                    <a href="<?= base_url('/admin/settings/' . $slug) ?>"
                       class="rail-item text-decoration-none <?= $isActive ? 'active' : '' ?>"
                       <?= $isActive ? 'aria-current="page"' : '' ?>
                       data-section-link="<?= esc($slug) ?>">
                        <span class="ri-icon"><i class="bi <?= esc($item['icon']) ?>" aria-hidden="true"></i></span>
                        <span class="ri-text"><b><?= esc($item['label']) ?></b><small><?= esc($item['sub']) ?></small></span>
                        <span class="ri-dot"></span>
                    </a>
                    <?php endforeach; ?>
                    <?php if (session()->get('role') === 'admin'): ?>
                    <div class="rail-divider" role="separator"></div>
                    <a href="<?= base_url('/admin/settings/tmf-migration') ?>" class="rail-item text-decoration-none" data-section-link="tmf-migration">
                        <span class="ri-icon"><i class="bi bi-box-arrow-in-down" aria-hidden="true"></i></span>
                        <span class="ri-text"><b>Migrasi TMF</b><small>Impor .xml, .json &amp; .sql</small></span>
                        <i class="bi bi-arrow-up-right rail-ext-icon" aria-hidden="true"></i>
                    </a>
                    <a href="<?= base_url('/admin/settings/backup') ?>" class="rail-item text-decoration-none" data-section-link="backup">
                        <span class="ri-icon"><i class="bi bi-database-fill-lock" aria-hidden="true"></i></span>
                        <span class="ri-text"><b>Cadangan DB</b><small>Terkunci sandi Admin</small></span>
                        <i class="bi bi-lock-fill rail-ext-icon" aria-hidden="true"></i>
                    </a>
                    <?php endif; ?>
                </nav>
                <div class="rail-foot">
                    <span class="dot"></span>
                    <span>Perubahan disimpan per kategori</span>
                </div>
            </div>
        </aside>

        <!-- ══════════ STAGE ══════════ -->
        <div class="settings-stage">
            <?= view('admin/settings/sections/' . $activeSection, [
                'groupedSettings'      => $groupedSettings,
                'sessionMatchIpActive' => $sessionMatchIpActive ?? false,
                'runtimeTimezone'      => $runtimeTimezone ?? null,
            ]) ?>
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
    const activeSection = <?= json_encode($activeSection) ?>;
    const formEl  = document.getElementById('settingsForm');
    const saveBar = document.getElementById('saveBar');
    const btnSave = document.getElementById('btnSave');

    // ── Dirty tracking: row highlight + active rail dot + save bar + beforeunload guard ──
    let dirty = false;
    let isSubmitting = false;

    function markDirty(target) {
        if (!dirty) {
            dirty = true;
            if (saveBar) saveBar.classList.add('visible');
            const activeRail = document.querySelector('.rail-item.active');
            if (activeRail) activeRail.classList.add('dirty');
        }
        if (target) {
            const row = target.closest('.s-row');
            if (row) row.classList.add('is-dirty');
        }
    }

    if (formEl) {
        formEl.addEventListener('input', function(e) {
            if (e.target.matches('input, select, textarea')) markDirty(e.target);
        });
        formEl.addEventListener('change', function(e) {
            if (e.target.matches('input[type="checkbox"], input[type="file"], select')) markDirty(e.target);
        });
        formEl.addEventListener('submit', function() {
            isSubmitting = true;
            if (btnSave) {
                btnSave.disabled = true;
                btnSave.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Menyimpan...';
            }
        });
    }

    // Intercept klik tautan internal (rail Pengaturan & navigasi sidebar) dengan SweetAlert2
    // agar konsisten dengan dialog konfirmasi lain; `beforeunload` tetap dipertahankan sebagai
    // pengaman terakhir untuk tutup tab / reload browser (karena browser melarang modal kustom di beforeunload).
    document.addEventListener('click', function(e) {
        if (!dirty || isSubmitting) return;
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;

        const link = e.target.closest('a[href]');
        if (!link) return;

        const rawHref = (link.getAttribute('href') || '').trim();
        if (!rawHref || rawHref.startsWith('#') || rawHref.toLowerCase().startsWith('javascript:')) return;
        if (link.hasAttribute('download')) return;
        const targetAttr = (link.getAttribute('target') || '').trim().toLowerCase();
        if (targetAttr && targetAttr !== '_self') return;

        const targetUrl = link.href;
        if (!targetUrl || targetUrl === window.location.href) return;

        e.preventDefault();

        if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
            Swal.fire({
                title: 'Perubahan Belum Disimpan',
                text: 'Anda memiliki perubahan pengaturan yang belum disimpan. Jika berpindah halaman sekarang, perubahan tersebut akan hilang.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, Tinggalkan',
                cancelButtonText: 'Tetap di Halaman',
                confirmButtonColor: '#d64550',
                reverseButtons: true
            }).then(function(result) {
                if (result.isConfirmed) {
                    isSubmitting = true;
                    window.location.href = targetUrl;
                }
            });
        } else if (window.confirm('Perubahan pengaturan belum disimpan. Tetap tinggalkan halaman ini?')) {
            isSubmitting = true;
            window.location.href = targetUrl;
        }
    });

    window.addEventListener('beforeunload', function(e) {
        if (dirty && !isSubmitting) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    // ── Remove asset buttons (Logo, Favicon, Background, Anti-cheat SVG) ──
    const localBlobUrls = {};

    function formatBytes(bytes) {
        if (!bytes || bytes <= 0) return '';
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(0) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
    }

    function syncPreviewAsset(assetKey, url) {
        if (assetKey === 'app_logo') {
            const examLogo = document.getElementById('previewExamLogo');
            const examFb   = document.getElementById('previewExamLogoFallback');
            const loginLogo = document.getElementById('previewLoginLogo');
            const loginFb   = document.getElementById('previewLoginLogoFallback');
            const hasUrl = !!url;
            if (examLogo) {
                if (hasUrl) examLogo.src = url;
                examLogo.classList.toggle('d-none', !hasUrl);
            }
            if (examFb) examFb.classList.toggle('d-none', hasUrl);
            if (loginLogo) {
                if (hasUrl) loginLogo.src = url;
                loginLogo.classList.toggle('d-none', !hasUrl);
            }
            if (loginFb) loginFb.classList.toggle('d-none', hasUrl);
        } else if (assetKey === 'login_background') {
            const stage = document.getElementById('previewLoginStage');
            if (stage) {
                stage.style.backgroundImage = url
                    ? 'linear-gradient(rgba(15, 23, 42, 0.45), rgba(15, 23, 42, 0.58)), url("' + url.replace(/"/g, '\\"') + '")'
                    : '';
            }
        }
    }

    document.querySelectorAll('.js-remove-asset-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const tile = this.closest('[data-asset-tile]');
            if (!tile) return;
            const assetKey  = tile.getAttribute('data-asset-tile') || '';
            const origUrl   = tile.getAttribute('data-orig-url') || '';
            const hidden    = tile.querySelector('.js-remove-asset-input');
            const fileInput = tile.querySelector('input[type="file"]');
            const metaEl    = tile.querySelector('[data-file-meta]');
            if (!hidden) return;

            const willRemove = hidden.value !== '1';
            hidden.value = willRemove ? '1' : '0';
            if (willRemove && fileInput) {
                fileInput.value = '';
                if (metaEl) {
                    metaEl.textContent = 'Akan dihapus saat disimpan';
                    metaEl.classList.remove('is-err');
                }
            } else if (metaEl) {
                metaEl.textContent = '';
                metaEl.classList.remove('is-err');
            }

            const preview = tile.querySelector('.ut-preview img, .ac-logo-preview img');
            if (preview) {
                if (!willRemove && origUrl) preview.src = origUrl;
                preview.style.opacity = willRemove ? '0.25' : '';
            }
            this.classList.toggle('btn-outline-danger', !willRemove);
            this.classList.toggle('btn-danger', willRemove);
            this.innerHTML = willRemove
                ? '<i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i> Batal Hapus'
                : '<i class="bi bi-trash3 me-1" aria-hidden="true"></i> Hapus';
            syncPreviewAsset(assetKey, willRemove ? '' : origUrl);
            markDirty(this);
        });
    });

    // Pratinjau file lokal instan + cek ukuran file di klien + batal penanda hapus bila file baru dipilih
    document.querySelectorAll('[data-asset-tile] input[type="file"]').forEach(function(input) {
        input.addEventListener('change', function() {
            const tile = this.closest('[data-asset-tile]');
            if (!tile) return;
            const assetKey = tile.getAttribute('data-asset-tile') || '';
            const origUrl  = tile.getAttribute('data-orig-url') || '';
            const maxKb    = parseInt(tile.getAttribute('data-max-kb') || '0', 10);
            const metaEl   = tile.querySelector('[data-file-meta]');

            if (!this.files || !this.files.length) {
                if (metaEl) { metaEl.textContent = ''; metaEl.classList.remove('is-err'); }
                syncPreviewAsset(assetKey, origUrl);
                return;
            }

            const file = this.files[0];
            if (maxKb > 0 && file.size > maxKb * 1024) {
                if (metaEl) {
                    metaEl.textContent = formatBytes(file.size) + ' — melebihi batas ' + (maxKb >= 1024 ? (maxKb / 1024) + ' MB' : maxKb + ' KB');
                    metaEl.classList.add('is-err');
                }
                this.value = '';
                return;
            }

            if (metaEl) {
                metaEl.textContent = formatBytes(file.size) + ' · siap diunggah';
                metaEl.classList.remove('is-err');
            }

            const hidden = tile.querySelector('.js-remove-asset-input');
            const btn = tile.querySelector('.js-remove-asset-btn');
            if (hidden) hidden.value = '0';
            if (btn) {
                btn.classList.add('btn-outline-danger');
                btn.classList.remove('btn-danger');
                btn.innerHTML = '<i class="bi bi-trash3 me-1" aria-hidden="true"></i> Hapus';
            }

            if (typeof URL !== 'undefined' && typeof URL.createObjectURL === 'function') {
                if (localBlobUrls[assetKey]) {
                    try { URL.revokeObjectURL(localBlobUrls[assetKey]); } catch (_) {}
                }
                const blobUrl = URL.createObjectURL(file);
                localBlobUrls[assetKey] = blobUrl;

                const previewBoxEl = tile.querySelector('.ut-preview');
                if (previewBoxEl) {
                    let img = previewBoxEl.querySelector('img');
                    if (!img) {
                        previewBoxEl.innerHTML = '';
                        img = document.createElement('img');
                        img.alt = assetKey;
                        previewBoxEl.appendChild(img);
                    }
                    img.src = blobUrl;
                    img.style.opacity = '';
                }
                syncPreviewAsset(assetKey, blobUrl);
            }
        });
    });

    // ── Conditional blocks (Security section) ──
    const acToggle = document.getElementById('antiCheatToggle');
    const acPanel  = document.getElementById('acPanel');
    if (acToggle && acPanel) {
        const syncAC = () => acPanel.classList.toggle('d-none', !acToggle.checked);
        acToggle.addEventListener('change', syncAC);
        syncAC();
    }
    const mntToggle = document.getElementById('maintenanceToggle');
    const mntRow    = document.getElementById('maintenanceMsgRow');
    if (mntToggle && mntRow) {
        const syncMnt = () => mntRow.style.display = mntToggle.checked ? '' : 'none';
        mntToggle.addEventListener('change', syncMnt);
        syncMnt();
    }

    // ── Theme Customizer, Presets, WCAG Contrast & 2-Tab Live Preview (Appearance section) ──
    const radiusInput = document.getElementById('customRadius');
    const radiusValue = document.getElementById('radiusValue');
    const fontSelect  = document.getElementById('customFont');
    const previewBox  = document.getElementById('livePreviewBox');
    const primaryEl   = document.getElementById('customPrimary');
    const secondaryEl = document.getElementById('customSecondary');
    const textEl      = document.getElementById('customTextColor');

    function normalizeHex(raw) {
        let v = String(raw || '').trim().toLowerCase();
        if (!v) return null;
        if (v[0] !== '#') v = '#' + v;
        if (/^#[0-9a-f]{3}$/.test(v)) {
            return '#' + v[1] + v[1] + v[2] + v[2] + v[3] + v[3];
        }
        return /^#[0-9a-f]{6}$/.test(v) ? v : null;
    }

    function hexLuminance(hex) {
        const norm = normalizeHex(hex) || '#000000';
        const rgb = [
            parseInt(norm.slice(1, 3), 16) / 255,
            parseInt(norm.slice(3, 5), 16) / 255,
            parseInt(norm.slice(5, 7), 16) / 255
        ].map(c => (c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4)));
        return 0.2126 * rgb[0] + 0.7152 * rgb[1] + 0.0722 * rgb[2];
    }

    function calcContrast(hexA, hexB) {
        const lA = hexLuminance(hexA);
        const lB = hexLuminance(hexB);
        return (Math.max(lA, lB) + 0.05) / (Math.min(lA, lB) + 0.05);
    }

    function renderWcagPill(el, label, ratio) {
        if (!el) return;
        const pass = ratio >= 4.5;
        el.classList.toggle('is-pass', pass);
        el.classList.toggle('is-warn', !pass);
        const icon = pass ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill';
        const verdict = pass ? 'Lolos AA' : 'Kontras Rendah';
        el.innerHTML = '<i class="bi ' + icon + '" aria-hidden="true"></i>' +
            '<span>' + label + ': <strong class="sp-num">' + ratio.toFixed(1) + ':1</strong> · ' + verdict + '</span>';
    }

    function syncPresetActiveState() {
        const p = (primaryEl?.value || '').toLowerCase();
        const s = (secondaryEl?.value || '').toLowerCase();
        const t = (textEl?.value || '').toLowerCase();
        document.querySelectorAll('.preset-chip').forEach(function(chip) {
            const match =
                (chip.dataset.primary || '').toLowerCase() === p &&
                (chip.dataset.secondary || '').toLowerCase() === s &&
                (chip.dataset.text || '').toLowerCase() === t;
            chip.classList.toggle('is-active', match);
        });
    }

    function updatePreview() {
        if (!previewBox) return;
        const font = fontSelect ? fontSelect.value : 'Outfit';
        previewBox.style.setProperty('--custom-font', "'" + font + "', sans-serif");
        const radius = radiusInput ? radiusInput.value + 'px' : '12px';
        previewBox.style.setProperty('--custom-radius', radius);
        if (primaryEl) previewBox.style.setProperty('--bs-primary', primaryEl.value);
        if (secondaryEl) previewBox.style.setProperty('--bs-secondary', secondaryEl.value);
        if (textEl) previewBox.style.setProperty('--custom-text', textEl.value);

        if (textEl && secondaryEl) {
            renderWcagPill(document.getElementById('wcagTextBg'), 'Teks / Latar', calcContrast(textEl.value, secondaryEl.value));
        }
        if (primaryEl) {
            renderWcagPill(document.getElementById('wcagPrimaryBtn'), 'Tombol / Putih', calcContrast(primaryEl.value, '#ffffff'));
        }
        syncPresetActiveState();
    }

    document.querySelectorAll('input[type="color"]').forEach(function(picker) {
        picker.addEventListener('input', function() {
            const hexInput = this.parentElement.querySelector('.js-hex-input');
            if (hexInput) {
                hexInput.value = this.value.toLowerCase();
                hexInput.classList.remove('is-invalid');
            }
            updatePreview();
        });
    });

    document.querySelectorAll('.js-hex-input').forEach(function(hexInput) {
        hexInput.addEventListener('input', function() {
            const targetId = this.getAttribute('data-color-target');
            const picker = targetId ? document.getElementById(targetId) : null;
            const norm = normalizeHex(this.value);
            if (norm && picker) {
                picker.value = norm;
                this.classList.remove('is-invalid');
                updatePreview();
                markDirty(picker);
            } else {
                this.classList.add('is-invalid');
            }
        });
        hexInput.addEventListener('blur', function() {
            const targetId = this.getAttribute('data-color-target');
            const picker = targetId ? document.getElementById(targetId) : null;
            const norm = normalizeHex(this.value);
            if (norm) {
                this.value = norm;
                this.classList.remove('is-invalid');
                if (picker) picker.value = norm;
                updatePreview();
            } else if (picker) {
                this.value = picker.value.toLowerCase();
                this.classList.remove('is-invalid');
            }
        });
    });

    function applyThemeValues(p, s, t, font, radius) {
        if (primaryEl) {
            primaryEl.value = p;
            const h = document.getElementById('primaryHex');
            if (h) { h.value = p; h.classList.remove('is-invalid'); }
        }
        if (secondaryEl) {
            secondaryEl.value = s;
            const h = document.getElementById('secondaryHex');
            if (h) { h.value = s; h.classList.remove('is-invalid'); }
        }
        if (textEl) {
            textEl.value = t;
            const h = document.getElementById('textHex');
            if (h) { h.value = t; h.classList.remove('is-invalid'); }
        }
        if (fontSelect && font) {
            fontSelect.value = font;
        }
        if (radiusInput && radius !== undefined) {
            radiusInput.value = String(radius);
            if (radiusValue) radiusValue.textContent = radius + 'px';
        }
        updatePreview();
        markDirty(primaryEl || fontSelect);
    }

    document.querySelectorAll('.preset-chip').forEach(function(chip) {
        chip.addEventListener('click', function() {
            applyThemeValues(
                this.dataset.primary,
                this.dataset.secondary,
                this.dataset.text,
                this.dataset.font,
                this.dataset.radius
            );
        });
    });

    document.getElementById('btnResetAppearanceDefaults')?.addEventListener('click', function() {
        applyThemeValues('#0b7d60', '#f4f5f6', '#131517', 'Outfit', 12);
    });

    document.querySelectorAll('[data-pf-tab]').forEach(function(tabBtn) {
        tabBtn.addEventListener('click', function() {
            const target = this.getAttribute('data-pf-tab');
            document.querySelectorAll('[data-pf-tab]').forEach(function(b) {
                const active = b.getAttribute('data-pf-tab') === target;
                b.classList.toggle('is-active', active);
                b.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            document.querySelectorAll('[data-pf-panel]').forEach(function(panel) {
                panel.classList.toggle('d-none', panel.getAttribute('data-pf-panel') !== target);
            });
        });
    });

    if (radiusInput && radiusValue) {
        radiusInput.addEventListener('input', function() {
            radiusValue.textContent = this.value + 'px';
            updatePreview();
        });
    }
    if (fontSelect) fontSelect.addEventListener('change', updatePreview);
    updatePreview();

    // ── System Info (auto-load on System section) ──
    if (activeSection === 'system') {
        fetch('<?= base_url('/admin/settings/system-info') ?>', {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(r => {
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.json();
        })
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
    }

    // ── Clear Cache ──
    document.getElementById('btnClearCache')?.addEventListener('click', function() {
        Swal.fire({
            title: 'Bersihkan Cache Aplikasi?',
            text: 'Cache aplikasi CodeIgniter (pengaturan, dashboard, metadata) akan dihapus tanpa memutus sesi login siswa.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Ya, bersihkan',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#0e8a6b'
        }).then(result => {
            if (!result.isConfirmed) return;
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
            .then(async r => {
                const data = await r.json().catch(() => ({}));
                const ok = r.ok && data.status === 'success';
                Swal.fire({
                    icon: ok ? 'success' : 'error',
                    title: ok ? 'Berhasil' : 'Gagal',
                    text: data.message || (ok ? 'Cache aplikasi berhasil dibersihkan.' : 'Gagal membersihkan cache aplikasi.'),
                    confirmButtonColor: '#0e8a6b'
                });
            })
            .catch(() => {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal',
                    text: 'Tidak dapat menghubungi server saat membersihkan cache.',
                    confirmButtonColor: '#0e8a6b'
                });
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-trash3 me-1"></i> Bersihkan';
            });
        });
    });

    // ── Reset Settings (5 grup sistem saja, Kiosk/SEB tetap aman) ──
    document.getElementById('btnResetSettings')?.addEventListener('click', function() {
        Swal.fire({
            title: 'Reset Pengaturan Sistem?',
            html: '5 kategori Pengaturan Sistem (Website, Logo &amp; Tampilan, Ujian, Keamanan, Sistem) akan dikembalikan ke default dan file upload lama akan dihapus.<br><span class="text-muted small">Pengaturan Kiosk / EXAMBRO &amp; SEB tidak diubah.</span>',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, reset sistem',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#d64550'
        }).then(result => {
            if (!result.isConfirmed) return;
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
            .then(async r => {
                const data = await r.json().catch(() => ({}));
                const ok = r.ok && data.status === 'success';
                Swal.fire({
                    icon: ok ? 'success' : 'error',
                    title: ok ? 'Berhasil' : 'Gagal',
                    text: data.message || (ok ? 'Pengaturan sistem berhasil direset.' : 'Gagal mereset pengaturan sistem.'),
                    confirmButtonColor: '#0e8a6b'
                }).then(() => {
                    if (ok) {
                        isSubmitting = true;
                        window.location.reload();
                    }
                });
            })
            .catch(() => {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal',
                    text: 'Tidak dapat menghubungi server saat mereset pengaturan.',
                    confirmButtonColor: '#0e8a6b'
                });
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-arrow-counterclockwise me-1"></i> Reset Sistem';
            });
        });
    });
})();
</script>
<?= $this->endSection() ?>
