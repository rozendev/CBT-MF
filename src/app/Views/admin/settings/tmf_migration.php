<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Migrasi Data TMF / TCExam<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       MIGRASI TMF / TCExam (.tm) — Scoped Design Tokens
       Spacing: 4 · 8 · 12 · 16 · 24 · 32
       Concentric Radii: micro 4px · control 8px · inner 12px · surface --tm-r
       ════════════════════════════════════════════════════════════ */
    .tm {
        --s-1: 4px;  --s-2: 8px;  --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --tm-r: var(--radius-lg, 20px);
        --tm-inner-r: max(0px, calc(var(--tm-r) - var(--s-2)));
        --tm-ctl-r: 8px;
        --tm-micro-r: 4px;
        --tm-ctl-h: 38px;
        --tm-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
        max-width: 1080px;
        margin: 0 auto;
    }
    [data-theme="dark"] .tm {
        --tm-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .tm .tm-num,
    .tm .mono,
    .tm input[type="number"],
    .tm .num-big,
    .tm .tmf-type-pill b,
    .tm .tmf-table td,
    .tm .tmf-log-list {
        font-variant-numeric: tabular-nums;
    }

    .tm .form-label {
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
        margin-bottom: 6px;
    }
    .tm .form-control,
    .tm .form-select {
        height: var(--tm-ctl-h);
        padding: 0 var(--s-3);
        border-radius: var(--tm-ctl-r);
        font-size: 0.875rem;
        line-height: 1.35;
    }
    .tm .form-control-sm,
    .tm .form-select-sm {
        height: 32px;
        padding: 0 var(--s-2);
        border-radius: var(--tm-ctl-r);
        font-size: 0.8125rem;
    }
    .tm input[type="file"].form-control {
        height: auto;
        min-height: var(--tm-ctl-h);
        padding-block: 6px;
    }
    .tm .form-text {
        font-size: 0.75rem;
        line-height: 1.45;
        color: var(--text-tertiary);
        margin-top: 6px;
    }
    [data-theme="dark"] .tm .form-check-input:not(:checked) {
        background-color: var(--bg-body);
        border-color: var(--border-strong);
    }
    .tm .tm-btn {
        height: var(--tm-ctl-h);
        border-radius: var(--tm-ctl-r);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: var(--s-2);
        font-size: 0.875rem;
    }
    .tm .tm-btn-sm {
        height: 34px;
        border-radius: var(--tm-ctl-r);
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 0.8125rem;
    }

    /* Topbar */
    .tm .tmf-topbar {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: var(--s-4);
        margin-bottom: var(--s-5);
    }
    .tm .tmf-topbar h3 {
        font-size: 1.375rem;
        font-weight: 700;
        line-height: 1.2;
        letter-spacing: -0.025em;
        margin: 0 0 var(--s-1);
        text-wrap: balance;
    }
    .tm .tmf-topbar p {
        font-size: 0.875rem;
        line-height: 1.55;
        color: var(--text-secondary);
        max-width: 65ch;
        text-wrap: pretty;
        margin: 0;
    }
    .tm .tmf-kicker {
        font-family: var(--mono);
        font-size: 0.6875rem;
        line-height: 1.3;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: var(--brand-color);
        font-weight: 600;
        margin-bottom: var(--s-1);
    }

    /* Hairline-divided status strip */
    .tm .tmf-strip {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        background: var(--bg-surface);
        border-radius: var(--tm-r);
        box-shadow: var(--tm-shadow);
        overflow: clip;
        margin-bottom: var(--s-5);
    }
    [data-theme="dark"] .tm .tmf-strip { background: var(--bg-raised); }
    .tm .tmf-tile {
        padding: var(--s-4) var(--s-5);
        min-width: 0;
    }
    .tm .tmf-tile + .tmf-tile {
        border-left: 1px solid var(--border-color);
    }
    .tm .tmf-tile-label {
        font-family: var(--mono);
        font-size: 0.6875rem;
        line-height: 1.3;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        margin-bottom: var(--s-1);
    }
    .tm .tmf-tile-val {
        font-weight: 700;
        font-size: 0.9375rem;
        line-height: 1.3;
        color: var(--text-primary);
        display: flex;
        align-items: center;
        gap: var(--s-2);
    }
    .tm .status-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; }
    .tm .status-dot.online { background: var(--ok); }
    .tm .status-dot.offline { background: var(--danger); }

    /* Cards */
    .tm .tmf-card {
        background: var(--bg-surface);
        border-radius: var(--tm-r);
        box-shadow: var(--tm-shadow);
        margin-bottom: var(--s-5);
        overflow: clip;
    }
    [data-theme="dark"] .tm .tmf-card { background: var(--bg-raised); }
    .tm .tmf-card-head {
        padding: var(--s-4) var(--s-5);
        border-bottom: 1px solid var(--border-color);
        background: var(--bg-raised);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-4);
        flex-wrap: wrap;
    }
    [data-theme="dark"] .tm .tmf-card-head { background: var(--bg-soft); }
    .tm .tmf-card-head-left {
        display: flex;
        align-items: flex-start;
        gap: var(--s-3);
    }
    .tm .tmf-card-head h6 {
        font-size: 0.9375rem;
        font-weight: 700;
        line-height: 1.25;
        letter-spacing: -0.01em;
    }
    .tm .tmf-card-head small {
        display: block;
        margin-top: 2px;
        font-size: 0.8125rem;
        line-height: 1.45;
    }
    .tm .tmf-icon {
        width: 36px;
        height: 36px;
        border-radius: var(--tm-ctl-r);
        background: var(--brand-softer);
        color: var(--brand-color);
        display: grid;
        place-items: center;
        font-size: 1rem;
        flex-shrink: 0;
    }
    .tm .tmf-icon.ok {
        background: var(--ok-soft);
        color: var(--ok);
    }
    .tm .tmf-card-body {
        padding: var(--s-5);
    }

    /* Concentric dropzone & scope panels */
    .tm .tmf-dropzone {
        border: 1.5px dashed var(--border-strong);
        border-radius: var(--tm-inner-r);
        padding: var(--s-4) var(--s-5);
        background: var(--bg-soft);
        margin-bottom: var(--s-5);
        transition: border-color 0.2s var(--ease), background-color 0.2s var(--ease);
    }
    .tm .tmf-dropzone.has-file {
        border-color: var(--brand-color);
        background: var(--brand-softer);
    }
    .tm .tmf-scope-box {
        padding: var(--s-4);
        border-radius: var(--tm-inner-r);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        margin-bottom: var(--s-5);
    }
    .tm .tmf-scope-divider {
        border-top: 1px solid var(--border-color);
        padding-top: var(--s-4);
    }
    .tm .tmf-pw-box {
        margin-top: var(--s-2);
        padding: var(--s-3);
        border-radius: var(--tm-ctl-r);
        background: var(--bg-surface);
        border: 1px solid var(--border-color);
    }
    [data-theme="dark"] .tm .tmf-pw-box { background: var(--bg-raised); }
    .tm .tmf-pw-sample-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-top: var(--s-2);
        padding-top: var(--s-2);
        border-top: 1px solid var(--border-color);
        font-size: 0.78rem;
    }

    /* Progress */
    .tm .tmf-progress {
        height: 8px;
        border-radius: 9999px;
        background: var(--bg-soft);
        overflow: clip;
    }
    .tm .tmf-error-alert {
        border-radius: var(--tm-r);
        margin-bottom: var(--s-5);
    }

    /* Hairline-divided 4-col stat strip inside Preview & Result */
    .tm .tmf-stat-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        border: 1px solid var(--border-color);
        border-radius: var(--tm-inner-r);
        background: var(--bg-soft);
        overflow: clip;
    }
    .tm .tmf-stat-box {
        padding: var(--s-4);
        min-width: 0;
    }
    .tm .tmf-stat-box + .tmf-stat-box {
        border-left: 1px solid var(--border-color);
    }
    .tm .tmf-stat-box .num-big {
        font-family: var(--mono);
        font-size: 1.35rem;
        font-weight: 700;
        color: var(--text-primary);
        line-height: 1.15;
    }
    .tm .tmf-stat-box .lbl-sm {
        font-size: 0.75rem;
        line-height: 1.35;
        color: var(--text-secondary);
        margin-top: var(--s-1);
    }

    .tm .tmf-breakdown-bar {
        font-size: 0.8125rem;
        line-height: 1.5;
        color: var(--text-secondary);
        margin-bottom: var(--s-4);
        padding: var(--s-3) var(--s-4);
        border-radius: var(--tm-ctl-r);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
    }

    .tm .tmf-section-kicker {
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 700;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        margin-bottom: var(--s-2);
    }

    /* Type distribution pills */
    .tm .tmf-type-pills {
        display: flex;
        flex-wrap: wrap;
        gap: var(--s-2);
    }
    .tm .tmf-type-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 12px;
        border-radius: 9999px;
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        font-size: 0.8125rem;
        line-height: 1.3;
        color: var(--text-primary);
    }
    .tm .tmf-type-pill b {
        font-family: var(--mono);
        color: var(--brand-color);
    }

    /* Dark-mode safe operational preview tables */
    .tm .tmf-table-wrap {
        max-height: 240px;
        border: 1px solid var(--border-color);
        border-radius: var(--tm-inner-r);
        overflow: auto;
    }
    .tm .tmf-table {
        margin: 0;
        font-size: 0.84375rem;
    }
    .tm .tmf-table thead th {
        position: sticky;
        top: 0;
        z-index: 1;
        background: var(--bg-soft);
        color: var(--text-tertiary);
        font-family: var(--mono);
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        padding: 10px var(--s-4);
        border-bottom: 1px solid var(--border-color);
        white-space: nowrap;
    }
    .tm .tmf-table tbody td {
        padding: 10px var(--s-4);
        border-color: var(--border-color);
        vertical-align: middle;
    }

    .tm .tmf-log-list {
        max-height: 220px;
        overflow-y: auto;
        font-size: 0.8125rem;
        line-height: 1.5;
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        border-radius: var(--tm-ctl-r);
        padding: var(--s-3) var(--s-4);
    }
    .tm .tmf-commit-bar {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: var(--s-3);
        padding-top: var(--s-4);
        border-top: 1px solid var(--border-color);
    }
    .tm .tmf-cred-banner {
        border-radius: var(--tm-inner-r);
        padding: var(--s-4);
        margin-bottom: var(--s-4);
        background: var(--brand-softer);
        border: 1px solid var(--brand-ring);
        color: var(--text-primary);
    }

    @media (max-width: 991.98px) {
        .tm .tmf-strip { grid-template-columns: minmax(0, 1fr); }
        .tm .tmf-tile + .tmf-tile { border-left: 0; border-top: 1px solid var(--border-color); }
        .tm .tmf-stat-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .tm .tmf-stat-box:nth-child(odd) { border-left: 0; }
        .tm .tmf-stat-box:nth-child(n+3) { border-top: 1px solid var(--border-color); }
    }
    @media (max-width: 575.98px) {
        .tm .tmf-stat-grid { grid-template-columns: minmax(0, 1fr); }
        .tm .tmf-stat-box + .tmf-stat-box { border-left: 0; border-top: 1px solid var(--border-color); }
        .tm .tmf-card-head,
        .tm .tmf-card-body { padding: var(--s-4); }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="tmf-shell tm">

    <div class="tmf-topbar rise">
        <div>
            <div class="tmf-kicker">Pengaturan Sistem &middot; Migrasi TMF / TCExam</div>
            <h3>Migrasi Bank Soal &amp; Siswa dari TMF</h3>
            <p>
                Impor arsip ekspor TMF/TCExam (<code>.xml</code>, <code>.json</code>) maupun dump database <code>.sql</code> secara aman (<em>read-only parser</em> tanpa eksekusi SQL).
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= base_url('/admin/questions') ?>" class="btn btn-ghost btn-sm tm-btn-sm">
                <i class="bi bi-journal-text" aria-hidden="true"></i> Bank Soal
            </a>
            <a href="<?= base_url('/admin/groups') ?>" class="btn btn-ghost btn-sm tm-btn-sm">
                <i class="bi bi-collection" aria-hidden="true"></i> Grup / Kelas
            </a>
            <a href="<?= base_url('/admin/settings') ?>" class="btn btn-ghost btn-sm tm-btn-sm">
                <i class="bi bi-arrow-left" aria-hidden="true"></i> Pengaturan
            </a>
        </div>
    </div>

    <div class="tmf-strip rise" style="--d:40ms">
        <div class="tmf-tile">
            <div class="tmf-tile-label">Format Didukung</div>
            <div class="tmf-tile-val">
                <i class="bi bi-filetype-json text-success" aria-hidden="true"></i>
                <span>XML &middot; JSON &middot; SQL TMF</span>
            </div>
        </div>
        <div class="tmf-tile">
            <div class="tmf-tile-label">Keamanan Parser</div>
            <div class="tmf-tile-val">
                <i class="bi bi-shield-check text-success" aria-hidden="true"></i>
                <span>Zero-Exec Literal Tokenizer</span>
            </div>
        </div>
        <div class="tmf-tile">
            <div class="tmf-tile-label">Background Worker</div>
            <div class="tmf-tile-val">
                <?php if (! empty($workerAlive)): ?>
                    <span class="status-dot online"></span>
                    <span>Aktif (Antrean Siap)</span>
                <?php else: ?>
                    <span class="status-dot offline"></span>
                    <span class="text-warning">Menunggu Heartbeat Worker</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ══════════ STEP 1: UPLOAD & OPTIONS ══════════ -->
    <div class="tmf-card rise" style="--d:80ms">
        <div class="tmf-card-head">
            <div class="tmf-card-head-left">
                <div class="tmf-icon"><i class="bi bi-box-arrow-in-down" aria-hidden="true"></i></div>
                <div>
                    <h6 class="mb-0 fw-bold tm-num">1. Pilih Berkas TMF &amp; Aturan Pemetaan</h6>
                    <small class="text-secondary">Sistem akan menjalankan simulasi (<em>Dry-Run</em>) terlebih dahulu sebelum menyentuh database.</small>
                </div>
            </div>
        </div>
        <div class="tmf-card-body">
            <form id="tmfMigrationForm" onsubmit="return false;">
                <div class="tmf-dropzone" id="tmfDropzone">
                    <label for="tmfFileInput" class="form-label fw-bold mb-1">
                        <i class="bi bi-cloud-arrow-up me-1" style="color: var(--brand-color);" aria-hidden="true"></i>
                        Berkas Ekspor TMF / TCExam (<code>.xml</code>, <code>.json</code>, atau <code>.sql</code>)
                    </label>
                    <input type="file" class="form-control mt-2" id="tmfFileInput" accept=".xml,.json,.sql,application/xml,text/xml,application/json,application/sql,text/plain" required>
                    <div class="form-text tm-num mt-2" id="tmfFileHint">
                        Batas ukuran: <strong>32 MB</strong> untuk <code>.json</code> / <code>.xml</code>, atau hingga <strong>128 MB</strong> untuk <code>.sql</code> dump database TMF. Soal &amp; akun duplikat dilewati otomatis dalam satu kali impor.
                    </div>
                </div>

                <!-- Question Bank Mapping -->
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label" for="targetModuleSelect">Penempatan Modul Bank Soal</label>
                        <select class="form-select" id="targetModuleSelect">
                            <option value="preserve" selected>Pertahankan struktur Modul &amp; Subjek asli dari TMF</option>
                            <?php if (! empty($modules)): ?>
                                <optgroup label="Gabungkan semua subjek ke Modul CBT-MF yang ada:">
                                    <?php foreach ($modules as $mod): ?>
                                        <option value="<?= (int) $mod->id ?>"><?= esc($mod->name) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                        </select>
                        <div class="form-text">Jika modul/subjek bernama sama sudah ada, soal baru digabungkan tanpa menduplikasi soal yang sama.</div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label" for="mcmaModeSelect">Perlakuan Soal Multiple (MCMA) Tanpa Tag <code>[[TMF_CHECKBOX]]</code></label>
                        <select class="form-select" id="mcmaModeSelect">
                            <option value="type5" selected>Benar / Salah per Pernyataan — Default TMF (Tipe 5)</option>
                            <option value="type2">Pilihan Ganda Kompleks — Checkbox (Tipe 2)</option>
                        </select>
                        <div class="form-text">
                            <strong>Cukup impor 1 kali:</strong> soal ber-tag <code>[[TMF_CHECKBOX]]</code> otomatis masuk sebagai PG Kompleks (Tipe 2), sedangkan soal multiple tanpa tag masuk sebagai Benar/Salah (Tipe 5).
                        </div>
                    </div>
                </div>

                <!-- Scope & Student/Group Shared State -->
                <div class="tmf-scope-box">
                    <div class="row g-3">
                        <div class="col-md-12">
                            <div class="d-flex flex-wrap gap-4">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="chkImportQuestions" checked>
                                    <label class="form-check-label fw-semibold" for="chkImportQuestions">Migrasi Bank Soal (Modul, Subjek, Soal &amp; Kunci)</label>
                                </div>
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="chkImportStudents">
                                    <label class="form-check-label fw-semibold tm-num" for="chkImportStudents">Migrasi Akun Siswa &amp; Grup Kelas (TMF Level 1–4)</label>
                                </div>
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="chkImportTeachers">
                                    <label class="form-check-label fw-semibold tm-num" for="chkImportTeachers">Migrasi Akun Guru &amp; Grup MGMP (TMF Level 5–9 &rarr; Role Guru)</label>
                                </div>
                            </div>
                            <div class="form-text tm-num mt-1">
                                Akun sistem/superadmin TMF (<code>level &ge; 10</code>, <code>admin</code>, <code>anonymous</code>, <code>livescore</code>) dilewati otomatis.
                            </div>
                        </div>

                        <!-- Shared Group State + Password Settings (shown when Students or Teachers checked) -->
                        <div class="col-12 tmf-scope-divider" id="userOptionsPanel" style="display: none;">
                            <div class="row g-3">
                                <div class="col-md-6" id="studentGroupCol">
                                    <label class="form-label" for="targetGroupSelect">Penempatan Grup / Kelas Siswa</label>
                                    <select class="form-select" id="targetGroupSelect">
                                        <option value="preserve" selected>Buat &amp; gunakan otomatis Grup Kelas asli dari berkas TMF</option>
                                        <option value="new">+ Buat Grup Kelas baru sekarang...</option>
                                        <?php if (! empty($groups)): ?>
                                            <optgroup label="Masukkan semua siswa ke Grup Kelas CBT-MF yang ada:">
                                                <?php foreach ($groups as $grp): ?>
                                                    <option value="<?= (int) $grp->id ?>"><?= esc($grp->name) ?></option>
                                                <?php endforeach; ?>
                                            </optgroup>
                                        <?php endif; ?>
                                    </select>
                                    <div id="newGroupInputWrap" class="mt-2" style="display: none;">
                                        <input type="text" class="form-control" id="newGroupNameInput" maxlength="120" placeholder="Ketik nama Grup / Kelas baru (contoh: KELAS X TKJ 1)">
                                    </div>
                                    <div class="form-text" id="targetGroupHint">
                                        Berbagi langsung tabel <strong>Grup / Kelas</strong> CBT-MF — grup dari TMF (seperti <code>KELAS X ATPH</code>, <code>KELAS XII TKR</code>) dibuat otomatis bila belum ada.
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label" for="passwordSourceSelect">Mode Kata Sandi Akun Baru</label>
                                    <select class="form-select" id="passwordSourceSelect">
                                        <option value="random_controlled" selected>Generator Sandi Acak Terkontrol + Auto-Download .xlsx (Siap Cetak Kartu)</option>
                                        <option value="tmf_ssn">Sandi asli Kartu Peserta TMF (ssn &rarr; di-hash Bcrypt)</option>
                                        <option value="fallback_only">Seragamkan dengan satu Kata Sandi Default</option>
                                    </select>

                                    <!-- Controlled Random Password Generator Panel -->
                                    <div id="randomPwOptionsBox" class="tmf-pw-box">
                                        <div class="row g-2 align-items-end">
                                            <div class="col-sm-6">
                                                <label class="form-label small mb-1" for="pwPatternSelect">Pola Karakter</label>
                                                <select class="form-select form-select-sm" id="pwPatternSelect">
                                                    <option value="letters_digits" selected>Huruf + Angka (MLP633)</option>
                                                    <option value="alnum_easy">Alfanumerik Mudah Baca</option>
                                                    <option value="numeric_pin">PIN Angka (0–9)</option>
                                                </select>
                                            </div>
                                            <div class="col-6 col-sm-3">
                                                <label class="form-label small mb-1" for="pwLengthInput">Panjang</label>
                                                <input type="number" class="form-control form-control-sm mono" id="pwLengthInput" min="6" max="12" value="6">
                                            </div>
                                            <div class="col-6 col-sm-3">
                                                <label class="form-label small mb-1" for="pwPrefixInput">Prefix</label>
                                                <input type="text" class="form-control form-control-sm mono" id="pwPrefixInput" maxlength="12" placeholder="SAS-">
                                            </div>
                                        </div>
                                        <div class="tmf-pw-sample-row">
                                            <span class="text-secondary">Contoh sandi: <code class="fw-bold tm-num" id="pwSampleText">MLP633</code></span>
                                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="btnRefreshPwSample" style="font-size: 0.76rem;">
                                                <i class="bi bi-arrow-clockwise" aria-hidden="true"></i> Acak contoh
                                            </button>
                                        </div>
                                    </div>

                                    <div class="mt-2" id="fallbackPwWrap" style="display: none;">
                                        <input type="password" class="form-control" id="fallbackPassword" placeholder="Kata Sandi Default / Cadangan (opsional bila ada ssn/bcrypt)" autocomplete="new-password">
                                    </div>
                                    <div class="form-text" id="passwordSourceHint">
                                        Setiap akun mendapat sandi acak unik yang langsung di-hash satu arah, lalu berkas <code>.xlsx</code> (siap untuk menu <strong>Cetak Kartu Peserta</strong>) otomatis terunduh.
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="small text-secondary" id="uploadCacheBadge" style="display: none;">
                        <i class="bi bi-check2-circle text-success me-1" aria-hidden="true"></i>
                        Berkas sudah siap di ruang tunggu sementara — ubah opsi kapan saja tanpa perlu mengunggah ulang.
                    </div>
                    <div class="ms-auto d-flex gap-2">
                        <button type="button" class="btn btn-accent tm-btn" id="btnPreview">
                            <i class="bi bi-search" aria-hidden="true"></i> Analisis &amp; Pratinjau (Dry-Run)
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- ══════════ PROGRESS CARD ══════════ -->
    <div class="tmf-card" id="tmfProgressCard" style="display: none;">
        <div class="tmf-card-body">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div class="fw-bold" id="tmfProgressTitle">Memproses berkas TMF...</div>
                <span class="mono small text-secondary tm-num" id="tmfProgressPct">0%</span>
            </div>
            <div class="progress tmf-progress mb-2">
                <div class="progress-bar progress-bar-striped progress-bar-animated" id="tmfProgressBar" role="progressbar" style="width: 5%"></div>
            </div>
            <div class="small text-secondary tm-num" id="tmfProgressSub">Menyiapkan unggahan potongan berkas...</div>
        </div>
    </div>

    <!-- ══════════ ERROR ALERT ══════════ -->
    <div class="alert alert-danger d-none tmf-error-alert" id="tmfErrorBox" role="alert">
        <div class="d-flex align-items-start gap-2">
            <i class="bi bi-exclamation-octagon-fill fs-5" aria-hidden="true"></i>
            <div>
                <div class="fw-bold">Proses Migrasi TMF Terhenti</div>
                <div id="tmfErrorText" class="small mt-1"></div>
            </div>
        </div>
    </div>

    <!-- ══════════ STEP 2: DRY-RUN PREVIEW RESULT ══════════ -->
    <div class="tmf-card" id="tmfPreviewCard" style="display: none;">
        <div class="tmf-card-head">
            <div class="tmf-card-head-left">
                <div class="tmf-icon"><i class="bi bi-clipboard2-pulse" aria-hidden="true"></i></div>
                <div>
                    <h6 class="mb-0 fw-bold tm-num">2. Hasil Pratinjau Simulasi (Dry-Run)</h6>
                    <small class="text-secondary">Belum ada data yang ditulis ke database. Periksa ringkasan pemetaan di bawah ini.</small>
                </div>
            </div>
            <span class="chip ok mono" id="pvFormatBadge">FORMAT: -</span>
        </div>
        <div class="tmf-card-body">
            <div class="tmf-stat-grid mb-4">
                <div class="tmf-stat-box">
                    <div class="num-big" id="pvModSub">0 / 0</div>
                    <div class="lbl-sm">Modul / Subjek Terbaca</div>
                </div>
                <div class="tmf-stat-box">
                    <div class="num-big text-success" id="pvQReady">0</div>
                    <div class="lbl-sm">Soal Baru Siap Impor</div>
                </div>
                <div class="tmf-stat-box">
                    <div class="num-big" id="pvQDupSkip">0 / 0</div>
                    <div class="lbl-sm">Soal Duplikat / Dilewati</div>
                </div>
                <div class="tmf-stat-box">
                    <div class="num-big text-success" id="pvStuReady">0</div>
                    <div class="lbl-sm tm-num" id="pvStuSubLabel">Siswa Baru (<span id="pvGrpCount">0</span> Grup)</div>
                </div>
            </div>

            <div class="tmf-breakdown-bar tm-num" id="pvUserBreakdownBar" style="display: none;"></div>

            <div class="mb-4" id="pvQuestionTypeSection">
                <div class="tmf-section-kicker">
                    Distribusi Tipe Soal CBT-MF
                </div>
                <div class="tmf-type-pills" id="pvTypePills"></div>
            </div>

            <div class="alert alert-warning d-none mb-3" id="pvNeedPwAlert" style="border-radius: var(--tm-ctl-r);">
                <i class="bi bi-key-fill me-1" aria-hidden="true"></i>
                <span id="pvNeedPwText" class="tm-num"></span>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-lg-6" id="pvModuleTableWrap" style="display: none;">
                    <div class="tmf-section-kicker">
                        Pratinjau Modul Tujuan
                    </div>
                    <div class="table-responsive tmf-table-wrap">
                        <table class="table table-sm tmf-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Nama Modul</th>
                                    <th class="text-center">Subjek</th>
                                    <th class="text-end">Soal Baru</th>
                                </tr>
                            </thead>
                            <tbody id="pvModuleTbody"></tbody>
                        </table>
                    </div>
                </div>

                <div class="col-lg-6" id="pvGroupTableWrap" style="display: none;">
                    <div class="tmf-section-kicker">
                        Pratinjau Grup (Kelas Siswa / Guru)
                    </div>
                    <div class="table-responsive tmf-table-wrap">
                        <table class="table table-sm tmf-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Nama Grup</th>
                                    <th class="text-center">Status</th>
                                    <th class="text-end">Anggota Baru</th>
                                </tr>
                            </thead>
                            <tbody id="pvGroupTbody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div id="pvWarningsWrap" class="mb-3" style="display: none;">
                <div class="small fw-bold text-warning mb-1 tm-num">
                    <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i> Catatan Penyesuaian Otomatis (<span id="pvWarnCount">0</span>)
                </div>
                <div class="tmf-log-list" id="pvWarningsList"></div>
            </div>

            <div id="pvSkippedWrap" class="mb-4" style="display: none;">
                <div class="small fw-bold text-danger mb-1 tm-num">
                    <i class="bi bi-x-circle me-1" aria-hidden="true"></i> Contoh Butir Soal yang Dilewati (<span id="pvSkipCount">0</span>)
                </div>
                <div class="tmf-log-list" id="pvSkippedList"></div>
            </div>

            <div class="tmf-commit-bar">
                <div class="small text-secondary">
                    Seluruh penyimpanan dijalankan secara idempoten melalui worker latar belakang.
                </div>
                <button type="button" class="btn btn-accent tm-btn" id="btnCommitMigration">
                    <i class="bi bi-check2-all" aria-hidden="true"></i> Konfirmasi &amp; Jalankan Migrasi Sekarang
                </button>
            </div>
        </div>
    </div>

    <!-- ══════════ STEP 3: COMMIT SUCCESS RESULT ══════════ -->
    <div class="tmf-card" id="tmfSuccessCard" style="display: none;">
        <div class="tmf-card-head">
            <div class="tmf-card-head-left">
                <div class="tmf-icon ok"><i class="bi bi-check-lg" aria-hidden="true"></i></div>
                <div>
                    <h6 class="mb-0 fw-bold">Migrasi Data TMF Selesai</h6>
                    <small class="text-secondary">Data telah diverifikasi dan tersimpan ke basis data CBT-MF.</small>
                </div>
            </div>
        </div>
        <div class="tmf-card-body">
            <div class="tmf-stat-grid mb-4">
                <div class="tmf-stat-box">
                    <div class="num-big text-success" id="resQInserted">0</div>
                    <div class="lbl-sm">Butir Soal Ditambahkan</div>
                </div>
                <div class="tmf-stat-box">
                    <div class="num-big" id="resModSubCreated">0 / 0</div>
                    <div class="lbl-sm">Modul / Subjek Baru Dibuat</div>
                </div>
                <div class="tmf-stat-box">
                    <div class="num-big" id="resQDup">0</div>
                    <div class="lbl-sm">Soal Duplikat Dilewati</div>
                </div>
                <div class="tmf-stat-box">
                    <div class="num-big text-success" id="resStuInserted">0</div>
                    <div class="lbl-sm tm-num" id="resUserSubLabel">Siswa Baru (<span id="resGrpCreated">0</span> Grup Baru)</div>
                </div>
            </div>

            <div class="alert d-none tmf-cred-banner" id="tmfCredentialBanner">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <div class="fw-bold tm-num">
                            <i class="bi bi-file-earmark-spreadsheet-fill text-success me-1" aria-hidden="true"></i>
                            Daftar Sandi &amp; Kartu Peserta Siap Diunduh (<span id="resCredCount">0</span> Akun)
                        </div>
                        <div class="small text-secondary mt-1 tm-num">
                            Sandi teks biasa tidak disimpan di database. Simpan berkas <code>.xlsx</code> ini sekarang (tersedia 15 menit) dan unggah langsung di halaman <strong>Cetak Kartu Peserta</strong>.
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="#" class="btn btn-accent btn-sm tm-btn-sm" id="btnDownloadTmfCred">
                            <i class="bi bi-download" aria-hidden="true"></i> Unduh Sandi (.xlsx)
                        </a>
                        <a href="<?= base_url('/admin/users/print-cards') ?>" class="btn btn-ghost btn-sm tm-btn-sm">
                            <i class="bi bi-printer" aria-hidden="true"></i> Cetak Kartu Peserta
                        </a>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <a href="<?= base_url('/admin/questions') ?>" class="btn btn-ghost btn-sm tm-btn-sm">
                    <i class="bi bi-journal-text" aria-hidden="true"></i> Buka Bank Soal
                </a>
                <a href="<?= base_url('/admin/groups') ?>" class="btn btn-ghost btn-sm tm-btn-sm">
                    <i class="bi bi-collection" aria-hidden="true"></i> Lihat Grup / Kelas
                </a>
                <a href="<?= base_url('/admin/users') ?>" class="btn btn-ghost btn-sm tm-btn-sm">
                    <i class="bi bi-people" aria-hidden="true"></i> Lihat Pengguna
                </a>
            </div>
        </div>
    </div>

</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
    const CHUNK_SIZE = 1536 * 1024; // 1.5 MiB per multipart chunk
    const csrfName = '<?= esc(csrf_token(), 'js') ?>';
    let csrfHash = '<?= esc(csrf_hash(), 'js') ?>';

    const uploadUrl  = '<?= base_url('/admin/settings/tmf-migration/upload-chunk') ?>';
    const enqueueUrl = '<?= base_url('/admin/settings/tmf-migration/enqueue') ?>';
    const statusBase = '<?= base_url('/admin/imports/status') ?>';
    const credDlBase = '<?= base_url('/admin/users/credential-export') ?>';

    const elFile            = document.getElementById('tmfFileInput');
    const elDropzone        = document.getElementById('tmfDropzone');
    const elTargetMod       = document.getElementById('targetModuleSelect');
    const elMcmaMode        = document.getElementById('mcmaModeSelect');
    const elChkQuestions    = document.getElementById('chkImportQuestions');
    const elChkStudents     = document.getElementById('chkImportStudents');
    const elChkTeachers     = document.getElementById('chkImportTeachers');
    const elUserOptPanel    = document.getElementById('userOptionsPanel');
    const elStudentGrpCol   = document.getElementById('studentGroupCol');
    const elTargetGroup     = document.getElementById('targetGroupSelect');
    const elNewGroupWrap    = document.getElementById('newGroupInputWrap');
    const elNewGroupName    = document.getElementById('newGroupNameInput');
    const elPwSource        = document.getElementById('passwordSourceSelect');
    const elRandomPwBox     = document.getElementById('randomPwOptionsBox');
    const elPwPattern       = document.getElementById('pwPatternSelect');
    const elPwLength        = document.getElementById('pwLengthInput');
    const elPwPrefix        = document.getElementById('pwPrefixInput');
    const elPwSample        = document.getElementById('pwSampleText');
    const elBtnPwSample     = document.getElementById('btnRefreshPwSample');
    const elFallbackWrap    = document.getElementById('fallbackPwWrap');
    const elFallbackPw      = document.getElementById('fallbackPassword');
    const elPwSourceHint    = document.getElementById('passwordSourceHint');
    const elCacheBadge      = document.getElementById('uploadCacheBadge');
    const elBtnPreview      = document.getElementById('btnPreview');
    const elBtnCommit       = document.getElementById('btnCommitMigration');

    const elProgCard        = document.getElementById('tmfProgressCard');
    const elProgTitle       = document.getElementById('tmfProgressTitle');
    const elProgPct         = document.getElementById('tmfProgressPct');
    const elProgBar         = document.getElementById('tmfProgressBar');
    const elProgSub         = document.getElementById('tmfProgressSub');

    const elErrorBox        = document.getElementById('tmfErrorBox');
    const elErrorText       = document.getElementById('tmfErrorText');
    const elPreviewCard     = document.getElementById('tmfPreviewCard');
    const elSuccessCard     = document.getElementById('tmfSuccessCard');

    let stagedUploadId = '';
    let stagedExt      = '';
    let stagedFileSig  = '';
    let isBusy         = false;
    let lastPreview    = null;

    function escHtml(str) {
        const d = document.createElement('div');
        d.textContent = str == null ? '' : String(str);
        return d.innerHTML;
    }

    function fileSignature(file) {
        return file ? (file.name + ':' + file.size + ':' + file.lastModified) : '';
    }

    function randomHex16() {
        const arr = new Uint8Array(16);
        (window.crypto || window.msCrypto).getRandomValues(arr);
        return Array.from(arr, b => b.toString(16).padStart(2, '0')).join('');
    }

    function syncCsrf(data, res) {
        if (data && typeof data.csrf_hash === 'string' && data.csrf_hash.length > 0) {
            csrfHash = data.csrf_hash;
        } else if (res && res.headers) {
            const hdr = res.headers.get('X-CSRF-TOKEN');
            if (hdr) csrfHash = hdr;
        }
    }

    function setBusy(busy) {
        isBusy = busy;
        elBtnPreview.disabled = busy;
        elBtnCommit.disabled  = busy;
        elFile.disabled       = busy;
    }

    function showError(msg) {
        elErrorText.textContent = msg || 'Terjadi kesalahan yang tidak diketahui.';
        elErrorBox.classList.remove('d-none');
        elProgCard.style.display = 'none';
    }

    function clearError() {
        elErrorBox.classList.add('d-none');
        elErrorText.textContent = '';
    }

    function setProgress(title, sub, pct) {
        elProgCard.style.display = 'block';
        elProgTitle.textContent  = title;
        elProgSub.textContent    = sub;
        const clamped            = Math.max(4, Math.min(100, Math.round(pct)));
        elProgBar.style.width    = clamped + '%';
        elProgPct.textContent    = Math.round(pct) + '%';
    }

    function refreshUserOptionsVisibility() {
        const anyUser = elChkStudents.checked || elChkTeachers.checked;
        elUserOptPanel.style.display  = anyUser ? 'block' : 'none';
        elStudentGrpCol.style.display = elChkStudents.checked ? 'block' : 'none';
    }

    elChkStudents.addEventListener('change', refreshUserOptionsVisibility);
    elChkTeachers.addEventListener('change', refreshUserOptionsVisibility);

    elTargetGroup.addEventListener('change', function () {
        elNewGroupWrap.style.display = elTargetGroup.value === 'new' ? 'block' : 'none';
        if (elTargetGroup.value === 'new') {
            elNewGroupName.focus();
        }
    });

    function buildSamplePassword() {
        const letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        const digits  = '23456789';
        const alnum   = letters + digits;
        const pin     = '0123456789';
        const len     = Math.max(6, Math.min(12, parseInt(elPwLength.value || '6', 10) || 6));
        const prefix  = (elPwPrefix.value || '').replace(/[^A-Za-z0-9_-]/g, '').slice(0, 12);
        const pick    = (alpha, n) => {
            let s = '';
            const buf = new Uint32Array(n);
            (window.crypto || window.msCrypto).getRandomValues(buf);
            for (let i = 0; i < n; i++) s += alpha[buf[i] % alpha.length];
            return s;
        };
        let body = '';
        if (elPwPattern.value === 'numeric_pin') {
            body = pick(pin, len);
        } else if (elPwPattern.value === 'alnum_easy') {
            body = pick(alnum, len);
        } else {
            const lc = Math.ceil(len / 2);
            body = pick(letters, lc) + pick(digits, len - lc);
        }
        elPwSample.textContent = prefix + body;
    }

    function refreshPasswordModeUi() {
        const mode = elPwSource.value;
        if (mode === 'random_controlled') {
            elRandomPwBox.style.display  = 'block';
            elFallbackWrap.style.display = 'none';
            elPwSourceHint.innerHTML     = 'Setiap akun mendapat sandi acak unik yang langsung di-hash satu arah, lalu berkas <code>.xlsx</code> (siap untuk menu <strong>Cetak Kartu Peserta</strong>) otomatis terunduh.';
            buildSamplePassword();
        } else {
            elRandomPwBox.style.display  = 'none';
            elFallbackWrap.style.display = 'block';
            elFallbackPw.placeholder     = mode === 'fallback_only'
                ? 'Wajib minimal 6 karakter untuk seluruh akun tanpa bcrypt'
                : 'Kata Sandi Cadangan (opsional bila ada ssn/bcrypt)';
            elPwSourceHint.innerHTML     = mode === 'tmf_ssn'
                ? 'Sandi kartu asli TMF dienkripsi satu arah ke <em>Bcrypt/Argon2id</em> sehingga kartu peserta lama langsung bisa dipakai login.'
                : 'Semua akun baru yang belum memiliki hash bcrypt akan memakai kata sandi seragam ini.';
        }
    }

    function triggerAutoDownload(url) {
        let dlFrame = document.getElementById('tmfAutoDlFrame');
        if (!dlFrame) {
            dlFrame = document.createElement('iframe');
            dlFrame.id = 'tmfAutoDlFrame';
            dlFrame.style.display = 'none';
            document.body.appendChild(dlFrame);
        }
        dlFrame.src = url;
    }

    elPwSource.addEventListener('change', refreshPasswordModeUi);
    elPwPattern.addEventListener('change', buildSamplePassword);
    elPwLength.addEventListener('input', buildSamplePassword);
    elPwPrefix.addEventListener('input', buildSamplePassword);
    elBtnPwSample.addEventListener('click', buildSamplePassword);
    refreshPasswordModeUi();

    elFile.addEventListener('change', function () {
        const f = elFile.files && elFile.files[0];
        stagedUploadId = '';
        stagedExt      = '';
        stagedFileSig  = '';
        lastPreview    = null;
        elCacheBadge.style.display  = 'none';
        elPreviewCard.style.display = 'none';
        elSuccessCard.style.display = 'none';
        clearError();
        if (f) {
            elDropzone.classList.add('has-file');
            // Convenience: if filename hints at user export, auto-enable student checkbox
            if (/user/i.test(f.name) && !elChkStudents.checked) {
                elChkStudents.checked = true;
                refreshUserOptionsVisibility();
            }
        } else {
            elDropzone.classList.remove('has-file');
        }
    });

    async function ensureStagedUpload() {
        const file = elFile.files && elFile.files[0];
        if (!file) {
            throw new Error('Pilih berkas .xml, .json, atau .sql dari TMF/TCExam terlebih dahulu.');
        }

        const sig = fileSignature(file);
        if (stagedUploadId && stagedFileSig === sig && stagedExt) {
            return { uploadId: stagedUploadId, extension: stagedExt };
        }

        const parts = file.name.split('.');
        const ext   = parts.length > 1 ? parts.pop().toLowerCase() : '';
        if (!['xml', 'json', 'sql'].includes(ext)) {
            throw new Error('Ekstensi berkas harus .xml, .json, atau .sql.');
        }

        const totalChunks = Math.max(1, Math.ceil(file.size / CHUNK_SIZE));
        let uploadId = '';

        for (let idx = 0; idx < totalChunks; idx++) {
            const start = idx * CHUNK_SIZE;
            const end   = Math.min(file.size, start + CHUNK_SIZE);
            const slice = file.slice(start, end);

            const pct = Math.round(((idx) / totalChunks) * 45);
            setProgress(
                'Mengunggah berkas TMF ke server...',
                'Potongan ' + (idx + 1) + ' dari ' + totalChunks + ' (' + (file.size / (1024 * 1024)).toFixed(2) + ' MB)',
                pct
            );

            const fd = new FormData();
            fd.append(csrfName, csrfHash);
            fd.append('chunk', slice, file.name + '.part' + idx);
            fd.append('chunk_index', String(idx));
            fd.append('total_chunks', String(totalChunks));
            fd.append('total_size', String(file.size));
            fd.append('extension', ext);
            if (uploadId) {
                fd.append('upload_id', uploadId);
            }

            const res = await fetch(uploadUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            });

            let data = null;
            try { data = await res.json(); } catch (_) {}
            syncCsrf(data, res);

            if (!res.ok || !data || data.status !== 'ok') {
                throw new Error((data && data.message) ? data.message : ('Gagal mengunggah potongan berkas (HTTP ' + res.status + ').'));
            }

            uploadId = data.upload_id;
        }

        stagedUploadId = uploadId;
        stagedExt      = ext;
        stagedFileSig  = sig;
        elCacheBadge.style.display = 'block';

        return { uploadId: stagedUploadId, extension: stagedExt };
    }

    async function enqueueAndPoll(dryRun) {
        clearError();
        if (!elChkQuestions.checked && !elChkStudents.checked && !elChkTeachers.checked) {
            showError('Aktifkan minimal salah satu cakupan migrasi (Bank Soal, Akun Siswa, atau Akun Guru).');
            return;
        }

        if (elChkStudents.checked && elTargetGroup.value === 'new' && (elNewGroupName.value || '').trim() === '') {
            showError('Ketik nama Grup Kelas baru terlebih dahulu.');
            elNewGroupName.focus();
            return;
        }

        if (!dryRun && lastPreview && (elChkStudents.checked || elChkTeachers.checked) && Number(lastPreview.students_need_pw || 0) > 0) {
            if ((elFallbackPw.value || '').length < 6) {
                showError('Terdapat ' + lastPreview.students_need_pw + ' akun tanpa sandi kartu TMF maupun bcrypt. Isi Kata Sandi Default minimal 6 karakter terlebih dahulu.');
                elFallbackPw.focus();
                return;
            }
        }

        setBusy(true);
        if (dryRun) {
            elPreviewCard.style.display = 'none';
            elSuccessCard.style.display = 'none';
        }

        try {
            const staged = await ensureStagedUpload();

            setProgress(
                dryRun ? 'Menjadwalkan simulasi Dry-Run...' : 'Menjadwalkan migrasi ke antrean worker...',
                'Menghubungi antrean impor latar belakang...',
                50
            );

            const fd = new FormData();
            fd.append(csrfName, csrfHash);
            fd.append('upload_id', staged.uploadId);
            fd.append('extension', staged.extension);
            fd.append('dry_run', dryRun ? '1' : '0');
            fd.append('target_module_id', elTargetMod.value);
            fd.append('target_group_id', elTargetGroup.value);
            fd.append('new_group_name', (elNewGroupName.value || '').trim());
            fd.append('mcma_mode', elMcmaMode.value);
            fd.append('import_questions', elChkQuestions.checked ? '1' : '0');
            fd.append('import_students', elChkStudents.checked ? '1' : '0');
            fd.append('import_teachers', elChkTeachers.checked ? '1' : '0');
            fd.append('password_source', elPwSource.value);
            fd.append('pw_pattern', elPwPattern.value);
            fd.append('pw_length', String(Math.max(6, Math.min(12, parseInt(elPwLength.value || '6', 10) || 6))));
            fd.append('pw_prefix', (elPwPrefix.value || '').replace(/[^A-Za-z0-9_-]/g, '').slice(0, 12));
            fd.append('fallback_password', elFallbackPw.value || '');
            fd.append('request_id', 'tmf_' + (dryRun ? 'dry_' : 'commit_') + randomHex16());

            const res = await fetch(enqueueUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            });

            let job = null;
            try { job = await res.json(); } catch (_) {}
            syncCsrf(job, res);

            if (!res.ok || !job || !job.job_id) {
                throw new Error((job && job.message) ? job.message : ('Gagal menjadwalkan job migrasi (HTTP ' + res.status + ').'));
            }

            if (!dryRun) {
                stagedUploadId = '';
                elCacheBadge.style.display = 'none';
            }

            const finalJob = await pollJobUntilDone(job.job_id, dryRun);
            elProgCard.style.display = 'none';

            if (dryRun) {
                renderPreview(finalJob.result || {});
            } else {
                elPreviewCard.style.display = 'none';
                renderCommitSuccess(finalJob.result || {});
            }
        } catch (err) {
            showError(err && err.message ? err.message : String(err));
        } finally {
            setBusy(false);
        }
    }

    const TMF_ACTIVE_JOB_KEY = 'cbt_active_tmf_job';

    async function pollJobUntilDone(jobId, dryRun) {
        try {
            localStorage.setItem(TMF_ACTIVE_JOB_KEY, JSON.stringify({
                jobId: jobId,
                dryRun: !!dryRun,
                ts: Date.now()
            }));
        } catch (_) {}
        const startedAt = Date.now();
        while (true) {
            await new Promise(r => setTimeout(r, 1100));

            const res = await fetch(statusBase + '/' + encodeURIComponent(jobId), {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            });

            let st = null;
            try { st = await res.json(); } catch (_) {}

            if (!res.ok || !st) {
                try { localStorage.removeItem(TMF_ACTIVE_JOB_KEY); } catch (_) {}
                throw new Error((st && st.message) ? st.message : 'Gagal memeriksa status antrean migrasi.');
            }

            if (st.status === 'failed') {
                try { localStorage.removeItem(TMF_ACTIVE_JOB_KEY); } catch (_) {}
                throw new Error(st.message || 'Pemrosesan berkas TMF gagal.');
            }

            if (st.status === 'completed' && st.result) {
                try { localStorage.removeItem(TMF_ACTIVE_JOB_KEY); } catch (_) {}
                setProgress('Selesai!', 'Menampilkan laporan...', 100);
                return st;
            }

            const prog  = st.progress || {};
            const phase = prog.phase || st.status;
            const done  = Number(prog.processed || 0);
            const total = Number(prog.total || 0);
            let pct     = 62;
            let detail  = st.message || 'Sedang diproses oleh import-worker...';

            if (phase === 'parsing') {
                pct    = 65;
                detail = 'Membaca struktur berkas TMF, mendekode HTML, dan memvalidasi data...';
            } else if (phase === 'saving' && total > 0) {
                pct    = 65 + Math.round((done / total) * 33);
                detail = 'Menyimpan & mengenkripsi akun/soal: ' + done + ' / ' + total + ' item selesai...';
            } else if (st.status === 'queued' && st.worker_alive === false) {
                detail = st.message;
            } else if ((Date.now() - startedAt) > 4000 && st.status === 'queued') {
                detail = 'Menunggu giliran pada antrean worker latar belakang...';
            }

            setProgress(
                dryRun ? 'Menganalisis berkas TMF (Dry-Run)...' : 'Menjalankan Migrasi Data TMF...',
                detail,
                pct
            );
        }
    }

    function renderPreview(r) {
        lastPreview = r;
        const stuReady = Number(r.students_ready || 0);
        const tchReady = Number(r.teachers_ready || 0);
        const grpCount = Number(r.groups_found || 0);

        document.getElementById('pvFormatBadge').textContent = 'FORMAT: ' + String(r.format || '-').toUpperCase();
        document.getElementById('pvModSub').textContent      = (r.modules_found || 0) + ' / ' + (r.subjects_found || 0);
        document.getElementById('pvQReady').textContent      = String(r.questions_ready || 0);
        document.getElementById('pvQDupSkip').textContent    = (r.questions_duplicate || 0) + ' / ' + (r.questions_skipped || 0);
        document.getElementById('pvStuReady').textContent    = tchReady > 0 ? (stuReady + ' + ' + tchReady) : String(stuReady);
        document.getElementById('pvStuSubLabel').innerHTML   = tchReady > 0
            ? ('Siswa + Guru Baru (<span>' + grpCount + '</span> Grup)')
            : ('Siswa Baru (<span>' + grpCount + '</span> Grup)');

        // User breakdown explanation bar (explains 510 -> 477 Siswa + 29 Guru + 4 Sistem/Admin!)
        const userBar = document.getElementById('pvUserBreakdownBar');
        const rawUsers = Number(r.users_total_raw || 0);
        if (rawUsers > 0) {
            const parts = [
                '<strong>' + rawUsers + '</strong> total user di berkas TMF:',
                '<strong>' + Number(r.students_ready || 0) + '</strong> Siswa siap impor' + (Number(r.students_duplicate || 0) > 0 ? ' (' + r.students_duplicate + ' sudah ada)' : ''),
                '<strong>' + Number(r.teachers_in_file || 0) + '</strong> Guru/Level 5–9' + (elChkTeachers.checked ? ' (' + tchReady + ' siap impor)' : ' (tidak dicentang)'),
                '<strong>' + Number(r.users_skipped_system || 0) + '</strong> Admin/Sistem dilewati (<code>level &ge; 10</code> / <code>livescore</code>)'
            ];
            if (r.password_source === 'random_controlled' || elPwSource.value === 'random_controlled') {
                parts.push('<strong>Sandi Acak Terkontrol</strong> aktif (<code>.xlsx</code> otomatis terunduh saat selesai)');
            } else if (Number(r.users_with_card_pw || 0) > 0) {
                parts.push('<strong>' + r.users_with_card_pw + '</strong> sandi Kartu Peserta TMF siap di-hash ke Bcrypt');
            }
            userBar.innerHTML = '<i class="bi bi-info-circle text-success me-1"></i> ' + parts.join(' &middot; ');
            userBar.style.display = 'block';
        } else {
            userBar.style.display = 'none';
        }

        // Type breakdown pills
        const pillsEl = document.getElementById('pvTypePills');
        pillsEl.innerHTML = '';
        (r.type_breakdown || []).forEach(function (tb) {
            const span = document.createElement('span');
            span.className = 'tmf-type-pill';
            span.innerHTML = '<span>' + escHtml(tb.label) + ':</span> <b>' + Number(tb.count || 0) + '</b>';
            pillsEl.appendChild(span);
        });

        // Password warning only when accounts lack BOTH bcrypt AND TMF card password
        const needPw = Number(r.students_need_pw || 0);
        const needPwAlert = document.getElementById('pvNeedPwAlert');
        if ((elChkStudents.checked || elChkTeachers.checked) && needPw > 0) {
            document.getElementById('pvNeedPwText').textContent =
                'Ditemukan ' + needPw + ' akun tanpa hash sandi maupun sandi kartu TMF (atau Anda memilih seragamkan sandi). Isi "Kata Sandi Default" minimal 6 karakter sebelum menekan Konfirmasi.';
            needPwAlert.classList.remove('d-none');
        } else {
            needPwAlert.classList.add('d-none');
        }

        // Module preview table
        const modWrap  = document.getElementById('pvModuleTableWrap');
        const modTbody = document.getElementById('pvModuleTbody');
        modTbody.innerHTML = '';
        const mods = r.module_preview || [];
        if (mods.length > 0) {
            mods.forEach(function (m) {
                const tr = document.createElement('tr');
                tr.innerHTML =
                    '<td class="fw-semibold">' + escHtml(m.name) + '</td>' +
                    '<td class="text-center mono tm-num">' + Number(m.subjects_count || 0) + '</td>' +
                    '<td class="text-end mono tm-num fw-bold text-success">+' + Number(m.questions_new || 0) + '</td>';
                modTbody.appendChild(tr);
            });
            modWrap.style.display = 'block';
        } else {
            modWrap.style.display = 'none';
        }

        // Group preview table (shared `groups` state!)
        const grpWrap  = document.getElementById('pvGroupTableWrap');
        const grpTbody = document.getElementById('pvGroupTbody');
        grpTbody.innerHTML = '';
        const grps = r.group_preview || [];
        if (grps.length > 0) {
            grps.forEach(function (g) {
                const badge = g.is_new
                    ? '<span class="chip ok" style="font-size:0.68rem;padding:0.15rem 0.5rem;">Buat Baru</span>'
                    : '<span class="chip ghost" style="font-size:0.68rem;padding:0.15rem 0.5rem;">Sudah Ada</span>';
                const tr = document.createElement('tr');
                tr.innerHTML =
                    '<td class="fw-semibold">' + escHtml(g.name) + '</td>' +
                    '<td class="text-center">' + badge + '</td>' +
                    '<td class="text-end mono tm-num fw-bold text-success">+' + Number(g.students_count || 0) + '</td>';
                grpTbody.appendChild(tr);
            });
            grpWrap.style.display = 'block';
        } else {
            grpWrap.style.display = 'none';
        }

        // Warnings
        const warns = r.warnings || [];
        const warnWrap = document.getElementById('pvWarningsWrap');
        const warnList = document.getElementById('pvWarningsList');
        if (warns.length > 0) {
            document.getElementById('pvWarnCount').textContent = String(warns.length);
            warnList.innerHTML = warns.map(w => '<div class="mb-1">&bull; ' + escHtml(w) + '</div>').join('');
            warnWrap.style.display = 'block';
        } else {
            warnWrap.style.display = 'none';
        }

        // Skipped samples
        const skipped = r.skipped_samples || [];
        const skipWrap = document.getElementById('pvSkippedWrap');
        const skipList = document.getElementById('pvSkippedList');
        if (skipped.length > 0) {
            document.getElementById('pvSkipCount').textContent = String(r.questions_skipped || skipped.length);
            skipList.innerHTML = skipped.map(s =>
                '<div class="mb-1"><strong>' + escHtml(s.lokasi) + ':</strong> ' + escHtml(s.alasan) + '</div>'
            ).join('');
            skipWrap.style.display = 'block';
        } else {
            skipWrap.style.display = 'none';
        }

        const nothingToCommit = Number(r.questions_ready || 0) === 0 && stuReady === 0 && tchReady === 0;
        elBtnCommit.disabled = nothingToCommit;

        elPreviewCard.style.display = 'block';
        elPreviewCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function renderCommitSuccess(r) {
        const stuIns = Number(r.students_inserted || 0);
        const tchIns = Number(r.teachers_inserted || 0);
        const grpIns = Number(r.groups_created || 0);

        document.getElementById('resQInserted').textContent     = String(r.questions_inserted || 0);
        document.getElementById('resModSubCreated').textContent = (r.modules_created || 0) + ' / ' + (r.subjects_created || 0);
        document.getElementById('resQDup').textContent          = String(r.questions_duplicate || 0);
        document.getElementById('resStuInserted').textContent   = tchIns > 0 ? (stuIns + ' + ' + tchIns) : String(stuIns);
        document.getElementById('resUserSubLabel').innerHTML    = tchIns > 0
            ? ('Siswa + Guru Baru (<span>' + grpIns + '</span> Grup Baru)')
            : ('Siswa Baru (<span>' + grpIns + '</span> Grup Baru)');

        const credBanner = document.getElementById('tmfCredentialBanner');
        const credToken  = r.credential_export_token || '';
        const credCount  = Number(r.credential_export_count || 0);
        if (credToken && credCount > 0) {
            const dlUrl = credDlBase + '/' + encodeURIComponent(credToken);
            document.getElementById('resCredCount').textContent = String(credCount);
            document.getElementById('btnDownloadTmfCred').href  = dlUrl;
            credBanner.classList.remove('d-none');
            triggerAutoDownload(dlUrl);
        } else {
            credBanner.classList.add('d-none');
        }

        elSuccessCard.style.display = 'block';
        elSuccessCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

        if (typeof Swal !== 'undefined') {
            Swal.fire({
                icon: 'success',
                title: 'Migrasi TMF Berhasil!',
                text: (r.questions_inserted || 0) + ' soal, ' + stuIns + ' siswa' + (tchIns > 0 ? ', ' + tchIns + ' guru' : '') + ', dan ' + grpIns + ' grup kelas baru telah disimpan.',
                timer: 3400,
                showConfirmButton: false
            });
        }
    }

    elBtnPreview.addEventListener('click', function () {
        if (!isBusy) enqueueAndPoll(true);
    });

    elBtnCommit.addEventListener('click', async function () {
        if (isBusy) return;
        if (typeof Swal !== 'undefined') {
            const ans = await Swal.fire({
                icon: 'question',
                title: 'Jalankan Migrasi Sekarang?',
                html: 'Soal, grup kelas, dan akun baru pada pratinjau akan disimpan ke database CBT-MF.<br><small class="text-secondary">Data yang sudah ada tidak akan ditimpa.</small>',
                showCancelButton: true,
                confirmButtonText: 'Ya, Migrasikan',
                cancelButtonText: 'Batal'
            });
            if (!ans.isConfirmed) return;
        }
        enqueueAndPoll(false);
    });

    // Pulihkan polling jika halaman di-refresh ketika migrasi/pratinjau TMF masih berjalan
    try {
        const savedTmf = JSON.parse(localStorage.getItem(TMF_ACTIVE_JOB_KEY) || 'null');
        if (savedTmf && savedTmf.jobId && (Date.now() - Number(savedTmf.ts || 0)) < 3600000) {
            setBusy(true);
            setProgress(
                savedTmf.dryRun ? 'Melanjutkan Pratinjau TMF...' : 'Melanjutkan Migrasi Data TMF...',
                'Memulihkan status pekerjaan dari antrean worker...',
                65
            );
            pollJobUntilDone(savedTmf.jobId, !!savedTmf.dryRun)
                .then(function (finalJob) {
                    elProgCard.style.display = 'none';
                    if (savedTmf.dryRun) renderPreview(finalJob.result || {});
                    else renderCommitSuccess(finalJob.result || {});
                })
                .catch(function (err) {
                    showError(err && err.message ? err.message : String(err));
                })
                .finally(function () {
                    setBusy(false);
                });
        }
    } catch (_) {}
})();
</script>
<?= $this->endSection() ?>
