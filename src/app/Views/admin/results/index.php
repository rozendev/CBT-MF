<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Laporan Nilai Ujian<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    .results-index {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --ri-r: var(--radius-lg, 20px);
        --ri-ctl-r: 8px;
        --ri-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .results-index {
        --ri-shadow: 0 0 0 1px var(--border-color), inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .ri-surface {
        background: var(--bg-surface);
        border-radius: var(--ri-r);
        box-shadow: var(--ri-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .ri-surface { background: var(--bg-raised); }

    /* Hairline summary strip */
    .ri-strip {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        margin-bottom: var(--s-5);
    }
    .ri-stat {
        padding: var(--s-4) var(--s-5);
        display: grid;
        gap: var(--s-1);
    }
    .ri-stat + .ri-stat { border-left: 1px solid var(--border-color); }
    .ri-stat-label {
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        line-height: 1.3;
    }
    .ri-stat-val {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 1.625rem;
        font-weight: 600;
        line-height: 1.15;
        letter-spacing: -0.02em;
        color: var(--text-primary);
    }
    .ri-stat-meta {
        font-size: 0.8125rem;
        line-height: 1.35;
        color: var(--text-secondary);
        font-variant-numeric: tabular-nums;
    }
    @media (max-width: 767.98px) {
        .ri-strip { grid-template-columns: minmax(0, 1fr); }
        .ri-stat { padding: var(--s-3) var(--s-4); }
        .ri-stat + .ri-stat { border-left: none; border-top: 1px solid var(--border-color); }
    }

    /* List header & compact table */
    .ri-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        min-height: 56px;
        padding: var(--s-3) var(--s-5);
        border-bottom: 1px solid var(--border-color);
    }
    .ri-title {
        display: flex;
        align-items: baseline;
        gap: var(--s-2);
        margin: 0;
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        color: var(--text-primary);
    }
    .ri-count {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        font-weight: 500;
        color: var(--text-tertiary);
    }

    .ri-table { margin: 0; }
    .ri-table thead th {
        padding: 10px var(--s-4);
        font-size: 0.6875rem;
        letter-spacing: 0.06em;
        background: var(--bg-raised) !important;
    }
    [data-theme="dark"] .ri-table thead th { background: var(--bg-soft) !important; }
    .ri-table td { padding: 10px var(--s-4); }
    .ri-table th:first-child, .ri-table td:first-child { padding-left: var(--s-5); }
    .ri-table th:last-child, .ri-table td:last-child { padding-right: var(--s-5); }

    .ri-exam {
        display: flex;
        align-items: center;
        gap: var(--s-3);
        min-width: 0;
    }
    .ri-exam-ico {
        width: 32px;
        height: 32px;
        border-radius: var(--ri-ctl-r);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        color: var(--text-secondary);
        display: grid;
        place-items: center;
        font-size: 0.9375rem;
        flex-shrink: 0;
    }
    .ri-exam-name {
        font-size: 0.9375rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
        word-break: break-word;
    }

    .ri-num {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.875rem;
        line-height: 1.3;
    }
    .ri-avg {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.9375rem;
        font-weight: 600;
        color: var(--ok);
    }
    .ri-btn-row {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 32px;
        padding-inline: 10px 12px;
        border-radius: var(--ri-ctl-r);
        border: 1px solid var(--border-color);
        background: transparent;
        color: var(--text-primary);
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1;
        text-decoration: none;
        white-space: nowrap;
        transition: background-color 0.15s var(--ease), border-color 0.15s var(--ease), color 0.15s var(--ease);
    }
    .ri-btn-row:hover {
        background: var(--brand-softer);
        border-color: var(--brand-color);
        color: var(--brand-strong);
    }

    @media (max-width: 767.98px) {
        .ri-head { padding-inline: var(--s-4); }
        .ri-table th:first-child, .ri-table td:first-child { padding-left: var(--s-4); }
        .ri-table th:last-child, .ri-table td:last-child { padding-right: var(--s-4); }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$totalTests = count($tests);
$totalAttempts = 0;
$scoredTestsCount = 0;
$avgSum = 0.0;
foreach ($tests as $t) {
    $att = (int) ($t->total_attempts ?? 0);
    $totalAttempts += $att;
    if ($att > 0) {
        $scoredTestsCount++;
        $avgSum += (float) $t->average_score;
    }
}
$globalAvg = $scoredTestsCount > 0 ? ($avgSum / $scoredTestsCount) : null;
$fmtInt = static fn ($n): string => number_format((int) $n, 0, ',', '.');
?>
<div class="results-index">
    <!-- Page Head -->
    <div class="page-head rise">
        <div>
            <div class="eyebrow">Evaluasi</div>
            <h1>Rekapitulasi Nilai</h1>
            <p class="sub" style="text-wrap: pretty;">Ringkasan pencapaian peserta per ujian — rata-rata nilai dan jumlah yang menyelesaikan.</p>
        </div>
        <div class="actions">
            <a href="<?= base_url('/admin/reports') ?>" class="btn btn-ghost btn-sm">
                <i class="bi bi-file-earmark-spreadsheet me-1" aria-hidden="true"></i> Export Laporan
            </a>
        </div>
    </div>

    <!-- Hairline Stat Strip -->
    <section class="ri-surface ri-strip rise" style="--d:40ms" aria-label="Ringkasan evaluasi">
        <div class="ri-stat">
            <span class="ri-stat-label">Total Ujian</span>
            <span class="ri-stat-val"><?= $fmtInt($totalTests) ?></span>
            <span class="ri-stat-meta"><?= $fmtInt($scoredTestsCount) ?> ujian memiliki nilai</span>
        </div>
        <div class="ri-stat">
            <span class="ri-stat-label">Peserta Selesai</span>
            <span class="ri-stat-val"><?= $fmtInt($totalAttempts) ?></span>
            <span class="ri-stat-meta">Akumulasi attempt selesai</span>
        </div>
        <div class="ri-stat">
            <span class="ri-stat-label">Rata-rata Lintas Ujian</span>
            <span class="ri-stat-val"><?= $globalAvg !== null ? number_format($globalAvg, 2) : '—' ?></span>
            <span class="ri-stat-meta"><?= $globalAvg !== null ? 'Dari ujian berpeserta' : 'Belum ada data nilai' ?></span>
        </div>
    </section>

    <!-- Daftar Ujian -->
    <section class="ri-surface rise" style="--d:80ms">
        <div class="ri-head">
            <h2 class="ri-title">Daftar Ujian <span class="ri-count"><?= $fmtInt($totalTests) ?></span></h2>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle ri-table">
                <thead>
                    <tr>
                        <th>Nama Ujian</th>
                        <th class="text-end">Skala Maks</th>
                        <th class="text-end">Peserta Selesai</th>
                        <th class="text-end">Rata-rata</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($tests)): ?>
                        <tr>
                            <td colspan="5">
                                <div class="empty">
                                    <div class="empty-icon"><i class="bi bi-bar-chart" aria-hidden="true"></i></div>
                                    <h6>Belum ada data ujian</h6>
                                    <p>Setelah ujian dijalankan, rekapitulasi nilai akan tampil di sini.</p>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>

                    <?php foreach ($tests as $test): ?>
                        <tr>
                            <td>
                                <div class="ri-exam">
                                    <div class="ri-exam-ico"><i class="bi bi-clipboard-check" aria-hidden="true"></i></div>
                                    <div class="ri-exam-name"><?= esc($test->name) ?></div>
                                </div>
                            </td>
                            <td class="text-end">
                                <span class="ri-num text-secondary"><?= esc($test->max_score) ?></span>
                            </td>
                            <td class="text-end">
                                <span class="ri-num"><?= $fmtInt($test->total_attempts) ?></span>
                                <span class="small text-secondary ms-1">siswa</span>
                            </td>
                            <td class="text-end">
                                <?php if ($test->total_attempts > 0): ?>
                                    <span class="ri-avg"><?= number_format((float) $test->average_score, 2) ?></span>
                                <?php else: ?>
                                    <span class="ri-num text-tertiary">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <a href="<?= base_url('/admin/results/view/' . $test->id) ?>" class="ri-btn-row">
                                    <i class="bi bi-eye" aria-hidden="true"></i> Lihat Nilai
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
<?= $this->endSection() ?>
