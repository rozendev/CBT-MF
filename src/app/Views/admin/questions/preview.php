<?php
$types = [
    1 => 'Pilihan Ganda (1 Jawaban)',
    2 => 'Pilihan Ganda Kompleks',
    3 => 'Esai / Teks Singkat',
    4 => 'Menjodohkan / Isian Singkat',
    5 => 'Benar / Salah',
];
$typeLabel = $types[$question->type] ?? 'Lainnya';
?>
<style>
    .qp {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px;
        --qp-r: 14px;
        --qp-ctl-r: 8px;
        --qp-micro-r: 4px;
    }
    .qp-meta-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: var(--s-2);
        margin-bottom: var(--s-4);
    }
    .qp-meta-group {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 6px;
    }
    .qp-tag {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        height: 26px;
        padding-inline: 10px;
        border: 1px solid var(--border-color);
        border-radius: var(--qp-micro-r);
        background: var(--bg-soft);
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1;
        color: var(--text-secondary);
        font-variant-numeric: tabular-nums;
    }
    .qp-tag.mono { font-family: var(--mono); color: var(--text-tertiary); }
    .qp-kicker {
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        display: inline-flex;
        align-items: center;
        gap: 6px;
        margin: 0 0 var(--s-2);
    }
    .qp-stem {
        padding: var(--s-4);
        border-radius: var(--qp-r);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        margin-bottom: var(--s-4);
    }
    .qp-stem-body {
        font-size: 0.9375rem;
        line-height: 1.6;
        color: var(--text-primary);
        word-wrap: break-word;
        max-width: 68ch;
        text-wrap: pretty;
    }
    .qp-stem-body img,
    .qp-answer-text img,
    .qp-expl-body img {
        max-width: 100%;
        height: auto;
        border-radius: max(0px, calc(var(--qp-r) - 6px));
    }
    .qp-answers-wrap {
        margin-bottom: var(--s-4);
    }
    .qp-answers {
        border: 1px solid var(--border-color);
        border-radius: var(--qp-r);
        overflow: clip;
        background: var(--bg-raised);
    }
    [data-theme="dark"] .qp-answers { background: var(--bg-body); }
    .qp-answer-item {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: var(--s-3);
        padding: var(--s-3) var(--s-4);
        border-bottom: 1px solid var(--border-color);
    }
    .qp-answer-item:last-child { border-bottom: 0; }
    .qp-answer-item.is-correct {
        background: var(--ok-soft);
        box-shadow: inset 3px 0 0 var(--ok);
    }
    .qp-answer-left {
        display: flex;
        align-items: baseline;
        gap: var(--s-3);
        min-width: 0;
        flex: 1 1 auto;
    }
    .qp-answer-idx {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        font-weight: 600;
        color: var(--text-tertiary);
        flex: 0 0 auto;
    }
    .qp-answer-text {
        font-size: 0.9375rem;
        line-height: 1.5;
        color: var(--text-primary);
        word-wrap: break-word;
        overflow-wrap: anywhere;
        min-width: 0;
    }
    .qp-empty-ans {
        padding: var(--s-5) var(--s-4);
        text-align: center;
        color: var(--text-secondary);
        font-size: 0.875rem;
    }
    .qp-empty-ans i {
        display: block;
        font-size: 1.5rem;
        color: var(--text-tertiary);
        margin-bottom: var(--s-2);
    }
    .qp-explanation {
        padding: var(--s-4);
        border-radius: var(--qp-r);
        background: var(--info-soft);
        border: 1px solid color-mix(in srgb, var(--info) 24%, transparent);
    }
    .qp-expl-title {
        font-size: 0.8125rem;
        font-weight: 700;
        color: var(--info);
        display: flex;
        align-items: center;
        gap: 6px;
        margin: 0 0 var(--s-2);
    }
    .qp-expl-body {
        font-size: 0.875rem;
        line-height: 1.55;
        color: var(--text-primary);
        max-width: 68ch;
        text-wrap: pretty;
    }
    .qp-expl-body > :last-child,
    .qp-stem-body > :last-child { margin-bottom: 0; }
</style>

<div class="qp">
    <div class="qp-meta-bar">
        <div class="qp-meta-group">
            <span class="qp-tag mono">#<?= (int) $question->id ?></span>
            <span class="qp-tag"><?= esc($question->subject_name) ?></span>
            <span class="qp-tag"><?= esc($typeLabel) ?></span>
            <span class="qp-tag">Level <?= (int) $question->difficulty ?></span>
        </div>
        <div>
            <?php if ($question->is_enabled): ?>
                <span class="chip ok"><span class="dot" aria-hidden="true"></span> Aktif</span>
            <?php else: ?>
                <span class="chip danger"><span class="dot" aria-hidden="true"></span> Nonaktif</span>
            <?php endif; ?>
        </div>
    </div>

    <div class="qp-stem">
        <div class="qp-kicker"><i class="bi bi-question-circle" aria-hidden="true"></i> Pertanyaan</div>
        <div class="qp-stem-body">
            <?= $question->description ?>
        </div>
    </div>

    <div class="qp-answers-wrap">
        <div class="qp-kicker"><i class="bi bi-list-check" aria-hidden="true"></i> Pilihan Jawaban</div>
        <div class="qp-answers">
            <?php if (empty($answers)): ?>
                <div class="qp-empty-ans">
                    <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
                    Belum ada pilihan jawaban untuk soal ini.
                </div>
            <?php else: ?>
                <?php foreach ($answers as $idx => $ans): ?>
                    <div class="qp-answer-item<?= $ans->is_correct ? ' is-correct' : '' ?>">
                        <div class="qp-answer-left">
                            <span class="qp-answer-idx"><?= str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT) ?></span>
                            <div class="qp-answer-text">
                                <?= in_array((int) $question->type, [3, 4, 5], true) ? nl2br(esc($ans->description)) : $ans->description ?>
                            </div>
                        </div>
                        <?php if ($ans->is_correct): ?>
                            <span class="chip ok flex-shrink-0"><i class="bi bi-check2" aria-hidden="true"></i> Benar</span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty(trim((string) $question->explanation))): ?>
        <div class="qp-explanation">
            <h6 class="qp-expl-title"><i class="bi bi-info-circle" aria-hidden="true"></i> Penjelasan Jawaban</h6>
            <div class="qp-expl-body">
                <?= $question->explanation ?>
            </div>
        </div>
    <?php endif; ?>
</div>
