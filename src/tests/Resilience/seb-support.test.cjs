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
