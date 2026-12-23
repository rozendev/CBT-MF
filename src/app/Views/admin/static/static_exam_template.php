<?php
/**
 * Static Exam Template
 *
 * This file is rendered ONCE at generation time to produce a self-contained HTML file.
 * At runtime it is pure HTML/CSS/JS — no PHP processing required.
 *
 * Required PHP variables at generation time:
 *   $test        — test object (id, name, duration_minutes, passing_score, max_score, show_menu, allow_noanswer, auto_logout_on_timeout, password)
 *   $antiCheat   — anti-cheat config array
 *   $apiBaseUrl   — base URL for the API endpoints
 */
$settingModel = new \App\Models\SettingModel();
$primaryColor = $settingModel->getValue('primary_color', '#0d6efd');
$secondaryColor = $settingModel->getValue('secondary_color', '#f4f6f9');
$textColor = $settingModel->getValue('text_color', '#212529');
$appLogo = $settingModel->getValue('app_logo', '');
$appFavicon = $settingModel->getValue('app_favicon', '');
$faviconUrl = !empty($appFavicon) ? base_url($appFavicon) : (!empty($appLogo) ? base_url($appLogo) : base_url('favicon.ico'));
$appName = $settingModel->getValue('app_name', 'CBT-MF');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Ujian: <?= esc($test->name) ?> - <?= esc($appName) ?></title>
    <link rel="icon" href="<?= $faviconUrl ?>">
    <link rel="shortcut icon" href="<?= $faviconUrl ?>">
    <link href="<?= base_url('vendor/bootstrap/css/bootstrap.min.css?v=1.1') ?>" rel="stylesheet">
    <link href="<?= base_url('vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=1.1') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/css/outfit.css?v=2') ?>" rel="stylesheet">
    <link href="<?= base_url('vendor/select2/select2.min.css') ?>" rel="stylesheet">
    <link href="<?= base_url('vendor/select2/select2-bootstrap-5-theme.min.css') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/css/cbt-select2.css?v=' . (@filemtime(FCPATH . 'assets/css/cbt-select2.css') ?: '1')) ?>" rel="stylesheet">
    <link href="<?= base_url('assets/css/cbt-theme.css?v=' . (@filemtime(FCPATH . 'assets/css/cbt-theme.css') ?: '1')) ?>" rel="stylesheet">
    <script src="<?= base_url('assets/cbt-theme.js?v=' . (@filemtime(FCPATH . 'assets/cbt-theme.js') ?: '1')) ?>"></script>
    <script src="<?= base_url('assets/cbt-proto.js?v=' . ($assetVersion['proto'] ?? 'dev')) ?>"></script>
    <link rel="preload" as="script" fetchpriority="high" href="<?= base_url('assets/exam-app.js?v=' . $assetVersion['app']) ?>">
    <link rel="preload" as="script" fetchpriority="high" href="<?= base_url('vendor/alpinejs/alpine.min.js?v=3.14.8') ?>">
    <link rel="preload" as="script" fetchpriority="high" href="<?= base_url('vendor/jquery/jquery-3.6.0.min.js') ?>">
    <script>
        (function () {
            // ── Boot-first: hubungi server & muat data ujian SEBELUM aset besar
            // selesai diunduh. Berjalan paralel, tanpa jQuery — fetch native.
            var API = <?= json_encode($apiBaseUrl) ?>;
            var boot = { state: 'pending', status: 'Menghubungi server…', data: null, error: null };
            window.__boot = boot;

            window.__bootPromise = (async function () {
                var csrfName = 'csrf_test_name';
                var csrfToken = '';
                try {
                    var csrfRes = await fetch(API + '/health', {
                        credentials: 'same-origin',
                        cache: 'no-store',
                        signal: window.CbtPolling ? window.CbtPolling.signal(20000) : AbortSignal.timeout(20000)
                    });
                    csrfToken = csrfRes.headers.get('X-CSRF-TOKEN') || '';

                    var initBytes = CbtProto.encode('ExamInitRequest', { test_id: <?= (int) $test->id ?> });

                    var res = await fetch(API + '/api/exam/init', {
                        method: 'POST',
                        credentials: 'same-origin',
                        cache: 'no-store',
                        headers: {
                            'Accept': CbtProto.CONTENT_TYPE,
                            'Content-Type': CbtProto.CONTENT_TYPE,
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: initBytes,
                        signal: AbortSignal.timeout(20000)
                    });
                    var data = null;
                    try { data = await CbtProto.decodeResponse(res, 'ExamInitResponse'); } catch (parseErr) {}
                    if (data && data.csrf_token) csrfToken = data.csrf_token;
                    if (res.status === 403 && data && (data.reason === 'kiosk_required' || data.reason === 'seb_required' || data.reason === 'seb_unverified')
                        && window.SafeExamBrowser && window.SafeExamBrowser.security) {
                        var sebOk = await new Promise(function (resolve) {
                            var settled = false;
                            function finishSebBoot() {
                                if (settled) return;
                                settled = true;
                                clearTimeout(timer);
                                var hash = (window.SafeExamBrowser.security && window.SafeExamBrowser.security.configKey) || '';
                                if (!hash) { resolve(false); return; }
                                CbtProto.post(API + '/api/seb/verify', 'SebVerifyRequest', 'SebVerifyResponse', {
                                    url: window.location.href.split('#')[0],
                                    config_key_hash: hash
                                }, {
                                    headers: {
                                        'X-SafeExamBrowser-ConfigKeyHash': hash,
                                        'X-CSRF-TOKEN': csrfToken
                                    }
                                }).then(function (r) {
                                    if (r.data && r.data.csrf_token) csrfToken = r.data.csrf_token;
                                    resolve(r.ok);
                                }).catch(function () { resolve(false); });
                            }
                            var timer = setTimeout(finishSebBoot, 1500);
                            try {
                                if (typeof window.SafeExamBrowser.security.updateKeys === 'function') {
                                    window.__cbtSebBootKeysReady = function __cbtSebBootKeysReady() { finishSebBoot(); };
                                    window.SafeExamBrowser.security.updateKeys(window.__cbtSebBootKeysReady);
                                } else {
                                    finishSebBoot();
                                }
                            } catch (err) { finishSebBoot(); }
                        });
                        if (sebOk) {
                            res = await fetch(API + '/api/exam/init', {
                                method: 'POST',
                                credentials: 'same-origin',
                                cache: 'no-store',
                                headers: {
                                    'Accept': CbtProto.CONTENT_TYPE,
                                    'Content-Type': CbtProto.CONTENT_TYPE,
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'X-CSRF-TOKEN': csrfToken
                                },
                                body: initBytes,
                                signal: AbortSignal.timeout(20000)
                            });
                            data = null;
                            try { data = await CbtProto.decodeResponse(res, 'ExamInitResponse'); } catch (parseErr2) {}
                        }
                    }
                    if (!res.ok && !(data && data.status)) {
                        throw new Error('init HTTP ' + res.status);
                    }
                    boot.state = 'ok';
                    boot.status = 'Data ujian diterima, menyiapkan tampilan…';
                    boot.data = data;
                    return data;
                } catch (e) {
                    boot.state = 'error';
                    boot.status = 'Gagal menghubungi server. Mencoba ulang…';
                    boot.error = e;
                    return null;
                }
            })();

            document.addEventListener('DOMContentLoaded', function () {
                var statusEl = document.getElementById('bootStatus');
                if (!statusEl) return;
                var timer = setInterval(function () {
                    statusEl.textContent = boot.status;
                    if (boot.state === 'ok' || boot.state === 'error') clearInterval(timer);
                }, 250);
            });
        })();
    </script>
    <script>
        (function () {
            // Katex dimuat LAZY: hanya jika soal benar-benar mengandung rumus
            // (klasik .ql-formula atau delimiters $$). Hemat ~300KB dari
            // critical path pada ujian tanpa rumus.
            var katexLoading = false, katexQueue = [];
            var KATEX_BASE = <?= json_encode(base_url()) ?>;

            window.ensureKatex = function (cb) {
                if (window.katex && window.renderMathInElement) { cb(); return; }
                katexQueue.push(cb);
                if (katexLoading) return;
                katexLoading = true;

                var css = document.createElement('link');
                css.rel = 'stylesheet';
                css.href = KATEX_BASE + 'vendor/katex/katex.min.css';
                document.head.appendChild(css);

                function loadScript(src, done) {
                    var s = document.createElement('script');
                    s.src = src;
                    s.onload = done;
                    s.onerror = done; // jangan blokir ujian jika katex gagal
                    document.head.appendChild(s);
                }
                loadScript(KATEX_BASE + 'vendor/katex/katex.min.js', function () {
                    loadScript(KATEX_BASE + 'vendor/katex/auto-render.min.js', function () {
                        var q = katexQueue; katexQueue = [];
                        q.forEach(function (f) { try { f(); } catch (e) {} });
                    });
                });
            };

            window.renderMath = function () {
                var container = document.querySelector('.question-container');
                if (!container) return;

                var txt = container.textContent || '';
                var hasFormulas = container.querySelector('.ql-formula') !== null ||
                                  txt.indexOf('$$') !== -1 ||
                                  txt.indexOf('\\(') !== -1 ||
                                  txt.indexOf('\\[') !== -1;
                if (!hasFormulas) return;

                window.ensureKatex(function () {
                    container.querySelectorAll('.ql-formula').forEach(function (el) {
                        if (!el.hasAttribute('data-rendered')) {
                            var math = el.getAttribute('data-value');
                            if (math) {
                                try { katex.render(math, el, { throwOnError: false }); } catch (e) {}
                            }
                            el.setAttribute('data-rendered', 'true');
                        }
                    });
                    if (typeof renderMathInElement !== 'undefined') {
                        renderMathInElement(container, {
                            delimiters: [
                                { left: '$$', right: '$$', display: true },
                                { left: '\\(', right: '\\)', display: false },
                                { left: '\\[', right: '\\]', display: true }
                            ],
                            throwOnError: false
                        });
                    }
                });
            };

            document.addEventListener('DOMContentLoaded', function () {
                setTimeout(window.renderMath, 500);
            });
        })();
    </script>
    <script defer src="<?= base_url('assets/activity-polling.js?v=' . filemtime(FCPATH . 'assets/activity-polling.js')) ?>" data-csrf-name="<?= esc(csrf_token()) ?>"></script>
    <script defer src="<?= base_url('assets/exam-app.js?v=' . $assetVersion['app']) ?>" onerror="window.__assetsFailed=true;window.__checkFallback&&window.__checkFallback()"></script>
    <script defer src="<?= base_url('vendor/alpinejs/alpine.min.js?v=3.14.8') ?>" onerror="window.__assetsFailed=true;window.__checkFallback&&window.__checkFallback()"></script>
    <script defer src="<?= base_url('vendor/sweetalert2/sweetalert2.min.js') ?>" onerror="window.__assetsFailed=true;window.__checkFallback&&window.__checkFallback()"></script>
    <style>
        :root {
            --color-background: <?= $secondaryColor ?>;
            --color-primary: <?= $primaryColor ?>;
            --color-primary-rgb: <?= sscanf($primaryColor, "#%02x%02x%02x")[0] ?>, <?= sscanf($primaryColor, "#%02x%02x%02x")[1] ?>, <?= sscanf($primaryColor, "#%02x%02x%02x")[2] ?>;
            --bs-primary: var(--color-primary);
            --bs-primary-rgb: var(--color-primary-rgb);
            --color-primary-dark: color-mix(in srgb, var(--color-primary) 85%, black);
            --color-surface: #ffffff;
            --color-text: <?= $textColor ?>;
            --color-text-muted: #6c757d;
            --color-danger: #dc3545;
            --color-warning: #ffc107;
        }
        body {
            background-color: var(--color-background); 
            color: var(--color-text);
            font-family: 'Outfit', sans-serif;
            -webkit-font-smoothing: antialiased;
            padding-bottom: calc(92px + env(safe-area-inset-bottom, 0px)); /* Space for bottom nav + gesture bar */
        }
        .noselect { -webkit-user-select: none; -moz-user-select: none; -ms-user-select: none; user-select: none; }

        /* Loading Screen — tetap inline agar sheet tampil walau CSS utama belum tiba */
        .loading-screen {
            position:fixed; inset:0; z-index:100001;
            background:var(--color-background); display:flex; flex-direction:column; align-items:center; justify-content:center;
            color: var(--color-text);
        }
    </style>
    <link href="<?= base_url('assets/exam-app.css?v=' . $assetVersion['css']) ?>" rel="stylesheet" onerror="window.__assetsFailed=true;window.__checkFallback&&window.__checkFallback()">
    <style>
        /* Scoped design-engineering refinements for static exam pages */
        :root {
            --st-radius-surface: 16px;
            --st-radius-ctrl: 10px;
            --st-radius-sm: 8px;
            --st-radius-micro: 4px;
            --st-radius-pill: 9999px;
            --st-shadow-card: 0 1px 2px rgba(15, 23, 42, 0.05), 0 12px 32px -20px rgba(15, 23, 42, 0.16);
            --st-shadow-float: 0 4px 12px rgba(15, 23, 42, 0.12), 0 20px 48px -12px rgba(15, 23, 42, 0.24);
        }
        html, body { overflow-x: clip; }
        .exam-timer-chip,
        .question-label,
        .q-grid-btn,
        .sidebar-legend-item strong,
        #suspendTimerDisplay,
        #strikeCount,
        #maxStrikes,
        .st-tabular {
            font-variant-numeric: tabular-nums;
        }
        .question-container,
        .desktop-drawer,
        .modal-content,
        .st-overlay-card {
            border-radius: var(--st-radius-surface) !important;
            corner-shape: squircle;
            overflow: clip;
            box-shadow: var(--st-shadow-card);
        }
        .st-overlay-card {
            background: var(--color-surface, #fff);
            color: var(--color-text, #212529);
            border: 1px solid rgba(15, 23, 42, 0.08);
            box-shadow: var(--st-shadow-float);
        }
        .modal-content,
        .st-modal-content {
            border: 1px solid rgba(15, 23, 42, 0.08) !important;
            box-shadow: var(--st-shadow-float) !important;
        }
        .question-label {
            line-height: 1.3;
            letter-spacing: 0.02em;
        }
        .question-text {
            max-width: 68ch;
            line-height: 1.65;
        }
        .question-text img { max-width: 100%; height: auto; border-radius: var(--st-radius-sm); }
        .question-text .katex-display,
        .answer-content .katex-display {
            overflow-x: auto;
            overflow-y: hidden;
            max-width: 100%;
            padding: 4px 0;
            -webkit-overflow-scrolling: touch;
        }
        .question-text table {
            display: block;
            max-width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
        .answer-content {
            max-width: 65ch;
            line-height: 1.55;
            min-width: 0;
        }
        .answer-content img { max-width: 100%; height: auto; border-radius: var(--st-radius-micro); }
        .answer-option,
        .btn-nav,
        .btn-flag,
        .btn-end-exam,
        .form-control,
        .form-select,
        .alert,
        .st-match-row,
        .modal-footer .btn,
        #fullscreenConsentOverlay .btn,
        #storageDownWrap .btn {
            border-radius: var(--st-radius-ctrl) !important;
        }
        /* Override fixed 48px square width from exam-app.css so "Ragu" text never clips */
        .btn-flag {
            width: auto !important;
            min-width: 76px;
            padding: 0 14px;
            gap: 6px;
            white-space: nowrap;
            font-size: 14px;
            font-weight: 600;
        }
        /* Prevent iOS Safari / SEB WKWebView forced auto-zoom on form controls */
        .question-container textarea.form-control,
        .question-container select.form-select {
            font-size: 16px;
            line-height: 1.55;
        }
        .q-grid-btn,
        .exam-timer-chip {
            border-radius: var(--st-radius-sm) !important;
        }
        .autosave-chip {
            border-radius: var(--st-radius-pill) !important;
            padding: 6px 14px;
            bottom: calc(84px + env(safe-area-inset-bottom, 0px)) !important;
        }
        .legend-dot,
        .form-check-input[type="checkbox"] {
            border-radius: var(--st-radius-micro) !important;
        }
        /* Topbar mobile grid button with live 1/N position */
        .btn-grid-trigger {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-height: 38px;
            padding: 6px 11px;
            border-radius: var(--st-radius-ctrl);
            border: 1px solid rgba(15, 23, 42, 0.14);
            background: var(--color-surface, #fff);
            color: var(--color-text, #212529);
            font-size: 13px;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            line-height: 1;
            cursor: pointer;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }
        .btn-grid-trigger:hover {
            background: rgba(var(--color-primary-rgb), 0.06);
            border-color: rgba(var(--color-primary-rgb), 0.35);
        }
        /* Question meta row + A-/A/A+ font size switcher */
        .question-meta-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }
        .question-meta-bar .question-label { margin-bottom: 0; }
        .st-font-sizer {
            display: inline-flex;
            align-items: center;
            background: rgba(15, 23, 42, 0.05);
            border: 1px solid rgba(15, 23, 42, 0.08);
            border-radius: var(--st-radius-sm);
            padding: 2px;
            gap: 2px;
        }
        .st-font-btn {
            min-width: 30px;
            height: 28px;
            padding: 0 7px;
            border: 0;
            border-radius: 6px;
            background: transparent;
            color: var(--color-text-muted, #6c757d);
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease;
        }
        .st-font-btn.active {
            background: var(--color-surface, #fff);
            color: var(--color-primary);
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08);
        }
        .question-container[data-font-scale="sm"] .question-text { font-size: 15px; }
        .question-container[data-font-scale="sm"] .answer-content { font-size: 14px; }
        .question-container[data-font-scale="lg"] .question-text { font-size: 19px; line-height: 1.7; }
        .question-container[data-font-scale="lg"] .answer-content { font-size: 17px; line-height: 1.6; }

        /* Option letter badge for Type 1 (saves mobile horizontal width) */
        .st-opt-badge {
            width: 30px;
            height: 30px;
            flex: 0 0 30px;
            border-radius: var(--st-radius-sm);
            border: 1.5px solid rgba(15, 23, 42, 0.16);
            background: #f8fafc;
            color: var(--color-text, #212529);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            font-weight: 700;
            line-height: 1;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }
        .answer-option.selected .st-opt-badge {
            background: var(--color-primary);
            border-color: var(--color-primary);
            color: #fff;
        }
        .st-match-row {
            padding: 16px;
            margin-bottom: 12px;
            background: #f8fafc;
            border: 1px solid rgba(15, 23, 42, 0.1);
        }
        /* Type 5 True/False responsive cards (mobile-friendly 44px buttons) */
        .st-tf-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .st-tf-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            padding: 14px 16px;
            border-radius: var(--st-radius-ctrl);
            border: 1px solid rgba(15, 23, 42, 0.1);
            background: #f8fafc;
        }
        .st-tf-stmt {
            flex: 1 1 auto;
            min-width: 0;
            font-size: 15px;
            line-height: 1.55;
            color: var(--color-text, #212529);
        }
        .st-tf-choices {
            display: grid;
            grid-template-columns: repeat(2, minmax(84px, 1fr));
            gap: 8px;
            flex: 0 0 auto;
        }
        .st-tf-choice {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            min-height: 44px;
            padding: 8px 14px;
            border-radius: var(--st-radius-sm);
            border: 1.5px solid rgba(15, 23, 42, 0.15);
            background: #fff;
            color: var(--color-text, #212529);
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            margin: 0;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }
        .st-tf-choice.is-true.is-selected {
            background: #15803d;
            border-color: #15803d;
            color: #fff;
        }
        .st-tf-choice.is-false.is-selected {
            background: #dc2626;
            border-color: #dc2626;
            color: #fff;
        }
        .st-offcanvas-foot {
            flex: 0 0 auto;
            padding: 12px 16px calc(12px + env(safe-area-inset-bottom, 0px));
            border-top: 1px solid rgba(15, 23, 42, 0.08);
            background: var(--color-surface, #fff);
        }
        .desktop-drawer .btn-danger,
        .st-offcanvas-foot .btn-danger {
            min-height: 46px;
            height: auto !important;
            border-radius: var(--st-radius-ctrl) !important;
            background: #fef2f2 !important;
            border: 1px solid #fecaca !important;
            color: #b91c1c !important;
            box-shadow: none !important;
        }
        .desktop-drawer .btn-danger:hover,
        .st-offcanvas-foot .btn-danger:hover {
            background: #fee2e2 !important;
        }
        @media (max-width: 576px) {
            .exam-topbar {
                padding: calc(10px + env(safe-area-inset-top, 0px)) 12px 10px;
                gap: 8px;
            }
            .exam-title-area { max-width: 46%; }
            .exam-title-text { font-size: 14px; }
            .exam-timer-chip { padding: 5px 10px; font-size: 13px; }
            .question-container { margin: 10px !important; padding: 16px 14px !important; }
            .st-tf-item {
                flex-direction: column;
                align-items: stretch;
                padding: 12px;
                gap: 10px;
            }
            .st-tf-choices { width: 100%; }
            .bottom-nav {
                padding: 10px 10px calc(10px + env(safe-area-inset-bottom, 0px));
                gap: 8px;
            }
            .btn-nav {
                flex: 1 1 0;
                min-height: 44px;
                height: auto;
                padding: 10px 10px;
                font-size: 13px;
                gap: 4px;
            }
            .btn-flag {
                flex: 0 0 auto;
                min-height: 44px;
                height: auto;
                padding: 10px 12px;
                font-size: 13px;
                gap: 5px;
            }
            .st-overlay-card { padding: 24px 20px !important; }
            .st-modal-foot {
                flex-direction: column-reverse;
                gap: 8px;
            }
            .st-modal-foot .btn {
                width: 100%;
                min-height: 44px;
                margin: 0 !important;
            }
        }
    </style>
</head>
<body class="noselect">
    <?php include __DIR__ . '/../../layouts/_frontend_config.php'; ?>
    <script>
        const EXAM_CONFIG = {
            testId: <?= $test->id ?>,
            testName: <?= json_encode($test->name) ?>,
            durationMinutes: <?= (int)$test->duration_minutes ?>,
            passingScore: <?= (float)$test->passing_score ?>,
            maxScore: <?= (float)$test->max_score ?>,
            showMenu: <?= (int)$test->show_menu ?>,
            allowNoanswer: <?= (int)$test->allow_noanswer ?>,
            autoLogoutOnTimeout: <?= (int)$test->auto_logout_on_timeout ?>,
            hasPassword: <?= !empty($test->password) ? 'true' : 'false' ?>,
            antiCheat: <?= json_encode($antiCheat) ?>,
            apiBaseUrl: '<?= esc($apiBaseUrl) ?>',
            appBaseUrl: '<?= base_url() ?>',
            questionsData: [],
            answersData: {},
            randomQuestions: <?= $test->random_questions ? 'true' : 'false' ?>,
            randomAnswers: <?= $test->random_answers ? 'true' : 'false' ?>,
            generatedAt: <?= (int)$generatedAt ?>,
            wsUrl: '<?= esc($wsUrl ?? '') ?>'
        };

        // Question and answer ordering is now handled server-side per-attempt.
        // The init API returns display_order for each question/answer,
        // and the client reorders DOM elements after receiving the response.
    </script>

    <!-- Loading Screen (Fast Skeleton) -->
    <div class="loading-screen" id="loadingScreen">
        <div class="cbt-skel-card cbt-skel-stack" style="width:min(560px,92vw);text-align:left;" role="status" aria-label="Memuat ujian">
            <span class="cbt-skel cbt-skel-line is-sm" style="width:34%;"></span>
            <span class="cbt-skel cbt-skel-line is-lg" style="width:72%;"></span>
            <span class="cbt-skel cbt-skel-block" style="height:92px;"></span>
            <span class="cbt-skel cbt-skel-line" style="width:90%;"></span>
            <span class="cbt-skel cbt-skel-line" style="width:82%;"></span>
            <span class="cbt-skel cbt-skel-line" style="width:86%;"></span>
            <p class="text-muted small mb-0 mt-2" id="bootStatus">Menghubungi server…</p>
        </div>
    </div>

    <!-- Image Lightbox Overlay -->
    <div class="image-lightbox" id="imageLightbox">
        <div class="image-lightbox-close" id="imageLightboxClose">&times;</div>
        <img src="" id="imageLightboxImg" alt="Preview">
    </div>

    <!-- Suspend Overlay (Anti-Cheat) -->
    <div class="suspend-overlay" id="suspendOverlay" style="display:none;">
        <?php if (!empty($antiCheat['logo'])): ?>
            <img src="<?= base_url($antiCheat['logo']) ?>" alt="Warning Logo" class="mb-4" id="antiCheatLogoImg" style="max-height: 120px;">
        <?php else: ?>
            <img src="" alt="Warning Logo" class="mb-4" id="antiCheatLogoImg" style="max-height: 120px; display: none;">
        <?php endif; ?>
        
        <h2 class="fw-bold text-danger mb-3" id="antiCheatTitle"><i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i><?= esc($antiCheat['title']) ?></h2>
        <p class="fs-5 px-4 mb-4" style="max-width:600px;" id="antiCheatMessage"><?= esc($antiCheat['message']) ?></p>
        
        <div class="mb-4">
            <span class="fs-1 fw-bold text-white" id="suspendTimerDisplay" style="font-size:5rem !important;"><?= $antiCheat['suspend_timer'] ?></span>
        </div>
        
        <p class="mb-2 text-warning">Pelanggaran: <span id="strikeCount" class="fw-bold fs-5">1</span> / <span id="maxStrikes" class="fw-bold fs-5"><?= $antiCheat['max_strikes'] ?></span></p>
    </div>

    <!-- Fullscreen Consent Overlay (Web / iPhone) -->
    <div id="fullscreenConsentOverlay" style="display:none; position:fixed; inset:0; z-index:99990; background:rgba(15, 23, 42, 0.88); align-items:center; justify-content:center; padding:16px;">
        <div class="st-overlay-card p-4 p-md-5 text-center" style="max-width:480px; width:100%;">
            <div class="mb-3">
                <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary bg-opacity-10 text-primary" style="width:64px; height:64px;">
                    <i class="bi bi-arrows-fullscreen fs-2"></i>
                </span>
            </div>
            <h4 class="fw-bold text-dark mb-2" id="fsConsentTitle">Aktifkan Mode Layar Penuh</h4>
            <p class="text-muted small mb-3" id="fsConsentMessage">Untuk menjaga ketertiban ujian, aktifkan mode layar penuh sebelum memulai atau melanjutkan soal.</p>
            <div class="alert alert-warning text-start small mb-3" id="fsConsentAlert" style="display:none;"></div>
            <div class="d-grid gap-2">
                <button type="button" class="btn btn-primary btn-lg fw-bold" id="btnFsConsentEnter">
                    <i class="bi bi-fullscreen me-2"></i>Aktifkan Layar Penuh &amp; Lanjutkan
                </button>
                <button type="button" class="btn btn-outline-danger fw-semibold" id="btnFsConsentWaive" style="display:none;">
                    Lanjutkan Tanpa Layar Penuh (Dilaporkan ke Pengawas)
                </button>
            </div>
        </div>
    </div>

    <!-- EXAM CONTENT -->
    <div id="examContent" style="display:none;" x-data="examApp()">
        <!-- Offline Overlay -->
        <div x-show="isOffline" style="display: none; position: fixed; inset: 0; z-index: 99999; background: rgba(15, 23, 42, 0.95); align-items: center; justify-content: center; flex-direction: column; padding: 16px;" :class="{'d-flex': isOffline}">
            <div class="st-overlay-card p-5 text-center" style="max-width: 450px; width: 100%;">
                <div class="mb-4 d-flex justify-content-center">
                    <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 72px; height: 72px; background: rgba(220, 53, 69, 0.1);">
                        <i class="bi bi-wifi-off text-danger" style="font-size: 2.25rem;"></i>
                    </div>
                </div>
                <h3 class="fw-bold text-dark mb-3">Koneksi Terputus!</h3>
                <p class="text-secondary mb-4">Sistem mendeteksi Anda sedang offline. Ujian dihentikan sementara hingga koneksi internet Anda kembali. Harap segera sambungkan ulang perangkat Anda ke jaringan.</p>
                <div class="alert alert-success border-success-subtle py-3 text-start d-flex align-items-center mb-0">
                    <i class="bi bi-shield-check text-success fs-3 me-3"></i>
                    <div>
                        <strong class="text-success d-block">Jangan Khawatir!</strong>
                        <span class="text-success small">Jawaban Anda sebelumnya sudah tersimpan dengan aman di dalam perangkat.</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Penyimpanan server tak terjangkau: ujian dibekukan di tempat.
             Sengaja tidak memindahkan halaman — sesi ada di Redis, jadi kalau
             Redis yang tumbang siswa tidak akan bisa login kembali. Dengan
             bertahan di sini, jawaban di memori utuh dan menyusul sendiri
             begitu server pulih. -->
        <div id="storageDownWrap" x-show="storageDown" style="display: none; position: fixed; inset: 0; z-index: 100000; background: rgba(15, 23, 42, 0.97); align-items: center; justify-content: center; flex-direction: column; padding: 16px;" :class="{'d-flex': storageDown}">
            <div class="st-overlay-card p-5 text-center" style="max-width: 480px; width: 100%;">
                <div class="mb-4 d-flex justify-content-center">
                    <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 72px; height: 72px; background: rgba(255, 193, 7, 0.15);">
                        <i class="bi bi-database-exclamation text-warning" style="font-size: 2.25rem;"></i>
                    </div>
                </div>
                <h3 class="fw-bold text-dark mb-3">Ujian Dihentikan Sementara</h3>
                <p class="text-secondary mb-2" x-text="storageDownMsg"></p>
                <p class="text-secondary mb-4"><strong>Jangan tutup atau muat ulang halaman ini.</strong> Segera panggil pengawas.</p>
                <div class="alert alert-success border-success-subtle py-3 text-start d-flex align-items-center mb-3">
                    <i class="bi bi-shield-check text-success fs-3 me-3"></i>
                    <div>
                        <strong class="text-success d-block">Jawaban Anda tidak hilang</strong>
                        <span class="text-success small">Jawaban tetap ada di perangkat ini. Pengiriman otomatis sudah berhenti; coba simpan lagi setelah server pulih.</span>
                    </div>
                </div>
                <div class="d-flex flex-column align-items-center justify-content-center gap-2 text-secondary small">
                    <span x-show="storageRetrying">Mencoba menyimpan kembali…</span>
                    <button type="button" class="btn btn-primary w-100" :disabled="storageRetrying" @click="retryStorage()">Coba Simpan Lagi</button>
                </div>
            </div>
        </div>
    <div class="exam-layout">
    <div class="exam-main">
        
        <!-- Top Navigation + Progress (unified sticky header) -->
        <div class="exam-stickyhead">
            <div class="exam-topbar">
                <div class="exam-title-area">
                    <div class="exam-title-text" x-text="testName"></div>
                    <div class="exam-student-text" x-text="studentName"></div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <template x-if="durationMinutes > 0">
                        <div class="exam-timer-chip" :class="{'danger': timeLeft <= ((window.APP_CONFIG||{}).warning_threshold_ms || 300000)}">
                            <i class="bi bi-clock-history"></i> <span x-text="formatTime(timeLeft)">--:--:--</span>
                        </div>
                    </template>
                    <button type="button" class="btn-grid-trigger btn-sidebar-toggle" x-show="showMenu" data-bs-toggle="offcanvas" data-bs-target="#questionGridSheet" aria-label="Buka navigasi soal">
                        <i class="bi bi-grid-3x3-gap-fill text-primary" aria-hidden="true"></i>
                        <span x-text="(currentIndex + 1) + '/' + (questions.length || 0)">1/0</span>
                    </button>
                </div>
            </div>

            <!-- Progress Bar -->
            <div class="progress-wrapper">
                <div class="progress-fill" :style="'width: ' + ((questions && questions.length > 0) ? ((countAnswered() / questions.length) * 100) : 0) + '%'"></div>
            </div>
        </div>

        <!-- Autosave Indicator -->
        <div class="autosave-chip" x-show="showSavedToast" x-transition.opacity.duration.300ms style="display: none;">
            <i class="bi bi-check-circle-fill" style="color: #198754;"></i> Tersimpan
        </div>
        <div class="autosave-chip" x-show="showErrorToast" x-transition.opacity.duration.300ms style="display: none; background-color: rgba(220, 53, 69, 0.9);">
            <i class="bi bi-x-circle-fill" style="color: #fff;"></i> <span style="color: #fff;">Koneksi Gagal (Offline)</span>
        </div>
        <div class="autosave-chip" x-show="isSaving" x-transition.opacity.duration.150ms style="display: none;">
            <span class="spinner-border spinner-border-sm text-primary" role="status" style="width: 1rem; height: 1rem;"></span> Menyimpan...
        </div>


        <!-- Main Content -->
        <div class="question-container" id="questionContainer" data-font-scale="md">
            <div class="question-meta-bar">
                <div class="question-label">Soal No. <span x-text="currentIndex + 1"></span> dari <span x-text="questions.length"></span></div>
                <div class="st-font-sizer" role="group" aria-label="Ukuran huruf soal">
                    <button type="button" class="st-font-btn" data-scale="sm" onclick="window.__setExamFontScale('sm')" title="Perkecil huruf">A-</button>
                    <button type="button" class="st-font-btn active" data-scale="md" onclick="window.__setExamFontScale('md')" title="Ukuran huruf normal">A</button>
                    <button type="button" class="st-font-btn" data-scale="lg" onclick="window.__setExamFontScale('lg')" title="Perbesar huruf">A+</button>
                </div>
            </div>
            
            <div class="question-text" x-html="currentQuestion.question_text"></div>
            
            <!-- Type 1: MCSA (Radio) -->
            <template x-if="currentQuestion.question_type == 1">
                <div>
                    <template x-for="(answer, i) in currentAnswers" :key="answer.answer_id">
                        <label class="answer-option" :class="{'selected': answer.is_selected == 1}" @click="selectRadio(answer.answer_id)">
                            <input type="radio" :name="'q_' + currentQuestion.question_id" class="visually-hidden" :checked="answer.is_selected == 1">
                            <span class="st-opt-badge" aria-hidden="true" x-text="String.fromCharCode(65 + i)"></span>
                            <div class="answer-content" x-html="answer.answer_text"></div>
                        </label>
                    </template>
                </div>
            </template>
            
            <!-- Type 2: MCMA (Checkbox) -->
            <template x-if="currentQuestion.question_type == 2">
                <div>
                    <div class="alert alert-info border-0 mb-3 py-2 px-3" style="font-size:13.5px;">
                        <i class="bi bi-check2-square me-1"></i> Pilih satu atau lebih jawaban yang benar.
                    </div>
                    <template x-for="(answer, i) in currentAnswers" :key="answer.answer_id">
                        <label class="answer-option" :class="{'selected': answer.is_selected == 1}">
                            <input type="checkbox" class="form-check-input flex-shrink-0" :checked="answer.is_selected == 1" @change="toggleCheckbox(answer.answer_id, $event.target.checked)">
                            <div class="answer-content" x-html="answer.answer_text"></div>
                        </label>
                    </template>
                </div>
            </template>
            
            <!-- Type 3: Essay -->
            <template x-if="currentQuestion.question_type == 3">
                <div>
                    <textarea class="form-control" rows="8" x-model="currentQuestion.answer_text" @input="_typingQid = qKey(currentQuestion)" @input.debounce.500ms="saveAnswer(_typingQid)" placeholder="Tulis jawaban Anda di sini..."></textarea>
                </div>
            </template>
            
            <!-- Type 4: Matching -->
            <template x-if="currentQuestion.question_type == 4">
                <div>
                    <div class="alert alert-info border-0 mb-3" style="font-size:14px;">
                        <i class="bi bi-info-circle me-1"></i> Jodohkan Kiri (Premis) dengan Kanan (Jawaban) yang tepat.
                    </div>
                    <template x-for="(pair, i) in currentQuestion.matchingPairs" :key="i">
                        <div class="row align-items-center st-match-row mx-0">
                            <div class="col-12 col-md-6 fw-bold mb-2 mb-md-0" x-html="pair.left"></div>
                            <div class="col-12 col-md-6">
                                <select class="form-select" :value="pair.selected" @change="updateMatching(i, $event.target.value)">
                                    <option value="" :selected="pair.selected === ''">-- Pilih Jawaban --</option>
                                    <template x-for="opt in currentQuestion.matchingOptions" :key="opt">
                                        <option :value="opt" x-text="opt" :selected="pair.selected === opt"></option>
                                    </template>
                                </select>
                            </div>
                        </div>
                    </template>
                </div>
            </template>
            
            <!-- Type 5: True/False -->
            <template x-if="currentQuestion.question_type == 5">
                <div>
                    <div class="alert alert-info border-0 mb-3" style="font-size:14px;">
                        <i class="bi bi-info-circle me-1"></i> Pilih Benar atau Salah untuk setiap pernyataan di bawah ini.
                    </div>
                    <div class="st-tf-list">
                        <template x-for="(pair, i) in currentQuestion.matchingPairs" :key="i">
                            <div class="st-tf-item">
                                <div class="st-tf-stmt" x-html="pair.left"></div>
                                <div class="st-tf-choices" role="radiogroup">
                                    <label class="st-tf-choice is-true" :class="{'is-selected': pair.selected === 'Benar'}">
                                        <input type="radio" :name="'tf_' + currentQuestion.question_id + '_' + i" value="Benar" :checked="pair.selected === 'Benar'" class="visually-hidden" @change="updateMatching(i, 'Benar')">
                                        <i class="bi bi-check2" aria-hidden="true"></i>
                                        <span>Benar</span>
                                    </label>
                                    <label class="st-tf-choice is-false" :class="{'is-selected': pair.selected === 'Salah'}">
                                        <input type="radio" :name="'tf_' + currentQuestion.question_id + '_' + i" value="Salah" :checked="pair.selected === 'Salah'" class="visually-hidden" @change="updateMatching(i, 'Salah')">
                                        <i class="bi bi-x-lg" aria-hidden="true"></i>
                                        <span>Salah</span>
                                    </label>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </template>
            
            <div class="end-exam-container" x-show="currentIndex === questions.length - 1">
                <button type="button" class="btn-end-exam" @click="confirmFinish()">
                    <i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Akhiri Ujian
                </button>
            </div>
        </div>

        <!-- Bottom Navigation -->
        <div class="bottom-nav">
            <button type="button" class="btn-nav ghost" @click="prevQuestion()" :style="currentIndex === 0 ? 'visibility: hidden;' : ''">
                <i class="bi bi-chevron-left" aria-hidden="true"></i> <span>Sebelumnya</span>
            </button>
            <button type="button" class="btn-flag" :class="{'active': currentQuestion.is_flagged}" @click="toggleFlag()" aria-label="Tandai ragu-ragu">
                <i class="bi bi-flag-fill" aria-hidden="true"></i> <span>Ragu</span>
            </button>
            <button type="button" class="btn-nav filled" @click="nextQuestion()">
                <span x-text="currentIndex === questions.length - 1 ? 'Selesai' : 'Selanjutnya'"></span>
                <i class="bi bi-chevron-right" x-show="currentIndex !== questions.length - 1" aria-hidden="true"></i>
                <i class="bi bi-check-lg" x-show="currentIndex === questions.length - 1" aria-hidden="true"></i>
            </button>
        </div>

        <!-- Mobile Sidebar (offcanvas-end) -->
        <div class="offcanvas offcanvas-end" tabindex="-1" id="questionGridSheet">
            <div class="offcanvas-header border-bottom">
                <h5 class="offcanvas-title fw-bold"><i class="bi bi-grid-3x3-gap-fill me-2"></i>Navigasi Soal</h5>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Tutup"></button>
            </div>
            <div class="offcanvas-body p-3">
                <div class="q-grid-container">
                    <template x-for="(q, idx) in questions" :key="q.log_id || q.question_id">
                        <button class="q-grid-btn" :class="getGridButtonClass(idx)" @click="goToQuestion(idx); closeMobileSidebar()" x-text="idx + 1"></button>
                    </template>
                </div>
                
                <div class="sidebar-legend">
                    <div class="sidebar-legend-item"><span class="legend-dot" style="background:var(--color-primary);"></span> Dijawab: <strong x-text="countAnswered()"></strong></div>
                    <div class="sidebar-legend-item"><span class="legend-dot" style="background:var(--color-warning);"></span> Ditandai: <strong x-text="countFlagged()"></strong></div>
                    <div class="sidebar-legend-item"><span class="legend-dot" style="background:rgba(0,0,0,0.08); border: 1px solid rgba(0,0,0,0.15);"></span> Belum: <strong x-text="questions.length - countAnswered()"></strong></div>
                </div>
            </div>
            <div class="st-offcanvas-foot">
                <button type="button" class="btn btn-danger w-100 fw-bold py-2" @click="closeMobileSidebar(); confirmFinish()">
                    <i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Akhiri Ujian
                </button>
            </div>
        </div>

    </div><!-- /exam-main -->

    <!-- Desktop Sidebar -->
    <div class="desktop-drawer-wrapper d-none d-lg-block" x-show="showMenu">
        <div class="desktop-drawer-trigger">
            <i class="bi bi-grid-3x3-gap-fill text-primary mb-2 fs-5"></i>
            <div style="writing-mode: vertical-rl; text-orientation: mixed; font-size: 13px; font-weight: 700; letter-spacing: 2px; color: var(--color-text-muted);">
                SOAL
            </div>
        </div>
        
        <div class="desktop-drawer">
            <div class="drawer-header border-bottom pb-3 mb-4">
                <h5 class="fw-bold mb-0 text-primary"><i class="bi bi-grid-3x3-gap-fill me-2"></i>Navigasi Soal</h5>
            </div>
            
            <div class="q-grid-container mb-4">
                <template x-for="(q, idx) in questions" :key="q.log_id || q.question_id">
                    <button class="q-grid-btn" :class="getGridButtonClass(idx)" @click="goToQuestion(idx)" x-text="idx + 1"></button>
                </template>
            </div>
            
            <div class="sidebar-legend mb-4">
                <div class="sidebar-legend-item"><span class="legend-dot" style="background:var(--color-primary);"></span> Dijawab: <strong x-text="countAnswered()"></strong></div>
                <div class="sidebar-legend-item"><span class="legend-dot" style="background:var(--color-warning);"></span> Ditandai: <strong x-text="countFlagged()"></strong></div>
                <div class="sidebar-legend-item"><span class="legend-dot" style="background:rgba(0,0,0,0.04); border: 1px solid rgba(0,0,0,0.1);"></span> Belum: <strong x-text="questions.length - countAnswered()"></strong></div>
            </div>
            
            <div class="mt-auto pt-3 border-top">
                <button type="button" class="btn btn-danger w-100 fw-bold py-2" @click="confirmFinish()">
                    <i class="bi bi-stop-circle-fill me-2"></i>Akhiri Ujian
                </button>
            </div>
        </div>
    </div>
    </div><!-- /exam-layout -->

        <!-- Finish Confirmation Modal -->
        <div class="modal fade" id="finishModal" tabindex="-1" data-bs-backdrop="static">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content st-modal-content border-0">
                    <div class="modal-header border-bottom-0 pb-0">
                        <h5 class="modal-title fw-bold"><i class="bi bi-exclamation-triangle-fill text-warning me-2"></i>Konfirmasi Selesai</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body py-4 text-center">
                        <div x-show="countAnswered() < questions.length" class="alert alert-warning border-0">
                            <i class="bi bi-exclamation-triangle-fill fs-4 d-block mb-2"></i>
                            Masih ada <strong class="st-tabular"><span x-text="questions.length - countAnswered()"></span> soal</strong> yang belum dijawab!
                        </div>
                        <p class="mb-0 fs-5">Apakah Anda yakin ingin mengakhiri ujian ini?</p>
                        <p class="text-muted small mt-2">Anda tidak dapat mengubah jawaban lagi setelah ini.</p>
                    </div>
                    <div class="modal-footer st-modal-foot border-top-0 pt-0 justify-content-center">
                        <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Batal, Lanjut Kerjakan</button>
                        <button type="button" class="btn btn-success px-5 fw-bold" @click="submitFinish()">Ya, Selesai</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Warning Minimum Score Modal -->
        <div class="modal fade" id="warningFinishModal" tabindex="-1" data-bs-backdrop="static">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content st-modal-content border-0">
                    <div class="modal-header bg-danger text-white border-bottom-0 pb-3">
                        <h5 class="modal-title fw-bold"><i class="bi bi-x-octagon-fill me-2"></i>Peringatan Nilai Minimum</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body py-4 text-center">
                        <i class="bi bi-exclamation-triangle text-danger" style="font-size: 4rem;"></i>
                        <h4 class="fw-bold mt-3">Belum Memenuhi Syarat!</h4>
                        <p class="mb-0 fs-5">Nilai ujian Anda saat ini belum memenuhi kriteria batas kelulusan.</p>
                        <p class="text-danger fw-bold mt-2">Anda diwajibkan untuk melanjutkan pengerjaan ujian!</p>
                    </div>
                    <div class="modal-footer border-top-0 pt-0 flex-column">
                        <button type="button" class="btn btn-primary w-100 py-2 fw-bold mb-2" data-bs-dismiss="modal">
                            <i class="bi bi-pencil-square me-2"></i>Kembali Mengerjakan
                        </button>
                        <button type="button" class="btn btn-link text-danger w-100 text-decoration-none" @click="forceSubmit()">
                            Akhiri sekarang juga (Nyerah)
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Unanswered Required Modal (allow_noanswer = 0) -->
        <div class="modal fade" id="unansweredRequiredModal" tabindex="-1" data-bs-backdrop="static">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content st-modal-content border-0">
                    <div class="modal-header bg-warning border-bottom-0 pb-3">
                        <h5 class="modal-title fw-bold text-dark"><i class="bi bi-exclamation-circle-fill me-2"></i>Soal Belum Lengkap</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body py-4 text-center">
                        <i class="bi bi-clipboard-x text-warning" style="font-size: 4rem;"></i>
                        <h4 class="fw-bold mt-3">Jawab Semua Soal!</h4>
                        <p class="mb-0 fs-5">Anda masih memiliki <strong class="st-tabular"><span x-text="questions.length - countAnswered()"></span> soal</strong> yang belum dijawab.</p>
                        <p class="text-muted mt-2">Ujian ini mewajibkan semua soal dijawab sebelum dapat diselesaikan.</p>
                    </div>
                    <div class="modal-footer border-top-0 pt-0">
                        <button type="button" class="btn btn-primary w-100 py-2 fw-bold" data-bs-dismiss="modal">
                            <i class="bi bi-pencil-square me-2"></i>Kembali Mengerjakan
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div><!-- /examContent -->

    <script defer src="<?= base_url('vendor/jquery/jquery-3.6.0.min.js') ?>" onerror="window.__assetsFailed=true;window.__checkFallback&&window.__checkFallback()"></script>
    <script defer src="<?= base_url('vendor/select2/select2.min.js') ?>"></script>
    <script defer src="<?= base_url('assets/cbt-select2.js?v=' . (@filemtime(FCPATH . 'assets/cbt-select2.js') ?: '1')) ?>"></script>
    <!-- jQuery defer — setup global dijalankan oleh <script defer> INLINE (dieksekusi
         setelah semua defer selesai, sebelum DOMContentLoaded) -->
    <script defer>
        if (typeof window.jQuery === 'undefined') {
            // jQuery gagal/terlambat dimuat — fallback renderer yang menangani.
            window.__jqAbsent = true;
        } else {
            $(function () {
                $.ajaxSetup({
                    xhrFields: { withCredentials: true }
                });
                // Automatically update CSRF token on every AJAX response
                $(document).ajaxComplete(function(event, xhr, settings) {
                    const csrfHeader = xhr.getResponseHeader('X-CSRF-TOKEN');
                    if (csrfHeader) {
                        CSRF_HASH = csrfHeader;
                        $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': csrfHeader } });
                    }
                });
            });
        }
    </script>
    <script defer src="<?= base_url('vendor/bootstrap/js/bootstrap.bundle.min.js') ?>" onerror="window.__assetsFailed=true;window.__checkFallback&&window.__checkFallback()"></script>
    <script>
        (function () {
            window.__setExamFontScale = function (scale) {
                var valid = (scale === 'sm' || scale === 'lg') ? scale : 'md';
                var box = document.getElementById('questionContainer');
                if (box) box.setAttribute('data-font-scale', valid);
                document.querySelectorAll('.st-font-btn').forEach(function (btn) {
                    btn.classList.toggle('active', btn.getAttribute('data-scale') === valid);
                });
                try { localStorage.setItem('cbt_exam_font_scale', valid); } catch (_) {}
            };
            document.addEventListener('DOMContentLoaded', function () {
                var saved = 'md';
                try { saved = localStorage.getItem('cbt_exam_font_scale') || 'md'; } catch (_) {}
                window.__setExamFontScale(saved);
            });
        })();
    </script>
    <script>
        window.CBT_EXAM_CONFIG = {
            examId: EXAM_CONFIG.testId || "0",
            token: (window.__examData && window.__examData.wsToken) || ""
        };
    </script>
    <script src="<?= base_url('js/kiosk-integration.js') ?>"></script>
    <script>
    (function () {
        // ═══ FALLBACK RENDERER (VANILLA — tanpa jQuery/Alpine) ═══
        // Aktif hanya ketika aset besar (jquery/bootstrap/alpine/swal) gagal
        // atau sangat lambat dimuat. Boot-first di <head> sudah memberi data
        // ujian, jadi soal tetap bisa dikerjakan + jawaban tersimpan otomatis.
        var ENGAGE_AFTER_MS = 4000;
        var engaged = false;
        var state = null;
        var root = null;
        var saveStatusEl = null;
        var timerInterval = null;
        var watchTimer = null;
        var saveTimer = null;
        var savePending = false;
        var saveFailed = false;
        var saveQueue = Promise.resolve();
        var pendingSaves = {};
        var pendingSaveCount = 0;
        var saveNotBefore = 0;
        var flagged = {};
        var warningShown = false;
        var finishing = false;
        var lastSaveAt = 0;
        var fallbackSyncRevision = 0;
        var fallbackSyncedRevision = 0;
        var fallbackSyncJob = null;

        var EXAM_CFG = window.EXAM_CONFIG || {};
        var API_BASE = EXAM_CFG.apiBaseUrl || '';
        var TEST_ID = EXAM_CFG.testId || 0;
        var GENERATED_AT = EXAM_CFG.generatedAt || 0;
        var PASSING_SCORE = EXAM_CFG.passingScore || 0;

        function buildFd(fields) {
            var fd = new FormData();
            if (state && state.csrfName && state.csrfHash) fd.append(state.csrfName, state.csrfHash);
            for (var k in fields) {
                if (Array.isArray(fields[k])) {
                    fields[k].forEach(function (v) { fd.append(k + '[]', v); });
                } else {
                    fd.append(k, fields[k]);
                }
            }
            return fd;
        }

        function updateCsrf(res) {
            if (!res || !state) return;
            if (res.csrf_name) state.csrfName = res.csrf_name;
            if (res.csrf_token) state.csrfHash = res.csrf_token;
            if (res.csrf_hash) state.csrfHash = res.csrf_hash;
        }

        async function postJson(url, fields, reqSchema, resSchema) {
            while (saveNotBefore > Date.now()) {
                await new Promise(function (resolve) { setTimeout(resolve, saveNotBefore - Date.now()); });
            }
            if (window.CbtPolling) await window.CbtPolling.pace();
            var schemaMap = {
                '/api/exam/autosave': ['ExamAutosaveRequest', 'ExamAutosaveResponse'],
                '/api/exam/auto-sync': ['ExamAutoSyncRequest', 'ExamAutoSyncResponse'],
                '/api/exam/check-score': ['ExamCheckScoreRequest', 'ExamCheckScoreResponse'],
                '/api/exam/finish': ['ExamFinishRequest', 'ExamFinishResponse']
            };
            var pair = schemaMap[url] || ['GenericEnvelope', 'GenericEnvelope'];
            var headers = {
                'Accept': CbtProto.CONTENT_TYPE,
                'Content-Type': CbtProto.CONTENT_TYPE,
                'X-Requested-With': 'XMLHttpRequest'
            };
            if (state && state.csrfHash) headers['X-CSRF-TOKEN'] = state.csrfHash;
            var res = await fetch(API_BASE + url, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: headers,
                body: CbtProto.encode(reqSchema || pair[0], fields || {}),
                signal: AbortSignal.timeout(20000)
            });
            var data = {};
            try { data = await CbtProto.decodeResponse(res, resSchema || pair[1]); } catch (e) {}
            updateCsrf(data);
            if (res.status === 401 || res.status === 403 || data.action === 'logout') {
                finishing = true;
                window.location.href = window.__KIOSK_BUNDLE__ ? 'login.html' : (API_BASE + '/login');
                throw new Error('session-expired');
            }
            if (!res.ok || data.status === 'error') {
                var error = new Error(data.message || 'HTTP ' + res.status);
                error.status = res.ok ? 400 : res.status;
                error.retryAfter = res.headers.get('Retry-After');
                if (error.status === 429) fallbackRetryDelay(fields.question_id || url, 1, error);
                throw error;
            }
            return data;
        }

        function fallbackRetryDelay(key, retry, error) {
            var base = 1000 * Math.pow(2, retry - 1);
            var seed = String(state.attemptId) + ':' + key + ':' + retry;
            var hash = 2166136261;
            for (var i = 0; i < seed.length; i++) hash = Math.imul(hash ^ seed.charCodeAt(i), 16777619);
            var jitter = (hash >>> 0) % (base + 1);
            var header = error && error.retryAfter;
            var wait = header ? (/^\d+$/.test(header) ? Number(header) * 1000 : Math.max(0, Date.parse(header) - Date.now())) : NaN;
            if (!Number.isFinite(wait)) wait = error && error.status === 429 ? 10000 : 0;
            if (error && error.status === 429) {
                saveNotBefore = Math.max(saveNotBefore, Date.now() + wait + jitter);
            }
            return Math.max(base, wait) + jitter;
        }

        function engage(data) {
            if (engaged) return;
            engaged = true;
            if (watchTimer) clearInterval(watchTimer);

            state = {
                attemptId: data.attempt_id,
                csrfName: data.csrf_name || 'csrf_test_name',
                csrfHash: data.csrf_token || data.csrf_hash || '',
                idx: 0,
                endTimeMs: 0,
                timeOffset: 0
            };

            // ── State soal: UTAMA dari response init API (mandiri, tidak
            // bergantung pada EXAM_CONFIG yang mungkin gagal dimuat) ──
            var mergedQuestions, mergedAnswers;

            if (data.questions && data.questions.length) {
                mergedQuestions = data.questions.map(function (q) {
                    return {
                        log_id: q.log_id, question_id: q.question_id,
                        question_text: q.question_text, question_type: q.question_type,
                        display_order: q.display_order, num_answers: q.num_answers,
                        answer_text: q.answer_text || '', is_unsure: q.is_unsure || 0
                    };
                });
                mergedAnswers = {};
                mergedQuestions.forEach(function (q) {
                    var list = (data.answers && (data.answers[q.log_id] || data.answers[q.question_id])) || [];
                    mergedAnswers[q.question_id] = list.map(function (a) {
                        return {
                            answer_id: a.answer_id, answer_text: a.answer_text,
                            display_order: a.display_order, is_selected: a.is_selected || 0
                        };
                    });
                });
            } else {
                // Cadangan: snapshot statis (hanya bila init tidak mengirim soal)
                mergedQuestions = JSON.parse(JSON.stringify(EXAM_CFG.questionsData || []));
                mergedAnswers = JSON.parse(JSON.stringify(EXAM_CFG.answersData || {}));

                if (data.answers) {
                    for (var qId in data.answers) {
                        if (mergedAnswers[qId]) {
                            var savedMap = {};
                            data.answers[qId].forEach(function (sa) { savedMap[sa.answer_id] = sa.is_selected; });
                            mergedAnswers[qId].forEach(function (ma) {
                                if (savedMap[ma.answer_id] !== undefined) ma.is_selected = savedMap[ma.answer_id];
                            });
                        }
                    }
                }
                if (data.questions) {
                    var qSavedMap = {};
                    data.questions.forEach(function (q) { qSavedMap[q.question_id] = q; });
                    mergedQuestions.forEach(function (mq) {
                        if (qSavedMap[mq.question_id]) mq.answer_text = qSavedMap[mq.question_id].answer_text || '';
                    });
                }
            }

            if (mergedQuestions.length && mergedQuestions[0].display_order !== undefined) {
                mergedQuestions.sort(function (a, b) { return (a.display_order || 0) - (b.display_order || 0); });
                mergedQuestions.forEach(function (q, i) { q.display_order = i + 1; });
            }
            for (var k in mergedAnswers) {
                if (Array.isArray(mergedAnswers[k]) && mergedAnswers[k].length && mergedAnswers[k][0].display_order !== undefined) {
                    mergedAnswers[k].sort(function (a, b) { return (a.display_order || 0) - (b.display_order || 0); });
                }
            }
            mergedQuestions.forEach(function (q) {
                if (q.question_type == 4 || q.question_type == 5) {
                    q.matchingPairs = [];
                    var savedMatching = {};
                    try { if (q.answer_text) savedMatching = JSON.parse(q.answer_text); } catch (e) {}
                    var rights = [];
                    (mergedAnswers[q.question_id] || []).forEach(function (a) {
                        var parts = (a.answer_text || '').split('|::|');
                        if (parts[0] && parts[1]) {
                            q.matchingPairs.push({ left: parts[0], right: parts[1], selected: savedMatching[parts[0]] || '' });
                            rights.push(parts[1]);
                        }
                    });
                    q.matchingOptions = rights.sort(function () { return 0.5 - Math.random(); });
                }
            });

            state.questions = mergedQuestions;
            state.answers = mergedAnswers;

            var savedIdx = localStorage.getItem('current_question_index_' + state.attemptId);
            if (savedIdx !== null) {
                var parsed = parseInt(savedIdx, 10);
                if (!isNaN(parsed) && parsed >= 0 && parsed < mergedQuestions.length) state.idx = parsed;
            }

            if (data.app_config && typeof data.app_config === 'object') {
                window.APP_CONFIG = Object.assign(window.APP_CONFIG || {}, data.app_config);
            }
            if (data.ws_url) EXAM_CFG.wsUrl = data.ws_url;
            if (data.test) {
                if (data.test.name !== undefined) EXAM_CFG.testName = data.test.name;
                if (data.test.duration_minutes !== undefined) EXAM_CFG.durationMinutes = Number(data.test.duration_minutes) || 0;
                if (data.test.passing_score !== undefined) {
                    EXAM_CFG.passingScore = Number(data.test.passing_score) || 0;
                    PASSING_SCORE = EXAM_CFG.passingScore;
                }
                if (data.test.show_menu !== undefined) EXAM_CFG.showMenu = Number(data.test.show_menu);
                if (data.test.allow_noanswer !== undefined) EXAM_CFG.allowNoanswer = Number(data.test.allow_noanswer);
            }

            state.timeOffset = ((data.test && data.test.server_now_ms) || Date.now()) - Date.now();
            var startAnchor = (data.test && (data.test.started_at_ms || data.test.begin_time_ms)) || Date.now();
            var explicitEnd = (data.test && data.test.end_time_ms) ? Number(data.test.end_time_ms) : 0;
            if (EXAM_CFG.durationMinutes > 0) {
                var attemptCap = startAnchor + (EXAM_CFG.durationMinutes * 60000);
                state.endTimeMs = explicitEnd > 0 ? Math.min(explicitEnd, attemptCap) : attemptCap;
            } else if (explicitEnd > 0) {
                state.endTimeMs = explicitEnd;
            } else {
                state.endTimeMs = 0;
            }

            document.getElementById('examContent').style.display = 'none';
            var loading = document.getElementById('loadingScreen');
            if (loading) loading.style.display = 'none';

            renderShell();
            renderQuestion();
            startHeartbeat();

            if (state.endTimeMs > 0) {
                timerInterval = setInterval(tick, 1000);
                tick();
            }
            setSaveStatus('Mode ringan — ' + mergedQuestions.length + ' soal dimuat — jawaban tersimpan otomatis', 'info');
        }

        var ICON_FLAG = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-2px;margin-right:4px;"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/></svg>';
        var ICON_PREV = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-2px;margin-right:4px;"><polyline points="15 18 9 12 15 6"/></svg>';
        var ICON_NEXT = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-2px;margin-left:4px;"><polyline points="9 18 15 12 9 6"/></svg>';
        var ICON_CHECK = '<svg width="14" height="14" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-2px;margin-left:4px;"><path d="M4 10.5l4 4 8-9"/></svg>';

        function renderShell() {
            root = document.createElement('div');
            root.id = 'fallbackRoot';
            root.style.cssText = 'position:fixed;inset:0;z-index:20000;background:#f1f4f9;overflow:auto;font-family:system-ui,-apple-system,sans-serif;';
            root.innerHTML =
                '<div id="fbStorageDown" role="alert" style="display:none;position:fixed;inset:0;z-index:100000;background:rgba(15,23,42,.95);align-items:center;justify-content:center;padding:16px;">' +
                    '<div style="max-width:450px;width:100%;padding:24px;background:#fff;border-radius:16px;text-align:center;box-shadow:0 20px 48px rgba(0,0,0,0.28);">' +
                        '<h3 style="margin:0 0 8px;font-size:20px;line-height:1.25;">Gagal Menyimpan Jawaban</h3><p style="margin:0 0 16px;font-size:14px;line-height:1.55;color:#475569;">Pengiriman otomatis sudah berhenti. Jawaban tetap ada di halaman ini. Jangan tutup atau muat ulang halaman; panggil pengawas.</p>' +
                        '<button id="fbRetry" type="button" style="width:100%;min-height:44px;padding:10px 16px;border:none;border-radius:10px;background:var(--color-primary, #0d6efd);color:#fff;font-weight:600;cursor:pointer;">Coba Simpan Lagi</button>' +
                    '</div>' +
                '</div>' +
                '<div class="fb-header" style="position:sticky;top:0;background:#fff;border-bottom:1px solid #dee2e6;padding:12px 16px;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;z-index:5;">' +
                    '<strong id="fbTestName" style="font-size:15px;color:#1f2937;"></strong>' +
                    '<span id="fbTimer" style="font-size:15px;font-weight:700;color:#dc3545;font-variant-numeric:tabular-nums;"></span>' +
                    '<span id="fbSaveStatus" style="font-size:13px;color:#6c757d;"></span>' +
                '</div>' +
                '<div class="fb-body" style="max-width:860px;margin:16px auto;padding:0 16px 120px;">' +
                    '<div class="fb-card" style="background:#fff;border-radius:16px;box-shadow:0 1px 2px rgba(15,23,42,0.05),0 12px 32px -20px rgba(15,23,42,0.16);margin-bottom:16px;border:2px solid transparent;overflow:clip;" id="fbCard">' +
                        '<div style="display:flex;justify-content:space-between;align-items:center;padding:14px 20px;border-bottom:1px solid #f1f3f5;">' +
                            '<span style="font-size:13px;font-weight:600;color:#495057;font-variant-numeric:tabular-nums;">Soal <span id="fbNo"></span> dari <span id="fbTotal"></span></span>' +
                            '<button id="fbFlag" type="button" style="display:inline-flex;align-items:center;border:1px solid #e2e8f0;background:#fff;font-size:13px;color:#475569;padding:6px 12px;border-radius:8px;cursor:pointer;"></button>' +
                        '</div>' +
                        '<div style="padding:20px;" id="fbBody"></div>' +
                    '</div>' +
                    '<div id="fbGrid" style="display:flex;flex-wrap:wrap;gap:8px;"></div>' +
                '</div>' +
                '<div class="fb-nav" style="position:fixed;bottom:0;left:0;right:0;background:#fff;border-top:1px solid #dee2e6;padding:12px 16px calc(12px + env(safe-area-inset-bottom, 0px));display:flex;justify-content:space-between;align-items:center;gap:12px;z-index:5;">' +
                    '<button id="fbPrev" type="button" style="display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:10px 18px;border-radius:10px;border:1px solid #dee2e6;background:#fff;color:#374151;font-weight:600;cursor:pointer;">' + ICON_PREV + '<span>Sebelumnya</span></button>' +
                    '<button id="fbNext" type="button" style="display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:10px 18px;border-radius:10px;border:none;background:var(--color-primary, #0d6efd);color:#fff;font-weight:600;cursor:pointer;"></button>' +
                '</div>';
            document.body.appendChild(root);
            root.querySelector('#fbTestName').textContent = EXAM_CFG.testName || 'Ujian';
            root.querySelector('#fbTotal').textContent = state.questions.length;
            root.querySelector('#fbPrev').addEventListener('click', function () { goTo(state.idx - 1); });
            root.querySelector('#fbNext').addEventListener('click', onNext);
            root.querySelector('#fbFlag').addEventListener('click', toggleFlag);
            root.querySelector('#fbRetry').addEventListener('click', retryFailedSaves);
            root.addEventListener('change', onRootChange);
            root.addEventListener('input', onRootInput);
            saveStatusEl = root.querySelector('#fbSaveStatus');
        }

        function currentQ() { return state.questions[state.idx]; }

        function escapeHtml(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        }

        function renderQuestion() {
            var q = currentQ();
            if (!q) return;
            try {
                renderQuestionInner(q);
            } catch (e) {
                var fbBody = root.querySelector('#fbBody');
                if (fbBody) {
                    fbBody.innerHTML = '<div style="color:#dc3545;font-size:14px;">Gagal merender soal: ' +
                        escapeHtml(String((e && e.message) || e)) + '</div>';
                }
                setSaveStatus('Gagal merender soal — muat ulang halaman', 'err');
            }
        }

        function renderQuestionInner(q) {
            var card = root.querySelector('#fbCard');
            card.style.borderColor = flagged[q.question_id] ? '#e11d48' : 'transparent';
            root.querySelector('#fbFlag').innerHTML = ICON_FLAG + '<span>' + (flagged[q.question_id] ? 'Ditandai' : 'Tandai') + '</span>';
            root.querySelector('#fbNo').textContent = state.idx + 1;
            root.querySelector('#fbPrev').style.visibility = state.idx === 0 ? 'hidden' : 'visible';
            root.querySelector('#fbNext').innerHTML = (state.idx === state.questions.length - 1)
                ? ('<span>Selesai</span>' + ICON_CHECK) : ('<span>Selanjutnya</span>' + ICON_NEXT);

            var html = '<div style="font-size:16px;line-height:1.65;max-width:68ch;color:#111827;min-height:60px;">' + q.question_text + '</div>';
            var ansList = state.answers[q.question_id] || [];

            if (q.question_type == 3) {
                var val = escapeHtml(q.answer_text || '');
                html += '<textarea data-qid="' + q.question_id + '" id="fbEssay" rows="8" style="width:100%;margin-top:16px;border:1px solid #d1d5db;border-radius:10px;padding:12px;font-size:16px;line-height:1.6;">' + val + '</textarea>';
            } else if (q.question_type == 4 || q.question_type == 5) {
                html += '<div style="margin-top:16px;">';
                (q.matchingPairs || []).forEach(function (pair, i) {
                    html += '<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;padding:12px 0;border-bottom:1px solid #f1f3f5;">';
                    html += '<div style="flex:1 1 220px;font-size:15px;color:#111827;">' + pair.left + '</div>';
                    if (q.question_type == 5) {
                        html += '<div style="display:flex;gap:8px;flex:0 1 auto;">' +
                            '<label style="display:inline-flex;align-items:center;gap:6px;min-height:44px;padding:8px 14px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer;"><input type="radio" name="fb_tf_' + i + '" value="Benar" data-qid="' + q.question_id + '" data-match="' + i + '"' + (pair.selected === 'Benar' ? ' checked' : '') + '> Benar</label>' +
                            '<label style="display:inline-flex;align-items:center;gap:6px;min-height:44px;padding:8px 14px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer;"><input type="radio" name="fb_tf_' + i + '" value="Salah" data-qid="' + q.question_id + '" data-match="' + i + '"' + (pair.selected === 'Salah' ? ' checked' : '') + '> Salah</label>' +
                        '</div>';
                    } else {
                        html += '<select data-qid="' + q.question_id + '" data-match="' + i + '" style="flex:1 1 200px;max-width:100%;min-height:44px;border:1px solid #d1d5db;border-radius:8px;padding:8px;font-size:16px;">' +
                            '<option value="">-- Pilih Jawaban --</option>';
                        (q.matchingOptions || []).forEach(function (opt) {
                            html += '<option value="' + escapeHtml(opt) + '"' + (pair.selected === opt ? ' selected' : '') + '>' + escapeHtml(opt) + '</option>';
                        });
                        html += '</select>';
                    }
                    html += '</div>';
                });
                html += '</div>';
            } else {
                html += '<div style="margin-top:16px;display:flex;flex-direction:column;gap:8px;">';
                ansList.forEach(function (a) {
                    var multi = (q.question_type == 2);
                    var checked = a.is_selected == 1;
                    var input = multi
                        ? '<input type="checkbox" data-qid="' + q.question_id + '" data-aid="' + a.answer_id + '"' + (checked ? ' checked' : '') + ' style="width:18px;height:18px;flex-shrink:0;">'
                        : '<input type="radio" name="fb_opt_' + q.question_id + '" data-qid="' + q.question_id + '" data-aid="' + a.answer_id + '"' + (checked ? ' checked' : '') + ' style="width:18px;height:18px;flex-shrink:0;">';
                    html += '<label style="display:flex;align-items:flex-start;gap:10px;padding:11px 14px;border:1px solid #e5e7eb;border-radius:10px;background:#fafbfc;font-size:14.5px;line-height:1.55;cursor:pointer;">' +
                        input + '<span>' + a.answer_text + '</span></label>';
                });
                html += '</div>';
            }

            root.querySelector('#fbBody').innerHTML = html;
            if (window.CbtSelect2 && window.jQuery && window.jQuery.fn && typeof window.jQuery.fn.select2 === 'function') {
                window.CbtSelect2.enhanceAll(root.querySelector('#fbBody'));
            } else {
                enhanceFallbackSelects(root.querySelector('#fbBody'));
            }
            renderGrid();

            var essay = document.getElementById('fbEssay');
            if (essay) essay.value = q.answer_text || '';

            if (window.ensureKatex) {
                window.ensureKatex(function () {
                    var body = root.querySelector('#fbBody');
                    if (!body) return;
                    body.querySelectorAll('.ql-formula').forEach(function (el) {
                        var math = el.getAttribute('data-value');
                        if (math && window.katex) {
                            try { katex.render(math, el, { throwOnError: false }); } catch (e) {}
                        }
                    });
                    if (window.renderMathInElement) {
                        renderMathInElement(body, {
                            delimiters: [
                                { left: '$$', right: '$$', display: true },
                                { left: '\\(', right: '\\)', display: false },
                                { left: '\\[', right: '\\]', display: true }
                            ],
                            throwOnError: false
                        });
                    }
                });
            }
        }

        function enhanceFallbackSelects(container) {
            if (!container || typeof document === 'undefined') return;
            container.querySelectorAll('select').forEach(function (sel) {
                if (sel.dataset.fbEnhanced) return;
                sel.dataset.fbEnhanced = '1';
                sel.style.cssText = 'position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);border:0;padding:0;';
                var wrap = document.createElement('div');
                wrap.style.cssText = 'position:relative;flex:1 1 200px;max-width:100%;';
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.style.cssText = 'width:100%;min-height:44px;display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 12px;background:#fff;border:1px solid #d1d5db;border-radius:8px;font-size:15px;text-align:left;color:#111827;cursor:pointer;';
                var lbl = document.createElement('span');
                lbl.style.cssText = 'overflow:hidden;text-overflow:ellipsis;white-space:nowrap;flex:1;';
                var curOpt = sel.options[sel.selectedIndex] || sel.options[0];
                lbl.textContent = curOpt ? curOpt.textContent : '-- Pilih Jawaban --';
                var arrow = document.createElement('span');
                arrow.textContent = '▾';
                arrow.style.opacity = '0.6';
                btn.appendChild(lbl);
                btn.appendChild(arrow);
                var menu = document.createElement('div');
                menu.style.cssText = 'display:none;position:absolute;left:0;right:0;top:calc(100% + 4px);z-index:1200;background:#fff;border:1px solid #cbd5e1;border-radius:8px;box-shadow:0 12px 28px -8px rgba(15,23,42,0.22);max-height:220px;overflow-y:auto;padding:4px;';
                Array.prototype.forEach.call(sel.options, function (opt) {
                    var item = document.createElement('button');
                    item.type = 'button';
                    item.textContent = opt.textContent;
                    item.style.cssText = 'display:block;width:100%;min-height:38px;padding:8px 10px;border:none;border-radius:6px;text-align:left;font-size:14.5px;cursor:pointer;background:' + (opt.value === sel.value ? 'var(--color-primary,#0d6efd)' : 'transparent') + ';color:' + (opt.value === sel.value ? '#fff' : '#111827') + ';';
                    item.addEventListener('click', function (ev) {
                        ev.stopPropagation();
                        sel.value = opt.value;
                        lbl.textContent = opt.textContent;
                        menu.style.display = 'none';
                        sel.dispatchEvent(new Event('change', { bubbles: true }));
                    });
                    menu.appendChild(item);
                });
                btn.addEventListener('click', function (ev) {
                    ev.stopPropagation();
                    var open = menu.style.display === 'block';
                    root.querySelectorAll('.fb-cs-menu').forEach(function (m) { m.style.display = 'none'; });
                    menu.style.display = open ? 'none' : 'block';
                });
                menu.className = 'fb-cs-menu';
                wrap.appendChild(btn);
                wrap.appendChild(menu);
                sel.parentNode.insertBefore(wrap, sel.nextSibling);
            });
            if (!root.__fbSelectCloseBound) {
                root.__fbSelectCloseBound = true;
                document.addEventListener('click', function () {
                    root.querySelectorAll('.fb-cs-menu').forEach(function (m) { m.style.display = 'none'; });
                });
            }
        }

        function renderGrid() {
            var grid = root.querySelector('#fbGrid');
            if (Number(EXAM_CFG.showMenu ?? 1) === 0) {
                grid.style.display = 'none';
                grid.innerHTML = '';
                return;
            }
            grid.style.display = 'flex';
            var html = '';
            state.questions.forEach(function (q, i) {
                var answered = isAnswered(q);
                var cls = answered ? '#10b981' : '#e2e8f0';
                var txt = answered ? '#fff' : '#334155';
                if (i === state.idx) { cls = 'var(--color-primary, #0d6efd)'; txt = '#fff'; }
                html += '<button type="button" data-goto="' + i + '" style="width:44px;height:44px;border-radius:8px;border:none;background:' + cls + ';color:' + txt + ';font-weight:700;font-size:14px;font-variant-numeric:tabular-nums;cursor:pointer;' + (flagged[q.question_id] ? 'outline:2px solid #e11d48;outline-offset:2px;' : '') + '">' + (i + 1) + '</button>';
            });
            grid.innerHTML = html;
            grid.querySelectorAll('[data-goto]').forEach(function (btn) {
                btn.addEventListener('click', function () { goTo(parseInt(btn.getAttribute('data-goto'), 10)); });
            });
        }

        function isAnswered(q) {
            if (q.question_type == 3) return !!(q.answer_text && q.answer_text.trim() !== '');
            if (q.question_type == 4 || q.question_type == 5) {
                return (q.matchingPairs || []).length > 0 && q.matchingPairs.every(function (p) { return p.selected !== ''; });
            }
            return (state.answers[q.question_id] || []).some(function (a) { return a.is_selected == 1; });
        }

        function goTo(idx) {
            if (idx < 0 || idx >= state.questions.length) return;
            state.idx = idx;
            localStorage.setItem('current_question_index_' + state.attemptId, idx);
            renderQuestion();
        }

        function toggleFlag() {
            var q = currentQ();
            if (!q) return;
            flagged[q.question_id] = !flagged[q.question_id];
            renderQuestion();
        }

        function onRootChange(e) {
            var t = e.target;
            var qid = t.getAttribute('data-qid');
            if (!qid) return;
            var q = state.questions.find(function (x) { return String(x.question_id) === qid; });
            if (!q) return;

            if (q.question_type == 2) {
                var a = state.answers[qid].find(function (x) { return String(x.answer_id) === t.getAttribute('data-aid'); });
                if (a) a.is_selected = t.checked ? 1 : 0;
            } else if (q.question_type == 4 || q.question_type == 5) {
                var i = parseInt(t.getAttribute('data-match'), 10);
                if (q.matchingPairs[i]) q.matchingPairs[i].selected = t.value;
            } else {
                state.answers[qid].forEach(function (x) {
                    x.is_selected = (String(x.answer_id) === t.getAttribute('data-aid') && t.checked) ? 1 : 0;
                });
            }
            renderGrid();
            scheduleSave();
        }

        function onRootInput(e) {
            var t = e.target;
            if (t.id !== 'fbEssay') return;
            var q = currentQ();
            if (q) {
                q.answer_text = t.value;
                renderGrid();
                scheduleSave();
            }
        }

        function scheduleSave() {
            if (!engaged || finishing) return;
            if (saveTimer) clearTimeout(saveTimer);
            var question = currentQ();
            saveTimer = setTimeout(function () { doSave(question); }, 800);
            setSaveStatus('Menyimpan…', '');
        }

        function doSave(question) {
            saveTimer = null;
            if (!engaged || finishing) return;
            var q = question || currentQ();
            if (!q) return;
            pendingSaves[q.question_id] = q;
            if (saveFailed) return saveQueue;

            var payload = { attempt_id: state.attemptId, question_id: q.question_id, question_type: q.question_type, generated_at: GENERATED_AT };
            if (q.question_type == 3) {
                payload.answer_text = q.answer_text || '';
            } else if (q.question_type == 4 || q.question_type == 5) {
                var matches = {};
                q.matchingPairs.forEach(function (p) { matches[p.left] = p.selected; });
                payload.matching_answers_json = JSON.stringify(matches);
            } else {
                payload.selected_answers = (state.answers[q.question_id] || [])
                    .filter(function (a) { return a.is_selected == 1; })
                    .map(function (a) { return a.answer_id; });
            }

            pendingSaveCount++;
            savePending = true;
            saveQueue = saveQueue.then(async function () {
                if (saveFailed) {
                    pendingSaves[q.question_id] = q;
                    return;
                }
                for (var retry = 0; retry <= 3; retry++) {
                    try {
                        var res = await postJson('/api/exam/autosave', payload);
                        if (res.status === 'kicked' || res.status === 'ejected' || res.status === 'ban') {
                            finishing = true;
                            await fbDialog({
                                title: res.status === 'ban' ? 'Akun Di-Ban' : 'Ujian Dihentikan',
                                message: res.message || 'Sesi Anda dihentikan oleh pengawas.',
                                confirmText: 'Ke Halaman Login',
                                danger: true
                            });
                            window.location.href = API_BASE + '/login';
                            return;
                        }
                        if (res.status !== 'success') throw Object.assign(new Error('Respons penyimpanan tidak valid'), { status: 400 });
                        delete pendingSaves[q.question_id];
                        lastSaveAt = Date.now();
                        fallbackSyncRevision++;
                        if (fallbackSyncJob) fallbackSyncJob.start();
                        setSaveStatus('Tersimpan ' + new Date().toLocaleTimeString(), 'ok');
                        return;
                    } catch (err) {
                        if (String(err && err.message).indexOf('session-expired') !== -1) return;
                        var status = err.status || 0;
                        var delay = fallbackRetryDelay(q.question_id, retry + 1, err);
                        if (retry === 3 || !(status === 0 || status === 408 || status === 429 || status >= 500)) {
                            pendingSaves[q.question_id] = q;
                            saveFailed = true;
                            setSaveStatus('Gagal menyimpan. Jangan tutup halaman; panggil pengawas.', 'err');
                            if (root) root.querySelector('#fbStorageDown').style.display = 'flex';
                            return;
                        }
                        setSaveStatus('Gagal menyimpan — mencoba ulang…', 'err');
                        await new Promise(function (resolve) { setTimeout(resolve, delay); });
                    }
                }
            }).finally(function () {
                pendingSaveCount--;
                savePending = pendingSaveCount > 0;
            });
            return saveQueue;
        }

        async function retryFailedSaves() {
            if (!saveFailed || savePending) return;
            var button = root.querySelector('#fbRetry');
            if (button.disabled) return;
            button.disabled = true;
            saveFailed = false;
            try {
                var pending = Object.values(pendingSaves);
                for (var i = 0; i < pending.length; i++) {
                    await doSave(pending[i]);
                    if (saveFailed) break;
                }
                if (!saveFailed) root.querySelector('#fbStorageDown').style.display = 'none';
            } finally {
                button.disabled = false;
            }
        }

        function startHeartbeat() {
            var credGraceNotified = 0;
            async function sync() {
                var revision = fallbackSyncRevision;
                var res = await postJson('/api/exam/auto-sync', { attempt_id: state.attemptId });
                if (res.status !== 'success') throw Object.assign(new Error('Sync rejected'), { status: 400 });
                fallbackSyncedRevision = revision;
            }
            async function status(signal) {
                var options = {
                    signal: signal,
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { 'Accept': CbtProto.CONTENT_TYPE }
                };
                var response = await (window.CbtPolling ? window.CbtPolling.request : fetch)(API_BASE + '/api/exam/status/' + state.attemptId, options);
                if (!response.ok) {
                    if (response.status === 401 || response.status === 403) {
                        finishing = true;
                        window.location.href = API_BASE + '/login';
                        return;
                    }
                    throw Object.assign(new Error('Status unavailable'), { status: response.status, headers: response.headers });
                }
                var res = await CbtProto.decodeResponse(response, 'ExamStatusResponse');
                if (['ban', 'ejected', 'finished'].indexOf(res.status) !== -1) {
                    finishing = true;
                    await fbDialog({
                        title: res.status === 'finished' ? 'Ujian Selesai' : (res.status === 'ban' ? 'Akun Di-Ban' : 'Ujian Dihentikan'),
                        message: res.message || (res.status === 'finished' ? 'Waktu ujian berakhir.' : 'Sesi Anda dihentikan oleh pengawas.'),
                        confirmText: 'Lanjutkan',
                        danger: res.status !== 'finished'
                    });
                    window.location.href = API_BASE + (res.status === 'finished' ? '/student/dashboard' : '/login');
                } else {
                    if (res.server_time_ms) state.timeOffset = Number(res.server_time_ms) - Date.now();
                    if (res.end_time_ms) state.endTimeMs = Number(res.end_time_ms);
                    if (res.exam_mode !== undefined && (res.exam_mode !== 'static' || !res.static_page_path)) {
                        if (!finishing) {
                            finishing = true;
                            window.isSubmitting = true;
                            setSaveStatus('Mode ujian diperbarui — mengalihkan ke halaman terbaru...', 'warn');
                            setTimeout(function () {
                                window.location.href = API_BASE + '/student/exam/take/' + TEST_ID;
                            }, 800);
                        }
                    } else if (res.cred_grace_until_ms && res.cred_grace_until_ms !== credGraceNotified) {
                        credGraceNotified = res.cred_grace_until_ms;
                        var rem = Math.max(0, res.cred_grace_until_ms - (res.server_time_ms || (Date.now() + state.timeOffset)));
                        setSaveStatus('Informasi akun diperbarui — sesi berakhir dalam ' + Math.max(1, Math.ceil(rem / 60000)) + ' menit', 'err');
                        setTimeout(function () {
                            if (finishing) return;
                            if (fallbackSyncRevision > fallbackSyncedRevision) sync().catch(function () {});
                        }, Math.max(0, rem - 5000));
                        setTimeout(function () {
                            if (finishing) return;
                            finishing = true;
                            window.location.href = API_BASE + '/login';
                        }, rem);
                    }
                }
            }
            var active = function () { return engaged && !!state.attemptId && !saveFailed && !finishing; };
            var dirty = function () { return active() && fallbackSyncRevision > fallbackSyncedRevision; };
            var pollCfg = function () { return (window.APP_CONFIG && window.APP_CONFIG.polling) || {}; };
            var statusMs = function () { return Number(pollCfg().exam_fallback_status_ms) || 15000; };
            var syncMs = function () { return Number(pollCfg().exam_fallback_sync_ms) || 60000; };
            var hiddenMs = function () { return Number(pollCfg().hidden_ms) || 180000; };
            if (window.CbtPolling) {
                window.CbtPolling.create({ key: 'fallback-status', task: 'exam-status', interval: statusMs, when: active, run: status }).start();
                fallbackSyncJob = window.CbtPolling.create({ key: 'fallback-sync', task: 'exam-sync', interval: syncMs, when: dirty, run: sync }).start();
            } else {
                // Even if the small scheduler asset fails, never flush an idle exam.
                var running = false, failures = 0, lastSync = 0, lastRead = 0, closed = false;
                var timer = setInterval(async function () {
                    if (!active() || running || closed || navigator.onLine === false) return;
                    var interval = document.visibilityState === 'hidden' ? hiddenMs() : statusMs();
                    if (Date.now() - lastRead < interval) return;
                    running = true; lastRead = Date.now();
                    try {
                        await status(AbortSignal.timeout(15000));
                        if (dirty() && Date.now() - lastSync >= syncMs()) { await sync(); lastSync = Date.now(); }
                        failures = 0;
                    } catch (_) { if (++failures > 3) clearInterval(timer); }
                    finally { running = false; }
                }, statusMs());
                window.addEventListener('pagehide', function () { closed = true; clearInterval(timer); });
            }
        }

        function tick() {
            var now = Date.now() + state.timeOffset;
            var distance = state.endTimeMs - now;
            if (distance <= 0) {
                clearInterval(timerInterval);
                root.querySelector('#fbTimer').textContent = '00:00:00';
                finishExam(true);
                return;
            }
            var h = Math.floor(distance / 3600000);
            var m = Math.floor((distance % 3600000) / 60000);
            var s = Math.floor((distance % 60000) / 1000);
            root.querySelector('#fbTimer').textContent =
                (h < 10 ? '0' + h : h) + ':' + (m < 10 ? '0' + m : m) + ':' + (s < 10 ? '0' + s : s);
            if (distance <= 300000 && !warningShown) {
                warningShown = true;
                setSaveStatus('Waktu tersisa 5 menit!', 'warn');
            }
        }

        function onNext() {
            if (state.idx < state.questions.length - 1) {
                goTo(state.idx + 1);
            } else {
                finishExam(false);
            }
        }

        function fbDialog(opts) {
            return new Promise(function (resolve) {
                var old = document.getElementById('fbModalConfirm');
                if (old) old.remove();
                var bd = document.createElement('div');
                bd.id = 'fbModalConfirm';
                bd.setAttribute('role', 'dialog');
                bd.setAttribute('aria-modal', 'true');
                bd.style.cssText = 'position:fixed;inset:0;z-index:100002;background:rgba(15,23,42,0.62);display:flex;align-items:center;justify-content:center;padding:16px;';

                var box = document.createElement('div');
                box.style.cssText = 'background:#fff;color:#111827;border-radius:16px;padding:24px;max-width:380px;width:100%;box-shadow:0 20px 48px rgba(15,23,42,0.28);text-align:center;font-family:system-ui,-apple-system,sans-serif;';

                var ttl = document.createElement('div');
                ttl.style.cssText = 'font-weight:700;font-size:18px;line-height:1.25;margin-bottom:8px;';
                ttl.textContent = opts.title || 'Konfirmasi';

                var msg = document.createElement('div');
                msg.style.cssText = 'font-size:14px;line-height:1.55;color:#475569;margin-bottom:20px;font-variant-numeric:tabular-nums;';
                msg.textContent = opts.message || '';

                var row = document.createElement('div');
                row.style.cssText = 'display:flex;gap:12px;';

                function close(val) {
                    document.removeEventListener('keydown', onKey);
                    bd.remove();
                    resolve(val);
                }
                function onKey(e) {
                    if (e.key === 'Escape') close(false);
                }
                document.addEventListener('keydown', onKey);

                if (opts.cancelText) {
                    var btnCancel = document.createElement('button');
                    btnCancel.type = 'button';
                    btnCancel.style.cssText = 'flex:1;min-height:44px;padding:10px 14px;border-radius:10px;border:1px solid #cbd5e1;background:#fff;color:#334155;font-weight:600;font-size:14px;cursor:pointer;';
                    btnCancel.textContent = opts.cancelText;
                    btnCancel.onclick = function () { close(false); };
                    row.appendChild(btnCancel);
                }

                var btnOk = document.createElement('button');
                btnOk.type = 'button';
                btnOk.style.cssText = 'flex:1;min-height:44px;padding:10px 14px;border-radius:10px;border:none;background:' + (opts.danger ? '#dc2626' : 'var(--color-primary, #0d6efd)') + ';color:#fff;font-weight:600;font-size:14px;cursor:pointer;';
                btnOk.textContent = opts.confirmText || 'OK';
                btnOk.onclick = function () { close(true); };
                row.appendChild(btnOk);

                box.appendChild(ttl);
                box.appendChild(msg);
                box.appendChild(row);
                bd.appendChild(box);
                document.body.appendChild(bd);
                bd.onclick = function (e) { if (e.target === bd) close(false); };
                btnOk.focus();
            });
        }

        async function finishExam(auto) {
            if (finishing) return;
            if (saveTimer) {
                clearTimeout(saveTimer);
                saveTimer = null;
                await doSave(currentQ());
            }
            if (saveFailed || savePending) {
                await fbDialog({
                    title: 'Penyimpanan Berjalan',
                    message: 'Jawaban belum tersimpan. Tunggu penyimpanan atau panggil pengawas.',
                    confirmText: 'Mengerti'
                });
                return;
            }
            finishing = true;

            if (!auto) {
                var unanswered = state.questions.filter(function (q) { return !isAnswered(q); }).length;
                if (EXAM_CFG.allowNoanswer === 0 && unanswered > 0) {
                    await fbDialog({
                        title: 'Soal Belum Lengkap',
                        message: 'Masih ada ' + unanswered + ' soal yang belum dijawab.',
                        confirmText: 'Kembali Mengerjakan'
                    });
                    finishing = false;
                    return;
                }
                var okFinish = await fbDialog({
                    title: 'Konfirmasi Selesai',
                    message: 'Apakah Anda yakin ingin mengakhiri ujian?',
                    cancelText: 'Batal',
                    confirmText: 'Ya, Selesai'
                });
                if (!okFinish) {
                    finishing = false;
                    return;
                }
            }

            try {
                var res = await postJson('/api/exam/check-score', { attempt_id: state.attemptId });
                var proceed = true;
                if (res.status === 'success' && res.score < PASSING_SCORE) {
                    proceed = await fbDialog({
                        title: 'Peringatan Nilai Minimum',
                        message: 'Nilai Anda ' + res.score + ' (di bawah nilai minimal ' + PASSING_SCORE + '). Apakah tetap ingin mengakhiri ujian?',
                        cancelText: 'Kembali Mengerjakan',
                        confirmText: 'Tetap Akhiri',
                        danger: true
                    });
                }
                if (!proceed) {
                    finishing = false;
                    return;
                }
                var res2 = await postJson('/api/exam/finish', { test_id: TEST_ID, attempt_id: state.attemptId });
                try {
                    if (state.attemptId) {
                        localStorage.removeItem('cbt_backup_attempt_' + state.attemptId);
                        localStorage.removeItem('current_question_index_' + state.attemptId);
                    }
                } catch (_) {}
                if (window.CommsBridge) window.CommsBridge.requestExit('');
                if (res2.redirect) window.location.href = res2.redirect;
                else window.location.href = API_BASE + '/student/results/view/' + TEST_ID;
            } catch (err) {
                finishing = false;
                await fbDialog({
                    title: 'Gagal Menyelesaikan Ujian',
                    message: 'Gagal menyelesaikan ujian. Periksa koneksi dan coba lagi.',
                    confirmText: 'Tutup'
                });
            }
        }

        function setSaveStatus(msg, kind) {
            if (!saveStatusEl) return;
            saveStatusEl.textContent = msg;
            if (kind === 'ok') saveStatusEl.style.color = '#10b981';
            else if (kind === 'err') saveStatusEl.style.color = '#dc3545';
            else if (kind === 'warn') saveStatusEl.style.color = '#b45309';
            else saveStatusEl.style.color = '#6c757d';
        }

        function assetsReady() {
            return !!(window.jQuery && window.Alpine && window.__appReady);
        }

        function tryEngage() {
            if (engaged || !window.__boot) return;
            if (window.__boot.state === 'ok' && window.__boot.data && window.__boot.data.status === 'success') {
                engage(window.__boot.data);
            } else if (window.__boot.state === 'error' && !window.jQuery) {
                // Boot gagal DAN jQuery tidak ada (tidak bisa tampilkan Swal)
                document.getElementById('examContent').style.display = 'none';
                var loading = document.getElementById('loadingScreen');
                if (loading) loading.style.display = 'none';
                var el = document.createElement('div');
                el.style.cssText = 'position:fixed;inset:0;z-index:20000;background:#fff;display:flex;align-items:center;justify-content:center;font-family:system-ui;padding:24px;text-align:center;';
                el.innerHTML = '<div style="max-width:360px;"><h4 style="color:#dc3545;margin:0 0 8px;font-size:18px;">Tidak dapat terhubung ke server</h4>' +
                    '<p style="color:#64748b;font-size:14px;line-height:1.5;margin:0 0 16px;">Periksa koneksi Anda, lalu muat ulang halaman.</p>' +
                    '<button type="button" onclick="location.reload()" style="min-height:44px;padding:10px 20px;border:none;border-radius:10px;background:var(--color-primary, #0d6efd);color:#fff;font-weight:600;cursor:pointer;">Muat Ulang</button></div>';
                document.body.appendChild(el);
                if (watchTimer) clearInterval(watchTimer);
            }
        }

        window.__checkFallback = function () {
            if (engaged) return;
            tryEngage();
        };

        // Pemburu: tunggu boot sukses; beri kesempatan aset 12 detik, atau
        // segera bergabung jika salah satu aset dinyatakan GAGAL via onerror.
        (function poll() {
            if (window.__boot && window.__boot.state !== 'pending') {
                var t0 = (window.__boot._t || (window.__boot._t = Date.now()));
                if (window.__assetsFailed || (window.__boot.state === 'ok' && Date.now() - t0 > ENGAGE_AFTER_MS && !assetsReady())) {
                    tryEngage();
                    return;
                }
                if (assetsReady()) return; // UI penuh berfungsi — tidak perlu fallback
            }
            watchTimer = setTimeout(poll, 500);
        })();
    })();
    </script>
</body>
</html>
