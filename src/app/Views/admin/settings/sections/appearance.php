<?php
$logoPath    = settingVal($groupedSettings, 'logo', 'app_logo');
$faviconPath = settingVal($groupedSettings, 'logo', 'app_favicon');
$bgPath      = settingVal($groupedSettings, 'logo', 'login_background');
$pColor      = settingVal($groupedSettings, 'logo', 'primary_color', '#0d6efd');
$sColor      = settingVal($groupedSettings, 'logo', 'secondary_color', '#f4f6f9');
$tColor      = settingVal($groupedSettings, 'logo', 'text_color', '#212529');
$currentFont = settingVal($groupedSettings, 'logo', 'font_family', 'Inter');
$curRadius   = settingVal($groupedSettings, 'logo', 'border_radius', '8');
?>
<div class="pane-head">
    <div class="pane-kicker">Logo &amp; Tampilan</div>
    <h4 class="pane-title">Tampilan Halaman Peserta</h4>
    <p class="pane-desc">Kustomisasi visual untuk halaman login dan ujian. Perubahan berlaku real-time pada pratinjau.</p>
</div>

<div class="row g-4">
    <div class="col-xl-7">
        <div class="s-panel">
            <div class="s-panel-head">
                <div class="ph-icon"><i class="bi bi-image"></i></div>
                <div>
                    <h6>Gambar &amp; Logo</h6>
                    <p>Aset yang dipakai di seluruh halaman publik. File lama otomatis dibersihkan saat diganti atau dihapus.</p>
                </div>
            </div>
            <div class="s-row">
                <div class="s-grid-3 w-100">
                    <div class="upload-tile" data-asset-tile="app_logo">
                        <div class="ut-preview">
                            <?php if ($logoPath): ?>
                                <img src="<?= base_url($logoPath) ?>" alt="Logo utama">
                            <?php else: ?>
                                <div class="ut-placeholder"><i class="bi bi-image"></i></div>
                            <?php endif; ?>
                        </div>
                        <div class="ut-name">Logo Utama</div>
                        <div class="ut-desc">Tampil di header aplikasi &amp; sidebar</div>
                        <input type="file" class="form-control" name="app_logo" accept="image/png, image/jpeg, image/jpg, image/svg+xml">
                        <?php if ($logoPath): ?>
                            <input type="hidden" name="remove_assets[app_logo]" value="0" class="js-remove-asset-input">
                            <button type="button" class="btn btn-sm btn-outline-danger w-100 mt-2 js-remove-asset-btn">
                                <i class="bi bi-trash3 me-1" aria-hidden="true"></i> Hapus Logo
                            </button>
                        <?php endif; ?>
                    </div>
                    <div class="upload-tile" data-asset-tile="app_favicon">
                        <div class="ut-preview">
                            <?php if ($faviconPath): ?>
                                <img src="<?= base_url($faviconPath) ?>" alt="Favicon">
                            <?php else: ?>
                                <div class="ut-placeholder"><i class="bi bi-star"></i></div>
                            <?php endif; ?>
                        </div>
                        <div class="ut-name">Favicon</div>
                        <div class="ut-desc">Icon tab browser (.ico, .png, .svg)</div>
                        <input type="file" class="form-control" name="app_favicon" accept="image/x-icon, image/png, image/jpeg, image/jpg, image/svg+xml">
                        <?php if ($faviconPath): ?>
                            <input type="hidden" name="remove_assets[app_favicon]" value="0" class="js-remove-asset-input">
                            <button type="button" class="btn btn-sm btn-outline-danger w-100 mt-2 js-remove-asset-btn">
                                <i class="bi bi-trash3 me-1" aria-hidden="true"></i> Hapus Favicon
                            </button>
                        <?php endif; ?>
                    </div>
                    <div class="upload-tile" data-asset-tile="login_background">
                        <div class="ut-preview">
                            <?php if ($bgPath): ?>
                                <img src="<?= base_url($bgPath) ?>" alt="Background login">
                            <?php else: ?>
                                <div class="ut-placeholder"><i class="bi bi-card-image"></i></div>
                            <?php endif; ?>
                        </div>
                        <div class="ut-name">Background Login</div>
                        <div class="ut-desc">Gambar latar halaman login</div>
                        <input type="file" class="form-control" name="login_background" accept="image/png, image/jpeg, image/jpg">
                        <?php if ($bgPath): ?>
                            <input type="hidden" name="remove_assets[login_background]" value="0" class="js-remove-asset-input">
                            <button type="button" class="btn btn-sm btn-outline-danger w-100 mt-2 js-remove-asset-btn">
                                <i class="bi bi-trash3 me-1" aria-hidden="true"></i> Hapus Background
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="s-panel">
            <div class="s-panel-head">
                <div class="ph-icon"><i class="bi bi-palette"></i></div>
                <div>
                    <h6>Theme Customizer</h6>
                    <p>Warna dan tipografi halaman ujian peserta.</p>
                </div>
            </div>
            <div class="s-row">
                <div class="s-main">
                    <label class="s-label" for="customFont">Jenis Huruf</label>
                    <p class="s-desc">Font yang digunakan di halaman ujian peserta.</p>
                </div>
                <div class="s-ctrl">
                    <select class="form-select" id="customFont" name="settings[font_family]">
                        <option value="Inter" <?= $currentFont === 'Inter' ? 'selected' : '' ?>>Inter (Clean)</option>
                        <option value="Outfit" <?= $currentFont === 'Outfit' ? 'selected' : '' ?>>Outfit (Modern)</option>
                    </select>
                </div>
            </div>
            <div class="s-row">
                <div class="s-main">
                    <label class="s-label" for="customRadius">Lengkungan Sudut</label>
                    <p class="s-desc">Seberapa bulat sudut elemen UI di halaman peserta.</p>
                </div>
                <div class="s-ctrl range-wrap">
                    <input type="range" class="form-range" id="customRadius" name="settings[border_radius]" min="0" max="24" value="<?= esc($curRadius) ?>">
                </div>
                <div class="s-ctrl">
                    <span id="radiusValue" class="range-value"><?= esc($curRadius) ?>px</span>
                </div>
            </div>
            <div class="s-row stack">
                <div class="s-grid-3 w-100">
                    <div class="s-field">
                        <label for="customPrimary">Warna Utama</label>
                        <div class="swatch-row">
                            <input type="color" id="customPrimary" class="form-control form-control-color" name="settings[primary_color]" value="<?= esc($pColor) ?>">
                            <input type="text" class="hex" id="primaryHex" value="<?= esc($pColor) ?>" disabled>
                        </div>
                    </div>
                    <div class="s-field">
                        <label for="customSecondary">Warna Latar</label>
                        <div class="swatch-row">
                            <input type="color" id="customSecondary" class="form-control form-control-color" name="settings[secondary_color]" value="<?= esc($sColor) ?>">
                            <input type="text" class="hex" id="secondaryHex" value="<?= esc($sColor) ?>" disabled>
                        </div>
                    </div>
                    <div class="s-field">
                        <label for="customTextColor">Warna Teks</label>
                        <div class="swatch-row">
                            <input type="color" id="customTextColor" class="form-control form-control-color" name="settings[text_color]" value="<?= esc($tColor) ?>">
                            <input type="text" class="hex" id="textHex" value="<?= esc($tColor) ?>" disabled>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="position-sticky" style="top: calc(var(--topbar-height) + 1.5rem);">
            <div class="preview-frame">
                <div class="pf-bar">
                    <span class="dot"></span><span class="dot"></span><span class="dot"></span>
                    <span>pratinjau langsung</span>
                </div>
                <div class="pf-body">
                    <div id="livePreviewBox" class="pf-viewport" style="--bs-primary: <?= esc($pColor) ?>; --bs-secondary: <?= esc($sColor) ?>; --custom-font: '<?= esc($currentFont) ?>', sans-serif; --custom-radius: <?= esc($curRadius) ?>px; --custom-text: <?= esc($tColor) ?>; color: var(--custom-text);">
                        <div id="previewNavbar" class="d-flex justify-content-between align-items-center px-3 py-2 text-white" style="background: var(--bs-primary); transition: background 0.3s;">
                            <div class="d-flex align-items-center gap-2 fw-bold" style="font-size:0.85rem; font-family: var(--custom-font);">
                                <i class="bi bi-mortarboard-fill" aria-hidden="true"></i> <?= esc(settingVal($groupedSettings, 'general', 'app_name', 'CBT-MF')) ?>
                            </div>
                            <div style="font-size: 0.75rem; font-family: var(--custom-font);">
                                <i class="bi bi-person-circle" aria-hidden="true"></i> Siswa
                            </div>
                        </div>
                        <div id="previewBody" class="p-3" style="background: var(--bs-secondary); min-height: 200px; transition: background 0.3s;">
                            <div class="pf-sim-card mb-2" style="border-radius: var(--custom-radius); transition: border-radius 0.3s;">
                                <h6 class="fw-bold mb-1" style="font-size:0.8rem; font-family: var(--custom-font); color: var(--custom-text);">Ujian Akhir Semester</h6>
                                <p class="small mb-2 sp-num" style="font-family: var(--custom-font); opacity: 0.7; font-size:0.7rem;">Durasi: 90 Menit</p>
                                <button type="button" class="btn btn-sm text-white w-100 fw-bold border-0" style="background: var(--bs-primary); border-radius: var(--custom-radius); font-family: var(--custom-font); font-size:0.75rem;">Mulai Ujian</button>
                            </div>
                        </div>
                    </div>
                    <p class="pf-sim-note"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Perubahan tampil secara real-time</p>
                </div>
            </div>
        </div>
    </div>
</div>
