<?php
$settingModel  = new \App\Models\SettingModel();
$primaryColor  = \App\Libraries\AppearanceHelper::sanitizeHex((string) $settingModel->getValue('primary_color', '#1E293B'), '#1E293B');
$navbarColor   = $settingModel->getValue('navbar_color', 'rgba(0,0,0,0.3)');
$textColor     = \App\Libraries\AppearanceHelper::sanitizeHex((string) $settingModel->getValue('text_color', '#0F172A'), '#0F172A');
$appLogo       = $settingModel->getValue('app_logo', '');
$appFavicon    = $settingModel->getValue('app_favicon', '');
$faviconUrl    = !empty($appFavicon) ? base_url($appFavicon) : (!empty($appLogo) ? base_url($appLogo) : base_url('favicon.ico'));
$appName       = $settingModel->getValue('app_name', 'CBT-MF');
$appDesc       = $settingModel->getValue('app_description', 'Aplikasi Ujian Berbasis Komputer (CBT)');
$siteAuthor    = $settingModel->getValue('site_author', 'Sekolah/Lembaga');
$fontFamily    = \App\Libraries\AppearanceHelper::sanitizeFontFamily((string) $settingModel->getValue('font_family', 'Outfit'), 'Outfit');
$primaryRgbStr = str_replace(' ', '', \App\Libraries\AppearanceHelper::hexToRgbString($primaryColor, '#1E293B'));
$bgImage       = $settingModel->getValue('login_background', '');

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

    <link href="<?= base_url('assets/css/' . ($fontFamily === 'Inter' ? 'inter' : 'outfit') . '.css?v=2') ?>" rel="stylesheet">
    
    <style>
        :root {
            --bg-color: #F8FAFC;
            --surface: #FFFFFF;
            --surface-soft: #F1F5F9;
            --text-main: <?= esc($textColor) ?>;
            --text-muted: #64748B;
            --border: #E2E8F0;
            --border-strong: #CBD5E1;
            --primary: <?= esc($primaryColor) ?>;
            --focus-ring: <?= esc($primaryColor) ?>;

            /* Geometric radius tokens (concentric system) */
            --card-r: 24px;
            --card-p: 32px;
            --banner-r: 16px;
            --banner-p: 10px;
            --input-r: 12px;
            --control-inset: 4px;
            --btn-r: 8px;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :focus-visible {
            outline: 3px solid rgba(<?= $primaryRgbStr ?>, 0.35);
            outline-offset: 2px;
        }

        body {
            font-family: '<?= esc($fontFamily) ?>', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: var(--bg-color);
            <?php if ($bgImage): ?>
            background-image: linear-gradient(rgba(15, 23, 42, 0.38), rgba(15, 23, 42, 0.46)), url('<?= base_url($bgImage) ?>');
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
            padding: 24px 16px;
            -webkit-font-smoothing: antialiased;
        }

        .container {
            width: 100%;
            max-width: 440px;
            background-color: var(--surface);
            padding: var(--card-p);
            border-radius: var(--card-r);
            border: 1px solid <?= $bgImage ? 'rgba(255, 255, 255, 0.25)' : 'var(--border)' ?>;
            box-shadow:
                0 0 0 1px rgba(15, 23, 42, 0.03),
                0 1px 2px rgba(16, 24, 40, 0.05),
                0 20px 40px -20px rgba(16, 24, 40, <?= $bgImage ? '0.32' : '0.16' ?>);
            overflow: clip;
        }

        @supports (corner-shape: squircle) {
            .container {
                corner-shape: squircle;
            }
        }

        /* Header Section */
        .header {
            text-align: center;
            margin-bottom: 28px;
        }

        .logo {
            font-size: 26px;
            font-weight: 700;
            line-height: 1.15;
            letter-spacing: -0.025em;
            margin-bottom: 8px;
            color: var(--text-main);
        }

        .logo img {
            max-height: 56px;
            width: auto;
            margin-bottom: 12px;
        }

        .subtitle {
            color: var(--text-muted);
            font-size: 14.5px;
            line-height: 1.55;
            max-width: 38ch;
            margin-inline: auto;
        }

        /* Form Section */
        .form-group {
            margin-bottom: 16px;
        }

        .form-group:last-of-type {
            margin-bottom: 20px;
        }

        label {
            display: block;
            font-size: 13.5px;
            font-weight: 600;
            line-height: 1.3;
            margin-bottom: 8px;
            color: var(--text-main);
        }

        input[type="text"],
        input[type="password"] {
            width: 100%;
            height: 46px;
            padding: 11px 14px;
            font-size: 15px;
            line-height: 1.35;
            font-family: inherit;
            background-color: var(--surface);
            border: 1px solid var(--border-strong);
            border-radius: var(--input-r);
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
            outline: none;
            color: var(--text-main);
        }

        input[type="text"]::placeholder,
        input[type="password"]::placeholder {
            color: #94A3B8;
        }

        input[type="text"]:focus,
        input[type="password"]:focus {
            border-color: var(--focus-ring);
            box-shadow: 0 0 0 3px rgba(<?= $primaryRgbStr ?>, 0.18);
        }

        /* Show/Hide Password Toggle (Concentric: 12px - 4px = 8px) */
        .d-none {
            display: none !important;
        }

        .password-wrap {
            position: relative;
        }

        .password-wrap input[type="password"],
        .password-wrap input[type="text"] {
            padding-right: 48px;
        }

        .password-wrap input::-ms-reveal,
        .password-wrap input::-ms-clear {
            display: none;
        }

        .toggle-password {
            position: absolute;
            top: var(--control-inset);
            bottom: var(--control-inset);
            right: var(--control-inset);
            width: 38px;
            border: none;
            background: transparent;
            padding: 0;
            cursor: pointer;
            color: var(--text-muted);
            border-radius: max(4px, calc(var(--input-r) - var(--control-inset)));
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: color 0.15s ease, background-color 0.15s ease;
        }

        .toggle-password:hover {
            color: var(--text-main);
            background-color: var(--surface-soft);
        }

        .toggle-password:focus-visible {
            outline: 2px solid rgba(<?= $primaryRgbStr ?>, 0.4);
            outline-offset: -1px;
        }

        /* Primary CTA (Single high-saturation action in card) */
        .btn-submit {
            width: 100%;
            height: 48px;
            padding: 0 20px;
            background-color: var(--primary);
            color: #FFFFFF;
            font-family: inherit;
            font-size: 15px;
            font-weight: 600;
            line-height: 1.2;
            border: none;
            border-radius: var(--input-r);
            cursor: pointer;
            transition: filter 0.18s ease, transform 0.12s ease, box-shadow 0.18s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            box-shadow:
                0 1px 2px rgba(15, 23, 42, 0.08),
                0 8px 18px -8px rgba(<?= $primaryRgbStr ?>, 0.45);
        }

        .btn-submit:hover {
            filter: brightness(0.93);
            box-shadow:
                0 2px 4px rgba(15, 23, 42, 0.1),
                0 10px 22px -8px rgba(<?= $primaryRgbStr ?>, 0.55);
            transform: translateY(-1px);
        }

        .btn-submit:active {
            transform: translateY(0) scale(0.99);
            filter: brightness(0.88);
        }

        /* Spinner & Loading State */
        .spinner {
            display: inline-block;
            width: 16px;
            height: 16px;
            border: 2px solid rgba(255, 255, 255, 0.35);
            border-radius: 50%;
            border-top-color: #FFFFFF;
            animation: spin 0.8s linear infinite;
            flex-shrink: 0;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .btn-submit.loading {
            opacity: 0.85;
            cursor: not-allowed;
            pointer-events: none;
        }

        /* Concentric Alert & Status Banners (R_outer=16px, padding=10px => R_inner=6px) */
        .alert-error {
            background-color: #FEF2F2;
            color: #991B1B;
            padding: var(--banner-p) 12px;
            border-radius: var(--banner-r);
            border: 1px solid #FECACA;
            margin-bottom: 16px;
            font-size: 13.5px;
            line-height: 1.5;
            text-align: left;
            overflow: clip;
        }

        .alert-error-actions {
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px solid rgba(185, 28, 28, 0.16);
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .btn-alert-request {
            width: 100%;
            min-height: 40px;
            padding: 8px 12px;
            border-radius: max(6px, calc(var(--banner-r) - var(--banner-p)));
            border: 1px solid #DC2626;
            background: #FFFFFF;
            color: #B91C1C;
            font-family: inherit;
            font-weight: 600;
            font-size: 13px;
            line-height: 1.3;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .btn-alert-request:hover {
            background: #B91C1C;
            color: #FFFFFF;
        }

        .access-status-box {
            margin-bottom: 16px;
            padding: 12px 14px;
            border-radius: var(--banner-r);
            font-size: 13.5px;
            line-height: 1.5;
            font-weight: 500;
            border: 1px solid var(--border);
        }

        .access-status-box[data-state="pending"] {
            background: #EFF6FF;
            border-color: #BFDBFE;
            color: #1E40AF;
        }

        .access-status-box[data-state="approved"] {
            background: #ECFDF5;
            border-color: #A7F3D0;
            color: #065F46;
        }

        .access-status-box[data-state="info"] {
            background: #FFFBEB;
            border-color: #FDE68A;
            color: #92400E;
        }

        .access-status-box[data-state="error"] {
            background: #FEF2F2;
            border-color: #FECACA;
            color: #B91C1C;
        }

        /* SEB & Kiosk Banners (Concentric: 16px - 10px = 6px) */
        .seb-banner {
            margin-top: 16px;
            padding: var(--banner-p) 12px;
            border-radius: var(--banner-r);
            background: #F8FAFC;
            border: 1px solid var(--border);
            text-align: left;
            overflow: clip;
        }

        .seb-banner-title {
            font-size: 13.5px;
            font-weight: 700;
            color: var(--text-main);
            margin-bottom: 4px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .seb-banner-desc {
            font-size: 12.5px;
            color: var(--text-muted);
            margin-bottom: 10px;
            line-height: 1.5;
        }

        .seb-banner-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .seb-btn-launch {
            flex: 1;
            min-height: 40px;
            text-align: center;
            padding: 8px 12px;
            border-radius: max(6px, calc(var(--banner-r) - var(--banner-p)));
            background: #1E293B;
            color: #FFFFFF;
            font-weight: 600;
            font-size: 13px;
            line-height: 1.3;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: background-color 0.15s ease;
        }

        .seb-btn-launch:hover {
            background: #0F172A;
        }

        .seb-btn-config {
            min-height: 40px;
            padding: 8px 12px;
            border-radius: max(6px, calc(var(--banner-r) - var(--banner-p)));
            background: var(--surface);
            color: var(--text-main);
            border: 1px solid var(--border-strong);
            font-weight: 600;
            font-size: 12.5px;
            line-height: 1.3;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: background-color 0.15s ease;
        }

        .seb-btn-config:hover {
            background: var(--surface-soft);
        }

        .seb-banner-url {
            margin-top: 8px;
            font-size: 12px;
            color: var(--text-muted);
            line-height: 1.45;
        }

        .seb-banner-url code {
            background: var(--surface-soft);
            color: var(--text-main);
            border: 1px solid var(--border);
            padding: 2px 6px;
            border-radius: 4px;
            font-variant-numeric: tabular-nums;
            word-break: break-all;
        }

        .exit-banner {
            margin-top: 16px;
            padding: var(--banner-p) 12px;
            border-radius: var(--banner-r);
            background: #FFF5F5;
            border: 1px solid #FECACA;
            text-align: center;
        }

        .exit-banner-desc {
            font-size: 12.5px;
            color: #7F1D1D;
            margin-bottom: 8px;
            line-height: 1.45;
        }

        .exit-banner-note {
            margin-top: 8px;
            font-size: 12px;
            color: #991B1B;
            line-height: 1.4;
        }

        .exit-banner-err {
            margin-bottom: 8px;
            padding: 8px 10px;
            border-radius: max(6px, calc(var(--banner-r) - var(--banner-p)));
            background: #FEE2E2;
            color: #991B1B;
            font-size: 12.5px;
            line-height: 1.45;
            text-align: left;
        }

        .btn-exit-danger {
            width: 100%;
            min-height: 40px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 8px 12px;
            border-radius: max(6px, calc(var(--banner-r) - var(--banner-p)));
            border: 1px solid #FCA5A5;
            background: #FFFFFF;
            color: #B91C1C;
            font-family: inherit;
            font-weight: 600;
            font-size: 13px;
            text-decoration: none;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease;
        }

        .btn-exit-danger:hover {
            background: #DC2626;
            border-color: #DC2626;
            color: #FFFFFF;
        }

        /* Footer / Help */
        .help-link {
            text-align: center;
            margin-top: 24px;
            padding-top: 20px;
            border-top: 1px solid var(--border);
            font-size: 13.5px;
            color: var(--text-muted);
        }

        .help-link a {
            color: var(--text-main);
            font-weight: 600;
            text-decoration: none;
        }

        .help-link a:hover {
            text-decoration: underline;
        }

        .help-hint-box {
            margin-top: 12px;
            padding: var(--banner-p) 12px;
            background: var(--surface-soft);
            border: 1px solid var(--border);
            border-radius: var(--banner-r);
            font-size: 13px;
            line-height: 1.5;
            color: var(--text-muted);
            text-align: left;
        }

        .help-hint-title {
            margin-bottom: 10px;
            color: var(--text-main);
            font-weight: 500;
        }

        .help-hint-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn-hint-action {
            flex: 1;
            min-width: 140px;
            min-height: 38px;
            padding: 8px 12px;
            border-radius: max(6px, calc(var(--banner-r) - var(--banner-p)));
            border: 1px solid var(--border-strong);
            background: var(--surface);
            color: var(--text-main);
            font-family: inherit;
            font-weight: 600;
            font-size: 12.5px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }

        .btn-hint-action--danger:hover {
            background: #FEF2F2;
            border-color: #FCA5A5;
            color: #B91C1C;
        }

        .btn-hint-action--neutral:hover {
            background: #ECFDF5;
            border-color: #A7F3D0;
            color: #065F46;
        }

        /* Kiosk Confirmation Modal */
        .cbt-kiosk-backdrop {
            position: fixed;
            inset: 0;
            z-index: 9999;
            background: rgba(15, 23, 42, 0.56);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }

        .cbt-kiosk-dialog {
            background: var(--surface);
            color: var(--text-main);
            border: 1px solid var(--border);
            border-radius: 20px;
            padding: 24px;
            max-width: 360px;
            width: 100%;
            box-shadow: 0 24px 56px -16px rgba(15, 23, 42, 0.28);
            text-align: center;
            font-family: inherit;
        }

        .cbt-kiosk-title {
            font-weight: 700;
            font-size: 1.05rem;
            line-height: 1.25;
            margin-bottom: 6px;
        }

        .cbt-kiosk-desc {
            font-size: 0.875rem;
            line-height: 1.5;
            color: var(--text-muted);
            margin-bottom: 20px;
        }

        .cbt-kiosk-actions {
            display: flex;
            gap: 8px;
        }

        .cbt-kiosk-btn {
            flex: 1;
            min-height: 42px;
            padding: 8px 14px;
            border-radius: 8px;
            font-family: inherit;
            font-size: 0.875rem;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.15s ease, filter 0.15s ease;
        }

        .cbt-kiosk-btn--cancel {
            border: 1px solid var(--border-strong);
            background: var(--surface-soft);
            color: var(--text-main);
        }

        .cbt-kiosk-btn--cancel:hover {
            background: #E2E8F0;
        }

        .cbt-kiosk-btn--confirm {
            border: none;
            background: var(--primary);
            color: #FFFFFF;
        }

        .cbt-kiosk-btn--confirm:hover {
            filter: brightness(0.92);
        }

        /* Demo credentials panel (concentric with --banner-r) */
        .demo-panel {
            margin-top: 18px;
            padding: 12px;
            border-radius: var(--banner-r);
            border: 1px solid var(--border);
            background: var(--surface-soft);
        }
        .demo-panel-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 8px;
        }
        .demo-panel-title {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.03em;
            text-transform: uppercase;
            color: var(--text-main);
        }
        .demo-countdown {
            font-size: 11.5px;
            font-weight: 600;
            color: var(--text-muted);
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }
        .demo-cred-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 6px;
        }
        .demo-cred-btn {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 2px;
            padding: 8px 10px;
            border: 1px solid var(--border-strong);
            border-radius: max(6px, calc(var(--banner-r) - 8px));
            background: var(--surface);
            color: var(--text-main);
            text-align: left;
            font-family: inherit;
            cursor: pointer;
            transition: border-color 0.15s ease, background-color 0.15s ease;
        }
        .demo-cred-btn:hover {
            border-color: var(--primary);
            background: #FFFFFF;
        }
        .demo-cred-role {
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: var(--text-muted);
        }
        .demo-cred-val {
            font-size: 12.5px;
            font-weight: 600;
            font-variant-numeric: tabular-nums;
            color: var(--text-main);
        }
        .demo-panel-note {
            margin-top: 8px;
            font-size: 11.5px;
            line-height: 1.45;
            color: var(--text-muted);
        }

        /* Responsive adjustments */
        @media (max-width: 480px) {
            body {
                padding: 16px;
                justify-content: flex-start;
            }
            .container {
                --card-p: 24px;
                margin-top: 24px;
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
            <div class="alert-error" id="loginErrorAlert" role="alert">
                <div><?= esc($errMsg) ?></div>
                <?php if ($canReq): ?>
                    <div class="alert-error-actions">
                        <button type="button"
                                class="btn-access-request btn-alert-request"
                                data-request-type="<?= esc($reqType ?: 'unban') ?>"
                                data-has-pending-session="<?= $hasPendingAccessSession ? '1' : '0' ?>">
                            <?php if ($reqType === 'reset_session'): ?>
                                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true" style="flex-shrink:0;"><path d="M11.534 7h3.932a.25.25 0 0 1 .192.41l-1.966 2.36a.25.25 0 0 1-.384 0l-1.966-2.36a.25.25 0 0 1 .192-.41m-11 2h3.932a.25.25 0 0 0 .192-.41L2.692 6.23a.25.25 0 0 0-.384 0L.342 8.59A.25.25 0 0 0 .534 9"/><path fill-rule="evenodd" d="M8 3c-1.552 0-2.94.707-3.857 1.818a.5.5 0 1 1-.771-.636A6.002 6.002 0 0 1 13.917 7H12.9A5 5 0 0 0 8 3M3.1 9a5.002 5.002 0 0 0 8.757 2.182.5.5 0 1 1 .771.636A6.002 6.002 0 0 1 2.083 9z"/></svg>
                                <span>Ajukan Request Reset Sesi ke Pengawas/Admin</span>
                            <?php else: ?>
                                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true" style="flex-shrink:0;"><path d="M11 1a2 2 0 0 0-2 2v4a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2h5V3a3 3 0 0 1 6 0v4a.5.5 0 0 1-1 0V3a2 2 0 0 0-2-2M3 8a1 1 0 0 0-1 1v5a1 1 0 0 0 1 1h6a1 1 0 0 0 1-1V9a1 1 0 0 0-1-1z"/></svg>
                                <span>Ajukan Request Unban ke Pengawas/Admin</span>
                            <?php endif; ?>
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div id="accessRequestStatusBox" class="access-status-box" role="status" aria-live="polite" style="display: none;"></div>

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

        <?php if (\App\Libraries\DemoMode::isEnabled()):
            $demoMeta  = \App\Libraries\DemoMode::readResetMeta();
            $demoCreds = \App\Libraries\DemoMode::credentials();
        ?>
        <div class="demo-panel" id="demoCredentialsPanel" data-next-reset="<?= (int) $demoMeta['next_reset_at'] ?>" data-reset-hours="<?= (int) $demoMeta['reset_hours'] ?>">
            <div class="demo-panel-head">
                <span class="demo-panel-title">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                    <span>Akun Demo (Reset <?= (int) $demoMeta['reset_hours'] ?> Jam)</span>
                </span>
                <span class="demo-countdown" id="demoResetCountdown">Reset tiap <?= (int) $demoMeta['reset_hours'] ?> jam</span>
            </div>
            <div class="demo-cred-grid">
                <?php foreach ($demoCreds as $cred): ?>
                <button type="button"
                        class="demo-cred-btn"
                        data-demo-user="<?= esc($cred['username'], 'attr') ?>"
                        data-demo-pass="<?= esc($cred['password'], 'attr') ?>"
                        title="<?= esc($cred['note'], 'attr') ?>">
                    <span class="demo-cred-role"><?= esc($cred['role']) ?></span>
                    <span class="demo-cred-val"><?= esc($cred['username']) ?> / <?= esc($cred['password']) ?></span>
                </button>
                <?php endforeach; ?>
            </div>
            <div class="demo-panel-note">
                Klik peran di atas untuk mengisi otomatis. Data direset otomatis setiap <?= (int) $demoMeta['reset_hours'] ?> jam; akun Admin utama tidak dapat dihapus atau diubah kata sandinya.
            </div>
        </div>
        <script>
        (function () {
            var panel = document.getElementById('demoCredentialsPanel');
            if (!panel) return;
            var userInput = document.getElementById('username');
            var passInput = document.getElementById('password');
            panel.querySelectorAll('.demo-cred-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (userInput) userInput.value = btn.getAttribute('data-demo-user') || '';
                    if (passInput) passInput.value = btn.getAttribute('data-demo-pass') || '';
                    if (userInput) userInput.focus();
                });
            });
            var cdEl = document.getElementById('demoResetCountdown');
            var nextTs = parseInt(panel.getAttribute('data-next-reset') || '0', 10);
            function pad(v) { return v < 10 ? '0' + v : String(v); }
            function tick() {
                if (!cdEl || !nextTs) return;
                var diff = nextTs - Math.floor(Date.now() / 1000);
                if (diff <= 0) {
                    cdEl.textContent = 'Reset dijadwalkan...';
                    return;
                }
                var h = Math.floor(diff / 3600);
                var m = Math.floor((diff % 3600) / 60);
                var s = diff % 60;
                cdEl.textContent = 'Reset ' + pad(h) + ':' + pad(m) + ':' + pad(s);
            }
            tick();
            setInterval(tick, 1000);
        })();
        </script>
        <?php endif; ?>

        <?php
            $sebOfferSsr = \App\Libraries\SebService::shouldOfferLaunch(service('request'));
            $sebShowPossible = $sebOfferSsr || (\App\Libraries\SebService::isEnabled() && !\App\Libraries\SebService::isSebRequest(service('request')));
        ?>
        <?php if ($sebShowPossible): ?>
        <div id="sebLaunchBanner" class="seb-banner" data-ipados-check="<?= $sebOfferSsr ? '0' : '1' ?>" style="<?= $sebOfferSsr ? '' : 'display: none;' ?>">
            <div class="seb-banner-title">
                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 1a2 2 0 0 1 2 2v4H6V3a2 2 0 0 1 2-2m3 6V3a3 3 0 0 0-6 0v4a2 2 0 0 0-2 2v5a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2"/></svg>
                <span>Pengguna iPhone / iPad</span>
            </div>
            <p class="seb-banner-desc">
                Ujian wajib aplikasi harus dikerjakan lewat <strong>Safe Exam Browser (SEB)</strong> dari App Store.
            </p>
            <div class="seb-banner-actions">
                <a href="<?= esc(\App\Libraries\SebService::launchUrl()) ?>" class="seb-btn-launch">
                    Buka di Safe Exam Browser
                </a>
                <a href="<?= esc(\App\Libraries\SebService::configUrl()) ?>" class="seb-btn-config">
                    Unduh .seb
                </a>
            </div>
            <div class="seb-banner-url">
                Buka aplikasi SEB langsung? Pada kolom <em>Institution URL</em> (tanpa path), cukup ketik:
                <code><?= esc(\App\Libraries\SebService::institutionUrl()) ?></code>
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
        <div id="sebLoginQuitWrap" class="exit-banner">
            <div class="exit-banner-desc">
                Salah perangkat atau tidak jadi ujian? Anda dapat menutup Safe Exam Browser sebelum memulai ujian.
            </div>
            <a id="sebLoginQuitLink"
               href="<?= esc(\App\Libraries\SebService::quitUrl(\App\Libraries\SebService::getOrCreateQuitToken())) ?>"
               class="btn-exit-danger">
                Keluar dari Safe Exam Browser
            </a>
        </div>
        <?php endif; ?>

        <div id="webKioskExitWrap" class="exit-banner" style="display: none;">
            <div id="webKioskExitErr" class="exit-banner-err" style="display: none;"></div>
            <button type="button" id="btnWebKioskExit" class="btn-exit-danger">
                Keluar dari Aplikasi Kiosk
            </button>
            <div class="exit-banner-note">
                Tersedia sebelum ujian berjalan atau setelah ujian selesai.
            </div>
        </div>

        <!-- Help Section -->
        <div class="help-link">
            Terkendala masuk / akun terkunci? <a href="#" id="helpLink" aria-expanded="false" aria-controls="helpHint">Minta Bantuan Pengawas</a>
            <div id="helpHint" class="help-hint-box" style="display: none;">
                <div class="help-hint-title">
                    Masukkan <strong>Username</strong> dan <strong>Password</strong> Anda pada form di atas terlebih dahulu, lalu pilih jenis bantuan yang ingin dikirim ke layar Pengawas / Admin:
                </div>
                <div class="help-hint-actions">
                    <button type="button" class="btn-access-request btn-hint-action btn-hint-action--danger" data-request-type="unban">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true" style="flex-shrink:0;"><path d="M11 1a2 2 0 0 0-2 2v4a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2h5V3a3 3 0 0 1 6 0v4a.5.5 0 0 1-1 0V3a2 2 0 0 0-2-2M3 8a1 1 0 0 0-1 1v5a1 1 0 0 0 1 1h6a1 1 0 0 0 1-1V9a1 1 0 0 0-1-1z"/></svg>
                        <span>Request Unban</span>
                    </button>
                    <button type="button" class="btn-access-request btn-hint-action btn-hint-action--neutral" data-request-type="reset_session">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true" style="flex-shrink:0;"><path d="M11.534 7h3.932a.25.25 0 0 1 .192.41l-1.966 2.36a.25.25 0 0 1-.384 0l-1.966-2.36a.25.25 0 0 1 .192-.41m-11 2h3.932a.25.25 0 0 0 .192-.41L2.692 6.23a.25.25 0 0 0-.384 0L.342 8.59A.25.25 0 0 0 .534 9"/><path fill-rule="evenodd" d="M8 3c-1.552 0-2.94.707-3.857 1.818a.5.5 0 1 1-.771-.636A6.002 6.002 0 0 1 13.917 7H12.9A5 5 0 0 0 8 3M3.1 9a5.002 5.002 0 0 0 8.757 2.182.5.5 0 1 1 .771.636A6.002 6.002 0 0 1 2.083 9z"/></svg>
                        <span>Request Reset Sesi</span>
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
    <script src="<?= base_url('assets/cbt-proto.js?v=' . (@filemtime(FCPATH . 'assets/cbt-proto.js') ?: '1')) ?>"></script>
    <script>
    document.getElementById('helpLink').addEventListener('click', function(e) {
        e.preventDefault();
        var hint = document.getElementById('helpHint');
        var isHidden = hint.style.display === 'none' || window.getComputedStyle(hint).display === 'none';
        hint.style.display = isHidden ? 'block' : 'none';
        this.setAttribute('aria-expanded', isHidden ? 'true' : 'false');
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
            statusBox.setAttribute('data-state', state || 'error');
            statusBox.style.display = 'block';
            statusBox.textContent = text;
        }

        function startPollingStatus(reqId, pollToken) {
            currentRequestId = reqId;
            currentPollToken = pollToken || '';
            if (pollTimer) clearInterval(pollTimer);
            var pollMs = (window.APP_CONFIG && window.APP_CONFIG.polling && Number(window.APP_CONFIG.polling.access_request_poll_ms)) || 2500;
            pollTimer = setInterval(function() {
                if (!currentRequestId || !currentPollToken) return;
                CbtProto.get(
                    '<?= base_url('auth/access-request-status') ?>?request_id=' + encodeURIComponent(currentRequestId) + '&poll_token=' + encodeURIComponent(currentPollToken),
                    'AccessRequestStatusResponse'
                ).then(function(r) {
                    if (r.status === 403 || r.status === 404) {
                        clearInterval(pollTimer);
                        pollTimer = null;
                        return;
                    }
                    var data = r.data;
                    if (!data || data.status !== 'success') return;
                    if (data.request_status === 'approved' || data.request_status === 'superseded') {
                        clearInterval(pollTimer);
                        pollTimer = null;
                        showStatusBox('approved', data.message || 'Permintaan disetujui! Silakan langsung login kembali.');
                        var errAlert = document.getElementById('loginErrorAlert');
                        if (errAlert) errAlert.style.display = 'none';
                    } else if (data.request_status === 'rejected') {
                        clearInterval(pollTimer);
                        pollTimer = null;
                        showStatusBox('error', data.message || 'Permintaan ditolak oleh Pengawas/Admin.');
                    }
                }).catch(function() {});
            }, pollMs);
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
                    showStatusBox('error', 'Masukkan Username Anda terlebih dahulu pada kolom di atas.');
                    if (usernameEl) usernameEl.focus();
                    return;
                }
                if (!hasPendingSession && !password) {
                    showStatusBox('error', 'Masukkan Username dan Password Anda terlebih dahulu pada kolom di atas.');
                    if (passwordEl) passwordEl.focus();
                    return;
                }

                btn.disabled = true;
                var origText = btn.innerHTML;
                btn.textContent = 'Mengirim...';

                CbtProto.post('<?= base_url('auth/access-request') ?>', 'AccessRequestSubmitRequest', 'AccessRequestSubmitResponse', {
                    username: username,
                    password: password,
                    request_type: reqType
                }, {
                    headers: csrfInput && csrfInput.value ? { 'X-CSRF-TOKEN': csrfInput.value } : {}
                })
                .then(function(r) {
                    return { status: r.status, body: r.data };
                })
                .then(function(resp) {
                    var res = resp && resp.body;
                    if (res && res.csrf_hash && csrfInput) {
                        csrfInput.value = res.csrf_hash;
                    }
                    if (res && res.status === 'not_required') {
                        showStatusBox('info', res.message);
                        btn.innerHTML = origText;
                        btn.disabled = false;
                        return;
                    }
                    if (res && res.status === 'success') {
                        showStatusBox('pending', res.message);
                        btn.textContent = 'Menunggu Persetujuan Pengawas...';
                        if (res.request && res.request.id) {
                            startPollingStatus(res.request.id, res.request.poll_token || '');
                        }
                    } else {
                        showStatusBox('error', (res && res.message) ? res.message : 'Gagal mengirim permintaan (HTTP ' + (resp ? resp.status : 'error') + ').');
                        btn.innerHTML = origText;
                        btn.disabled = false;
                    }
                })
                .catch(function() {
                    showStatusBox('error', 'Gagal terhubung ke server. Periksa koneksi jaringan Anda.');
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
            function askKioskExitConfirm(onYes) {
                var old = document.getElementById('cbtKioskConfirmBackdrop');
                if (old) old.remove();
                var bd = document.createElement('div');
                bd.id = 'cbtKioskConfirmBackdrop';
                bd.className = 'cbt-kiosk-backdrop';
                var box = document.createElement('div');
                box.className = 'cbt-kiosk-dialog';
                box.setAttribute('role', 'dialog');
                box.setAttribute('aria-modal', 'true');
                box.setAttribute('aria-labelledby', 'cbtKioskDialogTitle');
                box.innerHTML = '<div id="cbtKioskDialogTitle" class="cbt-kiosk-title">Keluar dari Aplikasi Kiosk?</div>'
                    + '<div class="cbt-kiosk-desc">Kunci perangkat akan dilepas jika tidak ada sesi ujian aktif.</div>'
                    + '<div class="cbt-kiosk-actions">'
                    + '<button type="button" data-act="cancel" class="cbt-kiosk-btn cbt-kiosk-btn--cancel">Batal</button>'
                    + '<button type="button" data-act="ok" class="cbt-kiosk-btn cbt-kiosk-btn--confirm">Ya, Keluar</button>'
                    + '</div>';
                bd.appendChild(box);
                document.body.appendChild(bd);
                var cancelBtn = box.querySelector('[data-act="cancel"]');
                var okBtn = box.querySelector('[data-act="ok"]');
                function closeModal() {
                    document.removeEventListener('keydown', onEsc);
                    bd.remove();
                }
                function onEsc(ev) {
                    if (ev.key === 'Escape') closeModal();
                }
                document.addEventListener('keydown', onEsc);
                cancelBtn.onclick = closeModal;
                bd.onclick = function(ev) { if (ev.target === bd) closeModal(); };
                okBtn.onclick = function() { closeModal(); onYes(); };
                cancelBtn.focus();
            }
            kioskBtn.addEventListener('click', function() {
                askKioskExitConfirm(function() {
                var devId = '';
                try {
                    if (typeof window.CommsBridge.getDeviceId === 'function') {
                        devId = window.CommsBridge.getDeviceId() || '';
                    }
                } catch (e) {}
                kioskBtn.disabled = true;
                kioskBtn.textContent = 'Memeriksa status perangkat…';
                if (kioskErr) kioskErr.style.display = 'none';
                CbtProto.post('<?= base_url('api/kiosk/login-exit-token') ?>', 'KioskLoginExitTokenRequest', 'KioskLoginExitTokenResponse', {
                    device_id: devId
                }, {
                    credentials: 'include',
                    headers: { 'X-Requested-With': 'kiosk-bundle' }
                })
                .then(function(r) {
                    return { ok: r.ok, j: r.data };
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
            });
        }
    })();
    </script>

</body>
</html>
