<?= view('bundle/_head', ['pageTitle' => 'Ujian', 'assetVersion' => $assetVersion, 'baseUrl' => $baseUrl, 'school' => $school]) ?>
<body class="k-bundle k-exam noselect">

<div id="loading-screen" class="loading-screen">
    <div class="k-card cbt-skel-stack" style="width:min(540px,92vw);text-align:left;" role="status" aria-label="Menyiapkan ruang ujian">
        <span class="cbt-skel cbt-skel-line is-sm" style="width:32%;"></span>
        <span class="cbt-skel cbt-skel-line is-lg" style="width:70%;"></span>
        <span class="cbt-skel cbt-skel-block" style="height:88px;"></span>
        <span class="cbt-skel cbt-skel-line" style="width:88%;"></span>
        <span class="cbt-skel cbt-skel-line" style="width:80%;"></span>
        <p class="k-muted" style="margin:6px 0 0;font-size:0.88rem;">Memuat soal dan jawaban yang tersimpan…</p>
    </div>
</div>

<!-- LAYAR PERSIAPAN UJIAN
     Disamakan isinya dengan student/exam/prepare di web: durasi, batas lulus,
     pengulangan, petunjuk dari guru, peringatan auto-submit, dan token bila
     ujian memakainya. Sebelumnya kiosk melompat langsung ke soal, jadi siswa
     tidak pernah melihat petunjuk apa pun. -->
<div id="prepareScreen" class="loading-screen" style="display:none">
    <div class="k-prepare-wrap">
        <div class="k-prep-brand"><?= esc($school['name']) ?></div>
        <section class="k-prepare-card" aria-labelledby="prepName">
            <div class="k-prepare-heading">
                <p>Sebelum mulai</p>
                <h1 id="prepName">Persiapan ujian</h1>
            </div>
            <div class="k-prepare-body">
                <div id="prepFacts" class="k-prep-facts"></div>

                <h3 style="margin:0 0 8px;font-size:1rem">Petunjuk Ujian</h3>
                <div id="prepDesc"></div>

                <div id="prepCheatWarn" class="alert k-error" style="display:none;margin-top:16px">
                    <strong>Auto-submit aktif.</strong> Ujian langsung dikumpulkan
                    jika Anda terdeteksi keluar dari halaman ujian, walau hanya sekali.
                </div>

                <form id="gateForm" autocomplete="off" style="margin-top:18px">
                    <div id="prepPasswordBox" style="display:none">
                        <label for="gatePassword" style="display:block;font-weight:600;margin-bottom:6px">Token Ujian</label>
                        <input id="gatePassword" class="form-control" type="password" inputmode="text"
                               placeholder="Ketik token ujian..." autocomplete="off" autocapitalize="none"
                               spellcheck="false">
                        <label class="k-token-reveal">
                            <input id="gateReveal" type="checkbox" class="form-check-input"> Tampilkan token
                        </label>
                        <div class="k-token-help">
                            Tanyakan kepada pengawas bila Anda belum menerima tokennya.
                        </div>
                    </div>

                    <div id="gateError" class="alert k-error" role="alert" style="display:none;margin-top:14px"></div>

                    <div class="k-gate-actions">
                        <button id="gateSubmit" class="btn btn-primary" type="submit">Mulai ujian</button>
                        <button id="gateBack" class="btn btn-light" type="button">Kembali ke daftar ujian</button>
                    </div>
                </form>
            </div>
        </section>
    </div>
</div>

<!-- Image Lightbox Overlay -->
<div class="image-lightbox" id="imageLightbox">
    <button type="button" class="image-lightbox-close" id="imageLightboxClose" aria-label="Tutup gambar">&times;</button>
    <img src="" id="imageLightboxImg" alt="Preview">
</div>

<!-- Suspend Overlay (Anti-Cheat) -->
<div class="suspend-overlay" id="suspendOverlay" style="display:none;">
    <img src="" alt="Warning Logo" id="antiCheatLogoImg" style="max-height:120px;display:none;margin-bottom:16px">
    <div class="k-suspend-symbol" aria-hidden="true">
        <svg class="k-svg-icon k-svg-icon--lg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
    </div>
    <h2 id="antiCheatTitle">Peringatan Kecurangan!</h2>
    <p id="antiCheatMessage" style="font-size:16px;max-width:600px;padding:0 16px;margin-bottom:16px">Sistem mendeteksi Anda meninggalkan halaman ujian.</p>
    <div style="margin-bottom:16px">
        <span id="suspendTimerDisplay" style="font-size:5rem;font-weight:700;">30</span>
    </div>
    <p style="margin-bottom:8px;color:var(--color-warning)">Pelanggaran: <span id="strikeCount" style="font-weight:700">1</span> / <span id="maxStrikes" style="font-weight:700">2</span></p>
</div>

<!-- Overlay Dikeluarkan Pengawas -->
<div id="ejectedOverlay" style="display:none">
    <div class="k-ejected-card">
        <div class="k-ejected-symbol" aria-hidden="true">
            <svg class="k-svg-icon k-svg-icon--lg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/></svg>
        </div>
        <h2>DIKELUARKAN</h2>
        <p id="ejectedMessage" class="k-ejected-msg"></p>
        <p class="k-ejected-hint">
            Perangkat ini masih terkunci. Serahkan kepada pengawas untuk membukanya atau ajukan permohonan buka blokir di bawah.
        </p>
        <div>
            <button type="button" id="btnEjectedReqUnban" class="k-btn k-btn--danger" onclick="window.submitEjectedUnbanRequest && window.submitEjectedUnbanRequest()">
                <svg class="k-svg-icon k-svg-icon--sm" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M11 1a2 2 0 0 0-2 2v4a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2h5V3a3 3 0 0 1 6 0v4a.5.5 0 0 1-1 0V3a2 2 0 0 0-2-2M3 8a1 1 0 0 0-1 1v5a1 1 0 0 0 1 1h6a1 1 0 0 0 1-1V9a1 1 0 0 0-1-1z"/></svg>
                <span>Ajukan Request Unban ke Pengawas</span>
            </button>
            <div id="ejectedReqStatus" class="k-note k-ejected-status"></div>
        </div>
    </div>
</div>

<script>
    // Tunda start Alpine sampai config ujian siap (EXAM_CONFIG wajib ada saat
    // komponen x-data dibuat — fetch init bisa lebih lambat dari DOM ready).
    window.deferLoadingAlpine = function (startAlpine) {
        if (window.__configReady) startAlpine();
        else window.__alpineReady = startAlpine;
    };

    var base = window.KIOSK_BASE_URL;
    var params = new URLSearchParams(window.location.search);
    var testId = params.get('test_id') || '';
    // Preparation can receive clicks before init resolves. The shared fullscreen
    // listener reads this object; server configuration replaces it before starting.
    window.EXAM_CONFIG = { apiBaseUrl: base, antiCheat: { enabled: false } };

    window.__bundleConfigPromise = (function () {
        window.showKioskEjected = function (message, accessToken, attemptId) {
            if (window.CommsBridge && typeof window.CommsBridge.setExamActive === 'function') {
                try { window.CommsBridge.setExamActive(false); } catch (e) {}
            }
            if (accessToken) window.__lastAccessRequestToken = accessToken;
            if (attemptId) window.__lastEjectedAttemptId = attemptId;
            var ls = document.getElementById('loading-screen');
            if (ls) ls.style.display = 'none';
            var gate = document.getElementById('prepareScreen');
            if (gate) gate.style.display = 'none';
            var content = document.getElementById('examContent');
            if (content) content.style.display = 'none';
            var el = document.getElementById('ejectedOverlay');
            var msg = document.getElementById('ejectedMessage');
            if (msg) msg.textContent = message || 'Ujian Anda dihentikan oleh pengawas.';
            if (el) el.style.display = 'flex';
        };

        var ejectedPollTimer = null;
        window.submitEjectedUnbanRequest = function () {
            var btn = document.getElementById('btnEjectedReqUnban');
            var st = document.getElementById('ejectedReqStatus');
            if (!btn || !st) return;
            btn.disabled = true;
            btn.textContent = 'Mengirim permintaan…';
            var attId = (window.EXAM_CONFIG && window.EXAM_CONFIG.attemptId)
                ? window.EXAM_CONFIG.attemptId
                : (window.__lastEjectedAttemptId || 0);
            var token = window.__lastAccessRequestToken || '';

            fetch(base + '/auth/access-request', {
                method: 'POST',
                credentials: 'include',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'kiosk-bundle'
                },
                body: 'request_type=unban&attempt_id=' + encodeURIComponent(attId)
                    + '&access_request_token=' + encodeURIComponent(token)
            })
            .then(function (r) {
                return r.json().catch(function () { return null; }).then(function (j) {
                    return { status: r.status, body: j };
                });
            })
            .then(function (resp) {
                var res = resp && resp.body;
                st.style.display = 'block';
                if (res && res.status === 'already_resolved') {
                    st.style.background = '#dcfce7';
                    st.style.color = '#15803d';
                    st.textContent = res.message;
                    window.isSubmitting = true;
                    setTimeout(function () { window.location.reload(); }, 1200);
                    return;
                }
                if (res && res.status === 'not_required') {
                    st.style.background = '#fef3c7';
                    st.style.color = '#92400e';
                    st.textContent = res.message;
                    btn.disabled = false;
                    btn.textContent = 'Ajukan Request Unban ke Pengawas';
                    return;
                }
                if (res && res.status === 'success') {
                    st.style.background = '#eff6ff';
                    st.style.color = '#1e40af';
                    st.textContent = res.message;
                    btn.textContent = 'Menunggu Persetujuan Pengawas…';
                    if (res.request && res.request.id && res.request.poll_token) {
                        if (ejectedPollTimer) clearInterval(ejectedPollTimer);
                        var reqPollToken = res.request.poll_token;
                        ejectedPollTimer = setInterval(function () {
                            fetch(base + '/auth/access-request-status?request_id=' + encodeURIComponent(res.request.id) + '&poll_token=' + encodeURIComponent(reqPollToken), {
                                credentials: 'include',
                                headers: { 'Accept': 'application/json', 'X-Requested-With': 'kiosk-bundle' }
                            })
                            .then(function (r2) {
                                if (r2.status === 403 || r2.status === 404) {
                                    clearInterval(ejectedPollTimer);
                                    return null;
                                }
                                return r2.json().catch(function () { return null; });
                            })
                            .then(function (d) {
                                if (!d || d.status !== 'success') return;
                                if (d.request_status === 'approved' || d.request_status === 'superseded') {
                                    clearInterval(ejectedPollTimer);
                                    st.style.background = '#dcfce7';
                                    st.style.color = '#15803d';
                                    st.textContent = d.message || 'Disetujui! Memuat ulang ruang ujian…';
                                    window.isSubmitting = true;
                                    setTimeout(function () { window.location.reload(); }, 1200);
                                } else if (d.request_status === 'rejected') {
                                    clearInterval(ejectedPollTimer);
                                    st.style.background = '#fee2e2';
                                    st.style.color = '#b91c1c';
                                    st.textContent = d.message || 'Permintaan ditolak oleh Pengawas.';
                                }
                            })
                            .catch(function () {});
                        }, 4000);
                    }
                } else {
                    st.style.background = '#fee2e2';
                    st.style.color = '#b91c1c';
                    st.textContent = (res && res.message) || ('Gagal mengirim permintaan (HTTP ' + (resp ? resp.status : 'error') + ').');
                    btn.disabled = false;
                    btn.textContent = 'Ajukan Request Unban ke Pengawas';
                }
            })
            .catch(function () {
                st.style.display = 'block';
                st.style.background = '#fee2e2';
                st.style.color = '#b91c1c';
                st.textContent = 'Gagal terhubung ke server.';
                btn.disabled = false;
                btn.textContent = 'Ajukan Request Unban ke Pengawas';
            });
        };

        var ready = function (j) {
            if (!j || typeof j !== 'object') { throw new Error('Gagal memuat soal'); }
            // Attempt yang sudah dikunci pengawas: tampilkan layar dikeluarkan,
            // bukan pesan error biasa -- dan jangan pernah menavigasi keluar bundle.
            if (j.status !== 'success' && j.reason === 'ejected') {
                window.showKioskEjected(j.message, j.access_request_token || '', j.attempt_id || 0);
                return false;
            }
            if (j.status !== 'success') { throw new Error(j.message || 'Gagal memuat soal'); }
            if (!j.test) { throw new Error('Respon init tidak valid.'); }
            if (j.app_config && typeof j.app_config === 'object') {
                window.APP_CONFIG = Object.assign(window.APP_CONFIG || {}, j.app_config);
            }
            var antiCheatCfg = j.anti_cheat ? Object.assign({}, j.anti_cheat) : null;
            if (antiCheatCfg && antiCheatCfg.auto_submit_on_cheat === undefined && j.test) {
                antiCheatCfg.auto_submit_on_cheat = !!(j.test.auto_submit_on_cheat);
            } else if (!antiCheatCfg && j.test && j.test.auto_submit_on_cheat) {
                antiCheatCfg = { enabled: false, auto_submit_on_cheat: true };
            }
            // mapping penuh — kunci persis yang dibaca exam-app.js
            // (kontrak lihat static_exam_template.php :200-221):
            window.EXAM_CONFIG = {
                testId: j.test.id,
                testName: j.test.name,
                durationMinutes: j.test.duration_minutes,
                passingScore: j.test.passing_score,
                maxScore: j.test.max_score,
                showMenu: j.test.show_menu,
                allowNoanswer: j.test.allow_noanswer,
                autoLogoutOnTimeout: j.test.auto_logout_on_timeout,
                autoSubmitOnCheat: !!(j.test && j.test.auto_submit_on_cheat),
                hasPassword: false,
                antiCheat: antiCheatCfg || {},
                apiBaseUrl: base,
                appBaseUrl: base,
                questionsData: j.questions || [],
                answersData: j.answers || {},
                wsUrl: j.ws_url || window.KIOSK_WS_URL || '',
                csrfName: j.csrf_name,
                csrfToken: j.csrf_token,
                attemptId: j.attempt_id,
                studentName: j.user ? (((j.user.firstname || '') + ' ' + (j.user.lastname || '')).trim()) : '',
                beginTimeMs: j.test.begin_time_ms,
                startedAtMs: j.test.started_at_ms || null,
                endTimeMs: j.test.end_time_ms || null,
                serverNowMs: j.test.server_now_ms,
                // Dipakai modeDriftTarget() di exam-app.js: bundle merender mode
                // normal maupun static, jadi ia hanya boleh memuat ulang halaman
                // kalau mode ujian benar-benar BERUBAH di tengah pengerjaan.
                examMode: j.test.exam_mode
            };
            window.questionsData = window.EXAM_CONFIG.questionsData;
            window.answersData = window.EXAM_CONFIG.answersData;
            window.CBT_EXAM_CONFIG = {
                examId: String(j.test.id),
                token: j.ws_token || '',
                hbToken: j.hb_token || j.ws_token || ''
            };
            window.__bundleCsrf = { csrf_name: j.csrf_name, csrf_token: j.csrf_token };
            window.__examData = {
                questions: window.EXAM_CONFIG.questionsData,
                answers: window.EXAM_CONFIG.answersData,
                attemptId: j.attempt_id,
                studentName: window.EXAM_CONFIG.studentName,
                beginTimeMs: j.test.begin_time_ms,
                startedAtMs: j.test.started_at_ms || null,
                endTimeMs: j.test.end_time_ms || null,
                timeOffset: (j.test.server_now_ms || Date.now()) - Date.now(),
                antiCheat: antiCheatCfg,
                user: j.user || null,
                wsToken: j.ws_token || null,
                hbToken: j.hb_token || j.ws_token || null
            };
            try {
                sessionStorage.removeItem('cbt_kiosk_exam_finished');
                if (j.ws_token) {
                    sessionStorage.setItem('cbt_kiosk_ws_token', String(j.ws_token));
                }
            } catch (e) {}
            try {
                if (window.CommsBridge && typeof window.CommsBridge.startKiosk === 'function') {
                    window.CommsBridge.startKiosk(String(j.test.id), j.hb_token || j.ws_token || '');
                }
                if (window.CommsBridge && typeof window.CommsBridge.setExamActive === 'function') {
                    window.CommsBridge.setExamActive(true);
                }
            } catch (e) {}
            window.dispatchEvent(new Event('kiosk_config_ready'));
            var ls = document.getElementById('loading-screen');
            if (ls) ls.style.display = 'none';
            window.__configReady = true;
            if (window.__alpineReady) window.__alpineReady();
            return true;
        };
        // exam/start menolak kalau token ujian salah. Server tetap yang menilai;
        // gerbang di bawah cuma jalan untuk mengetik dan menampilkan pesannya.
        var readKioskDeviceId = function () {
            try {
                if (window.CommsBridge && typeof window.CommsBridge.getDeviceId === 'function') {
                    return window.CommsBridge.getDeviceId() || '';
                }
            } catch (e) {}
            return '';
        };

        var fetchJsonWithSimpleFallback = function (url, primaryOpts, fallbackOpts) {
            return fetch(url, primaryOpts).catch(function (err) {
                if (!fallbackOpts) throw err;
                return fetch(url, fallbackOpts);
            }).then(function (r) {
                return r.json().then(function (j) {
                    if (r && r.status === 401 && j && typeof j === 'object' && !j.action) {
                        j.action = 'logout';
                    }
                    return j;
                });
            });
        };

        var startAttempt = function (password) {
            var body = 'test_id=' + encodeURIComponent(testId);
            if (password) body += '&password=' + encodeURIComponent(password);
            var devId = readKioskDeviceId();
            if (devId) body += '&device_id=' + encodeURIComponent(devId);
            var startHeaders = {
                'Accept': 'application/json',
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'kiosk-bundle'
            };
            if (devId) startHeaders['X-Kiosk-Device-Id'] = devId;
            return fetchJsonWithSimpleFallback(
                base + '/api/exam/start',
                {
                    method: 'POST',
                    credentials: 'include',
                    headers: startHeaders,
                    body: body
                },
                {
                    method: 'POST',
                    credentials: 'include',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/x-www-form-urlencoded'
                    },
                    body: body
                }
            );
        };

        var fact = function (label, value) {
            var box = document.createElement('div');
            box.className = 'k-prep-fact';
            var v = document.createElement('div');
            v.className = 'k-prep-fact__value';
            v.textContent = value;
            var l = document.createElement('div');
            l.className = 'k-prep-fact__label';
            l.textContent = label;
            box.appendChild(v);
            box.appendChild(l);
            return box;
        };

        var showGate = function (info) {
            var gate = document.getElementById('prepareScreen');
            var ls = document.getElementById('loading-screen');
            var input = document.getElementById('gatePassword');
            var errorBox = document.getElementById('gateError');
            var submit = document.getElementById('gateSubmit');
            var t = (info && info.test) || {};
            var needPassword = !!(info && info.password_required);

            if (ls) ls.style.display = 'none';
            document.getElementById('prepName').textContent = t.name || info.test_name || 'Persiapan Ujian';

            var facts = document.getElementById('prepFacts');
            facts.appendChild(fact('Durasi', t.duration_minutes > 0 ? t.duration_minutes + ' menit' : 'Tanpa batas'));
            facts.appendChild(fact('Batas lulus', (t.passing_score || 0) + ' / ' + (t.max_score || 0)));
            facts.appendChild(fact('Pengulangan', t.is_repeatable ? 'Diizinkan' : 'Satu kali'));

            // Petunjuk ditulis guru lewat editor, jadi memang boleh markup —
            // sama seperti halaman prepare di web.
            document.getElementById('prepDesc').innerHTML =
                (t.description && String(t.description).trim() !== '')
                    ? t.description
                    : '<p style="margin:0">Tidak ada petunjuk khusus untuk ujian ini.</p>';

            if (t.auto_submit_on_cheat) {
                document.getElementById('prepCheatWarn').style.display = 'block';
            }

            if (needPassword) {
                document.getElementById('prepPasswordBox').style.display = 'block';
                input.required = true;
            }

            gate.style.display = 'flex';
            gate.scrollTop = 0;

            document.getElementById('gateReveal').addEventListener('change', function () {
                input.type = this.checked ? 'text' : 'password';
            });
            document.getElementById('gateBack').addEventListener('click', function () {
                window.location.href = 'dashboard.html';
            });

            return new Promise(function (resolve) {
                document.getElementById('gateForm').addEventListener('submit', function (e) {
                    e.preventDefault();
                    var value = needPassword ? input.value.trim() : '';
                    if (needPassword && !value) {
                        errorBox.textContent = 'Token ujian wajib diisi.';
                        errorBox.style.display = 'block';
                        return;
                    }

                    submit.disabled = true;
                    submit.textContent = 'Mempersiapkan soal...';
                    errorBox.style.display = 'none';

                    startAttempt(value).then(function (res) {
                        if (res.status !== 'success') {
                            submit.disabled = false;
                            submit.textContent = 'Mulai Ujian';
                            errorBox.textContent = res.message || 'Ujian tidak dapat dimulai.';
                            errorBox.style.display = 'block';
                            if (needPassword) input.select();
                            return;
                        }
                        gate.style.display = 'none';
                        if (ls) ls.style.display = 'flex';
                        resolve(init());
                    }).catch(function () {
                        submit.disabled = false;
                        submit.textContent = 'Mulai Ujian';
                        errorBox.textContent = 'Tidak dapat menghubungi server. Coba lagi.';
                        errorBox.style.display = 'block';
                    });
                });
            });
        };

        var init = function () {
            var devId = readKioskDeviceId();
            var initUrl = base + '/api/exam/init?test_id=' + encodeURIComponent(testId);
            var initHeaders = {
                'Accept': 'application/json',
                'X-Requested-With': 'kiosk-bundle'
            };
            if (devId) {
                initUrl += '&device_id=' + encodeURIComponent(devId);
                initHeaders['X-Kiosk-Device-Id'] = devId;
            }
            return fetchJsonWithSimpleFallback(
                initUrl,
                { credentials: 'include', headers: initHeaders },
                { credentials: 'include', headers: { 'Accept': 'application/json' } }
            )
                .then(function (j) {
                    if (j && j.status === 'need_prepare') {
                        // Layar persiapan SELALU tampil, bukan cuma untuk ujian
                        // bertoken: sebelumnya kiosk melompat langsung ke soal
                        // sehingga petunjuk ujian dari guru tidak pernah terbaca.
                        return showGate(j);
                    }
                    if (j && j.status === 'error' && j.action === 'logout') { window.location.href = 'login.html'; return null; }
                    return ready(j);
                });
        };
        return init();
    })();

    // Layar galat WAJIB punya tombol kembali. Tanpa ini siswa yang membuka
    // ujian di luar jendela waktunya terjebak: pesan galat muncul, tombol back
    // diblokir kiosk, dan tidak ada jalan ke mana pun.
    window.__bundleConfigPromise.catch(function (e) {
        var ls = document.getElementById('loading-screen');
        if (!ls) return;
        ls.innerHTML = '';

        var rawMsg = (e && e.message) ? String(e.message) : '';
        var displayMsg = /failed to fetch|networkerror|load failed/i.test(rawMsg)
            ? 'Gagal terhubung ke server ujian (' + rawMsg + '). Periksa koneksi jaringan atau server lalu coba muat ulang.'
            : (rawMsg || 'Gagal memuat soal.');

        var msg = document.createElement('p');
        msg.style.cssText = 'margin:0 24px 20px;text-align:center;font-size:16px;max-width:420px';
        msg.textContent = displayMsg;
        ls.appendChild(msg);

        var retryBtn = document.createElement('button');
        retryBtn.type = 'button';
        retryBtn.className = 'btn btn-outline-primary';
        retryBtn.style.cssText = 'min-width:220px;margin-bottom:10px';
        retryBtn.textContent = 'Muat Ulang / Coba Lagi';
        retryBtn.onclick = function () { window.location.reload(); };
        ls.appendChild(retryBtn);

        var back = document.createElement('button');
        back.type = 'button';
        back.className = 'btn btn-primary';
        back.style.cssText = 'min-width:220px';
        back.textContent = 'Kembali ke Daftar Ujian';
        back.onclick = function () { window.location.href = 'dashboard.html'; };
        ls.appendChild(back);
    });

    function openQuestionGrid() {
        var el = document.getElementById('questionGridSheet');
        var back = document.getElementById('questionGridBackdrop');
        if (el) { el.style.display = ''; el.classList.add('show'); }
        if (back) back.style.display = 'block';
    }
    function closeQuestionGrid() {
        var el = document.getElementById('questionGridSheet');
        var back = document.getElementById('questionGridBackdrop');
        if (el) { el.classList.remove('show'); el.style.display = 'none'; }
        if (back) back.style.display = 'none';
    }
    window.closeBundleModal = function (id) {
        var el = document.getElementById(id);
        if (el) { el.style.display = 'none'; }
    };
</script>

<!-- EXAM CONTENT -->
<div id="examContent" style="display:none;" x-data="examApp()" x-show="ready">
    <div class="offline-overlay" x-show="storageDown" style="display:none;z-index:100000;" role="alert">
        <div class="k-state-card">
            <div class="k-state-symbol k-state-symbol--danger" aria-hidden="true">
                <svg class="k-svg-icon k-svg-icon--lg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            </div>
            <h3 class="fw-bold mb-3">Gagal Menyimpan Jawaban</h3>
            <p x-text="storageDownMsg"></p>
            <p>Pengiriman otomatis sudah berhenti. Jawaban tetap ada di perangkat ini. Jangan tutup atau muat ulang halaman; panggil pengawas.</p>
            <button type="button" class="btn btn-primary" :disabled="storageRetrying" @click="retryStorage()"
                x-text="storageRetrying ? 'Mencoba menyimpan…' : 'Coba Simpan Lagi'"></button>
        </div>
    </div>
    <!-- Network state continues to be controlled by the shared exam renderer. -->
    <div class="offline-overlay" x-show="isOffline" style="display:none" role="alert">
        <div class="k-state-card">
            <div class="k-state-symbol k-state-symbol--warn" aria-hidden="true">
                <svg class="k-svg-icon k-svg-icon--lg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="1" y1="1" x2="23" y2="23"/><path d="M16.72 11.06A10.94 10.94 0 0 1 19 12.55"/><path d="M5 12.55a10.94 10.94 0 0 1 5.17-2.39"/><path d="M10.71 5.05A16 16 0 0 1 22.58 9"/><path d="M1.42 9a15.91 15.91 0 0 1 4.7-2.88"/><path d="M8.53 16.11a6 6 0 0 1 6.95 0"/><line x1="12" y1="20" x2="12.01" y2="20"/></svg>
            </div>
            <h3>Koneksi terputus</h3>
            <p>Ujian berhenti sementara. Sambungkan kembali perangkat ke jaringan sekolah untuk melanjutkan.</p>
            <div class="k-state-tip">
                <strong>Tetap di halaman ini</strong>
                Jawaban dicadangkan di perangkat. Tunggu konfirmasi penyimpanan setelah koneksi kembali.
            </div>
        </div>
    </div>

    <div class="exam-layout">
    <div class="exam-main">

        <!-- Kepala menempel: topbar dan progress digabung dalam satu wadah
             sticky. Sebelumnya progress-wrapper memakai top:61px, angka mati
             yang menebak tinggi topbar -- begitu nama ujian membungkus dua
             baris atau poni perangkat menambah padding, batangnya menimpa soal. -->
        <div class="exam-stickyhead">
        <div class="exam-topbar">
            <?php if ($school['logo'] !== ''): ?>
                <img class="exam-topbar__logo" src="<?= esc($school['logo']) ?>" alt="">
            <?php endif; ?>
            <div class="exam-title-area">
                <div class="exam-school-name"><?= esc($school['name']) ?></div>
                <div class="exam-title-text" x-text="testName"></div>
                <div class="exam-student-text" x-text="studentName"></div>
            </div>
            <div class="d-flex align-items-center gap-3">
                <template x-if="durationMinutes > 0">
                    <div class="exam-timer-chip" :class="{'danger': timeLeft <= ((window.APP_CONFIG||{}).warning_threshold_ms || 300000)}">
                        <span class="exam-timer-label">Sisa waktu</span><span x-text="formatTime(timeLeft)">--:--:--</span>
                    </div>
                </template>
                <button type="button" class="btn btn-sidebar-toggle" x-show="showMenu" onclick="openQuestionGrid()" aria-label="Navigasi soal">
                    <svg class="k-svg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                </button>
            </div>
        </div>

        <div class="exam-progress-meta">
            <span><strong x-text="countAnswered()"></strong> dari <span x-text="questions.length"></span> soal dijawab</span>
            <span><strong x-text="countFlagged()"></strong> ditandai</span>
        </div>
        <div class="progress-wrapper">
            <div class="progress-fill" :style="'width: ' + ((countAnswered() / questions.length) * 100) + '%'"></div>
        </div>
        </div><!-- /.exam-stickyhead -->

        <!-- Status simpan MENETAP: banner ini tinggal selama masih ada jawaban
             yang gagal tersimpan. Bug fatal sebelumnya lolos justru karena
             satu-satunya penanda adalah chip "Tersimpan" selama 2 detik. -->
        <div class="k-savebar k-savebar--bad" x-show="saveState === 'failed'" style="display:none">
            <div class="k-savebar__title">
                <svg class="k-svg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                <span x-text="unsavedCount + ' jawaban belum tersimpan'"></span>
            </div>
            <div class="k-savebar__msg" x-text="saveErrorMsg"></div>
            <div class="k-savebar__msg">Jangan selesaikan ujian dulu — beri tahu pengawas.</div>
        </div>

        <!-- Peredam aksi beruntun: di kiosk dipakai Toast native lewat
             CommsBridge; ini cadangan bila bridge tidak tersedia. -->
        <div class="k-ratetoast" x-show="showRateToast"
             style="display:none" x-text="rateToastMsg"></div>

        <!-- Autosave Indicator -->
        <div class="autosave-chip" x-show="showSavedToast" style="display: none;">
            <svg class="k-svg-icon k-svg-icon--sm" viewBox="0 0 20 20" fill="none" stroke="var(--kiosk-ok)" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10.5l4 4 8-9"/></svg>
            <span>Tersimpan</span>
        </div>
        <div class="autosave-chip autosave-chip--error" x-show="showErrorToast" style="display: none;">
            <svg class="k-svg-icon k-svg-icon--sm" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15"/></svg>
            <span>Koneksi Gagal (Offline)</span>
        </div>
        <div class="autosave-chip" x-show="isSaving" style="display: none;">
            <span class="spinner-border" role="status" style="color:var(--color-primary);"></span>
            <span>Menyimpan...</span>
        </div>

        <!-- Main Content -->
        <div class="question-container">
            <div class="k-question-heading">
                <h1 class="question-label">Soal <span x-text="currentIndex + 1"></span> dari <span x-text="questions.length"></span></h1>
                <span class="k-question-kind" x-text="({1:'Pilih satu jawaban',2:'Pilih semua jawaban yang tepat',3:'Jawaban tertulis',4:'Pasangkan jawaban',5:'Benar atau salah'})[currentQuestion.question_type] || ''"></span>
            </div>

            <div class="question-text" x-html="currentQuestion.question_text"></div>

            <!-- Type 1: MCSA (Radio) -->
            <template x-if="currentQuestion.question_type == 1">
                <div>
                    <template x-for="(answer, i) in currentAnswers" :key="answer.answer_id">
                        <label class="answer-option" :class="{'selected': answer.is_selected == 1}" @click="selectRadio(answer.answer_id)">
                            <input type="radio" :name="'q_' + qKey(currentQuestion)" class="form-check-input flex-shrink-0" :checked="answer.is_selected == 1">
                            <span class="k-answer-letter" aria-hidden="true" x-text="String.fromCharCode(65 + i)"></span>
                            <div class="answer-content" x-html="answer.answer_text"></div>
                        </label>
                    </template>
                </div>
            </template>

            <!-- Type 2: MCMA (Checkbox) -->
            <template x-if="currentQuestion.question_type == 2">
                <div>
                    <template x-for="(answer, i) in currentAnswers" :key="answer.answer_id">
                        <label class="answer-option" :class="{'selected': answer.is_selected == 1}">
                            <input type="checkbox" class="form-check-input flex-shrink-0" :checked="answer.is_selected == 1" @change="toggleCheckbox(answer.answer_id, $event.target.checked)">
                            <span class="k-answer-letter" aria-hidden="true" x-text="String.fromCharCode(65 + i)"></span>
                            <div class="answer-content" x-html="answer.answer_text"></div>
                        </label>
                    </template>
                </div>
            </template>

            <!-- Type 3: Essay -->
            <template x-if="currentQuestion.question_type == 3">
                <div>
                    <textarea class="form-control" rows="8" :aria-label="'Jawaban soal ' + (currentIndex + 1)" x-model="currentQuestion.answer_text" @input="_typingQid = qKey(currentQuestion)" @input.debounce.500ms="saveAnswer(_typingQid)" placeholder="Tulis jawaban Anda di sini..."></textarea>
                </div>
            </template>

            <!-- Type 4: Matching -->
            <template x-if="currentQuestion.question_type == 4">
                <div>
                    <div class="alert alert-info mb-4">Jodohkan Kiri (Premis) dengan Kanan (Jawaban) yang tepat.</div>
                    <template x-for="(pair, i) in currentQuestion.matchingPairs" :key="i">
                        <div class="k-match-row">
                            <div class="fw-bold" x-html="pair.left"></div>
                            <div>
                                <select class="form-select" :aria-label="'Pasangan jawaban ' + (i + 1)" :value="pair.selected" @change="updateMatching(i, $event.target.value)">
                                    <option value="" :selected="pair.selected === ''">-- Pilih Jawaban --</option>
                                    <template x-for="opt in currentQuestion.matchingOptions" :key="opt">
                                        <option :value="opt" x-text="opt" :selected="pair.selected === opt"></option>
                                    </template>
                                </select>
                            </div>
                        </div>
                    </template>
                </div>
            </template>

            <!-- Type 5: True/False -->
            <template x-if="currentQuestion.question_type == 5">
                <div>
                    <div class="alert alert-info mb-4">Pilih Benar atau Salah untuk setiap pernyataan di bawah ini.</div>
                    <div class="k-tf-list">
                        <template x-for="(pair, i) in currentQuestion.matchingPairs" :key="i">
                            <div class="k-tf-item">
                                <div class="k-tf-stmt" x-html="pair.left"></div>
                                <div class="k-tf-choices" role="radiogroup">
                                    <label class="k-tf-choice is-true" :class="{'is-selected': pair.selected === 'Benar'}" @click="updateMatching(i, 'Benar')">
                                        <input type="radio" class="visually-hidden" :name="'tf_' + qKey(currentQuestion) + '_' + i" value="Benar" :checked="pair.selected === 'Benar'" @change="updateMatching(i, 'Benar')">
                                        <span>Benar</span>
                                    </label>
                                    <label class="k-tf-choice is-false" :class="{'is-selected': pair.selected === 'Salah'}" @click="updateMatching(i, 'Salah')">
                                        <input type="radio" class="visually-hidden" :name="'tf_' + qKey(currentQuestion) + '_' + i" value="Salah" :checked="pair.selected === 'Salah'" @change="updateMatching(i, 'Salah')">
                                        <span>Salah</span>
                                    </label>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </template>

            <div class="end-exam-container" x-show="currentIndex === questions.length - 1">
                <button type="button" class="btn-end-exam" @click="confirmFinish()">
                    Akhiri Ujian
                </button>
            </div>
        </div>

        <!-- Bottom Navigation -->
        <div class="bottom-nav">
            <button class="btn-nav ghost" @click="prevQuestion()" :style="currentIndex === 0 ? 'visibility: hidden;' : ''">
                <span class="k-nav-arrow" aria-hidden="true">
                    <svg class="k-svg-icon k-svg-icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
                </span>
                <span>Sebelumnya</span>
            </button>
            <button class="btn-flag" :class="{'active': currentQuestion.is_flagged}" @click="toggleFlag()">
                <svg class="k-svg-icon k-svg-icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/></svg>
                <span x-text="currentQuestion.is_flagged ? 'Ditandai' : 'Tandai'"></span>
            </button>
            <button class="btn-nav filled" @click="nextQuestion()">
                <span x-text="currentIndex === questions.length - 1 ? 'Selesai' : 'Selanjutnya'"></span>
                <span class="k-nav-arrow" aria-hidden="true" x-show="currentIndex !== questions.length - 1">
                    <svg class="k-svg-icon k-svg-icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                </span>
                <span class="k-nav-arrow" aria-hidden="true" x-show="currentIndex === questions.length - 1">
                    <svg class="k-svg-icon k-svg-icon--sm" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10.5l4 4 8-9"/></svg>
                </span>
            </button>
        </div>

        <!-- Mobile Sidebar (panel kanan) -->
        <div class="offcanvas offcanvas-end" tabindex="-1" id="questionGridSheet">
            <div class="offcanvas-header border-bottom">
                <h5 class="fw-bold" style="margin:0">
                    <svg class="k-svg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                    <span>Navigasi Soal</span>
                </h5>
                <button type="button" class="btn-close" onclick="closeQuestionGrid()" aria-label="Tutup">&times;</button>
            </div>
            <div class="offcanvas-body p-3">
                <div class="q-grid-container">
                    <template x-for="(q, idx) in questions" :key="q.log_id || q.question_id">
                        <button class="q-grid-btn" :class="getGridButtonClass(idx)" @click="goToQuestion(idx); closeMobileSidebar()" x-text="idx + 1"></button>
                    </template>
                </div>

                <div class="sidebar-legend">
                    <div class="sidebar-legend-item"><span class="legend-dot" style="background:var(--color-primary);"></span> Dijawab: <strong x-text="countAnswered()"></strong></div>
                    <div class="sidebar-legend-item"><span class="legend-dot" style="background:var(--color-warning);"></span> Ditandai: <strong x-text="countFlagged()"></strong></div>
                    <div class="sidebar-legend-item"><span class="legend-dot" style="background:rgba(0,0,0,0.08); border:1px solid rgba(0,0,0,0.15);"></span> Belum: <strong x-text="questions.length - countAnswered()"></strong></div>
                </div>
            </div>
            <div class="k-offcanvas-foot">
                <button type="button" class="btn-end-exam w-100" @click="closeMobileSidebar(); confirmFinish()">
                    <svg class="k-svg-icon k-svg-icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><rect x="9" y="9" width="6" height="6" rx="1"/></svg>
                    <span>Akhiri Ujian</span>
                </button>
            </div>
        </div>
        <div class="offcanvas-backdrop" id="questionGridBackdrop" onclick="closeQuestionGrid()"></div>

    </div><!-- /exam-main -->

    <!-- Desktop Sidebar -->
    <div class="desktop-drawer-wrapper" x-show="showMenu">
        <div class="desktop-drawer-trigger">
            <svg class="k-svg-icon" style="color:var(--color-primary);margin-bottom:8px;display:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
            <div style="writing-mode:vertical-rl;text-orientation:mixed;font-size:13px;font-weight:700;letter-spacing:2px;color:var(--color-text-muted);">
                SOAL
            </div>
        </div>

        <div class="desktop-drawer">
            <h5 class="fw-bold" style="margin:0 0 16px;color:var(--color-primary)">
                <svg class="k-svg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                <span>Navigasi Soal</span>
            </h5>

            <div class="q-grid-container mb-4">
                <template x-for="(q, idx) in questions" :key="q.log_id || q.question_id">
                    <button class="q-grid-btn" :class="getGridButtonClass(idx)" @click="goToQuestion(idx)" x-text="idx + 1"></button>
                </template>
            </div>

            <div class="sidebar-legend mb-4">
                <div class="sidebar-legend-item"><span class="legend-dot" style="background:var(--color-primary);"></span> Dijawab: <strong x-text="countAnswered()"></strong></div>
                <div class="sidebar-legend-item"><span class="legend-dot" style="background:var(--color-warning);"></span> Ditandai: <strong x-text="countFlagged()"></strong></div>
                <div class="sidebar-legend-item"><span class="legend-dot" style="background:rgba(0,0,0,0.04); border:1px solid rgba(0,0,0,0.1);"></span> Belum: <strong x-text="questions.length - countAnswered()"></strong></div>
            </div>

            <div class="desktop-drawer-footer">
                <button type="button" class="btn btn-danger w-100" @click="confirmFinish()">
                    <svg class="k-svg-icon k-svg-icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><rect x="9" y="9" width="6" height="6" rx="1"/></svg>
                    <span>Akhiri Ujian</span>
                </button>
            </div>
        </div>
    </div>
    </div><!-- /exam-layout -->

    <!-- Finish Confirmation Modal -->
    <div class="modal" id="finishModal" tabindex="-1" style="display:none;">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="fw-bold">
                        <svg class="k-svg-icon" style="color:var(--kiosk-warn)" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                        <span>Konfirmasi Selesai</span>
                    </h5>
                    <button type="button" class="btn-close" onclick="closeBundleModal('finishModal')" aria-label="Tutup konfirmasi">&times;</button>
                </div>
                <div class="modal-body py-4">
                    <div class="k-modal-alert" x-show="countAnswered() < questions.length">
                        <svg class="k-svg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                        <span>Masih ada <strong class="k-tabular"><span x-text="questions.length - countAnswered()"></span> soal</strong> yang belum dijawab!</span>
                    </div>
                    <p style="margin:0;font-size:16px">Apakah Anda yakin ingin mengakhiri ujian ini?</p>
                    <p class="text-muted small mt-2">Anda tidak dapat mengubah jawaban lagi setelah ini.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" onclick="closeBundleModal('finishModal')">Batal, Lanjut Kerjakan</button>
                    <button type="button" class="btn btn-success" @click="submitFinish()">Ya, Selesai</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Warning Minimum Score Modal -->
    <div class="modal" id="warningFinishModal" tabindex="-1" style="display:none;">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header k-modal-header--danger">
                    <h5 class="fw-bold">
                        <svg class="k-svg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                        <span>Peringatan Nilai Minimum</span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" onclick="closeBundleModal('warningFinishModal')" aria-label="Tutup peringatan">&times;</button>
                </div>
                <div class="modal-body py-4">
                    <div class="k-modal-icon k-modal-icon--danger" aria-hidden="true">
                        <svg class="k-svg-icon k-svg-icon--lg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    </div>
                    <h4 class="fw-bold mt-2">Belum Memenuhi Syarat!</h4>
                    <p style="margin:0;font-size:16px">Nilai ujian Anda saat ini belum memenuhi kriteria batas kelulusan.</p>
                    <p class="text-danger fw-bold mt-2">Anda diwajibkan untuk melanjutkan pengerjaan ujian!</p>
                </div>
                <div class="modal-footer flex-column">
                    <button type="button" class="btn btn-primary w-100" onclick="closeBundleModal('warningFinishModal')">
                        <svg class="k-svg-icon k-svg-icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                        <span>Kembali Mengerjakan</span>
                    </button>
                    <button type="button" class="btn btn-link" @click="forceSubmit()">
                        Akhiri sekarang juga (Nyerah)
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Unanswered Required Modal (allow_noanswer = 0) -->
    <div class="modal" id="unansweredRequiredModal" tabindex="-1" style="display:none;">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header k-modal-header--warn">
                    <h5 class="fw-bold">
                        <svg class="k-svg-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                        <span>Soal Belum Lengkap</span>
                    </h5>
                    <button type="button" class="btn-close" onclick="closeBundleModal('unansweredRequiredModal')" aria-label="Tutup peringatan">&times;</button>
                </div>
                <div class="modal-body py-4">
                    <div class="k-modal-icon k-modal-icon--warn" aria-hidden="true">
                        <svg class="k-svg-icon k-svg-icon--lg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                    </div>
                    <h4 class="fw-bold mt-2">Jawab Semua Soal!</h4>
                    <p style="margin:0;font-size:16px">Anda masih memiliki <strong class="k-tabular"><span x-text="questions.length - countAnswered()"></span> soal</strong> yang belum dijawab.</p>
                    <p class="text-muted mt-2">Ujian ini mewajibkan semua soal dijawab sebelum dapat diselesaikan.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary w-100" onclick="closeBundleModal('unansweredRequiredModal')">
                        <svg class="k-svg-icon k-svg-icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                        <span>Kembali Mengerjakan</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div><!-- /examContent -->

<script>
    // Bootstrap tidak dimuat di bundle — shim minimal untuk modal/offcanvas
    // yang dipanggil exam-app.js (hanya display toggling).
    window.bootstrap = {
        Modal: function (el) {
            this.el = el;
            return {
                show: function () {
                    if (!el) return;
                    el.style.display = 'flex';
                    if (el.classList) el.classList.add('show');
                },
                hide: function () {
                    if (!el) return;
                    if (el.classList) el.classList.remove('show');
                    el.style.display = 'none';
                }
            };
        },
        Offcanvas: {
            getInstance: function (el) {
                return el ? { hide: function () { if (el.classList) el.classList.remove('show'); el.style.display = 'none'; var b = document.getElementById('questionGridBackdrop'); if (b) b.style.display = 'none'; } } : null;
            }
        }
    };
    window.bootstrap.Modal.getInstance = function (el) {
        return el && el.classList && el.classList.contains('show')
            ? { hide: function () { el.classList.remove('show'); el.style.display = 'none'; } }
            : null;
    };
</script>
<script defer src="assets/jquery-shim.js?v=<?= esc($assetVersion) ?>"></script>
<script defer src="assets/alpine.min.js?v=<?= esc($assetVersion) ?>"></script>
<!-- app.js sengaja NON-defer dan dieksekusi SEBELUM alpine.min.js agar listener
     alpine:init (registrasi Alpine.data('examApp', ...)) terdaftar lebih dulu —
     menyimpang dari urutan huruf di plan, tetapi ini yang benar;
     jangan ubah urutan tanpa mengecek registrasi komponen Alpine. -->
    <script src="assets/exam-app.js?v=<?= esc($assetVersion) ?>"></script>
<script defer src="assets/cbt-custom-select.js?v=<?= esc($assetVersion) ?>"></script>
<script defer src="assets/sweetalert2.min.js?v=<?= esc($assetVersion) ?>"></script>
</body></html>
