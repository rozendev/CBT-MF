<?= $this->extend('layouts/proctor') ?>

<?= $this->section('title') ?>Live Proctor: <?= esc($test->name) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$scheduleBadges = [
    'scheduled'    => ['label' => 'Terjadwal', 'class' => 'bg-info text-dark'],
    'running'      => ['label' => 'Sedang Berlangsung', 'class' => 'bg-success'],
    'ended_recent' => ['label' => 'Baru Berakhir', 'class' => 'bg-warning text-dark'],
    'ended'        => ['label' => 'Jadwal Berakhir', 'class' => 'bg-secondary'],
];
$schedMeta = $scheduleBadges[$scheduleState ?? 'running'] ?? $scheduleBadges['running'];
?>
<div x-data="proctorLiveDashboard()" x-init="initDashboard()" class="pb-5">
    
    <div class="row mb-4 align-items-center g-2">
        <div class="col-md-7">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <h3 class="fw-bold mb-0"><i class="bi bi-broadcast text-danger me-2"></i>Live Monitoring: <?= esc($test->name) ?></h3>
                <span class="badge <?= esc($schedMeta['class']) ?>" data-schedule-state="<?= esc($scheduleState ?? 'running') ?>">
                    <?= esc($schedMeta['label']) ?>
                </span>
            </div>
            <p class="text-muted mb-0">Pantau kehadiran multi-sinyal, flag perangkat, pelanggaran, dan status attempt secara eksplisit.</p>
        </div>
        <div class="col-md-5 text-md-end d-flex flex-wrap justify-content-md-end align-items-center gap-2">
            <button type="button" @click="syncSnapshot({ manual: true })" class="btn btn-sm btn-outline-secondary" :disabled="isSyncingSnapshot" title="Sinkronkan ulang snapshot peserta dari server">
                <i class="bi bi-arrow-clockwise" :class="isSyncingSnapshot ? 'spin' : ''"></i>
                <span x-text="isSyncingSnapshot ? 'Menyinkronkan...' : 'Refresh'"></span>
            </button>
            <button type="button" @click="toggleAudio()" class="btn btn-sm" :class="audioEnabled ? 'btn-outline-primary' : 'btn-outline-secondary'" :aria-pressed="audioEnabled ? 'true' : 'false'" title="Nyalakan suara alarm">
                <i class="bi" :class="audioEnabled ? 'bi-volume-up-fill' : 'bi-volume-mute-fill'"></i>
                <span x-text="audioEnabled ? 'Sound On' : 'Sound Off'"></span>
            </button>
            <span class="badge" :class="connectionBadgeClass" :title="connectionBadgeTitle">
                <i class="bi me-1" :class="connectionBadgeIcon"></i>
                <span x-text="connectionBadgeLabel"></span>
            </span>
        </div>
    </div>

    <!-- Banner Degradasi Transport Eksplisit -->
    <div x-show="connectionState === 'pubsub_degraded' || connectionState === 'polling_fallback'" x-cloak class="alert alert-warning border-0 shadow-sm d-flex align-items-center justify-content-between py-2 px-3 mb-4" role="status">
        <div>
            <i class="bi bi-exclamation-triangle-fill me-2"></i>
            <span x-text="connectionState === 'pubsub_degraded' ? 'Broker event Redis Pub/Sub sedang bermasalah. Dashboard otomatis menyinkronkan data via HTTP Polling agar event tidak hilang.' : 'Koneksi WebSocket tidak aktif — dashboard berjalan pada mode sinkronisasi HTTP Polling otomatis.'"></span>
        </div>
        <button type="button" class="btn btn-sm btn-outline-dark ms-3" @click="retryRealtimeUpgrade()">Coba Hubungkan WS</button>
    </div>

    <!-- Stats -->
    <div class="row mb-4 g-3">
        <div class="col-md-3 col-sm-6">
            <div class="card h-100 border-0" style="background: linear-gradient(135deg, var(--brand-color), #2b1299); color: white;">
                <div class="card-body d-flex align-items-center p-4">
                    <div class="me-3 bg-white bg-opacity-25 rounded-3 d-flex align-items-center justify-content-center" style="width: 56px; height: 56px;">
                        <i class="bi bi-people fs-4"></i>
                    </div>
                    <div>
                        <h6 class="text-white-50 mb-1 fw-medium">Peserta Aktif</h6>
                        <h2 class="mb-0 fw-bold" x-text="onlineCount">0</h2>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="card h-100 border-0" style="background: linear-gradient(135deg, #f59e0b, #d97706); color: white;">
                <div class="card-body d-flex align-items-center p-4">
                    <div class="me-3 bg-white bg-opacity-25 rounded-3 d-flex align-items-center justify-content-center" style="width: 56px; height: 56px;">
                        <i class="bi bi-exclamation-triangle fs-4"></i>
                    </div>
                    <div>
                        <h6 class="text-white-50 mb-1 fw-medium">Peringatan (Strikes)</h6>
                        <h2 class="mb-0 fw-bold" x-text="cheatAlertCount">0</h2>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="card h-100 border-0" style="background: linear-gradient(135deg, #ef4444, #b91c1c); color: white;">
                <div class="card-body d-flex align-items-center p-4">
                    <div class="me-3 bg-white bg-opacity-25 rounded-3 d-flex align-items-center justify-content-center" style="width: 56px; height: 56px;">
                        <i class="bi bi-shield-lock fs-4"></i>
                    </div>
                    <div>
                        <h6 class="text-white-50 mb-1 fw-medium">Ditangguhkan / Terkunci</h6>
                        <h2 class="mb-0 fw-bold" x-text="bannedCount">0</h2>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="card h-100 border-0" role="button" tabindex="0"
                 :aria-pressed="deviceFilter === 'flagged' ? 'true' : 'false'"
                 @click="deviceFilter = (deviceFilter === 'flagged' ? 'all' : 'flagged')"
                 @keydown.enter.prevent="deviceFilter = (deviceFilter === 'flagged' ? 'all' : 'flagged')"
                 @keydown.space.prevent="deviceFilter = (deviceFilter === 'flagged' ? 'all' : 'flagged')"
                 style="background: linear-gradient(135deg, #be185d, #831843); color: white;"
                 title="Klik untuk filter peserta ber-flag">
                <div class="card-body d-flex align-items-center p-4">
                    <div class="me-3 bg-white bg-opacity-25 rounded-3 d-flex align-items-center justify-content-center" style="width: 56px; height: 56px;">
                        <i class="bi bi-phone-vibrate fs-4"></i>
                    </div>
                    <div>
                        <h6 class="text-white-50 mb-1 fw-medium">Flag Perangkat/Layar</h6>
                        <h2 class="mb-0 fw-bold" x-text="flaggedCount">0</h2>
                        <div class="small text-white-50" style="font-size: 0.72rem;" x-text="'iPhone Non-Kiosk: ' + iphoneBypassCount + ' • Tanpa FS: ' + noFullscreenCount"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Student Grid -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-transparent py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="mb-0 fw-bold"><i class="bi bi-people-fill text-primary me-2"></i>Daftar Peserta Ujian</h5>
            <div class="btn-group btn-group-sm flex-wrap" role="group" aria-label="Filter perangkat">
                <button type="button" class="btn" :class="deviceFilter === 'all' ? 'btn-primary' : 'btn-outline-secondary'" :aria-pressed="deviceFilter === 'all' ? 'true' : 'false'" @click="deviceFilter = 'all'">
                    Semua (<span x-text="students.length"></span>)
                </button>
                <button type="button" class="btn" :class="deviceFilter === 'flagged' ? 'btn-danger' : 'btn-outline-danger'" :aria-pressed="deviceFilter === 'flagged' ? 'true' : 'false'" @click="deviceFilter = 'flagged'">
                    Perlu Perhatian (<span x-text="flaggedCount"></span>)
                </button>
                <button type="button" class="btn" :class="deviceFilter === 'iphone_bypass' ? 'btn-warning text-dark' : 'btn-outline-warning text-dark'" :aria-pressed="deviceFilter === 'iphone_bypass' ? 'true' : 'false'" @click="deviceFilter = 'iphone_bypass'">
                    iPhone (Non-Kiosk) (<span x-text="iphoneBypassCount"></span>)
                </button>
                <button type="button" class="btn" :class="deviceFilter === 'no_fullscreen' ? 'btn-warning text-dark' : 'btn-outline-secondary'" :aria-pressed="deviceFilter === 'no_fullscreen' ? 'true' : 'false'" @click="deviceFilter = 'no_fullscreen'">
                    Tanpa Fullscreen (<span x-text="noFullscreenCount"></span>)
                </button>
                <button type="button" class="btn" :class="deviceFilter === 'kiosk' ? 'btn-info text-white' : 'btn-outline-secondary'" :aria-pressed="deviceFilter === 'kiosk' ? 'true' : 'false'" @click="deviceFilter = 'kiosk'">
                    Kiosk (<span x-text="kioskCount"></span>)
                </button>
                <button type="button" class="btn" :class="deviceFilter === 'seb' ? 'btn-success text-white' : 'btn-outline-secondary'" :aria-pressed="deviceFilter === 'seb' ? 'true' : 'false'" @click="deviceFilter = 'seb'">
                    SEB (<span x-text="sebCount"></span>)
                </button>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 border-top-0">
                    <thead style="background: rgba(0,0,0,0.02);">
                        <tr>
                            <th class="ps-4 border-0 text-secondary fw-medium py-3">Siswa</th>
                            <th class="border-0 text-secondary fw-medium py-3">Status &amp; Kehadiran</th>
                            <th class="border-0 text-secondary fw-medium py-3">Perangkat &amp; Layar</th>
                            <th class="border-0 text-secondary fw-medium py-3">Peringatan (Strikes)</th>
                            <th class="text-end pe-4 border-0 text-secondary fw-medium py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="border-top-0">
                        <template x-for="student in filteredStudents" :key="student.user_id">
                            <tr :class="{ 'table-danger': student.flashing, 'table-warning': !student.flashing && (student.banned || isStudentFlagged(student)), 'table-success': student.status === STATUS_COMPLETED && !student.flashing }">
                                <td class="ps-4">
                                    <div class="fw-bold" x-text="student.name"></div>
                                    <div class="text-muted small" x-text="student.username"></div>
                                </td>
                                <td>
                                    <div class="d-flex flex-wrap gap-1 align-items-center">
                                        <span class="badge" :class="statusBadgeClass(student)">
                                            <i class="bi me-1" :class="statusBadgeIcon(student)"></i>
                                            <span x-text="statusBadgeLabel(student)"></span>
                                        </span>
                                        <template x-if="student.status !== STATUS_COMPLETED && !student.banned && student.presence_state">
                                            <span class="badge rounded-pill" :class="presenceBadgeClass(student)" x-text="presenceBadgeLabel(student)"></span>
                                        </template>
                                    </div>
                                </td>
                                <td>
                                    <div class="d-flex flex-wrap gap-1 align-items-center">
                                        <template x-if="deviceBadgeLabel(student)">
                                            <span class="badge"
                                                  :class="{
                                                    'bg-danger text-white': student.device_class === 'iphone' && student.kiosk_bypass,
                                                    'bg-info text-dark': student.device_class === 'iphone' && !student.kiosk_bypass,
                                                    'bg-primary': student.device_class === 'kiosk',
                                                    'bg-success text-white': student.device_class === 'seb',
                                                    'bg-secondary': !['iphone', 'kiosk', 'seb'].includes(student.device_class)
                                                  }">
                                                <i class="bi me-1" :class="student.device_class === 'iphone' ? 'bi-phone' : ((student.device_class === 'kiosk' || student.device_class === 'seb') ? 'bi-shield-check' : 'bi-laptop')"></i>
                                                <span x-text="deviceBadgeLabel(student)"></span>
                                            </span>
                                        </template>
                                        <template x-if="fullscreenBadgeLabel(student)">
                                            <span class="badge"
                                                  :class="{
                                                    'bg-success-subtle text-success border border-success-subtle': student.fullscreen_status === 'active',
                                                    'bg-warning text-dark': ['denied', 'unsupported', 'exited'].includes(student.fullscreen_status)
                                                  }">
                                                <i class="bi me-1" :class="student.fullscreen_status === 'active' ? 'bi-fullscreen' : 'bi-fullscreen-exit'"></i>
                                                <span x-text="fullscreenBadgeLabel(student)"></span>
                                            </span>
                                        </template>
                                        <span class="text-muted small" x-show="!deviceBadgeLabel(student) && !fullscreenBadgeLabel(student)">-</span>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge rounded-pill bg-dark" x-text="student.strikes + ' / ' + maxStrikes"></span>
                                </td>
                                <td class="text-end pe-4 border-0 text-secondary fw-medium py-3">
                                    <?php if (!empty($canEject)): ?>
                                    <button type="button"
                                            class="btn btn-sm btn-outline-warning text-dark me-1"
                                            @click="ejectStudent(student)"
                                            :disabled="student.status === STATUS_COMPLETED || student.status === STATUS_LOCKED || ejectingUserId === student.user_id"
                                            title="Keluarkan peserta dari sesi ujian saat ini">
                                        <i class="bi bi-door-open-fill"></i> Eject
                                    </button>
                                    <?php endif; ?>
                                    <?php if (!empty($canOpenSuspend)): ?>
                                    <a :href="'<?= base_url('admin/suspend') ?>?search=' + encodeURIComponent(student.username)" class="btn btn-sm btn-outline-danger" title="Tindak Lanjut / Blokir via Suspend">
                                        <i class="bi bi-shield-lock"></i> Suspend Menu
                                    </a>
                                    <?php endif; ?>
                                    <?php if (!empty($canReport)): ?>
                                    <button type="button" class="btn btn-sm btn-warning text-dark" @click="openReportModal(student)" title="Laporkan Siswa ke Admin">
                                        <i class="bi bi-flag-fill"></i> Lapor Admin
                                    </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        </template>
                        <tr x-show="filteredStudents.length === 0">
                            <td colspan="5" class="text-center py-4 text-muted" x-text="students.length === 0 ? 'Belum ada peserta yang memulai ujian ini.' : 'Tidak ada peserta pada filter yang dipilih.'"></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Lapor Admin -->
    <div class="modal fade" id="reportModal" tabindex="-1" aria-labelledby="reportModalLabel" aria-hidden="true" x-ref="reportModal">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow" style="border-radius: 16px;">
                <div class="modal-header border-0">
                    <h5 class="modal-title fw-bold" id="reportModalLabel"><i class="bi bi-flag text-warning me-2"></i>Lapor Siswa ke Admin</h5>
                    <button type="button" class="btn-close" aria-label="Tutup modal laporan" @click="closeReportModal()"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-3">Siswa terpilih: <strong x-text="reportData.studentName"></strong> (<span x-text="reportData.studentUsername"></span>)</p>
                    <div class="mb-3">
                        <label class="form-label fw-medium text-secondary small" for="reportActionSelect">Saran Tindakan</label>
                        <select id="reportActionSelect" class="form-select border-0 bg-light" x-model="reportData.action">
                            <option value="ban">Kunci Ujian (Ban / Suspend)</option>
                            <option value="reset">Hapus Ujian (Reset Attempt)</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-medium text-secondary small" for="reportReasonInput">Alasan Kecurangan / Pelanggaran</label>
                        <textarea id="reportReasonInput" class="form-control border-0 bg-light" rows="3" x-model="reportData.reason" placeholder="Contoh: Siswa terlihat membuka buku, sering alt-tab, dll..." required></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light rounded-pill px-4" @click="closeReportModal()">Batal</button>
                    <button type="button" class="btn btn-primary rounded-pill px-4" @click="submitReport()" :disabled="!reportData.reason.trim() || isSubmittingReport">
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
    const canReceiveProctorReports = !isGuruRole && !isProctorRole;
    const initialMaxStrikes = Number('<?= (int) ($maxStrikes ?? 2) ?>') || 2;
    const initialRedisAvailable = '<?= ($redisAvailable ?? true) ? 'ready' : 'down' ?>' !== 'down';
    const loginUrl = '<?= base_url('login') ?>' || '/login';
    const snapshotUrl = '<?= base_url('proctor/live/' . (int) $test->id . '/snapshot') ?>';
    const ejectUrl = '<?= base_url('proctor/live/eject-student') ?>';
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
        initializedAtMs: 0,
        lastSnapshotAtMs: 0,
        maxStrikes: initialMaxStrikes,
        students: [],
        deviceFilter: 'all',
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
        get bannedCount() {
            return this.students.filter(s => s.banned).length;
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
            if (this.deviceFilter === 'flagged') {
                return this.students.filter(s => this.isStudentFlagged(s));
            }
            if (this.deviceFilter === 'iphone_bypass') {
                return this.students.filter(s => s.device_class === 'iphone' && Boolean(s.kiosk_bypass));
            }
            if (this.deviceFilter === 'no_fullscreen') {
                return this.students.filter(s => ['denied', 'unsupported', 'exited'].includes(s.fullscreen_status));
            }
            if (this.deviceFilter === 'kiosk') {
                return this.students.filter(s => s.device_class === 'kiosk');
            }
            if (this.deviceFilter === 'seb') {
                return this.students.filter(s => s.device_class === 'seb');
            }
            return this.students;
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
            this.connectionState = nextState;
            this.isConnected = nextState === 'live_ws' || nextState === 'pubsub_degraded';
            if (nextState === 'polling_fallback' || nextState === 'pubsub_degraded') {
                this.startFallbackPolling();
            } else if (nextState === 'live_ws') {
                this.stopFallbackPolling();
            } else if (nextState === 'auth_required') {
                this.stopFallbackPolling();
            }
        },

        startFallbackPolling() {
            if (this.wsStopped && this.connectionState === 'auth_required') return;
            if (typeof window !== 'undefined' && window.CbtPolling && typeof window.CbtPolling.create === 'function') {
                if (!this.fallbackPollJob) {
                    this.fallbackPollJob = window.CbtPolling.create({
                        key: 'proctor-live-' + currentTestId,
                        task: 'live',
                        interval: 8000,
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
                }, 8000);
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
                    'Accept': 'application/json'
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
                const data = await r.json().catch(() => null);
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
                this.wsAuthenticated = false;

                this.ws.onopen = () => {
                    if (this.reconnectTimer) {
                        clearTimeout(this.reconnectTimer);
                        this.reconnectTimer = null;
                    }
                };

                this.ws.onmessage = (e) => {
                    const res = JSON.parse(e.data);
                    if (res.event === 'connected') {
                        this.wsAuthenticated = true;
                        this.consecutiveUnauthCloses = 0;
                        const pubSubOk = (res.data && res.data.pubsub_healthy !== undefined)
                            ? Boolean(res.data.pubsub_healthy)
                            : true;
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
                    if (res.event === 'heartbeat') {
                        if (res.data && res.data.pubsub_healthy !== undefined) {
                            this.pubSubHealthy = Boolean(res.data.pubsub_healthy);
                            this.setConnectionState(this.pubSubHealthy ? 'live_ws' : 'pubsub_degraded');
                        }
                        if (this.ws && this.ws.readyState === WebSocket.OPEN) {
                            this.ws.send(JSON.stringify({event: 'pong'}));
                        }
                        return;
                    }
                    if (res.event === 'pubsub_status') {
                        const healthy = Boolean((res.data && res.data.pubsub_healthy !== undefined) ? res.data.pubsub_healthy : res.pubsub_healthy);
                        this.pubSubHealthy = healthy;
                        this.setConnectionState(healthy ? 'live_ws' : 'pubsub_degraded');
                        return;
                    }
                    this.handleWebSocketEvent(res);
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
                } else if (uid > 0) {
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
                if (targetId > 0) this.syncSnapshot();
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
            if (this.isSuspendedStatus(student.status)) {
                student.status = Number(payload.status ?? STATUS_ACTIVE);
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
                const params = new URLSearchParams();
                params.append('test_id', String(currentTestId));
                params.append('user_id', String(student.user_id));
                params.append('reason', String(res.value || '').trim());
                params.append(csrfFieldName, tokenValue);

                fetch(ejectUrl, {
                    method: 'POST',
                    credentials: 'include',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'Content-Type': 'application/x-www-form-urlencoded',
                        [headerName]: tokenValue
                    },
                    body: params.toString()
                }).then(async (r) => {
                    const hdrCsrf = r.headers && typeof r.headers.get === 'function' ? r.headers.get('X-CSRF-TOKEN') : '';
                    if (hdrCsrf) this.writeCsrf(hdrCsrf);
                    const body = await r.json().catch(() => null);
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

            const params = new URLSearchParams();
            params.append('user_id', String(this.reportData.userId));
            params.append('test_id', String(currentTestId));
            params.append('student_username', this.reportData.studentUsername);
            params.append('action', this.reportData.action);
            params.append('reason', this.reportData.reason);
            params.append(csrfFieldName, tokenValue);

            fetch(reportUrl, {
                method: 'POST',
                credentials: 'include',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded',
                    [headerName]: tokenValue
                },
                body: params.toString()
            }).then(async (r) => {
                const hdrCsrf = r.headers && typeof r.headers.get === 'function' ? r.headers.get('X-CSRF-TOKEN') : '';
                if (hdrCsrf) this.writeCsrf(hdrCsrf);
                const res = await r.json().catch(() => null);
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
