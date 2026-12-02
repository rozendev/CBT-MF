<?php
$settingModel   = new \App\Models\SettingModel();
$appName        = (string) $settingModel->getValue('app_name', 'CBT-MF');
$appDescription = (string) $settingModel->getValue('app_description', 'Aplikasi Ujian Berbasis Komputer (CBT)');
$siteAuthor     = (string) $settingModel->getValue('site_author', $appName !== '' ? $appName : 'CBT-MF');
$appLogo        = (string) $settingModel->getValue('app_logo', '');
$appFavicon     = (string) $settingModel->getValue('app_favicon', '');
$faviconUrl     = $appFavicon !== '' ? base_url($appFavicon) : ($appLogo !== '' ? base_url($appLogo) : base_url('favicon.ico'));

$sanitizeHex = static function (string $raw, string $fallback): string {
    $trimmed = trim($raw);
    return preg_match('/^#[0-9a-fA-F]{6}$/', $trimmed) === 1 ? strtolower($trimmed) : $fallback;
};

$primaryColor   = $sanitizeHex((string) $settingModel->getValue('primary_color', '#0e8a6b'), '#0e8a6b');
$secondaryColor = $sanitizeHex((string) $settingModel->getValue('secondary_color', '#f4f5f6'), '#f4f5f6');
$textColor      = $sanitizeHex((string) $settingModel->getValue('text_color', '#131517'), '#131517');

$rawFont      = trim((string) $settingModel->getValue('font_family', 'Outfit'));
$fontFamily   = in_array($rawFont, ['Inter', 'Outfit'], true) ? $rawFont : 'Outfit';
$fontCssPath  = $fontFamily === 'Inter' ? 'assets/css/inter.css?v=2' : 'assets/css/outfit.css?v=2';
$borderRadius = max(0, min(24, (int) $settingModel->getValue('border_radius', '12')));

[$pr, $pg, $pb]   = sscanf($primaryColor, '#%02x%02x%02x') ?: [14, 138, 107];
$primaryRgb       = "{$pr}, {$pg}, {$pb}";
$primaryLuminance = (0.299 * $pr + 0.587 * $pg + 0.114 * $pb) / 255;
$brandOnColor     = $primaryLuminance > 0.62 ? '#111827' : '#ffffff';

$displayName = trim((string) ($userName ?? ''));
if ($displayName === '') {
    $displayName = trim((string) (session('firstname') ?? '') . ' ' . (string) (session('lastname') ?? ''));
}
if ($displayName === '') {
    $displayName = (string) (session('username') ?? 'Pengawas');
}
$displayUsername = (string) (session('username') ?? '');
$displayRole     = (string) ($userRole ?? session('role') ?? '');
$avatarInitial   = strtoupper(substr($displayName !== '' ? $displayName : 'P', 0, 1));
$currentUrl      = current_url();
$isProctorHome   = preg_match('#/proctor/?$#', (string) parse_url($currentUrl, PHP_URL_PATH)) === 1;
$canAdminPanel   = \App\Libraries\RolePolicy::canAccessAdminPanel($displayRole);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $this->renderSection('page_title') ?: $this->renderSection('title') ?> — <?= esc($appName) ?></title>
    <meta name="csrf-header" content="<?= csrf_header() ?>">
    <meta name="csrf-token" content="<?= csrf_hash() ?>">
    <link rel="icon" href="<?= esc($faviconUrl) ?>">
    <link rel="shortcut icon" href="<?= esc($faviconUrl) ?>">

    <!-- Local vendor assets (no CDN) -->
    <link href="<?= base_url('vendor/bootstrap/css/bootstrap.min.css?v=1.1') ?>" rel="stylesheet">
    <link href="<?= base_url('vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=1.1') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/css/' . basename(explode('?', $fontCssPath)[0])) ?>?v=1.1" rel="stylesheet">
    <link href="<?= base_url('vendor/select2/select2.min.css') ?>" rel="stylesheet">
    <link href="<?= base_url('vendor/select2/select2-bootstrap-5-theme.min.css') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/css/cbt-select2.css?v=' . (@filemtime(FCPATH . 'assets/css/cbt-select2.css') ?: '1')) ?>" rel="stylesheet">
    <script defer src="<?= base_url('vendor/alpinejs/alpine.min.js?v=3.14.8') ?>"></script>

    <style>
        /* ════════════════════════════════════════════════════════════
           DESIGN TOKENS — Consistent with Admin ("Ink & Moss") +
           Dynamic Theme Customizer (/admin/settings)
           ════════════════════════════════════════════════════════════ */
        :root {
            --topbar-height: 72px;

            /* Customizable Theme Tokens */
            --brand-base: <?= $primaryColor ?>;
            --brand-rgb: <?= $primaryRgb ?>;
            --brand-color: <?= $primaryColor ?>;
            --brand-strong: <?= $primaryColor ?>;
            --brand-strong: color-mix(in srgb, var(--brand-base) 84%, #000000);
            --brand-soft: rgba(<?= $primaryRgb ?>, 0.11);
            --brand-softer: rgba(<?= $primaryRgb ?>, 0.06);
            --brand-ring: rgba(<?= $primaryRgb ?>, 0.32);
            --brand-on: <?= $brandOnColor ?>;

            /* Light Surface Palette */
            --bg-body: <?= $secondaryColor ?>;
            --bg-surface: #ffffff;
            --bg-raised: #fbfcfc;
            --bg-soft: rgba(16, 24, 40, 0.045);
            --text-primary: <?= $textColor ?>;
            --text-secondary: #5c626a;
            --text-tertiary: #8c939c;
            --border-color: #e6e8ea;
            --border-strong: #d4d8dd;
            --card-shadow: 0 1px 2px rgba(16, 24, 40, 0.04), 0 16px 40px -24px rgba(16, 24, 40, 0.12);

            /* Semantic Status Tokens */
            --danger: #d64550;
            --danger-soft: rgba(214, 69, 80, 0.11);
            --warn: #b07d1f;
            --warn-soft: rgba(176, 125, 31, 0.13);
            --info: #1479a8;
            --info-soft: rgba(20, 121, 168, 0.11);
            --ok: #0e8a6b;
            --ok-soft: rgba(14, 138, 107, 0.11);

            /* Dynamic Radius Scale (derived from settings.border_radius) */
            --custom-radius: <?= (int) $borderRadius ?>px;
            --radius-sm: calc(var(--custom-radius) * 0.75);
            --radius-md: var(--custom-radius);
            --radius-lg: calc(var(--custom-radius) * 1.35);

            --font-sans: '<?= esc($fontFamily) ?>', system-ui, -apple-system, sans-serif;
            --mono: ui-monospace, "SF Mono", "JetBrains Mono", "Cascadia Mono", Menlo, Consolas, monospace;
            --ease: cubic-bezier(0.16, 1, 0.3, 1);
        }

        [data-theme="dark"] {
            --bg-body: #0a0b0d;
            --bg-surface: #121417;
            --bg-raised: #16191d;
            --bg-soft: #1b1e23;
            --text-primary: #eceef0;
            --text-secondary: #9ba2ab;
            --text-tertiary: #6e7580;
            --border-color: rgba(255, 255, 255, 0.08);
            --border-strong: rgba(255, 255, 255, 0.14);
            --card-shadow: 0 1px 2px rgba(0, 0, 0, 0.45), 0 20px 48px -28px rgba(0, 0, 0, 0.65);

            /* Adaptive accent from customized primary_color for high dark-mode contrast */
            --brand-color: <?= $primaryColor ?>;
            --brand-color: color-mix(in srgb, var(--brand-base) 74%, #ffffff);
            --brand-strong: color-mix(in srgb, var(--brand-base) 62%, #ffffff);
            --brand-soft: color-mix(in srgb, var(--brand-color) 16%, transparent);
            --brand-softer: color-mix(in srgb, var(--brand-color) 9%, transparent);
            --brand-ring: color-mix(in srgb, var(--brand-color) 42%, transparent);
            --brand-on: #091410;

            --danger: #ef6b74;
            --danger-soft: rgba(239, 107, 116, 0.15);
            --warn: #e0ad48;
            --warn-soft: rgba(224, 173, 72, 0.15);
            --info: #4aa6d4;
            --info-soft: rgba(74, 166, 212, 0.15);
            --ok: #34c79b;
            --ok-soft: rgba(52, 199, 155, 0.15);
        }

        /* ════════════════════════════════════════════════════════════
           BASE
           ════════════════════════════════════════════════════════════ */
        * { box-sizing: border-box; }
        html { -webkit-font-smoothing: antialiased; }
        body {
            font-family: var(--font-sans);
            background-color: var(--bg-body);
            color: var(--text-primary);
            font-size: 0.95rem;
            min-height: 100vh;
            min-height: 100dvh;
            display: flex;
            flex-direction: column;
            overflow-x: hidden;
            transition: background-color 0.35s var(--ease), color 0.35s var(--ease);
        }
        [x-cloak] { display: none !important; }
        ::selection { background: var(--brand-soft); color: var(--brand-strong); }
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
            color: var(--brand-on);
            padding: 0.6rem 1.2rem;
            border-radius: 0 0 12px 0;
            font-weight: 600;
            text-decoration: none;
        }
        .skip-link:focus { left: 0; }
        .mono, .num { font-family: var(--mono); font-variant-numeric: tabular-nums; }

        @keyframes rise {
            from { opacity: 0; transform: translateY(12px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .rise { animation: rise 0.5s var(--ease) both; animation-delay: var(--d, 0ms); }

        @keyframes spin {
            from { transform: rotate(0deg); }
            to   { transform: rotate(360deg); }
        }
        .spin { display: inline-block; animation: spin 0.9s linear infinite; }

        /* ════════════════════════════════════════════════════════════
           TOPBAR — Glass Strip (aligned with layouts/admin.php)
           ════════════════════════════════════════════════════════════ */
        .proctor-topbar {
            position: sticky;
            top: 0;
            z-index: 1030;
            min-height: var(--topbar-height);
            background: var(--bg-surface);
            border-bottom: 1px solid var(--border-color);
            transition: background 0.3s ease, border-color 0.3s ease;
        }
        .proctor-topbar-inner {
            max-width: 1520px;
            margin: 0 auto;
            min-height: var(--topbar-height);
            padding: 0.6rem 1.75rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }
        .brand-group {
            display: flex;
            align-items: center;
            gap: 0.85rem;
            min-width: 0;
        }
        .brand-link {
            display: inline-flex;
            align-items: center;
            gap: 0.7rem;
            text-decoration: none;
            color: var(--text-primary);
            min-width: 0;
        }
        .brand-link:hover { color: var(--brand-color); }
        .brand-logo {
            width: 36px;
            height: 36px;
            object-fit: contain;
            border-radius: var(--radius-sm);
            flex-shrink: 0;
        }
        .brand-icon-box {
            width: 36px;
            height: 36px;
            border-radius: var(--radius-sm);
            background: linear-gradient(135deg, var(--brand-color), var(--brand-strong));
            color: var(--brand-on);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.05rem;
            flex-shrink: 0;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.25), 0 6px 14px -6px var(--brand-ring);
        }
        .brand-title {
            font-weight: 700;
            font-size: 1.02rem;
            letter-spacing: -0.02em;
            line-height: 1.15;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            color: var(--text-primary);
        }
        .brand-tag {
            font-family: var(--mono);
            font-size: 0.64rem;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: var(--brand-color);
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
        }
        .brand-tag .live-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: var(--brand-color);
            display: inline-block;
        }
        .topbar-divider {
            width: 1px;
            height: 24px;
            background: var(--border-color);
            flex-shrink: 0;
        }
        .topbar-nav-link {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.44rem 0.85rem;
            border-radius: var(--radius-sm);
            font-size: 0.86rem;
            font-weight: 600;
            color: var(--text-secondary);
            text-decoration: none;
            border: 1px solid transparent;
            transition: color 0.2s var(--ease), background-color 0.2s var(--ease), border-color 0.2s var(--ease);
            white-space: nowrap;
        }
        .topbar-nav-link:hover {
            color: var(--brand-color);
            background: var(--brand-softer);
        }
        .topbar-nav-link.active {
            color: var(--brand-color);
            background: var(--brand-soft);
            border-color: var(--brand-ring);
        }
        .topbar-nav-link:focus-visible {
            outline: 2px solid var(--brand-color);
            outline-offset: 2px;
            box-shadow: 0 0 0 4px var(--brand-ring);
            border-radius: var(--radius-sm);
        }

        .topbar-icon-btn {
            position: relative;
            width: 40px;
            height: 40px;
            border-radius: var(--radius-sm);
            background: transparent;
            border: 1px solid transparent;
            color: var(--text-secondary);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: color 0.2s var(--ease), background-color 0.2s var(--ease), border-color 0.2s var(--ease);
            text-decoration: none;
            font-size: 1.05rem;
        }
        .topbar-icon-btn:hover {
            color: var(--brand-color);
            background: var(--brand-softer);
            border-color: var(--brand-ring);
        }
        .topbar-icon-btn:focus-visible {
            outline: 2px solid var(--brand-color);
            outline-offset: 2px;
            box-shadow: 0 0 0 4px var(--brand-ring);
            border-radius: var(--radius-sm);
        }
        .topbar-icon-btn:active { transform: scale(0.94); }

        #btnThemeToggle { overflow: hidden; }
        #btnThemeToggle .ripple {
            position: absolute;
            border-radius: 50%;
            transform: scale(0);
            background: var(--brand-color);
            opacity: 0.4;
            pointer-events: none;
            z-index: 0;
            animation: ripple-expand 0.6s var(--ease) forwards;
        }
        #btnThemeToggle .ripple ~ i { position: relative; z-index: 1; }
        @keyframes ripple-expand {
            to { transform: scale(1); opacity: 0; }
        }
        ::view-transition-old(root),
        ::view-transition-new(root) {
            animation: none;
            mix-blend-mode: normal;
        }
        ::view-transition-old(root) { z-index: 1; }
        ::view-transition-new(root) { z-index: 9999; }

        .user-profile-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.65rem;
            background: none;
            border: none;
            padding: 0.15rem 0.25rem;
            cursor: pointer;
            border-radius: var(--radius-md);
        }
        .user-profile-btn:focus-visible {
            outline: 2px solid var(--brand-color);
            outline-offset: 2px;
            box-shadow: 0 0 0 4px var(--brand-ring);
            border-radius: var(--radius-md);
        }
        .user-avatar {
            width: 38px;
            height: 38px;
            border-radius: var(--radius-sm);
            background: linear-gradient(135deg, var(--brand-color), var(--brand-strong));
            color: var(--brand-on);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 0.92rem;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.28);
            flex-shrink: 0;
        }

        /* ════════════════════════════════════════════════════════════
           MAIN CONTENT & PAGE HEAD
           ════════════════════════════════════════════════════════════ */
        .proctor-main {
            flex: 1 0 auto;
            width: 100%;
            max-width: 1520px;
            margin: 0 auto;
            padding: 2rem 1.75rem 2.5rem;
        }
        .page-head {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 1.25rem;
            margin-bottom: 1.65rem;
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
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .page-head .eyebrow::after {
            content: "";
            width: 26px;
            height: 1px;
            background: var(--brand-color);
            opacity: 0.45;
        }
        .page-head h1 {
            font-size: 1.65rem;
            font-weight: 700;
            letter-spacing: -0.03em;
            line-height: 1.15;
            margin: 0;
            color: var(--text-primary);
        }
        .page-head .sub {
            color: var(--text-secondary);
            font-size: 0.9rem;
            line-height: 1.5;
            margin-top: 0.45rem;
            margin-bottom: 0;
            max-width: 64ch;
        }
        .page-head .actions {
            display: flex;
            gap: 0.55rem;
            align-items: center;
            flex-wrap: wrap;
        }

        /* ════════════════════════════════════════════════════════════
           SURFACES & COMPONENTS (shared with Admin)
           ════════════════════════════════════════════════════════════ */
        .card {
            background: var(--bg-surface);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            box-shadow: var(--card-shadow);
            transition: background-color 0.25s var(--ease), border-color 0.25s var(--ease), box-shadow 0.25s var(--ease);
        }
        [data-theme="dark"] .card {
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.04), var(--card-shadow);
        }
        .card:hover { border-color: var(--border-strong); }
        .card > .card-header {
            background: transparent;
            border-bottom: 1px solid var(--border-color);
            padding: 1.15rem 1.4rem;
        }
        .card > .card-footer {
            background: transparent;
            border-top: 1px solid var(--border-color);
        }

        /* Stat grid — hairline 4-column metric bar */
        .statgrid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            background: var(--bg-surface);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            box-shadow: var(--card-shadow);
            overflow: clip;
        }
        [data-theme="dark"] .statgrid {
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.04), var(--card-shadow);
        }
        .statgrid .stat {
            padding: 1.35rem 1.5rem;
            position: relative;
            transition: background-color 0.2s var(--ease);
        }
        .statgrid .stat + .stat { border-left: 1px solid var(--border-color); }
        .statgrid .stat-interactive {
            cursor: pointer;
            user-select: none;
        }
        .statgrid .stat-interactive:hover { background: var(--brand-softer); }
        .statgrid .stat-interactive.is-active {
            background: var(--danger-soft);
            box-shadow: inset 0 -2px 0 var(--danger);
        }
        .stat .stat-label {
            font-family: var(--mono);
            font-size: 0.65rem;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: var(--text-tertiary);
            display: flex;
            align-items: center;
            gap: 0.45rem;
        }
        .stat .stat-label i { font-size: 0.85rem; }
        .stat .stat-value {
            font-family: var(--mono);
            font-variant-numeric: tabular-nums;
            font-size: 1.95rem;
            font-weight: 700;
            letter-spacing: -0.03em;
            line-height: 1.15;
            margin-top: 0.4rem;
            color: var(--text-primary);
        }
        .stat .stat-meta {
            font-family: var(--mono);
            font-size: 0.7rem;
            color: var(--text-secondary);
            margin-top: 0.35rem;
        }

        /* Buttons */
        .btn {
            border-radius: var(--radius-sm);
            font-weight: 600;
            transition: color 0.2s var(--ease), background-color 0.2s var(--ease), border-color 0.2s var(--ease), box-shadow 0.2s var(--ease), transform 0.2s var(--ease);
        }
        .btn:active { transform: scale(0.97); }
        .btn-accent, .btn-primary {
            --bs-btn-bg: var(--brand-color);
            --bs-btn-border-color: var(--brand-color);
            --bs-btn-hover-bg: var(--brand-strong);
            --bs-btn-hover-border-color: var(--brand-strong);
            --bs-btn-active-bg: var(--brand-strong);
            --bs-btn-active-border-color: var(--brand-strong);
            --bs-btn-color: var(--brand-on);
            --bs-btn-hover-color: var(--brand-on);
            background: var(--brand-color);
            border-color: var(--brand-color);
            color: var(--brand-on);
        }
        .btn-accent:hover, .btn-primary:hover {
            background: var(--brand-strong);
            border-color: var(--brand-strong);
            color: var(--brand-on);
        }
        .btn-ghost, .btn-light, .btn-outline-secondary {
            background: var(--bg-soft);
            border-color: var(--border-color);
            color: var(--text-primary);
        }
        .btn-ghost:hover, .btn-light:hover, .btn-outline-secondary:hover {
            background: var(--border-color);
            border-color: var(--border-strong);
            color: var(--text-primary);
        }
        .btn-outline-primary { color: var(--brand-color); border-color: var(--brand-color); }
        .btn-outline-primary:hover { background: var(--brand-color); border-color: var(--brand-color); color: var(--brand-on); }
        .btn-outline-danger { color: var(--danger); border-color: var(--danger); }
        .btn-outline-danger:hover { background: var(--danger); border-color: var(--danger); color: #fff; }
        .btn-outline-warning { color: var(--warn); border-color: var(--warn); }
        .btn-outline-warning:hover { background: var(--warn); border-color: var(--warn); color: #fff; }
        .btn-outline-success { color: var(--ok); border-color: var(--ok); }
        .btn-outline-success:hover { background: var(--ok); border-color: var(--ok); color: #fff; }
        .btn-outline-info { color: var(--info); border-color: var(--info); }
        .btn-outline-info:hover { background: var(--info); border-color: var(--info); color: #fff; }
        .btn-danger { background: var(--danger); border-color: var(--danger); color: #fff; }
        .btn-warning { background: var(--warn); border-color: var(--warn); color: #fff; }
        .btn-success { background: var(--ok); border-color: var(--ok); color: #fff; }
        .btn-info { background: var(--info); border-color: var(--info); color: #fff; }

        /* Filter pills */
        .filter-pills {
            display: flex;
            flex-wrap: wrap;
            gap: 0.4rem;
            align-items: center;
        }
        .filter-pills .btn {
            border-radius: 999px;
            font-size: 0.78rem;
            padding: 0.3rem 0.75rem;
        }

        /* Badges & Chips */
        .badge {
            font-weight: 600;
            font-size: 0.73rem;
            padding: 0.36em 0.72em;
            border-radius: 999px;
            letter-spacing: 0.01em;
            font-variant-numeric: tabular-nums;
        }
        .chip {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            font-size: 0.74rem;
            font-weight: 600;
            padding: 0.28rem 0.72rem;
            border-radius: 999px;
            border: 1px solid var(--border-color);
            background: var(--bg-soft);
            color: var(--text-secondary);
            font-variant-numeric: tabular-nums;
        }

        /* Tables — hairline discipline + Dark Mode safe row highlights */
        .table { color: var(--text-primary); --bs-table-hover-bg: var(--brand-softer); }
        .table thead th {
            font-family: var(--mono);
            font-size: 0.66rem;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: var(--text-tertiary);
            font-weight: 600;
            background: var(--bg-soft) !important;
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
        .table > :not(caption) > * > * {
            background-color: transparent !important;
            border-bottom-color: var(--border-color);
            color: var(--text-primary);
            box-shadow: none !important;
        }
        .table-hover > tbody > tr:hover > * { background-color: var(--brand-softer) !important; }
        .table tbody tr.table-danger > * { background-color: var(--danger-soft) !important; }
        .table tbody tr.table-warning > * { background-color: var(--warn-soft) !important; }
        .table tbody tr.table-success > * { background-color: var(--ok-soft) !important; }

        /* Forms & Modals & Dropdowns */
        .form-control, .form-select {
            background-color: var(--bg-raised);
            border: 1px solid var(--border-color);
            color: var(--text-primary);
            border-radius: var(--radius-sm);
            padding: 0.55rem 0.85rem;
            font-size: 0.9rem;
        }
        .form-control:focus, .form-select:focus {
            background-color: var(--bg-raised);
            color: var(--text-primary);
            border-color: var(--brand-color);
            box-shadow: 0 0 0 3px var(--brand-ring);
        }
        .form-control::placeholder { color: var(--text-tertiary); }
        .form-check-input:checked { background-color: var(--brand-color); border-color: var(--brand-color); }
        .form-check-input:focus { border-color: var(--brand-color); box-shadow: 0 0 0 0.25rem var(--brand-ring); }
        [data-theme="dark"] .form-check-input:not(:checked):not([role="switch"]) {
            background-color: var(--bg-body);
            border-color: var(--border-strong);
        }
        .modal-content {
            background-color: var(--bg-surface);
            color: var(--text-primary);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            box-shadow: 0 40px 80px -30px rgba(0, 0, 0, 0.35);
        }
        [data-theme="dark"] .modal-content {
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.05), 0 40px 80px -30px rgba(0, 0, 0, 0.65);
        }
        .modal-header, .modal-footer { border-color: var(--border-color); }
        [data-theme="dark"] .btn-close { filter: invert(1) grayscale(1) brightness(1.6); }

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
        .dropdown-item {
            color: var(--text-primary);
            border-radius: 10px;
            font-size: 0.88rem;
        }
        .dropdown-item:hover, .dropdown-item:focus {
            background-color: var(--bg-soft);
            color: var(--brand-color);
        }
        .dropdown-item.active, .dropdown-item:active {
            background-color: var(--brand-soft);
            color: var(--brand-color);
            font-weight: 600;
        }
        .dropdown-divider { border-color: var(--border-color); }

        /* Alerts */
        .alert { border: 1px solid var(--border-color); border-radius: var(--radius-md); }
        .alert-success { background: var(--ok-soft); color: var(--ok); border-color: transparent; }
        .alert-danger  { background: var(--danger-soft); color: var(--danger); border-color: transparent; }
        .alert-warning { background: var(--warn-soft); color: var(--warn); border-color: transparent; }
        .alert-info    { background: var(--info-soft); color: var(--info); border-color: transparent; }

        /* Empty state */
        .empty {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 3.5rem 1.5rem;
        }
        .empty .empty-icon {
            width: 64px;
            height: 64px;
            border-radius: var(--radius-lg);
            background: var(--bg-soft);
            border: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-tertiary);
            font-size: 1.6rem;
            margin-bottom: 1rem;
        }

        /* SweetAlert2 theme sync */
        .swal2-popup {
            border-radius: var(--radius-lg) !important;
            font-family: var(--font-sans) !important;
            background: var(--bg-surface) !important;
            color: var(--text-primary) !important;
            border: 1px solid var(--border-color) !important;
        }
        .swal2-title { color: var(--text-primary) !important; font-weight: 700 !important; }
        .swal2-html-container { color: var(--text-secondary) !important; }
        .swal2-input, .swal2-textarea, .swal2-select {
            background: var(--bg-soft) !important;
            color: var(--text-primary) !important;
            border-color: var(--border-strong) !important;
        }
        .swal2-validation-message {
            background: var(--danger-soft) !important;
            color: var(--danger) !important;
        }
        .swal2-footer { border-top-color: var(--border-color) !important; color: var(--text-secondary) !important; }
        .swal2-close { color: var(--text-secondary) !important; }
        .swal2-close:hover { color: var(--text-primary) !important; }
        .swal2-confirm.swal2-styled { border-radius: var(--radius-sm) !important; font-weight: 600 !important; }
        .swal2-cancel.swal2-styled { border-radius: var(--radius-sm) !important; background: var(--bg-soft) !important; color: var(--text-primary) !important; border: 1px solid var(--border-color) !important; }

        /* Text & Background utility sync */
        .text-body, .text-dark { color: var(--text-primary) !important; }
        .text-muted, .text-secondary { color: var(--text-secondary) !important; }
        .text-primary { color: var(--brand-color) !important; }
        .text-success { color: var(--ok) !important; }
        .text-danger  { color: var(--danger) !important; }
        .text-warning { color: var(--warn) !important; }
        .text-info    { color: var(--info) !important; }
        .bg-primary { background-color: var(--brand-color) !important; color: var(--brand-on) !important; }
        .bg-success { background-color: var(--ok) !important; color: #fff !important; }
        .bg-danger  { background-color: var(--danger) !important; color: #fff !important; }
        .bg-warning { background-color: var(--warn) !important; color: #fff !important; }
        .bg-info    { background-color: var(--info) !important; color: #fff !important; }
        .bg-light   { background-color: var(--bg-soft) !important; }
        .bg-dark    { background-color: var(--text-primary) !important; color: var(--bg-surface) !important; }
        .bg-primary-subtle { background-color: var(--brand-soft) !important; color: var(--brand-color) !important; }
        .bg-success-subtle { background-color: var(--ok-soft) !important; color: var(--ok) !important; }
        .bg-danger-subtle  { background-color: var(--danger-soft) !important; color: var(--danger) !important; }
        .bg-warning-subtle { background-color: var(--warn-soft) !important; color: var(--warn) !important; }
        .bg-info-subtle    { background-color: var(--info-soft) !important; color: var(--info) !important; }
        .bg-secondary-subtle { background-color: var(--bg-soft) !important; color: var(--text-secondary) !important; }
        .border-primary-subtle { border-color: var(--brand-ring) !important; }
        .border-success-subtle { border-color: color-mix(in srgb, var(--ok) 30%, transparent) !important; }
        .border-warning-subtle { border-color: color-mix(in srgb, var(--warn) 30%, transparent) !important; }
        .border-info-subtle    { border-color: color-mix(in srgb, var(--info) 30%, transparent) !important; }
        .text-info-emphasis    { color: var(--info) !important; }
        .text-warning-emphasis { color: var(--warn) !important; }
        .badge.bg-warning.text-dark,
        .badge.bg-info.text-dark,
        [data-theme="dark"] .btn-warning.text-dark,
        [data-theme="dark"] .btn-outline-warning.text-dark,
        [data-theme="dark"] .badge.text-dark {
            color: #fff !important;
        }

        /* Pagination */
        .pagination { --bs-pagination-color: var(--text-secondary); --bs-pagination-bg: transparent; --bs-pagination-border-color: var(--border-color); --bs-pagination-hover-color: var(--brand-color); --bs-pagination-hover-bg: var(--brand-softer); --bs-pagination-hover-border-color: var(--brand-ring); --bs-pagination-focus-color: var(--brand-color); --bs-pagination-active-bg: var(--brand-color); --bs-pagination-active-border-color: var(--brand-color); }
        .page-link { border-radius: 8px !important; margin: 0 2px; font-family: var(--mono); font-variant-numeric: tabular-nums; font-size: 0.78rem; }

        /* Footer */
        footer.main-footer {
            border-top: 1px solid var(--border-color);
            margin-top: 3rem;
            padding-top: 1.25rem;
            color: var(--text-tertiary);
            font-size: 0.8rem;
            font-variant-numeric: tabular-nums;
        }

        /* Responsive */
        @media (max-width: 1199.98px) {
            .statgrid { grid-template-columns: repeat(2, 1fr); }
            .statgrid .stat:nth-child(3) { border-left: none; }
            .statgrid .stat:nth-child(n+3) { border-top: 1px solid var(--border-color); }
        }
        @media (max-width: 767.98px) {
            .proctor-topbar-inner { padding: 0.55rem 1rem; }
            .proctor-main { padding: 1.35rem 1rem 2rem; }
            .topbar-divider, .topbar-nav-link { display: none; }
            .statgrid { grid-template-columns: 1fr; }
            .statgrid .stat + .stat { border-left: none; border-top: 1px solid var(--border-color); }
        }

        @media (prefers-reduced-motion: reduce) {
            .rise { animation: none; }
        }
    </style>

    <script>
        (function () {
            try {
                var savedTheme = localStorage.getItem('theme') || 'light';
                document.documentElement.setAttribute('data-theme', savedTheme);
            } catch (e) {}
        })();
    </script>

    <?= $this->renderSection('styles') ?>
    <?php include __DIR__ . '/_frontend_config.php'; ?>
</head>
<body>
    <a class="skip-link" href="#main-content">Lewati ke konten</a>

    <!-- Glass Topbar -->
    <header class="proctor-topbar">
        <div class="proctor-topbar-inner">
            <div class="brand-group">
                <a class="brand-link" href="<?= base_url('proctor') ?>">
                    <?php if ($appLogo !== ''): ?>
                        <img src="<?= base_url(esc($appLogo)) ?>" alt="<?= esc($appName) ?>" class="brand-logo">
                    <?php else: ?>
                        <span class="brand-icon-box" aria-hidden="true"><i class="bi bi-broadcast"></i></span>
                    <?php endif; ?>
                    <span class="d-flex flex-column min-w-0">
                        <span class="brand-title"><?= esc($appName) ?></span>
                        <span class="brand-tag"><span class="live-dot" aria-hidden="true"></span>Live Proctor</span>
                    </span>
                </a>
                <span class="topbar-divider" aria-hidden="true"></span>
                <a href="<?= base_url('proctor') ?>" class="topbar-nav-link <?= $isProctorHome ? 'active' : '' ?>">
                    <i class="bi bi-grid-1x2"></i>
                    <span>Daftar Ujian</span>
                </a>
            </div>

            <div class="d-flex align-items-center gap-2">
                <?php if ($canAdminPanel): ?>
                    <a href="<?= base_url('admin/dashboard') ?>" class="btn btn-ghost btn-sm d-none d-md-inline-flex align-items-center gap-1 px-3">
                        <i class="bi bi-arrow-left"></i>
                        <span>Panel Admin</span>
                    </a>
                <?php endif; ?>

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
                <button type="button" class="topbar-icon-btn" id="btnThemeToggle" title="Ganti Tema Terang / Gelap" aria-label="Ganti Tema Terang / Gelap">
                    <i class="bi bi-moon-stars" id="themeIcon"></i>
                </button>

                <!-- User Profile Dropdown -->
                <div class="dropdown">
                    <button class="user-profile-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <div class="d-none d-sm-block text-end">
                            <div class="fw-bold" style="font-size: 0.86rem; color: var(--text-primary); line-height: 1.2;"><?= esc($displayName) ?></div>
                            <small class="mono" style="font-size: 0.7rem; color: var(--text-tertiary);">
                                <?= $displayUsername !== '' ? '@' . esc($displayUsername) . ' · ' : '' ?><?= esc($displayRole) ?>
                            </small>
                        </div>
                        <div class="user-avatar" aria-hidden="true"><?= esc($avatarInitial) ?></div>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <a class="dropdown-item py-2" href="<?= base_url('proctor') ?>">
                                <i class="bi bi-broadcast me-2 text-primary"></i> Dashboard Pengawas
                            </a>
                        </li>
                        <?php if ($canAdminPanel): ?>
                            <li>
                                <a class="dropdown-item py-2" href="<?= base_url('admin/dashboard') ?>">
                                    <i class="bi bi-grid-1x2 me-2 text-muted"></i> Panel Admin
                                </a>
                            </li>
                        <?php endif; ?>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <button type="submit" form="proctor-logout-form" class="dropdown-item py-2 text-danger fw-semibold">
                                <i class="bi bi-box-arrow-right me-2"></i> <?= esc(lang('App.logout')) ?>
                            </button>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </header>

    <main class="proctor-main" id="main-content" tabindex="-1">
        <?php if (session()->getFlashdata('error')): ?>
            <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center mb-4" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                <span><?= esc(session()->getFlashdata('error')) ?></span>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <?php if (session()->getFlashdata('success')): ?>
            <div class="alert alert-success alert-dismissible fade show d-flex align-items-center mb-4" role="alert">
                <i class="bi bi-check-circle-fill me-2"></i>
                <span><?= esc(session()->getFlashdata('success')) ?></span>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <?= $this->renderSection('content') ?>

        <footer class="main-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span>
                &copy; <?= date('Y') ?> <strong style="color: var(--text-primary);"><?= esc($siteAuthor !== '' ? $siteAuthor : $appName) ?></strong>.
                <?= esc($appDescription) ?>
            </span>
            <span class="mono" style="font-size: 0.72rem;">
                v<?= esc(\App\Libraries\FrontendConfig::value('app_version', '2.0.0')) ?> · <?= date('Y.m.d') ?>
            </span>
        </footer>
    </main>

    <!-- Local Bootstrap, SweetAlert2 & Activity Polling JS -->
    <script src="<?= base_url('vendor/bootstrap/js/bootstrap.bundle.min.js?v=1.1') ?>"></script>
    <script src="<?= base_url('vendor/sweetalert2/sweetalert2.min.js?v=1.1') ?>"></script>
    <script src="<?= base_url('assets/activity-polling.js?v=' . (is_file(FCPATH . 'assets/activity-polling.js') ? filemtime(FCPATH . 'assets/activity-polling.js') : '1.1')) ?>" data-client="<?= (int) session('user_id') ?>" data-csrf-name="<?= esc(csrf_token()) ?>"></script>
    <script>
        (function () {
            // Theme toggle synced with layouts/admin.php
            const btnThemeToggle = document.getElementById('btnThemeToggle');
            const themeIcon = document.getElementById('themeIcon');
            let themeRippleBusy = false;

            function updateThemeIcon(theme) {
                if (themeIcon) {
                    themeIcon.className = theme === 'dark' ? 'bi bi-sun-fill' : 'bi bi-moon-stars';
                }
            }
            updateThemeIcon(document.documentElement.getAttribute('data-theme') || 'light');

            function toggleThemeRipple(x, y, applyTheme) {
                if (!document.startViewTransition) {
                    applyTheme();
                    return;
                }
                if (themeRippleBusy) return;
                themeRippleBusy = true;

                const transition = document.startViewTransition(() => {
                    applyTheme();
                });

                transition.ready.then(() => {
                    const endRadius = Math.hypot(
                        Math.max(x, window.innerWidth - x),
                        Math.max(y, window.innerHeight - y)
                    );
                    document.documentElement.animate(
                        {
                            clipPath: [
                                `circle(0px at ${x}px ${y}px)`,
                                `circle(${endRadius}px at ${x}px ${y}px)`,
                            ],
                        },
                        {
                            duration: 600,
                            delay: 100,
                            fill: 'backwards',
                            easing: 'cubic-bezier(0.34, 1.56, 0.64, 1)',
                            pseudoElement: '::view-transition-new(root)',
                        }
                    );
                });

                transition.finished.catch(() => {}).finally(() => {
                    themeRippleBusy = false;
                });
                setTimeout(() => { themeRippleBusy = false; }, 1400);
            }

            btnThemeToggle?.addEventListener('click', (e) => {
                const rect = btnThemeToggle.getBoundingClientRect();
                const size = Math.max(rect.width, rect.height) * 2;
                const fromCenter = !e.clientX && !e.clientY;
                const bx = fromCenter ? rect.width / 2 : e.clientX - rect.left;
                const by = fromCenter ? rect.height / 2 : e.clientY - rect.top;

                const ripple = document.createElement('span');
                ripple.className = 'ripple';
                ripple.style.width = ripple.style.height = size + 'px';
                ripple.style.left = (bx - size / 2) + 'px';
                ripple.style.top = (by - size / 2) + 'px';
                btnThemeToggle.appendChild(ripple);
                ripple.addEventListener('animationend', () => ripple.remove());

                const currentTheme = document.documentElement.getAttribute('data-theme') || 'light';
                const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
                const applyTheme = () => {
                    document.documentElement.setAttribute('data-theme', newTheme);
                    try { localStorage.setItem('theme', newTheme); } catch (err) {}
                    updateThemeIcon(newTheme);
                };

                if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                    applyTheme();
                    return;
                }
                const x = e.clientX || window.innerWidth / 2;
                const y = e.clientY || window.innerHeight / 2;
                toggleThemeRipple(x, y, applyTheme);
            });

            // Presence keep-alive
            if (window.CbtPolling) {
                const POLL_CFG = (window.APP_CONFIG && window.APP_CONFIG.polling) || {};
                const keepAliveMs = Number(POLL_CFG.keep_alive_staff_ms) || 60000;
                window.CbtPolling.create({
                    key: 'presence',
                    task: 'presence',
                    interval: keepAliveMs,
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
        })();
    </script>
    <?php include __DIR__ . '/_access_request_notifier.php'; ?>

    <script src="<?= base_url('vendor/jquery/jquery-3.6.0.min.js') ?>"></script>
    <script src="<?= base_url('vendor/select2/select2.min.js') ?>"></script>
    <script src="<?= base_url('assets/cbt-select2.js?v=' . (@filemtime(FCPATH . 'assets/cbt-select2.js') ?: '1')) ?>"></script>
    <?= $this->renderSection('scripts') ?>
    <form id="proctor-logout-form" action="<?= base_url('logout') ?>" method="POST" style="display: none;">
        <?= csrf_field() ?>
    </form>
</body>
</html>
