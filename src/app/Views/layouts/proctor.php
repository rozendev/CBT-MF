<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $this->renderSection('title') ?> - Sistem Ujian (Proctor)</title>
    <meta name="csrf-header" content="<?= csrf_header() ?>">
    <meta name="csrf-token" content="<?= csrf_hash() ?>">
    
    <!-- Load from local vendor like admin.php -->
    <link href="<?= base_url('vendor/bootstrap/css/bootstrap.min.css?v=1.1') ?>" rel="stylesheet">
    <link href="<?= base_url('vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=1.1') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/css/outfit.css?v=1.1') ?>" rel="stylesheet">
    <!-- Alpine.js -->
    <script defer src="<?= base_url('vendor/alpinejs/alpine.min.js?v=3.14.8') ?>"></script>

    <style>
        :root {
            /* Neumorphism / Soft UI style from Admin */
            --bg-body: #f4f7fe;
            --bg-surface: #ffffff;
            --text-primary: #2b3674;
            --text-secondary: #a3aed1;
            --border-color: #e2e8f0;
            --card-shadow: 0 10px 30px rgba(0,0,0,0.03);
            --brand-color: #4318ff;
        }

        body {
            font-family: 'Outfit', sans-serif;
            background-color: var(--bg-body);
            color: var(--text-primary);
            font-size: 0.95rem;
            text-rendering: optimizeLegibility;
        }
        h1, h2, h3, h4, .display-1, .display-2, .display-3 {
            text-wrap: balance;
        }
        :focus-visible {
            outline: 3px solid rgba(67, 24, 255, 0.35);
            outline-offset: 2px;
            border-radius: 4px;
        }
        .skip-link {
            position: absolute;
            left: -9999px;
            top: 0;
            z-index: 2000;
            background: var(--brand-color);
            color: #fff;
            padding: 0.6rem 1.2rem;
            border-radius: 0 0 12px 0;
            font-weight: 600;
            text-decoration: none;
        }
        .skip-link:focus {
            left: 0;
        }

        .proctor-navbar {
            background-color: var(--bg-surface);
            box-shadow: 0 4px 15px rgba(0,0,0,0.02);
            padding: 0.8rem 1rem;
        }

        .navbar-brand {
            color: var(--text-primary) !important;
            display: flex;
            align-items: center;
        }

        .navbar-brand .icon-box {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 32px;
            background: var(--brand-color);
            color: white;
            border-radius: 8px;
            font-size: 1.1rem;
        }

        .card {
            border: 1px solid var(--border-color);
            border-radius: 16px;
            background: var(--bg-surface);
            box-shadow: var(--card-shadow);
        }

        .card-header {
            background: transparent;
            border-bottom: 1px solid var(--border-color);
            padding: 1.25rem 1.5rem;
        }
    </style>
    
    <?= $this->renderSection('styles') ?>
    <?php include __DIR__ . '/_frontend_config.php'; ?>
</head>
<body>
    <a class="skip-link" href="#main-content">Lewati ke konten</a>

    <nav class="navbar navbar-expand-lg proctor-navbar">
        <div class="container-fluid px-4">
            <a class="navbar-brand fw-bold" href="<?= base_url('proctor') ?>">
                <div class="icon-box me-2"><i class="bi bi-shield-check"></i></div>
                Sistem Ujian <span class="text-secondary fw-normal ms-2">| Live Proctor</span>
            </a>
            
            <div class="d-flex align-items-center">
                <?php
                $displayName = trim((string) ($userName ?? ''));
                if ($displayName === '') {
                    $displayName = trim((string) (session('firstname') ?? '') . ' ' . (string) (session('lastname') ?? ''));
                }
                if ($displayName === '') {
                    $displayName = (string) (session('username') ?? 'Pengawas');
                }
                $displayRole = (string) ($userRole ?? session('role') ?? '');
                ?>
                <span class="text-secondary fw-medium me-4"><i class="bi bi-person-circle me-1"></i> <?= esc($displayName) ?> (<?= esc($displayRole) ?>)</span>
                
                <?php if (\App\Libraries\RolePolicy::canAccessAdminPanel($displayRole)): ?>
                    <a href="<?= base_url('admin/dashboard') ?>" class="btn btn-light text-primary btn-sm rounded-pill px-3 fw-medium me-2 border shadow-sm">
                        <i class="bi bi-arrow-left"></i> Panel Admin
                    </a>
                <?php endif; ?>
                
                <button type="submit" form="proctor-logout-form" class="btn btn-outline-danger btn-sm rounded-pill px-3 fw-medium">
                    <i class="bi bi-box-arrow-right"></i> Logout
                </button>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-4 px-4" id="main-content" tabindex="-1">
        <?php if(session()->getFlashdata('error')): ?>
            <div class="alert alert-danger border-0 shadow-sm rounded-3 alert-dismissible fade show" role="alert">
                <?= esc(session()->getFlashdata('error')) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        
        <?php if(session()->getFlashdata('success')): ?>
            <div class="alert alert-success border-0 shadow-sm rounded-3 alert-dismissible fade show" role="alert">
                <?= esc(session()->getFlashdata('success')) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <?= $this->renderSection('content') ?>
        
        <!-- Footer -->
        <footer class="text-center mt-auto py-3">
            <span class="text-muted small">
                &copy; <?= date('Y') ?> <strong>CBT-MF</strong>. All rights reserved. | Ver <?= esc(\App\Libraries\FrontendConfig::value('app_version', '1.30')) ?>
            </span>
        </footer>
    </div>

    <!-- Bootstrap JS -->
    <script src="<?= base_url('vendor/bootstrap/js/bootstrap.bundle.min.js?v=1.1') ?>"></script>
    <script src="<?= base_url('vendor/sweetalert2/sweetalert2.min.js?v=1.1') ?>"></script>
    <script src="<?= base_url('assets/activity-polling.js?v=' . (is_file(FCPATH . 'assets/activity-polling.js') ? filemtime(FCPATH . 'assets/activity-polling.js') : '1.1')) ?>" data-client="<?= (int) session('user_id') ?>" data-csrf-name="<?= esc(csrf_token()) ?>"></script>
    <script>
        if (window.CbtPolling) {
            window.CbtPolling.create({
                key: 'presence',
                task: 'presence',
                interval: 60000,
                run: signal => window.CbtPolling.request('<?= base_url('/api/keep-alive') ?>', {
                    method: 'POST',
                    signal,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': '<?= csrf_hash() ?>'
                    }
                })
            }).start();
        }
    </script>
    <?php include __DIR__ . '/_access_request_notifier.php'; ?>

    <?= $this->renderSection('scripts') ?>
    <form id="proctor-logout-form" action="<?= base_url('logout') ?>" method="POST" style="display: none;">
        <?= csrf_field() ?>
    </form>
</body>
</html>
