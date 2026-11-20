const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const vm = require('node:vm');
const test = require('node:test');
const assert = require('node:assert/strict');

function createExamConsentFixture(file, env = {}) {
    const isStatic = file.endsWith('.js');
    let source = readFileSync(resolve(__dirname, '../..', file), 'utf8');
    source = source.replace(/<\?php if \(!\$isAntiCheatEnabled[\s\S]*?<\?php endif; \?>/g, '')
        .replace(/<\?=[\s\S]*?\?>/g, () => JSON.stringify({ enabled: true, max_strikes: 3, auto_submit_on_cheat: false }))
        .replace(/<\?php[\s\S]*?\?>/g, '');
    const marker = isStatic ? '// ═══ ANTI-CHEAT ENGINE' : '//  3. ANTI-CHEAT ENGINE';
    const begin = source.indexOf('(function() {', source.indexOf(marker));
    const end = isStatic ? source.indexOf('// ═══ BOOT', begin) : source.indexOf('//  4. IMAGE LIGHTBOX', begin);

    const elements = Object.fromEntries([
        'examContent', 'suspendOverlay', 'strikeCount', 'maxStrikes', 'suspendTimerDisplay',
        'fullscreenConsentOverlay', 'btnFsConsentEnter', 'btnFsConsentWaive', 'fsConsentAlert',
    ].map(id => [id, { style: { display: 'none' }, disabled: false, textContent: '', addEventListener() {} }]));

    const handlers = { document: {}, window: {} };
    const calls = [];
    let now = 100000;
    const context = {
        examStarted: true, isSuspended: false, isLocked: false, isSubmitting: false,
        ATTEMPT_ID: 33, API: '', REPORT_CHEAT_URL: '/report', DEVICE_STATUS_URL: '/api/exam/device-status',
        LOGIN_URL: '/login', DASHBOARD_URL: '/dashboard', FETCH_TIMEOUT_MS: 15000,
        EXAM_CONFIG: { testId: 7, antiCheat: { enabled: true, max_strikes: 3 } }, APP_CONFIG: {},
        navigator: { userAgent: env.userAgent || '' },
        SafeExamBrowser: env.SafeExamBrowser,
        screen: { width: 390, height: 844 }, innerWidth: 390, innerHeight: 844,
        document: {
            hidden: false, fullscreenElement: null,
            documentElement: {},
            hasFocus: () => true,
            getElementById: id => elements[id],
            addEventListener: (name, cb) => (handlers.document[name] ??= []).push(cb),
        },
        addEventListener: (name, cb) => (handlers.window[name] ??= []).push(cb),
        Date: class extends Date { static now() { return now; } },
        AbortSignal, FormData,
        requestAnimationFrame() {},
        setTimeout() { return 1; }, clearTimeout() {},
        setInterval() { return 1; }, clearInterval() {},
        $: { ajax(opts) { calls.push({ url: opts.url, opts }); if (opts.success) opts.success({ status: 'success', action: 'none' }); } },
        fetch: async (url, opts) => {
            calls.push({ url, opts });
            return { ok: true, status: 200, headers: new Headers(), json: async () => ({ status: 'success', action: 'none' }) };
        },
        buildFormData: obj => obj, updateCsrf() {},
        Swal: { fire: async () => ({}) },
        location: { href: '', replace() {} },
        console: { warn() {}, error() {}, log() {} },
    };
    context.window = context;
    vm.createContext(context);
    if (isStatic) {
        const helpers = source.slice(source.indexOf('    const APP_CFG ='), source.indexOf('    async function logoutAndRedirect'));
        vm.runInContext(helpers, context);
    }
    vm.runInContext(source.slice(begin, end).replace(/\/\/ ═+\s*$/, ''), context);
    return { context, elements, calls, handlers };
}

for (const file of ['app/Views/student/exam/take.php', 'public/assets/exam-app.js']) {
    test(file + ': SafeExamBrowser skips fullscreen consent overlay while keeping visibility/blur anti-cheat active', async () => {
        const f = createExamConsentFixture(file, {
            userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/605.1.15 SEB/3.7.1',
            SafeExamBrowser: { security: { updateKeys(cb) { cb(); }, configKey: 'a'.repeat(64) } },
        });

        const prompted = f.context.__fullscreenConsent.maybePrompt();
        assert.equal(prompted, false);
        assert.equal(f.elements.fullscreenConsentOverlay.style.display, 'none');

        // Simulasikan pindah aplikasi/notifikasi -> tetap melapor tab_switch, bukan fullscreen_exit
        for (const fn of f.handlers.window.blur || []) fn();
        for (let i = 0; i < 20; i++) await Promise.resolve();
        assert.equal(f.calls.length, 1);
        assert.match(f.calls[0].url, /report/);
    });
}

test('app/Views/proctor/live.php: displays SEB badge, filter, and does not mark SEB students as flagged', () => {
    const rawHtml = readFileSync(resolve(__dirname, '../../app/Views/proctor/live.php'), 'utf8');
    assert.ok(rawHtml.includes("return 'SEB';"));
    const scriptStart = rawHtml.indexOf('function proctorLiveDashboard()');
    const scriptEnd = rawHtml.indexOf('</script>', scriptStart);
    let script = rawHtml.slice(scriptStart, scriptEnd);
    script = script.replace('<?= session(\'role\') === \'guru\' ? \'true\' : \'false\' ?>', 'false')
        .replace('<?= (int) $test->id ?>', '5')
        .replace('<?= json_encode($attempts) ?>', JSON.stringify([
            {
                attempt_id: 201, user_id: 21, firstname: 'Nadia', lastname: 'SEB',
                username: 'nadia21', is_online: true, cheat_strikes: 0, status: 1,
                device_class: 'seb', kiosk_bypass: false, fullscreen_status: '',
            },
            {
                attempt_id: 202, user_id: 22, firstname: 'Rian', lastname: 'Safari',
                username: 'rian22', is_online: true, cheat_strikes: 0, status: 1,
                device_class: 'iphone', kiosk_bypass: true, fullscreen_status: 'unsupported',
            },
        ]))
        .replace(/<\?=[\s\S]*?\?>/g, '""');

    const ctx = {
        window: { APP_CONFIG: { status: { banned: 2, finished: 3 } } },
        APP_CFG: { status: { banned: 2, finished: 3 } },
        bootstrap: { Modal: function () { return { show() {}, hide() {} }; } },
        WebSocket: function () { return { close() {} }; },
        document: { querySelector: () => ({ getAttribute: () => '' }) },
        setTimeout, clearTimeout,
    };
    vm.createContext(ctx);
    vm.runInContext(script + '\nvar dash = proctorLiveDashboard(); dash.$refs = { reportModal: {} }; dash.initDashboard();', ctx);

    assert.equal(ctx.dash.sebCount, 1);
    assert.equal(ctx.dash.flaggedCount, 1);
    assert.equal(ctx.dash.isStudentFlagged(ctx.dash.students[0]), false);
    assert.equal(ctx.dash.deviceBadgeLabel(ctx.dash.students[0]), 'SEB');
    ctx.dash.deviceFilter = 'seb';
    assert.deepEqual(Array.from(ctx.dash.filteredStudents, s => s.user_id), [21]);
});

test('static_exam_template.php: boot self-heals seb_required via SafeExamBrowser.security.updateKeys -> /api/seb/verify', async () => {
    const template = readFileSync(resolve(__dirname, '../../app/Views/admin/static/static_exam_template.php'), 'utf8');
    const bootAnchor = template.indexOf('// ── Boot-first');
    const headStart = template.lastIndexOf('(function () {', bootAnchor);
    const headEnd = template.indexOf('</script>', bootAnchor);
    let bootScript = template.slice(headStart, headEnd)
        .replace('<?= json_encode($apiBaseUrl) ?>', JSON.stringify('https://cbt.example.test'))
        .replace('<?= (int) $test->id ?>', '9');

    const requests = [];
    let initAttempt = 0;
    const ctx = {
        AbortSignal, URLSearchParams,
        document: { addEventListener() {}, getElementById: () => null },
        setInterval: () => 1, clearInterval() {}, setTimeout, clearTimeout,
        SafeExamBrowser: {
            security: {
                configKey: 'b'.repeat(64),
                updateKeys(cb) { cb(); },
            },
        },
        fetch: async (url, opts) => {
            requests.push({ url, opts });
            if (url.endsWith('/health')) {
                return { ok: true, status: 200, headers: new Headers({ 'X-CSRF-TOKEN': 'csrf-123' }) };
            }
            if (url.endsWith('/api/seb/verify')) {
                return { ok: true, status: 200, headers: new Headers(), json: async () => ({ status: 'success' }) };
            }
            if (url.endsWith('/api/exam/init')) {
                initAttempt++;
                if (initAttempt === 1) {
                    return { ok: false, status: 403, headers: new Headers(), json: async () => ({ status: 'error', reason: 'seb_required' }) };
                }
                return { ok: true, status: 200, headers: new Headers(), json: async () => ({ status: 'success', questions: [], answers: {} }) };
            }
            throw new Error('Unexpected URL ' + url);
        },
    };
    ctx.window = ctx;
    ctx.location = { href: 'https://cbt.example.test/static/2026-11/ujian.html#q1' };
    vm.createContext(ctx);
    vm.runInContext(bootScript, ctx);
    const result = await ctx.window.__bootPromise;

    assert.equal(result.status, 'success');
    assert.equal(initAttempt, 2);
    assert.ok(requests.some(r => r.url === 'https://cbt.example.test/api/seb/verify'));
    const verifyReq = requests.find(r => r.url === 'https://cbt.example.test/api/seb/verify');
    assert.match(verifyReq.opts.body, /url=https%3A%2F%2Fcbt\.example\.test%2Fstatic%2F2026-11%2Fujian\.html/);
    assert.match(verifyReq.opts.body, new RegExp('config_key_hash=' + 'b'.repeat(64)));
});

test('static_exam_template.php: boot self-heals seb_unverified and adopts refreshed CSRF from /api/seb/verify', async () => {
    const template = readFileSync(resolve(__dirname, '../../app/Views/admin/static/static_exam_template.php'), 'utf8');
    const bootAnchor = template.indexOf('// ── Boot-first');
    const headStart = template.lastIndexOf('(function () {', bootAnchor);
    const headEnd = template.indexOf('</script>', bootAnchor);
    let bootScript = template.slice(headStart, headEnd)
        .replace('<?= json_encode($apiBaseUrl) ?>', JSON.stringify('https://cbt.example.test'))
        .replace('<?= (int) $test->id ?>', '9');

    const initCsrfSeen = [];
    let initAttempt = 0;
    const ctx = {
        AbortSignal, URLSearchParams,
        document: { addEventListener() {}, getElementById: () => null },
        setInterval: () => 1, clearInterval() {}, setTimeout, clearTimeout,
        SafeExamBrowser: {
            security: {
                configKey: 'c'.repeat(64),
                updateKeys(cb) {
                    assert.ok(cb && cb.name && typeof ctx.window[cb.name] === 'function', 'iOS WKWebView updateKeys requires named global callback');
                    ctx.window[cb.name]();
                },
            },
        },
        fetch: async (url, opts) => {
            if (url.endsWith('/health')) {
                return { ok: true, status: 200, headers: new Headers({ 'X-CSRF-TOKEN': 'csrf-1' }) };
            }
            if (url.endsWith('/api/seb/verify')) {
                return {
                    ok: true, status: 200, headers: new Headers(),
                    json: async () => ({ status: 'success', csrf_token: 'csrf-healed' }),
                };
            }
            if (url.endsWith('/api/exam/init')) {
                initAttempt++;
                initCsrfSeen.push(opts?.headers?.['X-CSRF-TOKEN']);
                if (initAttempt === 1) {
                    return { ok: false, status: 403, headers: new Headers(), json: async () => ({ status: 'error', reason: 'seb_unverified', csrf_token: 'csrf-403' }) };
                }
                return { ok: true, status: 200, headers: new Headers(), json: async () => ({ status: 'success', questions: [], answers: {} }) };
            }
            throw new Error('Unexpected URL ' + url);
        },
    };
    ctx.window = ctx;
    ctx.location = { href: 'https://cbt.example.test/static/2026-11/ujian.html' };
    vm.createContext(ctx);
    vm.runInContext(bootScript, ctx);
    const result = await ctx.window.__bootPromise;

    assert.equal(result.status, 'success');
    assert.deepEqual(initCsrfSeen, ['csrf-1', 'csrf-healed']);
});

test('exam-app.js and take.php: trySebSelfHeal sends configKeyHash to /api/seb/verify and updates CSRF', async () => {
    for (const file of ['public/assets/exam-app.js', 'app/Views/student/exam/take.php']) {
        let source = readFileSync(resolve(__dirname, '../..', file), 'utf8').replace(/<\?=[\s\S]*?\?>/g, '0');
        const begin = source.indexOf('function isSebRetryableReason(');
        const end = source.indexOf('async function logoutAndRedirect', begin);
        assert.ok(begin >= 0 && end > begin, `${file}: missing trySebSelfHeal helpers`);

        const calls = [];
        const ajaxHeaders = [];
        const ctx = {
            URLSearchParams,
            API: '',
            APP_CFG: {},
            ATTEMPT_ID: 1,
            MAX_RETRIES: 3,
            CSRF_NAME: 'csrf_test_name',
            CSRF_HASH: 'tok-init',
            EXAM_CONFIG: { csrfName: 'csrf_test_name', csrfToken: 'tok-init' },
            $: { ajaxSetup: (cfg) => ajaxHeaders.push(cfg?.headers?.['X-CSRF-TOKEN']) },
            updateCsrf: (res) => { if (res?.csrf_token) ctx.CSRF_HASH = res.csrf_token; },
            SafeExamBrowser: {
                security: {
                    configKey: 'd'.repeat(64),
                    updateKeys(cb) {
                        assert.ok(cb && cb.name && typeof ctx.window[cb.name] === 'function', `${file}: updateKeys requires named global callback`);
                        ctx.window[cb.name]();
                    },
                },
            },
            location: { href: 'https://cbt.example.test/student/exam/take/5#q2' },
            setTimeout, clearTimeout,
            fetch: async (url, opts) => {
                calls.push({ url, opts });
                return { ok: true, status: 200, json: async () => ({ status: 'success', csrf_token: 'tok-fresh' }) };
            },
        };
        ctx.window = ctx;
        const snippet = file.endsWith('.php')
            ? `let currentCsrfToken = 'tok-init'; const SEB_VERIFY_URL = '/api/seb/verify'; const CSRF_TOKEN_NAME = 'csrf_test_name'; function applyCsrfToken(n, p){ const t = n || (p && p.csrf_token) || ''; if(t){ currentCsrfToken=t; $.ajaxSetup({headers:{'X-CSRF-TOKEN':t}}); } }\n` + source.slice(begin, end)
            : source.slice(begin, end);

        vm.createContext(ctx);
        vm.runInContext(snippet, ctx);
        assert.equal(ctx.isSebRetryableReason({ reason: 'seb_unverified' }), true, `${file}: seb_unverified is retryable`);
        assert.equal(ctx.isSebRetryableReason({ reason: 'seb_config_mismatch' }), false, `${file}: seb_config_mismatch does not loop self-heal`);

        const healed = await ctx.window.trySebSelfHeal({ reason: 'seb_unverified', csrf_token: 'tok-403' });
        assert.equal(healed, true, `${file}: self-heal returns true`);
        assert.equal(calls.length, 1);
        assert.match(calls[0].url, /\/api\/seb\/verify$/);
        assert.equal(calls[0].opts.headers['X-SafeExamBrowser-ConfigKeyHash'], 'd'.repeat(64));
        if (file.endsWith('.js')) {
            assert.equal(ctx.EXAM_CONFIG.csrfToken, 'tok-fresh');
        } else {
            assert.ok(ajaxHeaders.includes('tok-fresh'));
        }
    }
});

test('exam-app.js and take.php: extend_time prefers explicit end_time_ms while preserving legacy fallback', () => {
    const examApp = readFileSync(resolve(__dirname, '../../public/assets/exam-app.js'), 'utf8');
    const takePhp = readFileSync(resolve(__dirname, '../../app/Views/student/exam/take.php'), 'utf8');

    assert.match(examApp, /if\s*\(Number\.isFinite\(Number\(d\.end_time_ms\)\)\s*&&\s*Number\(d\.end_time_ms\)\s*>\s*0\)\s*\{\s*this\.endTimeMs\s*=\s*Number\(d\.end_time_ms\);/);
    assert.match(examApp, /this\.endTimeMs\s*=\s*baseBeginMs\s*\+\s*\(this\.durationMinutes\s*\*\s*60\s*\*\s*1000\);/);
    assert.match(takePhp, /if\s*\(Number\.isFinite\(Number\(data\.end_time_ms\)\)\s*&&\s*Number\(data\.end_time_ms\)\s*>\s*0\)\s*\{\s*this\.endTimeMs\s*=\s*Number\(data\.end_time_ms\);/);
    assert.match(takePhp, /this\.endTimeMs\s*=\s*\(startTime\s*\|\|\s*beginTimeMs\s*\|\|\s*Date\.now\(\)\)\s*\+\s*\(durationMin\s*\*\s*60\s*\*\s*1000\);/);
});

test('bundle/exam.php sends X-Requested-With kiosk-bundle + device_id on init and re-arms CommsBridge in ready()', async () => {
    const raw = readFileSync(resolve(__dirname, '../../app/Views/bundle/exam.php'), 'utf8');
    const sStart = raw.indexOf('<script>') + 8;
    const sEnd = raw.indexOf('</script>', sStart);
    const script = raw.slice(sStart, sEnd);

    const storage = new Map([['cbt_kiosk_exam_finished', '1']]);
    const commsCalls = [];
    const fetchCalls = [];
    const el = () => ({ style: {}, textContent: '', value: '', innerHTML: '', appendChild() {}, addEventListener() {} });

    const ctx = {
        window: {
            KIOSK_BASE_URL: 'https://cbt.example.test',
            location: { search: '?test_id=12' },
            dispatchEvent() {},
            CommsBridge: {
                getDeviceId: () => 'dev-android-abc123',
                startKiosk: (tid, tok) => commsCalls.push(['startKiosk', tid, tok]),
                setExamActive: (active) => commsCalls.push(['setExamActive', active]),
            },
        },
        document: { getElementById: () => el() },
        sessionStorage: {
            getItem: (k) => (storage.has(k) ? storage.get(k) : null),
            setItem: (k, v) => storage.set(k, String(v)),
            removeItem: (k) => storage.delete(k),
        },
        URLSearchParams,
        Event: class { constructor(t) { this.type = t; } },
        encodeURIComponent,
        setTimeout, clearTimeout,
        setInterval: () => 1, clearInterval: () => {},
        fetch: async (url, opts) => {
            fetchCalls.push({ url, opts });
            return {
                status: 200,
                json: async () => ({
                    status: 'success',
                    attempt_id: 55,
                    ws_token: 'ws-new-99',
                    csrf_name: 'csrf_test_name',
                    csrf_token: 'csrf-99',
                    user: { firstname: 'Budi', lastname: 'Santoso' },
                    test: {
                        id: 12, name: 'Matematika', duration_minutes: 90,
                        passing_score: 75, max_score: 100, show_menu: 1,
                        allow_noanswer: 1, auto_logout_on_timeout: 0, auto_submit_on_cheat: 0,
                        started_at_ms: 1700000000000, begin_time_ms: 1700000000000,
                        end_time_ms: 1700005400000, server_now_ms: 1700000100000,
                        exam_mode: 'dynamic',
                    },
                    questions: [],
                    answers: {},
                }),
            };
        },
    };
    ctx.window.location = ctx.window.location;
    vm.runInNewContext(script, ctx);
    await new Promise((r) => setTimeout(r, 20));

    assert.equal(fetchCalls.length, 1);
    assert.equal(fetchCalls[0].opts.headers['X-Requested-With'], 'kiosk-bundle');
    assert.equal(fetchCalls[0].opts.headers['X-Kiosk-Device-Id'], 'dev-android-abc123');
    assert.match(fetchCalls[0].url, /device_id=dev-android-abc123/);
    assert.equal(storage.has('cbt_kiosk_exam_finished'), false);
    assert.equal(storage.get('cbt_kiosk_ws_token'), 'ws-new-99');
    assert.equal(ctx.window.EXAM_CONFIG.endTimeMs, 1700005400000);
    assert.deepEqual(commsCalls, [
        ['startKiosk', '12', 'ws-new-99'],
        ['setExamActive', true],
    ]);
});

test('views/admin/kiosk/live.php and devices.php use local Alpine asset and separate Live EXAMBRO actions', () => {
    const live = readFileSync(resolve(__dirname, '../../app/Views/admin/kiosk/live.php'), 'utf8');
    const devices = readFileSync(resolve(__dirname, '../../app/Views/admin/kiosk/devices.php'), 'utf8');

    assert.doesNotMatch(live, /cdn\.jsdelivr\.net|unpkg\.com/);
    assert.doesNotMatch(devices, /cdn\.jsdelivr\.net|unpkg\.com/);
    assert.match(live, /vendor\/alpinejs\/alpine\.min\.js/);
    assert.match(devices, /vendor\/alpinejs\/alpine\.min\.js/);

    assert.match(live, /resume_kiosk/);
    assert.match(live, /ban_device/);
    assert.match(live, /unlock_device/);
    assert.match(live, /redis_degraded/);
    assert.match(live, /\/admin\/suspend/);
    assert.doesNotMatch(live, /data-bs-toggle="dropdown"|dropdown-menu/);
    assert.doesNotMatch(live, /sendAction\([^)]*'(?:lock|eject_lock)'/);
});

test('iPadOS Desktop Safari detection shows SEB launch banner only for Macintosh + maxTouchPoints > 1 outside SEB/Kiosk', () => {
    for (const file of ['app/Views/auth/login.php', 'app/Views/student/dashboard.php']) {
        const raw = readFileSync(resolve(__dirname, '../..', file), 'utf8');
        const idx = raw.indexOf('id="sebLaunchBanner"');
        assert.ok(idx > 0, `${file}: missing #sebLaunchBanner`);
        const sStart = raw.indexOf('<script>', idx);
        const sEnd = raw.indexOf('</script>', sStart);
        const script = raw.slice(sStart + 8, sEnd);

        const runWith = (ua, maxTouchPoints, extraWin = {}) => {
            const classSet = new Set(['d-none']);
            const bannerEl = {
                style: { display: 'none' },
                classList: {
                    remove: (c) => classSet.delete(c),
                    contains: (c) => classSet.has(c),
                },
            };
            const ctx = {
                window: { ...extraWin },
                navigator: { userAgent: ua, maxTouchPoints },
                document: { getElementById: (id) => (id === 'sebLaunchBanner' ? bannerEl : null) },
            };
            vm.runInNewContext(script, ctx);
            return {
                display: bannerEl.style.display,
                hasDNone: bannerEl.classList.contains('d-none'),
            };
        };

        const ipad = runWith('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Safari/605.1.15', 5);
        assert.ok(ipad.display !== 'none' || !ipad.hasDNone, `${file}: iPadOS must reveal banner`);

        const realMac = runWith('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Safari/605.1.15', 0);
        assert.equal(realMac.display, 'none', `${file}: real macOS desktop must stay hidden`);
        assert.equal(realMac.hasDNone, true, `${file}: real macOS desktop keeps d-none`);

        const insideSeb = runWith('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) SEB/3.7.1', 5, { SafeExamBrowser: {} });
        assert.equal(insideSeb.display, 'none', `${file}: inside SEB must stay hidden`);
        assert.equal(insideSeb.hasDNone, true, `${file}: inside SEB keeps d-none`);
    }
});

test('auth/login.php and bundle views gate exit buttons strictly to SEB and Android CommsBridge', () => {
    const authLogin = readFileSync(resolve(__dirname, '../../app/Views/auth/login.php'), 'utf8');
    const bundleLogin = readFileSync(resolve(__dirname, '../../app/Views/bundle/login.php'), 'utf8');
    const bundleDash = readFileSync(resolve(__dirname, '../../app/Views/bundle/dashboard.php'), 'utf8');

    assert.match(authLogin, /SebService::isEnabled\(\)\s*&&\s*\\?App\\Libraries\\SebService::isSebRequest/);
    assert.match(authLogin, /id="sebLoginQuitLink"/);
    assert.match(authLogin, /id="webKioskExitWrap" style="display: none;/);
    assert.match(authLogin, /typeof window\.CommsBridge\.requestExit === 'function'/);

    assert.match(bundleLogin, /id="kioskExitWrap" style="display:none;/);
    assert.match(bundleLogin, /\/api\/kiosk\/login-exit-token/);
    assert.match(bundleLogin, /window\.CommsBridge\.requestExit/);

    assert.match(bundleDash, /j\.has_pending_attempts === false/);
    assert.match(bundleDash, /\/api\/kiosk\/login-exit-token/);
});

test('nginx and views expose SEB Institution URL auto-config (.well-known & safeexambrowser) before dotfile deny rule', () => {
    const nginxConf = readFileSync(resolve(__dirname, '../../../docker/nginx/default.conf'), 'utf8');
    const wkMatch = nginxConf.match(/^\s*location = \/\.well-known\/SEBClientSettings\.seb\s*\{/m);
    const dotMatch = nginxConf.match(/^\s*location ~ \/\\\.\s*\{/m);
    assert.ok(wkMatch && wkMatch.index > 0, 'docker/nginx/default.conf must allow /.well-known/SEBClientSettings.seb');
    assert.ok(dotMatch && dotMatch.index > wkMatch.index, 'location = /.well-known/SEBClientSettings.seb must precede location ~ /\\.');

    const authLogin = readFileSync(resolve(__dirname, '../../app/Views/auth/login.php'), 'utf8');
    const studentDash = readFileSync(resolve(__dirname, '../../app/Views/student/dashboard.php'), 'utf8');
    const kioskIndex = readFileSync(resolve(__dirname, '../../app/Views/admin/kiosk/index.php'), 'utf8');

    assert.match(authLogin, /SebService::institutionUrl\(\)/);
    assert.match(studentDash, /SebService::institutionUrl\(\)/);
    assert.match(kioskIndex, /\/safeexambrowser\/SEBClientSettings\.seb/);
    assert.match(kioskIndex, /\/\.well-known\/SEBClientSettings\.seb/);
});

test('auth/login.php and student/dashboard.php use named global callbacks for iOS SEB WKWebView updateKeys and auto-verify on dashboard', async () => {
    const authLogin = readFileSync(resolve(__dirname, '../../app/Views/auth/login.php'), 'utf8');
    const studentDash = readFileSync(resolve(__dirname, '../../app/Views/student/dashboard.php'), 'utf8');

    assert.match(authLogin, /window\.__cbtSebLoginKeysReady\s*=\s*function __cbtSebLoginKeysReady\(/);
    assert.match(authLogin, /seb\.security\.updateKeys\(window\.__cbtSebLoginKeysReady\)/);
    assert.match(studentDash, /id="sebDashVerifyBanner"/);
    assert.match(studentDash, /window\.__cbtSebDashKeysReady\s*=\s*function __cbtSebDashKeysReady\(/);
    assert.match(studentDash, /seb\.security\.updateKeys\(window\.__cbtSebDashKeysReady\)/);

    const anchor = studentDash.indexOf('id="sebDashVerifyBanner"');
    const sStart = studentDash.indexOf('<script>', anchor) + 8;
    const sEnd = studentDash.indexOf('</script>', sStart);
    let script = studentDash.slice(sStart, sEnd)
        .replace("<?= base_url('api/seb/verify') ?>", 'https://cbt.example.test/api/seb/verify')
        .replace(/<\?= esc\(csrf_token\(\)\) \?>/g, 'csrf_test_name')
        .replace(/<\?= esc\(csrf_hash\(\)\) \?>/g, 'tok-dash-1');

    const verifyCalls = [];
    const csrfInput = { value: 'tok-dash-1' };
    const ctx = {
        URLSearchParams,
        document: { readyState: 'complete', getElementById: () => null, querySelectorAll: () => [csrfInput] },
        setTimeout, clearTimeout,
        fetch: async (url, opts) => {
            verifyCalls.push({ url, opts });
            return { ok: true, status: 200, json: async () => ({ status: 'success', csrf_token: 'tok-dash-2' }) };
        },
        SafeExamBrowser: {
            security: {
                configKey: '',
                updateKeys(cb) {
                    assert.ok(cb && cb.name && typeof ctx.window[cb.name] === 'function');
                    ctx.SafeExamBrowser.security.configKey = 'f'.repeat(64);
                    ctx.window[cb.name]();
                },
            },
        },
    };
    ctx.window = ctx;
    ctx.location = { href: 'https://cbt.example.test/student/dashboard#top' };
    vm.runInNewContext(script, ctx);
    await new Promise((r) => setTimeout(r, 20));
    assert.equal(verifyCalls.length, 1);
    assert.equal(verifyCalls[0].url, 'https://cbt.example.test/api/seb/verify');
    assert.equal(verifyCalls[0].opts.headers['X-SafeExamBrowser-ConfigKeyHash'], 'f'.repeat(64));
    assert.equal(csrfInput.value, 'tok-dash-2');
});
