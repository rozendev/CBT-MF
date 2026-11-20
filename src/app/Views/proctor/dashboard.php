<?= $this->extend('layouts/proctor') ?>

<?= $this->section('title') ?>Dashboard Pengawas<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    .exam-card {
        display: flex;
        flex-direction: column;
        height: 100%;
        overflow: hidden;
        transition: transform 0.22s var(--ease), border-color 0.22s var(--ease), box-shadow 0.22s var(--ease);
    }
    .exam-card:hover {
        transform: translateY(-2px);
        border-color: var(--brand-ring);
    }
    .exam-card-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 0.75rem;
        margin-bottom: 0.75rem;
    }
    .exam-card-icon {
        width: 38px;
        height: 38px;
        border-radius: var(--radius-sm);
        background: var(--brand-soft);
        color: var(--brand-color);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.05rem;
        flex-shrink: 0;
    }
    .exam-card-title {
        font-weight: 700;
        font-size: 1.05rem;
        letter-spacing: -0.015em;
        color: var(--text-primary);
        margin: 0;
        line-height: 1.3;
    }
    .exam-card-desc {
        color: var(--text-secondary);
        font-size: 0.86rem;
        margin-bottom: 1rem;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }
    .exam-meta-row {
        font-family: var(--mono);
        font-size: 0.74rem;
        color: var(--text-tertiary);
        display: flex;
        align-items: center;
        gap: 0.45rem;
        padding-top: 0.85rem;
        margin-top: auto;
        margin-bottom: 1rem;
        border-top: 1px dashed var(--border-color);
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$scheduleBadges = [
    'scheduled'    => ['label' => 'Terjadwal (Belum Mulai)', 'class' => 'bg-info'],
    'running'      => ['label' => 'Sedang Berlangsung', 'class' => 'bg-success'],
    'ended_recent' => ['label' => 'Baru Berakhir (<= 1 jam)', 'class' => 'bg-warning'],
    'ended'        => ['label' => 'Jadwal Berakhir', 'class' => 'bg-secondary'],
];
$examCount = is_array($activeExams ?? null) ? count($activeExams) : 0;
?>

<div class="page-head rise">
    <div>
        <div class="eyebrow">Pengawasan · Live Proctor</div>
        <h1>Pilih Ujian Aktif</h1>
        <p class="sub">Pilih ujian yang diaktifkan (enabled) di bawah ini untuk memantau peserta secara live, status kehadiran multi-sinyal, dan status jadwal eksplisit.</p>
    </div>
    <div class="actions">
        <span class="chip">
            <i class="bi bi-broadcast text-primary"></i>
            <span class="mono"><?= $examCount ?></span> ujian aktif
        </span>
    </div>
</div>

<?php if (empty($activeExams)): ?>
    <div class="card rise">
        <div class="empty">
            <div class="empty-icon"><i class="bi bi-inbox"></i></div>
            <h5 class="fw-bold mb-1">Tidak ada ujian aktif saat ini</h5>
            <p class="text-muted mb-0">Ujian yang berstatus aktif (enabled) akan otomatis muncul di sini agar dapat diawasi secara real-time.</p>
        </div>
    </div>
<?php else: ?>
    <div class="row g-3 rise">
        <?php foreach ($activeExams as $exam): ?>
            <?php
            $schedState = (string) ($exam->schedule_state ?? 'running');
            $schedMeta  = $scheduleBadges[$schedState] ?? ['label' => 'Berlangsung', 'class' => 'bg-success'];
            ?>
            <div class="col-md-6 col-xl-4">
                <div class="card exam-card">
                    <div class="card-body p-4 d-flex flex-column">
                        <div class="exam-card-head">
                            <div class="d-flex align-items-center gap-2 min-w-0">
                                <span class="exam-card-icon" aria-hidden="true"><i class="bi bi-journal-check"></i></span>
                                <h2 class="exam-card-title text-truncate" title="<?= esc($exam->name) ?>"><?= esc($exam->name) ?></h2>
                            </div>
                        </div>

                        <div class="mb-2">
                            <span class="badge <?= esc($schedMeta['class']) ?>" data-schedule-state="<?= esc($schedState) ?>">
                                <?= esc($schedMeta['label']) ?>
                            </span>
                        </div>

                        <p class="exam-card-desc">
                            <?= !empty($exam->description) ? esc($exam->description) : 'Tidak ada keterangan tambahan untuk ujian ini.' ?>
                        </p>

                        <div class="exam-meta-row">
                            <i class="bi bi-clock"></i>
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

                        <a href="<?= base_url('proctor/live/' . $exam->id) ?>" class="btn btn-primary w-100">
                            <i class="bi bi-broadcast me-2"></i>Masuk Live Proctor
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>
