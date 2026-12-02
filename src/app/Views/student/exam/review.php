<?= $this->extend('layouts/student') ?>

<?= $this->section('page_title') ?>Review: <?= esc($test->name) ?><?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       EXAM REVIEW — scoped tokens (aligned with student/dashboard)
       Spacing: 4 · 8 · 12 · 16 · 24 · 32 · 48
       Radius: card --rev-r · body pad 12px · opt = --rev-r - 8px (konsentris)
       ════════════════════════════════════════════════════════════ */
    .rev {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px; --s-7: 48px;
        --rev-r: calc(var(--custom-radius, 12px) + 4px);
        --rev-body-p: 12px;
        --rev-opt-r: max(4px, calc(var(--rev-r) - 8px));
        --rev-ctl-r: max(8px, calc(var(--rev-r) - 6px));
        --rev-ink: var(--text-primary, var(--color-text, #131517));
        --rev-ink-2: var(--text-secondary, #5c626a);
        --rev-ink-3: var(--color-text-muted, #8a9099);
        --rev-line: var(--border-color, #e6e8ea);
        --rev-line-strong: var(--border-strong, #d7dade);
        --rev-soft: var(--bg-body, var(--color-background, #f3f4f6));
        --rev-surface: var(--bg-surface, var(--color-surface, #ffffff));
        --rev-ok: var(--ok, #15803d);
        --rev-ok-soft: var(--ok-soft, rgba(21, 128, 61, 0.12));
        --rev-danger: var(--danger, #b91c1c);
        --rev-danger-soft: var(--danger-soft, rgba(185, 28, 28, 0.12));
        --rev-warn: var(--warn, #a16207);
        --rev-warn-soft: var(--warn-soft, rgba(161, 98, 7, 0.12));
        --rev-info: var(--info, #0369a1);
        --rev-info-soft: var(--info-soft, rgba(3, 105, 161, 0.12));
        --rev-brand-soft: rgba(var(--color-primary-rgb), 0.10);
        --rev-shadow: 0 0 0 1px var(--rev-line), 0 1px 2px rgba(16, 24, 40, 0.05), 0 12px 28px -20px rgba(16, 24, 40, 0.20);
        --rev-ease: cubic-bezier(0.16, 1, 0.3, 1);
        max-width: 920px;
        margin: var(--s-4) auto var(--s-6);
        display: flex;
        flex-direction: column;
        gap: var(--s-4);
    }
    .rev .num { font-variant-numeric: tabular-nums; }

    /* Header tanpa gradient dekoratif */
    .rev-header {
        background: var(--rev-surface);
        border-radius: var(--rev-r);
        box-shadow: var(--rev-shadow);
        padding: var(--s-5) var(--s-6);
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: var(--s-4);
        overflow: clip;
    }
    .rev-eyebrow {
        font-size: 0.75rem;
        font-weight: 700;
        line-height: 1.3;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--color-primary);
        margin: 0 0 var(--s-1);
    }
    .rev-title {
        font-size: clamp(1.25rem, 1.05rem + 0.8vw, 1.625rem);
        font-weight: 700;
        line-height: 1.2;
        letter-spacing: -0.02em;
        color: var(--rev-ink);
        margin: 0;
    }

    /* Ringkasan statistik hairline-divided */
    .rev-summary {
        background: var(--rev-surface);
        border-radius: var(--rev-r);
        box-shadow: var(--rev-shadow);
        padding: var(--s-3) var(--s-4);
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: var(--s-2);
    }
    .rev-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 28px;
        padding-inline: 10px 12px;
        border-radius: 9999px;
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1;
        font-variant-numeric: tabular-nums;
        background: var(--rev-soft);
        color: var(--rev-ink-2);
    }
    .rev-chip.is-ok { background: var(--rev-ok-soft); color: var(--rev-ok); }
    .rev-chip.is-danger { background: var(--rev-danger-soft); color: var(--rev-danger); }
    .rev-chip.is-info { background: var(--rev-info-soft); color: var(--rev-info); }
    .rev-chip.is-warn { background: var(--rev-warn-soft); color: var(--rev-warn); }

    /* Kartu soal */
    .rev-list {
        display: flex;
        flex-direction: column;
        gap: var(--s-3);
    }
    .rev-q-card {
        background: var(--rev-surface);
        border-radius: var(--rev-r);
        box-shadow: var(--rev-shadow);
        overflow: clip;
        transition: box-shadow 0.15s var(--rev-ease);
    }
    .rev-q-card:hover {
        box-shadow: 0 0 0 1px var(--rev-line-strong), 0 1px 2px rgba(16, 24, 40, 0.06), 0 14px 28px -20px rgba(16, 24, 40, 0.24);
    }
    .rev-q-header {
        display: flex;
        align-items: center;
        gap: var(--s-3);
        width: 100%;
        padding: var(--s-3) var(--s-4);
        border: 0;
        background: transparent;
        text-align: left;
        cursor: pointer;
        user-select: none;
    }
    .rev-q-header:focus-visible {
        outline: 3px solid rgba(var(--color-primary-rgb), 0.35);
        outline-offset: -3px;
    }
    .rev-q-num {
        width: 38px;
        height: 38px;
        border-radius: var(--rev-opt-r);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        font-size: 0.9375rem;
        font-variant-numeric: tabular-nums;
        flex-shrink: 0;
        background: var(--rev-soft);
        color: var(--rev-ink-2);
        border: 1px solid var(--rev-line);
    }
    .rev-q-num.correct { background: var(--rev-ok-soft); color: var(--rev-ok); border-color: rgba(21, 128, 61, 0.25); }
    .rev-q-num.wrong { background: var(--rev-danger-soft); color: var(--rev-danger); border-color: rgba(185, 28, 28, 0.25); }
    .rev-q-num.pending { background: var(--rev-info-soft); color: var(--rev-info); border-color: rgba(3, 105, 161, 0.25); }
    .rev-q-num.partial { background: var(--rev-warn-soft); color: var(--rev-warn); border-color: rgba(161, 98, 7, 0.25); }

    .rev-q-meta { flex: 1; min-width: 0; }
    .rev-q-type {
        font-size: 0.6875rem;
        font-weight: 700;
        line-height: 1.3;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--rev-ink-3);
    }
    .rev-q-preview {
        font-size: 0.875rem;
        line-height: 1.4;
        color: var(--rev-ink);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        max-width: 65ch;
    }

    .rev-score-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        height: 26px;
        padding-inline: 10px 12px;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 700;
        line-height: 1;
        font-variant-numeric: tabular-nums;
        flex-shrink: 0;
        background: var(--rev-soft);
        color: var(--rev-ink-2);
    }
    .rev-score-badge.correct { background: var(--rev-ok-soft); color: var(--rev-ok); }
    .rev-score-badge.wrong { background: var(--rev-danger-soft); color: var(--rev-danger); }
    .rev-score-badge.pending { background: var(--rev-info-soft); color: var(--rev-info); }

    .rev-chevron {
        color: var(--rev-ink-3);
        transition: transform 0.2s var(--rev-ease);
        flex-shrink: 0;
    }
    .rev-q-header[aria-expanded="true"] .rev-chevron {
        transform: rotate(180deg);
    }

    .rev-q-body {
        padding: var(--s-1) var(--rev-body-p) var(--rev-body-p);
        border-top: 1px solid var(--rev-line);
        display: none;
    }
    .rev-q-body.open { display: block; padding-top: var(--rev-body-p); }

    .rev-q-text {
        background: var(--rev-soft);
        border: 1px solid var(--rev-line);
        border-radius: var(--rev-opt-r);
        padding: var(--s-4);
        margin-bottom: var(--s-3);
        font-size: 0.9375rem;
        line-height: 1.6;
        color: var(--rev-ink);
    }
    .rev-q-text img {
        max-width: 100%;
        height: auto;
        border-radius: max(4px, calc(var(--rev-opt-r) - 4px));
    }

    /* Opsi jawaban: kontainer netral, sinyal hijau/merah HANYA pada indikator & label kunci/jawaban */
    .rev-options {
        display: flex;
        flex-direction: column;
        gap: var(--s-2);
    }
    .rev-opt {
        display: flex;
        align-items: flex-start;
        gap: var(--s-3);
        padding: var(--s-3) var(--s-4);
        border-radius: var(--rev-opt-r);
        border: 1px solid var(--rev-line);
        background: var(--rev-surface);
    }
    .rev-opt.is-selected {
        border-color: var(--rev-line-strong);
        background: var(--rev-soft);
    }
    .rev-opt-icon {
        width: 26px;
        height: 26px;
        border-radius: 9999px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.8125rem;
        flex-shrink: 0;
        margin-top: 1px;
        background: var(--rev-soft);
        color: var(--rev-ink-3);
        border: 1px solid var(--rev-line);
    }
    .rev-opt.selected-correct .rev-opt-icon {
        background: var(--rev-ok);
        border-color: var(--rev-ok);
        color: #ffffff;
    }
    .rev-opt.selected-wrong .rev-opt-icon {
        background: var(--rev-danger);
        border-color: var(--rev-danger);
        color: #ffffff;
    }
    .rev-opt.correct-missed .rev-opt-icon {
        background: var(--rev-ok-soft);
        border-color: rgba(21, 128, 61, 0.35);
        color: var(--rev-ok);
    }
    .rev-opt.selected-neutral .rev-opt-icon {
        background: var(--rev-brand-soft);
        border-color: rgba(var(--color-primary-rgb), 0.35);
        color: var(--color-primary);
    }
    .rev-opt.selected-pending .rev-opt-icon {
        background: var(--rev-info-soft);
        border-color: rgba(3, 105, 161, 0.35);
        color: var(--rev-info);
    }

    .rev-opt-body { flex: 1; min-width: 0; }
    .rev-opt-text {
        font-size: 0.9375rem;
        line-height: 1.5;
        color: var(--rev-ink);
    }
    .rev-opt-text img { max-width: 100%; height: auto; border-radius: 6px; }
    .rev-opt-label {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        font-size: 0.75rem;
        font-weight: 700;
        line-height: 1.3;
        letter-spacing: 0.03em;
        text-transform: uppercase;
        margin-top: var(--s-1);
        color: var(--rev-ink-2);
    }
    .rev-opt-label.is-ok { color: var(--rev-ok); }
    .rev-opt-label.is-danger { color: var(--rev-danger); }
    .rev-opt-label.is-info { color: var(--rev-info); }
    .rev-opt-label.is-brand { color: var(--color-primary); }

    /* Tabel matching / true-false */
    .rev-table-wrap {
        border: 1px solid var(--rev-line);
        border-radius: var(--rev-opt-r);
        overflow: clip;
    }
    .rev-table {
        margin: 0;
        width: 100%;
    }
    .rev-table th,
    .rev-table td {
        padding: 10px 16px;
        font-size: 0.875rem;
        border-color: var(--rev-line);
        color: var(--rev-ink);
        vertical-align: middle;
    }
    .rev-table th {
        font-size: 0.75rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        color: var(--rev-ink-3);
        background: var(--rev-soft);
    }

    /* Buttons */
    .rev-actions {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        gap: var(--s-3);
        margin-top: var(--s-2);
    }
    .rev-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: var(--s-2);
        height: 48px;
        padding-inline: var(--s-5);
        border-radius: var(--rev-ctl-r);
        border: 1px solid transparent;
        font-size: 0.9375rem;
        font-weight: 600;
        line-height: 1;
        text-decoration: none;
        white-space: nowrap;
        cursor: pointer;
        transition: background-color 0.15s var(--rev-ease), border-color 0.15s var(--rev-ease), color 0.15s var(--rev-ease);
    }
    .rev-btn.is-sm { height: 40px; padding-inline: var(--s-4); font-size: 0.875rem; }
    .rev-btn.is-primary { background: var(--color-primary); color: #ffffff; }
    .rev-btn.is-primary:hover { background: var(--color-primary-dark); color: #ffffff; }
    .rev-btn.is-secondary { background: var(--rev-surface); border-color: var(--rev-line-strong); color: var(--rev-ink); }
    .rev-btn.is-secondary:hover { background: var(--rev-soft); color: var(--rev-ink); }
    .rev-btn:focus-visible { outline: 3px solid rgba(var(--color-primary-rgb), 0.35); outline-offset: 2px; }

    @media (max-width: 575.98px) {
        .rev { margin-top: var(--s-2); }
        .rev-header { padding: var(--s-4); }
        .rev-q-header { padding: var(--s-3); gap: var(--s-2); }
        .rev-q-body { padding-inline: var(--s-3); padding-bottom: var(--s-3); }
        .rev-actions .rev-btn { width: 100%; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="rev">

    <!-- Header -->
    <div class="rev-header">
        <div>
            <p class="rev-eyebrow"><i class="bi bi-journal-text me-1" aria-hidden="true"></i>Review Jawaban</p>
            <h1 class="rev-title"><?= esc($test->name) ?></h1>
        </div>
        <a href="<?= base_url('/student/results/view/' . $test->id) ?>" class="rev-btn is-secondary is-sm">
            <i class="bi bi-arrow-left" aria-hidden="true"></i> Kembali
        </a>
    </div>

    <!-- Summary -->
    <?php
        $summary     = \App\Libraries\QuestionScoreState::summarize($logs, $answers);
        $totalQ      = $summary['total'];
        $correctQ    = $summary['correct'];
        $wrongQ      = $summary['wrong'];
        $pendingQ    = $summary['pending'];
        $unansweredQ = $summary['unanswered'];
    ?>
    <div class="rev-summary">
        <span class="rev-chip">
            <i class="bi bi-list-ol" aria-hidden="true"></i> <span class="num"><?= (int) $totalQ ?></span> Soal
        </span>
        <?php if (!empty($showScore)): ?>
            <span class="rev-chip is-ok">
                <i class="bi bi-check-circle" aria-hidden="true"></i> <span class="num"><?= (int) $correctQ ?></span> Benar
            </span>
            <span class="rev-chip is-danger">
                <i class="bi bi-x-circle" aria-hidden="true"></i> <span class="num"><?= (int) $wrongQ ?></span> Salah
            </span>
            <?php if ($pendingQ > 0): ?>
            <span class="rev-chip is-info">
                <i class="bi bi-hourglass-split" aria-hidden="true"></i> <span class="num"><?= (int) $pendingQ ?></span> Menunggu Koreksi
            </span>
            <?php endif; ?>
            <span class="rev-chip">
                <i class="bi bi-dash-circle" aria-hidden="true"></i> <span class="num"><?= (int) $unansweredQ ?></span> Kosong
            </span>
        <?php endif; ?>
        <?php if ($showCorrect): ?>
            <span class="rev-chip is-warn">
                <i class="bi bi-key" aria-hidden="true"></i> Kunci jawaban ditampilkan
            </span>
        <?php endif; ?>
    </div>

    <!-- Questions -->
    <div class="rev-list">
        <?php
            $no = 0;
            foreach ($logs as $log):
                $no++;
                $logAnswers = $answers[$log->log_id] ?? [];
                $hasAnswer  = \App\Libraries\QuestionScoreState::hasStudentAnswer($log, $logAnswers);
                $status     = \App\Libraries\QuestionScoreState::classify($log, $logAnswers);
        ?>
        <div class="rev-q-card">
            <button type="button" class="rev-q-header" aria-expanded="false" onclick="var b = this.nextElementSibling; var open = b.classList.toggle('open'); this.setAttribute('aria-expanded', open ? 'true' : 'false');">
                <div class="rev-q-num <?= !empty($showScore) ? $status : 'neutral' ?>"><?= (int) $no ?></div>
                <div class="rev-q-meta">
                    <div class="rev-q-type"><?= \App\Libraries\QuestionScoreState::questionTypeLabel((int) $log->question_type) ?></div>
                    <div class="rev-q-preview"><?= esc(strip_tags($log->question_text)) ?></div>
                </div>
                <?php if (!empty($showScore)): ?>
                    <div class="rev-score-badge <?= $status ?>">
                        <?php if ($status === 'correct'): ?>
                            <i class="bi bi-check-circle-fill" aria-hidden="true"></i> <span class="num"><?= number_format($log->score, 1) ?></span>
                        <?php elseif ($status === 'pending'): ?>
                            <i class="bi bi-hourglass-split" aria-hidden="true"></i> Menunggu
                        <?php elseif ($status === 'wrong'): ?>
                            <i class="bi bi-x-circle-fill" aria-hidden="true"></i> <span class="num"><?= number_format($log->score ?? 0, 1) ?></span>
                        <?php else: ?>
                            <i class="bi bi-dash" aria-hidden="true"></i> <span class="num">0</span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <i class="bi bi-chevron-down rev-chevron" aria-hidden="true"></i>
            </button>

            <div class="rev-q-body">
                <div class="rev-q-text"><?= $log->question_text ?></div>

                <?php if ($log->question_type == 3): ?>
                    <!-- Essay -->
                    <?php
                        $essayBoxClass = 'neutral';
                        $essayLabel    = 'Jawaban Anda';
                        $essayLabelCls = 'is-brand';
                        if (!$hasAnswer) {
                            $essayLabelCls = '';
                        } elseif (!empty($showScore)) {
                            if ($status === 'correct') {
                                $essayBoxClass = 'selected-correct is-selected';
                                $essayLabelCls = 'is-ok';
                            } elseif ($status === 'pending') {
                                $essayBoxClass = 'selected-pending is-selected';
                                $essayLabel    = 'Jawaban Anda (Menunggu Koreksi)';
                                $essayLabelCls = 'is-info';
                            } else {
                                $essayBoxClass = 'selected-wrong is-selected';
                                $essayLabelCls = 'is-danger';
                            }
                        } else {
                            $essayBoxClass = 'selected-neutral is-selected';
                        }
                    ?>
                    <div class="rev-options">
                        <div class="rev-opt <?= $essayBoxClass ?>">
                            <div class="rev-opt-icon">
                                <?php if ($hasAnswer && !empty($showScore) && $status === 'correct'): ?>
                                    <i class="bi bi-check-lg" aria-hidden="true"></i>
                                <?php elseif ($hasAnswer && !empty($showScore) && $status === 'pending'): ?>
                                    <i class="bi bi-hourglass-split" aria-hidden="true"></i>
                                <?php elseif ($hasAnswer && !empty($showScore)): ?>
                                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                                <?php elseif ($hasAnswer): ?>
                                    <i class="bi bi-check-lg" aria-hidden="true"></i>
                                <?php else: ?>
                                    <i class="bi bi-dash" aria-hidden="true"></i>
                                <?php endif; ?>
                            </div>
                            <div class="rev-opt-body">
                                <div class="rev-opt-text"><?= $hasAnswer ? nl2br(esc($log->answer_text)) : '<em style="color: var(--rev-ink-3);">Tidak dijawab</em>' ?></div>
                                <div class="rev-opt-label <?= $essayLabelCls ?>">
                                    <?= $essayLabel ?>
                                </div>
                            </div>
                        </div>
                        <?php if ($showCorrect && !empty($logAnswers)): ?>
                            <div class="rev-opt correct-missed">
                                <div class="rev-opt-icon"><i class="bi bi-key-fill" aria-hidden="true"></i></div>
                                <div class="rev-opt-body">
                                    <div class="rev-opt-text"><?= esc($logAnswers[0]->answer_text) ?></div>
                                    <div class="rev-opt-label is-ok">Kunci Jawaban</div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                <?php elseif ($log->question_type == 4 || $log->question_type == 5): ?>
                    <!-- Matching / True-False -->
                    <?php $studentAnswers = json_decode($log->answer_text, true) ?: []; ?>
                    <div class="table-responsive rev-table-wrap">
                        <table class="table rev-table">
                            <thead>
                                <tr>
                                    <th>Pernyataan</th>
                                    <th>Jawaban Anda</th>
                                    <?php if ($showCorrect): ?><th>Kunci</th><?php endif; ?>
                                    <?php if (!empty($showScore)): ?><th class="text-center">Status</th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($logAnswers as $ans):
                                    $parts = explode('|::|', $ans->answer_text);
                                    $left = $parts[0] ?? '';
                                    $right = $parts[1] ?? '';
                                    $selected = $studentAnswers[$left] ?? '';
                                    $isCorrect = ($selected === $right);
                                ?>
                                <tr>
                                    <td class="fw-semibold"><?= esc($left) ?></td>
                                    <td><?= esc($selected ?: '-') ?></td>
                                    <?php if ($showCorrect): ?><td class="fw-semibold" style="color: var(--rev-ok);"><?= esc($right) ?></td><?php endif; ?>
                                    <?php if (!empty($showScore)): ?>
                                        <td class="text-center">
                                            <?php if (empty($selected)): ?>
                                                <span class="rev-chip">Kosong</span>
                                            <?php elseif ($isCorrect): ?>
                                                <span class="rev-chip is-ok">Benar</span>
                                            <?php else: ?>
                                                <span class="rev-chip is-danger">Salah</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                <?php else: ?>
                    <!-- Pilihan Ganda (Single / Multiple) -->
                    <div class="rev-options">
                    <?php foreach ($logAnswers as $ans):
                        $isSelected = $ans->is_selected == 1;
                        $isCorrect = $ans->is_correct == 1;

                        $optClass = 'neutral';
                        $optIcon = '<i class="bi bi-circle" aria-hidden="true"></i>';
                        $optLabel = '';
                        $labelCls = '';

                        if ($isSelected && !empty($showScore)) {
                            if ($isCorrect) {
                                $optClass = 'selected-correct is-selected';
                                $optIcon = '<i class="bi bi-check-lg" aria-hidden="true"></i>';
                                $optLabel = 'Jawaban Anda (Benar)';
                                $labelCls = 'is-ok';
                            } else {
                                $optClass = 'selected-wrong is-selected';
                                $optIcon = '<i class="bi bi-x-lg" aria-hidden="true"></i>';
                                $optLabel = 'Jawaban Anda (Salah)';
                                $labelCls = 'is-danger';
                            }
                        } elseif ($isSelected) {
                            $optClass = 'selected-neutral is-selected';
                            $optIcon = '<i class="bi bi-check-lg" aria-hidden="true"></i>';
                            $optLabel = 'Jawaban Anda';
                            $labelCls = 'is-brand';
                        } elseif (!$isSelected && $isCorrect && $showCorrect) {
                            $optClass = 'correct-missed';
                            $optIcon = '<i class="bi bi-key-fill" aria-hidden="true"></i>';
                            $optLabel = 'Kunci Jawaban';
                            $labelCls = 'is-ok';
                        }
                    ?>
                        <div class="rev-opt <?= $optClass ?>">
                            <div class="rev-opt-icon"><?= $optIcon ?></div>
                            <div class="rev-opt-body">
                                <div class="rev-opt-text"><?= $ans->answer_text ?></div>
                                <?php if ($optLabel): ?>
                                    <div class="rev-opt-label <?= $labelCls ?>">
                                        <?= $optLabel ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Bottom Actions (1 Primary CTA) -->
    <div class="rev-actions">
        <a href="<?= base_url('/student/results/view/' . $test->id) ?>" class="rev-btn is-primary">
            <i class="bi bi-arrow-left" aria-hidden="true"></i> Kembali ke Hasil
        </a>
        <a href="<?= base_url('/student/dashboard') ?>" class="rev-btn is-secondary">
            <i class="bi bi-house-door" aria-hidden="true"></i> Dashboard
        </a>
    </div>

</div>
<?= $this->endSection() ?>
