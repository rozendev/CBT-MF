<?= $this->extend('layouts/admin') ?>
<?= $this->section('page_title') ?><?= $announcement ? 'Edit Pengumuman' : 'Buat Pengumuman' ?><?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="fw-bold mb-0"><?= $announcement ? 'Edit Pengumuman' : 'Buat Pengumuman Baru' ?></h4>
    <a href="<?= base_url('admin/announcements') ?>" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> Kembali
    </a>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-4">
        <form method="post" action="<?= $announcement ? base_url('admin/announcements/update/' . (int) $announcement->id) : base_url('admin/announcements/store') ?>">
            <?= csrf_field() ?>

            <div class="mb-3">
                <label class="form-label fw-semibold" for="title">Judul Pengumuman <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="title" name="title" maxlength="200" required
                       value="<?= esc(old('title', $announcement->title ?? '')) ?>">
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold" for="content">Isi Pengumuman <span class="text-danger">*</span></label>
                <textarea class="form-control" id="content" name="content" rows="6" required><?= esc(old('content', $announcement->content ?? '')) ?></textarea>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold" for="published_at">Mulai Tayang (Opsional)</label>
                    <input type="datetime-local" class="form-control" id="published_at" name="published_at"
                           value="<?= esc(! empty($announcement->published_at) ? str_replace(' ', 'T', substr((string) $announcement->published_at, 0, 16)) : '') ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold" for="expires_at">Berakhir Pada (Opsional)</label>
                    <input type="datetime-local" class="form-control" id="expires_at" name="expires_at"
                           value="<?= esc(! empty($announcement->expires_at) ? str_replace(' ', 'T', substr((string) $announcement->expires_at, 0, 16)) : '') ?>">
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold">Target Kelas / Grup</label>
                <div class="small text-secondary mb-2">Kosongkan semua bila pengumuman berlaku untuk <strong>seluruh siswa</strong>.</div>
                <div class="d-flex flex-wrap gap-2 p-3 rounded border">
                    <?php foreach ($groups as $g): ?>
                        <?php $checked = in_array((int) $g->id, $selectedGroups, true); ?>
                        <label class="form-check form-check-inline mb-0 small">
                            <input class="form-check-input" type="checkbox" name="group_ids[]" value="<?= (int) $g->id ?>" <?= $checked ? 'checked' : '' ?>>
                            <span class="form-check-label"><?= esc($g->name) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-4 mb-4">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="is_pinned" name="is_pinned" value="1"
                           <?= (int) ($announcement->is_pinned ?? 0) === 1 ? 'checked' : '' ?>>
                    <label class="form-check-label fw-semibold" for="is_pinned">Sematkan di atas (Pin)</label>
                </div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="is_published" name="is_published" value="1"
                           <?= (int) ($announcement->is_published ?? 1) === 1 ? 'checked' : '' ?>>
                    <label class="form-check-label fw-semibold" for="is_published">Tayangkan sekarang</label>
                </div>
            </div>

            <button type="submit" class="btn btn-primary fw-semibold">
                <i class="bi bi-check-lg me-1"></i> Simpan Pengumuman
            </button>
        </form>
    </div>
</div>
<?= $this->endSection() ?>
