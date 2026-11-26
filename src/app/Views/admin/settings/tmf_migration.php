<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Migrasi Data TMF / TCExam<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    .tmf-shell {
        max-width: 1080px;
        margin: 0 auto;
    }
    .tmf-topbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 1rem;
        margin-bottom: 1.4rem;
    }
    .tmf-kicker {
        font-family: var(--mono);
        font-size: 0.68rem;
        text-transform: uppercase;
        letter-spacing: 0.16em;
        color: var(--brand-color);
        font-weight: 600;
        margin-bottom: 0.2rem;
    }
    .tmf-strip {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 0.85rem;
        margin-bottom: 1.4rem;
    }
    .tmf-tile {
        background: var(--bg-surface);
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md);
        padding: 0.95rem 1.1rem;
        box-shadow: var(--card-shadow);
    }
    .tmf-tile-label {
        font-family: var(--mono);
        font-size: 0.65rem;
        letter-spacing: 0.12em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        margin-bottom: 0.3rem;
    }
    .tmf-tile-val {
        font-weight: 700;
        font-size: 0.92rem;
        color: var(--text-primary);
        display: flex;
        align-items: center;
        gap: 0.45rem;
    }
    .tmf-card {
        background: var(--bg-surface);
        border: 1px solid var(--border-color);
        border-radius: var(--radius-lg);
        box-shadow: var(--card-shadow);
        margin-bottom: 1.35rem;
        overflow: hidden;
    }
    .tmf-card-head {
        padding: 1.15rem 1.4rem;
        border-bottom: 1px solid var(--border-color);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        flex-wrap: wrap;
    }
    .tmf-card-head-left {
        display: flex;
        align-items: center;
        gap: 0.85rem;
    }
    .tmf-icon {
        width: 40px;
        height: 40px;
        border-radius: 12px;
        background: var(--brand-soft);
        color: var(--brand-color);
        display: grid;
        place-items: center;
        font-size: 1.15rem;
        flex-shrink: 0;
    }
    .tmf-card-body {
        padding: 1.4rem;
    }
    .tmf-dropzone {
        border: 1.5px dashed var(--border-strong);
        border-radius: 16px;
        padding: 1.35rem 1.25rem;
        background: var(--bg-soft);
        transition: border-color 0.2s var(--ease), background 0.2s var(--ease);
    }
    .tmf-dropzone.has-file {
        border-color: var(--brand-color);
        background: var(--brand-softer);
    }
    .tmf-stat-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 0.75rem;
    }
    .tmf-stat-box {
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        border-radius: 14px;
        padding: 0.9rem 1rem;
    }
    .tmf-stat-box .num-big {
        font-family: var(--mono);
        font-size: 1.35rem;
        font-weight: 700;
        color: var(--text-primary);
        line-height: 1.15;
    }
    .tmf-stat-box .lbl-sm {
        font-size: 0.76rem;
        color: var(--text-secondary);
        margin-top: 0.2rem;
    }
    .tmf-type-pills {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
    }
    .tmf-type-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
        padding: 0.4rem 0.75rem;
        border-radius: 999px;
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        font-size: 0.8rem;
        color: var(--text-primary);
    }
    .tmf-type-pill b {
        font-family: var(--mono);
        color: var(--brand-color);
    }
    .tmf-log-list {
        max-height: 220px;
        overflow-y: auto;
        font-size: 0.8rem;
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        padding: 0.75rem 1rem;
    }
    @media (max-width: 991.98px) {
        .tmf-strip { grid-template-columns: 1fr; }
        .tmf-stat-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 575.98px) {
        .tmf-stat-grid { grid-template-columns: 1fr; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="tmf-shell">

    <div class="tmf-topbar rise">
        <div>
            <div class="tmf-kicker">Pengaturan Sistem &middot; Migrasi TMF / TCExam</div>
            <h3 class="mb-1 fw-bold" style="letter-spacing: -0.02em;">Migrasi Bank Soal &amp; Siswa dari TMF</h3>
            <p class="mb-0 text-secondary" style="font-size: 0.88rem;">
                Impor arsip ekspor TMF/TCExam (<code>.xml</code>, <code>.json</code>) maupun dump database <code>.sql</code> secara aman (<em>read-only parser</em> tanpa eksekusi SQL).
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-danger-soft btn-sm" id="btnPurgeBankSoal" title="Hapus seluruh Modul, Subjek, dan Soal untuk mengulang impor dari nol">
                <i class="bi bi-trash3 me-1"></i> Kosongkan Bank Soal (<span id="lblLiveQCount"><?= number_format((int) ($questionsCount ?? 0), 0, ',', '.') ?></span>)
            </button>
            <a href="<?= base_url('/admin/questions') ?>" class="btn btn-ghost btn-sm">
                <i class="bi bi-journal-text me-1"></i> Bank Soal
            </a>
            <a href="<?= base_url('/admin/settings') ?>" class="btn btn-ghost btn-sm">
                <i class="bi bi-arrow-left me-1"></i> Pengaturan
            </a>
        </div>
    </div>

    <div class="tmf-strip rise" style="--d:40ms">
        <div class="tmf-tile">
            <div class="tmf-tile-label">Format Didukung</div>
            <div class="tmf-tile-val">
                <i class="bi bi-filetype-json text-success"></i>
                <span>XML &middot; JSON &middot; SQL TMF</span>
            </div>
        </div>
        <div class="tmf-tile">
            <div class="tmf-tile-label">Keamanan Parser</div>
            <div class="tmf-tile-val">
                <i class="bi bi-shield-check text-success"></i>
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
                <div class="tmf-icon"><i class="bi bi-box-arrow-in-down"></i></div>
                <div>
                    <h6 class="mb-0 fw-bold">1. Pilih Berkas TMF &amp; Aturan Pemetaan</h6>
                    <small class="text-secondary">Sistem akan menjalankan simulasi (<em>Dry-Run</em>) terlebih dahulu sebelum menyentuh database.</small>
                </div>
            </div>
        </div>
        <div class="tmf-card-body">
            <form id="tmfMigrationForm" onsubmit="return false;">
                <div class="tmf-dropzone mb-4" id="tmfDropzone">
                    <label for="tmfFileInput" class="form-label fw-bold mb-1">
                        <i class="bi bi-cloud-arrow-up me-1" style="color: var(--brand-color);"></i>
                        Berkas Ekspor TMF / TCExam (<code>.xml</code>, <code>.json</code>, atau <code>.sql</code>)
                    </label>
                    <input type="file" class="form-control mt-2" id="tmfFileInput" accept=".xml,.json,.sql,application/xml,text/xml,application/json,application/sql,text/plain" required>
                    <div class="form-text mt-2" id="tmfFileHint">
                        Batas ukuran: <strong>32 MB</strong> untuk <code>.json</code> / <code>.xml</code>, atau hingga <strong>128 MB</strong> untuk <code>.sql</code> dump database TMF. Soal duplikat akan dilewati otomatis (idempoten).
                    </div>
                </div>

                <div class="row g-3 mb-3">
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
                        <div class="form-text">Jika modul/subjek bernama sama sudah ada, soal baru akan digabungkan tanpa menduplikasi soal lama.</div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label" for="mcmaModeSelect">Perlakuan Soal Multiple (MCMA) Tanpa Tag <code>[[TMF_CHECKBOX]]</code></label>
                        <select class="form-select" id="mcmaModeSelect">
                            <option value="type2" selected>Pilihan Ganda Kompleks — Checkbox (Tipe 2)</option>
                            <option value="type5">Benar / Salah per Pernyataan — AKM (Tipe 5)</option>
                        </select>
                        <div class="form-text">Soal TMF ber-tag <code>[[TMF_CHECKBOX]]</code>, <code>[[MCMA_HEADER]]</code>, dan <code>tmfmatchsub</code> tetap dipetakan otomatis sesuai aslinya.</div>
                    </div>
                </div>

                <div class="p-3 rounded-3 mb-4" style="background: var(--bg-soft); border: 1px solid var(--border-color);">
                    <div class="row g-3 align-items-center">
                        <div class="col-md-6">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" id="chkImportQuestions" checked>
                                <label class="form-check-label fw-semibold" for="chkImportQuestions">Migrasi Bank Soal (Modul, Subjek, Soal &amp; Kunci)</label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="chkImportStudents">
                                <label class="form-check-label fw-semibold" for="chkImportStudents">Migrasi Akun Siswa &amp; Grup Kelas</label>
                            </div>
                            <div class="form-text mt-1">
                                Akun admin/operator TMF (<code>user_level &ge; 5</code>, <code>admin</code>, <code>anonymous</code>) dan riwayat sesi lama diabaikan demi keamanan.
                            </div>
                        </div>
                        <div class="col-md-6" id="fallbackPwWrap" style="display: none;">
                            <label class="form-label" for="fallbackPassword">Kata Sandi Default Siswa (Untuk Ekspor XML/JSON)</label>
                            <input type="password" class="form-control" id="fallbackPassword" placeholder="Minimal 6 karakter bila tanpa hash bcrypt" autocomplete="new-password">
                            <div class="form-text">
                                Pada berkas <code>.sql</code>, hash <em>bcrypt</em> siswa TMF dipertahankan otomatis sehingga siswa bisa login dengan sandi lamanya.
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="small text-secondary" id="uploadCacheBadge" style="display: none;">
                        <i class="bi bi-check2-circle text-success me-1"></i>
                        Berkas sudah siap di ruang tunggu sementara — ubah opsi kapan saja tanpa perlu mengunggah ulang.
                    </div>
                    <div class="ms-auto d-flex gap-2">
                        <button type="button" class="btn btn-accent" id="btnPreview">
                            <i class="bi bi-search me-1"></i> Analisis &amp; Pratinjau (Dry-Run)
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
                <span class="mono small text-secondary" id="tmfProgressPct">0%</span>
            </div>
            <div class="progress mb-2" style="height: 9px;">
                <div class="progress-bar progress-bar-striped progress-bar-animated" id="tmfProgressBar" role="progressbar" style="width: 5%"></div>
            </div>
            <div class="small text-secondary" id="tmfProgressSub">Menyiapkan unggahan potongan berkas...</div>
        </div>
    </div>

    <!-- ══════════ ERROR ALERT ══════════ -->
    <div class="alert alert-danger d-none mb-4" id="tmfErrorBox" role="alert">
        <div class="d-flex align-items-start gap-2">
            <i class="bi bi-exclamation-octagon-fill fs-5"></i>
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
                <div class="tmf-icon"><i class="bi bi-clipboard2-pulse"></i></div>
                <div>
                    <h6 class="mb-0 fw-bold">2. Hasil Pratinjau Simulasi (Dry-Run)</h6>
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
                    <div class="lbl-sm">Duplikat / Dilewati</div>
                </div>
                <div class="tmf-stat-box">
                    <div class="num-big" id="pvStuReady">0</div>
                    <div class="lbl-sm">Akun Siswa Baru (<span id="pvGrpCount">0</span> Grup)</div>
                </div>
            </div>

            <div class="mb-4">
                <div class="small fw-bold text-uppercase mb-2" style="letter-spacing: 0.08em; color: var(--text-tertiary); font-family: var(--mono);">
                    Distribusi Tipe Soal CBT-MF
                </div>
                <div class="tmf-type-pills" id="pvTypePills"></div>
            </div>

            <div class="alert alert-warning d-none mb-3" id="pvNeedPwAlert">
                <i class="bi bi-key-fill me-1"></i>
                <span id="pvNeedPwText"></span>
            </div>

            <div id="pvModuleTableWrap" class="mb-3" style="display: none;">
                <div class="small fw-bold text-uppercase mb-2" style="letter-spacing: 0.08em; color: var(--text-tertiary); font-family: var(--mono);">
                    Pratinjau Modul Tujuan
                </div>
                <div class="table-responsive" style="max-height: 240px; border: 1px solid var(--border-color); border-radius: 12px;">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Nama Modul</th>
                                <th class="text-center">Jumlah Subjek</th>
                                <th class="text-end pe-3">Soal Baru</th>
                            </tr>
                        </thead>
                        <tbody id="pvModuleTbody"></tbody>
                    </table>
                </div>
            </div>

            <div id="pvWarningsWrap" class="mb-3" style="display: none;">
                <div class="small fw-bold text-warning mb-1">
                    <i class="bi bi-exclamation-triangle me-1"></i> Catatan Penyesuaian Otomatis (<span id="pvWarnCount">0</span>)
                </div>
                <div class="tmf-log-list" id="pvWarningsList"></div>
            </div>

            <div id="pvSkippedWrap" class="mb-4" style="display: none;">
                <div class="small fw-bold text-danger mb-1">
                    <i class="bi bi-x-circle me-1"></i> Contoh Butir Soal yang Dilewati (<span id="pvSkipCount">0</span>)
                </div>
                <div class="tmf-log-list" id="pvSkippedList"></div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 pt-3 border-top" style="border-color: var(--border-color) !important;">
                <div class="small text-secondary">
                    Seluruh penyimpanan bank soal dijalankan dalam transaksi database atomik.
                </div>
                <button type="button" class="btn btn-accent" id="btnCommitMigration">
                    <i class="bi bi-check2-all me-1"></i> Konfirmasi &amp; Jalankan Migrasi Sekarang
                </button>
            </div>
        </div>
    </div>

    <!-- ══════════ STEP 3: COMMIT SUCCESS RESULT ══════════ -->
    <div class="tmf-card" id="tmfSuccessCard" style="display: none;">
        <div class="tmf-card-head">
            <div class="tmf-card-head-left">
                <div class="tmf-icon" style="background: var(--ok-soft); color: var(--ok);"><i class="bi bi-check-lg"></i></div>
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
                    <div class="lbl-sm">Siswa Baru (<span id="resGrpCreated">0</span> Grup Baru)</div>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <a href="<?= base_url('/admin/questions') ?>" class="btn btn-accent btn-sm">
                    <i class="bi bi-journal-text me-1"></i> Buka Bank Soal
                </a>
                <a href="<?= base_url('/admin/modules') ?>" class="btn btn-ghost btn-sm">
                    <i class="bi bi-folder2 me-1"></i> Lihat Modul
                </a>
                <a href="<?= base_url('/admin/users') ?>" class="btn btn-ghost btn-sm">
                    <i class="bi bi-people me-1"></i> Lihat Pengguna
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
    const purgeUrl   = '<?= base_url('/admin/settings/tmf-migration/purge-questions') ?>';
    const statusBase = '<?= base_url('/admin/imports/status') ?>';

    const elFile          = document.getElementById('tmfFileInput');
    const elDropzone      = document.getElementById('tmfDropzone');
    const elTargetMod     = document.getElementById('targetModuleSelect');
    const elMcmaMode      = document.getElementById('mcmaModeSelect');
    const elChkQuestions  = document.getElementById('chkImportQuestions');
    const elChkStudents   = document.getElementById('chkImportStudents');
    const elFallbackWrap  = document.getElementById('fallbackPwWrap');
    const elFallbackPw    = document.getElementById('fallbackPassword');
    const elCacheBadge    = document.getElementById('uploadCacheBadge');
    const elBtnPreview    = document.getElementById('btnPreview');
    const elBtnCommit     = document.getElementById('btnCommitMigration');

    const elProgCard      = document.getElementById('tmfProgressCard');
    const elProgTitle     = document.getElementById('tmfProgressTitle');
    const elProgPct       = document.getElementById('tmfProgressPct');
    const elProgBar       = document.getElementById('tmfProgressBar');
    const elProgSub       = document.getElementById('tmfProgressSub');

    const elErrorBox      = document.getElementById('tmfErrorBox');
    const elErrorText     = document.getElementById('tmfErrorText');
    const elPreviewCard   = document.getElementById('tmfPreviewCard');
    const elSuccessCard   = document.getElementById('tmfSuccessCard');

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

    elChkStudents.addEventListener('change', function () {
        elFallbackWrap.style.display = elChkStudents.checked ? 'block' : 'none';
    });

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
        if (!elChkQuestions.checked && !elChkStudents.checked) {
            showError('Aktifkan minimal salah satu cakupan migrasi (Bank Soal atau Akun Siswa).');
            return;
        }

        if (!dryRun && lastPreview && elChkStudents.checked && Number(lastPreview.students_need_pw || 0) > 0) {
            if ((elFallbackPw.value || '').length < 6) {
                showError('Terdapat ' + lastPreview.students_need_pw + ' siswa tanpa hash sandi pada berkas ini. Isi Kata Sandi Default Siswa minimal 6 karakter terlebih dahulu.');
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
            fd.append('mcma_mode', elMcmaMode.value);
            fd.append('import_questions', elChkQuestions.checked ? '1' : '0');
            fd.append('import_students', elChkStudents.checked ? '1' : '0');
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
                // Staged file was consumed into job spool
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

    async function pollJobUntilDone(jobId, dryRun) {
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
                throw new Error((st && st.message) ? st.message : 'Gagal memeriksa status antrean migrasi.');
            }

            if (st.status === 'failed') {
                throw new Error(st.message || 'Pemrosesan berkas TMF gagal.');
            }

            if (st.status === 'completed' && st.result) {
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
                detail = 'Membaca struktur berkas TMF, mendekode HTML, dan memvalidasi soal...';
            } else if (phase === 'saving' && total > 0) {
                pct    = 65 + Math.round((done / total) * 33);
                detail = 'Menyimpan ke basis data: ' + done + ' / ' + total + ' item selesai...';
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
        document.getElementById('pvFormatBadge').textContent = 'FORMAT: ' + String(r.format || '-').toUpperCase();
        document.getElementById('pvModSub').textContent      = (r.modules_found || 0) + ' / ' + (r.subjects_found || 0);
        document.getElementById('pvQReady').textContent      = String(r.questions_ready || 0);
        document.getElementById('pvQDupSkip').textContent    = (r.questions_duplicate || 0) + ' / ' + (r.questions_skipped || 0);
        document.getElementById('pvStuReady').firstChild.nodeValue = String(r.students_ready || 0) + ' ';
        document.getElementById('pvGrpCount').textContent    = String(r.groups_found || 0);

        // Type breakdown pills
        const pillsEl = document.getElementById('pvTypePills');
        pillsEl.innerHTML = '';
        (r.type_breakdown || []).forEach(function (tb) {
            const span = document.createElement('span');
            span.className = 'tmf-type-pill';
            span.innerHTML = '<span>' + escHtml(tb.label) + ':</span> <b>' + Number(tb.count || 0) + '</b>';
            pillsEl.appendChild(span);
        });

        // Password warning for XML/JSON students
        const needPw = Number(r.students_need_pw || 0);
        const needPwAlert = document.getElementById('pvNeedPwAlert');
        if (elChkStudents.checked && needPw > 0) {
            document.getElementById('pvNeedPwText').textContent =
                'Ditemukan ' + needPw + ' akun siswa tanpa hash kata sandi (ekspor XML/JSON tidak menyertakan password). Pastikan Anda mengisi "Kata Sandi Default Siswa" di atas sebelum menekan tombol Konfirmasi.';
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
                    '<td class="ps-3 fw-semibold">' + escHtml(m.name) + '</td>' +
                    '<td class="text-center mono">' + Number(m.subjects_count || 0) + '</td>' +
                    '<td class="text-end pe-3 mono fw-bold text-success">+' + Number(m.questions_new || 0) + '</td>';
                modTbody.appendChild(tr);
            });
            modWrap.style.display = 'block';
        } else {
            modWrap.style.display = 'none';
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

        const nothingToCommit = Number(r.questions_ready || 0) === 0 && Number(r.students_ready || 0) === 0;
        elBtnCommit.disabled = nothingToCommit;

        elPreviewCard.style.display = 'block';
        elPreviewCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function renderCommitSuccess(r) {
        document.getElementById('resQInserted').textContent     = String(r.questions_inserted || 0);
        const qBadge = document.getElementById('lblLiveQCount');
        if (qBadge) {
            const prev = parseInt((qBadge.textContent || '0').replace(/\D/g, ''), 10) || 0;
            qBadge.textContent = (prev + Number(r.questions_inserted || 0)).toLocaleString('id-ID');
        }
        document.getElementById('resModSubCreated').textContent = (r.modules_created || 0) + ' / ' + (r.subjects_created || 0);
        document.getElementById('resQDup').textContent          = String(r.questions_duplicate || 0);
        document.getElementById('resStuInserted').firstChild.nodeValue = String(r.students_inserted || 0) + ' ';
        document.getElementById('resGrpCreated').textContent   = String(r.groups_created || 0);

        elSuccessCard.style.display = 'block';
        elSuccessCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

        if (typeof Swal !== 'undefined') {
            Swal.fire({
                icon: 'success',
                title: 'Migrasi TMF Berhasil!',
                text: (r.questions_inserted || 0) + ' butir soal dan ' + (r.students_inserted || 0) + ' akun siswa telah ditambahkan.',
                timer: 3200,
                showConfirmButton: false
            });
        }
    }

    elBtnPreview.addEventListener('click', function () {
        if (!isBusy) enqueueAndPoll(true);
    });

    const elBtnPurge = document.getElementById('btnPurgeBankSoal');
    if (elBtnPurge) {
        elBtnPurge.addEventListener('click', async function () {
            if (isBusy) return;
            if (typeof Swal !== 'undefined') {
                const confirmRes = await Swal.fire({
                    icon: 'warning',
                    title: 'Kosongkan Seluruh Bank Soal?',
                    html: 'Seluruh <strong>Modul, Subjek, dan Butir Soal</strong> di Bank Soal akan dihapus permanen agar Anda dapat mengimpor ulang dengan bersih.<br><small class="text-secondary">Akun siswa dan riwayat nilai yang sudah tersimpan tidak ikut dihapus.</small>',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Kosongkan Bank Soal',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#d64550'
                });
                if (!confirmRes.isConfirmed) return;
            } else if (!window.confirm('Kosongkan seluruh Bank Soal sekarang?')) {
                return;
            }

            setBusy(true);
            clearError();
            try {
                const fd = new FormData();
                fd.append(csrfName, csrfHash);
                const res = await fetch(purgeUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: fd
                });
                let data = null;
                try { data = await res.json(); } catch (_) {}
                syncCsrf(data, res);
                if (!res.ok || !data || data.status !== 'ok') {
                    throw new Error((data && data.message) ? data.message : 'Gagal mengosongkan Bank Soal.');
                }
                document.getElementById('lblLiveQCount').textContent = '0';
                // Remove old module options except 'preserve'
                Array.from(elTargetMod.querySelectorAll('optgroup')).forEach(og => og.remove());
                elTargetMod.value = 'preserve';
                elPreviewCard.style.display = 'none';
                elSuccessCard.style.display = 'none';
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'success',
                        title: 'Bank Soal Dikosongkan',
                        text: (data.deleted_questions || 0) + ' soal dan ' + (data.deleted_modules || 0) + ' modul berhasil dihapus. Silakan jalankan Dry-Run ulang.',
                        timer: 2800,
                        showConfirmButton: false
                    });
                }
            } catch (err) {
                showError(err && err.message ? err.message : String(err));
            } finally {
                setBusy(false);
            }
        });
    }

    elBtnCommit.addEventListener('click', async function () {
        if (isBusy) return;
        if (typeof Swal !== 'undefined') {
            const ans = await Swal.fire({
                icon: 'question',
                title: 'Jalankan Migrasi Sekarang?',
                html: 'Soal dan akun siswa baru pada pratinjau akan disimpan ke database CBT-MF.<br><small class="text-secondary">Data yang sudah ada tidak akan ditimpa.</small>',
                showCancelButton: true,
                confirmButtonText: 'Ya, Migrasikan',
                cancelButtonText: 'Batal'
            });
            if (!ans.isConfirmed) return;
        }
        enqueueAndPoll(false);
    });
})();
</script>
<?= $this->endSection() ?>
