<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Terjadi Kendala Sistem — CBT-MF</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        h1 { text-wrap: balance; }
        p { text-wrap: pretty; }
        .tabular-nums { font-variant-numeric: tabular-nums; }
        :focus-visible {
            outline: 3px solid rgba(14, 138, 107, 0.35);
            outline-offset: 2px;
        }
        body {
            font-family: 'Outfit', system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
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
        .err-code {
            display: inline-flex;
            align-items: center;
            padding: 5px 12px;
            border-radius: 9999px;
            background: #FEF2F2;
            border: 1px solid #FECACA;
            color: #DC2626;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            margin-bottom: 16px;
        }
        .err-status-num {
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
            margin-bottom: 10px;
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
        .btn-reload {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 44px;
            padding: 10px 22px;
            background: #0e8a6b;
            color: #FFFFFF;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.92rem;
            transition: background-color 0.15s ease, transform 0.12s ease;
        }
        .btn-reload:hover {
            background: #0b7259;
            transform: translateY(-1px);
        }
        @media (max-width: 480px) {
            .err-card { padding: 28px 20px; }
        }
    </style>
</head>
<body>
    <div class="err-card">
        <span class="err-code">Kendala Layanan</span>
        <div class="err-status-num tabular-nums">500</div>
        <h1>Permintaan Belum Dapat Diproses</h1>
        <p>Maaf, terjadi kendala sementara pada server. Silakan muat ulang halaman beberapa saat lagi atau hubungi pengawas/administrator.</p>
        <a href="javascript:location.reload()" class="btn-reload">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path fill-rule="evenodd" d="M8 3a5 5 0 1 0 4.546 2.914.5.5 0 0 1 .908-.417A6 6 0 1 1 8 2z"/><path d="M8 4.466V.534a.25.25 0 0 1 .41-.192l2.36 1.966c.12.1.12.284 0 .384L8.41 4.658A.25.25 0 0 1 8 4.466"/></svg>
            <span>Muat Ulang Halaman</span>
        </a>
    </div>
</body>
</html>
