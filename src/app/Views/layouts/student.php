<?php
$settingModel = new \App\Models\SettingModel();
$primaryColor = $settingModel->getValue('primary_color', '#0d6efd');
$secondaryColor = $settingModel->getValue('secondary_color', '#f4f6f9');
$textColor = $settingModel->getValue('text_color', '#212529');
$fontFamily = $settingModel->getValue('font_family', 'Inter');
$borderRadius = $settingModel->getValue('border_radius', '8');
$appLogo = $settingModel->getValue('app_logo', '');
$appFavicon = $settingModel->getValue('app_favicon', '');
$faviconUrl = !empty($appFavicon) ? base_url($appFavicon) : (!empty($appLogo) ? base_url($appLogo) : base_url('favicon.ico'));
$appName = $settingModel->getValue('app_name', 'Sistem Ujian');
$appDescription = $settingModel->getValue('app_description', 'Aplikasi Ujian Berbasis Komputer');
$siteAuthor = $settingModel->getValue('site_author', 'Sistem Ujian Online');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $this->renderSection('page_title') ?> - <?= esc($appName) ?></title>
    <link rel="icon" href="<?= $faviconUrl ?>">
    <link rel="shortcut icon" href="<?= $faviconUrl ?>">
    <!-- Dynamic Font -->
    <link href="<?= base_url('assets/css/' . ($fontFamily === 'Inter' ? 'inter' : 'outfit') . '.css?v=1.1') ?>" rel="stylesheet">
    <!-- Bootstrap 5 CSS -->
    <link href="<?= base_url('vendor/bootstrap/css/bootstrap.min.css?v=1.1') ?>" rel="stylesheet">
    <!-- Load icons synchronously for student dashboard -->
    <link href="<?= base_url('vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=1.1') ?>" rel="stylesheet">
    <!-- Custom CSS -->
    <style>
        :root {
            --color-background: <?= $secondaryColor ?>;
            --color-primary: <?= $primaryColor ?>;
            --color-primary-rgb: <?= sscanf($primaryColor, "#%02x%02x%02x")[0] ?>, <?= sscanf($primaryColor, "#%02x%02x%02x")[1] ?>, <?= sscanf($primaryColor, "#%02x%02x%02x")[2] ?>;
            --color-primary-dark: color-mix(in srgb, var(--color-primary) 85%, black);
            --color-surface: #ffffff;
            --color-text: <?= $textColor ?>;
            --color-text-muted: #6c757d;
            --color-danger: #dc3545;
            --color-warning: #ffc107;
            --custom-radius: <?= esc($borderRadius) ?>px;
        }
        body {
            background-color: var(--color-background);
            color: var(--color-text);
            font-family: '<?= esc($fontFamily) ?>', sans-serif;
            font-size: 0.95rem;
            -webkit-font-smoothing: antialiased;
            text-rendering: optimizeLegibility;
        }
        h1, h2, h3, h4, .display-1, .display-2, .display-3 {
            text-wrap: balance;
        }
        :focus-visible {
            outline: 3px solid rgba(var(--color-primary-rgb), 0.35);
            outline-offset: 2px;
            border-radius: 4px;
        }
        .skip-link {
            position: absolute;
            left: -9999px;
            top: 0;
            z-index: 2000;
            background: var(--color-primary);
            color: #fff;
            padding: 0.6rem 1.2rem;
            border-radius: 0 0 12px 0;
            font-weight: 600;
            text-decoration: none;
        }
        .skip-link:focus {
            left: 0;
        }
        .btn, .card, .modal-content, .form-control, .form-select, .alert, .badge {
            border-radius: var(--custom-radius);
        }
        .bg-primary { background-color: var(--color-primary) !important; }
        .text-primary { color: var(--color-primary) !important; }
        .btn-primary { background-color: var(--color-primary); border-color: var(--color-primary); color: #fff; }
        .btn-outline-primary { color: var(--color-primary); border-color: var(--color-primary); }
        .btn-outline-primary:hover { background-color: var(--color-primary); color: #fff; }
        .navbar-brand {
            font-weight: 700;
            letter-spacing: 0.5px;
        }
        .main-content {
            min-height: calc(100dvh - 140px);
            padding: 2rem 0;
        }
        .footer {
            background-color: #fff;
            border-top: 1px solid #e9ecef;
            padding: 1.5rem 0;
            margin-top: auto;
        }
    </style>
    <script src="<?= base_url('vendor/sweetalert2/sweetalert2.min.js?v=1.1') ?>"></script>
    <?= $this->renderSection('styles') ?>
    <?php include __DIR__ . '/_frontend_config.php'; ?>
</head>
<body class="d-flex flex-column min-vh-100">
    <a class="skip-link" href="#main-content">Lewati ke konten</a>

    <!-- Top Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary sticky-top shadow-sm">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center" href="<?= base_url('/student') ?>">
                <?php if ($appLogo): ?>
                    <img src="<?= base_url($appLogo) ?>" alt="Logo" style="height: 30px; margin-right: 10px;">
                <?php else: ?>
                    <i class="bi bi-mortarboard-fill me-2 fs-4"></i>
                <?php endif; ?>
                <?= esc($appName) ?>
            </a>
            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navbarStudent">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarStudent">
                <ul class="navbar-nav ms-auto align-items-center">
                    <?php if (in_array(session('role'), ['admin', 'guru'])): ?>
                    <li class="nav-item me-3">
                        <a href="<?= base_url('admin/dashboard') ?>" class="btn btn-warning btn-sm rounded-pill px-3 fw-bold shadow-sm">
                            <i class="bi bi-shield-lock-fill me-1"></i> Admin Panel
                        </a>
                    </li>
                    <?php endif; ?>
                    <li class="nav-item dropdown me-3">
                        <a class="nav-link dropdown-toggle text-white-50" href="#" id="langDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-globe"></i> <?= strtoupper(session('lang') ?? config('App')->defaultLocale) ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0" aria-labelledby="langDropdown">
                            <li><a class="dropdown-item <?= (session('lang') == 'id' || !session('lang')) ? 'active' : '' ?>" href="<?= base_url('lang/id') ?>">Indonesia</a></li>
                            <li><a class="dropdown-item <?= session('lang') == 'en' ? 'active' : '' ?>" href="<?= base_url('lang/en') ?>">English</a></li>
                        </ul>
                    </li>
                    <li class="nav-item me-3">
                        <span class="nav-link text-white-50"><i class="bi bi-person-circle me-1"></i> <?= esc(session('firstname') . ' ' . session('lastname')) ?></span>
                    </li>
                    <li class="nav-item">
                        <a href="#" onclick="event.preventDefault(); document.getElementById('logout-form').submit();" class="btn btn-outline-light btn-sm rounded-pill px-3">
                            <?= lang('App.logout') ?> <i class="bi bi-box-arrow-right ms-1"></i>
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content" id="main-content" tabindex="-1">
        <div class="container">
            <?= $this->renderSection('content') ?>
        </div>
    </div>

    <!-- Footer -->
    <footer class="footer text-center mt-auto py-3">
        <div class="container">
            <span class="text-muted small">
                &copy; <?= date('Y') ?> <strong><?= esc($siteAuthor ?? 'CBT-MF') ?></strong>. All rights reserved.<br>
                <?= esc($appDescription ?? 'Computer Based Test') ?> | Ver <?= esc(\App\Libraries\FrontendConfig::value('app_version', '2.0.0')) ?>
            </span>
        </div>
    </footer>

    <!-- Bootstrap 5 JS Bundle with Popper -->
    <script src="<?= base_url('vendor/bootstrap/js/bootstrap.bundle.min.js?v=1.1') ?>"></script>
    
    <script src="<?= base_url('assets/activity-polling.js?v=' . filemtime(FCPATH . 'assets/activity-polling.js')) ?>" data-client="<?= (int) session('user_id') ?>" data-csrf-name="<?= esc(csrf_token()) ?>"></script>
    <!-- Keep-Alive & Online Sync -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const APP_CFG = window.APP_CONFIG || {};
            const dashboardPath = /(?:^|\/)(?:student|admin)(?:\/dashboard)?\/?$/.test(window.location.pathname);
            CbtPolling.create({
                key: 'presence', task: dashboardPath ? 'dashboard' : 'presence', interval: dashboardPath ? 10000 : 60000,
                run: signal => CbtPolling.request('<?= base_url('/api/keep-alive') ?>', {
                    method: 'POST', signal, headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': '<?= csrf_hash() ?>' }
                })
            }).start();

            if (typeof window.SafeExamBrowser !== 'undefined' && window.SafeExamBrowser.security && typeof window.SafeExamBrowser.security.updateKeys === 'function') {
                window.__cbtVerifySebPromise = new Promise(function(resolve) {
                    var settled = false;
                    var timer = setTimeout(function() { if (!settled) { settled = true; resolve(false); } }, 1500);
                    try {
                        window.SafeExamBrowser.security.updateKeys(function() {
                            if (settled) return;
                            var hash = window.SafeExamBrowser.security.configKey || '';
                            if (!hash) { settled = true; clearTimeout(timer); resolve(false); return; }
                            var body = new URLSearchParams();
                            body.set('url', window.location.href.split('#')[0]);
                            body.set('config_key_hash', hash);
                            fetch('<?= base_url('api/seb/verify') ?>', {
                                method: 'POST',
                                credentials: 'same-origin',
                                headers: {
                                    'Content-Type': 'application/x-www-form-urlencoded',
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'X-CSRF-TOKEN': '<?= csrf_hash() ?>'
                                },
                                body: body.toString()
                            }).then(function(r) {
                                settled = true;
                                clearTimeout(timer);
                                resolve(r.ok);
                            }).catch(function() {
                                settled = true;
                                clearTimeout(timer);
                                resolve(false);
                            });
                        });
                    } catch (e) {
                        settled = true;
                        clearTimeout(timer);
                        resolve(false);
                    }
                });
            }
        });
    </script>
    
    <?= $this->renderSection('scripts') ?>
    <form id="logout-form" action="<?= base_url('logout') ?>" method="POST" style="display: none;">
        <?= csrf_field() ?>
    </form>
</body>
</html>
