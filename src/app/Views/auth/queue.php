<?php
$settingModel = new \App\Models\SettingModel();
$primaryColor = $settingModel->getValue('primary_color', '#0e8a6b');
$navbarColor = $settingModel->getValue('navbar_color', 'rgba(19, 21, 23, 0.88)');
$textColor = $settingModel->getValue('text_color', '#131517');
$fontFamily = $settingModel->getValue('font_family', 'Outfit');
$appLogo = $settingModel->getValue('app_logo', '');
$appFavicon = $settingModel->getValue('app_favicon', '');
$faviconUrl = !empty($appFavicon) ? base_url($appFavicon) : (!empty($appLogo) ? base_url($appLogo) : base_url('favicon.ico'));
$appName = $settingModel->getValue('app_name', 'CBT-MF');
$appDesc = $settingModel->getValue('app_description', 'Aplikasi Ujian Berbasis Komputer (CBT)');
$siteAuthor = $settingModel->getValue('site_author', 'Sekolah/Lembaga');
$bgImage = $settingModel->getValue('login_background', '');
$primaryRgb = sscanf($primaryColor, "#%02x%02x%02x");
$primaryRgbStr = $primaryRgb[0] . ',' . $primaryRgb[1] . ',' . $primaryRgb[2];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Antrean Masuk — <?= esc($appName) ?></title>
    <link rel="icon" href="<?= $faviconUrl ?>">
    <link rel="shortcut icon" href="<?= $faviconUrl ?>">
    <link href="<?= base_url('vendor/bootstrap/css/bootstrap.min.css?v=1.1') ?>" rel="stylesheet">
    <link href="<?= base_url('vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=1.1') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/css/' . ($fontFamily === 'Inter' ? 'inter' : 'outfit') . '.css?v=1.1') ?>" rel="stylesheet">
    <script src="<?= base_url('vendor/jquery/jquery-3.6.0.min.js') ?>"></script>
    <script src="<?= base_url('assets/cbt-proto.js?v=' . (@filemtime(FCPATH . 'assets/cbt-proto.js') ?: '1')) ?>"></script>
    <style>
        :root {
            --primary: <?= esc($primaryColor) ?>;
            --text-color: <?= esc($textColor) ?>;
            --text-muted: #64748B;
            --surface: #FFFFFF;
            --surface-soft: #F8FAFC;
            --border: #E2E8F0;
            --border-strong: #CBD5E1;
            --navbar-bg: <?= esc($navbarColor) ?>;
            --card-r: 20px;
            --strip-r: 12px;
            --btn-r: 10px;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        h1, h2, h3 { text-wrap: balance; }
        p { text-wrap: pretty; }
        .tabular-nums { font-variant-numeric: tabular-nums; }
        :focus-visible {
            outline: 3px solid rgba(<?= $primaryRgbStr ?>, 0.35);
            outline-offset: 2px;
        }
        body {
            font-family: '<?= esc($fontFamily) ?>', -apple-system, BlinkMacSystemFont, sans-serif;
            min-height: 100dvh;
            display: flex;
            flex-direction: column;
            color: var(--text-color);
            -webkit-font-smoothing: antialiased;
            text-rendering: optimizeLegibility;
            <?php if ($bgImage): ?>
            background: linear-gradient(rgba(15, 23, 42, 0.38), rgba(15, 23, 42, 0.46)), url('<?= base_url($bgImage) ?>') center center / cover no-repeat fixed;
            <?php else: ?>
            background-color: #F8FAFC;
            <?php endif; ?>
        }

        /* Navbar */
        .login-navbar {
            background-color: var(--navbar-bg);
            padding: 12px 20px;
            display: flex;
            align-items: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }
        .login-navbar .brand {
            color: #FFFFFF;
            font-weight: 600;
            font-size: 1rem;
            line-height: 1.3;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }
        .login-navbar .brand img { height: 22px; width: auto; }
        .brand-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 3px 8px;
            border-radius: 6px;
            background: rgba(255, 255, 255, 0.14);
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.04em;
        }

        /* Container */
        .login-wrapper {
            flex-grow: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
        }
        .login-card {
            background: var(--surface);
            width: 100%;
            max-width: 440px;
            border-radius: var(--card-r);
            border: 1px solid var(--border);
            padding: 32px;
            box-shadow:
                0 0 0 1px rgba(15, 23, 42, 0.03),
                0 1px 2px rgba(16, 24, 40, 0.05),
                0 20px 40px -20px rgba(16, 24, 40, <?= $bgImage ? '0.32' : '0.16' ?>);
            text-align: center;
            overflow: clip;
        }
        @supports (corner-shape: squircle) {
            .login-card { corner-shape: squircle; }
        }

        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 5px 12px 5px 10px;
            border-radius: 9999px;
            background: rgba(<?= $primaryRgbStr ?>, 0.09);
            border: 1px solid rgba(<?= $primaryRgbStr ?>, 0.22);
            color: var(--primary);
            font-size: 11.5px;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            margin-bottom: 20px;
        }
        .status-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: var(--primary);
            animation: statusPulse 1.8s ease-in-out infinite;
        }
        @keyframes statusPulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.45; transform: scale(0.85); }
        }

        .queue-indicator {
            width: 56px;
            height: 56px;
            border-radius: 14px;
            background: rgba(<?= $primaryRgbStr ?>, 0.08);
            border: 1px solid rgba(<?= $primaryRgbStr ?>, 0.18);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 16px;
            color: var(--primary);
        }
        .queue-indicator .spinner-border {
            width: 24px;
            height: 24px;
            border-width: 2.5px;
            color: var(--primary) !important;
        }

        .login-logo {
            margin-bottom: 12px;
        }
        .login-logo h1 {
            font-size: 1.5rem;
            font-weight: 700;
            line-height: 1.2;
            color: var(--text-color);
            letter-spacing: -0.025em;
            margin-bottom: 0;
        }

        .waiting-message {
            font-size: 1rem;
            line-height: 1.6;
            color: #334155;
            margin: 0 auto 20px;
            max-width: 42ch;
            font-weight: 500;
            font-variant-numeric: tabular-nums;
            text-wrap: pretty;
        }

        .queue-telemetry {
            display: grid;
            grid-template-columns: 1fr 1fr;
            border: 1px solid var(--border);
            border-radius: var(--strip-r);
            background: var(--surface-soft);
            margin-bottom: 20px;
            overflow: clip;
        }
        .queue-telemetry-item {
            padding: 10px 12px;
            text-align: center;
        }
        .queue-telemetry-item + .queue-telemetry-item {
            border-left: 1px solid var(--border);
        }
        .queue-telemetry-label {
            display: block;
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: var(--text-muted);
            margin-bottom: 2px;
        }
        .queue-telemetry-val {
            display: block;
            font-size: 14px;
            font-weight: 700;
            color: var(--text-color);
            font-variant-numeric: tabular-nums;
        }

        .queue-note {
            font-size: 13px;
            line-height: 1.5;
            color: var(--text-muted);
            max-width: 42ch;
            margin: 0 auto 24px;
            display: flex;
            align-items: flex-start;
            justify-content: center;
            gap: 6px;
            text-align: left;
        }
        .queue-note i {
            margin-top: 2px;
            flex-shrink: 0;
        }

        .btn-refresh {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            min-height: 44px;
            padding: 10px 16px;
            background-color: var(--surface);
            color: #334155;
            border: 1px solid var(--border-strong);
            border-radius: var(--btn-r);
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }
        .btn-refresh:hover {
            background-color: #FEF2F2;
            border-color: #FCA5A5;
            color: #B91C1C;
        }

        /* Footer */
        .login-footer {
            background: <?= $bgImage ? 'rgba(15, 23, 42, 0.72)' : 'var(--surface)' ?>;
            color: <?= $bgImage ? '#E2E8F0' : 'var(--text-muted)' ?>;
            border-top: 1px solid <?= $bgImage ? 'rgba(255, 255, 255, 0.12)' : 'var(--border)' ?>;
            padding: 12px 16px;
            text-align: center;
            font-size: 12.5px;
            font-variant-numeric: tabular-nums;
        }

        @media (max-width: 480px) {
            .login-card { padding: 24px 20px; }
        }
        @media (prefers-reduced-motion: reduce) {
            .status-dot { animation: none; }
        }
    </style>
    <?php include __DIR__ . '/../layouts/_frontend_config.php'; ?>
</head>
<body>

    <!-- Navbar Atas -->
    <div class="login-navbar">
        <a href="#" class="brand">
            <?php if($appLogo): ?>
                <img src="<?= base_url($appLogo) ?>" alt="Logo">
            <?php else: ?>
                <span class="brand-badge">CBT</span>
            <?php endif; ?>
            <span><?= esc($appName) ?></span>
        </a>
    </div>

    <!-- Kontainer Antrean -->
    <div class="login-wrapper">
        <div class="login-card">
            <div class="status-pill">
                <span class="status-dot" aria-hidden="true"></span>
                <span>Antrean Masuk Aktif</span>
            </div>

            <div class="queue-indicator" aria-hidden="true">
                <div class="spinner-border" role="status">
                    <span class="visually-hidden">Memuat...</span>
                </div>
            </div>

            <div class="login-logo">
                <h1>Harap Tunggu</h1>
            </div>

            <div class="waiting-message tabular-nums">
                <?= esc($message) ?>
            </div>

            <div class="queue-telemetry">
                <div class="queue-telemetry-item">
                    <span class="queue-telemetry-label">Status</span>
                    <span class="queue-telemetry-val">Menunggu Slot</span>
                </div>
                <div class="queue-telemetry-item">
                    <span class="queue-telemetry-label">Cek Berikutnya</span>
                    <span class="queue-telemetry-val tabular-nums"><span id="queuePollCountdown">5</span> dtk</span>
                </div>
            </div>

            <p class="queue-note">
                <i class="bi bi-info-circle" aria-hidden="true"></i>
                <span>Halaman ini akan otomatis dialihkan ketika giliran antrean Anda siap. Jangan menutup jendela peramban.</span>
            </p>

            <a href="#" onclick="event.preventDefault(); document.getElementById('logout-form').submit();" class="btn-refresh">
                <i class="bi bi-box-arrow-left" aria-hidden="true"></i>
                <span>Batalkan &amp; Keluar</span>
            </a>
        </div>
    </div>

    <!-- Footer -->
    <div class="login-footer tabular-nums">
        <?= esc($appName) ?> &mdash; &copy; <?= date('Y') ?> <?= esc($siteAuthor) ?>
    </div>

    <script>
        $(document).ready(function() {
            // Setup CSRF
            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': '<?= csrf_hash() ?>'
                }
            });

            // Polling interval (real-time Protobuf: 2 seconds default)
            const APP_CFG = window.APP_CONFIG || {};
            const POLL_CFG = APP_CFG.polling || {};
            const pollMs = Number(POLL_CFG.queue_poll_ms) || Number(APP_CFG.queue_poll_ms) || 2000;
            const pollSec = Math.max(1, Math.round(pollMs / 1000));
            let remainingSec = pollSec;
            let csrfTok = '<?= csrf_hash() ?>';
            const countdownEl = document.getElementById('queuePollCountdown');
            if (countdownEl) {
                countdownEl.textContent = String(remainingSec);
                setInterval(function() {
                    remainingSec = remainingSec > 1 ? remainingSec - 1 : pollSec;
                    countdownEl.textContent = String(remainingSec);
                }, 1000);
            }

            setInterval(function() {
                remainingSec = pollSec;
                if (countdownEl) countdownEl.textContent = String(remainingSec);
                CbtProto.post('<?= base_url('/queue/ping') ?>', 'QueuePingRequest', 'QueuePingResponse', {
                    client_time_ms: Date.now()
                }, {
                    headers: { 'X-CSRF-TOKEN': CbtProto.getCsrfToken() || csrfTok }
                }).then(function(r) {
                    var res = r.data || {};
                    if (res.status === 'ready') {
                        window.location.href = '<?= base_url('/login') ?>';
                    } else if (res.status === 'error') {
                        window.location.href = '<?= base_url('/login') ?>';
                    }
                }).catch(function() {
                    console.log("Connection error, waiting for next ping...");
                });
            }, pollMs);
        });
    </script>
    <form id="logout-form" action="<?= base_url('logout') ?>" method="POST" style="display: none;">
        <?= csrf_field() ?>
    </form>
</body>
</html>
