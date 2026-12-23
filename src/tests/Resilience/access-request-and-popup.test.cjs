const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const vm = require('node:vm');
const test = require('node:test');
const assert = require('node:assert/strict');
const { CbtProto, bindProto, protoResponse, decodeReq } = require('./_proto_helper.cjs');

const read = (rel) => readFileSync(resolve(__dirname, '../..', rel), 'utf8');

function stripPhpEcho(code) {
    return code.replace(/<\?=([\s\S]*?)\?>/g, (_, expr) => {
        if (expr.includes('csrf_token()')) return 'csrf_test_name';
        if (expr.includes('csrf_hash()')) return 'csrf-init-hash';
        if (expr.includes("base_url('auth/access-request-status')")) return '/auth/access-request-status';
        if (expr.includes("base_url('auth/access-request')")) return '/auth/access-request';
        if (expr.includes("base_url('/auth/access-request-status')")) return '/auth/access-request-status';
        if (expr.includes("base_url('/auth/access-request')")) return '/auth/access-request';
        if (expr.includes("base_url('admin/notifications/resolve-request')")) return '/admin/notifications/resolve-request';
        if (expr.includes("base_url('admin/notifications/proctor-reports')")) return '/admin/notifications/proctor-reports';
        if (expr.includes("base_url('admin/suspend')")) return '/admin/suspend';
        if (expr.includes("base_url('login')")) return '/login';
        return '0';
    });
}

function makeEl(id = '', initial = {}) {
    const listeners = {};
    const attrs = Object.assign({}, initial.attrs || {});
    const el = {
        id,
        value: '',
        innerHTML: '',
        textContent: '',
        disabled: false,
        style: { display: 'none' },
        classList: { toggle() {}, add() {}, remove() {}, contains: () => false },
        children: [],
        ...initial,
        addEventListener(type, fn) {
            listeners[type] = listeners[type] || [];
            listeners[type].push(fn);
        },
        click() {
            for (const fn of listeners.click || []) fn({ preventDefault() {} });
        },
        dispatchEvent(ev) {
            const type = typeof ev === 'string' ? ev : ev.type;
            for (const fn of listeners[type] || []) fn(typeof ev === 'string' ? { preventDefault() {} } : ev);
        },
        focus() {},
        select() {},
        getAttribute(k) { return attrs[k] ?? null; },
        setAttribute(k, v) { attrs[k] = String(v); },
        hasAttribute(k) { return Object.prototype.hasOwnProperty.call(attrs, k); },
        appendChild(child) { el.children.push(child); return child; },
    };
    return el;
}

test('views/auth/login.php requires username+password for help buttons, allows inline pending session, sends poll_token, and renders not_required neutrally', async () => {
    const raw = read('app/Views/auth/login.php');
    assert.match(raw, /Masukkan <strong>Username<\/strong> dan <strong>Password<\/strong>/);

    const lastScriptStart = raw.lastIndexOf('<script>');
    const lastScriptEnd = raw.lastIndexOf('</script>');
    const script = stripPhpEcho(raw.slice(lastScriptStart + 8, lastScriptEnd));

    const helpBtn = makeEl('', { innerHTML: 'Request Reset Sesi', attrs: { 'data-request-type': 'reset_session' } });
    const inlineBtn = makeEl('', { innerHTML: 'Inline Reset', attrs: { 'data-request-type': 'reset_session', 'data-has-pending-session': '1' } });
    const usernameEl = makeEl('username', { value: 'siswa01' });
    const passwordEl = makeEl('password', { value: '' });
    const statusBox = makeEl('accessRequestStatusBox');
    const csrfInput = makeEl('', { name: 'csrf_test_name', value: 'csrf-1' });
    const helpHint = makeEl('helpHint');
    const helpLink = makeEl('helpLink');
    const btnSubmit = makeEl('btnSubmit');
    const formEl = makeEl('form');
    const errAlert = makeEl('loginErrorAlert');

    const byId = { username: usernameEl, password: passwordEl, accessRequestStatusBox: statusBox, helpHint, helpLink, btnSubmit, loginErrorAlert: errAlert };
    const fetchCalls = [];
    let fetchResponder = async () => protoResponse('AccessRequestSubmitResponse', { status: 'not_required', message: 'Multi-login tidak aktif.' });

    const intervals = [];
    const ctx = {
        CbtProto,
        Headers,
        window: { CbtProto },
        document: {
            getElementById: (id) => byId[id] || null,
            querySelector: (sel) => (sel.includes('csrf_test_name') ? csrfInput : formEl),
            querySelectorAll: (sel) => (sel === '.btn-access-request' ? [helpBtn, inlineBtn] : []),
        },
        URLSearchParams,
        encodeURIComponent,
        setTimeout,
        clearTimeout,
        setInterval: (fn) => { intervals.push(fn); return intervals.length; },
        clearInterval: () => {},
        fetch: (url, opts) => {
            fetchCalls.push({ url, opts });
            return fetchResponder(url, opts);
        },
    };
    ctx.CbtProto = bindProto(ctx.fetch);
    ctx.window.CbtProto = ctx.CbtProto;

    vm.runInNewContext(script, ctx);

    // 1) Clicking help button with empty password must fail locally without network call
    helpBtn.click();
    await new Promise((r) => setTimeout(r, 10));
    assert.equal(fetchCalls.length, 0);
    assert.match(statusBox.textContent, /Username dan Password/i);

    // 2) Filling password -> sends request; server returns not_required -> neutral amber info, not green
    passwordEl.value = 'secret123';
    helpBtn.click();
    await new Promise((r) => setTimeout(r, 10));
    assert.equal(fetchCalls.length, 1);
    assert.equal(statusBox.getAttribute('data-state'), 'info');
    assert.match(statusBox.textContent, /Multi-login tidak aktif/);

    // 3) Inline button with pending session allowed with empty password -> returns success + poll_token
    passwordEl.value = '';
    fetchResponder = async (url) => {
        if (String(url).includes('access-request-status')) {
            return protoResponse('AccessRequestStatusResponse', { status: 'success', request_status: 'pending' });
        }
        return protoResponse('AccessRequestSubmitResponse', {
            status: 'success',
            message: 'Terkirim',
            request: { id: 55, poll_token: 'poll-tok-55' },
        });
    };
    inlineBtn.click();
    await new Promise((r) => setTimeout(r, 10));
    assert.equal(fetchCalls.length, 2);
    assert.equal(intervals.length, 1);

    await intervals[0]();
    assert.equal(fetchCalls.length, 3);
    assert.match(fetchCalls[2].url, /request_id=55&poll_token=poll-tok-55/);
});

test('views/bundle/login.php requires username+password for help buttons, renders not_required neutrally, and polls with poll_token', async () => {
    const raw = read('app/Views/bundle/login.php');
    assert.match(raw, /Masukkan Username dan Password Anda/);

    const sStart = raw.indexOf('<script>') + 8;
    const sEnd = raw.lastIndexOf('</script>');
    const script = raw.slice(sStart, sEnd);

    const helpBtn = makeEl('', { textContent: 'Request Unban', attrs: { 'data-request-type': 'unban' } });
    const usernameEl = makeEl('username', { value: 'siswa01' });
    const passwordEl = makeEl('password', { value: '' });
    const reqStatus = makeEl('accessReqStatus');
    const byId = {
        serverInfo: makeEl('serverInfo'),
        loginForm: makeEl('loginForm'),
        btn: makeEl('btn'),
        err: makeEl('err'),
        accessReqWrap: makeEl('accessReqWrap'),
        btnAccessReq: makeEl('btnAccessReq'),
        accessReqStatus: reqStatus,
        username: usernameEl,
        password: passwordEl,
        helpLink: makeEl('helpLink'),
        helpHint: makeEl('helpHint'),
    };
    const fetchCalls = [];
    const intervals = [];
    const ctx = {
        CbtProto,
        Headers,
        window: { CbtProto, KIOSK_BASE_URL: 'https://cbt.example.test' },
        localStorage: { setItem() {} },
        URL,
        encodeURIComponent,
        document: {
            getElementById: (id) => byId[id] || makeEl(id),
            querySelectorAll: (sel) => (sel === '.btn-kiosk-access-req' ? [helpBtn] : []),
        },
        setInterval: (fn) => { intervals.push(fn); return intervals.length; },
        clearInterval: () => {},
        fetch: async (url, opts) => {
            fetchCalls.push({ url, opts });
            if (url.includes('access-request-status')) {
                return protoResponse('AccessRequestStatusResponse', { status: 'success', request_status: 'pending' });
            }
            return protoResponse('AccessRequestSubmitResponse', {
                status: 'success',
                message: 'Terkirim',
                request: { id: 77, poll_token: 'ptok-77' },
            });
        },
    };
    ctx.CbtProto = bindProto(ctx.fetch);
    ctx.window.CbtProto = ctx.CbtProto;
    ctx.location = { href: '' };

    vm.runInNewContext(script, ctx);

    // Empty password rejected locally
    helpBtn.click();
    await new Promise((r) => setTimeout(r, 10));
    assert.equal(fetchCalls.length, 0);
    assert.match(reqStatus.textContent, /password/i);

    // With password -> sends request & polls with poll_token
    passwordEl.value = 'pw123';
    helpBtn.click();
    await new Promise((r) => setTimeout(r, 10));
    assert.equal(fetchCalls.length, 1);
    assert.equal(intervals.length, 1);
    await intervals[0]();
    assert.match(fetchCalls[1].url, /request_id=77&poll_token=ptok-77/);
});

test('views/bundle/exam.php stores and sends access_request_token + attempt_id on ejected unban and poll_token on status check', async () => {
    const raw = read('app/Views/bundle/exam.php');
    const sStart = raw.indexOf('<script>') + 8;
    const sEnd = raw.indexOf('</script>', sStart);
    const script = raw.slice(sStart, sEnd);

    const byId = {
        'loading-screen': makeEl('loading-screen'),
        prepareScreen: makeEl('prepareScreen'),
        examContent: makeEl('examContent'),
        ejectedOverlay: makeEl('ejectedOverlay'),
        ejectedMessage: makeEl('ejectedMessage'),
        btnEjectedReqUnban: makeEl('btnEjectedReqUnban'),
        ejectedReqStatus: makeEl('ejectedReqStatus'),
    };
    const fetchCalls = [];
    const intervals = [];
    const ctx = {
        CbtProto,
        Headers,
        window: { CbtProto, KIOSK_BASE_URL: 'https://cbt.example.test', location: { search: '?test_id=5' }, dispatchEvent() {} },
        document: { getElementById: (id) => byId[id] || makeEl(id) },
        URLSearchParams,
        Event: class { constructor(t) { this.type = t; } },
        encodeURIComponent,
        setTimeout,
        clearTimeout,
        setInterval: (fn) => { intervals.push(fn); return intervals.length; },
        clearInterval: () => {},
        fetch: async (url, opts) => {
            fetchCalls.push({ url, opts });
            if (url.includes('/api/exam/init')) {
                return protoResponse('ExamInitResponse', {
                    status: 'error',
                    reason: 'ejected',
                    attempt_id: 901,
                    access_request_token: 'tok-ejected-901',
                    message: 'Dihentikan pengawas',
                });
            }
            if (url.includes('/auth/access-request-status')) {
                return protoResponse('AccessRequestStatusResponse', { status: 'success', request_status: 'pending' });
            }
            return protoResponse('AccessRequestSubmitResponse', {
                status: 'success',
                message: 'Permintaan terkirim',
                request: { id: 88, poll_token: 'poll-88' },
            });
        },
    };
    ctx.CbtProto = bindProto(ctx.fetch);
    ctx.window.CbtProto = ctx.CbtProto;
    ctx.window.location = ctx.window.location;

    vm.runInNewContext(script, ctx);
    await new Promise((r) => setTimeout(r, 15));

    assert.equal(ctx.window.__lastAccessRequestToken, 'tok-ejected-901');
    assert.equal(ctx.window.__lastEjectedAttemptId, 901);

    ctx.window.submitEjectedUnbanRequest();
    await new Promise((r) => setTimeout(r, 15));

    const postCall = fetchCalls.find((c) => c.url.includes('/auth/access-request'));
    assert.ok(postCall);
    const reqDecoded = decodeReq('AccessRequestSubmitRequest', postCall.opts.body);
    assert.equal(Number(reqDecoded.attempt_id), 901);
    assert.equal(reqDecoded.access_request_token, 'tok-ejected-901');
    assert.equal(intervals.length, 1);

    await intervals[0]();
    const pollCall = fetchCalls.find((c) => c.url.includes('/auth/access-request-status'));
    assert.ok(pollCall);
    assert.match(pollCall.url, /request_id=88&poll_token=poll-88/);
});

test('layouts/proctor.php, proctor/live.php, and layouts/admin.php use local vendor scripts without CDN', () => {
    const proctorLayout = read('app/Views/layouts/proctor.php');
    const adminLayout = read('app/Views/layouts/admin.php');
    const proctorLive = read('app/Views/proctor/live.php');

    assert.doesNotMatch(proctorLayout, /cdn\.jsdelivr\.net/);
    assert.doesNotMatch(proctorLive, /cdn\.jsdelivr\.net/);
    assert.doesNotMatch(adminLayout, /cdn\.jsdelivr\.net/);

    assert.match(proctorLayout, /vendor\/alpinejs\/alpine\.min\.js/);
    assert.match(proctorLayout, /vendor\/sweetalert2\/sweetalert2\.min\.js/);
    assert.match(proctorLayout, /assets\/activity-polling\.js/);
});

test('_access_request_notifier.php allows admin+guru, does not poison sessionStorage on pending, exposes reopen badge, and defers toasts while popup open', async () => {
    const raw = read('app/Views/layouts/_access_request_notifier.php');
    assert.match(raw, /\$notifierRoles\s*=\s*\$notifierRoles\s*\?\?\s*\['admin',\s*'guru'\]/);
    assert.doesNotMatch(raw, /seenAccessRequestIds/);
    assert.doesNotMatch(raw, /bi-arrow-Repeat/);
    assert.match(raw, /bi-arrow-repeat/);

    const sStart = raw.indexOf('(function () {');
    const sEnd = raw.lastIndexOf('</script>');
    const script = stripPhpEcho(raw.slice(sStart, sEnd));

    const storage = new Map();
    const badgeEl = makeEl('cbtPendingAccessBadge');
    const badgeTextEl = makeEl('cbtPendingAccessBadgeText');
    const swalCalls = [];
    let nextSwalDecision = { isConfirmed: false, isDenied: false, isDismissed: true };

    const ctx = {
        Headers,
        window: { location: { pathname: '/proctor/live/5', href: '' } },
        document: {
            readyState: 'complete',
            body: { appendChild() {} },
            getElementById: (id) => (id === 'cbtPendingAccessBadge' ? badgeEl : id === 'cbtPendingAccessBadgeText' ? badgeTextEl : null),
            createElement: () => badgeEl,
            querySelector: () => null,
            querySelectorAll: () => [],
        },
        sessionStorage: {
            getItem: (k) => (storage.has(k) ? storage.get(k) : null),
            setItem: (k, v) => storage.set(k, String(v)),
        },
        URLSearchParams,
        Swal: {
            isVisible: () => ctx.window.CbtAccessRequestNotifier?.isPopupOpen?.() || false,
            fire(opts) {
                swalCalls.push(opts);
                const decision = Object.assign({}, nextSwalDecision);
                return new Promise((resolve) => {
                    ctx._resolveActiveSwal = () => resolve(decision);
                });
            },
        },
        fetch: async () => protoResponse('ProctorReportsResponse', { status: 'success', access_requests: [], resolved_requests: [], reports: [] }),
        setTimeout,
        clearTimeout,
        setInterval: () => 1,
    };
    ctx.CbtProto = bindProto(ctx.fetch);
    ctx.window.CbtProto = ctx.CbtProto;
    ctx.window.document = ctx.document;
    ctx.window.Swal = ctx.Swal;

    vm.runInNewContext(script, ctx);

    // Enqueue pending request #401
    ctx.window.CbtAccessRequestNotifier.enqueueRequest({
        request_id: 401,
        student_id: 10,
        student_username: 'siswa1',
        student_name: 'Siswa Satu',
        request_type: 'unban',
        test_name: 'Matematika',
        strike_count: 2,
        max_strikes: 2,
        last_violation: 'Pindah Tab',
    });

    assert.equal(ctx.window.CbtAccessRequestNotifier.isPopupOpen(), true);
    assert.equal(swalCalls.length, 1);
    assert.equal(badgeEl.style.display, 'inline-flex');
    assert.match(badgeTextEl.textContent, /Pending \(1\)/);
    assert.equal(storage.get('seenAccessRequestIds'), undefined);

    // Toast arriving while popup is open must be deferred, NOT clobbering modal
    ctx.window.CbtAccessRequestNotifier.showToastWhenIdle({ toast: true, title: 'Flag Perangkat' });
    assert.equal(swalCalls.length, 1);

    // User clicks "Tunda / Tutup" -> popup closes, deferred toast flushes, badge stays visible
    ctx._resolveActiveSwal();
    await new Promise((r) => setTimeout(r, 15));
    assert.equal(ctx.window.CbtAccessRequestNotifier.isPopupOpen(), false);
    assert.equal(swalCalls.length, 2);
    assert.equal(swalCalls[1].title, 'Flag Perangkat');
    assert.equal(badgeEl.style.display, 'inline-flex');

    // Clicking badge reopens request #401
    ctx.window.CbtAccessRequestNotifier.reopenPendingQueue();
    assert.equal(ctx.window.CbtAccessRequestNotifier.isPopupOpen(), true);
    assert.equal(swalCalls.length, 3);

    // Marking #401 resolved clears badge
    ctx.window.CbtAccessRequestNotifier.markResolved({ request_id: 401, status: 'approved', resolved_by_name: 'Guru' });
    assert.equal(badgeEl.style.display, 'none');
});

test('proctor/live.php ignores cross-test student_access_request WS events when role is guru', () => {
    const raw = read('app/Views/proctor/live.php');
    const sStart = raw.indexOf('const APP_CFG = window.APP_CONFIG || {};');
    const sEnd = raw.indexOf('</script>', sStart);
    let script = raw.slice(sStart, sEnd);
    script = script
        .replace(/<\?php if\s*\(\s*session\(['"]role['"]\)\s*===\s*['"]admin['"]\s*\)\s*:\s*\?>([\s\S]*?)<\?php endif;\s*\?>/g, '')
        .replace(/<\?=([\s\S]*?)\?>/g, (_, expr) => {
            if (expr.includes("session('role') === 'guru'")) return 'true';
            if (expr.includes('$test->id')) return '5';
            if (expr.includes('json_encode($attempts)')) return '[]';
            return '0';
        });

    const enqueued = [];
    const ctx = {
        window: {
            APP_CONFIG: { status: { banned: 2 } },
            location: { href: '' },
            CbtAccessRequestNotifier: {
                enqueueRequest: (r) => enqueued.push(r),
                markResolved: () => {},
            },
        },
        bootstrap: { Modal: class { show() {} hide() {} } },
        Swal: { fire() { return Promise.resolve({}); } },
        WebSocket: class { close() {} },
        setTimeout: () => 1,
        clearTimeout() {},
        console: { log() {}, warn() {}, error() {} },
    };

    const dashboard = vm.runInNewContext(script + '\nproctorLiveDashboard();', ctx);
    dashboard.handleProctorReport({ report_kind: 'student_access_request', request_id: 1, exam_test_id: 99 });
    dashboard.handleProctorReport({ report_kind: 'student_access_request', request_id: 2, exam_test_id: 0 });
    dashboard.handleProctorReport({ report_kind: 'student_access_request', request_id: 3, exam_test_id: 5 });

    assert.equal(enqueued.length, 1);
    assert.equal(enqueued[0].request_id, 3);
});
