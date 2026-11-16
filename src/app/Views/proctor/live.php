<?= $this->extend('layouts/proctor') ?>

<?= $this->section('title') ?>Live Proctor: <?= esc($test->name) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>
<div x-data="proctorLiveDashboard()" x-init="initDashboard()" class="pb-5">
    
    <div class="row mb-4 align-items-center">
        <div class="col-md-8">
            <h3 class="fw-bold mb-1"><i class="bi bi-broadcast text-danger me-2"></i>Live Monitoring: <?= esc($test->name) ?></h3>
            <p class="text-muted mb-0">Pantau aktivitas siswa secara real-time. Layar akan berkedip merah jika siswa melakukan pelanggaran.</p>
        </div>
        <div class="col-md-4 text-end">
            <button @click="toggleAudio()" class="btn btn-sm me-2" :class="audioEnabled ? 'btn-outline-primary' : 'btn-outline-secondary'" title="Nyalakan suara alarm">
                <i class="bi" :class="audioEnabled ? 'bi-volume-up-fill' : 'bi-volume-mute-fill'"></i>
                <span x-text="audioEnabled ? 'Sound On' : 'Sound Off'"></span>
            </button>
            <span class="badge" :class="isConnected ? 'bg-success' : 'bg-danger'">
                <i class="bi bi-wifi me-1"></i> <span x-text="isConnected ? 'Terhubung (Live)' : 'Terputus...'"></span>
            </span>
        </div>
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
                        <h6 class="text-white-50 mb-1 fw-medium">Siswa Online</h6>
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
                        <h6 class="text-white-50 mb-1 fw-medium">Terkunci (Banned)</h6>
                        <h2 class="mb-0 fw-bold" x-text="bannedCount">0</h2>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="card h-100 border-0" role="button" @click="deviceFilter = (deviceFilter === 'flagged' ? 'all' : 'flagged')" style="background: linear-gradient(135deg, #be185d, #831843); color: white;" title="Klik untuk filter peserta ber-flag">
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
                <button type="button" class="btn" :class="deviceFilter === 'all' ? 'btn-primary' : 'btn-outline-secondary'" @click="deviceFilter = 'all'">
                    Semua (<span x-text="students.length"></span>)
                </button>
                <button type="button" class="btn" :class="deviceFilter === 'flagged' ? 'btn-danger' : 'btn-outline-danger'" @click="deviceFilter = 'flagged'">
                    Perlu Perhatian (<span x-text="flaggedCount"></span>)
                </button>
                <button type="button" class="btn" :class="deviceFilter === 'iphone_bypass' ? 'btn-warning text-dark' : 'btn-outline-warning text-dark'" @click="deviceFilter = 'iphone_bypass'">
                    iPhone (Non-Kiosk) (<span x-text="iphoneBypassCount"></span>)
                </button>
                <button type="button" class="btn" :class="deviceFilter === 'no_fullscreen' ? 'btn-warning text-dark' : 'btn-outline-secondary'" @click="deviceFilter = 'no_fullscreen'">
                    Tanpa Fullscreen (<span x-text="noFullscreenCount"></span>)
                </button>
                <button type="button" class="btn" :class="deviceFilter === 'kiosk' ? 'btn-info text-white' : 'btn-outline-secondary'" @click="deviceFilter = 'kiosk'">
                    Kiosk (<span x-text="kioskCount"></span>)
                </button>
                <button type="button" class="btn" :class="deviceFilter === 'seb' ? 'btn-success text-white' : 'btn-outline-secondary'" @click="deviceFilter = 'seb'">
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
                            <th class="border-0 text-secondary fw-medium py-3">Status</th>
                            <th class="border-0 text-secondary fw-medium py-3">Perangkat &amp; Layar</th>
                            <th class="border-0 text-secondary fw-medium py-3">Peringatan (Strikes)</th>
                            <th class="text-end pe-4 border-0 text-secondary fw-medium py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="border-top-0">
                        <template x-for="student in filteredStudents" :key="student.user_id">
                            <tr :class="{ 'table-danger': student.flashing, 'table-warning': !student.flashing && (student.banned || isStudentFlagged(student)), 'table-success': student.status === ((window.APP_CONFIG||{}).status||{}).finished && !student.flashing }">
                                <td class="ps-4">
                                    <div class="fw-bold" x-text="student.name"></div>
                                    <div class="text-muted small" x-text="student.username"></div>
                                </td>
                                <td>
                                    <span class="badge" 
                                          :class="{
                                            'bg-success': student.is_online && !student.banned && student.status !== 3, 
                                            'bg-secondary': !student.is_online && !student.banned && student.status !== 3,
                                            'bg-danger': student.banned,
                                            'bg-info': student.status === ((window.APP_CONFIG||{}).status||{}).finished
                                          }">
                                        <i class="bi" :class="student.status === ((window.APP_CONFIG||{}).status||{}).finished ? 'bi-check-circle-fill' : (student.is_online ? 'bi-wifi' : 'bi-wifi-off')"></i> 
                                        <span x-text="student.banned ? 'Terkunci' : (student.status === ((window.APP_CONFIG||{}).status||{}).finished ? 'Selesai (Auto-Submit)' : (student.is_online ? 'Online' : 'Offline'))"></span>
                                    </span>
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
                                    <span class="badge rounded-pill bg-dark" x-text="student.strikes + ' / 2'"></span>
                                </td>
                                <td class="text-end pe-4 border-0 text-secondary fw-medium py-3">
                                    <?php if(session('role') === 'admin'): ?>
                                    <a :href="'<?= base_url('admin/suspend') ?>?search=' + encodeURIComponent(student.username)" class="btn btn-sm btn-outline-danger" title="Tindak Lanjut / Blokir via Suspend">
                                        <i class="bi bi-shield-lock"></i> Suspend Menu
                                    </a>
                                    <?php else: ?>
                                    <button class="btn btn-sm btn-warning text-dark" @click="openReportModal(student)" title="Laporkan Siswa ke Admin">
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
                    <button type="button" class="btn-close" @click="closeReportModal()"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-3">Siswa terpilih: <strong x-text="reportData.studentName"></strong> (<span x-text="reportData.studentUsername"></span>)</p>
                    <div class="mb-3">
                        <label class="form-label fw-medium text-secondary small">Saran Tindakan</label>
                        <select class="form-select border-0 bg-light" x-model="reportData.action">
                            <option value="ban">Kunci Ujian (Ban / Suspend)</option>
                            <option value="reset">Hapus Ujian (Reset Attempt)</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-medium text-secondary small">Alasan Kecurangan / Pelanggaran</label>
                        <textarea class="form-control border-0 bg-light" rows="3" x-model="reportData.reason" placeholder="Contoh: Siswa terlihat membuka buku, sering alt-tab, dll..." required></textarea>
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
    return {
        get wsUrl() {
            // URL ditentukan server (App\Libraries\WebSocketUrl).
            const base = '<?= esc($wsUrl ?? '') ?>' || APP_CFG.websocket_url || '';
            return base.replace(/\/+$/, '') + '/?proctor_token=<?= esc($proctorToken) ?>';
        },
        ws: null,
        isConnected: false,
        wsAuthenticated: false,
        wsStopped: false,
        consecutiveUnauthCloses: 0,
        reconnectTimer: null,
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
        
        get onlineCount() {
            return this.students.filter(s => s.is_online && !s.banned).length;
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

        initDashboard() {
            // Load initial data from PHP
            const initialData = <?= json_encode($attempts) ?>;
                this.students = initialData.map(a => ({
                attempt_id: parseInt(a.attempt_id),
                user_id: parseInt(a.user_id),
                name: a.firstname + ' ' + a.lastname,
                username: a.username,
                is_online: Boolean(a.is_online), // Hydrated from backend
                strikes: parseInt(a.cheat_strikes),
                banned: parseInt(a.status) === ((window.APP_CONFIG||{}).status||{}).banned, // banned status
                status: parseInt(a.status),
                device_class: String(a.device_class || ''),
                kiosk_bypass: Boolean(a.kiosk_bypass),
                fullscreen_status: String(a.fullscreen_status || ''),
                device_flag_updated_at: a.device_flag_updated_at || null,
                flashing: false
            }));

            // Initialize bootstrap modal
            this.reportModalInstance = new bootstrap.Modal(this.$refs.reportModal);

            if (typeof window !== 'undefined') {
                window.onStudentAccessRequestResolved = (req, decision) => {
                    if (!req) return;
                    if (decision === 'approve_unban') {
                        const targetStudent = this.students.find(s => Number(s.user_id) === Number(req.student_id));
                        if (targetStudent) {
                            targetStudent.banned = false;
                            targetStudent.strikes = 0;
                            if (Number(targetStudent.status) === 2) {
                                targetStudent.status = 1;
                            }
                        }
                    }
                };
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
                        this.isConnected = true;
                        this.consecutiveUnauthCloses = 0;
                        if (this.reconnectTimer) {
                            clearTimeout(this.reconnectTimer);
                            this.reconnectTimer = null;
                        }
                        return;
                    }
                    if (res.event === 'heartbeat') {
                        if (this.ws && this.ws.readyState === WebSocket.OPEN) {
                            this.ws.send(JSON.stringify({event: 'pong'}));
                        }
                        return;
                    }
                    this.handleWebSocketEvent(res);
                };

                this.ws.onclose = () => {
                    this.isConnected = false;
                    if (this.wsStopped) return;
                    if (!this.wsAuthenticated) {
                        this.consecutiveUnauthCloses = (this.consecutiveUnauthCloses || 0) + 1;
                        if (this.consecutiveUnauthCloses > 5) {
                            this.wsStopped = true;
                            window.location.href = '<?= base_url('login') ?>';
                            return;
                        }
                    }
                    this.reconnectTimer = setTimeout(() => this.connectWebSocket(), APP_CFG.proctor_reconnect_ms || 3000);
                };

                this.ws.onerror = (err) => {
                    console.error('WebSocket Error:', err);
                };
            } catch(e) {
                console.error(e);
            }
        },

        handleWebSocketEvent(res) {
            const event = res.event;
            const data = res.data || {};
            
            if (event === 'kick' || event === 'ban') {
                this.wsStopped = true;
                this.isConnected = false;
                if (this.reconnectTimer) {
                    clearTimeout(this.reconnectTimer);
                    this.reconnectTimer = null;
                }
                try { if (this.ws) this.ws.close(); } catch (err) {}
                window.location.href = '<?= base_url('login') ?>';
                return;
            }

            if (event === 'student_connected') {
                this.updateStudentStatus(Number(data.user_id), true);
            } else if (event === 'student_disconnected') {
                this.updateStudentStatus(Number(data.user_id), false);
            } else if (event === 'proctor_alert') {
                const innerData = (data && typeof data.data === 'object' && data.data !== null) ? data.data : data;
                const realEvent = (data.event && data.event !== 'proctor_alert') ? data.event : innerData.event;
                const targetUserId = Number(innerData.user_id ?? data.user_id ?? 0);

                if (realEvent === 'ban' || realEvent === 'modified_browser') {
                    this.triggerCheatAlert(targetUserId);
                } else if (realEvent === 'auto_submit') {
                    this.triggerAutoSubmitAlert(targetUserId, innerData.reason ?? data.reason);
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
            if (IS_GURU_ROLE && (reportData.report_kind === 'student_access_request' || reportData.report_kind === 'student_request_resolved')) {
                const evTestId = Number(reportData.exam_test_id || 0);
                if (evTestId !== CURRENT_TEST_ID) {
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
                if (reportData.status === 'approved' || reportData.status === 'superseded') {
                    const targetStudent = this.students.find(s => Number(s.user_id) === Number(reportData.student_id));
                    if (targetStudent) {
                        targetStudent.banned = false;
                        targetStudent.strikes = 0;
                        if (Number(targetStudent.status) === 2) {
                            targetStudent.status = 1;
                        }
                    }
                }
                return;
            }
            if (window.CbtAccessRequestNotifier && typeof window.CbtAccessRequestNotifier.handleProctorSupervisorReport === 'function') {
                window.CbtAccessRequestNotifier.handleProctorSupervisorReport(reportData);
                return;
            }
        },

        updateStudentStatus(userId, isOnline) {
            const targetId = Number(userId);
            const student = this.students.find(s => s.user_id === targetId);
            if (student) {
                student.is_online = isOnline;
            }
        },

        triggerCheatAlert(userId) {
            const targetId = Number(userId);
            const student = this.students.find(s => s.user_id === targetId);
            if (student) {
                student.strikes++;
                student.banned = true;
                student.is_online = false;
                
                // Flash red effect
                student.flashing = true;
                this.playBeep();
                
                setTimeout(() => {
                    student.flashing = false;
                }, 3000); // Stop flashing after 3s (remains banned color)
            }
        },

        triggerAutoSubmitAlert(userId, reason) {
            const targetId = Number(userId);
            const student = this.students.find(s => s.user_id === targetId);
            if (student) {
                student.strikes++;
                student.status = 3; // 3 = finished
                student.is_online = false;
                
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
            if(!this.reportData.reason.trim()) return;
            
            this.isSubmittingReport = true;
            
            const csrfHeader = document.querySelector('meta[name="csrf-header"]').getAttribute('content');
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            
            const params = new URLSearchParams();
            params.append('user_id', this.reportData.userId);
            params.append('test_id', <?= esc($test->id) ?>);
            params.append('student_username', this.reportData.studentUsername);
            params.append('action', this.reportData.action);
            params.append('reason', this.reportData.reason);
            params.append('<?= csrf_token() ?>', csrfToken);
            
            fetch(`<?= base_url('proctor/live/report-student') ?>`, {
                method: 'POST',
                credentials: 'include',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Content-Type': 'application/x-www-form-urlencoded',
                    [csrfHeader]: csrfToken
                },
                body: params.toString()
            }).then(r => r.json()).then(res => {
                this.isSubmittingReport = false;
                if(res.status === 'success') {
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
                } else {
                    this.showToast({
                        title: 'Gagal Mengirim',
                        text: res.message || 'Gagal mengirim laporan.',
                        icon: 'error',
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 3000
                    });
                }
            }).catch(() => {
                this.isSubmittingReport = false;
                this.showToast({
                    title: 'Gagal Mengirim',
                    text: 'Terjadi kesalahan jaringan.',
                    icon: 'error',
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 3000
                });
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

    }
}
</script>
<?= $this->endSection() ?>
