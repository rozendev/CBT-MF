<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Cadangan &amp; Pemulihan Basis Data<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    .vault-shell {
        max-width: 1080px;
        margin: 0 auto;
    }

    /* ── Locked Gate Card ───────────────────────────────────── */
    .vault-gate-wrap {
        max-width: 480px;
        margin: 2.5rem auto;
    }
    .vault-gate-card {
        background: var(--bg-surface);
        border: 1px solid var(--border-color);
        border-radius: var(--radius-lg);
        box-shadow: var(--card-shadow);
        overflow: hidden;
    }
    .vault-gate-head {
        padding: 1.75rem 1.75rem 1.25rem;
        border-bottom: 1px solid var(--border-color);
        text-align: center;
    }
    .vault-shield {
        width: 58px;
        height: 58px;
        margin: 0 auto 1rem;
        border-radius: 18px;
        background: var(--brand-soft);
        color: var(--brand-color);
        display: grid;
        place-items: center;
        font-size: 1.55rem;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.25);
    }
    .vault-gate-body {
        padding: 1.5rem 1.75rem 1.75rem;
    }
    .vault-pill-note {
        display: flex;
        align-items: flex-start;
        gap: 0.65rem;
        padding: 0.75rem 0.9rem;
        border-radius: 12px;
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        font-size: 0.8rem;
        color: var(--text-secondary);
        margin-bottom: 1.2rem;
    }
    .vault-pill-note i {
        color: var(--brand-color);
        font-size: 1rem;
        margin-top: 1px;
    }

    /* ── Unlocked Vault Surface ─────────────────────────────── */
    .vault-topbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 1rem;
        margin-bottom: 1.4rem;
    }
    .vault-kicker {
        font-family: var(--mono);
        font-size: 0.68rem;
        text-transform: uppercase;
        letter-spacing: 0.16em;
        color: var(--brand-color);
        font-weight: 600;
        margin-bottom: 0.2rem;
    }
    .vault-status-strip {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 0.85rem;
        margin-bottom: 1.4rem;
    }
    .vs-tile {
        background: var(--bg-surface);
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md);
        padding: 0.95rem 1.1rem;
        box-shadow: var(--card-shadow);
    }
    .vs-label {
        font-family: var(--mono);
        font-size: 0.66rem;
        letter-spacing: 0.12em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        margin-bottom: 0.35rem;
    }
    .vs-val {
        font-weight: 700;
        font-size: 0.95rem;
        color: var(--text-primary);
        display: flex;
        align-items: center;
        gap: 0.4rem;
    }

    .vault-card {
        background: var(--bg-surface);
        border: 1px solid var(--border-color);
        border-radius: var(--radius-lg);
        box-shadow: var(--card-shadow);
        margin-bottom: 1.35rem;
        overflow: hidden;
    }
    .vault-card-head {
        padding: 1.15rem 1.4rem;
        border-bottom: 1px solid var(--border-color);
        display: flex;
        align-items: center;
        gap: 0.85rem;
    }
    .vc-icon {
        width: 40px;
        height: 40px;
        border-radius: 12px;
        display: grid;
        place-items: center;
        font-size: 1.1rem;
        background: var(--brand-soft);
        color: var(--brand-color);
        flex-shrink: 0;
    }
    .vc-icon.danger {
        background: var(--danger-soft);
        color: var(--danger);
    }
    .vc-icon.info {
        background: var(--info-soft);
        color: var(--info);
    }
    .vault-card-head h6 {
        margin: 0;
        font-weight: 700;
        font-size: 0.96rem;
    }
    .vault-card-head p {
        margin: 2px 0 0;
        font-size: 0.8rem;
        color: var(--text-secondary);
    }
    .vault-card-body {
        padding: 1.35rem 1.4rem;
    }

    .pw-field-wrap {
        position: relative;
    }
    .pw-field-wrap .form-control {
        padding-right: 2.6rem;
    }
    .pw-eye-btn {
        position: absolute;
        right: 0.55rem;
        top: 50%;
        transform: translateY(-50%);
        border: 0;
        background: transparent;
        color: var(--text-tertiary);
        padding: 0.25rem 0.4rem;
        border-radius: 8px;
        cursor: pointer;
    }
    .pw-eye-btn:hover {
        color: var(--text-primary);
    }

    .phase-step {
        display: flex;
        align-items: center;
        gap: 0.7rem;
        padding: 0.5rem 0;
        font-size: 0.85rem;
        color: var(--text-tertiary);
    }
    .phase-step.active {
        color: var(--brand-color);
        font-weight: 600;
    }
    .phase-step.done {
        color: var(--ok);
    }
    .phase-step.failed {
        color: var(--danger);
        font-weight: 600;
    }

    @media (max-width: 991.98px) {
        .vault-status-strip {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    @media (max-width: 575.98px) {
        .vault-status-strip {
            grid-template-columns: 1fr;
        }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="vault-shell">

    <div class="mb-3">
        <a href="<?= base_url('/admin/settings') ?>" class="btn btn-ghost btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Kembali ke Pengaturan
        </a>
    </div>

    <?php if (! $unlocked): ?>
        <!-- ══════════ LOCKED STEP-UP AUTH GATE ══════════ -->
        <div class="vault-gate-wrap">
            <div class="vault-gate-card">
                <div class="vault-gate-head">
                    <div class="vault-shield">
                        <i class="bi bi-database-fill-lock"></i>
                    </div>
                    <div class="vault-kicker">Zona Terproteksi · Admin Only</div>
                    <h4 class="fw-bold mb-1">Verifikasi Ulang Administrator</h4>
                    <p class="text-secondary mb-0" style="font-size: 0.85rem;">
                        Masukkan ulang username dan kata sandi akun Administrator aktif (<code>@<?= esc($adminUsername) ?></code>) untuk membuka Brankas Cadangan &amp; Pemulihan selama 5 menit.
                    </p>
                </div>

                <div class="vault-gate-body">
                    <div class="vault-pill-note">
                        <i class="bi bi-shield-check"></i>
                        <div>
                            <strong>Isolasi Non-PHP:</strong> Eksekusi perintah shell di PHP tetap dinonaktifkan. Ekspor &amp; pemulihan dijalankan oleh layanan Python terisolasi melalui autentikasi HMAC internal.
                        </div>
                    </div>

                    <form action="<?= base_url('/admin/settings/backup/unlock') ?>" method="POST" autocomplete="off">
                        <?= csrf_field() ?>
                        <div class="mb-3">
                            <label class="form-label" for="stepupUsername">Username Administrator</label>
                            <input type="text" class="form-control" id="stepupUsername" name="username" required autocomplete="off" placeholder="Masukkan username admin Anda" autofocus>
                        </div>
                        <div class="mb-4">
                            <label class="form-label" for="stepupPassword">Kata Sandi Administrator</label>
                            <div class="pw-field-wrap">
                                <input type="password" class="form-control" id="stepupPassword" name="password" required autocomplete="current-password" placeholder="Masukkan kata sandi saat ini">
                                <button type="button" class="pw-eye-btn" data-pw-toggle="stepupPassword" aria-label="Tampilkan sandi">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-accent w-100 py-2">
                            <i class="bi bi-unlock-fill me-1"></i> Buka Brankas Database
                        </button>
                    </form>
                </div>
            </div>
        </div>

    <?php else: ?>
        <!-- ══════════ UNLOCKED DATABASE VAULT ══════════ -->
        <?php
            $sidecarOk      = is_array($sidecar) && ($sidecar['status'] ?? '') === 'ok';
            $activeAttempts = (int) ($sidecar['active_exam_attempts'] ?? 0);
            $diskFreeBytes  = (int) ($sidecar['disk_free_bytes'] ?? 0);
            $diskFreeGb     = $diskFreeBytes > 0 ? number_format($diskFreeBytes / 1073741824, 2) . ' GB' : 'N/A';
            $rollbacks      = is_array($sidecar['rollbacks'] ?? null) ? $sidecar['rollbacks'] : [];
        ?>

        <div class="vault-topbar">
            <div>
                <div class="vault-kicker">Pengaturan Sistem · Brankas Basis Data</div>
                <h4 class="fw-bold mb-1">Cadangan &amp; Pemulihan Terenkripsi</h4>
                <p class="text-secondary mb-0" style="font-size: 0.86rem;">
                    Arsip <code>.cbtbak</code> dilindungi enkripsi <strong>AES-256-CTR + HMAC-SHA256</strong> dan diuji pada Shadow Database sebelum diterapkan.
                </p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="chip ok" id="vaultTimerChip">
                    <span class="dot"></span>
                    <span>Terbuka · <strong class="mono" id="vaultCountdown">--:--</strong></span>
                </span>
                <form action="<?= base_url('/admin/settings/backup/lock') ?>" method="POST" class="d-inline">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-ghost btn-sm">
                        <i class="bi bi-lock-fill me-1"></i> Kunci Sekarang
                    </button>
                </form>
            </div>
        </div>

        <?php if ($sidecarError !== null): ?>
            <div class="alert alert-danger d-flex align-items-center gap-2 mb-4">
                <i class="bi bi-exclamation-octagon-fill fs-5"></i>
                <div>
                    <strong>Layanan Sidecar Backup Belum Terjangkau:</strong> <?= esc($sidecarError) ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="vault-status-strip">
            <div class="vs-tile">
                <div class="vs-label">Python Sidecar</div>
                <div class="vs-val">
                    <span class="status-dot <?= $sidecarOk ? 'online' : 'offline' ?>"></span>
                    <?= $sidecarOk ? 'Aktif & Terisolasi' : 'Tidak Terjangkau' ?>
                </div>
            </div>
            <div class="vs-tile">
                <div class="vs-label">Ujian Sedang Berjalan</div>
                <div class="vs-val">
                    <?php if ($activeAttempts === 0): ?>
                        <span class="text-success"><i class="bi bi-check-circle-fill me-1"></i>0 Peserta Aktif</span>
                    <?php else: ?>
                        <span class="text-warning"><i class="bi bi-exclamation-triangle-fill me-1"></i><?= $activeAttempts ?> Peserta Aktif</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="vs-tile">
                <div class="vs-label">Ruang Disk Tersedia</div>
                <div class="vs-val mono"><?= esc($diskFreeGb) ?></div>
            </div>
            <div class="vs-tile">
                <div class="vs-label">Isolasi Eksekusi PHP</div>
                <div class="vs-val text-success"><i class="bi bi-shield-lock-fill"></i> Non-Exec (IPC)</div>
            </div>
        </div>

        <div class="row g-4">
            <!-- ── PANEL 1: EXPORT BACKUP ── -->
            <div class="col-lg-6">
                <div class="vault-card h-100 mb-0">
                    <div class="vault-card-head">
                        <div class="vc-icon"><i class="bi bi-cloud-arrow-down-fill"></i></div>
                        <div>
                            <h6>Buat &amp; Unduh Cadangan (<code>.cbtbak</code>)</h6>
                            <p>Snapshot konsisten tanpa mengunci tabel ujian (<code>--single-transaction</code>).</p>
                        </div>
                    </div>
                    <div class="vault-card-body">
                        <form action="<?= base_url('/admin/settings/backup/export') ?>" method="POST" id="exportBackupForm" autocomplete="off">
                            <?= csrf_field() ?>

                            <div class="vault-pill-note">
                                <i class="bi bi-key-fill"></i>
                                <div>
                                    <strong>Penting bila hardisk mati:</strong> Simpan Passphrase Cadangan ini baik-baik. Anda akan membutuhkannya saat memulihkan berkas <code>.cbtbak</code> di server baru.
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label" for="exportPassphrase">Passphrase Enkripsi Cadangan</label>
                                <div class="pw-field-wrap">
                                    <input type="password" class="form-control" id="exportPassphrase" name="backup_passphrase" minlength="8" maxlength="256" required autocomplete="new-password" placeholder="Minimal 8 karakter">
                                    <button type="button" class="pw-eye-btn" data-pw-toggle="exportPassphrase" aria-label="Tampilkan passphrase">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="mb-4">
                                <label class="form-label" for="exportPassphraseConfirm">Ulangi Passphrase Cadangan</label>
                                <div class="pw-field-wrap">
                                    <input type="password" class="form-control" id="exportPassphraseConfirm" name="backup_passphrase_confirm" minlength="8" maxlength="256" required autocomplete="new-password" placeholder="Ketik ulang passphrase yang sama">
                                    <button type="button" class="pw-eye-btn" data-pw-toggle="exportPassphraseConfirm" aria-label="Tampilkan konfirmasi passphrase">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-accent w-100 py-2" id="btnExportBackup" <?= ! $sidecarOk ? 'disabled' : '' ?>>
                                <i class="bi bi-download me-1"></i> Buat &amp; Unduh Cadangan Terenkripsi
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- ── PANEL 2: ATOMIC SHADOW-DB RESTORE ── -->
            <div class="col-lg-6">
                <div class="vault-card h-100 mb-0">
                    <div class="vault-card-head">
                        <div class="vc-icon danger"><i class="bi bi-cloud-arrow-up-fill"></i></div>
                        <div>
                            <h6>Pulihkan Basis Data dari <code>.cbtbak</code></h6>
                            <p>Verifikasi HMAC &rarr; Uji di Shadow DB &rarr; Snapshot Undo &rarr; Swap &amp; Flush Redis.</p>
                        </div>
                    </div>
                    <div class="vault-card-body">
                        <form id="restoreBackupForm" autocomplete="off">
                            <input type="hidden" id="csrfTokenInput" name="<?= esc(csrf_token()) ?>" value="<?= esc(csrf_hash()) ?>">

                            <div class="mb-3">
                                <label class="form-label" for="restoreFile">Berkas Cadangan Resmi (<code>.cbtbak</code>)</label>
                                <input type="file" class="form-control" id="restoreFile" accept=".cbtbak" required>
                                <div class="form-text">Berkas <code>.sql</code> mentah ditolak otomatis demi mencegah injeksi SQL.</div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label" for="restorePassphrase">Passphrase Dekripsi Cadangan</label>
                                <div class="pw-field-wrap">
                                    <input type="password" class="form-control" id="restorePassphrase" minlength="8" maxlength="256" required autocomplete="off" placeholder="Masukkan passphrase saat cadangan dibuat">
                                    <button type="button" class="pw-eye-btn" data-pw-toggle="restorePassphrase" aria-label="Tampilkan passphrase">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                            </div>

                            <?php if ($activeAttempts > 0): ?>
                                <div class="alert alert-warning py-2 px-3 mb-3" style="font-size: 0.8rem;">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input" type="checkbox" id="forceAbortActive" value="1">
                                        <label class="form-check-label fw-semibold" for="forceAbortActive">
                                            Paksa pulihkan meskipun ada <?= $activeAttempts ?> peserta sedang mengerjakan ujian
                                        </label>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <div class="form-check mb-4">
                                <input class="form-check-input" type="checkbox" id="confirmReplace" value="1" required>
                                <label class="form-check-label" for="confirmReplace" style="font-size: 0.82rem;">
                                    Saya memahami seluruh data saat ini akan digantikan oleh isi cadangan ini (snapshot cadangan darurat dibuat otomatis sebelum penggantian).
                                </label>
                            </div>

                            <button type="submit" class="btn btn-danger w-100 py-2" id="btnRestoreBackup" <?= ! $sidecarOk ? 'disabled' : '' ?>>
                                <i class="bi bi-arrow-repeat me-1"></i> Verifikasi &amp; Pulihkan Basis Data
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- ── PANEL 3: AUTO PRE-RESTORE SNAPSHOTS ── -->
        <div class="vault-card mt-4">
            <div class="vault-card-head">
                <div class="vc-icon info"><i class="bi bi-clock-history"></i></div>
                <div>
                    <h6>Titik Pemulihan Otomatis (Pre-Restore Snapshots)</h6>
                    <p>Dibuat otomatis tepat sebelum setiap pemulihan menggunakan passphrase yang sama (maksimal 3 terbaru disimpan di server).</p>
                </div>
            </div>
            <div class="vault-card-body p-0">
                <?php if (empty($rollbacks)): ?>
                    <div class="p-4 text-center text-secondary" style="font-size: 0.86rem;">
                        Belum ada snapshot pra-pemulihan lokal di server ini.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th>Nama Berkas Snapshot</th>
                                    <th>Waktu Dibuat</th>
                                    <th>Ukuran</th>
                                    <th class="text-end">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rollbacks as $rb): ?>
                                    <tr>
                                        <td class="mono" style="font-size: 0.82rem;"><?= esc($rb['filename']) ?></td>
                                        <td style="font-size: 0.84rem;"><?= esc(date('d M Y · H:i:s', (int) $rb['created_at'])) ?></td>
                                        <td class="mono" style="font-size: 0.82rem;"><?= esc(number_format(((int) $rb['size_bytes']) / 1024, 1)) ?> KB</td>
                                        <td class="text-end">
                                            <div class="d-inline-flex gap-2">
                                                <a href="<?= base_url('/admin/settings/backup/rollback/' . rawurlencode((string) $rb['filename'])) ?>" class="btn btn-ghost btn-sm">
                                                    <i class="bi bi-download me-1"></i> Unduh
                                                </a>
                                                <button type="button" class="btn btn-outline-primary btn-sm btn-restore-snapshot" data-filename="<?= esc($rb['filename']) ?>">
                                                    <i class="bi bi-arrow-counterclockwise me-1"></i> Pulihkan
                                                </button>
                                                <form action="<?= base_url('/admin/settings/backup/rollback/delete') ?>" method="POST" class="d-inline form-delete-rb">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="filename" value="<?= esc($rb['filename']) ?>">
                                                    <button type="submit" class="btn btn-danger-soft btn-sm" title="Hapus snapshot">
                                                        <i class="bi bi-trash3"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ── NON-DISMISSIBLE LIVE RESTORE MODAL ── -->
        <div class="modal fade" id="restoreProgressModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h6 class="modal-title fw-bold" id="restoreModalTitle">
                            <span class="spinner-border spinner-border-sm text-primary me-2" id="restoreModalSpinner"></span>
                            Memproses Pemulihan Basis Data
                        </h6>
                    </div>
                    <div class="modal-body">
                        <div class="progress mb-3" style="height: 10px;">
                            <div class="progress-bar progress-bar-striped progress-bar-animated" id="restoreProgressBar" role="progressbar" style="width: 5%"></div>
                        </div>
                        <p class="fw-semibold mb-3" id="restoreStatusMsg" style="font-size: 0.88rem;">Mengunggah berkas cadangan...</p>

                        <div id="restorePhaseList" class="border-top pt-2">
                            <div class="phase-step" data-phase="uploading"><i class="bi bi-circle"></i> <span>1. Unggah arsip terenkripsi (<code>.cbtbak</code>)</span></div>
                            <div class="phase-step" data-phase="verifying"><i class="bi bi-circle"></i> <span>2. Verifikasi segel kriptografi HMAC &amp; dekripsi</span></div>
                            <div class="phase-step" data-phase="staging_import"><i class="bi bi-circle"></i> <span>3. Uji impor penuh pada Shadow Database</span></div>
                            <div class="phase-step" data-phase="snapshot"><i class="bi bi-circle"></i> <span>4. Simpan titik pemulihan darurat (Undo Point)</span></div>
                            <div class="phase-step" data-phase="applying"><i class="bi bi-circle"></i> <span>5. Terapkan basis data &amp; sinkronkan Redis</span></div>
                        </div>
                    </div>
                    <div class="modal-footer d-none" id="restoreModalFooter">
                        <button type="button" class="btn btn-ghost" data-bs-dismiss="modal">Tutup</button>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function() {
    // Password eye toggles
    document.querySelectorAll('[data-pw-toggle]').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const input = document.getElementById(this.getAttribute('data-pw-toggle'));
            if (!input) return;
            const icon = this.querySelector('i');
            if (input.type === 'password') {
                input.type = 'text';
                if (icon) icon.className = 'bi bi-eye-slash';
            } else {
                input.type = 'password';
                if (icon) icon.className = 'bi bi-eye';
            }
        });
    });

    <?php if ($unlocked): ?>
    // Live Step-Up Vault Countdown
    let remaining = <?= (int) $remainingSeconds ?>;
    const countdownEl = document.getElementById('vaultCountdown');
    function renderCountdown() {
        if (!countdownEl) return;
        const m = String(Math.floor(remaining / 60)).padStart(2, '0');
        const s = String(remaining % 60).padStart(2, '0');
        countdownEl.textContent = m + ':' + s;
        if (remaining <= 0) {
            window.location.reload();
            return;
        }
        remaining--;
    }
    renderCountdown();
    const vaultInterval = setInterval(renderCountdown, 1000);

    // Validate export passphrase match client-side
    const exportForm = document.getElementById('exportBackupForm');
    exportForm?.addEventListener('submit', function(e) {
        const p1 = document.getElementById('exportPassphrase').value;
        const p2 = document.getElementById('exportPassphraseConfirm').value;
        if (p1 !== p2) {
            e.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: 'Passphrase Tidak Cocok',
                text: 'Pastikan kedua kolom passphrase cadangan berisi teks yang persis sama.',
                confirmButtonColor: '#0e8a6b'
            });
            return;
        }
        const btn = document.getElementById('btnExportBackup');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Mengenkripsi & Mengunduh...';
            setTimeout(function() {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-download me-1"></i> Buat & Unduh Cadangan Terenkripsi';
            }, 8000);
        }
    });

    // Confirm rollback delete
    document.querySelectorAll('.form-delete-rb').forEach(function(f) {
        f.addEventListener('submit', function(e) {
            e.preventDefault();
            Swal.fire({
                title: 'Hapus Snapshot Ini?',
                text: 'Berkas titik pemulihan lokal ini akan dihapus dari disk server.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, hapus',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#d64550'
            }).then(function(res) {
                if (res.isConfirmed) f.submit();
            });
        });
    });

    // Restore Progress Modal Helpers
    const csrfTokenName = '<?= esc(csrf_token()) ?>';
    let currentCsrf = document.getElementById('csrfTokenInput')?.value || '<?= esc(csrf_hash()) ?>';
    const modalEl = document.getElementById('restoreProgressModal');
    const progressBar = document.getElementById('restoreProgressBar');
    const statusMsg = document.getElementById('restoreStatusMsg');
    const modalFooter = document.getElementById('restoreModalFooter');
    const modalSpinner = document.getElementById('restoreModalSpinner');

    const phaseOrder = ['uploading', 'verifying', 'staging_import', 'snapshot', 'applying'];
    function setPhaseState(currentPhase, failed) {
        let normalized = currentPhase;
        if (currentPhase === 'guard_check') normalized = 'verifying';
        if (currentPhase === 'flushing_cache' || currentPhase === 'completed') normalized = 'applying';

        const activeIdx = phaseOrder.indexOf(normalized);
        document.querySelectorAll('#restorePhaseList .phase-step').forEach(function(row) {
            const p = row.getAttribute('data-phase');
            const idx = phaseOrder.indexOf(p);
            const icon = row.querySelector('i');
            row.classList.remove('active', 'done', 'failed');
            if (currentPhase === 'completed') {
                row.classList.add('done');
                if (icon) icon.className = 'bi bi-check-circle-fill';
            } else if (idx < activeIdx) {
                row.classList.add('done');
                if (icon) icon.className = 'bi bi-check-circle-fill';
            } else if (idx === activeIdx) {
                if (failed) {
                    row.classList.add('failed');
                    if (icon) icon.className = 'bi bi-x-circle-fill';
                } else {
                    row.classList.add('active');
                    if (icon) icon.className = 'bi bi-arrow-right-circle-fill';
                }
            } else {
                if (icon) icon.className = 'bi bi-circle';
            }
        });
    }

    async function uploadArchiveInChunks(file) {
        const CHUNK_SIZE = 4 * 1024 * 1024; // 4 MiB chunks (Cloudflare & Nginx friendly)
        const totalChunks = Math.max(1, Math.ceil(file.size / CHUNK_SIZE));
        let uploadId = '';

        for (let idx = 0; idx < totalChunks; idx++) {
            const start = idx * CHUNK_SIZE;
            const end = Math.min(file.size, start + CHUNK_SIZE);
            const blob = file.slice(start, end);

            const pct = Math.round(((idx) / totalChunks) * 18) + 2;
            progressBar.style.width = pct + '%';
            statusMsg.textContent = 'Mengunggah berkas cadangan (' + Math.round((end / file.size) * 100) + '%)...';

            const fd = new FormData();
            fd.append(csrfTokenName, currentCsrf);
            fd.append('chunk_index', String(idx));
            fd.append('total_chunks', String(totalChunks));
            fd.append('total_size', String(file.size));
            fd.append('upload_id', uploadId);
            fd.append('chunk', blob, 'chunk.bin');

            const resp = await fetch('<?= base_url('/admin/settings/backup/upload-chunk') ?>', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: fd
            });

            const data = await resp.json().catch(() => ({}));
            if (data.csrf_hash) currentCsrf = data.csrf_hash;
            if (!resp.ok || data.status !== 'ok') {
                throw new Error(data.message || ('Gagal mengunggah berkas (HTTP ' + resp.status + ')'));
            }
            uploadId = data.upload_id;
        }
        return uploadId;
    }

    function pollRestoreJob(jobId, pollToken) {
        clearInterval(vaultInterval); // pause vault auto-reload while restore is running
        const timer = setInterval(async function() {
            try {
                const resp = await fetch('<?= base_url('/admin/backup-restore-status') ?>/' + encodeURIComponent(jobId), {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-Restore-Poll-Token': pollToken
                    }
                });
                const data = await resp.json().catch(() => null);
                if (!data || data.status !== 'ok') return;

                progressBar.style.width = Math.max(20, Number(data.progress || 20)) + '%';
                statusMsg.textContent = data.message || 'Memproses...';

                if (data.state === 'completed') {
                    clearInterval(timer);
                    setPhaseState('completed', false);
                    progressBar.classList.remove('progress-bar-animated');
                    progressBar.classList.add('bg-success');
                    if (modalSpinner) modalSpinner.classList.add('d-none');
                    setTimeout(function() {
                        window.location.href = data.redirect || '<?= base_url('/login') ?>';
                    }, 1500);
                } else if (data.state === 'failed') {
                    clearInterval(timer);
                    setPhaseState(data.phase || 'verifying', true);
                    progressBar.classList.remove('progress-bar-animated');
                    progressBar.classList.add('bg-danger');
                    if (modalSpinner) modalSpinner.classList.add('d-none');
                    modalFooter.classList.remove('d-none');
                } else {
                    setPhaseState(data.phase || 'verifying', false);
                }
            } catch (e) {
                // Transient network blip during swap — keep polling
            }
        }, 1200);
    }

    async function executeRestoreFlow(options) {
        const bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modalFooter.classList.add('d-none');
        if (modalSpinner) modalSpinner.classList.remove('d-none');
        progressBar.className = 'progress-bar progress-bar-striped progress-bar-animated';
        progressBar.style.width = '5%';
        let activeStage = 'uploading';
        setPhaseState('uploading', false);
        bsModal.show();

        try {
            let uploadId = '';
            if (options.file) {
                uploadId = await uploadArchiveInChunks(options.file);
            }

            activeStage = 'verifying';
            setPhaseState('verifying', false);
            progressBar.style.width = '20%';
            statusMsg.textContent = 'Memverifikasi tanda tangan kriptografi & passphrase...';

            const formData = new URLSearchParams();
            formData.set(csrfTokenName, currentCsrf);
            formData.set('restore_passphrase', options.passphrase);
            formData.set('confirm_replace', '1');
            formData.set('force_abort_active', options.forceAbort ? '1' : '0');
            if (options.sourceRollback) {
                formData.set('source_rollback', options.sourceRollback);
            } else {
                formData.set('upload_id', uploadId);
            }

            const startResp = await fetch('<?= base_url('/admin/settings/backup/restore') ?>', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': currentCsrf
                },
                body: formData.toString()
            });

            const startData = await startResp.json().catch(() => ({}));
            if (startData.csrf_hash) currentCsrf = startData.csrf_hash;

            if (!startResp.ok || startData.status !== 'accepted') {
                throw new Error(startData.message || 'Pemulihan ditolak.');
            }

            pollRestoreJob(startData.job_id, startData.poll_token);
        } catch (err) {
            setPhaseState(activeStage, true);
            progressBar.classList.remove('progress-bar-animated');
            progressBar.classList.add('bg-danger');
            statusMsg.textContent = err.message || 'Terjadi kesalahan saat memulai pemulihan.';
            if (modalSpinner) modalSpinner.classList.add('d-none');
            modalFooter.classList.remove('d-none');
        }
    }

    // Main Restore Form Submit
    document.getElementById('restoreBackupForm')?.addEventListener('submit', function(e) {
        e.preventDefault();
        const fileInput = document.getElementById('restoreFile');
        const passInput = document.getElementById('restorePassphrase');
        const confirmChk = document.getElementById('confirmReplace');
        const forceChk = document.getElementById('forceAbortActive');

        if (!fileInput.files || !fileInput.files[0]) {
            Swal.fire({ icon: 'warning', title: 'Pilih Berkas', text: 'Silakan pilih berkas .cbtbak terlebih dahulu.' });
            return;
        }
        if (!confirmChk.checked) return;

        Swal.fire({
            title: 'Mulai Pemulihan Basis Data?',
            html: 'Arsip akan diuji terlebih dahulu di <strong>Shadow Database</strong>. Jika valid, data saat ini akan disalin ke titik pemulihan darurat lalu digantikan.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, Verifikasi & Pulihkan',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#d64550'
        }).then(function(res) {
            if (res.isConfirmed) {
                executeRestoreFlow({
                    file: fileInput.files[0],
                    passphrase: passInput.value,
                    forceAbort: !!(forceChk && forceChk.checked),
                    sourceRollback: ''
                });
            }
        });
    });

    // Restore from local Pre-Restore Snapshot
    document.querySelectorAll('.btn-restore-snapshot').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const fname = this.getAttribute('data-filename');
            Swal.fire({
                title: 'Pulihkan dari Snapshot Ini?',
                html: '<p class="mb-2" style="font-size:0.86rem;">Masukkan passphrase enkripsi untuk membuka <code>' + fname + '</code>:</p>',
                input: 'password',
                inputPlaceholder: 'Passphrase cadangan (min. 8 karakter)',
                inputAttributes: { autocapitalize: 'off', autocorrect: 'off' },
                showCancelButton: true,
                confirmButtonText: 'Verifikasi & Pulihkan',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#0e8a6b',
                preConfirm: (val) => {
                    if (!val || val.length < 8) {
                        Swal.showValidationMessage('Passphrase minimal 8 karakter');
                    }
                    return val;
                }
            }).then(function(res) {
                if (res.isConfirmed && res.value) {
                    const forceChk = document.getElementById('forceAbortActive');
                    executeRestoreFlow({
                        file: null,
                        passphrase: res.value,
                        forceAbort: !!(forceChk && forceChk.checked),
                        sourceRollback: fname
                    });
                }
            });
        });
    });
    <?php endif; ?>
})();
</script>
<?= $this->endSection() ?>
