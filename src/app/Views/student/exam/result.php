<?= $this->extend('layouts/student') ?>

<?= $this->section('page_title') ?>Hasil Ujian: <?= esc($test->name) ?><?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       EXAM RESULT — scoped tokens (aligned with student/dashboard)
       Spacing: 4 · 8 · 12 · 16 · 24 · 32 · 48
       Radius: surface --res-r · inner = --res-r - 8px · ctl = --res-r - 6px
       ════════════════════════════════════════════════════════════ */
    .res {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px; --s-7: 48px;
        --res-r: calc(var(--custom-radius, 12px) + 4px);
        --res-inner-r: max(6px, calc(var(--res-r) - 8px));
        --res-ctl-r: max(8px, calc(var(--res-r) - 6px));
        --res-ink: var(--text-primary, var(--color-text, #131517));
        --res-ink-2: var(--text-secondary, #5c626a);
        --res-ink-3: var(--color-text-muted, #8a9099);
        --res-line: var(--border-color, #e6e8ea);
        --res-line-strong: var(--border-strong, #d7dade);
        --res-soft: var(--bg-body, var(--color-background, #f3f4f6));
        --res-surface: var(--bg-surface, var(--color-surface, #ffffff));
        --res-ok: #15803d;
        --res-ok-soft: rgba(21, 128, 61, 0.10);
        --res-danger: #b91c1c;
        --res-danger-soft: rgba(185, 28, 28, 0.10);
        --res-info: #0369a1;
        --res-info-soft: rgba(3, 105, 161, 0.08);
        --res-brand-soft: rgba(var(--color-primary-rgb), 0.10);
        --res-shadow: 0 0 0 1px var(--res-line), 0 1px 2px rgba(16, 24, 40, 0.05), 0 12px 28px -20px rgba(16, 24, 40, 0.22);
        --res-ease: cubic-bezier(0.16, 1, 0.3, 1);
        max-width: 780px;
        margin: var(--s-4) auto var(--s-6);
        display: flex;
        flex-direction: column;
        gap: var(--s-4);
    }
    .res .num { font-variant-numeric: tabular-nums; }

    /* Kartu ringkasan hasil — tanpa gradient dekoratif & backdrop-filter */
    .res-hero {
        background: var(--res-surface);
        border-radius: var(--res-r);
        box-shadow: var(--res-shadow);
        overflow: clip;
        padding: var(--s-6);
        text-align: center;
        border-top: 4px solid var(--color-primary);
    }
    .res-hero.is-passed { border-top-color: var(--res-ok); }
    .res-hero.is-failed { border-top-color: var(--res-danger); }

    .res-eyebrow {
        font-size: 0.75rem;
        font-weight: 700;
        line-height: 1.3;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--res-ink-3);
        margin: 0 0 var(--s-1);
    }
    .res-title {
        font-size: clamp(1.25rem, 1rem + 1vw, 1.625rem);
        font-weight: 700;
        line-height: 1.2;
        letter-spacing: -0.02em;
        color: var(--res-ink);
        margin: 0 0 var(--s-5);
        text-wrap: balance;
    }

    .res-score-block {
        display: inline-flex;
        flex-direction: column;
        align-items: center;
        gap: var(--s-2);
        padding: var(--s-5) var(--s-6);
        border-radius: var(--res-inner-r);
        background: var(--res-soft);
        border: 1px solid var(--res-line);
        margin-bottom: var(--s-4);
        min-width: 200px;
    }
    .res-score-val {
        font-size: clamp(2.5rem, 2rem + 1.8vw, 3.5rem);
        font-weight: 800;
        line-height: 1;
        letter-spacing: -0.03em;
        font-variant-numeric: tabular-nums;
        color: var(--res-ink);
    }
    .res-score-max {
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--res-ink-2);
        font-variant-numeric: tabular-nums;
    }

    .res-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 28px;
        padding-inline: 10px 14px;
        border-radius: 9999px;
        font-size: 0.8125rem;
        font-weight: 700;
        line-height: 1;
        letter-spacing: 0.03em;
    }
    .res-badge.is-passed { background: var(--res-ok-soft); color: var(--res-ok); }
    .res-badge.is-failed { background: var(--res-danger-soft); color: var(--res-danger); }
    .res-badge.is-done { background: var(--res-brand-soft); color: var(--color-primary); }

    .res-hero-note {
        margin: var(--s-3) auto 0;
        font-size: 0.875rem;
        line-height: 1.55;
        color: var(--res-ink-2);
        max-width: 52ch;
        text-wrap: pretty;
    }

    .res-done-icon {
        width: 56px;
        height: 56px;
        border-radius: var(--res-inner-r);
        background: var(--res-brand-soft);
        color: var(--color-primary);
        display: grid;
        place-items: center;
        font-size: 1.75rem;
        margin: 0 auto var(--s-4);
    }

    /* Strip statistik hairline-divided */
    .res-stats {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        background: var(--res-surface);
        border-radius: var(--res-r);
        box-shadow: var(--res-shadow);
        overflow: clip;
    }
    .res-stat {
        padding: var(--s-4) var(--s-4);
        display: flex;
        flex-direction: column;
        gap: var(--s-1);
        text-align: center;
    }
    .res-stat + .res-stat { border-left: 1px solid var(--res-line); }
    .res-stat-label {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1.3;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        color: var(--res-ink-3);
    }
    .res-stat-val {
        font-size: 1.75rem;
        font-weight: 800;
        line-height: 1.1;
        letter-spacing: -0.02em;
        font-variant-numeric: tabular-nums;
        color: var(--res-ink);
    }
    .res-stat.is-ok .res-stat-val,
    .res-stat.is-ok .res-stat-label i { color: var(--res-ok); }
    .res-stat.is-danger .res-stat-val,
    .res-stat.is-danger .res-stat-label i { color: var(--res-danger); }

    .res-notice {
        display: flex;
        align-items: flex-start;
        gap: var(--s-3);
        padding: var(--s-4);
        border-radius: var(--res-r);
        background: var(--res-info-soft);
        border: 1px solid rgba(3, 105, 161, 0.22);
        color: var(--res-ink);
        font-size: 0.875rem;
        line-height: 1.55;
    }
    .res-notice i { color: var(--res-info); font-size: 1.125rem; flex: 0 0 auto; margin-top: 2px; }

    /* Detail Ujian */
    .res-card {
        background: var(--res-surface);
        border-radius: var(--res-r);
        box-shadow: var(--res-shadow);
        overflow: clip;
        padding: var(--s-5) var(--s-6);
    }
    .res-card-title {
        display: flex;
        align-items: center;
        gap: var(--s-2);
        font-size: 0.9375rem;
        font-weight: 700;
        line-height: 1.3;
        color: var(--res-ink);
        margin: 0 0 var(--s-3);
    }
    .res-card-title i { color: var(--color-primary); }
    .res-info-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: var(--s-3);
        padding: var(--s-3) 0;
        border-bottom: 1px solid var(--res-line);
    }
    .res-info-row:last-child { border-bottom: 0; padding-bottom: 0; }
    .res-info-label { font-size: 0.875rem; color: var(--res-ink-2); }
    .res-info-val {
        font-size: 0.875rem;
        font-weight: 600;
        color: var(--res-ink);
        font-variant-numeric: tabular-nums;
        text-align: right;
    }

    /* Actions — Von Restorff: tepat 1 CTA primer 48px */
    .res-actions {
        background: var(--res-surface);
        border-radius: var(--res-r);
        box-shadow: var(--res-shadow);
        padding: var(--s-5) var(--s-6);
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-4);
    }
    .res-actions-copy { flex: 1 1 260px; min-width: 0; }
    .res-actions-title {
        font-size: 0.9375rem;
        font-weight: 700;
        line-height: 1.3;
        color: var(--res-ink);
        margin: 0 0 var(--s-1);
    }
    .res-actions-desc {
        font-size: 0.875rem;
        line-height: 1.5;
        color: var(--res-ink-2);
        margin: 0;
        max-width: 55ch;
        text-wrap: pretty;
    }
    .res-actions-btns {
        display: flex;
        flex-wrap: wrap;
        gap: var(--s-2);
        align-items: center;
    }
    .res-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: var(--s-2);
        height: 48px;
        padding-inline: var(--s-5);
        border-radius: var(--res-ctl-r);
        border: 1px solid transparent;
        font-size: 0.9375rem;
        font-weight: 600;
        line-height: 1;
        text-decoration: none;
        white-space: nowrap;
        cursor: pointer;
        transition: background-color 0.15s var(--res-ease), border-color 0.15s var(--res-ease), color 0.15s var(--res-ease), transform 0.1s var(--res-ease);
    }
    .res-btn:active { transform: scale(0.99); }
    .res-btn.is-primary { background: var(--color-primary); color: #ffffff; }
    .res-btn.is-primary:hover { background: var(--color-primary-dark); color: #ffffff; }
    .res-btn.is-secondary { background: var(--res-surface); border-color: var(--res-line-strong); color: var(--res-ink); }
    .res-btn.is-secondary:hover { background: var(--res-soft); color: var(--res-ink); }
    .res-btn.is-danger-outline { background: var(--res-surface); border-color: rgba(185, 28, 28, 0.45); color: var(--res-danger); }
    .res-btn.is-danger-outline:hover { background: var(--res-danger-soft); color: var(--res-danger); }
    .res-btn:focus-visible { outline: 3px solid rgba(var(--color-primary-rgb), 0.35); outline-offset: 2px; }

    @keyframes resFadeIn {
        from { opacity: 0; transform: translateY(10px); }
        to { opacity: 1; transform: translateY(0); }
    }
    .animate-in { animation: resFadeIn 0.35s var(--res-ease) forwards; }
    .animate-in-delay { animation: resFadeIn 0.35s var(--res-ease) 0.08s forwards; opacity: 0; }
    .animate-in-delay-2 { animation: resFadeIn 0.35s var(--res-ease) 0.16s forwards; opacity: 0; }

    @media (max-width: 575.98px) {
        .res { margin-top: var(--s-2); }
        .res-hero, .res-card, .res-actions { padding: var(--s-4); }
        .res-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .res-stat + .res-stat { border-left: 0; }
        .res-stat:nth-child(even) { border-left: 1px solid var(--res-line); }
        .res-stat:nth-child(n+3) { border-top: 1px solid var(--res-line); }
        .res-actions-btns { width: 100%; }
        .res-btn { width: 100%; }
    }
    @media (prefers-reduced-motion: reduce) {
        .animate-in, .animate-in-delay, .animate-in-delay-2 { animation: none; opacity: 1; transform: none; }
        .res-btn { transition: none; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="res">

    <?php if ($showScore): ?>
    <!-- ── Score Hero ── -->
    <div class="res-hero <?= $isPassed ? 'is-passed' : 'is-failed' ?> animate-in">
        <p class="res-eyebrow">Hasil Ujian</p>
        <h1 class="res-title"><?= esc($test->name) ?></h1>

        <div class="res-score-block">
            <div class="res-score-val num"><?= number_format($attempt->score, $attempt->score == round($attempt->score) ? 0 : 1) ?></div>
            <div class="res-score-max num">dari <?= esc($test->max_score) ?> poin</div>
        </div>

        <div>
            <span class="res-badge <?= $isPassed ? 'is-passed' : 'is-failed' ?>">
                <?php if ($isPassed): ?>
                    <i class="bi bi-check-circle-fill" aria-hidden="true"></i> LULUS
                <?php else: ?>
                    <i class="bi bi-x-circle-fill" aria-hidden="true"></i> TIDAK LULUS
                <?php endif; ?>
            </span>
        </div>

        <?php if (!$isPassed && $passingScore > 0): ?>
            <p class="res-hero-note">
                Batas kelulusan ujian ini adalah <strong class="num"><?= number_format($passingScore, $passingScore == round($passingScore) ? 0 : 1) ?></strong> poin.
            </p>
        <?php endif; ?>
    </div>

    <!-- ── Stats Strip ── -->
    <div class="res-stats animate-in-delay">
        <div class="res-stat">
            <span class="res-stat-label"><i class="bi bi-list-ol" aria-hidden="true"></i> Total Soal</span>
            <span class="res-stat-val num"><?= (int) $totalQuestions ?></span>
        </div>
        <div class="res-stat is-ok">
            <span class="res-stat-label"><i class="bi bi-check-circle" aria-hidden="true"></i> Benar</span>
            <span class="res-stat-val num"><?= (int) $correctCount ?></span>
        </div>
        <div class="res-stat is-danger">
            <span class="res-stat-label"><i class="bi bi-x-circle" aria-hidden="true"></i> Salah</span>
            <span class="res-stat-val num"><?= (int) $wrongCount ?></span>
        </div>
        <div class="res-stat">
            <span class="res-stat-label"><i class="bi bi-dash-circle" aria-hidden="true"></i> Kosong</span>
            <span class="res-stat-val num"><?= (int) $unansweredCount ?></span>
        </div>
    </div>

    <?php if (!empty($pendingCount)): ?>
    <div class="res-notice animate-in-delay">
        <i class="bi bi-hourglass-split" aria-hidden="true"></i>
        <div><strong class="num"><?= (int) $pendingCount ?> soal</strong> masih menunggu koreksi manual oleh guru/pengawas dan belum dihitung sebagai salah.</div>
    </div>
    <?php endif; ?>

    <?php else: ?>
    <!-- ── No Score Hero ── -->
    <div class="res-hero animate-in">
        <div class="res-done-icon">
            <i class="bi bi-check2-all" aria-hidden="true"></i>
        </div>
        <p class="res-eyebrow">Ujian Selesai</p>
        <h1 class="res-title"><?= esc($test->name) ?></h1>
        <div>
            <span class="res-badge is-done">
                <i class="bi bi-check-circle-fill" aria-hidden="true"></i> Ujian Berhasil Dikumpulkan
            </span>
        </div>
        <p class="res-hero-note">Skor untuk ujian ini belum ditampilkan. Hubungi pengawas untuk informasi lebih lanjut.</p>
    </div>
    <?php endif; ?>

    <!-- ── Exam Details ── -->
    <div class="res-card animate-in-delay">
        <h2 class="res-card-title"><i class="bi bi-info-circle" aria-hidden="true"></i>Detail Pengerjaan</h2>
        <div class="res-info-row">
            <span class="res-info-label">Waktu Selesai</span>
            <span class="res-info-val num"><?= $attempt->finished_at ? date('d M Y, H:i', strtotime($attempt->finished_at)) : '-' ?></span>
        </div>
        <div class="res-info-row">
            <span class="res-info-label">Waktu Mulai</span>
            <span class="res-info-val num"><?= $attempt->started_at ? date('d M Y, H:i', strtotime($attempt->started_at)) : '-' ?></span>
        </div>
        <?php if ($showScore): ?>
        <div class="res-info-row">
            <span class="res-info-label">Batas Kelulusan</span>
            <span class="res-info-val num"><?= number_format($passingScore, $passingScore == round($passingScore) ? 0 : 1) ?> / <?= esc($test->max_score) ?></span>
        </div>
        <div class="res-info-row">
            <span class="res-info-label">Akurasi</span>
            <span class="res-info-val num">
                <?php
                    $accuracy = $totalQuestions > 0 ? round(($correctCount / $totalQuestions) * 100) : 0;
                ?>
                <?= (int) $accuracy ?>%
            </span>
        </div>
        <?php endif; ?>
    </div>

    <!-- ── Actions (1 Primary CTA) ── -->
    <div class="res-actions animate-in-delay-2">
        <div class="res-actions-copy">
            <?php if ($allowReview): ?>
                <h2 class="res-actions-title">Review Pembahasan &amp; Jawaban</h2>
                <p class="res-actions-desc">Lihat kembali soal dan jawaban yang Anda pilih<?= $showCorrect ? ' beserta kunci jawaban' : '' ?>.</p>
            <?php else: ?>
                <h2 class="res-actions-title">Langkah Berikutnya</h2>
                <p class="res-actions-desc">Lihat ujian lain yang tersedia atau periksa jadwal ujian berikutnya di dashboard.</p>
            <?php endif; ?>
        </div>
        <div class="res-actions-btns">
            <?php if ($allowReview): ?>
                <a href="<?= base_url('/student/results/review/' . $test->id) ?>" class="res-btn is-primary">
                    <i class="bi bi-journal-text" aria-hidden="true"></i> Buka Review
                </a>
                <a href="<?= base_url('/student/dashboard') ?>" class="res-btn is-secondary">
                    <i class="bi bi-house-door" aria-hidden="true"></i> Dashboard
                </a>
            <?php else: ?>
                <a href="<?= base_url('/student/dashboard') ?>" class="res-btn is-primary">
                    <i class="bi bi-house-door" aria-hidden="true"></i> Kembali ke Dashboard
                </a>
            <?php endif; ?>

            <?php if (\App\Libraries\SebService::isEnabled() && \App\Libraries\SebService::isSebRequest(service('request')) && !\App\Libraries\SebService::hasPendingAttempts((int) session('user_id'))): ?>
                <a href="<?= esc(\App\Libraries\SebService::quitUrl(\App\Libraries\SebService::getOrCreateQuitToken())) ?>" class="res-btn is-danger-outline">
                    <i class="bi bi-box-arrow-right" aria-hidden="true"></i> Keluar dari SEB
                </a>
            <?php endif; ?>
        </div>
    </div>

</div>
<?= $this->endSection() ?>
