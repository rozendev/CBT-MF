<?= $this->extend('layouts/admin') ?>
<?= $this->section('page_title') ?>Monitoring EXAMBRO Real-Time<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       KIOSK LIVE — high-frequency operational monitoring
       Spacing: 4 · 8 · 12 · 16 · 24 · 32
       Concentric radii: surface --kl-r (20px) -> toolbar 8px -> seg 12px -> btn 9px
       ════════════════════════════════════════════════════════════ */
    .kiosk-live {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px;
        --kl-r: var(--radius-lg, 20px);
        --kl-ctl-r: 8px;
        --kl-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .kiosk-live {
        --kl-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .kiosk-live .kl-mono {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
    }
    .kiosk-live .stat-value,
    .kiosk-live .stat-meta {
        font-variant-numeric: tabular-nums;
    }

    .kiosk-live .kl-surface {
        background: var(--bg-surface);
        border-radius: var(--kl-r);
        box-shadow: var(--kl-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .kiosk-live .kl-surface { background: var(--bg-raised); }

    /* Banners */
    .kiosk-live .kl-banner {
        border-radius: var(--kl-r);
        padding: var(--s-3) var(--s-4);
        margin-bottom: var(--s-4);
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        font-size: 0.875rem;
        border: 1px solid var(--border-color);
    }
    .kiosk-live .kl-banner.is-warn {
        background: var(--warn-soft);
        color: var(--text-primary);
        border-color: color-mix(in srgb, var(--warn) 30%, transparent);
    }
    .kiosk-live .kl-banner.is-danger,
    .kiosk-live .kiosk-outage-banner {
        background: var(--danger-soft);
        color: var(--text-primary);
        border-color: color-mix(in srgb, var(--danger) 30%, transparent);
        border-left: 4px solid var(--danger);
    }
    .kiosk-live .kl-banner.is-ok {
        background: var(--ok-soft);
        color: var(--ok);
        border-color: color-mix(in srgb, var(--ok) 30%, transparent);
    }
    .kiosk-live .kl-banner.is-err {
        background: var(--danger-soft);
        color: var(--danger);
        border-color: color-mix(in srgb, var(--danger) 30%, transparent);
    }

    /* Test selector */
    .kiosk-live .kl-test-select {
        height: 36px;
        min-width: 240px;
        max-width: 100%;
        border-radius: var(--kl-ctl-r);
        font-size: 0.875rem;
        background-color: var(--bg-surface);
        border-color: var(--border-color);
        color: var(--text-primary);
    }
    [data-theme="dark"] .kiosk-live .kl-test-select {
        background-color: var(--bg-raised);
        border-color: var(--border-strong);
    }

    /* Toolbar inside surface: concentric radii */
    .kiosk-live .kl-toolbar {
        --tb-p: var(--s-2);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--tb-p);
        border-bottom: 1px solid var(--border-color);
        background: var(--bg-raised);
    }
    [data-theme="dark"] .kiosk-live .kl-toolbar { background: var(--bg-soft); }

    .kiosk-live .seg {
        --seg-r: max(0px, calc(var(--kl-r) - var(--tb-p)));
        --seg-p: 3px;
        display: inline-flex;
        gap: 2px;
        padding: var(--seg-p);
        background: var(--bg-soft);
        border-radius: var(--seg-r);
        overflow-x: auto;
        max-width: 100%;
        scrollbar-width: none;
    }
    [data-theme="dark"] .kiosk-live .seg { background: var(--bg-body); }
    .kiosk-live .seg button {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 30px;
        padding-inline: var(--s-3);
        border: 0;
        background: transparent;
        border-radius: max(0px, calc(var(--seg-r) - var(--seg-p)));
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1.3;
        color: var(--text-secondary);
        white-space: nowrap;
        cursor: pointer;
        transition: color 0.15s var(--ease), background-color 0.15s var(--ease);
    }
    .kiosk-live .seg button:hover { color: var(--text-primary); }
    .kiosk-live .seg button[aria-pressed="true"] {
        background: var(--bg-surface);
        color: var(--text-primary);
        box-shadow: 0 0 0 1px var(--border-color), 0 1px 2px rgba(16, 24, 40, 0.06);
    }
    [data-theme="dark"] .kiosk-live .seg button[aria-pressed="true"] { background: var(--bg-raised); }
    .kiosk-live .seg .seg-num {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        color: var(--text-tertiary);
    }

    .kiosk-live .kl-search-field {
        position: relative;
        flex: 0 1 280px;
        min-width: 180px;
    }
    .kiosk-live .kl-search-field i {
        position: absolute;
        left: var(--s-3);
        top: 50%;
        transform: translateY(-50%);
        font-size: 0.875rem;
        line-height: 1;
        color: var(--text-tertiary);
        pointer-events: none;
    }
    .kiosk-live .kl-search-field .form-control {
        height: 36px;
        padding: 0 var(--s-3) 0 calc(var(--s-3) + 14px + var(--s-2));
        border-radius: max(0px, calc(var(--kl-r) - var(--tb-p) - 2px));
        font-size: 0.8125rem;
        background-color: var(--bg-surface);
        border-color: var(--border-color);
        color: var(--text-primary);
    }
    [data-theme="dark"] .kiosk-live .kl-search-field .form-control {
        background-color: var(--bg-body);
        border-color: var(--border-strong);
    }

    /* Operational table */
    .kiosk-live .kl-table { margin: 0; }
    .kiosk-live .kl-table thead th {
        padding: 10px var(--s-4);
        font-size: 0.6875rem;
        letter-spacing: 0.06em;
        white-space: nowrap;
        background: var(--bg-raised) !important;
    }
    [data-theme="dark"] .kiosk-live .kl-table thead th { background: var(--bg-soft) !important; }
    .kiosk-live .kl-table td {
        padding: 10px var(--s-4);
        vertical-align: middle;
    }
    .kiosk-live .kl-table th:first-child,
    .kiosk-live .kl-table td:first-child { padding-left: var(--s-5); }
    .kiosk-live .kl-table th:last-child,
    .kiosk-live .kl-table td:last-child { padding-right: var(--s-5); }

    /* Status dots & pills (9999px strictly on status badges) */
    .kiosk-live .status-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        display: inline-block;
        flex: 0 0 auto;
    }
    .kiosk-live .status-online { background: var(--ok); box-shadow: 0 0 0 3px var(--ok-soft); }
    .kiosk-live .status-stale { background: var(--warn); box-shadow: 0 0 0 3px var(--warn-soft); }
    .kiosk-live .status-offline { background: var(--border-strong); }
    .kiosk-live .status-redis_degraded { background: var(--danger); box-shadow: 0 0 0 3px var(--danger-soft); }

    .kiosk-live .kl-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 24px;
        padding-inline: 8px 10px;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1;
        white-space: nowrap;
    }
    .kiosk-live .kl-pill.is-ok { background: var(--ok-soft); color: var(--ok); }
    .kiosk-live .kl-pill.is-warn { background: var(--warn-soft); color: var(--warn); }
    .kiosk-live .kl-pill.is-danger { background: var(--danger-soft); color: var(--danger); }
    .kiosk-live .kl-pill.is-muted { background: var(--bg-soft); color: var(--text-tertiary); }

    .kiosk-live .kl-tag {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        height: 22px;
        padding-inline: var(--s-2);
        border-radius: 4px;
        font-size: 0.725rem;
        font-weight: 600;
        line-height: 1;
        white-space: nowrap;
        border: 1px solid var(--border-color);
        background: var(--bg-soft);
        color: var(--text-secondary);
    }
    .kiosk-live .kl-tag.is-danger {
        background: var(--danger-soft);
        color: var(--danger);
        border-color: color-mix(in srgb, var(--danger) 30%, transparent);
    }
    .kiosk-live .kl-tag.is-warn {
        background: var(--warn-soft);
        color: var(--warn);
        border-color: color-mix(in srgb, var(--warn) 30%, transparent);
    }
    .kiosk-live .kl-tag.is-ok {
        background: var(--ok-soft);
        color: var(--ok);
        border-color: color-mix(in srgb, var(--ok) 30%, transparent);
    }

    .kiosk-live .kl-device-code {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        color: var(--text-secondary);
    }

    /* Action bar: compact 32px operational buttons */
    .kiosk-live .kiosk-actions {
        display: inline-flex;
        flex-wrap: wrap;
        gap: var(--s-1);
        justify-content: flex-end;
        align-items: center;
    }
    .kiosk-live .kl-act-btn {
        height: 32px;
        padding-inline: 10px 12px;
        border-radius: var(--kl-ctl-r);
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 0.78125rem;
        font-weight: 600;
        line-height: 1;
        white-space: nowrap;
        border: 1px solid var(--border-color);
        background: transparent;
        color: var(--text-secondary);
        text-decoration: none;
        cursor: pointer;
        transition: color 0.15s var(--ease), background-color 0.15s var(--ease), border-color 0.15s var(--ease);
    }
    .kiosk-live .kl-act-btn:hover:not(:disabled) {
        color: var(--text-primary);
        background: var(--bg-soft);
        border-color: var(--border-strong);
    }
    .kiosk-live .kl-act-btn.is-warn:hover:not(:disabled) {
        color: var(--warn);
        background: var(--warn-soft);
        border-color: color-mix(in srgb, var(--warn) 35%, transparent);
    }
    .kiosk-live .kl-act-btn.is-ok {
        color: var(--ok);
        background: var(--ok-soft);
        border-color: color-mix(in srgb, var(--ok) 30%, transparent);
    }
    .kiosk-live .kl-act-btn.is-ok:hover:not(:disabled) {
        border-color: var(--ok);
    }
    .kiosk-live .kl-act-btn.is-ok-ghost:hover:not(:disabled) {
        color: var(--ok);
        background: var(--ok-soft);
        border-color: color-mix(in srgb, var(--ok) 35%, transparent);
    }
    .kiosk-live .kl-act-btn.is-danger:hover:not(:disabled) {
        color: var(--danger);
        background: var(--danger-soft);
        border-color: color-mix(in srgb, var(--danger) 35%, transparent);
    }
    .kiosk-live .kl-act-btn:focus-visible {
        outline: 2px solid var(--brand-ring);
        outline-offset: 1px;
    }
    .kiosk-live .kl-act-btn:disabled {
        opacity: 0.45;
        cursor: not-allowed;
    }

    @media (max-width: 767.98px) {
        .kiosk-live .kl-search-field { flex: 1 1 100%; }
        .kiosk-live .kl-table th:first-child,
        .kiosk-live .kl-table td:first-child { padding-left: var(--s-4); }
        .kiosk-live .kl-table th:last-child,
        .kiosk-live .kl-table td:last-child { padding-right: var(--s-4); }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div x-data="kioskLive()" class="kiosk-live pb-5">
    <div x-show="bannedCount > 0"<?= (($bannedCount ?? 0) > 0) ? '' : ' style="display:none"' ?> class="kl-banner is-warn">
        <span>
            <i class="bi bi-slash-circle me-2" aria-hidden="true"></i>
            <strong class="kl-mono" x-text="bannedCount"><?= (int) ($bannedCount ?? 0) ?></strong> perangkat sedang terkunci dan tidak bisa menjalankan aplikasi ujian.
        </span>
        <a href="<?= base_url('/admin/kiosk/devices') ?>" class="btn btn-sm btn-ghost">Kelola Perangkat</a>
    </div>

    <div class="page-head rise">
        <div>
            <div class="eyebrow">EXAMBRO · Pemantauan Perangkat</div>
            <h1>Monitoring EXAMBRO Real-Time</h1>
            <p class="sub">Status sesi kiosk &amp; perangkat EXAMBRO siswa per ujian. Blokir atau buka akun dikelola terpusat di <a href="<?= base_url('/admin/suspend') ?>">Menu Keamanan</a>.</p>
        </div>
        <div class="actions">
            <select x-model="selectedTest" @change="timer.trigger()" class="form-select kl-test-select" aria-label="Pilih ujian untuk dipantau">
                <option value="">— Pilih Ujian —</option>
                <template x-for="t in tests" :key="t.id">
                    <option :value="t.id" x-text="t.name + ' (' + t.attempt_count + ' peserta)'"></option>
                </template>
            </select>
            <a href="<?= base_url('/admin/kiosk/devices') ?>" class="btn btn-sm btn-ghost">
                <i class="bi bi-shield-slash me-1" aria-hidden="true"></i>Perangkat (<span class="kl-mono" x-text="bannedCount"><?= (int) ($bannedCount ?? 0) ?></span>)
            </a>
        </div>
    </div>

    <div x-show="outageMessage" class="kl-banner kiosk-outage-banner" style="display:none" role="alert">
        <div>
            <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>
            <span x-text="outageMessage"></span>
        </div>
    </div>

    <div x-show="redisDegraded && !outageMessage" class="kl-banner is-danger" style="display:none" role="status">
        <div>
            <i class="bi bi-hdd-network me-2" aria-hidden="true"></i>
            Redis sedang tidak terjangkau (<code>redis_degraded</code>). Status kehadiran heartbeat belum dapat diverifikasi, data DB tetap ditampilkan.
        </div>
    </div>

    <div x-show="actionMessage" class="kl-banner" :class="actionOk ? 'is-ok' : 'is-err'" style="display:none" role="status">
        <div>
            <i class="bi me-2" :class="actionOk ? 'bi-check-circle-fill' : 'bi-exclamation-octagon-fill'" aria-hidden="true"></i>
            <span x-text="actionMessage"></span>
        </div>
        <button type="button" class="btn-close" aria-label="Tutup pesan" @click="actionMessage = ''"></button>
    </div>

    <!-- Hairline Metric Strip -->
    <div class="statgrid mb-4 rise">
        <div class="stat">
            <div class="stat-label"><i class="bi bi-broadcast text-success" aria-hidden="true"></i>Online</div>
            <div class="stat-value" x-text="onlineCount">0</div>
            <div class="stat-meta">Heartbeat aktif (&lt; 30 dtk)</div>
        </div>
        <div class="stat">
            <div class="stat-label"><i class="bi bi-clock-history text-warning" aria-hidden="true"></i>Stale</div>
            <div class="stat-value text-warning" x-text="staleCount">0</div>
            <div class="stat-meta">Sinyal melambat / tertunda</div>
        </div>
        <div class="stat">
            <div class="stat-label"><i class="bi bi-wifi-off" aria-hidden="true"></i>Offline</div>
            <div class="stat-value" x-text="offlineCount">0</div>
            <div class="stat-meta">Tidak ada heartbeat kiosk</div>
        </div>
        <div class="stat">
            <div class="stat-label"><i class="bi bi-shield-lock text-danger" aria-hidden="true"></i>Dijeda / Terkunci</div>
            <div class="stat-value text-danger" x-text="pausedOrLockedCount">0</div>
            <div class="stat-meta">Perlu tindakan / verifikasi</div>
        </div>
    </div>

    <div class="kl-surface rise">
        <div class="kl-toolbar">
            <div class="seg" role="group" aria-label="Filter status kiosk">
                <button type="button" :aria-pressed="statusFilter === 'all' ? 'true' : 'false'" @click="statusFilter = 'all'">
                    Semua <span class="seg-num" x-text="students.length">0</span>
                </button>
                <button type="button" :aria-pressed="statusFilter === 'online' ? 'true' : 'false'" @click="statusFilter = 'online'">
                    Online <span class="seg-num" x-text="onlineCount">0</span>
                </button>
                <button type="button" :aria-pressed="statusFilter === 'stale' ? 'true' : 'false'" @click="statusFilter = 'stale'">
                    Stale <span class="seg-num" x-text="staleCount">0</span>
                </button>
                <button type="button" :aria-pressed="statusFilter === 'attention' ? 'true' : 'false'" @click="statusFilter = 'attention'">
                    Perhatian <span class="seg-num" x-text="attentionCount">0</span>
                </button>
            </div>

            <label class="kl-search-field mb-0">
                <span class="visually-hidden">Cari peserta atau device ID</span>
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" class="form-control" x-model="searchQuery" placeholder="Cari nama, username, device…" autocomplete="off">
            </label>
        </div>

        <div class="table-responsive">
            <table class="table kl-table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Status Kiosk</th>
                        <th>Siswa &amp; Sesi</th>
                        <th>Baterai</th>
                        <th>Jaringan</th>
                        <th>Keamanan</th>
                        <th>Versi App</th>
                        <th>Device ID</th>
                        <th>Terakhir Terlihat</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="s in filteredStudents" :key="s.user_id">
                        <tr>
                            <td>
                                <span class="kl-pill" :class="presencePillClass(s)">
                                    <span class="status-dot" :class="'status-' + presenceState(s)" aria-hidden="true"></span>
                                    <span x-text="presenceLabel(s)"></span>
                                </span>
                            </td>
                            <td>
                                <div class="fw-semibold" x-text="((s.firstname || '') + ' ' + (s.lastname || '')).trim() || s.username"></div>
                                <div class="small text-muted kl-mono" x-text="s.username"></div>
                                <div class="mt-1 d-flex flex-wrap gap-1 align-items-center">
                                    <template x-if="s.account_banned || Number(s.user_is_active) === 0">
                                        <span class="kl-tag is-danger">
                                            <i class="bi bi-person-x" aria-hidden="true"></i>Akun Diblokir
                                        </span>
                                    </template>
                                    <template x-if="!s.account_banned && Number(s.user_is_active) !== 0 && Number(s.attempt_status) === 4">
                                        <span class="kl-tag is-danger">
                                            <i class="bi bi-shield-lock" aria-hidden="true"></i>Terkunci (Strike Maks)
                                        </span>
                                    </template>
                                    <template x-if="Number(s.attempt_status) === 2">
                                        <span class="kl-tag is-warn">
                                            <i class="bi bi-pause-circle" aria-hidden="true"></i>
                                            <span x-text="s.pause_reason === 'device_ban_eject' ? 'Dijeda (Perangkat)' : 'Dijeda (Eject)'"></span>
                                        </span>
                                    </template>
                                    <template x-if="s.device_ban_state === 'active'">
                                        <span class="kl-tag is-danger">
                                            <i class="bi bi-slash-circle" aria-hidden="true"></i>Perangkat Terkunci
                                        </span>
                                    </template>
                                    <template x-if="s.account_banned || Number(s.user_is_active) === 0 || Number(s.attempt_status) === 4">
                                        <a :href="'<?= base_url('/admin/suspend') ?>?search=' + encodeURIComponent(s.username || '')"
                                           class="small text-danger fw-semibold text-decoration-underline ms-1">
                                            Ke Keamanan &rarr;
                                        </a>
                                    </template>
                                </div>
                            </td>
                            <td class="kl-mono">
                                <template x-if="s.battery >= 0">
                                    <span class="d-inline-flex align-items-center gap-1">
                                        <i class="bi" :class="s.charging ? 'bi-battery-charging text-success' : 'bi-battery-half text-muted'" aria-hidden="true"></i>
                                        <span x-text="s.battery + '%'"></span>
                                    </span>
                                </template>
                                <template x-if="s.battery < 0"><span class="text-muted">—</span></template>
                            </td>
                            <td>
                                <span class="d-inline-flex align-items-center gap-1 small">
                                    <i class="bi" :class="s.network==='wifi' ? 'bi-wifi text-primary' : (s.network==='mobile' ? 'bi-reception-4 text-primary' : 'bi-x-circle text-muted')" aria-hidden="true"></i>
                                    <span class="text-capitalize" x-text="s.network === 'unknown' ? '—' : s.network"></span>
                                </span>
                            </td>
                            <td>
                                <!--
                                    "Aman" menuntut DND ikut bersih: perangkat yang ter-pin
                                    dan ber-overlay tapi notifikasinya hidup BUKAN perangkat
                                    aman, dan menampilkannya hijau justru menyembunyikan
                                    satu-satunya hal yang masih perlu ditindak pengawas.
                                -->
                                <template x-if="s.pinned === true && s.overlay_guard === true && s.dnd !== 'waived'">
                                    <span class="kl-tag is-ok"><i class="bi bi-shield-check" aria-hidden="true"></i>Aman</span>
                                </template>
                                <template x-if="s.dnd === 'waived'">
                                    <span class="kl-tag is-warn"><i class="bi bi-bell" aria-hidden="true"></i>Notifikasi hidup</span>
                                </template>
                                <template x-if="s.pinned === false">
                                    <span class="kl-tag is-danger"><i class="bi bi-pin-angle" aria-hidden="true"></i>Tidak ter-pin</span>
                                </template>
                                <template x-if="s.pinned !== false && s.overlay_guard === false">
                                    <span class="kl-tag is-warn"><i class="bi bi-layers" aria-hidden="true"></i>Overlay mati</span>
                                </template>
                                <template x-if="s.pinned === null && s.overlay_guard !== null">
                                    <span class="kl-tag is-warn"><i class="bi bi-question-circle" aria-hidden="true"></i>Pin tak diketahui</span>
                                </template>
                                <template x-if="s.pinned === null && s.overlay_guard === null">
                                    <span class="text-muted">—</span>
                                </template>
                            </td>
                            <td><span class="kl-mono small text-muted" x-text="s.app_version || '—'"></span></td>
                            <td><span class="kl-device-code" :title="s.device_id || ''" x-text="s.device_id ? s.device_id.substring(0, 8) + '…' : '—'"></span></td>
                            <td><span class="kl-mono small text-muted" x-text="s.last_seen || '—'"></span></td>
                            <td class="text-end">
                                <div class="kiosk-actions">
                                    <template x-if="Number(s.attempt_status) === 0 || Number(s.attempt_status) === 1">
                                        <button class="kl-act-btn is-warn" type="button"
                                                :disabled="busyUser === s.user_id"
                                                @click="runAction(s, 'eject')">
                                            <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                                            <span x-text="busyUser === s.user_id ? 'Memproses…' : 'Keluarkan'"></span>
                                        </button>
                                    </template>
                                    <template x-if="Number(s.attempt_status) === 2">
                                        <button class="kl-act-btn is-ok" type="button"
                                                :disabled="!canResumeKiosk(s)"
                                                :title="resumeDisabledReason(s)"
                                                @click="runAction(s, 'resume_kiosk')">
                                            <i class="bi bi-play-circle" aria-hidden="true"></i>
                                            <span x-text="busyUser === s.user_id ? 'Memproses…' : 'Lanjutkan Sesi'"></span>
                                        </button>
                                    </template>
                                    <template x-if="s.device_ban_state === 'active'">
                                        <button class="kl-act-btn is-ok-ghost" type="button"
                                                :disabled="busyUser === s.user_id || !s.device_id"
                                                :title="s.device_id ? 'Buka kunci perangkat ini agar dapat dipakai ujian kembali' : 'ID perangkat tidak tersedia'"
                                                @click="runAction(s, 'unlock_device')">
                                            <i class="bi bi-unlock" aria-hidden="true"></i>
                                            <span>Buka Kunci Perangkat</span>
                                        </button>
                                    </template>
                                    <template x-if="s.device_ban_state !== 'active'">
                                        <button class="kl-act-btn is-danger" type="button"
                                                :disabled="busyUser === s.user_id || !s.device_id"
                                                :title="s.device_id ? 'Blokir perangkat ini dari aplikasi ujian' : 'Perangkat ini belum melaporkan ID — aplikasinya perlu diperbarui'"
                                                @click="runAction(s, 'ban_device')">
                                            <i class="bi bi-slash-circle" aria-hidden="true"></i>
                                            <span>Blokir Perangkat</span>
                                        </button>
                                    </template>
                                    <template x-if="s.account_banned || Number(s.user_is_active) === 0 || Number(s.attempt_status) === 4">
                                        <a class="kl-act-btn"
                                           :href="'<?= base_url('/admin/suspend') ?>?search=' + encodeURIComponent(s.username || '')">
                                            <i class="bi bi-shield-lock" aria-hidden="true"></i>
                                            <span>Kelola Akun</span>
                                        </a>
                                    </template>
                                </div>
                            </td>
                        </tr>
                    </template>
                    <tr x-show="filteredStudents.length === 0">
                        <td colspan="9" class="text-center text-muted py-5">
                            <i class="bi bi-inbox fs-3 d-block mb-2" aria-hidden="true"></i>
                            <template x-if="!selectedTest">Pilih ujian untuk melihat status perangkat.</template>
                            <template x-if="selectedTest && students.length === 0">Belum ada peserta aktif pada ujian ini.</template>
                            <template x-if="selectedTest && students.length > 0">Tidak ada peserta yang cocok dengan filter atau pencarian.</template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script defer src="<?= base_url('vendor/alpinejs/alpine.min.js') ?>"></script>
<script>
function kioskLive() {
    return {
        tests: <?= json_encode($activeTests ?? [], JSON_UNESCAPED_UNICODE) ?>,
        bannedCount: Number('<?= (int) ($bannedCount ?? 0) ?>') || 0,
        csrfToken: '<?= csrf_hash() ?>',
        selectedTest: '',
        students: [],
        statusFilter: 'all',
        searchQuery: '',
        redisDegraded: false,
        outageMessage: '',
        busyUser: null,
        actionMessage: '',
        actionOk: true,
        timer: null,
        outagePoll: null,
        loading: false,
        init() {
            if (this.tests.length === 1) {
                this.selectedTest = String(this.tests[0].id);
                this.timer?.trigger();
            }
            const pollCfg = (window.APP_CONFIG && window.APP_CONFIG.polling) || {};
            this.timer = CbtPolling.create({ key: 'kiosk-live', task: 'live', interval: Number(pollCfg.kiosk_live_poll_ms) || 4000, immediate: true,
                when: () => !!this.selectedTest, run: signal => this.loadData(signal) }).start();
            this.outagePoll = CbtPolling.create({ key: 'dependency-status', task: 'presence', interval: Number(pollCfg.kiosk_outage_poll_ms) || 30000,
                immediate: true, run: signal => this.checkOutage(signal) }).start();
        },
        destroy() { this.timer?.stop(); this.outagePoll?.stop(); },
        get onlineCount() {
            return this.students.filter(s => this.presenceState(s) === 'online').length;
        },
        get staleCount() {
            return this.students.filter(s => this.presenceState(s) === 'stale').length;
        },
        get offlineCount() {
            return this.students.filter(s => this.presenceState(s) === 'offline').length;
        },
        get pausedOrLockedCount() {
            return this.students.filter(s =>
                s.account_banned || Number(s.user_is_active) === 0 ||
                Number(s.attempt_status) === 2 || Number(s.attempt_status) === 4 ||
                s.device_ban_state === 'active'
            ).length;
        },
        isAttentionStudent(s) {
            if (!s) return false;
            return Boolean(
                s.account_banned || Number(s.user_is_active) === 0 ||
                Number(s.attempt_status) === 2 || Number(s.attempt_status) === 4 ||
                s.device_ban_state === 'active' ||
                s.pinned === false || s.overlay_guard === false || s.dnd === 'waived' ||
                this.presenceState(s) === 'stale' || this.presenceState(s) === 'redis_degraded'
            );
        },
        get attentionCount() {
            return this.students.filter(s => this.isAttentionStudent(s)).length;
        },
        get filteredStudents() {
            let list = this.students;
            if (this.statusFilter === 'online') {
                list = list.filter(s => this.presenceState(s) === 'online');
            } else if (this.statusFilter === 'stale') {
                list = list.filter(s => this.presenceState(s) === 'stale');
            } else if (this.statusFilter === 'attention') {
                list = list.filter(s => this.isAttentionStudent(s));
            }
            const q = this.searchQuery.trim().toLowerCase();
            if (q) {
                list = list.filter(s => {
                    const name = ((s.firstname || '') + ' ' + (s.lastname || '')).toLowerCase();
                    const uname = String(s.username || '').toLowerCase();
                    const dev = String(s.device_id || '').toLowerCase();
                    return name.includes(q) || uname.includes(q) || dev.includes(q);
                });
            }
            return list;
        },
        canResumeKiosk(s) {
            if (!s || this.busyUser === s.user_id) return false;
            if (Number(s.attempt_status) !== 2) return false;
            if (s.account_banned || Number(s.user_is_active) !== 1) return false;
            return !s.pause_reason || s.pause_reason === 'proctor_eject' || s.pause_reason === 'device_ban_eject';
        },
        resumeDisabledReason(s) {
            if (!s) return '';
            if (s.account_banned || Number(s.user_is_active) !== 1) {
                return 'Akun siswa diblokir — buka blokir akun di Menu Keamanan terlebih dahulu';
            }
            if (s.pause_reason && s.pause_reason !== 'proctor_eject' && s.pause_reason !== 'device_ban_eject') {
                return 'Sesi tidak dijeda oleh pengawas/perangkat — kelola melalui Menu Keamanan';
            }
            return 'Lanjutkan kembali sesi ujian siswa ini';
        },
        presenceState(s) {
            return (s && (s.kiosk_presence_state || s.status)) || 'offline';
        },
        presencePillClass(s) {
            const st = this.presenceState(s);
            if (st === 'online') return 'is-ok';
            if (st === 'stale') return 'is-warn';
            if (st === 'redis_degraded') return 'is-danger';
            return 'is-muted';
        },
        presenceBadgeClass(s) {
            const st = this.presenceState(s);
            if (st === 'online') return 'bg-success';
            if (st === 'stale') return 'bg-warning text-dark';
            if (st === 'redis_degraded') return 'bg-danger';
            return 'bg-secondary';
        },
        presenceLabel(s) {
            const st = this.presenceState(s);
            if (st === 'online') return 'Online';
            if (st === 'stale') return 'Stale';
            if (st === 'redis_degraded') return 'Redis Terdegradasi';
            return 'Offline';
        },
        captureCsrf(r) {
            const next = r && r.headers && typeof r.headers.get === 'function' ? r.headers.get('X-CSRF-TOKEN') : '';
            if (next) this.csrfToken = next;
        },
        async loadData(signal) {
            if (!this.selectedTest || this.loading) return;
            const selectedTest = this.selectedTest;
            this.loading = true;
            try {
                const headers = {
                    'Accept': window.CbtProto.CONTENT_TYPE,
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': this.csrfToken
                };
                return await CbtPolling.request('<?= base_url('/admin/kiosk/live-data') ?>?test_id=' + encodeURIComponent(selectedTest), { signal, headers })
                    .then(r => {
                        this.captureCsrf(r);
                        return r.ok ? window.CbtProto.decodeResponse(r, 'KioskLiveDataResponse') : Promise.reject(r.status);
                    })
                    .then(d => {
                        if (this.selectedTest === selectedTest) {
                            this.students = d.students || [];
                            this.redisDegraded = d.redis_available === false;
                            if (typeof d.banned_count === 'number') {
                                this.bannedCount = d.banned_count;
                            }
                        }
                    });
            } finally { this.loading = false; }
        },
        /* Nama siswa masuk ke opsi html: milik Swal, jadi harus di-escape.
           Nama berasal dari basis data dan bisa memuat karakter apa pun. */
        escapeHtml(s) {
            return String(s).replace(/[&<>"']/g, c => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
            })[c]);
        },
        actionLabel(action) {
            if (action === 'eject') return 'mengeluarkan siswa ini dari ujian (PAUSED)';
            if (action === 'resume_kiosk') return 'melanjutkan kembali sesi ujian siswa ini (tanpa mereset strike pelanggaran)';
            if (action === 'unlock_device') return 'membuka kunci (unlock) perangkat ini agar dapat dipakai ujian kembali';
            return 'MEMBLOKIR PERANGKAT ini dari menjalankan aplikasi ujian, dan mengeluarkan sesinya sekarang';
        },
        /* SweetAlert2, bukan window.confirm/prompt. Dua alasan: prompt()
           tidak dapat diandalkan di browser mobile — dan pengawas justru
           sering memegang tablet atau HP saat mengawasi — dan seluruh view
           admin lain di proyek ini sudah memakai Swal. */
        async runAction(student, action) {
            const nama = ((student.firstname || '') + ' ' + (student.lastname || '')).trim() + ' (' + student.username + ')';

            let reason = '';

            if (action === 'ban_device') {
                const res = await Swal.fire({
                    icon: 'warning',
                    title: 'Blokir Perangkat?',
                    html: 'Perangkat milik <b>' + this.escapeHtml(nama) + '</b> akan diblokir dari '
                        + 'menjalankan aplikasi ujian, dan sesinya dikeluarkan sekarang.'
                        + '<br><br><span class="text-muted small">Akun siswanya TIDAK dikunci — '
                        + 'dia masih bisa melanjutkan di perangkat lain.</span>',
                    input: 'text',
                    inputLabel: 'Alasan (wajib)',
                    inputPlaceholder: 'mis. terpasang aplikasi perekam layar',
                    inputValidator: (v) => (!v || !v.trim()) ? 'Alasan wajib diisi.' : undefined,
                    showCancelButton: true,
                    confirmButtonText: 'Blokir Perangkat',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#dc3545'
                });
                if (!res.isConfirmed) return;
                reason = (res.value || '').trim();
            } else {
                const isPositive = action === 'resume_kiosk' || action === 'unlock_device';
                const res = await Swal.fire({
                    icon: isPositive ? 'question' : 'warning',
                    title: 'Lanjutkan?',
                    html: 'Anda akan ' + this.escapeHtml(this.actionLabel(action)) + ':<br><br><b>'
                        + this.escapeHtml(nama) + '</b>',
                    showCancelButton: true,
                    confirmButtonText: 'Lanjutkan',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: isPositive ? '#198754' : '#dc3545'
                });
                if (!res.isConfirmed) return;
            }

            this.busyUser = student.user_id;
            fetch('<?= base_url('/admin/kiosk/live/action') ?>', {
                method: 'POST',
                headers: {
                    'Accept': window.CbtProto.CONTENT_TYPE,
                    'Content-Type': window.CbtProto.CONTENT_TYPE,
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': this.csrfToken
                },
                body: window.CbtProto.encode('KioskLiveActionRequest', {
                    test_id: Number(this.selectedTest),
                    user_id: Number(student.user_id),
                    action: action,
                    device_id: student.device_id || '',
                    reason: reason
                })
            })
                .then(r => {
                    this.captureCsrf(r);
                    return window.CbtProto.decodeResponse(r, 'KioskLiveActionResponse');
                })
                .then(d => {
                    this.actionOk = d.status === 'success';
                    this.actionMessage = d.message || (this.actionOk ? 'Aksi berhasil.' : 'Aksi gagal.');
                    this.timer?.trigger();
                })
                .catch(e => {
                    console.error('kiosk action failed:', e);
                    this.actionOk = false;
                    this.actionMessage = 'Aksi gagal terkirim. Periksa koneksi lalu coba lagi.';
                })
                .finally(() => { this.busyUser = null; });
        },
        checkOutage(signal) {
            return CbtPolling.request('<?= base_url('/maintenance-check.php') ?>', {
                signal,
                cache: 'no-store',
                headers: { 'Accept': window.CbtProto.CONTENT_TYPE }
            })
                .then(r => window.CbtProto.decodeResponse(r, 'MaintenanceCheckResponse'))
                .then(d => {
                    if (d.mode === 'deps') {
                        this.outageMessage = (d.message || 'Layanan inti tidak tersedia')
                            + ' — data mungkin kedaluwarsa hingga layanan pulih.';
                    } else if (d.mode === 'manual') {
                        this.outageMessage = 'Mode pemeliharaan manual aktif — data saat ini mungkin tidak lengkap.';
                    } else {
                        this.outageMessage = '';
                    }
                });
        }
    }
}
</script>
<?= $this->endSection() ?>
