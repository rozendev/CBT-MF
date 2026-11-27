<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Cetak Kartu Peserta<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       PRINT CARDS FORM — scoped tokens
       Spacing: 4 · 8 · 12 · 16 · 24 · 32
       Radius: micro 4px · control 8px · inner concentric · surface --pc-r
       ════════════════════════════════════════════════════════════ */
    .pc {
        --s-1: 4px;  --s-2: 8px;  --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --pc-r: var(--radius-lg, 20px);
        --pc-ctl-r: 8px;
        --pc-micro-r: 4px;
        --pc-ctl-h: 38px;
        --pc-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .pc {
        --pc-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .pc-grid {
        display: grid;
        grid-template-columns: minmax(0, 7fr) minmax(min(100%, 340px), 5fr);
        gap: var(--s-5);
        align-items: start;
    }
    @media (max-width: 991.98px) {
        .pc-grid { grid-template-columns: minmax(0, 1fr); }
    }

    .pc-surface {
        background: var(--bg-surface);
        border-radius: var(--pc-r);
        box-shadow: var(--pc-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .pc-surface { background: var(--bg-raised); }

    .pc-rail { display: grid; gap: var(--s-4); }

    .pc-sec { padding: var(--s-5); }
    .pc-sec + .pc-sec { border-top: 1px solid var(--border-color); }
    .pc-sec-head { margin-bottom: var(--s-4); }
    .pc-kicker {
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 600;
        line-height: 1.3;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        margin: 0;
    }
    .pc-kicker i { font-size: 0.8125rem; line-height: 1; color: var(--brand-color); }
    .pc-sec-title {
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        letter-spacing: -0.01em;
        color: var(--text-primary);
        margin: var(--s-1) 0 0;
    }

    /* Dropzone: concentric against --pc-r & --s-5 padding */
    .pc-dropzone {
        --dz-r: max(8px, calc(var(--pc-r) - var(--s-5)));
        border: 1.5px dashed var(--border-strong);
        border-radius: var(--dz-r);
        background: var(--bg-soft);
        padding: var(--s-4);
        transition: border-color 0.15s var(--ease), background-color 0.15s var(--ease);
    }
    .pc-dropzone:hover, .pc-dropzone:focus-within {
        border-color: var(--brand-color);
        background: var(--brand-softer);
    }
    .pc-dropzone-label {
        font-size: 0.875rem;
        font-weight: 600;
        color: var(--text-primary);
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        margin-bottom: var(--s-2);
    }
    .pc-dropzone .form-control {
        height: auto;
        padding: 7px var(--s-3);
        border-radius: var(--pc-ctl-r);
        font-size: 0.8125rem;
    }
    .pc-hint {
        font-size: 0.75rem;
        line-height: 1.5;
        color: var(--text-secondary);
        margin-top: var(--s-2);
        text-wrap: pretty;
    }

    /* Form grids */
    .pc-fields-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: var(--s-3) var(--s-4);
    }
    .pc-fields-3 {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: var(--s-3);
    }
    .pc-span-2 { grid-column: span 2; }
    @media (max-width: 767.98px) {
        .pc-fields-3 { grid-template-columns: minmax(0, 1fr); }
    }
    @media (max-width: 575.98px) {
        .pc-fields-2 { grid-template-columns: minmax(0, 1fr); }
        .pc-span-2 { grid-column: auto; }
        .pc-sec { padding: var(--s-4); }
    }

    .pc .form-label {
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
        margin-bottom: 6px;
    }
    .pc .form-control,
    .pc .form-select {
        height: var(--pc-ctl-h);
        padding: 0 var(--s-3);
        border-radius: var(--pc-ctl-r);
        font-size: 0.84375rem;
        line-height: 1.35;
    }
    .pc .form-control.mono {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
    }

    /* Footer */
    .pc-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--s-3) var(--s-5);
        border-top: 1px solid var(--border-color);
        background: var(--bg-raised);
    }
    [data-theme="dark"] .pc-foot { background: var(--bg-soft); }
    .pc-cut-check {
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        margin: 0;
        cursor: pointer;
        font-size: 0.8125rem;
        font-weight: 500;
        color: var(--text-secondary);
        user-select: none;
    }
    .pc-cut-check .form-check-input {
        margin: 0;
        width: 16px;
        height: 16px;
        border-radius: var(--pc-micro-r);
        cursor: pointer;
    }
    [data-theme="dark"] .pc-cut-check .form-check-input:not(:checked) {
        background-color: var(--bg-body);
        border-color: var(--border-strong);
    }
    .pc-foot .btn-accent {
        height: 40px;
        padding-inline: 16px 20px;
        border-radius: var(--pc-ctl-r);
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        font-size: 0.875rem;
        font-weight: 600;
        margin-left: auto;
    }

    /* Inspector: Live Sample Card Preview (paper white surface inside concentric stage) */
    .pc-pv-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-2);
        padding: var(--s-4) var(--s-4) var(--s-3);
    }
    .pc-pv-pill {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.6875rem;
        font-weight: 600;
        color: var(--text-tertiary);
        padding: 2px var(--s-2);
        border-radius: 9999px;
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
    }
    .pc-pv-body { padding: 0 var(--s-4) var(--s-4); }

    .pc-sample-stage {
        --st-p: var(--s-3);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        border-radius: max(8px, calc(var(--pc-r) - var(--s-4)));
        padding: var(--st-p);
    }
    .pc-sample-card {
        --sc-accent: #0e8a6b;
        --sc-accent-dark: #0a6850;
        --sc-accent-soft: rgba(14, 138, 107, 0.10);
        --sc-cred-bg: #f3faf7;
        --sc-cred-border: #b7e1d4;
        background: #ffffff;
        color: #111827;
        border: 1px solid #cbd5e1;
        border-radius: max(4px, calc(var(--pc-r) - var(--s-4) - var(--st-p)));
        overflow: clip;
        box-shadow: 0 10px 28px -14px rgba(15, 23, 42, 0.28);
        font-family: 'Outfit', system-ui, sans-serif;
    }
    .pc-sample-card[data-theme="navy"] {
        --sc-accent: #1e3a8a;
        --sc-accent-dark: #172554;
        --sc-accent-soft: rgba(30, 58, 138, 0.10);
        --sc-cred-bg: #f4f7fd;
        --sc-cred-border: #bfdbfe;
    }
    .pc-sample-card[data-theme="mono"] {
        --sc-accent: #111827;
        --sc-accent-dark: #000000;
        --sc-accent-soft: #f3f4f6;
        --sc-cred-bg: #f9fafb;
        --sc-cred-border: #9ca3af;
    }
    .pc-sample-card[data-cutlines="1"] {
        outline: 1px dashed #94a3b8;
        outline-offset: 4px;
    }
    .pc-sc-bar { height: 4px; background: var(--sc-accent); }
    .pc-sc-head {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 8px 12px 7px;
        border-bottom: 1.5px solid var(--sc-accent);
        position: relative;
    }
    .pc-sc-head::after {
        content: "";
        position: absolute;
        left: 0; right: 0; bottom: -3.5px;
        border-bottom: 0.5px solid #cbd5e1;
    }
    .pc-sc-logo {
        width: 34px; height: 34px;
        border-radius: 6px;
        object-fit: contain;
        flex-shrink: 0;
    }
    .pc-sc-monogram {
        width: 34px; height: 34px;
        border-radius: 6px;
        background: var(--sc-accent-soft);
        color: var(--sc-accent);
        display: flex; align-items: center; justify-content: center;
        font-weight: 800; font-size: 0.9rem;
        flex-shrink: 0;
        border: 1px solid var(--sc-cred-border);
    }
    .pc-sc-kop { flex: 1; min-width: 0; }
    .pc-sc-school {
        font-size: 0.78rem; font-weight: 800;
        text-transform: uppercase; letter-spacing: 0.03em;
        color: #0f172a; line-height: 1.2;
        white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    .pc-sc-sub {
        display: flex; align-items: center; gap: 6px; flex-wrap: wrap;
        margin-top: 2px;
    }
    .pc-sc-badge {
        font-size: 0.62rem; font-weight: 800;
        letter-spacing: 0.05em; text-transform: uppercase;
        padding: 1px 6px; border-radius: 3px;
        background: var(--sc-accent-soft); color: var(--sc-accent-dark);
    }
    .pc-sc-period {
        font-size: 0.65rem; color: #475569; font-weight: 600;
        font-variant-numeric: tabular-nums;
    }
    .pc-sc-num {
        font-family: var(--mono); font-variant-numeric: tabular-nums;
        font-size: 0.64rem; font-weight: 700;
        color: #64748b; background: #f1f5f9;
        padding: 2px 6px; border-radius: 4px; border: 1px solid #e2e8f0;
        flex-shrink: 0;
    }
    .pc-sc-body {
        display: flex; gap: 11px;
        padding: 11px 12px 8px;
        align-items: stretch;
    }
    .pc-sc-photo {
        width: 68px; min-height: 90px;
        border: 1px dashed #94a3b8;
        border-radius: 4px;
        background: #f8fafc;
        display: flex; flex-direction: column;
        align-items: center; justify-content: center;
        color: #64748b; font-size: 0.6rem; font-weight: 600;
        text-align: center; flex-shrink: 0;
        gap: 3px;
    }
    .pc-sample-card[data-photo="0"] .pc-sc-photo { display: none; }
    .pc-sc-info { flex: 1; min-width: 0; display: flex; flex-direction: column; justify-content: space-between; gap: 7px; }
    .pc-sc-meta { font-size: 0.73rem; line-height: 1.35; }
    .pc-sc-row { display: flex; gap: 6px; margin-bottom: 2px; }
    .pc-sc-lbl { width: 52px; color: #64748b; font-weight: 500; flex-shrink: 0; font-size: 0.68rem; }
    .pc-sc-val { color: #0f172a; font-weight: 700; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .pc-sc-creds {
        display: grid; grid-template-columns: 1fr 1fr;
        background: var(--sc-cred-bg);
        border: 1px solid var(--sc-cred-border);
        border-radius: 4px;
        overflow: clip;
    }
    .pc-sc-cred-cell { padding: 5px 8px; min-width: 0; }
    .pc-sc-cred-cell + .pc-sc-cred-cell { border-left: 1px solid var(--sc-cred-border); }
    .pc-sc-cred-k {
        font-size: 0.56rem; font-weight: 700; text-transform: uppercase;
        letter-spacing: 0.06em; color: #64748b; line-height: 1.1;
    }
    .pc-sc-cred-v {
        font-family: var(--mono); font-variant-numeric: tabular-nums;
        font-size: 0.82rem; font-weight: 800;
        color: #0f172a; letter-spacing: 0.05em; margin-top: 1px;
    }
    .pc-sc-cred-cell:last-child .pc-sc-cred-v { color: var(--sc-accent-dark); }
    .pc-sc-foot {
        display: flex; justify-content: space-between; align-items: flex-end;
        padding: 4px 12px 9px;
        border-top: 1px solid #f1f5f9;
        gap: 8px;
    }
    .pc-sc-note { font-size: 0.58rem; color: #64748b; line-height: 1.3; max-width: 55%; }
    .pc-sc-sign { text-align: center; min-width: 112px; font-size: 0.6rem; color: #334155; line-height: 1.2; }
    .pc-sc-sign-space { height: 18px; }
    .pc-sc-sign-name { font-weight: 700; color: #0f172a; border-bottom: 1px solid #94a3b8; padding-bottom: 1px; display: inline-block; min-width: 96px; }
    .pc-sc-sign-id { font-size: 0.55rem; color: #64748b; margin-top: 1px; font-family: var(--mono); font-variant-numeric: tabular-nums; }

    .pc-pv-note {
        margin: var(--s-3) 0 0;
        font-size: 0.75rem;
        line-height: 1.5;
        color: var(--text-secondary);
        text-wrap: pretty;
    }

    /* Spec table */
    .pc-spec-list { padding: 0 var(--s-4) var(--s-4); }
    .pc-spec-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-2);
        padding: var(--s-2) 0;
        border-bottom: 1px solid var(--border-color);
        font-size: 0.8125rem;
        color: var(--text-secondary);
    }
    .pc-spec-row:last-child { border-bottom: 0; padding-bottom: 0; }
    .pc-spec-badge {
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 600;
        padding: 2px var(--s-2);
        border-radius: var(--pc-micro-r);
        border: 1px solid var(--border-color);
        background: var(--bg-soft);
        color: var(--text-secondary);
        white-space: nowrap;
    }
    .pc-spec-badge.is-req {
        color: var(--ok);
        border-color: color-mix(in srgb, var(--ok) 35%, transparent);
        background: var(--ok-soft);
    }

    @media (prefers-reduced-motion: reduce) {
        .pc-dropzone { transition: none; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="pc">

<!-- Page Head -->
<div class="page-head rise">
    <div>
        <div class="eyebrow">Manajemen Pengguna</div>
        <h1>Cetak Kartu Peserta Ujian</h1>
        <p class="sub">Unggah berkas Excel peserta untuk menghasilkan lembar kartu ujian A4 berstandar institusi, siap cetak atau simpan PDF.</p>
    </div>
    <div class="actions">
        <a href="<?= base_url('/admin/users/template') ?>" class="btn btn-ghost btn-sm">
            <i class="bi bi-file-earmark-spreadsheet me-1" aria-hidden="true"></i> Unduh Template Excel
        </a>
        <a href="<?= base_url('/admin/users') ?>" class="btn btn-ghost btn-sm">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Kembali ke Pengguna
        </a>
    </div>
</div>

<form action="<?= base_url('admin/users/print-cards/process') ?>" method="POST" enctype="multipart/form-data" target="_blank" id="printCardsForm">
    <?= csrf_field() ?>
    <div class="pc-grid">
        <!-- Left Column (7fr): File & Card Configuration -->
        <div class="pc-surface rise" style="--d:60ms">
            <section class="pc-sec" aria-labelledby="secExcelTitle">
                <div class="pc-sec-head">
                    <p class="pc-kicker"><i class="bi bi-1-circle-fill" aria-hidden="true"></i> Langkah 1</p>
                    <h2 class="pc-sec-title" id="secExcelTitle">Sumber Data Peserta (Stateless Excel)</h2>
                </div>
                <div class="pc-dropzone">
                    <label class="pc-dropzone-label" for="excelFileInput">
                        <i class="bi bi-file-earmark-excel" style="color: var(--ok);" aria-hidden="true"></i>
                        <span>Pilih Berkas Excel Peserta (<code>.xlsx</code> / <code>.xls</code>)</span>
                    </label>
                    <input type="file" name="excel_file" id="excelFileInput" class="form-control" accept=".xls,.xlsx" required>
                    <p class="pc-hint mb-0">
                        Kompatibel langsung dengan <strong>Template Import Siswa</strong> maupun berkas <code>Daftar_Sandi_Kartu_Peserta_*.xlsx</code> hasil Generate Sandi Massal / Migrasi TMF. Kata sandi dibaca langsung di memori tanpa disimpan ke database.
                    </p>
                </div>
            </section>

            <section class="pc-sec" aria-labelledby="secKopTitle">
                <div class="pc-sec-head">
                    <p class="pc-kicker"><i class="bi bi-2-circle-fill" aria-hidden="true"></i> Langkah 2</p>
                    <h2 class="pc-sec-title" id="secKopTitle">Identitas Kop &amp; Kegiatan Ujian</h2>
                </div>
                <div class="pc-fields-2">
                    <div>
                        <label class="form-label" for="inpSchoolName">Nama Sekolah / Instansi</label>
                        <input type="text" name="school_name" id="inpSchoolName" class="form-control" maxlength="120"
                               value="<?= esc($defaultSchool ?? '') ?>" placeholder="Mis. SMK Negeri 1 Contoh">
                    </div>
                    <div>
                        <label class="form-label" for="inpCardTitle">Judul Kartu</label>
                        <input type="text" name="card_title" id="inpCardTitle" class="form-control" maxlength="80"
                               value="KARTU PESERTA UJIAN" placeholder="KARTU PESERTA UJIAN">
                    </div>
                    <div class="pc-span-2">
                        <label class="form-label" for="inpExamSubtitle">Nama Kegiatan / Ujian (Opsional)</label>
                        <input type="text" name="exam_subtitle" id="inpExamSubtitle" class="form-control" maxlength="100"
                               placeholder="Mis. Asesmen Sumatif Akhir Semester">
                    </div>
                    <div>
                        <label class="form-label" for="inpAcademicYear">Tahun Pelajaran / Sesi</label>
                        <input type="text" name="academic_year" id="inpAcademicYear" class="form-control mono" maxlength="60"
                               value="<?= esc($academicYear ?? '') ?>" placeholder="TP 2026/2027">
                    </div>
                    <div>
                        <label class="form-label" for="inpDefaultRoom">Ruang Default (Opsional)</label>
                        <input type="text" name="default_room" id="inpDefaultRoom" class="form-control" maxlength="60"
                               placeholder="Mis. Lab CBT 1">
                    </div>
                </div>
            </section>

            <section class="pc-sec" aria-labelledby="secLayoutTitle">
                <div class="pc-sec-head">
                    <p class="pc-kicker"><i class="bi bi-3-circle-fill" aria-hidden="true"></i> Langkah 3</p>
                    <h2 class="pc-sec-title" id="secLayoutTitle">Tata Letak Cetak &amp; Pengesahan</h2>
                </div>
                <div class="pc-fields-3">
                    <div>
                        <label class="form-label" for="selCardTheme">Tema Warna Kop</label>
                        <select name="card_theme" id="selCardTheme" class="form-select">
                            <option value="emerald" selected>Emerald Resmi (Default)</option>
                            <option value="navy">Biru Akademik (Navy)</option>
                            <option value="mono">Hitam-Putih (Hemat Tinta)</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="selGridDensity">Kepadatan Kertas A4</label>
                        <select name="grid_density" id="selGridDensity" class="form-select">
                            <option value="8" selected>8 Kartu / A4 (2×4 Standar)</option>
                            <option value="10">10 Kartu / A4 (2×5 Ringkas)</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="selShowPhoto">Kotak Pas Foto 3×4</label>
                        <select name="show_photo" id="selShowPhoto" class="form-select">
                            <option value="1" selected>Tampilkan Kotak Foto</option>
                            <option value="0">Tanpa Kotak Foto</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="inpSignerRole">Jabatan Penandatangan</label>
                        <input type="text" name="signer_role" id="inpSignerRole" class="form-control" maxlength="60"
                               value="Ketua Panitia Ujian" placeholder="Ketua Panitia / Kepala Sekolah">
                    </div>
                    <div>
                        <label class="form-label" for="inpSignerName">Nama Pejabat (Opsional)</label>
                        <input type="text" name="signer_name" id="inpSignerName" class="form-control" maxlength="80"
                               placeholder="Kosongkan untuk garis tanda tangan">
                    </div>
                    <div>
                        <label class="form-label" for="inpSignerId">NIP / NIY (Opsional)</label>
                        <input type="text" name="signer_id" id="inpSignerId" class="form-control mono" maxlength="50"
                               placeholder="Mis. NIP. 19850412...">
                    </div>
                </div>
            </section>

            <input type="hidden" name="show_cutlines" id="hidShowCutlines" value="1">
            <footer class="pc-foot">
                <label class="pc-cut-check" for="chkCutlines">
                    <input class="form-check-input" type="checkbox" id="chkCutlines" checked>
                    <i class="bi bi-scissors" aria-hidden="true"></i>
                    <span>Tampilkan garis bantu potong antar kartu</span>
                </label>
                <button type="submit" class="btn btn-accent" id="btnSubmit">
                    <i class="bi bi-printer" aria-hidden="true"></i> Buka Studio Pratinjau &amp; Cetak Kartu
                </button>
            </footer>
        </div>

        <!-- Right Column (5fr): Live Interactive Preview & Format Spec -->
        <aside class="pc-rail rise" style="--d:120ms" aria-label="Pratinjau dan struktur Excel">
            <section class="pc-surface" aria-labelledby="secPreviewTitle">
                <header class="pc-pv-head">
                    <p class="pc-kicker" id="secPreviewTitle"><i class="bi bi-eye-fill" aria-hidden="true"></i> Pratinjau Desain Kartu</p>
                    <span class="pc-pv-pill">Skala 1 Kartu</span>
                </header>

                <div class="pc-pv-body">
                    <div class="pc-sample-stage">
                        <div class="pc-sample-card" id="sampleCard" data-theme="emerald" data-photo="1" data-cutlines="1">
                            <div class="pc-sc-bar"></div>
                            <div class="pc-sc-head">
                                <?php if (!empty($appLogo)): ?>
                                    <img src="<?= base_url($appLogo) ?>" alt="Logo" class="pc-sc-logo">
                                <?php else: ?>
                                    <div class="pc-sc-monogram"><i class="bi bi-mortarboard-fill" aria-hidden="true"></i></div>
                                <?php endif; ?>
                                <div class="pc-sc-kop">
                                    <div class="pc-sc-school" id="pvSchool"><?= esc($defaultSchool ?? 'SMK NEGERI CONTOH') ?></div>
                                    <div class="pc-sc-sub">
                                        <span class="pc-sc-badge" id="pvTitle">KARTU PESERTA UJIAN</span>
                                        <span class="pc-sc-period" id="pvPeriod"><?= esc($academicYear ?? '') ?></span>
                                    </div>
                                </div>
                                <span class="pc-sc-num">NO. 001</span>
                            </div>
                            <div class="pc-sc-body">
                                <div class="pc-sc-photo">
                                    <i class="bi bi-person-bounding-box" style="font-size: 1.15rem; opacity: 0.65;" aria-hidden="true"></i>
                                    <span>Pas Foto<br>3 × 4</span>
                                </div>
                                <div class="pc-sc-info">
                                    <div class="pc-sc-meta">
                                        <div class="pc-sc-row">
                                            <span class="pc-sc-lbl">Nama</span>
                                            <span class="pc-sc-val">NADIA PUTRI PRATAMA</span>
                                        </div>
                                        <div class="pc-sc-row">
                                            <span class="pc-sc-lbl">Kelas</span>
                                            <span class="pc-sc-val">XII TKJ 1 <span id="pvRoomWrap" class="text-secondary fw-normal d-none">• <span id="pvRoom"></span></span></span>
                                        </div>
                                    </div>
                                    <div class="pc-sc-creds">
                                        <div class="pc-sc-cred-cell">
                                            <div class="pc-sc-cred-k">Username / ID</div>
                                            <div class="pc-sc-cred-v">0084921034</div>
                                        </div>
                                        <div class="pc-sc-cred-cell">
                                            <div class="pc-sc-cred-k">Kata Sandi</div>
                                            <div class="pc-sc-cred-v">SAS-MLP633</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="pc-sc-foot">
                                <div class="pc-sc-note">
                                    Wajib dibawa selama ujian berlangsung.<br>Jaga kerahasiaan kata sandi akun Anda.
                                </div>
                                <div class="pc-sc-sign">
                                    <div id="pvSignerRole">Ketua Panitia Ujian</div>
                                    <div class="pc-sc-sign-space"></div>
                                    <div class="pc-sc-sign-name" id="pvSignerName">&nbsp;</div>
                                    <div class="pc-sc-sign-id d-none" id="pvSignerId"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <p class="pc-pv-note">
                        <i class="bi bi-sliders me-1" style="color: var(--brand-color);" aria-hidden="true"></i>
                        Di halaman pratinjau cetak nanti, Anda tetap dapat memfilter <strong>per Kelas</strong>, mengganti tema warna, atau mengubah kepadatan 8/10 kartu secara langsung tanpa unggah ulang.
                    </p>
                </div>
            </section>

            <section class="pc-surface" aria-labelledby="secSpecTitle">
                <header class="pc-pv-head">
                    <p class="pc-kicker" id="secSpecTitle"><i class="bi bi-table" aria-hidden="true"></i> Struktur Kolom Excel</p>
                </header>
                <div class="pc-spec-list">
                    <div class="pc-spec-row">
                        <span>Kolom <code>A</code> — <strong>Username / NISN</strong></span>
                        <span class="pc-spec-badge is-req">Wajib</span>
                    </div>
                    <div class="pc-spec-row">
                        <span>Kolom <code>B</code> — <strong>Password / PIN</strong></span>
                        <span class="pc-spec-badge is-req">Wajib</span>
                    </div>
                    <div class="pc-spec-row">
                        <span>Kolom <code>C</code> &amp; <code>D</code> — <strong>Nama Depan &amp; Belakang</strong></span>
                        <span class="pc-spec-badge is-req">C Wajib</span>
                    </div>
                    <div class="pc-spec-row">
                        <span>Kolom <code>F</code> — <strong>GROUP / Kelas</strong></span>
                        <span class="pc-spec-badge">Opsional</span>
                    </div>
                    <div class="pc-spec-row">
                        <span>Kolom <code>RUANG</code> — <strong>Ruang / Sesi Ujian</strong></span>
                        <span class="pc-spec-badge">Opsional</span>
                    </div>
                </div>
            </section>
        </aside>
    </div>
</form>

</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
    (function () {
        const card       = document.getElementById('sampleCard');
        const inpSchool  = document.getElementById('inpSchoolName');
        const inpTitle   = document.getElementById('inpCardTitle');
        const inpSub     = document.getElementById('inpExamSubtitle');
        const inpYear    = document.getElementById('inpAcademicYear');
        const inpRoom    = document.getElementById('inpDefaultRoom');
        const selTheme   = document.getElementById('selCardTheme');
        const selPhoto   = document.getElementById('selShowPhoto');
        const inpRole    = document.getElementById('inpSignerRole');
        const inpName    = document.getElementById('inpSignerName');
        const inpId      = document.getElementById('inpSignerId');
        const chkCut     = document.getElementById('chkCutlines');
        const hidCut     = document.getElementById('hidShowCutlines');

        function syncPreview() {
            document.getElementById('pvSchool').textContent = (inpSchool.value || '').trim() || 'INSTANSI PENDIDIKAN';
            document.getElementById('pvTitle').textContent  = (inpTitle.value || '').trim() || 'KARTU PESERTA UJIAN';

            const subParts = [inpSub.value.trim(), inpYear.value.trim()].filter(Boolean);
            document.getElementById('pvPeriod').textContent = subParts.join(' • ');

            const roomVal = inpRoom.value.trim();
            const roomWrap = document.getElementById('pvRoomWrap');
            document.getElementById('pvRoom').textContent = roomVal;
            roomWrap.classList.toggle('d-none', roomVal === '');

            card.setAttribute('data-theme', selTheme.value);
            card.setAttribute('data-photo', selPhoto.value);
            card.setAttribute('data-cutlines', chkCut.checked ? '1' : '0');
            hidCut.value = chkCut.checked ? '1' : '0';

            document.getElementById('pvSignerRole').textContent = inpRole.value.trim() || 'Ketua Panitia Ujian';
            const sName = inpName.value.trim();
            document.getElementById('pvSignerName').innerHTML = sName ? '' : '&nbsp;';
            if (sName) document.getElementById('pvSignerName').textContent = sName;

            const sId = inpId.value.trim();
            const pvId = document.getElementById('pvSignerId');
            pvId.textContent = sId;
            pvId.classList.toggle('d-none', sId === '');
        }

        [inpSchool, inpTitle, inpSub, inpYear, inpRoom, inpRole, inpName, inpId].forEach(el => {
            el.addEventListener('input', syncPreview);
        });
        [selTheme, selPhoto, chkCut].forEach(el => {
            el.addEventListener('change', syncPreview);
        });
        syncPreview();
    })();
</script>
<?= $this->endSection() ?>
