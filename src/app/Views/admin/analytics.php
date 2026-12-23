<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Web Analytics<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       ANALYTICS — scoped tokens (konsisten dengan dashboard/users)
       Spacing: 4 · 8 · 12 · 16 · 24 · 32 · 48
       Radius: micro 4px · control 8px · surface --an-r · pill
       ════════════════════════════════════════════════════════════ */
    .an {
        --s-1: 4px;  --s-2: 8px;  --s-3: 12px; --s-4: 16px;
        --s-5: 24px; --s-6: 32px; --s-7: 48px;
        --an-r: var(--radius-lg, 20px);
        --an-ctl-r: 8px;
        --an-ctl-h: 36px;
        --an-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .an {
        --an-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .an-surface {
        background: var(--bg-surface);
        border-radius: var(--an-r);
        box-shadow: var(--an-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .an-surface { background: var(--bg-raised); }

    /* Toolbar controls di Page Head */
    .an-actions .form-select {
        height: var(--an-ctl-h);
        padding: 0 var(--s-6) 0 var(--s-3);
        border-radius: var(--an-ctl-r);
        font-size: 0.8125rem;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
        width: auto;
    }
    .an-refresh-btn {
        width: var(--an-ctl-h);
        height: var(--an-ctl-h);
        padding: 0;
        display: inline-grid;
        place-items: center;
        border-radius: var(--an-ctl-r) !important;
    }
    @keyframes an-spin { to { transform: rotate(360deg); } }
    .an-spinning { animation: an-spin 0.8s linear infinite; }

    /* Micro-label */
    .an-label {
        font-family: var(--mono);
        font-size: 0.6875rem;
        line-height: 1.3;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--text-tertiary);
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        margin: 0;
    }
    .an-label i { font-size: 0.8125rem; line-height: 1; color: var(--text-secondary); }

    /* KPI strip: 4 kolom dengan pemisah hairline */
    .an-statgrid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
    }
    .an-stat {
        padding: var(--s-5);
        min-width: 0;
    }
    .an-stat + .an-stat { border-left: 1px solid var(--border-color); }
    .an-stat-val {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: clamp(1.5rem, 2.2vw, 2rem);
        font-weight: 600;
        line-height: 1.1;
        letter-spacing: -0.03em;
        color: var(--text-primary);
        margin-top: var(--s-2);
    }
    @media (max-width: 991.98px) {
        .an-statgrid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .an-stat + .an-stat { border-left: none; }
        .an-stat:nth-child(2n) { border-left: 1px solid var(--border-color); }
        .an-stat:nth-child(n+3) { border-top: 1px solid var(--border-color); }
    }
    @media (max-width: 575.98px) {
        .an-statgrid { grid-template-columns: minmax(0, 1fr); }
        .an-stat:nth-child(2n) { border-left: none; }
        .an-stat + .an-stat { border-top: 1px solid var(--border-color); }
    }

    /* Topologi asimetris 8fr + 4fr */
    .an-grid {
        display: grid;
        grid-template-columns: minmax(0, 8fr) minmax(min(100%, 280px), 4fr);
        gap: var(--s-5);
        margin-top: var(--s-5);
        align-items: stretch;
    }
    @media (max-width: 991.98px) {
        .an-grid { grid-template-columns: minmax(0, 1fr); }
    }

    .an-panel { display: flex; flex-direction: column; }
    .an-panel-head {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        gap: var(--s-3);
        padding: var(--s-5) var(--s-5) 0;
    }
    .an-panel-title {
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        letter-spacing: -0.015em;
        color: var(--text-primary);
        margin: var(--s-1) 0 0;
        text-wrap: balance;
    }
    .an-panel-body { padding: var(--s-5); flex: 1 1 auto; }
    .an-chart-area { position: relative; height: 320px; width: 100%; }
    .an-chart-pie { position: relative; height: 240px; width: 100%; }

    .an-panel-foot {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: var(--s-5);
        flex-wrap: wrap;
        padding: var(--s-3) var(--s-5);
        border-top: 1px solid var(--border-color);
        background: var(--bg-raised);
        font-size: 0.8125rem;
        font-weight: 600;
        color: var(--text-secondary);
    }
    [data-theme="dark"] .an-panel-foot { background: var(--bg-soft); }
    .an-legend-item { display: inline-flex; align-items: center; gap: var(--s-2); }
    .an-legend-item .status-dot { margin-right: 0; }

    /* Empty / Setup state */
    .an-empty-wrap { padding: var(--s-6) var(--s-5); }
    .an-empty-wrap .empty { padding: var(--s-4) var(--s-3); }
    .an-empty-wrap p { max-width: 60ch; text-wrap: pretty; }
    .an-guide {
        border-top: 1px solid var(--border-color);
        background: var(--bg-raised);
        padding: var(--s-5);
    }
    [data-theme="dark"] .an-guide { background: var(--bg-soft); }
    .an-guide-inner { max-width: 65ch; margin-inline: auto; }
    .an-guide-title {
        font-size: 0.9375rem;
        font-weight: 700;
        line-height: 1.3;
        color: var(--text-primary);
        display: flex;
        align-items: center;
        gap: var(--s-2);
        margin-bottom: var(--s-3);
    }
    .an-guide-title i { color: var(--brand-color); }
    .an-guide ol {
        margin: 0;
        padding-left: 1.25rem;
        line-height: 1.65;
        color: var(--text-secondary);
        font-size: 0.875rem;
    }
    .an-guide li + li { margin-top: var(--s-1); }
    .an-code {
        display: block;
        margin: var(--s-2) 0;
        padding: var(--s-3);
        border-radius: var(--an-ctl-r);
        background: var(--bg-surface);
        border: 1px solid var(--border-color);
        color: var(--text-primary);
        font-family: var(--mono);
        font-size: 0.8125rem;
        line-height: 1.5;
        overflow-x: auto;
    }
    [data-theme="dark"] .an-code { background: var(--bg-body); }

    .an-loading { padding: var(--s-7) var(--s-4); text-align: center; }
    .an-alert { border-radius: var(--an-r); margin-top: var(--s-4); }

    @media (max-width: 575.98px) {
        .an-panel-head, .an-panel-body, .an-panel-foot, .an-stat { padding-inline: var(--s-4); }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="an">
<!-- Page Head -->
<div class="page-head rise">
    <div>
        <div class="eyebrow">Telemetri Lalu Lintas</div>
        <h1>Web Analytics</h1>
        <p class="sub">Statistik permintaan, tampilan halaman, bandwidth, dan ancaman yang diblokir Cloudflare.</p>
    </div>
    <?php if ($hasConfig): ?>
    <div class="actions an-actions">
        <select id="periodSelector" class="form-select form-select-sm" aria-label="Pilih periode waktu" onchange="fetchAnalyticsData()">
            <option value="24h" selected>24 Jam Terakhir</option>
            <option value="7d">7 Hari Terakhir</option>
            <option value="30d">30 Hari Terakhir</option>
        </select>
        <button type="button" onclick="fetchAnalyticsData()" class="btn btn-ghost btn-sm an-refresh-btn" aria-label="Muat ulang data analytics" title="Muat ulang">
            <i class="bi bi-arrow-clockwise" id="refreshIcon" aria-hidden="true"></i>
        </button>
    </div>
    <?php endif; ?>
</div>

<?php if (!$hasConfig): ?>
<section class="an-surface rise" style="--d:80ms" aria-label="Panduan konfigurasi Cloudflare Analytics">
    <div class="an-empty-wrap">
        <div class="empty">
            <div class="empty-icon"><i class="bi bi-cloud-slash" aria-hidden="true"></i></div>
            <h4 class="mt-2 fw-bold">Cloudflare Analytics Belum Dikonfigurasi</h4>
            <p class="mx-auto">
                Sistem ujian Anda belum terhubung dengan API Cloudflare. Anda perlu mendapatkan API Token dan Zone ID dari Dasbor Cloudflare Anda untuk melihat statistik lalu lintas dan performa.
            </p>
        </div>
    </div>
    <div class="an-guide">
        <div class="an-guide-inner">
            <h6 class="an-guide-title"><i class="bi bi-info-circle-fill" aria-hidden="true"></i> Cara Mengatur API Cloudflare</h6>
            <ol>
                <li>Login ke Dasbor Cloudflare dan pilih domain/zona Anda.</li>
                <li>Di sidebar kanan bawah dasbor, salin <strong>Zone ID</strong>.</li>
                <li>Buka menu profil Anda di sudut kanan atas &gt; <strong>My Profile</strong> &gt; <strong>API Tokens</strong>.</li>
                <li>Klik <strong>Create Token</strong> &gt; pilih <strong>Custom Token</strong>.</li>
                <li>Beri nama token. Pada <strong>Permissions</strong>, pilih <strong>Zone</strong> - <strong>Analytics</strong> - <strong>Read</strong>.</li>
                <li>Pada <strong>Zone Resources</strong>, pilih <strong>Include</strong> - <strong>Specific Zone</strong> - (Pilih Domain Anda).</li>
                <li>Lanjutkan ke ringkasan dan buat token. Salin <strong>API Token</strong> tersebut.</li>
                <li>Buka file <code>.env</code> di root folder proyek ini, dan tambahkan baris berikut:
                    <code class="an-code">CLOUDFLARE_API_TOKEN="token_anda_disini"<br>CLOUDFLARE_ZONE_ID="zone_id_anda_disini"</code>
                </li>
                <li>Refresh halaman ini.</li>
            </ol>
        </div>
    </div>
</section>
<?php else: ?>

<!-- Dashboard Analytics -->
<div id="analyticsDashboard" style="display: none;">
    <!-- KPI strip -->
    <div class="an-surface an-statgrid rise" style="--d:60ms">
        <div class="an-stat">
            <div class="an-label"><i class="bi bi-hdd-network" aria-hidden="true"></i> Total Requests</div>
            <div class="an-stat-val" id="stat-requests">0</div>
        </div>
        <div class="an-stat">
            <div class="an-label"><i class="bi bi-file-earmark-text" aria-hidden="true"></i> Tampilan Halaman</div>
            <div class="an-stat-val" id="stat-visits">0</div>
        </div>
        <div class="an-stat">
            <div class="an-label"><i class="bi bi-cloud-download" aria-hidden="true"></i> Bandwidth Data</div>
            <div class="an-stat-val" id="stat-bandwidth">0 MB</div>
        </div>
        <div class="an-stat">
            <div class="an-label"><i class="bi bi-shield-exclamation" aria-hidden="true"></i> Ancaman &amp; Error</div>
            <div class="an-stat-val" id="stat-threats">0</div>
        </div>
    </div>

    <div class="an-grid">
        <!-- Area Chart -->
        <section class="an-surface an-panel rise" style="--d:120ms" aria-label="Grafik Trafik">
            <div class="an-panel-head">
                <div>
                    <div class="an-label"><i class="bi bi-graph-up" aria-hidden="true"></i> Grafik Trafik</div>
                    <h2 class="an-panel-title">Permintaan per Periode</h2>
                </div>
            </div>
            <div class="an-panel-body">
                <div class="an-chart-area">
                    <canvas id="trafficChart"></canvas>
                </div>
            </div>
        </section>

        <!-- Info / Security Chart -->
        <section class="an-surface an-panel rise" style="--d:180ms" aria-label="Keamanan WAF">
            <div class="an-panel-head">
                <div>
                    <div class="an-label"><i class="bi bi-shield-check" aria-hidden="true"></i> WAF</div>
                    <h2 class="an-panel-title">Keamanan (WAF)</h2>
                </div>
            </div>
            <div class="an-panel-body d-flex align-items-center justify-content-center">
                <div class="an-chart-pie">
                    <canvas id="securityChart"></canvas>
                </div>
            </div>
            <div class="an-panel-foot">
                <span class="an-legend-item">
                    <span class="status-dot online" aria-hidden="true"></span> Requests Aman
                </span>
                <span class="an-legend-item">
                    <span class="status-dot offline" aria-hidden="true"></span> Ancaman Diblokir
                </span>
            </div>
        </section>
    </div>
</div>

<!-- Loading Skeleton -->
<div id="loadingSpinner" class="cbt-skel-stack my-3" role="status" aria-label="Mengambil data dari Cloudflare">
    <div class="cbt-skel-card">
        <div class="row g-3">
            <div class="col-6 col-lg-3"><span class="cbt-skel cbt-skel-line is-sm mb-2" style="width:50%;"></span><span class="cbt-skel cbt-skel-line is-lg" style="width:70%;"></span></div>
            <div class="col-6 col-lg-3"><span class="cbt-skel cbt-skel-line is-sm mb-2" style="width:55%;"></span><span class="cbt-skel cbt-skel-line is-lg" style="width:65%;"></span></div>
            <div class="col-6 col-lg-3"><span class="cbt-skel cbt-skel-line is-sm mb-2" style="width:45%;"></span><span class="cbt-skel cbt-skel-line is-lg" style="width:60%;"></span></div>
            <div class="col-6 col-lg-3"><span class="cbt-skel cbt-skel-line is-sm mb-2" style="width:52%;"></span><span class="cbt-skel cbt-skel-line is-lg" style="width:68%;"></span></div>
        </div>
    </div>
    <div class="row g-3">
        <div class="col-lg-8"><div class="cbt-skel-card"><span class="cbt-skel cbt-skel-block" style="height:180px;"></span></div></div>
        <div class="col-lg-4"><div class="cbt-skel-card"><span class="cbt-skel cbt-skel-block" style="height:180px;"></span></div></div>
    </div>
    <span class="visually-hidden">Mengambil data dari Cloudflare...</span>
</div>

<!-- Error Message -->
<div id="errorMessage" class="alert alert-danger an-alert d-none" role="alert">
    <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i> <span id="errorText">Terjadi kesalahan</span>
</div>

<?php endif; ?>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<?php if ($hasConfig): ?>
<script src="<?= base_url('vendor/chartjs/chart.umd.min.js') ?>"></script>
<script>
    let trafficChartInstance = null;
    let securityChartInstance = null;
    let lastAnalyticsData = null;

    document.addEventListener('DOMContentLoaded', function() {
        fetchAnalyticsData();

        const themeObserver = new MutationObserver((mutations) => {
            for (const m of mutations) {
                if (m.attributeName === 'data-theme' && lastAnalyticsData) {
                    renderDashboard(lastAnalyticsData);
                    break;
                }
            }
        });
        themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    });

    function colorWithAlpha(color, alpha) {
        const c = (color || '').trim();
        if (c.startsWith('#') && (c.length === 7 || c.length === 4)) {
            let hex = c.slice(1);
            if (hex.length === 3) hex = hex.split('').map(ch => ch + ch).join('');
            const r = parseInt(hex.slice(0, 2), 16);
            const g = parseInt(hex.slice(2, 4), 16);
            const b = parseInt(hex.slice(4, 6), 16);
            return `rgba(${r}, ${g}, ${b}, ${alpha})`;
        }
        const m = c.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)/i);
        if (m) return `rgba(${m[1]}, ${m[2]}, ${m[3]}, ${alpha})`;
        return c;
    }

    function fetchAnalyticsData() {
        const period = document.getElementById('periodSelector').value;
        const icon = document.getElementById('refreshIcon');

        icon.classList.add('an-spinning');
        document.getElementById('analyticsDashboard').style.display = 'none';
        document.getElementById('loadingSpinner').style.display = 'block';
        document.getElementById('errorMessage').classList.add('d-none');

        fetch(`<?= base_url('/admin/analytics/data') ?>?period=${encodeURIComponent(period)}`)
            .then(response => response.json())
            .then(data => {
                icon.classList.remove('an-spinning');
                if (data.status === 400 || data.status === 500) {
                    throw new Error(data.messages?.error || data.message || 'Gagal mengambil data');
                }

                lastAnalyticsData = data;
                renderDashboard(data);

                document.getElementById('loadingSpinner').style.display = 'none';
                document.getElementById('analyticsDashboard').style.display = 'block';
            })
            .catch(error => {
                icon.classList.remove('an-spinning');
                document.getElementById('loadingSpinner').style.display = 'none';
                document.getElementById('errorMessage').classList.remove('d-none');
                document.getElementById('errorText').textContent = error.message;
            });
    }

    function renderDashboard(data) {
        const totals = data.totals;
        const chartData = data.chart;

        const rootStyle = getComputedStyle(document.documentElement);
        const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        const accent = rootStyle.getPropertyValue('--brand-color').trim() || '#0e8a6b';
        const danger = rootStyle.getPropertyValue('--danger').trim() || '#d64550';
        const gridColor = rootStyle.getPropertyValue('--border-color').trim() || 'rgba(230,232,234,1)';
        const textPrimary = rootStyle.getPropertyValue('--text-primary').trim() || '#131517';
        const textTertiary = rootStyle.getPropertyValue('--text-tertiary').trim() || '#9aa0a8';
        const bgSurface = rootStyle.getPropertyValue('--bg-surface').trim() || '#ffffff';
        const monoFont = rootStyle.getPropertyValue('--mono').trim() || 'monospace';

        // Update Stats
        document.getElementById('stat-requests').textContent = Number(totals.requests || 0).toLocaleString();
        document.getElementById('stat-visits').textContent = Number(totals.pageViews || 0).toLocaleString();
        document.getElementById('stat-bandwidth').textContent = totals.bytesFormatted;
        document.getElementById('stat-threats').textContent = Number(totals.threats || 0).toLocaleString();

        // Render Traffic Chart
        const trafficCtx = document.getElementById("trafficChart").getContext('2d');
        if (trafficChartInstance) {
            trafficChartInstance.destroy();
        }

        trafficChartInstance = new Chart(trafficCtx, {
            type: 'line',
            data: {
                labels: chartData.labels,
                datasets: [{
                    label: "Requests",
                    tension: 0.35,
                    backgroundColor: colorWithAlpha(accent, isDark ? 0.16 : 0.09),
                    borderColor: accent,
                    borderWidth: 2,
                    pointRadius: 3,
                    pointBackgroundColor: accent,
                    pointBorderColor: bgSurface,
                    pointHoverRadius: 5,
                    pointHitRadius: 10,
                    pointBorderWidth: 1.5,
                    data: chartData.requests,
                    fill: true
                }]
            },
            options: {
                maintainAspectRatio: false,
                responsive: true,
                scales: {
                    x: {
                        grid: { display: false },
                        border: { color: gridColor },
                        ticks: { color: textTertiary, font: { family: monoFont, size: 11 } }
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: gridColor },
                        border: { display: false },
                        ticks: { color: textTertiary, font: { family: monoFont, size: 11 } }
                    }
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: isDark ? '#16191d' : 'rgba(19, 21, 23, 0.94)',
                        titleColor: '#eceef0',
                        bodyColor: '#eceef0',
                        borderColor: gridColor,
                        borderWidth: 1,
                        padding: 10,
                        cornerRadius: 8,
                        titleFont: { family: monoFont, size: 11 },
                        bodyFont: { family: monoFont, size: 12 }
                    }
                }
            }
        });

        // Render Security Chart
        const securityCtx = document.getElementById("securityChart").getContext('2d');
        if (securityChartInstance) {
            securityChartInstance.destroy();
        }

        const safeRequests = Math.max(0, Number(totals.requests || 0) - Number(totals.threats || 0));

        securityChartInstance = new Chart(securityCtx, {
            type: 'doughnut',
            data: {
                labels: ["Aman", "Ancaman"],
                datasets: [{
                    data: [safeRequests, Number(totals.threats || 0)],
                    backgroundColor: [accent, danger],
                    hoverOffset: 4,
                    borderWidth: 2,
                    borderColor: isDark ? (rootStyle.getPropertyValue('--bg-raised').trim() || '#16191d') : bgSurface
                }]
            },
            options: {
                maintainAspectRatio: false,
                cutout: '76%',
                animation: { animateRotate: true, duration: 750, easing: 'easeOutQuart' },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: isDark ? '#16191d' : 'rgba(19, 21, 23, 0.94)',
                        titleColor: '#eceef0',
                        bodyColor: '#eceef0',
                        borderColor: gridColor,
                        borderWidth: 1,
                        padding: 10,
                        cornerRadius: 8,
                        bodyFont: { family: monoFont, size: 12 }
                    }
                }
            }
        });
    }
</script>
<?php endif; ?>
<?= $this->endSection() ?>
