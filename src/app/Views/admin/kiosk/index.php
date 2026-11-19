<?= $this->extend('layouts/admin') ?>

<?= $this->section('title') ?>Integrasi EXAMBRO<?= $this->endSection() ?>

<?php
if (!function_exists('kioskSettingVal')) {
    function kioskSettingVal(array $settings, string $key, string $default = ''): string {
        return isset($settings[$key]) ? (string)$settings[$key]['value'] : $default;
    }
}
if (!function_exists('kioskSettingChecked')) {
    function kioskSettingChecked(array $settings, string $key, bool $default = true): bool {
        if (!isset($settings[$key])) return $default;
        $val = (string)$settings[$key]['value'];
        return $val === '1' || strtolower($val) === 'true';
    }
}
?>

<?= $this->section('content') ?>

<div class="page-header d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <div class="pane-kicker text-primary fw-bold text-uppercase fs-7 tracking-wider mb-1">
            <i class="bi bi-phone me-1"></i> Client Encapsulation &amp; Anti-Cheat
        </div>
        <h3 class="mb-1 fw-extrabold text-dark">Integrasi EXAMBRO</h3>
        <p class="text-muted mb-0">Manajemen konfigurasi enkapsulasi, sirine alarm, dan kata sandi pengawas untuk aplikasi pengunci layar HP siswa (BYOD).</p>
    </div>
    <?php if (!empty($apkInfo)): ?>
        <div>
            <a href="<?= base_url('/admin/kiosk/download-apk') ?>" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-2">
                <i class="bi bi-download"></i>
                <span>Unduh APK (<?= esc($apkInfo['filename']) ?>, <?= number_format(($apkInfo['size'] ?? 0) / 1048576, 2) ?> MB)</span>
            </a>
        </div>
    <?php endif; ?>
</div>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success alert-dismissible fade show shadow-sm border-0 mb-4" role="alert">
        <i class="bi bi-check-circle-fill me-2"></i> <?= esc(session()->getFlashdata('success')) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<?php if (session()->getFlashdata('warning')): ?>
    <div class="alert alert-warning alert-dismissible fade show shadow-sm border-0 mb-4" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= esc(session()->getFlashdata('warning')) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger alert-dismissible fade show shadow-sm border-0 mb-4" role="alert">
        <i class="bi bi-x-octagon-fill me-2"></i> <?= esc(session()->getFlashdata('error')) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<form action="<?= base_url('/admin/kiosk/update') ?>" method="post" id="kioskSettingsForm">
    <?= csrf_field() ?>

    <div class="row g-4">

        <!-- PANEL 1: SIRINE ALARM & KEAMANAN PENGAWAS -->
        <div class="col-12">
            <div class="card shadow-sm border-0 rounded-4 overflow-hidden mb-4">
                <div class="card-header bg-white border-bottom py-3 px-4 d-flex align-items-center gap-3">
                    <div class="rounded-3 bg-danger bg-opacity-10 p-2 text-danger">
                        <i class="bi bi-bell-fill fs-5"></i>
                    </div>
                    <div>
                        <h6 class="m-0 fw-bold text-dark">Sirine Alarm Darurat &amp; Password Pengawas</h6>
                        <small class="text-muted">Konfigurasi tindakan pencegahan saat siswa memaksa keluar aplikasi.</small>
                    </div>
                </div>
                <div class="card-body p-4">
                    <div class="row g-4">
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-dark" for="kioskExitPassword">
                                Password Keluar EXAMBRO <span class="text-danger">*</span>
                            </label>
                            <?php $currentExitPassword = kioskSettingVal($kioskSettings, 'kiosk_exit_password', ''); ?>
                            <input type="text" class="form-control form-control-lg" id="kioskExitPassword" 
                                   name="settings[kiosk_exit_password]" 
                                   value="<?= esc($currentExitPassword) ?>" 
                                   maxlength="32" required placeholder="Buat sandi keluar unik (min. 12 karakter, non-default)">
                            <?php if (trim((string) $currentExitPassword) === ''): ?>
                                <div class="text-danger small fw-semibold mt-2">
                                    <i class="bi bi-exclamation-triangle me-1"></i>Belum dikonfigurasi — verifikasi keluar online &amp; kode offline dinonaktifkan hingga sandi unik disimpan.
                                </div>
                            <?php endif; ?>
                            <div class="form-text mt-2">Password rahasia bagi pengawas/proctor untuk melepaskan Integrasi EXAMBRO pada HP siswa (wajib unik, tidak boleh 123456).</div>
                            <?php if (!empty($sebEnabled)): ?>
                            <div class="alert alert-warning py-2 px-3 mt-2 mb-0 small">
                                <i class="bi bi-exclamation-triangle-fill me-1"></i>
                                Mengubah <code>kiosk_exit_password</code> akan merotasi <strong>ConfigKey SEB</strong> aktif. Klien SEB yang memakai file <code>.seb</code> lama akan ditolak dengan status <code>seb_config_mismatch</code> dan wajib mengunduh/membuka ulang konfigurasi SEB terbaru.
                            </div>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-bold text-dark" for="kioskMinVersion">
                                Versi Minimum Aplikasi Android
                            </label>
                            <input type="text" class="form-control form-control-lg text-center" id="kioskMinVersion" 
                                   name="settings[kiosk_min_app_version]" 
                                   value="<?= esc(kioskSettingVal($kioskSettings, 'kiosk_min_app_version', '1.0.0')) ?>" 
                                   placeholder="1.0.0">
                            <div class="form-text mt-2">Pesan peringatan jika versi app Android siswa di bawah nilai ini.</div>
                        </div>

                        <div class="col-12"><hr class="my-2 text-muted opacity-25"></div>

                        <div class="col-md-6">
                            <div class="d-flex align-items-center justify-content-between p-3 rounded-3 border bg-light">
                                <div>
                                    <h6 class="fw-bold mb-1 text-dark">Aktifkan Sirine Alarm Darurat</h6>
                                    <p class="text-muted fs-7 mb-0">Membunyikan suara sirine keras jika siswa memaksa keluar atau salah password.</p>
                                </div>
                                <div class="form-check form-switch m-0 ms-3 fs-4">
                                    <input class="form-check-input" type="checkbox" role="switch" id="kioskSirenEnabled" 
                                           name="settings[kiosk_siren_enabled]" value="1" 
                                           <?= kioskSettingChecked($kioskSettings, 'kiosk_siren_enabled') ? 'checked' : '' ?>>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="d-flex align-items-center justify-content-between p-3 rounded-3 border bg-light">
                                <div>
                                    <h6 class="fw-bold mb-1 text-dark">Paksa Volume Maksimum (100%)</h6>
                                    <p class="text-muted fs-7 mb-0">Mengunci dan menaikkan volume media/alarm HP ke 100% saat sirine berbunyi.</p>
                                </div>
                                <div class="form-check form-switch m-0 ms-3 fs-4">
                                    <input class="form-check-input" type="checkbox" role="switch" id="kioskSirenMaxVolume" 
                                           name="settings[kiosk_siren_max_volume]" value="1" 
                                           <?= kioskSettingChecked($kioskSettings, 'kiosk_siren_max_volume') ? 'checked' : '' ?>>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- PANEL 2: ENKAPSULASI NATIVE ANDROID -->
        <div class="col-12">
            <div class="card shadow-sm border-0 rounded-4 overflow-hidden mb-4">
                <div class="card-header bg-white border-bottom py-3 px-4 d-flex align-items-center gap-3">
                    <div class="rounded-3 bg-primary bg-opacity-10 p-2 text-primary">
                        <i class="bi bi-shield-lock-fill fs-5"></i>
                    </div>
                    <div>
                        <h6 class="m-0 fw-bold text-dark">Fitur Penguncian &amp; Anti-Cheat Native</h6>
                        <small class="text-muted">Parameter proteksi sistem operasi Android saat ujian berlangsung.</small>
                    </div>
                </div>
                <div class="card-body p-4">
                    <div class="row g-4">
                        <div class="col-md-6">
                            <div class="d-flex align-items-center justify-content-between p-3 rounded-3 border">
                                <div>
                                    <h6 class="fw-bold mb-1 text-dark">Paksa Home Launcher (Layer 2)</h6>
                                    <p class="text-muted fs-7 mb-0">Mengarahkan siswa kembali ke app ujian jika menekan tombol Home.</p>
                                </div>
                                <div class="form-check form-switch m-0 ms-3 fs-4">
                                    <input class="form-check-input" type="checkbox" role="switch" id="kioskEnforceHome" 
                                           name="settings[kiosk_enforce_home_launcher]" value="1" 
                                           <?= kioskSettingChecked($kioskSettings, 'kiosk_enforce_home_launcher') ? 'checked' : '' ?>>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="d-flex align-items-center justify-content-between p-3 rounded-3 border">
                                <div>
                                    <h6 class="fw-bold mb-1 text-dark">Blokir Clipboard (Copy-Paste)</h6>
                                    <p class="text-muted fs-7 mb-0">Membersihkan papan klip otomatis saat ujian dan mengunci penempelan teks.</p>
                                </div>
                                <div class="form-check form-switch m-0 ms-3 fs-4">
                                    <input class="form-check-input" type="checkbox" role="switch" id="kioskBlockClipboard" 
                                           name="settings[kiosk_block_clipboard]" value="1" 
                                           <?= kioskSettingChecked($kioskSettings, 'kiosk_block_clipboard') ? 'checked' : '' ?>>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="d-flex align-items-center justify-content-between p-3 rounded-3 border">
                                <div>
                                    <h6 class="fw-bold mb-1 text-dark">Aktifkan Overlay Guard (Layer 4)</h6>
                                    <p class="text-muted fs-7 mb-0">Menampilkan overlay full-screen saat aplikasi terdeteksi di-background.</p>
                                </div>
                                <div class="form-check form-switch m-0 ms-3 fs-4">
                                    <input class="form-check-input" type="checkbox" role="switch" id="kioskOverlayGuard" 
                                           name="settings[kiosk_overlay_guard_enabled]" value="1" 
                                           <?= kioskSettingChecked($kioskSettings, 'kiosk_overlay_guard_enabled') ? 'checked' : '' ?>>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="d-flex align-items-center justify-content-between p-3 rounded-3 border">
                                <div>
                                    <h6 class="fw-bold mb-1 text-dark">Kode Keluar Offline</h6>
                                    <p class="text-muted fs-7 mb-0">Mengizinkan pengawas membuka kiosk dengan kode harian saat server tidak terjangkau.</p>
                                </div>
                                <div class="form-check form-switch m-0 ms-3 fs-4">
                                    <input class="form-check-input" type="checkbox" role="switch" id="kioskOfflineExit"
                                           name="settings[kiosk_offline_exit_enabled]" value="1"
                                           <?= kioskSettingChecked($kioskSettings, 'kiosk_offline_exit_enabled', false) ? 'checked' : '' ?>>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="d-flex align-items-center justify-content-between p-3 rounded-3 border">
                                <div>
                                    <h6 class="fw-bold mb-1 text-dark">Paksa Mode Jangan Ganggu</h6>
                                    <p class="text-muted fs-7 mb-0">Membungkam notifikasi dan dering selama ujian. Alarm pengawas tetap berbunyi.</p>
                                </div>
                                <div class="form-check form-switch m-0 ms-3 fs-4">
                                    <input class="form-check-input" type="checkbox" role="switch" id="kioskEnforceDnd"
                                           name="settings[kiosk_enforce_dnd]" value="1"
                                           <?= kioskSettingChecked($kioskSettings, 'kiosk_enforce_dnd') ? 'checked' : '' ?>>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="p-3 rounded-3 border">
                                <label class="form-label fw-bold text-dark mb-1" for="kioskRootStrictness">
                                    Tingkat Penanganan Root / Emulator
                                </label>
                                <select class="form-select" id="kioskRootStrictness" name="settings[kiosk_root_strictness]">
                                    <option value="warning" <?= kioskSettingVal($kioskSettings, 'kiosk_root_strictness', 'warning') === 'warning' ? 'selected' : '' ?>>
                                        Peringatan &amp; Log (Rekomendasi BYOD)
                                    </option>
                                    <option value="strict_block" <?= kioskSettingVal($kioskSettings, 'kiosk_root_strictness') === 'strict_block' ? 'selected' : '' ?>>
                                        Blokir Total Akses Ujian
                                    </option>
                                </select>
                                <div class="form-text mt-1">Tindakan jika aplikasi mendeteksi perangkat ter-root atau emulator.</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- PANEL 3: SAFE EXAM BROWSER (iPHONE / iOS) -->
        <div class="col-12">
            <div class="card shadow-sm border-0 rounded-4 overflow-hidden mb-4">
                <div class="card-header bg-white border-bottom py-3 px-4 d-flex align-items-center gap-3">
                    <div class="rounded-3 bg-info bg-opacity-10 p-2 text-info">
                        <i class="bi bi-apple fs-5"></i>
                    </div>
                    <div>
                        <h6 class="m-0 fw-bold text-dark">Safe Exam Browser (SEB) — iPhone / iOS</h6>
                        <small class="text-muted">Penguncian perangkat iPhone melalui aplikasi resmi Safe Exam Browser + Apple Assessment Mode (AAC).</small>
                    </div>
                </div>
                <div class="card-body p-4">
                    <div class="row g-4">
                        <div class="col-md-6">
                            <div class="d-flex align-items-center justify-content-between p-3 rounded-3 border bg-light">
                                <div>
                                    <h6 class="fw-bold mb-1 text-dark">Aktifkan Dukungan SEB (iOS)</h6>
                                    <p class="text-muted fs-7 mb-0">Menyediakan endpoint <code>/seb/config.seb</code> dan memverifikasi klien SEB pada ujian wajib EXAMBRO.</p>
                                </div>
                                <div class="form-check form-switch m-0 ms-3 fs-4">
                                    <input class="form-check-input" type="checkbox" role="switch" id="sebEnabled"
                                           name="settings[seb_enabled]" value="1"
                                           <?= kioskSettingChecked($kioskSettings, 'seb_enabled', false) ? 'checked' : '' ?>>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="d-flex align-items-center justify-content-between p-3 rounded-3 border">
                                <div>
                                    <h6 class="fw-bold mb-1 text-dark">Apple Assessment Mode (AAC)</h6>
                                    <p class="text-muted fs-7 mb-0">Mengaktifkan <code>mobileEnableASAM</code> agar iPhone terkunci ke satu aplikasi tanpa MDM.</p>
                                </div>
                                <div class="form-check form-switch m-0 ms-3 fs-4">
                                    <input class="form-check-input" type="checkbox" role="switch" id="sebEnableAac"
                                           name="settings[seb_enable_aac]" value="1"
                                           <?= kioskSettingChecked($kioskSettings, 'seb_enable_aac', true) ? 'checked' : '' ?>>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="d-flex align-items-center justify-content-between p-3 rounded-3 border">
                                <div>
                                    <h6 class="fw-bold mb-1 text-dark">Izinkan Fallback Safari iPhone (Transisi)</h6>
                                    <p class="text-muted fs-7 mb-0">Jika mati (rekomendasi), iPhone wajib masuk lewat SEB. Jika aktif, Safari iPhone masih lolos dengan flag pengawas.</p>
                                </div>
                                <div class="form-check form-switch m-0 ms-3 fs-4">
                                    <input class="form-check-input" type="checkbox" role="switch" id="sebAllowSafariFallback"
                                           name="settings[seb_allow_safari_fallback]" value="1"
                                           <?= kioskSettingChecked($kioskSettings, 'seb_allow_safari_fallback', false) ? 'checked' : '' ?>>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="p-3 rounded-3 border bg-light h-100">
                                <div class="small fw-bold text-dark mb-1">Tautan Peluncur &amp; Berkas Konfigurasi SEB</div>
                                <div class="small text-muted mb-2">
                                    Password keluar pengawas otomatis memakai <strong>Password Keluar EXAMBRO</strong> pada Panel 1 (plus tombol keluar otomatis setelah ujian selesai).
                                </div>
                                <?php if (!empty($sebEnabled)): ?>
                                    <div class="small mb-1">
                                        URL Institusi SEB (tanpa path):
                                        <code class="user-select-all fw-bold"><?= esc($sebInstitutionUrl ?? '') ?></code>
                                    </div>
                                    <div class="small mb-1">Launch URI: <code class="user-select-all"><?= esc($sebLaunchUrl ?? '') ?></code></div>
                                    <div class="small mb-1">Config URL: <a href="<?= esc($sebConfigUrl ?? '') ?>" target="_blank" rel="noopener"><code><?= esc($sebConfigUrl ?? '') ?></code></a></div>
                                    <div class="small mb-2">
                                        Auto-Config Client:
                                        <a href="<?= esc($sebClientSettingsUrl ?? '') ?>" target="_blank" rel="noopener"><code>/safeexambrowser/SEBClientSettings.seb</code></a>
                                        &amp;
                                        <a href="<?= esc(base_url('.well-known/SEBClientSettings.seb')) ?>" target="_blank" rel="noopener"><code>/.well-known/SEBClientSettings.seb</code></a>
                                    </div>
                                    <div class="small text-muted mb-1">
                                        Fingerprint ConfigKey Aktif:
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace user-select-all"><?= esc($sebConfigFingerprint ?? '') ?></span>
                                    </div>
                                    <div class="small text-muted">ConfigKey (SHA-256): <code class="user-select-all"><?= esc(substr((string) ($sebConfigKey ?? ''), 0, 24)) ?>...</code></div>
                                <?php else: ?>
                                    <div class="small text-warning-emphasis"><i class="bi bi-info-circle me-1"></i>Aktifkan dan simpan dukungan SEB untuk mengaktifkan endpoint konfigurasi.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- ACTION BUTTON -->
    <div class="d-flex justify-content-end mt-4">
        <button type="submit" class="btn btn-primary btn-lg px-5 shadow-sm fw-bold">
            <i class="bi bi-check2 me-2"></i> Simpan Perubahan EXAMBRO
        </button>
    </div>
</form>

<?php if (kioskSettingChecked($kioskSettings, 'kiosk_offline_exit_enabled', false)): ?>
<div class="card border-0 shadow-sm mt-4">
    <div class="card-header bg-white py-3">
        <h5 class="fw-bold mb-0 text-dark">Kode Keluar Offline</h5>
        <p class="text-muted fs-7 mb-0">Bawa daftar ini saat ujian. Kode berubah otomatis bila password pengawas diganti.</p>
    </div>
    <div class="card-body p-4">
        <?php if (!empty($passwordWeaknesses)): ?>
            <div class="alert alert-danger">
                <strong>Password pengawas lemah.</strong>
                Seluruh kekuatan kode di bawah bertumpu pada password ini, dan algoritmanya ada di dalam APK yang bisa dibongkar siapa pun.
                <ul class="mb-0 mt-2">
                    <?php foreach ($passwordWeaknesses as $reason): ?>
                        <li><?= esc($reason) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Tanggal</th><th>Kode</th></tr></thead>
                <tbody>
                <?php foreach ($offlineCodes as $i => $row): ?>
                    <tr<?= $i === 0 ? ' class="table-warning"' : '' ?>>
                        <td><?= esc($row['day']) ?><?= $i === 0 ? ' <span class="badge bg-warning text-dark">hari ini</span>' : '' ?></td>
                        <td class="fw-bold fs-5 font-monospace"><?= esc($row['code']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<?= $this->endSection() ?>
