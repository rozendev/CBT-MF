<?php
$tzLabelMap = [
    'Asia/Jakarta'  => 'WIB (Asia/Jakarta)',
    'Asia/Makassar' => 'WITA (Asia/Makassar)',
    'Asia/Jayapura' => 'WIT (Asia/Jayapura)',
];
$runtimeTz      = (string) ($runtimeTimezone ?? (config('App')->appTimezone ?: date_default_timezone_get()));
$runtimeTzLabel = $tzLabelMap[$runtimeTz] ?? $runtimeTz;
?>
<div class="pane-head">
    <div class="pane-kicker">Website</div>
    <h4 class="pane-title">Pengaturan Website</h4>
    <p class="pane-desc">Identitas aplikasi dan institusi yang tampil di header, tab browser, dan footer.</p>
</div>

<div class="s-panel">
    <div class="s-panel-head">
        <div class="ph-icon"><i class="bi bi-building"></i></div>
        <div>
            <h6>Identitas Aplikasi</h6>
            <p>Informasi dasar yang ditampilkan ke seluruh pengguna.</p>
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="appName">Nama Aplikasi</label>
            <p class="s-desc">Tampil di header halaman, tab browser, dan logo sidebar.</p>
        </div>
        <div class="s-ctrl">
            <input type="text" class="form-control" id="appName" name="settings[app_name]" value="<?= esc(settingVal($groupedSettings, 'general', 'app_name', 'CBT-MF')) ?>" maxlength="60">
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="appDesc">Deskripsi Aplikasi</label>
            <p class="s-desc">Penjelasan singkat tentang sistem, muncul di footer halaman.</p>
        </div>
        <div class="s-ctrl">
            <input type="text" class="form-control" id="appDesc" name="settings[app_description]" value="<?= esc(settingVal($groupedSettings, 'general', 'app_description', 'Aplikasi Ujian Berbasis Komputer (CBT)')) ?>" maxlength="120">
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <label class="s-label" for="siteAuthor">Nama Institusi / Penyelenggara</label>
            <p class="s-desc">Nama lembaga penyelenggara untuk hak cipta di footer, kartu peserta, dan laporan.</p>
        </div>
        <div class="s-ctrl">
            <input type="text" class="form-control" id="siteAuthor" name="settings[site_author]" value="<?= esc(settingVal($groupedSettings, 'general', 'site_author', 'Sekolah/Lembaga')) ?>" maxlength="80">
        </div>
    </div>
    <div class="s-row">
        <div class="s-main">
            <span class="s-label">Zona Waktu Server</span>
            <p class="s-desc">Mengikuti konfigurasi <code>APP_TIMEZONE</code> pada berkas <code>.env</code> / server agar jadwal dan timestamp ujian aktif tidak bergeser mendadak. Ubah melalui <code>.env</code> bila perlu mengganti zona waktu.</p>
        </div>
        <div class="s-ctrl">
            <span class="chip" title="Konfigurasi aktif dari APP_TIMEZONE">
                <i class="bi bi-clock" aria-hidden="true"></i>
                <?= esc($runtimeTzLabel) ?>
            </span>
        </div>
    </div>
</div>
