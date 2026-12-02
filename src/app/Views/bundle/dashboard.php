<?= view('bundle/_head', ['pageTitle' => 'Beranda', 'assetVersion' => $assetVersion, 'baseUrl' => $baseUrl, 'school' => $school]) ?>
<body class="k-bundle k-dashboard">
<?= view('bundle/_appbar', ['school' => $school]) ?>
<div class="k-idbar"><div class="k-idbar__inner">
    <div class="k-idbar__who">
        <div class="k-idbar__name" id="whoName">&nbsp;</div>
        <div class="k-idbar__sub" id="whoSub">memuat identitas…</div>
    </div>
    <button class="k-btn k-btn--ghost k-btn--sm" id="btnLogout" type="button">Keluar akun</button>
</div></div>

<main class="k-wrap">
    <div class="k-pagehead">
        <h1>Ujian Anda</h1>
        <p>Periksa jadwal, lalu pilih ujian yang akan dikerjakan.</p>
    </div>
    <section id="kioskHowTo" class="k-card" style="margin-bottom:14px;display:none" aria-label="Panduan singkat ujian">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px">
            <strong style="font-size:0.95rem">Panduan Singkat Ujian</strong>
            <button type="button" id="kioskHowToClose" class="k-btn k-btn--ghost k-btn--sm">Tutup</button>
        </div>
        <ol style="margin:0;padding-left:18px;font-size:0.84rem;color:var(--kiosk-muted);line-height:1.45">
            <li>Pilih ujian berstatus <b>Dapat dikerjakan</b> atau <b>Belum selesai</b>.</li>
            <li>Gunakan tombol <b>Sebelumnya / Selanjutnya</b> atau panel navigasi untuk berpindah soal.</li>
            <li>Klik <b>Tandai</b> bila ingin menandai soal ragu-ragu agar mudah dicek ulang.</li>
            <li>Pastikan indikator simpan aman sebelum menekan <b>Akhiri Ujian</b>.</li>
        </ol>
    </section>
    <div id="list" class="k-exam-list" aria-live="polite">
        <div class="k-card cbt-skel-stack" role="status" aria-label="Memuat daftar ujian">
            <span class="cbt-skel cbt-skel-line is-sm" style="width:30%;"></span>
            <span class="cbt-skel cbt-skel-line is-lg" style="width:68%;"></span>
            <span class="cbt-skel cbt-skel-line" style="width:48%;"></span>
        </div>
        <div class="k-card cbt-skel-stack" aria-hidden="true">
            <span class="cbt-skel cbt-skel-line is-sm" style="width:26%;"></span>
            <span class="cbt-skel cbt-skel-line is-lg" style="width:62%;"></span>
            <span class="cbt-skel cbt-skel-line" style="width:44%;"></span>
        </div>
    </div>
</main>

<script>
    (function () {
        if (window.CommsBridge && typeof window.CommsBridge.setExamActive === 'function') {
            try { window.CommsBridge.setExamActive(false); } catch (e) {}
        }
        var base = window.KIOSK_BASE_URL;
        var list = document.getElementById('list');
        (function () {
            var box = document.getElementById('kioskHowTo');
            var btn = document.getElementById('kioskHowToClose');
            if (!box || !btn) return;
            try {
                if (localStorage.getItem('cbt_kiosk_howto_dismissed') !== '1') {
                    box.style.display = '';
                }
                btn.onclick = function () {
                    box.style.display = 'none';
                    try { localStorage.setItem('cbt_kiosk_howto_dismissed', '1'); } catch (e) {}
                };
            } catch (e) { box.style.display = ''; }
        })();

        function el(tag, cls, text) {
            var n = document.createElement(tag);
            if (cls) n.className = cls;
            if (text !== undefined && text !== null) n.textContent = text;
            return n;
        }

        // Waktu ditampilkan apa adanya dari server; klien tidak menghitung
        // ulang jendela ujian karena jam perangkat kiosk tidak bisa dipercaya.
        function jam(iso) {
            if (!iso) return '';
            var d = new Date(String(iso).replace(' ', 'T'));
            if (isNaN(d)) return String(iso);
            return d.toLocaleString('id-ID', {
                day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit'
            });
        }

        var BADGE = {
            open:    ['Dapat dikerjakan', 'var(--kiosk-ok)',      'var(--kiosk-ok-bg)'],
            resume:  ['Belum selesai',    'var(--kiosk-warn)',    'var(--kiosk-warn-bg)'],
            done:    ['Sudah dikerjakan', 'var(--kiosk-muted)',   'var(--kiosk-surface-2)'],
            locked:  ['Dikunci',          'var(--kiosk-danger)',  'var(--kiosk-danger-bg)'],
            not_yet: ['Belum dibuka',     'var(--kiosk-muted)',   'var(--kiosk-surface-2)'],
            closed:  ['Sudah berakhir',   'var(--kiosk-danger)',  'var(--kiosk-danger-bg)']
        };

        function badge(status) {
            var b = BADGE[status] || BADGE.open;
            var n = el('span', 'k-badge', b[0]);
            n.style.color = b[1];
            n.style.background = b[2];
            return n;
        }

        // Nama dan petunjuk ujian berasal dari input admin/guru — nama selalu
        // lewat textContent. Petunjuk sengaja innerHTML karena memang ditulis
        // guru lewat editor (gambar, penebalan), sama seperti di web.
        function examCard(t) {
            var av = t.availability || { status: 'open', message: '' };
            var card = el('article', 'k-card k-exam-card');

            var head = el('div', 'k-exam-card__head');
            var title = el('h2', 'k-exam-card__title', t.name);
            head.appendChild(title);
            head.appendChild(badge(av.status));
            card.appendChild(head);

            var meta = el('dl', 'k-exam-facts');
            [
                ['Durasi', t.duration_minutes ? t.duration_minutes + ' menit' : 'Tanpa batas'],
                ['Pengerjaan', t.is_repeatable ? 'Boleh diulang' : 'Satu kali'],
                t.max_score ? ['Batas lulus', t.passing_score + ' / ' + t.max_score] : null,
                t.password_required ? ['Akses ujian', 'Dengan token'] : null
            ].forEach(function (fact) {
                if (!fact) return;
                var item = el('div');
                item.appendChild(el('dt', null, fact[0]));
                item.appendChild(el('dd', null, fact[1]));
                meta.appendChild(item);
            });
            card.appendChild(meta);

            if (t.begin_time || t.end_time) {
                var jendela = 'Dibuka ' + (t.begin_time ? jam(t.begin_time) : 'kapan saja') +
                              '. Ditutup ' + (t.end_time ? jam(t.end_time) : 'tanpa batas') + '.';
                var w = el('p', 'k-schedule', jendela);
                card.appendChild(w);
            }

            if (av.message) {
                var note = el('p', 'k-exam-card__note', av.message);
                card.appendChild(note);
            }

            var btn = el('button', 'k-btn');
            btn.type = 'button';
            btn.classList.add('k-exam-card__action');

            if (av.status === 'resume') {
                btn.textContent = 'Lanjutkan ujian';
                btn.onclick = function () { location.href = 'exam.html?test_id=' + t.id + '&resume=1'; };
            } else if (av.status === 'done') {
                btn.className = 'k-btn k-btn--ghost k-exam-card__action';
                btn.textContent = 'Lihat hasil';
                btn.onclick = function () { location.href = 'results.html?test_id=' + t.id; };
            } else if (av.status === 'open') {
                btn.textContent = 'Mulai ujian';
                btn.onclick = function () { location.href = 'exam.html?test_id=' + t.id; };
            } else {
                // not_yet / closed / locked: tombolnya mati sejak awal, supaya
                // siswa tidak masuk lalu terjebak di layar galat tanpa jalan
                // keluar -- persis keluhan yang muncul di lapangan.
                btn.className = 'k-btn k-btn--ghost k-exam-card__action';
                btn.textContent = av.status === 'not_yet' ? 'Belum dapat dikerjakan' : 'Tidak dapat dikerjakan';
                btn.disabled = true;
            }
            card.appendChild(btn);
            return card;
        }

        function showError(msg, retry) {
            list.innerHTML = '';
            var box = el('div', 'k-note k-error', msg);
            list.appendChild(box);
            if (retry) {
                var b = el('button', 'k-btn');
                b.type = 'button';
                b.textContent = 'Coba lagi';
                b.onclick = function () { location.reload(); };
                list.appendChild(b);
            }
        }

        fetch(base + '/api/student/exams', { credentials: 'include', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (j.status !== 'success') { location.href = 'login.html'; return; }

                var u = j.user || {};
                var full = ((u.firstname || '') + ' ' + (u.lastname || '')).trim();
                document.getElementById('whoName').textContent = full || u.username || 'Siswa';
                document.getElementById('whoSub').textContent = u.username
                    ? u.username + '. Bukan Anda? Pilih Keluar akun.'
                    : 'Bukan Anda? Pilih Keluar akun.';

                // Attempt aktif TIDAK me-redirect otomatis: siswa harus sempat
                // memastikan dia login sebagai dirinya sendiri sebelum masuk
                // ujian. Status "lanjutkan" kini datang dari availability
                // bikinan server, bukan ditebak ulang di sini.

                list.innerHTML = '';
                if (!j.exams || !j.exams.length) {
                    list.appendChild(el('div', 'k-card k-empty', 'Belum ada ujian yang tersedia untuk Anda.'));
                } else {
                    j.exams.forEach(function (t) {
                        list.appendChild(examCard(t));
                    });
                }

                // Tombol keluar APK Android hanya tampil di dalam CommsBridge ketika:
                // 1) Ujian baru saja diselesaikan (CBTKioskHasFinishedExam), atau
                // 2) Belum ada attempt aktif/terjeda/terkunci sama sekali (has_pending_attempts === false),
                //    supaya pengguna di perangkat pinjaman tetap punya jalan keluar tanpa password pengawas.
                var hasBridgeExit = !!(window.CommsBridge && typeof window.CommsBridge.requestExit === 'function');
                var hasFinishedExam = !!(window.CBTKioskHasFinishedExam && window.CBTKioskHasFinishedExam());
                var canPreExamExit = (j.has_pending_attempts === false);
                if (hasBridgeExit && (hasFinishedExam || canPreExamExit)) {
                    var exitCard = el('div', 'k-card k-exit-card');
                    exitCard.appendChild(el('h3', null, hasFinishedExam ? 'Selesai mengerjakan?' : 'Keluar dari aplikasi kiosk?'));
                    exitCard.appendChild(el('p', 'k-muted', hasFinishedExam
                        ? 'Keluar dari mode ujian dan kembalikan perangkat kepada pengawas.'
                        : 'Tidak ada sesi ujian aktif pada akun ini. Anda dapat melepas kunci kiosk sekarang.'));
                    var exitBtn = el('button', hasFinishedExam ? 'k-btn' : 'k-btn k-btn--ghost');
                    exitBtn.type = 'button';
                    exitBtn.textContent = hasFinishedExam ? 'Keluar dari Ujian' : 'Keluar dari Aplikasi Kiosk';
                    var exitErrEl = null;
                    function showExitErr(msg) {
                        if (!exitErrEl) {
                            exitErrEl = el('div', 'k-note k-error', msg);
                            exitCard.appendChild(exitErrEl);
                        } else {
                            exitErrEl.textContent = msg;
                            exitErrEl.style.display = 'block';
                        }
                    }
                    function getDeviceId() {
                        try {
                            if (window.CommsBridge && typeof window.CommsBridge.getDeviceId === 'function') {
                                return window.CommsBridge.getDeviceId() || '';
                            }
                        } catch (e) {}
                        return '';
                    }
                    function clearStaleFinishedState() {
                        try {
                            if (window.CBTKioskClearExamState) window.CBTKioskClearExamState();
                            else if (window.sessionStorage) {
                                sessionStorage.removeItem('cbt_kiosk_exam_finished');
                                sessionStorage.removeItem('cbt_kiosk_ws_token');
                            }
                        } catch (e) {}
                        hasFinishedExam = false;
                    }
                    var fallbackTried = false;
                    function requestLoginExitToken() {
                        exitBtn.disabled = true;
                        exitBtn.textContent = 'Memeriksa status perangkat…';
                        if (exitErrEl) exitErrEl.style.display = 'none';
                        fetch(base + '/api/kiosk/login-exit-token', {
                            method: 'POST',
                            credentials: 'include',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/x-www-form-urlencoded',
                                'X-Requested-With': 'kiosk-bundle'
                            },
                            body: 'device_id=' + encodeURIComponent(getDeviceId())
                        }).then(function (r) {
                            return r.json().catch(function () { return null; }).then(function (d) { return { ok: r.ok, d: d }; });
                        }).then(function (res) {
                            if (res && res.ok && res.d && res.d.status === 'ok' && res.d.token) {
                                exitBtn.textContent = 'Melepas kunci kiosk…';
                                window.CommsBridge.requestExit(res.d.token);
                            } else {
                                exitBtn.disabled = false;
                                exitBtn.textContent = 'Keluar dari Aplikasi Kiosk';
                                showExitErr((res && res.d && res.d.message) || 'Kunci kiosk belum bisa dilepas. Minta bantuan pengawas.');
                            }
                        }).catch(function () {
                            exitBtn.disabled = false;
                            exitBtn.textContent = 'Keluar dari Aplikasi Kiosk';
                            showExitErr('Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.');
                        });
                    }
                    window.addEventListener('exit_denied', function () {
                        if (hasFinishedExam && canPreExamExit && !fallbackTried) {
                            fallbackTried = true;
                            clearStaleFinishedState();
                            requestLoginExitToken();
                            return;
                        }
                        exitBtn.disabled = false;
                        exitBtn.textContent = hasFinishedExam ? 'Keluar dari Ujian' : 'Keluar dari Aplikasi Kiosk';
                        showExitErr('Kunci ujian belum bisa dilepas. Minta bantuan pengawas.');
                    });
        function askDashConfirm(title, sub, onYes) {
            var old = document.getElementById('cbtDashConfirm');
            if (old) old.remove();
            var bd = document.createElement('div');
            bd.id = 'cbtDashConfirm';
            bd.className = 'k-confirm-backdrop';
            bd.setAttribute('role', 'dialog');
            bd.setAttribute('aria-modal', 'true');
            var box = document.createElement('div');
            box.className = 'k-confirm-dialog';

            var ttl = document.createElement('div');
            ttl.className = 'k-confirm-dialog__title';
            ttl.textContent = title;

            var desc = document.createElement('div');
            desc.className = 'k-confirm-dialog__sub';
            desc.textContent = sub;

            var act = document.createElement('div');
            act.className = 'k-confirm-actions';

            var btnNo = document.createElement('button');
            btnNo.type = 'button';
            btnNo.className = 'k-btn k-btn--ghost';
            btnNo.textContent = 'Batal';

            var btnYes = document.createElement('button');
            btnYes.type = 'button';
            btnYes.className = 'k-btn';
            btnYes.textContent = 'Ya, Lanjutkan';

            act.appendChild(btnNo);
            act.appendChild(btnYes);
            box.appendChild(ttl);
            box.appendChild(desc);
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

                    exitBtn.onclick = function () {
                        if (hasFinishedExam && window.CBTKioskRequestExit) {
                            if (!window.CBTKioskRequestExit()) return;
                            exitBtn.disabled = true;
                            exitBtn.textContent = 'Melepas kunci ujian…';
                            if (exitErrEl) exitErrEl.style.display = 'none';
                            return;
                        }
                        askDashConfirm('Keluar dari Aplikasi Kiosk?', 'Kunci perangkat akan dilepas jika tidak ada sesi ujian aktif.', requestLoginExitToken);
                    };
                    exitCard.appendChild(exitBtn);
                    list.appendChild(exitCard);
                }
            })
            .catch(function () {
                showError('Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.', true);
            });

        document.getElementById('btnLogout').addEventListener('click', function () {
            var btn = this;
            askDashConfirm('Keluar dari Akun Ini?', 'Sesi login Anda pada perangkat ini akan diakhiri.', function () {
                btn.disabled = true;
                btn.textContent = 'Keluar…';
                function clearAndGoLogin() {
                    try {
                        if (window.CBTKioskClearExamState) window.CBTKioskClearExamState();
                        else if (window.sessionStorage) {
                            sessionStorage.removeItem('cbt_kiosk_exam_finished');
                            sessionStorage.removeItem('cbt_kiosk_ws_token');
                        }
                    } catch (e) {}
                    location.href = 'login.html';
                }
                fetch(base + '/logout', {
                    method: 'POST',
                    credentials: 'include',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'kiosk-bundle' }
                }).then(clearAndGoLogin).catch(function () {
                    // Sesi server mungkin sudah hilang; tetap kembalikan ke login.
                    clearAndGoLogin();
                });
            });
        });
    })();
</script>
</body></html>
