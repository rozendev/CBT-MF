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
        <div id="err" class="k-note k-error" role="alert" style="display:none;margin-bottom:20px"></div>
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
        <p class="k-form-help">Jaga kerahasiaan akun Anda selama ujian.</p>
    </section>
</main>
<script>
    (function () {
        var base = window.KIOSK_BASE_URL;
        localStorage.setItem('kiosk_base_url', base);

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

        function fail(msg) {
            err.textContent = msg;
            err.style.display = 'block';
            btn.disabled = false;
            btn.textContent = 'Masuk';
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
                    fail((res.j && res.j.message) || 'Login gagal.');
                }
            }).catch(function () {
                fail('Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.');
            });
        });
    })();
</script>
</body></html>
