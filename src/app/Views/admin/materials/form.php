<?= $this->extend('layouts/admin') ?>
<?= $this->section('page_title') ?><?= $material ? 'Edit Materi' : 'Tambah Materi' ?><?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="fw-bold mb-0"><?= $material ? 'Edit Materi Pembelajaran' : 'Tambah Materi Pembelajaran' ?></h4>
    <a href="<?= base_url('admin/materials') ?>" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> Kembali
    </a>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-4">
        <form method="post" enctype="multipart/form-data"
              action="<?= $material ? base_url('admin/materials/update/' . (int) $material->id) : base_url('admin/materials/store') ?>">
            <?= csrf_field() ?>

            <div class="row g-3 mb-3">
                <div class="col-md-8">
                    <label class="form-label fw-semibold" for="title">Judul Materi <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="title" name="title" maxlength="200" required
                           value="<?= esc(old('title', $material->title ?? '')) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold" for="subject_id">Mapel / Bank Soal (Opsional)</label>
                    <select class="form-select" id="subject_id" name="subject_id">
                        <option value="">— Umum —</option>
                        <?php foreach ($subjects as $s): ?>
                            <option value="<?= (int) $s->id ?>" <?= (int) ($material->subject_id ?? 0) === (int) $s->id ? 'selected' : '' ?>>
                                <?= esc($s->name) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold" for="content">Ringkasan / Isi Materi</label>
                <textarea class="form-control" id="content" name="content" rows="7"><?= esc(old('content', $material->content ?? '')) ?></textarea>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold" for="external_url">Tautan Eksternal (Opsional)</label>
                    <input type="url" class="form-control" id="external_url" name="external_url" maxlength="500"
                           placeholder="https://drive.google.com/... atau https://youtube.com/..."
                           value="<?= esc(old('external_url', $material->external_url ?? '')) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold" for="attachment">Lampiran File (Maks 5 MB: PDF, JPG, PNG, DOCX)</label>
                    <input type="file" class="form-control" id="attachment" name="attachment" accept=".pdf,.jpg,.jpeg,.png,.docx">
                    <?php if (! empty($material->attachment_path)): ?>
                        <div class="small mt-1 d-flex align-items-center gap-3">
                            <a href="<?= base_url('admin/materials/download/' . (int) $material->id) ?>">
                                <i class="bi bi-paperclip"></i> <?= esc($material->attachment_name) ?>
                            </a>
                            <label class="form-check form-check-inline mb-0 text-danger">
                                <input class="form-check-input" type="checkbox" name="remove_attachment" value="1">
                                <span class="form-check-label">Hapus lampiran</span>
                            </label>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold">Target Kelas / Grup</label>
                <div class="small text-secondary mb-2">Kosongkan semua bila materi berlaku untuk <strong>seluruh siswa</strong>.</div>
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

            <div class="form-check form-switch mb-4">
                <input class="form-check-input" type="checkbox" id="is_published" name="is_published" value="1"
                       <?= (int) ($material->is_published ?? 1) === 1 ? 'checked' : '' ?>>
                <label class="form-check-label fw-semibold" for="is_published">Tayangkan ke siswa</label>
            </div>

            <button type="submit" class="btn btn-primary fw-semibold">
                <i class="bi bi-check-lg me-1"></i> Simpan Materi
            </button>
        </form>
    </div>
</div>
<?= $this->endSection() ?>
