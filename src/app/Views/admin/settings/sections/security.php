<?php
$cheatLogoPath   = settingVal($groupedSettings, 'security', 'anti_cheat_logo');
$envGate         = \App\Libraries\EnvironmentGate::resolve();
$installerLocked = ($envGate['state'] === \App\Libraries\EnvironmentGate::STATE_LOCKED_READY);
?>
<div class="pane-head">
    <div class="pane-kicker">Keamanan</div>
    <h4 class="pane-title">Keamanan &amp; Anti-Cheat</h4>
    <p class="pane-desc">Proteksi ujian dari kecurangan, pembatasan login, dan kontrol akses ke sistem.</p>
</div>

<div class="s-panel">
    <div class="s-panel-head">
        <div class="ph-icon"><i class="bi bi-shield-check"></i></div>
        <div>
            <h6>Proteksi Dasar</h6>
            <p>Lapisan pertama pengamanan sesi ujian.</p>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="antiCheatToggle">Deteksi Kecurangan Sederhana</label>
            <p class="s-desc">Kunci halaman ujian jika peserta berpindah tab/aplikasi lain atau keluar dari mode fullscreen.</p>
        </div>
        <div class="s-ctrl">
            <label class="toggle">
                <input type="checkbox" id="antiCheatToggle" name="settings[anti_cheat_enabled]" value="1" <?= settingChecked($groupedSettings, 'security', 'anti_cheat_enabled') ?>>
                <span class="track"></span>
            </label>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="multiLoginToggle">Cegah Multi-Login</label>
            <p class="s-desc">Satu akun hanya bisa login di satu perangkat. Login di tempat lain akan ditolak selama sesi aktif.</p>
        </div>
        <div class="s-ctrl">
            <label class="toggle">
                <input type="checkbox" id="multiLoginToggle" name="settings[prevent_multi_login]" value="1" <?= settingChecked($groupedSettings, 'security', 'prevent_multi_login') ?>>
                <span class="track"></span>
            </label>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="sessionMatchIpToggle">Cocokkan Alamat IP Sesi</label>
            <p class="s-desc">Menolak cookie sesi jika IP berubah di tengah sesi. Default nonaktif karena Cloudflare (IPv4/IPv6) dan data seluler/CGNAT sering mengubah IP klien; aktifkan hanya di LAN tertutup dengan IP statis.</p>
        </div>
        <div class="s-ctrl">
            <label class="toggle">
                <input type="checkbox" id="sessionMatchIpToggle" name="settings[session_match_ip]" value="1" <?= !empty($sessionMatchIpActive) ? 'checked' : '' ?>>
                <span class="track"></span>
            </label>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="forceLogoutToggle">Paksa Logout &amp; Kunci Akun</label>
            <p class="s-desc">Pelanggaran langsung menyebabkan logout paksa dan akun dikunci. Memerlukan reset manual oleh admin atau pengawas berwenang.</p>
        </div>
        <div class="s-ctrl">
            <label class="toggle">
                <input type="checkbox" id="forceLogoutToggle" name="settings[anti_cheat_force_logout]" value="1" <?= settingChecked($groupedSettings, 'security', 'anti_cheat_force_logout') ?>>
                <span class="track"></span>
            </label>
        </div>
    </div>
</div>

<div class="s-panel">
    <div class="s-panel-head">
        <div class="ph-icon"><i class="bi bi-person-badge"></i></div>
        <div>
            <h6>Kewenangan Pengawas (Proctor) &amp; Guru</h6>
            <p>Atur pendelegasian kontrol keamanan ujian ke Pengawas ruang dan Guru sesuai kebijakan sekolah. Pengawas yang ditugaskan ke grup/ruang tertentu otomatis hanya dapat menindak siswa di ruangnya.</p>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="allowProctorForceFinishToggle">Izinkan Pengawas Paksa Kumpul Ujian</label>
            <p class="s-desc">Default aktif. Pengawas dapat memaksa kumpul ujian <strong>per peserta</strong> (wajib konfirmasi &amp; alasan, tanpa tombol massal). Admin tetap dapat membatalkan (Undo) bila terjadi salah klik.</p>
        </div>
        <div class="s-ctrl">
            <label class="toggle">
                <input type="checkbox" id="allowProctorForceFinishToggle" name="settings[allow_proctor_force_finish]" value="1" <?= settingVal($groupedSettings, 'security', 'allow_proctor_force_finish', '1') == '1' ? 'checked' : '' ?>>
                <span class="track"></span>
            </label>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="allowProctorEjectToggle">Izinkan Pengawas Keluarkan (Eject) Peserta</label>
            <p class="s-desc">Default aktif. Pengawas dapat menghentikan sesi sementara (Pause / Eject) siswa di ruang yang diawasinya langsung dari Live Proctor.</p>
        </div>
        <div class="s-ctrl">
            <label class="toggle">
                <input type="checkbox" id="allowProctorEjectToggle" name="settings[allow_proctor_eject]" value="1" <?= settingVal($groupedSettings, 'security', 'allow_proctor_eject', '1') == '1' ? 'checked' : '' ?>>
                <span class="track"></span>
            </label>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="allowProctorSuspendToggle">Izinkan Pengawas Akses Menu Suspend &amp; Lock</label>
            <p class="s-desc">Default aktif. Pengawas dapat mengelola Ban/Unban akun, Reset Sesi Login, Reset Strike, dan kelola attempt siswa khusus di grup/ruang yang diawasinya.</p>
        </div>
        <div class="s-ctrl">
            <label class="toggle">
                <input type="checkbox" id="allowProctorSuspendToggle" name="settings[allow_proctor_suspend]" value="1" <?= settingVal($groupedSettings, 'security', 'allow_proctor_suspend', '1') == '1' ? 'checked' : '' ?>>
                <span class="track"></span>
            </label>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="allowProctorKioskUnlockToggle">Izinkan Pengawas Buka Kunci Perangkat Kiosk</label>
            <p class="s-desc">Default aktif. Pengawas dapat membuka blokir perangkat EXAMBRO/Kiosk yang terkunci pada ruang yang diawasinya.</p>
        </div>
        <div class="s-ctrl">
            <label class="toggle">
                <input type="checkbox" id="allowProctorKioskUnlockToggle" name="settings[allow_proctor_kiosk_unlock]" value="1" <?= settingVal($groupedSettings, 'security', 'allow_proctor_kiosk_unlock', '1') == '1' ? 'checked' : '' ?>>
                <span class="track"></span>
            </label>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="allowGuruForceFinishToggle">Izinkan Guru Paksa Kumpul Ujian</label>
            <p class="s-desc">Default nonaktif agar kewenangan Paksa Kumpul terpusat pada Pengawas &amp; Admin. Aktifkan bila sekolah ingin Guru pemilik ujian juga memiliki tombol Paksa Kumpul di Live Proctor.</p>
        </div>
        <div class="s-ctrl">
            <label class="toggle">
                <input type="checkbox" id="allowGuruForceFinishToggle" name="settings[allow_guru_force_finish]" value="1" <?= settingVal($groupedSettings, 'security', 'allow_guru_force_finish', '0') == '1' ? 'checked' : '' ?>>
                <span class="track"></span>
            </label>
        </div>
    </div>
</div>

<div class="s-panel" id="acPanel">
    <div class="s-panel-head">
        <div class="ph-icon"><i class="bi bi-sliders2"></i></div>
        <div>
            <h6>Konfigurasi Anti-Cheat</h6>
            <p>Toleransi, penalti, dan pesan yang ditampilkan saat pelanggaran.</p>
        </div>
    </div>
    <div class="s-row">
        <div class="s-grid-2 w-100">
            <div class="s-field">
                <label for="maxStrikes">Toleransi Pelanggaran</label>
                <input type="number" class="form-control" id="maxStrikes" name="settings[max_cheat_strikes]" value="<?= esc(settingVal($groupedSettings, 'security', 'max_cheat_strikes', '2')) ?>" min="1" max="10">
            </div>
            <div class="s-field">
                <label for="suspendTimer">Waktu Suspend</label>
                <div class="s-unit">
                    <input type="number" class="form-control" id="suspendTimer" name="settings[suspend_timer_seconds]" value="<?= esc(settingVal($groupedSettings, 'security', 'suspend_timer_seconds', '180')) ?>" min="10" max="600">
                    <span class="unit">detik</span>
                </div>
            </div>
        </div>
    </div>
    <div class="s-row stack">
        <div class="s-grid-2 w-100">
            <div class="s-field">
                <label for="antiCheatTitle">Judul Peringatan</label>
                <input type="text" class="form-control" id="antiCheatTitle" name="settings[anti_cheat_title]" value="<?= esc(settingVal($groupedSettings, 'security', 'anti_cheat_title', 'Maaf ya')) ?>">
            </div>
            <div class="s-field">
                <label for="antiCheatMessage">Isi Pesan</label>
                <input type="text" class="form-control" id="antiCheatMessage" name="settings[anti_cheat_message]" value="<?= esc(settingVal($groupedSettings, 'security', 'anti_cheat_message', 'Halaman ujian sementara waktu ditutup karena kami mendeteksi adanya pelanggaran pada akun Anda. Halaman ujian akan kembali terbuka setelah hitungan mundur selesai.')) ?>">
            </div>
        </div>
    </div>
    <div class="s-row" data-asset-tile="anti_cheat_logo">
        <div class="s-main">
            <label class="s-label">Logo Peringatan (SVG)</label>
            <p class="s-desc">Logo SVG yang tampil di atas pesan peringatan kecurangan. Maksimal 1MB.</p>
        </div>
        <div class="s-ctrl flex-wrap">
            <?php if ($cheatLogoPath): ?>
                <div class="ac-logo-preview">
                    <img src="<?= base_url($cheatLogoPath) ?>" alt="Logo peringatan" style="max-height: 44px;">
                </div>
                <input type="hidden" name="remove_assets[anti_cheat_logo]" value="0" class="js-remove-asset-input">
                <button type="button" class="btn btn-sm btn-outline-danger js-remove-asset-btn" title="Hapus Logo Peringatan">
                    <i class="bi bi-trash3" aria-hidden="true"></i> Hapus
                </button>
            <?php endif; ?>
            <input type="file" class="form-control form-control-sm" name="anti_cheat_logo" accept="image/svg+xml" style="max-width: 240px;">
        </div>
    </div>
</div>

<div class="s-panel">
    <div class="s-panel-head">
        <div class="ph-icon"><i class="bi bi-people"></i></div>
        <div>
            <h6>Kapasitas, Antrean &amp; Pembatasan Login</h6>
            <p>Manajemen beban server serta perlindungan brute-force saat login.</p>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="maxConcurrentSlots">Maksimal Slot Ujian</label>
            <p class="s-desc">Batas jumlah user login bersamaan sebelum peserta baru masuk ruang antrean.</p>
        </div>
        <div class="s-ctrl">
            <div class="s-unit">
                <input type="number" class="form-control text-center" id="maxConcurrentSlots" name="settings[max_concurrent_connections]" value="<?= esc(settingVal($groupedSettings, 'security', 'max_concurrent_connections', '1000')) ?>" min="1" max="10000" style="width: 120px;">
                <span class="unit">user</span>
            </div>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="maxLoginAttempts">Maksimal Salah Password per Akun</label>
            <p class="s-desc">Jumlah kegagalan login berturut-turut sebelum akun dikunci sementara. Default 5.</p>
        </div>
        <div class="s-ctrl">
            <div class="s-unit">
                <input type="number" class="form-control text-center" id="maxLoginAttempts" name="settings[max_login_attempts]" value="<?= esc(settingVal($groupedSettings, 'security', 'max_login_attempts', '5')) ?>" min="1" max="50" style="width: 120px;">
                <span class="unit">kali</span>
            </div>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="lockoutDuration">Durasi Kunci Akun</label>
            <p class="s-desc">Lama waktu akun terkunci otomatis setelah melewati batas salah password. Default 15 menit.</p>
        </div>
        <div class="s-ctrl">
            <div class="s-unit">
                <input type="number" class="form-control text-center" id="lockoutDuration" name="settings[lockout_duration]" value="<?= esc(settingVal($groupedSettings, 'security', 'lockout_duration', '15')) ?>" min="1" max="1440" style="width: 120px;">
                <span class="unit">menit</span>
            </div>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="loginPairMaxAttempts">Batas Percobaan Login per Kombinasi Akun + IP</label>
            <p class="s-desc">Batas gagal login untuk pasangan <em>username + IP</em> dalam 15 menit (throttle lapis kedua). Default 10.</p>
        </div>
        <div class="s-ctrl">
            <div class="s-unit">
                <input type="number" class="form-control text-center" id="loginPairMaxAttempts" name="settings[login_pair_max_attempts]" value="<?= esc(settingVal($groupedSettings, 'security', 'login_pair_max_attempts', '10')) ?>" min="3" max="500" style="width: 120px;">
                <span class="unit">/ 15 mnt</span>
            </div>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="loginIpMaxAttempts">Batas Percobaan Login per IP</label>
            <p class="s-desc">Percobaan login gagal per koneksi dalam 15 menit sebelum diblokir sementara. Naikkan untuk sekolah ber-CGNAT (banyak siswa satu IP publik). Default 50.</p>
        </div>
        <div class="s-ctrl">
            <div class="s-unit">
                <input type="number" class="form-control text-center" id="loginIpMaxAttempts" name="settings[login_ip_max_attempts]" value="<?= esc(settingVal($groupedSettings, 'security', 'login_ip_max_attempts', '50')) ?>" min="5" max="10000" style="width: 120px;">
                <span class="unit">/ 15 mnt</span>
            </div>
        </div>
    </div>

    <div class="s-row stack">
        <label class="s-label" for="queueMessage">Pesan Antrean Slot</label>
        <p class="s-desc mt-0">Pesan yang tampil pada peserta yang sedang menunggu slot kosong.</p>
        <input type="text" class="form-control" id="queueMessage" name="settings[queue_waiting_message]" value="<?= esc(settingVal($groupedSettings, 'security', 'queue_waiting_message', 'Server sedang penuh. Anda berada dalam antrean. Mohon tunggu tanpa menutup halaman ini.')) ?>">
    </div>
</div>

<div class="s-panel">
    <div class="s-panel-head">
        <div class="ph-icon"><i class="bi bi-tools"></i></div>
        <div>
            <h6>Akses Sistem</h6>
            <p>Kunci akses teknis dan mode pemeliharaan.</p>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <span class="s-label">Kunci Akses Web Installer</span>
            <p class="s-desc">Dikunci otomatis melalui CLI <code>./scripts/cbt.sh</code> demi keamanan berkas <code>.env</code> read-only di container.</p>
        </div>
        <div class="s-ctrl">
            <span class="chip <?= $installerLocked ? 'ok' : 'warn' ?>">
                <span class="dot"></span>
                <?= $installerLocked ? 'Terkunci (Aktif)' : 'Belum Terkunci' ?>
            </span>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="maintenanceToggle">Aktifkan Mode Maintenance</label>
            <p class="s-desc">Semua siswa dialihkan ke halaman maintenance. Admin tetap bisa login normal.</p>
        </div>
        <div class="s-ctrl">
            <label class="toggle">
                <input type="checkbox" id="maintenanceToggle" name="settings[maintenance_mode]" value="1" <?= settingChecked($groupedSettings, 'security', 'maintenance_mode') ?>>
                <span class="track"></span>
            </label>
        </div>
    </div>
    <div class="s-row stack" id="maintenanceMsgRow" style="display: none;">
        <label class="s-label" for="maintenanceMessage">Pesan Maintenance</label>
        <textarea class="form-control" id="maintenanceMessage" name="settings[maintenance_message]" rows="2" placeholder="Sistem sedang dalam pemeliharaan. Silakan coba lagi nanti."><?= esc(settingVal($groupedSettings, 'security', 'maintenance_message', 'Sistem sedang dalam pemeliharaan. Silakan coba lagi beberapa saat lagi.')) ?></textarea>
    </div>
</div>
