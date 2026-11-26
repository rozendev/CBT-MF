<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Manajemen Pengguna<?= $this->endSection() ?>

<?= $this->section('content') ?>
<!-- Page Head -->
<div class="page-head rise">
    <div>
        <div class="eyebrow">Manajemen Pengguna</div>
        <h1>Pengguna</h1>
        <p class="sub">Kelola akun admin, guru, proctor, dan siswa — filter, impor massal, atau cetak kartu ujian.</p>
    </div>
    <div class="actions">
        <button type="button" class="btn btn-ghost btn-sm" onclick="openBulkPasswordModal('group')">
            <i class="bi bi-key me-1"></i> Generate Sandi
        </button>
        <button type="button" class="btn btn-ghost btn-sm" data-bs-toggle="modal" data-bs-target="#importModal">
            <i class="bi bi-file-earmark-excel me-1"></i> Import
        </button>
        <a href="<?= base_url('/admin/users/print-cards') ?>" class="btn btn-ghost btn-sm">
            <i class="bi bi-printer me-1"></i> Cetak Kartu
        </a>
        <a href="<?= base_url('/admin/users/create') ?>" class="btn btn-accent btn-sm">
            <i class="bi bi-person-plus me-1"></i> Tambah Pengguna
        </a>
    </div>
</div>

<div class="card mb-4 rise" style="--d:60ms">
    <div class="card-body py-3">
        <form action="<?= base_url('/admin/users') ?>" method="GET" class="row g-3 align-items-center">
            <div class="col-md-5">
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="text" class="form-control" name="search" value="<?= esc($search ?? '') ?>" placeholder="Cari username, nama, email..." style="border-left: 0;">
                </div>
            </div>
            <div class="col-md-3">
                <select name="role" class="form-select">
                    <option value="">Semua Role</option>
                    <option value="admin" <?= ($role ?? '') === 'admin' ? 'selected' : '' ?>>Admin</option>
                    <option value="guru" <?= ($role ?? '') === 'guru' ? 'selected' : '' ?>>Guru</option>
                    <option value="proctor" <?= ($role ?? '') === 'proctor' ? 'selected' : '' ?>>Proctor (Pengawas)</option>
                    <option value="siswa" <?= ($role ?? '') === 'siswa' ? 'selected' : '' ?>>Siswa</option>
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-accent btn-sm px-3"><i class="bi bi-funnel me-1"></i> Filter</button>
                <?php if (!empty($search) || !empty($role)): ?>
                    <a href="<?= base_url('/admin/users') ?>" class="btn btn-ghost btn-sm px-3">Reset</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<form action="<?= base_url('/admin/users/bulk-delete') ?>" method="POST" id="bulkDeleteForm">
    <?= csrf_field() ?>
    <div class="card rise" style="--d:120ms">
        <div class="card-body py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <h6 class="m-0 fw-bold" style="letter-spacing:-0.01em;">Daftar Pengguna</h6>
                <span class="chip ghost num"><?= $pager ? $pager->getTotal() : count($users) ?></span>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-outline-primary d-none" id="btnBulkResetPw" onclick="openBulkPasswordModal('selected')">
                    <i class="bi bi-key me-1"></i> Reset Sandi Terpilih (<span id="bulkPwCount">0</span>)
                </button>
                <button type="button" class="btn btn-sm btn-danger-soft d-none" id="btnBulkDelete" onclick="confirmBulkDelete()">
                    <i class="bi bi-trash me-1"></i> Hapus Terpilih (<span id="bulkCount">0</span>)
                </button>
            </div>
        </div>
    
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3" style="width: 40px;">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="checkAll">
                            </div>
                        </th>
                        <th class="ps-2">Pengguna</th>
                        <th>Role</th>
                        <th>Grup</th>
                        <th>Status</th>
                        <th class="text-end pe-4">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($users)): ?>
                        <tr>
                            <td colspan="6">
                                <div class="empty">
                                    <div class="empty-icon"><i class="bi bi-person-x"></i></div>
                                    <h6>Tidak ada pengguna ditemukan</h6>
                                    <p>Coba ubah kata kunci pencarian atau filter role, atau buat akun pengguna baru.</p>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($users as $user): ?>
                            <tr>
                                <td class="ps-3">
                                    <?php if ($user->id != 1 && $user->id != session('user_id')): ?>
                                        <div class="form-check">
                                            <input class="form-check-input user-checkbox" type="checkbox" name="user_ids[]" value="<?= $user->id ?>">
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="ps-2">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="avatar-tile ink">
                                            <?= strtoupper(substr($user->firstname ?? $user->username, 0, 1)) ?>
                                        </div>
                                        <div>
                                            <div class="fw-semibold" style="color: var(--text-primary);">
                                                <?= esc($user->firstname . ' ' . $user->lastname) ?>
                                                <span class="mono" style="font-size:0.72rem; color: var(--text-tertiary); font-weight:400;">(@<?= esc($user->username) ?>)</span>
                                            </div>
                                            <div class="small" style="color: var(--text-secondary);"><?= esc($user->email ?? '-') ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <?php
                                        $roleClass = match($user->role) {
                                            'admin'   => 'chip danger',
                                            'guru'    => 'chip info',
                                            'proctor' => 'chip warn',
                                            default   => 'chip ghost',
                                        };
                                    ?>
                                    <span class="<?= $roleClass ?>">
                                        <?= ucfirst(esc($user->role)) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($user->groups)): ?>
                                        <div class="d-flex flex-wrap gap-1">
                                            <?php foreach (array_slice($user->groups, 0, 2) as $g): ?>
                                                <span class="chip ghost" style="font-size:0.7rem; padding:0.22rem 0.6rem;">
                                                    <?= esc($g->name) ?>
                                                </span>
                                            <?php endforeach; ?>
                                            <?php if (count($user->groups) > 2): ?>
                                                <span class="chip ghost num" style="font-size:0.7rem; padding:0.22rem 0.6rem;">
                                                    +<?= count($user->groups) - 2 ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="row-meta">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($user->is_locked): ?>
                                        <span class="chip warn" title="Terkunci hingga <?= date('H:i', strtotime($user->locked_until)) ?>">
                                            <i class="bi bi-lock-fill"></i> Terkunci
                                        </span>
                                    <?php elseif ($user->is_active): ?>
                                        <span class="chip ok"><span class="dot breathe"></span> Aktif</span>
                                    <?php else: ?>
                                        <span class="chip danger"><i class="bi bi-slash-circle"></i> Nonaktif</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-4">
                                    <?php if ($user->is_locked): ?>
                                        <form action="<?= base_url('/admin/users/unlock/' . $user->id) ?>" method="POST" class="d-inline">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-sm btn-outline-warning" title="Buka Kunci">
                                                <i class="bi bi-unlock"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($user->role !== 'admin' && $user->id != 1): ?>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" title="Reset Sandi Cepat (1 Klik)"
                                                onclick="quickResetUserPassword(<?= (int) $user->id ?>, '<?= esc(addslashes($user->username)) ?>', '<?= esc(addslashes(trim(($user->firstname ?? '') . ' ' . ($user->lastname ?? '')))) ?>', this)">
                                            <i class="bi bi-key"></i>
                                        </button>
                                    <?php endif; ?>

                                    <a href="<?= base_url('/admin/users/edit/' . $user->id) ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                                        <i class="bi bi-pencil"></i>
                                    </a>

                                    <?php if ($user->id != 1 && $user->id != session('user_id')): ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger" title="Hapus"
                                            onclick="confirmDelete(<?= $user->id ?>, '<?= esc(addslashes($user->username)) ?>')">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php if ($pager): ?>
    <div class="card-footer py-3 border-top d-flex justify-content-end">
        <?= $pager->links('default', 'bootstrap_pagination') ?>
    </div>
    <?php endif; ?>
</div>
</form>

<!-- Delete Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-danger"><i class="bi bi-exclamation-triangle-fill me-2"></i>Konfirmasi Hapus</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-4 text-center">
                <p class="mb-0">Apakah Anda yakin ingin menghapus pengguna <br><strong id="deleteUserName" class="fs-5 mt-2 d-block"></strong></p>
                <p class="text-muted small mt-2">Data nilai ujian dan log aktivitas pengguna ini juga akan terhapus secara permanen.</p>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center">
                <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Batal</button>
                <form id="deleteForm" method="POST" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="_method" value="DELETE">
                    <button type="submit" class="btn btn-danger px-4">Ya, Hapus</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Bulk Delete Modal -->
<div class="modal fade" id="bulkDeleteModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-danger"><i class="bi bi-exclamation-triangle-fill me-2"></i>Konfirmasi Bulk Delete</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-4 text-center">
                <p class="mb-0">Apakah Anda yakin ingin menghapus <strong id="bulkDeleteCountText"></strong> pengguna sekaligus?</p>
                <p class="text-muted small mt-2">Data nilai ujian dan log aktivitas pengguna terpilih juga akan terhapus secara permanen. Tindakan ini tidak bisa dibatalkan.</p>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center">
                <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-danger px-4" onclick="document.getElementById('bulkDeleteForm').submit()">Ya, Hapus Semua</button>
            </div>
        </div>
    </div>
</div>

<!-- Import Modal -->
<div class="modal fade" id="importModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="<?= base_url('/admin/users/import') ?>" method="POST" enctype="multipart/form-data" id="importForm">
                <?= csrf_field() ?>
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold text-success"><i class="bi bi-file-earmark-excel me-2"></i>Import Siswa</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body py-4">
                    <div id="importFormInputs">
                        <div class="mb-4 text-center">
                            <a href="<?= base_url('/admin/users/template') ?>" class="btn btn-outline-primary btn-sm rounded-pill">
                                <i class="bi bi-download me-1"></i> Unduh Template Excel
                            </a>
                            <p class="text-muted small mt-2 mb-0">Gunakan template ini untuk mengisi data siswa yang akan diimport.</p>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">Pilih Grup / Kelas (Opsional)</label>
                            <select name="group_id" class="form-select">
                                <option value="">-- Tidak dimasukkan ke grup --</option>
                                <?php foreach ($allGroups as $g): ?>
                                    <option value="<?= $g->id ?>"><?= esc($g->name) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text small text-muted">Semua siswa yang diimport akan otomatis dimasukkan ke grup ini.</div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">File Excel (.xls/.xlsx, maksimal 10 MiB)</label>
                            <input type="file" name="excel_file" class="form-control" accept=".xlsx, .xls" required>
                        </div>
                    </div>
                    
                    <div id="importProgressContainer" class="d-none text-center">
                        <h6 class="fw-bold mb-3">Sedang Memproses...</h6>
                        <div class="progress mb-2" style="height: 20px;">
                            <div id="importProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-success" role="progressbar" style="width: 0%;">0%</div>
                        </div>
                        <p id="importProgressText" class="text-muted small">Menginisialisasi import...</p>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0 justify-content-center">
                    <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal" id="btnImportCancel">Batal</button>
                    <button type="submit" class="btn btn-success px-4" id="btnImportSubmit"><i class="bi bi-upload me-2"></i>Mulai Import</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 1-Click Quick Reset Result Modal -->
<div class="modal fade" id="quickResetResultModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-key-fill text-success me-2"></i>Sandi Baru Berhasil Dibuat
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-3">
                <div class="p-3 rounded-3 mb-3 text-center" style="background: var(--bg-soft); border: 1px solid var(--border-color);">
                    <div class="small text-secondary mb-1">
                        <span id="qrFullName" class="fw-semibold text-primary"></span>
                        <span class="mono">(@<span id="qrUsername"></span>)</span>
                    </div>
                    <div class="mono fw-bold my-2" id="qrNewPassword" style="font-size: 1.85rem; letter-spacing: 0.12em; color: var(--brand-color);">------</div>
                    <button type="button" class="btn btn-accent btn-sm px-3" id="btnCopyQuickPw">
                        <i class="bi bi-clipboard me-1"></i> Salin Sandi
                    </button>
                </div>
                <div class="small text-secondary mb-0">
                    <i class="bi bi-shield-check text-success me-1"></i>
                    Sandi ini hanya ditampilkan satu kali (tersimpan sebagai hash di database). Jika siswa sedang mengerjakan ujian, sesi aktifnya tetap aman selama jeda 10 menit.
                </div>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-end">
                <button type="button" class="btn btn-ghost btn-sm px-4" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- Controlled Bulk Password Generator Modal -->
<div class="modal fade" id="bulkPasswordModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-key me-2" style="color: var(--brand-color);"></i>Generate Sandi Acak &amp; Unduh Excel
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body py-3">
                <div id="bpFormSection">
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="bpScopeSelect">Cakupan Akun Peserta</label>
                        <select class="form-select" id="bpScopeSelect">
                            <option value="group">Per Grup / Kelas Siswa</option>
                            <option value="selected">Pengguna Terpilih di Tabel (<span id="bpSelectedCountOpt">0</span> dipilih)</option>
                            <option value="all_siswa">Seluruh Akun Siswa Aktif</option>
                        </select>
                    </div>

                    <div class="mb-3" id="bpGroupSelectWrap">
                        <label class="form-label fw-semibold" for="bpGroupSelect">Pilih Grup / Kelas</label>
                        <select class="form-select" id="bpGroupSelect">
                            <option value="">-- Pilih Grup / Kelas --</option>
                            <?php foreach ($allGroups as $g): ?>
                                <option value="<?= (int) $g->id ?>"><?= esc($g->name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="p-3 rounded-3 mb-3" style="background: var(--bg-soft); border: 1px solid var(--border-color);">
                        <div class="fw-semibold small mb-2">Pengaturan Generator Sandi Terkontrol</div>
                        <div class="row g-2">
                            <div class="col-12">
                                <label class="form-label small mb-1" for="bpPatternSelect">Pola Karakter</label>
                                <select class="form-select form-select-sm" id="bpPatternSelect">
                                    <option value="letters_digits" selected>Huruf + Angka Mudah Baca (mis. MLP633 — tanpa I/O/0/1)</option>
                                    <option value="alnum_easy">Alfanumerik Acak Mudah Baca (tanpa 0/O/1/I)</option>
                                    <option value="numeric_pin">PIN Angka Saja (0–9)</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1" for="bpLengthInput">Panjang Karakter Acak (6–12)</label>
                                <input type="number" class="form-control form-control-sm mono" id="bpLengthInput" min="6" max="12" value="6">
                            </div>
                            <div class="col-6">
                                <label class="form-label small mb-1" for="bpPrefixInput">Awalan / Prefix (Opsional)</label>
                                <input type="text" class="form-control form-control-sm mono" id="bpPrefixInput" maxlength="12" placeholder="mis. SAS-">
                            </div>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top small" style="border-color: var(--border-color) !important;">
                            <span class="text-secondary">Contoh hasil: <code class="fw-bold" id="bpSampleText">MLP633</code></span>
                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="btnBpSampleRefresh" style="font-size: 0.78rem;">
                                <i class="bi bi-arrow-clockwise"></i> Acak contoh
                            </button>
                        </div>
                    </div>

                    <div class="alert alert-danger d-none py-2 small mb-0" id="bpErrorAlert"></div>
                </div>

                <div id="bpSuccessSection" class="d-none text-center py-2">
                    <div class="mb-2 text-success" style="font-size: 2.2rem;"><i class="bi bi-check-circle-fill"></i></div>
                    <h6 class="fw-bold mb-1"><span id="bpDoneCount">0</span> Sandi Baru Berhasil Dibuat!</h6>
                    <p class="small text-secondary mb-3">
                        Berkas <code>.xlsx</code> sedang diunduh otomatis. Anda dapat langsung mengunggah berkas tersebut ke menu <strong>Cetak Kartu Peserta</strong>.
                    </p>
                    <div class="d-flex justify-content-center flex-wrap gap-2">
                        <a href="#" class="btn btn-accent btn-sm" id="btnBpRedownload">
                            <i class="bi bi-download me-1"></i> Unduh Ulang (.xlsx)
                        </a>
                        <a href="<?= base_url('/admin/users/print-cards') ?>" class="btn btn-ghost btn-sm">
                            <i class="bi bi-printer me-1"></i> Buka Cetak Kartu Peserta
                        </a>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-between" id="bpModalFooter">
                <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-accent px-4" id="btnBpSubmit">
                    <i class="bi bi-lightning-charge me-1"></i> Generate &amp; Unduh .xlsx
                </button>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/admin-import.js?v=' . filemtime(FCPATH . 'assets/admin-import.js')) ?>"></script>
<script>
    function confirmDelete(id, username) {
        document.getElementById('deleteUserName').textContent = username;
        document.getElementById('deleteForm').action = '<?= base_url('/admin/users/delete/') ?>' + id;
        new bootstrap.Modal(document.getElementById('deleteModal')).show();
    }

    // Bulk Selection + Quick/Bulk Password Reset Logic
    const usersCsrfName = '<?= esc(csrf_token(), 'js') ?>';
    let usersCsrfHash   = '<?= esc(csrf_hash(), 'js') ?>';

    function syncPageCsrf(newHash) {
        if (!newHash || typeof newHash !== 'string') return;
        usersCsrfHash = newHash;
        document.querySelectorAll('input[name="' + usersCsrfName + '"]').forEach(el => {
            el.value = newHash;
        });
    }

    const checkAll = document.getElementById('checkAll');
    const userCheckboxes = document.querySelectorAll('.user-checkbox');
    const btnBulkDelete = document.getElementById('btnBulkDelete');
    const btnBulkResetPw = document.getElementById('btnBulkResetPw');
    const bulkCount = document.getElementById('bulkCount');
    const bulkPwCount = document.getElementById('bulkPwCount');

    function updateBulkDeleteButton() {
        if (!checkAll) return;
        const checkedCount = document.querySelectorAll('.user-checkbox:checked').length;
        bulkCount.textContent = checkedCount;
        if (bulkPwCount) bulkPwCount.textContent = checkedCount;
        
        if (checkedCount > 0) {
            btnBulkDelete.classList.remove('d-none');
            if (btnBulkResetPw) btnBulkResetPw.classList.remove('d-none');
        } else {
            btnBulkDelete.classList.add('d-none');
            if (btnBulkResetPw) btnBulkResetPw.classList.add('d-none');
            checkAll.checked = false;
        }
    }

    if (checkAll) {
        checkAll.addEventListener('change', function() {
            userCheckboxes.forEach(cb => cb.checked = this.checked);
            updateBulkDeleteButton();
        });

        userCheckboxes.forEach(cb => {
            cb.addEventListener('change', function() {
                const allChecked = document.querySelectorAll('.user-checkbox:checked').length === userCheckboxes.length;
                checkAll.checked = allChecked;
                updateBulkDeleteButton();
            });
        });
    }

    function confirmBulkDelete() {
        const count = document.querySelectorAll('.user-checkbox:checked').length;
        if (count === 0) return;
        document.getElementById('bulkDeleteCountText').textContent = count;
        new bootstrap.Modal(document.getElementById('bulkDeleteModal')).show();
    }

    function triggerSheetDownload(url) {
        let dlFrame = document.getElementById('usersCredAutoDlFrame');
        if (!dlFrame) {
            dlFrame = document.createElement('iframe');
            dlFrame.id = 'usersCredAutoDlFrame';
            dlFrame.style.display = 'none';
            document.body.appendChild(dlFrame);
        }
        dlFrame.src = url;
    }

    async function quickResetUserPassword(userId, username, fullName, btnEl) {
        if (!confirm('Reset kata sandi untuk @' + username + ' (' + (fullName || username) + ') dengan sandi acak baru?')) {
            return;
        }
        if (btnEl) btnEl.disabled = true;
        try {
            const fd = new FormData();
            fd.append(usersCsrfName, usersCsrfHash);

            const res = await fetch('<?= base_url('/admin/users/quick-reset-password/') ?>' + userId, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: fd
            });
            let data = null;
            try { data = await res.json(); } catch (_) {}
            if (data && data.csrf_hash) syncPageCsrf(data.csrf_hash);

            if (!res.ok || !data || data.status !== 'ok') {
                alert((data && data.message) ? data.message : 'Gagal mereset kata sandi pengguna.');
                return;
            }

            document.getElementById('qrUsername').textContent    = data.username;
            document.getElementById('qrFullName').textContent    = data.full_name || data.username;
            document.getElementById('qrNewPassword').textContent = data.new_password;

            const copyBtn = document.getElementById('btnCopyQuickPw');
            copyBtn.innerHTML = '<i class="bi bi-clipboard me-1"></i> Salin Sandi';
            copyBtn.onclick = async function () {
                try {
                    await navigator.clipboard.writeText(data.new_password);
                    copyBtn.innerHTML = '<i class="bi bi-check2 me-1"></i> Tersalin!';
                } catch (_) {
                    prompt('Salin kata sandi baru ini:', data.new_password);
                }
            };

            new bootstrap.Modal(document.getElementById('quickResetResultModal')).show();
        } catch (err) {
            alert('Gagal menghubungi server saat mereset sandi.');
        } finally {
            if (btnEl) btnEl.disabled = false;
        }
    }

    const bpScopeSelect   = document.getElementById('bpScopeSelect');
    const bpGroupWrap     = document.getElementById('bpGroupSelectWrap');
    const bpGroupSelect   = document.getElementById('bpGroupSelect');
    const bpPatternSelect = document.getElementById('bpPatternSelect');
    const bpLengthInput   = document.getElementById('bpLengthInput');
    const bpPrefixInput   = document.getElementById('bpPrefixInput');
    const bpSampleText    = document.getElementById('bpSampleText');
    const bpErrorAlert    = document.getElementById('bpErrorAlert');
    const bpFormSection   = document.getElementById('bpFormSection');
    const bpSuccessSec    = document.getElementById('bpSuccessSection');
    const bpModalFooter   = document.getElementById('bpModalFooter');
    const btnBpSubmit     = document.getElementById('btnBpSubmit');

    function updateBpSample() {
        const letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        const digits  = '23456789';
        const alnum   = letters + digits;
        const pin     = '0123456789';
        const len     = Math.max(6, Math.min(12, parseInt(bpLengthInput.value || '6', 10) || 6));
        const prefix  = (bpPrefixInput.value || '').replace(/[^A-Za-z0-9_-]/g, '').slice(0, 12);
        const pick    = (alpha, n) => {
            let s = '';
            const buf = new Uint32Array(n);
            (window.crypto || window.msCrypto).getRandomValues(buf);
            for (let i = 0; i < n; i++) s += alpha[buf[i] % alpha.length];
            return s;
        };
        let body = '';
        if (bpPatternSelect.value === 'numeric_pin') {
            body = pick(pin, len);
        } else if (bpPatternSelect.value === 'alnum_easy') {
            body = pick(alnum, len);
        } else {
            const lc = Math.ceil(len / 2);
            body = pick(letters, lc) + pick(digits, len - lc);
        }
        bpSampleText.textContent = prefix + body;
    }

    function refreshBpScopeUi() {
        const checkedCount = document.querySelectorAll('.user-checkbox:checked').length;
        const selOpt = bpScopeSelect.querySelector('option[value="selected"]');
        if (selOpt) {
            selOpt.textContent = 'Pengguna Terpilih di Tabel (' + checkedCount + ' dipilih)';
        }
        bpGroupWrap.style.display = bpScopeSelect.value === 'group' ? 'block' : 'none';
    }

    function openBulkPasswordModal(defaultScope) {
        bpErrorAlert.classList.add('d-none');
        bpFormSection.classList.remove('d-none');
        bpSuccessSec.classList.add('d-none');
        bpModalFooter.classList.remove('d-none');
        bpScopeSelect.value = defaultScope || 'group';
        refreshBpScopeUi();
        updateBpSample();
        new bootstrap.Modal(document.getElementById('bulkPasswordModal')).show();
    }

    bpScopeSelect.addEventListener('change', refreshBpScopeUi);
    bpPatternSelect.addEventListener('change', updateBpSample);
    bpLengthInput.addEventListener('input', updateBpSample);
    bpPrefixInput.addEventListener('input', updateBpSample);
    document.getElementById('btnBpSampleRefresh').addEventListener('click', updateBpSample);

    btnBpSubmit.addEventListener('click', async function () {
        bpErrorAlert.classList.add('d-none');
        const scope = bpScopeSelect.value;

        if (scope === 'group' && !bpGroupSelect.value) {
            bpErrorAlert.textContent = 'Pilih Grup / Kelas terlebih dahulu.';
            bpErrorAlert.classList.remove('d-none');
            return;
        }

        const checkedIds = Array.from(document.querySelectorAll('.user-checkbox:checked')).map(cb => cb.value);
        if (scope === 'selected' && checkedIds.length === 0) {
            bpErrorAlert.textContent = 'Centang minimal satu pengguna non-admin di tabel terlebih dahulu.';
            bpErrorAlert.classList.remove('d-none');
            return;
        }

        if (scope === 'all_siswa' && !confirm('Generate sandi baru untuk SELURUH akun siswa aktif? Sandi lama siswa akan digantikan.')) {
            return;
        }

        btnBpSubmit.disabled = true;
        const origHtml = btnBpSubmit.innerHTML;
        btnBpSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Memproses...';

        try {
            const fd = new FormData();
            fd.append(usersCsrfName, usersCsrfHash);
            fd.append('scope', scope);
            fd.append('group_id', bpGroupSelect.value || '');
            checkedIds.forEach(id => fd.append('user_ids[]', id));
            fd.append('pw_pattern', bpPatternSelect.value);
            fd.append('pw_length', String(Math.max(6, Math.min(12, parseInt(bpLengthInput.value || '6', 10) || 6))));
            fd.append('pw_prefix', (bpPrefixInput.value || '').replace(/[^A-Za-z0-9_-]/g, '').slice(0, 12));

            const res = await fetch('<?= base_url('/admin/users/bulk-generate-passwords') ?>', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: fd
            });
            let data = null;
            try { data = await res.json(); } catch (_) {}
            if (data && data.csrf_hash) syncPageCsrf(data.csrf_hash);

            if (!res.ok || !data || data.status !== 'ok') {
                bpErrorAlert.textContent = (data && data.message) ? data.message : 'Gagal membuat sandi massal.';
                bpErrorAlert.classList.remove('d-none');
                return;
            }

            document.getElementById('bpDoneCount').textContent = String(data.count || 0);
            document.getElementById('btnBpRedownload').href    = data.download_url;
            bpFormSection.classList.add('d-none');
            bpModalFooter.classList.add('d-none');
            bpSuccessSec.classList.remove('d-none');
            triggerSheetDownload(data.download_url);
        } catch (err) {
            bpErrorAlert.textContent = 'Gagal menghubungi server saat memproses sandi massal.';
            bpErrorAlert.classList.remove('d-none');
        } finally {
            btnBpSubmit.disabled = false;
            btnBpSubmit.innerHTML = origHtml;
        }
    });

    const importForm = document.getElementById('importForm');
    if (importForm) {
        const jobKey = 'cbt-import:<?= (int) session('user_id') ?>:students';
        const statusBase = '<?= base_url('admin/imports/status') ?>/';
        const btnSubmit = document.getElementById('btnImportSubmit');
        const btnCancel = document.getElementById('btnImportCancel');
        const inputsDiv = document.getElementById('importFormInputs');
        const progressDiv = document.getElementById('importProgressContainer');
        const progressBar = document.getElementById('importProgressBar');
        const progressText = document.getElementById('importProgressText');
        let importBusy = false;

        function showProgress(job) {
            const p = job.progress || {};
            const percent = p.total ? Math.round((p.processed || 0) / p.total * 100) : 0;
            progressBar.style.width = percent + '%';
            progressBar.textContent = percent + '%';
            // Worker mati: modal tidak boleh mengunci halaman. Job tetap antre dan terpantau ulang saat halaman dibuka.
            btnCancel.disabled = job.worker_alive !== false;
            progressText.textContent = job.status === 'running' && p.total
                ? `Memproses ${p.processed || 0} dari ${p.total} baris. Proses tetap berjalan jika halaman ditutup.`
                : (job.message || 'Menunggu giliran impor.');
        }

        async function runImport(resume) {
            if (importBusy) return;
            importBusy = true;
            btnSubmit.disabled = true;
            btnCancel.disabled = true;
            inputsDiv.classList.add('d-none');
            progressDiv.classList.remove('d-none');
            progressText.textContent = resume ? 'Membaca progres impor...' : 'Mengunggah file...';
            try {
                const result = resume
                    ? await AdminImport.resume(statusBase, jobKey, showProgress)
                    : await AdminImport.submit(importForm.action, new FormData(importForm), statusBase, jobKey, showProgress);
                if (!result) return;
                alert(`Import selesai!\nBerhasil: ${result.success || 0}\nDilewati (Duplikat): ${result.duplicates || 0}\nGagal: ${result.failed || 0}`);
                window.location.reload();
            } catch (error) {
                progressText.textContent = error.message + (AdminImport.pending(jobKey) ? ' Job tetap tersimpan. Tekan Lanjutkan Memantau untuk membaca progres kembali.' : '');
            } finally {
                importBusy = false;
                btnSubmit.disabled = false;
                btnCancel.disabled = false;
                const pending = AdminImport.pending(jobKey);
                importForm.noValidate = pending;
                inputsDiv.classList.toggle('d-none', pending);
                btnSubmit.textContent = pending ? 'Lanjutkan Memantau' : 'Mulai Import';
            }
        }
        importForm.addEventListener('submit', function (event) {
            event.preventDefault();
            runImport(AdminImport.pending(jobKey));
        });
        if (AdminImport.pending(jobKey)) {
            new bootstrap.Modal(document.getElementById('importModal')).show();
            runImport(true);
        }
    }
</script>
<?= $this->endSection() ?>
