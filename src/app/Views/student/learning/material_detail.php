<?= $this->extend('layouts/student') ?>
<?= $this->section('page_title') ?><?= esc($material->title) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="container py-3" style="max-width: 880px;">
    <div class="mb-3">
        <a href="<?= base_url('student/materials') ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Kembali ke Materi
        </a>
    </div>

    <article class="card border-0 shadow-sm">
        <div class="card-body p-4">
            <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                <span class="badge bg-primary-subtle text-primary border"><?= esc($material->subject_name ?: 'Umum') ?></span>
                <span class="small text-secondary">
                    Oleh <?= esc(trim(($material->author_firstname ?? '') . ' ' . ($material->author_lastname ?? ''))) ?: 'Guru' ?>
                    &middot; <?= esc(substr((string) ($material->created_at ?? ''), 0, 16)) ?>
                </span>
            </div>

            <h3 class="fw-bold mb-3"><?= esc($material->title) ?></h3>

            <?php if (! empty($material->content)): ?>
                <div class="mb-4" style="white-space: pre-wrap; line-height: 1.7;"><?= esc($material->content) ?></div>
            <?php endif; ?>

            <div class="d-flex flex-wrap gap-2 pt-3 border-top">
                <?php if (! empty($material->attachment_path)): ?>
                    <a href="<?= base_url('student/materials/download/' . (int) $material->id) ?>" class="btn btn-primary btn-sm fw-semibold">
                        <i class="bi bi-download me-1"></i> Unduh Lampiran: <?= esc($material->attachment_name ?: 'File') ?>
                    </a>
                <?php endif; ?>
                <?php if (! empty($material->external_url)): ?>
                    <a href="<?= esc($material->external_url) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary btn-sm fw-semibold">
                        <i class="bi bi-box-arrow-up-right me-1"></i> Buka Tautan Materi
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </article>
</div>
<?= $this->endSection() ?>
