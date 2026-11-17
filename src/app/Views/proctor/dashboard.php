<?= $this->extend('layouts/proctor') ?>

<?= $this->section('title') ?>Dashboard Pengawas<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$scheduleBadges = [
    'scheduled'    => ['label' => 'Terjadwal (Belum Mulai)', 'class' => 'bg-info text-dark'],
    'running'      => ['label' => 'Sedang Berlangsung', 'class' => 'bg-success'],
    'ended_recent' => ['label' => 'Baru Berakhir (<= 1 jam)', 'class' => 'bg-warning text-dark'],
    'ended'        => ['label' => 'Jadwal Berakhir', 'class' => 'bg-secondary'],
];
?>
<div class="row mb-4">
    <div class="col-12">
        <h3 class="fw-bold">Pilih Ujian Aktif</h3>
        <p class="text-muted">Pilih ujian yang diaktifkan (enabled) di bawah ini untuk memantau peserta secara live dan melihat status jadwal eksplisit.</p>
    </div>
</div>

<div class="row">
    <?php if (empty($activeExams)): ?>
        <div class="col-12 text-center py-5">
            <i class="bi bi-inbox fs-1 text-muted d-block mb-3"></i>
            <h5 class="text-muted">Tidak ada ujian aktif saat ini.</h5>
        </div>
    <?php else: ?>
        <?php foreach ($activeExams as $exam): ?>
            <?php
            $schedState = (string) ($exam->schedule_state ?? 'running');
            $schedMeta  = $scheduleBadges[$schedState] ?? ['label' => 'Berlangsung', 'class' => 'bg-success'];
            ?>
            <div class="col-md-4 mb-4">
                <div class="card h-100 shadow-sm border-0">
                    <div class="card-body d-flex flex-column">
                        <h5 class="card-title fw-bold text-primary mb-2">
                            <i class="bi bi-journal-check me-2"></i><?= esc($exam->name) ?>
                        </h5>
                        <p class="card-text text-muted small mb-2"><i class="bi bi-info-circle me-1"></i> <?= esc($exam->description ?? '-') ?></p>
                        <?php if (!empty($exam->begin_time) || !empty($exam->end_time)): ?>
                            <p class="card-text text-muted small mb-3">
                                <i class="bi bi-clock me-1"></i>
                                <?= !empty($exam->begin_time) ? esc(date('d M H:i', strtotime((string) $exam->begin_time))) : '?' ?>
                                &ndash;
                                <?= !empty($exam->end_time) ? esc(date('d M H:i', strtotime((string) $exam->end_time))) : '?' ?>
                            </p>
                        <?php endif; ?>
                        <p class="card-text mb-4 mt-auto">
                            <span class="badge <?= esc($schedMeta['class']) ?>" data-schedule-state="<?= esc($schedState) ?>">
                                <?= esc($schedMeta['label']) ?>
                            </span>
                        </p>
                        <a href="<?= base_url('proctor/live/' . $exam->id) ?>" class="btn btn-primary w-100 fw-bold">
                            <i class="bi bi-broadcast me-2"></i> Masuk Live Proctor
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
