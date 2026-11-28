<?php
/**
 * Institutional A4 Printable Exam Credential Sheet + Interactive Print Studio.
 * Offline-safe: uses only local Outfit/Inter/Bootstrap-Icons assets bundled with CBT-MF.
 */
$cardsPerPage    = ($gridDensity ?? 8) === 10 ? 10 : 8;
$initialChunks   = array_chunk($students, $cardsPerPage);
$totalStudents   = count($students);
$totalPages      = count($initialChunks);
$periodLineParts = array_values(array_filter([
    trim((string) ($examSubtitle ?? '')),
    trim((string) ($academicYear ?? '')),
], static fn ($v) => $v !== ''));
$periodCombined  = implode(' • ', $periodLineParts);
$logoUrl         = !empty($appLogo) ? base_url($appLogo) : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= esc($cardTitle ?? 'Kartu Peserta Ujian') ?> — <?= esc($schoolName ?? '') ?></title>
    <link href="<?= base_url('assets/css/outfit.css?v=1.1') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/css/inter.css?v=1.1') ?>" rel="stylesheet">
    <link href="<?= base_url('vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=1.1') ?>" rel="stylesheet">
    <link href="<?= base_url('vendor/select2/select2.min.css') ?>" rel="stylesheet">
    <link href="<?= base_url('vendor/select2/select2-bootstrap-5-theme.min.css') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/css/cbt-select2.css?v=' . (@filemtime(FCPATH . 'assets/css/cbt-select2.css') ?: '1')) ?>" rel="stylesheet">
    <style>
        /* ════════════════════════════════════════════════════════════════════
           THEME & PRINT PRECISION TOKENS
           ════════════════════════════════════════════════════════════════════ */
        :root {
            --mono: ui-monospace, "SF Mono", "JetBrains Mono", "Cascadia Mono", Menlo, Consolas, monospace;
            --c-accent: #0e8a6b;
            --c-accent-dark: #09634c;
            --c-accent-soft: #eaf6f2;
            --c-cred-bg: #f3faf7;
            --c-cred-border: #b6dfd1;
            --c-border-outer: #94a3b8;
            --c-ink: #0f172a;
            --c-muted: #475569;
            --c-subtle: #64748b;
        }

        body[data-theme="navy"] {
            --c-accent: #1e3a8a;
            --c-accent-dark: #172554;
            --c-accent-soft: #eef2ff;
            --c-cred-bg: #f4f7fd;
            --c-cred-border: #bfdbfe;
            --c-border-outer: #94a3b8;
        }

        body[data-theme="mono"] {
            --c-accent: #111827;
            --c-accent-dark: #000000;
            --c-accent-soft: #f3f4f6;
            --c-cred-bg: #f9fafb;
            --c-cred-border: #6b7280;
            --c-border-outer: #374151;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        body {
            font-family: 'Outfit', 'Inter', system-ui, -apple-system, sans-serif;
            background: #dde1e6;
            color: var(--c-ink);
            padding-bottom: 36px;
        }

        /* ════════════════════════════════════════════════════════════════════
           FLOATING STUDIO TOOLBAR (Screen Only — Never Printed)
           ════════════════════════════════════════════════════════════════════ */
        .studio-bar {
            position: sticky;
            top: 0;
            z-index: 100;
            background: #121519;
            color: #f1f5f9;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            box-shadow: 0 8px 28px rgba(0, 0, 0, 0.28);
            padding: 10px 20px;
        }

        .studio-inner {
            max-width: 1180px;
            margin: 0 auto;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .studio-brand {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .studio-icon {
            width: 34px;
            height: 34px;
            border-radius: 8px;
            background: rgba(14, 138, 107, 0.2);
            color: #4ad4ab;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            border: 1px solid rgba(74, 212, 171, 0.3);
        }

        .studio-title {
            font-size: 0.88rem;
            font-weight: 700;
            line-height: 1.2;
        }

        .studio-meta {
            font-size: 0.72rem;
            color: #94a3b8;
            font-family: var(--mono);
            font-variant-numeric: tabular-nums;
        }

        .studio-controls {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }

        .ctrl-group {
            display: flex;
            align-items: center;
            gap: 8px;
            min-height: 34px;
            background: #1d2228;
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 8px;
            padding: 4px 10px;
            font-size: 0.75rem;
        }

        .ctrl-group label {
            color: #94a3b8;
            font-weight: 600;
            white-space: nowrap;
        }

        .ctrl-select {
            background: transparent;
            color: #f8fafc;
            border: none;
            font-size: 0.76rem;
            font-weight: 600;
            font-family: inherit;
            font-variant-numeric: tabular-nums;
            cursor: pointer;
            padding-right: 4px;
            border-radius: 4px;
        }
        .ctrl-select:focus-visible {
            outline: 2px solid #34c79b;
            outline-offset: 2px;
        }

        .ctrl-select option {
            background: #1d2228;
            color: #f8fafc;
        }

        .ctrl-check {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            cursor: pointer;
            color: #e2e8f0;
            font-weight: 600;
            user-select: none;
        }

        .ctrl-check input {
            accent-color: #0e8a6b;
            cursor: pointer;
        }
        .ctrl-check input:focus-visible {
            outline: 2px solid #34c79b;
            outline-offset: 2px;
        }

        .btn-studio {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            height: 34px;
            border: 1px solid rgba(255, 255, 255, 0.14);
            background: #1d2228;
            color: #e2e8f0;
            font-family: inherit;
            font-size: 0.78rem;
            font-weight: 600;
            padding: 0 12px;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
            transition: background 0.15s ease, border-color 0.15s ease;
        }

        .btn-studio:hover {
            background: #282f37;
            border-color: rgba(255, 255, 255, 0.25);
        }
        .btn-studio:focus-visible {
            outline: 2px solid #34c79b;
            outline-offset: 2px;
        }

        .btn-studio-primary {
            background: #0e8a6b;
            border-color: #10a37f;
            color: #ffffff;
            font-weight: 700;
            padding: 0 16px;
        }

        .btn-studio-primary:hover {
            background: #0b7259;
        }

        /* Collapsible Quick-Edit Kop Drawer */
        .studio-drawer {
            display: none;
            max-width: 1180px;
            margin: 10px auto 0;
            padding-top: 10px;
            border-top: 1px solid rgba(255, 255, 255, 0.09);
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 8px;
        }

        .studio-drawer.open {
            display: grid;
        }

        .drawer-field label {
            display: block;
            font-size: 0.66rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #94a3b8;
            margin-bottom: 4px;
            font-weight: 700;
        }

        .drawer-field input {
            width: 100%;
            height: 34px;
            background: #1d2228;
            border: 1px solid rgba(255, 255, 255, 0.14);
            border-radius: 6px;
            color: #f8fafc;
            padding: 5px 8px;
            font-size: 0.76rem;
            font-family: inherit;
            font-variant-numeric: tabular-nums;
        }

        .drawer-field input:focus {
            outline: none;
            border-color: #34c79b;
            box-shadow: 0 0 0 2px rgba(52, 199, 155, 0.25);
        }

        /* ════════════════════════════════════════════════════════════════════
           A4 SHEET & PRECISION MILLIMETER CARD GRID
           ════════════════════════════════════════════════════════════════════ */
        #sheetsRoot {
            padding: 22px 12px 0;
            overflow-x: auto;
        }

        .a4-sheet {
            width: 210mm;
            min-height: 297mm;
            padding: 8mm;
            margin: 0 auto 18px auto;
            background: #ffffff;
            box-shadow: 0 4px 24px rgba(15, 23, 42, 0.16);
            position: relative;
            page-break-after: always;
            break-after: page;
        }

        .a4-sheet:last-child {
            page-break-after: auto;
            break-after: auto;
        }

        .cards-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            grid-auto-rows: 66.5mm;
            column-gap: 4mm;
            row-gap: 3.5mm;
        }

        body[data-density="10"] .cards-grid {
            grid-auto-rows: 53mm;
            row-gap: 3mm;
        }

        /* ════════════════════════════════════════════════════════════════════
           INDIVIDUAL EXAM CREDENTIAL CARD
           ════════════════════════════════════════════════════════════════════ */
        .exam-card {
            border: 1px solid var(--c-border-outer);
            border-radius: 4px;
            background: #ffffff;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            position: relative;
            break-inside: avoid;
            page-break-inside: avoid;
        }

        body[data-cutlines="1"] .exam-card {
            outline: 0.75px dashed #94a3b8;
            outline-offset: 1.2mm;
        }

        .ec-accent-bar {
            height: 2.8px;
            background: var(--c-accent);
            flex-shrink: 0;
        }

        /* Kop Header */
        .ec-head {
            display: flex;
            align-items: center;
            gap: 2.4mm;
            padding: 1.7mm 2.8mm 1.5mm;
            border-bottom: 1.4px solid var(--c-accent);
            position: relative;
            flex-shrink: 0;
        }

        .ec-head::after {
            content: "";
            position: absolute;
            left: 0;
            right: 0;
            bottom: -2.6px;
            border-bottom: 0.5px solid #cbd5e1;
        }

        .ec-logo {
            width: 8.8mm;
            height: 8.8mm;
            object-fit: contain;
            flex-shrink: 0;
        }

        .ec-monogram {
            width: 8.8mm;
            height: 8.8mm;
            border-radius: 3px;
            background: var(--c-accent-soft);
            border: 0.8px solid var(--c-cred-border);
            color: var(--c-accent-dark);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 10pt;
            flex-shrink: 0;
        }

        .ec-kop {
            flex: 1;
            min-width: 0;
        }

        .ec-school {
            font-size: 7.8pt;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.025em;
            color: var(--c-ink);
            line-height: 1.15;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .ec-subrow {
            display: flex;
            align-items: center;
            gap: 1.5mm;
            margin-top: 0.6mm;
            min-width: 0;
        }

        .ec-doc-pill {
            font-size: 5.8pt;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            background: var(--c-accent-soft);
            color: var(--c-accent-dark);
            padding: 0.35mm 1.4mm;
            border-radius: 2px;
            white-space: nowrap;
            flex-shrink: 0;
        }

        .ec-period {
            font-size: 6pt;
            font-weight: 600;
            font-variant-numeric: tabular-nums;
            color: var(--c-muted);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .ec-serial {
            font-family: var(--mono);
            font-variant-numeric: tabular-nums;
            font-size: 6pt;
            font-weight: 700;
            color: var(--c-subtle);
            background: #f8fafc;
            border: 0.7px solid #e2e8f0;
            border-radius: 2.5px;
            padding: 0.4mm 1.3mm;
            flex-shrink: 0;
        }

        /* Card Body */
        .ec-body {
            display: flex;
            gap: 2.6mm;
            padding: 2.5mm 2.8mm 1.6mm;
            flex: 1;
            min-height: 0;
            align-items: stretch;
        }

        .ec-photo {
            width: 19.5mm;
            height: 26mm;
            border: 0.8px dashed #94a3b8;
            border-radius: 2.5px;
            background: #f8fafc;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            color: #64748b;
            font-size: 5.5pt;
            font-weight: 600;
            line-height: 1.25;
            flex-shrink: 0;
            align-self: center;
            gap: 0.8mm;
        }

        .ec-photo i {
            font-size: 9.5pt;
            opacity: 0.55;
        }

        body[data-photo="0"] .ec-photo {
            display: none;
        }

        .ec-main {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 1.5mm;
        }

        .ec-biodata {
            display: flex;
            flex-direction: column;
            gap: 0.7mm;
        }

        .ec-bio-row {
            display: flex;
            align-items: baseline;
            gap: 1.2mm;
            line-height: 1.22;
        }

        .ec-bio-lbl {
            width: 12.5mm;
            font-size: 6.3pt;
            font-weight: 600;
            color: var(--c-subtle);
            flex-shrink: 0;
        }

        .ec-bio-sep {
            font-size: 6.3pt;
            color: var(--c-subtle);
            flex-shrink: 0;
        }

        .ec-bio-val {
            font-size: 7.6pt;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            color: var(--c-ink);
            min-width: 0;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .ec-bio-val.single-line {
            display: block;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            font-size: 7.1pt;
        }

        /* Credential Vault Box */
        .ec-cred-box {
            display: grid;
            grid-template-columns: 1fr 1fr;
            background: var(--c-cred-bg);
            border: 0.9px solid var(--c-cred-border);
            border-radius: 3px;
            overflow: hidden;
            flex-shrink: 0;
        }

        .ec-cred-cell {
            padding: 1.2mm 2mm;
            min-width: 0;
        }

        .ec-cred-cell + .ec-cred-cell {
            border-left: 0.8px solid var(--c-cred-border);
        }

        .ec-cred-label {
            font-size: 5.2pt;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--c-subtle);
            line-height: 1.1;
        }

        .ec-cred-value {
            font-family: var(--mono);
            font-variant-numeric: tabular-nums;
            font-size: 8.4pt;
            font-weight: 800;
            letter-spacing: 0.04em;
            color: var(--c-ink);
            margin-top: 0.4mm;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .ec-cred-cell.pw .ec-cred-value {
            color: var(--c-accent-dark);
            letter-spacing: 0.06em;
        }

        /* Footer & Signature */
        .ec-foot {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            padding: 1mm 2.8mm 1.8mm;
            border-top: 0.6px solid #e2e8f0;
            gap: 2mm;
            flex-shrink: 0;
        }

        .ec-footnote {
            font-size: 5.3pt;
            color: var(--c-subtle);
            line-height: 1.3;
            max-width: 54%;
        }

        .ec-footnote strong {
            color: var(--c-muted);
            font-weight: 700;
        }

        .ec-sign {
            text-align: center;
            min-width: 28mm;
            max-width: 42%;
            line-height: 1.15;
        }

        .ec-sign-role {
            font-size: 5.6pt;
            font-weight: 600;
            color: var(--c-muted);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .ec-sign-space {
            height: 4.6mm;
        }

        .ec-sign-name {
            font-size: 5.9pt;
            font-weight: 700;
            color: var(--c-ink);
            border-bottom: 0.7px solid #64748b;
            padding-bottom: 0.2mm;
            display: inline-block;
            min-width: 24mm;
            max-width: 100%;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .ec-sign-id {
            font-family: var(--mono);
            font-variant-numeric: tabular-nums;
            font-size: 5pt;
            color: var(--c-subtle);
            margin-top: 0.3mm;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        /* ── 10 Cards / A4 Compact Density Overrides ── */
        body[data-density="10"] .ec-head {
            padding: 1.2mm 2.4mm 1.1mm;
        }
        body[data-density="10"] .ec-logo,
        body[data-density="10"] .ec-monogram {
            width: 7.2mm;
            height: 7.2mm;
            font-size: 8.5pt;
        }
        body[data-density="10"] .ec-school {
            font-size: 7.1pt;
        }
        body[data-density="10"] .ec-body {
            padding: 1.7mm 2.4mm 1.2mm;
            gap: 2.2mm;
        }
        body[data-density="10"] .ec-photo {
            width: 15.5mm;
            height: 20.5mm;
            font-size: 5pt;
        }
        body[data-density="10"] .ec-bio-val {
            -webkit-line-clamp: 1;
            font-size: 7.1pt;
        }
        body[data-density="10"] .ec-cred-cell {
            padding: 0.9mm 1.7mm;
        }
        body[data-density="10"] .ec-cred-value {
            font-size: 7.8pt;
        }
        body[data-density="10"] .ec-foot {
            padding: 0.8mm 2.4mm 1.3mm;
        }
        body[data-density="10"] .ec-sign-space {
            height: 2.8mm;
        }

        /* ════════════════════════════════════════════════════════════════════
           EXACT PRINT MEDIA RULES
           ════════════════════════════════════════════════════════════════════ */
        @page {
            size: A4 portrait;
            margin: 8mm;
        }

        @media print {
            html, body {
                background: #ffffff !important;
                padding: 0 !important;
                margin: 0 !important;
            }

            .studio-bar,
            .no-print {
                display: none !important;
            }

            #sheetsRoot {
                padding: 0 !important;
                overflow: visible !important;
            }

            .a4-sheet {
                width: 100% !important;
                min-height: 0 !important;
                margin: 0 !important;
                padding: 0 !important;
                box-shadow: none !important;
            }
        }
    </style>
</head>
<body data-theme="<?= esc($cardTheme ?? 'emerald') ?>"
      data-density="<?= (int) $cardsPerPage ?>"
      data-photo="<?= !empty($showPhoto) ? '1' : '0' ?>"
      data-cutlines="<?= !empty($showCutlines) ? '1' : '0' ?>">

    <!-- Interactive Non-Printed Studio Control Bar -->
    <header class="studio-bar no-print">
        <div class="studio-inner">
            <div class="studio-brand">
                <div class="studio-icon"><i class="bi bi-person-vcard-fill" aria-hidden="true"></i></div>
                <div>
                    <div class="studio-title">Studio Cetak Kartu Peserta</div>
                    <div class="studio-meta">
                        <span id="statCardsCount"><?= (int) $totalStudents ?></span> kartu •
                        <span id="statPagesCount"><?= (int) $totalPages ?></span> halaman A4
                    </div>
                </div>
            </div>

            <div class="studio-controls">
                <?php if (!empty($availableGroups)): ?>
                <div class="ctrl-group">
                    <label for="fltGroup"><i class="bi bi-funnel" aria-hidden="true"></i> Kelas:</label>
                    <select id="fltGroup" class="ctrl-select">
                        <option value="__ALL__">Semua Kelas (<?= (int) $totalStudents ?>)</option>
                        <?php foreach ($availableGroups as $grpName): ?>
                            <option value="<?= esc($grpName) ?>"><?= esc($grpName) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>

                <div class="ctrl-group">
                    <label for="ctlTheme">Tema:</label>
                    <select id="ctlTheme" class="ctrl-select">
                        <option value="emerald" <?= ($cardTheme ?? 'emerald') === 'emerald' ? 'selected' : '' ?>>Emerald</option>
                        <option value="navy" <?= ($cardTheme ?? '') === 'navy' ? 'selected' : '' ?>>Navy</option>
                        <option value="mono" <?= ($cardTheme ?? '') === 'mono' ? 'selected' : '' ?>>Hitam-Putih</option>
                    </select>
                </div>

                <div class="ctrl-group">
                    <label for="ctlDensity">Grid:</label>
                    <select id="ctlDensity" class="ctrl-select">
                        <option value="8" <?= $cardsPerPage === 8 ? 'selected' : '' ?>>8 / A4 (2×4)</option>
                        <option value="10" <?= $cardsPerPage === 10 ? 'selected' : '' ?>>10 / A4 (2×5)</option>
                    </select>
                </div>

                <div class="ctrl-group">
                    <label class="ctrl-check">
                        <input type="checkbox" id="ctlPhoto" <?= !empty($showPhoto) ? 'checked' : '' ?>> Foto 3×4
                    </label>
                    <span style="color: rgba(255,255,255,0.18);" aria-hidden="true">|</span>
                    <label class="ctrl-check">
                        <input type="checkbox" id="ctlCutlines" <?= !empty($showCutlines) ? 'checked' : '' ?>> Garis Potong
                    </label>
                </div>

                <button type="button" class="btn-studio" id="btnToggleDrawer" aria-expanded="false" aria-controls="kopDrawer" title="Ubah Teks Kop &amp; Penandatangan">
                    <i class="bi bi-sliders" aria-hidden="true"></i> Edit Kop
                </button>

                <button type="button" class="btn-studio btn-studio-primary" onclick="window.print()">
                    <i class="bi bi-printer-fill" aria-hidden="true"></i> Cetak / Simpan PDF
                </button>
            </div>
        </div>

        <!-- Live Kop & Signer Quick Editor -->
        <div class="studio-drawer" id="kopDrawer">
            <div class="drawer-field">
                <label for="edSchool">Nama Sekolah / Instansi</label>
                <input type="text" id="edSchool" value="<?= esc($schoolName ?? '') ?>">
            </div>
            <div class="drawer-field">
                <label for="edTitle">Judul Kartu</label>
                <input type="text" id="edTitle" value="<?= esc($cardTitle ?? 'KARTU PESERTA UJIAN') ?>">
            </div>
            <div class="drawer-field">
                <label for="edPeriod">Subjudul / Tahun Pelajaran</label>
                <input type="text" id="edPeriod" value="<?= esc($periodCombined) ?>">
            </div>
            <div class="drawer-field">
                <label for="edSignerRole">Jabatan Penandatangan</label>
                <input type="text" id="edSignerRole" value="<?= esc($signerRole ?? 'Ketua Panitia Ujian') ?>">
            </div>
            <div class="drawer-field">
                <label for="edSignerName">Nama Pejabat (Opsional)</label>
                <input type="text" id="edSignerName" value="<?= esc($signerName ?? '') ?>" placeholder="Kosongkan untuk garis kosong">
            </div>
            <div class="drawer-field">
                <label for="edSignerId">NIP / NIY (Opsional)</label>
                <input type="text" id="edSignerId" value="<?= esc($signerId ?? '') ?>">
            </div>
        </div>
    </header>

    <!-- Server-Rendered Initial A4 Sheets (also dynamically re-paginated on filter/grid change) -->
    <main id="sheetsRoot">
        <?php
        $serialCounter = 0;
        foreach ($initialChunks as $chunk):
        ?>
            <section class="a4-sheet">
                <div class="cards-grid">
                    <?php foreach ($chunk as $student):
                        $serialCounter++;
                        $serialStr = 'NO. ' . str_pad((string) $serialCounter, 3, '0', STR_PAD_LEFT);
                        $classRoomParts = [];
                        if (!empty($student['group'])) {
                            $classRoomParts[] = $student['group'];
                        }
                        if (!empty($student['room'])) {
                            $classRoomParts[] = $student['room'];
                        }
                        $classRoomLine = $classRoomParts !== [] ? implode(' • ', $classRoomParts) : '—';
                    ?>
                        <article class="exam-card">
                            <div class="ec-accent-bar"></div>
                            <div class="ec-head">
                                <?php if ($logoUrl !== ''): ?>
                                    <img src="<?= esc($logoUrl) ?>" alt="Logo" class="ec-logo">
                                <?php else: ?>
                                    <div class="ec-monogram"><i class="bi bi-mortarboard-fill"></i></div>
                                <?php endif; ?>
                                <div class="ec-kop">
                                    <div class="ec-school js-bind-school"><?= esc($schoolName) ?></div>
                                    <div class="ec-subrow">
                                        <span class="ec-doc-pill js-bind-title"><?= esc($cardTitle ?? 'KARTU PESERTA UJIAN') ?></span>
                                        <span class="ec-period js-bind-period"><?= esc($periodCombined) ?></span>
                                    </div>
                                </div>
                                <span class="ec-serial"><?= esc($serialStr) ?></span>
                            </div>

                            <div class="ec-body">
                                <div class="ec-photo">
                                    <i class="bi bi-person-bounding-box"></i>
                                    <span>Pas Foto<br>3 × 4</span>
                                </div>
                                <div class="ec-main">
                                    <div class="ec-biodata">
                                        <div class="ec-bio-row">
                                            <span class="ec-bio-lbl">Nama</span>
                                            <span class="ec-bio-sep">:</span>
                                            <span class="ec-bio-val"><?= esc($student['name']) ?></span>
                                        </div>
                                        <div class="ec-bio-row">
                                            <span class="ec-bio-lbl"><?= !empty($student['room']) && empty($student['group']) ? 'Ruang' : 'Kelas' ?></span>
                                            <span class="ec-bio-sep">:</span>
                                            <span class="ec-bio-val single-line"><?= esc($classRoomLine) ?></span>
                                        </div>
                                    </div>

                                    <div class="ec-cred-box">
                                        <div class="ec-cred-cell">
                                            <div class="ec-cred-label">Username / NISN</div>
                                            <div class="ec-cred-value"><?= esc($student['username']) ?></div>
                                        </div>
                                        <div class="ec-cred-cell pw">
                                            <div class="ec-cred-label">Password / PIN</div>
                                            <div class="ec-cred-value"><?= esc($student['password']) ?></div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="ec-foot">
                                <div class="ec-footnote">
                                    <strong>Kartu Resmi <?= esc($appName) ?></strong><br>
                                    Wajib dibawa saat ujian &amp; jaga kerahasiaan sandi.
                                </div>
                                <div class="ec-sign">
                                    <div class="ec-sign-role js-bind-srole"><?= esc($signerRole ?? 'Ketua Panitia Ujian') ?></div>
                                    <div class="ec-sign-space"></div>
                                    <div class="ec-sign-name js-bind-sname"><?= ($signerName ?? '') !== '' ? esc($signerName) : '&nbsp;' ?></div>
                                    <div class="ec-sign-id js-bind-sid" <?= ($signerId ?? '') === '' ? 'style="display:none;"' : '' ?>><?= esc($signerId ?? '') ?></div>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </main>

    <script>
        (function () {
            const STUDENTS = <?= json_encode($students, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
            const LOGO_URL = <?= json_encode($logoUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            const APP_NAME = <?= json_encode((string) ($appName ?? 'CBT-MF'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;

            const sheetsRoot   = document.getElementById('sheetsRoot');
            const statCards    = document.getElementById('statCardsCount');
            const statPages    = document.getElementById('statPagesCount');
            const fltGroup     = document.getElementById('fltGroup');
            const ctlTheme     = document.getElementById('ctlTheme');
            const ctlDensity   = document.getElementById('ctlDensity');
            const ctlPhoto     = document.getElementById('ctlPhoto');
            const ctlCutlines  = document.getElementById('ctlCutlines');
            const btnDrawer    = document.getElementById('btnToggleDrawer');
            const kopDrawer    = document.getElementById('kopDrawer');

            const edSchool     = document.getElementById('edSchool');
            const edTitle      = document.getElementById('edTitle');
            const edPeriod     = document.getElementById('edPeriod');
            const edSignerRole = document.getElementById('edSignerRole');
            const edSignerName = document.getElementById('edSignerName');
            const edSignerId   = document.getElementById('edSignerId');

            function el(tag, className, text) {
                const node = document.createElement(tag);
                if (className) node.className = className;
                if (text !== undefined && text !== null) node.textContent = text;
                return node;
            }

            function buildCard(student, index) {
                const card = el('article', 'exam-card');
                card.appendChild(el('div', 'ec-accent-bar'));

                // Kop Header
                const head = el('div', 'ec-head');
                if (LOGO_URL) {
                    const img = el('img', 'ec-logo');
                    img.src = LOGO_URL;
                    img.alt = 'Logo';
                    head.appendChild(img);
                } else {
                    const mono = el('div', 'ec-monogram');
                    mono.appendChild(el('i', 'bi bi-mortarboard-fill'));
                    head.appendChild(mono);
                }

                const kop = el('div', 'ec-kop');
                kop.appendChild(el('div', 'ec-school js-bind-school', edSchool.value.trim() || 'INSTANSI PENDIDIKAN'));
                const subrow = el('div', 'ec-subrow');
                subrow.appendChild(el('span', 'ec-doc-pill js-bind-title', edTitle.value.trim() || 'KARTU PESERTA UJIAN'));
                subrow.appendChild(el('span', 'ec-period js-bind-period', edPeriod.value.trim()));
                kop.appendChild(subrow);
                head.appendChild(kop);
                head.appendChild(el('span', 'ec-serial', 'NO. ' + String(index + 1).padStart(3, '0')));
                card.appendChild(head);

                // Body
                const body = el('div', 'ec-body');
                const photo = el('div', 'ec-photo');
                photo.appendChild(el('i', 'bi bi-person-bounding-box'));
                const photoSpan = el('span');
                photoSpan.innerHTML = 'Pas Foto<br>3 &times; 4';
                photo.appendChild(photoSpan);
                body.appendChild(photo);

                const main = el('div', 'ec-main');
                const bio = el('div', 'ec-biodata');

                const rName = el('div', 'ec-bio-row');
                rName.appendChild(el('span', 'ec-bio-lbl', 'Nama'));
                rName.appendChild(el('span', 'ec-bio-sep', ':'));
                rName.appendChild(el('span', 'ec-bio-val', student.name || '-'));
                bio.appendChild(rName);

                const classParts = [student.group, student.room].filter(Boolean);
                const rClass = el('div', 'ec-bio-row');
                rClass.appendChild(el('span', 'ec-bio-lbl', (!student.group && student.room) ? 'Ruang' : 'Kelas'));
                rClass.appendChild(el('span', 'ec-bio-sep', ':'));
                rClass.appendChild(el('span', 'ec-bio-val single-line', classParts.length ? classParts.join(' • ') : '—'));
                bio.appendChild(rClass);
                main.appendChild(bio);

                const credBox = el('div', 'ec-cred-box');
                const cUser = el('div', 'ec-cred-cell');
                cUser.appendChild(el('div', 'ec-cred-label', 'Username / NISN'));
                cUser.appendChild(el('div', 'ec-cred-value', student.username || ''));
                const cPw = el('div', 'ec-cred-cell pw');
                cPw.appendChild(el('div', 'ec-cred-label', 'Password / PIN'));
                cPw.appendChild(el('div', 'ec-cred-value', student.password || ''));
                credBox.appendChild(cUser);
                credBox.appendChild(cPw);
                main.appendChild(credBox);

                body.appendChild(main);
                card.appendChild(body);

                // Footer
                const foot = el('div', 'ec-foot');
                const note = el('div', 'ec-footnote');
                const strong = el('strong', '', 'Kartu Resmi ' + APP_NAME);
                note.appendChild(strong);
                note.appendChild(document.createElement('br'));
                note.appendChild(document.createTextNode('Wajib dibawa saat ujian & jaga kerahasiaan sandi.'));
                foot.appendChild(note);

                const sign = el('div', 'ec-sign');
                sign.appendChild(el('div', 'ec-sign-role js-bind-srole', edSignerRole.value.trim() || 'Ketua Panitia Ujian'));
                sign.appendChild(el('div', 'ec-sign-space'));
                const sNameVal = edSignerName.value.trim();
                const sNameEl = el('div', 'ec-sign-name js-bind-sname');
                if (sNameVal) sNameEl.textContent = sNameVal;
                else sNameEl.innerHTML = '&nbsp;';
                sign.appendChild(sNameEl);

                const sIdVal = edSignerId.value.trim();
                const sIdEl = el('div', 'ec-sign-id js-bind-sid', sIdVal);
                if (!sIdVal) sIdEl.style.display = 'none';
                sign.appendChild(sIdEl);

                foot.appendChild(sign);
                card.appendChild(foot);

                return card;
            }

            function repaginate() {
                const selectedGroup = fltGroup ? fltGroup.value : '__ALL__';
                const perPage = parseInt(ctlDensity.value, 10) === 10 ? 10 : 8;
                document.body.setAttribute('data-density', String(perPage));

                const filtered = selectedGroup === '__ALL__'
                    ? STUDENTS
                    : STUDENTS.filter(s => (s.group || '') === selectedGroup);

                sheetsRoot.textContent = '';
                let pageCount = 0;

                for (let i = 0; i < filtered.length; i += perPage) {
                    pageCount++;
                    const sheet = el('section', 'a4-sheet');
                    const grid = el('div', 'cards-grid');
                    const slice = filtered.slice(i, i + perPage);
                    slice.forEach((stu, idx) => {
                        grid.appendChild(buildCard(stu, i + idx));
                    });
                    sheet.appendChild(grid);
                    sheetsRoot.appendChild(sheet);
                }

                statCards.textContent = String(filtered.length);
                statPages.textContent = String(pageCount);
            }

            function syncKopBindings() {
                const schoolTxt = edSchool.value.trim() || 'INSTANSI PENDIDIKAN';
                const titleTxt  = edTitle.value.trim() || 'KARTU PESERTA UJIAN';
                const periodTxt = edPeriod.value.trim();
                const roleTxt   = edSignerRole.value.trim() || 'Ketua Panitia Ujian';
                const nameTxt   = edSignerName.value.trim();
                const idTxt     = edSignerId.value.trim();

                document.querySelectorAll('.js-bind-school').forEach(n => { n.textContent = schoolTxt; });
                document.querySelectorAll('.js-bind-title').forEach(n => { n.textContent = titleTxt; });
                document.querySelectorAll('.js-bind-period').forEach(n => { n.textContent = periodTxt; });
                document.querySelectorAll('.js-bind-srole').forEach(n => { n.textContent = roleTxt; });
                document.querySelectorAll('.js-bind-sname').forEach(n => {
                    if (nameTxt) n.textContent = nameTxt;
                    else n.innerHTML = '&nbsp;';
                });
                document.querySelectorAll('.js-bind-sid').forEach(n => {
                    n.textContent = idTxt;
                    n.style.display = idTxt ? '' : 'none';
                });
                document.title = titleTxt + ' — ' + schoolTxt;
            }

            if (fltGroup) fltGroup.addEventListener('change', repaginate);
            ctlDensity.addEventListener('change', repaginate);
            ctlTheme.addEventListener('change', () => document.body.setAttribute('data-theme', ctlTheme.value));
            ctlPhoto.addEventListener('change', () => document.body.setAttribute('data-photo', ctlPhoto.checked ? '1' : '0'));
            ctlCutlines.addEventListener('change', () => document.body.setAttribute('data-cutlines', ctlCutlines.checked ? '1' : '0'));

            btnDrawer.addEventListener('click', () => {
                const isOpen = kopDrawer.classList.toggle('open');
                btnDrawer.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            });
            [edSchool, edTitle, edPeriod, edSignerRole, edSignerName, edSignerId].forEach(inp => {
                inp.addEventListener('input', syncKopBindings);
            });
        })();
    </script>
    <script src="<?= base_url('vendor/jquery/jquery-3.6.0.min.js') ?>"></script>
    <script src="<?= base_url('vendor/select2/select2.min.js') ?>"></script>
    <script src="<?= base_url('assets/cbt-select2.js?v=' . (@filemtime(FCPATH . 'assets/cbt-select2.js') ?: '1')) ?>"></script>
</body>
</html>
