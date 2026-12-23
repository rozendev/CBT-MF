<?php
try {
    $settingModel = new \App\Models\SettingModel();
    $primaryColor = $settingModel->getValue('primary_color', '#0e8a6b');
    $appName = $settingModel->getValue('app_name', 'CBT-MF');
    $appLogo = $settingModel->getValue('app_logo', '');
} catch (\Throwable $e) {
    $primaryColor = '#0e8a6b';
    $appName = 'CBT-MF';
    $appLogo = '';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>404 Halaman Tidak Ditemukan — <?= esc($appName) ?></title>
    <link href="<?= base_url('vendor/bootstrap/css/bootstrap.min.css') ?>" rel="stylesheet">
    <link href="<?= base_url('vendor/bootstrap-icons/font/bootstrap-icons.min.css') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/css/outfit.css?v=2') ?>" rel="stylesheet">
    <style>
        :root {
            --color-primary: <?= esc($primaryColor) ?>;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        h1, h2 { text-wrap: balance; }
        p { text-wrap: pretty; }
        .tabular-nums { font-variant-numeric: tabular-nums; }
        :focus-visible {
            outline: 3px solid rgba(15, 23, 42, 0.28);
            outline-offset: 2px;
        }
        body {
            background-color: #F8FAFC;
            font-family: 'Outfit', -apple-system, BlinkMacSystemFont, sans-serif;
            min-height: 100dvh;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #0F172A;
            padding: 20px 16px;
            -webkit-font-smoothing: antialiased;
            text-rendering: optimizeLegibility;
        }
        .error-container {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            padding: 36px 32px;
            border-radius: 20px;
            box-shadow:
                0 0 0 1px rgba(15, 23, 42, 0.03),
                0 1px 2px rgba(16, 24, 40, 0.05),
                0 16px 36px -20px rgba(16, 24, 40, 0.14);
            text-align: center;
            max-width: 480px;
            width: 100%;
            overflow: clip;
        }
        @supports (corner-shape: squircle) {
            .error-container { corner-shape: squircle; }
        }
        .app-brand {
            margin-bottom: 20px;
            padding-bottom: 16px;
            border-bottom: 1px solid #F1F5F9;
        }
        .app-brand img {
            max-height: 44px;
            width: auto;
        }
        .app-brand-name {
            font-size: 1rem;
            font-weight: 700;
            color: var(--color-primary);
            letter-spacing: -0.015em;
        }
        .error-icon {
            width: 56px;
            height: 56px;
            border-radius: 12px;
            background: #F1F5F9;
            border: 1px solid #E2E8F0;
            color: var(--color-primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            margin: 0 auto 16px;
        }
        .error-code {
            font-size: clamp(3rem, 8vw, 4rem);
            font-weight: 800;
            letter-spacing: -0.04em;
            color: var(--color-primary);
            line-height: 1;
            margin-bottom: 10px;
            font-variant-numeric: tabular-nums;
        }
        .error-title {
            font-size: 1.35rem;
            font-weight: 700;
            line-height: 1.25;
            letter-spacing: -0.02em;
            color: #0F172A;
            margin-bottom: 10px;
            text-wrap: balance;
        }
        .error-message {
            color: #475569;
            font-size: 0.95rem;
            line-height: 1.6;
            max-width: 60ch;
            margin: 0 auto 24px;
            text-wrap: pretty;
        }
        .btn-home {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 44px;
            background-color: var(--color-primary);
            color: #FFFFFF;
            padding: 10px 22px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.92rem;
            text-decoration: none;
            transition: filter 0.15s ease, transform 0.12s ease;
        }
        .btn-home:hover {
            filter: brightness(0.92);
            transform: translateY(-1px);
            color: #FFFFFF;
        }
        @media (max-width: 480px) {
            .error-container { padding: 28px 20px; }
        }
    </style>
</head>
<body>

    <div class="error-container">
        <div class="app-brand">
            <?php if (!empty($appLogo)): ?>
                <img src="<?= base_url(esc($appLogo)) ?>" alt="Logo">
            <?php else: ?>
                <div class="app-brand-name"><?= esc($appName) ?></div>
            <?php endif; ?>
        </div>

        <div class="error-icon" aria-hidden="true">
            <i class="bi bi-compass"></i>
        </div>
        <div class="error-code tabular-nums">404</div>
        <h1 class="error-title">Halaman Tidak Ditemukan</h1>
        <p class="error-message">
            <?php if (ENVIRONMENT !== 'production' && !empty($message)) : ?>
                <?= nl2br(esc($message)) ?>
            <?php else : ?>
                Maaf, halaman yang Anda cari tidak dapat ditemukan. Mungkin URL salah, atau halaman tersebut telah dihapus.
            <?php endif; ?>
        </p>

        <a href="javascript:history.back()" class="btn-home">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            <span>Kembali</span>
        </a>
    </div>

</body>
</html>
