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
        <div id="err" class="k-note k-error" role="alert" style="display:none;margin-bottom:14px"></div>
        <div id="accessReqWrap" style="display:none;margin-bottom:18px">
            <button type="button" id="btnAccessReq" class="k-btn" style="width:100%;background:#B91C1C;border-color:#B91C1C;font-size:13.5px;padding:10px 14px">
                Ajukan Request Unban ke Pengawas
            </button>
        </div>
        <div id="accessReqStatus" class="k-note" style="display:none;margin-bottom:18px;font-weight:500"></div>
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
        <p style="margin:12px 0 0;font-size:12.5px;color:#475569;text-align:center">
            Terkendala masuk / akun terkunci? <a href="#" id="helpLink" style="color:#1D4ED8;font-weight:600">Minta Bantuan Pengawas</a>
        </p>
        <div id="helpHint" style="display:none;margin-top:10px;padding:12px;background:#F8FAFC;border:1px solid #E2E8F0;border-radius:10px;font-size:12.5px;color:#475569">
            <div style="margin-bottom:8px;color:#334155;font-weight:500">
                Masukkan Username dan Password Anda pada form di atas terlebih dahulu, lalu pilih bantuan:
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <button type="button" class="k-btn btn-kiosk-access-req" data-request-type="unban" style="flex:1;min-width:130px;background:#B91C1C;border-color:#B91C1C;font-size:12.5px;padding:9px 10px">
                    Request Unban
                </button>
                <button type="button" class="k-btn btn-kiosk-access-req" data-request-type="reset_session" style="flex:1;min-width:130px;background:#1D4ED8;border-color:#1D4ED8;font-size:12.5px;padding:9px 10px">
                    Request Reset Sesi
                </button>
            </div>
        </div>
        <p class="k-form-help">Jaga kerahasiaan akun Anda selama ujian.</p>
        <div id="kioskExitWrap" style="display:none;margin-top:14px;padding-top:14px;border-top:1px solid #E2E8F0;text-align:center">
            <div id="kioskExitErr" class="k-note k-error" role="alert" style="display:none;margin-bottom:10px;text-align:left"></div>
            <button type="button" id="btnKioskLoginExit" class="k-btn k-btn--ghost" style="width:100%;font-size:13.5px;padding:10px 14px;color:#B91C1C;border-color:#FECACA;background:#FEF2F2">
                Keluar dari Aplikasi Kiosk
            </button>
            <p style="margin:6px 0 0;font-size:11.5px;color:#64748B">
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
                    ? '🔄 Ajukan Request Reset Sesi ke Pengawas/Admin'
                    : '🔓 Ajukan Request Unban ke Pengawas/Admin';
                reqWrap.style.display = 'block';
            }
        }

        function setReqStatus(state, text) {
            if (!reqStatus) return;
            reqStatus.style.display = 'block';
            if (state === 'approved') {
                reqStatus.style.background = '#DCFCE7';
                reqStatus.style.borderColor = '#86EFAC';
                reqStatus.style.color = '#15803D';
            } else if (state === 'pending') {
                reqStatus.style.background = '#EFF6FF';
                reqStatus.style.borderColor = '#93C5FD';
                reqStatus.style.color = '#1E40AF';
            } else if (state === 'info') {
                reqStatus.style.background = '#FEF3C7';
                reqStatus.style.borderColor = '#FCD34D';
                reqStatus.style.color = '#92400E';
            } else {
                reqStatus.style.background = '#FEF2F2';
                reqStatus.style.borderColor = '#FCA5A5';
                reqStatus.style.color = '#B91C1C';
            }
            reqStatus.textContent = text;
        }

        function resetReqBtn(triggerBtn, origText) {
            if (!triggerBtn) return;
            triggerBtn.disabled = false;
            if (origText) triggerBtn.textContent = origText;
        }

        function startPolling(reqId, pollToken, triggerBtn, origText) {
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
                        resetReqBtn(triggerBtn, origText);
                        setReqStatus('approved', '✅ ' + (d.message || 'Permintaan disetujui! Silakan langsung klik Masuk.'));
                    } else if (d.request_status === 'rejected') {
                        clearInterval(pollTimer);
                        pollTimer = null;
                        resetReqBtn(triggerBtn, origText);
                        setReqStatus('error', '❌ ' + (d.message || 'Permintaan ditolak oleh Pengawas/Admin.'));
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
            var origText = triggerBtn.textContent;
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
                    setReqStatus('info', 'ℹ️ ' + res.message);
                    triggerBtn.disabled = false;
                    triggerBtn.textContent = origText;
                    return;
                }
                if (res && res.status === 'success') {
                    setReqStatus('pending', '⏳ ' + res.message);
                    triggerBtn.textContent = 'Menunggu Persetujuan Pengawas…';
                    if (res.request && res.request.id) {
                        startPolling(res.request.id, res.request.poll_token || '', triggerBtn, origText);
                    }
                } else {
                    setReqStatus('error', (res && res.message) || ('Gagal mengirim permintaan (HTTP ' + (resp ? resp.status : 'error') + ').'));
                    triggerBtn.disabled = false;
                    triggerBtn.textContent = origText;
                }
            })
            .catch(function () {
                setReqStatus('error', 'Tidak dapat terhubung ke server.');
                triggerBtn.disabled = false;
                triggerBtn.textContent = origText;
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
            kioskExitBtn.addEventListener('click', function () {
                if (!confirm('Keluar dari aplikasi CBT Kiosk?')) return;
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
        }
    })();
</script>
</body></html>
