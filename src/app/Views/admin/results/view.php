<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Nilai Siswa: <?= esc($test->name) ?><?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    .results-view {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --rv-r: var(--radius-lg, 20px);
        --rv-ctl-r: 8px;
        --rv-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .results-view {
        --rv-shadow: 0 0 0 1px var(--border-color), inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .rv-surface {
        background: var(--bg-surface);
        border-radius: var(--rv-r);
        box-shadow: var(--rv-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .rv-surface { background: var(--bg-raised); }

    /* Hairline summary strip */
    .rv-strip {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        margin-bottom: var(--s-5);
    }
    .rv-stat {
        padding: var(--s-4) var(--s-5);
        display: grid;
        gap: var(--s-1);
    }
    .rv-stat + .rv-stat { border-left: 1px solid var(--border-color); }
    .rv-stat-label {
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        line-height: 1.3;
    }
    .rv-stat-val {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 1.625rem;
        font-weight: 600;
        line-height: 1.15;
        letter-spacing: -0.02em;
        color: var(--text-primary);
    }
    .rv-stat-meta {
        font-size: 0.8125rem;
        line-height: 1.35;
        color: var(--text-secondary);
        font-variant-numeric: tabular-nums;
    }
    @media (max-width: 991.98px) {
        .rv-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .rv-stat:nth-child(3) { border-left: none; }
        .rv-stat:nth-child(n+3) { border-top: 1px solid var(--border-color); }
    }
    @media (max-width: 575.98px) {
        .rv-strip { grid-template-columns: minmax(0, 1fr); }
        .rv-stat { padding: var(--s-3) var(--s-4); }
        .rv-stat + .rv-stat { border-left: none; border-top: 1px solid var(--border-color); }
    }

    /* Card header & toolbar */
    .rv-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        min-height: 60px;
        padding: var(--s-3) var(--s-5);
        border-bottom: 1px solid var(--border-color);
    }
    .rv-title {
        display: flex;
        align-items: baseline;
        gap: var(--s-2);
        margin: 0;
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        color: var(--text-primary);
    }
    .rv-count {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        font-weight: 500;
        color: var(--text-tertiary);
    }
    .rv-tools {
        display: flex;
        align-items: center;
        gap: var(--s-2);
        flex-wrap: wrap;
    }
    .rv-tools .btn {
        height: 34px;
        border-radius: var(--rv-ctl-r);
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding-inline: 10px 12px;
        font-size: 0.8125rem;
    }

    /* Operational table */
    .rv-table { margin: 0; }
    .rv-table thead th {
        padding: 10px var(--s-4);
        font-size: 0.6875rem;
        letter-spacing: 0.06em;
        background: var(--bg-raised) !important;
    }
    [data-theme="dark"] .rv-table thead th { background: var(--bg-soft) !important; }
    .rv-table td { padding: 10px var(--s-4); }
    .rv-table th:first-child, .rv-table td:first-child { width: 56px; padding-left: var(--s-5); }
    .rv-table th:last-child, .rv-table td:last-child { padding-right: var(--s-5); }

    .rv-rank {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        color: var(--text-tertiary);
    }
    .rv-name {
        font-size: 0.875rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
    }
    .rv-sub {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        line-height: 1.35;
        color: var(--text-tertiary);
    }
    .rv-num {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        color: var(--text-secondary);
        white-space: nowrap;
    }
    .rv-score {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 1.0625rem;
        font-weight: 700;
        line-height: 1.2;
    }
    .rv-score.is-pass { color: var(--ok); }
    .rv-score.is-fail { color: var(--danger); }

    .rv-actions {
        display: inline-flex;
        align-items: center;
        justify-content: flex-end;
        gap: var(--s-1);
    }
    .rv-btn-detail {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 32px;
        padding-inline: 10px 12px;
        border-radius: var(--rv-ctl-r);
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
    .rv-btn-detail:hover {
        background: var(--brand-softer);
        border-color: var(--brand-color);
        color: var(--brand-strong);
    }
    .rv-icon-btn {
        width: 32px;
        height: 32px;
        display: inline-grid;
        place-items: center;
        padding: 0;
        border: 1px solid transparent;
        border-radius: var(--rv-ctl-r);
        background: transparent;
        color: var(--text-tertiary);
        font-size: 0.9375rem;
        line-height: 1;
        cursor: pointer;
        transition: color 0.15s var(--ease), background-color 0.15s var(--ease);
    }
    .rv-icon-btn:hover {
        color: var(--danger);
        background: var(--danger-soft);
    }
    .rv-icon-btn:focus-visible {
        outline: 2px solid var(--brand-ring);
        outline-offset: 1px;
    }

    @media (max-width: 767.98px) {
        .rv-head { padding-inline: var(--s-4); }
        .rv-table th:first-child, .rv-table td:first-child { padding-left: var(--s-4); }
        .rv-table th:last-child, .rv-table td:last-child { padding-right: var(--s-4); }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$totalAttempts = count($attempts);
$passCount = 0;
$scores = [];
foreach ($attempts as $a) {
    $s = (float) $a->score;
    $scores[] = $s;
    if ($s >= (float) $test->passing_score) {
        $passCount++;
    }
}
$failCount = $totalAttempts - $passCount;
$avgScore = $totalAttempts > 0 ? (array_sum($scores) / $totalAttempts) : null;
$maxAttemptScore = $totalAttempts > 0 ? max($scores) : null;
$minAttemptScore = $totalAttempts > 0 ? min($scores) : null;
$passRate = $totalAttempts > 0 ? (($passCount / $totalAttempts) * 100) : null;
$fmtInt = static fn ($n): string => number_format((int) $n, 0, ',', '.');
?>
<div class="results-view">
    <div class="page-head rise">
        <div>
            <div class="eyebrow">Hasil Ujian</div>
            <h1><?= esc($test->name) ?></h1>
            <p class="sub">Batas kelulusan minimum: <strong class="mono"><?= esc($test->passing_score) ?> / <?= esc($test->max_score) ?></strong></p>
        </div>
        <div class="actions">
            <?php if (!empty($hasManualGrading)): ?>
                <a href="<?= base_url('/admin/results/grade/' . $test->id) ?>" class="btn btn-accent btn-sm">
                    <i class="bi bi-lightning-charge me-1" aria-hidden="true"></i>Koreksi Cepat
                </a>
            <?php endif; ?>
            <?php if (!empty($hasAnalysis)): ?>
                <a href="<?= base_url('/admin/results/analytics/' . $test->id) ?>" class="btn btn-ghost btn-sm">
                    <i class="bi bi-graph-up-arrow me-1" aria-hidden="true"></i>Analitik Hasil
                </a>
                <a href="<?= base_url('/admin/results/analysis/' . $test->id) ?>" class="btn btn-ghost btn-sm">
                    <i class="bi bi-clipboard-data me-1" aria-hidden="true"></i>Analisis Butir
                </a>
            <?php endif; ?>
            <a href="<?= base_url('/admin/results') ?>" class="btn btn-ghost btn-sm">
                <i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Kembali
            </a>
        </div>
    </div>

    <!-- Hairline Summary Strip -->
    <section class="rv-surface rv-strip rise" style="--d:40ms" aria-label="Statistik nilai ujian">
        <div class="rv-stat">
            <span class="rv-stat-label">Peserta Selesai</span>
            <span class="rv-stat-val"><?= $fmtInt($totalAttempts) ?></span>
            <span class="rv-stat-meta"><?= $fmtInt($passCount) ?> lulus · <?= $fmtInt($failCount) ?> belum lulus</span>
        </div>
        <div class="rv-stat">
            <span class="rv-stat-label">Tingkat Kelulusan</span>
            <span class="rv-stat-val"><?= $passRate !== null ? number_format($passRate, 1) . '%' : '—' ?></span>
            <span class="rv-stat-meta">KKM <?= esc($test->passing_score) ?> / <?= esc($test->max_score) ?></span>
        </div>
        <div class="rv-stat">
            <span class="rv-stat-label">Rata-rata Nilai</span>
            <span class="rv-stat-val"><?= $avgScore !== null ? number_format($avgScore, 2) : '—' ?></span>
            <span class="rv-stat-meta">Skala maksimum <?= esc($test->max_score) ?></span>
        </div>
        <div class="rv-stat">
            <span class="rv-stat-label">Rentang Nilai</span>
            <span class="rv-stat-val">
                <?= $minAttemptScore !== null ? number_format($minAttemptScore, 1) . '–' . number_format($maxAttemptScore, 1) : '—' ?>
            </span>
            <span class="rv-stat-meta">Terendah – tertinggi</span>
        </div>
    </section>

    <!-- Daftar Nilai Siswa -->
    <section class="rv-surface rise" style="--d:80ms">
        <div class="rv-head">
            <h2 class="rv-title">
                Daftar Nilai Siswa <span class="rv-count"><?= $fmtInt($totalAttempts) ?></span>
            </h2>
            <div class="rv-tools">
                <form action="<?= base_url('/admin/reports/export') ?>" method="POST" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="report_type" value="test">
                    <input type="hidden" name="test_id" value="<?= $test->id ?>">
                    <button type="submit" class="btn btn-sm <?= empty($hasManualGrading) ? 'btn-accent' : 'btn-ghost' ?>">
                        <i class="bi bi-file-earmark-spreadsheet-fill" aria-hidden="true"></i> Export Nilai
                    </button>
                </form>
                <form action="<?= base_url('/admin/reports/export') ?>" method="POST" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="report_type" value="test_detail">
                    <input type="hidden" name="test_id" value="<?= $test->id ?>">
                    <button type="submit" class="btn btn-sm btn-ghost">
                        <i class="bi bi-list-check" aria-hidden="true"></i> Export Detail Soal
                    </button>
                </form>
                <?php if (!empty($attempts)): ?>
                    <form action="<?= base_url('/admin/tests/reset-attempts/' . $test->id) ?>" method="POST" class="d-inline rv-confirm-form"
                          data-confirm-title="Reset Semua Hasil Ujian Ini?"
                          data-confirm-text="Seluruh nilai dan log jawaban peserta pada ujian ini akan dihapus agar ujian siap diulang dari awal. Pastikan nilai sudah di-export!"
                          data-confirm-btn="Ya, Reset Semua">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-sm btn-danger-soft">
                            <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Reset Semua Hasil
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle rv-table">
                <thead>
                    <tr>
                        <th>Peringkat</th>
                        <th>Peserta</th>
                        <th>Waktu Selesai</th>
                        <th class="text-end">Nilai Akhir</th>
                        <th>Status</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($attempts)): ?>
                        <tr>
                            <td colspan="6">
                                <div class="empty">
                                    <div class="empty-icon"><i class="bi bi-clipboard-x" aria-hidden="true"></i></div>
                                    <h6>Belum ada hasil ujian</h6>
                                    <p>Belum ada siswa yang menyelesaikan ujian pada jadwal ini.</p>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>

                    <?php $i = 1; foreach ($attempts as $attempt): ?>
                        <?php $isPass = (float) $attempt->score >= (float) $test->passing_score; ?>
                        <tr>
                            <td class="rv-rank">#<?= $i++ ?></td>
                            <td>
                                <div class="rv-name"><?= esc($attempt->firstname . ' ' . $attempt->lastname) ?></div>
                                <div class="rv-sub"><?= esc($attempt->registration_number ?: $attempt->username) ?></div>
                            </td>
                            <td class="rv-num"><?= date('d/m/Y H:i', strtotime($attempt->finished_at)) ?></td>
                            <td class="text-end">
                                <span class="rv-score <?= $isPass ? 'is-pass' : 'is-fail' ?>">
                                    <?= number_format((float) $attempt->score, 2) ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($isPass): ?>
                                    <span class="chip ok"><span class="dot"></span> LULUS</span>
                                <?php else: ?>
                                    <span class="chip danger"><span class="dot"></span> TIDAK LULUS</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="rv-actions">
                                    <a href="<?= base_url('/admin/results/detail/' . $attempt->id) ?>" class="rv-btn-detail" title="Lihat Jawaban">
                                        <i class="bi bi-card-checklist" aria-hidden="true"></i> Rincian
                                    </a>
                                    <form action="<?= base_url('/admin/results/delete-attempt/' . $attempt->id) ?>" method="POST" class="d-inline rv-confirm-form"
                                          data-confirm-title="Hapus Hasil Ujian?"
                                          data-confirm-text="Apakah Anda yakin ingin menghapus hasil ujian siswa ini? Data tidak dapat dikembalikan!"
                                          data-confirm-btn="Ya, Hapus">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="rv-icon-btn" title="Hapus Hasil" aria-label="Hapus hasil ujian <?= esc($attempt->firstname) ?>">
                                            <i class="bi bi-trash" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
document.querySelectorAll('.rv-confirm-form').forEach(form => {
    form.addEventListener('submit', e => {
        e.preventDefault();
        Swal.fire({
            title: form.dataset.confirmTitle || 'Konfirmasi',
            text: form.dataset.confirmText || 'Lanjutkan tindakan ini?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: form.dataset.confirmBtn || 'Ya, Lanjutkan',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#d64550'
        }).then(res => {
            if (res.isConfirmed) form.submit();
        });
    });
});
</script>
<?= $this->endSection() ?>
