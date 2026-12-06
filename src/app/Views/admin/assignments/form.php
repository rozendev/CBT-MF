<?= $this->extend('layouts/admin') ?>
<?= $this->section('page_title') ?><?= $assignment ? 'Edit Tugas' : 'Buat Tugas' ?><?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="fw-bold mb-0"><?= $assignment ? 'Edit Tugas' : 'Buat Tugas Baru' ?></h4>
    <a href="<?= base_url('admin/assignments') ?>" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> Kembali
    </a>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-4">
        <form method="post" enctype="multipart/form-data"
              action="<?= $assignment ? base_url('admin/assignments/update/' . (int) $assignment->id) : base_url('admin/assignments/store') ?>">
            <?= csrf_field() ?>

            <div class="row g-3 mb-3">
                <div class="col-md-8">
                    <label class="form-label fw-semibold" for="title">Judul Tugas <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="title" name="title" maxlength="200" required
                           value="<?= esc(old('title', $assignment->title ?? '')) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold" for="subject_id">Mapel / Bank Soal (Opsional)</label>
                    <select class="form-select" id="subject_id" name="subject_id">
                        <option value="">— Umum —</option>
                        <?php foreach ($subjects as $s): ?>
                            <option value="<?= (int) $s->id ?>" <?= (int) ($assignment->subject_id ?? 0) === (int) $s->id ? 'selected' : '' ?>>
                                <?= esc($s->name) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold" for="description">Instruksi Tugas</label>
                <textarea class="form-control" id="description" name="description" rows="6"><?= esc(old('description', $assignment->description ?? '')) ?></textarea>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <label class="form-label fw-semibold" for="due_at">Tenggat Waktu (Opsional)</label>
                    <input type="datetime-local" class="form-control" id="due_at" name="due_at"
                           value="<?= esc(! empty($assignment->due_at) ? str_replace(' ', 'T', substr((string) $assignment->due_at, 0, 16)) : '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold" for="max_score">Skor Maksimal</label>
                    <input type="number" step="0.5" min="1" max="1000" class="form-control" id="max_score" name="max_score"
                           value="<?= esc(old('max_score', $assignment->max_score ?? '100')) ?>">
                </div>
                <div class="col-md-5">
                    <label class="form-label fw-semibold" for="linked_test_id">Tautkan ke Latihan / Ujian CBT (Opsional)</label>
                    <select class="form-select" id="linked_test_id" name="linked_test_id">
                        <option value="">— Tidak ditautkan —</option>
                        <?php foreach ($tests as $t): ?>
                            <option value="<?= (int) $t->id ?>" <?= (int) ($assignment->linked_test_id ?? 0) === (int) $t->id ? 'selected' : '' ?>>
                                <?= esc($t->name) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold" for="external_url">Tautan Referensi (Opsional)</label>
                    <input type="url" class="form-control" id="external_url" name="external_url" maxlength="500"
                           placeholder="https://drive.google.com/..."
                           value="<?= esc(old('external_url', $assignment->external_url ?? '')) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold" for="attachment">Lampiran Soal/Template (Maks 5 MB: PDF, JPG, PNG, DOCX)</label>
                    <input type="file" class="form-control" id="attachment" name="attachment" accept=".pdf,.jpg,.jpeg,.png,.docx">
                    <?php if (! empty($assignment->attachment_path)): ?>
                        <div class="small mt-1 d-flex align-items-center gap-3">
                            <a href="<?= base_url('admin/assignments/download/' . (int) $assignment->id) ?>">
                                <i class="bi bi-paperclip"></i> <?= esc($assignment->attachment_name) ?>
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
                <div class="small text-secondary mb-2">Kosongkan semua bila tugas berlaku untuk <strong>seluruh siswa</strong>.</div>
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
                    <input class="form-check-input" type="checkbox" id="allow_text_submission" name="allow_text_submission" value="1"
                           <?= (int) ($assignment->allow_text_submission ?? 1) === 1 ? 'checked' : '' ?>>
                    <label class="form-check-label" for="allow_text_submission">Izinkan jawaban teks / tautan</label>
                </div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="allow_file_submission" name="allow_file_submission" value="1"
                           <?= (int) ($assignment->allow_file_submission ?? 1) === 1 ? 'checked' : '' ?>>
                    <label class="form-check-label" for="allow_file_submission">Izinkan unggah file siswa (&le; 5 MB)</label>
                </div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="is_published" name="is_published" value="1"
                           <?= (int) ($assignment->is_published ?? 1) === 1 ? 'checked' : '' ?>>
                    <label class="form-check-label fw-semibold" for="is_published">Tayangkan ke siswa</label>
                </div>
            </div>

            <button type="submit" class="btn btn-primary fw-semibold">
                <i class="bi bi-check-lg me-1"></i> Simpan Tugas
            </button>
        </form>
    </div>
</div>
<?= $this->endSection() ?>
