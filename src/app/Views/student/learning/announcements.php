<?= $this->extend('layouts/student') ?>
<?= $this->section('page_title') ?>Pengumuman<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="container py-3" style="max-width: 920px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">Pengumuman Sekolah</h4>
            <p class="text-secondary small mb-0">Informasi resmi untuk sekolah dan kelas Anda.</p>
        </div>
        <a href="<?= base_url('student/dashboard') ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Beranda
        </a>
    </div>

    <?php if (empty($announcements)): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-body text-center text-secondary py-5">
                <i class="bi bi-megaphone fs-2 d-block mb-2 opacity-50"></i>
                Belum ada pengumuman aktif saat ini.
            </div>
        </div>
    <?php else: ?>
        <div class="d-grid gap-3">
            <?php foreach ($announcements as $a): ?>
                <article class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                            <h5 class="fw-bold mb-0">
                                <?php if ((int) $a->is_pinned === 1): ?>
                                    <span class="badge bg-warning-subtle text-warning border me-1 align-middle" style="font-size: 0.72rem;">Pin</span>
                                <?php endif; ?>
                                <?= esc($a->title) ?>
                            </h5>
                            <span class="small text-secondary"><?= esc(substr((string) ($a->published_at ?: $a->created_at), 0, 16)) ?></span>
                        </div>
                        <div class="small text-secondary mb-3">
                            Oleh: <?= esc(trim(($a->author_firstname ?? '') . ' ' . ($a->author_lastname ?? ''))) ?: 'Admin Sekolah' ?>
                        </div>
                        <div style="white-space: pre-wrap; line-height: 1.65;"><?= esc($a->content) ?></div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
