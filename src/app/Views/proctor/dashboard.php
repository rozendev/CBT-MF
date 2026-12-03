<?= $this->extend('layouts/proctor') ?>

<?= $this->section('page_title') ?>Dashboard Pengawas<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       PROCTOR DASHBOARD — scoped tokens
       Spacing: 4 · 8 · 12 · 16 · 24 · 32
       Concentric radii: card --pd-r (20px) -> pad 12px -> inner 8px
       ════════════════════════════════════════════════════════════ */
    .proctor-dash {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --pd-r: var(--radius-lg, 20px);
        --pd-p: var(--s-3);
        --pd-ctl-r: max(0px, calc(var(--pd-r) - var(--pd-p)));
        --pd-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .proctor-dash {
        --pd-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .proctor-dash .pd-mono {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
    }

    .proctor-dash .pd-empty-surface {
        background: var(--bg-surface);
        border-radius: var(--pd-r);
        box-shadow: var(--pd-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .proctor-dash .pd-empty-surface { background: var(--bg-raised); }

    /* Intrinsic CSS Grid */
    .proctor-dash .pd-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(min(100%, 300px), 1fr));
        gap: var(--s-4);
    }

    .proctor-dash .exam-card {
        display: flex;
        flex-direction: column;
        gap: var(--s-3);
        padding: var(--pd-p);
        background: var(--bg-surface);
        border-radius: var(--pd-r);
        box-shadow: var(--pd-shadow);
        overflow: clip;
        transition: transform 0.2s var(--ease), box-shadow 0.2s var(--ease);
    }
    [data-theme="dark"] .proctor-dash .exam-card { background: var(--bg-raised); }
    .proctor-dash .exam-card:hover {
        transform: translateY(-2px);
    }
    @supports (grid-template-rows: subgrid) {
        .proctor-dash .pd-grid {
            grid-auto-rows: auto;
        }
        .proctor-dash .exam-card {
            display: grid;
            grid-row: span 4;
            grid-template-rows: subgrid;
            row-gap: var(--s-3);
        }
    }

    .proctor-dash .exam-card-head {
        display: flex;
        align-items: center;
        gap: var(--s-3);
        padding: var(--s-2) var(--s-2) 0;
        min-width: 0;
    }
    .proctor-dash .exam-card-icon {
        width: 36px;
        height: 36px;
        border-radius: var(--pd-ctl-r);
        background: var(--bg-soft);
        color: var(--text-secondary);
        display: inline-grid;
        place-items: center;
        font-size: 1rem;
        line-height: 1;
        flex: 0 0 auto;
    }
    .proctor-dash .exam-card.is-running .exam-card-icon {
        background: var(--brand-soft);
        color: var(--brand-color);
    }
    .proctor-dash .exam-card-title {
        font-weight: 700;
        font-size: 1rem;
        letter-spacing: -0.015em;
        color: var(--text-primary);
        margin: 0;
        line-height: 1.25;
        text-wrap: balance;
        min-width: 0;
    }

    .proctor-dash .exam-card-status {
        padding-inline: var(--s-2);
    }
    .proctor-dash .pd-sched-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 24px;
        padding-inline: 8px 10px;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1;
    }
    .proctor-dash .pd-sched-pill .dot {
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: currentColor;
    }
    .proctor-dash .pd-sched-pill.is-running { background: var(--ok-soft); color: var(--ok); }
    .proctor-dash .pd-sched-pill.is-scheduled { background: var(--bg-soft); color: var(--text-secondary); }
    .proctor-dash .pd-sched-pill.is-ended-recent { background: var(--warn-soft); color: var(--warn); }
    .proctor-dash .pd-sched-pill.is-ended { background: var(--bg-soft); color: var(--text-tertiary); }

    .proctor-dash .exam-card-desc {
        padding-inline: var(--s-2);
        color: var(--text-secondary);
        font-size: 0.84375rem;
        line-height: 1.5;
        margin: 0;
        max-width: 65ch;
        text-wrap: pretty;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    .proctor-dash .exam-card-foot {
        margin-top: auto;
        display: grid;
        gap: var(--s-3);
        padding-top: var(--s-3);
        border-top: 1px solid var(--border-color);
    }
    .proctor-dash .exam-meta-row {
        padding-inline: var(--s-2);
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        line-height: 1.3;
        color: var(--text-tertiary);
        display: flex;
        align-items: center;
        gap: var(--s-2);
    }
    .proctor-dash .exam-cta {
        min-height: 38px;
        border-radius: var(--pd-ctl-r);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: var(--s-2);
        font-size: 0.84375rem;
        font-weight: 600;
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$scheduleBadges = [
    'scheduled'    => ['label' => 'Terjadwal (Belum Mulai)', 'class' => 'is-scheduled'],
    'running'      => ['label' => 'Sedang Berlangsung', 'class' => 'is-running'],
    'ended_recent' => ['label' => 'Baru Berakhir (<= 1 jam)', 'class' => 'is-ended-recent'],
    'ended'        => ['label' => 'Jadwal Berakhir', 'class' => 'is-ended'],
];
$examCount = is_array($activeExams ?? null) ? count($activeExams) : 0;
?>

<div class="proctor-dash">
    <div class="page-head rise">
        <div>
            <div class="eyebrow">Pengawasan · Live Proctor</div>
            <h1>Pilih Ujian Aktif</h1>
            <p class="sub">Pilih ujian yang diaktifkan (enabled) di bawah ini untuk memantau peserta secara live, status kehadiran multi-sinyal, dan status jadwal eksplisit.</p>
        </div>
        <div class="actions">
            <?php if (!empty($scopeGroupNames)): ?>
                <span class="chip" title="Akun Anda ditugaskan khusus ke ruang/grup ini">
                    <i class="bi bi-door-open text-primary" aria-hidden="true"></i>
                    <span>Ruang: <?= esc(implode(', ', $scopeGroupNames)) ?></span>
                </span>
            <?php endif; ?>
            <span class="chip">
                <i class="bi bi-broadcast text-primary" aria-hidden="true"></i>
                <span class="pd-mono"><?= $examCount ?></span> ujian aktif
            </span>
        </div>
    </div>

    <?php if (empty($activeExams)): ?>
        <div class="pd-empty-surface rise">
            <div class="empty">
                <div class="empty-icon"><i class="bi bi-inbox" aria-hidden="true"></i></div>
                <h5 class="fw-bold mb-1">Tidak ada ujian aktif saat ini</h5>
                <p class="text-muted mb-0">Ujian yang berstatus aktif (enabled) akan otomatis muncul di sini agar dapat diawasi secara real-time.</p>
            </div>
        </div>
    <?php else: ?>
        <div class="pd-grid rise">
            <?php foreach ($activeExams as $exam): ?>
                <?php
                $schedState = (string) ($exam->schedule_state ?? 'running');
                $schedMeta  = $scheduleBadges[$schedState] ?? ['label' => 'Berlangsung', 'class' => 'is-running'];
                $isRunning  = $schedState === 'running';
                ?>
                <article class="exam-card<?= $isRunning ? ' is-running' : '' ?>">
                    <div class="exam-card-head">
                        <span class="exam-card-icon" aria-hidden="true"><i class="bi bi-journal-check"></i></span>
                        <h2 class="exam-card-title" title="<?= esc($exam->name) ?>"><?= esc($exam->name) ?></h2>
                    </div>

                    <div class="exam-card-status">
                        <span class="pd-sched-pill <?= esc($schedMeta['class']) ?>" data-schedule-state="<?= esc($schedState) ?>">
                            <span class="dot" aria-hidden="true"></span>
                            <span><?= esc($schedMeta['label']) ?></span>
                        </span>
                    </div>

                    <p class="exam-card-desc">
                        <?= !empty($exam->description) ? esc($exam->description) : 'Tidak ada keterangan tambahan untuk ujian ini.' ?>
                    </p>

                    <div class="exam-card-foot">
                        <div class="exam-meta-row">
                            <i class="bi bi-clock" aria-hidden="true"></i>
                            <?php if (!empty($exam->begin_time) || !empty($exam->end_time)): ?>
                                <span>
                                    <?= !empty($exam->begin_time) ? esc(date('d M H:i', strtotime((string) $exam->begin_time))) : '?' ?>
                                    &ndash;
                                    <?= !empty($exam->end_time) ? esc(date('d M H:i', strtotime((string) $exam->end_time))) : '?' ?>
                                </span>
                            <?php else: ?>
                                <span>Jadwal fleksibel</span>
                            <?php endif; ?>
                        </div>

                        <a href="<?= base_url('proctor/live/' . $exam->id) ?>"
                           class="btn exam-cta w-100 <?= $isRunning ? 'btn-primary' : 'btn-ghost' ?>">
                            <i class="bi bi-broadcast" aria-hidden="true"></i>
                            <span>Masuk Live Proctor</span>
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
