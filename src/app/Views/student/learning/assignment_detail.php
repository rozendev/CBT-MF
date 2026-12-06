<?= $this->extend('layouts/student') ?>
<?= $this->section('page_title') ?><?= esc($assignment->title) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php $isGraded = $submission !== null && (int) $submission->status === 2; ?>
<div class="container py-3" style="max-width: 880px;">
    <div class="mb-3">
        <a href="<?= base_url('student/assignments') ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Kembali ke Daftar Tugas
        </a>
    </div>

    <article class="card border-0 shadow-sm mb-4">
        <div class="card-body p-4">
            <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                <span class="badge bg-primary-subtle text-primary border"><?= esc($assignment->subject_name ?: 'Umum') ?></span>
                <?php if (! empty($assignment->due_at)): ?>
                    <span class="small text-secondary"><i class="bi bi-clock me-1"></i>Tenggat: <strong><?= esc(substr((string) $assignment->due_at, 0, 16)) ?></strong></span>
                <?php endif; ?>
                <span class="small text-secondary">&middot; Skor maks: <strong><?= esc(number_format((float) $assignment->max_score, 0)) ?></strong></span>
            </div>

            <h3 class="fw-bold mb-3"><?= esc($assignment->title) ?></h3>

            <?php if (! empty($assignment->description)): ?>
                <div class="mb-4" style="white-space: pre-wrap; line-height: 1.65;"><?= esc($assignment->description) ?></div>
            <?php endif; ?>

            <div class="d-flex flex-wrap gap-2 pt-3 border-top">
                <?php if (! empty($assignment->attachment_path)): ?>
                    <a href="<?= base_url('student/assignments/download/' . (int) $assignment->id) ?>" class="btn btn-outline-primary btn-sm fw-semibold">
                        <i class="bi bi-download me-1"></i> Lampiran Guru: <?= esc($assignment->attachment_name ?: 'File') ?>
                    </a>
                <?php endif; ?>
                <?php if (! empty($assignment->external_url)): ?>
                    <a href="<?= esc($assignment->external_url) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-secondary btn-sm fw-semibold">
                        <i class="bi bi-box-arrow-up-right me-1"></i> Buka Tautan Referensi
                    </a>
                <?php endif; ?>
                <?php if (! empty($assignment->linked_test_id)): ?>
                    <a href="<?= base_url('student/dashboard#sd-exams') ?>" class="btn btn-primary btn-sm fw-semibold">
                        <i class="bi bi-laptop me-1"></i> Buka Latihan CBT: <?= esc($assignment->linked_test_name ?: 'Ujian') ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </article>

    <!-- Status & Form Pengumpulan Siswa -->
    <div class="card border-0 shadow-sm">
        <div class="card-body p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h5 class="fw-bold mb-0">Pengumpulan Jawaban Anda</h5>
                <?php if ($isGraded): ?>
                    <span class="badge bg-success-subtle text-success border px-3 py-2">
                        Nilai: <?= esc(number_format((float) $submission->score, 1)) ?> / <?= esc(number_format((float) $assignment->max_score, 0)) ?>
                    </span>
                <?php elseif ($submission !== null): ?>
                    <span class="badge bg-info-subtle text-info border px-3 py-2">
                        Terkumpul pada <?= esc(substr((string) $submission->submitted_at, 0, 16)) ?>
                        <?= (int) ($submission->is_late ?? 0) === 1 ? '(Terlambat)' : '' ?>
                    </span>
                <?php else: ?>
                    <span class="badge bg-warning-subtle text-warning border px-3 py-2">Belum Dikumpulkan</span>
                <?php endif; ?>
            </div>

            <?php if ($isGraded): ?>
                <?php if (! empty($submission->feedback)): ?>
                    <div class="alert alert-success small mb-3">
                        <strong>Catatan Guru:</strong> <?= esc($submission->feedback) ?>
                    </div>
                <?php endif; ?>
                <?php if (! empty($submission->answer_text)): ?>
                    <div class="p-3 rounded border mb-3 small" style="white-space: pre-wrap;"><?= esc($submission->answer_text) ?></div>
                <?php endif; ?>
                <div class="d-flex flex-wrap gap-2">
                    <?php if (! empty($submission->attachment_path)): ?>
                        <a href="<?= base_url('student/assignments/my-file/' . (int) $assignment->id) ?>" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-download me-1"></i> File Anda: <?= esc($submission->attachment_name) ?>
                        </a>
                    <?php endif; ?>
                    <?php if (! empty($submission->external_url)): ?>
                        <a href="<?= esc($submission->external_url) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-link-45deg me-1"></i> Tautan Jawaban Anda
                        </a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <form method="post" enctype="multipart/form-data" action="<?= base_url('student/assignments/submit/' . (int) $assignment->id) ?>">
                    <?= csrf_field() ?>

                    <?php if ((int) $assignment->allow_text_submission === 1): ?>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="answer_text">Jawaban Teks</label>
                            <textarea class="form-control" id="answer_text" name="answer_text" rows="5"
                                      placeholder="Tulis jawaban atau ringkasan tugas Anda di sini..."><?= esc(old('answer_text', $submission->answer_text ?? '')) ?></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="external_url">Tautan Jawaban (Opsional: Google Drive / Dokumen)</label>
                            <input type="url" class="form-control" id="external_url" name="external_url" maxlength="500"
                                   placeholder="https://..."
                                   value="<?= esc(old('external_url', $submission->external_url ?? '')) ?>">
                        </div>
                    <?php endif; ?>

                    <?php if ((int) $assignment->allow_file_submission === 1): ?>
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="attachment">Unggah Lampiran (Maks 5 MB: PDF, JPG, PNG, DOCX)</label>
                            <input type="file" class="form-control" id="attachment" name="attachment" accept=".pdf,.jpg,.jpeg,.png,.docx">
                            <?php if (! empty($submission->attachment_path)): ?>
                                <div class="small mt-1">
                                    File tersimpan saat ini:
                                    <a href="<?= base_url('student/assignments/my-file/' . (int) $assignment->id) ?>">
                                        <i class="bi bi-paperclip"></i> <?= esc($submission->attachment_name) ?>
                                    </a>
                                    (unggah file baru jika ingin menggantinya)
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <button type="submit" class="btn btn-primary fw-semibold">
                        <i class="bi bi-send me-1"></i> <?= $submission ? 'Perbarui Pengumpulan' : 'Kumpulkan Tugas' ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
