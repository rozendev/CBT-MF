<?= $this->extend('layouts/student') ?>
<?= $this->section('page_title') ?>Materi Pembelajaran<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="container py-3" style="max-width: 960px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">Materi Pembelajaran</h4>
            <p class="text-secondary small mb-0">Bahan bacaan, tautan, dan lampiran dari guru untuk kelas Anda.</p>
        </div>
        <a href="<?= base_url('student/dashboard') ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Beranda
        </a>
    </div>

    <?php if (empty($materials)): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-body text-center text-secondary py-5">
                <i class="bi bi-book fs-2 d-block mb-2 opacity-50"></i>
                Belum ada materi pembelajaran yang tersedia untuk kelas Anda.
            </div>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($materials as $m): ?>
                <div class="col-md-6">
                    <a href="<?= base_url('student/materials/' . (int) $m->id) ?>" class="card border-0 shadow-sm h-100 text-decoration-none text-reset">
                        <div class="card-body p-4 d-flex flex-column">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="badge bg-primary-subtle text-primary border"><?= esc($m->subject_name ?: 'Umum') ?></span>
                                <span class="small text-secondary"><?= esc(substr((string) ($m->created_at ?? ''), 0, 10)) ?></span>
                            </div>
                            <h5 class="fw-bold h6 mb-2"><?= esc($m->title) ?></h5>
                            <p class="small text-secondary mb-3 flex-grow-1">
                                <?= esc(mb_substr(strip_tags((string) ($m->content ?? '')), 0, 130)) ?>
                            </p>
                            <div class="d-flex flex-wrap gap-2 small">
                                <?php if (! empty($m->attachment_path)): ?>
                                    <span class="badge bg-info-subtle text-info border"><i class="bi bi-paperclip me-1"></i>Lampiran</span>
                                <?php endif; ?>
                                <?php if (! empty($m->external_url)): ?>
                                    <span class="badge bg-secondary-subtle text-secondary border"><i class="bi bi-link-45deg me-1"></i>Tautan</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
