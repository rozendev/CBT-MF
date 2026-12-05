/* Static exam main app (sector 2 — persistent cache).
 * Alpine exam app + anti-cheat engine + init flow.
 * Dieksekusi via <script defer> setelah seluruh HTML ter-parse;
 * EXAM_CONFIG (inline di HTML) dijamin sudah ada.
 * Jangan edit manual — hasil ekstraksi static_exam_template.php. */
    let examStarted = false;
    let isSuspended = false;
    let isLocked = false;
    let ATTEMPT_ID  = null;
    let USER_ID     = null;
    let CSRF_NAME   = '';
    let CSRF_HASH   = '';
    let STUDENT_NAME = '';
    let START_TIME  = 0;
    let lastModeCheck = 0;

    let API = (typeof EXAM_CONFIG !== 'undefined' && EXAM_CONFIG.apiBaseUrl) ? EXAM_CONFIG.apiBaseUrl : '';

    // Setup global jQuery ($.ajaxSetup + auto-renuew CSRF) dipindah ke
    // <script defer> setelah tag jQuery — lihat bagian bawah body.

    function buildFormData(obj) {
        const fd = new FormData();
        if (CSRF_NAME) fd.append(CSRF_NAME, CSRF_HASH);
        for (const key in obj) {
            const val = obj[key];
            // Field yang tidak ada JANGAN dikirim: FormData mengubah undefined/null
            // jadi string "undefined"/"null", dan server memperlakukannya sebagai
            // nilai valid (mis. generated_at → dianggap kadaluarsa, jawaban ditolak).
            if (val === undefined || val === null) continue;
            if (Array.isArray(val)) {
                val.forEach(v => fd.append(key + '[]', v));
            } else {
                fd.append(key, val);
            }
        }
        return fd;
    }

    function updateCsrf(res) {
        if (res) {
            if (res.csrf_name) CSRF_NAME = res.csrf_name;
            if (res.csrf_token) CSRF_HASH = res.csrf_token;
            if (res.csrf_hash) CSRF_HASH = res.csrf_hash;
            if (CSRF_HASH && typeof window !== 'undefined' && window.jQuery && window.jQuery.ajaxSetup) {
                try { window.jQuery.ajaxSetup({ headers: { 'X-CSRF-TOKEN': CSRF_HASH } }); } catch (e) {}
            }
        }
    }

    const APP_CFG = window.APP_CONFIG || {};

    const FETCH_TIMEOUT_MS = APP_CFG.fetch_timeout_ms || 15000;
    const FETCH_MAX_RETRIES = 3;
    /* Penyelesaian ujian menyiram Redis ke MariaDB lalu menilai seluruh
       attempt — pekerjaan nyata yang boleh lama. Dipotong 15 detik akan
       membuat siswa mengira gagal padahal servernya sedang bekerja. */
    const FINISH_TIMEOUT_MS = 60000;

    /* Peredam aksi beruntun (tap cepat / spam) pada satu soal.
       AUTOSAVE_DEBOUNCE_MS menahan pengiriman sampai siswa berhenti mengubah,
       sehingga yang naik ke server adalah STATE TERAKHIR — bukan satu request
       per tap yang menumpuk di antrean. */
    const AUTOSAVE_DEBOUNCE_MS = 700;

    // Satu request awal + maksimal tiga retry. Tidak ada loop pemulihan kedua.
    const MAX_RETRIES = 3;
    let retryNotBefore = 0;
    const RATE_WINDOW_MS = 3000;
    const RATE_MAX_ACTIONS = 8;
    const RATE_TOAST_COOLDOWN_MS = 4000;

    function redirectReplace(url) {
        window.location.replace(url);
    }

    function isRetryableStatus(status) {
        return status === 0 || status === 408 || status === 429 || status >= 500;
    }

    function retryDelay(key, retry, response = null) {
        const base = Math.min(1000 * Math.pow(2, retry - 1), 30000);
        // Stabil untuk attempt/operasi yang sama, berbeda antar-siswa dan retry.
        const seed = String(ATTEMPT_ID) + ':' + key + ':' + retry;
        let hash = 2166136261;
        for (let i = 0; i < seed.length; i++) hash = Math.imul(hash ^ seed.charCodeAt(i), 16777619);
        const jitter = (hash >>> 0) % (base + 1);
        const header = response && (response.getResponseHeader ? response.getResponseHeader('Retry-After') : response.headers?.get('Retry-After'));
        let wait = NaN;
        if (header) {
            wait = /^\d+$/.test(header) ? Number(header) * 1000 : Math.max(0, Date.parse(header) - Date.now());
        }
        if (!Number.isFinite(wait)) wait = response && response.status === 429 ? 10000 : 0;
        // Filter API memakai window 10 detik; aman juga untuk respons lama tanpa header.
        if (response && response.status === 429) {
            retryNotBefore = Math.max(retryNotBefore, Date.now() + wait + jitter);
        window.CbtPolling?.defer(String(Math.ceil((wait + jitter) / 1000)));
        }
        return Math.max(base, wait) + jitter;
    }

    async function waitForRetryCooldown() {
        while (retryNotBefore > Date.now()) {
            await new Promise(resolve => setTimeout(resolve, retryNotBefore - Date.now()));
        }
    }

    async function fetchWithTimeout(url, options = {}, timeoutMs = FETCH_TIMEOUT_MS) {
        await waitForRetryCooldown();
        return fetch(url, {
            ...options,
            credentials: 'include',
            signal: AbortSignal.timeout(timeoutMs),
        });
    }

    async function fetchWithRetry(url, options = {}, maxRetries = FETCH_MAX_RETRIES, timeoutMs = FETCH_TIMEOUT_MS) {
        maxRetries = Math.max(0, Math.min(maxRetries, MAX_RETRIES));
        let lastError;
        for (let attempt = 0; attempt <= maxRetries; attempt++) {
            let res;
            try {
                res = await fetchWithTimeout(url, options, timeoutMs);
                if (res.ok) return res;
                lastError = new Error('HTTP ' + res.status);
            } catch (err) {
                lastError = err;
            }
            if (res && !isRetryableStatus(res.status)) throw lastError;
            const delay = retryDelay(url, attempt + 1, res);
            if (attempt < maxRetries) {
                await new Promise(r => setTimeout(r, delay));
            }
        }
        throw lastError;
    }

    function currentCsrfToken() {
        return (typeof CSRF_HASH !== 'undefined' && CSRF_HASH)
            ? CSRF_HASH
            : ((typeof EXAM_CONFIG !== 'undefined' && EXAM_CONFIG.csrfToken) || (window.CbtProto ? window.CbtProto.getCsrfToken() : ''));
    }

    function protoHeaders(extra) {
        const h = Object.assign({
            'Accept': window.CbtProto.CONTENT_TYPE,
            'Content-Type': window.CbtProto.CONTENT_TYPE,
            'X-Requested-With': window.__KIOSK_BUNDLE__ ? 'kiosk-bundle' : 'XMLHttpRequest',
        }, extra || {});
        const tok = currentCsrfToken();
        if (tok && !h['X-CSRF-TOKEN']) h['X-CSRF-TOKEN'] = tok;
        try {
            if (window.CommsBridge && typeof window.CommsBridge.getDeviceId === 'function') {
                const dev = window.CommsBridge.getDeviceId();
                if (dev && !h['X-Kiosk-Device-Id']) h['X-Kiosk-Device-Id'] = dev;
            }
        } catch (e) {}
        return h;
    }

    async function protoPost(url, reqSchema, resSchema, payload, timeoutMs = FETCH_TIMEOUT_MS, extraHeaders) {
        const res = await fetchWithTimeout(url, {
            method: 'POST',
            headers: protoHeaders(extraHeaders),
            body: window.CbtProto.encode(reqSchema, payload || {}),
        }, timeoutMs);
        const hdrToken = res.headers ? res.headers.get('X-CSRF-TOKEN') : '';
        if (hdrToken && typeof updateCsrf === 'function') updateCsrf({ csrf_token: hdrToken });
        let data = null;
        try { data = await window.CbtProto.decodeResponse(res, res.ok ? resSchema : 'ErrorResponse'); } catch (e) { data = null; }
        if (data && typeof updateCsrf === 'function') updateCsrf(data);
        return {
            ok: res.ok,
            status: res.status,
            data: data,
            responseJSON: data,
            headers: res.headers,
            getResponseHeader: (name) => (res.headers ? res.headers.get(name) : null),
        };
    }

    let examClientPhase = 'booting'; // 'booting' | 'preparing' | 'active' | 'submitting' | 'post_submit_review' | 'terminated'
    function setExamClientPhase(nextPhase) {
        examClientPhase = nextPhase;
        if (typeof window !== 'undefined') window.__examPhase = nextPhase;
        if (typeof examStarted !== 'undefined') examStarted = (nextPhase === 'active');
    }
    if (typeof window !== 'undefined') window.__examPhase = examClientPhase;

    function isSebRetryableReason(payload) {
        const reason = payload && (payload.kiosk_reason || payload.reason);
        return reason === 'seb_unverified' || reason === 'seb_required' || reason === 'kiosk_required';
    }

    async function trySebSelfHeal(payload) {
        if (typeof window === 'undefined' || !window.SafeExamBrowser || !window.SafeExamBrowser.security) {
            return false;
        }
        if (payload && payload.csrf_token && typeof updateCsrf === 'function') {
            updateCsrf(payload);
        }
        return await new Promise((resolve) => {
            let settled = false;
            function finishSeb() {
                if (settled) return;
                settled = true;
                clearTimeout(timer);
                const hash = (window.SafeExamBrowser.security && window.SafeExamBrowser.security.configKey) || '';
                if (!hash) { resolve(false); return; }
                protoPost(API + '/api/seb/verify', 'SebVerifyRequest', 'SebVerifyResponse', {
                    url: window.location.href.split('#')[0],
                    config_key_hash: hash,
                }, FETCH_TIMEOUT_MS, {
                    'X-SafeExamBrowser-ConfigKeyHash': hash,
                }).then((r) => {
                    if (r.data && r.data.csrf_token && typeof EXAM_CONFIG !== 'undefined') {
                        EXAM_CONFIG.csrfToken = r.data.csrf_token;
                    }
                    resolve(r.ok);
                }).catch(() => {
                    resolve(false);
                });
            }
            const timer = setTimeout(finishSeb, 1500);
            try {
                if (typeof window.SafeExamBrowser.security.updateKeys === 'function') {
                    // Named global callback untuk SEB iOS/macOS WKWebView
                    window.__cbtSebSelfHealReady = function __cbtSebSelfHealReady() { finishSeb(); };
                    window.SafeExamBrowser.security.updateKeys(window.__cbtSebSelfHealReady);
                } else {
                    finishSeb();
                }
            } catch (e) {
                finishSeb();
            }
        });
    }
    if (typeof window !== 'undefined') window.trySebSelfHeal = trySebSelfHeal;

    async function logoutAndRedirect(loginUrl) {
        if (window.CommsBridge && typeof window.CommsBridge.setExamActive === 'function') {
            try { window.CommsBridge.setExamActive(false); } catch (e) {}
        }
        try {
            await fetchWithRetry(API + '/logout', {
                method: 'POST',
                headers: protoHeaders(),
                body: window.CbtProto.encode('LogoutRequest', {}),
            });
        } catch (e) {
            console.warn('Logout request failed, redirecting anyway:', e);
        }
        try {
            if (window.CBTKioskClearExamState) window.CBTKioskClearExamState();
            else if (window.sessionStorage) {
                sessionStorage.removeItem('cbt_kiosk_exam_finished');
                sessionStorage.removeItem('cbt_kiosk_ws_token');
            }
        } catch (e) {}
        redirectReplace(window.__KIOSK_BUNDLE__ ? 'login.html' : loginUrl);
    }

    function promptUnbanOrRedirect(title, message, loginUrl, accessToken) {
        if (window.CommsBridge && typeof window.CommsBridge.setExamActive === 'function') {
            try { window.CommsBridge.setExamActive(false); } catch (e) {}
        }
        let pollTimer = null;
        if (accessToken) window.__lastAccessRequestToken = accessToken;
        const safeMsg = String(message || 'Ujian Anda dihentikan.').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        return Swal.fire({
            title: title,
            html: `<div style="margin-bottom:14px;">${safeMsg}</div>` +
                  `<button type="button" id="swalBtnReqUnban" style="width:100%;padding:10px 14px;border:none;border-radius:8px;background:#b91c1c;color:#fff;font-weight:700;font-size:13.5px;cursor:pointer;">🔓 Ajukan Request Unban ke Pengawas/Admin</button>` +
                  `<div id="swalReqUnbanStatus" style="display:none;margin-top:10px;padding:10px 12px;border-radius:8px;font-size:13px;font-weight:600;"></div>`,
            icon: 'error',
            allowOutsideClick: false,
            allowEscapeKey: false,
            confirmButtonText: 'Ke Halaman Login',
            didOpen: () => {
                const btn = document.getElementById('swalBtnReqUnban');
                const st = document.getElementById('swalReqUnbanStatus');
                if (!btn || !st) return;
                btn.addEventListener('click', () => {
                    btn.disabled = true;
                    btn.textContent = 'Mengirim permintaan...';
                    const token = accessToken || window.__lastAccessRequestToken || '';
                    const attId = ATTEMPT_ID || window.__lastEjectedAttemptId || 0;
                    protoPost(API + '/auth/access-request', 'AccessRequestSubmitRequest', 'AccessRequestSubmitResponse', {
                        request_type: 'unban',
                        attempt_id: attId,
                        access_request_token: token,
                    })
                        .then((r) => ({ ok: r.ok, status: r.status, body: r.data }))
                        .then(({ status: httpStatus, body: res }) => {
                            if (res && typeof updateCsrf === 'function') updateCsrf(res);
                            st.style.display = 'block';
                            if (res && res.status === 'already_resolved') {
                                st.style.background = '#dcfce7';
                                st.style.color = '#15803d';
                                st.textContent = '✅ ' + res.message;
                                window.isSubmitting = true;
                                setTimeout(() => window.location.reload(), 1200);
                                return;
                            }
                            if (res && res.status === 'not_required') {
                                st.style.background = '#fef3c7';
                                st.style.color = '#92400e';
                                st.textContent = 'ℹ️ ' + res.message;
                                btn.disabled = false;
                                btn.textContent = '🔓 Ajukan Request Unban ke Pengawas/Admin';
                                return;
                            }
                            if (res && res.status === 'success') {
                                st.style.background = '#eff6ff';
                                st.style.color = '#1e40af';
                                st.textContent = '⏳ ' + res.message;
                                btn.textContent = 'Menunggu Persetujuan Pengawas...';
                                if (res.request && res.request.id && res.request.poll_token) {
                                    const pollMs = (window.APP_CONFIG && window.APP_CONFIG.polling && Number(window.APP_CONFIG.polling.access_request_poll_ms)) || 2500;
                                    pollTimer = setInterval(() => {
                                        window.CbtProto.get(
                                            API + '/auth/access-request-status?request_id=' + encodeURIComponent(res.request.id) + '&poll_token=' + encodeURIComponent(res.request.poll_token),
                                            'AccessRequestStatusResponse',
                                            { credentials: 'include' }
                                        ).then((r2) => {
                                            if (r2.status === 403 || r2.status === 404) {
                                                clearInterval(pollTimer);
                                                return;
                                            }
                                            const d = r2.data;
                                            if (!d || d.status !== 'success') return;
                                            if (d.request_status === 'approved' || d.request_status === 'superseded') {
                                                clearInterval(pollTimer);
                                                st.style.background = '#dcfce7';
                                                st.style.color = '#15803d';
                                                st.textContent = '✅ ' + (d.message || 'Disetujui! Memuat ulang ujian...');
                                                window.isSubmitting = true;
                                                setTimeout(() => window.location.reload(), 1200);
                                            } else if (d.request_status === 'rejected') {
                                                clearInterval(pollTimer);
                                                st.style.background = '#fee2e2';
                                                st.style.color = '#b91c1c';
                                                st.textContent = '❌ ' + (d.message || 'Permintaan ditolak oleh Pengawas.');
                                            }
                                        }).catch(() => {});
                                    }, pollMs);
                                }
                            } else {
                                st.style.background = '#fee2e2';
                                st.style.color = '#b91c1c';
                                st.textContent = (res && res.message) || ('Gagal mengirim permintaan (HTTP ' + httpStatus + ').');
                                btn.disabled = false;
                                btn.textContent = '🔓 Ajukan Request Unban ke Pengawas/Admin';
                            }
                        }).catch(() => {
                            st.style.display = 'block';
                            st.style.background = '#fee2e2';
                            st.style.color = '#b91c1c';
                            st.textContent = 'Gagal terhubung ke server.';
                            btn.disabled = false;
                            btn.textContent = '🔓 Ajukan Request Unban ke Pengawas/Admin';
                        });
                });
            },
            willClose: () => {
                if (pollTimer) clearInterval(pollTimer);
            }
        }).then(() => logoutAndRedirect(loginUrl));
    }

    function hydrateAntiCheatConfig(antiCheatCfg, testCfg) {
        if (!antiCheatCfg || typeof antiCheatCfg !== 'object') return;
        EXAM_CONFIG.antiCheat = Object.assign({}, antiCheatCfg);
        if (EXAM_CONFIG.antiCheat.auto_submit_on_cheat === undefined && testCfg) {
            EXAM_CONFIG.antiCheat.auto_submit_on_cheat = !!(testCfg.auto_submit_on_cheat ?? testCfg.autoSubmitOnCheat);
        }
        const titleEl = document.getElementById('antiCheatTitle');
        const msgEl = document.getElementById('antiCheatMessage');
        const timerEl = document.getElementById('suspendTimerDisplay');
        const maxStrikesEl = document.getElementById('maxStrikes');
        const logoImg = document.getElementById('antiCheatLogoImg');
        if (titleEl) titleEl.textContent = EXAM_CONFIG.antiCheat.title || 'Peringatan Kecurangan!';
        if (msgEl) msgEl.textContent = EXAM_CONFIG.antiCheat.message || 'Sistem mendeteksi Anda meninggalkan halaman ujian.';
        if (timerEl && EXAM_CONFIG.antiCheat.suspend_timer) timerEl.textContent = EXAM_CONFIG.antiCheat.suspend_timer;
        if (maxStrikesEl && EXAM_CONFIG.antiCheat.max_strikes) maxStrikesEl.textContent = EXAM_CONFIG.antiCheat.max_strikes;
        if (logoImg) {
            if (EXAM_CONFIG.antiCheat.logo) {
                logoImg.src = (EXAM_CONFIG.appBaseUrl || API || '') + EXAM_CONFIG.antiCheat.logo;
                logoImg.style.display = 'inline-block';
            } else {
                logoImg.style.display = 'none';
            }
        }
    }

    // ═══ INIT FLOW ═══
    async function initExam() {
        if (window.__KIOSK_BUNDLE__) {
            // Bundle mode: data ujian disediakan exam.html via __bundleConfigPromise —
            // init internal (boot-first / need_prepare) dilewati, namun fase ujian dan
            // konfigurasi anti-cheat tetap wajib dihidrasi di sini.
            setExamClientPhase('preparing');
            try {
                const ok = await window.__bundleConfigPromise;
                if (!ok) {
                    setExamClientPhase('terminated');
                    // Overlay "dikeluarkan" sudah tampil dan perangkat harus tetap
                    // di halaman ini; hanya kegagalan lain yang kembali ke login.
                    const ejected = document.getElementById('ejectedOverlay');
                    if (!ejected || ejected.style.display === 'none') {
                        window.location.href = 'login.html';
                    }
                    return;
                }
            } catch (e) {
                setExamClientPhase('terminated');
                console.error('Bundle init gagal:', e);
                return; // pesan error sudah ditampilkan exam.html di loading-screen
            }
            updateCsrf(window.__bundleCsrf || {});
            ATTEMPT_ID = EXAM_CONFIG.attemptId || null;
            USER_ID = (window.__examData && window.__examData.user) ? window.__examData.user.id : null;
            STUDENT_NAME = EXAM_CONFIG.studentName || '';
            if (EXAM_CONFIG.apiBaseUrl) API = EXAM_CONFIG.apiBaseUrl;
            hydrateAntiCheatConfig(
                EXAM_CONFIG.antiCheat || (window.__examData && window.__examData.antiCheat) || null,
                EXAM_CONFIG
            );
            setExamClientPhase('active');
            return; // config sudah diset exam.html: lanjut render Alpine
        }

        const loading = document.getElementById('loadingScreen');
        loading.style.display = 'flex';

        try {
            // Boot-first: data ujian sudah diambil oleh script <head>
            // (window.__bootPromise) PARALEL dengan unduhan aset, tanpa jQuery.
            const res = await window.__bootPromise;

            if (!res) {
                loading.style.display = 'none';
                Swal.fire('Error', 'Tidak dapat terhubung ke server. Periksa koneksi Anda.', 'error');
                return;
            }

            updateCsrf(res);

            if (res.status === 'need_prepare') {
                window.location.href = API + '/student/exam/prepare/' + EXAM_CONFIG.testId;
                return;
            }

            if (res.status === 'error') {
                loading.style.display = 'none';
                if (res.reason === 'ejected') {
                    if (res.attempt_id) {
                        ATTEMPT_ID = res.attempt_id;
                        window.__lastEjectedAttemptId = res.attempt_id;
                    }
                    if (res.access_request_token) window.__lastAccessRequestToken = res.access_request_token;
                    await promptUnbanOrRedirect('Ujian Dihentikan', res.message, API + '/login', res.access_request_token);
                    return;
                }
                if (res.action === 'logout') {
                    await logoutAndRedirect(API + '/login');
                    return;
                }
                Swal.fire('Error', res.message || 'Terjadi kesalahan saat memuat ujian.', 'error');
                return;
            }

            if (res.status === 'success') {
                if (res.test && (res.test.exam_mode !== 'static' || !res.test.static_page_path)) {
                    window.location.href = API + '/student/exam/take/' + EXAM_CONFIG.testId;
                    return;
                }

                if (res.app_config && typeof res.app_config === 'object') {
                    window.APP_CONFIG = Object.assign(window.APP_CONFIG || {}, res.app_config);
                }
                if (res.test) {
                    if (res.test.passing_score !== undefined) EXAM_CONFIG.passingScore = Number(res.test.passing_score);
                    if (res.test.max_score !== undefined) EXAM_CONFIG.maxScore = Number(res.test.max_score);
                    if (res.test.show_menu !== undefined) EXAM_CONFIG.showMenu = Number(res.test.show_menu);
                    if (res.test.allow_noanswer !== undefined) EXAM_CONFIG.allowNoanswer = Number(res.test.allow_noanswer);
                    if (res.test.auto_logout_on_timeout !== undefined) EXAM_CONFIG.autoLogoutOnTimeout = Number(res.test.auto_logout_on_timeout);
                    if (res.test.auto_submit_on_cheat !== undefined) EXAM_CONFIG.autoSubmitOnCheat = Boolean(res.test.auto_submit_on_cheat);
                }
                if (res.ws_url) EXAM_CONFIG.wsUrl = res.ws_url;

                ATTEMPT_ID   = res.attempt_id;
                USER_ID      = res.user ? res.user.id : null;
                STUDENT_NAME = res.user ? (res.user.firstname + ' ' + res.user.lastname).trim() : '';
                START_TIME   = (res.test && res.test.started_at_ms) ? res.test.started_at_ms : Date.now();
                const serverNow = (res.test && res.test.server_now_ms) ? res.test.server_now_ms : Date.now();
                const timeOffset = serverNow - Date.now();

                let mergedQuestions, mergedAnswers;

                if (Array.isArray(res.questions) && res.questions.length > 0) {
                    mergedQuestions = res.questions.map(q => ({
                        log_id: q.log_id,
                        question_id: q.question_id,
                        question_text: q.question_text,
                        question_type: q.question_type,
                        display_order: q.display_order,
                        num_answers: q.num_answers,
                        answer_text: q.answer_text || '',
                        is_unsure: q.is_unsure || 0,
                    }));
                    mergedAnswers = {};
                    mergedQuestions.forEach(q => {
                        const key = (q.log_id !== undefined && q.log_id !== null) ? q.log_id : q.question_id;
                        const list = (res.answers && (res.answers[q.log_id] || res.answers[q.question_id])) || [];
                        mergedAnswers[key] = list.map(a => ({
                            log_answer_id: a.log_answer_id,
                            answer_id: a.answer_id,
                            answer_text: a.answer_text,
                            display_order: a.display_order,
                            is_selected: a.is_selected || 0,
                        }));
                    });
                } else {
                    // Fallback hanya untuk kompatibilitas transisi bila HTML statis lama masih memuat snapshot
                    mergedQuestions = JSON.parse(JSON.stringify(EXAM_CONFIG.questionsData || []));
                    mergedAnswers = JSON.parse(JSON.stringify(EXAM_CONFIG.answersData || {}));

                    if (res.answers) {
                        for (const [qId, savedAnswers] of Object.entries(res.answers)) {
                            if (mergedAnswers[qId]) {
                                const savedMap = {};
                                savedAnswers.forEach(sa => { savedMap[sa.answer_id] = sa.is_selected; });
                                mergedAnswers[qId].forEach(ma => {
                                    if (savedMap[ma.answer_id] !== undefined) ma.is_selected = savedMap[ma.answer_id];
                                });
                            }
                        }
                    }

                    if (res.questions) {
                        const qSavedMap = {};
                        res.questions.forEach(q => { qSavedMap[q.question_id] = q; });
                        mergedQuestions.forEach(mq => {
                            if (qSavedMap[mq.question_id]) {
                                mq.answer_text = qSavedMap[mq.question_id].answer_text || '';
                            }
                        });
                    }
                }

                window.__examData = {
                    questions: mergedQuestions,
                    answers: mergedAnswers,
                    attemptId: ATTEMPT_ID,
                    studentName: STUDENT_NAME,
                    /* Nama ujian dan durasi ikut dititipkan ke komponen. Dulu hanya
                       cabang __KIOSK_BUNDLE__ yang membaca EXAM_CONFIG, sehingga di
                       halaman static durationMinutes tetap 0: chip timer tidak pernah
                       dirender dan startTimer() keluar lebih awal. Nilai dari server
                       didahulukan -- halaman static boleh berumur sampai tujuh hari
                       dan durasinya bisa sudah diubah admin sejak di-generate. */
                    testName: (res.test && res.test.name) || EXAM_CONFIG.testName || '',
                    durationMinutes: (res.test && res.test.duration_minutes !== undefined)
                        ? Number(res.test.duration_minutes) || 0
                        : Number(EXAM_CONFIG.durationMinutes) || 0,
                    beginTimeMs: res.test.begin_time_ms,
                    startedAtMs: res.test.started_at_ms || null,
                    endTimeMs: res.test.end_time_ms || null,
                    timeOffset: timeOffset,
                    antiCheat: res.anti_cheat || null,
                    user: res.user || null,
                    wsToken: res.ws_token || null,
                };

                document.dispatchEvent(new CustomEvent('exam-data-loaded'));

                if (res.anti_cheat) {
                    hydrateAntiCheatConfig(res.anti_cheat, res.test);
                }

                // Aset besar (jQuery/Alpine) belum siap? Jangan sembunyikan
                // loading dan jangan tampilkan UI Alpine yang belum berfungsi —
                // fallback renderer akan mengambil alih lewat poller di bawah.
                if (window.__KIOSK_BUNDLE__ || (window.jQuery && window.Alpine)) {
                    loading.style.display = 'none';
                    document.getElementById('examContent').style.display = 'block';
                } else {
                    const bootStatus = document.getElementById('bootStatus');
                    if (bootStatus) bootStatus.textContent = 'Aset belum siap — menyiapkan mode ringan…';
                }
                setExamClientPhase('active');
                const sebClient = !!(window.SafeExamBrowser || (typeof navigator !== 'undefined' && /\bSEB\/[0-9]/i.test(navigator.userAgent || '')));
                if (!window.__KIOSK_BUNDLE__ && !window.CommsBridge && !sebClient && window.jQuery && window.Alpine) {
                    window.__fullscreenConsent?.maybePrompt?.();
                }
            }
        } catch (err) {
            loading.style.display = 'none';
            const msg = (err.responseJSON && err.responseJSON.message) ? err.responseJSON.message : 'Gagal menghubungi server. Periksa koneksi Anda.';
            Swal.fire('Error', msg, 'error');
        }
    }

    // ═══ AUTO FULLSCREEN ═══
    ['click', 'touchstart', 'keydown'].forEach(evt => {
        document.addEventListener(evt, function() {
            if (window.__KIOSK_BUNDLE__ || window.CommsBridge || window.SafeExamBrowser || (typeof navigator !== 'undefined' && /\bSEB\/[0-9]/i.test(navigator.userAgent || ''))) return;
            if (window.__fullscreenConsent?.isWaived?.() || window.__fullscreenConsent?.isActive?.()) return;
            if (EXAM_CONFIG.antiCheat && EXAM_CONFIG.antiCheat.enabled === false && !EXAM_CONFIG.antiCheat.auto_submit_on_cheat) return;
            const fsEl = window.__fullscreenConsent?.getElement?.() ?? (document.fullscreenElement || document.webkitFullscreenElement || document.msFullscreenElement || null);
            if (!fsEl && examStarted && !window.isSubmitting && !window.__antiCheat?.isBusy()) {
                const el = document.documentElement;
                const rfs = el && (el.requestFullscreen || el.webkitRequestFullscreen || el.msRequestFullscreen);
                if (rfs) window.__fullscreenConsent?.request?.(el);
            }
        });
    });

    // ═══ ALPINE.JS EXAM APP ═══
    document.addEventListener('alpine:init', () => {
        Alpine.data('examApp', () => ({
            questions: [],
            allAnswers: {},
            currentIndex: 0,
            isSaving: false,
            showSavedToast: false,
            showErrorToast: false,
            // Status simpan yang MENETAP (tidak hilang sendiri seperti toast 2 detik).
            // 'idle' | 'saving' | 'saved' | 'failed' — state 'failed' sengaja tidak
            // pernah hilang otomatis: kegagalan simpan harus terus terlihat siswa.
            saveState: 'idle',
            saveErrorMsg: '',
            unsavedCount: 0,
            unsavedIds: {},
            saveTimers: {},
            /* Soal yang SEDANG diketik. Dicatat saat @input, dibaca 500ms kemudian
               oleh handler debounce -- siswa yang berpindah soal sebelum debounce
               habis akan membuat autosave menyimpan soal yang salah tanpa ini.
               Wajib dideklarasikan di sini: nama yang tidak ada di x-data tidak
               ditangkap `with (scope)` milik Alpine dan malah jadi variabel global. */
            _typingQid: null,
            actionTimes: [],
            lastRateToast: 0,
            showRateToast: false,
            rateToastMsg: '',
            timeLeft: 0,
            beginTimeMs: 0,
            endTimeMs: 0,
            timerInterval: null,
            serverTimeOffsetMs: 0,
            warningShown: false,
            testName: '',
            studentName: '',
            durationMinutes: 0,
            showMenu: true,
            sseSource: null,
            sseErrorCount: 0,
            syncInterval: null,
            isOffline: !navigator.onLine,
            /* Penyimpanan server tak terjangkau. Berbeda dari isOffline, yang
               hanya membaca navigator.onLine: perangkat bisa online sempurna
               sementara Redis di server membeku. */
            storageDown: false,
            storageDownMsg: '',
            storageRetrying: false,
            ready: false,
            
            activeQueue: Promise.resolve(),
            syncTimeout: null,
            statusPolling: false,
            statusPollTimer: null,
            statusPollInFlight: false,
            statusPollFailures: 0,
            statusPollGeneration: 0,
            realtimeStopped: false,
            wsReconnectTimeout: null,
            wsLivenessTimeout: null,
            wsAuthenticated: false,
            lastSyncTime: Date.now(),
            syncRevision: 0,
            syncedRevision: 0,
            syncQueued: false,
            syncRetryStopped: false,
            realtimeLifecycleBound: false,
            realtimePaused: false,
            pausedSaves: {},

            /* Kunci soal untuk mencari opsi jawaban dan sebagai identitas
               autosave. Halaman static memanggang question_id ke dalam HTML-nya,
               sedangkan ujian normal (soal ditarik dari bank soal) hanya punya
               log_id: satu baris test_logs per soal per attempt. log_id
               didahulukan karena question_id yang sama bisa muncul dua kali
               dalam satu attempt bila dua set subjek beririsan. Tanpa helper ini
               lookup jatuh ke allAnswers[undefined] dan SELURUH pilihan jawaban
               hilang tanpa satu pun error di console. */
            qKey(q) {
                if (!q) return undefined;
                return (q.log_id !== undefined && q.log_id !== null) ? q.log_id : q.question_id;
            },

            /* Penjaga "mode ujian berubah di tengah jalan". Halaman static di web
               hanya sah selama test masih exam_mode=static, jadi di sana perilaku
               lama dipertahankan. Bundle kiosk merender KEDUA mode, sehingga ia
               hanya perlu memuat ulang kalau modenya benar-benar berubah --
               tanpa pembedaan ini setiap auto-sync pada ujian normal memicu
               reload berulang dan siswa tidak pernah sempat mengerjakan. */
            modeDriftTarget(examMode, staticPagePath) {
                if (window.__KIOSK_BUNDLE__) {
                    const known = EXAM_CONFIG.examMode;
                    if (!known || known === examMode) return null;
                    return 'exam.html?test_id=' + EXAM_CONFIG.testId + '&resume=1';
                }
                if (examMode !== 'static' || !staticPagePath) {
                    return API + '/student/exam/take/' + EXAM_CONFIG.testId;
                }
                const expectedUrl = API + '/' + staticPagePath;
                if (!expectedUrl.includes(window.location.pathname)) return expectedUrl;
                return null;
            },

            parseMatching() {
                this.questions.forEach(q => {
                    q.is_flagged = false;
                    if (q.question_type == 4 || q.question_type == 5) {
                        q.matchingPairs = [];
                        let rights = [];
                        let savedMatching = {};
                        try { if (q.answer_text) savedMatching = JSON.parse(q.answer_text); } catch(e) {}

                        let ansList = this.allAnswers[this.qKey(q)] || [];
                        ansList.forEach(a => {
                            let parts = (a.answer_text || '').split('|::|');
                            let left  = parts[0] || '';
                            let right = parts[1] || '';
                            if (left && right) {
                                q.matchingPairs.push({ left, right, selected: savedMatching[left] || '' });
                                rights.push(right);
                            }
                        });
                        q.matchingOptions = rights.sort(() => 0.5 - Math.random());
                    }
                });
            },

            async init() {
                if (window.__KIOSK_BUNDLE__) {
                    // Bundle mode: tunggu config yang diset exam.html
                    // (EXAM_CONFIG wajib ada saat data komponen dibuat).
                    let cfgOk = false;
                    try { cfgOk = await window.__bundleConfigPromise; } catch (e) {}
                    if (!cfgOk) return; // error ditampilkan exam.html di loading-screen
                    if (EXAM_CONFIG.apiBaseUrl) API = EXAM_CONFIG.apiBaseUrl;
                    this.ready = true; // x-show="ready" di exam.html
                    if (window.CommsBridge) window.CommsBridge.setExamActive(true);
                }
                this.showMenu = Number(EXAM_CONFIG.showMenu ?? 1) !== 0;
                window.addEventListener('offline', () => this.isOffline = true);
                window.addEventListener('online', () => this.isOffline = false);
                
                this.$watch('currentIndex', (val) => {
                    setTimeout(() => { if (typeof window.renderMath === 'function') window.renderMath(); }, 50);
                    if (ATTEMPT_ID && val !== undefined && val !== null) {
                        localStorage.setItem('current_question_index_' + ATTEMPT_ID, val);
                    }
                });
                
                this.questions = JSON.parse(JSON.stringify(EXAM_CONFIG.questionsData || []));
                this.allAnswers = JSON.parse(JSON.stringify(EXAM_CONFIG.answersData || {}));
                this.parseMatching();

                if (window.__KIOSK_BUNDLE__) {
                    // CATATAN: factory komponen tidak boleh membaca EXAM_CONFIG
                    // (alpine.min.js bundle auto-start sebelum fetch init selesai);
                    // semua nilai dibaca di sini — setelah __bundleConfigPromise.
                    this.testName = EXAM_CONFIG.testName || '';
                    this.durationMinutes = EXAM_CONFIG.durationMinutes || 0;
                    this.timeLeft = this.durationMinutes > 0 ? this.durationMinutes * 60 * 1000 : 0;

                    // ATTEMPT_ID biasanya diset initExam(), tapi keduanya menunggu
                    // __bundleConfigPromise yang SAMA dan urutan bangunnya tidak
                    // dijamin. Kalau komponen menang balapan, initWebSocket()
                    // keluar lebih awal karena ATTEMPT_ID masih null dan kanal
                    // real-time tidak pernah terbuka. Set di sini supaya jalur ini
                    // tidak bergantung pada siapa yang bangun duluan.
                    if (!ATTEMPT_ID) ATTEMPT_ID = EXAM_CONFIG.attemptId || null;

                    // Event 'exam-data-loaded' hanya di-dispatch jalur non-bundle,
                    // jadi bundle memanggil jalur yang sama secara langsung.
                    // Sebelumnya blok ini hanya mereplikasi nama + timer, sehingga
                    // di kiosk WebSocket tidak pernah terbuka, cadangan lokal tidak
                    // pernah dipulihkan, dan posisi soal terakhir hilang.
                    this.applyExamData(window.__examData || {});
                }

                if (window.__examData && !this.ready) {
                    this.applyExamData(window.__examData);
                }

                document.addEventListener('exam-data-loaded', () => {
                    this.applyExamData(window.__examData || {});
                });

                // Init Auto Sync (Debounce + Max-Wait Hybrid)
                this.scheduleAutoSync();

                // Fallback saat tab ditutup/refresh
                window.addEventListener('beforeunload', (e) => {
                    if (this.isSaving) {
                        e.preventDefault();
                        e.returnValue = ''; // Memicu konfirmasi penutupan pada browser modern
                    }
                    if (ATTEMPT_ID && this.syncRevision > this.syncedRevision) {
                        try {
                            fetch(API + '/api/exam/auto-sync', {
                                method: 'POST',
                                credentials: 'include',
                                keepalive: true,
                                headers: protoHeaders(),
                                body: window.CbtProto.encode('ExamAutoSyncRequest', { attempt_id: ATTEMPT_ID, client_ts: Date.now() }),
                            }).catch(() => {});
                        } catch (err) {
                            window.CbtProto.beacon(API + '/api/exam/auto-sync', 'ExamAutoSyncRequest', { attempt_id: ATTEMPT_ID, client_ts: Date.now() });
                        }
                    }
                });
            },

            startTimer(beginTimeMs, timeOffset, explicitEndTimeMs = null, startedAtMs = null) {
                this.beginTimeMs = beginTimeMs;
                this.startedAtMs = (Number.isFinite(Number(startedAtMs)) && Number(startedAtMs) > 0)
                    ? Number(startedAtMs)
                    : null;
                this.serverTimeOffsetMs = timeOffset;
                const hasExplicitEnd = Number.isFinite(Number(explicitEndTimeMs)) && Number(explicitEndTimeMs) > 0;
                if (this.durationMinutes <= 0 && !hasExplicitEnd) return;
                if (hasExplicitEnd && this.durationMinutes > 0) {
                    const startAnchor = (Number.isFinite(Number(startedAtMs)) && Number(startedAtMs) > 0)
                        ? Number(startedAtMs)
                        : beginTimeMs;
                    const attemptEndMs = startAnchor + (this.durationMinutes * 60 * 1000);
                    this.endTimeMs = Math.min(Number(explicitEndTimeMs), attemptEndMs);
                } else if (hasExplicitEnd) {
                    this.endTimeMs = Number(explicitEndTimeMs);
                } else {
                    this.endTimeMs = beginTimeMs + (this.durationMinutes * 60 * 1000);
                }

                this.timerInterval = setInterval(() => {
                    const now = Date.now() + this.serverTimeOffsetMs;
                    const distance = this.endTimeMs - now;

                    if (distance <= 0) {
                        clearInterval(this.timerInterval);
                        this.timeLeft = 0;
                        Swal.fire('Waktu Habis!', 'Waktu Anda telah habis! Ujian akan disubmit otomatis.', 'info').then(() => {
                            this.submitFinish();
                        });
                    } else {
                        this.timeLeft = distance;
                        if (distance <= (APP_CFG.warning_threshold_ms || 300000) && !this.warningShown) {
                            this.warningShown = true;
                            Swal.fire({
                                title: 'Peringatan Waktu!',
                                text: 'Waktu ujian Anda tersisa 5 menit lagi.',
                                icon: 'warning',
                                toast: true,
                                position: 'top-end',
                                showConfirmButton: false,
                                timer: 5000,
                                timerProgressBar: true
                            });
                        }
                    }
                }, 1000);
            },

            /* Dipanggil oleh KEDUA jalur: web/static lewat event
               'exam-data-loaded', dan bundle kiosk langsung dari init(). */
            applyExamData(data) {
                data = data || {};
                this.questions  = data.questions || this.questions;
                this.allAnswers = data.answers   || this.allAnswers;

                // ─── Per-Attempt Reorder (Anti-Cheat) ───
                // Sort questions by server-assigned display_order (unique per attempt)
                if (this.questions && this.questions.length > 0 && this.questions[0].display_order !== undefined) {
                    this.questions.sort((a, b) => (a.display_order || 0) - (b.display_order || 0));
                    // Re-number visual display_order sequentially (1, 2, 3...)
                    this.questions.forEach((q, i) => { q.display_order = i + 1; });
                }
                // Sort answer options by server-assigned display_order (unique per attempt)
                if (this.allAnswers) {
                    for (const qId in this.allAnswers) {
                        if (Array.isArray(this.allAnswers[qId]) && this.allAnswers[qId].length > 0 && this.allAnswers[qId][0].display_order !== undefined) {
                            this.allAnswers[qId].sort((a, b) => (a.display_order || 0) - (b.display_order || 0));
                        }
                    }
                }

                this.studentName = data.studentName || this.studentName || '';
                this.testName = data.testName || this.testName || '';
                /* Dijaga dengan undefined, bukan sekadar falsy: cabang bundle sudah
                   mengisi durationMinutes sebelum memanggil applyExamData, dan
                   __examData miliknya memang tidak memuat field ini. */
                if (data.durationMinutes !== undefined && data.durationMinutes !== null) {
                    this.durationMinutes = Number(data.durationMinutes) || 0;
                }
                // Tanpa ini chip timer sempat menampilkan 00:00:00 sedetik penuh,
                // karena startTimer() baru mengisi timeLeft pada tick pertama.
                if (this.durationMinutes > 0 && !this.timeLeft) {
                    this.timeLeft = this.durationMinutes * 60 * 1000;
                }
                this.parseMatching();
                this.restoreLocalBackup();

                // Restore saved question index from localStorage if any
                if (ATTEMPT_ID) {
                    const savedIndex = localStorage.getItem('current_question_index_' + ATTEMPT_ID);
                    if (savedIndex !== null) {
                        const parsed = parseInt(savedIndex, 10);
                        if (!isNaN(parsed) && parsed >= 0 && parsed < this.questions.length) {
                            this.currentIndex = parsed;
                        }
                    }
                }

                this.initWebSocket();

                this.startTimer(data.beginTimeMs || Date.now(), data.timeOffset || 0, data.endTimeMs || null, data.startedAtMs || null);
            },

            /* Hentikan ujian dan tampilkan layar dikeluarkan. Sengaja TIDAK
               memanggil logoutAndRedirect() maupun CBTKioskRequestExit(): di
               kiosk, perangkat harus tetap terkunci sampai pengawas membuka
               dengan password. */
            showEjected(message, accessToken, attemptId) {
                if (window.CommsBridge && typeof window.CommsBridge.setExamActive === 'function') {
                    try { window.CommsBridge.setExamActive(false); } catch (e) {}
                }
                if (accessToken) window.__lastAccessRequestToken = accessToken;
                if (attemptId) window.__lastEjectedAttemptId = attemptId;
                try { if (this.ws) this.ws.close(); } catch (e) {}
                if (this.timerInterval) clearInterval(this.timerInterval);
                if (this.syncTimeout) clearTimeout(this.syncTimeout);
                Object.keys(this.saveTimers || {}).forEach((k) => {
                    clearTimeout(this.saveTimers[k]);
                    delete this.saveTimers[k];
                });
                this.isSaving = false;

                if (window.__KIOSK_BUNDLE__ && typeof window.showKioskEjected === 'function') {
                    window.showKioskEjected(
                        message,
                        accessToken || window.__lastAccessRequestToken || '',
                        attemptId || ATTEMPT_ID || window.__lastEjectedAttemptId || 0
                    );
                    return;
                }

                window.isSubmitting = true;
                promptUnbanOrRedirect('Ujian Dihentikan', message, API + '/login', accessToken || window.__lastAccessRequestToken || '');
            },

            initRealtimeLifecycle() {
                if (this.realtimeLifecycleBound || !window.addEventListener || !document.addEventListener) return;
                this.realtimeLifecycleBound = true;
                const refresh = () => {
                    if (this.realtimeStopped) return;
                    clearTimeout(this.statusPollTimer);
                    if (window.CbtPolling?.suspended()) return;
                    if (!this.wsAuthenticated && this.statusPolling && !this.statusPollInFlight) {
                        const delay = window.CbtPolling?.delay('exam-status', ATTEMPT_ID, 0, true) ?? 1000;
                        this.statusPollTimer = setTimeout(() => this.pollExamStatus(), delay);
                    }
                    this.scheduleAutoSync();
                };
                document.addEventListener('visibilitychange', refresh);
                window.addEventListener('offline', refresh);
                window.addEventListener('online', () => { if (!this.wsAuthenticated) this.startStatusPolling(); refresh(); });
                window.addEventListener('pagehide', () => {
                    this.realtimePaused = !this.realtimeStopped;
                    clearTimeout(this.syncTimeout);
                    this.stopRealtime(false);
                });
                window.addEventListener('pageshow', () => {
                    if (!this.realtimePaused) return;
                    this.realtimePaused = false; this.realtimeStopped = false; this.ws = null;
                    this.initWebSocket(); this.scheduleAutoSync();
                    for (const id of Object.keys(this.pausedSaves || {})) this.enqueueRequest('autosave', { logId: isNaN(id) ? id : Number(id), retries: MAX_RETRIES });
                });
            },

            initWebSocket() {
                this.initRealtimeLifecycle?.();
                if (!ATTEMPT_ID) {
                    return;
                }
                const wsToken = window.__examData ? window.__examData.wsToken : null;
                if (!wsToken) {
                    console.error('No WebSocket token available');
                    this.startStatusPolling();
                    return;
                }
                
                // URL ditentukan server (App\Libraries\WebSocketUrl). Klien tidak
                // lagi menurunkannya sendiri: dulu logika yang sama hidup di lima
                // tempat dan sudah saling menyimpang.
                const wsBase = EXAM_CONFIG.wsUrl || APP_CFG.websocket_url || window.KIOSK_WS_URL || '';
                if (!wsBase) {
                    console.error('URL WebSocket tidak tersedia dari server');
                    this.startStatusPolling();
                    return;
                }
                const wsUrl = wsBase.replace(/\/+$/, '') + `/?ws_token=${wsToken}`;
                
                this.connectWebSocket(wsUrl);
            },

            connectWebSocket(wsUrl) {
                if (this.realtimeStopped || window.isSubmitting) return;
                if (this.ws && this.ws.readyState < 2) return;
                let socket;
                try { socket = new WebSocket(wsUrl); socket.binaryType = 'arraybuffer'; }
                catch (error) { this.startStatusPolling(); this.reconnectWebSocket(wsUrl); return; }
                this.ws = socket;
                this.wsAuthenticated = false;
                this.armWebSocketTimeout(socket, FETCH_TIMEOUT_MS);
                // kiosk-integration.js mengirim telemetri lewat
                // window.examWebSocket. Tanpa baris ini global itu tidak pernah
                // terisi dan sendKioskWsEvent() jadi no-op permanen: exit_attempt,
                // security_alert, kiosk_failed semuanya dibuang diam-diam.
                window.examWebSocket = this.ws;

                this.ws.onopen = () => {
                    if (this.ws !== socket || this.realtimeStopped) return;
                    // The server validates Redis tokens AFTER the transport opens.
                    // Keep polling and retry budgets until its connected acknowledgement.
                    this.armWebSocketTimeout(socket, FETCH_TIMEOUT_MS);
                };

                this.ws.onmessage = (e) => {
                    window.CbtProto.wsDispatch(e.data, (payload) => {
                    if (this.ws !== socket || this.realtimeStopped) return;
                    const eventName = payload.event || payload.type;
                    const d = payload.data || payload || {};
                    if (eventName === 'connected' && String(d.attempt_id) === String(ATTEMPT_ID)) {
                        this.wsAuthenticated = true;
                        clearTimeout(this.wsReconnectTimeout);
                        this.wsReconnectTimeout = null;
                        this.wsErrorCount = 0;
                        this.statusPollFailures = 0;
                        this.stopStatusPolling();
                    }
                    if (!this.wsAuthenticated) return;
                    this.armWebSocketTimeout(socket, 45000);

                    if (eventName === 'ban') {
                        this.stopRealtime();
                        if (d && d.access_request_token) window.__lastAccessRequestToken = d.access_request_token;
                        if (d && d.attempt_id) window.__lastEjectedAttemptId = d.attempt_id;
                        promptUnbanOrRedirect('Akun Di-Ban', d.message, window.__KIOSK_BUNDLE__ ? 'login.html' : (API + '/login'), d && d.access_request_token);
                    }
                    else if (eventName === 'ejected') {
                        // BEDA dari 'kick': 'kick' memanggil logoutAndRedirect(),
                        // yang di kiosk menendang WebView keluar dari bundle menuju
                        // halaman login online -- justru merusak penguncian.
                        // 'ejected' hanya menghentikan ujian; lock task Android
                        // dibiarkan aktif, jadi keluar tetap butuh password pengawas.
                        this.stopRealtime();
                        this.showEjected(d.message || 'Ujian Anda dihentikan oleh pengawas.', d && d.access_request_token, d && d.attempt_id);
                    }
                    else if (eventName === 'kick') {
                        this.stopRealtime();
                        Swal.fire('Sesi Dihentikan', d.message, 'error')
                            .then(() => logoutAndRedirect(window.__KIOSK_BUNDLE__ ? 'login.html' : (API + '/login')));
                    }
                    else if (eventName === 'cred_updated') {
                        this.handleCredentialGrace?.(Number(d.grace_until_ms), Number(d.server_time_ms), d.message);
                    }
                    else if (eventName === 'finished') {
                        this.stopRealtime();
                        Swal.fire('Ujian Selesai', d.message, 'info')
                            .then(() => { window.location.href = API + '/student/dashboard'; });
                    }
                    else if (eventName === 'extend_time') {
                        if (d.test_id == EXAM_CONFIG.testId) {
                            this.durationMinutes = Number(d.duration_minutes) || 0;
                            if (Number.isFinite(Number(d.server_time_ms)) && Number(d.server_time_ms) > 0) {
                                this.serverTimeOffsetMs = Number(d.server_time_ms) - Date.now();
                            }
                            const explicitEnd = Number.isFinite(Number(d.end_time_ms)) && Number(d.end_time_ms) > 0
                                ? Number(d.end_time_ms)
                                : 0;
                            const startAnchor = (Number.isFinite(this.startedAtMs) && this.startedAtMs > 0)
                                ? this.startedAtMs
                                : ((Number.isFinite(this.beginTimeMs) && this.beginTimeMs > 0)
                                    ? this.beginTimeMs
                                    : (Number(window.__examData?.startedAtMs) || Number(window.__examData?.beginTimeMs) || (Date.now() + (this.serverTimeOffsetMs || 0))));
                            const attemptCap = this.durationMinutes > 0
                                ? (startAnchor + (this.durationMinutes * 60 * 1000))
                                : 0;
                            if (explicitEnd > 0 && attemptCap > 0) {
                                this.endTimeMs = Math.min(explicitEnd, attemptCap);
                            } else if (explicitEnd > 0) {
                                this.endTimeMs = explicitEnd;
                            } else if (attemptCap > 0) {
                                this.endTimeMs = attemptCap;
                            }
                            this.warningShown = false;
                            
                            Swal.fire({
                                title: 'Waktu Ditambahkan!',
                                text: 'Admin telah menambahkan waktu ujian. Silakan periksa sisa waktu Anda.',
                                icon: 'success',
                                toast: true,
                                position: 'top-end',
                                showConfirmButton: false,
                                timer: 5000,
                                timerProgressBar: true
                            });
                        }
                    }
                    else if (eventName === 'sync_mode') {
                        if (d.test_id !== null && d.test_id !== undefined && Number(d.test_id) > 0 && Number(d.test_id) === Number(EXAM_CONFIG.testId)) {
                            const driftTarget = this.modeDriftTarget(d.exam_mode, d.static_page_path);
                            if (driftTarget) {
                                this.redirectForModeDrift(driftTarget);
                            }
                        }
                    }
                    else if (eventName === 'heartbeat') {
                        if (this.ws && this.ws.readyState === WebSocket.OPEN) {
                            this.ws.send(window.CbtProto.wsEncode({ type: 'pong', event: 'pong' }));
                        }
                    }
                    });
                };

                this.ws.onclose = (e) => {
                    if (this.ws !== socket || this.realtimeStopped) return;
                    clearTimeout(this.wsLivenessTimeout);
                    console.warn('WebSocket closed', e);
                    if (window.examWebSocket === socket) window.examWebSocket = null;
                    this.startStatusPolling();
                    this.reconnectWebSocket(wsUrl);
                };

                this.ws.onerror = (err) => {
                    if (this.ws !== socket || this.realtimeStopped) return;
                    console.warn('WebSocket unavailable; polling exam status', err);
                    this.startStatusPolling();
                    socket.close();
                };
            },

            reconnectWebSocket(wsUrl) {
                if (this.realtimeStopped || window.isSubmitting || this.wsReconnectTimeout) return;
                if (!this.wsErrorCount) this.wsErrorCount = 0;
                this.wsErrorCount++;
                
                if (this.wsErrorCount > MAX_RETRIES) {
                    console.warn('WebSocket reconnect limit reached');
                    return;
                }
                
                const delay = retryDelay('websocket', this.wsErrorCount);
                console.log(`Reconnecting WebSocket in ${delay}ms...`);
                
                this.wsReconnectTimeout = setTimeout(() => {
                    this.wsReconnectTimeout = null;
                    this.connectWebSocket(wsUrl);
                }, delay);
            },

            armWebSocketTimeout(socket, delay) {
                clearTimeout(this.wsLivenessTimeout);
                this.wsLivenessTimeout = setTimeout(() => {
                    if (this.ws !== socket || this.realtimeStopped || window.isSubmitting) return;
                    this.startStatusPolling();
                    socket.close();
                }, delay);
            },

            startStatusPolling() {
                if (window.CbtPolling?.suspended() || !ATTEMPT_ID || this.statusPolling || this.realtimeStopped || window.isSubmitting || this.statusPollFailures > MAX_RETRIES) return;
                this.statusPolling = true;
                // Stagger failover too: a stopped daemon must not cause one HTTP burst.
                this.statusPollTimer = setTimeout(() => this.pollExamStatus(), window.CbtPolling?.delay('exam-status', ATTEMPT_ID, 0, true) ?? retryDelay('ws-status-start', 1) - 1000);
            },

            stopStatusPolling() {
                this.statusPollGeneration = (this.statusPollGeneration || 0) + 1;
                this.statusPolling = false;
                clearTimeout(this.statusPollTimer);
                this.statusPollTimer = null;
            },

            async pollExamStatus() {
                if (window.CbtPolling?.suspended() || !this.statusPolling || this.statusPollInFlight || this.realtimeStopped || window.isSubmitting) return;
                this.statusPollInFlight = true;
                const generation = this.statusPollGeneration;
                const fallbackStatusBase = Number(APP_CFG.polling?.exam_fallback_status_ms) || 4000;
                let delay = window.CbtPolling?.delay('exam-status', ATTEMPT_ID, fallbackStatusBase) ?? fallbackStatusBase;
                try {
                    const response = await (window.CbtPolling?.request || fetchWithTimeout)(API + '/api/exam/status/' + ATTEMPT_ID, {
                        method: 'GET', credentials: 'include', headers: { 'Accept': window.CbtProto.CONTENT_TYPE, 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store',
                    });
                    if (!response.ok) throw Object.assign(new Error('HTTP ' + response.status), { status: response.status, headers: response.headers });
                    const status = await window.CbtProto.decodeResponse(response, 'ExamStatusResponse');
                    if (!status || !['success', 'ban', 'ejected', 'finished'].includes(status.status)) {
                        throw Object.assign(new Error('Invalid exam status response'), { status: 400 });
                    }
                    if (generation !== this.statusPollGeneration || !this.statusPolling || this.realtimeStopped || window.isSubmitting) return;
                    this.statusPollFailures = 0;
                    this.applyExamStatus(status);
                } catch (error) {
                    if (generation !== this.statusPollGeneration || !this.statusPolling || this.realtimeStopped) return;
                    this.statusPollFailures = (this.statusPollFailures || 0) + 1;
                    if (error.status === 401 || error.status === 403) {
                        this.stopRealtime();
                        logoutAndRedirect(window.__KIOSK_BUNDLE__ ? 'login.html' : (API + '/login'));
                    } else if (this.statusPollFailures > MAX_RETRIES || !isRetryableStatus(error.status || 0)) {
                        this.stopStatusPolling();
                        console.warn('Exam status polling stopped after HTTP failure', error);
                    } else {
                        delay = retryDelay('ws-status', this.statusPollFailures, error);
                    }
                } finally {
                    this.statusPollInFlight = false;
                    if (this.statusPolling && !this.realtimeStopped && !window.isSubmitting && !window.CbtPolling?.suspended()) {
                        clearTimeout(this.statusPollTimer);
                        delay = Math.max(delay, window.CbtPolling?.delay('exam-status', ATTEMPT_ID, 0) || 0);
                        this.statusPollTimer = setTimeout(() => this.pollExamStatus(), delay);
                    }
                }
            },

            applyExamStatus(status) {
                if (['ban', 'ejected', 'finished'].includes(status.status)) {
                    this.stopRealtime();
                    if (status.access_request_token) window.__lastAccessRequestToken = status.access_request_token;
                    if (status.attempt_id) window.__lastEjectedAttemptId = status.attempt_id;
                    if (status.status === 'ejected') this.showEjected(status.message, status.access_request_token, status.attempt_id);
                    else if (status.status === 'finished') Swal.fire('Ujian Selesai', status.message, 'info').then(() => { window.location.href = API + '/student/dashboard'; });
                    else promptUnbanOrRedirect('Akun Di-Ban', status.message, window.__KIOSK_BUNDLE__ ? 'login.html' : (API + '/login'), status.access_request_token);
                    return;
                }
                if (status.status !== 'success') return;
                if (Number.isFinite(status.end_time_ms) && Number.isFinite(status.server_time_ms) && status.end_time_ms > 0) {
                    this.serverTimeOffsetMs = status.server_time_ms - Date.now();
                    this.endTimeMs = status.end_time_ms;
                }
                if (Number.isFinite(status.cred_grace_until_ms) && status.cred_grace_until_ms > 0) {
                    this.handleCredentialGrace?.(status.cred_grace_until_ms, status.server_time_ms);
                }
                if (status.duration_minutes > this.durationMinutes) this.warningShown = false;
                this.durationMinutes = status.duration_minutes;
                const target = this.modeDriftTarget(status.exam_mode, status.static_page_path);
                if (target) { this.redirectForModeDrift(target); }
            },

            redirectForModeDrift(targetUrl) {
                if (!targetUrl || this.modeDriftRedirecting) return;
                this.modeDriftRedirecting = true;
                this.stopRealtime?.();
                window.isSubmitting = true;
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        title: 'Mode Ujian Diperbarui',
                        text: 'Mengalihkan ke halaman ujian terbaru...',
                        icon: 'info',
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 800
                    });
                }
                setTimeout(() => { window.location.href = targetUrl; }, 800);
            },

            handleCredentialGrace(graceUntilMs, serverTimeMs, message) {
                if (!Number.isFinite(graceUntilMs) || graceUntilMs <= 0 || this.realtimeStopped) return;
                if (this.credGraceNotifiedFor === graceUntilMs) return;
                this.credGraceNotifiedFor = graceUntilMs;

                const refNowMs = Number.isFinite(serverTimeMs) ? serverTimeMs : (Date.now() + (this.serverTimeOffsetMs || 0));
                const remainingMs = Math.max(0, graceUntilMs - refNowMs);
                const mins = Math.max(1, Math.ceil(remainingMs / 60000));

                Swal.fire({
                    title: 'Informasi Akun Diperbarui',
                    text: message || ('Username atau password akun Anda telah diperbarui. Sesi ini akan berakhir dalam ' + mins + ' menit.'),
                    icon: 'warning',
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 10000,
                    timerProgressBar: true
                });

                clearTimeout(this.credGraceFlushTimer);
                clearTimeout(this.credGraceLogoutTimer);

                const flushDelay = Math.max(0, remainingMs - 5000);
                this.credGraceFlushTimer = setTimeout(() => {
                    if (this.realtimeStopped || window.isSubmitting) return;
                    if (typeof this.flushPendingSaves === 'function') this.flushPendingSaves();
                    clearTimeout(this.syncTimeout);
                    if ((this.syncRevision || 0) > (this.syncedRevision || 0) && typeof this.enqueueRequest === 'function') {
                        this.enqueueRequest('sync');
                    }
                }, flushDelay);

                const loginTarget = window.__KIOSK_BUNDLE__ ? 'login.html' : (API + '/login');
                this.credGraceLogoutTimer = setTimeout(async () => {
                    if (this.realtimeStopped || window.isSubmitting) return;
                    if (typeof this.flushPendingSaves === 'function') this.flushPendingSaves();
                    if (this.activeQueue) {
                        try { await this.activeQueue; } catch (e) {}
                    }
                    this.stopRealtime();
                    logoutAndRedirect(loginTarget);
                }, remainingMs);
            },

            stopRealtime(terminal = true) {
                if (terminal) window.__antiCheat?.stop();
                this.realtimeStopped = true;
                this.stopStatusPolling();
                clearTimeout(this.wsReconnectTimeout);
                clearTimeout(this.wsLivenessTimeout);
                clearTimeout(this.credGraceFlushTimer);
                clearTimeout(this.credGraceLogoutTimer);
                if (window.examWebSocket === this.ws) window.examWebSocket = null;
                if (this.ws) this.ws.close();
            },

            get currentQuestion() { return this.questions[this.currentIndex] || {}; },
            get currentAnswers()  { return this.allAnswers[this.qKey(this.currentQuestion)] || []; },

            formatTime(ms) {
                if (ms <= 0) return "00:00:00";
                let h = Math.floor(ms / 3600000);
                let m = Math.floor((ms % 3600000) / 60000);
                let s = Math.floor((ms % 60000) / 1000);
                return (h<10?"0"+h:h)+":"+(m<10?"0"+m:m)+":"+(s<10?"0"+s:s);
            },

            nextQuestion() {
                if (this.currentIndex < this.questions.length - 1) this.currentIndex++;
                else this.confirmFinish();
                this.checkExamMode();
            },
            prevQuestion() { 
                if (this.currentIndex > 0) this.currentIndex--; 
                this.checkExamMode();
            },
            goToQuestion(idx) { 
                this.currentIndex = idx; 
                if (ATTEMPT_ID) {
                    localStorage.setItem('current_question_index_' + ATTEMPT_ID, idx);
                }
                this.checkExamMode();
            },
            closeMobileSidebar() {
                const el = document.getElementById('questionGridSheet');
                if (el) {
                    const bs = bootstrap.Offcanvas.getInstance(el);
                    if (bs) bs.hide();
                }
            },

            checkExamMode() {
                if (ATTEMPT_ID && !this.wsAuthenticated) this.startStatusPolling();
            },

            selectRadio(answerId) {
                let currentSelected = this.currentAnswers.find(a => a.is_selected == 1);
                if (currentSelected && currentSelected.answer_id == answerId) return;
                this.currentAnswers.forEach(a => { a.is_selected = (a.answer_id == answerId) ? 1 : 0; });
                
                // Meng-update jadwal sync setiap ada interaksi user
                this.scheduleAutoSync();

                // Masukkan ke antrean tunggal
                this.enqueueRequest('autosave', { logId: this.qKey(this.currentQuestion), retries: 3 });
            },
            toggleCheckbox(answerId, isChecked) {
                let ans = this.currentAnswers.find(a => a.answer_id == answerId);
                if (ans) {
                    if (ans.is_selected == (isChecked ? 1 : 0)) return;
                    ans.is_selected = isChecked ? 1 : 0;
                }
                this.scheduleAutoSync();
                this.enqueueRequest('autosave', { logId: this.qKey(this.currentQuestion), retries: 3 });
            },
            updateMatching(index, value) {
                if (this.questions[this.currentIndex].matchingPairs[index].selected === value) return;
                this.questions[this.currentIndex].matchingPairs[index].selected = value;
                this.scheduleAutoSync();
                this.enqueueRequest('autosave', { logId: this.qKey(this.currentQuestion), retries: 3 });
            },

            scheduleAutoSync() {
                clearTimeout(this.syncTimeout);
                if (this.storageDown || this.syncQueued || this.syncRetryStopped || this.realtimeStopped || window.CbtPolling?.suspended()) return;
                if (!(this.syncRevision > this.syncedRevision)) return;
                const base = Math.max(0, (APP_CFG.auto_sync_debounce_ms || 12000) - (Date.now() - this.lastSyncTime));
                const delay = window.CbtPolling?.delay('exam-sync', ATTEMPT_ID, base) ?? base;
                this.syncTimeout = setTimeout(() => {
                    this.syncQueued = true;
                    this.enqueueRequest('sync').finally(() => { this.syncQueued = false; this.scheduleAutoSync(); });
                }, delay);
            },

            enqueueRequest(action, params = {}) {
                if (action === 'autosave') this.saveLocalBackup();
                if (!this.activeQueue) this.activeQueue = Promise.resolve();
                this.activeQueue = this.activeQueue.then(() => {
                    return this.performNetworkRequest(action, params);
                }).catch((err) => {
                    console.warn("Recovered from queue error:", err);
                    return Promise.resolve();
                });
                return this.activeQueue;
            },

            async performNetworkRequest(action, params) {
                if (this.storageDown && !params.storageRecovery) {
                    if (action === 'autosave') this.markUnsaved(params.logId, this.storageDownMsg);
                    return;
                }
                await waitForRetryCooldown();
                if (window.CbtPolling) {
                    try { await window.CbtPolling.pace(); }
                    catch (error) {
                        if (error.name !== 'AbortError') throw error;
                        if (action === 'autosave') {
                            this.pausedSaves = this.pausedSaves || {};
                            this.pausedSaves[params.logId] = true;
                            this.markUnsaved(params.logId, 'Menunggu penyimpanan setelah halaman dibuka kembali.');
                        }
                        return;
                    }
                }
                return new Promise((resolve) => {
                    if (action === 'sync') {
                        if (!ATTEMPT_ID || !(this.syncRevision > this.syncedRevision)) return resolve();
                        const revision = this.syncRevision;
                        protoPost(API + '/api/exam/auto-sync', 'ExamAutoSyncRequest', 'ExamAutoSyncResponse', {
                            attempt_id: ATTEMPT_ID,
                            client_ts: Date.now(),
                        }, FETCH_TIMEOUT_MS).then(async (r) => {
                            const res = r.ok ? r.data : r;
                            if (!res || res.status !== 'success') {
                                if (res && res.status === 'kicked' && res.reason === 'locked') {
                                    this.syncRetryStopped = true;
                                    this.stopRealtime?.();
                                    window.__antiCheat?.stop();
                                    window.__fullscreenConsent?.exit?.();
                                    if (res.access_request_token) window.__lastAccessRequestToken = res.access_request_token;
                                    if (res.attempt_id) window.__lastEjectedAttemptId = res.attempt_id;
                                    const loginUrl = window.__KIOSK_BUNDLE__ ? 'login.html' : (API + '/login');
                                    this.showEjected(res.message || 'Ujian Anda dihentikan oleh pengawas.', res.access_request_token, res.attempt_id);
                                    resolve();
                                    return;
                                }
                                const status = typeof res?.status === 'number' ? res.status : 400;
                                const errPayload = (res && res.responseJSON) || res;
                                const retry = params.retryAttempt || 0;
                                if (status === 403 && !params.sebRetried && isSebRetryableReason(errPayload) && await trySebSelfHeal(errPayload)) {
                                    this.performNetworkRequest('sync', { ...params, sebRetried: true }).then(resolve);
                                    return;
                                }
                                if (status === 403 && window.__KIOSK_BUNDLE__) {
                                    const kr = errPayload && (errPayload.kiosk_reason || errPayload.reason);
                                    const hbAttempt = params.hbRetryAttempt || 0;
                                    if ((kr === 'no_heartbeat' || kr === 'stale_heartbeat') && hbAttempt < 5) {
                                        if (window.CommsBridge && typeof window.CommsBridge.startKiosk === 'function' && (window.CBT_EXAM_CONFIG?.hbToken || window.CBT_EXAM_CONFIG?.token)) {
                                            try { window.CommsBridge.startKiosk(String(window.CBT_EXAM_CONFIG.examId || '0'), String(window.CBT_EXAM_CONFIG.hbToken || window.CBT_EXAM_CONFIG.token)); } catch (e) {}
                                        }
                                        const delay = Math.min(5000, retryDelay('sync-hb', hbAttempt + 1, res));
                                        setTimeout(() => this.performNetworkRequest('sync', { ...params, hbRetryAttempt: hbAttempt + 1 }).then(resolve), delay);
                                        return;
                                    }
                                }
                                if (status === 401 || status === 403 || res?.action === 'logout') {
                                    this.syncRetryStopped = true;
                                    this.stopRealtime?.();
                                    window.__antiCheat?.stop();
                                    window.__fullscreenConsent?.exit?.();
                                    const loginUrl = window.__KIOSK_BUNDLE__ ? 'login.html' : (API + '/login');
                                    const msg = res?.responseJSON?.message || res?.message || 'Sesi Anda telah berakhir atau dihentikan.';
                                    Swal.fire('Sesi Berakhir', msg, 'error').then(() => {
                                        if (typeof logoutAndRedirect === 'function') logoutAndRedirect(loginUrl);
                                        else window.location.href = loginUrl;
                                    });
                                    resolve();
                                    return;
                                }
                                if (isRetryableStatus(status) && retry < MAX_RETRIES) {
                                    const delay = retryDelay('sync', retry + 1, res);
                                    setTimeout(() => this.performNetworkRequest('sync', { retryAttempt: retry + 1 }).then(resolve), delay);
                                } else { this.syncRetryStopped = true; resolve(); }
                                return;
                            }
                            this.syncedRevision = Math.max(this.syncedRevision, revision);
                            if (res && res.csrf_hash) updateCsrf(res);
                            if (res && res.exam_mode !== undefined) {
                                const driftTarget = this.modeDriftTarget(res.exam_mode, res.static_page_path);
                                if (driftTarget) {
                                    this.redirectForModeDrift(driftTarget);
                                }
                            }
                            this.lastSyncTime = Date.now();
                            this.scheduleAutoSync();
                            resolve();
                        }).catch(() => {
                            const retry = params.retryAttempt || 0;
                            if (retry < MAX_RETRIES) {
                                const delay = retryDelay('sync', retry + 1, { status: 0 });
                                setTimeout(() => this.performNetworkRequest('sync', { retryAttempt: retry + 1 }).then(resolve), delay);
                            } else { this.syncRetryStopped = true; resolve(); }
                        });
                    } else if (action === 'autosave') {
                        const { logId } = params;
                        const retries = Math.max(0, Math.min(params.retries ?? MAX_RETRIES, MAX_RETRIES));
                        const retryAttempt = params.retryAttempt || 0;
                        const q = this.questions.find(x => String(this.qKey(x)) === String(logId));
                        if (!q) return resolve();


                        // Server menerima log_id ATAU (question_id + attempt_id).
                        // Mengirim log_id lewat field question_id akan mencocokkan
                        // baris test_logs milik soal LAIN, jadi nama fieldnya harus
                        // mengikuti id yang benar-benar dipegang soal ini.
                        let passedData = { attempt_id: ATTEMPT_ID, question_type: q.question_type, generated_at: EXAM_CONFIG.generatedAt };
                        if (q.log_id !== undefined && q.log_id !== null) {
                            passedData.log_id = q.log_id;
                        } else {
                            passedData.question_id = q.question_id;
                        }
                        if (q.question_type == 3) {
                            passedData.answer_text = q.answer_text;
                        } else if (q.question_type == 4 || q.question_type == 5) {
                            let matches = {};
                            q.matchingPairs.forEach(p => { matches[p.left] = p.selected; });
                            passedData.matching_answers_json = JSON.stringify(matches);
                        } else {
                            const ansList = this.allAnswers[logId] || [];
                            passedData.selected_answers = ansList.filter(a => a.is_selected == 1).map(a => a.answer_id);
                        }

                        this.isSaving = true;
                        this.showErrorToast = false;
                        this.saveState = 'saving';

                        const failed = (err) => {
                            const delay = retryDelay('autosave:' + logId, retryAttempt + 1, err);
                            if (isRetryableStatus(err.status) && retries > 0) {
                                setTimeout(() => {
                                    this.performNetworkRequest('autosave', {
                                        ...params, retries: retries - 1, retryAttempt: retryAttempt + 1
                                    }).then(resolve);
                                }, delay);
                                return;
                            }
                            this.markUnsaved(logId, this.readServerMessage(err));
                            this.enterStorageDown(this.readServerMessage(err));
                            resolve();
                        };

                        protoPost(API + '/api/exam/autosave', 'ExamAutosaveRequest', 'ExamAutosaveResponse', passedData, FETCH_TIMEOUT_MS)
                            .then(async (r) => {
                                if (!r.ok) {
                                    const err = r;
                                    const errPayload = (err && err.responseJSON) || err;
                                    if (err.status === 403 && !params.sebRetried && isSebRetryableReason(errPayload) && await trySebSelfHeal(errPayload)) {
                                        this.performNetworkRequest('autosave', { ...params, sebRetried: true }).then(resolve);
                                        return;
                                    }
                                    if (err.status === 403 && window.__KIOSK_BUNDLE__) {
                                        const kr = errPayload && (errPayload.kiosk_reason || errPayload.reason);
                                        const hbAttempt = params.hbRetryAttempt || 0;
                                        if ((kr === 'no_heartbeat' || kr === 'stale_heartbeat') && hbAttempt < 5) {
                                            if (window.CommsBridge && typeof window.CommsBridge.startKiosk === 'function' && (window.CBT_EXAM_CONFIG?.hbToken || window.CBT_EXAM_CONFIG?.token)) {
                                                try { window.CommsBridge.startKiosk(String(window.CBT_EXAM_CONFIG.examId || '0'), String(window.CBT_EXAM_CONFIG.hbToken || window.CBT_EXAM_CONFIG.token)); } catch (e) {}
                                            }
                                            const delay = Math.min(5000, retryDelay('autosave-hb:' + logId, hbAttempt + 1, err));
                                            setTimeout(() => {
                                                this.performNetworkRequest('autosave', {
                                                    ...params, hbRetryAttempt: hbAttempt + 1
                                                }).then(resolve);
                                            }, delay);
                                            return;
                                        }
                                    }
                                    if (err.status === 401 || err.status === 403) {
                                         window.__antiCheat?.stop();
                                        this.isSaving = false;
                                        this.stopRealtime?.();
                                        window.__fullscreenConsent?.exit?.();
                                        const loginUrl = window.__KIOSK_BUNDLE__ ? 'login.html' : (API + '/login');
                                        const msg = (err.responseJSON && err.responseJSON.message) || 'Sesi Anda telah habis atau dihentikan.';
                                        Swal.fire('Sesi Berakhir', msg, 'error').then(() => {
                                            if (typeof logoutAndRedirect === 'function') logoutAndRedirect(loginUrl);
                                            else window.location.href = loginUrl;
                                        });
                                        resolve();
                                    } else {
                                        failed(err);
                                    }
                                    return;
                                }
                                const res = r.data;
                                updateCsrf(res);

                                if (res && (res.status === 'kicked' || res.action === 'logout')) {
                                     window.__antiCheat?.stop();
                                    this.isSaving = false;
                                    this.stopRealtime?.();
                                    window.__fullscreenConsent?.exit?.();
                                    const loginUrl = window.__KIOSK_BUNDLE__ ? 'login.html' : (API + '/login');
                                    if (res.status === 'kicked' && res.reason === 'locked') {
                                        if (res.access_request_token) window.__lastAccessRequestToken = res.access_request_token;
                                        if (res.attempt_id) window.__lastEjectedAttemptId = res.attempt_id;
                                        this.showEjected(res.message || 'Ujian Anda dihentikan oleh pengawas.', res.access_request_token, res.attempt_id);
                                        resolve();
                                        return;
                                    }
                                    Swal.fire('Informasi', res.message || 'Sesi Anda telah berakhir atau dihentikan.', 'info').then(() => {
                                        if (typeof logoutAndRedirect === 'function') logoutAndRedirect(loginUrl);
                                        else window.location.href = loginUrl;
                                    });
                                    resolve();
                                    return;
                                }
                                if (!res || res.status !== 'success') {
                                    failed({ status: 400, responseJSON: res });
                                    return;
                                }

                                this.isSaving = false;
                                if (this.pausedSaves) delete this.pausedSaves[logId];
                                this.syncRevision = (this.syncRevision || 0) + 1;
                                this.syncRetryStopped = false;
                                this.scheduleAutoSync();
                                this.markSaved(logId);
                                this.showSavedToast = true;
                                setTimeout(() => { this.showSavedToast = false; }, 2000);
                                resolve();
                            })
                            .catch(() => {
                                failed({ status: 0, responseJSON: null });
                            });
                    } else {
                        resolve();
                    }
                });
            },

            /* Status simpan menetap: 'failed' tidak pernah hilang sendiri selama
               masih ada jawaban yang belum tersimpan, supaya siswa tidak
               menyelesaikan ujian dengan mengira semuanya aman. */
            /* Pesan dari server kalau ada dan terbaca; kalau tidak, pesan bawaan.
               Saat nginx yang menjawab, badannya HTML, bukan JSON. */
            readServerMessage(err) {
                try {
                    const body = err && err.responseJSON;
                    if (body && typeof body.message === 'string' && body.message) {
                        return body.message;
                    }
                } catch (e) { /* badan bukan JSON */ }
                return 'Penyimpanan jawaban di server sedang tidak dapat dijangkau.';
            },

            /* Bekukan ujian di tempat. Sengaja TIDAK memindahkan halaman:
               sesi tersimpan di Redis, jadi kalau Redis yang tumbang siswa
               tidak akan bisa login kembali. Dengan tetap di halaman ini,
               jawaban di memori utuh sampai siswa mencoba simpan ulang. */
            enterStorageDown(message) {
                this.storageDownMsg = message || 'Penyimpanan jawaban di server sedang tidak dapat dijangkau.';
                this.isSaving = false;
                this.showErrorToast = false;

                this.storageDown = true;
                this.saveState = 'failed';
                if (this.syncTimeout) clearTimeout(this.syncTimeout);
            },

            async retryStorage() {
                if (!this.storageDown || this.storageRetrying) return;

                this.storageRetrying = true;
                let pending = Object.keys(this.unsavedIds);

                if (pending.length === 0) {
                    /* Denyutnya harus autosave, bukan auto-sync: auto-sync
                       menjawab 'success' walau penyiraman Redis ke MariaDB
                       gagal, jadi ia akan mencabut status beku tanpa satu pun
                       jawaban benar-benar tersimpan. Hanya autosave yang
                       fail-closed terhadap Redis. */
                    const current = this.currentQuestion ? this.qKey(this.currentQuestion) : null;
                    if (current) pending = [current];
                }

                try {
                    for (const id of pending) {
                        await this.enqueueRequest('autosave', { logId: isNaN(id) ? id : Number(id), retries: MAX_RETRIES, storageRecovery: true });
                        if (this.unsavedIds[id]) break;
                    }
                } finally {
                    this.storageRetrying = false;
                }
            },

            exitStorageDown() {
                if (!this.storageDown) return;

                this.storageDown = false;
                this.storageDownMsg = '';
                this.scheduleAutoSync();
            },

            markUnsaved(logId, message) {
                this.unsavedIds[logId] = true;
                this.unsavedCount = Object.keys(this.unsavedIds).length;
                this.saveErrorMsg = message || '';
                this.saveState = 'failed';
            },

            markSaved(logId) {
                if (this.unsavedIds[logId]) delete this.unsavedIds[logId];
                this.unsavedCount = Object.keys(this.unsavedIds).length;
                if (this.unsavedCount === 0) {
                    this.exitStorageDown();
                    this.saveErrorMsg = '';
                    this.saveState = 'saved';
                } else {
                    this.saveState = 'failed';
                }
            },

            saveAnswer(qIdToSave = null) {
                let logId = qIdToSave;
                if (!logId && this.currentQuestion) {
                    logId = this.qKey(this.currentQuestion);
                }
                if (!logId) return;

                this.scheduleAutoSync();
                this.queueAutosave(logId);
            },

            /* Peredam per-soal. Timer di-reset tiap perubahan, jadi burst tap
               hanya menghasilkan SATU request berisi state terakhir.
               Yang dibatasi adalah jumlah request, BUKAN perubahan jawaban:
               perubahan terakhir selalu ikut terkirim, sehingga pembatasan ini
               tidak akan pernah menghilangkan jawaban siswa. */
            queueAutosave(logId) {
                // Cadangan lokal ditulis segera (bukan ikut ditunda), agar
                // jawaban tetap ada walau aplikasi mati sebelum timer jalan.
                this.saveLocalBackup();
                this.noteAction();
                if (this.saveTimers[logId]) clearTimeout(this.saveTimers[logId]);
                this.saveTimers[logId] = setTimeout(() => {
                    delete this.saveTimers[logId];
                    this.enqueueRequest('autosave', { logId: logId, retries: 3 });
                }, AUTOSAVE_DEBOUNCE_MS);
            },

            /* Wajib dipanggil sebelum menyelesaikan ujian: timer yang masih
               menunggu belum masuk antrean, jadi tanpa flush ini jawaban
               terakhir bisa hilang justru karena debounce. */
            flushPendingSaves() {
                Object.keys(this.saveTimers).forEach((logId) => {
                    clearTimeout(this.saveTimers[logId]);
                    delete this.saveTimers[logId];
                    this.enqueueRequest('autosave', { logId: isNaN(logId) ? logId : Number(logId), retries: 3 });
                });
            },

            noteAction() {
                const now = Date.now();
                this.actionTimes = this.actionTimes.filter(t => now - t < RATE_WINDOW_MS);
                this.actionTimes.push(now);
                if (this.actionTimes.length > RATE_MAX_ACTIONS &&
                    now - this.lastRateToast > RATE_TOAST_COOLDOWN_MS) {
                    this.lastRateToast = now;
                    this.notifyRateLimited();
                }
            },

            notifyRateLimited() {
                const msg = 'Terlalu banyak aksi. Jawaban terakhir Anda tetap tersimpan.';
                try {
                    if (window.CommsBridge && typeof window.CommsBridge.toast === 'function') {
                        window.CommsBridge.toast(msg);
                        return;
                    }
                } catch (e) { /* di luar kiosk: pakai toast halaman */ }
                this.rateToastMsg = msg;
                this.showRateToast = true;
                setTimeout(() => { this.showRateToast = false; }, 3000);
            },

            saveLocalBackup() {
                if (!ATTEMPT_ID) return;
                const backupData = {
                    questions: this.questions.map(q => ({
                        question_id: q.question_id,
                        log_id: q.log_id,
                        question_type: q.question_type,
                        answer_text: q.answer_text || '',
                        is_flagged: q.is_flagged || false,
                        matchingPairs: q.matchingPairs ? q.matchingPairs.map(p => ({ left: p.left, selected: p.selected })) : null
                    })),
                    answers: this.allAnswers
                };
                localStorage.setItem("cbt_backup_attempt_" + ATTEMPT_ID, JSON.stringify(backupData));
            },

            restoreLocalBackup() {
                if (!ATTEMPT_ID) return;
                const raw = localStorage.getItem("cbt_backup_attempt_" + ATTEMPT_ID);
                if (!raw) return;
                try {
                    const backup = JSON.parse(raw);
                    if (backup && backup.questions && backup.answers) {
                        let needsSaveIds = [];

                        this.questions.forEach((q, idx) => {
                            const bq = backup.questions.find(x => String(this.qKey(x)) === String(this.qKey(q)));
                            if (!bq) return;

                            q.is_flagged = bq.is_flagged || q.is_flagged;

                            if (q.question_type == 3) {
                                if (bq.answer_text && (!q.answer_text || q.answer_text.trim() === '')) {
                                    q.answer_text = bq.answer_text;
                                    needsSaveIds.push(idx);
                                }
                            } else if (q.question_type == 4 || q.question_type == 5) {
                                let backupMatching = {};
                                bq.matchingPairs.forEach(p => { backupMatching[p.left] = p.selected; });

                                let changed = false;
                                q.matchingPairs.forEach(p => {
                                    if (backupMatching[p.left] && !p.selected) {
                                        p.selected = backupMatching[p.left];
                                        changed = true;
                                    }
                                });
                                if (changed) {
                                    needsSaveIds.push(idx);
                                }
                            } else {
                                const serverAnswers = this.allAnswers[this.qKey(q)] || [];
                                const backupAnswers = backup.answers[this.qKey(q)] || [];

                                let changed = false;
                                serverAnswers.forEach(sa => {
                                    const ba = backupAnswers.find(x => x.answer_id === sa.answer_id);
                                    if (ba && ba.is_selected == 1 && sa.is_selected == 0) {
                                        sa.is_selected = 1;
                                        changed = true;
                                    }
                                });
                                if (changed) {
                                    needsSaveIds.push(idx);
                                }
                            }
                        });

                        // Sequentially sync any unsaved offline answers back to the server
                        if (needsSaveIds.length > 0) {
                            let saveSequence = Promise.resolve();
                            needsSaveIds.forEach(idx => {
                                saveSequence = saveSequence.then(() => {
                                    return new Promise((resolve) => {
                                        const prevIndex = this.currentIndex;
                                        this.currentIndex = idx;
                                        this.saveAnswer();
                                        setTimeout(() => {
                                            this.currentIndex = prevIndex;
                                            resolve();
                                        }, 250);
                                    });
                                });
                            });
                        }
                    }
                } catch (e) {
                    console.error("Failed to restore local backup", e);
                }
            },

            countAnswered() {
                let count = 0;
                this.questions.forEach(q => {
                    if (q.question_type == 3) {
                        if (q.answer_text && q.answer_text.trim() !== '') count++;
                    } else if (q.question_type == 4 || q.question_type == 5) {
                        if (q.matchingPairs && q.matchingPairs.every(p => p.selected !== '')) count++;
                    } else {
                        if ((this.allAnswers[this.qKey(q)] || []).some(a => a.is_selected == 1)) count++;
                    }
                });
                return count;
            },
            countFlagged() {
                return this.questions.filter(q => q.is_flagged).length;
            },

            toggleFlag() {
                this.currentQuestion.is_flagged = !this.currentQuestion.is_flagged;
            },

            getGridButtonClass(idx) {
                const q = this.questions[idx];
                if (!q) return 'unanswered';
                
                let classes = [];
                if (q.is_flagged) {
                    classes.push('flagged');
                } else {
                    let answered = false;
                    if (q.question_type == 3) answered = (q.answer_text && q.answer_text.trim() !== '');
                    else if (q.question_type == 4 || q.question_type == 5) answered = (q.matchingPairs && q.matchingPairs.every(p => p.selected !== ''));
                    else answered = (this.allAnswers[this.qKey(q)] || []).some(a => a.is_selected == 1);
                    classes.push(answered ? 'answered' : 'unanswered');
                }
                
                if (idx === this.currentIndex) classes.push('current');
                return classes.join(' ');
            },

            async confirmFinish() {
                if (EXAM_CONFIG.allowNoanswer === 0 && this.countAnswered() < this.questions.length) {
                    new bootstrap.Modal(document.getElementById('unansweredRequiredModal')).show();
                    return;
                }

                if (this.activeQueue) {
                    try { await this.activeQueue; } catch(e) {}
                }

                this.isSaving = true;
                protoPost(API + '/api/exam/check-score', 'ExamCheckScoreRequest', 'ExamCheckScoreResponse', { attempt_id: ATTEMPT_ID }, FETCH_TIMEOUT_MS)
                .then((r) => {
                    this.isSaving = false;
                    const res = r.data || {};
                    if (r.ok && res.status === 'success' && res.score < EXAM_CONFIG.passingScore) {
                        new bootstrap.Modal(document.getElementById('warningFinishModal')).show();
                    } else {
                        new bootstrap.Modal(document.getElementById('finishModal')).show();
                    }
                })
                .catch(() => {
                    this.isSaving = false;
                    new bootstrap.Modal(document.getElementById('finishModal')).show();
                });
            },

            async forceSubmit() {
                const w1 = await Swal.fire({
                    title: 'Peringatan 1',
                    text: "Apakah Anda yakin ingin mengakhiri ujian?",
                    icon: 'warning', showCancelButton: true, confirmButtonText: 'Yakin', cancelButtonText: 'Batal'
                });
                if (!w1.isConfirmed) return;

                const w2 = await Swal.fire({
                    title: 'Peringatan 2',
                    text: "Anda masih memiliki waktu. Yakin ingin benar-benar menyerah?",
                    icon: 'warning', showCancelButton: true, confirmButtonText: 'Yakin Menyerah', cancelButtonText: 'Batal'
                });
                if (!w2.isConfirmed) return;

                const w3 = await Swal.fire({
                    title: 'Peringatan Terakhir',
                    text: "Ujian akan diakhiri secara permanen. Lanjutkan?",
                    icon: 'error', showCancelButton: true, confirmButtonText: 'Akhiri Ujian',
                    cancelButtonText: 'Batal', confirmButtonColor: '#d33'
                });
                if (w3.isConfirmed) {
                    document.querySelectorAll('.modal.show').forEach(m => {
                        bootstrap.Modal.getInstance(m)?.hide();
                    });
                    this.submitFinish();
                }
            },

            async submitFinish(sebRetried = false) {
                window.isSubmitting = true;
                setExamClientPhase('submitting');
                window.__fullscreenConsent?.exit?.();

                // URUTAN PENTING: dorong dulu simpanan yang masih tertahan timer
                // debounce ke antrean, BARU tunggu antreannya habis. Kebalikannya
                // akan mengirim "selesai" sementara jawaban terakhir belum naik.
                this.flushPendingSaves();

                if (this.activeQueue) {
                    try { await this.activeQueue; } catch(e) {}
                }

                if (this.storageDown || this.unsavedCount > 0) {
                    window.isSubmitting = false;
                    setExamClientPhase('active');
                    Swal.fire('Jawaban Belum Tersimpan', 'Coba simpan lagi dan panggil pengawas sebelum menyelesaikan ujian.', 'error');
                    return;
                }
                await waitForRetryCooldown();

                protoPost(API + '/api/exam/finish', 'ExamFinishRequest', 'ExamFinishResponse', {
                    test_id: EXAM_CONFIG.testId,
                    attempt_id: ATTEMPT_ID,
                }, FINISH_TIMEOUT_MS)
                .then((r) => {
                    if (!r.ok) throw r;
                    const res = r.data;
                    updateCsrf(res);
                    if (!res || typeof res !== 'object' || res.status !== 'success') {
                        this.isSaving = false;
                        window.isSubmitting = false;
                        setExamClientPhase('active');
                        const errMsg = (res && res.message) ? res.message : 'Gagal menyelesaikan ujian.';
                        Swal.fire('Error', errMsg, 'error');
                        return;
                    }
                    setExamClientPhase('post_submit_review');
                    try {
                        if (ATTEMPT_ID) {
                            localStorage.removeItem('cbt_backup_attempt_' + ATTEMPT_ID);
                            localStorage.removeItem('current_question_index_' + ATTEMPT_ID);
                        }
                    } catch (e) {}
                    // Simpan token supaya halaman hasil bisa meminta lepas kiosk
                    // nanti, saat siswa menekan tombol keluar.
                    try {
                        const wsToken = window.__examData ? (window.__examData.wsToken || '') : '';
                        if (wsToken) sessionStorage.setItem('cbt_kiosk_ws_token', wsToken);
                        sessionStorage.setItem('cbt_kiosk_exam_finished', '1');
                    } catch (e) {}

                    if (window.__KIOSK_BUNDLE__) {
                        // JANGAN langsung requestExit: kiosk akan lepas seketika dan
                        // siswa terlempar ke layar setup sebelum sempat melihat apa
                        // pun. Pelepasan kiosk sekarang dipicu tombol di results.html.
                        if (window.CommsBridge) window.CommsBridge.setExamActive(false);
                        window.location.href = 'results.html?test_id=' + EXAM_CONFIG.testId + '&finished=1';
                    } else if (window.CommsBridge) {
                        window.CommsBridge.requestExit(window.__examData ? (window.__examData.wsToken || '') : '');
                        if (res.redirect) {
                            window.location.href = res.redirect;
                        } else {
                            window.location.href = API + '/student/results/view/' + EXAM_CONFIG.testId;
                        }
                    } else if (res.redirect) {
                        window.location.href = res.redirect;
                    } else {
                        window.location.href = API + '/student/results/view/' + EXAM_CONFIG.testId;
                    }
                })
                .catch(async (err) => {
                    const errPayload = (err && err.responseJSON) || err;
                    if (err && err.status === 403 && !sebRetried && isSebRetryableReason(errPayload) && await trySebSelfHeal(errPayload)) {
                        return this.submitFinish(true);
                    }
                    this.isSaving = false;
                    window.isSubmitting = false;
                    setExamClientPhase('active');
                    const msg = (err.responseJSON && err.responseJSON.message) ? err.responseJSON.message : 'Gagal menyelesaikan ujian.';
                    Swal.fire('Error', msg, 'error');
                });
            }
        }));
    });

    // ═══ ANTI-CHEAT ENGINE (SERVER-AUTHORITATIVE) ═══
    (function() {
        let reportInFlight = false;
        let lastReportAt = -Infinity;
        let suspendInterval = null;
        // Read fresh configuration after static/bundle initialization.
        const getAC = window.getAC = function() { return (typeof EXAM_CONFIG !== 'undefined' && EXAM_CONFIG.antiCheat) || {}; };
        const enabled = () => getAC().enabled !== false || !!getAC().auto_submit_on_cheat;
        const isKioskApp = () => !!(window.__KIOSK_BUNDLE__ || window.CommsBridge);
        const isSebApp = () => !!(window.SafeExamBrowser || (typeof navigator !== 'undefined' && /\bSEB\/[0-9]/i.test(navigator.userAgent || '')));
        const isLockedBrowserApp = () => isKioskApp() || isSebApp();
        const getFullscreenElement = () => document.fullscreenElement || document.webkitFullscreenElement || document.msFullscreenElement || null;
        const getRequestFullscreenMethod = (el) => el ? (el.requestFullscreen || el.webkitRequestFullscreen || el.msRequestFullscreen || null) : null;

        function exitFullscreenCross() {
            const efs = document.exitFullscreen || document.webkitExitFullscreen || document.msExitFullscreen;
            if (!efs || !getFullscreenElement()) return Promise.resolve();
            try {
                const res = efs.call(document);
                return (res && typeof res.catch === 'function') ? res.catch(() => {}) : Promise.resolve(res);
            } catch (e) {
                return Promise.resolve();
            }
        }

        function requestFullscreenCross(el) {
            const target = el || document.documentElement;
            const rfs = getRequestFullscreenMethod(target);
            if (!rfs) return Promise.resolve(false);
            try {
                const res = rfs.call(target);
                if (res && typeof res.then === 'function') {
                    return res.then(() => {
                        if (getFullscreenElement()) return true;
                        return new Promise((resolve) => setTimeout(() => resolve(!!getFullscreenElement()), 80));
                    }).catch(() => false);
                }
                return new Promise((resolve) => setTimeout(() => resolve(!!getFullscreenElement()), 150));
            } catch (e) {
                return Promise.resolve(false);
            }
        }

        let consentOverlayOpen = false;
        let consentFlowPending = false;
        let fullscreenWaived = false;
        let fullscreenActivatedOnce = !!getFullscreenElement();
        let consentFallbackReason = 'denied';
        const isConsentBusy = () => consentOverlayOpen || consentFlowPending;
        const busy = () => reportInFlight || isSuspended || isLocked || !!window.isSubmitting || isConsentBusy();

        async function sendDeviceStatus(fullscreenStatus) {
            if (!ATTEMPT_ID || isLockedBrowserApp() || !fullscreenStatus) return null;
            try {
                const testIdVal = (typeof EXAM_CONFIG !== 'undefined' && EXAM_CONFIG.testId) ? EXAM_CONFIG.testId : 0;
                const timeoutCap = typeof FETCH_TIMEOUT_MS === 'number' ? Math.min(FETCH_TIMEOUT_MS, 5000) : 5000;
                const r = await protoPost(API + '/api/exam/device-status', 'ExamDeviceStatusRequest', 'ExamDeviceStatusResponse', {
                    attempt_id: ATTEMPT_ID,
                    test_id: testIdVal,
                    fullscreen_status: fullscreenStatus,
                }, timeoutCap);
                return r.data;
            } catch (err) {
                console.warn('Device status update failed:', err);
                return null;
            }
        }

        function showConsentOverlay(opts = {}) {
            if (isLockedBrowserApp() || !enabled() || isLocked || window.isSubmitting || isSuspended || fullscreenWaived) return false;
            if (getFullscreenElement()) {
                fullscreenActivatedOnce = true;
                consentOverlayOpen = false;
                return false;
            }
            const overlay = document.getElementById('fullscreenConsentOverlay');
            if (!overlay) return false;

            consentOverlayOpen = true;
            const supported = !!getRequestFullscreenMethod(document.documentElement);
            const enterBtn = document.getElementById('btnFsConsentEnter');
            const waiveBtn = document.getElementById('btnFsConsentWaive');
            const alertBox = document.getElementById('fsConsentAlert');

            if (!supported) {
                consentFallbackReason = 'unsupported';
                if (enterBtn) enterBtn.style.display = 'none';
                if (waiveBtn) waiveBtn.style.display = 'block';
                if (alertBox) {
                    alertBox.textContent = 'Perangkat/browser Anda (mis. Safari iPhone) tidak mendukung Layar Penuh penuh. Anda dapat melanjutkan tanpa layar penuh dan status perangkat akan dilaporkan ke pengawas.';
                    alertBox.style.display = 'block';
                }
            } else if (opts.denied) {
                consentFallbackReason = 'denied';
                if (enterBtn) {
                    enterBtn.style.display = 'block';
                    enterBtn.textContent = 'Coba Layar Penuh Lagi';
                }
                if (waiveBtn) waiveBtn.style.display = 'block';
                if (alertBox) {
                    alertBox.textContent = 'Permintaan layar penuh ditolak atau gagal. Anda dapat mencoba lagi atau melanjutkan tanpa layar penuh (dilaporkan ke pengawas).';
                    alertBox.style.display = 'block';
                }
            } else {
                consentFallbackReason = 'denied';
                if (enterBtn) {
                    enterBtn.style.display = 'block';
                    enterBtn.textContent = 'Aktifkan Layar Penuh & Lanjutkan';
                }
                if (waiveBtn) waiveBtn.style.display = 'none';
                if (alertBox) alertBox.style.display = 'none';
            }

            overlay.style.display = 'flex';
            return true;
        }

        async function handleEnterFullscreenClick() {
            if (!consentOverlayOpen || consentFlowPending) return;
            const overlay = document.getElementById('fullscreenConsentOverlay');
            const enterBtn = document.getElementById('btnFsConsentEnter');
            consentFlowPending = true;
            if (enterBtn) enterBtn.disabled = true;
            try {
                const entered = await requestFullscreenCross(document.documentElement);
                if (entered || getFullscreenElement()) {
                    fullscreenActivatedOnce = true;
                    fullscreenWaived = false;
                    consentOverlayOpen = false;
                    if (overlay) overlay.style.display = 'none';
                    await sendDeviceStatus('active');
                } else {
                    showConsentOverlay({ denied: true });
                }
            } finally {
                if (enterBtn) enterBtn.disabled = false;
                consentFlowPending = false;
            }
        }

        async function handleWaiveFullscreenClick() {
            if (consentFlowPending) return;
            const overlay = document.getElementById('fullscreenConsentOverlay');
            const waiveBtn = document.getElementById('btnFsConsentWaive');
            consentFlowPending = true;
            if (waiveBtn) waiveBtn.disabled = true;
            try {
                const statusToReport = consentFallbackReason === 'unsupported' ? 'unsupported' : 'denied';
                fullscreenWaived = true;
                fullscreenActivatedOnce = false;
                consentOverlayOpen = false;
                if (overlay) overlay.style.display = 'none';
                await sendDeviceStatus(statusToReport);
            } finally {
                if (waiveBtn) waiveBtn.disabled = false;
                consentFlowPending = false;
            }
        }

        function bindConsentButtons() {
            const enterBtn = document.getElementById('btnFsConsentEnter');
            const waiveBtn = document.getElementById('btnFsConsentWaive');
            if (enterBtn && enterBtn.addEventListener && !enterBtn.__boundFsConsent) {
                enterBtn.__boundFsConsent = true;
                enterBtn.addEventListener('click', handleEnterFullscreenClick);
            }
            if (waiveBtn && waiveBtn.addEventListener && !waiveBtn.__boundFsConsent) {
                waiveBtn.__boundFsConsent = true;
                waiveBtn.addEventListener('click', handleWaiveFullscreenClick);
            }
        }

        function maybePromptConsent() {
            bindConsentButtons();
            if (!examStarted) return false;
            return showConsentOverlay();
        }

        function onSuspendEnded() {
            if (isLockedBrowserApp() || fullscreenWaived || !enabled() || isLocked || window.isSubmitting) return false;
            if (fullscreenActivatedOnce && !getFullscreenElement()) {
                bindConsentButtons();
                return showConsentOverlay();
            }
            return false;
        }

        window.__fullscreenConsent = {
            getElement: getFullscreenElement,
            canRequest: () => !!getRequestFullscreenMethod(document.documentElement),
            request: requestFullscreenCross,
            exit: exitFullscreenCross,
            maybePrompt: maybePromptConsent,
            onSuspendEnd: onSuspendEnded,
            enterClick: handleEnterFullscreenClick,
            waiveClick: handleWaiveFullscreenClick,
            isActive: () => isConsentBusy(),
            isWaived: () => fullscreenWaived,
        };

        function stop() {
            isLocked = true;
            isSuspended = false;
            if (typeof setExamClientPhase === 'function') {
                setExamClientPhase('terminated');
            } else {
                examStarted = false;
                window.__examPhase = 'terminated';
            }
            consentOverlayOpen = false;
            consentFlowPending = false;
            clearInterval(suspendInterval);
            document.getElementById('suspendOverlay').style.display = 'none';
            const consentEl = document.getElementById('fullscreenConsentOverlay');
            if (consentEl) consentEl.style.display = 'none';
            document.getElementById('examContent').style.display = 'none';
        }

        function suspend(data) {
            isSuspended = true;
            consentOverlayOpen = false;
            const consentEl = document.getElementById('fullscreenConsentOverlay');
            if (consentEl) consentEl.style.display = 'none';
            document.getElementById('examContent').style.display = 'none';
            document.getElementById('suspendOverlay').style.display = 'flex';
            document.getElementById('strikeCount').innerText = data.current_strikes ?? data.strike ?? 0;
            document.getElementById('maxStrikes').innerText = data.max_strikes ?? getAC().max_strikes;
            let seconds = Math.max(1, Number(data.timer ?? getAC().suspend_timer ?? 30));
            const timer = document.getElementById('suspendTimerDisplay');
            timer.innerText = seconds;
            clearInterval(suspendInterval);
            suspendInterval = setInterval(function() {
                timer.innerText = --seconds;
                if (seconds <= 0) {
                    clearInterval(suspendInterval);
                    isSuspended = false;
                    document.getElementById('suspendOverlay').style.display = 'none';
                    document.getElementById('examContent').style.display = 'block';
                    onSuspendEnded();
                }
            }, 1000);
        }

        async function sendReport(type, detail) {
            // A violation changes a counter; retrying it can count the same incident twice.
            const r = await protoPost(API + '/api/exam/report-cheat', 'ExamReportCheatRequest', 'ExamReportCheatResponse', {
                attempt_id: ATTEMPT_ID,
                type: type,
                detail: detail,
            }, FETCH_TIMEOUT_MS);
            const data = r.data;
            if (!r.ok) {
                throw new Error((data && data.message) || 'Laporan pelanggaran belum dapat disimpan. Hubungi pengawas.');
            }
            return data;
        }

        async function reportCheat(type, detail) {
            if (!ATTEMPT_ID || !examStarted || !enabled() || busy()) return;
            const now = Date.now();
            if (now - lastReportAt < 2000) return;
            // Reserve the incident BEFORE exitFullscreen dispatches more events.
            lastReportAt = now;
            reportInFlight = true;
            exitFullscreenCross();
            try {
                const data = await sendReport(type, detail);
                if (isLocked || window.isSubmitting) return;
                if (typeof updateCsrf === 'function') updateCsrf(data);
                if (!data || data.status !== 'success') {
                    throw new Error(data?.message || 'Laporan pelanggaran belum dapat disimpan. Hubungi pengawas.');
                }
                if (type === 'fullscreen_exit' && document.getElementById('fullscreenConsentOverlay') && !isLockedBrowserApp() && !fullscreenWaived && (data.action === 'suspend' || data.action === 'none')) {
                    sendDeviceStatus('exited');
                }
                if (data.action === 'none') return;
                if (data.action === 'suspend') {
                    suspend(data);
                    return;
                }
                if (data.action === 'lock' || data.action === 'auto_submitted') {
                    stop();
                    window.isSubmitting = true;
                    const submitted = data.action === 'auto_submitted';
                    if (submitted) {
                        await Swal.fire({
                            title: 'Ujian Dikumpulkan Otomatis',
                            text: data.message,
                            icon: 'warning',
                            allowOutsideClick: false, allowEscapeKey: false,
                            confirmButtonText: 'Lihat Hasil Ujian'
                        });
                        window.location.href = data.redirect || API + '/student/dashboard';
                    } else {
                        if (data && data.access_request_token) window.__lastAccessRequestToken = data.access_request_token;
                        if (data && data.attempt_id) window.__lastEjectedAttemptId = data.attempt_id;
                        await promptUnbanOrRedirect('Ujian Dikunci', data.message, window.__KIOSK_BUNDLE__ ? 'login.html' : (API + '/login'), data && data.access_request_token);
                    }
                    return;
                }
                throw new Error('Respons laporan tidak dikenali. Hubungi pengawas.');
            } catch (err) {
                if (isLocked || window.isSubmitting) return;
                console.warn('Violation report failed:', err);
                await Swal.fire('Laporan Belum Terkirim', err.message || 'Hubungi pengawas untuk memeriksa koneksi.', 'warning');
            } finally {
                reportInFlight = false;
            }
        }

        window.__antiCheat = { isBusy: busy, stop, report: reportCheat };
        document.addEventListener('visibilitychange', function() {
            if (document.hidden) reportCheat('tab_switch');
        });
        window.addEventListener('blur', function() { reportCheat('tab_switch'); });

        // BROWSER INTEGRITY: stale event timestamps do not prove suppression.
        // Heuristics share the incident guard and the server's normal counter.
        let integrityReported = false;
        let expectedScreenW = 0, expectedScreenH = 0;
        let lastFrame = 0, frameDeltas = [], slowChecks = 0;

        function onFullscreenChange() {
            const fsEl = getFullscreenElement();
            if (fsEl) {
                expectedScreenW = screen.width;
                expectedScreenH = screen.height;
                fullscreenActivatedOnce = true;
                if (consentOverlayOpen && !isLockedBrowserApp()) {
                    consentOverlayOpen = false;
                    const ov = document.getElementById('fullscreenConsentOverlay');
                    if (ov) ov.style.display = 'none';
                    sendDeviceStatus('active');
                }
                return;
            }
            if (isLockedBrowserApp() || fullscreenWaived || isConsentBusy()) return;
            reportCheat('fullscreen_exit');
        }
        document.addEventListener('fullscreenchange', onFullscreenChange);
        document.addEventListener('webkitfullscreenchange', onFullscreenChange);

        function frame(timestamp) {
            if (busy() || document.hidden || !document.hasFocus() || !enabled()) {
                lastFrame = 0;
                frameDeltas = [];
                slowChecks = 0;
            } else {
                if (lastFrame > 0) frameDeltas.push(timestamp - lastFrame);
                if (frameDeltas.length > 30) frameDeltas.shift();
                lastFrame = timestamp;
            }
            if (!isLocked && !window.isSubmitting) requestAnimationFrame(frame);
        }
        requestAnimationFrame(frame);
        setInterval(function() {
            if (integrityReported || !examStarted || busy() || !enabled() || document.hidden || !document.hasFocus()) return;
            let detail = '';
            if (!fullscreenWaived && getFullscreenElement() && expectedScreenW > 0
                && (Math.abs(window.innerWidth - expectedScreenW) > 100 || Math.abs(window.innerHeight - expectedScreenH) > 100)) {
                detail = 'dimension_mismatch';
            }
            if (frameDeltas.length >= 10) {
                const average = frameDeltas.reduce((sum, delta) => sum + delta, 0) / frameDeltas.length;
                slowChecks = average > 200 ? slowChecks + 1 : 0;
                if (slowChecks >= 3) detail = 'raf_timing_anomaly';
            }
            if (detail && Date.now() - lastReportAt >= 2000) {
                integrityReported = true;
                reportCheat('modified_browser', detail);
            }
        }, 10000);
    })();

    // ═══ BOOT ═══
    document.addEventListener('DOMContentLoaded', function() {
        initExam();

        const lightbox = document.getElementById('imageLightbox');
        const lightboxImg = document.getElementById('imageLightboxImg');
        
        const qContainer = document.querySelector('.question-container');
        if (qContainer) {
            qContainer.addEventListener('click', function(e) {
                if (e.target.tagName === 'IMG') {
                    lightboxImg.src = e.target.src;
                    lightbox.classList.add('active');
                }
            });
        }
        
        lightbox.addEventListener('click', function(e) {
            if (e.target !== lightboxImg) {
                lightbox.classList.remove('active');
                lightboxImg.src = '';
            }
        });
    });
// Penanda bahwa app logic sudah dieksekusi penuh. Fallback renderer
// mengeceknya via assetsReady(): kalau app.js hang (bukan error),
// fallback tetap bisa mengambil alih setelah window waktu lewat.
window.__appReady = true;
