const test = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const { CbtProto, protoResponse, wsFrameEvent, decodeWsSent } = require('./_proto_helper.cjs');

function buildHarness(options = {}) {
    const raw = readFileSync(resolve(__dirname, '../../app/Views/proctor/live.php'), 'utf8');
    const scriptStart = raw.indexOf('const APP_CFG = window.APP_CONFIG || {};');
    const scriptEnd = raw.indexOf('</script>', scriptStart);
    let script = raw.slice(scriptStart, scriptEnd);

    const role = options.role || 'admin';
    const testId = options.testId || 7;
    const proctorToken = Object.prototype.hasOwnProperty.call(options, 'proctorToken') ? options.proctorToken : 'tok-abc-123';
    const redisReady = options.redisAvailable === false ? 'down' : 'ready';

    script = script.replace(/<\?=([\s\S]*?)\?>/g, (_, expr) => {
        if (expr.includes('$wsUrl')) return 'ws://localhost:8060';
        if (expr.includes('$proctorToken')) return proctorToken || '';
        if (expr.includes("session('role') === 'guru'")) return role === 'guru' ? 'true' : 'false';
        if (expr.includes("session('role') === 'proctor'")) return role === 'proctor' ? 'proctor' : 'other';
        if (expr.includes('$test->id') && expr.includes('snapshot')) return '/proctor/live/' + testId + '/snapshot';
        if (expr.includes('eject-student')) return '/proctor/live/eject-student';
        if (expr.includes('report-student')) return '/proctor/live/report-student';
        if (expr.includes('$test->id')) return String(testId);
        if (expr.includes('json_encode($attempts)')) return JSON.stringify(options.attempts || []);
        if (expr.includes('$maxStrikes')) return String(options.maxStrikes || 3);
        if (expr.includes('$redisAvailable')) return redisReady;
        if (/base_url\(['"]\/?login['"]\)/.test(expr)) return '/login';
        if (expr.includes('csrf_token()')) return 'csrf_test_name';
        if (expr.includes('csrf_hash()')) return 'csrf-initial';
        return '0';
    });

    const notifierRaw = readFileSync(resolve(__dirname, '../../app/Views/layouts/_access_request_notifier.php'), 'utf8');
    const nStart = notifierRaw.indexOf('(function () {');
    const nEnd = notifierRaw.lastIndexOf('</script>');
    const notifierScript = notifierRaw.slice(nStart, nEnd).replace(/<\?=([\s\S]*?)\?>/g, (_, expr) => {
        if (expr.includes('resolve-request')) return '/admin/notifications/resolve-request';
        if (expr.includes('proctor-reports')) return '/admin/notifications/proctor-reports';
        if (expr.includes('admin/suspend')) return '/admin/suspend';
        if (expr.includes("session('user_id')")) return String(options.userId || 9001);
        if (expr.includes('canReceiveProctorReports')) return role === 'admin' ? '1' : '0';
        if (expr.includes('csrf_token()')) return 'csrf_test_name';
        if (expr.includes('csrf_hash()')) return 'csrf-initial';
        return '';
    });

    const sockets = [];
    const swalCalls = [];
    const fetchCalls = [];
    const storage = new Map();
    let resolveNextSwal = null;

    class Socket {
        static OPEN = 1;
        constructor(url) {
            this.url = url;
            this.readyState = 0;
            this.sent = [];
            sockets.push(this);
        }
        open() { this.readyState = 1; this.onopen?.(); }
        close() { this.readyState = 3; this.onclose?.({}); }
        send(d) { this.sent.push(decodeWsSent(d)); }
    }

    const context = {
        window: {
            CbtProto,
            APP_CONFIG: { status: { created: 0, active: 1, paused: 2, completed: 3, locked: 4, banned: 2, finished: 3 } },
            location: { href: '/proctor/live/' + testId, pathname: '/proctor/live/' + testId },
        },
        CbtProto,
        document: {
            readyState: 'complete',
            body: { appendChild() {} },
            getElementById: () => null,
            createElement: () => ({ style: {}, addEventListener() {} }),
            querySelector: () => null,
            querySelectorAll: () => [],
        },
        sessionStorage: {
            getItem: (k) => (storage.has(k) ? storage.get(k) : null),
            setItem: (k, v) => storage.set(k, String(v)),
        },
        URLSearchParams,
        Headers,
        Swal: {
            isVisible: () => false,
            fire(opts) {
                swalCalls.push(opts);
                if (options.manualSwal) {
                    return new Promise((r) => { resolveNextSwal = r; });
                }
                return Promise.resolve(options.nextSwalDecision || { isConfirmed: true, isDenied: false, value: 'Alasan uji' });
            },
        },
        fetch: async (url, init) => {
            fetchCalls.push({ url, init });
            if (options.fetchImpl) return options.fetchImpl(url, init);
            if (String(url).includes('proctor-reports')) {
                return protoResponse('ProctorReportsResponse', { status: 'success', access_requests: [], resolved_requests: [], reports: [] });
            }
            return protoResponse('ProctorSnapshotResponse', { status: 'success', attempts: [], access_requests: [], resolved_requests: [], reports: [] });
        },
        WebSocket: Socket,
        bootstrap: { Modal: class { show() {} hide() {} } },
        console: { log() {}, warn() {}, error() {} },
        setTimeout,
        clearTimeout,
        setInterval: () => 1,
        clearInterval() {},
    };
    context.window.document = context.document;
    context.window.Swal = context.Swal;

    vm.runInNewContext(notifierScript, context);
    const dashboard = vm.runInNewContext(script + '\nproctorLiveDashboard();', context);
    dashboard.$refs = { reportModal: {} };
    dashboard.playBeep = () => {};

    return {
        context,
        dashboard,
        sockets,
        swalCalls,
        fetchCalls,
        storage,
        resolveSwal: (val) => resolveNextSwal?.(val),
    };
}

test('proctor/live.php: null token or Redis down starts in polling_fallback without WS crash or login kick', () => {
    const h = buildHarness({
        proctorToken: '',
        redisAvailable: false,
        attempts: [{ attempt_id: 1, user_id: 11, firstname: null, lastname: null, username: 'siswa_noname', status: 1, cheat_strikes: 0, presence_state: 'unknown_degraded' }],
    });

    h.dashboard.initDashboard();
    assert.equal(h.dashboard.connectionState, 'polling_fallback');
    assert.equal(h.sockets.length, 0);
    assert.equal(h.context.window.location.href, '/proctor/live/7');
    assert.equal(h.dashboard.students[0].name, 'siswa_noname');
    assert.equal(h.dashboard.statusBadgeLabel(h.dashboard.students[0]), 'Offline');
});

test('proctor/live.php: pubsub_status degrades to polling and recovers to live_ws seamlessly', () => {
    const h = buildHarness();
    h.dashboard.initDashboard();
    h.sockets[0].open();
    h.sockets[0].onmessage(wsFrameEvent({ event: 'connected', data: { pubsub_healthy: false } }));
    assert.equal(h.dashboard.connectionState, 'pubsub_degraded');

    h.sockets[0].onmessage(wsFrameEvent({ event: 'proctor_alert', data: { event: 'pubsub_status', pubsub_healthy: true } }));
    assert.equal(h.dashboard.connectionState, 'live_ws');
});

test('proctor/live.php: explicit status labels & realtime lifecycle updates', () => {
    const h = buildHarness({
        attempts: [
            { attempt_id: 10, user_id: 101, firstname: 'A', lastname: 'B', username: 'u1', status: 3, completion_reason: 'manual_submit', cheat_strikes: 0 },
            { attempt_id: 11, user_id: 102, firstname: 'C', lastname: 'D', username: 'u2', status: 3, completion_reason: 'auto_submit_cheat', cheat_strikes: 2 },
            { attempt_id: 12, user_id: 103, firstname: 'E', lastname: 'F', username: 'u3', status: 3, completion_reason: 'expiry_cron', cheat_strikes: 0 },
            { attempt_id: 13, user_id: 104, firstname: 'G', lastname: 'H', username: 'u4', status: 2, pause_reason: 'proctor_eject', cheat_strikes: 0 },
            { attempt_id: 14, user_id: 105, firstname: 'I', lastname: 'J', username: 'u5', status: 4, pause_reason: 'cheat_ban', cheat_strikes: 3 },
            { attempt_id: 15, user_id: 106, firstname: 'K', lastname: 'L', username: 'u6', status: 1, pause_reason: 'none', cheat_strikes: 0, is_online: true, presence_state: 'live_ws' },
        ],
    });
    h.dashboard.initDashboard();

    assert.equal(h.dashboard.statusBadgeLabel(h.dashboard.students[0]), 'Selesai');
    assert.equal(h.dashboard.statusBadgeLabel(h.dashboard.students[1]), 'Selesai (Auto-Submit)');
    assert.equal(h.dashboard.statusBadgeLabel(h.dashboard.students[2]), 'Selesai (Waktu Habis)');
    assert.equal(h.dashboard.statusBadgeLabel(h.dashboard.students[3]), 'Dikeluarkan Pengawas');
    assert.equal(h.dashboard.statusBadgeLabel(h.dashboard.students[4]), 'Terkunci (Pelanggaran Maksimal)');

    // cheat_strike increments strikes without marking banned
    h.dashboard.handleWebSocketEvent({ event: 'proctor_alert', data: { event: 'cheat_strike', user_id: 106, cheat_strikes: 2 } });
    assert.equal(h.dashboard.students[5].strikes, 2);
    assert.equal(h.dashboard.students[5].banned, false);

    // attempt_released unlocks u5 (LOCKED=4 -> ACTIVE=1)
    h.dashboard.handleWebSocketEvent({ event: 'proctor_alert', data: { event: 'attempt_released', user_id: 105, status: 1 } });
    assert.equal(h.dashboard.students[4].status, 1);
    assert.equal(h.dashboard.students[4].strikes, 0);
    assert.equal(h.dashboard.students[4].banned, false);

    // student_request_resolved with approve_reset_session does NOT unlock banned status
    h.dashboard.handleWebSocketEvent({ event: 'proctor_alert', data: { event: 'ban', user_id: 106, status: 4, pause_reason: 'cheat_ban' } });
    assert.equal(h.dashboard.students[5].banned, true);
    h.dashboard.handleProctorReport({
        report_kind: 'student_request_resolved',
        request_id: 88,
        student_id: 106,
        exam_test_id: 7,
        status: 'approved',
        resolved_action: 'approve_reset_session',
    });
    assert.equal(h.dashboard.students[5].banned, true, 'reset_session must not falsely unlock cheat ban');

    // attempt_removed deletes attempt cleanly
    h.dashboard.handleWebSocketEvent({ event: 'proctor_alert', data: { event: 'attempt_removed', user_id: 101, attempt_id: 10 } });
    assert.equal(h.dashboard.students.some(s => s.user_id === 101), false);
});

test('proctor/live.php: admin ejectStudent updates state cleanly on 200', async () => {
    const h = buildHarness({
        attempts: [{ attempt_id: 21, user_id: 201, firstname: 'Budi', lastname: 'X', username: 'budi201', status: 1, cheat_strikes: 0, is_online: true, presence_state: 'live_ws' }],
        fetchImpl: async () => protoResponse(
            'ProctorActionResponse',
            { status: 'success', attempt_status: 2, pause_reason: 'proctor_eject', message: 'OK' },
            { status: 200, headers: { 'X-CSRF-TOKEN': 'csrf-rotated' } }
        ),
    });
    h.dashboard.initDashboard();
    h.dashboard.ejectStudent(h.dashboard.students[0]);
    await new Promise(r => setTimeout(r, 20));

    assert.equal(h.dashboard.students[0].status, 2);
    assert.equal(h.dashboard.students[0].pause_reason, 'proctor_eject');
    assert.equal(h.dashboard.students[0].banned, true);
    assert.equal(h.dashboard.students[0].is_online, false);
});

test('_access_request_notifier.php: unifies rep_{id} dedup and defers supervisor report while modal is open', async () => {
    const h = buildHarness({ manualSwal: true, userId: 42 });
    const notifier = h.context.window.CbtAccessRequestNotifier;

    // Open access request popup first
    notifier.enqueueRequest({
        request_id: 700,
        student_id: 10,
        student_username: 'stu10',
        student_name: 'Stu Ten',
        request_type: 'unban',
        test_name: 'Bio',
        strike_count: 2,
        max_strikes: 2,
    });
    assert.equal(h.swalCalls.length, 1);

    // WS arrives while access request modal is busy -> deferred, NOT dropped
    notifier.handleProctorSupervisorReport({
        id: 55,
        actor_id: 99,
        student_id: 10,
        student_username: 'stu10',
        proctor_name: 'Pengawas 1',
        suggested_action: 'ban',
        reason: 'Membuka catatan',
    });
    // HTTP poll arrives with same ID 55 -> deduped via rep_55
    notifier.handleProctorSupervisorReport({
        id: 55,
        actor_id: 99,
        student_id: 10,
        student_username: 'stu10',
        proctor_name: 'Pengawas 1',
        suggested_action: 'ban',
        reason: 'Membuka catatan',
    });
    assert.equal(h.swalCalls.length, 1, 'Deferred report must not clobber active modal');

    // Dismiss active access request -> deferred supervisor report flushes ONCE
    h.resolveSwal({ isConfirmed: false, isDenied: false, isDismissed: true });
    await new Promise(r => setTimeout(r, 30));
    assert.equal(h.swalCalls.length, 2, 'Exactly 1 deferred supervisor report modal appears after queue drains');
    assert.match(h.swalCalls[1].html, /Membuka catatan/);
});

test('proctor/live.php and admin/kiosk/live.php never combine Alpine x-show with Bootstrap d-flex on the same element', () => {
    for (const rel of ['../../app/Views/proctor/live.php', '../../app/Views/admin/kiosk/live.php']) {
        const html = readFileSync(resolve(__dirname, rel), 'utf8');
        const tags = html.match(/<[^>]*\bx-show\s*=[^>]*>/g) || [];
        assert.ok(tags.length > 0, `Expected at least one x-show element in ${rel}`);
        for (const tag of tags) {
            const classMatch = tag.match(/\bclass\s*=\s*"([^"]*)"/);
            const classes = classMatch ? classMatch[1].split(/\s+/) : [];
            assert.ok(
                !classes.includes('d-flex'),
                `${rel} must not put Bootstrap .d-flex (!important) on the same element as Alpine x-show: ${tag}`
            );
        }
    }
});
