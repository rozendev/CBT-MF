<?php
// Tentukan waktu greeting
$hour = date('H');
if ($hour < 11) $greeting = 'Pagi';
elseif ($hour < 15) $greeting = 'Siang';
elseif ($hour < 18) $greeting = 'Sore';
else $greeting = 'Malam';

$settingModel = new \App\Models\SettingModel();
$appName = $settingModel->getValue('app_name', 'CBT-MF');
$appLogo = $settingModel->getValue('app_logo', '');
$appFavicon = $settingModel->getValue('app_favicon', '');
$themeTokens = \App\Libraries\AppearanceHelper::resolveTheme($settingModel);
$primaryColor = $themeTokens['primary_color'];
$primaryRgb = $themeTokens['primary_rgb'];
$brandOnColor = $themeTokens['brand_on_color'];
$secondaryColor = $themeTokens['secondary_color'];
$textColor = $themeTokens['text_color'];
$fontFamily = $themeTokens['font_family'];
$fontCssPath = $themeTokens['font_css'];
$borderRadius = $themeTokens['border_radius'];
$pwaThemeColor = $primaryColor;
$faviconUrl = !empty($appFavicon) ? base_url($appFavicon) : (!empty($appLogo) ? base_url($appLogo) : base_url('favicon.ico'));
$pwaAppleIcon = !empty($appLogo) ? base_url($appLogo) : base_url('assets/icons/pwa-staff-192.png');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <script src="<?= base_url('assets/cbt-proto.js?v=' . (@filemtime(FCPATH . 'assets/cbt-proto.js') ?: '1')) ?>"></script>
    <title><?= $this->renderSection('page_title') ?> — <?= esc($appName) ?></title>
    <link rel="icon" href="<?= $faviconUrl ?>">
    <link rel="shortcut icon" href="<?= $faviconUrl ?>">
    <link rel="manifest" href="<?= base_url('manifest-staff.webmanifest') ?>">
    <meta name="theme-color" content="<?= esc($pwaThemeColor, 'attr') ?>">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="<?= esc($appName, 'attr') ?>">
    <link rel="apple-touch-icon" href="<?= esc($pwaAppleIcon, 'attr') ?>">
    <link href="<?= base_url('vendor/bootstrap/css/bootstrap.min.css?v=1.1') ?>" rel="stylesheet">
    <link href="<?= base_url('vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=1.1') ?>" rel="stylesheet">
    <link href="<?= base_url($fontCssPath) ?>" rel="stylesheet">
    <link href="<?= base_url('vendor/select2/select2.min.css') ?>" rel="stylesheet">
    <link href="<?= base_url('vendor/select2/select2-bootstrap-5-theme.min.css') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/css/cbt-select2.css?v=' . (@filemtime(FCPATH . 'assets/css/cbt-select2.css') ?: '1')) ?>" rel="stylesheet">
    <link href="<?= base_url('assets/css/cbt-theme.css?v=' . (@filemtime(FCPATH . 'assets/css/cbt-theme.css') ?: '1')) ?>" rel="stylesheet">
    <style>
        /* ════════════════════════════════════════════════════════════
           DESIGN TOKENS — "Ink & Moss"
           Dark ink rail · zinc canvas · single emerald accent
           ════════════════════════════════════════════════════════════ */
        :root {
            --sidebar-width: 268px;
            --sidebar-collapsed-width: 76px;
            --topbar-height: 72px;

            /* Light (mengikuti Pengaturan Tampilan via AppearanceHelper::resolveTheme) */
            --bg-body: <?= $secondaryColor ?>;
            --bg-surface: #ffffff;
            --bg-raised: #fbfcfc;
            --bg-soft: #eef0f1;
            --text-primary: <?= $textColor ?>;
            --text-secondary: #5c626a;
            --text-tertiary: #9aa0a8;
            --border-color: #e6e8ea;
            --border-strong: #d7dade;
            --card-shadow: 0 1px 2px rgba(16, 24, 40, 0.04), 0 16px 40px -24px rgba(16, 24, 40, 0.12);

            /* Accent dinamis dari primary_color */
            --brand-base: <?= $primaryColor ?>;
            --brand-rgb: <?= $primaryRgb ?>;
            --brand-color: <?= $primaryColor ?>;
            --brand-strong: <?= $primaryColor ?>;
            --brand-strong: color-mix(in srgb, var(--brand-base) 84%, #000000);
            --brand-soft: rgba(<?= $primaryRgb ?>, 0.10);
            --brand-softer: rgba(<?= $primaryRgb ?>, 0.06);
            --brand-ring: rgba(<?= $primaryRgb ?>, 0.35);
            --brand-on: <?= $brandOnColor ?>;

            --danger: #d64550;
            --danger-soft: rgba(214, 69, 80, 0.10);
            --warn: #b07d1f;
            --warn-soft: rgba(176, 125, 31, 0.12);
            --info: #1479a8;
            --info-soft: rgba(20, 121, 168, 0.10);
            --ok: #0e8a6b;
            --ok-soft: rgba(14, 138, 107, 0.10);

            /* Ink rail — light */
            --rail: #ffffff;
            --rail-line: rgba(16, 24, 40, 0.08);
            --rail-text: #5c626a;
            --rail-heading: <?= $textColor ?>;
            --rail-label: rgba(19, 21, 23, 0.42);
            --rail-hover: rgba(<?= $primaryRgb ?>, 0.06);
            --rail-active: rgba(<?= $primaryRgb ?>, 0.10);
            --rail-active-text: var(--brand-strong);
            --rail-accent: var(--brand-color);

            --font-sans: '<?= esc($fontFamily) ?>', system-ui, -apple-system, sans-serif;
            --mono: ui-monospace, "SF Mono", "JetBrains Mono", "Cascadia Mono", Menlo, Consolas, monospace;
            --ease: cubic-bezier(0.16, 1, 0.3, 1);
            --custom-radius: <?= (int) $borderRadius ?>px;
            --radius-sm: calc(var(--custom-radius) * 0.75);
            --radius-md: var(--custom-radius);
            --radius-lg: calc(var(--custom-radius) * 1.35);
        }

        [data-theme="dark"] {
            --bg-body: #0a0b0d;
            --bg-surface: #121417;
            --bg-raised: #16191d;
            --bg-soft: #1b1e23;
            --text-primary: #eceef0;
            --text-secondary: #9ba2ab;
            --text-tertiary: #6a7078;
            --border-color: rgba(255, 255, 255, 0.07);
            --border-strong: rgba(255, 255, 255, 0.12);
            --card-shadow: 0 1px 2px rgba(0, 0, 0, 0.4), 0 20px 48px -28px rgba(0, 0, 0, 0.6);

            /* Ink rail — dark */
            --rail: #0b0d0f;
            --rail-line: rgba(255, 255, 255, 0.07);
            --rail-text: #7d838c;
            --rail-heading: #f2f4f6;
            --rail-label: rgba(255, 255, 255, 0.32);
            --rail-hover: rgba(255, 255, 255, 0.055);
            --rail-active: rgba(<?= $primaryRgb ?>, 0.18);
            --rail-active-text: <?= $primaryColor ?>;
            --rail-active-text: color-mix(in srgb, var(--brand-base) 68%, #ffffff);
            --rail-accent: <?= $primaryColor ?>;
            --rail-accent: color-mix(in srgb, var(--brand-base) 78%, #ffffff);

            --brand-color: <?= $primaryColor ?>;
            --brand-color: color-mix(in srgb, var(--brand-base) 78%, #ffffff);
            --brand-strong: <?= $primaryColor ?>;
            --brand-strong: color-mix(in srgb, var(--brand-base) 68%, #ffffff);
            --brand-soft: rgba(<?= $primaryRgb ?>, 0.18);
            --brand-softer: rgba(<?= $primaryRgb ?>, 0.10);
            --brand-ring: rgba(<?= $primaryRgb ?>, 0.42);

            --danger: #ef6b74;
            --danger-soft: rgba(239, 107, 116, 0.13);
            --warn: #d9a441;
            --warn-soft: rgba(217, 164, 65, 0.13);
            --info: #4aa6d4;
            --info-soft: rgba(74, 166, 212, 0.13);
            --ok: #34c79b;
            --ok-soft: rgba(52, 199, 155, 0.13);
        }

        /* ════════════════════════════════════════════════════════════
           BASE
           ════════════════════════════════════════════════════════════ */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        html { -webkit-font-smoothing: antialiased; }
        :focus-visible {
            outline: 2px solid var(--brand-color);
            outline-offset: 2px;
            box-shadow: 0 0 0 4px var(--brand-ring);
            border-radius: 6px;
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
        .skip-link:focus { left: 0; }
        html {
            overflow-x: clip;
        }
        body {
            font-family: var(--font-sans);
            background: var(--bg-body);
            color: var(--text-primary);
            overflow-x: clip;
            max-width: 100%;
            transition: background 0.35s var(--ease), color 0.35s var(--ease);
            font-size: 0.95rem;
        }
        ::selection { background: var(--brand-soft); color: var(--brand-strong); }
        ::-webkit-scrollbar { width: 9px; height: 9px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: var(--border-strong); border-radius: 8px; border: 2px solid transparent; background-clip: content-box; }
        ::-webkit-scrollbar-thumb:hover { background: var(--text-tertiary); border: 2px solid transparent; background-clip: content-box; }

        .mono, .num { font-family: var(--mono); font-variant-numeric: tabular-nums; }

        /* Entrance fade-in & decorative breathe dimatikan secara global (snappy UX; lihat cbt-theme.css) */
        .rise { animation: none; opacity: 1; transform: none; }
        .breathe { animation: none; }

        @keyframes shimmer {
            0%   { background-position: -480px 0; }
            100% { background-position: 480px 0; }
        }

        /* ════════════════════════════════════════════════════════════
           SIDEBAR — clean structured rail
           ════════════════════════════════════════════════════════════ */
        .sidebar {
            position: fixed;
            top: 0; left: 0;
            width: var(--sidebar-width);
            height: 100vh;
            height: 100dvh;
            background: var(--rail);
            border-right: 1px solid var(--rail-line);
            z-index: 1040;
            display: flex;
            flex-direction: column;
            transition: width 0.3s var(--ease), transform 0.3s var(--ease);
        }
        .sidebar-brand {
            height: var(--topbar-height);
            padding: 0 16px;
            display: flex;
            align-items: center;
            gap: 12px;
            overflow: hidden;
            white-space: nowrap;
            border-bottom: 1px solid var(--rail-line);
            flex-shrink: 0;
        }
        .sidebar-brand .icon-box {
            width: 36px; height: 36px;
            background: var(--brand-color);
            border-radius: 10px;
            display: inline-flex; align-items: center; justify-content: center;
            color: var(--brand-on);
            font-size: 1.05rem;
            flex-shrink: 0;
            box-shadow: inset 0 1px 0 rgba(255,255,255,0.22);
        }
        .sidebar-brand .brand-logo {
            width: 36px; height: 36px;
            object-fit: contain;
            border-radius: 10px;
            flex-shrink: 0;
        }
        .sidebar-brand h4.brand-name {
            margin: 0;
            font-weight: 650;
            font-size: 1rem;
            line-height: 1.2;
            letter-spacing: -0.015em;
            color: var(--rail-heading);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .sidebar-nav {
            flex: 1;
            overflow-y: auto;
            overflow-x: hidden;
            padding: 12px 12px 20px;
            scrollbar-width: thin;
            scrollbar-color: var(--rail-line) transparent;
        }
        .sidebar-nav::-webkit-scrollbar { width: 4px; }
        .sidebar-nav::-webkit-scrollbar-thumb { background: var(--rail-line); border-radius: 9999px; }

        .nav-group {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .nav-group + .nav-group {
            margin-top: 12px;
            padding-top: 12px;
            border-top: 1px solid var(--rail-line);
        }
        .nav-label {
            padding: 2px 10px 6px;
            font-family: var(--font-sans);
            font-size: 0.6875rem;
            font-weight: 600;
            line-height: 1.2;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: var(--rail-label);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            user-select: none;
        }
        .nav-item {
            position: relative;
            display: flex;
            align-items: center;
            gap: 10px;
            min-height: 38px;
            padding: 7px 10px;
            color: var(--rail-text);
            text-decoration: none;
            font-size: 0.875rem;
            font-weight: 500;
            line-height: 1.25;
            border-radius: 8px;
            white-space: nowrap;
            overflow: hidden;
            transition: background-color 0.16s var(--ease), color 0.16s var(--ease);
        }
        .nav-item::before {
            content: "";
            position: absolute;
            left: 0; top: 50%;
            transform: translateY(-50%) scaleY(0);
            width: 3px; height: 18px;
            border-radius: 0 3px 3px 0;
            background: var(--rail-accent);
            transition: transform 0.2s var(--ease);
        }
        .nav-item:hover {
            background: var(--rail-hover);
            color: var(--rail-heading);
        }
        .nav-item:focus-visible {
            outline: 2px solid var(--rail-accent);
            outline-offset: -2px;
            border-radius: 8px;
        }
        .nav-item.active {
            background: var(--rail-active);
            color: var(--rail-active-text);
            font-weight: 600;
        }
        .nav-item.active::before { transform: translateY(-50%) scaleY(1); }
        .nav-item i {
            width: 20px;
            height: 20px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            flex-shrink: 0;
            opacity: 0.82;
            transition: opacity 0.16s var(--ease), color 0.16s var(--ease);
        }
        .nav-item:hover i,
        .nav-item.active i {
            opacity: 1;
        }
        .nav-item .nav-text {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        /* Sub-items (nested tree line) */
        .nav-sub-group {
            display: flex;
            flex-direction: column;
            gap: 2px;
            margin: 2px 0 2px 19px;
            padding-left: 10px;
            border-left: 1px solid var(--rail-line);
        }
        .nav-sub-item {
            min-height: 34px;
            padding: 6px 10px;
            font-size: 0.8125rem;
        }
        .nav-sub-item i {
            width: 18px;
            height: 18px;
            font-size: 0.9rem;
        }

        /* Collapsed (desktop) */
        html.sidebar-collapsed body .sidebar,
        body.sidebar-collapsed .sidebar { width: var(--sidebar-collapsed-width); }
        html.sidebar-collapsed body .topbar,
        body.sidebar-collapsed .topbar { left: var(--sidebar-collapsed-width); }
        html.sidebar-collapsed body .main-content,
        body.sidebar-collapsed .main-content { margin-left: var(--sidebar-collapsed-width); }
        html.sidebar-collapsed body .sidebar-brand,
        body.sidebar-collapsed .sidebar-brand { padding: 0; justify-content: center; }
        html.sidebar-collapsed body .sidebar-brand .brand-name,
        body.sidebar-collapsed .brand-name,
        html.sidebar-collapsed body .nav-label,
        body.sidebar-collapsed .nav-label,
        html.sidebar-collapsed body .nav-item .nav-text,
        body.sidebar-collapsed .nav-item .nav-text { display: none; }
        html.sidebar-collapsed body .sidebar-nav,
        body.sidebar-collapsed .sidebar-nav { padding: 12px 10px 20px; }
        html.sidebar-collapsed body .nav-group + .nav-group,
        body.sidebar-collapsed .nav-group + .nav-group { margin-top: 10px; padding-top: 10px; }
        html.sidebar-collapsed body .nav-item,
        body.sidebar-collapsed .nav-item { justify-content: center; padding: 8px 0; gap: 0; }
        html.sidebar-collapsed body .nav-sub-group,
        body.sidebar-collapsed .nav-sub-group { margin: 2px 0 0; padding-left: 0; border-left: none; }
        html.sidebar-collapsed body .nav-sub-item,
        body.sidebar-collapsed .nav-sub-item { min-height: 36px; padding: 7px 0; }

        /* ════════════════════════════════════════════════════════════
           TOPBAR — glass strip
           ════════════════════════════════════════════════════════════ */
        .topbar {
            position: fixed;
            top: 0; left: var(--sidebar-width); right: 0;
            height: var(--topbar-height);
            background: var(--bg-body);
            border-bottom: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            padding: 0 1.9rem;
            z-index: 1030;
            transition: left 0.35s var(--ease), background 0.3s ease;
        }
        .btn-toggle-sidebar {
            display: flex; align-items: center; justify-content: center;
            background: transparent;
            border: 1px solid var(--border-color);
            width: 40px; height: 40px;
            border-radius: 12px;
            font-size: 1.15rem;
            color: var(--text-secondary);
            cursor: pointer;
            transition: color 0.2s var(--ease), border-color 0.2s var(--ease), background-color 0.2s var(--ease), transform 0.2s var(--ease);
        }
        .btn-toggle-sidebar:hover { color: var(--brand-color); border-color: var(--brand-ring); background: var(--brand-softer); }
        .btn-toggle-sidebar:focus-visible {
            outline: 2px solid var(--brand-color);
            outline-offset: 2px;
            box-shadow: 0 0 0 4px var(--brand-ring);
            border-radius: 12px;
        }
        .btn-toggle-sidebar:active { transform: scale(0.96); }
        .topbar-icon-btn {
            position: relative;
            width: 40px; height: 40px;
            border-radius: 12px;
            background: transparent;
            border: 1px solid transparent;
            color: var(--text-secondary);
            display: flex; align-items: center; justify-content: center;
            cursor: pointer;
            transition: color 0.2s var(--ease), background-color 0.2s var(--ease), border-color 0.2s var(--ease);
            text-decoration: none;
            font-size: 1.05rem;
        }
        .topbar-icon-btn:hover { color: var(--brand-color); background: var(--brand-softer); border-color: var(--brand-ring); }
        .topbar-icon-btn:focus-visible {
            outline: 2px solid var(--brand-color);
            outline-offset: 2px;
            box-shadow: 0 0 0 4px var(--brand-ring);
            border-radius: 12px;
        }

        .topbar-icon-btn:active { transform: scale(0.94); }
        .topbar-icon-btn .live-dot {
            position: absolute; top: 8px; right: 9px;
            width: 7px; height: 7px; border-radius: 50%;
            background: var(--danger);
            box-shadow: 0 0 0 3px var(--bg-body);
        }
        .user-profile-btn {
            display: flex; align-items: center; gap: 0.65rem;
            background: none; border: none; padding: 2px 4px; cursor: pointer;
            border-radius: 14px;
        }
        .user-profile-btn:focus-visible {
            outline: 2px solid var(--brand-color);
            outline-offset: 2px;
            box-shadow: 0 0 0 4px var(--brand-ring);
            border-radius: 14px;
        }
        .user-avatar {
            width: 40px; height: 40px;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--brand-color), #4ad4ab);
            color: #06251c;
            display: flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: 0.95rem;
            box-shadow: inset 0 1px 0 rgba(255,255,255,0.3);
        }
        .greeting-text h5 { letter-spacing: -0.02em; line-height: 1.25; }
        .greeting-text .date-mono {
            font-family: var(--mono);
            font-variant-numeric: tabular-nums;
            font-size: 0.72rem;
            letter-spacing: 0.06em;
            color: var(--text-tertiary);
            text-transform: uppercase;
        }

        /* ════════════════════════════════════════════════════════════
           MAIN CONTENT
           ════════════════════════════════════════════════════════════ */
        .main-content {
            margin-left: var(--sidebar-width);
            margin-top: var(--topbar-height);
            padding: 2.2rem 2.4rem 3rem;
            min-height: calc(100vh - var(--topbar-height));
            min-height: calc(100dvh - var(--topbar-height));
            transition: margin-left 0.35s var(--ease);
        }
        .main-content > * { max-width: 1500px; }
        footer.main-footer {
            border-top: 1px solid var(--border-color);
            margin-top: 3.5rem;
            padding-top: 1.4rem;
            color: var(--text-tertiary);
            font-size: 0.8rem;
            font-variant-numeric: tabular-nums;
        }

        /* ── Page head ─────────────────────────────────────── */
        .page-head {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 1.5rem;
            margin-bottom: 1.8rem;
            flex-wrap: wrap;
        }
        .page-head .eyebrow {
            font-family: var(--mono);
            font-size: 0.66rem;
            letter-spacing: 0.2em;
            text-transform: uppercase;
            color: var(--brand-color);
            font-weight: 600;
            margin-bottom: 0.45rem;
            display: flex; align-items: center; gap: 0.5rem;
        }
        .page-head .eyebrow::after {
            content: "";
            width: 26px; height: 1px;
            background: var(--brand-color);
            opacity: 0.4;
        }
        .page-head h1 {
            font-size: 1.72rem;
            font-weight: 700;
            letter-spacing: -0.03em;
            line-height: 1.15;
            margin: 0;
        }
        .page-head .sub { color: var(--text-secondary); font-size: 0.92rem; line-height: 1.5; margin-top: 0.5rem; max-width: 60ch; }
        .page-head .actions { display: flex; gap: 0.6rem; align-items: center; flex-wrap: wrap; }

        /* ════════════════════════════════════════════════════════════
           SURFACES & COMPONENTS
           ════════════════════════════════════════════════════════════ */
        .card {
            background: var(--bg-surface);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            box-shadow: var(--card-shadow);
            transition: background 0.3s, border-color 0.25s var(--ease), box-shadow 0.25s var(--ease);
        }
        [data-theme="dark"] .card {
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.04), var(--card-shadow);
        }
        .card:hover { border-color: var(--border-strong); }
        .card > .card-header { background: transparent; border-bottom: 1px solid var(--border-color); }
        .card > .card-footer { background: transparent; border-top: 1px solid var(--border-color); }

        /* Stat grid — logic-grouped with hairlines, not boxes */
        .statgrid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            background: var(--bg-surface);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            overflow: clip;
        }
        [data-theme="dark"] .statgrid {
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.04), var(--card-shadow);
        }
        .statgrid .stat {
            padding: 1.5rem 1.7rem;
            position: relative;
        }
        .statgrid .stat + .stat { border-left: 1px solid var(--border-color); }
        .stat .stat-label {
            font-family: var(--mono);
            font-size: 0.66rem;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: var(--text-tertiary);
            display: flex; align-items: center; gap: 0.45rem;
        }
        .stat .stat-label i { font-size: 0.8rem; color: var(--brand-color); }
        .stat .stat-value {
            font-family: var(--mono);
            font-variant-numeric: tabular-nums;
            font-size: 2rem;
            font-weight: 600;
            letter-spacing: -0.03em;
            line-height: 1.15;
            margin-top: 0.4rem;
            color: var(--text-primary);
        }
        .stat .stat-delta {
            font-family: var(--mono);
            font-size: 0.7rem;
            margin-top: 0.5rem;
            display: inline-flex; align-items: center; gap: 0.35rem;
            padding: 0.18rem 0.55rem;
            border-radius: 999px;
            background: var(--brand-softer);
            color: var(--brand-color);
        }

        /* Section label */
        .sect {
            font-family: var(--mono);
            font-size: 0.64rem;
            letter-spacing: 0.2em;
            text-transform: uppercase;
            color: var(--text-tertiary);
            margin: 2rem 0 0.85rem;
            display: flex; align-items: center; gap: 0.6rem;
        }
        .sect::after { content: ""; flex: 1; height: 1px; background: var(--border-color); }

        /* Buttons */
        .btn { border-radius: var(--radius-sm); font-weight: 600; transition: color 0.2s var(--ease), background-color 0.2s var(--ease), border-color 0.2s var(--ease), box-shadow 0.2s var(--ease), transform 0.2s var(--ease); }
        .btn:active { transform: scale(0.97); }
        .btn-accent, .btn-primary {
            --bs-btn-bg: var(--brand-color);
            --bs-btn-border-color: var(--brand-color);
            --bs-btn-hover-bg: var(--brand-strong);
            --bs-btn-hover-border-color: var(--brand-strong);
            --bs-btn-active-bg: var(--brand-strong);
            --bs-btn-active-border-color: var(--brand-strong);
            background: var(--brand-color);
            border-color: var(--brand-color);
            color: var(--brand-on, #fff);
        }
        .btn-accent:hover, .btn-primary:hover { background: var(--brand-strong); border-color: var(--brand-strong); color: var(--brand-on, #fff); }
        .btn-ghost {
            background: var(--bg-soft);
            border: 1px solid var(--border-color);
            color: var(--text-primary);
        }
        .btn-ghost:hover { background: var(--border-color); color: var(--text-primary); }
        .btn-danger-soft { background: var(--danger-soft); border-color: transparent; color: var(--danger); }
        .btn-danger-soft:hover { background: var(--danger); border-color: var(--danger); color: #fff; }
        .btn-outline-danger { color: var(--danger); border-color: var(--danger); }
        .btn-outline-danger:hover { background: var(--danger); border-color: var(--danger); }
        .btn-outline-primary { color: var(--brand-color); border-color: var(--brand-strong); }
        .btn-outline-primary:hover { background: var(--brand-color); border-color: var(--brand-color); color: #fff; }
        .btn-outline-success { color: var(--ok); border-color: var(--ok); }
        .btn-outline-success:hover { background: var(--ok); border-color: var(--ok); }
        .btn-outline-warning { color: var(--warn); border-color: var(--warn); }
        .btn-outline-warning:hover { background: var(--warn); border-color: var(--warn); }
        .btn-outline-info { color: var(--info); border-color: var(--info); }
        .btn-outline-info:hover { background: var(--info); border-color: var(--info); }
        .btn-light, .btn-outline-secondary {
            background: var(--bg-soft);
            border-color: var(--border-color);
            color: var(--text-primary);
        }
        .btn-light:hover, .btn-outline-secondary:hover { background: var(--border-strong); border-color: var(--border-strong); color: var(--text-primary); }
        .btn-danger { background: var(--danger); border-color: var(--danger); }
        .btn-danger:hover { background: #c13a45; border-color: #c13a45; }
        .btn-success { background: var(--ok); border-color: var(--ok); }
        .btn-success:hover { background: var(--brand-strong); border-color: var(--brand-strong); }
        .btn-warning { background: var(--warn); border-color: var(--warn); color: #fff; }
        .btn-warning:hover { background: #967017; border-color: #967017; color: #fff; }
        .btn-info { background: var(--info); border-color: var(--info); color: #fff; }
        .btn-info:hover { background: #0f6792; border-color: #0f6792; color: #fff; }

        /* Chips / badges */
        .badge { font-weight: 600; font-size: 0.72rem; padding: 0.34em 0.7em; border-radius: 999px; letter-spacing: 0.01em; font-variant-numeric: tabular-nums; }
        .chip {
            display: inline-flex; align-items: center; gap: 0.4rem;
            font-size: 0.74rem; font-weight: 600;
            padding: 0.3rem 0.75rem;
            border-radius: 999px;
            border: 1px solid var(--border-color);
            background: var(--bg-soft);
            color: var(--text-secondary);
            font-variant-numeric: tabular-nums;
        }
        .chip.ok   { background: var(--ok-soft);   border-color: transparent; color: var(--ok); }
        .chip.danger { background: var(--danger-soft); border-color: transparent; color: var(--danger); }
        .chip.warn { background: var(--warn-soft); border-color: transparent; color: var(--warn); }
        .chip.info { background: var(--info-soft); border-color: transparent; color: var(--info); }
        .chip.ghost { background: transparent; border-color: var(--border-color); color: var(--text-secondary); }
        .chip .dot { width: 6px; height: 6px; border-radius: 50%; background: currentColor; flex-shrink: 0; }

        /* Tables — hairline discipline */
        .table { color: var(--text-primary); --bs-table-hover-bg: var(--brand-softer); }
        .table thead th {
            font-family: var(--mono);
            font-size: 0.66rem;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: var(--text-tertiary);
            font-weight: 600;
            border-bottom: 1px solid var(--border-color);
            padding: 0.75rem 1rem;
            white-space: nowrap;
        }
        .table td {
            border-bottom: 1px solid var(--border-color);
            padding: 0.625rem 1rem;
            vertical-align: middle;
            font-variant-numeric: tabular-nums;
        }
        .table tbody tr:last-child td { border-bottom: none; }
        .table > :not(caption) > * > * { background-color: transparent !important; border-bottom-color: var(--border-color); color: var(--text-primary); }
        .table-hover > tbody > tr:hover > * { background-color: var(--brand-softer) !important; }
        .table-light th { background: var(--bg-soft) !important; color: var(--text-tertiary) !important; }
        [data-theme="dark"] .table-striped > tbody > tr:nth-of-type(odd) > * { background-color: rgba(255,255,255,0.02) !important; }
        .table-responsive { border-radius: var(--radius-md); }
        .row-meta { font-family: var(--mono); font-variant-numeric: tabular-nums; font-size: 0.76rem; color: var(--text-tertiary); }

        /* Forms */
        .form-control, .form-select {
            background-color: var(--bg-raised);
            border-color: var(--border-color);
            color: var(--text-primary);
            border-radius: 10px;
            padding: 0.55rem 0.85rem;
            font-size: 0.9rem;
            transition: border-color 0.2s var(--ease), box-shadow 0.2s var(--ease);
        }
        .form-control:focus, .form-select:focus {
            background-color: var(--bg-raised);
            color: var(--text-primary);
            border-color: var(--brand-color);
            box-shadow: 0 0 0 3px var(--brand-ring);
        }
        .form-control::placeholder { color: var(--text-tertiary); }
        [data-theme="dark"] .form-control::placeholder { color: var(--text-tertiary); }
        .form-label { font-size: 0.83rem; font-weight: 600; color: var(--text-primary); }
        .form-text { color: var(--text-tertiary); font-size: 0.78rem; }
        .input-group-text {
            background: var(--bg-soft);
            border-color: var(--border-color);
            color: var(--text-tertiary);
            border-radius: 10px !important;
        }
        .form-check-input:checked { background-color: var(--brand-color); border-color: var(--brand-color); }
        .form-check-input:focus { box-shadow: 0 0 0 0.25rem var(--brand-ring); }
        [data-theme="dark"] .form-check-input:not(:checked):not([role="switch"]) {
            background-color: var(--bg-body);
            border-color: var(--border-strong);
        }
        .form-switch .form-check-input {
            width: 2.8rem; height: 1.55rem; cursor: pointer;
            background-color: var(--border-strong);
            border-color: var(--border-strong);
        }
        .form-switch .form-check-input:checked { background-color: var(--brand-color); }
        .form-range::-webkit-slider-thumb { background: var(--brand-color); }
        .form-range::-moz-range-thumb { background: var(--brand-color); }
        .form-control-color { background: transparent; }

        /* Modals / dropdowns / offcanvas */
        .modal-content {
            background-color: var(--bg-surface);
            color: var(--text-primary);
            border: 1px solid var(--border-color);
            border-radius: 22px;
            box-shadow: 0 40px 80px -30px rgba(0,0,0,0.35);
        }
        [data-theme="dark"] .modal-content {
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.05), 0 40px 80px -30px rgba(0,0,0,0.65);
        }
        .modal-header, .modal-footer { border-color: var(--border-color); }
        .modal-backdrop.show { opacity: 0.55; }
        .dropdown-menu {
            background-color: var(--bg-surface);
            border: 1px solid var(--border-color);
            border-radius: 14px;
            box-shadow: 0 1px 2px rgba(16, 24, 40, 0.06), 0 20px 44px -16px rgba(16, 24, 40, 0.18);
            padding: 4px;
            color: var(--text-primary);
        }
        [data-theme="dark"] .dropdown-menu {
            background-color: var(--bg-raised);
            box-shadow: 0 0 0 1px var(--border-strong), 0 20px 44px -16px rgba(0, 0, 0, 0.55), inset 0 1px 0 rgba(255, 255, 255, 0.04);
        }
        .dropdown-item { color: var(--text-primary); border-radius: 10px; font-size: 0.88rem; }
        .dropdown-item:hover, .dropdown-item:focus { background-color: var(--bg-soft); color: var(--brand-color); }
        .dropdown-item.active, .dropdown-item:active { background-color: var(--brand-soft); color: var(--brand-color); font-weight: 600; }
        .dropdown-divider { border-color: var(--border-color); }
        .offcanvas { background-color: var(--bg-surface); color: var(--text-primary); border-color: var(--border-color); }
        .offcanvas-bottom { border-radius: 24px 24px 0 0; }
        .btn-close { filter: none; }
        [data-theme="dark"] .btn-close { filter: invert(1) grayscale(1) brightness(1.6); }

        /* Alerts */
        .alert { border: 1px solid var(--border-color); border-radius: 16px; }
        .alert-success { background: var(--ok-soft); color: var(--ok); border-color: transparent; }
        .alert-danger { background: var(--danger-soft); color: var(--danger); border-color: transparent; }
        .alert-warning { background: var(--warn-soft); color: var(--warn); border-color: transparent; }
        .alert-info { background: var(--info-soft); color: var(--info); border-color: transparent; }

        /* List group */
        .list-group-item { background-color: transparent; color: var(--text-primary); border-color: var(--border-color); }

        /* Avatar tiles */
        .avatar-tile {
            width: 38px; height: 38px;
            border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: 0.85rem;
            color: #06251c;
            background: linear-gradient(135deg, #34c79b, #0e8a6b);
            flex-shrink: 0;
            box-shadow: inset 0 1px 0 rgba(255,255,255,0.28);
        }
        .avatar-tile.ink { background: linear-gradient(135deg, #3d4450, #171a20); color: #dfe3e8; box-shadow: inset 0 1px 0 rgba(255,255,255,0.12); }
        .avatar-tile.moss { background: linear-gradient(135deg, #6fb97f, #2d7a4f); color: #08130c; }

        /* Status dot */
        .status-dot {
            display: inline-block;
            width: 7px; height: 7px;
            border-radius: 50%;
            margin-right: 6px;
            background: var(--text-tertiary);
            vertical-align: middle;
        }
        .status-dot.online { background: var(--ok); box-shadow: 0 0 8px rgba(52, 199, 155, 0.6); }
        .status-dot.offline { background: var(--danger); box-shadow: 0 0 8px rgba(214, 69, 80, 0.5); }
        .status-dot.loading { background: var(--text-tertiary); animation: pulse 1s infinite; }
        @keyframes pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.3; } }

        /* Empty state */
        .empty {
            display: flex; flex-direction: column; align-items: center; justify-content: center;
            text-align: center;
            padding: 3.5rem 1.5rem;
        }
        .empty .empty-icon {
            width: 64px; height: 64px;
            border-radius: 20px;
            background: var(--bg-soft);
            border: 1px solid var(--border-color);
            display: flex; align-items: center; justify-content: center;
            color: var(--text-tertiary);
            font-size: 1.5rem;
            margin-bottom: 1.1rem;
        }
        .empty h6 { font-weight: 650; letter-spacing: -0.01em; }
        .empty p { color: var(--text-secondary); font-size: 0.87rem; line-height: 1.5; max-width: 40ch; margin-bottom: 0; }

        /* Pagination */
        .pagination { --bs-pagination-color: var(--text-secondary); --bs-pagination-bg: transparent; --bs-pagination-border-color: var(--border-color); --bs-pagination-hover-color: var(--brand-color); --bs-pagination-hover-bg: var(--brand-softer); --bs-pagination-hover-border-color: var(--brand-ring); --bs-pagination-focus-color: var(--brand-color); --bs-pagination-active-bg: var(--brand-color); --bs-pagination-active-border-color: var(--brand-color); }
        .page-link { border-radius: 8px !important; margin: 0 2px; font-family: var(--mono); font-variant-numeric: tabular-nums; font-size: 0.78rem; }

        /* Progress */
        .progress { background-color: var(--bg-soft); border-radius: 999px; }
        .progress-bar { background: var(--brand-color); }

        /* SweetAlert2 skin dikelola terpusat di assets/css/cbt-theme.css */
        .swal2-popup { font-family: var(--font-sans) !important; }

        /* Overlay mobile */
        .sidebar-overlay { display: none; position: fixed; inset: 0; background: rgba(8, 9, 11, 0.68); z-index: 1035; }

        /* Text utility sync */
        body, h1, h2, h3, h4, h5, h6, p, label, .h1, .h2, .h3, .h4, .h5, .h6 { color: var(--text-primary); }
        .text-body { color: var(--text-primary) !important; }
        .text-dark { color: var(--text-primary) !important; }
        .text-muted { color: var(--text-secondary) !important; }
        .text-secondary { color: var(--text-secondary) !important; }
        .text-primary { color: var(--brand-color) !important; }
        .text-success { color: var(--ok) !important; }
        .text-danger { color: var(--danger) !important; }
        .text-warning { color: var(--warn) !important; }
        .text-info { color: var(--info) !important; }
        .bg-white { background: var(--bg-surface) !important; }
        .bg-light { background: var(--bg-soft) !important; }
        .bg-primary { background: var(--brand-color) !important; border-color: var(--brand-color) !important; }
        .bg-success { background: var(--ok) !important; border-color: var(--ok) !important; }
        .bg-danger { background: var(--danger) !important; border-color: var(--danger) !important; }
        .bg-warning { background: var(--warn) !important; border-color: var(--warn) !important; }
        .bg-info { background: var(--info) !important; border-color: var(--info) !important; }
        .bg-success-subtle, .bg-primary-subtle, .bg-danger-subtle, .bg-warning-subtle, .bg-info-subtle { background: transparent !important; }
        .bg-opacity-10.bg-primary { background: var(--brand-soft) !important; }
        .bg-opacity-10.bg-danger { background: var(--danger-soft) !important; }
        .bg-opacity-10.bg-success { background: var(--ok-soft) !important; }
        .bg-opacity-10.bg-warning { background: var(--warn-soft) !important; }
        .bg-opacity-10.bg-info { background: var(--info-soft) !important; }
        .bg-opacity-10.bg-secondary { background: var(--bg-soft) !important; }
        .border, .border-bottom, .border-top, .border-start, .border-end { border-color: var(--border-color) !important; }
        .rounded-3 { border-radius: var(--radius-sm) !important; }
        .rounded-4 { border-radius: var(--radius-md) !important; }
        .shadow-sm { box-shadow: 0 1px 2px rgba(16,24,40,0.05) !important; }

        /* ════════════════════════════════════════════════════════════
           RESPONSIVE
           ════════════════════════════════════════════════════════════ */
        @media (max-width: 991.98px) {
            html.sidebar-collapsed body .sidebar, body.sidebar-collapsed .sidebar { width: var(--sidebar-width); }
            html.sidebar-collapsed body .sidebar-brand, body.sidebar-collapsed .sidebar-brand { justify-content: flex-start; padding: 0 16px; }
            html.sidebar-collapsed body .sidebar-brand .brand-name, body.sidebar-collapsed .brand-name,
            html.sidebar-collapsed body .nav-label, body.sidebar-collapsed .nav-label,
            html.sidebar-collapsed body .nav-item .nav-text, body.sidebar-collapsed .nav-item .nav-text { display: block; }
            html.sidebar-collapsed body .sidebar-nav, body.sidebar-collapsed .sidebar-nav { padding: 12px 12px 20px; }
            html.sidebar-collapsed body .nav-item, body.sidebar-collapsed .nav-item { justify-content: flex-start; padding: 7px 10px; gap: 10px; }
            html.sidebar-collapsed body .nav-sub-group, body.sidebar-collapsed .nav-sub-group { margin: 2px 0 2px 19px; padding-left: 10px; border-left: 1px solid var(--rail-line); }
            html.sidebar-collapsed body .nav-sub-item, body.sidebar-collapsed .nav-sub-item { min-height: 34px; padding: 6px 10px; }

            .sidebar { transform: translateX(-100%); width: var(--sidebar-width) !important; box-shadow: 24px 0 60px rgba(0,0,0,0.35); }
            .sidebar.show { transform: translateX(0); }
            .sidebar-overlay.show { display: block; }
            .topbar { left: 0 !important; right: 0 !important; max-width: 100vw; padding: 0 1rem; }
            .main-content { margin-left: 0 !important; max-width: 100%; min-width: 0; padding: 1.5rem 1rem 2.5rem; }
            .greeting-text { display: none !important; }
            .statgrid { grid-template-columns: 1fr; }
            .statgrid .stat + .stat { border-left: none; border-top: 1px solid var(--border-color); }
        }

        /* Aksesibilitas & perangkat entry-level: hentikan animasi dekoratif
           bila pengguna meminta gerak minimal. */
        @media (prefers-reduced-motion: reduce) {
            .rise, .breathe, .status-dot.loading { animation: none; }
        }
    </style>
    <script src="<?= base_url('vendor/sweetalert2/sweetalert2.min.js?v=1.1') ?>"></script>
    <script>
        const savedTheme = localStorage.getItem('theme') || 'light';
        document.documentElement.setAttribute('data-theme', savedTheme);
        if (localStorage.getItem('sidebarCollapsed') === 'true' && window.innerWidth >= 992) {
            document.documentElement.classList.add('sidebar-collapsed');
        }
    </script>
    <?php include __DIR__ . '/_frontend_config.php'; ?>
    <?= $this->renderSection('styles') ?>
</head>
<body>
    <a class="skip-link" href="#main-content">Lewati ke konten</a>

    <!-- Sidebar Overlay (mobile) -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- Sidebar — Ink Rail -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <?php if (!empty($appLogo)): ?>
                <img src="<?= base_url(esc($appLogo)) ?>" alt="Logo" class="brand-logo">
            <?php else: ?>
                <div class="icon-box"><i class="bi bi-hexagon-fill"></i></div>
            <?php endif; ?>
            <h4 class="brand-name"><?= esc($appName) ?></h4>
        </div>

        <nav class="sidebar-nav" aria-label="Navigasi Admin">
            <?php
            $currentUrl = current_url();
            $userRole = session()->get('role');
            $isAdmin = $userRole === 'admin';
            $isAdminOrGuru = in_array($userRole, ['admin', 'guru'], true);

            $renderNavLink = static function (string $url, string $icon, string $label, bool $isActive, string $extraClass = '', ?string $title = null): string {
                $cls  = trim('nav-item ' . $extraClass . ($isActive ? ' active' : ''));
                $curr = $isActive ? ' aria-current="page"' : '';
                $ttl  = esc($title ?? $label, 'attr');
                return '<a href="' . base_url($url) . '" class="' . $cls . '" title="' . $ttl . '"' . $curr . '>'
                    . '<i class="bi ' . esc($icon, 'attr') . '" aria-hidden="true"></i>'
                    . '<span class="nav-text">' . esc($label) . '</span>'
                    . '</a>';
            };
            ?>

            <div class="nav-group">
                <div class="nav-label">Utama</div>
                <?php
                $mainNav = [
                    ['url' => '/admin/dashboard', 'icon' => 'bi-grid-1x2', 'label' => lang('App.menu_dashboard')],
                    ['url' => '/admin/tests',     'icon' => 'bi-file-earmark-text', 'label' => lang('App.menu_exams')],
                    ['url' => '/proctor',         'icon' => 'bi-broadcast', 'label' => lang('App.menu_proctoring')],
                ];
                if ($isAdminOrGuru) {
                    $mainNav[] = ['url' => '/student/dashboard', 'icon' => 'bi-mortarboard', 'label' => lang('App.menu_student_view')];
                }
                foreach ($mainNav as $item) {
                    echo $renderNavLink($item['url'], $item['icon'], $item['label'], str_contains($currentUrl, $item['url']));
                }
                ?>
            </div>

            <?php if ($isAdminOrGuru && \App\Libraries\LearningModule::isEnabled()): ?>
            <div class="nav-group">
                <div class="nav-label">Pembelajaran</div>
                <?php
                $learningNav = [
                    ['url' => '/admin/announcements', 'icon' => 'bi-megaphone',       'label' => 'Pengumuman'],
                    ['url' => '/admin/materials',     'icon' => 'bi-journal-bookmark', 'label' => 'Materi'],
                    ['url' => '/admin/assignments',   'icon' => 'bi-clipboard-check',  'label' => 'Tugas'],
                ];
                foreach ($learningNav as $item) {
                    echo $renderNavLink($item['url'], $item['icon'], $item['label'], str_contains($currentUrl, $item['url']));
                }
                ?>
            </div>
            <?php endif; ?>

            <div class="nav-group">
                <div class="nav-label">Bank Soal &amp; Evaluasi</div>
                <?php
                $bankEvalNav = [
                    ['url' => '/admin/modules',   'icon' => 'bi-folder2', 'label' => lang('App.menu_modules')],
                    ['url' => '/admin/subjects',  'icon' => 'bi-book', 'label' => lang('App.menu_subjects')],
                    ['url' => '/admin/questions', 'icon' => 'bi-journal-text', 'label' => lang('App.menu_questions')],
                    ['url' => '/admin/results',   'icon' => 'bi-bar-chart', 'label' => lang('App.menu_results')],
                    ['url' => '/admin/reports',   'icon' => 'bi-file-earmark-spreadsheet', 'label' => lang('App.menu_reports')],
                ];
                foreach ($bankEvalNav as $item) {
                    echo $renderNavLink($item['url'], $item['icon'], $item['label'], str_contains($currentUrl, $item['url']));
                }
                ?>
            </div>

            <?php if ($isAdmin): ?>
            <div class="nav-group">
                <div class="nav-label">Peserta &amp; Akses</div>
                <?= $renderNavLink('/admin/users', 'bi-people', lang('App.menu_users'), str_contains($currentUrl, '/admin/users')) ?>
                <?= $renderNavLink('/admin/groups', 'bi-collection', lang('App.menu_groups'), str_contains($currentUrl, '/admin/groups')) ?>
            </div>

            <div class="nav-group">
                <div class="nav-label">Monitoring &amp; Kiosk</div>
                <?= $renderNavLink('/admin/analytics', 'bi-graph-up-arrow', lang('App.menu_analytics'), str_contains($currentUrl, '/admin/analytics')) ?>
                <?= $renderNavLink('/admin/kiosk', 'bi-phone', 'Integrasi EXAMBRO', str_contains($currentUrl, '/admin/kiosk') && !str_contains($currentUrl, '/admin/kiosk/live')) ?>
                <?= $renderNavLink('/admin/kiosk/live', 'bi-broadcast-pin', 'EXAMBRO Live', str_contains($currentUrl, '/admin/kiosk/live'), '', 'Monitoring EXAMBRO Real-Time') ?>
                <?= $renderNavLink('/admin/suspend', 'bi-shield-lock', lang('App.menu_security'), str_contains($currentUrl, '/admin/suspend')) ?>
                <?= $renderNavLink('/admin/logging', 'bi-journal-richtext', lang('App.menu_logging'), str_contains($currentUrl, '/admin/logging') && !str_contains($currentUrl, '/admin/logging/intruders')) ?>
                <?= $renderNavLink('/admin/logging/intruders', 'bi-bug', lang('App.menu_intruder'), str_contains($currentUrl, '/admin/logging/intruders')) ?>
            </div>

            <div class="nav-group">
                <div class="nav-label">Pengaturan</div>
                <?= $renderNavLink('/admin/settings', 'bi-gear', lang('App.menu_settings'), str_contains($currentUrl, '/admin/settings') && !str_contains($currentUrl, '/admin/settings/backup') && !str_contains($currentUrl, '/admin/settings/tmf-migration')) ?>
                <?php if (str_contains($currentUrl, '/admin/settings')): ?>
                <div class="nav-sub-group">
                    <?= $renderNavLink('/admin/settings/tmf-migration', 'bi-box-arrow-in-down', 'Migrasi TMF', str_contains($currentUrl, '/admin/settings/tmf-migration'), 'nav-sub-item', 'Migrasi Bank Soal & Siswa dari TMF / TCExam') ?>
                    <?= $renderNavLink('/admin/settings/backup', 'bi-database-fill-lock', 'Cadangan DB', str_contains($currentUrl, '/admin/settings/backup'), 'nav-sub-item', 'Cadangan & Pemulihan Database (Admin)') ?>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </nav>
        <script>
            (function () {
                const nav = document.querySelector('#sidebar .sidebar-nav');
                if (!nav) return;
                const key = 'cbt_admin_sidebar_scroll';
                try {
                    const saved = sessionStorage.getItem(key);
                    if (saved !== null) {
                        const top = parseInt(saved, 10);
                        if (!Number.isNaN(top) && top >= 0) {
                            nav.scrollTop = top;
                        }
                    } else {
                        const active = nav.querySelector('.nav-item.active');
                        if (active) active.scrollIntoView({ block: 'nearest' });
                    }
                    const saveScroll = () => {
                        try { sessionStorage.setItem(key, String(nav.scrollTop)); } catch (_) {}
                    };
                    nav.addEventListener('scroll', saveScroll, { passive: true });
                    window.addEventListener('pagehide', saveScroll);
                } catch (_) {}
            })();
        </script>
    </aside>

    <!-- Topbar — Glass Strip -->
    <header class="topbar d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-3">
            <button class="btn-toggle-sidebar" id="toggleSidebar" type="button" title="Toggle Sidebar" aria-label="Toggle Sidebar">
                <i class="bi bi-list" aria-hidden="true"></i>
            </button>
            <div class="greeting-text d-none d-md-block">
                <h5 class="mb-0 fw-bold" style="color: var(--text-primary);">Selamat <?= $greeting ?>, <?= esc(session()->get('firstname') ?? 'Admin') ?></h5>
                <span class="date-mono" style="color: var(--text-tertiary);"><?= date('D, d M Y') ?></span>
            </div>
        </div>

        <div class="d-flex align-items-center gap-2 gap-md-3">
            <!-- Language Dropdown -->
            <div class="dropdown">
                <button class="topbar-icon-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="<?= esc(lang('App.language')) ?>" aria-label="<?= esc(lang('App.language')) ?>">
                    <i class="bi bi-globe2" aria-hidden="true"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item py-2 <?= (session('lang') == 'id' || !session('lang')) ? 'active' : '' ?>" href="<?= base_url('lang/id') ?>">Indonesia</a></li>
                    <li><a class="dropdown-item py-2 <?= session('lang') == 'en' ? 'active' : '' ?>" href="<?= base_url('lang/en') ?>">English</a></li>
                </ul>
            </div>

            <!-- Theme Toggle -->
            <button class="topbar-icon-btn" id="btnThemeToggle" type="button" title="Toggle Theme" aria-label="Toggle Theme">
                <i class="bi bi-moon-stars" id="themeIcon" aria-hidden="true"></i>
            </button>

            <a href="<?= base_url('/admin/results') ?>" class="topbar-icon-btn" title="<?= esc(lang('App.menu_results')) ?>" aria-label="<?= esc(lang('App.menu_results')) ?>">
                <i class="bi bi-bar-chart-line" aria-hidden="true"></i>
            </a>

            <!-- User Profile Dropdown -->
            <div class="dropdown">
                <button class="user-profile-btn ms-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <div class="d-none d-md-block text-end me-1">
                        <div class="fw-bold" style="font-size: 0.88rem; color: var(--text-primary); line-height:1.2;"><?= esc(session()->get('firstname') ?? 'User') ?></div>
                        <small style="font-size: 0.72rem; color: var(--text-tertiary); font-family: var(--mono);">@<?= esc(session()->get('username')) ?></small>
                    </div>
                    <div class="user-avatar" aria-hidden="true">
                        <?= strtoupper(substr(session()->get('firstname') ?? 'A', 0, 1)) ?>
                    </div>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item py-2" href="<?= base_url('/admin/tests') ?>"><i class="bi bi-file-earmark-text me-2 text-muted" aria-hidden="true"></i> <?= lang('App.exam_management') ?></a></li>
                    <li><a class="dropdown-item py-2" href="<?= base_url('/admin/results') ?>"><i class="bi bi-bar-chart-fill me-2 text-muted" aria-hidden="true"></i> <?= lang('App.exam_reports') ?></a></li>
                    <li><a class="dropdown-item py-2" href="<?= base_url('/admin/reports') ?>"><i class="bi bi-file-earmark-spreadsheet-fill me-2 text-success" aria-hidden="true"></i> <?= lang('App.menu_reports') ?></a></li>
                    <li data-pwa-install-wrap hidden><a class="dropdown-item py-2 fw-semibold" href="#" data-pwa-install-btn><i class="bi bi-download me-2 text-primary" aria-hidden="true"></i> Pasang Aplikasi</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item py-2 text-danger fw-semibold" href="#" onclick="event.preventDefault(); document.getElementById('logout-form').submit();"><i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i> <?= lang('App.logout') ?></a></li>
                </ul>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="main-content" id="main-content" tabindex="-1">
        <!-- Flash Messages -->
        <?php if (session()->getFlashdata('success')): ?>
            <div class="alert alert-success alert-dismissible fade show d-flex align-items-center" role="alert">
                <i class="bi bi-check-circle-fill me-2" aria-hidden="true"></i>
                <span><?= esc(session()->getFlashdata('success')) ?></span>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        <?php if (session()->getFlashdata('error')): ?>
            <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>
                <span><?= esc(session()->getFlashdata('error')) ?></span>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        <?php if (session()->getFlashdata('warning')): ?>
            <div class="alert alert-warning alert-dismissible fade show d-flex align-items-center" role="alert">
                <i class="bi bi-exclamation-circle-fill me-2" aria-hidden="true"></i>
                <span><?= esc(session()->getFlashdata('warning')) ?></span>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <?= $this->renderSection('content') ?>

        <!-- Footer -->
        <footer class="main-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span>&copy; <?= date('Y') ?> <strong style="color: var(--text-primary);"><?= esc($appName) ?></strong>. Hak cipta dilindungi.</span>
            <span class="mono" style="font-size: 0.72rem;">v<?= esc(\App\Libraries\FrontendConfig::value('app_version', '2.0.0')) ?> · <?= date('Y.m.d') ?></span>
        </footer>
    </main>

    <script src="<?= base_url('vendor/bootstrap/js/bootstrap.bundle.min.js?v=1.1') ?>"></script>
    <script src="<?= base_url('assets/activity-polling.js?v=' . filemtime(FCPATH . 'assets/activity-polling.js')) ?>" data-client="<?= (int) session('user_id') ?>" data-csrf-name="<?= esc(csrf_token()) ?>"></script>
    <script defer src="<?= base_url('assets/cbt-pwa-staff.js?v=' . (@filemtime(FCPATH . 'assets/cbt-pwa-staff.js') ?: '1')) ?>" data-sw-url="<?= esc(base_url('sw-staff.js'), 'attr') ?>"></script>
    <script>
        // Sidebar toggle logic (Desktop collapse & Mobile offcanvas)
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebarOverlay');
        const toggleBtn = document.getElementById('toggleSidebar');

        toggleBtn?.addEventListener('click', () => {
            if (window.innerWidth >= 992) {
                document.body.classList.toggle('sidebar-collapsed');
                document.documentElement.classList.toggle('sidebar-collapsed');
                const isCollapsed = document.body.classList.contains('sidebar-collapsed');
                localStorage.setItem('sidebarCollapsed', isCollapsed ? 'true' : 'false');
            } else {
                sidebar.classList.toggle('show');
                overlay.classList.toggle('show');
            }
        });

        overlay?.addEventListener('click', () => {
            sidebar.classList.remove('show');
            overlay.classList.remove('show');
        });

        // Auto-dismiss alerts
        document.querySelectorAll('.alert-dismissible').forEach(el => {
            setTimeout(() => {
                const bs = bootstrap.Alert.getOrCreateInstance(el);
                bs.close();
            }, 5000);
        });

        // Theme Toggle Logic (instan tanpa ripple 1,4 detik agar snappy)
        const btnThemeToggle = document.getElementById('btnThemeToggle');
        const themeIcon = document.getElementById('themeIcon');

        function updateThemeIcon(theme) {
            if (themeIcon) {
                themeIcon.className = theme === 'dark' ? 'bi bi-sun-fill' : 'bi bi-moon-stars';
            }
        }

        updateThemeIcon(document.documentElement.getAttribute('data-theme'));

        btnThemeToggle?.addEventListener('click', () => {
            const currentTheme = document.documentElement.getAttribute('data-theme');
            const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-theme', newTheme);
            try { localStorage.setItem('theme', newTheme); } catch (_) {}
            updateThemeIcon(newTheme);
        });

        // Keep-Alive Ping
        const APP_CFG = window.APP_CONFIG || {};
        const POLL_CFG = APP_CFG.polling || {};
        const keepAliveMs = Number(POLL_CFG.keep_alive_staff_ms) || 60000;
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

    </script>
    <?php include __DIR__ . '/_access_request_notifier.php'; ?>
    <script src="<?= base_url('vendor/jquery/jquery-3.6.0.min.js') ?>"></script>
    <script src="<?= base_url('vendor/select2/select2.min.js') ?>"></script>
    <script src="<?= base_url('assets/cbt-select2.js?v=' . (@filemtime(FCPATH . 'assets/cbt-select2.js') ?: '1')) ?>"></script>
    <?= $this->renderSection('scripts') ?>
    <form id="logout-form" action="<?= base_url('logout') ?>" method="POST" style="display: none;">
        <?= csrf_field() ?>
    </form>
</body>
</html>
