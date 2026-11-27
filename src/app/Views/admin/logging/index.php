<?= $this->extend('layouts/admin') ?>

<?= $this->section('page_title') ?>Logging & Aktivitas<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       LOGGING & AKTIVITAS — scoped tokens
       Spacing: 4 · 8 · 12 · 16 · 24 · 32
       Radius: micro 4px · control 8px · surface --log-r · pill
       ════════════════════════════════════════════════════════════ */
    .logpage {
        --s-1: 4px;  --s-2: 8px;  --s-3: 12px; --s-4: 16px; --s-5: 24px; --s-6: 32px;
        --log-r: var(--radius-lg, 20px);
        --log-ctl-r: 8px;
        --log-ctl-h: 36px;
        --log-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .logpage {
        --log-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .log-surface {
        background: var(--bg-surface);
        border-radius: var(--log-r);
        box-shadow: var(--log-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .log-surface { background: var(--bg-raised); }

    .log-label {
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
    .log-label i { font-size: 0.8125rem; line-height: 1; color: var(--text-secondary); }

    /* ── Toolbar filter konsentris ───────────────────────── */
    .log-toolbar {
        --tb-p: var(--s-3);
        padding: var(--tb-p);
        margin-bottom: var(--s-5);
    }
    .log-toolbar-form {
        display: flex;
        align-items: flex-end;
        gap: var(--s-3);
        flex-wrap: wrap;
    }
    .log-field { display: flex; flex-direction: column; gap: var(--s-1); min-width: 0; }
    .log-field-date { flex: 0 1 176px; }
    .log-field-search { flex: 1 1 240px; }
    .log-field label {
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-secondary);
        margin: 0;
    }
    .log-toolbar .form-control {
        height: var(--log-ctl-h);
        padding: 0 var(--s-3);
        border-radius: max(0px, calc(var(--log-r) - var(--tb-p)));
        font-size: 0.875rem;
        background: var(--bg-raised);
        border-color: var(--border-color);
    }
    [data-theme="dark"] .log-toolbar .form-control { background: var(--bg-body); }
    .log-toolbar input[type="date"] {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
    }
    .log-toolbar-actions { display: flex; align-items: center; gap: var(--s-2); }
    .log-toolbar-actions .btn {
        height: var(--log-ctl-h);
        border-radius: max(0px, calc(var(--log-r) - var(--tb-p)));
        display: inline-flex;
        align-items: center;
        gap: var(--s-2);
        padding-inline: var(--s-3);
        font-size: 0.8125rem;
    }

    /* ── Topologi asimetris 8fr + 4fr ───────────────────── */
    .log-grid {
        display: grid;
        grid-template-columns: minmax(0, 8fr) minmax(min(100%, 280px), 4fr);
        gap: var(--s-5);
        align-items: start;
    }
    @media (max-width: 991.98px) {
        .log-grid { grid-template-columns: minmax(0, 1fr); }
    }

    .log-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        min-height: 60px;
        padding: var(--s-3) var(--s-5);
        border-bottom: 1px solid var(--border-color);
    }
    .log-title {
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        letter-spacing: -0.015em;
        color: var(--text-primary);
        margin: var(--s-1) 0 0;
        text-wrap: balance;
    }

    /* ── Tabel log operasional kompak ───────────────────── */
    .log-table { margin: 0; }
    .log-table thead th {
        padding: 10px var(--s-4);
        font-size: 0.6875rem;
        letter-spacing: 0.06em;
        background: var(--bg-raised) !important;
    }
    [data-theme="dark"] .log-table thead th { background: var(--bg-soft) !important; }
    .log-table td { padding: 10px var(--s-4); }
    .log-table th:first-child, .log-table td:first-child { padding-left: var(--s-5); }
    .log-table th:last-child, .log-table td:last-child { padding-right: var(--s-5); }

    .log-time-date {
        display: block;
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        line-height: 1.3;
        color: var(--text-secondary);
        white-space: nowrap;
    }
    .log-time-hour {
        display: block;
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.6875rem;
        line-height: 1.3;
        color: var(--text-tertiary);
    }

    .log-who { display: flex; align-items: center; gap: var(--s-3); min-width: 0; }
    .log-who .avatar-tile { width: 32px; height: 32px; border-radius: var(--log-ctl-r); font-size: 0.8125rem; }
    .log-who-name { font-size: 0.875rem; font-weight: 600; line-height: 1.3; color: var(--text-primary); }
    .log-who-role {
        font-family: var(--mono);
        font-size: 0.6875rem;
        line-height: 1.3;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--text-tertiary);
    }

    /* Aksi rutin netral; semantik hanya untuk sinyal risiko/error */
    .act-tag {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 24px;
        padding-inline: var(--s-2);
        border: 1px solid var(--border-color);
        border-radius: 6px;
        background: var(--bg-soft);
        font-family: var(--mono);
        font-size: 0.75rem;
        font-weight: 500;
        line-height: 1;
        color: var(--text-secondary);
        white-space: nowrap;
    }
    .act-tag .act-dot { width: 5px; height: 5px; border-radius: 50%; background: var(--text-tertiary); flex: 0 0 auto; }
    .act-tag.is-danger { background: var(--danger-soft); border-color: transparent; color: var(--danger); }
    .act-tag.is-danger .act-dot { background: var(--danger); }
    .act-tag.is-warn { background: var(--warn-soft); border-color: transparent; color: var(--warn); }
    .act-tag.is-warn .act-dot { background: var(--warn); }

    .log-desc {
        display: inline-block;
        max-width: 280px;
        font-size: 0.8125rem;
        line-height: 1.4;
        color: var(--text-secondary);
    }
    .log-ip {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        color: var(--text-tertiary);
        white-space: nowrap;
    }

    .log-foot {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        padding: var(--s-3) var(--s-5);
        border-top: 1px solid var(--border-color);
    }
    .log-foot .pagination { margin: 0; }
    .log-foot .page-link {
        font-variant-numeric: tabular-nums;
        min-width: 32px;
        text-align: center;
        border-radius: var(--log-ctl-r) !important;
    }

    /* ── Panel User Online (kanan) ──────────────────────── */
    .log-online-list { max-height: 480px; overflow-y: auto; }
    .log-online-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        padding: var(--s-3) var(--s-5);
    }
    .log-online-row + .log-online-row { border-top: 1px solid var(--border-color); }
    .log-online-who { display: flex; align-items: center; gap: var(--s-3); min-width: 0; }
    .log-online-who .avatar-tile { width: 32px; height: 32px; border-radius: var(--log-ctl-r); font-size: 0.8125rem; }
    .log-online-name {
        font-size: 0.875rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-primary);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .log-online-role {
        font-family: var(--mono);
        font-size: 0.6875rem;
        color: var(--text-tertiary);
    }
    .log-online-meta { text-align: right; flex: 0 0 auto; }
    .log-online-time {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.6875rem;
        color: var(--text-tertiary);
        margin-top: var(--s-1);
    }
    .live-orb { position: relative; }
    .live-orb::after {
        content: "";
        position: absolute; inset: -4px;
        border-radius: 50%;
        border: 1px solid var(--ok);
        opacity: 0;
        animation: orb 2.6s ease-out infinite;
    }
    @keyframes orb {
        0% { transform: scale(0.5); opacity: 0.7; }
        100% { transform: scale(1.6); opacity: 0; }
    }
    .log-online-foot {
        padding: var(--s-3) var(--s-5);
        border-top: 1px solid var(--border-color);
        background: var(--bg-raised);
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        color: var(--text-tertiary);
    }
    [data-theme="dark"] .log-online-foot { background: var(--bg-soft); }

    /* Modal export konsentris */
    .logpage .modal-content { --m-r: 20px; --m-p: 20px; border-radius: var(--m-r); }
    .logpage .modal-header,
    .logpage .modal-body,
    .logpage .modal-footer { padding-inline: var(--m-p); }
    .logpage .modal-body .form-control { border-radius: var(--log-ctl-r); height: var(--log-ctl-h); }
    .logpage .modal-body input[type="date"] { font-family: var(--mono); font-variant-numeric: tabular-nums; }
    .logpage .form-check-input { width: 16px; height: 16px; border-radius: 4px; cursor: pointer; }
    [data-theme="dark"] .logpage .form-check-input:not(:checked) { background-color: var(--bg-body); border-color: var(--border-strong); }

    @media (max-width: 767.98px) {
        .log-head, .log-foot, .log-online-row, .log-online-foot { padding-inline: var(--s-4); }
        .log-table th:first-child, .log-table td:first-child { padding-left: var(--s-4); }
        .log-table th:last-child, .log-table td:last-child { padding-right: var(--s-4); }
        .log-field-date { flex: 1 1 140px; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="logpage">

<!-- Page Head -->
<div class="page-head rise">
    <div>
        <div class="eyebrow">Audit Trail · Realtime</div>
        <h1>Logging &amp; Aktivitas</h1>
        <p class="sub">Jejak aktivitas pengguna, sesi online, dan export riwayat ke .xls.</p>
    </div>
    <div class="actions">
        <button type="button" class="btn btn-accent btn-sm" data-bs-toggle="modal" data-bs-target="#exportModal">
            <i class="bi bi-file-earmark-spreadsheet me-1" aria-hidden="true"></i> Unduh .xls
        </button>
    </div>
</div>

<!-- Filter Toolbar -->
<div class="log-surface log-toolbar rise" style="--d:60ms">
    <form method="GET" action="<?= base_url('/admin/logging') ?>" class="log-toolbar-form">
        <div class="log-field log-field-date">
            <label for="logFilterFrom">Dari Tanggal</label>
            <input id="logFilterFrom" type="date" name="from" value="<?= esc($dateFrom) ?>" class="form-control">
        </div>
        <div class="log-field log-field-date">
            <label for="logFilterTo">Sampai Tanggal</label>
            <input id="logFilterTo" type="date" name="to" value="<?= esc($dateTo) ?>" class="form-control">
        </div>
        <div class="log-field log-field-search">
            <label for="logFilterSearch">Cari</label>
            <input id="logFilterSearch" type="text" name="search" value="<?= esc($search) ?>" class="form-control" placeholder="Nama, username, aksi, deskripsi...">
        </div>
        <div class="log-toolbar-actions">
            <button type="submit" class="btn btn-ghost">
                <i class="bi bi-funnel" aria-hidden="true"></i> Terapkan
            </button>
            <a href="<?= base_url('/admin/logging') ?>" class="btn btn-link text-decoration-none" style="color: var(--text-secondary);">
                Reset
            </a>
        </div>
    </form>
</div>

<!-- Asymmetric: activity table (8fr) + realtime online (4fr) -->
<div class="log-grid">
    <section class="log-surface rise" style="--d:120ms" aria-labelledby="activityLogTitle">
        <header class="log-head">
            <div>
                <div class="log-label"><i class="bi bi-list-check" aria-hidden="true"></i> Riwayat</div>
                <h2 class="log-title" id="activityLogTitle">Aktivitas Terkini</h2>
            </div>
            <?php if (($dateFrom !== '' || $dateTo !== '' || $search !== '') && !empty($activities)): ?>
                <span class="chip ghost"><i class="bi bi-funnel" aria-hidden="true"></i> Filter aktif</span>
            <?php endif; ?>
        </header>

        <div class="table-responsive" style="border-radius: 0;">
            <table class="table table-hover align-middle log-table">
                <thead>
                    <tr>
                        <th scope="col">Waktu</th>
                        <th scope="col">Pengguna</th>
                        <th scope="col">Aksi</th>
                        <th scope="col" class="d-none d-lg-table-cell">Detail</th>
                        <th scope="col" class="d-none d-md-table-cell">IP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($activities)): ?>
                        <tr>
                            <td colspan="5">
                                <div class="empty">
                                    <div class="empty-icon"><i class="bi bi-clock-history" aria-hidden="true"></i></div>
                                    <h6>Tidak ada aktivitas</h6>
                                    <p>Tidak ada data pada rentang &amp; pencarian ini. Ubah filter atau coba rentang waktu lain.</p>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($activities as $act):
                            $actionStr = strtolower((string) ($act->action ?? ''));
                            $actionTone = '';
                            if ($actionStr !== '') {
                                if (preg_match('/ban|delete|hapus|fail|gagal|block|suspend|lock|error/', $actionStr)) {
                                    $actionTone = 'is-danger';
                                } elseif (preg_match('/reset|warn|strike|pause|release/', $actionStr)) {
                                    $actionTone = 'is-warn';
                                }
                            }
                        ?>
                            <tr>
                                <td>
                                    <span class="log-time-date"><?= esc(date('d M Y', strtotime($act->created_at))) ?></span>
                                    <span class="log-time-hour"><?= esc(date('H:i:s', strtotime($act->created_at))) ?></span>
                                </td>
                                <td>
                                    <div class="log-who">
                                        <div class="avatar-tile ink"><?= esc(strtoupper(substr(($act->firstname ?? $act->username ?? 'S'), 0, 1))) ?></div>
                                        <div class="min-w-0">
                                            <div class="log-who-name text-truncate"><?= esc(trim(($act->firstname ?? '') . ' ' . ($act->lastname ?? '')) ?: ($act->username ?? 'System')) ?></div>
                                            <div class="log-who-role"><?= esc($act->role ?? 'sistem') ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="act-tag <?= $actionTone ?>">
                                        <span class="act-dot" aria-hidden="true"></span>
                                        <?= esc($act->action ?? '-') ?>
                                    </span>
                                </td>
                                <td class="d-none d-lg-table-cell" style="max-width: 300px;">
                                    <span class="log-desc text-truncate" title="<?= esc($act->description ?? '') ?>"><?= esc($act->description ?? '-') ?></span>
                                </td>
                                <td class="d-none d-md-table-cell">
                                    <span class="log-ip"><?= esc($act->ip_address ?? '-') ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($pager): ?>
        <footer class="log-foot">
            <?= $pager->links('default', 'bootstrap_pagination') ?>
        </footer>
        <?php endif; ?>
    </section>

    <aside class="log-surface rise" style="--d:180ms" aria-labelledby="onlineUsersTitle">
        <header class="log-head">
            <div>
                <div class="log-label"><i class="bi bi-activity" aria-hidden="true"></i> Realtime</div>
                <h2 class="log-title" id="onlineUsersTitle">User Online</h2>
            </div>
            <span class="chip ok"><span class="dot breathe" aria-hidden="true"></span> Live</span>
        </header>

        <?php if (!empty($onlineUsers)): ?>
            <div class="log-online-list">
                <?php foreach ($onlineUsers as $ou): ?>
                <div class="log-online-row">
                    <div class="log-online-who">
                        <div class="avatar-tile moss"><?= esc(strtoupper(substr($ou['firstname'] ?? $ou['username'], 0, 1))) ?></div>
                        <div class="min-w-0">
                            <div class="log-online-name"><?= esc($ou['firstname'] ?? $ou['username']) ?></div>
                            <div class="log-online-role"><?= esc(ucfirst($ou['role'])) ?></div>
                        </div>
                    </div>
                    <div class="log-online-meta">
                        <span class="live-orb d-inline-block" style="width:8px;height:8px;border-radius:50%;background:var(--ok);" aria-hidden="true"></span>
                        <div class="log-online-time"><?= date('H:i', strtotime($ou['last_active_at'])) ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <footer class="log-online-foot">
                <?= count($onlineUsers) ?> sesi aktif · 5 menit terakhir
            </footer>
        <?php else: ?>
            <div class="empty">
                <div class="empty-icon"><i class="bi bi-moon-stars" aria-hidden="true"></i></div>
                <h6>Tidak ada sesi aktif</h6>
                <p>Belum ada user yang sedang online. Saat peserta masuk, mereka akan muncul di panel ini secara real-time.</p>
            </div>
        <?php endif; ?>
    </aside>
</div>

<!-- Export Modal -->
<div class="modal fade" id="exportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="<?= base_url('/admin/logging/export') ?>">
                <?= csrf_field() ?>
                <div class="modal-header">
                    <h5 class="modal-title fw-bold"><i class="bi bi-file-earmark-spreadsheet me-2 text-primary" aria-hidden="true"></i>Unduh Log Aktivitas (.xls)</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3 mb-1">
                        <div class="col-md-6">
                            <label for="exportFrom" class="form-label small fw-semibold">Dari Tanggal</label>
                            <input id="exportFrom" type="date" name="from" value="<?= esc($dateFrom) ?>" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label for="exportTo" class="form-label small fw-semibold">Sampai Tanggal</label>
                            <input id="exportTo" type="date" name="to" value="<?= esc($dateTo) ?>" class="form-control">
                        </div>
                        <div class="col-12">
                            <label for="exportSearch" class="form-label small fw-semibold">Cari (opsional)</label>
                            <input id="exportSearch" type="text" name="search" value="<?= esc($search) ?>" class="form-control" placeholder="Nama, username, aksi, deskripsi...">
                        </div>
                    </div>

                    <div class="mt-4">
                        <div class="form-label small fw-semibold mb-2">Pilih Kolom Data</div>
                        <div class="row g-2">
                            <div class="col-6 col-md-4"><div class="form-check"><input class="form-check-input" type="checkbox" name="fields[]" value="waktu" id="f_waktu" checked><label class="form-check-label small" for="f_waktu">Waktu</label></div></div>
                            <div class="col-6 col-md-4"><div class="form-check"><input class="form-check-input" type="checkbox" name="fields[]" value="user" id="f_user" checked><label class="form-check-label small" for="f_user">Nama</label></div></div>
                            <div class="col-6 col-md-4"><div class="form-check"><input class="form-check-input" type="checkbox" name="fields[]" value="username" id="f_username" checked><label class="form-check-label small" for="f_username">Username</label></div></div>
                            <div class="col-6 col-md-4"><div class="form-check"><input class="form-check-input" type="checkbox" name="fields[]" value="role" id="f_role" checked><label class="form-check-label small" for="f_role">Role</label></div></div>
                            <div class="col-6 col-md-4"><div class="form-check"><input class="form-check-input" type="checkbox" name="fields[]" value="aksi" id="f_aksi" checked><label class="form-check-label small" for="f_aksi">Aksi</label></div></div>
                            <div class="col-6 col-md-4"><div class="form-check"><input class="form-check-input" type="checkbox" name="fields[]" value="deskripsi" id="f_deskripsi" checked><label class="form-check-label small" for="f_deskripsi">Deskripsi</label></div></div>
                            <div class="col-6 col-md-4"><div class="form-check"><input class="form-check-input" type="checkbox" name="fields[]" value="entitas" id="f_entitas" checked><label class="form-check-label small" for="f_entitas">Entitas</label></div></div>
                            <div class="col-6 col-md-4"><div class="form-check"><input class="form-check-input" type="checkbox" name="fields[]" value="ip" id="f_ip" checked><label class="form-check-label small" for="f_ip">IP Address</label></div></div>
                            <div class="col-6 col-md-4"><div class="form-check"><input class="form-check-input" type="checkbox" name="fields[]" value="user_agent" id="f_user_agent"><label class="form-check-label small" for="f_user_agent">User Agent</label></div></div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-ghost btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-accent btn-sm">
                        <i class="bi bi-download me-1" aria-hidden="true"></i> Download .xls
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

</div>
<?= $this->endSection() ?>
