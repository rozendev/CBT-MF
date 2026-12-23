<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Intruder - Monitoring Honeypot<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       INTRUDERS — scoped tokens (honeypot monitoring)
       Spacing: 4 · 8 · 12 · 16 · 24 · 32
       Radius: micro 4px · control 8px · surface --in-r · pill
       ════════════════════════════════════════════════════════════ */
    .intr {
        --s-1: 4px;  --s-2: 8px;  --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --in-r: var(--radius-lg, 20px);
        --in-ctl-r: 8px;
        --in-ctl-h: 36px;
        --in-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .intr {
        --in-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .in-surface {
        background: var(--bg-surface);
        border-radius: var(--in-r);
        box-shadow: var(--in-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .in-surface { background: var(--bg-raised); }

    .in-label {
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
    .in-label i { font-size: 0.8125rem; line-height: 1; color: var(--text-secondary); }
    .in-label.is-alert i { color: var(--danger); }

    /* ── Hairline stat strip (menggantikan 3 kartu terpisah) ── */
    .in-statgrid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        margin-bottom: var(--s-5);
    }
    .in-stat { padding: var(--s-4) var(--s-5); min-width: 0; }
    .in-stat + .in-stat { border-left: 1px solid var(--border-color); }
    .in-stat-val {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: clamp(1.5rem, 2.2vw, 1.875rem);
        font-weight: 600;
        line-height: 1.15;
        letter-spacing: -0.03em;
        color: var(--text-primary);
        margin-top: var(--s-2);
    }
    .in-stat-val.is-alert { color: var(--danger); }
    @media (max-width: 767.98px) {
        .in-statgrid { grid-template-columns: minmax(0, 1fr); }
        .in-stat { padding: var(--s-4); }
        .in-stat + .in-stat { border-left: none; border-top: 1px solid var(--border-color); }
    }

    /* ── Toolbar filter konsentris ───────────────────────── */
    .in-toolbar {
        --tb-p: var(--s-3);
        padding: var(--tb-p);
        margin-bottom: var(--s-5);
    }
    .in-toolbar-form {
        display: flex;
        align-items: flex-end;
        gap: var(--s-3);
        flex-wrap: wrap;
    }
    .in-field { display: flex; flex-direction: column; gap: var(--s-1); min-width: 0; }
    .in-field-date { flex: 0 1 176px; }
    .in-field-search { flex: 1 1 240px; }
    .in-field label {
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-secondary);
        margin: 0;
    }
    .in-toolbar .form-control {
        height: var(--in-ctl-h);
        padding: 0 var(--s-3);
        border-radius: max(0px, calc(var(--in-r) - var(--tb-p)));
        font-size: 0.875rem;
        background: var(--bg-raised);
        border-color: var(--border-color);
    }
    [data-theme="dark"] .in-toolbar .form-control { background: var(--bg-body); }
    .in-toolbar input[type="date"] {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
    }
    .in-toolbar-actions { display: flex; align-items: center; gap: var(--s-2); }
    .in-toolbar-actions .btn {
        height: var(--in-ctl-h);
        border-radius: max(0px, calc(var(--in-r) - var(--tb-p)));
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        padding-inline: var(--s-3);
        font-size: 0.8125rem;
    }

    /* ── List header & compact table ────────────────────── */
    .in-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        min-height: 60px;
        padding: var(--s-3) var(--s-5);
        border-bottom: 1px solid var(--border-color);
    }
    .in-title {
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        letter-spacing: -0.015em;
        color: var(--text-primary);
        margin: var(--s-1) 0 0;
        text-wrap: balance;
    }

    .in-table { margin: 0; }
    .in-table thead th {
        padding: 10px var(--s-4);
        font-size: 0.6875rem;
        letter-spacing: 0.06em;
        background: var(--bg-raised) !important;
    }
    [data-theme="dark"] .in-table thead th { background: var(--bg-soft) !important; }
    .in-table td { padding: 10px var(--s-4); }
    .in-table th:first-child, .in-table td:first-child { padding-left: var(--s-5); }
    .in-table th:last-child, .in-table td:last-child { padding-right: var(--s-5); }

    .in-mono {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
    }
    .in-time-date { display: block; font-size: 0.75rem; line-height: 1.3; color: var(--text-secondary); white-space: nowrap; }
    .in-time-hour { display: block; font-size: 0.6875rem; line-height: 1.3; color: var(--text-tertiary); }

    .thumb {
        width: 44px;
        height: 44px;
        flex: 0 0 auto;
        padding: 0;
        border-radius: var(--in-ctl-r);
        overflow: clip;
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        color: var(--text-tertiary);
        font-size: 1rem;
    }
    button.thumb { cursor: zoom-in; transition: border-color 0.15s var(--ease), transform 0.15s var(--ease); }
    button.thumb:hover { border-color: var(--brand-color); }
    button.thumb:focus-visible { outline: 2px solid var(--brand-ring); outline-offset: 2px; }
    .thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }

    .maps-link {
        display: inline-flex;
        align-items: center;
        gap: var(--s-1);
        color: var(--brand-color);
        text-decoration: none;
        font-size: 0.75rem;
        font-weight: 500;
        margin-top: 2px;
    }
    .maps-link:hover { text-decoration: underline; color: var(--brand-strong); }

    /* Tag teknis netral (resolusi layar, dll) */
    .in-tag {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        height: 22px;
        padding-inline: var(--s-2);
        border: 1px solid var(--border-color);
        border-radius: 4px;
        background: var(--bg-soft);
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.6875rem;
        line-height: 1;
        color: var(--text-secondary);
        white-space: nowrap;
    }

    .in-foot {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        padding: var(--s-3) var(--s-5);
        border-top: 1px solid var(--border-color);
    }
    .in-foot .pagination { margin: 0; }
    .in-foot .page-link {
        font-variant-numeric: tabular-nums;
        min-width: 32px;
        text-align: center;
        border-radius: var(--in-ctl-r) !important;
    }

    /* Modal detail foto konsentris */
    .intr .modal-content { --m-r: 20px; --m-p: 20px; border-radius: var(--m-r); }
    .intr .modal-header, .intr .modal-body, .intr .modal-footer { padding-inline: var(--m-p); }
    .in-modal-photo {
        width: 100%;
        max-height: 420px;
        object-fit: contain;
        border-radius: var(--in-ctl-r);
        background: var(--bg-soft);
        border: 1px solid var(--border-color);
        display: block;
    }
    .in-meta-table { font-size: 0.8125rem; margin: 0; }
    .in-meta-table td { padding: var(--s-2) var(--s-2); }

    @media (max-width: 767.98px) {
        .in-head, .in-foot { padding-inline: var(--s-4); }
        .in-table th:first-child, .in-table td:first-child { padding-left: var(--s-4); }
        .in-table th:last-child, .in-table td:last-child { padding-right: var(--s-4); }
        .in-field-date { flex: 1 1 140px; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="intr">

<!-- Page Head -->
<div class="page-head rise">
    <div>
        <div class="eyebrow">Honeypot · 403/404 Detection</div>
        <h1>Intruder</h1>
        <p class="sub">Percobaan akses ilegal yang menjebak halaman dekoy: foto, lokasi, dan identitas perangkat.</p>
    </div>
    <div class="actions">
        <a href="<?= base_url('/admin/logging') ?>" class="btn btn-ghost btn-sm">
            <i class="bi bi-journal-richtext me-1" aria-hidden="true"></i> Logging &amp; Aktivitas
        </a>
    </div>
</div>

<!-- Stats: hairline-divided strip -->
<div class="in-surface in-statgrid rise" style="--d:40ms">
    <div class="in-stat">
        <div class="in-label"><i class="bi bi-bug" aria-hidden="true"></i> Total Percobaan</div>
        <div class="in-stat-val"><?= number_format($stats['total']) ?></div>
    </div>
    <div class="in-stat">
        <div class="in-label <?= ((int) $stats['today'] > 0) ? 'is-alert' : '' ?>"><i class="bi bi-calendar-event" aria-hidden="true"></i> Hari Ini</div>
        <div class="in-stat-val <?= ((int) $stats['today'] > 0) ? 'is-alert' : '' ?>"><?= number_format($stats['today']) ?></div>
    </div>
    <div class="in-stat">
        <div class="in-label"><i class="bi bi-camera" aria-hidden="true"></i> Dengan Foto</div>
        <div class="in-stat-val"><?= number_format($stats['photo']) ?></div>
    </div>
</div>

<!-- Filter Toolbar -->
<div class="in-surface in-toolbar rise" style="--d:60ms">
    <form method="GET" action="<?= base_url('/admin/logging/intruders') ?>" class="in-toolbar-form">
        <div class="in-field in-field-date">
            <label for="inFilterFrom">Dari Tanggal</label>
            <input id="inFilterFrom" type="date" name="from" value="<?= esc($dateFrom) ?>" class="form-control">
        </div>
        <div class="in-field in-field-date">
            <label for="inFilterTo">Sampai Tanggal</label>
            <input id="inFilterTo" type="date" name="to" value="<?= esc($dateTo) ?>" class="form-control">
        </div>
        <div class="in-field in-field-search">
            <label for="inFilterSearch">Cari</label>
            <input id="inFilterSearch" type="text" name="search" value="<?= esc($search) ?>" class="form-control" placeholder="IP, user-agent, platform, URL yang dicoba...">
        </div>
        <div class="in-toolbar-actions">
            <button type="submit" class="btn btn-accent">
                <i class="bi bi-funnel" aria-hidden="true"></i> Terapkan
            </button>
            <a href="<?= base_url('/admin/logging/intruders') ?>" class="btn btn-link text-decoration-none" style="color: var(--text-secondary);">
                Reset
            </a>
        </div>
    </form>
</div>

<!-- Table -->
<section class="in-surface rise" style="--d:120ms" aria-labelledby="intruderTableTitle">
    <header class="in-head">
        <div>
            <div class="in-label"><i class="bi bi-shield-exclamation" aria-hidden="true"></i> Deteksi</div>
            <h2 class="in-title" id="intruderTableTitle">Laporan Intruder</h2>
        </div>
        <?php if (($dateFrom !== '' || $dateTo !== '' || $search !== '') && !empty($reports)): ?>
            <span class="chip ghost"><i class="bi bi-funnel" aria-hidden="true"></i> Filter aktif</span>
        <?php endif; ?>
    </header>

    <div class="table-responsive" style="border-radius: 0;">
        <table class="table table-hover align-middle in-table">
            <thead>
                <tr>
                    <th scope="col">Waktu</th>
                    <th scope="col">Foto</th>
                    <th scope="col">IP</th>
                    <th scope="col">Lokasi</th>
                    <th scope="col" class="d-none d-lg-table-cell">URL Dicoba</th>
                    <th scope="col" class="d-none d-md-table-cell">Perangkat</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($reports)): ?>
                    <tr>
                        <td colspan="6">
                            <div class="empty">
                                <div class="empty-icon"><i class="bi bi-shield-check" aria-hidden="true"></i></div>
                                <h6>Belum ada intruder</h6>
                                <p>Tidak ada laporan pada rentang &amp; pencarian ini. Honeypot masih bekerja diam-diam.</p>
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($reports as $r): ?>
                        <tr>
                            <td>
                                <span class="in-mono in-time-date"><?= esc(date('d M Y', strtotime($r->created_at))) ?></span>
                                <span class="in-mono in-time-hour"><?= esc(date('H:i:s', strtotime($r->created_at))) ?></span>
                            </td>
                            <td>
                                <?php if (!empty($r->photo_path)): ?>
                                    <button type="button" class="thumb" data-bs-toggle="modal" data-bs-target="#photoModal" data-photo="<?= esc(base_url('uploads/intruder/' . $r->photo_path)) ?>" data-ip="<?= esc($r->ip_address ?? '-') ?>" data-time="<?= esc(date('d M Y H:i:s', strtotime($r->created_at))) ?>" data-lat="<?= esc($r->latitude ?? '') ?>" data-lng="<?= esc($r->longitude ?? '') ?>" data-ua="<?= esc($r->user_agent ?? '') ?>" data-uri="<?= esc($r->requested_uri ?? '') ?>" data-screen="<?= esc($r->screen ?? '') ?>" title="Lihat detail foto" aria-label="Lihat detail foto intruder">
                                        <img src="<?= esc(base_url('uploads/intruder/' . $r->photo_path)) ?>" alt="Intruder photo">
                                    </button>
                                <?php else: ?>
                                    <div class="thumb" title="Tidak ada foto"><i class="bi bi-person-slash" aria-hidden="true"></i></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="in-mono" style="font-size:0.75rem; color: var(--text-primary);"><?= esc($r->ip_address ?? '-') ?></span>
                                <div class="in-mono" style="font-size:0.6875rem; color: var(--text-tertiary);"><?= esc($r->platform ?? '-') ?></div>
                            </td>
                            <td>
                                <?php if ($r->latitude !== null && $r->longitude !== null): ?>
                                    <span class="in-mono" style="font-size:0.75rem; color: var(--text-secondary); white-space:nowrap;"><?= esc(number_format((float) $r->latitude, 5, '.', '')) ?>, <?= esc(number_format((float) $r->longitude, 5, '.', '')) ?></span>
                                    <div>
                                        <a class="maps-link" href="https://www.google.com/maps?q=<?= esc((float) $r->latitude) ?>,<?= esc((float) $r->longitude) ?>" target="_blank" rel="noopener">
                                            <i class="bi bi-geo-alt" aria-hidden="true"></i>Buka di Google Maps
                                        </a>
                                    </div>
                                    <?php if ($r->accuracy !== null): ?>
                                        <span class="in-mono" style="font-size:0.6875rem; color: var(--text-tertiary);">akurasi ±<?= esc((int) $r->accuracy) ?> m</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="in-mono" style="font-size:0.75rem; color: var(--text-tertiary);">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="d-none d-lg-table-cell" style="color: var(--text-secondary); max-width: 260px;">
                                <span class="d-inline-block text-truncate in-mono" style="max-width: 240px; font-size:0.75rem;" title="<?= esc($r->requested_uri ?? '') ?>"><?= esc($r->requested_uri ?? '-') ?></span>
                            </td>
                            <td class="d-none d-md-table-cell">
                                <span class="d-inline-block text-truncate" style="max-width: 180px; font-size:0.75rem; color: var(--text-tertiary);" title="<?= esc($r->user_agent ?? '') ?>"><?= esc($r->user_agent ?? '-') ?></span>
                                <?php if (!empty($r->screen)): ?>
                                    <div class="mt-1">
                                        <span class="in-tag"><i class="bi bi-display" aria-hidden="true"></i> <?= esc($r->screen) ?></span>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($pager): ?>
    <footer class="in-foot">
        <?= $pager->links('default', 'bootstrap_pagination') ?>
    </footer>
    <?php endif; ?>
</section>

<!-- Photo Detail Modal -->
<div class="modal fade" id="photoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-person-bounding-box me-2 text-primary" aria-hidden="true"></i>Detail Intruder</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="row g-4 align-items-start">
                    <div class="col-md-7">
                        <img id="m-photo" src="" alt="Foto intruder" class="in-modal-photo">
                        <div class="mt-3 d-flex flex-wrap align-items-center gap-2">
                            <a id="m-maps" href="#" target="_blank" rel="noopener" class="btn btn-ghost btn-sm"><i class="bi bi-geo-alt me-1" aria-hidden="true"></i>Lokasi di Google Maps</a>
                            <span class="in-tag" id="m-screen"><i class="bi bi-display" aria-hidden="true"></i> <span id="m-screen-text">-</span></span>
                        </div>
                    </div>
                    <div class="col-md-5">
                        <table class="table table-sm align-middle in-meta-table">
                            <tbody>
                                <tr><td class="text-secondary" style="width:36%;">Waktu</td><td class="in-mono" id="m-time">-</td></tr>
                                <tr><td class="text-secondary">IP Address</td><td class="in-mono" id="m-ip">-</td></tr>
                                <tr><td class="text-secondary">Koordinat</td><td class="in-mono" id="m-coord">-</td></tr>
                                <tr><td class="text-secondary">URL Dicoba</td><td class="in-mono text-truncate" id="m-uri" style="max-width:220px;">-</td></tr>
                                <tr><td class="text-secondary">User Agent</td><td class="in-mono" id="m-ua" style="font-size:0.75rem; word-break:break-word;">-</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-ghost btn-sm" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var modal = document.getElementById('photoModal');
    if (!modal) return;
    modal.addEventListener('show.bs.modal', function (e) {
        var el = e.relatedTarget;
        if (!el) return;
        document.getElementById('m-photo').src = el.dataset.photo || '';
        document.getElementById('m-time').textContent = el.dataset.time || '-';
        document.getElementById('m-ip').textContent = el.dataset.ip || '-';
        document.getElementById('m-ua').textContent = el.dataset.ua || '-';
        document.getElementById('m-uri').textContent = el.dataset.uri || '-';
        // textContent, bukan innerHTML: dataset mengembalikan nilai yang sudah
        // di-decode dari HTML entity, jadi esc() di atribut tidak menolong di sini.
        document.getElementById('m-screen-text').textContent = el.dataset.screen || '-';
        var lat = el.dataset.lat, lng = el.dataset.lng;
        var coordEl = document.getElementById('m-coord');
        var mapsEl = document.getElementById('m-maps');
        if (lat && lng) {
            coordEl.textContent = lat + ', ' + lng;
            mapsEl.style.display = '';
            mapsEl.href = 'https://www.google.com/maps?q=' + lat + ',' + lng;
        } else {
            coordEl.textContent = '-';
            mapsEl.style.display = 'none';
        }
    });
});
</script>
<?= $this->endSection() ?>