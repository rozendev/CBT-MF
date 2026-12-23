<?php
$pendingCnt  = (int) ($pendingAssignments ?? 0);
$cbtReadyCnt = (int) ($cbtReadyCnt ?? 0);
$totalTests  = (int) ($totalTests ?? count($availableTests ?? []));
?>
<section class="mb-4" aria-label="Beranda Harian Pembelajaran">
    <!-- Status Pills Cepat -->
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="<?= base_url('student/assignments') ?>" class="badge rounded-pill text-decoration-none py-2 px-3 border <?= $pendingCnt > 0 ? 'bg-warning-subtle text-warning' : 'bg-success-subtle text-success' ?>" style="font-size: 0.8rem;">
            <i class="bi <?= $pendingCnt > 0 ? 'bi-clock-history' : 'bi-check-circle-fill' ?> me-1"></i>
            <?= $pendingCnt > 0 ? "{$pendingCnt} tugas belum dikumpulkan" : 'Tidak ada tugas tertunda' ?>
        </a>
        <a href="#sd-exams" class="badge rounded-pill text-decoration-none py-2 px-3 border <?= $cbtReadyCnt > 0 ? 'bg-primary-subtle text-primary' : 'bg-secondary-subtle text-secondary' ?>" style="font-size: 0.8rem;">
            <i class="bi bi-laptop me-1"></i>
            <?= $cbtReadyCnt > 0 ? "{$cbtReadyCnt} CBT tersedia hari ini" : 'Belum ada CBT aktif' ?>
        </a>
    </div>

    <!-- Menu Cepat Mobile-First -->
    <div class="row g-2 g-sm-3 mb-4">
        <div class="col-6 col-md-3">
            <a href="#sd-exams" class="d-flex align-items-center gap-3 p-3 rounded-3 text-decoration-none border h-100" style="background: var(--sd-surface); color: var(--sd-ink);">
                <span class="d-inline-flex align-items-center justify-content-center rounded-3 flex-shrink-0" style="width: 40px; height: 40px; background: var(--sd-brand-soft); color: var(--sd-accent);">
                    <i class="bi bi-pencil-square fs-5"></i>
                </span>
                <div>
                    <div class="fw-semibold small">Ujian CBT</div>
                    <div class="text-secondary" style="font-size: 0.72rem;"><?= (int) $totalTests ?> daftar</div>
                </div>
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="<?= base_url('student/assignments') ?>" class="d-flex align-items-center gap-3 p-3 rounded-3 text-decoration-none border h-100" style="background: var(--sd-surface); color: var(--sd-ink);">
                <span class="d-inline-flex align-items-center justify-content-center rounded-3 flex-shrink-0" style="width: 40px; height: 40px; background: var(--sd-warn-soft); color: var(--sd-warn);">
                    <i class="bi bi-clipboard-check fs-5"></i>
                </span>
                <div>
                    <div class="fw-semibold small">Tugas</div>
                    <div class="text-secondary" style="font-size: 0.72rem;"><?= $pendingCnt > 0 ? "{$pendingCnt} tertunda" : 'Semua beres' ?></div>
                </div>
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="<?= base_url('student/materials') ?>" class="d-flex align-items-center gap-3 p-3 rounded-3 text-decoration-none border h-100" style="background: var(--sd-surface); color: var(--sd-ink);">
                <span class="d-inline-flex align-items-center justify-content-center rounded-3 flex-shrink-0" style="width: 40px; height: 40px; background: var(--sd-ok-soft); color: var(--sd-ok);">
                    <i class="bi bi-book fs-5"></i>
                </span>
                <div>
                    <div class="fw-semibold small">Materi</div>
                    <div class="text-secondary" style="font-size: 0.72rem;">Bahan belajar</div>
                </div>
            </a>
        </div>
        <div class="col-6 col-md-3">
            <a href="<?= base_url('student/announcements') ?>" class="d-flex align-items-center gap-3 p-3 rounded-3 text-decoration-none border h-100" style="background: var(--sd-surface); color: var(--sd-ink);">
                <span class="d-inline-flex align-items-center justify-content-center rounded-3 flex-shrink-0" style="width: 40px; height: 40px; background: rgba(14,165,233,0.12); color: #0284c7;">
                    <i class="bi bi-megaphone fs-5"></i>
                </span>
                <div>
                    <div class="fw-semibold small">Pengumuman</div>
                    <div class="text-secondary" style="font-size: 0.72rem;">Info sekolah</div>
                </div>
            </a>
        </div>
    </div>

    <!-- Ringkasan Pengumuman & Tugas Aktif -->
    <div class="row g-3">
        <div class="col-lg-6">
            <div class="p-3 rounded-3 border h-100" style="background: var(--sd-surface);">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h2 class="h6 fw-bold mb-0"><i class="bi bi-megaphone me-1 text-primary"></i> Pengumuman Terbaru</h2>
                    <a href="<?= base_url('student/announcements') ?>" class="small text-decoration-none">Lihat semua</a>
                </div>
                <?php if (empty($recentAnnouncements)): ?>
                    <p class="small text-secondary mb-0">Belum ada pengumuman terbaru.</p>
                <?php else: ?>
                    <div class="d-grid gap-2">
                        <?php foreach ($recentAnnouncements as $ann): ?>
                            <div class="p-2 rounded border" style="background: var(--sd-raised);">
                                <div class="fw-semibold small">
                                    <?php if ((int) $ann->is_pinned === 1): ?>
                                        <span class="badge bg-warning-subtle text-warning border me-1">Pin</span>
                                    <?php endif; ?>
                                    <?= esc($ann->title) ?>
                                </div>
                                <div class="text-secondary" style="font-size: 0.78rem;">
                                    <?= esc(mb_substr(strip_tags((string) $ann->content), 0, 120)) ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="p-3 rounded-3 border h-100" style="background: var(--sd-surface);">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h2 class="h6 fw-bold mb-0"><i class="bi bi-clipboard-check me-1 text-warning"></i> Tugas Aktif</h2>
                    <a href="<?= base_url('student/assignments') ?>" class="small text-decoration-none">Lihat semua</a>
                </div>
                <?php if (empty($activeAssignments)): ?>
                    <p class="small text-secondary mb-0">Belum ada tugas untuk kelas Anda.</p>
                <?php else: ?>
                    <div class="d-grid gap-2">
                        <?php foreach ($activeAssignments as $asg): ?>
                            <a href="<?= base_url('student/assignments/' . (int) $asg->id) ?>" class="d-flex justify-content-between align-items-center gap-2 p-2 rounded border text-decoration-none" style="background: var(--sd-raised); color: var(--sd-ink);">
                                <div class="min-w-0">
                                    <div class="fw-semibold small text-truncate"><?= esc($asg->title) ?></div>
                                    <div class="text-secondary" style="font-size: 0.74rem;">
                                        <?= esc($asg->subject_name ?: 'Umum') ?>
                                        <?php if (! empty($asg->due_at)): ?>
                                            &middot; Tenggat <?= esc(substr((string) $asg->due_at, 0, 16)) ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="flex-shrink-0">
                                    <?php if ((int) ($asg->submission_status ?? 0) === 2): ?>
                                        <span class="badge bg-success-subtle text-success border">Nilai: <?= esc(number_format((float) $asg->submission_score, 0)) ?></span>
                                    <?php elseif (! empty($asg->submission_id)): ?>
                                        <span class="badge bg-info-subtle text-info border">Terkumpul</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning-subtle text-warning border">Belum</span>
                                    <?php endif; ?>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
<div id="sd-exams"></div>
