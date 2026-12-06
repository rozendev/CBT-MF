<?= $this->extend('layouts/admin') ?>
<?= $this->section('page_title') ?>Pengumpulan Tugas: <?= esc($assignment->title) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h4 class="fw-bold mb-1"><?= esc($assignment->title) ?></h4>
        <p class="text-secondary small mb-0">
            Skor maksimal: <strong><?= esc(number_format((float) $assignment->max_score, 0)) ?></strong>
            <?php if (! empty($assignment->due_at)): ?>
                &middot; Tenggat: <strong><?= esc(substr((string) $assignment->due_at, 0, 16)) ?></strong>
            <?php endif; ?>
        </p>
    </div>
    <a href="<?= base_url('admin/assignments') ?>" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> Kembali ke Daftar Tugas
    </a>
</div>

<?php if (empty($submissions)): ?>
    <div class="card border-0 shadow-sm">
        <div class="card-body text-center text-secondary py-5">
            <i class="bi bi-inbox fs-2 d-block mb-2 opacity-50"></i>
            Belum ada siswa yang mengumpulkan tugas ini.
        </div>
    </div>
<?php else: ?>
    <div class="d-grid gap-3">
        <?php foreach ($submissions as $sub): ?>
            <div class="card border-0 shadow-sm">
                <div class="card-body p-3 p-md-4">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                        <div>
                            <div class="fw-bold">
                                <?= esc(trim(($sub->firstname ?? '') . ' ' . ($sub->lastname ?? ''))) ?>
                                <span class="text-secondary fw-normal small">(<?= esc($sub->username ?? '-') ?>)</span>
                            </div>
                            <div class="small text-secondary sp-num">
                                Dikumpulkan: <?= esc(substr((string) ($sub->submitted_at ?? ''), 0, 16)) ?>
                                <?php if ((int) ($sub->is_late ?? 0) === 1): ?>
                                    <span class="badge bg-danger-subtle text-danger border ms-1">Terlambat</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div>
                            <?php if ((int) $sub->status === 2): ?>
                                <span class="badge bg-success-subtle text-success border">Dinilai: <?= esc(number_format((float) $sub->score, 1)) ?></span>
                            <?php else: ?>
                                <span class="badge bg-warning-subtle text-warning border">Menunggu Nilai</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if (! empty($sub->answer_text)): ?>
                        <div class="p-3 rounded border mb-3 small" style="white-space: pre-wrap; background: var(--bg-subtle, rgba(0,0,0,0.02));"><?= esc($sub->answer_text) ?></div>
                    <?php endif; ?>

                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <?php if (! empty($sub->attachment_path)): ?>
                            <a href="<?= base_url('admin/assignments/submission-download/' . (int) $sub->id) ?>" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-download me-1"></i> Unduh: <?= esc($sub->attachment_name ?: 'Lampiran') ?>
                            </a>
                        <?php endif; ?>
                        <?php if (! empty($sub->external_url)): ?>
                            <a href="<?= esc($sub->external_url) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-box-arrow-up-right me-1"></i> Buka Tautan Siswa
                            </a>
                        <?php endif; ?>
                    </div>

                    <form method="post" action="<?= base_url('admin/assignments/grade/' . (int) $sub->id) ?>" class="row g-2 align-items-end pt-2 border-top">
                        <?= csrf_field() ?>
                        <div class="col-sm-3 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Nilai (0–<?= esc(number_format((float) $assignment->max_score, 0)) ?>)</label>
                            <input type="number" step="0.5" min="0" max="<?= esc($assignment->max_score) ?>" class="form-control form-control-sm sp-num"
                                   name="score" required value="<?= esc($sub->score ?? '') ?>">
                        </div>
                        <div class="col-sm-6 col-md-8">
                            <label class="form-label small fw-semibold mb-1">Catatan / Umpan Balik Guru</label>
                            <input type="text" class="form-control form-control-sm" name="feedback" maxlength="500"
                                   placeholder="Opsional: tulis masukan singkat untuk siswa..."
                                   value="<?= esc($sub->feedback ?? '') ?>">
                        </div>
                        <div class="col-sm-3 col-md-2">
                            <button type="submit" class="btn btn-sm btn-primary w-100 fw-semibold">
                                <i class="bi bi-check2-circle me-1"></i> Simpan
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?= $this->endSection() ?>
