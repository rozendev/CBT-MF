const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const vm = require('node:vm');
const test = require('node:test');
const assert = require('node:assert/strict');
const { CbtProto, protoResponse, decodeReq } = require('./_proto_helper.cjs');

const files = ['app/Views/student/exam/take.php', 'public/assets/exam-app.js'];
function fixture(file) {
    const isStatic = file.endsWith('.js');
    let source = readFileSync(resolve(__dirname, '../..', file), 'utf8');
    source = source.replace(/<\?php if \(!\$isAntiCheatEnabled[\s\S]*?<\?php endif; \?>/g, '')
        .replace(/<\?=([\s\S]*?)\?>/g, (_, expr) => {
            if (/base_url\(['"]\/?login['"]/.test(expr)) return '/login';
            if (/base_url\(['"]\/?student\/dashboard['"]/.test(expr)) return '/dashboard';
            if (expr.includes('csrf_token()')) return 'csrf_test_name';
            if (expr.includes('csrf_hash()')) return 'csrf-init';
            return JSON.stringify({ enabled: true, max_strikes: 3, auto_submit_on_cheat: false });
        })
        .replace(/<\?php[\s\S]*?\?>/g, '');
    const marker = isStatic ? '// ═══ ANTI-CHEAT ENGINE' : '//  3. ANTI-CHEAT ENGINE';
    const begin = source.indexOf('(function() {', source.indexOf(marker));
    const end = isStatic ? source.indexOf('// ═══ BOOT', begin) : source.indexOf('//  4. IMAGE LIGHTBOX', begin);
    const handlers = { document: {}, window: {} }, calls = [], alerts = [], redirects = [], unbanPrompts = [];
    const timers = new Map(); let serial = 0, now = 100000;
    const elements = Object.fromEntries(['examContent', 'suspendOverlay', 'strikeCount', 'maxStrikes', 'suspendTimerDisplay'].map(key => [key, { style: { display: key === 'suspendOverlay' ? 'none' : 'block' } }]));
    const c = {
        CbtProto,
        Headers,
        examStarted: true, isSuspended: false, isLocked: false, isSubmitting: false,
        ATTEMPT_ID: 21, API: '', REPORT_CHEAT_URL: '/report', LOGIN_URL: '/login', DASHBOARD_URL: '/dashboard', FETCH_TIMEOUT_MS: 15000,
        EXAM_CONFIG: { antiCheat: { enabled: true, max_strikes: 3 } }, APP_CONFIG: {},
        screen: { width: 1280, height: 720 }, innerWidth: 1280, innerHeight: 720,
        document: {
            hidden: false, visibilityState: 'visible', fullscreenElement: {},
            hasFocus: () => true, getElementById: id => elements[id],
            addEventListener: (name, callback) => (handlers.document[name] ??= []).push(callback),
            exitFullscreen() { this.fullscreenElement = null; fire('document', 'fullscreenchange'); return Promise.resolve(); },
        },
        addEventListener: (name, callback) => (handlers.window[name] ??= []).push(callback),
        Date: class extends Date { static now() { return now; } }, AbortSignal, FormData,
        requestAnimationFrame() {},
        setTimeout(fn, delay) { const id = ++serial; timers.set(id, { fn, at: now + delay }); return id; },
        clearTimeout(id) { timers.delete(id); },
        setInterval(fn, delay) { const id = ++serial; timers.set(id, { fn, at: now + delay, interval: delay }); return id; },
        clearInterval(id) { timers.delete(id); },
        $: { ajax(opts) { calls.push({ opts }); } },
        fetch(url, opts) { return new Promise(resolve => calls.push({ url, opts, resolve })); },
        buildFormData: value => value, updateCsrf() {},
        Swal: { fire(...args) { alerts.push(args); return Promise.resolve(); } },
        logoutAndRedirect(url) { redirects.push(url); return Promise.resolve(); },
        promptUnbanOrRedirect(title, message, loginUrl, accessToken) {
            unbanPrompts.push({ title, message, loginUrl, accessToken });
            return c.logoutAndRedirect(loginUrl);
        },
        redirectReplace: url => redirects.push(url), location: { href: '', replace: url => redirects.push(url) },
        console: { warn() {}, error() {}, log() {} },
    };
    c.window = c;
    vm.createContext(c);
    {
        const helpers = source.slice(source.indexOf('    const APP_CFG ='), source.indexOf('    async function logoutAndRedirect'));
        vm.runInContext(helpers, c);
    }
    vm.runInContext(source.slice(begin, end).replace(/\/\/ ═+\s*$/, ''), c);
    const methods = ['initRealtimeLifecycle', 'stopRealtime'].map(name => {
        const match = new RegExp('^([ ]+)' + name + '\\(', 'm').exec(source);
        return source.slice(match.index, source.indexOf('\n' + match[1] + '}', match.index) + match[1].length + 2);
    });
    const realtime = vm.runInContext('({' + methods.join(',\n') + '})', c);
    Object.assign(realtime, { stopStatusPolling() {}, initWebSocket() {}, scheduleAutoSync() {}, enqueueRequest() {} });
    function fire(target, name) { for (const fn of handlers[target][name] || []) fn(); }
    async function flush() { for (let i = 0; i < 40; i++) await Promise.resolve(); }
    async function respond(data, status = 200) {
        await flush();
        const call = calls.at(-1);
        call.resolve(protoResponse('ExamReportCheatResponse', data, { status }));
        await flush();
    }
    async function advance(ms) {
        const until = now + ms;
        for (let i = 0; i < 500; i++) {
            await flush();
            const next = [...timers].filter(([, t]) => t.at <= until).sort((a, b) => a[1].at - b[1].at)[0];
            if (!next) break;
            const [id, timer] = next; now = timer.at;
            if (timer.interval) timer.at += timer.interval; else timers.delete(id);
            timer.fn();
        }
        now = until; await flush();
    }
    return { c, calls, alerts, redirects, unbanPrompts, elements, fire, flush, respond, advance, realtime };
}

for (const file of files) {
    test(file + ': warning 1/3 suspends then resumes without logout', async () => {
        const f = fixture(file); f.fire('window', 'blur'); await f.flush();
        await f.respond({ status: 'success', action: 'suspend', current_strikes: 1, max_strikes: 3, strike: 1, timer: 30 });
        assert.equal(f.elements.suspendOverlay.style.display, 'flex');
        assert.equal(String(f.elements.strikeCount.innerText), '1');
        assert.deepEqual(f.redirects, []);
        await f.advance(30000);
        assert.equal(f.elements.suspendOverlay.style.display, 'none');
        assert.equal(f.elements.examContent.style.display, 'block');
        assert.equal(f.calls.length, 1);
    });
    test(file + ': one focus loss burst produces one request', async () => {
        const f = fixture(file); f.c.document.hidden = true; f.c.document.visibilityState = 'hidden';
        f.fire('document', 'visibilitychange'); f.fire('window', 'blur'); f.fire('document', 'fullscreenchange');
        await f.flush(); assert.equal(f.calls.length, 1);
    });
    test(file + ': a later separate violation still reports after suspend', async () => {
        const f = fixture(file); f.fire('window', 'blur'); await f.flush();
        await f.respond({ status: 'success', action: 'suspend', current_strikes: 1, max_strikes: 3, timer: 2 });
        await f.advance(3000); f.fire('window', 'blur'); await f.flush();
        assert.equal(f.calls.length, 2);
    });
    test(file + ': a recorded fullscreen exit does not become modified-browser during suspend', async () => {
        const f = fixture(file); f.fire('document', 'fullscreenchange');
        f.c.document.fullscreenElement = null; f.fire('document', 'fullscreenchange'); await f.flush();
        await f.respond({ status: 'success', action: 'suspend', current_strikes: 1, max_strikes: 3, strike: 1, timer: 30 });
        await f.advance(20000); assert.equal(f.calls.length, 1);
    });
    test(file + ': storage failure neither retries violation nor claims a ban', async () => {
        const f = fixture(file); f.fire('window', 'blur'); await f.flush();
        await f.respond({ status: 'error', message: 'write failed' }, 503);
        await f.advance(60000);
        assert.equal(f.calls.length, 1); assert.deepEqual(f.redirects, []);
        assert.equal(f.elements.examContent.style.display, 'block');
        assert.ok(f.alerts.some(args => JSON.stringify(args).includes('Laporan')));
    });
    test(file + ': terminal event wins over a late warning response', async () => {
        const f = fixture(file); f.fire('window', 'blur'); await f.flush();
        f.c.__antiCheat.stop();
        await f.respond({ status: 'success', action: 'suspend', current_strikes: 1, timer: 2 });
        await f.advance(3000);
        assert.equal(f.elements.examContent.style.display, 'none');
        assert.equal(f.elements.suspendOverlay.style.display, 'none');
        f.fire('window', 'blur'); await f.flush(); assert.equal(f.calls.length, 1);
    });
    test(file + ': pagehide and BFCache restore keep the exam usable', async () => {
        const f = fixture(file); f.realtime.initRealtimeLifecycle();
        f.fire('window', 'pagehide'); f.fire('window', 'pageshow');
        assert.equal(f.elements.examContent.style.display, 'block');
        f.fire('window', 'blur'); await f.flush(); assert.equal(f.calls.length, 1);
        f.realtime.stopRealtime();
        assert.equal(f.elements.examContent.style.display, 'none');
    });
    test(file + ': BFCache return preserves an ongoing suspend', async () => {
        const f = fixture(file); f.realtime.initRealtimeLifecycle();
        f.fire('window', 'blur'); await f.flush();
        await f.respond({ status: 'success', action: 'suspend', current_strikes: 1, timer: 30 });
        f.fire('window', 'pagehide'); f.fire('window', 'pageshow');
        assert.equal(f.elements.suspendOverlay.style.display, 'flex');
        await f.advance(30000);
        assert.equal(f.elements.examContent.style.display, 'block');
        assert.equal(f.calls.length, 1);
    });
    test(file + ': none keeps working, lock logs out, auto-submit goes to results', async () => {
        for (const action of ['none', 'lock', 'auto_submitted']) {
            const f = fixture(file); f.fire('window', 'blur'); await f.flush();
            await f.respond({
                status: 'success',
                action,
                current_strikes: action === 'lock' ? 3 : 0,
                max_strikes: 3,
                message: 'Server decision',
                redirect: '/results',
                access_request_token: action === 'lock' ? 'tok-lock-123' : undefined,
            });
            if (action === 'none') assert.deepEqual(f.redirects, []);
            else if (action === 'lock') {
                assert.deepEqual(f.redirects, ['/login']);
                assert.equal(f.unbanPrompts.length, 1);
                assert.equal(f.unbanPrompts[0].accessToken, 'tok-lock-123');
            }
            else assert.ok(f.redirects.includes('/results') || f.c.location.href === '/results');
        }
    });
}

function consentFixture(file, opts = {}) {
    const isStatic = file.endsWith('.js');
    let source = readFileSync(resolve(__dirname, '../..', file), 'utf8');
    source = source.replace(/<\?php if \(!\$isAntiCheatEnabled[\s\S]*?<\?php endif; \?>/g, '')
        .replace(/<\?=[\s\S]*?\?>/g, () => JSON.stringify({ enabled: true, max_strikes: 3, auto_submit_on_cheat: !!opts.autoSubmitOnly }))
        .replace(/<\?php[\s\S]*?\?>/g, '');
    const marker = isStatic ? '// ═══ ANTI-CHEAT ENGINE' : '//  3. ANTI-CHEAT ENGINE';
    const begin = source.indexOf('(function() {', source.indexOf(marker));
    const end = isStatic ? source.indexOf('// ═══ BOOT', begin) : source.indexOf('//  4. IMAGE LIGHTBOX', begin);

    const handlers = { document: {}, window: {} }, calls = [], alerts = [], redirects = [];
    const timers = new Map(); let serial = 0, now = 100000;
    const mkEl = (display = 'block') => {
        const listeners = {};
        return {
            style: { display }, textContent: '', innerText: '', disabled: false,
            addEventListener: (ev, fn) => (listeners[ev] ??= []).push(fn),
            click() { for (const fn of listeners.click || []) fn(); },
        };
    };
    const elements = {
        examContent: mkEl('block'),
        suspendOverlay: mkEl('none'),
        strikeCount: mkEl('inline'),
        maxStrikes: mkEl('inline'),
        suspendTimerDisplay: mkEl('inline'),
        fullscreenConsentOverlay: mkEl('none'),
        btnFsConsentEnter: mkEl('block'),
        btnFsConsentWaive: mkEl('none'),
        fsConsentAlert: mkEl('none'),
    };
    const docEl = {};
    if (opts.fullscreenApi === 'standard') {
        docEl.requestFullscreen = () => {
            doc.fullscreenElement = docEl;
            fire('document', 'fullscreenchange');
            return Promise.resolve();
        };
    } else if (opts.fullscreenApi === 'webkit') {
        docEl.webkitRequestFullscreen = () => {
            doc.webkitFullscreenElement = docEl;
            fire('document', 'webkitfullscreenchange');
            return undefined; // Older WebKit does not return a Promise
        };
    } else if (opts.fullscreenApi === 'reject') {
        docEl.requestFullscreen = () => Promise.reject(new Error('Permission denied'));
    }

    const doc = {
        hidden: false, visibilityState: 'visible',
        fullscreenElement: null, webkitFullscreenElement: null, msFullscreenElement: null,
        documentElement: docEl,
        hasFocus: () => true,
        getElementById: id => elements[id] || null,
        addEventListener: (name, callback) => (handlers.document[name] ??= []).push(callback),
        exitFullscreen() { this.fullscreenElement = null; fire('document', 'fullscreenchange'); return Promise.resolve(); },
        webkitExitFullscreen() { this.webkitFullscreenElement = null; fire('document', 'webkitfullscreenchange'); },
    };

    const c = {
        examStarted: !isStatic, isSuspended: false, isLocked: false, isSubmitting: false,
        __KIOSK_BUNDLE__: !!opts.kioskBundle,
        CommsBridge: opts.commsBridge || undefined,
        ATTEMPT_ID: 21, TEST_ID: 5, DEVICE_STATUS_URL: '/api/exam/device-status',
        API: '', REPORT_CHEAT_URL: '/report', LOGIN_URL: '/login', DASHBOARD_URL: '/dashboard', FETCH_TIMEOUT_MS: 15000,
        EXAM_CONFIG: { testId: 5, antiCheat: { enabled: opts.acEnabled ?? true, max_strikes: 3, auto_submit_on_cheat: !!opts.autoSubmitOnly } },
        APP_CONFIG: {},
        CbtProto,
        screen: { width: 1280, height: 720 }, innerWidth: 1280, innerHeight: 720,
        document: doc,
        addEventListener: (name, callback) => (handlers.window[name] ??= []).push(callback),
        Date: class extends Date { static now() { return now; } }, AbortSignal, FormData, Headers,
        requestAnimationFrame() {},
        setTimeout(fn, delay) { const id = ++serial; timers.set(id, { fn, at: now + delay }); return id; },
        clearTimeout(id) { timers.delete(id); },
        setInterval(fn, delay) { const id = ++serial; timers.set(id, { fn, at: now + delay, interval: delay }); return id; },
        clearInterval(id) { timers.delete(id); },
        $: {
            ajaxSetup() {},
            ajax(ajaxOpts) {
                calls.push({ url: ajaxOpts.url, opts: ajaxOpts });
                if (ajaxOpts.url && ajaxOpts.url.includes('device-status') && ajaxOpts.success) {
                    ajaxOpts.success({ status: 'success', csrf_token: 'next-csrf' });
                }
            },
        },
        fetch(url, fetchOpts) {
            if (String(url).includes('device-status')) {
                calls.push({ url, opts: fetchOpts });
                return Promise.resolve(protoResponse('ExamDeviceStatusResponse', { status: 'success', csrf_token: 'next-csrf' }));
            }
            return new Promise(resolve => calls.push({ url, opts: fetchOpts, resolve }));
        },
        buildFormData: value => value, updateCsrf() {},
        Swal: { fire(...args) { alerts.push(args); return Promise.resolve(); } },
        logoutAndRedirect(url) { redirects.push(url); return Promise.resolve(); },
        redirectReplace: url => redirects.push(url), location: { href: '', replace: url => redirects.push(url) },
        console: { warn() {}, error() {}, log() {} },
    };
    c.window = c;
    vm.createContext(c);
    {
        const helpers = source.slice(source.indexOf('    const APP_CFG ='), source.indexOf('    async function logoutAndRedirect'));
        vm.runInContext(helpers, c);
    }
    vm.runInContext(source.slice(begin, end).replace(/\/\/ ═+\s*$/, ''), c);
    if (isStatic) {
        c.examStarted = true;
        c.__fullscreenConsent.maybePrompt();
    }

    function fire(target, name) { for (const fn of handlers[target][name] || []) fn(); }
    async function flush() { for (let i = 0; i < 40; i++) await Promise.resolve(); }
    async function respondReport(data, status = 200) {
        await flush();
        const call = calls.filter(item => !String(item.url || '').includes('device-status')).at(-1);
        call.resolve(protoResponse('ExamReportCheatResponse', data, { status }));
        await flush();
    }
    async function advance(ms) {
        const until = now + ms;
        for (let i = 0; i < 500; i++) {
            await flush();
            const next = [...timers].filter(([, t]) => t.at <= until).sort((a, b) => a[1].at - b[1].at)[0];
            if (!next) break;
            const [id, timer] = next; now = timer.at;
            if (timer.interval) timer.at += timer.interval; else timers.delete(id);
            timer.fn();
        }
        now = until; await flush();
    }
    return { c, calls, alerts, elements, doc, fire, flush, respondReport, advance };
}

for (const file of files) {
    test(file + ': consent overlay suppresses tab_switch while open and activates via WebKit fullscreen', async () => {
        const f = consentFixture(file, { fullscreenApi: 'webkit' });
        assert.equal(f.elements.fullscreenConsentOverlay.style.display, 'flex');
        assert.equal(f.c.__fullscreenConsent.isActive(), true);

        // Focus loss & visibilitychange during consent dialog must NOT report cheat strikes
        f.c.document.hidden = true;
        f.fire('document', 'visibilitychange');
        f.fire('window', 'blur');
        f.c.document.hidden = false;
        await f.flush();
        assert.equal(f.calls.length, 0);

        // Trigger WebKit fullscreen (does not return Promise) -> timer completes & records 'active'
        await f.c.__fullscreenConsent.enterClick && (() => {})();
        const enterPromise = f.c.__fullscreenConsent.enterClick();
        await f.advance(200);
        await enterPromise;

        assert.equal(f.elements.fullscreenConsentOverlay.style.display, 'none');
        assert.equal(f.c.__fullscreenConsent.isActive(), false);
        assert.ok(f.calls.some(c => String(c.url).includes('device-status') && decodeReq('ExamDeviceStatusRequest', c.opts.body)?.fullscreen_status === 'active'));
    });

    test(file + ': unsupported fullscreen shows proctor-flagged option, waives fullscreen strikes, keeps tab_switch active', async () => {
        const f = consentFixture(file, { fullscreenApi: 'none' });
        assert.equal(f.elements.fullscreenConsentOverlay.style.display, 'flex');
        assert.equal(f.elements.btnFsConsentEnter.style.display, 'none');
        assert.equal(f.elements.btnFsConsentWaive.style.display, 'block');

        await f.c.__fullscreenConsent.waiveClick();
        assert.equal(f.elements.fullscreenConsentOverlay.style.display, 'none');
        assert.equal(f.c.__fullscreenConsent.isWaived(), true);
        assert.ok(f.calls.some(c => String(c.url).includes('device-status') && decodeReq('ExamDeviceStatusRequest', c.opts.body)?.fullscreen_status === 'unsupported'));

        const beforeViolations = f.calls.length;
        // Fullscreen events & dimension mismatch must NOT fire after waiving
        f.c.innerWidth = 500;
        f.fire('document', 'fullscreenchange');
        f.fire('document', 'webkitfullscreenchange');
        await f.advance(11000);
        assert.equal(f.calls.length, beforeViolations);

        // But tab_switch (blur / hidden) MUST still report!
        f.fire('window', 'blur');
        await f.flush();
        const cheatCalls = f.calls.filter(c => !String(c.url).includes('device-status'));
        assert.equal(cheatCalls.length, 1);
    });

    test(file + ': denied fullscreen reveals waive button, reports denied, and re-prompts after suspend when previously fullscreen', async () => {
        const fDeny = consentFixture(file, { fullscreenApi: 'reject' });
        assert.equal(fDeny.elements.btnFsConsentWaive.style.display, 'none');
        await fDeny.c.__fullscreenConsent.enterClick();
        assert.equal(fDeny.elements.btnFsConsentWaive.style.display, 'block');
        assert.equal(fDeny.elements.fullscreenConsentOverlay.style.display, 'flex');

        await fDeny.c.__fullscreenConsent.waiveClick();
        assert.ok(fDeny.calls.some(c => String(c.url).includes('device-status') && decodeReq('ExamDeviceStatusRequest', c.opts.body)?.fullscreen_status === 'denied'));

        // Standard fullscreen -> manual exit -> suspend -> ends -> consent re-opens without immediate second strike
        const fStd = consentFixture(file, { fullscreenApi: 'standard' });
        await fStd.c.__fullscreenConsent.enterClick();
        assert.equal(fStd.elements.fullscreenConsentOverlay.style.display, 'none');

        fStd.doc.fullscreenElement = null;
        fStd.fire('document', 'fullscreenchange');
        await fStd.respondReport({ status: 'success', action: 'suspend', current_strikes: 1, max_strikes: 3, timer: 5 });
        assert.equal(fStd.elements.suspendOverlay.style.display, 'flex');
        await fStd.advance(5000);

        assert.equal(fStd.elements.suspendOverlay.style.display, 'none');
        assert.equal(fStd.elements.fullscreenConsentOverlay.style.display, 'flex');
    });

    test(file + ': kiosk bundle / CommsBridge skips fullscreen consent overlay and device-status API', async () => {
        for (const extra of [{ kioskBundle: true }, { commsBridge: { requestExit() {} } }]) {
            const f = consentFixture(file, { fullscreenApi: 'none', ...extra });
            assert.equal(f.elements.fullscreenConsentOverlay.style.display, 'none');
            assert.equal(f.c.__fullscreenConsent.maybePrompt(), false);
            assert.equal(f.calls.length, 0);
        }
    });
}
