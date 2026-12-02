<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?><?= $test ? 'Edit Ujian' : 'Buat Ujian Baru' ?><?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       TEST FORM (create & edit) — scoped tokens
       Spacing: 4 · 8 · 12 · 16 · 24 · 32
       Radius: micro 4px · control 8px · inner concentric · surface --tf-r
       ════════════════════════════════════════════════════════════ */
    .tf {
        --s-1: 4px;  --s-2: 8px;  --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --tf-r: var(--radius-lg, 20px);
        --tf-ctl-r: 8px;
        --tf-micro-r: 4px;
        --tf-ctl-h: 38px;
        --tf-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .tf {
        --tf-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    /* Validation banner */
    .tf-alert {
        border-radius: var(--tf-r);
        padding: var(--s-4) var(--s-5);
        margin-bottom: var(--s-5);
        display: flex;
        align-items: flex-start;
        gap: var(--s-3);
    }
    .tf-alert i { font-size: 1.0625rem; line-height: 1.4; flex: 0 0 auto; }
    .tf-alert-title { font-size: 0.875rem; font-weight: 700; line-height: 1.35; margin: 0 0 var(--s-1); }
    .tf-alert ul { margin: 0; padding-left: 1.1rem; font-size: 0.8125rem; line-height: 1.5; }

    /* Asymmetric 8fr / 4fr topology */
    .tf-grid {
        display: grid;
        grid-template-columns: minmax(0, 8fr) minmax(min(100%, 310px), 4fr);
        gap: var(--s-5);
        align-items: start;
    }
    @media (max-width: 991.98px) {
        .tf-grid { grid-template-columns: minmax(0, 1fr); }
    }

    .tf-surface {
        background: var(--bg-surface);
        border-radius: var(--tf-r);
        box-shadow: var(--tf-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .tf-surface { background: var(--bg-raised); }

    .tf-rail {
        display: grid;
        gap: var(--s-4);
        position: sticky;
        top: 80px;
    }
    @media (max-width: 991.98px) {
        .tf-rail { position: static; }
    }

    .tf-kicker {
        font-family: var(--mono);
        font-size: 0.6875rem;
        line-height: 1.3;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        margin: 0;
    }
    .tf-kicker i { font-size: 0.8125rem; line-height: 1; color: var(--text-secondary); }

    .tf-sec { padding: var(--s-5); }
    .tf-sec + .tf-sec { border-top: 1px solid var(--border-color); }
    .tf-sec-head { margin-bottom: var(--s-4); }
    .tf-sec-title {
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        letter-spacing: -0.01em;
        color: var(--text-primary);
        margin: var(--s-1) 0 0;
    }
    .tf-sec-desc {
        font-size: 0.8125rem;
        line-height: 1.5;
        color: var(--text-secondary);
        margin: var(--s-1) 0 0;
        max-width: 62ch;
        text-wrap: pretty;
    }

    .tf-fields {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: var(--s-4);
    }
    .tf-fields.is-4 {
        grid-template-columns: repeat(4, minmax(0, 1fr));
    }
    .tf-field.is-full { grid-column: 1 / -1; }
    @media (max-width: 767.98px) {
        .tf-fields.is-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 575.98px) {
        .tf-fields, .tf-fields.is-4 { grid-template-columns: minmax(0, 1fr); }
        .tf-sec { padding: var(--s-4); }
    }

    .tf-label-row {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: var(--s-2);
        margin-bottom: 6px;
    }
    .tf-field .form-label {
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
        margin: 0;
    }
    .tf-req { color: var(--danger); margin-left: 2px; }
    .tf-opt {
        font-family: var(--mono);
        font-size: 0.6875rem;
        color: var(--text-tertiary);
    }

    .tf .form-control,
    .tf .form-select {
        height: var(--tf-ctl-h);
        padding: 0 var(--s-3);
        border-radius: var(--tf-ctl-r);
        font-size: 0.875rem;
        line-height: 1.35;
    }
    .tf textarea.form-control {
        height: auto;
        min-height: 96px;
        padding: var(--s-2) var(--s-3);
        line-height: 1.5;
    }
    .tf .form-control.is-lg {
        height: 44px;
        font-size: 0.9375rem;
        font-weight: 600;
    }
    .tf .form-control.mono,
    .tf .form-select.mono {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.84375rem;
    }

    /* 24-hour date + time selector (immune to browser en-US AM/PM locale) */
    .tf-dt24 {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: var(--s-2);
        align-items: center;
    }
    .tf-dt24-time {
        display: inline-flex;
        align-items: center;
        gap: 4px;
    }
    .tf-dt24-sel {
        width: 72px;
        padding-left: 10px !important;
        padding-right: 24px !important;
        text-align: center;
    }
    .tf-dt24-sep {
        font-family: var(--mono);
        font-weight: 700;
        font-size: 0.9375rem;
        color: var(--text-tertiary);
        user-select: none;
    }
    .tf-dt24-preview {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        margin-top: 6px;
        padding: 4px 10px;
        border-radius: var(--tf-micro-r);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        color: var(--text-secondary);
    }
    .tf-dt24-preview i { color: var(--brand-color); font-size: 0.8125rem; }
    .tf-dt24-preview.is-warn {
        background: var(--danger-soft, rgba(220, 38, 38, 0.08));
        border-color: rgba(220, 38, 38, 0.3);
        color: var(--danger);
    }
    .tf-dt24-preview.is-warn i { color: var(--danger); }
    .tf-btn-clear-end {
        border: 1px solid var(--border-color);
        background: transparent;
        color: var(--text-secondary);
        border-radius: var(--tf-micro-r);
        font-size: 0.72rem;
        font-weight: 600;
        padding: 2px 8px;
        line-height: 1.4;
        cursor: pointer;
    }
    .tf-btn-clear-end:hover {
        border-color: var(--brand-color);
        color: var(--brand-color);
    }
    .tf-sched-guide {
        display: flex;
        gap: var(--s-3);
        align-items: flex-start;
        padding: var(--s-3) var(--s-4);
        border-radius: var(--tf-ctl-r);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        font-size: 0.78rem;
        line-height: 1.5;
        color: var(--text-secondary);
    }
    .tf-sched-guide > i {
        color: var(--brand-color);
        font-size: 1rem;
        margin-top: 2px;
        flex: 0 0 auto;
    }
    .tf-sched-guide ul {
        margin: 4px 0 0;
        padding-left: 1.1rem;
    }
    .tf-sched-guide li + li { margin-top: 2px; }
    @media (max-width: 440px) {
        .tf-dt24 { grid-template-columns: minmax(0, 1fr); }
        .tf-dt24-time { width: 100%; }
        .tf-dt24-sel { flex: 1 1 0; width: auto; }
    }

    .tf-hint {
        font-size: 0.75rem;
        line-height: 1.45;
        color: var(--text-tertiary);
        margin-top: 6px;
        text-wrap: pretty;
    }
    .tf-hint strong.is-warn { color: var(--danger); font-weight: 600; }

    /* Workspace footer: single primary CTA */
    .tf-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--s-3) var(--s-5);
        border-top: 1px solid var(--border-color);
        background: var(--bg-raised);
    }
    [data-theme="dark"] .tf-foot { background: var(--bg-soft); }
    .tf-foot-note { font-size: 0.75rem; color: var(--text-tertiary); }
    .tf-foot-actions { display: flex; align-items: center; gap: var(--s-2); margin-left: auto; }
    .tf-foot-actions .btn {
        height: var(--tf-ctl-h);
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        padding-inline: 14px 16px;
        border-radius: var(--tf-ctl-r);
        font-size: 0.875rem;
    }

    /* Inspector rail controls (concentric radii) */
    .tf-rail-pad { --rp: var(--s-3); padding: var(--rp); }
    .tf-master-switch {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        padding: var(--s-3);
        border-radius: max(0px, calc(var(--tf-r) - var(--rp)));
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        cursor: pointer;
        margin: 0;
    }
    .tf-master-title { display: block; font-size: 0.875rem; font-weight: 700; line-height: 1.3; color: var(--text-primary); }
    .tf-master-sub { display: block; font-size: 0.75rem; line-height: 1.35; color: var(--text-secondary); margin-top: 2px; }
    .tf-master-switch .form-switch { padding: 0; margin: 0; flex: 0 0 auto; }
    .tf-master-switch .form-switch .form-check-input { margin: 0; float: none; cursor: pointer; }

    .tf-rail-sec { padding: var(--s-4); border-top: 1px solid var(--border-color); }
    .tf-rail-subhead {
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        display: flex;
        align-items: center;
        gap: var(--s-2);
        margin: 0 0 var(--s-3);
    }

    .tf-toggle-list {
        --tl-p: 4px;
        display: grid;
        gap: 2px;
    }
    .tf-toggle-row {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: var(--s-3);
        padding: var(--s-2);
        border-radius: var(--tf-ctl-r);
        cursor: pointer;
        margin: 0;
        transition: background-color 0.12s var(--ease);
    }
    .tf-toggle-row:hover { background: var(--bg-soft); }
    .tf-toggle-label { display: block; font-size: 0.8125rem; font-weight: 600; line-height: 1.35; color: var(--text-primary); }
    .tf-toggle-desc { display: block; font-size: 0.72rem; line-height: 1.4; color: var(--text-tertiary); margin-top: 2px; text-wrap: pretty; }
    .tf-toggle-desc.is-danger { color: var(--danger); }
    .tf-toggle-row .form-switch { padding: 0; margin: 2px 0 0; flex: 0 0 auto; }
    .tf-toggle-row .form-switch .form-check-input { margin: 0; float: none; cursor: pointer; }

    [data-theme="dark"] .tf .form-check-input:not(:checked) {
        background-color: var(--bg-body);
        border-color: var(--border-strong);
    }

    .tf-select-stack { display: grid; gap: var(--s-3); }
    .tf-select-stack .form-label {
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
        margin-bottom: 6px;
    }
    .tf-select-stack .form-select { height: 36px; font-size: 0.8125rem; }

    @media (prefers-reduced-motion: reduce) {
        .tf-toggle-row { transition: none; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$settingModel = new \App\Models\SettingModel();
$globalShowScore = $settingModel->getValue('show_score_after_exam', false) ? 'Ya' : 'Tidak';
$globalShowCorrect = $settingModel->getValue('show_correct_answers', false) ? 'Ya' : 'Tidak';
$globalAllowReview = $settingModel->getValue('allow_review', false) ? 'Ya' : 'Tidak';
?>
<div class="tf">

<div class="page-head rise">
    <div>
        <div class="eyebrow">Manajemen Ujian<?= $test ? ' · #' . (int) $test->id : '' ?></div>
        <h1><?= $test ? 'Edit Pengaturan Ujian' : 'Buat Ujian Baru' ?></h1>
        <p class="sub">Konfigurasikan jadwal pelaksanaan, durasi, sistem penilaian, dan aturan keamanan ujian.</p>
    </div>
    <div class="actions">
        <?php if ($test): ?>
            <a href="<?= base_url('/admin/tests/config/' . $test->id) ?>" class="btn btn-ghost btn-sm">
                <i class="bi bi-sliders me-1" aria-hidden="true"></i> Komposisi Soal &amp; Grup
            </a>
        <?php endif; ?>
        <a href="<?= base_url('/admin/tests') ?>" class="btn btn-ghost btn-sm">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Kembali ke Ujian
        </a>
    </div>
</div>

<?php if (session()->has('errors')): ?>
    <div class="alert alert-danger tf-alert rise" role="alert">
        <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
        <div>
            <p class="tf-alert-title">Periksa kembali isian formulir</p>
            <ul>
                <?php foreach (session('errors') as $error): ?>
                    <li><?= esc($error) ?></li>
                <?php endforeach ?>
            </ul>
        </div>
    </div>
<?php endif ?>

<form action="<?= base_url('/admin/tests/' . ($test ? 'update/' . $test->id : 'store')) ?>" method="POST">
    <?= csrf_field() ?>

    <div class="tf-grid">
        <!-- Workspace Kiri (8fr): Informasi Dasar + Sistem Penilaian + Footer -->
        <div class="tf-surface rise" style="--d:60ms">
            <section class="tf-sec" aria-labelledby="secBasicTitle">
                <div class="tf-sec-head">
                    <p class="tf-kicker"><i class="bi bi-info-square" aria-hidden="true"></i> Definisi &amp; Jadwal</p>
                    <h2 class="tf-sec-title" id="secBasicTitle">Informasi Dasar Ujian</h2>
                    <p class="tf-sec-desc">Identitas ujian, petunjuk pengerjaan, patokan waktu mulai, serta batas akses jaringan.</p>
                </div>

                <div class="tf-fields">
                    <div class="tf-field is-full">
                        <div class="tf-label-row">
                            <label class="form-label" for="testName">Nama Ujian<span class="tf-req" aria-hidden="true">*</span></label>
                        </div>
                        <input type="text" class="form-control is-lg" id="testName" name="name"
                               value="<?= esc(old('name', $test->name ?? '')) ?>" required
                               placeholder="Contoh: Ujian Tengah Semester Ganjil 2026">
                    </div>

                    <div class="tf-field is-full">
                        <div class="tf-label-row">
                            <label class="form-label" for="testDesc">Deskripsi / Petunjuk Ujian</label>
                            <span class="tf-opt">opsional</span>
                        </div>
                        <textarea class="form-control" id="testDesc" name="description" rows="4"
                                  placeholder="Petunjuk yang akan dibaca siswa sebelum memulai ujian..."><?= esc(old('description', $test->description ?? '')) ?></textarea>
                    </div>

                    <?php
                        $rawBegin  = (string) old('begin_time', $test->begin_time ?? '');
                        $beginTs   = $rawBegin !== '' ? strtotime($rawBegin) : false;
                        $beginDate = $beginTs !== false ? date('Y-m-d', $beginTs) : '';
                        $beginHour = $beginTs !== false ? date('H', $beginTs) : '07';
                        $beginMin  = $beginTs !== false ? date('i', $beginTs) : '00';
                        $beginVal  = $beginTs !== false ? date('Y-m-d H:i:00', $beginTs) : '';

                        $durInitial = (int) old('duration_minutes', $test->duration_minutes ?? ($defaultDuration ?? 90));
                        $oldEnd     = old('end_time');
                        if ($oldEnd !== null) {
                            $rawEnd = trim((string) $oldEnd);
                        } else {
                            $dbEnd    = !empty($test->end_time) ? trim((string) $test->end_time) : '';
                            $dbEndTs  = $dbEnd !== '' ? strtotime($dbEnd) : false;
                            $autoTs   = ($beginTs !== false && $durInitial > 0) ? ($beginTs + ($durInitial * 60)) : false;
                            // Bila end_time di DB sama persis dengan begin_time + duration_minutes,
                            // biarkan input manual kosong (mode otomatis) agar ubah jam mulai/durasi
                            // tetap menghitung ulang otomatis.
                            $isCustomEnd = ($dbEndTs !== false && ($autoTs === false || abs($dbEndTs - $autoTs) >= 60));
                            $rawEnd      = $isCustomEnd ? $dbEnd : '';
                        }
                        $endTs   = $rawEnd !== '' ? strtotime($rawEnd) : false;
                        $endDate = $endTs !== false ? date('Y-m-d', $endTs) : '';
                        $endHour = $endTs !== false ? date('H', $endTs) : '17';
                        $endMin  = $endTs !== false ? date('i', $endTs) : '00';
                        $endVal  = $endTs !== false ? date('Y-m-d H:i:00', $endTs) : '';
                    ?>
                    <div class="tf-field">
                        <div class="tf-label-row">
                            <label class="form-label" for="beginDate">Waktu Mulai (Dibuka)<span class="tf-req" aria-hidden="true">*</span></label>
                            <span class="tf-opt">format 24 jam</span>
                        </div>
                        <input type="hidden" id="beginTime" name="begin_time" value="<?= esc($beginVal) ?>">
                        <div class="tf-dt24">
                            <input type="date" class="form-control mono" id="beginDate"
                                   value="<?= esc($beginDate) ?>" required aria-label="Tanggal mulai ujian">
                            <div class="tf-dt24-time" role="group" aria-label="Jam mulai format 24 jam">
                                <select class="form-select mono tf-dt24-sel" id="beginHour" required aria-label="Jam mulai (00 sampai 23)">
                                    <?php for ($h = 0; $h <= 23; $h++): $hs = sprintf('%02d', $h); ?>
                                        <option value="<?= $hs ?>" <?= $beginHour === $hs ? 'selected' : '' ?>><?= $hs ?></option>
                                    <?php endfor; ?>
                                </select>
                                <span class="tf-dt24-sep" aria-hidden="true">:</span>
                                <select class="form-select mono tf-dt24-sel" id="beginMinute" required aria-label="Menit mulai (00 sampai 59)">
                                    <?php for ($m = 0; $m <= 59; $m++): $ms = sprintf('%02d', $m); ?>
                                        <option value="<?= $ms ?>" <?= $beginMin === $ms ? 'selected' : '' ?>><?= $ms ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                        </div>
                        <div class="tf-hint">Waktu ujian mulai bisa dimasuki siswa (jam <strong>00–23</strong>, zona waktu server: <strong><?= esc(date_default_timezone_get()) ?></strong>).</div>
                    </div>

                    <div class="tf-field">
                        <div class="tf-label-row">
                            <label class="form-label" for="durationMinutes">Durasi Pengerjaan (Menit)<span class="tf-req" aria-hidden="true">*</span></label>
                            <span class="tf-opt">per peserta</span>
                        </div>
                        <input type="number" class="form-control mono" id="durationMinutes" name="duration_minutes" min="1"
                               value="<?= esc(old('duration_minutes', $test->duration_minutes ?? ($defaultDuration ?? 90))) ?>" required>
                        <div class="tf-hint">Jatah waktu pengerjaan <strong>tiap siswa</strong> sejak menekan tombol Mulai.</div>
                    </div>

                    <div class="tf-field is-full">
                        <div class="tf-label-row">
                            <label class="form-label" for="endDate">Batas Akhir / Tutup Ujian</label>
                            <div class="d-inline-flex align-items-center gap-2">
                                <button type="button" class="tf-btn-clear-end" id="btnClearEndTime" style="<?= $endDate !== '' ? '' : 'display:none;' ?>">
                                    <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Gunakan Otomatis
                                </button>
                                <span class="tf-opt">opsional · format 24 jam</span>
                            </div>
                        </div>
                        <input type="hidden" id="endTime" name="end_time" value="<?= esc($endVal) ?>">
                        <div class="tf-dt24">
                            <input type="date" class="form-control mono" id="endDate"
                                   value="<?= esc($endDate) ?>" aria-label="Tanggal batas akhir tutup ujian (opsional)">
                            <div class="tf-dt24-time" role="group" aria-label="Jam batas akhir format 24 jam">
                                <select class="form-select mono tf-dt24-sel" id="endHour" aria-label="Jam tutup (00 sampai 23)">
                                    <?php for ($h = 0; $h <= 23; $h++): $hs = sprintf('%02d', $h); ?>
                                        <option value="<?= $hs ?>" <?= $endHour === $hs ? 'selected' : '' ?>><?= $hs ?></option>
                                    <?php endfor; ?>
                                </select>
                                <span class="tf-dt24-sep" aria-hidden="true">:</span>
                                <select class="form-select mono tf-dt24-sel" id="endMinute" aria-label="Menit tutup (00 sampai 59)">
                                    <?php for ($m = 0; $m <= 59; $m++): $ms = sprintf('%02d', $m); ?>
                                        <option value="<?= $ms ?>" <?= $endMin === $ms ? 'selected' : '' ?>><?= $ms ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                        </div>
                        <div id="beginTimePreview" class="tf-dt24-preview" style="display:none;" aria-live="polite">
                            <i class="bi bi-clock" aria-hidden="true"></i>
                            <span id="beginTimePreviewText"></span>
                        </div>
                        <div class="tf-sched-guide mt-2">
                            <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                            <div>
                                <strong>Beda Durasi Pengerjaan vs Batas Akhir Ujian:</strong>
                                <ul>
                                    <li><strong>Kosongkan Batas Akhir</strong> untuk <em>ujian serentak ketat</em>: ujian otomatis ditutup pada <strong>Waktu Mulai + Durasi</strong> (siswa yang telat masuk 5–15 menit akan terpotong sisa waktunya).</li>
                                    <li><strong>Isi Batas Akhir manual</strong> untuk <em>ujian fleksibel / susulan / toleransi telat</em> (misal dibuka <code>08:00</code>–<code>16:00</code> dengan durasi <code>60</code> menit). Siswa otomatis selesai saat durasi pribadinya habis <strong>atau</strong> saat Batas Akhir tercapai — mana yang lebih dulu.</li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    <div class="tf-field">
                        <div class="tf-label-row">
                            <label class="form-label" for="testPassword">Password Masuk</label>
                            <span class="tf-opt">opsional</span>
                        </div>
                        <input type="text" class="form-control mono" id="testPassword" name="password"
                               value="<?= esc(old('password', $test->password ?? '')) ?>" placeholder="Kosongkan jika bebas">
                    </div>

                    <div class="tf-field">
                        <div class="tf-label-row">
                            <label class="form-label" for="ipRange">IP Range</label>
                            <span class="tf-opt">* = semua</span>
                        </div>
                        <input type="text" class="form-control mono" id="ipRange" name="ip_range"
                               value="<?= esc(old('ip_range', $test->ip_range ?? '*')) ?>">
                        <div class="tf-hint">Gunakan <code>*</code> untuk mengizinkan akses dari semua IP.</div>
                    </div>
                </div>
            </section>

            <section class="tf-sec" aria-labelledby="secScoreTitle">
                <div class="tf-sec-head">
                    <p class="tf-kicker"><i class="bi bi-calculator" aria-hidden="true"></i> Kalkulasi &amp; Skala</p>
                    <h2 class="tf-sec-title" id="secScoreTitle">Sistem Penilaian</h2>
                    <p class="tf-sec-desc">Bobot poin per status jawaban serta skala nilai maksimum akhir.</p>
                </div>

                <div class="tf-fields is-4">
                    <div class="tf-field">
                        <div class="tf-label-row">
                            <label class="form-label" for="scoreRight">Skor Benar</label>
                        </div>
                        <input type="number" step="0.01" class="form-control mono" id="scoreRight" name="score_right"
                               value="<?= esc(old('score_right', $test->score_right ?? ($defaultScoreRight ?? 1.00))) ?>" required>
                    </div>
                    <div class="tf-field">
                        <div class="tf-label-row">
                            <label class="form-label" for="scoreWrong">Skor Salah</label>
                        </div>
                        <input type="number" step="0.01" class="form-control mono" id="scoreWrong" name="score_wrong"
                               value="<?= esc(old('score_wrong', $test->score_wrong ?? ($defaultScoreWrong ?? 0.00))) ?>" required>
                    </div>
                    <div class="tf-field">
                        <div class="tf-label-row">
                            <label class="form-label" for="scoreUnanswered">Skor Kosong</label>
                        </div>
                        <input type="number" step="0.01" class="form-control mono" id="scoreUnanswered" name="score_unanswered"
                               value="<?= esc(old('score_unanswered', $test->score_unanswered ?? ($defaultScoreUnanswered ?? 0.00))) ?>" required>
                    </div>
                    <div class="tf-field">
                        <div class="tf-label-row">
                            <label class="form-label" for="passingScore">Batas Lulus</label>
                        </div>
                        <input type="number" step="0.01" class="form-control mono" id="passingScore" name="passing_score"
                               value="<?= esc(old('passing_score', $test->passing_score ?? ($defaultPassingGrade ?? 0.00))) ?>" required>
                    </div>
                </div>

                <div class="tf-fields mt-3">
                    <div class="tf-field">
                        <div class="tf-label-row">
                            <label class="form-label" for="maxScore">Max Skor (Target Skala)<span class="tf-req" aria-hidden="true">*</span></label>
                        </div>
                        <input type="number" step="0.01" class="form-control mono" id="maxScore" name="max_score"
                               value="<?= esc(old('max_score', $test->max_score ?? 100.00)) ?>" required>
                        <div class="tf-hint">Target skala nilai akhir (misal <code>10</code> atau <code>100</code>). Sistem mengonversi otomatis ke skala ini.</div>
                    </div>
                </div>
            </section>

            <footer class="tf-foot">
                <span class="tf-foot-note"><span class="tf-req" aria-hidden="true">*</span> Wajib diisi</span>
                <div class="tf-foot-actions">
                    <a href="<?= base_url('/admin/tests') ?>" class="btn btn-ghost">Batal</a>
                    <button type="submit" class="btn btn-accent">
                        <i class="bi bi-check2" aria-hidden="true"></i> Simpan Pengaturan
                    </button>
                </div>
            </footer>
        </div>

        <!-- Inspector Kanan (4fr): Status + Opsi Pelaksanaan + Setelah Ujian Selesai -->
        <aside class="tf-rail rise" style="--d:120ms" aria-label="Opsi pelaksanaan dan hasil ujian">
            <div class="tf-surface">
                <div class="tf-rail-pad">
                    <label class="tf-master-switch" for="isEnabledToggle">
                        <span>
                            <span class="tf-master-title">Status Ujian</span>
                            <span class="tf-master-sub">Aktif (dapat dikerjakan peserta)</span>
                        </span>
                        <span class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="isEnabledToggle" name="is_enabled" value="1"
                                   <?= old('is_enabled', $test->is_enabled ?? '0') == '1' ? 'checked' : '' ?>>
                        </span>
                    </label>
                </div>

                <!-- Container Opsi Pelaksanaan & Hasil (Bisa Di-disable via Master Switch) -->
                <div id="executionOptionsGroup">
                    <div class="tf-rail-sec">
                        <h3 class="tf-rail-subhead"><i class="bi bi-toggles" aria-hidden="true"></i> Pengaturan Pelaksanaan</h3>
                        <div class="tf-toggle-list">
                            <label class="tf-toggle-row" for="randomQuestionsToggle">
                                <span class="tf-toggle-label">Acak Urutan Soal</span>
                                <span class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="randomQuestionsToggle" name="random_questions" value="1"
                                           <?= old('random_questions', $test->random_questions ?? ($defaultRandomQuestions ?? '1')) == '1' ? 'checked' : '' ?>>
                                </span>
                            </label>

                            <label class="tf-toggle-row" for="randomAnswersToggle">
                                <span class="tf-toggle-label">Acak Urutan Jawaban (PG)</span>
                                <span class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="randomAnswersToggle" name="random_answers" value="1"
                                           <?= old('random_answers', $test->random_answers ?? ($defaultRandomAnswers ?? '1')) == '1' ? 'checked' : '' ?>>
                                </span>
                            </label>

                            <label class="tf-toggle-row" for="showMenuToggle">
                                <span class="tf-toggle-label">Tampilkan Menu Navigasi Soal</span>
                                <span class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="showMenuToggle" name="show_menu" value="1"
                                           <?= old('show_menu', $test->show_menu ?? '1') == '1' ? 'checked' : '' ?>>
                                </span>
                            </label>

                            <label class="tf-toggle-row" for="allowNoanswerToggle">
                                <span class="tf-toggle-label">Izinkan Kosong (Tidak Dijawab)</span>
                                <span class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="allowNoanswerToggle" name="allow_noanswer" value="1"
                                           <?= old('allow_noanswer', $test->allow_noanswer ?? '1') == '1' ? 'checked' : '' ?>>
                                </span>
                            </label>

                            <label class="tf-toggle-row" for="mcmaPartialToggle">
                                <span>
                                    <span class="tf-toggle-label">Gunakan Sistem Bobot (PG Kompleks)</span>
                                    <span class="tf-toggle-desc">Jawaban PG Kompleks dinilai per opsi benar, bukan benar-semua atau nol.</span>
                                </span>
                                <span class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="mcmaPartialToggle" name="mcma_partial_score" value="1"
                                           <?= old('mcma_partial_score', $test->mcma_partial_score ?? ($defaultMcmaPartial ?? '1')) == '1' ? 'checked' : '' ?>>
                                </span>
                            </label>

                            <label class="tf-toggle-row" for="isRepeatableToggle">
                                <span>
                                    <span class="tf-toggle-label">Boleh Diulang</span>
                                    <span class="tf-toggle-desc">Saling mengunci dengan &ldquo;Auto-Submit saat Kecurangan&rdquo;.</span>
                                </span>
                                <span class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="isRepeatableToggle" name="is_repeatable" value="1"
                                           <?= old('is_repeatable', $test->is_repeatable ?? '0') == '1' ? 'checked' : '' ?>>
                                </span>
                            </label>

                            <label class="tf-toggle-row" for="autoSubmitToggle">
                                <span>
                                    <span class="tf-toggle-label">Auto-Submit saat Kecurangan</span>
                                    <span class="tf-toggle-desc is-danger">Ujian langsung dikumpulkan begitu pelanggaran terdeteksi, tanpa bisa dibatalkan.</span>
                                </span>
                                <span class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="autoSubmitToggle" name="auto_submit_on_cheat" value="1"
                                           <?= old('auto_submit_on_cheat', $test->auto_submit_on_cheat ?? ($defaultAutoSubmit ?? '0')) == '1' ? 'checked' : '' ?>>
                                </span>
                            </label>

                            <label class="tf-toggle-row" for="requireKioskToggle">
                                <span>
                                    <span class="tf-toggle-label">Wajib Integrasi EXAMBRO</span>
                                    <span class="tf-toggle-desc">Jawaban hanya diterima selama aplikasi EXAMBRO mengirim heartbeat.</span>
                                </span>
                                <span class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="requireKioskToggle" name="require_kiosk" value="1"
                                           <?= old('require_kiosk', $test->require_kiosk ?? '0') == '1' ? 'checked' : '' ?>>
                                </span>
                            </label>
                        </div>
                    </div>

                    <div class="tf-rail-sec">
                        <h3 class="tf-rail-subhead"><i class="bi bi-clipboard2-check" aria-hidden="true"></i> Setelah Ujian Selesai</h3>
                        <div class="tf-select-stack">
                            <div>
                                <label class="form-label" for="selShowScore">Tampilkan Skor</label>
                                <select class="form-select" id="selShowScore" name="show_score_after_exam">
                                    <option value="default" <?= old('show_score_after_exam', $test->show_score_after_exam ?? null) === null ? 'selected' : '' ?>>Default (<?= $globalShowScore ?>)</option>
                                    <option value="1" <?= old('show_score_after_exam', $test->show_score_after_exam ?? null) === '1' ? 'selected' : '' ?>>Ya</option>
                                    <option value="0" <?= old('show_score_after_exam', $test->show_score_after_exam ?? null) === '0' ? 'selected' : '' ?>>Tidak</option>
                                </select>
                            </div>

                            <div>
                                <label class="form-label" for="selShowCorrect">Tampilkan Kunci Jawaban</label>
                                <select class="form-select" id="selShowCorrect" name="show_correct_answers">
                                    <option value="default" <?= old('show_correct_answers', $test->show_correct_answers ?? null) === null ? 'selected' : '' ?>>Default (<?= $globalShowCorrect ?>)</option>
                                    <option value="1" <?= old('show_correct_answers', $test->show_correct_answers ?? null) === '1' ? 'selected' : '' ?>>Ya</option>
                                    <option value="0" <?= old('show_correct_answers', $test->show_correct_answers ?? null) === '0' ? 'selected' : '' ?>>Tidak</option>
                                </select>
                            </div>

                            <div>
                                <label class="form-label" for="selAllowReview">Izinkan Review Soal</label>
                                <select class="form-select" id="selAllowReview" name="allow_review">
                                    <option value="default" <?= old('allow_review', $test->allow_review ?? null) === null ? 'selected' : '' ?>>Default (<?= $globalAllowReview ?>)</option>
                                    <option value="1" <?= old('allow_review', $test->allow_review ?? null) === '1' ? 'selected' : '' ?>>Ya</option>
                                    <option value="0" <?= old('allow_review', $test->allow_review ?? null) === '0' ? 'selected' : '' ?>>Tidak</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </aside>
    </div>
</form>

</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const elAutoSubmit = document.getElementById('autoSubmitToggle');
    const elRepeatable = document.getElementById('isRepeatableToggle');
    const elIsEnabled = document.getElementById('isEnabledToggle');
    const elOptionsGroup = document.getElementById('executionOptionsGroup');

    function syncMutualExclusion(e) {
        if (!elAutoSubmit || !elRepeatable) return;

        if (e && e.target === elAutoSubmit && elAutoSubmit.checked) {
            elRepeatable.checked = false;
        } else if (e && e.target === elRepeatable && elRepeatable.checked) {
            elAutoSubmit.checked = false;
        } else if (elAutoSubmit.checked && elRepeatable.checked) {
            elRepeatable.checked = false;
        }

        // Visual lock only — never set `.disabled = true` on controls,
        // otherwise browsers strip values/selects from POST on save.
        elRepeatable.setAttribute('aria-disabled', elAutoSubmit.checked ? 'true' : 'false');
        elAutoSubmit.setAttribute('aria-disabled', elRepeatable.checked ? 'true' : 'false');
    }

    function syncIsEnabled() {
        if (!elIsEnabled || !elOptionsGroup) return;
        const isEnabled = elIsEnabled.checked;
        elOptionsGroup.inert = !isEnabled;
        elOptionsGroup.style.opacity = isEnabled ? '' : '0.55';
        elOptionsGroup.setAttribute('aria-disabled', isEnabled ? 'false' : 'true');
        if (isEnabled) {
            syncMutualExclusion(null);
        }
    }

    if (elAutoSubmit) elAutoSubmit.addEventListener('change', syncMutualExclusion);
    if (elRepeatable) elRepeatable.addEventListener('change', syncMutualExclusion);
    if (elIsEnabled) elIsEnabled.addEventListener('change', syncIsEnabled);

    // Sync 24-hour date + hour + minute into hidden begin_time & optional end_time (YYYY-MM-DD HH:MM:00)
    const elBeginTime    = document.getElementById('beginTime');
    const elBeginDate    = document.getElementById('beginDate');
    const elBeginHour    = document.getElementById('beginHour');
    const elBeginMinute  = document.getElementById('beginMinute');
    const elEndTime      = document.getElementById('endTime');
    const elEndDate      = document.getElementById('endDate');
    const elEndHour      = document.getElementById('endHour');
    const elEndMinute    = document.getElementById('endMinute');
    const btnClearEnd    = document.getElementById('btnClearEndTime');
    const elDuration     = document.getElementById('durationMinutes');
    const elPreviewWrap  = document.getElementById('beginTimePreview');
    const elPreviewText  = document.getElementById('beginTimePreviewText');

    function pad2(n) { return String(n).padStart(2, '0'); }
    const HARI_ID  = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    const BULAN_ID = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    function formatClockRel(refDate, targetDate) {
        const sameDay = targetDate.getFullYear() === refDate.getFullYear()
            && targetDate.getMonth() === refDate.getMonth()
            && targetDate.getDate() === refDate.getDate();
        if (sameDay) {
            return `${pad2(targetDate.getHours())}:${pad2(targetDate.getMinutes())}`;
        }
        return `${HARI_ID[targetDate.getDay()]}, ${pad2(targetDate.getDate())} ${BULAN_ID[targetDate.getMonth()]} ${pad2(targetDate.getHours())}:${pad2(targetDate.getMinutes())}`;
    }

    function syncScheduleTimes() {
        if (!elBeginTime || !elBeginDate || !elBeginHour || !elBeginMinute) return;
        const d = elBeginDate.value;
        const h = elBeginHour.value || '00';
        const m = elBeginMinute.value || '00';

        const ed = elEndDate ? elEndDate.value : '';
        const eh = elEndHour ? (elEndHour.value || '00') : '00';
        const em = elEndMinute ? (elEndMinute.value || '00') : '00';

        if (elEndTime) {
            elEndTime.value = ed ? `${ed} ${eh}:${em}:00` : '';
        }
        if (btnClearEnd) {
            btnClearEnd.style.display = ed ? '' : 'none';
        }
        if (elEndDate) {
            elEndDate.setCustomValidity('');
        }

        if (!d) {
            elBeginTime.value = '';
            if (elPreviewWrap) {
                elPreviewWrap.style.display = 'none';
                elPreviewWrap.classList.remove('is-warn');
            }
            return;
        }

        elBeginTime.value = `${d} ${h}:${m}:00`;

        if (elPreviewWrap && elPreviewText) {
            const [yy, mm, dd] = d.split('-').map(Number);
            const start = new Date(yy, mm - 1, dd, Number(h), Number(m), 0);
            const dur = Math.max(0, parseInt(elDuration?.value || '0', 10) || 0);
            elPreviewWrap.classList.remove('is-warn');

            if (!Number.isNaN(start.getTime())) {
                const startDay = HARI_ID[start.getDay()];
                const startDateStr = `${startDay}, ${pad2(dd)} ${BULAN_ID[mm - 1]} ${yy}`;
                const startClock = `${h}:${m}`;

                if (ed) {
                    const [ey, emm, edd] = ed.split('-').map(Number);
                    const manualEnd = new Date(ey, emm - 1, edd, Number(eh), Number(em), 0);
                    const minEndMs = start.getTime() + (dur * 60000);
                    if (!Number.isNaN(manualEnd.getTime())) {
                        if (manualEnd.getTime() <= start.getTime()) {
                            elPreviewWrap.classList.add('is-warn');
                            elPreviewText.textContent = 'Batas Akhir harus lebih lambat dari Waktu Mulai.';
                            if (elEndDate) elEndDate.setCustomValidity('Batas Akhir harus lebih lambat dari Waktu Mulai.');
                        } else if (dur > 0 && manualEnd.getTime() < minEndMs) {
                            const minEndDate = new Date(minEndMs);
                            elPreviewWrap.classList.add('is-warn');
                            const msg = `Batas Akhir minimal ${formatClockRel(start, minEndDate)} (Waktu Mulai + ${dur} mnt).`;
                            elPreviewText.textContent = msg;
                            if (elEndDate) elEndDate.setCustomValidity(msg);
                        } else {
                            const endStr = formatClockRel(start, manualEnd);
                            const durText = dur > 0 ? ` · Durasi ${dur} mnt/siswa` : '';
                            elPreviewText.textContent = `Jendela: ${startDateStr} · ${startClock} → ${endStr}${durText}`;
                        }
                    }
                } else if (dur > 0) {
                    const autoEnd = new Date(start.getTime() + dur * 60000);
                    elPreviewText.textContent = `Otomatis (serentak): ${startDateStr} · ${startClock} → ${formatClockRel(start, autoEnd)} (${dur} mnt)`;
                } else {
                    elPreviewText.textContent = `${startDateStr} · ${startClock}`;
                }
                elPreviewWrap.style.display = 'inline-flex';
            }
        }
    }

    if (elBeginDate)   elBeginDate.addEventListener('change', syncScheduleTimes);
    if (elBeginHour)   elBeginHour.addEventListener('change', syncScheduleTimes);
    if (elBeginMinute) elBeginMinute.addEventListener('change', syncScheduleTimes);
    if (elEndDate)     elEndDate.addEventListener('change', syncScheduleTimes);
    if (elEndHour)     elEndHour.addEventListener('change', syncScheduleTimes);
    if (elEndMinute)   elEndMinute.addEventListener('change', syncScheduleTimes);
    if (elDuration)    elDuration.addEventListener('input', syncScheduleTimes);
    if (btnClearEnd) {
        btnClearEnd.addEventListener('click', () => {
            if (elEndDate) elEndDate.value = '';
            if (elEndTime) elEndTime.value = '';
            syncScheduleTimes();
        });
    }

    const formEl = (elBeginTime && typeof elBeginTime.closest === 'function') ? elBeginTime.closest('form') : null;
    let isDirty = false;
    let isSubmitting = false;
    if (formEl) {
        formEl.addEventListener('input', () => { isDirty = true; });
        formEl.addEventListener('change', () => { isDirty = true; });
        formEl.addEventListener('submit', () => {
            syncScheduleTimes();
            isSubmitting = true;
            isDirty = false;
        });
    }
    if (typeof window !== 'undefined' && typeof window.addEventListener === 'function') {
        window.addEventListener('beforeunload', (e) => {
            if (isDirty && !isSubmitting) {
                e.preventDefault();
                e.returnValue = '';
            }
        });
    }

    // Run initial state setup
    syncScheduleTimes();
    syncIsEnabled();
});
</script>
<?= $this->endSection() ?>
