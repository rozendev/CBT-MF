<?= $this->extend('layouts/admin') ?>
<?= $this->section('page_title') ?>Manajemen Tugas<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1">Manajemen Tugas</h4>
        <p class="text-secondary small mb-0">Buat tugas harian (teks, lampiran, atau latihan CBT), pantau pengumpulan, dan beri nilai.</p>
    </div>
    <a href="<?= base_url('admin/assignments/create') ?>" class="btn btn-primary btn-sm fw-semibold">
        <i class="bi bi-plus-lg me-1"></i> Buat Tugas
    </a>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead>
                <tr class="text-secondary">
                    <th>Judul Tugas</th>
                    <th>Mapel</th>
                    <th>Target Kelas</th>
                    <th>Tenggat</th>
                    <th class="text-center">Pengumpulan</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($assignments)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-secondary py-5">
                            <i class="bi bi-clipboard-check fs-3 d-block mb-2 opacity-50"></i>
                            Belum ada tugas. Klik <strong>Buat Tugas</strong> untuk membuat tugas baru.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($assignments as $a): ?>
                        <?php
                            $targets = $groupMap[(int) $a->id] ?? [];
                            $st      = $statsMap[(int) $a->id] ?? ['total' => 0, 'graded' => 0];
                        ?>
                        <tr>
                            <td>
                                <div class="fw-semibold">
                                    <?= esc($a->title) ?>
                                    <?php if ((int) $a->is_published !== 1): ?>
                                        <span class="badge bg-secondary-subtle text-secondary border ms-1">Draf</span>
                                    <?php endif; ?>
                                </div>
                                <?php if (! empty($a->linked_test_name)): ?>
                                    <div class="small text-primary mt-1">
                                        <i class="bi bi-laptop me-1"></i>Tautan CBT: <?= esc($a->linked_test_name) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td><?= esc($a->subject_name ?: 'Umum') ?></td>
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
                            <td class="sp-num">
                                <?= ! empty($a->due_at) ? esc(substr((string) $a->due_at, 0, 16)) : '<span class="text-secondary">Tanpa batas</span>' ?>
                            </td>
                            <td class="text-center">
                                <a href="<?= base_url('admin/assignments/submissions/' . (int) $a->id) ?>" class="btn btn-sm btn-outline-primary py-0 px-2">
                                    <?= (int) $st['total'] ?> kumpul · <?= (int) $st['graded'] ?> dinilai
                                </a>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="<?= base_url('admin/assignments/edit/' . (int) $a->id) ?>" class="btn btn-sm btn-outline-secondary">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form action="<?= base_url('admin/assignments/delete/' . (int) $a->id) ?>" method="post" class="d-inline">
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
