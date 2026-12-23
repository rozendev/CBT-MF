<?php
$settingModel   = new \App\Models\SettingModel();
$primaryColor   = \App\Libraries\AppearanceHelper::sanitizeHex((string) $settingModel->getValue('primary_color', '#0e8a6b'), '#0e8a6b');
$primaryRgbStr  = \App\Libraries\AppearanceHelper::hexToRgbString($primaryColor, '#0e8a6b');
$secondaryColor = \App\Libraries\AppearanceHelper::sanitizeHex((string) $settingModel->getValue('secondary_color', '#f4f5f6'), '#f4f5f6');
$textColor      = \App\Libraries\AppearanceHelper::sanitizeHex((string) $settingModel->getValue('text_color', '#131517'), '#131517');
$fontFamily     = \App\Libraries\AppearanceHelper::sanitizeFontFamily((string) $settingModel->getValue('font_family', 'Outfit'), 'Outfit');
$borderRadius   = (string) \App\Libraries\AppearanceHelper::sanitizeBorderRadius($settingModel->getValue('border_radius', '12'), 12);
$appLogo = $settingModel->getValue('app_logo', '');
$appFavicon = $settingModel->getValue('app_favicon', '');
$faviconUrl = !empty($appFavicon) ? base_url($appFavicon) : (!empty($appLogo) ? base_url($appLogo) : base_url('favicon.ico'));
$appName = $settingModel->getValue('app_name', 'CBT-MF');
$appDescription = $settingModel->getValue('app_description', 'Aplikasi Ujian Berbasis Komputer');
$siteAuthor = $settingModel->getValue('site_author', 'Sistem Ujian Online');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= esc($appDescription) ?>">
    <title><?= $this->renderSection('page_title') ?> — <?= esc($appName) ?></title>
    <link rel="icon" href="<?= $faviconUrl ?>">
    <!-- Dynamic Font -->
    <link href="<?= base_url('assets/css/' . ($fontFamily === 'Inter' ? 'inter' : 'outfit') . '.css?v=2') ?>" rel="stylesheet">
    <!-- Bootstrap 5 CSS -->
    <link href="<?= base_url('vendor/bootstrap/css/bootstrap.min.css?v=1.1') ?>" rel="stylesheet">
    <!-- Non-blocking icons CSS (font-display: swap) agar tidak menahan FCP/LCP -->
    <link href="<?= base_url('vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=1.2') ?>" rel="stylesheet" media="print" onload="this.media='all'">
    <noscript><link href="<?= base_url('vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=1.2') ?>" rel="stylesheet"></noscript>
    <link href="<?= base_url('assets/css/cbt-theme.css?v=' . (@filemtime(FCPATH . 'assets/css/cbt-theme.css') ?: '1')) ?>" rel="stylesheet">
    <script>(function(){try{var k=document.documentElement.getAttribute('data-kiosk-theme');var t=(k==='dark'||k==='light')?k:(localStorage.getItem('theme')||'light');document.documentElement.setAttribute('data-theme',t==='dark'?'dark':'light');}catch(_){}})();</script>
    <script src="<?= base_url('assets/cbt-proto.js?v=' . (@filemtime(FCPATH . 'assets/cbt-proto.js') ?: '1')) ?>"></script>
    <script defer src="<?= base_url('assets/cbt-theme.js?v=' . (@filemtime(FCPATH . 'assets/cbt-theme.js') ?: '1')) ?>"></script>
    <script defer src="<?= base_url('vendor/sweetalert2/sweetalert2.min.js?v=1.1') ?>"></script>
    <!-- Custom CSS -->
    <style>
        :root {
            --color-background: <?= $secondaryColor ?>;
            --color-primary: <?= $primaryColor ?>;
            --color-primary-rgb: <?= $primaryRgbStr ?>;
            --color-primary-dark: color-mix(in srgb, var(--color-primary) 85%, black);
            --color-surface: #ffffff;
            --color-text: <?= $textColor ?>;
            --color-text-muted: #6c757d;
            --color-danger: #dc3545;
            --color-warning: #ffc107;
            --custom-radius: <?= esc($borderRadius) ?>px;
            --control-radius: clamp(6px, var(--custom-radius), 10px);
        }
        body {
            background-color: var(--color-background);
            color: var(--color-text);
            font-family: '<?= esc($fontFamily) ?>', sans-serif;
            font-size: 0.95rem;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
            overflow-x: hidden;
        }
        /* text-rendering/text-wrap sengaja dihapus: biaya shaping & line-breaking
           tambahan ini terasa di CPU entry-level tanpa manfaat visual berarti. */
        .num, .mono, .badge, .page-link, .table td, .footer {
            font-variant-numeric: tabular-nums;
        }
        :focus-visible {
            outline: 2px solid var(--color-primary);
            outline-offset: 2px;
            box-shadow: 0 0 0 4px rgba(var(--color-primary-rgb), 0.28);
            border-radius: 6px;
        }
        .navbar :focus-visible {
            outline: 2px solid #ffffff;
            outline-offset: 2px;
            box-shadow: 0 0 0 4px rgba(255, 255, 255, 0.28);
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
        .card {
            border: 1px solid rgba(16, 24, 40, 0.08);
            box-shadow: 0 1px 2px rgba(16, 24, 40, 0.04), 0 12px 28px -18px rgba(16, 24, 40, 0.14);
        }
        .dropdown-menu {
            border: 1px solid rgba(16, 24, 40, 0.08);
            border-radius: 14px;
            padding: 4px;
            box-shadow: 0 1px 2px rgba(16, 24, 40, 0.06), 0 16px 36px -14px rgba(16, 24, 40, 0.18);
        }
        .dropdown-item {
            border-radius: 10px;
            font-size: 0.88rem;
        }
        .dropdown-item.active, .dropdown-item:active {
            background-color: var(--color-primary);
            color: #fff;
        }
        .page-link {
            border-radius: 8px !important;
            margin: 0 2px;
        }
        .bg-primary { background-color: var(--color-primary) !important; }
        .text-primary { color: var(--color-primary) !important; }
        .btn-primary { background-color: var(--color-primary); border-color: var(--color-primary); color: #fff; }
        .btn-outline-primary { color: var(--color-primary); border-color: var(--color-primary); }
        .btn-outline-primary:hover { background-color: var(--color-primary); color: #fff; }
        .navbar-brand {
            font-weight: 700;
            letter-spacing: -0.015em;
        }
        .student-nav-user {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            color: rgba(255, 255, 255, 0.92);
            font-size: 0.88rem;
            font-weight: 500;
            padding: 0.375rem 0.5rem;
        }
        .student-nav-lang {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            color: rgba(255, 255, 255, 0.94) !important;
            font-size: 0.84rem;
            font-weight: 600;
            padding: 0.4rem 0.75rem;
            border-radius: var(--control-radius);
            border: 1px solid rgba(255, 255, 255, 0.24);
            background-color: rgba(255, 255, 255, 0.06);
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }
        .student-nav-lang:hover, .student-nav-lang:focus-visible {
            color: #ffffff !important;
            background-color: rgba(255, 255, 255, 0.16);
            border-color: rgba(255, 255, 255, 0.48);
        }
        .student-nav-admin {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            border-radius: var(--control-radius) !important;
            background-color: #fbbf24;
            border: 1px solid rgba(0, 0, 0, 0.1);
            color: #131517;
            font-size: 0.84rem;
            font-weight: 700;
            padding: 0.42rem 0.85rem;
            text-decoration: none;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.12);
            transition: background-color 0.15s ease;
        }
        .student-nav-admin:hover, .student-nav-admin:focus-visible {
            background-color: #f59e0b;
            color: #131517;
        }
        .student-nav-logout {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            border-radius: var(--control-radius) !important;
            border: 1px solid rgba(255, 255, 255, 0.42);
            background-color: rgba(255, 255, 255, 0.08);
            color: #ffffff;
            font-size: 0.84rem;
            font-weight: 600;
            padding: 0.42rem 0.85rem;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }
        .student-nav-logout:hover, .student-nav-logout:focus-visible {
            background-color: rgba(255, 255, 255, 0.18);
            border-color: #ffffff;
            color: #ffffff;
        }
        .main-content {
            flex: 1 0 auto;
            padding: 2rem 0;
        }
        /* Mobile-only Student Sidebar Drawer (< 992px) */
        .student-sidebar {
            width: 280px !important;
            max-width: 85vw;
            background-color: var(--bg-surface, var(--color-surface, #fff));
            color: var(--text-primary, #131517);
            border-right: 1px solid var(--border-color, rgba(16, 24, 40, 0.1));
        }
        .student-sidebar .offcanvas-header {
            background-color: var(--color-primary);
            color: #ffffff;
            padding: 1rem 1.15rem;
        }
        .student-sidebar-user {
            display: flex;
            align-items: center;
            gap: 0.65rem;
            padding: 0.85rem 1rem;
            border-bottom: 1px solid var(--border-color, rgba(16, 24, 40, 0.08));
            background-color: var(--bg-raised, rgba(16, 24, 40, 0.02));
        }
        .student-sidebar-nav {
            display: flex;
            flex-direction: column;
            gap: 4px;
            padding: 0.75rem;
        }
        .student-sidebar-link {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.68rem 0.85rem;
            border-radius: var(--control-radius);
            color: var(--text-primary, #131517);
            text-decoration: none;
            font-size: 0.92rem;
            font-weight: 500;
            transition: background-color 0.15s ease, color 0.15s ease;
        }
        .student-sidebar-link:hover,
        .student-sidebar-link:focus-visible {
            background-color: rgba(var(--color-primary-rgb), 0.08);
            color: var(--color-primary);
        }
        .student-sidebar-link.active {
            background-color: rgba(var(--color-primary-rgb), 0.13);
            color: var(--color-primary);
            font-weight: 700;
        }
        [data-theme="dark"] .student-sidebar-link.active {
            color: color-mix(in srgb, var(--color-primary) 55%, #ffffff);
        }
        .student-sidebar-foot {
            margin-top: auto;
            padding: 0.85rem;
            border-top: 1px solid var(--border-color, rgba(16, 24, 40, 0.08));
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }
        .footer {
            background-color: var(--color-surface);
            border-top: 1px solid rgba(16, 24, 40, 0.08);
            padding: 1rem 0;
            margin-top: auto;
        }
    </style>
    <?= $this->renderSection('styles') ?>
    <?php include __DIR__ . '/_frontend_config.php'; ?>
</head>
<body class="d-flex flex-column min-vh-100">
    <a class="skip-link" href="#main-content">Lewati ke konten</a>

    <!-- Top Navbar -->
    <?php
        $learningOn = \App\Libraries\LearningModule::isEnabled();
        $curUri     = trim((string) service('uri')->getPath(), '/');
        $isStaff    = in_array(session('role'), ['admin', 'guru'], true);
        $fullName   = trim((string) (session('firstname') . ' ' . session('lastname')));
        $curLang    = (string) (session('lang') ?? config('App')->defaultLocale);
    ?>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary sticky-top shadow-sm">
        <div class="container">
            <button class="navbar-toggler border-0 me-2 d-lg-none" type="button"
                    data-bs-toggle="offcanvas" data-bs-target="#studentMobileSidebar"
                    aria-controls="studentMobileSidebar" aria-label="Buka menu navigasi">
                <span class="navbar-toggler-icon"></span>
            </button>
            <a class="navbar-brand d-flex align-items-center me-auto" href="<?= base_url('/student') ?>">
                <?php if ($appLogo): ?>
                    <img src="<?= base_url($appLogo) ?>" alt="Logo" width="30" height="30" style="width: 30px; height: 30px; object-fit: contain; margin-right: 10px; border-radius: 6px;">
                <?php else: ?>
                    <i class="bi bi-mortarboard-fill me-2 fs-4" aria-hidden="true"></i>
                <?php endif; ?>
                <span><?= esc($appName) ?></span>
            </a>

            <!-- Desktop Horizontal Navbar (>= 992px) -->
            <div class="collapse navbar-collapse d-none d-lg-flex" id="navbarStudent">
                <?php if ($learningOn): ?>
                    <ul class="navbar-nav me-auto mb-0 gap-1 ms-lg-3">
                        <li class="nav-item">
                            <a class="nav-link small fw-semibold <?= ($curUri === 'student/dashboard' || $curUri === 'student') ? 'active' : '' ?>" href="<?= base_url('student/dashboard') ?>">
                                <i class="bi bi-house-door me-1"></i>Beranda
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link small fw-semibold <?= str_starts_with($curUri, 'student/assignments') ? 'active' : '' ?>" href="<?= base_url('student/assignments') ?>">
                                <i class="bi bi-clipboard-check me-1"></i>Tugas
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link small fw-semibold <?= str_starts_with($curUri, 'student/materials') ? 'active' : '' ?>" href="<?= base_url('student/materials') ?>">
                                <i class="bi bi-book me-1"></i>Materi
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link small fw-semibold <?= str_starts_with($curUri, 'student/announcements') ? 'active' : '' ?>" href="<?= base_url('student/announcements') ?>">
                                <i class="bi bi-megaphone me-1"></i>Pengumuman
                            </a>
                        </li>
                    </ul>
                <?php endif; ?>
                <ul class="navbar-nav ms-auto align-items-lg-center gap-2">
                    <?php if ($isStaff): ?>
                    <li class="nav-item">
                        <a href="<?= base_url('admin/dashboard') ?>" class="btn btn-sm student-nav-admin">
                            <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
                            <span>Admin Panel</span>
                        </a>
                    </li>
                    <?php endif; ?>
                    <li class="nav-item">
                        <button type="button" class="btn btn-sm student-nav-logout" data-theme-toggle aria-label="Ganti Tema Gelap/Terang" title="Ganti Tema">
                            <i class="bi bi-moon-stars-fill" data-theme-toggle-icon aria-hidden="true"></i>
                        </button>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle student-nav-lang" href="#" id="langDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-globe" aria-hidden="true"></i>
                            <span><?= strtoupper($curLang) ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="langDropdown">
                            <li><a class="dropdown-item py-2 <?= ($curLang === 'id' || $curLang === '') ? 'active' : '' ?>" href="<?= base_url('lang/id') ?>">Indonesia</a></li>
                            <li><a class="dropdown-item py-2 <?= $curLang === 'en' ? 'active' : '' ?>" href="<?= base_url('lang/en') ?>">English</a></li>
                        </ul>
                    </li>
                    <li class="nav-item">
                        <span class="student-nav-user">
                            <i class="bi bi-person-circle" aria-hidden="true"></i>
                            <span><?= esc($fullName) ?></span>
                        </span>
                    </li>
                    <li class="nav-item">
                        <button type="submit" form="logout-form" class="btn btn-sm student-nav-logout">
                            <span><?= lang('App.logout') ?></span>
                            <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                        </button>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Mobile-Only Sidebar Drawer (< 992px) -->
    <div class="offcanvas offcanvas-start student-sidebar d-lg-none" tabindex="-1" id="studentMobileSidebar" aria-labelledby="studentMobileSidebarLabel">
        <div class="offcanvas-header">
            <div class="d-flex align-items-center gap-2" id="studentMobileSidebarLabel">
                <?php if ($appLogo): ?>
                    <img src="<?= base_url($appLogo) ?>" alt="Logo" width="26" height="26" style="width: 26px; height: 26px; object-fit: contain; border-radius: 5px;">
                <?php else: ?>
                    <i class="bi bi-mortarboard-fill fs-5" aria-hidden="true"></i>
                <?php endif; ?>
                <span class="fw-bold"><?= esc($appName) ?></span>
            </div>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Tutup menu"></button>
        </div>
        <div class="offcanvas-body p-0 d-flex flex-column">
            <div class="student-sidebar-user">
                <i class="bi bi-person-circle fs-3 text-secondary" aria-hidden="true"></i>
                <div class="min-w-0">
                    <div class="fw-semibold small text-truncate"><?= esc($fullName) ?></div>
                    <div class="text-secondary" style="font-size: 0.74rem;"><?= esc(ucfirst((string) (session('role') ?? 'siswa'))) ?></div>
                </div>
            </div>

            <nav class="student-sidebar-nav" aria-label="Menu Siswa">
                <a class="student-sidebar-link <?= ($curUri === 'student/dashboard' || $curUri === 'student') ? 'active' : '' ?>" href="<?= base_url('student/dashboard') ?>">
                    <i class="bi bi-house-door fs-5" aria-hidden="true"></i>
                    <span>Beranda &amp; Ujian</span>
                </a>
                <?php if ($learningOn): ?>
                    <a class="student-sidebar-link <?= str_starts_with($curUri, 'student/assignments') ? 'active' : '' ?>" href="<?= base_url('student/assignments') ?>">
                        <i class="bi bi-clipboard-check fs-5" aria-hidden="true"></i>
                        <span>Tugas</span>
                    </a>
                    <a class="student-sidebar-link <?= str_starts_with($curUri, 'student/materials') ? 'active' : '' ?>" href="<?= base_url('student/materials') ?>">
                        <i class="bi bi-book fs-5" aria-hidden="true"></i>
                        <span>Materi</span>
                    </a>
                    <a class="student-sidebar-link <?= str_starts_with($curUri, 'student/announcements') ? 'active' : '' ?>" href="<?= base_url('student/announcements') ?>">
                        <i class="bi bi-megaphone fs-5" aria-hidden="true"></i>
                        <span>Pengumuman</span>
                    </a>
                <?php endif; ?>
                <?php if ($isStaff): ?>
                    <hr class="my-2 opacity-25">
                    <a class="student-sidebar-link" href="<?= base_url('admin/dashboard') ?>">
                        <i class="bi bi-shield-lock-fill fs-5 text-warning" aria-hidden="true"></i>
                        <span>Admin Panel</span>
                    </a>
                <?php endif; ?>
            </nav>

            <div class="student-sidebar-foot">
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary flex-fill" data-theme-toggle aria-label="Ganti Tema Gelap/Terang">
                        <i class="bi bi-moon-stars-fill me-1" data-theme-toggle-icon aria-hidden="true"></i> Tema
                    </button>
                    <a class="btn btn-sm btn-outline-secondary <?= ($curLang === 'id' || $curLang === '') ? 'active' : '' ?>" href="<?= base_url('lang/id') ?>">ID</a>
                    <a class="btn btn-sm btn-outline-secondary <?= $curLang === 'en' ? 'active' : '' ?>" href="<?= base_url('lang/en') ?>">EN</a>
                </div>
                <button type="submit" form="logout-form" class="btn btn-sm btn-outline-danger w-100 fw-semibold">
                    <i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i> <?= lang('App.logout') ?>
                </button>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <main class="main-content" id="main-content" tabindex="-1">
        <div class="container">
            <?= $this->renderSection('content') ?>
        </div>
    </main>

    <!-- Footer -->
    <footer class="footer mt-auto">
        <div class="container d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2 text-center text-sm-start">
            <span class="text-muted small">
                &copy; <?= date('Y') ?> <strong><?= esc($siteAuthor ?? 'CBT-MF') ?></strong>. All rights reserved.
            </span>
            <span class="text-muted small">
                <?= esc($appDescription ?? 'Computer Based Test') ?> &middot; Ver <?= esc(\App\Libraries\FrontendConfig::value('app_version', '2.0.0')) ?>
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
            const POLL_CFG = APP_CFG.polling || {};
            const keepAliveMs = Number(POLL_CFG.keep_alive_student_ms) || 30000;
            CbtPolling.create({
                key: 'presence', task: 'presence', interval: keepAliveMs,
                run: signal => CbtPolling.request('<?= base_url('/api/keep-alive') ?>', {
                    method: 'POST', signal,
                    headers: {
                        'Accept': CbtProto.CONTENT_TYPE,
                        'Content-Type': CbtProto.CONTENT_TYPE,
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': CbtProto.getCsrfToken() || '<?= csrf_hash() ?>'
                    },
                    body: CbtProto.encode('KeepAliveRequest', { client_time_ms: Date.now() })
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
                            CbtProto.post('<?= base_url('api/seb/verify') ?>', 'SebVerifyRequest', 'SebVerifyResponse', {
                                url: window.location.href.split('#')[0],
                                config_key_hash: hash
                            }, {
                                headers: { 'X-CSRF-TOKEN': CbtProto.getCsrfToken() || '<?= csrf_hash() ?>' }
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
