<?php
/**
 * Notifier & Handler Permintaan Unban / Reset Sesi Siswa.
 * Aktif sesuai RolePolicy::canReceiveAccessRequests (admin & guru). Role 'proctor'
 * dikecualikan agar pengawas tidak menerima popup permintaan akses / menu suspend admin.
 */
$notifierRoles = $notifierRoles ?? ['admin', 'guru'];
$currentRole   = (string) session('role');
if (!in_array($currentRole, $notifierRoles, true) || !\App\Libraries\RolePolicy::canReceiveAccessRequests($currentRole)) {
    return;
}
?>
<script>
(function () {
    if (window.CbtAccessRequestNotifier) return;

    const RESOLVE_URL = '<?= base_url('admin/notifications/resolve-request') ?>';
    const POLL_URL    = '<?= base_url('admin/notifications/proctor-reports') ?>';
    const SUSPEND_URL = '<?= base_url('admin/suspend') ?>';
    const CURRENT_USER_ID = Number('<?= (int) session('user_id') ?>') || 0;
    const CAN_RECEIVE_PROCTOR_REPORTS = '<?= \App\Libraries\RolePolicy::canReceiveProctorReports((string) session('role')) ? '1' : '0' ?>' !== '0';
    const STORAGE_SCOPE = CURRENT_USER_ID > 0 ? String(CURRENT_USER_ID) : 'anon';
    const KEY_LAST_CHECK    = 'lastCheckTime_' + STORAGE_SCOPE;
    const KEY_LAST_REPORT   = 'lastReportId_' + STORAGE_SCOPE;
    const KEY_SEEN_REPORTS  = 'seenReportIds_' + STORAGE_SCOPE;
    const KEY_RESOLVED_REQS = 'resolvedAccessRequests_' + STORAGE_SCOPE;

    let csrfTokenName  = '<?= csrf_token() ?>';
    let csrfTokenValue = '<?= csrf_hash() ?>';

    let lastCheckTime = sessionStorage.getItem(KEY_LAST_CHECK) || '';
    let lastReportId  = Number(sessionStorage.getItem(KEY_LAST_REPORT) || '0') || 0;
    let seenReportIds;
    let resolvedRequestMap = {};

    try {
        seenReportIds = new Set(JSON.parse(sessionStorage.getItem(KEY_SEEN_REPORTS) || '[]'));
    } catch (e) {
        seenReportIds = new Set();
    }

    try {
        resolvedRequestMap = JSON.parse(sessionStorage.getItem(KEY_RESOLVED_REQS) || '{}') || {};
    } catch (e) {
        resolvedRequestMap = {};
    }

    // Simpan hanya di memori halaman aktif agar request 'pending' tidak tenggelam
    // permanen ketika halaman berpindah, Swal terlambat dimuat, atau user klik Tunda.
    const pendingRequestsMap     = new Map();
    const dismissedInPageIds     = new Set();
    const deferredToasts         = [];
    const deferredSupervisorReps = [];
    let requestQueue             = [];
    let activePopupRequestId     = null;
    let swalWaitTimer            = null;

    function persistSeen() {
        try {
            sessionStorage.setItem(KEY_SEEN_REPORTS, JSON.stringify(Array.from(seenReportIds).slice(-200)));
            const resolvedEntries = Object.entries(resolvedRequestMap).slice(-200);
            resolvedRequestMap = Object.fromEntries(resolvedEntries);
            sessionStorage.setItem(KEY_RESOLVED_REQS, JSON.stringify(resolvedRequestMap));
        } catch (e) {}
    }

    function readLatestCsrf() {
        const metaToken = document.querySelector('meta[name="csrf-token"]');
        if (metaToken && metaToken.getAttribute('content')) {
            csrfTokenValue = metaToken.getAttribute('content');
        }
        const hiddenInput = document.querySelector('input[name="' + csrfTokenName + '"]');
        if (hiddenInput && hiddenInput.value) {
            csrfTokenValue = hiddenInput.value;
        }
        return csrfTokenValue;
    }

    function writeLatestCsrf(newHash) {
        if (!newHash) return;
        csrfTokenValue = newHash;
        const metaToken = document.querySelector('meta[name="csrf-token"]');
        if (metaToken) metaToken.setAttribute('content', newHash);
        document.querySelectorAll('input[name="' + csrfTokenName + '"]').forEach(el => {
            el.value = newHash;
        });
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function playAlertSound() {
        try {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            [0, 0.16].forEach(delay => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.frequency.value = 880;
                gain.gain.value = 0.28;
                osc.start(ctx.currentTime + delay);
                osc.stop(ctx.currentTime + delay + 0.11);
            });
        } catch (e) {}
    }

    function ensurePendingBadge() {
        let badge = document.getElementById('cbtPendingAccessBadge');
        if (badge) return badge;
        if (!document.body) return null;

        badge = document.createElement('button');
        badge.type = 'button';
        badge.id = 'cbtPendingAccessBadge';
        badge.style.cssText = [
            'display:none',
            'position:fixed',
            'bottom:20px',
            'right:20px',
            'z-index:1055',
            'padding:10px 16px',
            'border-radius:999px',
            'border:1px solid #FCA5A5',
            'background:#B91C1C',
            'color:#FFFFFF',
            'font-weight:700',
            'font-size:13px',
            'box-shadow:0 10px 25px rgba(185,28,28,0.35)',
            'cursor:pointer',
            'align-items:center',
            'gap:8px'
        ].join(';');
        badge.innerHTML = '<i class="bi bi-bell-fill"></i> <span id="cbtPendingAccessBadgeText">Permintaan Akses Pending (0)</span>';
        badge.addEventListener('click', reopenPendingQueue);
        document.body.appendChild(badge);
        return badge;
    }

    function renderPendingBadge() {
        for (const id of Array.from(pendingRequestsMap.keys())) {
            if (resolvedRequestMap[id]) {
                pendingRequestsMap.delete(id);
            }
        }
        const count = pendingRequestsMap.size;
        const badge = ensurePendingBadge();
        if (!badge) return;

        if (count <= 0) {
            badge.style.display = 'none';
            return;
        }
        const label = document.getElementById('cbtPendingAccessBadgeText');
        if (label) {
            label.textContent = 'Permintaan Akses Pending (' + count + ')';
        }
        badge.style.display = 'inline-flex';
    }

    function reopenPendingQueue() {
        dismissedInPageIds.clear();
        for (const [reqId, req] of pendingRequestsMap.entries()) {
            if (resolvedRequestMap[reqId]) continue;
            if (activePopupRequestId === reqId) continue;
            if (!requestQueue.some(item => Number(item.request_id) === reqId)) {
                requestQueue.push(req);
            }
        }
        if (activePopupRequestId === null) {
            showNextInQueue();
        }
    }

    function flushDeferredToasts() {
        if (activePopupRequestId !== null || requestQueue.length > 0) return;
        if (typeof Swal === 'undefined') return;
        if (typeof Swal.isVisible === 'function' && Swal.isVisible()) return;
        if (deferredToasts.length > 0) {
            const nextToast = deferredToasts.shift();
            if (nextToast) {
                Swal.fire(nextToast).then(() => {
                    if ((deferredToasts.length > 0 || deferredSupervisorReps.length > 0) && activePopupRequestId === null) {
                        setTimeout(flushDeferredToasts, 150);
                    }
                });
            }
            return;
        }
        if (deferredSupervisorReps.length > 0) {
            const nextRep = deferredSupervisorReps.shift();
            if (nextRep) {
                showSupervisorReportModal(nextRep);
            }
        }
    }

    function showToastWhenIdle(swalOptions) {
        if (!swalOptions) return;
        const popupBusy = activePopupRequestId !== null
            || (typeof Swal !== 'undefined' && typeof Swal.isVisible === 'function' && Swal.isVisible());
        if (popupBusy || typeof Swal === 'undefined') {
            if (deferredToasts.length >= 5) {
                deferredToasts.shift();
            }
            deferredToasts.push(swalOptions);
            return;
        }
        Swal.fire(swalOptions);
    }

    function renderInvalidatedPopup(reqId, byName, customMessage) {
        if (typeof Swal === 'undefined') return;
        const actor = escapeHtml(byName || 'Admin/Guru lain');
        const msg = customMessage
            ? escapeHtml(customMessage)
            : `Permintaan ini sudah tidak valid karena telah ditangani oleh <strong>${actor}</strong>.`;

        activePopupRequestId = null;
        Swal.fire({
            title: 'Permintaan Sudah Ditangani',
            html: `<div style="padding:12px 14px;border-radius:12px;background:#FEF2F2;border:1px solid #FCA5A5;color:#991B1B;font-size:14px;line-height:1.5;">` +
                  `<strong>SUDAH DITANGANI</strong><br>${msg}` +
                  `</div>`,
            icon: 'info',
            confirmButtonText: 'Tutup',
            customClass: { popup: 'rounded-4' }
        }).then(() => {
            showNextInQueue();
        });
    }

    function markResolved(resolvedObj) {
        if (!resolvedObj) return;
        const reqId = Number(resolvedObj.request_id || resolvedObj.id || 0);
        if (!reqId) return;

        resolvedRequestMap[reqId] = {
            status: resolvedObj.status || 'resolved',
            resolved_action: resolvedObj.resolved_action || '',
            resolved_by_name: resolvedObj.resolved_by_name || 'Admin/Guru lain',
            resolved_at: resolvedObj.resolved_at || ''
        };
        persistSeen();

        pendingRequestsMap.delete(reqId);
        dismissedInPageIds.delete(reqId);
        requestQueue = requestQueue.filter(item => Number(item.request_id) !== reqId);
        renderPendingBadge();

        if (activePopupRequestId === reqId) {
            renderInvalidatedPopup(
                reqId,
                resolvedObj.resolved_by_name || 'Admin/Guru lain',
                `Permintaan ini tidak lagi valid karena baru saja ditangani oleh ${resolvedObj.resolved_by_name || 'Admin/Guru lain'}.`
            );
        }
    }

    function submitResolution(req, decision) {
        const reqId = Number(req.request_id);
        if (resolvedRequestMap[reqId]) {
            const info = resolvedRequestMap[reqId];
            renderInvalidatedPopup(reqId, info.resolved_by_name);
            return;
        }

        const token = readLatestCsrf();

        fetch(RESOLVE_URL, {
            method: 'POST',
            credentials: 'include',
            headers: {
                'Content-Type': window.CbtProto.CONTENT_TYPE,
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': window.CbtProto.CONTENT_TYPE,
                'X-CSRF-TOKEN': token
            },
            body: window.CbtProto.encode('ResolveAccessRequestRequest', {
                request_id: Number(reqId),
                decision: decision
            })
        })
        .then(r => {
            const hdrCsrf = r.headers && typeof r.headers.get === 'function' ? r.headers.get('X-CSRF-TOKEN') : '';
            if (hdrCsrf) writeLatestCsrf(hdrCsrf);
            return window.CbtProto.decodeResponse(r, 'ResolveAccessRequestResponse').catch(() => null).then(j => ({ statusHttp: r.status, body: j }));
        })
        .then(({ statusHttp, body: res }) => {
            if (res && res.csrf_hash) {
                writeLatestCsrf(res.csrf_hash);
            }

            if (statusHttp === 409 || (res && res.status === 'invalidated')) {
                markResolved({
                    request_id: reqId,
                    status: (res && res.resolved_status) || 'resolved',
                    resolved_action: (res && res.resolved_action) || '',
                    resolved_by_name: (res && res.resolved_by_name) || 'Admin/Guru lain',
                    resolved_at: (res && res.resolved_at) || ''
                });
                renderInvalidatedPopup(reqId, res && res.resolved_by_name, res && res.message);
                return;
            }

            if (res && res.status === 'success') {
                markResolved({
                    request_id: reqId,
                    status: decision === 'reject' ? 'rejected' : 'approved',
                    resolved_action: decision,
                    resolved_by_name: res.resolved_by_name || 'Anda'
                });
                activePopupRequestId = null;

                if (typeof window.onStudentAccessRequestResolved === 'function') {
                    try { window.onStudentAccessRequestResolved(req, decision, res); } catch (e) {}
                }

                if (requestQueue.length > 0) {
                    showToastWhenIdle({
                        title: decision === 'reject' ? 'Permintaan Ditolak' : 'Berhasil Diproses',
                        text: res.message || 'Permintaan siswa telah diproses.',
                        icon: decision === 'reject' ? 'info' : 'success',
                        timer: 3000,
                        showConfirmButton: false,
                        toast: true,
                        position: 'top-end'
                    });
                    showNextInQueue();
                } else {
                    Swal.fire({
                        title: decision === 'reject' ? 'Permintaan Ditolak' : 'Berhasil Diproses',
                        text: res.message || 'Permintaan siswa telah diproses.',
                        icon: decision === 'reject' ? 'info' : 'success',
                        timer: 3000,
                        showConfirmButton: false,
                        toast: true,
                        position: 'top-end'
                    }).then(() => flushDeferredToasts());
                }
            } else {
                activePopupRequestId = null;
                Swal.fire({
                    title: 'Gagal Memproses',
                    text: (res && res.message) || ('Terjadi kesalahan saat memproses permintaan (HTTP ' + statusHttp + ').'),
                    icon: 'error'
                }).then(() => showNextInQueue());
            }
        })
        .catch(() => {
            activePopupRequestId = null;
            Swal.fire({
                title: 'Koneksi Gagal',
                text: 'Tidak dapat menghubungi server.',
                icon: 'error'
            }).then(() => showNextInQueue());
        });
    }

    function openRequestPopup(req) {
        if (typeof Swal === 'undefined') return;
        const reqId = Number(req.request_id);
        if (resolvedRequestMap[reqId]) {
            pendingRequestsMap.delete(reqId);
            renderPendingBadge();
            showNextInQueue();
            return;
        }

        activePopupRequestId = reqId;
        playAlertSound();

        const isResetSession = req.request_type === 'reset_session';
        const badgeHtml = isResetSession
            ? `<span style="display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:999px;background:#ECFDF5;color:#0B7259;font-weight:700;font-size:12px;"><i class="bi bi-arrow-repeat"></i> PERMINTAAN RESET SESI LOGIN</span>`
            : `<span style="display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:999px;background:#FEE2E2;color:#B91C1C;font-weight:700;font-size:12px;"><i class="bi bi-unlock"></i> PERMINTAAN UNBAN / BUKA BLOKIR</span>`;

        const studentLabel = `${escapeHtml(req.student_name || req.student_username)} <span class="text-muted">(${escapeHtml(req.student_username)})</span>`;
        const testLabel    = escapeHtml(req.test_name || '-');
        const strikeCount  = Number(req.strike_count || 0);
        const maxStrikes   = Number(req.max_strikes || 2);
        const violation    = escapeHtml(req.last_violation || '-');

        const htmlContent = `
            <div style="text-align:left;font-size:14px;line-height:1.55;">
                <div style="margin-bottom:10px;text-align:center;">${badgeHtml}</div>
                <div style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;padding:12px 14px;margin-bottom:12px;">
                    <div style="margin-bottom:6px;"><strong>Siswa:</strong> ${studentLabel}</div>
                    <div style="margin-bottom:6px;"><strong>Ujian:</strong> ${testLabel}</div>
                    <div style="margin-bottom:6px;">
                        <strong>Jumlah Strike:</strong>
                        <span style="display:inline-block;padding:2px 8px;border-radius:6px;background:${strikeCount > 0 ? '#FEF2F2' : '#F1F5F9'};color:${strikeCount > 0 ? '#DC2626' : '#475569'};font-weight:700;">
                            ${strikeCount} / ${maxStrikes} Strike
                        </span>
                    </div>
                    <div>
                        <strong>Pelanggaran Terakhir:</strong><br>
                        <span style="color:#B91C1C;font-weight:600;">${violation}</span>
                    </div>
                </div>
                <div style="font-size:12.5px;color:#64748B;text-align:center;">
                    Tindakan yang Anda pilih akan langsung membebaskan/menolak siswa dan menandai permintaan ini selesai bagi pengawas/admin lainnya.
                </div>
            </div>
        `;

        const approveDecision = isResetSession ? 'approve_reset_session' : 'approve_unban';
        const approveLabel    = isResetSession
            ? '<i class="bi bi-arrow-repeat"></i> Setujui Reset Sesi'
            : '<i class="bi bi-unlock-fill"></i> Setujui (Release & Reset Strike)';

        Swal.fire({
            title: isResetSession ? 'Permintaan Reset Sesi Siswa' : 'Permintaan Unban Siswa',
            html: htmlContent,
            icon: 'warning',
            showConfirmButton: true,
            confirmButtonText: approveLabel,
            confirmButtonColor: '#16A34A',
            showDenyButton: true,
            denyButtonText: '<i class="bi bi-x-circle"></i> Tolak',
            denyButtonColor: '#DC2626',
            showCancelButton: true,
            cancelButtonText: 'Tunda / Tutup',
            customClass: { popup: 'rounded-4' }
        }).then((result) => {
            if (activePopupRequestId !== reqId) {
                return;
            }
            if (result.isConfirmed) {
                submitResolution(req, approveDecision);
            } else if (result.isDenied) {
                submitResolution(req, 'reject');
            } else {
                activePopupRequestId = null;
                dismissedInPageIds.add(reqId);
                renderPendingBadge();
                showNextInQueue();
            }
        });
    }

    function showNextInQueue() {
        if (activePopupRequestId !== null) return;
        if (typeof Swal === 'undefined') {
            if (requestQueue.length > 0 && !swalWaitTimer) {
                swalWaitTimer = setTimeout(() => {
                    swalWaitTimer = null;
                    showNextInQueue();
                }, 300);
            }
            return;
        }
        while (requestQueue.length > 0) {
            const next = requestQueue.shift();
            const rId = Number(next.request_id);
            if (!resolvedRequestMap[rId] && !dismissedInPageIds.has(rId)) {
                openRequestPopup(next);
                return;
            }
        }
        flushDeferredToasts();
    }

    function enqueueRequest(req) {
        if (!req) return;
        const reqId = Number(req.request_id || 0);
        if (!reqId || resolvedRequestMap[reqId]) {
            return;
        }

        pendingRequestsMap.set(reqId, req);
        renderPendingBadge();

        if (dismissedInPageIds.has(reqId)) {
            return;
        }
        if (activePopupRequestId === reqId || requestQueue.some(item => Number(item.request_id) === reqId)) {
            return;
        }

        requestQueue.push(req);
        if (activePopupRequestId === null) {
            showNextInQueue();
        }
    }

    function showSupervisorReportModal(report) {
        if (typeof Swal === 'undefined') return;
        Swal.fire({
            title: '<i class="bi bi-flag-fill" style="color: var(--warn, #f59e0b);"></i> Laporan Pengawas!',
            html: `Pengawas <strong>${escapeHtml(report.proctor_name)}</strong> menyarankan tindakan <strong>${escapeHtml(String(report.suggested_action || 'ban').toUpperCase())}</strong>.<br><br>Alasan:<br><span class="text-danger fw-bold">"${escapeHtml(report.reason)}"</span>`,
            icon: 'warning',
            showConfirmButton: true,
            confirmButtonText: '<i class="bi bi-shield-lock"></i> Buka Suspend Menu',
            showCancelButton: true,
            cancelButtonText: 'Tutup',
            customClass: { popup: 'rounded-4' }
        }).then((result) => {
            if (result.isConfirmed) {
                window.location.href = SUSPEND_URL + '?search=' + encodeURIComponent(report.student_username || '');
            } else if (deferredSupervisorReps.length > 0 && activePopupRequestId === null) {
                setTimeout(flushDeferredToasts, 150);
            }
        });
    }

    function handleProctorSupervisorReport(report) {
        if (!CAN_RECEIVE_PROCTOR_REPORTS || !report || typeof report !== 'object') return;
        const actorId = Number(report.actor_id || 0);
        if (CURRENT_USER_ID > 0 && actorId > 0 && actorId === CURRENT_USER_ID) return;

        const numericId = Number(report.id || 0);
        const repKey    = numericId > 0
            ? ('rep_' + numericId)
            : ('ws_' + String(report.student_id || 0) + '_' + String(report.suggested_action || '') + '_' + String(report.reason || ''));
        if (seenReportIds.has(repKey)) return;
        seenReportIds.add(repKey);
        persistSeen();

        playAlertSound();
        const modalBusy = activePopupRequestId !== null
            || (typeof Swal !== 'undefined' && typeof Swal.isVisible === 'function' && Swal.isVisible());
        if (modalBusy || typeof Swal === 'undefined') {
            if (deferredSupervisorReps.length >= 10) {
                deferredSupervisorReps.shift();
            }
            deferredSupervisorReps.push(report);
            return;
        }
        showSupervisorReportModal(report);
    }

    function pollNotifications(signal) {
        const params = [];
        if (lastReportId > 0) params.push('after_id=' + encodeURIComponent(String(lastReportId)));
        if (lastCheckTime) params.push('since=' + encodeURIComponent(lastCheckTime));
        const url = POLL_URL + (params.length > 0 ? '?' + params.join('&') : '');
        const reqFn = (window.CbtPolling && typeof window.CbtPolling.request === 'function')
            ? (u, opts) => window.CbtPolling.request(u, opts)
            : (u, opts) => fetch(u, opts);

        return reqFn(url, { signal, credentials: 'include', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': window.CbtProto.CONTENT_TYPE } })
            .then(r => {
                const hdrCsrf = r && r.headers && typeof r.headers.get === 'function' ? r.headers.get('X-CSRF-TOKEN') : '';
                if (hdrCsrf) writeLatestCsrf(hdrCsrf);
                if (!r || !r.ok) return null;
                return window.CbtProto.decodeResponse(r, 'ProctorReportsResponse').catch(() => null);
            })
            .then(res => {
                if (!res || res.status !== 'success') return;
                if (res.server_time) {
                    lastCheckTime = res.server_time;
                    sessionStorage.setItem(KEY_LAST_CHECK, lastCheckTime);
                }
                if (res.last_report_id) {
                    lastReportId = Math.max(lastReportId, Number(res.last_report_id) || 0);
                    sessionStorage.setItem(KEY_LAST_REPORT, String(lastReportId));
                }

                if (Array.isArray(res.resolved_requests)) {
                    res.resolved_requests.forEach(rObj => markResolved(rObj));
                }

                if (Array.isArray(res.access_requests)) {
                    const freshIds = new Set(res.access_requests.map(r => Number(r.request_id || 0)).filter(id => id > 0));
                    for (const id of Array.from(pendingRequestsMap.keys())) {
                        if (!freshIds.has(id)) {
                            pendingRequestsMap.delete(id);
                            dismissedInPageIds.delete(id);
                            requestQueue = requestQueue.filter(item => Number(item.request_id) !== id);
                        }
                    }
                    res.access_requests.forEach(req => enqueueRequest(req));
                    renderPendingBadge();
                }

                if (Array.isArray(res.reports)) {
                    res.reports.forEach(rep => handleProctorSupervisorReport(rep));
                }
            })
            .catch(() => {});
    }

    window.CbtAccessRequestNotifier = {
        enqueueRequest,
        markResolved,
        handleProctorSupervisorReport,
        pollNotifications,
        isPopupOpen: () => activePopupRequestId !== null,
        showToastWhenIdle,
        reopenPendingQueue
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', renderPendingBadge);
    } else {
        renderPendingBadge();
    }

    const POLL_CFG = (window.APP_CONFIG && window.APP_CONFIG.polling) || {};
    const dashboardPath = /(?:^|\/)(?:admin|proctor)(?:\/dashboard)?\/?$/.test(window.location.pathname);
    const accessReqInterval = dashboardPath
        ? (Number(POLL_CFG.access_request_dashboard_ms) || 4000)
        : (Number(POLL_CFG.access_request_default_ms) || 8000);
    if (window.CbtPolling && typeof window.CbtPolling.create === 'function') {
        window.CbtPolling.create({
            key: 'reports',
            task: 'reports',
            interval: accessReqInterval,
            immediate: true,
            run: pollNotifications
        }).start();
    } else {
        setTimeout(() => pollNotifications(), 800);
        setInterval(() => pollNotifications(), accessReqInterval);
    }
})();
</script>
