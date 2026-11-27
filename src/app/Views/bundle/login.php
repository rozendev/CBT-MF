<?= view('bundle/_head', ['pageTitle' => 'Masuk', 'assetVersion' => $assetVersion, 'baseUrl' => $baseUrl, 'school' => $school]) ?>
<body class="k-bundle k-login">
<?= view('bundle/_appbar', ['school' => $school]) ?>
<main class="k-wrap k-login-layout">
    <section class="k-login-intro" aria-labelledby="welcomeTitle">
        <div class="k-paper-art" aria-hidden="true">
            <svg viewBox="0 0 180 180" fill="none">
                <path d="M39 30l106-10 12 140-106 10z" fill="#BCDCD6"/>
                <path d="M26 12h100l20 20v125H26z" fill="#fff"/>
                <path d="M126 12v21h20" fill="#E5F0EE"/>
                <path d="M45 42h43M45 52h66" stroke="#123F46" stroke-width="4" stroke-linecap="round"/>
                <path d="M45 73h10v10H45zM45 98h10v10H45zM45 123h10v10H45z" fill="#16675C"/>
                <path d="M68 78h52M68 103h40M68 128h52" stroke="#A7C7C2" stroke-width="4" stroke-linecap="round"/>
                <circle cx="137" cy="135" r="28" fill="#123F46"/>
                <path d="M123 135l9 9 18-20" stroke="#fff" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </div>
        <h1 id="welcomeTitle">Selamat datang<br>di ruang ujian.</h1>
        <p>Siapkan diri, baca setiap soal dengan teliti, dan kerjakan yang terbaik.</p>
        <div class="k-login-guidance">
            <strong>Sebelum mulai</strong>
            <p>Gunakan akun Anda sendiri. Jika mengalami kendala, hubungi pengawas ruang ujian.</p>
        </div>
    </section>

    <section class="k-card k-login-form" aria-labelledby="loginTitle">
        <div class="k-pagehead">
            <h2 id="loginTitle">Masuk ke akun</h2>
            <p>Gunakan akun yang diberikan sekolah.</p>
        </div>
        <div id="err" class="k-note k-error k-access-req-status" role="alert" style="display:none"></div>
        <div id="accessReqWrap" class="k-access-req-wrap" style="display:none">
            <button type="button" id="btnAccessReq" class="k-btn k-btn--danger-soft">
                Ajukan Request Unban ke Pengawas
            </button>
        </div>
        <div id="accessReqStatus" class="k-note k-access-req-status" style="display:none"></div>
        <form id="loginForm" class="k-stack" novalidate>
            <div>
                <label class="k-label" for="username">Nama pengguna</label>
                <input class="k-input" id="username" name="username" placeholder="Nama pengguna Anda"
                       autocomplete="username" autocapitalize="none" autocorrect="off"
                       spellcheck="false" inputmode="text" required>
            </div>
            <div>
                <label class="k-label" for="password">Password</label>
                <input class="k-input" id="password" name="password" type="password" placeholder="Password Anda"
                       autocomplete="current-password" required>
            </div>
            <button class="k-btn" id="btn" type="submit">Masuk</button>
        </form>
        <div class="k-server-info"><span>Server sekolah</span><strong id="serverInfo">&nbsp;</strong></div>
        <p class="k-help-row">
            Terkendala masuk / akun terkunci? <a href="#" id="helpLink" class="k-help-link">Minta Bantuan Pengawas</a>
        </p>
        <div id="helpHint" class="k-help-hint" style="display:none">
            <div class="k-help-hint__lead">
                Masukkan Username dan Password Anda pada form di atas terlebih dahulu, lalu pilih bantuan:
            </div>
            <div class="k-help-actions">
                <button type="button" class="k-btn k-btn--danger-soft btn-kiosk-access-req" data-request-type="unban">
                    <svg class="k-svg-icon k-svg-icon--sm" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M11 1a2 2 0 0 0-2 2v4a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2h5V3a3 3 0 0 1 6 0v4a.5.5 0 0 1-1 0V3a2 2 0 0 0-2-2M3 8a1 1 0 0 0-1 1v5a1 1 0 0 0 1 1h6a1 1 0 0 0 1-1V9a1 1 0 0 0-1-1z"/></svg>
                    <span>Request Unban</span>
                </button>
                <button type="button" class="k-btn k-btn--ok-soft btn-kiosk-access-req" data-request-type="reset_session">
                    <svg class="k-svg-icon k-svg-icon--sm" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M11.534 7h3.932a.25.25 0 0 1 .192.41l-1.966 2.36a.25.25 0 0 1-.384 0l-1.966-2.36a.25.25 0 0 1 .192-.41m-11 2h3.932a.25.25 0 0 0 .192-.41L2.692 6.23a.25.25 0 0 0-.384 0L.342 8.59A.25.25 0 0 0 .534 9"/><path fill-rule="evenodd" d="M8 3c-1.552 0-2.94.707-3.857 1.818a.5.5 0 1 1-.771-.636A6.002 6.002 0 0 1 13.917 7H12.9A5 5 0 0 0 8 3M3.1 9a5.002 5.002 0 0 0 8.757 2.182.5.5 0 1 1 .771.636A6.002 6.002 0 0 1 2.083 9z"/></svg>
                    <span>Request Reset Sesi</span>
                </button>
            </div>
        </div>
        <p class="k-form-help">Jaga kerahasiaan akun Anda selama ujian.</p>
        <div id="kioskExitWrap" class="k-login-exit" style="display:none">
            <div id="kioskExitErr" class="k-note k-error k-access-req-status" role="alert" style="display:none;text-align:left"></div>
            <button type="button" id="btnKioskLoginExit" class="k-btn k-btn--ghost k-btn--danger-soft">
                Keluar dari Aplikasi Kiosk
            </button>
            <p class="k-login-exit__note">
                Salah perangkat atau tidak jadi ujian? Lepas kunci kiosk bila tidak ada ujian berjalan.
            </p>
        </div>
    </section>
</main>
<script>
    (function () {
        if (window.CommsBridge && typeof window.CommsBridge.setExamActive === 'function') {
            try { window.CommsBridge.setExamActive(false); } catch (e) {}
        }
        var base = window.KIOSK_BASE_URL;
        localStorage.setItem('kiosk_base_url', base);
        // Bersihkan sisa status ujian selesai dari sesi WebView sebelumnya agar
        // akun/sesi baru di dashboard tidak terjebak memakai ws_token yang sudah dicabut.
        try {
            if (window.CBTKioskClearExamState) window.CBTKioskClearExamState();
            else if (window.sessionStorage) {
                sessionStorage.removeItem('cbt_kiosk_exam_finished');
                sessionStorage.removeItem('cbt_kiosk_ws_token');
            }
        } catch (e) {}

        // Tunjukkan server yang dituju: kalau perangkat salah diarahkan,
        // ini satu-satunya petunjuk yang siswa/pengawas punya sebelum login.
        try {
            document.getElementById('serverInfo').textContent = new URL(base).host;
        } catch (e) {
            document.getElementById('serverInfo').textContent = base || '';
        }

        var form = document.getElementById('loginForm');
        var btn = document.getElementById('btn');
        var err = document.getElementById('err');
        var reqWrap = document.getElementById('accessReqWrap');
        var btnReq = document.getElementById('btnAccessReq');
        var reqStatus = document.getElementById('accessReqStatus');
        var activeReqType = 'unban';
        var hasPendingSession = false;
        var pollTimer = null;

        function fail(msg, extra) {
            err.textContent = msg;
            err.style.display = 'block';
            btn.disabled = false;
            btn.textContent = 'Masuk';

            var canReq = extra && extra.can_request_access;
            var rType = (extra && extra.access_request_type) || '';
            hasPendingSession = !!canReq;
            if (!canReq && msg) {
                var lower = msg.toLowerCase();
                if (lower.indexOf('dinonaktifkan') !== -1 || lower.indexOf('ditangguhkan') !== -1 || lower.indexOf('diblokir') !== -1 || lower.indexOf('dikunci') !== -1) {
                    canReq = true;
                    rType = 'unban';
                } else if (lower.indexOf('perangkat lain') !== -1) {
                    canReq = true;
                    rType = 'reset_session';
                }
            }
            if (canReq && reqWrap && btnReq) {
                activeReqType = rType || 'unban';
                btnReq.disabled = false;
                btnReq.textContent = activeReqType === 'reset_session'
                    ? 'Ajukan Request Reset Sesi ke Pengawas/Admin'
                    : 'Ajukan Request Unban ke Pengawas/Admin';
                reqWrap.style.display = 'block';
            }
        }

        function setReqStatus(state, text) {
            if (!reqStatus) return;
            var clsMap = { approved: 'k-ok', pending: 'k-info', info: 'k-warning', error: 'k-error' };
            reqStatus.className = 'k-note k-access-req-status ' + (clsMap[state] || 'k-error');
            reqStatus.style.display = 'block';
            reqStatus.textContent = text;
        }

        function resetReqBtn(triggerBtn, origHtml) {
            if (!triggerBtn) return;
            triggerBtn.disabled = false;
            if (origHtml) triggerBtn.innerHTML = origHtml;
        }

        function startPolling(reqId, pollToken, triggerBtn, origHtml) {
            if (pollTimer) clearInterval(pollTimer);
            var token = pollToken || '';
            if (!reqId || !token) return;
            pollTimer = setInterval(function () {
                fetch(base + '/auth/access-request-status?request_id=' + encodeURIComponent(reqId) + '&poll_token=' + encodeURIComponent(token), {
                    credentials: 'include',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'kiosk-bundle' }
                })
                .then(function (r) {
                    if (r.status === 403 || r.status === 404) {
                        clearInterval(pollTimer);
                        pollTimer = null;
                        return null;
                    }
                    return r.json().catch(function () { return null; });
                })
                .then(function (d) {
                    if (!d || d.status !== 'success') return;
                    if (d.request_status === 'approved' || d.request_status === 'superseded') {
                        clearInterval(pollTimer);
                        pollTimer = null;
                        err.style.display = 'none';
                        if (reqWrap) reqWrap.style.display = 'none';
                        resetReqBtn(triggerBtn, origHtml);
                        setReqStatus('approved', d.message || 'Permintaan disetujui! Silakan langsung klik Masuk.');
                    } else if (d.request_status === 'rejected') {
                        clearInterval(pollTimer);
                        pollTimer = null;
                        resetReqBtn(triggerBtn, origHtml);
                        setReqStatus('error', d.message || 'Permintaan ditolak oleh Pengawas/Admin.');
                    }
                })
                .catch(function () {});
            }, 4000);
        }

        function submitAccessRequest(reqType, triggerBtn, fromInlineError) {
            var uEl = document.getElementById('username');
            var pEl = document.getElementById('password');
            var u = uEl ? uEl.value.trim() : '';
            var p = pEl ? pEl.value : '';
            if (!u) {
                setReqStatus('error', 'Masukkan nama pengguna Anda terlebih dahulu.');
                if (uEl) uEl.focus();
                return;
            }
            if (!(fromInlineError && hasPendingSession) && !p) {
                setReqStatus('error', 'Masukkan nama pengguna dan password Anda terlebih dahulu.');
                if (pEl) pEl.focus();
                return;
            }
            var origHtml = triggerBtn.innerHTML || triggerBtn.textContent;
            triggerBtn.disabled = true;
            triggerBtn.textContent = 'Mengirim permintaan…';

            fetch(base + '/auth/access-request', {
                method: 'POST',
                credentials: 'include',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'kiosk-bundle'
                },
                body: 'username=' + encodeURIComponent(u)
                    + '&password=' + encodeURIComponent(p)
                    + '&request_type=' + encodeURIComponent(reqType)
            })
            .then(function (r) {
                return r.json().catch(function () { return null; }).then(function (j) {
                    return { status: r.status, body: j };
                });
            })
            .then(function (resp) {
                var res = resp && resp.body;
                if (res && res.status === 'not_required') {
                    setReqStatus('info', res.message);
                    resetReqBtn(triggerBtn, origHtml);
                    return;
                }
                if (res && res.status === 'success') {
                    setReqStatus('pending', res.message);
                    triggerBtn.textContent = 'Menunggu Persetujuan Pengawas…';
                    if (res.request && res.request.id) {
                        startPolling(res.request.id, res.request.poll_token || '', triggerBtn, origHtml);
                    }
                } else {
                    setReqStatus('error', (res && res.message) || ('Gagal mengirim permintaan (HTTP ' + (resp ? resp.status : 'error') + ').'));
                    resetReqBtn(triggerBtn, origHtml);
                }
            })
            .catch(function () {
                setReqStatus('error', 'Tidak dapat terhubung ke server.');
                resetReqBtn(triggerBtn, origHtml);
            });
        }

        if (btnReq) {
            btnReq.addEventListener('click', function () {
                submitAccessRequest(activeReqType, btnReq, true);
            });
        }

        var helpLink = document.getElementById('helpLink');
        var helpHint = document.getElementById('helpHint');
        if (helpLink && helpHint) {
            helpLink.addEventListener('click', function (e) {
                e.preventDefault();
                helpHint.style.display = helpHint.style.display === 'none' ? 'block' : 'none';
            });
        }

        var helpButtons = document.querySelectorAll('.btn-kiosk-access-req');
        for (var i = 0; i < helpButtons.length; i++) {
            (function (b) {
                b.addEventListener('click', function () {
                    submitAccessRequest(b.getAttribute('data-request-type') || 'unban', b, false);
                });
            })(helpButtons[i]);
        }

        /* Diambil dari jembatan native. Di luar aplikasi kiosk jembatannya
           tidak ada, dan string kosong itu benar: server memperlakukan login
           tanpa device_id sebagai tidak boleh merebut sesi perangkat lain.

           Periksa `typeof ... === 'function'`, bukan sekadar keberadaan
           window.CommsBridge: bundle bisa lebih baru daripada APK-nya. Di APK
           lama jembatannya ada tapi getDeviceId belum, dan pemeriksaan longgar
           akan melempar TypeError di tengah handler submit — login gagal total,
           bukan sekadar tanpa ambil-alih. */
        function deviceId() {
            try {
                if (window.CommsBridge && typeof window.CommsBridge.getDeviceId === 'function') {
                    return window.CommsBridge.getDeviceId() || '';
                }
            } catch (e) { /* jaring pengaman; jalur nyata ditangani || '' di atas */ }
            return '';
        }

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var u = document.getElementById('username').value.trim();
            var p = document.getElementById('password').value;
            if (!u || !p) { fail('Nama pengguna dan password wajib diisi.'); return; }

            btn.disabled = true;
            btn.textContent = 'Memeriksa…';
            err.style.display = 'none';

            fetch(base + '/login', {
                method: 'POST',
                credentials: 'include',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'kiosk-bundle'
                },
                body: 'username=' + encodeURIComponent(u)
                    + '&password=' + encodeURIComponent(p)
                    + '&device_id=' + encodeURIComponent(deviceId())
            }).then(function (r) {
                return r.json().then(function (j) { return { ok: r.ok, j: j }; });
            }).then(function (res) {
                if (res.j && res.j.status === 'success') {
                    location.href = 'dashboard.html';
                } else {
                    fail((res.j && res.j.message) || 'Login gagal.', res.j || {});
                }
            }).catch(function () {
                fail('Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.');
            });
        });

        var kioskExitWrap = document.getElementById('kioskExitWrap');
        var kioskExitBtn = document.getElementById('btnKioskLoginExit');
        var kioskExitErr = document.getElementById('kioskExitErr');
        if (kioskExitWrap && kioskExitBtn && window.CommsBridge && typeof window.CommsBridge.requestExit === 'function') {
            kioskExitWrap.style.display = 'block';
            window.addEventListener('exit_denied', function () {
                kioskExitBtn.disabled = false;
                kioskExitBtn.textContent = 'Keluar dari Aplikasi Kiosk';
                if (kioskExitErr) {
                    kioskExitErr.textContent = 'Kunci kiosk belum bisa dilepas. Periksa apakah masih ada ujian aktif atau hubungi pengawas.';
                    kioskExitErr.style.display = 'block';
                }
            });
            function askBundleExitConfirm(onYes) {
                var old = document.getElementById('cbtBdlConfirm');
                if (old) old.remove();
                var bd = document.createElement('div');
                bd.id = 'cbtBdlConfirm';
                bd.className = 'k-confirm-backdrop';
                bd.setAttribute('role', 'dialog');
                bd.setAttribute('aria-modal', 'true');
                var box = document.createElement('div');
                box.className = 'k-confirm-dialog';

                var ttl = document.createElement('div');
                ttl.className = 'k-confirm-dialog__title';
                ttl.textContent = 'Keluar dari Aplikasi Kiosk?';

                var sub = document.createElement('div');
                sub.className = 'k-confirm-dialog__sub';
                sub.textContent = 'Pastikan tidak ada sesi ujian aktif di perangkat ini.';

                var act = document.createElement('div');
                act.className = 'k-confirm-actions';

                var btnNo = document.createElement('button');
                btnNo.type = 'button';
                btnNo.className = 'k-btn k-btn--ghost';
                btnNo.textContent = 'Batal';

                var btnYes = document.createElement('button');
                btnYes.type = 'button';
                btnYes.className = 'k-btn';
                btnYes.textContent = 'Ya, Keluar';

                act.appendChild(btnNo);
                act.appendChild(btnYes);
                box.appendChild(ttl);
                box.appendChild(sub);
                box.appendChild(act);
                bd.appendChild(box);
                document.body.appendChild(bd);

                function close() {
                    document.removeEventListener('keydown', onKey);
                    bd.remove();
                }
                function onKey(e) {
                    if (e.key === 'Escape') close();
                }
                document.addEventListener('keydown', onKey);
                btnNo.onclick = close;
                bd.onclick = function (e) { if (e.target === bd) close(); };
                btnYes.onclick = function () { close(); onYes(); };
                btnNo.focus();
            }
            kioskExitBtn.addEventListener('click', function () {
                askBundleExitConfirm(function () {
                kioskExitBtn.disabled = true;
                kioskExitBtn.textContent = 'Memeriksa status perangkat…';
                if (kioskExitErr) kioskExitErr.style.display = 'none';

                fetch(base + '/api/kiosk/login-exit-token', {
                    method: 'POST',
                    credentials: 'include',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'kiosk-bundle'
                    },
                    body: 'device_id=' + encodeURIComponent(deviceId())
                }).then(function (r) {
                    return r.json().catch(function () { return null; }).then(function (j) { return { ok: r.ok, j: j }; });
                }).then(function (res) {
                    if (res && res.ok && res.j && res.j.status === 'ok' && res.j.token) {
                        kioskExitBtn.textContent = 'Melepas kunci kiosk…';
                        window.CommsBridge.requestExit(res.j.token);
                    } else {
                        kioskExitBtn.disabled = false;
                        kioskExitBtn.textContent = 'Keluar dari Aplikasi Kiosk';
                        if (kioskExitErr) {
                            kioskExitErr.textContent = (res && res.j && res.j.message) || 'Kunci kiosk belum bisa dilepas. Minta bantuan pengawas.';
                            kioskExitErr.style.display = 'block';
                        }
                    }
                }).catch(function () {
                    kioskExitBtn.disabled = false;
                    kioskExitBtn.textContent = 'Keluar dari Aplikasi Kiosk';
                    if (kioskExitErr) {
                        kioskExitErr.textContent = 'Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.';
                        kioskExitErr.style.display = 'block';
                    }
                });
                });
            });
        }
    })();
</script>
</body></html>
