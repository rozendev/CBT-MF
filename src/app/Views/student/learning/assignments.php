<?= $this->extend('layouts/student') ?>
<?= $this->section('page_title') ?>Daftar Tugas<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="container py-3" style="max-width: 960px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">Tugas Saya</h4>
            <p class="text-secondary small mb-0">Kumpulkan jawaban tugas dan pantau nilai serta catatan dari guru.</p>
        </div>
        <a href="<?= base_url('student/dashboard') ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Beranda
        </a>
    </div>

    <?php if (empty($assignments)): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-body text-center text-secondary py-5">
                <i class="bi bi-clipboard-check fs-2 d-block mb-2 opacity-50"></i>
                Belum ada tugas yang diberikan untuk kelas Anda.
            </div>
        </div>
    <?php else: ?>
        <div class="d-grid gap-3">
            <?php foreach ($assignments as $a): ?>
                <a href="<?= base_url('student/assignments/' . (int) $a->id) ?>" class="card border-0 shadow-sm text-decoration-none text-reset">
                    <div class="card-body p-3 p-md-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <div>
                            <div class="d-flex flex-wrap gap-2 align-items-center mb-1">
                                <span class="badge bg-primary-subtle text-primary border"><?= esc($a->subject_name ?: 'Umum') ?></span>
                                <?php if (! empty($a->due_at)): ?>
                                    <span class="small text-secondary"><i class="bi bi-calendar-event me-1"></i>Tenggat: <?= esc(substr((string) $a->due_at, 0, 16)) ?></span>
                                <?php endif; ?>
                            </div>
                            <h5 class="fw-bold h6 mb-1"><?= esc($a->title) ?></h5>
                            <?php if (! empty($a->linked_test_name)): ?>
                                <div class="small text-primary"><i class="bi bi-laptop me-1"></i>Terkait Latihan CBT: <?= esc($a->linked_test_name) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="text-end">
                            <?php if ((int) ($a->submission_status ?? 0) === 2): ?>
                                <span class="badge bg-success-subtle text-success border px-3 py-2">
                                    Dinilai: <?= esc(number_format((float) $a->submission_score, 1)) ?> / <?= esc(number_format((float) $a->max_score, 0)) ?>
                                </span>
                            <?php elseif (! empty($a->submission_id)): ?>
                                <span class="badge bg-info-subtle text-info border px-3 py-2">
                                    Sudah Dikumpulkan <?= (int) ($a->submission_is_late ?? 0) === 1 ? '(Terlambat)' : '' ?>
                                </span>
                            <?php else: ?>
                                <span class="badge bg-warning-subtle text-warning border px-3 py-2">Belum Dikumpulkan</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
