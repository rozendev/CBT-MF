<?= $this->extend('layouts/proctor') ?>

<?= $this->section('page_title') ?>Live Proctor: <?= esc($test->name) ?><?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       PROCTOR LIVE — high-frequency operational monitoring
       Spacing: 4 · 8 · 12 · 16 · 24 · 32
       Concentric radii: surface --pl-r (20px) -> toolbar 8px -> seg 12px -> btn 9px
       ════════════════════════════════════════════════════════════ */
    .proctor-live {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px;
        --pl-r: var(--radius-lg, 20px);
        --pl-ctl-r: 8px;
        --pl-micro: 4px;
        --pl-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .proctor-live {
        --pl-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .proctor-live .pl-mono {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
    }
    .proctor-live .stat-value,
    .proctor-live .stat-meta {
        font-variant-numeric: tabular-nums;
    }

    .proctor-live .pl-surface {
        background: var(--bg-surface);
        border-radius: var(--pl-r);
        box-shadow: var(--pl-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .proctor-live .pl-surface { background: var(--bg-raised); }

    /* Status & schedule pills (9999px strictly for status chips) */
    .proctor-live .pl-pill {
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
    .proctor-live .pl-pill.is-ok { background: var(--ok-soft); color: var(--ok); }
    .proctor-live .pl-pill.is-warn { background: var(--warn-soft); color: var(--warn); }
    .proctor-live .pl-pill.is-danger { background: var(--danger-soft); color: var(--danger); }
    .proctor-live .pl-pill.is-info { background: var(--brand-soft); color: var(--brand-color); }
    .proctor-live .pl-pill.is-muted { background: var(--bg-soft); color: var(--text-tertiary); }

    .proctor-live .pl-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: currentColor;
        flex: 0 0 auto;
    }

    /* Degraded transport banner */
    .proctor-live .pl-banner {
        border-radius: var(--pl-r);
        padding: var(--s-3) var(--s-4);
        margin-bottom: var(--s-4);
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        font-size: 0.875rem;
        background: var(--warn-soft);
        color: var(--text-primary);
        border: 1px solid color-mix(in srgb, var(--warn) 30%, transparent);
    }

    /* Toolbar inside list surface */
    .proctor-live .pl-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        flex-wrap: wrap;
        padding: var(--s-3) var(--s-5);
        border-bottom: 1px solid var(--border-color);
    }
    .proctor-live .pl-title {
        display: flex;
        align-items: baseline;
        gap: var(--s-2);
        margin: 0;
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        color: var(--text-primary);
    }
    .proctor-live .pl-count {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        font-weight: 500;
        color: var(--text-tertiary);
    }

    .proctor-live .pl-toolbar {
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
    [data-theme="dark"] .proctor-live .pl-toolbar { background: var(--bg-soft); }

    .proctor-live .seg {
        --seg-r: max(0px, calc(var(--pl-r) - var(--tb-p)));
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
    [data-theme="dark"] .proctor-live .seg { background: var(--bg-body); }
    .proctor-live .seg button {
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
    .proctor-live .seg button:hover { color: var(--text-primary); }
    .proctor-live .seg button[aria-pressed="true"] {
        background: var(--bg-surface);
        color: var(--text-primary);
        box-shadow: 0 0 0 1px var(--border-color), 0 1px 2px rgba(16, 24, 40, 0.06);
    }
    [data-theme="dark"] .proctor-live .seg button[aria-pressed="true"] { background: var(--bg-raised); }
    .proctor-live .seg button[aria-pressed="true"].is-alert { color: var(--danger); }
    .proctor-live .seg button[aria-pressed="true"].is-warn { color: var(--warn); }
    .proctor-live .seg .seg-num {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        color: var(--text-tertiary);
    }

    .proctor-live .pl-search-field {
        position: relative;
        flex: 0 1 260px;
        min-width: 180px;
    }
    .proctor-live .pl-search-field i {
        position: absolute;
        left: var(--s-3);
        top: 50%;
        transform: translateY(-50%);
        font-size: 0.875rem;
        line-height: 1;
        color: var(--text-tertiary);
        pointer-events: none;
    }
    .proctor-live .pl-search-field .form-control {
        height: 36px;
        padding: 0 var(--s-3) 0 calc(var(--s-3) + 14px + var(--s-2));
        border-radius: max(0px, calc(var(--pl-r) - var(--tb-p) - 2px));
        font-size: 0.8125rem;
        background-color: var(--bg-surface);
        border-color: var(--border-color);
        color: var(--text-primary);
    }
    [data-theme="dark"] .proctor-live .pl-search-field .form-control {
        background-color: var(--bg-body);
        border-color: var(--border-strong);
    }

    /* Operational table: compact 10px 16px density */
    .proctor-live .pl-table { margin: 0; }
    .proctor-live .pl-table thead th {
        padding: 10px var(--s-4);
        font-size: 0.6875rem;
        letter-spacing: 0.06em;
        white-space: nowrap;
        background: var(--bg-raised) !important;
    }
    [data-theme="dark"] .proctor-live .pl-table thead th { background: var(--bg-soft) !important; }
    .proctor-live .pl-table td {
        padding: 10px var(--s-4);
        vertical-align: middle;
    }
    .proctor-live .pl-table th:first-child,
    .proctor-live .pl-table td:first-child { padding-left: var(--s-5); }
    .proctor-live .pl-table th:last-child,
    .proctor-live .pl-table td:last-child { padding-right: var(--s-5); }

    /* Row signal accent without full-row color flood */
    .proctor-live .pl-row-flash > * {
        background-color: var(--danger-soft) !important;
    }
    .proctor-live .pl-row-flash > td:first-child {
        box-shadow: inset 3px 0 0 var(--danger);
    }
    .proctor-live .pl-row-warn > * {
        background-color: color-mix(in srgb, var(--warn-soft) 55%, transparent) !important;
    }
    .proctor-live .pl-row-warn > td:first-child {
        box-shadow: inset 3px 0 0 var(--warn);
    }
    .proctor-live .pl-row-done > td:first-child {
        box-shadow: inset 3px 0 0 var(--ok);
    }

    /* Micro structural & signal tags (4px) */
    .proctor-live .pl-tag {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        height: 22px;
        padding-inline: var(--s-2);
        border-radius: var(--pl-micro);
        font-size: 0.725rem;
        font-weight: 600;
        line-height: 1;
        white-space: nowrap;
        border: 1px solid var(--border-color);
        background: var(--bg-soft);
        color: var(--text-secondary);
    }
    .proctor-live .pl-tag.is-danger {
        background: var(--danger-soft);
        color: var(--danger);
        border-color: color-mix(in srgb, var(--danger) 30%, transparent);
    }
    .proctor-live .pl-tag.is-warn {
        background: var(--warn-soft);
        color: var(--warn);
        border-color: color-mix(in srgb, var(--warn) 30%, transparent);
    }
    .proctor-live .pl-tag.is-ok {
        background: var(--ok-soft);
        color: var(--ok);
        border-color: color-mix(in srgb, var(--ok) 25%, transparent);
    }

    .proctor-live .pl-strike-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 54px;
        height: 24px;
        padding-inline: var(--s-2);
        border-radius: 9999px;
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.75rem;
        font-weight: 600;
        line-height: 1;
        border: 1px solid var(--border-color);
        background: var(--bg-soft);
        color: var(--text-secondary);
    }
    .proctor-live .pl-strike-badge.is-warn {
        background: var(--warn-soft);
        color: var(--warn);
        border-color: color-mix(in srgb, var(--warn) 35%, transparent);
    }
    .proctor-live .pl-strike-badge.is-danger {
        background: var(--danger-soft);
        color: var(--danger);
        border-color: color-mix(in srgb, var(--danger) 35%, transparent);
    }

    /* Compact 32px row action buttons */
    .proctor-live .pl-actions {
        display: inline-flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: var(--s-1);
    }
    .proctor-live .pl-act-btn {
        height: 32px;
        padding-inline: 10px 12px;
        border-radius: var(--pl-ctl-r);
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
    .proctor-live .pl-act-btn:hover:not(:disabled) {
        color: var(--text-primary);
        background: var(--bg-soft);
        border-color: var(--border-strong);
    }
    .proctor-live .pl-act-btn.is-warn:hover:not(:disabled) {
        color: var(--warn);
        background: var(--warn-soft);
        border-color: color-mix(in srgb, var(--warn) 35%, transparent);
    }
    .proctor-live .pl-act-btn.is-danger:hover:not(:disabled) {
        color: var(--danger);
        background: var(--danger-soft);
        border-color: color-mix(in srgb, var(--danger) 35%, transparent);
    }
    .proctor-live .pl-act-btn.is-ok:hover:not(:disabled) {
        color: var(--ok);
        background: var(--ok-soft);
        border-color: color-mix(in srgb, var(--ok) 35%, transparent);
    }
    .proctor-live .pl-act-btn.is-report {
        color: var(--text-primary);
        background: var(--bg-raised);
    }
    .proctor-live .pl-act-btn.is-report:hover:not(:disabled) {
        color: var(--warn);
        background: var(--warn-soft);
        border-color: color-mix(in srgb, var(--warn) 35%, transparent);
    }
    .proctor-live .pl-act-btn:focus-visible {
        outline: 2px solid var(--brand-ring);
        outline-offset: 1px;
    }
    .proctor-live .pl-act-btn:disabled {
        opacity: 0.45;
        cursor: not-allowed;
    }

    /* Concentric Modal */
    .proctor-live .pl-modal .modal-content {
        border-radius: 16px;
        border: 1px solid var(--border-color);
        background: var(--bg-surface);
        color: var(--text-primary);
        overflow: clip;
    }
    [data-theme="dark"] .proctor-live .pl-modal .modal-content {
        background: var(--bg-raised);
    }
    .proctor-live .pl-modal .modal-header,
    .proctor-live .pl-modal .modal-footer {
        padding: var(--s-4) var(--s-5);
        border-color: var(--border-color);
    }
    .proctor-live .pl-modal .modal-body {
        padding: var(--s-5);
    }
    .proctor-live .pl-modal .form-control,
    .proctor-live .pl-modal .form-select {
        border-radius: var(--pl-ctl-r);
        background-color: var(--bg-surface);
        border-color: var(--border-color);
        color: var(--text-primary);
    }
    [data-theme="dark"] .proctor-live .pl-modal .form-control,
    [data-theme="dark"] .proctor-live .pl-modal .form-select {
        background-color: var(--bg-body);
        border-color: var(--border-strong);
    }
    .proctor-live .pl-modal .btn {
        border-radius: var(--pl-ctl-r);
        min-height: 36px;
    }

    @keyframes pl-spin { to { transform: rotate(360deg); } }
    .proctor-live .spin { animation: pl-spin 0.9s linear infinite; }

    @media (max-width: 767.98px) {
        .proctor-live .pl-head { padding-inline: var(--s-4); }
        .proctor-live .pl-search-field { flex: 1 1 100%; }
        .proctor-live .pl-table th:first-child,
        .proctor-live .pl-table td:first-child { padding-left: var(--s-4); }
        .proctor-live .pl-table th:last-child,
        .proctor-live .pl-table td:last-child { padding-right: var(--s-4); }
    }
    @media (prefers-reduced-motion: reduce) {
        .proctor-live .spin { animation: none; }
        .proctor-live .seg button,
        .proctor-live .pl-act-btn { transition: none; }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$scheduleBadges = [
    'scheduled'    => ['label' => 'Terjadwal', 'class' => 'is-info'],
    'running'      => ['label' => 'Sedang Berlangsung', 'class' => 'is-ok'],
    'ended_recent' => ['label' => 'Baru Berakhir', 'class' => 'is-warn'],
    'ended'        => ['label' => 'Jadwal Berakhir', 'class' => 'is-muted'],
];
$schedMeta = $scheduleBadges[$scheduleState ?? 'running'] ?? $scheduleBadges['running'];
?>
<div x-data="proctorLiveDashboard()" x-init="initDashboard()" class="proctor-live pb-4">

    <div class="page-head rise">
        <div>
            <div class="eyebrow">Live Monitoring · Proctor</div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h1><?= esc($test->name) ?></h1>
                <span class="pl-pill <?= esc($schedMeta['class']) ?>" data-schedule-state="<?= esc($scheduleState ?? 'running') ?>">
                    <span class="pl-dot" aria-hidden="true"></span>
                    <span><?= esc($schedMeta['label']) ?></span>
                </span>
                <?php if (!empty($scopeGroupNames)): ?>
                    <span class="pl-pill is-info" title="Pengawasan dibatasi khusus siswa dalam ruang/grup ini">
                        <i class="bi bi-door-open" aria-hidden="true"></i>
                        <span>Ruang: <?= esc(implode(', ', $scopeGroupNames)) ?></span>
                    </span>
                <?php endif; ?>
            </div>
            <p class="sub">Pantau kehadiran multi-sinyal, flag perangkat, pelanggaran, dan status attempt secara eksplisit.</p>
        </div>
        <div class="actions">
            <a href="<?= base_url('proctor') ?>" class="btn btn-sm btn-ghost">
                <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Daftar Ujian
            </a>
            <button type="button" @click="syncSnapshot({ manual: true })" class="btn btn-sm btn-ghost" :disabled="isSyncingSnapshot" title="Sinkronkan ulang snapshot peserta dari server">
                <i class="bi bi-arrow-clockwise me-1" :class="isSyncingSnapshot ? 'spin' : ''" aria-hidden="true"></i>
                <span x-text="isSyncingSnapshot ? 'Menyinkronkan...' : 'Refresh'"></span>
            </button>
            <button type="button" @click="toggleAudio()" class="btn btn-sm" :class="audioEnabled ? 'btn-primary' : 'btn-ghost'" :aria-pressed="audioEnabled ? 'true' : 'false'" title="Nyalakan suara alarm">
                <i class="bi me-1" :class="audioEnabled ? 'bi-volume-up-fill' : 'bi-volume-mute-fill'" aria-hidden="true"></i>
                <span x-text="audioEnabled ? 'Sound On' : 'Sound Off'"></span>
            </button>
            <span class="pl-pill" :class="connectionPillClass" :title="connectionBadgeTitle">
                <i class="bi" :class="connectionBadgeIcon" aria-hidden="true"></i>
                <span x-text="connectionBadgeLabel"></span>
            </span>
        </div>
    </div>

    <!-- Banner Degradasi Transport Eksplisit (x-show di wrapper luar agar tidak ditimpa .d-flex !important Bootstrap) -->
    <div x-show="connectionState === 'pubsub_degraded' || connectionState === 'polling_fallback'" x-cloak class="mb-4">
        <div class="pl-banner mb-0" role="status">
            <div>
                <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>
                <span x-text="connectionState === 'pubsub_degraded' ? 'Broker event Redis Pub/Sub sedang bermasalah. Dashboard otomatis menyinkronkan data via HTTP Polling agar event tidak hilang.' : 'Koneksi WebSocket tidak aktif — dashboard berjalan pada mode sinkronisasi HTTP Polling otomatis.'"></span>
            </div>
            <button type="button" class="btn btn-sm btn-ghost" @click="retryRealtimeUpgrade()">Coba Hubungkan WS</button>
        </div>
    </div>

    <!-- Hairline Metric Grid -->
    <div class="statgrid mb-4 rise">
        <div class="stat">
            <div class="stat-label"><i class="bi bi-people text-primary" aria-hidden="true"></i>Peserta Aktif</div>
            <div class="stat-value" x-text="onlineCount">0</div>
            <div class="stat-meta" x-text="'Selesai: ' + completedCount + ' · Offline: ' + offlineCount">Selesai: 0 · Offline: 0</div>
        </div>
        <div class="stat">
            <div class="stat-label"><i class="bi bi-exclamation-triangle text-warning" aria-hidden="true"></i>Peringatan (Strikes)</div>
            <div class="stat-value text-warning" x-text="cheatAlertCount">0</div>
            <div class="stat-meta">Akumulasi catatan pelanggaran</div>
        </div>
        <div class="stat">
            <div class="stat-label"><i class="bi bi-shield-lock text-danger" aria-hidden="true"></i>Ditangguhkan / Terkunci</div>
            <div class="stat-value text-danger" x-text="bannedCount">0</div>
            <div class="stat-meta" x-text="'Dijeda: ' + pausedCount + ' · Terkunci: ' + lockedCount">Dijeda: 0 · Terkunci: 0</div>
        </div>
        <div class="stat stat-interactive"
             role="button"
             tabindex="0"
             :class="deviceFilter === 'flagged' ? 'is-active' : ''"
             :aria-pressed="deviceFilter === 'flagged' ? 'true' : 'false'"
             @click="deviceFilter = (deviceFilter === 'flagged' ? 'all' : 'flagged')"
             @keydown.enter.prevent="deviceFilter = (deviceFilter === 'flagged' ? 'all' : 'flagged')"
             @keydown.space.prevent="deviceFilter = (deviceFilter === 'flagged' ? 'all' : 'flagged')"
             title="Klik untuk filter peserta ber-flag">
            <div class="stat-label"><i class="bi bi-phone-vibrate text-danger" aria-hidden="true"></i>Flag Perangkat/Layar</div>
            <div class="stat-value" x-text="flaggedCount">0</div>
            <div class="stat-meta" x-text="'iPhone Non-Kiosk: ' + iphoneBypassCount + ' · Tanpa FS: ' + noFullscreenCount"></div>
        </div>
    </div>

    <!-- Student List Surface -->
    <div class="pl-surface mb-4 rise">
        <div class="pl-head">
            <h2 class="pl-title">
                <span>Daftar Peserta Ujian</span>
                <span class="pl-count" x-text="students.length">0</span>
            </h2>
            <span class="pl-mono small text-muted" x-text="'Menampilkan ' + filteredStudents.length + ' dari ' + students.length + ' peserta'"></span>
        </div>

        <div class="pl-toolbar">
            <div class="seg" role="group" aria-label="Filter perangkat">
                <button type="button" :aria-pressed="deviceFilter === 'all' ? 'true' : 'false'" @click="deviceFilter = 'all'">
                    Semua <span class="seg-num" x-text="students.length">0</span>
                </button>
                <button type="button" class="is-alert" :aria-pressed="deviceFilter === 'flagged' ? 'true' : 'false'" @click="deviceFilter = 'flagged'">
                    Perlu Perhatian <span class="seg-num" x-text="flaggedCount">0</span>
                </button>
                <button type="button" class="is-warn" :aria-pressed="deviceFilter === 'iphone_bypass' ? 'true' : 'false'" @click="deviceFilter = 'iphone_bypass'">
                    iPhone (Non-Kiosk) <span class="seg-num" x-text="iphoneBypassCount">0</span>
                </button>
                <button type="button" class="is-warn" :aria-pressed="deviceFilter === 'no_fullscreen' ? 'true' : 'false'" @click="deviceFilter = 'no_fullscreen'">
                    Tanpa Fullscreen <span class="seg-num" x-text="noFullscreenCount">0</span>
                </button>
                <button type="button" :aria-pressed="deviceFilter === 'kiosk' ? 'true' : 'false'" @click="deviceFilter = 'kiosk'">
                    Kiosk <span class="seg-num" x-text="kioskCount">0</span>
                </button>
                <button type="button" :aria-pressed="deviceFilter === 'seb' ? 'true' : 'false'" @click="deviceFilter = 'seb'">
                    SEB <span class="seg-num" x-text="sebCount">0</span>
                </button>
            </div>

            <label class="pl-search-field mb-0">
                <span class="visually-hidden">Cari nama atau username siswa</span>
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" class="form-control" x-model="searchQuery" placeholder="Cari nama atau username…" autocomplete="off">
            </label>
        </div>

        <div class="table-responsive">
            <table class="table table-hover pl-table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Siswa</th>
                        <th>Status &amp; Kehadiran</th>
                        <th>Perangkat &amp; Layar</th>
                        <th>Peringatan (Strikes)</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="student in filteredStudents" :key="student.user_id">
                        <tr :class="rowStateClass(student)">
                            <td>
                                <div class="fw-semibold" x-text="student.name"></div>
                                <div class="text-muted small pl-mono" x-text="student.username"></div>
                            </td>
                            <td>
                                <div class="d-flex flex-wrap gap-1 align-items-center">
                                    <span class="pl-pill" :class="statusPillClass(student)">
                                        <i class="bi" :class="statusBadgeIcon(student)" aria-hidden="true"></i>
                                        <span x-text="statusBadgeLabel(student)"></span>
                                    </span>
                                    <template x-if="student.status !== STATUS_COMPLETED && !student.banned && student.presence_state">
                                        <span class="pl-tag" :class="presenceTagClass(student)" x-text="presenceBadgeLabel(student)"></span>
                                    </template>
                                </div>
                            </td>
                            <td>
                                <div class="d-flex flex-wrap gap-1 align-items-center">
                                    <template x-if="deviceBadgeLabel(student)">
                                        <span class="pl-tag"
                                              :class="{
                                                'is-danger': student.device_class === 'iphone' && student.kiosk_bypass,
                                                'is-ok': student.device_class === 'kiosk' || student.device_class === 'seb'
                                              }">
                                            <i class="bi" :class="student.device_class === 'iphone' ? 'bi-phone' : ((student.device_class === 'kiosk' || student.device_class === 'seb') ? 'bi-shield-check' : 'bi-laptop')" aria-hidden="true"></i>
                                            <span x-text="deviceBadgeLabel(student)"></span>
                                        </span>
                                    </template>
                                    <template x-if="fullscreenBadgeLabel(student)">
                                        <span class="pl-tag"
                                              :class="{
                                                'is-ok': student.fullscreen_status === 'active',
                                                'is-warn': ['denied', 'unsupported', 'exited'].includes(student.fullscreen_status)
                                              }">
                                            <i class="bi" :class="student.fullscreen_status === 'active' ? 'bi-fullscreen' : 'bi-fullscreen-exit'" aria-hidden="true"></i>
                                            <span x-text="fullscreenBadgeLabel(student)"></span>
                                        </span>
                                    </template>
                                    <span class="text-muted small" x-show="!deviceBadgeLabel(student) && !fullscreenBadgeLabel(student)">—</span>
                                </div>
                            </td>
                            <td>
                                <span class="pl-strike-badge" :class="strikeBadgeClass(student)" x-text="student.strikes + ' / ' + maxStrikes"></span>
                            </td>
                            <td class="text-end">
                                <div class="pl-actions">
                                    <?php if (!empty($canUnbanExam)): ?>
                                    <button type="button"
                                            class="pl-act-btn is-ok"
                                            x-show="canUnbanStudentRow(student)"
                                            @click="unbanOrResetStudent(student, false)"
                                            :disabled="actingUserId === student.user_id"
                                            title="Lepas kunci/ban ujian peserta ini (khusus ban ujian, wajib alasan)">
                                        <i class="bi bi-unlock-fill" aria-hidden="true"></i>
                                        <span>Unban</span>
                                    </button>
                                    <button type="button"
                                            class="pl-act-btn"
                                            x-show="isWorkableStatus(student.status)"
                                            @click="unbanOrResetStudent(student, true)"
                                            :disabled="actingUserId === student.user_id"
                                            title="Reset sesi login ganda agar peserta dapat login ulang di perangkat lain">
                                        <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                                        <span>Reset Sesi</span>
                                    </button>
                                    <?php endif; ?>
                                    <?php if (!empty($canEject)): ?>
                                    <button type="button"
                                            class="pl-act-btn is-warn"
                                            @click="ejectStudent(student)"
                                            :disabled="student.status === STATUS_COMPLETED || student.status === STATUS_LOCKED || ejectingUserId === student.user_id || actingUserId === student.user_id"
                                            title="Keluarkan peserta dari sesi ujian saat ini">
                                        <i class="bi bi-door-open-fill" aria-hidden="true"></i>
                                        <span>Eject</span>
                                    </button>
                                    <?php endif; ?>
                                    <?php if (!empty($canForceFinish)): ?>
                                    <button type="button"
                                            class="pl-act-btn is-danger"
                                            x-show="Number(student.status) !== STATUS_COMPLETED"
                                            @click="forceFinishStudent(student)"
                                            :disabled="actingUserId === student.user_id"
                                            title="Paksa kumpulkan ujian peserta ini dan hitung skor sekarang (per siswa)">
                                        <i class="bi bi-check2-square" aria-hidden="true"></i>
                                        <span>Paksa Kumpul</span>
                                    </button>
                                    <?php endif; ?>
                                    <?php if (!empty($canUndoForceFinish)): ?>
                                    <button type="button"
                                            class="pl-act-btn is-ok"
                                            x-show="Number(student.status) === STATUS_COMPLETED && student.completion_reason === 'force_finish'"
                                            @click="undoForceFinishStudent(student)"
                                            :disabled="actingUserId === student.user_id"
                                            title="Batalkan Paksa Kumpul dan buka kembali ujian peserta (khusus Admin)">
                                        <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                                        <span>Undo Kumpul</span>
                                    </button>
                                    <?php endif; ?>
                                    <?php if (!empty($canOpenSuspend)): ?>
                                    <a :href="'<?= esc($suspendUrl ?? base_url('admin/suspend'), 'js') ?>?search=' + encodeURIComponent(student.username)" class="pl-act-btn is-danger" title="Tindak Lanjut / Blokir via Suspend">
                                        <i class="bi bi-shield-lock" aria-hidden="true"></i>
                                        <span>Suspend Menu</span>
                                    </a>
                                    <?php endif; ?>
                                    <?php if (!empty($canReport)): ?>
                                    <button type="button" class="pl-act-btn is-report" @click="openReportModal(student)" title="Laporkan Siswa ke Admin">
                                        <i class="bi bi-flag-fill" aria-hidden="true"></i>
                                        <span>Lapor Admin</span>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    </template>
                    <tr x-show="filteredStudents.length === 0">
                        <td colspan="5" class="text-center py-5 text-muted" x-text="students.length === 0 ? 'Belum ada peserta yang memulai ujian ini.' : 'Tidak ada peserta pada filter atau pencarian yang dipilih.'"></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal Lapor Admin -->
    <div class="modal fade pl-modal" id="reportModal" tabindex="-1" aria-labelledby="reportModalLabel" aria-hidden="true" x-ref="reportModal">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="reportModalLabel"><i class="bi bi-flag text-warning me-2" aria-hidden="true"></i>Lapor Siswa ke Admin</h5>
                    <button type="button" class="btn-close" aria-label="Tutup modal laporan" @click="closeReportModal()"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-3">Siswa terpilih: <strong class="text-body" x-text="reportData.studentName"></strong> (<span class="pl-mono" x-text="reportData.studentUsername"></span>)</p>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small" for="reportActionSelect">Saran Tindakan</label>
                        <select id="reportActionSelect" class="form-select" x-model="reportData.action">
                            <option value="ban">Kunci Ujian (Ban / Suspend)</option>
                            <option value="force_finish">Paksa Kumpul Ujian (Force Submit)</option>
                            <option value="reset">Hapus Ujian (Reset Attempt)</option>
                        </select>
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-semibold small" for="reportReasonInput">Alasan Kecurangan / Pelanggaran</label>
                        <textarea id="reportReasonInput" class="form-control" rows="3" x-model="reportData.reason" placeholder="Contoh: Siswa terlihat membuka buku, sering alt-tab, dll..." required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-ghost px-4" @click="closeReportModal()">Batal</button>
                    <button type="button" class="btn btn-primary px-4" @click="submitReport()" :disabled="!reportData.reason.trim() || isSubmittingReport">
                        <span x-show="!isSubmittingReport">Kirim Laporan</span>
                        <span x-show="isSubmittingReport">Mengirim...</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const APP_CFG = window.APP_CONFIG || {};
const IS_GURU_ROLE = <?= session('role') === 'guru' ? 'true' : 'false' ?>;
const CURRENT_TEST_ID = <?= (int) $test->id ?>;

function proctorLiveDashboard() {
    const appCfg = typeof APP_CFG !== 'undefined' ? APP_CFG : ((typeof window !== 'undefined' && window.APP_CONFIG) ? window.APP_CONFIG : {});
    const isGuruRole = typeof IS_GURU_ROLE !== 'undefined' ? Boolean(IS_GURU_ROLE) : ('<?= session('role') === 'guru' ? 'true' : 'false' ?>' === 'true');
    const currentTestId = typeof CURRENT_TEST_ID !== 'undefined' ? Number(CURRENT_TEST_ID) : (Number('<?= (int) $test->id ?>') || 0);
    const isProctorRole = '<?= session('role') === 'proctor' ? 'proctor' : 'other' ?>' === 'proctor';
    const isAdminRole = '<?= session('role') === 'admin' ? 'admin' : 'other' ?>' === 'admin';
    const canReceiveProctorReports = !isGuruRole && !isProctorRole;
    const initialMaxStrikes = Number('<?= (int) ($maxStrikes ?? 2) ?>') || 2;
    const initialRedisAvailable = '<?= ($redisAvailable ?? true) ? 'ready' : 'down' ?>' !== 'down';
    const loginUrl = '<?= base_url('login') ?>' || '/login';
    const snapshotUrl = '<?= base_url('proctor/live/' . (int) $test->id . '/snapshot') ?>';
    const ejectUrl = '<?= base_url('proctor/live/eject-student') ?>';
    const unbanUrl = '<?= base_url('proctor/live/unban-student') ?>';
    const forceFinishUrl = '<?= base_url('proctor/live/force-finish') ?>';
    const undoForceFinishUrl = '<?= base_url('proctor/live/undo-force-finish') ?>';
    const reportUrl = '<?= base_url('proctor/live/report-student') ?>';
    const csrfFieldName = '<?= csrf_token() ?>' || 'csrf_test_name';
    const initialCsrfHash = '<?= csrf_hash() ?>' || '';

    const statusCfg = appCfg.status || {};
    const STATUS_CREATED   = Number(statusCfg.created ?? 0);
    const STATUS_ACTIVE    = Number(statusCfg.active ?? 1);
    const STATUS_PAUSED    = Number(statusCfg.paused ?? statusCfg.banned ?? 2);
    const STATUS_COMPLETED = Number(statusCfg.completed ?? statusCfg.finished ?? 3);
    const STATUS_LOCKED    = Number(statusCfg.locked ?? 4);

    return {
        STATUS_CREATED,
        STATUS_ACTIVE,
        STATUS_PAUSED,
        STATUS_COMPLETED,
        STATUS_LOCKED,
        proctorToken: '<?= esc($proctorToken ?? '') ?>',
        get wsUrl() {
            // URL ditentukan server (App\Libraries\WebSocketUrl).
            const base = '<?= esc($wsUrl ?? '') ?>' || appCfg.websocket_url || '';
            return base.replace(/\/+$/, '') + '/?proctor_token=' + encodeURIComponent(this.proctorToken || '');
        },
        ws: null,
        connectionState: 'connecting', // 'connecting' | 'live_ws' | 'pubsub_degraded' | 'polling_fallback' | 'auth_required'
        isConnected: false,
        wsAuthenticated: false,
        wsStopped: false,
        pubSubHealthy: true,
        consecutiveUnauthCloses: 0,
        reconnectTimer: null,
        fallbackPollJob: null,
        fallbackPollInterval: null,
        isSyncingSnapshot: false,
        ejectingUserId: null,
        actingUserId: null,
        initializedAtMs: 0,
        lastSnapshotAtMs: 0,
        lastUnknownSyncAtMs: 0,
        maxStrikes: initialMaxStrikes,
        students: [],
        deviceFilter: 'all',
        searchQuery: '',
        audioEnabled: false,
        audioCtx: null,
        reportModalInstance: null,
        isSubmittingReport: false,
        reportData: {
            userId: null,
            studentName: '',
            studentUsername: '',
            action: 'ban',
            reason: ''
        },

        isWorkableStatus(status) {
            const st = Number(status);
            return st !== STATUS_COMPLETED && st !== STATUS_LOCKED && st !== STATUS_PAUSED;
        },

        isSuspendedStatus(status) {
            const st = Number(status);
            return st === STATUS_PAUSED || st === STATUS_LOCKED;
        },

        get connectionBadgeClass() {
            if (this.connectionState === 'live_ws') return 'bg-success';
            if (this.connectionState === 'pubsub_degraded') return 'bg-warning text-dark';
            if (this.connectionState === 'polling_fallback') return 'bg-info text-dark';
            if (this.connectionState === 'auth_required') return 'bg-danger';
            return 'bg-secondary';
        },

        get connectionPillClass() {
            if (this.connectionState === 'live_ws') return 'is-ok';
            if (this.connectionState === 'pubsub_degraded') return 'is-warn';
            if (this.connectionState === 'polling_fallback') return 'is-info';
            if (this.connectionState === 'auth_required') return 'is-danger';
            return 'is-muted';
        },

        get connectionBadgeIcon() {
            if (this.connectionState === 'live_ws') return 'bi-wifi';
            if (this.connectionState === 'pubsub_degraded') return 'bi-exclamation-triangle-fill';
            if (this.connectionState === 'polling_fallback') return 'bi-arrow-repeat';
            if (this.connectionState === 'auth_required') return 'bi-shield-x';
            return 'bi-hourglass-split';
        },

        get connectionBadgeLabel() {
            if (this.connectionState === 'live_ws') return 'Terhubung (Live)';
            if (this.connectionState === 'pubsub_degraded') return 'Live Degraded (Polling)';
            if (this.connectionState === 'polling_fallback') return 'Mode Polling HTTP';
            if (this.connectionState === 'auth_required') return 'Sesi Berakhir';
            return 'Menghubungkan...';
        },

        get connectionBadgeTitle() {
            return 'State koneksi: ' + this.connectionState;
        },

        get onlineCount() {
            return this.students.filter(s => s.is_online && !s.banned && this.isWorkableStatus(s.status)).length;
        },
        get completedCount() {
            return this.students.filter(s => Number(s.status) === STATUS_COMPLETED).length;
        },
        get offlineCount() {
            return this.students.filter(s => !s.is_online && !s.banned && Number(s.status) !== STATUS_COMPLETED).length;
        },
        get bannedCount() {
            return this.students.filter(s => s.banned).length;
        },
        get pausedCount() {
            return this.students.filter(s => Number(s.status) === STATUS_PAUSED).length;
        },
        get lockedCount() {
            return this.students.filter(s => Number(s.status) === STATUS_LOCKED).length;
        },
        get cheatAlertCount() {
            return this.students.reduce((sum, s) => sum + s.strikes, 0);
        },
        isStudentFlagged(s) {
            return Boolean(s && (s.kiosk_bypass || ['denied', 'unsupported', 'exited'].includes(s.fullscreen_status)));
        },
        get flaggedCount() {
            return this.students.filter(s => this.isStudentFlagged(s)).length;
        },
        get iphoneBypassCount() {
            return this.students.filter(s => s.device_class === 'iphone' && Boolean(s.kiosk_bypass)).length;
        },
        get noFullscreenCount() {
            return this.students.filter(s => ['denied', 'unsupported', 'exited'].includes(s.fullscreen_status)).length;
        },
        get kioskCount() {
            return this.students.filter(s => s.device_class === 'kiosk').length;
        },
        get sebCount() {
            return this.students.filter(s => s.device_class === 'seb').length;
        },
        get filteredStudents() {
            let list = this.students;
            if (this.deviceFilter === 'flagged') {
                list = list.filter(s => this.isStudentFlagged(s));
            } else if (this.deviceFilter === 'iphone_bypass') {
                list = list.filter(s => s.device_class === 'iphone' && Boolean(s.kiosk_bypass));
            } else if (this.deviceFilter === 'no_fullscreen') {
                list = list.filter(s => ['denied', 'unsupported', 'exited'].includes(s.fullscreen_status));
            } else if (this.deviceFilter === 'kiosk') {
                list = list.filter(s => s.device_class === 'kiosk');
            } else if (this.deviceFilter === 'seb') {
                list = list.filter(s => s.device_class === 'seb');
            }
            const q = String(this.searchQuery || '').trim().toLowerCase();
            if (q) {
                list = list.filter(s =>
                    String(s.name || '').toLowerCase().includes(q) ||
                    String(s.username || '').toLowerCase().includes(q)
                );
            }
            return list;
        },

        rowStateClass(s) {
            if (!s) return '';
            if (s.flashing) return 'pl-row-flash';
            if (s.banned || this.isStudentFlagged(s)) return 'pl-row-warn';
            if (Number(s.status) === STATUS_COMPLETED) return 'pl-row-done';
            return '';
        },

        strikeBadgeClass(s) {
            if (!s) return '';
            const st = Number(s.strikes || 0);
            if (Number(s.status) === STATUS_LOCKED || st >= this.maxStrikes) return 'is-danger';
            if (st > 0) return 'is-warn';
            return '';
        },

        deviceBadgeLabel(s) {
            if (!s || !s.device_class) return '';
            if (s.device_class === 'iphone') {
                return s.kiosk_bypass ? 'iPhone (Non-Kiosk)' : 'iPhone';
            }
            if (s.device_class === 'kiosk') return 'Kiosk';
            if (s.device_class === 'seb') return 'SEB';
            if (s.device_class === 'android_browser') return 'Browser Android';
            if (s.device_class === 'desktop') return 'Web Desktop';
            return '';
        },

        fullscreenBadgeLabel(s) {
            if (!s || !s.fullscreen_status) return '';
            if (s.fullscreen_status === 'active') return 'Layar Penuh';
            if (['denied', 'unsupported', 'exited'].includes(s.fullscreen_status)) return 'Tanpa Fullscreen';
            return '';
        },

        pauseReasonLabel(reason) {
            if (reason === 'account_ban') return 'Akun Dinonaktifkan';
            if (reason === 'cheat_ban') return 'Pelanggaran Maksimal';
            if (reason === 'device_ban_eject') return 'Dikeluarkan (Device Ban)';
            if (reason === 'proctor_eject') return 'Dikeluarkan Pengawas';
            return 'Ditangguhkan';
        },

        statusBadgeClass(s) {
            if (!s) return 'bg-secondary';
            if (Number(s.status) === STATUS_COMPLETED) return 'bg-info text-dark';
            if (Number(s.status) === STATUS_LOCKED || s.banned) return 'bg-danger';
            if (s.presence_state === 'unknown_degraded') return 'bg-warning text-dark';
            if (s.is_online) return 'bg-success';
            return 'bg-secondary';
        },

        statusPillClass(s) {
            if (!s) return 'is-muted';
            if (Number(s.status) === STATUS_COMPLETED) return 'is-info';
            if (Number(s.status) === STATUS_LOCKED || s.banned) return 'is-danger';
            if (s.presence_state === 'unknown_degraded') return 'is-warn';
            if (s.is_online) return 'is-ok';
            return 'is-muted';
        },

        statusBadgeIcon(s) {
            if (!s) return 'bi-wifi-off';
            if (Number(s.status) === STATUS_COMPLETED) return 'bi-check-circle-fill';
            if (Number(s.status) === STATUS_LOCKED || s.banned) return 'bi-shield-lock-fill';
            if (s.presence_state === 'unknown_degraded') return 'bi-question-circle-fill';
            return s.is_online ? 'bi-wifi' : 'bi-wifi-off';
        },

        statusBadgeLabel(s) {
            if (!s) return 'Offline';
            const st = Number(s.status);
            if (st === STATUS_LOCKED) {
                return 'Terkunci (' + this.pauseReasonLabel(s.pause_reason) + ')';
            }
            if (s.banned || st === STATUS_PAUSED) {
                if (s.pause_reason && s.pause_reason !== 'none') {
                    return this.pauseReasonLabel(s.pause_reason);
                }
                return 'Terkunci';
            }
            if (st === STATUS_COMPLETED) {
                if (s.completion_reason === 'auto_submit_cheat') return 'Selesai (Auto-Submit)';
                if (s.completion_reason === 'expiry_cron') return 'Selesai (Waktu Habis)';
                if (s.completion_reason === 'force_finish') return 'Selesai (Paksa Kumpul)';
                return 'Selesai';
            }
            if (st === STATUS_CREATED) {
                return s.is_online ? 'Siap / Terhubung' : 'Belum Mulai';
            }
            return s.is_online ? 'Online' : 'Offline';
        },

        presenceBadgeClass(s) {
            if (!s) return 'bg-secondary-subtle text-secondary';
            if (s.presence_state === 'live_ws') return 'bg-success-subtle text-success border border-success-subtle';
            if (s.presence_state === 'kiosk_only') return 'bg-primary-subtle text-primary border border-primary-subtle';
            if (s.presence_state === 'http_recent') return 'bg-info-subtle text-info-emphasis border border-info-subtle';
            if (s.presence_state === 'unknown_degraded') return 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
            return 'bg-secondary-subtle text-secondary';
        },

        presenceTagClass(s) {
            if (!s) return '';
            if (s.presence_state === 'kiosk_only' && s.kiosk_heartbeat_state === 'stale') return 'is-warn';
            if (s.presence_state === 'unknown_degraded') return 'is-warn';
            if (s.presence_state === 'live_ws') return 'is-ok';
            return '';
        },

        presenceBadgeLabel(s) {
            if (!s) return '';
            if (s.presence_state === 'live_ws') return 'WS';
            if (s.presence_state === 'kiosk_only') return s.kiosk_heartbeat_state === 'stale' ? 'Kiosk (Stale)' : 'Kiosk';
            if (s.presence_state === 'http_recent') return 'HTTP';
            if (s.presence_state === 'unknown_degraded') return 'Redis Down';
            return '';
        },

        mapAttemptRow(a) {
            const first = String(a.firstname ?? '').trim();
            const last  = String(a.lastname ?? '').trim();
            const fullName = [first, last].filter(Boolean).join(' ').trim();
            const status = Number(a.status ?? 0);
            const pauseReason = String(a.pause_reason || 'none');
            const completionReason = String(a.completion_reason || 'none');
            const isSuspended = this.isSuspendedStatus(status);
            return {
                attempt_id: parseInt(a.attempt_id, 10) || 0,
                user_id: parseInt(a.user_id, 10) || 0,
                name: fullName || String(a.username || ('Peserta #' + (a.user_id || ''))),
                username: String(a.username || ''),
                is_online: Boolean(a.is_online) && !isSuspended && status !== STATUS_COMPLETED,
                ws_connected: Boolean(a.ws_connected),
                kiosk_heartbeat_state: String(a.kiosk_heartbeat_state || 'none'),
                kiosk_last_seen_ms: (a.kiosk_heartbeat_state === 'online') ? Date.now() : (a.kiosk_heartbeat_state === 'stale' ? Date.now() - 35000 : 0),
                web_recent: Boolean(a.web_recent),
                presence_state: String(a.presence_state || (a.is_online ? 'live_ws' : 'offline')),
                strikes: parseInt(a.cheat_strikes ?? a.strikes ?? 0, 10) || 0,
                banned: isSuspended,
                status,
                pause_reason: pauseReason,
                completion_reason: completionReason,
                device_class: String(a.device_class || ''),
                kiosk_bypass: Boolean(a.kiosk_bypass),
                fullscreen_status: String(a.fullscreen_status || ''),
                device_flag_updated_at: a.device_flag_updated_at || null,
                flashing: false
            };
        },

        readCsrf() {
            const headerMeta = typeof document !== 'undefined' ? document.querySelector?.('meta[name="csrf-header"]') : null;
            const tokenMeta  = typeof document !== 'undefined' ? document.querySelector?.('meta[name="csrf-token"]') : null;
            const hidden     = typeof document !== 'undefined' ? document.querySelector?.('input[name="' + csrfFieldName + '"]') : null;
            const headerName = (headerMeta && headerMeta.getAttribute('content')) || 'X-CSRF-TOKEN';
            const tokenValue = (hidden && hidden.value) || (tokenMeta && tokenMeta.getAttribute('content')) || initialCsrfHash || '';
            return { headerName, tokenValue };
        },

        writeCsrf(newHash) {
            if (!newHash || typeof document === 'undefined') return;
            const tokenMeta = document.querySelector?.('meta[name="csrf-token"]');
            if (tokenMeta) tokenMeta.setAttribute('content', newHash);
            (document.querySelectorAll?.('input[name="' + csrfFieldName + '"]') || []).forEach(el => {
                el.value = newHash;
            });
        },

        setConnectionState(nextState) {
            const prevState = this.connectionState;
            this.connectionState = nextState;
            this.isConnected = nextState === 'live_ws' || nextState === 'pubsub_degraded';
            if (nextState === 'polling_fallback' || nextState === 'pubsub_degraded') {
                this.startFallbackPolling();
            } else if (nextState === 'live_ws') {
                this.stopFallbackPolling();
                if (prevState === 'pubsub_degraded' && (Date.now() - (this.lastSnapshotAtMs || 0)) > 1500) {
                    this.syncSnapshot();
                }
            } else if (nextState === 'auth_required') {
                this.stopFallbackPolling();
            }
        },

        startFallbackPolling() {
            if (this.wsStopped && this.connectionState === 'auth_required') return;
            const pollCfg = (APP_CFG && APP_CFG.polling) || {};
            const fallbackMs = Number(pollCfg.proctor_live_fallback_ms) || Number(APP_CFG.proctor_poll_ms) || 4000;
            if (typeof window !== 'undefined' && window.CbtPolling && typeof window.CbtPolling.create === 'function') {
                if (!this.fallbackPollJob) {
                    this.fallbackPollJob = window.CbtPolling.create({
                        key: 'proctor-live-' + currentTestId,
                        task: 'live',
                        interval: fallbackMs,
                        when: () => this.connectionState === 'polling_fallback' || this.connectionState === 'pubsub_degraded',
                        run: () => this.syncSnapshot({ refreshToken: !this.proctorToken || this.connectionState === 'polling_fallback' })
                    });
                }
                this.fallbackPollJob.start();
                return;
            }
            if (!this.fallbackPollInterval && typeof setInterval === 'function') {
                this.fallbackPollInterval = setInterval(() => {
                    if (this.connectionState === 'polling_fallback' || this.connectionState === 'pubsub_degraded') {
                        this.syncSnapshot({ refreshToken: !this.proctorToken });
                    }
                }, fallbackMs);
            }
        },

        stopFallbackPolling() {
            if (this.fallbackPollJob && typeof this.fallbackPollJob.stop === 'function') {
                this.fallbackPollJob.stop();
            }
            if (this.fallbackPollInterval && typeof clearInterval === 'function') {
                clearInterval(this.fallbackPollInterval);
                this.fallbackPollInterval = null;
            }
        },

        retryRealtimeUpgrade() {
            this.wsStopped = false;
            this.consecutiveUnauthCloses = 0;
            this.syncSnapshot({ refreshToken: true }).then((res) => {
                if (res && res.proctor_token) {
                    this.proctorToken = res.proctor_token;
                    this.setConnectionState('connecting');
                    this.connectWebSocket();
                }
            });
        },

        syncSnapshot(options = {}) {
            if (this.isSyncingSnapshot && !options.force) {
                return Promise.resolve(null);
            }
            if (typeof fetch !== 'function') {
                return Promise.resolve(null);
            }
            this.isSyncingSnapshot = true;
            const url = snapshotUrl + (options.refreshToken ? '?refresh_token=1' : '');
            return fetch(url, {
                method: 'GET',
                credentials: 'include',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': window.CbtProto.CONTENT_TYPE
                }
            }).then(async (r) => {
                const hdrCsrf = r && r.headers && typeof r.headers.get === 'function' ? r.headers.get('X-CSRF-TOKEN') : '';
                if (hdrCsrf) this.writeCsrf(hdrCsrf);

                if (r.status === 401 || r.status === 403) {
                    this.wsStopped = true;
                    this.setConnectionState('auth_required');
                    if (this.reconnectTimer) {
                        clearTimeout(this.reconnectTimer);
                        this.reconnectTimer = null;
                    }
                    try { if (this.ws) this.ws.close(); } catch (err) {}
                    window.location.href = loginUrl;
                    return null;
                }
                if (!r.ok) return null;
                const data = await window.CbtProto.decodeResponse(r, 'ProctorSnapshotResponse').catch(() => null);
                if (!data || data.status !== 'success') return null;

                this.lastSnapshotAtMs = Date.now();
                if (data.max_strikes) {
                    this.maxStrikes = Number(data.max_strikes) || this.maxStrikes;
                }
                if (Array.isArray(data.students)) {
                    const prevFlashing = new Map(this.students.filter(s => s.flashing).map(s => [s.user_id, true]));
                    this.students = data.students.map(row => {
                        const mapped = this.mapAttemptRow(row);
                        if (prevFlashing.get(mapped.user_id)) mapped.flashing = true;
                        return mapped;
                    });
                }
                if (data.redis_available === false) {
                    this.proctorToken = '';
                    this.setConnectionState('polling_fallback');
                } else if (data.proctor_token) {
                    this.proctorToken = data.proctor_token;
                    this.consecutiveUnauthCloses = 0;
                    if (this.connectionState === 'polling_fallback') {
                        this.wsStopped = false;
                        this.setConnectionState('connecting');
                        this.connectWebSocket();
                    }
                }
                return data;
            }).catch(() => null).finally(() => {
                this.isSyncingSnapshot = false;
            });
        },

        initDashboard() {
            this.initializedAtMs = Date.now();
            this.lastSnapshotAtMs = this.initializedAtMs;
            // Load initial data from PHP
            const initialData = <?= json_encode($attempts) ?>;
            this.students = (Array.isArray(initialData) ? initialData : []).map(a => this.mapAttemptRow(a));

            // Initialize bootstrap modal
            this.reportModalInstance = new bootstrap.Modal(this.$refs.reportModal);

            if (typeof window !== 'undefined') {
                window.onStudentAccessRequestResolved = (req, decision) => {
                    if (!req) return;
                    const resolvedAction = String(decision || req.resolved_action || '');
                    const targetStudent = this.students.find(s => Number(s.user_id) === Number(req.student_id));
                    if (!targetStudent) return;
                    if (resolvedAction === 'approve_reset_session') {
                        targetStudent.ws_connected = false;
                        targetStudent.is_online = false;
                        targetStudent.presence_state = 'offline';
                        return;
                    }
                    if (resolvedAction === 'approve_unban' || resolvedAction === '') {
                        targetStudent.banned = false;
                        targetStudent.strikes = 0;
                        targetStudent.pause_reason = 'none';
                        if (this.isSuspendedStatus(targetStudent.status)) {
                            targetStudent.status = STATUS_ACTIVE;
                        }
                    }
                };
            }

            if (!initialRedisAvailable || !this.proctorToken) {
                this.setConnectionState('polling_fallback');
                return;
            }

            this.connectWebSocket();

            const pollCfg = (APP_CFG && APP_CFG.polling) || {};
            const periodicResyncMs = Number(pollCfg.proctor_periodic_resync_ms) || 20000;
            const resyncMinAgeMs = Math.max(1000, periodicResyncMs - 5000);
            const kioskOnlineFreshMs = Number(pollCfg.kiosk_online_fresh_ms) || 30000;
            const kioskStaleFreshMs = Number(pollCfg.kiosk_stale_fresh_ms) || 75000;
            const kioskStalenessCheckMs = Number(pollCfg.proctor_live_fallback_ms) || Number(APP_CFG.proctor_poll_ms) || 4000;

            if (!this.periodicResyncInterval && typeof setInterval === 'function') {
                this.periodicResyncInterval = setInterval(() => {
                    if (this.wsStopped) return;
                    if (this.connectionState === 'live_ws' && (Date.now() - (this.lastSnapshotAtMs || 0)) >= resyncMinAgeMs) {
                        this.syncSnapshot();
                    }
                }, periodicResyncMs);
            }
            if (!this.kioskStalenessTimer && typeof setInterval === 'function') {
                this.kioskStalenessTimer = setInterval(() => {
                    const nowMs = Date.now();
                    for (const s of this.students) {
                        if (!s || !s.kiosk_last_seen_ms) continue;
                        const ageMs = nowMs - s.kiosk_last_seen_ms;
                        if (s.kiosk_heartbeat_state === 'online' && ageMs > kioskOnlineFreshMs) {
                            s.kiosk_heartbeat_state = ageMs > kioskStaleFreshMs ? 'expired' : 'stale';
                        } else if (s.kiosk_heartbeat_state === 'stale' && ageMs > kioskStaleFreshMs) {
                            s.kiosk_heartbeat_state = 'expired';
                            if (!s.ws_connected && !s.web_recent && s.presence_state === 'kiosk_only') {
                                s.presence_state = 'offline';
                                s.is_online = false;
                            }
                        }
                    }
                }, kioskStalenessCheckMs);
            }
        },

        showToast(opts) {
            if (typeof window !== 'undefined' && window.CbtAccessRequestNotifier && typeof window.CbtAccessRequestNotifier.showToastWhenIdle === 'function') {
                window.CbtAccessRequestNotifier.showToastWhenIdle(opts);
                return;
            }
            if (typeof Swal !== 'undefined') {
                Swal.fire(opts);
            }
        },

        escapeHtml(val) {
            return String(val ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        },

        connectWebSocket() {
            if (this.wsStopped) return;
            if (!this.proctorToken) {
                this.setConnectionState('polling_fallback');
                return;
            }
            try {
                this.ws = new WebSocket(this.wsUrl);
                this.ws.binaryType = 'arraybuffer';
                this.wsAuthenticated = false;

                this.ws.onopen = () => {
                    if (this.reconnectTimer) {
                        clearTimeout(this.reconnectTimer);
                        this.reconnectTimer = null;
                    }
                };

                this.ws.onmessage = (e) => {
                    window.CbtProto.wsDispatch(e.data, (res) => {
                    const ev = res.event || res.type;
                    res.event = ev;
                    if (ev === 'connected') {
                        this.wsAuthenticated = true;
                        this.consecutiveUnauthCloses = 0;
                        const pubSubOk = (res.data && res.data.pubsub_healthy !== undefined)
                            ? Boolean(res.data.pubsub_healthy)
                            : (res.pubsub_healthy !== undefined ? Boolean(res.pubsub_healthy) : true);
                        this.pubSubHealthy = pubSubOk;
                        this.setConnectionState(pubSubOk ? 'live_ws' : 'pubsub_degraded');
                        if (this.reconnectTimer) {
                            clearTimeout(this.reconnectTimer);
                            this.reconnectTimer = null;
                        }
                        if ((Date.now() - this.lastSnapshotAtMs) > 2500) {
                            this.syncSnapshot();
                        }
                        return;
                    }
                    if (ev === 'heartbeat') {
                        const ps = (res.data && res.data.pubsub_healthy !== undefined) ? res.data.pubsub_healthy : res.pubsub_healthy;
                        if (ps !== undefined) {
                            this.pubSubHealthy = Boolean(ps);
                            this.setConnectionState(this.pubSubHealthy ? 'live_ws' : 'pubsub_degraded');
                        }
                        if (this.ws && this.ws.readyState === WebSocket.OPEN) {
                            this.ws.send(window.CbtProto.wsEncode({ type: 'pong', event: 'pong' }));
                        }
                        return;
                    }
                    if (ev === 'pubsub_status') {
                        const healthy = Boolean((res.data && res.data.pubsub_healthy !== undefined) ? res.data.pubsub_healthy : res.pubsub_healthy);
                        this.pubSubHealthy = healthy;
                        this.setConnectionState(healthy ? 'live_ws' : 'pubsub_degraded');
                        return;
                    }
                    this.handleWebSocketEvent(res);
                    });
                };

                this.ws.onclose = () => {
                    this.isConnected = false;
                    if (this.wsStopped) return;
                    if (!this.wsAuthenticated) {
                        this.consecutiveUnauthCloses = (this.consecutiveUnauthCloses || 0) + 1;
                        if (this.consecutiveUnauthCloses === 2) {
                            // Segarkan proctor_token via HTTP sebelum menganggap autentikasi gagal permanen.
                            this.syncSnapshot({ refreshToken: true });
                        }
                        if (this.consecutiveUnauthCloses > 5) {
                            this.wsStopped = true;
                            this.setConnectionState('auth_required');
                            window.location.href = loginUrl;
                            return;
                        }
                    } else {
                        this.setConnectionState('connecting');
                    }
                    this.reconnectTimer = setTimeout(() => this.connectWebSocket(), appCfg.proctor_reconnect_ms || 3000);
                };

                this.ws.onerror = (err) => {
                    console.error('WebSocket Error:', err);
                };
            } catch (e) {
                console.error(e);
                this.setConnectionState('polling_fallback');
            }
        },

        handleWebSocketEvent(res) {
            const event = res.event;
            const data = res.data || {};

            if (event === 'kick' || event === 'ban') {
                this.wsStopped = true;
                this.setConnectionState('auth_required');
                if (this.reconnectTimer) {
                    clearTimeout(this.reconnectTimer);
                    this.reconnectTimer = null;
                }
                try { if (this.ws) this.ws.close(); } catch (err) {}
                window.location.href = loginUrl;
                return;
            }

            if (event === 'student_connected') {
                const uid = Number(data.user_id || res.user_id || 0);
                const s = this.students.find(st => st.user_id === uid);
                if (s) {
                    s.ws_connected = true;
                    s.presence_state = 'live_ws';
                    s.is_online = this.isWorkableStatus(s.status);
                } else if (uid > 0 && (Date.now() - (this.lastUnknownSyncAtMs || 0)) >= 3000) {
                    this.lastUnknownSyncAtMs = Date.now();
                    this.syncSnapshot();
                }
            } else if (event === 'student_disconnected') {
                const uid = Number(data.user_id || res.user_id || 0);
                const s = this.students.find(st => st.user_id === uid);
                if (s) {
                    s.ws_connected = false;
                    if (s.kiosk_heartbeat_state === 'online' || s.kiosk_heartbeat_state === 'stale') {
                        s.presence_state = 'kiosk_only';
                        s.is_online = this.isWorkableStatus(s.status);
                    } else if (s.web_recent) {
                        s.presence_state = 'http_recent';
                        s.is_online = this.isWorkableStatus(s.status);
                    } else {
                        s.presence_state = 'offline';
                        s.is_online = false;
                    }
                }
            } else if (event === 'kiosk_event') {
                const uid = Number(data.user_id ?? res.user_id ?? 0);
                const s = this.students.find(st => st.user_id === uid);
                if (s) {
                    s.kiosk_heartbeat_state = 'online';
                    s.kiosk_last_seen_ms = Date.now();
                    if (!s.device_class) s.device_class = 'kiosk';
                    if (!s.ws_connected) s.presence_state = 'kiosk_only';
                    s.is_online = this.isWorkableStatus(s.status);
                }
            } else if (event === 'proctor_alert') {
                const innerData = (data && typeof data.data === 'object' && data.data !== null) ? data.data : data;
                const realEvent = (data.event && data.event !== 'proctor_alert') ? data.event : innerData.event;
                const targetUserId = Number(innerData.user_id ?? data.user_id ?? 0);

                if (realEvent === 'ban' || realEvent === 'modified_browser' || realEvent === 'account_ban') {
                    this.triggerCheatAlert(targetUserId, innerData, realEvent);
                } else if (realEvent === 'ejected') {
                    this.triggerEjectedState(targetUserId, innerData);
                } else if (realEvent === 'cheat_strike') {
                    this.triggerStrikeWarning(targetUserId, innerData);
                } else if (realEvent === 'auto_submit') {
                    this.triggerAutoSubmitAlert(targetUserId, innerData.reason ?? data.reason, innerData);
                } else if (realEvent === 'student_connected') {
                    this.updateStudentStatus(targetUserId, true);
                } else if (realEvent === 'student_disconnected') {
                    this.updateStudentStatus(targetUserId, false);
                } else if (realEvent === 'pubsub_status') {
                    const healthy = Boolean(innerData.pubsub_healthy);
                    this.pubSubHealthy = healthy;
                    this.setConnectionState(healthy ? 'live_ws' : 'pubsub_degraded');
                } else if (realEvent === 'student_started') {
                    this.handleStudentStarted(targetUserId, innerData);
                } else if (realEvent === 'student_finished') {
                    this.handleStudentFinished(targetUserId, innerData);
                } else if (realEvent === 'attempt_released' || realEvent === 'strikes_reset') {
                    this.handleAttemptReleased(targetUserId, innerData);
                } else if (realEvent === 'attempt_removed') {
                    this.handleAttemptRemoved(targetUserId, innerData);
                } else if (realEvent === 'proctor_report_alert') {
                    this.handleProctorReport(innerData);
                } else if (realEvent === 'device_flag') {
                    this.handleDeviceFlagAlert(innerData);
                }
            } else if (event === 'proctor_report_alert') {
                const reportData = (data && typeof data.data === 'object' && data.data !== null) ? data.data : data;
                this.handleProctorReport(reportData);
            } else if (event === 'device_flag') {
                const flagData = (data && typeof data.data === 'object' && data.data !== null) ? data.data : data;
                this.handleDeviceFlagAlert(flagData);
            }
        },

        handleDeviceFlagAlert(payload) {
            if (!payload || typeof payload !== 'object') return;
            const targetId = Number(payload.user_id || 0);
            const student = this.students.find(s => s.user_id === targetId);
            if (!student) return;

            const prevSig = `${student.device_class}|${student.kiosk_bypass ? 1 : 0}|${student.fullscreen_status}`;
            const nextDeviceClass = payload.device_class !== undefined ? String(payload.device_class || '') : student.device_class;
            const nextBypass = payload.kiosk_bypass !== undefined ? Boolean(payload.kiosk_bypass) : student.kiosk_bypass;
            const nextFs = payload.fullscreen_status !== undefined ? String(payload.fullscreen_status || '') : student.fullscreen_status;
            const nextSig = `${nextDeviceClass}|${nextBypass ? 1 : 0}|${nextFs}`;

            student.device_class = nextDeviceClass;
            student.kiosk_bypass = nextBypass;
            student.fullscreen_status = nextFs;
            if (payload.updated_at !== undefined) {
                student.device_flag_updated_at = payload.updated_at;
            }

            if (prevSig !== nextSig && this.isStudentFlagged(student)) {
                student.flashing = true;
                this.playBeep(true);
                const badges = [this.deviceBadgeLabel(student), this.fullscreenBadgeLabel(student)].filter(Boolean).join(' • ');
                this.showToast({
                    toast: true,
                    position: 'top-end',
                    icon: 'warning',
                    title: 'Flag Perangkat / Layar',
                    html: `<strong>${this.escapeHtml(student.name)}</strong> (${this.escapeHtml(student.username)})<br><span class="text-danger fw-semibold">${this.escapeHtml(badges || 'Perlu verifikasi pengawas')}</span>`,
                    showConfirmButton: false,
                    timer: 6500,
                    timerProgressBar: true
                });
                setTimeout(() => {
                    student.flashing = false;
                }, 4000);
            }
        },

        handleProctorReport(reportData) {
            if (!reportData) return;
            if (isGuruRole && (reportData.report_kind === 'student_access_request' || reportData.report_kind === 'student_request_resolved')) {
                const evTestId = Number(reportData.exam_test_id || 0);
                if (evTestId !== currentTestId) {
                    return;
                }
            }
            if (reportData.report_kind === 'student_access_request') {
                if (window.CbtAccessRequestNotifier && typeof window.CbtAccessRequestNotifier.enqueueRequest === 'function') {
                    window.CbtAccessRequestNotifier.enqueueRequest(reportData);
                }
                return;
            }
            if (reportData.report_kind === 'student_request_resolved') {
                if (window.CbtAccessRequestNotifier && typeof window.CbtAccessRequestNotifier.markResolved === 'function') {
                    window.CbtAccessRequestNotifier.markResolved(reportData);
                }
                const evTestId = Number(reportData.exam_test_id || 0);
                if (evTestId > 0 && evTestId !== currentTestId) {
                    return;
                }
                const resolvedAction = String(reportData.resolved_action || '');
                const targetStudent = this.students.find(s => Number(s.user_id) === Number(reportData.student_id));
                if (targetStudent) {
                    if (resolvedAction === 'approve_reset_session') {
                        targetStudent.ws_connected = false;
                        targetStudent.is_online = false;
                        targetStudent.presence_state = 'offline';
                    } else if ((reportData.status === 'approved' || reportData.status === 'superseded')
                        && (resolvedAction === 'approve_unban' || resolvedAction === '')) {
                        targetStudent.banned = false;
                        targetStudent.strikes = 0;
                        targetStudent.pause_reason = 'none';
                        if (this.isSuspendedStatus(targetStudent.status)) {
                            targetStudent.status = STATUS_ACTIVE;
                        }
                    }
                }
                return;
            }
            if (!canReceiveProctorReports) return;
            if (window.CbtAccessRequestNotifier && typeof window.CbtAccessRequestNotifier.handleProctorSupervisorReport === 'function') {
                window.CbtAccessRequestNotifier.handleProctorSupervisorReport(reportData);
                return;
            }
        },

        updateStudentStatus(userId, isOnline) {
            const targetId = Number(userId);
            const student = this.students.find(s => s.user_id === targetId);
            if (student) {
                student.ws_connected = Boolean(isOnline);
                student.presence_state = isOnline ? 'live_ws' : 'offline';
                student.is_online = Boolean(isOnline) && this.isWorkableStatus(student.status);
            }
        },

        handleStudentStarted(userId, payload = {}) {
            const targetId = Number(userId);
            const student = this.students.find(s => s.user_id === targetId);
            if (!student) {
                if (targetId > 0 && (Date.now() - (this.lastUnknownSyncAtMs || 0)) >= 3000) {
                    this.lastUnknownSyncAtMs = Date.now();
                    this.syncSnapshot();
                }
                return;
            }
            student.status = Number(payload.status ?? STATUS_ACTIVE);
            student.pause_reason = 'none';
            student.completion_reason = 'none';
            student.banned = false;
            student.is_online = true;
            if (student.presence_state === 'offline') {
                student.presence_state = 'http_recent';
            }
        },

        handleStudentFinished(userId, payload = {}) {
            const targetId = Number(userId);
            const student = this.students.find(s => s.user_id === targetId);
            if (!student) return;
            student.status = STATUS_COMPLETED;
            student.completion_reason = String(payload.completion_reason || 'manual_submit');
            student.pause_reason = 'none';
            student.banned = false;
            student.is_online = false;
            student.ws_connected = false;
            student.presence_state = 'offline';
        },

        handleAttemptReleased(userId, payload = {}) {
            const targetId = Number(userId);
            const student = this.students.find(s => s.user_id === targetId);
            if (!student) return;
            student.strikes = 0;
            student.banned = false;
            student.pause_reason = 'none';
            if (
                this.isSuspendedStatus(student.status) ||
                (Number(student.status) === STATUS_COMPLETED && student.completion_reason === 'force_finish')
            ) {
                student.status = Number(payload.status ?? STATUS_ACTIVE);
                student.completion_reason = 'none';
            }
        },

        handleAttemptRemoved(userId, payload = {}) {
            const targetUserId = Number(userId);
            const targetAttemptId = Number(payload.attempt_id || 0);
            this.students = this.students.filter(s => {
                if (targetAttemptId > 0 && s.attempt_id === targetAttemptId) return false;
                if (targetAttemptId === 0 && targetUserId > 0 && s.user_id === targetUserId) return false;
                return true;
            });
        },

        triggerStrikeWarning(userId, payload = {}) {
            const targetId = Number(userId);
            const student = this.students.find(s => s.user_id === targetId);
            if (!student) return;
            if (payload.cheat_strikes !== undefined) {
                student.strikes = Number(payload.cheat_strikes);
            } else {
                student.strikes++;
            }
            student.flashing = true;
            this.playBeep();
            setTimeout(() => { student.flashing = false; }, 3000);
        },

        triggerEjectedState(userId, payload = {}) {
            const targetId = Number(userId);
            const student = this.students.find(s => s.user_id === targetId);
            if (!student) return;
            student.status = Number(payload.status ?? STATUS_PAUSED);
            student.pause_reason = String(payload.pause_reason || 'proctor_eject');
            student.banned = true;
            student.is_online = false;
            student.ws_connected = false;
            student.presence_state = 'offline';
            student.flashing = true;
            setTimeout(() => { student.flashing = false; }, 3000);
        },

        triggerCheatAlert(userId, payload = {}, realEvent = 'ban') {
            const targetId = Number(userId);
            const student = this.students.find(s => s.user_id === targetId);
            if (student) {
                if (payload && payload.cheat_strikes !== undefined) {
                    student.strikes = Number(payload.cheat_strikes);
                } else {
                    student.strikes++;
                }
                student.status = Number((payload && payload.status) || STATUS_LOCKED);
                student.pause_reason = String((payload && payload.pause_reason) || (realEvent === 'account_ban' ? 'account_ban' : 'cheat_ban'));
                student.banned = true;
                student.is_online = false;
                student.ws_connected = false;
                student.presence_state = 'offline';

                // Flash red effect
                student.flashing = true;
                this.playBeep();

                setTimeout(() => {
                    student.flashing = false;
                }, 3000); // Stop flashing after 3s (remains banned color)
            }
        },

        triggerAutoSubmitAlert(userId, reason, payload = {}) {
            const targetId = Number(userId);
            const student = this.students.find(s => s.user_id === targetId);
            if (student) {
                if (payload && payload.cheat_strikes !== undefined) {
                    student.strikes = Number(payload.cheat_strikes);
                } else {
                    student.strikes++;
                }
                student.status = STATUS_COMPLETED;
                student.completion_reason = String((payload && payload.completion_reason) || 'auto_submit_cheat');
                student.pause_reason = 'none';
                student.banned = false;
                student.is_online = false;
                student.ws_connected = false;
                student.presence_state = 'offline';

                this.showToast({
                    title: 'Auto-Submit Terdeteksi!',
                    text: `Siswa ${student.name} (${student.username}) terdeteksi ${reason || 'melakukan pelanggaran'} dan ujiannya telah otomatis dikumpulkan.`,
                    icon: 'warning',
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 8000,
                    timerProgressBar: true
                });

                student.flashing = true;
                this.playBeep();

                setTimeout(() => {
                    student.flashing = false;
                }, 4000);
            }
        },

        ejectStudent(student) {
            if (!student || !student.user_id) return;
            const promptPromise = typeof Swal !== 'undefined'
                ? Swal.fire({
                    title: 'Keluarkan Peserta (Eject)?',
                    html: `Siswa <strong>${this.escapeHtml(student.name)}</strong> (${this.escapeHtml(student.username)}) akan dikeluarkan dari sesi ujian saat ini.<br><span class="text-muted small">Status berubah menjadi Pause (Dikeluarkan Pengawas), bukan Ban permanen.</span>`,
                    input: 'text',
                    inputLabel: 'Alasan (opsional)',
                    inputPlaceholder: 'Contoh: Perlu verifikasi ulang perangkat di ruang ujian',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Keluarkan',
                    confirmButtonColor: '#d97706',
                    cancelButtonText: 'Batal'
                })
                : Promise.resolve({ isConfirmed: true, value: '' });

            promptPromise.then((res) => {
                if (!res || !res.isConfirmed) return;
                this.ejectingUserId = student.user_id;
                const { headerName, tokenValue } = this.readCsrf();

                fetch(ejectUrl, {
                    method: 'POST',
                    credentials: 'include',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': window.CbtProto.CONTENT_TYPE,
                        'Content-Type': window.CbtProto.CONTENT_TYPE,
                        [headerName]: tokenValue
                    },
                    body: window.CbtProto.encode('ProctorActionRequest', {
                        test_id: currentTestId,
                        user_id: student.user_id,
                        reason: String(res.value || '').trim()
                    })
                }).then(async (r) => {
                    const hdrCsrf = r.headers && typeof r.headers.get === 'function' ? r.headers.get('X-CSRF-TOKEN') : '';
                    if (hdrCsrf) this.writeCsrf(hdrCsrf);
                    const body = await window.CbtProto.decodeResponse(r, 'ProctorActionResponse').catch(() => null);
                    if (!r.ok || !body || body.status !== 'success') {
                        throw new Error((body && body.message) || ('HTTP ' + r.status));
                    }
                    student.status = Number(body.attempt_status ?? STATUS_PAUSED);
                    student.pause_reason = String(body.pause_reason || 'proctor_eject');
                    student.banned = true;
                    student.is_online = false;
                    student.ws_connected = false;
                    student.presence_state = 'offline';
                    this.showToast({
                        title: 'Peserta Dikeluarkan',
                        text: body.message || 'Peserta berhasil di-eject.',
                        icon: 'success',
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 3000
                    });
                }).catch((err) => {
                    this.showToast({
                        title: 'Gagal Eject',
                        text: (err && err.message) || 'Tidak dapat mengeluarkan peserta.',
                        icon: 'error',
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 3500
                    });
                }).finally(() => {
                    this.ejectingUserId = null;
                });
            });
        },

        canUnbanStudentRow(s) {
            if (!s) return false;
            const st = Number(s.status);
            if (!s.banned && st !== STATUS_PAUSED && st !== STATUS_LOCKED) return false;
            const reason = String(s.pause_reason || 'none');
            if (reason === 'device_ban_eject') return false;
            if (isAdminRole) return true;
            return reason === 'cheat_ban' || reason === 'proctor_eject';
        },

        unbanOrResetStudent(student, resetSessionOnly = false) {
            if (!student || !student.user_id) return;
            const title = resetSessionOnly
                ? 'Reset Sesi Login Peserta?'
                : 'Lepas Kunci Ujian (Unban)?';
            const desc = resetSessionOnly
                ? `Sesi login ganda milik <strong>${this.escapeHtml(student.name)}</strong> (${this.escapeHtml(student.username)}) akan dibersihkan agar dapat login ulang di perangkat lain.`
                : `Kunci ujian <strong>${this.escapeHtml(student.name)}</strong> (${this.escapeHtml(student.username)}) akan dibuka, strike direset ke 0, dan sesi login ganda dibersihkan.<br><span class="text-muted small">Hanya berlaku untuk ban ujian (Pelanggaran / Eject). Ban akun manual Admin & ban perangkat EXAMBRO tetap khusus Admin.</span>`;
            const confirmText = resetSessionOnly ? 'Ya, Reset Sesi' : 'Ya, Lepas Kunci';
            const placeholder = resetSessionOnly
                ? 'Contoh: Perangkat siswa hang dan pindah komputer lab'
                : 'Contoh: Salah deteksi pindah tab saat pop-up sistem muncul';

            const promptPromise = typeof Swal !== 'undefined'
                ? Swal.fire({
                    title,
                    html: desc,
                    input: 'text',
                    inputLabel: 'Alasan wajib diisi (minimal 5 karakter)',
                    inputPlaceholder: placeholder,
                    inputValidator: (val) => {
                        if (!val || String(val).trim().length < 5) {
                            return 'Alasan wajib diisi minimal 5 karakter untuk audit log.';
                        }
                        return null;
                    },
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: confirmText,
                    confirmButtonColor: '#15803d',
                    cancelButtonText: 'Batal'
                })
                : Promise.resolve({ isConfirmed: false, value: '' });

            promptPromise.then((res) => {
                if (!res || !res.isConfirmed) return;
                const reason = String(res.value || '').trim();
                if (reason.length < 5) return;

                this.actingUserId = student.user_id;
                const { headerName, tokenValue } = this.readCsrf();

                fetch(unbanUrl, {
                    method: 'POST',
                    credentials: 'include',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': window.CbtProto.CONTENT_TYPE,
                        'Content-Type': window.CbtProto.CONTENT_TYPE,
                        [headerName]: tokenValue
                    },
                    body: window.CbtProto.encode('ProctorActionRequest', {
                        test_id: currentTestId,
                        user_id: student.user_id,
                        reason: reason,
                        reset_session_only: Boolean(resetSessionOnly)
                    })
                }).then(async (r) => {
                    const hdrCsrf = r.headers && typeof r.headers.get === 'function' ? r.headers.get('X-CSRF-TOKEN') : '';
                    if (hdrCsrf) this.writeCsrf(hdrCsrf);
                    const body = await window.CbtProto.decodeResponse(r, 'ProctorActionResponse').catch(() => null);
                    if (body && body.csrf_hash) this.writeCsrf(body.csrf_hash);
                    if (!r.ok || !body || body.status !== 'success') {
                        throw new Error((body && body.message) || ('HTTP ' + r.status));
                    }
                    if (!resetSessionOnly) {
                        student.status = Number(body.attempt_status ?? STATUS_ACTIVE);
                        student.pause_reason = 'none';
                        student.banned = false;
                        student.strikes = 0;
                    }
                    this.showToast({
                        title: resetSessionOnly ? 'Sesi Direset' : 'Kunci Ujian Dilepas',
                        text: body.message || 'Aksi berhasil diproses.',
                        icon: 'success',
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 3500
                    });
                }).catch((err) => {
                    this.showToast({
                        title: resetSessionOnly ? 'Gagal Reset Sesi' : 'Gagal Unban',
                        text: (err && err.message) || 'Tidak dapat memproses permintaan.',
                        icon: 'error',
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 4000
                    });
                }).finally(() => {
                    this.actingUserId = null;
                });
            });
        },

        forceFinishStudent(student) {
            if (!student || !student.user_id) return;
            const promptPromise = typeof Swal !== 'undefined'
                ? Swal.fire({
                    title: 'Paksa Kumpul Ujian?',
                    html: `Ujian milik <strong>${this.escapeHtml(student.name)}</strong> (${this.escapeHtml(student.username)}) akan segera diselesaikan dan dinilai.<br><span class="text-muted small">Jawaban terakhir di Redis akan disinkronkan terlebih dahulu (gagal aman bila sinkronisasi Redis error). Bila terjadi kesalahan, hanya Admin yang dapat membatalkan lewat tombol <strong>Undo Kumpul</strong>.</span>`,
                    input: 'text',
                    inputLabel: 'Alasan wajib diisi (minimal 5 karakter)',
                    inputPlaceholder: 'Contoh: Siswa selesai namun perangkat tidak bisa klik Kumpulkan',
                    inputValidator: (val) => {
                        if (!val || String(val).trim().length < 5) {
                            return 'Alasan wajib diisi minimal 5 karakter untuk audit log.';
                        }
                        return null;
                    },
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Paksa Kumpul',
                    confirmButtonColor: '#dc2626',
                    cancelButtonText: 'Batal'
                })
                : Promise.resolve({ isConfirmed: false, value: '' });

            promptPromise.then((res) => {
                if (!res || !res.isConfirmed) return;
                const reason = String(res.value || '').trim();
                if (reason.length < 5) return;

                this.actingUserId = student.user_id;
                const { headerName, tokenValue } = this.readCsrf();

                fetch(forceFinishUrl, {
                    method: 'POST',
                    credentials: 'include',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': window.CbtProto.CONTENT_TYPE,
                        'Content-Type': window.CbtProto.CONTENT_TYPE,
                        [headerName]: tokenValue
                    },
                    body: window.CbtProto.encode('ProctorActionRequest', {
                        test_id: currentTestId,
                        user_id: student.user_id,
                        reason: reason
                    })
                }).then(async (r) => {
                    const hdrCsrf = r.headers && typeof r.headers.get === 'function' ? r.headers.get('X-CSRF-TOKEN') : '';
                    if (hdrCsrf) this.writeCsrf(hdrCsrf);
                    const body = await window.CbtProto.decodeResponse(r, 'ProctorActionResponse').catch(() => null);
                    if (body && body.csrf_hash) this.writeCsrf(body.csrf_hash);
                    if (!r.ok || !body || body.status !== 'success') {
                        throw new Error((body && body.message) || ('HTTP ' + r.status));
                    }
                    student.status = STATUS_COMPLETED;
                    student.completion_reason = 'force_finish';
                    student.pause_reason = 'none';
                    student.banned = false;
                    student.is_online = false;
                    student.ws_connected = false;
                    student.presence_state = 'offline';
                    this.showToast({
                        title: 'Ujian Dipaksa Kumpul',
                        text: body.message || 'Ujian peserta berhasil diselesaikan.',
                        icon: 'success',
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 3500
                    });
                }).catch((err) => {
                    this.showToast({
                        title: 'Gagal Paksa Kumpul',
                        text: (err && err.message) || 'Tidak dapat menyelesaikan ujian peserta.',
                        icon: 'error',
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 4000
                    });
                }).finally(() => {
                    this.actingUserId = null;
                });
            });
        },

        undoForceFinishStudent(student) {
            if (!student || !student.user_id) return;
            const promptPromise = typeof Swal !== 'undefined'
                ? Swal.fire({
                    title: 'Batalkan Paksa Kumpul (Undo)?',
                    html: `Status ujian milik <strong>${this.escapeHtml(student.name)}</strong> (${this.escapeHtml(student.username)}) akan dikembalikan ke <strong>Aktif</strong> sehingga siswa dapat melanjutkan pengerjaan selama batas waktu ujian belum berakhir.`,
                    input: 'text',
                    inputLabel: 'Alasan wajib diisi (minimal 5 karakter)',
                    inputPlaceholder: 'Contoh: Pengawas salah klik peserta saat paksa kumpul',
                    inputValidator: (val) => {
                        if (!val || String(val).trim().length < 5) {
                            return 'Alasan wajib diisi minimal 5 karakter untuk audit log.';
                        }
                        return null;
                    },
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Buka Kembali',
                    confirmButtonColor: '#15803d',
                    cancelButtonText: 'Batal'
                })
                : Promise.resolve({ isConfirmed: false, value: '' });

            promptPromise.then((res) => {
                if (!res || !res.isConfirmed) return;
                const reason = String(res.value || '').trim();
                if (reason.length < 5) return;

                this.actingUserId = student.user_id;
                const { headerName, tokenValue } = this.readCsrf();

                fetch(undoForceFinishUrl, {
                    method: 'POST',
                    credentials: 'include',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': window.CbtProto.CONTENT_TYPE,
                        'Content-Type': window.CbtProto.CONTENT_TYPE,
                        [headerName]: tokenValue
                    },
                    body: window.CbtProto.encode('ProctorActionRequest', {
                        test_id: currentTestId,
                        user_id: student.user_id,
                        reason: reason
                    })
                }).then(async (r) => {
                    const hdrCsrf = r.headers && typeof r.headers.get === 'function' ? r.headers.get('X-CSRF-TOKEN') : '';
                    if (hdrCsrf) this.writeCsrf(hdrCsrf);
                    const body = await window.CbtProto.decodeResponse(r, 'ProctorActionResponse').catch(() => null);
                    if (body && body.csrf_hash) this.writeCsrf(body.csrf_hash);
                    if (!r.ok || !body || body.status !== 'success') {
                        throw new Error((body && body.message) || ('HTTP ' + r.status));
                    }
                    student.status = STATUS_ACTIVE;
                    student.completion_reason = 'none';
                    student.pause_reason = 'none';
                    student.banned = false;
                    this.showToast({
                        title: 'Paksa Kumpul Dibatalkan',
                        text: body.message || 'Ujian peserta dibuka kembali.',
                        icon: 'success',
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 3500
                    });
                }).catch((err) => {
                    this.showToast({
                        title: 'Gagal Undo Kumpul',
                        text: (err && err.message) || 'Tidak dapat membuka kembali ujian peserta.',
                        icon: 'error',
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 4000
                    });
                }).finally(() => {
                    this.actingUserId = null;
                });
            });
        },

        openReportModal(student) {
            this.reportData.userId = student.user_id;
            this.reportData.studentName = student.name;
            this.reportData.studentUsername = student.username;
            this.reportData.action = 'ban';
            this.reportData.reason = '';
            this.reportModalInstance.show();
        },

        closeReportModal() {
            this.reportModalInstance.hide();
        },

        submitReport() {
            if (!this.reportData.reason.trim()) return;

            this.isSubmittingReport = true;
            const { headerName, tokenValue } = this.readCsrf();

            fetch(reportUrl, {
                method: 'POST',
                credentials: 'include',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': window.CbtProto.CONTENT_TYPE,
                    'Content-Type': window.CbtProto.CONTENT_TYPE,
                    [headerName]: tokenValue
                },
                body: window.CbtProto.encode('ProctorActionRequest', {
                    user_id: this.reportData.userId,
                    test_id: currentTestId,
                    student_username: this.reportData.studentUsername,
                    action: this.reportData.action,
                    reason: this.reportData.reason
                })
            }).then(async (r) => {
                const hdrCsrf = r.headers && typeof r.headers.get === 'function' ? r.headers.get('X-CSRF-TOKEN') : '';
                if (hdrCsrf) this.writeCsrf(hdrCsrf);
                const res = await window.CbtProto.decodeResponse(r, 'ProctorActionResponse').catch(() => null);
                if (res && res.csrf_hash) this.writeCsrf(res.csrf_hash);
                if (!r.ok || !res || res.status !== 'success') {
                    throw new Error((res && res.message) || ('Gagal mengirim laporan (HTTP ' + r.status + ')'));
                }
                this.closeReportModal();
                this.showToast({
                    title: 'Terkirim',
                    text: 'Laporan berhasil dikirim ke Admin.',
                    icon: 'success',
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 3000
                });
            }).catch((err) => {
                this.showToast({
                    title: 'Gagal Mengirim',
                    text: (err && err.message) || 'Terjadi kesalahan jaringan.',
                    icon: 'error',
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 3500
                });
            }).finally(() => {
                this.isSubmittingReport = false;
            });
        },

        toggleAudio() {
            this.audioEnabled = !this.audioEnabled;
            if (this.audioEnabled) {
                // Initialize context on user gesture to bypass browser autoplay blocks
                if (!this.audioCtx) {
                    this.audioCtx = new (window.AudioContext || window.webkitAudioContext)();
                }
                if (this.audioCtx.state === 'suspended') {
                    this.audioCtx.resume();
                }
                // Play short confirm sound
                this.playBeep(true);
            }
        },

        playBeep(isConfirm = false) {
            if (!this.audioEnabled || !this.audioCtx) return;

            try {
                const osc = this.audioCtx.createOscillator();
                const gainNode = this.audioCtx.createGain();

                osc.connect(gainNode);
                gainNode.connect(this.audioCtx.destination);

                if (isConfirm) {
                    // Short soft beep for toggle on
                    osc.type = 'sine';
                    osc.frequency.setValueAtTime(600, this.audioCtx.currentTime);
                    gainNode.gain.setValueAtTime(0, this.audioCtx.currentTime);
                    gainNode.gain.linearRampToValueAtTime(0.1, this.audioCtx.currentTime + 0.05);
                    gainNode.gain.linearRampToValueAtTime(0, this.audioCtx.currentTime + 0.1);
                    osc.start(this.audioCtx.currentTime);
                    osc.stop(this.audioCtx.currentTime + 0.1);
                } else {
                    // Loud alert double beep
                    osc.type = 'square';
                    osc.frequency.setValueAtTime(800, this.audioCtx.currentTime);
                    osc.frequency.setValueAtTime(1200, this.audioCtx.currentTime + 0.1);

                    gainNode.gain.setValueAtTime(0, this.audioCtx.currentTime);
                    gainNode.gain.linearRampToValueAtTime(0.2, this.audioCtx.currentTime + 0.05);
                    gainNode.gain.linearRampToValueAtTime(0, this.audioCtx.currentTime + 0.2);

                    gainNode.gain.linearRampToValueAtTime(0.2, this.audioCtx.currentTime + 0.3);
                    gainNode.gain.linearRampToValueAtTime(0, this.audioCtx.currentTime + 0.5);

                    osc.start(this.audioCtx.currentTime);
                    osc.stop(this.audioCtx.currentTime + 0.6);
                }
            } catch (e) {
                console.error("Audio playback failed", e);
            }
        }
    };
}
</script>
<?= $this->endSection() ?>
