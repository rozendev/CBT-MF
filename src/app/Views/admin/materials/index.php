<?= $this->extend('layouts/admin') ?>
<?= $this->section('page_title') ?>Materi Pembelajaran<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1">Materi Pembelajaran</h4>
        <p class="text-secondary small mb-0">Bagikan catatan, tautan video/referensi, atau lampiran PDF/DOCX/gambar (maks 5 MB) ke kelas.</p>
    </div>
    <a href="<?= base_url('admin/materials/create') ?>" class="btn btn-primary btn-sm fw-semibold">
        <i class="bi bi-plus-lg me-1"></i> Tambah Materi
    </a>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead>
                <tr class="text-secondary">
                    <th>Judul &amp; Lampiran</th>
                    <th>Mapel / Bank Soal</th>
                    <th>Target Kelas</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($materials)): ?>
                    <tr>
                        <td colspan="5" class="text-center text-secondary py-5">
                            <i class="bi bi-book fs-3 d-block mb-2 opacity-50"></i>
                            Belum ada materi. Klik <strong>Tambah Materi</strong> untuk membuat materi baru.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($materials as $m): ?>
                        <?php $targets = $groupMap[(int) $m->id] ?? []; ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= esc($m->title) ?></div>
                                <div class="d-flex flex-wrap gap-2 mt-1">
                                    <?php if (! empty($m->attachment_path)): ?>
                                        <a href="<?= base_url('admin/materials/download/' . (int) $m->id) ?>" class="badge bg-info-subtle text-info border text-decoration-none">
                                            <i class="bi bi-paperclip me-1"></i><?= esc($m->attachment_name ?: 'Lampiran') ?>
                                        </a>
                                    <?php endif; ?>
                                    <?php if (! empty($m->external_url)): ?>
                                        <a href="<?= esc($m->external_url) ?>" target="_blank" rel="noopener noreferrer" class="badge bg-secondary-subtle text-secondary border text-decoration-none">
                                            <i class="bi bi-link-45deg me-1"></i>Tautan
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td><?= esc($m->subject_name ?: 'Umum') ?></td>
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
                                <?php if ((int) $m->is_published === 1): ?>
                                    <span class="badge bg-success-subtle text-success border">Tayang</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary-subtle text-secondary border">Draf</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="<?= base_url('admin/materials/edit/' . (int) $m->id) ?>" class="btn btn-sm btn-outline-secondary">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form action="<?= base_url('admin/materials/delete/' . (int) $m->id) ?>" method="post" class="d-inline">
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
