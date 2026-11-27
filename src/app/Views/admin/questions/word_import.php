<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Import Soal dari Word<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       WORD IMPORT — scoped tokens (Ink & Moss alignment)
       Spacing: 4 · 8 · 12 · 16 · 24 · 32 · Radius: 4 · 8 · 12 · surface
       ════════════════════════════════════════════════════════════ */
    .wi {
        --s-1: 4px;  --s-2: 8px;  --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --wi-r: var(--radius-lg, 20px);
        --wi-ctl-r: 8px;
        --wi-micro-r: 4px;
        --wi-ctl-h: 38px;
        --wi-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .wi {
        --wi-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    /* Asymmetric 5fr / 7fr workspace */
    .wi-grid {
        display: grid;
        grid-template-columns: minmax(0, 5fr) minmax(0, 7fr);
        gap: var(--s-5);
        align-items: start;
    }
    @media (max-width: 991.98px) {
        .wi-grid { grid-template-columns: minmax(0, 1fr); }
    }

    .wi-surface {
        background: var(--bg-surface);
        border-radius: var(--wi-r);
        box-shadow: var(--wi-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .wi-surface { background: var(--bg-raised); }

    .wi-sec { padding: var(--s-5); }
    .wi-sec + .wi-sec { border-top: 1px solid var(--border-color); }

    .wi-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--s-4) var(--s-5);
        border-bottom: 1px solid var(--border-color);
    }
    .wi-kicker {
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
    .wi-kicker i { font-size: 0.8125rem; color: var(--text-secondary); }
    .wi-title {
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        letter-spacing: -0.01em;
        color: var(--text-primary);
        margin: var(--s-1) 0 0;
    }
    .wi-sub {
        font-size: 0.8125rem;
        line-height: 1.45;
        color: var(--text-secondary);
        margin: var(--s-1) 0 0;
        max-width: 58ch;
        text-wrap: pretty;
    }

    /* Form controls */
    .wi-fields { display: grid; gap: var(--s-4); }
    .wi .form-label {
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
        margin-bottom: 6px;
    }
    .wi .form-control,
    .wi .form-select {
        min-height: var(--wi-ctl-h);
        padding: 0 var(--s-3);
        border-radius: var(--wi-ctl-r);
        font-size: 0.875rem;
        line-height: 1.35;
    }
    .wi .form-select-sm,
    .wi .form-control-sm {
        min-height: 34px;
        font-size: 0.8125rem;
        border-radius: var(--wi-ctl-r);
    }
    .wi textarea.form-control {
        height: auto;
        padding: var(--s-2) var(--s-3);
    }
    .wi input[type="number"] {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
    }
    .wi-hint {
        font-size: 0.75rem;
        line-height: 1.45;
        color: var(--text-tertiary);
        margin-top: 6px;
    }

    /* Concentric dropzone (.docx) */
    .wi-dropzone {
        --dz-r: 12px;
        --dz-p: var(--s-3);
        position: relative;
        display: flex;
        align-items: center;
        gap: var(--s-3);
        padding: var(--dz-p);
        border: 1.5px dashed var(--border-strong);
        border-radius: var(--dz-r);
        background: var(--bg-soft);
        cursor: pointer;
        transition: border-color 0.15s var(--ease), background-color 0.15s var(--ease);
    }
    .wi-dropzone:hover,
    .wi-dropzone.is-dragover {
        border-color: var(--brand-color);
        background: var(--brand-softer);
    }
    .wi-dropzone:focus-within {
        outline: 3px solid var(--brand-ring);
        outline-offset: 2px;
    }
    .wi-dz-icon {
        width: 40px;
        height: 40px;
        flex: 0 0 auto;
        display: grid;
        place-items: center;
        border-radius: max(0px, calc(var(--dz-r) - var(--s-1)));
        background: var(--bg-surface);
        border: 1px solid var(--border-color);
        color: var(--brand-color);
        font-size: 1.125rem;
    }
    [data-theme="dark"] .wi-dz-icon { background: var(--bg-raised); }
    .wi-dz-copy { min-width: 0; flex: 1 1 auto; }
    .wi-dz-title {
        font-size: 0.84375rem;
        font-weight: 600;
        color: var(--text-primary);
        line-height: 1.3;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .wi-dz-meta {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.72rem;
        color: var(--text-tertiary);
        margin-top: 2px;
    }
    .wi-file-input {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        opacity: 0;
        cursor: pointer;
    }

    /* Form action footer */
    .wi-form-actions {
        display: flex;
        align-items: center;
        gap: var(--s-2);
        margin-top: var(--s-2);
    }
    .wi-form-actions .btn {
        height: 40px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: var(--s-2);
        border-radius: var(--wi-ctl-r);
        font-size: 0.875rem;
    }
    .wi-form-actions .btn-accent { flex: 1 1 auto; }

    /* Progress status strip (tabular-nums) */
    .wi-progress-wrap {
        display: flex;
        align-items: center;
        gap: var(--s-2);
        margin-top: var(--s-3);
        padding: var(--s-2) var(--s-3);
        border-radius: 10px;
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.78rem;
        line-height: 1.4;
        color: var(--text-secondary);
    }
    .wi-progress-wrap:has(#wordImportProgress:empty) { display: none; }
    .wi-progress-wrap i { color: var(--brand-color); flex: 0 0 auto; }

    /* 3 Langkah Cepat strip (hairline, tabular-nums) */
    .wi-steps {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        border: 1px solid var(--border-color);
        border-radius: 12px;
        overflow: clip;
        background: var(--bg-soft);
        margin-bottom: var(--s-4);
    }
    @media (max-width: 575.98px) {
        .wi-steps { grid-template-columns: minmax(0, 1fr); }
    }
    .wi-step {
        display: flex;
        align-items: baseline;
        gap: var(--s-2);
        padding: var(--s-2) var(--s-3);
        font-size: 0.75rem;
        line-height: 1.35;
        color: var(--text-secondary);
    }
    .wi-step + .wi-step { border-left: 1px solid var(--border-color); }
    @media (max-width: 575.98px) {
        .wi-step + .wi-step { border-left: 0; border-top: 1px solid var(--border-color); }
    }
    .wi-step-num {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.6875rem;
        font-weight: 700;
        color: var(--brand-color);
        flex: 0 0 auto;
    }

    /* Advance panel konsentris */
    .wi-adv-toggle {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 0;
        border: 0;
        background: transparent;
        font-size: 0.8125rem;
        font-weight: 600;
        color: var(--brand-color);
        cursor: pointer;
    }
    .wi-adv-toggle:hover { color: var(--brand-strong); text-decoration: underline; }
    .wi-adv-badge { font-family: var(--mono); font-variant-numeric: tabular-nums; }
    .wi-adv-box {
        margin-top: var(--s-2);
        padding: var(--s-3);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        background: var(--bg-soft);
    }
    .wi-adv-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-2);
        margin-bottom: var(--s-2);
    }
    .wi-adv-title { font-size: 0.8125rem; font-weight: 700; color: var(--text-primary); }
    .wi-adv-reset {
        height: 26px;
        padding-inline: var(--s-2);
        border: 1px solid var(--border-color);
        border-radius: 6px;
        background: var(--bg-surface);
        color: var(--text-secondary);
        font-size: 0.72rem;
        font-weight: 600;
        cursor: pointer;
    }
    .wi-adv-reset:hover { color: var(--text-primary); border-color: var(--border-strong); }

    /* Segmented AI Provider Tabs (konsentris: R_inner = R_outer - padding) */
    .wi-seg {
        --seg-r: 12px;
        --seg-p: 3px;
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 2px;
        padding: var(--seg-p);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        border-radius: var(--seg-r);
        list-style: none;
        margin: 0 0 var(--s-2);
    }
    .wi-seg .nav-item { min-width: 0; }
    .wi-seg .nav-link {
        width: 100%;
        height: 30px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding-inline: var(--s-2);
        border: 0;
        border-radius: max(0px, calc(var(--seg-r) - var(--seg-p)));
        background: transparent;
        font-size: 0.8125rem;
        font-weight: 600;
        color: var(--text-secondary);
        transition: background-color 0.15s var(--ease), color 0.15s var(--ease);
    }
    .wi-seg .nav-link:hover { color: var(--text-primary); }
    .wi-seg .nav-link.active {
        background: var(--bg-surface);
        color: var(--text-primary);
        box-shadow: 0 0 0 1px var(--border-color), 0 1px 2px rgba(16, 24, 40, 0.06);
    }
    [data-theme="dark"] .wi-seg .nav-link.active { background: var(--bg-raised); }

    .wi-prompt-meta {
        font-size: 0.75rem;
        line-height: 1.45;
        color: var(--text-secondary);
        margin-bottom: var(--s-2);
    }
    .wi-prompt-output {
        font-family: var(--mono);
        font-size: 0.78rem;
        line-height: 1.5;
        resize: vertical;
        background: var(--bg-soft) !important;
        border-radius: 10px !important;
        padding: var(--s-3) !important;
    }
    [data-theme="dark"] .wi-prompt-output { background: var(--bg-body) !important; }
    .wi-copy-status {
        min-height: 1.25rem;
        font-size: 0.75rem;
        font-weight: 500;
        margin-top: 6px;
    }

    /* Manual format accordion (konsentris, tanpa bg-light) */
    .wi-accordion .accordion-item {
        background: transparent;
        border: 1px solid var(--border-color);
        border-radius: 12px !important;
        overflow: clip;
    }
    .wi-accordion .accordion-button {
        background: var(--bg-soft);
        color: var(--text-primary);
        font-size: 0.8125rem;
        font-weight: 600;
        padding: var(--s-2) var(--s-3);
        box-shadow: none;
    }
    .wi-accordion .accordion-button:not(.collapsed) {
        background: var(--bg-soft);
        color: var(--brand-color);
        border-bottom: 1px solid var(--border-color);
    }
    [data-theme="dark"] .wi-accordion .accordion-button::after {
        filter: invert(1) grayscale(1) brightness(1.6);
    }
    .wi-accordion .accordion-body { padding: var(--s-3); }
    .wi-code-sample {
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        border-radius: 8px;
        padding: var(--s-3);
        font-family: var(--mono);
        font-size: 0.75rem;
        line-height: 1.5;
        color: var(--text-primary);
        max-height: 200px;
        overflow-y: auto;
        margin-bottom: var(--s-3);
    }
    .wi-manual-list {
        font-size: 0.78rem;
        line-height: 1.5;
        color: var(--text-secondary);
        padding-left: 1.1rem;
        margin: 0;
    }
    .wi-manual-list li + li { margin-top: 4px; }

    /* SweetAlert2 diagnostics / summary styles (dark-mode safe + tabular-nums) */
    .wi-stat-card {
        border-radius: 12px;
        padding: var(--s-3) var(--s-2);
        border: 1px solid var(--border-color);
        height: 100%;
    }
    .wi-stat-card.tone-success { background: var(--ok-soft); border-color: color-mix(in srgb, var(--ok) 25%, transparent); }
    .wi-stat-card.tone-warning { background: var(--warn-soft); border-color: color-mix(in srgb, var(--warn) 25%, transparent); }
    .wi-stat-card.tone-danger  { background: var(--danger-soft); border-color: color-mix(in srgb, var(--danger) 25%, transparent); }
    .wi-stat-card.tone-secondary { background: var(--bg-soft); }
    .wi-stat-val {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 1.5rem;
        font-weight: 700;
        line-height: 1.1;
    }
    .wi-stat-card.tone-success .wi-stat-val { color: var(--ok); }
    .wi-stat-card.tone-warning .wi-stat-val { color: var(--warn); }
    .wi-stat-card.tone-danger  .wi-stat-val { color: var(--danger); }
    .wi-stat-card.tone-secondary .wi-stat-val { color: var(--text-secondary); }
    .wi-stat-lbl { font-size: 0.75rem; color: var(--text-secondary); margin-top: 4px; }

    .wi-diag-item {
        padding: var(--s-2) var(--s-3);
        border-radius: 10px;
        border: 1px solid var(--border-color);
        background: var(--bg-raised);
    }
    .wi-diag-snippet {
        font-family: var(--mono);
        font-size: 0.75rem;
        color: var(--text-secondary);
        background: var(--bg-soft);
        border-radius: 6px;
        padding: 4px 8px;
        margin-top: 4px;
    }
    .wi-item-tag {
        display: inline-flex;
        align-items: center;
        padding: 2px 6px;
        border-radius: 4px;
        border: 1px solid var(--border-color);
        background: var(--bg-soft);
        color: var(--text-secondary);
        font-size: 0.7rem;
        font-weight: 600;
        margin-right: 4px;
    }

    @media (max-width: 575.98px) {
        .wi-head, .wi-sec { padding: var(--s-4); }
    }
    @media (prefers-reduced-motion: reduce) {
        .wi-dropzone, .wi-seg .nav-link { transition: none; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="wi">
    <div class="page-head rise">
        <div>
            <div class="eyebrow">Bank Soal</div>
            <h1>Import Soal dari Word (.docx)</h1>
            <p class="sub">Unggah dokumen Microsoft Word berformat standar untuk memvalidasi pratinjau dan mengimpor butir soal secara otomatis.</p>
        </div>
        <div class="actions">
            <a href="<?= base_url('admin/questions') ?>" class="btn btn-ghost btn-sm">
                <i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Kembali ke Bank Soal
            </a>
        </div>
    </div>

    <div class="wi-grid">
        <!-- Kolom Kiri (5fr): Form Import & Dropzone -->
        <section class="wi-surface rise" style="--d:60ms" aria-labelledby="wiFormTitle">
            <header class="wi-head">
                <div>
                    <div class="wi-kicker"><i class="bi bi-cloud-upload" aria-hidden="true"></i> Unggah Dokumen</div>
                    <h2 class="wi-title" id="wiFormTitle">Form Import Soal</h2>
                </div>
            </header>

            <div class="wi-sec">
                <?php if (!empty($richContentDisabled)): ?>
                    <div class="alert alert-warning py-2 px-3 small mb-3" role="status">
                        <i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>
                        <strong>Mode Kompatibilitas Aktif (<code>CBT_WORD_RICH_CONTENT=0</code>):</strong> Konversi rumus Word (OMML &rarr; MathML) dan gabungan sel tabel referensi dinonaktifkan. Cek error <code>E008</code> pada tabel pasangan tetap berlaku.
                    </div>
                <?php endif; ?>
                <form id="importForm" action="<?= base_url('admin/questions/word-import/process') ?>" method="POST" enctype="multipart/form-data" novalidate>
                    <?= csrf_field() ?>

                    <div class="wi-fields">
                        <div>
                            <label class="form-label" for="moduleSelect">Pilih Modul</label>
                            <select name="module_id" class="form-select" id="moduleSelect">
                                <option value="">-- Pilih Modul --</option>
                                <option value="new" class="fw-bold">+ Buat Modul Baru</option>
                                <?php foreach ($modules as $m): ?>
                                    <option value="<?= (int) $m->id ?>"><?= esc($m->name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div id="newModuleGroup" style="display: none;">
                            <label class="form-label" for="newModuleName">Nama Modul Baru</label>
                            <input type="text" id="newModuleName" name="new_module_name" class="form-control" placeholder="Misal: Ujian Akhir Semester">
                        </div>

                        <div>
                            <label class="form-label" for="subjectName">Nama Subjek Baru</label>
                            <input type="text" id="subjectName" name="subject_name" class="form-control" placeholder="Misal: Matematika Kelas X">
                            <div class="wi-hint">Soal-soal dari dokumen Word akan dimasukkan ke dalam Subjek baru ini.</div>
                        </div>

                        <div>
                            <label class="form-label" for="importFontSize">Ukuran Font</label>
                            <select name="font_size" class="form-select" id="importFontSize">
                                <option value="">Normal</option>
                                <?php foreach (\App\Libraries\Import\WordImporter::FONT_SIZES as $size): ?>
                                    <option value="<?= (int) $size ?>"><?= (int) $size ?> px</option>
                                <?php endforeach; ?>
                            </select>
                            <div class="wi-hint">Ukuran teks pertanyaan dan pilihan ganda, tanpa mengubahnya menjadi heading. Kunci isian dan pasangan tetap berupa teks biasa.</div>
                        </div>

                        <div>
                            <label class="form-label" for="wordFileInput">File Dokumen Soal (.docx)</label>
                            <div class="wi-dropzone" id="wordDropzone">
                                <div class="wi-dz-icon" aria-hidden="true">
                                    <i class="bi bi-file-earmark-word"></i>
                                </div>
                                <div class="wi-dz-copy">
                                    <div class="wi-dz-title" id="wordDropzoneTitle">Klik atau seret file .docx ke sini</div>
                                    <div class="wi-dz-meta" id="wordDropzoneMeta">Maksimal 15 MB · Hanya format .docx</div>
                                </div>
                                <input type="file" name="word_file" id="wordFileInput" class="wi-file-input" accept=".docx">
                            </div>
                        </div>

                        <div class="wi-form-actions">
                            <button type="submit" class="btn btn-accent" id="btnSubmit">
                                <i class="bi bi-upload" aria-hidden="true"></i>
                                <span id="btnSubmitLabel">Proses Import Soal</span>
                            </button>
                            <a href="<?= base_url('admin/questions/word-import/template') ?>" class="btn btn-ghost" title="Download Template Format" aria-label="Download Template Format">
                                <i class="bi bi-download" aria-hidden="true"></i>
                                <span class="d-none d-sm-inline">Template</span>
                            </a>
                        </div>
                    </div>
                </form>

                <div class="wi-progress-wrap" aria-live="polite">
                    <i class="bi bi-hourglass-split" aria-hidden="true"></i>
                    <span id="wordImportProgress" role="status"></span>
                </div>
            </div>
        </section>

        <!-- Kolom Kanan (7fr): AI Prompt Optimizer + Panduan Format Manual -->
        <section class="wi-surface rise" style="--d:120ms" aria-labelledby="wiPromptTitle">
            <header class="wi-head">
                <div>
                    <div class="wi-kicker"><i class="bi bi-stars" aria-hidden="true"></i> Generator Prompt</div>
                    <h2 class="wi-title" id="wiPromptTitle">AI Prompt Siap Upload (.docx)</h2>
                    <p class="wi-sub">Lampirkan materi ke AI + tempel prompt ini → unduh / salin ke Word → unggah di samping.</p>
                </div>
                <button type="button" class="btn btn-ghost btn-sm" id="btnCopyAiPrompt">
                    <i class="bi bi-clipboard me-1" aria-hidden="true"></i> Salin Prompt
                </button>
            </header>

            <div class="wi-sec">
                <!-- 3 Langkah Cepat -->
                <div class="wi-steps" aria-label="Alur pembuatan soal dengan AI">
                    <div class="wi-step">
                        <span class="wi-step-num">01</span>
                        <span>Pilih AI &amp; atur opsi</span>
                    </div>
                    <div class="wi-step">
                        <span class="wi-step-num">02</span>
                        <span>Salin prompt + lampirkan materi</span>
                    </div>
                    <div class="wi-step">
                        <span class="wi-step-num">03</span>
                        <span>Simpan .docx &amp; upload di kiri</span>
                    </div>
                </div>

                <!-- Kontrol Ringan Opsional -->
                <div class="row g-2 mb-3">
                    <div class="col-sm-4">
                        <label class="form-label" for="aiPromptCount">Jumlah Soal</label>
                        <select id="aiPromptCount" class="form-select form-select-sm">
                            <option value="10">10 soal</option>
                            <option value="15">15 soal</option>
                            <option value="20" selected>20 soal</option>
                            <option value="25">25 soal</option>
                            <option value="30">30 soal</option>
                            <option value="40">40 soal</option>
                            <option value="50">50 soal</option>
                            <option value="auto">Sesuai materi</option>
                        </select>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label" for="aiPromptLevel">Jenjang</label>
                        <select id="aiPromptLevel" class="form-select form-select-sm">
                            <option value="auto" selected>Sesuai materi</option>
                            <option value="sd">SD / MI</option>
                            <option value="smp">SMP / MTs</option>
                            <option value="sma">SMA / MA</option>
                        </select>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label" for="aiPromptDifficulty">Kesulitan</label>
                        <select id="aiPromptDifficulty" class="form-select form-select-sm">
                            <option value="mixed" selected>Campuran (LOTS–HOTS)</option>
                            <option value="hots">Fokus HOTS</option>
                            <option value="basic">Dasar–Menengah</option>
                        </select>
                    </div>
                </div>

                <!-- Menu Advance -->
                <div class="mb-3">
                    <button type="button"
                            class="wi-adv-toggle"
                            data-bs-toggle="collapse"
                            data-bs-target="#collapseAiAdvance"
                            aria-expanded="false"
                            aria-controls="collapseAiAdvance">
                        <i class="bi bi-sliders" aria-hidden="true"></i>
                        <span>Pengaturan Lanjutan (Advance)</span>
                        <span id="aiAdvanceBadge" class="badge text-bg-primary wi-adv-badge ms-1 d-none"></span>
                    </button>
                    <div class="collapse" id="collapseAiAdvance">
                        <div class="wi-adv-box">
                            <div class="wi-adv-head">
                                <div class="wi-adv-title">Komposisi Tipe Soal Eksak (Opsional)</div>
                                <button type="button" class="wi-adv-reset" id="btnResetAiAdvance">
                                    Reset ke Otomatis
                                </button>
                            </div>
                            <div class="wi-hint mt-0 mb-2">
                                Isi jumlah spesifik per tipe jika ingin mengunci komposisi (bukan keputusan AI). Biarkan <code>0</code> semua untuk mode otomatis.
                            </div>
                            <div class="row g-2 mb-2">
                                <div class="col-6 col-sm-4">
                                    <label class="form-label mb-1" for="advCountPg">PG Tunggal</label>
                                    <input type="number" id="advCountPg" class="form-control form-control-sm" min="0" max="200" value="0">
                                </div>
                                <div class="col-6 col-sm-4">
                                    <label class="form-label mb-1" for="advCountPgk">PG Kompleks</label>
                                    <input type="number" id="advCountPgk" class="form-control form-control-sm" min="0" max="200" value="0">
                                </div>
                                <div class="col-6 col-sm-4">
                                    <label class="form-label mb-1" for="advCountEsai">Esai</label>
                                    <input type="number" id="advCountEsai" class="form-control form-control-sm" min="0" max="200" value="0">
                                </div>
                                <div class="col-6 col-sm-6">
                                    <label class="form-label mb-1" for="advCountMatch">Menjodohkan</label>
                                    <input type="number" id="advCountMatch" class="form-control form-control-sm" min="0" max="200" value="0">
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label class="form-label mb-1" for="advCountTf">Benar / Salah</label>
                                    <input type="number" id="advCountTf" class="form-control form-control-sm" min="0" max="200" value="0">
                                </div>
                            </div>
                            <div>
                                <label class="form-label mb-1" for="advCustomNotes">Catatan Khusus Guru (Opsional)</label>
                                <textarea id="advCustomNotes" class="form-control form-control-sm" rows="2" placeholder="Misal: Fokus Bab 3 Fotosintesis, gunakan 4 opsi A-D, bahasa ramah siswa kelas 5..."></textarea>
                            </div>
                            <div id="aiAdvanceError" class="alert alert-danger py-2 px-3 small mt-2 mb-0 d-none" role="alert"></div>
                        </div>
                    </div>
                </div>

                <!-- Tab AI (segmented konsentris) -->
                <ul class="wi-seg" id="aiPromptTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button type="button" class="nav-link active" data-provider="claude" role="tab" aria-selected="true">Claude</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button type="button" class="nav-link" data-provider="chatgpt" role="tab" aria-selected="false">ChatGPT</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button type="button" class="nav-link" data-provider="gemini" role="tab" aria-selected="false">Gemini</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button type="button" class="nav-link" data-provider="universal" role="tab" aria-selected="false">Universal</button>
                    </li>
                </ul>

                <div id="aiPromptMeta" class="wi-prompt-meta">
                    Dioptimalkan dengan XML tags terstruktur untuk <strong>Claude</strong> — bahasa soal otomatis mengikuti bahasa materi lampiran.
                </div>

                <textarea id="aiPromptOutput" class="form-control wi-prompt-output" rows="12" readonly aria-label="Prompt AI siap salin"></textarea>
                <div id="aiPromptCopyStatus" class="wi-copy-status text-success" role="status"></div>

                <!-- Accordion Panduan Format Manual (Opsional) -->
                <div class="accordion wi-accordion mt-2" id="manualFormatAccordion">
                    <div class="accordion-item">
                        <h3 class="accordion-header" id="headingManualFormat">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseManualFormat" aria-expanded="false" aria-controls="collapseManualFormat">
                                <i class="bi bi-book me-2" aria-hidden="true"></i> Lihat Panduan Format Manual (Opsional)
                            </button>
                        </h3>
                        <div id="collapseManualFormat" class="accordion-collapse collapse" aria-labelledby="headingManualFormat" data-bs-parent="#manualFormatAccordion">
                            <div class="accordion-body">
                                <div class="wi-code-sample">
1. Siapa penemu bola lampu?<br>
A. Albert Einstein<br>
*B. Thomas Alva Edison<br>
C. Isaac Newton<br>
<br>
2. /<br>
Bacalah pernyataan berikut:<br>
1) Suhu air naik 2°C per menit.<br>
2) Volume tetap konstan.<br>
Kesimpulan yang tepat adalah...<br>
\<br>
*A. Air memanas stabil<br>
B. Air membeku<br>
<br>
3. Jelaskan pentingnya menjaga lingkungan.<br>
Tipe: Esai<br>
<br>
4. Pasangkan negara dengan ibukotanya!<br>
Tipe: Menjodohkan<br>
[Tabel 2 kolom: Negara | Ibukota]
                                </div>
                                <ul class="wi-manual-list">
                                    <li>Soal baru diawali angka polos (<code>1.</code> / <code>1)</code>) atau List/Numbering bawaan Word.</li>
                                    <li><strong>PG / PG Kompleks:</strong> opsi <code>A.</code>–<code>D.</code>, tandai benar dengan <code>*</code> (mis. <code>*B.</code>). Lebih dari satu <code>*</code> otomatis menjadi PG Kompleks.</li>
                                    <li><strong>Soal paragraf panjang / sub-poin:</strong> bungkus badan soal dengan <code>/</code> di awal dan <code>\</code> di akhir (selalu tutup <code>\</code> sebelum opsi <code>A.</code>).</li>
                                    <li><strong>Esai:</strong> tanpa opsi A–D; opsional <code>Tipe: Esai</code> atau <code>Jawaban: ...</code>.</li>
                                    <li><strong>Menjodohkan / Benar-Salah:</strong> tulis <code>Tipe: Menjodohkan</code> atau <code>Tipe: Benar/Salah</code> + tabel 2 kolom di bawahnya (kolom kanan <code>Benar</code>/<code>Salah</code> untuk Benar/Salah).</li>
                                    <li>Mendukung gambar, tabel referensi biasa, dan teks Arab/RTL (<code>١.</code>, <code>أ.</code>, <code>ب.</code>).</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>

<script src="<?= base_url('assets/word-import-prompts.js?v=' . filemtime(FCPATH . 'assets/word-import-prompts.js')) ?>"></script>
<script src="<?= base_url('assets/admin-import.js?v=' . filemtime(FCPATH . 'assets/admin-import.js')) ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const moduleSelect = document.getElementById('moduleSelect');
    const newModuleGroup = document.getElementById('newModuleGroup');
    const newModuleInput = document.querySelector('input[name="new_module_name"]');
    const importForm = document.getElementById('importForm');

    // ── Dropzone feedback (.docx) ────────────────────────────────────────────
    const dropzone = document.getElementById('wordDropzone');
    const fileInput = document.getElementById('wordFileInput');
    const dropTitle = document.getElementById('wordDropzoneTitle');
    const dropMeta = document.getElementById('wordDropzoneMeta');

    function updateDropzoneLabel(file) {
        if (!dropTitle || !dropMeta) return;
        if (!file) {
            dropTitle.textContent = 'Klik atau seret file .docx ke sini';
            dropMeta.textContent = 'Maksimal 15 MB · Hanya format .docx';
            return;
        }
        dropTitle.textContent = file.name;
        const sizeKb = file.size / 1024;
        const sizeStr = sizeKb >= 1024
            ? (sizeKb / 1024).toFixed(2) + ' MB'
            : Math.max(1, Math.round(sizeKb)) + ' KB';
        dropMeta.textContent = sizeStr + ' · Siap divalidasi';
    }

    if (fileInput) {
        fileInput.addEventListener('change', function() {
            updateDropzoneLabel(this.files && this.files[0] ? this.files[0] : null);
        });
    }
    if (dropzone && fileInput) {
        ['dragenter', 'dragover'].forEach(ev => {
            dropzone.addEventListener(ev, e => {
                e.preventDefault();
                dropzone.classList.add('is-dragover');
            });
        });
        ['dragleave', 'drop'].forEach(ev => {
            dropzone.addEventListener(ev, e => {
                e.preventDefault();
                dropzone.classList.remove('is-dragover');
            });
        });
        dropzone.addEventListener('drop', e => {
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                fileInput.files = e.dataTransfer.files;
                updateDropzoneLabel(e.dataTransfer.files[0]);
            }
        });
    }

    // ── AI Prompt Optimizer (Claude, ChatGPT, Gemini, Universal) ─────────────
    const aiPromptOutput = document.getElementById('aiPromptOutput');
    const aiPromptMeta = document.getElementById('aiPromptMeta');
    const aiPromptTabs = document.getElementById('aiPromptTabs');
    const aiPromptCount = document.getElementById('aiPromptCount');
    const aiPromptLevel = document.getElementById('aiPromptLevel');
    const aiPromptDifficulty = document.getElementById('aiPromptDifficulty');
    const aiAdvanceBadge = document.getElementById('aiAdvanceBadge');
    const advCountPg = document.getElementById('advCountPg');
    const advCountPgk = document.getElementById('advCountPgk');
    const advCountEsai = document.getElementById('advCountEsai');
    const advCountMatch = document.getElementById('advCountMatch');
    const advCountTf = document.getElementById('advCountTf');
    const advCustomNotes = document.getElementById('advCustomNotes');
    const aiAdvanceError = document.getElementById('aiAdvanceError');
    const btnResetAiAdvance = document.getElementById('btnResetAiAdvance');
    const btnCopyAiPrompt = document.getElementById('btnCopyAiPrompt');
    const aiPromptCopyStatus = document.getElementById('aiPromptCopyStatus');
    const PROVIDER_META = {
        claude: 'Dioptimalkan dengan XML tags terstruktur untuk Claude — bahasa soal otomatis mengikuti bahasa materi lampiran.',
        chatgpt: 'Dioptimalkan dengan struktur Markdown + instruksi python-docx (.docx langsung) untuk ChatGPT.',
        gemini: 'Dioptimalkan dengan instruksi direktif ringkas & task anchor akhir untuk Gemini.',
        universal: 'Format universal bersih untuk DeepSeek, Qwen, Grok, Llama, atau model AI lainnya.',
    };
    let activeProvider = 'claude';

    function renderAiPrompt() {
        if (!aiPromptOutput || !window.WordImportPrompts) return;
        const countVal = aiPromptCount ? aiPromptCount.value : '20';
        const composition = {
            pg: advCountPg ? advCountPg.value : 0,
            pg_kompleks: advCountPgk ? advCountPgk.value : 0,
            esai: advCountEsai ? advCountEsai.value : 0,
            menjodohkan: advCountMatch ? advCountMatch.value : 0,
            benar_salah: advCountTf ? advCountTf.value : 0,
        };
        const customNotes = advCustomNotes ? advCustomNotes.value.trim() : '';
        const validation = window.WordImportPrompts.validateComposition
            ? window.WordImportPrompts.validateComposition(composition, countVal)
            : { valid: true, state: 'auto', total: 0, max: null, message: '' };

        if (!validation.valid) {
            if (aiAdvanceError) {
                aiAdvanceError.textContent = validation.message;
                aiAdvanceError.classList.remove('d-none');
            }
            if (aiAdvanceBadge) {
                aiAdvanceBadge.textContent = `Melebihi batas (${validation.total}/${validation.max})`;
                aiAdvanceBadge.classList.remove('d-none', 'text-bg-primary');
                aiAdvanceBadge.classList.add('text-bg-danger');
            }
            if (btnCopyAiPrompt) btnCopyAiPrompt.disabled = true;
            aiPromptOutput.value = '[ILLEGAL STATE] ' + validation.message;
            if (aiPromptCopyStatus) {
                aiPromptCopyStatus.textContent = '';
            }
            return;
        }

        if (aiAdvanceError) {
            aiAdvanceError.textContent = '';
            aiAdvanceError.classList.add('d-none');
        }
        if (btnCopyAiPrompt) btnCopyAiPrompt.disabled = false;

        if (aiAdvanceBadge) {
            aiAdvanceBadge.classList.remove('text-bg-danger');
            aiAdvanceBadge.classList.add('text-bg-primary');
            if (validation.total > 0) {
                aiAdvanceBadge.textContent = validation.max
                    ? `Aktif: ${validation.total}/${validation.max} soal`
                    : `Aktif: ${validation.total} soal`;
                aiAdvanceBadge.classList.remove('d-none');
            } else if (customNotes !== '') {
                aiAdvanceBadge.textContent = 'Catatan aktif';
                aiAdvanceBadge.classList.remove('d-none');
            } else {
                aiAdvanceBadge.textContent = '';
                aiAdvanceBadge.classList.add('d-none');
            }
        }

        const prompt = window.WordImportPrompts.generatePrompt(activeProvider, {
            count: countVal,
            level: aiPromptLevel ? aiPromptLevel.value : 'auto',
            difficulty: aiPromptDifficulty ? aiPromptDifficulty.value : 'mixed',
            composition: composition,
            custom_notes: customNotes,
        });
        aiPromptOutput.value = prompt;
        if (aiPromptMeta) {
            aiPromptMeta.textContent = PROVIDER_META[activeProvider] || PROVIDER_META.universal;
        }
    }

    if (aiPromptTabs) {
        aiPromptTabs.addEventListener('click', function(e) {
            const btn = e.target.closest ? e.target.closest('button[data-provider]') : null;
            if (!btn) return;
            activeProvider = btn.getAttribute('data-provider') || 'claude';
            aiPromptTabs.querySelectorAll('button[data-provider]').forEach(el => {
                const isActive = el === btn;
                el.classList.toggle('active', isActive);
                el.setAttribute('aria-selected', isActive ? 'true' : 'false');
            });
            renderAiPrompt();
        });
    }
    [aiPromptCount, aiPromptLevel, aiPromptDifficulty].forEach(sel => {
        if (sel) sel.addEventListener('change', renderAiPrompt);
    });
    [advCountPg, advCountPgk, advCountEsai, advCountMatch, advCountTf, advCustomNotes].forEach(el => {
        if (el) el.addEventListener('input', renderAiPrompt);
    });
    if (btnResetAiAdvance) {
        btnResetAiAdvance.addEventListener('click', function() {
            [advCountPg, advCountPgk, advCountEsai, advCountMatch, advCountTf].forEach(el => {
                if (el) el.value = '0';
            });
            if (advCustomNotes) advCustomNotes.value = '';
            renderAiPrompt();
        });
    }
    if (btnCopyAiPrompt && aiPromptOutput) {
        btnCopyAiPrompt.addEventListener('click', async function() {
            const text = aiPromptOutput.value || '';
            let copied = false;
            try {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    await navigator.clipboard.writeText(text);
                    copied = true;
                }
            } catch (_) {}
            if (!copied) {
                aiPromptOutput.focus();
                aiPromptOutput.select();
                try { copied = document.execCommand('copy'); } catch (_) {}
            }
            if (aiPromptCopyStatus) {
                aiPromptCopyStatus.textContent = copied
                    ? 'Prompt tersalin! Tempel ke AI bersama lampiran materi Anda.'
                    : 'Gagal menyalin otomatis — silakan blok teks di atas lalu tekan Ctrl+C.';
                aiPromptCopyStatus.classList.toggle('text-success', copied);
                aiPromptCopyStatus.classList.toggle('text-danger', !copied);
            }
        });
    }
    renderAiPrompt();

    moduleSelect.addEventListener('change', function() {
        if (this.value === 'new') {
            newModuleGroup.style.display = 'block';
        } else {
            newModuleGroup.style.display = 'none';
        }
    });

    const BANK_SOAL_URL = '<?= base_url('admin/questions') ?>';

    function statCard(count, label, tone, icon) {
        return `
            <div class="col-4">
                <div class="wi-stat-card tone-${tone}">
                    <div class="wi-stat-val">${count}</div>
                    <div class="wi-stat-lbl"><i class="bi ${icon} me-1" aria-hidden="true"></i>${label}</div>
                </div>
            </div>`;
    }

    function escapeImportText(value) {
        return String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    function listSection(title, rows, more, tone, renderReason) {
        if (!rows || rows.length === 0) {
            return '';
        }

        let html = `<div class="mt-3 text-start">
            <div class="fw-semibold text-${tone} mb-1"><i class="bi bi-list-ul me-1" aria-hidden="true"></i>${title}</div>
            <ul class="list-group list-group-flush small" style="max-height: 220px; overflow-y: auto;">`;

        rows.forEach(row => {
            html += `<li class="list-group-item px-2 py-2">
                <div class="fw-semibold" dir="auto">${escapeImportText(row.soal)}</div>
                <div style="color: var(--text-secondary);">${renderReason(row)}</div>
            </li>`;
        });

        html += '</ul>';
        if (more > 0) {
            html += `<div class="small mt-1" style="color: var(--text-tertiary); font-variant-numeric: tabular-nums;">...dan ${more} soal lainnya.</div>`;
        }

        return html + '</div>';
    }

    function renderDiagnosticsBlock(items, tone, title) {
        if (!items || items.length === 0) return '';
        let html = `<div class="mt-3 text-start">
            <div class="fw-semibold text-${tone} mb-2"><i class="bi ${tone === 'danger' ? 'bi-x-octagon-fill' : 'bi-exclamation-triangle-fill'} me-1" aria-hidden="true"></i>${title}</div>
            <div class="d-flex flex-column gap-2" style="max-height: 260px; overflow-y: auto;">`;

        items.forEach(item => {
            const code = escapeImportText(item.code || (tone === 'danger' ? 'ERR' : 'WARN'));
            const loc = item.paragraph ? `Paragraf #${escapeImportText(item.paragraph)}` : '';
            const snippet = item.snippet ? `<div class="wi-diag-snippet" dir="auto">${escapeImportText(item.snippet)}</div>` : '';
            const help = item.help ? `<div class="small text-primary mt-1"><i class="bi bi-lightbulb me-1" aria-hidden="true"></i><strong>Saran:</strong> ${escapeImportText(item.help)}</div>` : '';
            html += `<div class="wi-diag-item">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="badge text-bg-${tone} font-monospace">${code}</span>
                    ${loc ? `<span class="small" style="color: var(--text-tertiary); font-variant-numeric: tabular-nums;">${loc}</span>` : ''}
                </div>
                <div class="small fw-semibold">${escapeImportText(item.message || '')}</div>
                ${snippet}
                ${help}
            </div>`;
        });

        return html + '</div></div>';
    }

    function showValidationDiagnostics(res) {
        const diagnostics = res.diagnostics || [];
        const anomalies = res.anomalies || [];

        if (diagnostics.length === 0) {
            Swal.fire({
                icon: 'error',
                title: 'Validasi Format Gagal',
                text: (res.errors || []).join('\n'),
                customClass: { popup: 'rounded-4' }
            });
            return;
        }

        let html = `<p class="small mb-2" style="color: var(--text-secondary);">Impor dibatalkan agar tidak ada soal rusak atau kurang delimiter yang masuk ke bank soal. Perbaiki item berikut di Word lalu unggah ulang:</p>`;
        html += renderDiagnosticsBlock(diagnostics, 'danger', `${diagnostics.length} Kesalahan Ditemukan (Wajib Diperbaiki)`);
        html += renderDiagnosticsBlock(anomalies, 'warning', `${anomalies.length} Catatan Anomali`);

        Swal.fire({
            icon: 'error',
            title: 'Dokumen Ditolak — Perlu Perbaikan',
            html: html,
            width: 760,
            confirmButtonText: 'Perbaiki Dokumen',
            customClass: { popup: 'rounded-4' }
        });
    }

    function formatTypeBreakdown(byType) {
        if (!byType) return '';
        const parts = [];
        if (byType.pg > 0) parts.push(`${byType.pg} PG`);
        if (byType.pg_kompleks > 0) parts.push(`${byType.pg_kompleks} PG Kompleks`);
        if (byType.esai > 0) parts.push(`${byType.esai} Esai`);
        if (byType.menjodohkan > 0) parts.push(`${byType.menjodohkan} Menjodohkan`);
        if (byType.benar_salah > 0) parts.push(`${byType.benar_salah} Benar/Salah`);
        return parts.length > 0 ? ` (${parts.join(', ')})` : '';
    }

    function showPreviewConfirm(res) {
        const s = res.summary || { total: 0, siap_masuk: 0, duplikat: 0, anomali: 0, by_type: {} };
        const siap = s.siap_masuk || 0;
        const typeText = formatTypeBreakdown(s.by_type);

        let html = `<p class="mb-3">Di dokumen ini terdeteksi <strong style="font-variant-numeric: tabular-nums;">${siap} soal</strong> siap masuk${escapeImportText(typeText)} untuk Subjek <strong>${escapeImportText(res.subject)}</strong>.${siap > 0 ? ' Lanjutkan masukkan ke bank soal?' : ''}</p>
            <div class="row g-2 text-center">
                ${statCard(siap, 'Siap Masuk', 'success', 'bi-check-circle')}
                ${statCard(s.duplikat || 0, 'Duplikat', 'warning', 'bi-files')}
                ${statCard(s.anomali || 0, 'Anomali', (s.anomali || 0) > 0 ? 'warning' : 'secondary', 'bi-exclamation-triangle')}
            </div>`;

        html += renderDiagnosticsBlock(res.anomalies, 'warning', 'Catatan Anomali (Periksa Sebelum Memasukkan)');

        if (res.preview_items && res.preview_items.length > 0) {
            html += `<div class="mt-3 text-start">
                <div class="fw-semibold mb-1" style="color: var(--text-secondary);"><i class="bi bi-eye me-1" aria-hidden="true"></i>Ringkasan Soal Terbaca</div>
                <ul class="list-group list-group-flush small" style="max-height: 200px; overflow-y: auto;">`;
            res.preview_items.forEach(item => {
                const badge = `<span class="wi-item-tag">${escapeImportText(item.type_label)}</span>`;
                const delim = item.delimited ? `<span class="wi-item-tag">/…\\</span>` : '';
                html += `<li class="list-group-item px-2 py-1 d-flex align-items-start gap-2">
                    <span class="font-monospace" style="color: var(--text-tertiary); font-variant-numeric: tabular-nums;">#${item.no}</span>
                    <div class="flex-grow-1" dir="auto">${badge}${delim}${escapeImportText(item.snippet)}</div>
                </li>`;
            });
            html += '</ul>';
            if ((res.preview_items_more || 0) > 0) {
                html += `<div class="small mt-1" style="color: var(--text-tertiary); font-variant-numeric: tabular-nums;">...dan ${res.preview_items_more} soal lainnya.</div>`;
            }
            html += '</div>';
        }

        html += listSection(
            'Duplikat (akan dilewati)', res.duplicates, res.duplicates_more, 'warning',
            row => escapeImportText(row.alasan)
        );
        html += listSection(
            'Peringatan Gambar (soal tetap bisa masuk, cek gambarnya)', res.warnings, res.warnings_more, 'info',
            row => (row.alasan || []).map(escapeImportText).join('<br>')
        );

        Swal.fire({
            icon: siap === 0 ? 'info' : ((s.anomali || 0) > 0 ? 'warning' : 'question'),
            title: siap > 0 ? `Konfirmasi Import (${siap} Soal)` : 'Semua Soal Sudah Ada (Duplikat)',
            html: html,
            width: 760,
            showCancelButton: siap > 0,
            confirmButtonText: siap > 0 ? `Ya, Masukkan ${siap} Soal` : 'Tutup',
            cancelButtonText: 'Batal',
            customClass: { popup: 'rounded-4' }
        }).then(result => {
            if (siap > 0 && result.isConfirmed) {
                runWordImport(false, false);
            }
        });
    }

    function showImportSummary(res) {
        const s = res.summary || { total: 0, masuk: 0, duplikat: 0, ditolak: 0 };
        const masuk = s.masuk || 0;

        let html = `<p class="mb-3" style="color: var(--text-secondary); font-variant-numeric: tabular-nums;">${s.total} soal terbaca dari dokumen untuk Subjek
            <strong>${escapeImportText(res.subject)}</strong>.</p>
            <div class="row g-2 text-center">
                ${statCard(masuk, 'Masuk', 'success', 'bi-check-circle')}
                ${statCard(s.duplikat || 0, 'Duplikat', 'warning', 'bi-files')}
                ${statCard(s.ditolak || 0, 'Ditolak', 'danger', 'bi-x-circle')}
            </div>`;

        html += listSection(
            'Duplikat (tidak disimpan)', res.duplicates, res.duplicates_more, 'warning',
            row => escapeImportText(row.alasan)
        );
        html += listSection(
            'Ditolak (perlu diperbaiki)', res.rejected, res.rejected_more, 'danger',
            row => (row.alasan || []).map(escapeImportText).join('<br>')
        );
        html += listSection(
            'Peringatan Gambar (soal tetap masuk, cek gambarnya)', res.warnings, res.warnings_more, 'info',
            row => (row.alasan || []).map(escapeImportText).join('<br>')
        );

        Swal.fire({
            icon: masuk > 0 ? 'success' : 'warning',
            title: masuk > 0 ? 'Import Selesai' : 'Tidak Ada Soal yang Masuk',
            html: html,
            width: 720,
            showCancelButton: masuk > 0,
            confirmButtonText: masuk > 0 ? 'Ke Bank Soal' : 'Perbaiki Dokumen',
            cancelButtonText: 'Tetap di Sini',
            customClass: { popup: 'rounded-4' }
        }).then(result => {
            if (masuk > 0 && result.isConfirmed) {
                window.location.href = BANK_SOAL_URL;
            }
        });
    }

    const jobKey = 'cbt-import:<?= (int) session('user_id') ?>:word';
    const statusBase = '<?= base_url('admin/imports/status') ?>/';
    let importBusy = false;
    async function runWordImport(resume, dryRun = true) {
        if (importBusy) return;
        importBusy = true;
        const btn = document.getElementById('btnSubmit');
        const btnLabel = document.getElementById('btnSubmitLabel');
        const progress = document.getElementById('wordImportProgress');
        btn.disabled = true;
        progress.textContent = resume ? 'Membaca progres impor...'
            : (dryRun ? 'Menganalisis dan memvalidasi dokumen...' : 'Mengunggah & menyimpan soal...');
        const update = job => {
            const phase = job.progress && job.progress.phase;
            progress.textContent = phase === 'parsing' ? 'Membaca dan memvalidasi dokumen di latar belakang...'
                : phase === 'saving' ? 'Menyimpan soal dan jawaban...'
                : job.message || 'Menunggu giliran impor.';
        };
        try {
            let res;
            if (resume) {
                res = await AdminImport.resume(statusBase, jobKey, update);
            } else {
                const fd = new FormData(importForm);
                fd.set('dry_run', dryRun ? '1' : '0');
                res = await AdminImport.submit(importForm.action, fd, statusBase, jobKey, update);
            }
            if (!res) return;
            if (res.status === 'validation_error') {
                showValidationDiagnostics(res);
            } else if (res.status === 'preview') {
                showPreviewConfirm(res);
            } else if (res.status === 'success') {
                showImportSummary(res);
            } else {
                Swal.fire({ icon: 'error', title: 'Gagal Import', text: res.message || 'Dokumen tidak dapat diimpor.' });
            }
        } catch (error) {
            progress.textContent = error.message + (AdminImport.pending(jobKey) ? ' Job tetap tersimpan. Tekan Lanjutkan Memantau untuk membaca progres kembali.' : '');
        } finally {
            importBusy = false;
            btn.disabled = false;
            if (btnLabel) {
                btnLabel.textContent = AdminImport.pending(jobKey) ? 'Lanjutkan Memantau' : 'Proses Import Soal';
            }
        }
    }
    importForm.addEventListener('submit', function(e) {
        e.preventDefault();
        if (AdminImport.pending(jobKey)) { runWordImport(true); return; }

        const moduleId = moduleSelect.value;
        const newModuleName = newModuleInput.value.trim();
        const subjectInput = document.querySelector('input[name="subject_name"]');
        const subjectName = subjectInput.value.trim();
        const fileInputEl = document.querySelector('input[name="word_file"]');

        if (!moduleId) {
            Swal.fire({
                icon: 'warning',
                title: 'Modul Belum Dipilih',
                text: 'Silakan pilih Modul terlebih dahulu.',
                customClass: { popup: 'rounded-4' }
            });
            return;
        }

        if (moduleId === 'new' && !newModuleName) {
            Swal.fire({
                icon: 'warning',
                title: 'Nama Modul Kosong',
                text: 'Silakan isi nama untuk modul baru.',
                customClass: { popup: 'rounded-4' }
            });
            return;
        }

        if (!subjectName) {
            Swal.fire({
                icon: 'warning',
                title: 'Nama Subjek Kosong',
                text: 'Silakan isi nama Subjek terlebih dahulu.',
                customClass: { popup: 'rounded-4' }
            });
            return;
        }

        if (!fileInputEl.files || fileInputEl.files.length === 0) {
            Swal.fire({
                icon: 'warning',
                title: 'File Belum Dipilih',
                text: 'Silakan pilih file dokumen Word (.docx) untuk diimport.',
                customClass: { popup: 'rounded-4' }
            });
            return;
        }

        const fileName = fileInputEl.files[0].name;
        if (!fileName.toLowerCase().endsWith('.docx')) {
            Swal.fire({
                icon: 'error',
                title: 'Format File Salah',
                text: 'Hanya file dokumen dengan ekstensi .docx yang didukung.',
                customClass: { popup: 'rounded-4' }
            });
            return;
        }

        runWordImport(false);
    });
    if (AdminImport.pending(jobKey)) runWordImport(true);
});
</script>
<?= $this->endSection() ?>
