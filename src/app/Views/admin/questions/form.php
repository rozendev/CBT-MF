<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?><?= $question ? 'Edit Soal' : 'Tambah Soal Baru' ?><?= $this->endSection() ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('vendor/quill/quill.snow.css') ?>" rel="stylesheet">
<link rel="stylesheet" href="<?= base_url('vendor/katex/katex.min.css') ?>">
<style>
    /* ════════════════════════════════════════════════════════════
       QUESTION FORM (create & edit) — scoped tokens
       Spacing: 4 · 8 · 12 · 16 · 24 · 32
       Radius: micro 4px · control 8px · inner concentric · surface --qf-r
       ════════════════════════════════════════════════════════════ */
    .qf {
        --s-1: 4px;  --s-2: 8px;  --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --qf-r: var(--radius-lg, 20px);
        --qf-ctl-r: 8px;
        --qf-micro-r: 4px;
        --qf-ctl-h: 38px;
        --qf-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .qf {
        --qf-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    /* Validation banner di puncak form */
    .qf-alert {
        border-radius: var(--qf-r);
        padding: var(--s-4) var(--s-5);
        margin-bottom: var(--s-5);
        display: flex;
        align-items: flex-start;
        gap: var(--s-3);
    }
    .qf-alert i { font-size: 1.0625rem; line-height: 1.4; flex: 0 0 auto; }
    .qf-alert-title { font-size: 0.875rem; font-weight: 700; line-height: 1.35; margin: 0 0 var(--s-1); }
    .qf-alert ul { margin: 0; padding-left: 1.1rem; font-size: 0.8125rem; line-height: 1.5; }

    /* Topologi asimetris: 8fr editor workspace + 4fr inspector rail */
    .qf-grid {
        display: grid;
        grid-template-columns: minmax(0, 8fr) minmax(min(100%, 300px), 4fr);
        gap: var(--s-5);
        align-items: start;
    }
    @media (max-width: 991.98px) {
        .qf-grid { grid-template-columns: minmax(0, 1fr); }
    }

    .qf-rail {
        display: grid;
        gap: var(--s-4);
        position: sticky;
        top: 88px;
        z-index: 1;
    }
    @media (max-width: 991.98px) {
        .qf-rail { position: static; }
    }

    .qf-surface {
        background: var(--bg-surface);
        border-radius: var(--qf-r);
        box-shadow: var(--qf-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .qf-surface { background: var(--bg-raised); }

    /* Micro-label & section divider */
    .qf-kicker {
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
    .qf-kicker i { font-size: 0.8125rem; line-height: 1; color: var(--text-secondary); }

    .qf-sec { padding: var(--s-5); }
    .qf-sec + .qf-sec { border-top: 1px solid var(--border-color); }
    .qf-sec-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        margin-bottom: var(--s-4);
    }
    .qf-sec-title {
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        letter-spacing: -0.01em;
        color: var(--text-primary);
        margin: var(--s-1) 0 0;
    }
    .qf-sec-desc {
        font-size: 0.8125rem;
        line-height: 1.5;
        color: var(--text-secondary);
        margin: var(--s-1) 0 0;
        max-width: 62ch;
        text-wrap: pretty;
    }

    /* Controls */
    .qf .form-label {
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
        margin-bottom: 6px;
    }
    .qf-req { color: var(--danger); margin-left: 2px; }
    .qf-opt {
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 500;
        color: var(--text-tertiary);
    }
    .qf .form-control,
    .qf .form-select {
        min-height: var(--qf-ctl-h);
        padding: 0 var(--s-3);
        border-radius: var(--qf-ctl-r);
        font-size: 0.875rem;
        line-height: 1.35;
    }
    .qf textarea.form-control {
        height: auto;
        padding: var(--s-2) var(--s-3);
    }
    .qf .form-control[type="number"] {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
    }
    .qf-hint {
        font-size: 0.75rem;
        line-height: 1.45;
        color: var(--text-tertiary);
        margin-top: 6px;
    }

    /* Quill editor wrapper — radius konsentris (R_outer 12px di dalam sec padding 24px) */
    .qf-editor-box {
        border: 1px solid var(--border-color);
        border-radius: 12px;
        background: var(--bg-raised);
        transition: border-color 0.2s var(--ease), box-shadow 0.2s var(--ease);
    }
    [data-theme="dark"] .qf-editor-box { background: var(--bg-body); }
    .qf-editor-box:focus-within {
        border-color: var(--brand-color);
        box-shadow: 0 0 0 3px var(--brand-ring);
    }
    .qf-editor-box .ql-toolbar.ql-snow {
        border: 0;
        border-bottom: 1px solid var(--border-color);
        border-radius: 11px 11px 0 0;
        background: var(--bg-soft);
        padding: var(--s-2) var(--s-3);
    }
    .qf-editor-box .ql-container.ql-snow {
        border: 0;
        background: transparent;
        color: var(--text-primary);
        font-family: 'Outfit', system-ui, sans-serif;
    }
    .qf-editor-box .ql-editor {
        font-size: 0.9375rem;
        line-height: 1.6;
        min-height: 150px;
        padding: var(--s-3) var(--s-4);
        color: var(--text-primary);
    }
    .qf-editor-box .ql-editor.ql-blank::before { color: var(--text-tertiary) !important; font-style: normal; }
    .qf-editor-box .ql-editor img { max-width: 100%; height: auto; cursor: zoom-in; border-radius: var(--qf-ctl-r); }
    .image-limit-hint {
        display: flex;
        align-items: center;
        gap: 6px;
        font-size: 0.75rem;
        line-height: 1.4;
        color: var(--text-tertiary);
        padding: var(--s-2) var(--s-3);
        background: var(--bg-soft);
        border-top: 1px solid var(--border-color);
        border-radius: 0 0 11px 11px;
    }
    .image-limit-hint i { font-size: 0.8125rem; color: var(--text-secondary); flex: 0 0 auto; }

    /* Dark mode Quill controls & formula tooltip */
    [data-theme="dark"] .ql-snow .ql-stroke { stroke: var(--text-secondary); }
    [data-theme="dark"] .ql-snow .ql-fill,
    [data-theme="dark"] .ql-snow .ql-stroke.ql-fill { fill: var(--text-secondary); }
    [data-theme="dark"] .ql-snow .ql-picker { color: var(--text-secondary); }
    [data-theme="dark"] .ql-snow .ql-picker-options {
        background-color: var(--bg-raised);
        border-color: var(--border-strong);
        color: var(--text-primary);
        border-radius: var(--qf-ctl-r);
        box-shadow: var(--qf-shadow);
    }
    [data-theme="dark"] .ql-snow button:hover .ql-stroke,
    [data-theme="dark"] .ql-snow .ql-picker-label:hover .ql-stroke { stroke: var(--text-primary); }
    [data-theme="dark"] .ql-snow .ql-tooltip {
        background-color: var(--bg-raised);
        border-color: var(--border-strong);
        color: var(--text-primary);
        border-radius: var(--qf-ctl-r);
        box-shadow: var(--qf-shadow);
    }
    [data-theme="dark"] .ql-snow .ql-tooltip input[type=text] {
        background-color: var(--bg-body);
        border-color: var(--border-color);
        color: var(--text-primary);
        border-radius: var(--qf-micro-r);
    }
    .ql-snow .ql-picker.ql-size { width: 84px; }
    .ql-snow .ql-picker.ql-size .ql-picker-label[data-value]::before,
    .ql-snow .ql-picker.ql-size .ql-picker-item[data-value]::before { content: attr(data-value); }

    /* Answer section (#answers-card) */
    .qf-add-btn {
        height: 32px;
        display: inline-flex;
        align-items: center;
        gap: var(--s-1);
        padding-inline: 10px 12px;
        border-radius: var(--qf-ctl-r) !important;
        font-size: 0.8125rem;
        font-weight: 600;
    }
    .qf-answers-wrap {
        border: 1px solid var(--border-color);
        border-radius: 12px;
        overflow: clip;
        background: var(--bg-raised);
    }
    [data-theme="dark"] .qf-answers-wrap { background: var(--bg-body); }

    .qf-mode-banner {
        display: flex;
        align-items: flex-start;
        gap: var(--s-2);
        padding: var(--s-3) var(--s-4);
        background: var(--info-soft);
        color: var(--info);
        font-size: 0.8125rem;
        line-height: 1.45;
        border-bottom: 1px solid var(--border-color);
    }
    .qf-mode-banner i { font-size: 0.9375rem; line-height: 1.35; flex: 0 0 auto; }

    .answer-row {
        display: flex;
        align-items: center;
        gap: var(--s-3);
        padding: var(--s-3) var(--s-4);
        border-bottom: 1px solid var(--border-color);
        transition: background-color 0.15s var(--ease);
    }
    .answer-row:last-child { border-bottom: 0; }
    .answer-row:hover { background-color: var(--bg-soft); }
    .answer-row:has(input[name="correct_answers[]"]:checked) {
        background-color: var(--brand-softer);
    }

    .qf-ans-check {
        flex: 0 0 auto;
        display: grid;
        place-items: center;
    }
    .qf-ans-check .form-check-input {
        width: 18px;
        height: 18px;
        margin: 0;
        cursor: pointer;
    }
    .qf-ans-check .form-check-input[type="checkbox"] { border-radius: var(--qf-micro-r); }
    [data-theme="dark"] .qf .form-check-input:not(:checked) {
        background-color: var(--bg-body);
        border-color: var(--border-strong);
    }

    .qf-ans-body { flex: 1 1 auto; min-width: 0; }
    .qf-ans-rm {
        flex: 0 0 auto;
        width: 32px;
        height: 32px;
        display: inline-grid;
        place-items: center;
        padding: 0;
        border: 1px solid transparent;
        border-radius: var(--qf-ctl-r);
        background: transparent;
        color: var(--text-tertiary);
        font-size: 0.9375rem;
        line-height: 1;
        cursor: pointer;
        transition: color 0.15s var(--ease), background-color 0.15s var(--ease);
    }
    .qf-ans-rm:hover { color: var(--danger); background: var(--danger-soft); }
    .qf-ans-rm:focus-visible { outline: 2px solid var(--brand-ring); outline-offset: 1px; }

    /* Essay / Short answer container (tanpa bg-light) */
    .qf-essay-box {
        padding: var(--s-4);
        background: var(--bg-soft);
    }
    .qf-essay-title {
        display: flex;
        align-items: center;
        gap: var(--s-2);
        font-size: 0.875rem;
        font-weight: 700;
        color: var(--text-primary);
        margin: 0 0 var(--s-1);
    }
    .qf-essay-desc {
        font-size: 0.8125rem;
        line-height: 1.5;
        color: var(--text-secondary);
        margin: 0 0 var(--s-3);
        max-width: 62ch;
    }

    /* Benar / Salah segmented toggle */
    .qf-bs-group {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 4px;
        padding: 3px;
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        border-radius: var(--qf-ctl-r);
    }
    .qf-bs-group .btn {
        height: 30px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 0 var(--s-2);
        border: 0;
        border-radius: max(0px, calc(var(--qf-ctl-r) - 3px));
        font-size: 0.8125rem;
        font-weight: 600;
        color: var(--text-secondary);
        background: transparent;
    }
    .qf-bs-group .btn-check:checked + .btn-outline-success {
        background: var(--ok-soft);
        color: var(--ok);
        box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--ok) 35%, transparent);
    }
    .qf-bs-group .btn-check:checked + .btn-outline-danger {
        background: var(--danger-soft);
        color: var(--danger);
        box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--danger) 35%, transparent);
    }

    /* Footer aksi menyatu pada workspace — 1 CTA primer di halaman */
    .qf-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--s-3) var(--s-5);
        border-top: 1px solid var(--border-color);
        background: var(--bg-raised);
    }
    [data-theme="dark"] .qf-foot { background: var(--bg-soft); }
    .qf-foot-note { font-size: 0.75rem; color: var(--text-tertiary); }
    .qf-foot-actions { display: flex; align-items: center; gap: var(--s-2); margin-left: auto; }
    .qf-foot-actions .btn {
        height: var(--qf-ctl-h);
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        padding-inline: 14px 16px;
        border-radius: var(--qf-ctl-r);
        font-size: 0.875rem;
    }

    /* Inspector rail fields & switch row konsentris */
    .qf-rail-fields { display: grid; gap: var(--s-4); }
    .qf-side-pad { --sp: var(--s-3); padding: var(--sp); }
    .qf-switch-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        padding: var(--s-3);
        border-radius: max(0px, calc(var(--qf-r) - var(--sp)));
        cursor: pointer;
        transition: background-color 0.15s var(--ease);
        margin: 0;
    }
    .qf-switch-row:hover { background: var(--bg-soft); }
    .qf-switch-title { display: block; font-size: 0.875rem; font-weight: 600; line-height: 1.3; color: var(--text-primary); }
    .qf-switch-sub { display: block; font-size: 0.75rem; line-height: 1.4; color: var(--text-tertiary); margin-top: 2px; }
    .qf-switch-row .form-switch { padding: 0; margin: 0; flex: 0 0 auto; }
    .qf-switch-row .form-switch .form-check-input { margin: 0; float: none; }

    @media (max-width: 575.98px) {
        .qf-sec { padding: var(--s-4); }
        .qf-foot { padding: var(--s-3) var(--s-4); }
        .answer-row { padding: var(--s-3); gap: var(--s-2); }
    }
    @media (prefers-reduced-motion: reduce) {
        .answer-row, .qf-ans-rm, .qf-switch-row, .qf-editor-box { transition: none; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$isEdit = !empty($question);
$selectedSubject = old('subject_id', $subjectId ?? '');
$selectedTopic = old('topic_id', $question->topic_id ?? '');
$selectedType = old('type', $question->type ?? 1);
$selectedMode = old('answer_mode', $question->answer_mode ?? 'exact');
$cancelUrl = base_url('/admin/questions' . ($subjectId ? '?subject_id=' . urlencode((string) $subjectId) : ''));
?>

<div class="qf">

<div class="page-head rise">
    <div>
        <div class="eyebrow">Bank Soal · <?= $isEdit ? 'ID #' . (int) $question->id : 'Butir Baru' ?></div>
        <h1><?= $isEdit ? 'Edit Butir Soal' : 'Tambah Soal Baru' ?></h1>
        <p class="sub">Susun teks pertanyaan, rumus matematika, gambar pendukung, serta kunci jawaban.</p>
    </div>
    <div class="actions">
        <a href="<?= $cancelUrl ?>" class="btn btn-ghost btn-sm">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Kembali ke Bank Soal
        </a>
    </div>
</div>

<?php if (session()->has('errors')): ?>
    <div class="alert alert-danger qf-alert rise" role="alert">
        <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
        <div>
            <p class="qf-alert-title">Periksa kembali isian formulir berikut:</p>
            <ul>
                <?php foreach ((array) session('errors') as $error): ?>
                    <li><?= esc($error) ?></li>
                <?php endforeach ?>
            </ul>
        </div>
    </div>
<?php endif ?>

<form id="questionForm" action="<?= base_url('/admin/questions/' . ($question ? 'update/' . (int) $question->id : 'store')) ?>" method="POST">
    <?= csrf_field() ?>

    <div class="qf-grid">
        <!-- Workspace Kiri (8fr): Editor Pertanyaan, Pilihan Jawaban, Penjelasan + Footer Aksi -->
        <div class="qf-surface rise" style="--d:60ms">

            <!-- Section 1: Teks Pertanyaan -->
            <section class="qf-sec" aria-labelledby="secQuestionTitle">
                <div class="qf-sec-head">
                    <div>
                        <div class="qf-kicker"><i class="bi bi-pencil-square" aria-hidden="true"></i> Konten Soal</div>
                        <h2 class="qf-sec-title" id="secQuestionTitle">Teks Pertanyaan</h2>
                    </div>
                </div>

                <div class="qf-editor-box">
                    <div id="editor-description" style="min-height: 200px;"><?= old('description', $question->description ?? '') ?></div>
                    <div class="image-limit-hint">
                        <i class="bi bi-info-circle" aria-hidden="true"></i>
                        <span>Gambar otomatis dikecilkan jika lebih dari 1920px. Maksimal upload: 5 MB (JPG, PNG, GIF, WebP).</span>
                    </div>
                </div>
                <textarea style="display: none;" id="description" name="description"><?= old('description', $question->description ?? '') ?></textarea>
            </section>

            <!-- Section 2: Pilihan Jawaban (#answers-card dipertahankan untuk selector JS) -->
            <section class="qf-sec" id="answers-card" aria-labelledby="secAnswersTitle">
                <div class="qf-sec-head">
                    <div>
                        <div class="qf-kicker"><i class="bi bi-list-check" aria-hidden="true"></i> Kunci &amp; Opsi</div>
                        <h2 class="qf-sec-title" id="secAnswersTitle">Pilihan Jawaban</h2>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary qf-add-btn" onclick="addAnswerRow()">
                        <i class="bi bi-plus-lg" aria-hidden="true"></i> Tambah Opsi
                    </button>
                </div>

                <div class="qf-answers-wrap" id="answers-container">
                    <!-- Placeholder Jawaban (Di-render via JS tergantung tipe) -->
                </div>
            </section>

            <!-- Section 3: Penjelasan (Opsional) -->
            <section class="qf-sec" aria-labelledby="secExplanationTitle">
                <div class="qf-sec-head">
                    <div>
                        <div class="qf-kicker"><i class="bi bi-lightbulb" aria-hidden="true"></i> Pembahasan</div>
                        <h2 class="qf-sec-title" id="secExplanationTitle">Penjelasan Jawaban <span class="qf-opt">(opsional)</span></h2>
                        <p class="qf-sec-desc">Penjelasan ini dapat ditampilkan kepada siswa setelah ujian selesai.</p>
                    </div>
                </div>

                <div class="qf-editor-box">
                    <div id="editor-explanation" style="min-height: 140px;"><?= old('explanation', $question->explanation ?? '') ?></div>
                </div>
                <textarea style="display: none;" id="explanation" name="explanation"><?= old('explanation', $question->explanation ?? '') ?></textarea>
            </section>

            <!-- Footer aksi menyatu pada workspace: tepat 1 CTA primer -->
            <footer class="qf-foot">
                <span class="qf-foot-note">Pastikan subjek dan kunci jawaban sudah sesuai sebelum menyimpan.</span>
                <div class="qf-foot-actions">
                    <a href="<?= $cancelUrl ?>" class="btn btn-ghost">Batal</a>
                    <button type="submit" class="btn btn-accent">
                        <i class="bi bi-check2" aria-hidden="true"></i> Simpan Soal
                    </button>
                </div>
            </footer>
        </div>

        <!-- Inspector Kanan (4fr): Pengaturan Soal & Status Publikasi -->
        <aside class="qf-rail rise" style="--d:120ms" aria-label="Pengaturan soal">
            <div class="qf-surface">
                <div class="qf-sec">
                    <div class="qf-sec-head">
                        <div>
                            <div class="qf-kicker"><i class="bi bi-sliders" aria-hidden="true"></i> Metadata</div>
                            <h2 class="qf-sec-title">Pengaturan Soal</h2>
                        </div>
                    </div>

                    <div class="qf-rail-fields">
                        <div>
                            <label class="form-label" for="subject_id">Subjek / Mata Pelajaran <span class="qf-req">*</span></label>
                            <select class="form-select" name="subject_id" id="subject_id" required>
                                <option value="">-- Pilih Subjek --</option>
                                <?php foreach ($subjectsByModule as $moduleName => $subjects): ?>
                                    <optgroup label="<?= esc($moduleName) ?>">
                                        <?php foreach ($subjects as $sub): ?>
                                            <option value="<?= (int) $sub->id ?>" <?= $selectedSubject == $sub->id ? 'selected' : '' ?>>
                                                <?= esc($sub->name) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="form-label" for="topic_id">Topik / Bab <span class="qf-opt">(opsional)</span></label>
                            <select class="form-select" name="topic_id" id="topic_id">
                                <option value="">Tanpa Topik (Umum)</option>
                                <?php foreach (($topics ?? []) as $t): ?>
                                    <option value="<?= (int) $t->id ?>" <?= $selectedTopic == $t->id ? 'selected' : '' ?>>
                                        <?= esc($t->name) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="qf-hint">Pilih bab/kompetensi agar soal masuk ke pengelompokan topik.</div>
                        </div>

                        <div>
                            <label class="form-label" for="question_type">Tipe Soal <span class="qf-req">*</span></label>
                            <select class="form-select" name="type" id="question_type" onchange="renderAnswerUI()" required>
                                <option value="1" <?= $selectedType == 1 ? 'selected' : '' ?>>Pilihan Ganda (1 Benar)</option>
                                <option value="2" <?= $selectedType == 2 ? 'selected' : '' ?>>Pilihan Ganda (Banyak Benar)</option>
                                <option value="3" <?= $selectedType == 3 ? 'selected' : '' ?>>Esai / Isian Singkat</option>
                                <option value="4" <?= $selectedType == 4 ? 'selected' : '' ?>>Menjodohkan (Pasangan)</option>
                                <option value="5" <?= $selectedType == 5 ? 'selected' : '' ?>>Pilihan Ganda Kompleks (Benar/Salah)</option>
                            </select>
                        </div>

                        <div id="answer_mode_wrap" style="display:none">
                            <label class="form-label" for="answer_mode">Cara Penilaian <span class="qf-req">*</span></label>
                            <select class="form-select" name="answer_mode" id="answer_mode" onchange="renderAnswerUI()">
                                <option value="exact" <?= $selectedMode === 'manual' ? '' : 'selected' ?>>Isian Singkat — dinilai otomatis</option>
                                <option value="manual" <?= $selectedMode === 'manual' ? 'selected' : '' ?>>Esai — dikoreksi guru</option>
                            </select>
                            <div class="qf-hint">Isian singkat dicocokkan persis. Esai menunggu koreksi guru dan tidak dinilai mesin.</div>
                        </div>

                        <div>
                            <label class="form-label" for="difficulty">Tingkat Kesulitan (1–10) <span class="qf-req">*</span></label>
                            <input type="number" class="form-control" id="difficulty" name="difficulty" min="1" max="10"
                                   value="<?= esc(old('difficulty', $question->difficulty ?? 1)) ?>" required>
                        </div>
                    </div>
                </div>
            </div>

            <div class="qf-surface qf-side-pad">
                <label class="qf-switch-row" for="is_enabled">
                    <div>
                        <span class="qf-switch-title">Soal Aktif</span>
                        <span class="qf-switch-sub">Dapat dipilih untuk paket ujian dan ditampilkan kepada peserta.</span>
                    </div>
                    <span class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_enabled" name="is_enabled" value="1"
                               <?= old('is_enabled', $question->is_enabled ?? '1') == '1' ? 'checked' : '' ?>>
                    </span>
                </label>
            </div>
        </aside>
    </div>
</form>

</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('vendor/jquery/jquery-3.6.0.min.js') ?>"></script>
<script src="<?= base_url('vendor/katex/katex.min.js') ?>"></script>
<script src="<?= base_url('vendor/quill/quill.js') ?>"></script>
<script>
    $(document).ready(function() {
        // ── Dropdown dinamis Topik/Bab: isi ulang sesuai subjek terpilih ──
        const topicSelect = document.getElementById('topic_id');
        function escapeHtml(s) {
            return String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        }
        function loadTopics(subjectId, keepSelection) {
            const prev = keepSelection ? topicSelect.value : '';
            topicSelect.innerHTML = '<option value="">Tanpa Topik (Umum)</option>';
            if (!subjectId) return;
            fetch('<?= base_url('/admin/questions/topics') ?>?subject_id=' + subjectId)
                .then(r => r.json())
                .then(topics => {
                    topics.forEach(t => {
                        const opt = document.createElement('option');
                        opt.value = t.id;
                        opt.textContent = t.name;
                        topicSelect.appendChild(opt);
                    });
                    if (prev && [...topicSelect.options].some(o => o.value === prev)) {
                        topicSelect.value = prev;
                    }
                })
                .catch(() => {});
        }
        document.getElementById('subject_id').addEventListener('change', function() {
            loadTopics(this.value, false);
        });

        // Simpan ukuran sebagai inline style agar tetap tampil di luar editor.
        const fontSizes = <?= json_encode(array_map(static fn ($size) => $size . 'px', \App\Libraries\Import\WordImporter::FONT_SIZES)) ?>;
        const SizeStyle = Quill.import('attributors/style/size');
        SizeStyle.whitelist = fontSizes;
        Quill.register(SizeStyle, true);
        Quill.register(Quill.import('attributors/style/direction'), true);
        Quill.register(Quill.import('attributors/style/align'), true);

        // Quill Toolbar configuration
        const toolbarOptions = [
            [{ 'size': [false, ...fontSizes] }],
            [{ 'header': [1, 2, 3, false] }],
            ['bold', 'italic', 'underline', 'strike'],
            [{ 'color': [] }, { 'background': [] }],
            [{ 'script': 'sub'}, { 'script': 'super' }],
            [{ 'list': 'ordered'}, { 'list': 'bullet' }],
            [{ 'indent': '-1'}, { 'indent': '+1' }],
            [{ 'direction': 'rtl' }, { 'align': [] }],
            ['link', 'image', 'video', 'formula'],
            ['clean']
        ];

        // ── Guard Pelindung Konten Kaya (<math> & <table>) dari perataan Quill 1.x ──
        function hasProtectedRichContent(html) {
            return /<(?:math|table)\b/i.test(String(html || ''));
        }

        const rawInitialDesc = $('#description').val() || '';
        const rawInitialExpl = $('#explanation').val() || '';
        const richGuardState = {
            description: {
                mode: hasProtectedRichContent(rawInitialDesc) ? 'locked' : 'quill',
                originalHtml: rawInitialDesc,
                rawEditorEl: null,
            },
            explanation: {
                mode: hasProtectedRichContent(rawInitialExpl) ? 'locked' : 'quill',
                originalHtml: rawInitialExpl,
                rawEditorEl: null,
            },
        };

        // Kosongkan div target sebelum inisialisasi Quill bila mode locked aktif
        // agar Parchment Quill 1.x tidak merusak struktur <math> atau <table colspan/rowspan>.
        if (richGuardState.description.mode === 'locked') {
            document.getElementById('editor-description').innerHTML = '';
        }
        if (richGuardState.explanation.mode === 'locked') {
            document.getElementById('editor-explanation').innerHTML = '';
        }

        // Initialize Quill editors
        const quillDescription = new Quill('#editor-description', {
            theme: 'snow',
            modules: {
                toolbar: toolbarOptions
            }
        });

        const quillExplanation = new Quill('#editor-explanation', {
            theme: 'snow',
            modules: {
                toolbar: toolbarOptions
            }
        });

        function mountRichContentGuard(fieldKey, editorId, quillInstance) {
            const state = richGuardState[fieldKey];
            if (state.mode !== 'locked') return;

            const editorEl = document.getElementById(editorId);
            if (!editorEl) return;
            const prevToolbar = editorEl.previousElementSibling;
            const setQuillVisible = (visible) => {
                if (prevToolbar && prevToolbar.classList && prevToolbar.classList.contains('ql-toolbar')) {
                    prevToolbar.style.display = visible ? '' : 'none';
                }
                editorEl.style.display = visible ? '' : 'none';
            };
            setQuillVisible(false);

            const wrapper = document.createElement('div');
            wrapper.className = 'p-3 border-bottom bg-light rich-content-guard';
            wrapper.dataset.field = fieldKey;

            const notice = document.createElement('div');
            notice.className = 'd-flex flex-wrap justify-content-between align-items-center gap-2 mb-2';
            notice.innerHTML = `
                <div class="small text-dark">
                    <i class="bi bi-shield-check text-primary me-1"></i>
                    <strong>Pratinjau Konten Kaya Terkunci:</strong> Rumus <code>&lt;math&gt;</code> / tabel terstruktur dipertahankan utuh saat menyimpan perubahan opsi atau pengaturan.
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary btn-toggle-raw-html">
                        <i class="bi bi-code-slash me-1"></i>Edit HTML
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-warning btn-unlock-quill">
                        <i class="bi bi-unlock me-1"></i>Buka Editor Visual
                    </button>
                </div>
            `;

            const previewBox = document.createElement('div');
            previewBox.className = 'p-3 bg-white border rounded rich-guard-preview';
            previewBox.innerHTML = state.originalHtml;

            const rawEditor = document.createElement('textarea');
            rawEditor.className = 'form-control font-monospace small mt-2';
            rawEditor.rows = 6;
            rawEditor.style.display = 'none';
            rawEditor.value = state.originalHtml;
            state.rawEditorEl = rawEditor;

            rawEditor.addEventListener('input', function() {
                previewBox.innerHTML = rawEditor.value;
            });

            notice.querySelector('.btn-toggle-raw-html').addEventListener('click', function() {
                if (state.mode === 'locked') {
                    state.mode = 'raw';
                    rawEditor.style.display = '';
                    this.classList.replace('btn-outline-secondary', 'btn-secondary');
                    this.innerHTML = '<i class="bi bi-eye me-1"></i>Kunci Pratinjau';
                } else if (state.mode === 'raw') {
                    state.originalHtml = rawEditor.value;
                    state.mode = 'locked';
                    rawEditor.style.display = 'none';
                    this.classList.replace('btn-secondary', 'btn-outline-secondary');
                    this.innerHTML = '<i class="bi bi-code-slash me-1"></i>Edit HTML';
                }
            });

            notice.querySelector('.btn-unlock-quill').addEventListener('click', async function() {
                const res = await Swal.fire({
                    icon: 'warning',
                    title: 'Buka di Editor Visual?',
                    text: 'Editor visual (Quill) tidak mendukung tag <math> dan <table colspan/rowspan>. Membukanya akan meratakan rumus atau struktur tabel saat disimpan.',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Buka & Ratakan',
                    cancelButtonText: 'Batal'
                });
                if (!res.isConfirmed) return;
                const currentHtml = state.mode === 'raw' ? rawEditor.value : state.originalHtml;
                state.mode = 'quill';
                wrapper.remove();
                setQuillVisible(true);
                quillInstance.clipboard.dangerouslyPasteHTML(currentHtml);
            });

            wrapper.appendChild(notice);
            wrapper.appendChild(previewBox);
            wrapper.appendChild(rawEditor);
            editorEl.parentNode.insertBefore(wrapper, editorEl);
        }

        mountRichContentGuard('description', 'editor-description', quillDescription);
        mountRichContentGuard('explanation', 'editor-explanation', quillExplanation);

        // Reusable upload function
        async function uploadImageFile(file, quill) {
            const maxSizeMB = 5;
            const fileSizeMB = file.size / (1024 * 1024);

            if (fileSizeMB > maxSizeMB) {
                Swal.fire({
                    icon: 'error',
                    title: 'File Terlalu Besar',
                    text: `Ukuran file ${fileSizeMB.toFixed(1)} MB melebihi batas maksimal ${maxSizeMB} MB. Silakan kompres gambar terlebih dahulu.`,
                    confirmButtonText: 'OK'
                });
                return;
            }

            const formData = new FormData();
            formData.append('image', file);

            const csrfName = '<?= csrf_token() ?>';
            let csrfHash = '<?= csrf_hash() ?>';
            formData.append(csrfName, csrfHash);

            const Toast = Swal.mixin({
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000,
                timerProgressBar: true
            });

            Toast.fire({ icon: 'info', title: 'Mengunggah gambar...' });

            try {
                const res = await $.ajax({
                    url: '<?= base_url('/admin/questions/upload-image') ?>',
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    dataType: 'json'
                });

                if (res.status === 'success' && res.url) {
                    const range = quill.getSelection(true);
                    quill.insertEmbed(range.index, 'image', res.url);
                    quill.setSelection(range.index + 1);
                    Toast.fire({ icon: 'success', title: 'Gambar berhasil diunggah' });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal Mengunggah',
                        text: res.message || 'Terjadi kesalahan saat mengunggah gambar.',
                        confirmButtonText: 'OK'
                    });
                }
            } catch (err) {
                console.error(err);
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: 'Terjadi kesalahan saat mengunggah gambar. Pastikan koneksi internet stabil.',
                    confirmButtonText: 'OK'
                });
            }
        }

        // Setup image upload handler for Quill (server-side URL uploads)
        function setupImageUpload(quill) {
            const toolbar = quill.getModule('toolbar');

            // 1. Toolbar button handler
            toolbar.addHandler('image', function() {
                const input = document.createElement('input');
                input.setAttribute('type', 'file');
                input.setAttribute('accept', 'image/*');
                input.click();
                input.onchange = () => {
                    const file = input.files[0];
                    if (file) uploadImageFile(file, quill);
                };
            });

            // 2. Intercept Paste (Ctrl+V)
            quill.root.addEventListener('paste', function(e) {
                if (e.clipboardData && e.clipboardData.items) {
                    const items = e.clipboardData.items;
                    for (let i = 0; i < items.length; i++) {
                        if (items[i].type.indexOf('image') !== -1) {
                            e.preventDefault();
                            const file = items[i].getAsFile();
                            uploadImageFile(file, quill);
                            return;
                        }
                    }
                }
            });

            // 3. Intercept Drop
            quill.root.addEventListener('drop', function(e) {
                if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
                    const file = e.dataTransfer.files[0];
                    if (file.type.indexOf('image') !== -1) {
                        e.preventDefault();
                        uploadImageFile(file, quill);
                        return;
                    }
                }
            });
        }

        setupImageUpload(quillDescription);
        setupImageUpload(quillExplanation);

        // Dirty-form guard: lindungi ketikan guru dari salah klik navigasi/tutup tab
        let qfDirty = false;
        let qfSubmitting = false;
        if (typeof quillDescription.on === 'function') {
            quillDescription.on('text-change', function(_d, _o, src) { if (src === 'user') qfDirty = true; });
        }
        if (typeof quillExplanation.on === 'function') {
            quillExplanation.on('text-change', function(_d, _o, src) { if (src === 'user') qfDirty = true; });
        }
        const qfFormEl = document.getElementById('questionForm');
        if (qfFormEl && typeof qfFormEl.addEventListener === 'function') {
            qfFormEl.addEventListener('input', function() { qfDirty = true; });
            qfFormEl.addEventListener('change', function() { qfDirty = true; });
        }
        if (typeof window !== 'undefined' && typeof window.addEventListener === 'function') {
            window.addEventListener('beforeunload', function(e) {
                if (qfDirty && !qfSubmitting) {
                    e.preventDefault();
                    e.returnValue = '';
                }
            });
        }

        // Initialize answers UI
        renderAnswerUI();

        // Hook for form submission to copy Quill content & handle Type 4/5
        $('form').on('submit', function(e) {
            qfSubmitting = true;
            if (typeof setTimeout === 'function') {
                setTimeout(function() { if (typeof e.isDefaultPrevented === 'function' && e.isDefaultPrevented()) qfSubmitting = false; }, 0);
            }

            function resolveProtectedEditorValue(fieldKey, quillInstance) {
                const state = richGuardState[fieldKey];
                let html = '';
                if (state.mode === 'locked') {
                    html = state.originalHtml;
                } else if (state.mode === 'raw' && state.rawEditorEl) {
                    html = state.rawEditorEl.value;
                } else {
                    html = quillInstance.root.innerHTML;
                }
                return html.trim() === '<p><br></p>' ? '' : html;
            }

            // Get HTML from protected state or Quill and clean empty editor values
            let descHtml = resolveProtectedEditorValue('description', quillDescription);
            let explHtml = resolveProtectedEditorValue('explanation', quillExplanation);

            if (descHtml === '') {
                e.preventDefault();
                Swal.fire('Validasi Gagal', 'Teks pertanyaan tidak boleh kosong!', 'warning');
                return false;
            }

            $('#description').val(descHtml);
            $('#explanation').val(explHtml);

            const type = parseInt($('#question_type').val());
            if (type === 1 || type === 2) {
                $('#answers-container .pg-answer').each(function() {
                    const original = this.dataset.originalHtml;
                    if (this.value === this.dataset.originalText) {
                        this.value = original;
                    } else if (this.dataset.answerFormat === 'plain') {
                        const parsed = new DOMParser().parseFromString(original, 'text/html');
                        const wrapper = parsed.body.firstElementChild;
                        if (wrapper) {
                            wrapper.textContent = this.value;
                            this.value = wrapper.outerHTML;
                        } else {
                            this.value = escapeAnswerValue(this.value);
                        }
                    }
                });
            }
            if (type === 4 || type === 5) {
                $('.matching-hidden').remove();
                $('#answers-container .answer-row').each(function(i) {
                    let left = $(this).find('.match-left').val();
                    let right = '';
                    if (type === 4) {
                        right = $(this).find('.match-right').val();
                    } else if (type === 5) {
                        right = $(this).find('input[type="radio"]:checked').val() || 'Benar';
                    }
                    let combined = left + '|::|' + right;
                    $('<input>', { type: 'hidden', name: `answers[${i}]`, value: combined, class: 'matching-hidden' }).appendTo(this);
                    $('<input>', { type: 'hidden', name: 'correct_answers[]', value: i, class: 'matching-hidden' }).appendTo(this);
                });
            }
        });
    });

    // Existing Answers from PHP to JS
    const existingAnswers = <?= json_encode($answers ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    let answerCount = existingAnswers.length > 0 ? existingAnswers.length : 4;

    function escapeAnswerValue(value) {
        return String(value).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    function editableAnswer(html) {
        const parsed = new DOMParser().parseFromString(html, 'text/html');
        const wrapper = parsed.body.firstElementChild;
        const plain = !wrapper || (parsed.body.childNodes.length === 1 && wrapper.tagName === 'DIV' && wrapper.children.length === 0);
        return { text: plain ? parsed.body.textContent : html, format: plain ? 'plain' : 'html' };
    }

    function renderAnswerUI() {
        const type = parseInt($('#question_type').val());
        const container = $('#answers-container');

        $('#answer_mode_wrap').toggle(type === 3);

        if (type === 3) {
            let desc = '';
            let id = '';
            if (existingAnswers[0]) {
                desc = existingAnswers[0].description;
                id = existingAnswers[0].id;
            }

            const manual = $('#answer_mode').val() === 'manual';
            const safeDesc = escapeAnswerValue(desc);

            container.html(manual ? `
                <div class="qf-essay-box">
                    <h3 class="qf-essay-title"><i class="bi bi-pencil-square" style="color: var(--brand-color);" aria-hidden="true"></i>Rambu-rambu Jawaban</h3>
                    <p class="qf-essay-desc">Acuan Anda saat mengoreksi. Tidak dipakai untuk menilai otomatis, dan tidak ditampilkan ke siswa saat ujian.</p>
                    <input type="hidden" name="correct_answers[]" value="0">
                    <input type="hidden" name="answer_ids[0]" value="${id}">
                    <textarea class="form-control" name="answers[0]" rows="4" placeholder="Poin-poin yang diharapkan muncul di jawaban siswa...">${safeDesc}</textarea>
                </div>
            ` : `
                <div class="qf-essay-box">
                    <h3 class="qf-essay-title"><i class="bi bi-key" style="color: var(--ok);" aria-hidden="true"></i>Kunci Jawaban Persis (Isian Singkat)</h3>
                    <p class="qf-essay-desc">Jawaban siswa harus persis sama (mengabaikan huruf besar/kecil dan spasi berlebih) untuk dianggap benar. Untuk jawaban yang bisa ditulis bermacam-macam, pakai mode Esai.</p>
                    <input type="hidden" name="correct_answers[]" value="0">
                    <input type="hidden" name="answer_ids[0]" value="${id}">
                    <input type="text" class="form-control" name="answers[0]" value="${safeDesc}" placeholder="Ketik kunci jawaban di sini..." required>
                </div>
            `);
            $('#answers-card .btn-outline-primary').hide();
            return;
        } else if (type === 5) {
            $('#answers-card .btn-outline-primary').show();
            let html = `
                <div class="qf-mode-banner">
                    <i class="bi bi-info-circle" aria-hidden="true"></i>
                    <span>Masukkan daftar pernyataan dan tentukan kunci jawabannya (Benar atau Salah).</span>
                </div>
            `;

            const loops = Math.max(answerCount, existingAnswers.length > 0 ? existingAnswers.length : 3);
            for (let i = 0; i < loops; i++) {
                let left = ''; let right = 'Benar';
                if (existingAnswers[i]) {
                    let parts = existingAnswers[i].description.split('|::|');
                    left = parts[0] || ''; right = parts[1] || 'Benar';
                }
                html += `
                    <div class="answer-row" id="ans-row-${i}">
                        <div class="qf-ans-body row g-3 align-items-end">
                            <div class="col-md-8">
                                <label class="form-label" for="match_left_${i}">Pernyataan</label>
                                <input type="text" id="match_left_${i}" class="form-control match-left" value="${escapeAnswerValue(left)}" dir="auto" placeholder="Contoh: Matahari terbit dari timur" required>
                            </div>
                            <div class="col-md-4">
                                <span class="form-label d-block">Kunci Jawaban</span>
                                <div class="qf-bs-group" role="group" aria-label="Kunci benar atau salah">
                                    <input type="radio" class="btn-check" name="bs_key_${i}" id="bs_benar_${i}" value="Benar" ${right === 'Benar' ? 'checked' : ''}>
                                    <label class="btn btn-outline-success" for="bs_benar_${i}">Benar</label>

                                    <input type="radio" class="btn-check" name="bs_key_${i}" id="bs_salah_${i}" value="Salah" ${right === 'Salah' ? 'checked' : ''}>
                                    <label class="btn btn-outline-danger" for="bs_salah_${i}">Salah</label>
                                </div>
                            </div>
                        </div>
                        <button type="button" class="qf-ans-rm mt-3" title="Hapus baris" aria-label="Hapus pernyataan" onclick="$('#ans-row-${i}').remove()"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                    </div>
                `;
            }
            container.html(html);
            answerCount = loops;
            return;
        } else if (type === 4) {
            $('#answers-card .btn-outline-primary').show();
            let html = `
                <div class="qf-mode-banner">
                    <i class="bi bi-info-circle" aria-hidden="true"></i>
                    <span>Masukkan pasangan yang benar. Saat ujian, sistem otomatis mengacak jawaban Kanan.</span>
                </div>
            `;

            const loops = Math.max(answerCount, existingAnswers.length > 0 ? existingAnswers.length : 3);
            for (let i = 0; i < loops; i++) {
                let left = ''; let right = '';
                if (existingAnswers[i]) {
                    let parts = existingAnswers[i].description.split('|::|');
                    left = parts[0] || ''; right = parts[1] || '';
                }
                html += `
                    <div class="answer-row" id="ans-row-${i}">
                        <div class="qf-ans-body row g-2">
                            <div class="col-md-6">
                                <label class="form-label" for="match_left_${i}">Kiri (Premis)</label>
                                <input type="text" id="match_left_${i}" class="form-control match-left" value="${escapeAnswerValue(left)}" dir="auto" placeholder="Contoh: Ibukota Indonesia" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="match_right_${i}">Kanan (Jawaban)</label>
                                <input type="text" id="match_right_${i}" class="form-control match-right" value="${escapeAnswerValue(right)}" dir="auto" placeholder="Contoh: Jakarta" required>
                            </div>
                        </div>
                        <button type="button" class="qf-ans-rm mt-3" title="Hapus pasangan" aria-label="Hapus pasangan" onclick="$('#ans-row-${i}').remove()"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                    </div>
                `;
            }
            container.html(html);
            answerCount = loops;
            return;
        }

        $('#answers-card .btn-outline-primary').show();

        let html = '';
        const inputType = (type === 2) ? 'checkbox' : 'radio';
        const loops = Math.max(answerCount, existingAnswers.length > 0 ? existingAnswers.length : 4);

        for (let i = 0; i < loops; i++) {
            let desc = '';
            let isCorrect = false;
            let id = '';

            if (existingAnswers[i]) {
                desc = existingAnswers[i].description;
                isCorrect = existingAnswers[i].is_correct == 1;
                id = existingAnswers[i].id;
            }

            const editable = editableAnswer(desc);

            html += `
                <div class="answer-row" id="ans-row-${i}">
                    <div class="qf-ans-check">
                        <input class="form-check-input" type="${inputType}" name="correct_answers[]" value="${i}" ${isCorrect ? 'checked' : ''} aria-label="Tandai opsi ${i + 1} sebagai jawaban benar">
                    </div>
                    <div class="qf-ans-body">
                        <input type="hidden" name="answer_ids[${i}]" value="${id}">
                        <input type="text" class="form-control pg-answer" name="answers[${i}]" value="${escapeAnswerValue(editable.text)}" data-original-html="${escapeAnswerValue(desc)}" data-original-text="${escapeAnswerValue(editable.text)}" data-answer-format="${editable.format}" dir="auto" placeholder="Ketik pilihan jawaban..." required>
                    </div>
                    <button type="button" class="qf-ans-rm" title="Hapus opsi" aria-label="Hapus opsi ${i + 1}" onclick="$('#ans-row-${i}').remove()"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                </div>
            `;
        }

        container.html(html);
        answerCount = loops;
    }

    function addAnswerRow() {
        const type = parseInt($('#question_type').val());
        if (type === 3) return;

        const i = answerCount++;
        let html = '';

        if (type === 4) {
            html = `
                <div class="answer-row" id="ans-row-${i}">
                    <div class="qf-ans-body row g-2">
                        <div class="col-md-6">
                            <label class="form-label" for="match_left_${i}">Kiri (Premis)</label>
                            <input type="text" id="match_left_${i}" class="form-control match-left" dir="auto" placeholder="Contoh: Ibukota Indonesia" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="match_right_${i}">Kanan (Jawaban)</label>
                            <input type="text" id="match_right_${i}" class="form-control match-right" dir="auto" placeholder="Contoh: Jakarta" required>
                        </div>
                    </div>
                    <button type="button" class="qf-ans-rm mt-3" title="Hapus pasangan" aria-label="Hapus pasangan" onclick="$('#ans-row-${i}').remove()"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                </div>
            `;
        } else if (type === 5) {
            html = `
                <div class="answer-row" id="ans-row-${i}">
                    <div class="qf-ans-body row g-3 align-items-end">
                        <div class="col-md-8">
                            <label class="form-label" for="match_left_${i}">Pernyataan</label>
                            <input type="text" id="match_left_${i}" class="form-control match-left" dir="auto" placeholder="Ketik pernyataan baru..." required>
                        </div>
                        <div class="col-md-4">
                            <span class="form-label d-block">Kunci Jawaban</span>
                            <div class="qf-bs-group" role="group" aria-label="Kunci benar atau salah">
                                <input type="radio" class="btn-check" name="bs_key_${i}" id="bs_benar_${i}" value="Benar" checked>
                                <label class="btn btn-outline-success" for="bs_benar_${i}">Benar</label>

                                <input type="radio" class="btn-check" name="bs_key_${i}" id="bs_salah_${i}" value="Salah">
                                <label class="btn btn-outline-danger" for="bs_salah_${i}">Salah</label>
                            </div>
                        </div>
                    </div>
                    <button type="button" class="qf-ans-rm mt-3" title="Hapus baris" aria-label="Hapus pernyataan" onclick="$('#ans-row-${i}').remove()"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                </div>
            `;
        } else {
            const inputType = (type === 2) ? 'checkbox' : 'radio';
            html = `
                <div class="answer-row" id="ans-row-${i}">
                    <div class="qf-ans-check">
                        <input class="form-check-input" type="${inputType}" name="correct_answers[]" value="${i}" aria-label="Tandai opsi ${i + 1} sebagai jawaban benar">
                    </div>
                    <div class="qf-ans-body">
                        <input type="hidden" name="answer_ids[${i}]" value="">
                        <input type="text" class="form-control pg-answer" name="answers[${i}]" data-original-html="" data-original-text="" data-answer-format="plain" dir="auto" placeholder="Ketik pilihan jawaban..." required>
                    </div>
                    <button type="button" class="qf-ans-rm" title="Hapus opsi" aria-label="Hapus opsi ${i + 1}" onclick="$('#ans-row-${i}').remove()"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                </div>
            `;
        }
        $('#answers-container').append(html);
    }
</script>
<?= $this->endSection() ?>
