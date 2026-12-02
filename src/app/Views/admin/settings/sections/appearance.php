<?php
use App\Libraries\AppearanceHelper;

$logoPath    = settingVal($groupedSettings, 'logo', 'app_logo');
$faviconPath = settingVal($groupedSettings, 'logo', 'app_favicon');
$bgPath      = settingVal($groupedSettings, 'logo', 'login_background');
$pColor      = AppearanceHelper::sanitizeHex(settingVal($groupedSettings, 'logo', 'primary_color', AppearanceHelper::DEFAULT_PRIMARY), AppearanceHelper::DEFAULT_PRIMARY);
$sColor      = AppearanceHelper::sanitizeHex(settingVal($groupedSettings, 'logo', 'secondary_color', AppearanceHelper::DEFAULT_SECONDARY), AppearanceHelper::DEFAULT_SECONDARY);
$tColor      = AppearanceHelper::sanitizeHex(settingVal($groupedSettings, 'logo', 'text_color', AppearanceHelper::DEFAULT_TEXT), AppearanceHelper::DEFAULT_TEXT);
$currentFont = AppearanceHelper::sanitizeFontFamily(settingVal($groupedSettings, 'logo', 'font_family', AppearanceHelper::DEFAULT_FONT), AppearanceHelper::DEFAULT_FONT);
$curRadius   = (string) AppearanceHelper::sanitizeBorderRadius(settingVal($groupedSettings, 'logo', 'border_radius', (string) AppearanceHelper::DEFAULT_RADIUS), AppearanceHelper::DEFAULT_RADIUS);
$appNameVal  = settingVal($groupedSettings, 'general', 'app_name', 'CBT-MF');
$presets     = AppearanceHelper::presets();
$logoUrl     = $logoPath !== '' ? base_url($logoPath) : '';
$bgUrl       = $bgPath !== '' ? base_url($bgPath) : '';

$textBgRatio     = AppearanceHelper::contrastRatio($tColor, $sColor);
$primaryBtnRatio = AppearanceHelper::contrastRatio($pColor, '#ffffff');
?>
<div class="pane-head">
    <div class="pane-kicker">Logo &amp; Tampilan</div>
    <h4 class="pane-title">Tampilan Halaman Peserta</h4>
    <p class="pane-desc">Kustomisasi aset visual, warna, dan tipografi untuk halaman login serta ujian. Gambar raster otomatis dioptimalkan di server agar ringan di perangkat siswa.</p>
</div>

<div class="row g-4">
    <div class="col-xl-7">
        <div class="s-panel">
            <div class="s-panel-head">
                <div class="ph-icon"><i class="bi bi-image"></i></div>
                <div>
                    <h6>Gambar &amp; Logo</h6>
                    <p>Mendukung PNG, JPG, WebP (dan SVG/ICO). Gambar besar otomatis diperkecil &amp; dikompresi saat disimpan; berkas lama otomatis dihapus.</p>
                </div>
            </div>
            <div class="s-row">
                <div class="s-grid-3 w-100">
                    <div class="upload-tile" data-asset-tile="app_logo" data-orig-url="<?= esc($logoUrl, 'attr') ?>" data-max-kb="2048">
                        <div class="ut-preview">
                            <?php if ($logoPath): ?>
                                <img src="<?= esc($logoUrl, 'attr') ?>" alt="Logo utama">
                            <?php else: ?>
                                <div class="ut-placeholder"><i class="bi bi-image"></i></div>
                            <?php endif; ?>
                        </div>
                        <div class="ut-name">Logo Utama</div>
                        <div class="ut-desc">Header, sidebar &amp; kartu (maks 512px, ≤ 2 MB)</div>
                        <input type="file" class="form-control" name="app_logo" accept="image/png, image/jpeg, image/jpg, image/webp, image/svg+xml">
                        <div class="ut-meta" data-file-meta></div>
                        <?php if ($logoPath): ?>
                            <input type="hidden" name="remove_assets[app_logo]" value="0" class="js-remove-asset-input">
                            <button type="button" class="btn btn-sm btn-outline-danger w-100 mt-2 js-remove-asset-btn">
                                <i class="bi bi-trash3 me-1" aria-hidden="true"></i> Hapus Logo
                            </button>
                        <?php endif; ?>
                    </div>
                    <div class="upload-tile" data-asset-tile="app_favicon" data-orig-url="<?= esc($faviconPath !== '' ? base_url($faviconPath) : '', 'attr') ?>" data-max-kb="2048">
                        <div class="ut-preview">
                            <?php if ($faviconPath): ?>
                                <img src="<?= base_url($faviconPath) ?>" alt="Favicon">
                            <?php else: ?>
                                <div class="ut-placeholder"><i class="bi bi-star"></i></div>
                            <?php endif; ?>
                        </div>
                        <div class="ut-name">Favicon</div>
                        <div class="ut-desc">Ikon tab browser (maks 128px, .ico/.png/.webp/.svg)</div>
                        <input type="file" class="form-control" name="app_favicon" accept="image/x-icon, image/png, image/jpeg, image/jpg, image/webp, image/svg+xml">
                        <div class="ut-meta" data-file-meta></div>
                        <?php if ($faviconPath): ?>
                            <input type="hidden" name="remove_assets[app_favicon]" value="0" class="js-remove-asset-input">
                            <button type="button" class="btn btn-sm btn-outline-danger w-100 mt-2 js-remove-asset-btn">
                                <i class="bi bi-trash3 me-1" aria-hidden="true"></i> Hapus Favicon
                            </button>
                        <?php endif; ?>
                    </div>
                    <div class="upload-tile" data-asset-tile="login_background" data-orig-url="<?= esc($bgUrl, 'attr') ?>" data-max-kb="5120">
                        <div class="ut-preview">
                            <?php if ($bgPath): ?>
                                <img src="<?= esc($bgUrl, 'attr') ?>" alt="Background login">
                            <?php else: ?>
                                <div class="ut-placeholder"><i class="bi bi-card-image"></i></div>
                            <?php endif; ?>
                        </div>
                        <div class="ut-name">Background Login</div>
                        <div class="ut-desc">Latar halaman login (otomatis maks 1920px, ≤ 5 MB)</div>
                        <input type="file" class="form-control" name="login_background" accept="image/png, image/jpeg, image/jpg, image/webp">
                        <div class="ut-meta" data-file-meta></div>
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
                <div class="flex-grow-1">
                    <h6>Theme Customizer</h6>
                    <p>Pilih preset siap pakai atau sesuaikan warna, tipografi, dan kelengkungan sudut.</p>
                </div>
                <button type="button" id="btnResetAppearanceDefaults" class="btn btn-sm btn-ghost flex-shrink-0" title="Isi ulang warna, font, dan sudut ke default Ink & Moss">
                    <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i> Default Tampilan
                </button>
            </div>

            <div class="s-row stack">
                <div class="s-main">
                    <span class="s-label">Preset Tema 1-Klik</span>
                    <p class="s-desc">Palet warna teruji kontras WCAG AA untuk kenyamanan membaca siswa.</p>
                </div>
                <div class="preset-grid" role="group" aria-label="Pilih preset tema">
                    <?php foreach ($presets as $preset):
                        $isMatch = (
                            strtolower($pColor) === strtolower($preset['primary']) &&
                            strtolower($sColor) === strtolower($preset['secondary']) &&
                            strtolower($tColor) === strtolower($preset['text'])
                        );
                    ?>
                        <button type="button"
                                class="preset-chip<?= $isMatch ? ' is-active' : '' ?>"
                                data-preset-id="<?= esc($preset['id'], 'attr') ?>"
                                data-primary="<?= esc($preset['primary'], 'attr') ?>"
                                data-secondary="<?= esc($preset['secondary'], 'attr') ?>"
                                data-text="<?= esc($preset['text'], 'attr') ?>"
                                data-font="<?= esc($preset['font'], 'attr') ?>"
                                data-radius="<?= (int) $preset['radius'] ?>">
                            <span class="preset-swatches" aria-hidden="true">
                                <span style="background: <?= esc($preset['primary'], 'attr') ?>;"></span>
                                <span style="background: <?= esc($preset['secondary'], 'attr') ?>;"></span>
                            </span>
                            <span><?= esc($preset['name']) ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="s-row">
                <div class="s-main">
                    <label class="s-label" for="customFont">Jenis Huruf</label>
                    <p class="s-desc">Font lokal (0% CDN) yang dipakai di halaman login dan ujian peserta.</p>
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
                    <p class="s-desc">Seberapa bulat sudut kartu, tombol, dan input di halaman peserta (0–24px).</p>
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
                            <input type="text" class="hex js-hex-input" id="primaryHex" data-color-target="customPrimary" value="<?= esc($pColor) ?>" maxlength="7" spellcheck="false" autocomplete="off" aria-label="Kode HEX warna utama">
                        </div>
                    </div>
                    <div class="s-field">
                        <label for="customSecondary">Warna Latar</label>
                        <div class="swatch-row">
                            <input type="color" id="customSecondary" class="form-control form-control-color" name="settings[secondary_color]" value="<?= esc($sColor) ?>">
                            <input type="text" class="hex js-hex-input" id="secondaryHex" data-color-target="customSecondary" value="<?= esc($sColor) ?>" maxlength="7" spellcheck="false" autocomplete="off" aria-label="Kode HEX warna latar">
                        </div>
                    </div>
                    <div class="s-field">
                        <label for="customTextColor">Warna Teks</label>
                        <div class="swatch-row">
                            <input type="color" id="customTextColor" class="form-control form-control-color" name="settings[text_color]" value="<?= esc($tColor) ?>">
                            <input type="text" class="hex js-hex-input" id="textHex" data-color-target="customTextColor" value="<?= esc($tColor) ?>" maxlength="7" spellcheck="false" autocomplete="off" aria-label="Kode HEX warna teks">
                        </div>
                    </div>
                </div>

                <div class="wcag-bar" id="wcagContrastBar" aria-live="polite">
                    <span class="wcag-pill <?= $textBgRatio >= 4.5 ? 'is-pass' : 'is-warn' ?>" id="wcagTextBg">
                        <i class="bi <?= $textBgRatio >= 4.5 ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?>" aria-hidden="true"></i>
                        <span>Teks / Latar: <strong class="sp-num"><?= number_format($textBgRatio, 1) ?>:1</strong> <?= $textBgRatio >= 4.5 ? '· Lolos AA' : '· Kontras Rendah' ?></span>
                    </span>
                    <span class="wcag-pill <?= $primaryBtnRatio >= 4.5 ? 'is-pass' : 'is-warn' ?>" id="wcagPrimaryBtn">
                        <i class="bi <?= $primaryBtnRatio >= 4.5 ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?>" aria-hidden="true"></i>
                        <span>Tombol / Putih: <strong class="sp-num"><?= number_format($primaryBtnRatio, 1) ?>:1</strong> <?= $primaryBtnRatio >= 4.5 ? '· Lolos AA' : '· Kontras Rendah' ?></span>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="position-sticky" style="top: calc(var(--topbar-height) + 1.5rem);">
            <div class="preview-frame">
                <div class="pf-bar">
                    <span class="dot"></span><span class="dot"></span><span class="dot"></span>
                    <div class="pf-tabs" role="tablist" aria-label="Mode pratinjau halaman peserta">
                        <button type="button" class="pf-tab is-active" data-pf-tab="exam" role="tab" aria-selected="true">Ujian</button>
                        <button type="button" class="pf-tab" data-pf-tab="login" role="tab" aria-selected="false">Login</button>
                    </div>
                </div>
                <div class="pf-body">
                    <div id="livePreviewBox" class="pf-viewport"
                         data-orig-logo="<?= esc($logoUrl, 'attr') ?>"
                         data-orig-bg="<?= esc($bgUrl, 'attr') ?>"
                         style="--bs-primary: <?= esc($pColor) ?>; --bs-secondary: <?= esc($sColor) ?>; --custom-font: '<?= esc($currentFont) ?>', sans-serif; --custom-radius: <?= esc($curRadius) ?>px; --custom-text: <?= esc($tColor) ?>; color: var(--custom-text);">

                        <!-- Tab 1: Pratinjau Halaman Ujian -->
                        <div class="pf-stage" data-pf-panel="exam">
                            <div id="previewNavbar" class="d-flex justify-content-between align-items-center px-3 py-2 text-white" style="background: var(--bs-primary); transition: background 0.25s;">
                                <div class="d-flex align-items-center gap-2 fw-bold" style="font-size:0.82rem; font-family: var(--custom-font); min-width: 0;">
                                    <img id="previewExamLogo" src="<?= esc($logoUrl, 'attr') ?>" alt="" class="pf-brand-logo<?= $logoUrl === '' ? ' d-none' : '' ?>">
                                    <i id="previewExamLogoFallback" class="bi bi-mortarboard-fill<?= $logoUrl !== '' ? ' d-none' : '' ?>" aria-hidden="true"></i>
                                    <span class="text-truncate"><?= esc($appNameVal) ?></span>
                                </div>
                                <div class="d-flex align-items-center gap-1 flex-shrink-0" style="font-size: 0.72rem; font-family: var(--custom-font);">
                                    <i class="bi bi-clock" aria-hidden="true"></i> <span class="sp-num">89:45</span>
                                </div>
                            </div>
                            <div id="previewBody" class="p-3" style="background: var(--bs-secondary); min-height: 224px; transition: background 0.25s;">
                                <div class="pf-sim-card mb-2" style="border-radius: var(--custom-radius); transition: border-radius 0.25s;">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="badge" style="background: var(--bs-primary); color: #fff; font-size: 0.65rem; border-radius: calc(var(--custom-radius) * 0.6); font-family: var(--custom-font);">Soal 1 / 40</span>
                                        <span style="font-size: 0.68rem; color: var(--custom-text); opacity: 0.65; font-family: var(--custom-font);">PG Tunggal</span>
                                    </div>
                                    <h6 class="fw-bold mb-2" style="font-size:0.8rem; font-family: var(--custom-font); color: var(--custom-text); line-height: 1.4;">Proses pembuatan makanan pada tumbuhan hijau disebut…</h6>
                                    <div class="d-grid gap-1 mb-2" style="font-family: var(--custom-font); font-size: 0.72rem; color: var(--custom-text);">
                                        <div class="pf-sim-opt is-picked" style="border-radius: calc(var(--custom-radius) * 0.75); border-color: var(--bs-primary);">
                                            <span class="pf-opt-key" style="background: var(--bs-primary); color: #fff;">A</span>
                                            <span>Fotosintesis</span>
                                        </div>
                                        <div class="pf-sim-opt" style="border-radius: calc(var(--custom-radius) * 0.75);">
                                            <span class="pf-opt-key">B</span>
                                            <span>Respirasi seluler</span>
                                        </div>
                                    </div>
                                    <button type="button" class="btn btn-sm text-white w-100 fw-bold border-0" style="background: var(--bs-primary); border-radius: var(--custom-radius); font-family: var(--custom-font); font-size:0.74rem;">Simpan &amp; Lanjutkan</button>
                                </div>
                            </div>
                        </div>

                        <!-- Tab 2: Pratinjau Halaman Login -->
                        <div class="pf-stage d-none" data-pf-panel="login">
                            <div id="previewLoginStage" class="pf-login-stage" style="<?= $bgUrl !== '' ? 'background-image: linear-gradient(rgba(15, 23, 42, 0.45), rgba(15, 23, 42, 0.58)), url(\'' . esc($bgUrl, 'attr') . '\');' : '' ?>">
                                <div class="pf-login-card" style="border-radius: var(--custom-radius); font-family: var(--custom-font); color: var(--custom-text);">
                                    <div class="text-center mb-2">
                                        <img id="previewLoginLogo" src="<?= esc($logoUrl, 'attr') ?>" alt="" class="pf-login-logo<?= $logoUrl === '' ? ' d-none' : '' ?>">
                                        <div id="previewLoginLogoFallback" class="pf-login-icon<?= $logoUrl !== '' ? ' d-none' : '' ?>" style="background: var(--bs-primary); border-radius: calc(var(--custom-radius) * 0.85);">
                                            <i class="bi bi-mortarboard-fill" aria-hidden="true"></i>
                                        </div>
                                        <div class="fw-bold mt-1" style="font-size: 0.82rem; color: var(--custom-text);"><?= esc($appNameVal) ?></div>
                                        <div style="font-size: 0.68rem; color: var(--custom-text); opacity: 0.65;">Masuk dengan akun peserta</div>
                                    </div>
                                    <div class="pf-fake-input mb-1" style="border-radius: calc(var(--custom-radius) * 0.75);">Username / NIS</div>
                                    <div class="pf-fake-input mb-2" style="border-radius: calc(var(--custom-radius) * 0.75);">••••••••</div>
                                    <button type="button" class="btn btn-sm text-white w-100 fw-bold border-0" style="background: var(--bs-primary); border-radius: var(--custom-radius); font-size: 0.74rem;">Masuk Ujian</button>
                                </div>
                            </div>
                        </div>

                    </div>
                    <p class="pf-sim-note"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Pratinjau langsung — klik Simpan Perubahan untuk menerapkan ke seluruh peserta</p>
                </div>
            </div>
        </div>
    </div>
</div>
