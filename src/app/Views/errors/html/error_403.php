<?php
try {
    $settingModel = new \App\Models\SettingModel();
    $primaryColor = $settingModel->getValue('primary_color', '#0e8a6b');
    $appName      = $settingModel->getValue('app_name', 'CBT-MF');
} catch (\Throwable $e) {
    $primaryColor = '#0e8a6b';
    $appName      = 'CBT-MF';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>403 Akses Ditolak — <?= esc($appName) ?></title>
    <link href="<?= base_url('vendor/bootstrap-icons/font/bootstrap-icons.min.css') ?>" rel="stylesheet">
    <link href="<?= base_url('assets/css/outfit.css?v=2') ?>" rel="stylesheet">
    <style>
        :root {
            --brand: <?= esc($primaryColor) ?>;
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
            font-family: 'Outfit', system-ui, -apple-system, sans-serif;
            min-height: 100dvh;
            display: flex;
            align-items: center;
            justify-content: center;
            background-color: #F8FAFC;
            color: #0F172A;
            padding: 20px 16px;
            -webkit-font-smoothing: antialiased;
            text-rendering: optimizeLegibility;
        }
        .err-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 20px;
            padding: 36px 32px;
            max-width: 480px;
            width: 100%;
            text-align: center;
            box-shadow:
                0 0 0 1px rgba(15, 23, 42, 0.03),
                0 1px 2px rgba(16, 24, 40, 0.05),
                0 16px 36px -20px rgba(16, 24, 40, 0.14);
            overflow: clip;
        }
        @supports (corner-shape: squircle) {
            .err-card { corner-shape: squircle; }
        }
        .err-badge {
            width: 56px;
            height: 56px;
            border-radius: 12px;
            background: #FEF2F2;
            border: 1px solid #FECACA;
            color: #DC2626;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            margin: 0 auto 16px;
        }
        .err-code {
            font-size: clamp(3rem, 8vw, 4rem);
            font-weight: 800;
            letter-spacing: -0.04em;
            line-height: 1;
            color: #0F172A;
            font-variant-numeric: tabular-nums;
            margin-bottom: 10px;
        }
        h2 {
            margin: 0 0 10px;
            font-size: 1.35rem;
            font-weight: 700;
            line-height: 1.25;
            letter-spacing: -0.02em;
            color: #0F172A;
        }
        p {
            color: #475569;
            font-size: 0.95rem;
            line-height: 1.6;
            max-width: 60ch;
            margin: 0 auto 24px;
        }
        .btn-back {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 44px;
            padding: 10px 22px;
            background: var(--brand);
            color: #FFFFFF;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.92rem;
            transition: filter 0.15s ease, transform 0.12s ease;
        }
        .btn-back:hover { filter: brightness(0.92); transform: translateY(-1px); }
        @media (max-width: 480px) {
            .err-card { padding: 28px 20px; }
        }
    </style>
</head>
<body>
    <div class="err-card">
        <div class="err-badge" aria-hidden="true"><i class="bi bi-shield-lock"></i></div>
        <div class="err-code tabular-nums">403</div>
        <h2>Akses Ditolak</h2>
        <p><?= esc($message ?? 'Anda tidak memiliki izin untuk mengakses halaman ini.') ?></p>
        <a href="javascript:void(0)" onclick="goBack()" class="btn-back">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            <span>Kembali</span>
        </a>
    </div>

    <script>
        function goBack() {
            if (document.referrer === "" || document.referrer === window.location.href) {
                window.location.href = '/';
            } else {
                window.history.back();
            }
        }
    </script>
</body>
</html>
