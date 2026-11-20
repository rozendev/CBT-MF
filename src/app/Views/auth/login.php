<?php
$settingModel = new \App\Models\SettingModel();
$primaryColor = $settingModel->getValue('primary_color', '#1E293B');
$navbarColor  = $settingModel->getValue('navbar_color', 'rgba(0,0,0,0.3)');
$textColor    = $settingModel->getValue('text_color', '#0F172A');
$appLogo      = $settingModel->getValue('app_logo', '');
$appFavicon   = $settingModel->getValue('app_favicon', '');
$faviconUrl   = !empty($appFavicon) ? base_url($appFavicon) : (!empty($appLogo) ? base_url($appLogo) : base_url('favicon.ico'));
$appName      = $settingModel->getValue('app_name', 'E-EXAM');
$appDesc      = $settingModel->getValue('app_description', 'Aplikasi Ujian Berbasis Komputer (CBT)');
$siteAuthor   = $settingModel->getValue('site_author', 'Sekolah/Lembaga');
$fontFamily   = $settingModel->getValue('font_family', 'Outfit');
$primaryRgb   = sscanf($primaryColor, "#%02x%02x%02x");
$primaryRgbStr = $primaryRgb[0] . ',' . $primaryRgb[1] . ',' . $primaryRgb[2];
$bgImage      = $settingModel->getValue('login_background', '');

// Only load SweetAlert2 when there is a flash notification to show
$hasToast = session()->getFlashdata('error') || session()->getFlashdata('success');

// Dynamic active session query
$db = \Config\Database::connect();
$now = date('Y-m-d H:i:s');
$activeTest = $db->table('tests')
    ->where('is_enabled', 1)
    ->where('begin_time <=', $now)
    ->where('end_time >=', $now)
    ->where('deleted_at', null)
    ->orderBy('begin_time', 'ASC')
    ->get()
    ->getRow();

$isUpcoming = false;
if (!$activeTest) {
    $todayEnd = date('Y-m-d 23:59:59');
    $activeTest = $db->table('tests')
        ->where('is_enabled', 1)
        ->where('begin_time >', $now)
        ->where('begin_time <=', $todayEnd)
        ->where('deleted_at', null)
        ->orderBy('begin_time', 'ASC')
        ->get()
        ->getRow();
    
    if ($activeTest) {
        $isUpcoming = true;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="description" content="Halaman login <?= esc($appName) ?> — <?= esc($appDesc) ?>">
    <title>Login — <?= esc($appName) ?></title>
    <link rel="icon" href="<?= $faviconUrl ?>">
    <link rel="shortcut icon" href="<?= $faviconUrl ?>">

    <link href="<?= base_url('assets/css/' . ($fontFamily === 'Inter' ? 'inter' : 'outfit') . '.css?v=1.1') ?>" rel="stylesheet">
    
    <style>
        :root {
            --bg-color: #F8FAFC; /* Slate 50 */
            --surface: #FFFFFF;
            --text-main: <?= esc($textColor) ?>; 
            --text-muted: #64748B; 
            --border: #E2E8F0; 
            --primary: <?= esc($primaryColor) ?>; 
            --focus-ring: <?= esc($primaryColor) ?>;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        h1, h2, h3 { text-wrap: balance; }
        :focus-visible {
            outline: 3px solid rgba(<?= $primaryRgbStr ?>, 0.35);
            outline-offset: 2px;
            border-radius: 4px;
        }

        body {
            font-family: '<?= esc($fontFamily) ?>', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: var(--bg-color);
            <?php if ($bgImage): ?>
            background-image: url('<?= base_url($bgImage) ?>');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            <?php endif; ?>
            color: var(--text-main);
            min-height: 100dvh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 24px;
            -webkit-font-smoothing: antialiased;
            text-rendering: optimizeLegibility;
        }

        .container {
            width: 100%;
            max-width: 440px;
            background-color: <?= $bgImage ? 'rgba(255, 255, 255, 0.95)' : 'transparent' ?>;
            <?php if ($bgImage): ?>
            padding: 2.5rem;
            border-radius: 20px;
            box-shadow: 0 24px 48px -16px rgba(15, 23, 42, 0.18);
            backdrop-filter: blur(8px);
            border: 1px solid rgba(255, 255, 255, 0.4);
            <?php endif; ?>
        }

        /* Header Section */
        .header {
            text-align: center;
            margin-bottom: 40px;
        }

        .logo {
            font-size: 30px;
            font-weight: 700;
            letter-spacing: -0.75px;
            margin-bottom: 12px;
            color: var(--text-main);
        }

        .logo img {
            max-height: 60px;
            width: auto;
            margin-bottom: 10px;
        }

        .subtitle {
            color: var(--text-muted);
            font-size: 15px;
            line-height: 1.5;
        }

        /* Form Section */
        .form-group {
            margin-bottom: 20px;
        }

        label {
            display: block;
            font-size: 14px;
            font-weight: 500;
            margin-bottom: 8px;
            color: var(--text-main);
        }

        input[type="text"],
        input[type="password"] {
            width: 100%;
            padding: 12px 14px;
            font-size: 15px;
            font-family: inherit;
            background-color: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;
            transition: border-color 0.15s, box-shadow 0.15s;
            outline: none;
            color: var(--text-main);
        }

        input[type="text"]:focus,
        input[type="password"]:focus {
            border-color: var(--focus-ring);
            box-shadow: 0 0 0 3px rgba(<?= $primaryRgbStr ?>, 0.2);
        }

        /* Show/Hide Password Toggle */
        .d-none {
            display: none !important;
        }

        .password-wrap {
            position: relative;
        }

        .password-wrap input[type="password"],
        .password-wrap input[type="text"] {
            padding-right: 44px;
        }

        .password-wrap input::-ms-reveal,
        .password-wrap input::-ms-clear {
            display: none;
        }

        .toggle-password {
            position: absolute;
            top: 50%;
            right: 6px;
            transform: translateY(-50%);
            border: none;
            background: none;
            padding: 6px 8px;
            cursor: pointer;
            color: var(--text-muted);
            border-radius: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: color 0.15s;
        }

        .toggle-password:hover {
            color: var(--text-main);
        }

        .toggle-password:focus-visible {
            outline: 2px solid rgba(<?= $primaryRgbStr ?>, 0.35);
        }

        /* Button */
        .btn-submit {
            width: 100%;
            padding: 13px;
            background-color: var(--primary);
            color: #FFFFFF;
            font-size: 15px;
            font-weight: 600;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            transition: background-color 0.2s ease, transform 0.1s ease, box-shadow 0.2s ease;
            margin-top: 6px;
            box-shadow: 0 8px 20px -8px rgba(<?= $primaryRgbStr ?>, 0.5);
        }

        .btn-submit:hover {
            filter: brightness(0.94);
            box-shadow: 0 10px 24px -8px rgba(<?= $primaryRgbStr ?>, 0.6);
            transform: translateY(-1px);
        }

        .btn-submit:active {
            transform: translateY(0) scale(0.98);
            filter: brightness(0.9);
        }

        /* Spinner & Loading State */
        .spinner {
            display: inline-block;
            width: 16px;
            height: 16px;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top-color: #FFFFFF;
            animation: spin 0.8s linear infinite;
            vertical-align: middle;
            margin-right: 6px;
            margin-top: -2px;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .btn-submit.loading {
            opacity: 0.8;
            cursor: not-allowed;
            pointer-events: none; /* Mencegah klik ganda saat animasi */
        }

        /* Footer / Help */
        .help-link {
            text-align: center;
            margin-top: 32px;
            font-size: 14px;
            color: var(--text-muted);
        }

        .help-link a {
            color: var(--text-main);
            font-weight: 500;
            text-decoration: none;
        }

        .help-link a:hover {
            text-decoration: underline;
        }

        .alert-error {
            background-color: #FEF2F2;
            color: #B91C1C;
            padding: 12px;
            border-radius: 8px;
            border: 1px solid #FCA5A5;
            margin-bottom: 20px;
            font-size: 14px;
            text-align: center;
        }

        /* Responsive adjustments */
        @media (max-width: 480px) {
            body {
                padding: 16px;
                justify-content: flex-start;
            }
            .container {
                margin-top: 40px;
                <?php if ($bgImage): ?>
                padding: 1.5rem;
                <?php endif; ?>
            }
        }
    </style>
    <?php include __DIR__ . '/../layouts/_frontend_config.php'; ?>
</head>
<body>

    <div class="container">
        <!-- Header -->
        <div class="header">
            <div class="logo">
                <?php if ($appLogo): ?>
                    <img src="<?= base_url($appLogo) ?>" alt="Logo"><br>
                <?php endif; ?>
                <?= esc($appName) ?>
            </div>
            <p class="subtitle">Selamat datang di Ujian Digital.<br>Masukkan kredensial untuk memulai.</p>
        </div>

        <?php
            $errMsg = (string) session()->getFlashdata('error');
            $canReq = (bool) session()->getFlashdata('can_request_access');
            $reqType = (string) session()->getFlashdata('access_request_type');
            $pendingAccessUser = session()->get('pending_access_request_user');
            $hasPendingAccessSession = is_array($pendingAccessUser)
                && !empty($pendingAccessUser['id'])
                && (int) ($pendingAccessUser['exp'] ?? 0) >= time();
            if (!$canReq && $errMsg !== '') {
                if (stripos($errMsg, 'dinonaktifkan') !== false || stripos($errMsg, 'ditangguhkan') !== false || stripos($errMsg, 'diblokir') !== false || stripos($errMsg, 'dikunci') !== false) {
                    $canReq = true;
                    $reqType = 'unban';
                } elseif (stripos($errMsg, 'perangkat lain') !== false || stripos($errMsg, 'browser lain') !== false) {
                    $canReq = true;
                    $reqType = 'reset_session';
                }
            }
        ?>
        <?php if ($errMsg !== ''): ?>
            <div class="alert-error" id="loginErrorAlert">
                <div><?= esc($errMsg) ?></div>
                <?php if ($canReq): ?>
                    <div style="margin-top: 12px; padding-top: 10px; border-top: 1px solid rgba(185, 28, 28, 0.2); display: flex; flex-direction: column; gap: 8px;">
                        <button type="button"
                                class="btn-access-request"
                                data-request-type="<?= esc($reqType ?: 'unban') ?>"
                                data-has-pending-session="<?= $hasPendingAccessSession ? '1' : '0' ?>"
                                style="width: 100%; padding: 10px 14px; border-radius: 8px; border: none; background: #B91C1C; color: #FFFFFF; font-weight: 600; font-size: 13px; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 6px;">
                            <?= ($reqType === 'reset_session') ? '🔄 Ajukan Request Reset Sesi ke Pengawas/Admin' : '🔓 Ajukan Request Unban ke Pengawas/Admin' ?>
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div id="accessRequestStatusBox" style="display: none; margin-bottom: 20px; padding: 14px 16px; border-radius: 12px; font-size: 13.5px; line-height: 1.5; font-weight: 500;"></div>

        <!-- Login Form -->
        <form action="<?= base_url('login') ?>" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="seb_url" id="sebUrlInput" value="">
            <input type="hidden" name="seb_ck_hash" id="sebCkHashInput" value="">
            
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" value="<?= old('username') ?>" placeholder="Masukkan username" autocomplete="username" required autofocus>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <div class="password-wrap">
                    <input type="password" id="password" name="password" placeholder="Masukkan password" autocomplete="current-password" required>
                    <button type="button" class="toggle-password" data-target="password" tabindex="-1" aria-label="Tampilkan password" aria-pressed="false">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" class="icon-eye" viewBox="0 0 16 16">
                            <path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8M1.173 8a13 13 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5s3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5s-3.879-1.168-5.168-2.457A13 13 0 0 1 1.172 8z"/>
                            <path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5M4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0"/>
                        </svg>
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" class="icon-eye-slash d-none" viewBox="0 0 16 16">
                            <path d="M13.359 11.238C15.06 9.72 16 8 16 8s-3-5.5-8-5.5a7 7 0 0 0-2.79.588l.77.771A6 6 0 0 1 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755q-.247.248-.517.486z"/>
                            <path d="M11.297 9.176a3.5 3.5 0 0 0-4.474-4.474l.823.823a2.5 2.5 0 0 1 2.829 2.829zm-2.943 1.299.822.822a3.5 3.5 0 0 1-4.474-4.474l.823.823a2.5 2.5 0 0 0 2.829 2.829"/>
                            <path d="M3.35 5.47q-.27.24-.518.487A13 13 0 0 0 1.172 8l.195.288c.335.48.83 1.12 1.465 1.755C4.121 11.332 5.881 12.5 8 12.5c.716 0 1.39-.133 2.02-.36l.77.772A7 7 0 0 1 8 13.5C3 13.5 0 8 0 8s.939-1.721 2.641-3.238l.708.709zm10.296 8.884-12-12 .708-.708 12 12z"/>
                        </svg>
                    </button>
                </div>
            </div>

            <button type="submit" id="btnSubmit" class="btn-submit">Masuk</button>
        </form>

        <?php
            $sebOfferSsr = \App\Libraries\SebService::shouldOfferLaunch(service('request'));
            $sebShowPossible = $sebOfferSsr || (\App\Libraries\SebService::isEnabled() && !\App\Libraries\SebService::isSebRequest(service('request')));
        ?>
        <?php if ($sebShowPossible): ?>
        <div id="sebLaunchBanner" data-ipados-check="<?= $sebOfferSsr ? '0' : '1' ?>" style="<?= $sebOfferSsr ? '' : 'display: none; ' ?>margin-top: 16px; padding: 14px 16px; border-radius: 12px; background: #EFF6FF; border: 1px solid #BFDBFE; text-align: left;">
            <div style="font-size: 13.5px; font-weight: 700; color: #1E3A8A; margin-bottom: 4px;">
                Pengguna iPhone / iPad
            </div>
            <p style="font-size: 12.5px; color: #1E40AF; margin-bottom: 10px; line-height: 1.5;">
                Ujian wajib aplikasi harus dikerjakan lewat <strong>Safe Exam Browser (SEB)</strong> dari App Store.
            </p>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <a href="<?= esc(\App\Libraries\SebService::launchUrl()) ?>"
                   style="flex: 1; text-align: center; padding: 9px 12px; border-radius: 8px; background: #1D4ED8; color: #FFFFFF; font-weight: 600; font-size: 13px; text-decoration: none;">
                    Buka di Safe Exam Browser
                </a>
                <a href="<?= esc(\App\Libraries\SebService::configUrl()) ?>"
                   style="padding: 9px 12px; border-radius: 8px; background: #FFFFFF; color: #1E40AF; border: 1px solid #93C5FD; font-weight: 600; font-size: 12.5px; text-decoration: none;">
                    Unduh .seb
                </a>
            </div>
            <div style="margin-top: 8px; font-size: 12px; color: #1E40AF; line-height: 1.4;">
                Buka aplikasi SEB langsung? Pada kolom <em>Institution URL</em> (tanpa path), cukup ketik:
                <code style="background: #DBEAFE; color: #1E3A8A; padding: 1px 5px; border-radius: 4px;"><?= esc(\App\Libraries\SebService::institutionUrl()) ?></code>
            </div>
        </div>
        <?php if (!$sebOfferSsr): ?>
        <script>
        (function () {
            var el = document.getElementById('sebLaunchBanner');
            if (!el) return;
            var ua = navigator.userAgent || '';
            var isIpadDesktop = /Macintosh/i.test(ua) && Number(navigator.maxTouchPoints || 0) > 1;
            var inLockedApp = !!(window.CommsBridge || window.SafeExamBrowser || /\bSEB\//i.test(ua));
            if (isIpadDesktop && !inLockedApp) {
                el.style.display = 'block';
            }
        })();
        </script>
        <?php endif; ?>
        <?php endif; ?>

        <?php
            $sebInSession = \App\Libraries\SebService::isEnabled()
                && \App\Libraries\SebService::isSebRequest(service('request'));
        ?>
        <?php if ($sebInSession): ?>
        <div id="sebLoginQuitWrap" style="margin-top: 14px; padding: 12px 14px; border-radius: 12px; background: #FEF2F2; border: 1px solid #FECACA; text-align: center;">
            <div style="font-size: 12.5px; color: #7F1D1D; margin-bottom: 8px; line-height: 1.4;">
                Salah perangkat atau tidak jadi ujian? Anda dapat menutup Safe Exam Browser sebelum memulai ujian.
            </div>
            <a id="sebLoginQuitLink"
               href="<?= esc(\App\Libraries\SebService::quitUrl(\App\Libraries\SebService::getOrCreateQuitToken())) ?>"
               style="display: block; padding: 9px 12px; border-radius: 8px; background: #DC2626; color: #FFFFFF; font-weight: 600; font-size: 13px; text-decoration: none;">
                Keluar dari Safe Exam Browser
            </a>
        </div>
        <?php endif; ?>

        <div id="webKioskExitWrap" style="display: none; margin-top: 14px; padding: 12px 14px; border-radius: 12px; background: #FEF2F2; border: 1px solid #FECACA; text-align: center;">
            <div id="webKioskExitErr" style="display: none; margin-bottom: 8px; padding: 8px 10px; border-radius: 8px; background: #FEE2E2; color: #991B1B; font-size: 12.5px; text-align: left;"></div>
            <button type="button" id="btnWebKioskExit"
                    style="width: 100%; padding: 9px 12px; border-radius: 8px; border: 1px solid #DC2626; background: #DC2626; color: #FFFFFF; font-weight: 600; font-size: 13px; cursor: pointer;">
                Keluar dari Aplikasi Kiosk
            </button>
            <div style="margin-top: 6px; font-size: 12px; color: #7F1D1D;">
                Tersedia sebelum ujian berjalan atau setelah ujian selesai.
            </div>
        </div>

        <!-- Help Section -->
        <div class="help-link">
            Terkendala masuk / akun terkunci? <a href="#" id="helpLink">Minta Bantuan Pengawas</a>
            <div id="helpHint" style="display: none; margin-top: 10px; padding: 14px; background: #F1F5F9; border: 1px solid #E2E8F0; border-radius: 12px; font-size: 13px; color: var(--text-muted); text-align: left;">
                <div style="margin-bottom: 10px; color: #334155; font-weight: 500;">
                    Masukkan <strong>Username</strong> dan <strong>Password</strong> Anda pada form di atas terlebih dahulu, lalu pilih jenis bantuan yang ingin dikirim ke layar Pengawas / Admin:
                </div>
                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <button type="button" class="btn-access-request" data-request-type="unban"
                            style="flex: 1; min-width: 140px; padding: 9px 12px; border-radius: 8px; border: 1px solid #DC2626; background: #FEF2F2; color: #B91C1C; font-weight: 600; font-size: 12.5px; cursor: pointer;">
                        🔓 Request Unban
                    </button>
                    <button type="button" class="btn-access-request" data-request-type="reset_session"
                            style="flex: 1; min-width: 140px; padding: 9px 12px; border-radius: 8px; border: 1px solid #2563EB; background: #EFF6FF; color: #1D4ED8; font-weight: 600; font-size: 12.5px; cursor: pointer;">
                        🔄 Request Reset Sesi
                    </button>
                </div>
            </div>
        </div>
    </div>

    <?php if ($hasToast): ?>
    <script src="<?= base_url('vendor/sweetalert2/sweetalert2.min.js?v=1.1') ?>" defer></script>
    <script>
    window.addEventListener('load', function() {
        if (typeof Swal === 'undefined') return;
        const Toast = Swal.mixin({
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 4000,
            timerProgressBar: true,
            didOpen: (toast) => {
                toast.addEventListener('mouseenter', Swal.stopTimer);
                toast.addEventListener('mouseleave', Swal.resumeTimer);
            }
        });

        <?php if (session()->getFlashdata('success')): ?>
        Toast.fire({ icon: 'success', title: '<?= addslashes(session()->getFlashdata('success')) ?>' });
        <?php endif; ?>
    });
    </script>
    <?php endif; ?>

    <?php include __DIR__ . '/../layouts/_password_toggle.php'; ?>
    <script>
    document.getElementById('helpLink').addEventListener('click', function(e) {
        e.preventDefault();
        var hint = document.getElementById('helpHint');
        hint.style.display = hint.style.display === 'none' ? 'block' : 'none';
    });

    var loginForm = document.querySelector('form');
    var sebUrlEl = document.getElementById('sebUrlInput');
    var sebHashEl = document.getElementById('sebCkHashInput');
    var sebKeysPromise = null;

    function getSebApi() {
        var win = typeof window !== 'undefined' ? window : null;
        return win ? win.SafeExamBrowser : undefined;
    }

    function captureSebHash() {
        var seb = getSebApi();
        var hash = (seb && seb.security && seb.security.configKey) ? String(seb.security.configKey).trim() : '';
        if (hash && sebUrlEl && typeof window !== 'undefined' && window.location) {
            sebUrlEl.value = window.location.href.split('#')[0];
        }
        if (hash && sebHashEl) {
            sebHashEl.value = hash;
        }
        return hash;
    }

    function populateSebKeys() {
        var existing = captureSebHash();
        if (existing) {
            return Promise.resolve(true);
        }
        var seb = getSebApi();
        if (!seb || !seb.security) {
            return Promise.resolve(false);
        }
        if (typeof seb.security.updateKeys !== 'function') {
            return Promise.resolve(!!captureSebHash());
        }
        if (sebKeysPromise) return sebKeysPromise;
        sebKeysPromise = new Promise(function(resolve) {
            var settled = false;
            function finishSeb() {
                if (settled) return;
                settled = true;
                clearTimeout(timer);
                resolve(!!captureSebHash());
            }
            var timer = setTimeout(finishSeb, 2000);
            try {
                // Named global function wajib untuk SEB iOS/macOS WKWebView (callback.name)
                window.__cbtSebLoginKeysReady = function __cbtSebLoginKeysReady() { finishSeb(); };
                seb.security.updateKeys(window.__cbtSebLoginKeysReady);
            } catch (err) {
                finishSeb();
            }
        });
        return sebKeysPromise;
    }

    populateSebKeys();
    if (typeof window !== 'undefined' && window.addEventListener) {
        window.addEventListener('load', function() {
            if (!sebHashEl || !sebHashEl.value) {
                sebKeysPromise = null;
                populateSebKeys();
            }
        });
    }

    loginForm.addEventListener('submit', function(e) {
        var btn = document.getElementById('btnSubmit');
        if (btn.classList.contains('loading')) {
            e.preventDefault(); // Batalkan submit jika sudah loading
            return;
        }

        var seb = getSebApi();
        if (seb && seb.security && sebHashEl && !sebHashEl.value) {
            e.preventDefault();
            populateSebKeys().then(function() {
                btn.classList.add('loading');
                btn.innerHTML = '<span class="spinner"></span> Memproses...';
                btn.disabled = true;
                loginForm.submit();
            });
            return;
        }
        
        // Tambahkan class loading dan ubah konten menjadi spinner
        btn.classList.add('loading');
        setTimeout(function() {
            btn.innerHTML = '<span class="spinner"></span> Memproses...';
            btn.disabled = true;
        }, 10);
    });

    (function() {
        var pollTimer = null;
        var currentRequestId = 0;
        var currentPollToken = '';
        var csrfInput = document.querySelector('input[name="<?= csrf_token() ?>"]');
        var statusBox = document.getElementById('accessRequestStatusBox');

        function showStatusBox(state, text) {
            if (!statusBox) return;
            statusBox.style.display = 'block';
            if (state === 'pending') {
                statusBox.style.background = '#EFF6FF';
                statusBox.style.border = '1px solid #93C5FD';
                statusBox.style.color = '#1E40AF';
            } else if (state === 'approved') {
                statusBox.style.background = '#DCFCE7';
                statusBox.style.border = '1px solid #86EFAC';
                statusBox.style.color = '#15803D';
            } else if (state === 'info') {
                statusBox.style.background = '#FEF3C7';
                statusBox.style.border = '1px solid #FCD34D';
                statusBox.style.color = '#92400E';
            } else {
                statusBox.style.background = '#FEF2F2';
                statusBox.style.border = '1px solid #FCA5A5';
                statusBox.style.color = '#B91C1C';
            }
            statusBox.textContent = text;
        }

        function startPollingStatus(reqId, pollToken) {
            currentRequestId = reqId;
            currentPollToken = pollToken || '';
            if (pollTimer) clearInterval(pollTimer);
            pollTimer = setInterval(function() {
                if (!currentRequestId || !currentPollToken) return;
                fetch('<?= base_url('auth/access-request-status') ?>?request_id=' + encodeURIComponent(currentRequestId) + '&poll_token=' + encodeURIComponent(currentPollToken), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                })
                .then(function(r) {
                    if (r.status === 403 || r.status === 404) {
                        clearInterval(pollTimer);
                        pollTimer = null;
                        return null;
                    }
                    return r.json().catch(function() { return null; });
                })
                .then(function(data) {
                    if (!data || data.status !== 'success') return;
                    if (data.request_status === 'approved' || data.request_status === 'superseded') {
                        clearInterval(pollTimer);
                        pollTimer = null;
                        showStatusBox('approved', '✅ ' + (data.message || 'Permintaan disetujui! Silakan langsung login kembali.'));
                        var errAlert = document.getElementById('loginErrorAlert');
                        if (errAlert) errAlert.style.display = 'none';
                    } else if (data.request_status === 'rejected') {
                        clearInterval(pollTimer);
                        pollTimer = null;
                        showStatusBox('error', '❌ ' + (data.message || 'Permintaan ditolak oleh Pengawas/Admin.'));
                    }
                })
                .catch(function() {});
            }, 4000);
        }

        document.querySelectorAll('.btn-access-request').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var reqType = btn.getAttribute('data-request-type') || 'unban';
                var hasPendingSession = btn.getAttribute('data-has-pending-session') === '1';
                var usernameEl = document.getElementById('username');
                var passwordEl = document.getElementById('password');
                var username = usernameEl ? usernameEl.value.trim() : '';
                var password = passwordEl ? passwordEl.value : '';

                if (!username) {
                    showStatusBox('error', '⚠️ Masukkan Username Anda terlebih dahulu pada kolom di atas.');
                    if (usernameEl) usernameEl.focus();
                    return;
                }
                if (!hasPendingSession && !password) {
                    showStatusBox('error', '⚠️ Masukkan Username dan Password Anda terlebih dahulu pada kolom di atas.');
                    if (passwordEl) passwordEl.focus();
                    return;
                }

                btn.disabled = true;
                var origText = btn.innerHTML;
                btn.textContent = 'Mengirim...';

                var formData = new URLSearchParams();
                formData.append('username', username);
                formData.append('password', password);
                formData.append('request_type', reqType);
                if (csrfInput) {
                    formData.append(csrfInput.name, csrfInput.value);
                }

                fetch('<?= base_url('auth/access-request') ?>', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    },
                    body: formData.toString()
                })
                .then(function(r) {
                    return r.json().catch(function() { return null; }).then(function(data) {
                        return { status: r.status, body: data };
                    });
                })
                .then(function(resp) {
                    var res = resp && resp.body;
                    if (res && res.csrf_hash && csrfInput) {
                        csrfInput.value = res.csrf_hash;
                    }
                    if (res && res.status === 'not_required') {
                        showStatusBox('info', 'ℹ️ ' + res.message);
                        btn.innerHTML = origText;
                        btn.disabled = false;
                        return;
                    }
                    if (res && res.status === 'success') {
                        showStatusBox('pending', '⏳ ' + res.message);
                        btn.textContent = 'Menunggu Persetujuan Pengawas...';
                        if (res.request && res.request.id) {
                            startPollingStatus(res.request.id, res.request.poll_token || '');
                        }
                    } else {
                        showStatusBox('error', '⚠️ ' + ((res && res.message) ? res.message : 'Gagal mengirim permintaan (HTTP ' + (resp ? resp.status : 'error') + ').'));
                        btn.innerHTML = origText;
                        btn.disabled = false;
                    }
                })
                .catch(function() {
                    showStatusBox('error', '⚠️ Gagal terhubung ke server. Periksa koneksi jaringan Anda.');
                    btn.innerHTML = origText;
                    btn.disabled = false;
                });
            });
        });

        var kioskWrap = document.getElementById('webKioskExitWrap');
        var kioskBtn = document.getElementById('btnWebKioskExit');
        var kioskErr = document.getElementById('webKioskExitErr');
        try {
            if (window.CBTKioskClearExamState) window.CBTKioskClearExamState();
            else if (window.sessionStorage) {
                sessionStorage.removeItem('cbt_kiosk_exam_finished');
                sessionStorage.removeItem('cbt_kiosk_ws_token');
            }
        } catch (e) {}
        if (kioskWrap && kioskBtn && window.CommsBridge && typeof window.CommsBridge.requestExit === 'function') {
            kioskWrap.style.display = 'block';
            window.addEventListener('exit_denied', function() {
                kioskBtn.disabled = false;
                kioskBtn.textContent = 'Keluar dari Aplikasi Kiosk';
                if (kioskErr) {
                    kioskErr.textContent = 'Kunci kiosk belum bisa dilepas. Periksa apakah masih ada ujian aktif atau hubungi pengawas.';
                    kioskErr.style.display = 'block';
                }
            });
            kioskBtn.addEventListener('click', function() {
                if (!confirm('Keluar dari aplikasi CBT Kiosk?')) return;
                var devId = '';
                try {
                    if (typeof window.CommsBridge.getDeviceId === 'function') {
                        devId = window.CommsBridge.getDeviceId() || '';
                    }
                } catch (e) {}
                kioskBtn.disabled = true;
                kioskBtn.textContent = 'Memeriksa status perangkat…';
                if (kioskErr) kioskErr.style.display = 'none';
                fetch('<?= base_url('api/kiosk/login-exit-token') ?>', {
                    method: 'POST',
                    credentials: 'include',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'kiosk-bundle'
                    },
                    body: 'device_id=' + encodeURIComponent(devId)
                })
                .then(function(r) {
                    return r.json().catch(function() { return null; }).then(function(j) { return { ok: r.ok, j: j }; });
                })
                .then(function(resp) {
                    if (resp && resp.ok && resp.j && resp.j.status === 'ok' && resp.j.token) {
                        kioskBtn.textContent = 'Melepas kunci kiosk…';
                        window.CommsBridge.requestExit(resp.j.token);
                    } else {
                        kioskBtn.disabled = false;
                        kioskBtn.textContent = 'Keluar dari Aplikasi Kiosk';
                        if (kioskErr) {
                            kioskErr.textContent = (resp && resp.j && resp.j.message) ? resp.j.message : 'Gagal melepaskan kunci kiosk.';
                            kioskErr.style.display = 'block';
                        }
                    }
                })
                .catch(function() {
                    kioskBtn.disabled = false;
                    kioskBtn.textContent = 'Keluar dari Aplikasi Kiosk';
                    if (kioskErr) {
                        kioskErr.textContent = 'Tidak dapat terhubung ke server untuk verifikasi keluar.';
                        kioskErr.style.display = 'block';
                    }
                });
            });
        }
    })();
    </script>

</body>
</html>
