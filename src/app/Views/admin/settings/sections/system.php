<div class="pane-head">
    <div class="pane-kicker">Sistem</div>
    <h4 class="pane-title">Sistem &amp; Maintenance</h4>
    <p class="pane-desc">Informasi server, status layanan, dan alat pemeliharaan.</p>
</div>

<div class="s-panel">
    <div class="s-panel-head">
        <div class="ph-icon"><i class="bi bi-broadcast"></i></div>
        <div>
            <h6>Real-Time</h6>
            <p>Kanal WebSocket untuk halaman ujian, EXAMBRO, dan dashboard pengawas.</p>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="websocket_url">URL WebSocket</label>
            <p class="s-desc">
                <strong>Kosongkan</strong> agar diturunkan otomatis dari alamat aplikasi.
                Isi hanya kalau server WebSocket berada di host atau path yang berbeda.
                Nilai yang dipakai saat ini:
                <code><?= esc(\App\Libraries\WebSocketUrl::resolve()) ?></code>
            </p>
        </div>
        <div class="s-ctrl">
            <input type="text" class="form-control" id="websocket_url" name="settings[websocket_url]"
                   value="<?= esc(settingVal($groupedSettings, 'system', 'websocket_url', '')) ?>"
                   placeholder="<?= esc(\App\Libraries\WebSocketUrl::derive((string) base_url())) ?>"
                   maxlength="255">
        </div>
    </div>
</div>

<div class="s-panel">
    <div class="s-panel-head">
        <div class="ph-icon"><i class="bi bi-journal-bookmark"></i></div>
        <div>
            <h6>Fitur Modular</h6>
            <p>Aktifkan modul tambahan sesuai kebutuhan sekolah. Jika dimatikan, aplikasi tetap berjalan sebagai CBT murni.</p>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="enable_learning_module">Aktifkan Modul Pembelajaran (Pengumuman, Materi &amp; Tugas)</label>
            <p class="s-desc">
                Menampilkan menu <strong>Pengumuman</strong>, <strong>Materi</strong>, dan <strong>Tugas</strong> untuk Admin/Guru serta
                <strong>Beranda Harian</strong> untuk Siswa. Lampiran dibatasi maksimal 5 MB (PDF/JPG/PNG/DOCX) dan tidak memengaruhi mode Kiosk ujian.
            </p>
        </div>
        <div class="s-ctrl">
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" id="enable_learning_module" name="settings[enable_learning_module]" value="1"
                       <?= settingVal($groupedSettings, 'system', 'enable_learning_module', '0') == '1' ? 'checked' : '' ?>>
            </div>
        </div>
    </div>
</div>

<div class="s-panel">
    <div class="s-panel-head">
        <div class="ph-icon"><i class="bi bi-speedometer2"></i></div>
        <div>
            <h6>Status Layanan</h6>
            <p>Kesehatan komponen yang menopang aplikasi.</p>
        </div>
    </div>
    <div class="s-row">
        <div class="sys-grid w-100">
            <div class="sys-tile">
                <div class="st-value" id="infoPhp"><span class="status-dot loading"></span>...</div>
                <div class="st-label"><i class="bi bi-braces"></i> PHP Version</div>
            </div>
            <div class="sys-tile">
                <div class="st-value" id="infoCi"><span class="status-dot loading"></span>...</div>
                <div class="st-label"><i class="bi bi-stack"></i> CodeIgniter</div>
            </div>
            <div class="sys-tile">
                <div class="st-value" id="infoDb"><span class="status-dot loading"></span>...</div>
                <div class="st-label"><i class="bi bi-database"></i> Database</div>
            </div>
            <div class="sys-tile">
                <div class="st-value" id="infoRedis"><span class="status-dot loading"></span>...</div>
                <div class="st-label"><i class="bi bi-lightning-charge"></i> Redis</div>
            </div>
            <div class="sys-tile">
                <div class="st-value" id="infoSessions"><span class="status-dot loading"></span>...</div>
                <div class="st-label"><i class="bi bi-people"></i> Sesi Aktif</div>
            </div>
            <div class="sys-tile">
                <div class="st-value" id="infoDisk"><span class="status-dot loading"></span>...</div>
                <div class="st-label"><i class="bi bi-hdd"></i> Disk Usage</div>
            </div>
        </div>
    </div>
</div>

<div class="s-panel">
    <div class="s-panel-head">
        <div class="ph-icon"><i class="bi bi-wrench-adjustable"></i></div>
        <div>
            <h6>Aksi Sistem</h6>
            <p>Operasi pemeliharaan yang memengaruhi seluruh aplikasi.</p>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label">Bersihkan Cache Aplikasi</label>
            <p class="s-desc">Hapus cache aplikasi CodeIgniter (termasuk cache pengaturan, dashboard, dan metadata ujian) tanpa memutus sesi login atau buffer jawaban siswa di Redis.</p>
        </div>
        <div class="s-ctrl">
            <button type="button" class="btn btn-ghost fw-semibold" id="btnClearCache">
                <i class="bi bi-trash3 me-1"></i> Bersihkan
            </button>
        </div>
    </div>
    <div class="s-row" style="border-top: 1px dashed var(--border-color);">
        <div class="s-main">
            <label class="s-label" style="color: var(--danger);">Reset Pengaturan Sistem ke Default</label>
            <p class="s-desc">Kembalikan 5 kategori Pengaturan Sistem (Website, Logo &amp; Tampilan, Ujian, Keamanan, Sistem) ke nilai awal serta hapus file upload lama. <strong>Pengaturan Kiosk / EXAMBRO &amp; SEB tidak diubah.</strong></p>
        </div>
        <div class="s-ctrl">
            <button type="button" class="btn btn-outline-danger fw-semibold" id="btnResetSettings">
                <i class="bi bi-arrow-counterclockwise me-1"></i> Reset Sistem
            </button>
        </div>
    </div>
</div>

<div class="s-panel">
    <div class="s-panel-head">
        <div class="ph-icon"><i class="bi bi-hexagon"></i></div>
        <div>
            <h6>Tentang Aplikasi</h6>
            <p>Informasi rilis dan lingkungan berjalan.</p>
        </div>
    </div>
    <div class="s-row">
        <div class="d-flex align-items-center gap-3 w-100">
            <div class="about-mark">
                <i class="bi bi-hexagon-fill" aria-hidden="true"></i>
            </div>
            <div class="s-main">
                <h6 class="fw-bold mb-1" style="font-size: 0.95rem;"><?= esc(settingVal($groupedSettings, 'general', 'app_name', 'CBT-MF')) ?></h6>
                <p class="s-desc mb-1 sp-num">Versi <?= esc(settingVal($groupedSettings, 'general', 'app_version', '2.0.0')) ?> &middot; PHP <?= PHP_VERSION ?> &middot; CodeIgniter <?= \CodeIgniter\CodeIgniter::CI_VERSION ?></p>
                <p class="s-desc mb-0">Aplikasi ujian berbasis komputer dengan fitur bank soal, anti-cheat, dan scoring otomatis.</p>
            </div>
        </div>
    </div>
</div>
