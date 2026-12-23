<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Detail Jawaban: <?= esc($user->firstname) ?><?= $this->endSection() ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('vendor/katex/katex.min.css') ?>" rel="stylesheet">
<style>
    .result-detail {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --rd-r: var(--radius-lg, 20px);
        --rd-ctl-r: 8px;
        --rd-body-p: 20px;
        --rd-inner-r: 10px;
        --rd-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .result-detail {
        --rd-shadow: 0 0 0 1px var(--border-color), inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .rd-surface {
        background: var(--bg-surface);
        border-radius: var(--rd-r);
        box-shadow: var(--rd-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .rd-surface { background: var(--bg-raised); }

    /* Hairline summary strip */
    .rd-strip {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        margin-bottom: var(--s-5);
    }
    .rd-stat {
        padding: var(--s-4) var(--s-5);
        display: grid;
        gap: var(--s-1);
    }
    .rd-stat + .rd-stat { border-left: 1px solid var(--border-color); }
    .rd-stat-label {
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        line-height: 1.3;
    }
    .rd-stat-val {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 1.5rem;
        font-weight: 600;
        line-height: 1.15;
        letter-spacing: -0.02em;
        color: var(--text-primary);
    }
    .rd-stat-val.is-pass { color: var(--ok); }
    .rd-stat-val.is-fail { color: var(--danger); }
    .rd-stat-val.is-pending { color: var(--brand-color); }
    .rd-stat-meta {
        font-size: 0.8125rem;
        line-height: 1.35;
        color: var(--text-secondary);
        font-variant-numeric: tabular-nums;
    }
    @media (max-width: 991.98px) {
        .rd-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .rd-stat:nth-child(3) { border-left: none; }
        .rd-stat:nth-child(n+3) { border-top: 1px solid var(--border-color); }
    }
    @media (max-width: 575.98px) {
        .rd-strip { grid-template-columns: minmax(0, 1fr); }
        .rd-stat { padding: var(--s-3) var(--s-4); }
        .rd-stat + .rd-stat { border-left: none; border-top: 1px solid var(--border-color); }
    }

    /* Question Cards */
    .rd-list { display: grid; gap: var(--s-4); }
    .rd-qhead {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--s-3) var(--rd-body-p);
        border-bottom: 1px solid var(--border-color);
        background: var(--bg-raised);
    }
    [data-theme="dark"] .rd-qhead { background: var(--bg-soft); }
    .rd-qtitle {
        display: flex;
        align-items: center;
        gap: var(--s-2);
        margin: 0;
        font-size: 0.9375rem;
        font-weight: 700;
        color: var(--text-primary);
        font-variant-numeric: tabular-nums;
    }
    .rd-lvl {
        display: inline-flex;
        align-items: center;
        height: 22px;
        padding-inline: var(--s-2);
        border-radius: 4px;
        border: 1px solid var(--border-color);
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        font-weight: 500;
        color: var(--text-secondary);
    }
    .rd-qbody { padding: var(--rd-body-p); display: grid; gap: var(--s-4); }

    /* Prose & responsive media */
    .rd-prose {
        font-size: 1rem;
        line-height: 1.6;
        max-width: 68ch;
        color: var(--text-primary);
        text-wrap: pretty;
        overflow-wrap: break-word;
    }
    .rd-prose p:last-child { margin-bottom: 0; }
    .rd-prose img,
    .rd-prose video,
    .rd-prose audio,
    .rd-prose iframe,
    .rd-opt-text img {
        max-width: 100%;
        height: auto;
        border-radius: var(--rd-ctl-r);
    }
    .rd-prose table {
        max-width: 100%;
        display: block;
        overflow-x: auto;
    }

    /* Essay answer box */
    .rd-essay-box {
        padding: var(--s-4);
        border-radius: var(--rd-inner-r);
        border: 1px solid var(--border-color);
        background: var(--bg-soft);
    }
    [data-theme="dark"] .rd-essay-box { background: var(--bg-body); }
    .rd-essay-label {
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        margin-bottom: var(--s-2);
    }
    .rd-essay-text {
        font-size: 0.9375rem;
        line-height: 1.6;
        max-width: 68ch;
        color: var(--text-primary);
        white-space: pre-wrap;
        margin: 0;
    }

    /* Option list */
    .rd-opt-list {
        list-style: none;
        margin: 0;
        padding: 0;
        border: 1px solid var(--border-color);
        border-radius: var(--rd-inner-r);
        overflow: clip;
    }
    .rd-opt-item {
        display: flex;
        align-items: flex-start;
        gap: var(--s-3);
        padding: var(--s-3) var(--s-4);
        background: transparent;
        font-size: 0.9375rem;
        line-height: 1.5;
        color: var(--text-primary);
    }
    .rd-opt-item + .rd-opt-item { border-top: 1px solid var(--border-color); }
    .rd-opt-item.is-correct { background: var(--ok-soft); }
    .rd-opt-item.is-wrong { background: var(--danger-soft); }
    .rd-opt-item.is-missed { background: var(--warn-soft); }
    .rd-opt-ico { font-size: 1rem; line-height: 1.5; flex-shrink: 0; }
    .rd-opt-text { flex: 1 1 auto; min-width: 0; overflow-wrap: break-word; }
    .rd-opt-tags {
        display: flex;
        align-items: center;
        gap: var(--s-1);
        flex-wrap: wrap;
        flex-shrink: 0;
    }
    .rd-tag {
        display: inline-flex;
        align-items: center;
        height: 22px;
        padding-inline: var(--s-2);
        border-radius: 4px;
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1;
        border: 1px solid var(--border-color);
        background: var(--bg-surface);
        color: var(--text-primary);
    }
    [data-theme="dark"] .rd-tag { background: var(--bg-body); }
    .rd-tag.is-key {
        border-color: transparent;
        background: var(--ok-soft);
        color: var(--ok);
    }

    /* Matching sub-rows */
    .rd-match-pair { display: grid; gap: var(--s-1); flex: 1 1 auto; min-width: 0; }
    .rd-match-left { font-weight: 600; color: var(--text-primary); }
    .rd-match-meta { font-size: 0.875rem; color: var(--text-secondary); display: flex; align-items: center; gap: var(--s-2); flex-wrap: wrap; }

    /* Manual Grading Intervention Bar */
    .rd-grade-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--s-3) var(--s-4);
        border-radius: var(--rd-inner-r);
        border: 1px solid var(--border-color);
        background: var(--bg-raised);
    }
    [data-theme="dark"] .rd-grade-bar { background: var(--bg-soft); }
    .rd-grade-controls {
        display: flex;
        align-items: center;
        gap: var(--s-2);
        flex-wrap: wrap;
    }
    .rd-grade-label {
        font-size: 0.8125rem;
        font-weight: 600;
        color: var(--text-primary);
        margin: 0;
    }
    .rd-score-input {
        width: 112px;
        height: 36px;
        border-radius: var(--rd-ctl-r);
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.875rem;
        padding-inline: var(--s-3);
    }
    .rd-save-btn {
        height: 36px;
        border-radius: var(--rd-ctl-r);
        padding-inline: 12px 14px;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 0.8125rem;
    }
    .rd-grade-hint {
        font-size: 0.75rem;
        line-height: 1.35;
        color: var(--text-tertiary);
    }

    @media (max-width: 575.98px) {
        .result-detail { --rd-body-p: 16px; }
        .rd-opt-item { flex-wrap: wrap; }
        .rd-opt-tags { width: 100%; padding-left: 24px; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$belumDinilai = 0;
foreach ($logs as $l) {
    if ($l->score === null) {
        $belumDinilai++;
    }
}
$totalSoal = count($logs);
$sudahDinilai = $totalSoal - $belumDinilai;
$isPass = (float) $attempt->score >= (float) $test->passing_score;
$fmtInt = static fn ($n): string => number_format((int) $n, 0, ',', '.');
?>
<div class="result-detail">
    <div class="page-head rise">
        <div>
            <div class="eyebrow">Lembar Jawaban Peserta</div>
            <h1><?= esc($user->firstname . ' ' . $user->lastname) ?></h1>
            <p class="sub">
                Ujian: <strong><?= esc($test->name) ?></strong>
                · Selesai: <span class="mono"><?= date('d/m/Y H:i', strtotime($attempt->finished_at)) ?></span>
            </p>
        </div>
        <div class="actions">
            <a href="<?= base_url('/admin/results/view/' . $test->id) ?>" class="btn btn-ghost btn-sm">
                <i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Daftar Nilai
            </a>
        </div>
    </div>

    <!-- Hairline Summary Strip -->
    <section class="rd-surface rd-strip rise" style="--d:40ms" aria-label="Ringkasan lembar jawaban">
        <div class="rd-stat">
            <span class="rd-stat-label"><?= $belumDinilai > 0 ? 'Skor Sementara' : 'Skor Akhir' ?></span>
            <span class="rd-stat-val <?= $belumDinilai > 0 ? 'is-pending' : ($isPass ? 'is-pass' : 'is-fail') ?>">
                <?= number_format((float) $attempt->score, 2) ?>
            </span>
            <span class="rd-stat-meta">KKM <?= esc($test->passing_score) ?> / <?= esc($test->max_score) ?></span>
        </div>
        <div class="rd-stat">
            <span class="rd-stat-label">Status Penilaian</span>
            <span class="rd-stat-val"><?= $fmtInt($sudahDinilai) ?>/<?= $fmtInt($totalSoal) ?></span>
            <span class="rd-stat-meta">
                <?= $belumDinilai > 0 ? $fmtInt($belumDinilai) . ' esai menunggu koreksi' : 'Semua soal telah dinilai' ?>
            </span>
        </div>
        <div class="rd-stat">
            <span class="rd-stat-label">Status Kelulusan</span>
            <span class="rd-stat-val" style="font-size: 1.125rem; display: flex; align-items: center; min-height: 28px;">
                <?php if ($belumDinilai > 0): ?>
                    <span class="chip info"><span class="dot"></span> Menunggu Koreksi</span>
                <?php elseif ($isPass): ?>
                    <span class="chip ok"><span class="dot"></span> LULUS</span>
                <?php else: ?>
                    <span class="chip danger"><span class="dot"></span> TIDAK LULUS</span>
                <?php endif; ?>
            </span>
            <span class="rd-stat-meta">NIS/ID: <span class="mono"><?= esc($user->registration_number ?: $user->username) ?></span></span>
        </div>
        <div class="rd-stat">
            <span class="rd-stat-label">Waktu Selesai</span>
            <span class="rd-stat-val" style="font-size: 1.25rem;"><?= date('H:i', strtotime($attempt->finished_at)) ?></span>
            <span class="rd-stat-meta"><?= date('d/m/Y', strtotime($attempt->finished_at)) ?></span>
        </div>
    </section>

    <!-- Daftar Soal & Jawaban -->
    <div class="rd-list rise" style="--d:80ms">
        <?php if (!empty($attempt->logs_pruned_at) && empty($logs)): ?>
            <article class="rd-surface p-4">
                <div class="d-flex align-items-start gap-3">
                    <i class="bi bi-archive fs-4 text-secondary"></i>
                    <div>
                        <h2 class="h6 mb-1">Detail Lembar Jawaban Telah Diarsipkan &amp; Dipangkas</h2>
                        <p class="mb-0 text-secondary small">
                            Rincian baris mentah (<code>test_logs</code>) untuk ujian arsip ini telah dibersihkan pada
                            <strong><?= esc($attempt->logs_pruned_at) ?></strong> oleh kebijakan konsolidasi log.
                            Skor akhir peserta (<strong><?= esc(number_format((float) ($attempt->score ?? 0), 2)) ?></strong>) tetap tersimpan utuh.
                        </p>
                    </div>
                </div>
            </article>
        <?php endif; ?>
        <?php $no = 1; foreach ($logs as $log): ?>
            <article class="rd-surface">
                <header class="rd-qhead">
                    <h2 class="rd-qtitle">
                        <span>Soal No. <?= $no++ ?></span>
                        <span class="rd-lvl">Level <?= esc($log->difficulty) ?></span>
                    </h2>
                    <div>
                        <?php if ($log->score === null): ?>
                            <span class="chip info"><span class="dot"></span> Menunggu koreksi Anda</span>
                        <?php else: ?>
                            <?php $chipTone = $log->score > 0 ? 'ok' : ($log->score < 0 ? 'danger' : 'warn'); ?>
                            <span class="chip <?= $chipTone ?> num">
                                <span class="dot"></span> Poin: <?= esc($log->score) ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </header>

                <div class="rd-qbody">
                    <div class="rd-prose rd-math-scope">
                        <?= $log->question_text ?>
                    </div>

                    <?php if ($log->question_type == 3): ?>
                        <div class="rd-essay-box">
                            <div class="rd-essay-label">Jawaban Esai Siswa</div>
                            <p class="rd-essay-text"><?= nl2br(esc($log->answer_text ?: 'Tidak diisi')) ?></p>
                        </div>
                    <?php elseif ($log->question_type == 4 || $log->question_type == 5): ?>
                        <?php
                            $studentAnswers = json_decode($log->answer_text, true) ?: [];
                            $logAnswers = $answers[$log->id] ?? [];
                        ?>
                        <ul class="rd-opt-list">
                            <?php foreach ($logAnswers as $ans):
                                $parts = explode('|::|', $ans->answer_text);
                                $left = $parts[0] ?? '';
                                $right = $parts[1] ?? '';
                                $selectedRight = $studentAnswers[$left] ?? '';
                                $isCorrect = ($selectedRight === $right);
                            ?>
                                <li class="rd-opt-item <?= $isCorrect ? 'is-correct' : 'is-wrong' ?>">
                                    <i class="rd-opt-ico bi <?= $isCorrect ? 'bi-check-circle-fill text-success' : 'bi-x-circle-fill text-danger' ?>" aria-hidden="true"></i>
                                    <div class="rd-match-pair">
                                        <div class="rd-match-left rd-math-scope"><?= esc($left) ?></div>
                                        <div class="rd-match-meta">
                                            <span>Jawaban Siswa:</span>
                                            <strong class="text-body"><?= esc($selectedRight ?: 'Tidak Dijawab') ?></strong>
                                        </div>
                                        <?php if (!$isCorrect): ?>
                                            <div class="rd-match-meta text-success">
                                                <i class="bi bi-arrow-return-right" aria-hidden="true"></i>
                                                <span>Kunci Jawaban:</span>
                                                <strong><?= esc($right) ?></strong>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <ul class="rd-opt-list">
                            <?php
                            $logAnswers = $answers[$log->id] ?? [];
                            foreach ($logAnswers as $ans):
                                $isSelected = $ans->is_selected == 1;
                                $isCorrect = $ans->is_correct == 1;

                                $rowClass = '';
                                $iconClass = 'bi-circle text-secondary';

                                if ($isSelected && $isCorrect) {
                                    $rowClass = 'is-correct';
                                    $iconClass = 'bi-check-circle-fill text-success';
                                } elseif ($isSelected && !$isCorrect) {
                                    $rowClass = 'is-wrong';
                                    $iconClass = 'bi-x-circle-fill text-danger';
                                } elseif (!$isSelected && $isCorrect) {
                                    $rowClass = 'is-missed';
                                    $iconClass = 'bi-exclamation-circle-fill text-warning';
                                }
                            ?>
                                <li class="rd-opt-item <?= $rowClass ?>">
                                    <i class="rd-opt-ico bi <?= $iconClass ?>" aria-hidden="true"></i>
                                    <div class="rd-opt-text rd-math-scope"><?= $ans->answer_text ?></div>
                                    <?php if ($isSelected || $isCorrect): ?>
                                        <div class="rd-opt-tags">
                                            <?php if ($isSelected): ?>
                                                <span class="rd-tag">Dipilih Siswa</span>
                                            <?php endif; ?>
                                            <?php if ($isCorrect): ?>
                                                <span class="rd-tag is-key">Kunci Benar</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <!-- Manual Grading Form (For All Question Types) -->
                    <form action="<?= base_url('/admin/results/update-score') ?>" method="POST" class="rd-grade-bar">
                        <?= csrf_field() ?>
                        <input type="hidden" name="log_id" value="<?= $log->id ?>">
                        <div class="rd-grade-controls">
                            <label for="score-input-<?= $log->id ?>" class="rd-grade-label">Intervensi Nilai Soal Ini:</label>
                            <input id="score-input-<?= $log->id ?>" type="number" step="0.01" class="form-control rd-score-input" name="score" value="<?= esc($log->score ?? '') ?>">
                            <button class="btn btn-ghost rd-save-btn" type="submit">
                                <i class="bi bi-check2" aria-hidden="true"></i> Simpan
                            </button>
                        </div>
                        <span class="rd-grade-hint">Otomatis mengkalkulasi ulang skor akhir ujian.</span>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>

    <div class="mt-4 d-flex justify-content-center">
        <a href="<?= base_url('/admin/results/view/' . $test->id) ?>" class="btn btn-ghost btn-sm">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Kembali ke Daftar Nilai
        </a>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script defer src="<?= base_url('vendor/katex/katex.min.js') ?>"></script>
<script defer src="<?= base_url('vendor/katex/auto-render.min.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const scopes = document.querySelectorAll('.rd-math-scope');
    if (!scopes.length) return;

    const renderMath = () => {
        scopes.forEach(container => {
            if (window.katex) {
                container.querySelectorAll('.ql-formula').forEach(el => {
                    const tex = el.getAttribute('data-value') || el.textContent;
                    try {
                        window.katex.render(tex, el, { throwOnError: false });
                    } catch (e) {}
                });
            }
            if (typeof window.renderMathInElement === 'function') {
                try {
                    window.renderMathInElement(container, {
                        delimiters: [
                            { left: '$$', right: '$$', display: true },
                            { left: '$', right: '$', display: false },
                            { left: '\\(', right: '\\)', display: false },
                            { left: '\\[', right: '\\]', display: true }
                        ],
                        throwOnError: false
                    });
                } catch (e) {}
            }
        });
    };

    if (window.katex && typeof window.renderMathInElement === 'function') {
        renderMath();
    } else {
        window.addEventListener('load', renderMath, { once: true });
    }
});
</script>
<?= $this->endSection() ?>
