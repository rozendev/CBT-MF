<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>
Export Laporan
<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<link href="<?= base_url('vendor/select2/select2.min.css') ?>" rel="stylesheet" />
<link href="<?= base_url('vendor/select2/select2-bootstrap-5-theme.min.css') ?>" rel="stylesheet" />
<style>
    .reports-page {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --rp-r: var(--radius-lg, 20px);
        --rp-ctl-r: 8px;
        --rp-inner-r: 10px;
        --rp-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .reports-page {
        --rp-shadow: 0 0 0 1px var(--border-color), inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .rp-surface {
        background: var(--bg-surface);
        border-radius: var(--rp-r);
        box-shadow: var(--rp-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .rp-surface { background: var(--bg-raised); }

    /* Hairline summary strip */
    .rp-strip {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        margin-bottom: var(--s-5);
    }
    .rp-stat {
        padding: var(--s-4) var(--s-5);
        display: grid;
        gap: var(--s-1);
    }
    .rp-stat + .rp-stat { border-left: 1px solid var(--border-color); }
    .rp-stat-label {
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        line-height: 1.3;
    }
    .rp-stat-val {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 1.5rem;
        font-weight: 600;
        line-height: 1.15;
        letter-spacing: -0.02em;
        color: var(--text-primary);
    }
    .rp-stat-meta {
        font-size: 0.8125rem;
        line-height: 1.35;
        color: var(--text-secondary);
        font-variant-numeric: tabular-nums;
    }
    @media (max-width: 991.98px) {
        .rp-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .rp-stat:nth-child(3) { border-left: none; }
        .rp-stat:nth-child(n+3) { border-top: 1px solid var(--border-color); }
    }
    @media (max-width: 575.98px) {
        .rp-strip { grid-template-columns: minmax(0, 1fr); }
        .rp-stat { padding: var(--s-3) var(--s-4); }
        .rp-stat + .rp-stat { border-left: none; border-top: 1px solid var(--border-color); }
    }

    /* Export Grid */
    .rp-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr));
        gap: var(--s-5);
        align-items: stretch;
    }
    .rp-card {
        display: flex;
        flex-direction: column;
        padding: var(--s-5);
        gap: var(--s-4);
    }
    .rp-card-head {
        display: flex;
        align-items: flex-start;
        gap: var(--s-3);
    }
    .rp-ico {
        width: 38px;
        height: 38px;
        border-radius: var(--rp-inner-r);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        color: var(--text-primary);
        display: grid;
        place-items: center;
        font-size: 1.0625rem;
        flex-shrink: 0;
    }
    .rp-ico.is-primary {
        background: var(--brand-soft);
        border-color: transparent;
        color: var(--brand-strong);
    }
    .rp-card-title {
        font-size: 1.0625rem;
        font-weight: 700;
        line-height: 1.25;
        margin: 0;
        color: var(--text-primary);
    }
    .rp-card-desc {
        font-size: 0.875rem;
        line-height: 1.45;
        color: var(--text-secondary);
        margin: var(--s-1) 0 0;
        text-wrap: pretty;
    }

    .rp-form {
        display: flex;
        flex-direction: column;
        flex: 1 1 auto;
        gap: var(--s-4);
    }
    .rp-fields { display: grid; gap: var(--s-3); }
    .rp-field-label {
        font-size: 0.8125rem;
        font-weight: 600;
        color: var(--text-primary);
        margin-bottom: var(--s-1);
    }
    .rp-note {
        padding: var(--s-3);
        border-radius: var(--rp-inner-r);
        border: 1px solid var(--border-color);
        background: var(--bg-soft);
        font-size: 0.8125rem;
        line-height: 1.5;
        color: var(--text-secondary);
    }
    [data-theme="dark"] .rp-note { background: var(--bg-body); }
    .rp-note-row { display: flex; align-items: flex-start; gap: var(--s-2); }
    .rp-note-row + .rp-note-row { margin-top: var(--s-1); }

    .rp-submit-wrap { margin-top: auto; padding-top: var(--s-1); }
    .rp-btn {
        width: 100%;
        height: 40px;
        border-radius: var(--rp-ctl-r);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: var(--s-2);
        font-size: 0.875rem;
        font-weight: 600;
    }
    .rp-btn-secondary {
        background: var(--bg-raised);
        border: 1px solid var(--border-strong);
        color: var(--text-primary);
        transition: background-color 0.15s var(--ease), border-color 0.15s var(--ease), color 0.15s var(--ease);
    }
    .rp-btn-secondary:hover {
        background: var(--brand-softer);
        border-color: var(--brand-color);
        color: var(--brand-strong);
    }
    [data-theme="dark"] .rp-btn-secondary { background: var(--bg-soft); }

    /* Select2 token alignment */
    .select2-container--bootstrap-5 .select2-selection {
        border-color: var(--border-color);
        background-color: var(--bg-raised);
        color: var(--text-primary);
        min-height: 38px;
        border-radius: var(--rp-ctl-r);
        font-size: 0.875rem;
        display: flex;
        align-items: center;
    }
    [data-theme="dark"] .select2-container--bootstrap-5 .select2-selection {
        background-color: var(--bg-body);
    }
    .select2-container--bootstrap-5.select2-container--focus .select2-selection,
    .select2-container--bootstrap-5.select2-container--open .select2-selection {
        border-color: var(--brand-color);
        box-shadow: 0 0 0 3px var(--brand-ring);
    }
    .select2-container--bootstrap-5 .select2-selection--single .select2-selection__rendered {
        color: var(--text-primary);
        line-height: 1.4;
        font-variant-numeric: tabular-nums;
    }
    .select2-container--bootstrap-5 .select2-selection--single .select2-selection__placeholder {
        color: var(--text-tertiary);
    }
    .select2-container--bootstrap-5 .select2-dropdown {
        background-color: var(--bg-surface);
        border-color: var(--border-color);
        border-radius: var(--rp-ctl-r);
        overflow: hidden;
    }
    [data-theme="dark"] .select2-container--bootstrap-5 .select2-dropdown {
        background-color: var(--bg-raised);
    }
    .select2-container--bootstrap-5 .select2-search--dropdown .select2-search__field {
        background-color: var(--bg-raised);
        border-color: var(--border-color);
        color: var(--text-primary);
        border-radius: 6px;
    }
    [data-theme="dark"] .select2-container--bootstrap-5 .select2-search--dropdown .select2-search__field {
        background-color: var(--bg-body);
    }
    .select2-container--bootstrap-5 .select2-results__option {
        color: var(--text-primary);
        font-size: 0.875rem;
        font-variant-numeric: tabular-nums;
    }
    .select2-container--bootstrap-5 .select2-results__option--highlighted {
        background-color: var(--brand-soft);
        color: var(--brand-strong);
    }

    @media (max-width: 575.98px) {
        .rp-card { padding: var(--s-4); }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$studentCount = count($students);
$groupCount = count($groups);
$testCount = count($tests);
$attemptSum = 0;
foreach ($tests as $t) {
    $attemptSum += (int) ($t->attempt_count ?? 0);
}
$fmtInt = static fn ($n): string => number_format((int) $n, 0, ',', '.');
?>
<div class="reports-page">
    <div class="page-head rise">
        <div>
            <div class="eyebrow">Laporan &amp; Ekspor</div>
            <h1>Export Laporan</h1>
            <p class="sub" style="text-wrap: pretty;">Generate dan download rekap nilai dalam bentuk Excel (.xlsx) — per siswa, grup, ujian, atau butir soal.</p>
        </div>
        <div class="actions">
            <a href="<?= base_url('/admin/results') ?>" class="btn btn-ghost btn-sm">
                <i class="bi bi-bar-chart me-1" aria-hidden="true"></i> Rekap Nilai
            </a>
        </div>
    </div>

    <!-- Hairline Summary Strip -->
    <section class="rp-surface rp-strip rise" style="--d:40ms" aria-label="Cakupan data ekspor">
        <div class="rp-stat">
            <span class="rp-stat-label">Siswa Terdaftar</span>
            <span class="rp-stat-val"><?= $fmtInt($studentCount) ?></span>
            <span class="rp-stat-meta">Siap diekspor per individu</span>
        </div>
        <div class="rp-stat">
            <span class="rp-stat-label">Grup / Kelas</span>
            <span class="rp-stat-val"><?= $fmtInt($groupCount) ?></span>
            <span class="rp-stat-meta">Rekap matrix lintas ujian</span>
        </div>
        <div class="rp-stat">
            <span class="rp-stat-label">Jadwal Ujian</span>
            <span class="rp-stat-val"><?= $fmtInt($testCount) ?></span>
            <span class="rp-stat-meta">Tersedia untuk laporan nilai</span>
        </div>
        <div class="rp-stat">
            <span class="rp-stat-label">Total Attempt Selesai</span>
            <span class="rp-stat-val"><?= $fmtInt($attemptSum) ?></span>
            <span class="rp-stat-meta">Format berkas Microsoft Excel (.xlsx)</span>
        </div>
    </section>

    <!-- Grid 4 Jenis Ekspor -->
    <div class="rp-grid rise" style="--d:80ms">
        <!-- Laporan Per Ujian (Primary CTA) -->
        <section class="rp-surface rp-card">
            <div class="rp-card-head">
                <div class="rp-ico is-primary"><i class="bi bi-clipboard2-data-fill" aria-hidden="true"></i></div>
                <div>
                    <h2 class="rp-card-title">Laporan Per Ujian</h2>
                    <p class="rp-card-desc">Export semua nilai siswa untuk satu ujian tertentu, lengkap dengan statistik.</p>
                </div>
            </div>
            <form action="<?= base_url('/admin/reports/export') ?>" method="POST" class="rp-form">
                <?= csrf_field() ?>
                <input type="hidden" name="report_type" value="test">

                <div class="rp-fields">
                    <div>
                        <label class="form-label rp-field-label" for="rp-test-id">Pilih Ujian <span class="text-danger">*</span></label>
                        <select id="rp-test-id" name="test_id" class="form-select select2" required data-placeholder="Cari ujian...">
                            <option value=""></option>
                            <?php foreach ($tests as $t): ?>
                                <option value="<?= $t->id ?>"><?= esc($t->name) ?> (<?= $fmtInt($t->attempt_count) ?> peserta)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label class="form-label rp-field-label" for="rp-test-group-id">Filter Grup <span class="text-secondary small fw-normal">(opsional)</span></label>
                        <select id="rp-test-group-id" name="group_id" class="form-select select2" data-placeholder="Semua grup...">
                            <option value="">Semua Grup</option>
                            <?php foreach ($groups as $group): ?>
                                <option value="<?= $group->id ?>"><?= esc($group->name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="rp-note">
                    <div class="rp-note-row">
                        <i class="bi bi-bar-chart-line mt-1 flex-shrink-0" aria-hidden="true"></i>
                        <span>Termasuk sheet statistik: rata-rata, median, distribusi nilai, dan pass rate.</span>
                    </div>
                </div>

                <div class="rp-submit-wrap">
                    <button type="submit" class="btn btn-accent rp-btn">
                        <i class="bi bi-download" aria-hidden="true"></i> Download Laporan Ujian
                    </button>
                </div>
            </form>
        </section>

        <!-- Detail Jawaban Per Soal -->
        <section class="rp-surface rp-card">
            <div class="rp-card-head">
                <div class="rp-ico"><i class="bi bi-list-check" aria-hidden="true"></i></div>
                <div>
                    <h2 class="rp-card-title">Detail Jawaban Per Soal</h2>
                    <p class="rp-card-desc">Export matrix jawaban siswa per butir soal dengan analisis ketuntasan.</p>
                </div>
            </div>
            <form action="<?= base_url('/admin/reports/export') ?>" method="POST" class="rp-form">
                <?= csrf_field() ?>
                <input type="hidden" name="report_type" value="test_detail">

                <div class="rp-fields">
                    <div>
                        <label class="form-label rp-field-label" for="rp-detail-test-id">Pilih Ujian <span class="text-danger">*</span></label>
                        <select id="rp-detail-test-id" name="test_id" class="form-select select2" required data-placeholder="Cari ujian...">
                            <option value=""></option>
                            <?php foreach ($tests as $t): ?>
                                <option value="<?= $t->id ?>"><?= esc($t->name) ?> (<?= $fmtInt($t->attempt_count) ?> peserta)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="rp-note">
                    <div class="rp-note-row">
                        <i class="bi bi-card-checklist mt-1 flex-shrink-0" aria-hidden="true"></i>
                        <span>Sheet 1: matrix poin per soal (hijau = benar, kuning = parsial, merah = salah).</span>
                    </div>
                    <div class="rp-note-row">
                        <i class="bi bi-graph-up mt-1 flex-shrink-0" aria-hidden="true"></i>
                        <span>Sheet 2: analisis butir soal (ketuntasan per soal).</span>
                    </div>
                </div>

                <div class="rp-submit-wrap">
                    <button type="submit" class="btn rp-btn rp-btn-secondary">
                        <i class="bi bi-download" aria-hidden="true"></i> Download Detail Jawaban
                    </button>
                </div>
            </form>
        </section>

        <!-- Laporan Per Grup (Matrix) -->
        <section class="rp-surface rp-card">
            <div class="rp-card-head">
                <div class="rp-ico"><i class="bi bi-grid-3x3-gap-fill" aria-hidden="true"></i></div>
                <div>
                    <h2 class="rp-card-title">Laporan Per Grup (Rekap Matrix)</h2>
                    <p class="rp-card-desc">Export nilai seluruh siswa di dalam satu grup, diurutkan per mata ujian.</p>
                </div>
            </div>
            <form action="<?= base_url('/admin/reports/export') ?>" method="POST" class="rp-form">
                <?= csrf_field() ?>
                <input type="hidden" name="report_type" value="group">

                <div class="rp-fields">
                    <div>
                        <label class="form-label rp-field-label" for="rp-group-id">Pilih Grup / Kelas <span class="text-danger">*</span></label>
                        <select id="rp-group-id" name="group_id" class="form-select select2" required data-placeholder="Cari grup...">
                            <option value=""></option>
                            <?php foreach ($groups as $group): ?>
                                <option value="<?= $group->id ?>"><?= esc($group->name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="rp-note">
                    <div class="rp-note-row">
                        <i class="bi bi-info-circle mt-1 flex-shrink-0" aria-hidden="true"></i>
                        <span>Laporan berupa matrix (kolom = ujian, baris = siswa).</span>
                    </div>
                </div>

                <div class="rp-submit-wrap">
                    <button type="submit" class="btn rp-btn rp-btn-secondary">
                        <i class="bi bi-download" aria-hidden="true"></i> Download Laporan Grup
                    </button>
                </div>
            </form>
        </section>

        <!-- Laporan Per Siswa -->
        <section class="rp-surface rp-card">
            <div class="rp-card-head">
                <div class="rp-ico"><i class="bi bi-person-lines-fill" aria-hidden="true"></i></div>
                <div>
                    <h2 class="rp-card-title">Laporan Per Siswa</h2>
                    <p class="rp-card-desc">Export seluruh nilai ujian untuk satu siswa tertentu.</p>
                </div>
            </div>
            <form action="<?= base_url('/admin/reports/export') ?>" method="POST" class="rp-form">
                <?= csrf_field() ?>
                <input type="hidden" name="report_type" value="student">

                <div class="rp-fields">
                    <div>
                        <label class="form-label rp-field-label" for="rp-student-id">Pilih Siswa <span class="text-danger">*</span></label>
                        <select id="rp-student-id" name="user_id" class="form-select select2" required data-placeholder="Cari siswa...">
                            <option value=""></option>
                            <?php foreach ($students as $student): ?>
                                <option value="<?= $student->id ?>"><?= esc($student->firstname . ' ' . $student->lastname) ?> (<?= esc($student->username) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="rp-note">
                    <div class="rp-note-row">
                        <i class="bi bi-file-earmark-spreadsheet mt-1 flex-shrink-0" aria-hidden="true"></i>
                        <span>Berisi riwayat seluruh ujian yang telah diselesaikan oleh siswa terpilih.</span>
                    </div>
                </div>

                <div class="rp-submit-wrap">
                    <button type="submit" class="btn rp-btn rp-btn-secondary">
                        <i class="bi bi-download" aria-hidden="true"></i> Download Laporan Siswa
                    </button>
                </div>
            </form>
        </section>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('vendor/jquery/jquery-3.6.0.min.js') ?>"></script>
<script src="<?= base_url('vendor/select2/select2.min.js') ?>"></script>
<script>
    $(document).ready(function() {
        $('.select2').select2({
            theme: 'bootstrap-5',
            width: '100%'
        });
    });
</script>
<?= $this->endSection() ?>
