<?php
try {
    $appName = (new \App\Models\SettingModel())->getValue('app_name', 'CBT-MF');
} catch (\Throwable $e) {
    $appName = 'CBT-MF';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Dalam Pemeliharaan — <?= esc($appName) ?></title>
    <link href="<?= base_url('vendor/bootstrap/css/bootstrap.min.css?v=1.1') ?>" rel="stylesheet">
    <link href="<?= base_url('vendor/bootstrap-icons/font/bootstrap-icons.min.css?v=1.1') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/css/outfit.css?v=1.1') ?>" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        h1, h2, h3 { text-wrap: balance; }
        p { text-wrap: pretty; }
        .tabular-nums { font-variant-numeric: tabular-nums; }
        :focus-visible {
            outline: 3px solid rgba(52, 199, 155, 0.45);
            outline-offset: 2px;
        }
        body {
            font-family: 'Outfit', -apple-system, BlinkMacSystemFont, sans-serif;
            min-height: 100dvh;
            display: flex;
            align-items: center;
            justify-content: center;
            background-color: #0b0d0f;
            color: #eceef0;
            padding: 24px 16px;
            overflow-x: hidden;
            -webkit-font-smoothing: antialiased;
            text-rendering: optimizeLegibility;
        }
        .maintenance-container {
            text-align: center;
            max-width: 480px;
            width: 100%;
            padding: 32px;
            background: #14181d;
            border: 1px solid rgba(255, 255, 255, 0.09);
            border-radius: 20px;
            box-shadow:
                inset 0 1px 0 rgba(255, 255, 255, 0.06),
                0 20px 44px -24px rgba(0, 0, 0, 0.72);
            overflow: clip;
        }
        @supports (corner-shape: squircle) {
            .maintenance-container { corner-shape: squircle; }
        }
        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 5px 12px 5px 10px;
            border-radius: 9999px;
            background: rgba(52, 199, 155, 0.12);
            border: 1px solid rgba(52, 199, 155, 0.25);
            color: #34c79b;
            font-size: 11.5px;
            font-weight: 700;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            margin-bottom: 20px;
        }
        .status-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #34c79b;
        }
        .maintenance-icon {
            width: 56px;
            height: 56px;
            margin: 0 auto 20px;
            background: rgba(52, 199, 155, 0.12);
            border: 1px solid rgba(52, 199, 155, 0.24);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .maintenance-icon i {
            font-size: 1.5rem;
            color: #34c79b;
        }
        h1 {
            font-size: clamp(1.5rem, 3vw, 1.85rem);
            font-weight: 700;
            line-height: 1.18;
            letter-spacing: -0.025em;
            margin-bottom: 12px;
            color: #ffffff;
        }
        .maintenance-message {
            font-size: 1rem;
            line-height: 1.6;
            color: #94a3b8;
            max-width: 52ch;
            margin: 0 auto 24px;
            font-variant-numeric: tabular-nums;
        }
        .btn-back {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 44px;
            padding: 10px 20px;
            background: rgba(255, 255, 255, 0.07);
            color: #f1f5f9;
            border: 1px solid rgba(255, 255, 255, 0.14);
            border-radius: 10px;
            font-size: 0.92rem;
            font-weight: 600;
            text-decoration: none;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }
        .btn-back:hover {
            background: rgba(255, 255, 255, 0.13);
            border-color: rgba(255, 255, 255, 0.24);
            color: #ffffff;
        }
        .maintenance-footer {
            margin-top: 24px;
            padding-top: 20px;
            border-top: 1px solid rgba(255, 255, 255, 0.08);
            font-size: 0.82rem;
            color: #64748b;
            font-variant-numeric: tabular-nums;
        }
        @media (max-width: 480px) {
            .maintenance-container { padding: 24px 20px; }
        }
    </style>
</head>
<body>
    <div class="maintenance-container">
        <div class="status-pill">
            <span class="status-dot" aria-hidden="true"></span>
            <span>Pemeliharaan Sistem</span>
        </div>
        <div class="maintenance-icon" aria-hidden="true">
            <i class="bi bi-cone-striped"></i>
        </div>
        <h1>Sistem Dalam Pemeliharaan</h1>
        <p class="maintenance-message tabular-nums">
            <?= esc($message ?? 'Sistem sedang dalam pemeliharaan. Silakan coba lagi beberapa saat lagi.') ?>
        </p>
        <a href="<?= base_url('/login') ?>" class="btn-back">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            <span>Kembali ke Login</span>
        </a>
        <p class="maintenance-footer tabular-nums">
            &copy; <?= date('Y') ?> <?= esc($appName) ?>
        </p>
    </div>
</body>
</html>
