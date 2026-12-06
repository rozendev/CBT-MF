<?= $this->extend('layouts/admin') ?>
<?= $this->section('page_title') ?>Pengumuman Sekolah<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1">Pengumuman</h4>
        <p class="text-secondary small mb-0">Sampaikan info sekolah atau kelas ke beranda harian siswa.</p>
    </div>
    <a href="<?= base_url('admin/announcements/create') ?>" class="btn btn-primary btn-sm fw-semibold">
        <i class="bi bi-plus-lg me-1"></i> Buat Pengumuman
    </a>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead>
                <tr class="text-secondary">
                    <th>Judul</th>
                    <th>Target Kelas</th>
                    <th>Status</th>
                    <th>Pembuat</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($announcements)): ?>
                    <tr>
                        <td colspan="5" class="text-center text-secondary py-5">
                            <i class="bi bi-megaphone fs-3 d-block mb-2 opacity-50"></i>
                            Belum ada pengumuman. Klik <strong>Buat Pengumuman</strong> untuk memulai.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($announcements as $a): ?>
                        <?php $targets = $groupMap[(int) $a->id] ?? []; ?>
                        <tr>
                            <td>
                                <div class="fw-semibold">
                                    <?php if ((int) $a->is_pinned === 1): ?>
                                        <span class="badge bg-warning-subtle text-warning border me-1"><i class="bi bi-pin-angle-fill"></i> Pin</span>
                                    <?php endif; ?>
                                    <?= esc($a->title) ?>
                                </div>
                                <div class="text-secondary text-truncate" style="max-width: 380px;">
                                    <?= esc(mb_substr(strip_tags((string) $a->content), 0, 110)) ?>
                                </div>
                            </td>
                            <td>
                                <?php if (empty($targets)): ?>
                                    <span class="badge bg-secondary-subtle text-secondary border">Semua Kelas</span>
                                <?php else: ?>
                                    <?php foreach (array_slice($targets, 0, 3) as $gName): ?>
                                        <span class="badge bg-primary-subtle text-primary border me-1"><?= esc($gName) ?></span>
                                    <?php endforeach; ?>
                                    <?php if (count($targets) > 3): ?>
                                        <span class="badge bg-secondary-subtle text-secondary">+<?= count($targets) - 3 ?></span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ((int) $a->is_published === 1): ?>
                                    <span class="badge bg-success-subtle text-success border">Tayang</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary-subtle text-secondary border">Draf</span>
                                <?php endif; ?>
                                <?php if (! empty($a->expires_at)): ?>
                                    <div class="text-secondary" style="font-size: 0.72rem;">s/d <?= esc(substr((string) $a->expires_at, 0, 16)) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><?= esc(trim(($a->author_firstname ?? '') . ' ' . ($a->author_lastname ?? ''))) ?: '-' ?></div>
                                <div class="text-secondary" style="font-size: 0.72rem;"><?= esc(substr((string) ($a->created_at ?? ''), 0, 16)) ?></div>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="<?= base_url('admin/announcements/edit/' . (int) $a->id) ?>" class="btn btn-sm btn-outline-secondary">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form action="<?= base_url('admin/announcements/delete/' . (int) $a->id) ?>" method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus">
                                        <i class="bi bi-trash3"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?= $this->endSection() ?>
