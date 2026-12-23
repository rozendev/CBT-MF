<?= $this->extend($layout ?? 'layouts/admin') ?>
<?= $this->section('page_title') ?>Perangkat Terkunci<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
    /* ════════════════════════════════════════════════════════════
       KIOSK DEVICES — scoped tokens
       Spacing: 4 · 8 · 12 · 16 · 24 · 32
       ════════════════════════════════════════════════════════════ */
    .kiosk-devices {
        --s-1: 4px; --s-2: 8px; --s-3: 12px; --s-4: 16px; --s-5: 24px;
        --kd-r: var(--radius-lg, 20px);
        --kd-ctl-r: 8px;
        --kd-shadow:
            0 0 0 1px var(--border-color),
            0 1px 2px rgba(16, 24, 40, 0.05),
            0 12px 32px -20px rgba(16, 24, 40, 0.18);
    }
    [data-theme="dark"] .kiosk-devices {
        --kd-shadow:
            0 0 0 1px var(--border-color),
            inset 0 1px 0 rgba(255, 255, 255, 0.04);
    }

    .kiosk-devices .kd-surface {
        background: var(--bg-surface);
        border-radius: var(--kd-r);
        box-shadow: var(--kd-shadow);
        overflow: clip;
    }
    [data-theme="dark"] .kiosk-devices .kd-surface { background: var(--bg-raised); }

    .kiosk-devices .kd-alert {
        border-radius: var(--kd-r);
        padding: var(--s-3) var(--s-4);
        margin-bottom: var(--s-4);
        display: flex;
        align-items: center;
        gap: var(--s-3);
        font-size: 0.875rem;
        font-weight: 500;
        border: 1px solid var(--border-color);
    }
    .kiosk-devices .kd-alert.is-ok {
        background: var(--ok-soft);
        color: var(--ok);
        border-color: color-mix(in srgb, var(--ok) 30%, transparent);
    }
    .kiosk-devices .kd-alert.is-err {
        background: var(--danger-soft);
        color: var(--danger);
        border-color: color-mix(in srgb, var(--danger) 30%, transparent);
    }

    .kiosk-devices .kd-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: var(--s-3);
        min-height: 56px;
        padding: var(--s-3) var(--s-5);
        border-bottom: 1px solid var(--border-color);
    }
    .kiosk-devices .kd-title {
        display: flex;
        align-items: baseline;
        gap: var(--s-2);
        margin: 0;
        font-size: 1rem;
        font-weight: 700;
        line-height: 1.25;
        color: var(--text-primary);
    }
    .kiosk-devices .kd-count {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.8125rem;
        font-weight: 500;
        color: var(--text-tertiary);
    }

    .kiosk-devices .kd-table { margin: 0; }
    .kiosk-devices .kd-table thead th {
        padding: 10px var(--s-4);
        font-size: 0.6875rem;
        letter-spacing: 0.06em;
        background: var(--bg-raised) !important;
    }
    [data-theme="dark"] .kiosk-devices .kd-table thead th { background: var(--bg-soft) !important; }
    .kiosk-devices .kd-table td {
        padding: 10px var(--s-4);
        vertical-align: middle;
    }
    .kiosk-devices .kd-table th:first-child,
    .kiosk-devices .kd-table td:first-child { padding-left: var(--s-5); }
    .kiosk-devices .kd-table th:last-child,
    .kiosk-devices .kd-table td:last-child { padding-right: var(--s-5); }

    .kiosk-devices .kd-mono {
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
    }
    .kiosk-devices .kd-device-id {
        display: inline-flex;
        align-items: center;
        padding: 2px var(--s-2);
        border-radius: 4px;
        border: 1px solid var(--border-color);
        background: var(--bg-soft);
        color: var(--text-primary);
        font-family: var(--mono);
        font-variant-numeric: tabular-nums;
        font-size: 0.78125rem;
    }

    .kiosk-devices .kd-unlock-btn {
        height: 32px;
        padding-inline: 10px 12px;
        border-radius: var(--kd-ctl-r);
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 0.8125rem;
        font-weight: 600;
        line-height: 1;
        border: 1px solid var(--border-color);
        background: transparent;
        color: var(--text-secondary);
        transition: color 0.15s var(--ease), background-color 0.15s var(--ease), border-color 0.15s var(--ease);
    }
    .kiosk-devices .kd-unlock-btn:hover:not(:disabled) {
        color: var(--ok);
        background: var(--ok-soft);
        border-color: color-mix(in srgb, var(--ok) 35%, transparent);
    }
    .kiosk-devices .kd-unlock-btn:focus-visible {
        outline: 2px solid var(--brand-ring);
        outline-offset: 1px;
    }
    .kiosk-devices .kd-unlock-btn:disabled {
        opacity: 0.5;
        cursor: progress;
    }

    @media (max-width: 767.98px) {
        .kiosk-devices .kd-head { padding-inline: var(--s-4); }
        .kiosk-devices .kd-table th:first-child,
        .kiosk-devices .kd-table td:first-child { padding-left: var(--s-4); }
        .kiosk-devices .kd-table th:last-child,
        .kiosk-devices .kd-table td:last-child { padding-right: var(--s-4); }
    }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php $deviceTotal = is_array($devices ?? null) ? count($devices) : 0; ?>
<div class="kiosk-devices" x-data="kioskDevices()">
    <div class="page-head rise">
        <div>
            <div class="eyebrow">EXAMBRO · Manajemen Perangkat</div>
            <h1>Perangkat Terkunci</h1>
            <p class="sub">
                Perangkat di daftar ini tidak dapat menjalankan aplikasi ujian sama sekali.
                Akun siswanya tidak ikut terkunci — mereka tetap bisa mengerjakan di perangkat lain.
            </p>
        </div>
        <div class="actions">
            <?php if (!empty($scopeGroupNames)): ?>
                <span class="chip" title="Daftar perangkat dibatasi ke ruang/grup Anda">
                    <i class="bi bi-door-open text-primary" aria-hidden="true"></i>
                    <span>Ruang: <?= esc(implode(', ', $scopeGroupNames)) ?></span>
                </span>
            <?php endif; ?>
            <span class="chip">
                <i class="bi bi-shield-slash" aria-hidden="true"></i>
                <span class="kd-mono" x-text="devices.length"><?= $deviceTotal ?></span> terkunci
            </span>
            <a href="<?= esc($backUrl ?? base_url('/admin/kiosk/live')) ?>" class="btn btn-sm btn-ghost">
                <i class="bi bi-arrow-left me-1" aria-hidden="true"></i><?= esc($backLabel ?? 'Monitoring') ?>
            </a>
        </div>
    </div>

    <div class="kd-alert" :class="actionOk ? 'is-ok' : 'is-err'"
         x-show="actionMessage" style="display:none" role="status">
        <i class="bi" :class="actionOk ? 'bi-check-circle-fill' : 'bi-exclamation-octagon-fill'" aria-hidden="true"></i>
        <span x-text="actionMessage"></span>
    </div>

    <div class="kd-surface rise">
        <div class="kd-head">
            <h2 class="kd-title">
                <span>Daftar Blokir Perangkat</span>
                <span class="kd-count" x-text="devices.length"><?= $deviceTotal ?></span>
            </h2>
        </div>

        <div class="empty" x-show="devices.length === 0" <?= $devices !== [] ? 'style="display:none"' : '' ?>>
            <div class="empty-icon"><i class="bi bi-shield-check" aria-hidden="true"></i></div>
            <h5 class="fw-bold mb-1">Tidak ada perangkat yang terkunci</h5>
            <p class="text-muted mb-0">Perangkat yang diblokir dari layar monitoring EXAMBRO akan tercatat di sini.</p>
        </div>

        <div class="table-responsive" x-show="devices.length > 0" <?= $devices === [] ? 'style="display:none"' : '' ?>>
            <table class="table kd-table align-middle mb-0">
                <thead>
                    <tr>
                        <th>ID Perangkat</th>
                        <th>Alasan</th>
                        <th>Dikunci oleh</th>
                        <th>Waktu</th>
                        <th>Pemakai terakhir</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="device in devices" :key="device.device_id">
                        <tr>
                            <td>
                                <code class="kd-device-id" :title="device.device_id" x-text="(device.device_id || '').slice(0, 12) + '…'"></code>
                            </td>
                            <td x-text="device.reason"></td>
                            <td class="small" x-text="device.banned_by_name"></td>
                            <td class="small text-muted kd-mono" x-text="device.banned_at"></td>
                            <td class="small" x-text="device.last_user_name"></td>
                            <td class="text-end">
                                <button type="button"
                                        class="kd-unlock-btn"
                                        :disabled="busyDevice === device.device_id"
                                        @click="unlock(device.device_id)">
                                    <i class="bi bi-unlock" aria-hidden="true"></i>
                                    <span>Buka Kunci</span>
                                </button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<?php if (($layout ?? 'layouts/admin') !== 'layouts/proctor'): ?>
<script defer src="<?= base_url('vendor/alpinejs/alpine.min.js') ?>"></script>
<?php endif; ?>
<script>
function kioskDevices() {
    return {
        devices: <?= json_encode(array_map(static fn ($d): array => [
            'device_id'      => (string) ($d->device_id ?? ''),
            'reason'         => (string) ($d->reason ?? ''),
            'banned_by_name' => (string) ($d->banned_by_name ?? ''),
            'banned_at'      => (string) ($d->banned_at ?? ''),
            'last_user_name' => (string) ($d->last_user_name ?? ''),
        ], $devices), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>,
        busyDevice: null,
        actionMessage: '',
        actionOk: true,
        /* SweetAlert2, bukan window.confirm — dialog bawaan browser tidak
           dapat diandalkan di mobile, dan pengawas sering memegang tablet. */
        async unlock(deviceId) {
            const res = await Swal.fire({
                icon: 'question',
                title: 'Buka Kunci Perangkat?',
                text: 'Perangkat ini akan langsung bisa menjalankan aplikasi ujian lagi.',
                showCancelButton: true,
                confirmButtonText: 'Buka Kunci',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#198754'
            });
            if (!res.isConfirmed) return;

            this.busyDevice = deviceId;
            fetch('<?= esc($unlockUrl ?? base_url('/admin/kiosk/devices/unlock'), 'js') ?>', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': '<?= csrf_hash() ?>'
                },
                body: JSON.stringify({ device_id: deviceId })
            })
                .then(r => r.json())
                .then(d => {
                    this.actionOk = d.status === 'success';
                    this.actionMessage = d.message || (this.actionOk ? 'Berhasil.' : 'Gagal.');
                    if (this.actionOk) {
                        this.devices = this.devices.filter(item => item.device_id !== deviceId);
                    }
                })
                .catch(e => {
                    console.error('unlock failed:', e);
                    this.actionOk = false;
                    this.actionMessage = 'Gagal terkirim. Periksa koneksi lalu coba lagi.';
                })
                .finally(() => { this.busyDevice = null; });
        }
    }
}
</script>
<?= $this->endSection() ?>
