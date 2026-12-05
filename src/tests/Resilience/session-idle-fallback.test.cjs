const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const vm = require('node:vm');
const test = require('node:test');
const assert = require('node:assert/strict');
const { CbtProto, protoResponse, wsFrameEvent } = require('./_proto_helper.cjs');

const files = ['public/assets/exam-app.js', 'app/Views/student/exam/take.php'];

function method(source, name) {
    const match = new RegExp('^([ ]+)(?:async )?' + name + '\\(', 'm').exec(source);
    assert.ok(match, 'Missing method ' + name);
    const end = source.indexOf('\n' + match[1] + '}', match.index);
    return source.slice(match.index, end + match[1].length + 2);
}

function createExamAppFixture(file, options = {}) {
    const source = readFileSync(resolve(__dirname, '../..', file), 'utf8').replace(/<\?=([\s\S]*?)\?>/g, (_, php) => {
        if (php.includes("base_url('/api/exam/status')")) return '/api/exam/status';
        if (php.includes('auto-sync')) return '/student/exam/auto-sync';
        if (php.includes('autosave')) return '/student/exam/autosave';
        if (php.includes('$wsUrl')) return 'ws://localhost';
        if (/base_url\(['"]\/?login['"]/.test(php)) return '/login';
        if (/base_url\(['"]\/?student\/dashboard['"]/.test(php)) return '/dashboard';
        return '0';
    });

    const names = [
        'initWebSocket',
        'connectWebSocket',
        'reconnectWebSocket',
        'armWebSocketTimeout',
        'startStatusPolling',
        'stopStatusPolling',
        'pollExamStatus',
        'applyExamStatus',
        'stopRealtime',
        'enqueueRequest',
        'performNetworkRequest',
        'markSaved',
        'markUnsaved',
        'enterStorageDown',
        'exitStorageDown',
        'readServerMessage',
        'qKey',
        'scheduleAutoSync',
    ].filter((name) => new RegExp('^([ ]+)(?:async )?' + name + '\\(', 'm').test(source));

    let now = 0;
    let serial = 0;
    const timers = new Map();
    const sockets = [];
    const fetchCalls = [];
    const ajaxCalls = [];
    const redirects = [];
    const alerts = [];

    class Socket {
        static OPEN = 1;
        constructor() {
            this.readyState = 0;
            sockets.push(this);
        }
        open() {
            this.readyState = 1;
            this.onopen?.();
            this.onmessage?.(wsFrameEvent({ event: 'connected', data: { attempt_id: 21 } }));
        }
        close() {
            this.readyState = 3;
            this.onclose?.({});
        }
        send() {}
    }

    const context = {
        window: {
            CbtProto,
            APP_CONFIG: {},
            __KIOSK_BUNDLE__: !!options.kioskBundle,
            __examData: { wsToken: 'tok' },
            location: { href: '' },
            __antiCheat: { stopCalls: 0, stop() { this.stopCalls++; } },
        },
        navigator: { onLine: true },
        document: { fullscreenElement: null },
        ATTEMPT_ID: 21,
        API: options.apiBase ?? '',
        EXAM_CONFIG: { testId: 5, wsUrl: 'ws://localhost' },
        LOGIN_URL: '/login',
        DASHBOARD_URL: '/dashboard',
        durationMin: 60,
        beginTimeMs: 0,
        WebSocket: Socket,
        AbortSignal,
        FormData,
        Date: class extends Date { static now() { return now; } },
        console: { log() {}, warn() {}, error() {} },
        setTimeout(cb, delay) {
            const id = ++serial;
            timers.set(id, { at: now + Math.max(0, delay || 0), cb });
            return id;
        },
        clearTimeout(id) { timers.delete(id); },
        setInterval() { return 1; },
        clearInterval() {},
        Swal: {
            fire(...args) {
                alerts.push(args);
                return Promise.resolve();
            },
        },
        updateCsrf() {},
        buildFormData: (x) => x,
        logoutAndRedirect(url) {
            const target = context.window.__KIOSK_BUNDLE__ ? 'login.html' : url;
            redirects.push(target);
            context.window.location.href = target;
            return Promise.resolve();
        },
        CbtProto,
        fetch: async (url, opts) => {
            const urlStr = String(url);
            if (urlStr.includes('auto-sync') || urlStr.includes('autosave')) {
                ajaxCalls.push({ url: urlStr, at: now });
                const isSync = urlStr.includes('auto-sync');
                const status = isSync ? (options.syncStatus ?? 200) : (options.autosaveStatus ?? 200);
                const schema = isSync ? 'ExamAutoSyncResponse' : 'ExamAutosaveResponse';
                const body = status >= 200 && status < 300
                    ? { status: 'success', ...(isSync ? options.syncSuccessBody : {}) }
                    : (isSync ? (options.syncBody ?? { status: 'error', action: 'logout' }) : (options.autosaveBody ?? { status: 'error', action: 'logout' }));
                return protoResponse(schema, body, { status });
            }
            fetchCalls.push({ url: urlStr, opts, at: now });
            const status = options.pollStatus ?? 200;
            const body = options.pollBody ?? {
                status: 'success',
                duration_minutes: 60,
                end_time_ms: 3600000,
                server_time_ms: now,
                exam_mode: 'normal',
            };
            return protoResponse('ExamStatusResponse', body, { status });
        },
        $: {
            ajax(opts) {
                ajaxCalls.push({ url: opts.url, at: now });
                const cb = {};
                const chain = {};
                for (const k of ['done', 'fail', 'always']) chain[k] = (fn) => { cb[k] = fn; return chain; };
                Promise.resolve().then(() => {
                    const status = opts.url.includes('auto-sync')
                        ? (options.syncStatus ?? 200)
                        : (options.autosaveStatus ?? 200);
                    const body = opts.url.includes('auto-sync')
                        ? (options.syncBody ?? { status: 'error', action: 'logout' })
                        : (options.autosaveBody ?? { status: 'error', action: 'logout' });
                    if (status >= 200 && status < 300) {
                        const res = { status: 'success', ...(opts.url.includes('auto-sync') ? options.syncSuccessBody : {}) };
                        opts.success?.(res);
                        cb.done?.(res);
                        cb.always?.(res);
                    } else {
                        const err = { status, responseJSON: body, getResponseHeader: () => null };
                        opts.error?.(err);
                        cb.fail?.(err);
                        cb.always?.(err);
                    }
                });
                return chain;
            },
        },
    };

    const begin = source.indexOf('    const APP_CFG =');
    const end = source.indexOf('async function logoutAndRedirect', begin);
    const app = vm.runInNewContext(
        source.slice(begin, end) + '\n({' + names.map((n) => method(source, n)).join(',\n') + '})',
        context
    );
    Object.assign(app, {
        activeQueue: Promise.resolve(),
        questions: [{ log_id: 31, question_id: 41, question_type: 3, answer_text: 'jawab' }],
        allAnswers: {},
        unsavedIds: {},
        unsavedCount: 0,
        storagePending: {},
        syncRevision: 1,
        syncedRevision: 0,
        durationMinutes: 60,
        modeDriftTarget: () => null,
        saveLocalBackup() {},
        showEjected() {},
    });

    async function flush() {
        for (let i = 0; i < 30; i++) await Promise.resolve();
    }

    async function advance(ms) {
        const until = now + ms;
        for (let i = 0; i < 100; i++) {
            await flush();
            const next = [...timers].filter(([, t]) => t.at <= until).sort((a, b) => a[1].at - b[1].at)[0];
            if (!next) break;
            timers.delete(next[0]);
            now = next[1].at;
            next[1].cb();
        }
        now = until;
        await flush();
    }

    return { app, context, sockets, fetchCalls, ajaxCalls, redirects, alerts, advance, flush };
}

for (const file of files) {
    test(file + ': WS server close falls back to polling and continues seamlessly when session is still active (HTTP 200)', async () => {
        const f = createExamAppFixture(file, { pollStatus: 200 });
        f.app.connectWebSocket('ws://localhost');
        f.sockets[0].open();
        assert.equal(f.app.statusPolling, false);

        // Server closes WS (e.g. 4h WS token expired while student <30m idle)
        f.sockets[0].close();
        await f.advance(1000);
        assert.equal(f.fetchCalls.length, 1);
        assert.match(f.fetchCalls[0].url, /\/api\/exam\/status\/21$/);
        assert.equal(f.redirects.length, 0);
        assert.equal(f.app.statusPolling, true);
    });

    test(file + ': WS server close after 30m idle falls back to polling and logs out on HTTP 401', async () => {
        const f = createExamAppFixture(file, { pollStatus: 401 });
        f.app.connectWebSocket('ws://localhost');
        f.sockets[0].open();

        f.sockets[0].close();
        await f.advance(1000);
        assert.equal(f.fetchCalls.length, 1);
        assert.equal(f.redirects.length, 1);
        assert.equal(f.app.realtimeStopped, true);
    });

    test(file + ': auto-sync returning 401 logs out instead of stopping silently', async () => {
        const f = createExamAppFixture(file, { syncStatus: 401 });
        await f.app.performNetworkRequest('sync', {});
        await f.flush();

        assert.equal(f.ajaxCalls.length, 1);
        assert.equal(f.app.syncRetryStopped, true);
        assert.equal(f.app.realtimeStopped, true);
        assert.equal(f.redirects.length, 1);
        assert.equal(f.redirects[0], '/login');
    });
}

test('public/assets/exam-app.js: kiosk bundle redirects to local login.html on autosave and auto-sync 401', async () => {
    const fAutoSync = createExamAppFixture('public/assets/exam-app.js', {
        kioskBundle: true,
        apiBase: 'https://cbt.example.sch.id',
        syncStatus: 401,
    });
    await fAutoSync.app.performNetworkRequest('sync', {});
    await fAutoSync.flush();
    assert.deepEqual(fAutoSync.redirects, ['login.html']);

    const fAutosave = createExamAppFixture('public/assets/exam-app.js', {
        kioskBundle: true,
        apiBase: 'https://cbt.example.sch.id',
        autosaveStatus: 401,
    });
    await fAutosave.app.performNetworkRequest('autosave', { logId: 31, retries: 3 });
    await fAutosave.flush();
    assert.deepEqual(fAutosave.redirects, ['login.html']);
    assert.notEqual(fAutosave.context.window.location.href, 'https://cbt.example.sch.id/login');
});
