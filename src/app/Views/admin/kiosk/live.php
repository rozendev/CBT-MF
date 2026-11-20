<?= $this->extend('layouts/admin') ?>
<?= $this->section('page_title') ?>Monitoring EXAMBRO Real-Time<?= $this->endSection() ?>
<?= $this->section('styles') ?>
<style>
    .status-dot { width: 12px; height: 12px; border-radius: 50%; display: inline-block; }
    .status-online { background: #22c55e; box-shadow: 0 0 0 4px rgba(34,197,94,.15); }
    .status-stale  { background: #f59e0b; box-shadow: 0 0 0 4px rgba(245,158,11,.15); }
    .status-offline{ background: #9ca3af; }
    .status-redis_degraded { background: #dc3545; box-shadow: 0 0 0 4px rgba(220,53,69,.15); }
    .kiosk-outage-banner { border-left: 4px solid var(--danger, #dc3545); }
    .kiosk-actions { display: inline-flex; flex-wrap: wrap; gap: 0.375rem; justify-content: flex-end; align-items: center; }
    .kiosk-actions .btn { white-space: nowrap; }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div x-data="kioskLive()" class="pb-5">
    <div x-show="bannedCount > 0"<?= (($bannedCount ?? 0) > 0) ? '' : ' style="display:none"' ?> class="mb-3">
        <div class="alert alert-warning d-flex justify-content-between align-items-center mb-0">
            <span>
                <i class="bi bi-slash-circle me-2"></i>
                <strong x-text="bannedCount"><?= (int) ($bannedCount ?? 0) ?></strong> perangkat sedang terkunci dan tidak bisa menjalankan aplikasi ujian.
            </span>
            <a href="<?= base_url('/admin/kiosk/devices') ?>" class="btn btn-sm btn-outline-dark">Kelola</a>
        </div>
    </div>
    <div class="row mb-4 align-items-center">
        <div class="col-md-8">
            <h3 class="fw-bold mb-1"><i class="bi bi-phone me-2 text-primary"></i>Monitoring EXAMBRO Real-Time</h3>
            <p class="text-muted mb-0">Status sesi kiosk &amp; perangkat EXAMBRO siswa per ujian. Blokir/buka akun dikelola terpusat di <a href="<?= base_url('/admin/suspend') ?>">Menu Keamanan</a>.</p>
        </div>
        <div class="col-md-4 text-end">
            <select x-model="selectedTest" @change="timer.trigger()" class="form-select d-inline-block w-auto">
                <option value="">— Pilih Ujian —</option>
                <template x-for="t in tests" :key="t.id">
                    <option :value="t.id" x-text="t.name + ' (' + t.attempt_count + ' peserta)'"></option>
                </template>
            </select>
        </div>
    </div>

    <div x-show="outageMessage" class="alert kiosk-outage-banner mb-4" style="display:none">
        <i class="bi bi-exclamation-triangle-fill me-2"></i>
        <span x-text="outageMessage"></span>
    </div>

    <div x-show="redisDegraded && !outageMessage" class="alert alert-danger mb-4" style="display:none">
        <i class="bi bi-hdd-network me-2"></i>
        Redis sedang tidak terjangkau (<code>redis_degraded</code>). Status kehadiran heartbeat belum dapat diverifikasi, data DB tetap ditampilkan.
    </div>

    <div x-show="actionMessage" class="alert mb-4" :class="actionOk ? 'alert-success' : 'alert-danger'" style="display:none">
        <i class="bi me-2" :class="actionOk ? 'bi-check-circle-fill' : 'bi-exclamation-octagon-fill'"></i>
        <span x-text="actionMessage"></span>
        <button type="button" class="btn-close float-end" @click="actionMessage = ''"></button>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Status Kiosk</th><th>Siswa &amp; Sesi</th><th>Baterai</th><th>Jaringan</th>
                            <th>Keamanan</th><th>Versi App</th><th>Device ID</th><th>Terakhir Terlihat</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="s in students" :key="s.user_id">
                            <tr>
                                <td>
                                    <span class="status-dot" :class="'status-' + presenceState(s)"></span>
                                    <span class="ms-2 badge" :class="presenceBadgeClass(s)" x-text="presenceLabel(s)"></span>
                                </td>
                                <td>
                                    <span class="fw-semibold" x-text="((s.firstname || '') + ' ' + (s.lastname || '')).trim() || s.username"></span><br>
                                    <small class="text-muted" x-text="s.username"></small>
                                    <div class="mt-1 d-flex flex-wrap gap-1 align-items-center">
                                        <template x-if="s.account_banned || Number(s.user_is_active) === 0">
                                            <span class="badge bg-danger">
                                                <i class="bi bi-person-x me-1"></i>Akun Diblokir
                                            </span>
                                        </template>
                                        <template x-if="!s.account_banned && Number(s.user_is_active) !== 0 && Number(s.attempt_status) === 4">
                                            <span class="badge bg-danger">
                                                <i class="bi bi-shield-lock me-1"></i>Terkunci (Strike Maks)
                                            </span>
                                        </template>
                                        <template x-if="Number(s.attempt_status) === 2">
                                            <span class="badge bg-warning text-dark">
                                                <i class="bi bi-pause-circle me-1"></i>
                                                <span x-text="s.pause_reason === 'device_ban_eject' ? 'Dijeda (Perangkat)' : 'Dijeda (Eject)'"></span>
                                            </span>
                                        </template>
                                        <template x-if="s.device_ban_state === 'active'">
                                            <span class="badge bg-dark">
                                                <i class="bi bi-slash-circle me-1"></i>Perangkat Terkunci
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
                                <td>
                                    <template x-if="s.battery >= 0">
                                        <span><i class="bi" :class="s.charging ? 'bi-battery-charging text-success' : 'bi-battery-half'"></i>
                                            <span x-text="s.battery + '%'"></span></span>
                                    </template>
                                    <template x-if="s.battery < 0"><span class="text-muted">—</span></template>
                                </td>
                                <td>
                                    <i class="bi" :class="s.network==='wifi' ? 'bi-wifi text-primary' : (s.network==='mobile' ? 'bi-signal text-primary' : 'bi-x-circle text-muted')"></i>
                                    <span class="ms-1 text-capitalize" x-text="s.network === 'unknown' ? '—' : s.network"></span>
                                </td>
                                <td>
                                    <!--
                                        "Aman" menuntut DND ikut bersih: perangkat yang ter-pin
                                        dan ber-overlay tapi notifikasinya hidup BUKAN perangkat
                                        aman, dan menampilkannya hijau justru menyembunyikan
                                        satu-satunya hal yang masih perlu ditindak pengawas.
                                    -->
                                    <template x-if="s.pinned === true && s.overlay_guard === true && s.dnd !== 'waived'">
                                        <span class="badge bg-success"><i class="bi bi-shield-check me-1"></i>Aman</span>
                                    </template>
                                    <template x-if="s.dnd === 'waived'">
                                        <span class="badge bg-warning text-dark"><i class="bi bi-bell me-1"></i>Notifikasi hidup</span>
                                    </template>
                                    <template x-if="s.pinned === false">
                                        <span class="badge bg-danger"><i class="bi bi-pin-angle me-1"></i>Tidak ter-pin</span>
                                    </template>
                                    <template x-if="s.pinned !== false && s.overlay_guard === false">
                                        <span class="badge bg-warning text-dark"><i class="bi bi-layers me-1"></i>Overlay mati</span>
                                    </template>
                                    <template x-if="s.pinned === null && s.overlay_guard !== null">
                                        <span class="badge bg-warning text-dark"><i class="bi bi-question-circle me-1"></i>Pin tak diketahui</span>
                                    </template>
                                    <template x-if="s.pinned === null && s.overlay_guard === null">
                                        <span class="text-muted">—</span>
                                    </template>
                                </td>
                                <td><span class="text-muted" x-text="s.app_version || '—'"></span></td>
                                <td><span class="text-muted small" :title="s.device_id || ''" x-text="s.device_id ? s.device_id.substring(0, 8) + '…' : '—'"></span></td>
                                <td><span class="text-muted small" x-text="s.last_seen || '—'"></span></td>
                                <td class="text-end">
                                    <div class="kiosk-actions">
                                        <template x-if="Number(s.attempt_status) === 0 || Number(s.attempt_status) === 1">
                                            <button class="btn btn-sm btn-outline-warning text-dark" type="button"
                                                    :disabled="busyUser === s.user_id"
                                                    @click="runAction(s, 'eject')">
                                                <i class="bi bi-box-arrow-right me-1"></i><span x-text="busyUser === s.user_id ? 'Memproses…' : 'Keluarkan'"></span>
                                            </button>
                                        </template>
                                        <template x-if="Number(s.attempt_status) === 2">
                                            <button class="btn btn-sm btn-success" type="button"
                                                    :disabled="!canResumeKiosk(s)"
                                                    :title="resumeDisabledReason(s)"
                                                    @click="runAction(s, 'resume_kiosk')">
                                                <i class="bi bi-play-circle me-1"></i><span x-text="busyUser === s.user_id ? 'Memproses…' : 'Lanjutkan Sesi'"></span>
                                            </button>
                                        </template>
                                        <template x-if="s.device_ban_state === 'active'">
                                            <button class="btn btn-sm btn-outline-success" type="button"
                                                    :disabled="busyUser === s.user_id || !s.device_id"
                                                    :title="s.device_id ? 'Buka kunci perangkat ini agar dapat dipakai ujian kembali' : 'ID perangkat tidak tersedia'"
                                                    @click="runAction(s, 'unlock_device')">
                                                <i class="bi bi-unlock me-1"></i>Buka Kunci Perangkat
                                            </button>
                                        </template>
                                        <template x-if="s.device_ban_state !== 'active'">
                                            <button class="btn btn-sm btn-outline-danger" type="button"
                                                    :disabled="busyUser === s.user_id || !s.device_id"
                                                    :title="s.device_id ? 'Blokir perangkat ini dari aplikasi ujian' : 'Perangkat ini belum melaporkan ID — aplikasinya perlu diperbarui'"
                                                    @click="runAction(s, 'ban_device')">
                                                <i class="bi bi-slash-circle me-1"></i>Blokir Perangkat
                                            </button>
                                        </template>
                                        <template x-if="s.account_banned || Number(s.user_is_active) === 0 || Number(s.attempt_status) === 4">
                                            <a class="btn btn-sm btn-outline-secondary"
                                               :href="'<?= base_url('/admin/suspend') ?>?search=' + encodeURIComponent(s.username || '')">
                                                <i class="bi bi-shield-lock me-1"></i>Kelola Akun
                                            </a>
                                        </template>
                                    </div>
                                </td>
                            </tr>
                        </template>
                        <tr x-show="students.length === 0">
                            <td colspan="9" class="text-center text-muted py-5">
                                <i class="bi bi-inbox fs-3 d-block mb-2"></i>
                                <template x-if="!selectedTest">Pilih ujian untuk melihat status perangkat.</template>
                                <template x-if="selectedTest">Belum ada peserta aktif pada ujian ini.</template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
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
            this.timer = CbtPolling.create({ key: 'kiosk-live', task: 'live', interval: 10000, immediate: true,
                when: () => !!this.selectedTest, run: signal => this.loadData(signal) }).start();
            this.outagePoll = CbtPolling.create({ key: 'dependency-status', task: 'presence', interval: 60000,
                immediate: true, run: signal => this.checkOutage(signal) }).start();
        },
        destroy() { this.timer?.stop(); this.outagePoll?.stop(); },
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
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': this.csrfToken
                };
                return await CbtPolling.request('<?= base_url('/admin/kiosk/live-data') ?>?test_id=' + encodeURIComponent(selectedTest), { signal, headers })
                    .then(r => {
                        this.captureCsrf(r);
                        return r.ok ? r.json() : Promise.reject(r.status);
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
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': this.csrfToken
                },
                body: JSON.stringify({
                    test_id: this.selectedTest,
                    user_id: student.user_id,
                    action: action,
                    device_id: student.device_id || '',
                    reason: reason
                })
            })
                .then(r => {
                    this.captureCsrf(r);
                    return r.json();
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
            return CbtPolling.request('<?= base_url('/maintenance-check.php') ?>', { signal, cache: 'no-store' })
                .then(r => r.json())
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
