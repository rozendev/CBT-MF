<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title><?= lang('Errors.badRequest') ?></title>

    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        h1, h2 { text-wrap: balance; }
        p { text-wrap: pretty; }
        .tabular-nums { font-variant-numeric: tabular-nums; }
        :focus-visible {
            outline: 3px solid rgba(15, 23, 42, 0.28);
            outline-offset: 2px;
        }
        body {
            min-height: 100dvh;
            display: flex;
            align-items: center;
            justify-content: center;
            background-color: #F8FAFC;
            font-family: 'Outfit', system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            color: #0F172A;
            padding: 20px 16px;
            -webkit-font-smoothing: antialiased;
            text-rendering: optimizeLegibility;
        }
        .wrap {
            max-width: 480px;
            width: 100%;
            padding: 36px 32px;
            background: #FFFFFF;
            text-align: center;
            border: 1px solid #E2E8F0;
            border-radius: 20px;
            box-shadow:
                0 0 0 1px rgba(15, 23, 42, 0.03),
                0 1px 2px rgba(16, 24, 40, 0.05),
                0 16px 36px -20px rgba(16, 24, 40, 0.14);
            overflow: clip;
        }
        @supports (corner-shape: squircle) {
            .wrap { corner-shape: squircle; }
        }
        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 12px;
            border-radius: 9999px;
            background: #FFFBEB;
            border: 1px solid #FDE68A;
            color: #B45309;
            font-size: 11.5px;
            font-weight: 700;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            margin-bottom: 16px;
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
        h1 {
            font-size: 1.35rem;
            font-weight: 700;
            line-height: 1.25;
            letter-spacing: -0.02em;
            color: #0F172A;
            margin-bottom: 10px;
        }
        p {
            max-width: 60ch;
            margin: 0 auto 24px;
            color: #475569;
            font-size: 0.95rem;
            line-height: 1.6;
        }
        .btn-back {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 44px;
            padding: 10px 20px;
            background: #0F172A;
            color: #FFFFFF;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.92rem;
            transition: background-color 0.15s ease, transform 0.12s ease;
        }
        .btn-back:hover {
            background: #1E293B;
            transform: translateY(-1px);
        }
        @media (max-width: 480px) {
            .wrap { padding: 28px 20px; }
        }
    </style>
</head>
<body>
<div class="wrap">
    <div class="status-pill">Permintaan Tidak Valid</div>
    <div class="err-code tabular-nums">400</div>
    <h1><?= lang('Errors.badRequest') ?></h1>

    <p>
        <?php if (ENVIRONMENT !== 'production') : ?>
            <?= nl2br(esc($message)) ?>
        <?php else : ?>
            <?= lang('Errors.sorryBadRequest') ?>
        <?php endif; ?>
    </p>

    <a href="javascript:history.back()" class="btn-back">
        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path fill-rule="evenodd" d="M15 8a.5.5 0 0 0-.5-.5H2.707l3.147-3.146a.5.5 0 1 0-.708-.708l-4 4a.5.5 0 0 0 0 .708l4 4a.5.5 0 0 0 .708-.708L2.707 8.5H14.5A.5.5 0 0 0 15 8"/></svg>
        <span>Kembali</span>
    </a>
</div>
</body>
</html>
