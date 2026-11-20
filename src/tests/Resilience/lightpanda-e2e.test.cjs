// Run: node --test src/tests/Resilience/lightpanda-e2e.test.cjs
const { existsSync, readFileSync } = require('node:fs');
const http = require('node:http');
const net = require('node:net');
const { extname, resolve } = require('node:path');
const { spawn } = require('node:child_process');
const test = require('node:test');
const assert = require('node:assert/strict');

const ROOT_SRC = resolve(__dirname, '../..');
const LIGHTPANDA_BIN = process.env.LIGHTPANDA_BIN || '/home/ahsani/.local/bin/lightpanda';
const HAS_LIGHTPANDA = existsSync(LIGHTPANDA_BIN);

const MIME = {
    '.html': 'text/html; charset=utf-8',
    '.js': 'application/javascript; charset=utf-8',
    '.css': 'text/css; charset=utf-8',
    '.json': 'application/json; charset=utf-8',
    '.svg': 'image/svg+xml',
    '.woff2': 'font/woff2',
};

function getFreePort() {
    return new Promise((resolvePort, reject) => {
        const s = net.createServer();
        s.unref();
        s.on('error', reject);
        s.listen(0, '127.0.0.1', () => {
            const addr = s.address();
            s.close(() => resolvePort(addr.port));
        });
    });
}

async function waitForHttp(url, timeoutMs = 5000) {
    const start = Date.now();
    while (Date.now() - start < timeoutMs) {
        try {
            const res = await fetch(url);
            if (res.ok) return;
        } catch {}
        await new Promise((r) => setTimeout(r, 80));
    }
    throw new Error(`Timed out waiting for ${url}`);
}

class LightpandaSession {
    constructor(cdpWsUrl) {
        this.cdpWsUrl = cdpWsUrl;
        this.ws = null;
        this.seq = 0;
        this.pending = new Map();
        this.events = new Map();
        this.browserContextId = null;
        this.sessionId = null;
    }

    async connect() {
        await new Promise((resolveConn, reject) => {
            const ws = new WebSocket(this.cdpWsUrl);
            this.ws = ws;
            ws.onopen = () => resolveConn();
            ws.onerror = (err) => reject(new Error(err?.message || 'CDP WebSocket error'));
            ws.onmessage = (ev) => {
                const msg = JSON.parse(ev.data);
                if (msg.id && this.pending.has(msg.id)) {
                    const { res, rej } = this.pending.get(msg.id);
                    this.pending.delete(msg.id);
                    if (msg.error) rej(new Error(`${msg.error.message || 'CDP error'} (${msg.error.code ?? ''})`));
                    else res(msg.result);
                    return;
                }
                if (msg.method && this.events.has(msg.method)) {
                    const waiters = this.events.get(msg.method);
                    this.events.delete(msg.method);
                    waiters.forEach((fn) => fn(msg.params));
                }
            };
        });

        const ctxRes = await this.send('Target.createBrowserContext', {});
        this.browserContextId = ctxRes.browserContextId;
        const tgtRes = await this.send('Target.createTarget', {
            url: 'about:blank',
            browserContextId: this.browserContextId,
        });
        const attRes = await this.send('Target.attachToTarget', {
            targetId: tgtRes.targetId,
            flatten: true,
        });
        this.sessionId = attRes.sessionId;
        await this.send('Page.enable', {}, this.sessionId);
        await this.send('Runtime.enable', {}, this.sessionId);
    }

    send(method, params = {}, sessionId = undefined) {
        const id = ++this.seq;
        return new Promise((res, rej) => {
            const timer = setTimeout(() => {
                if (this.pending.has(id)) {
                    this.pending.delete(id);
                    rej(new Error(`CDP timeout waiting for ${method}`));
                }
            }, 8000);
            this.pending.set(id, {
                res: (v) => { clearTimeout(timer); res(v); },
                rej: (e) => { clearTimeout(timer); rej(e); },
            });
            const payload = { id, method, params };
            if (sessionId) payload.sessionId = sessionId;
            this.ws.send(JSON.stringify(payload));
        });
    }

    waitForEvent(method, timeoutMs = 8000) {
        return new Promise((res, rej) => {
            const timer = setTimeout(() => {
                const list = this.events.get(method) || [];
                const idx = list.indexOf(onHit);
                if (idx >= 0) list.splice(idx, 1);
                rej(new Error(`Timed out waiting for CDP event ${method}`));
            }, timeoutMs);
            const onHit = (params) => {
                clearTimeout(timer);
                res(params);
            };
            const list = this.events.get(method) || [];
            list.push(onHit);
            this.events.set(method, list);
        });
    }

    async addInitScript(source) {
        await this.send('Page.addScriptToEvaluateOnNewDocument', { source }, this.sessionId);
    }

    async navigateAndWait(url) {
        const loaded = this.waitForEvent('Page.loadEventFired');
        await this.send('Page.navigate', { url }, this.sessionId);
        await loaded;
    }

    async evaluate(expression) {
        const out = await this.send('Runtime.evaluate', {
            expression,
            returnByValue: true,
            awaitPromise: true,
        }, this.sessionId);
        if (out?.exceptionDetails) {
            throw new Error('Browser evaluation error: ' + JSON.stringify(out.exceptionDetails));
        }
        return out?.result?.value;
    }

    async close() {
        try {
            if (this.browserContextId) {
                await this.send('Target.disposeBrowserContext', { browserContextId: this.browserContextId });
            }
        } catch {}
        try {
            this.ws?.close();
        } catch {}
    }
}

async function waitUntil(session, predicateExpr, timeoutMs = 4000) {
    const start = Date.now();
    let lastVal = null;
    while (Date.now() - start < timeoutMs) {
        lastVal = await session.evaluate(predicateExpr);
        if (lastVal) return lastVal;
        await new Promise((r) => setTimeout(r, 60));
    }
    throw new Error(`waitUntil timed out (${predicateExpr}); last=${JSON.stringify(lastVal)}`);
}

function readPublicFile(relPath) {
    const clean = relPath.split('?')[0].replace(/^\/+/, '');
    if (clean.includes('..')) return null;
    const full = resolve(ROOT_SRC, 'public', clean);
    if (!full.startsWith(resolve(ROOT_SRC, 'public')) || !existsSync(full)) return null;
    return { content: readFileSync(full), mime: MIME[extname(full)] || 'application/octet-stream' };
}

test('Lightpanda CDP headless browser E2E suite (no Chrome/Playwright)', { skip: !HAS_LIGHTPANDA && 'Lightpanda binary missing' }, async (t) => {
    const cdpPort = await getFreePort();
    const lpProc = spawn(LIGHTPANDA_BIN, ['serve', '--host', '127.0.0.1', '--port', String(cdpPort)], {
        stdio: 'ignore',
    });

    const recorded = {
        liveActions: [],
        initRequests: [],
        sebVerifies: [],
        autosaves: [],
        loginExitTokenCalls: [],
    };
    let liveDatasetMode = 'normal';
    let autosaveAttempts = 0;
    let loginExitMode = 'allow';
    let dashPendingMode = false;
    let baseHttpUrl = '';

    const server = http.createServer((req, res) => {
        const parsed = new URL(req.url, baseHttpUrl || 'http://127.0.0.1');
        const path = parsed.pathname;

        const chunks = [];
        req.on('data', (c) => chunks.push(c));
        req.on('end', () => {
            const rawBody = Buffer.concat(chunks).toString('utf8');

            if (path.startsWith('/vendor/') || path.startsWith('/assets/')) {
                const asset = readPublicFile(path);
                if (asset) {
                    res.writeHead(200, { 'Content-Type': asset.mime });
                    return res.end(asset.content);
                }
            }

            if (path.startsWith('/ui-bundle/assets/')) {
                const asset = readPublicFile(path);
                if (asset) {
                    res.writeHead(200, { 'Content-Type': asset.mime });
                    return res.end(asset.content);
                }
            }

            if (path === '/ui-bundle/exam.html' || path === '/ui-bundle/login.html' || path === '/ui-bundle/dashboard.html') {
                const fileName = path.replace('/ui-bundle/', '');
                let html = readFileSync(resolve(ROOT_SRC, 'public/ui-bundle', fileName), 'utf8');
                const escapedOrigin = baseHttpUrl.replace(/\//g, '\\/');
                html = html.replace(/window\.KIOSK_BASE_URL\s*=\s*"[^"]*"/, `window.KIOSK_BASE_URL = ${JSON.stringify(baseHttpUrl)}`)
                    .replace(/https:\\\/\\\/[^"']+/g, escapedOrigin)
                    .replace(/wss:\\\/\\\/[^"']+/g, escapedOrigin.replace('http:', 'ws:') + '\\/ws')
                    .replace(/https:\/\/ujian\.min1pringsewu\.sch\.id/g, baseHttpUrl);
                res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
                return res.end(html);
            }

            if (path === '/api/kiosk/login-exit-token' && req.method === 'POST') {
                const bodyParams = new URLSearchParams(rawBody);
                recorded.loginExitTokenCalls.push({
                    xRequestedWith: req.headers['x-requested-with'] || '',
                    deviceId: bodyParams.get('device_id') || '',
                });
                if (loginExitMode === 'deny') {
                    res.writeHead(403, { 'Content-Type': 'application/json' });
                    return res.end(JSON.stringify({
                        status: 'error',
                        reason: 'unfinished_attempt',
                        message: 'Masih ada ujian aktif pada perangkat ini.',
                    }));
                }
                res.writeHead(200, { 'Content-Type': 'application/json' });
                return res.end(JSON.stringify({
                    status: 'ok',
                    token: 'abcdef0123456789abcdef0123456789',
                }));
            }

            if (path === '/api/student/exams') {
                res.writeHead(200, { 'Content-Type': 'application/json' });
                return res.end(JSON.stringify({
                    status: 'success',
                    user: { id: 9, username: 'siswa09', firstname: 'Siti', lastname: 'Uji' },
                    exams: [],
                    active_attempt: null,
                    has_pending_attempts: dashPendingMode,
                    server_now_ms: Date.now(),
                }));
            }

            if (path === '/login-ipados-e2e') {
                const rawLogin = readFileSync(resolve(ROOT_SRC, 'app/Views/auth/login.php'), 'utf8');
                const bannerStart = rawLogin.indexOf('id="sebLaunchBanner"');
                const bannerDivStart = rawLogin.lastIndexOf('<div', bannerStart);
                const scriptEnd = rawLogin.indexOf('</script>', bannerDivStart) + '</script>'.length;
                let fragment = rawLogin.slice(bannerDivStart, scriptEnd)
                    .replace("<?= $sebOfferSsr ? '0' : '1' ?>", '1')
                    .replace("<?= $sebOfferSsr ? '' : 'display: none; ' ?>", 'display: none; ')
                    .replace('<?= esc(\\App\\Libraries\\SebService::launchUrl()) ?>', 'sebs://example.test/seb/config.seb')
                    .replace('<?= esc(\\App\\Libraries\\SebService::configUrl()) ?>', `${baseHttpUrl}/seb/config.seb`)
                    .replace('<?= esc(\\App\\Libraries\\SebService::institutionUrl()) ?>', 'example.test')
                    .replace(/<\?php[\s\S]*?\?>/g, '');
                res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
                return res.end(`<!doctype html><html><body>${fragment}</body></html>`);
            }

            if (path === '/admin/kiosk/live-e2e') {
                const rawLive = readFileSync(resolve(ROOT_SRC, 'app/Views/admin/kiosk/live.php'), 'utf8');
                const contentStart = rawLive.indexOf('<div x-data="kioskLive()"');
                const endSection = rawLive.indexOf('<?= $this->endSection() ?>', contentStart);
                const scriptStart = rawLive.indexOf('<script>', rawLive.indexOf('<?= $this->section(\'scripts\') ?>'));
                const scriptEnd = rawLive.lastIndexOf('</script>');
                let bodyMarkup = rawLive.slice(contentStart, endSection)
                    .replace(/<\?= base_url\('([^']+)'\) \?>/g, (_, p) => `${baseHttpUrl}/${p.replace(/^\/+/, '')}`)
                    .replace(/<\?=[\s\S]*?\?>/g, '');
                let liveScript = rawLive.slice(scriptStart, scriptEnd + '</script>'.length)
                    .replace("<?= json_encode($activeTests ?? [], JSON_UNESCAPED_UNICODE) ?>", JSON.stringify([
                        { id: 8501, name: 'Ujian Matematika Live', attempt_count: 3 },
                    ]))
                    .replace("<?= base_url('/admin/kiosk/live-data') ?>", `${baseHttpUrl}/admin/kiosk/live-data`)
                    .replace("<?= base_url('/admin/kiosk/live/action') ?>", `${baseHttpUrl}/admin/kiosk/live/action`)
                    .replace("<?= base_url('/system/dependencies') ?>", `${baseHttpUrl}/system/dependencies`)
                    .replace(/<\?=[\s\S]*?\?>/g, 'csrf-live-1');
                res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
                return res.end(`<!doctype html><html><head>
                    <script src="${baseHttpUrl}/assets/activity-polling.js"></script>
                    <script defer src="${baseHttpUrl}/vendor/alpinejs/alpine.min.js"></script>
                    <script>window.Swal = { fire: async () => ({ isConfirmed: true, value: 'Alasan uji LP' }) };</script>
                </head><body>${bodyMarkup}\n${liveScript}</body></html>`);
            }

            if (path === '/admin/kiosk/live-data') {
                const isDeg = liveDatasetMode === 'degraded';
                res.writeHead(200, { 'Content-Type': 'application/json' });
                return res.end(JSON.stringify({
                    test_id: 8501,
                    now: Math.floor(Date.now() / 1000),
                    redis_available: !isDeg,
                    banned_count: 1,
                    students: [
                        {
                            user_id: 101, attempt_id: 501, firstname: 'Ali', lastname: 'Online', username: 'ali101',
                            kiosk_presence_state: isDeg ? 'redis_degraded' : 'online',
                            status: isDeg ? 'redis_degraded' : 'online',
                            attempt_status: 1, pause_reason: 'none', cheat_strikes: 0,
                            user_is_active: 1, account_banned: false, device_id: 'dev101deadbeef01',
                            device_ban_state: 'none', battery: 82, charging: true, network: 'wifi', app_version: '2.0',
                        },
                        {
                            user_id: 102, attempt_id: 502, firstname: 'Budi', lastname: 'Stale', username: 'budi102',
                            kiosk_presence_state: isDeg ? 'redis_degraded' : 'stale',
                            status: isDeg ? 'redis_degraded' : 'stale',
                            attempt_status: 2, pause_reason: 'proctor_eject', cheat_strikes: 1,
                            user_is_active: 1, account_banned: false, device_id: 'dev102deadbeef02',
                            device_ban_state: 'none', battery: 45, charging: false, network: 'cellular', app_version: '2.0',
                        },
                        {
                            user_id: 103, attempt_id: 503, firstname: 'Citra', lastname: 'Banned', username: 'citra103',
                            kiosk_presence_state: isDeg ? 'redis_degraded' : 'offline',
                            status: isDeg ? 'redis_degraded' : 'offline',
                            attempt_status: 4, pause_reason: 'account_ban', cheat_strikes: 3,
                            user_is_active: 0, account_banned: true, device_id: 'dev103deadbeef03',
                            device_ban_state: 'active', battery: -1, charging: false, network: 'unknown', app_version: '',
                        },
                    ],
                }));
            }

            if (path === '/admin/kiosk/live/action' && req.method === 'POST') {
                const payload = JSON.parse(rawBody || '{}');
                recorded.liveActions.push(payload);
                res.writeHead(200, { 'Content-Type': 'application/json' });
                return res.end(JSON.stringify({ status: 'success', message: `OK:${payload.action}`, csrf_hash: 'csrf-next' }));
            }

            if (path === '/system/dependencies') {
                res.writeHead(200, { 'Content-Type': 'application/json' });
                return res.end(JSON.stringify({ degraded: false }));
            }

            if (path === '/api/exam/init') {
                const bodyParams = new URLSearchParams(rawBody);
                const reqTestId = parsed.searchParams.get('test_id') || bodyParams.get('test_id') || '77';
                const isStaticE2e = reqTestId === '88';
                recorded.initRequests.push({
                    url: req.url,
                    xRequestedWith: req.headers['x-requested-with'] || '',
                    deviceIdHeader: req.headers['x-kiosk-device-id'] || '',
                    deviceIdQuery: parsed.searchParams.get('device_id') || '',
                });
                res.writeHead(200, { 'Content-Type': 'application/json' });
                const nowMs = Date.now();
                return res.end(JSON.stringify({
                    status: 'success',
                    attempt_id: 7701,
                    ws_token: 'ws-lp-77',
                    ws_url: isStaticE2e ? 'ws://127.0.0.1:9999/ws' : '',
                    csrf_name: 'csrf_test_name',
                    csrf_token: 'csrf-init-77',
                    user: { id: 9, firstname: 'Rina', lastname: 'Kiosk' },
                    anti_cheat: { enabled: false, max_strikes: 3, auto_submit_on_cheat: false },
                    test: {
                        id: Number(reqTestId), name: 'Ujian Lightpanda', duration_minutes: 60,
                        passing_score: 70, max_score: 100, show_menu: 1,
                        allow_noanswer: 1, auto_logout_on_timeout: 0, auto_submit_on_cheat: 0,
                        started_at_ms: nowMs - 180000, begin_time_ms: nowMs - 180000,
                        end_time_ms: nowMs + 3420000, server_now_ms: nowMs,
                        exam_mode: isStaticE2e ? 'static' : 'dynamic',
                        static_page_path: isStaticE2e ? '/static/lp-88/ujian.html' : null,
                    },
                    questions: [
                        { log_id: 9001, question_id: 3001, question_type: 3, description: 'Berapa 2+2?', display_order: 1, answer_text: '' },
                    ],
                    answers: {},
                }));
            }

            if (path === '/api/exam/autosave' && req.method === 'POST') {
                autosaveAttempts++;
                recorded.autosaves.push({ attempt: autosaveAttempts, url: req.url });
                if (autosaveAttempts === 1) {
                    res.writeHead(403, { 'Content-Type': 'application/json' });
                    return res.end(JSON.stringify({
                        status: 'error',
                        reason: 'kiosk_required',
                        kiosk_reason: 'no_heartbeat',
                        message: 'Menunggu heartbeat kiosk pertama.',
                    }));
                }
                res.writeHead(200, { 'Content-Type': 'application/json' });
                return res.end(JSON.stringify({ status: 'success', exam_mode: 'dynamic', csrf_token: 'csrf-saved-2' }));
            }

            if (path === '/api/seb/verify' && req.method === 'POST') {
                recorded.sebVerifies.push({
                    body: rawBody,
                    configHashHdr: req.headers['x-safeexambrowser-configkeyhash'] || '',
                    csrfHdr: req.headers['x-csrf-token'] || '',
                });
                res.writeHead(200, { 'Content-Type': 'application/json' });
                return res.end(JSON.stringify({ status: 'success', seb_verified: true, csrf_token: 'csrf-seb-healed' }));
            }

            if (path === '/exam-app-seb-e2e') {
                res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
                return res.end(`<!doctype html><html><head>
                    <script>
                        window.APP_CONFIG = { fetch_timeout_ms: 5000, auto_sync_debounce_ms: 60000 };
                        window.EXAM_CONFIG = {
                            testId: 88, csrfName: 'csrf_test_name', csrfToken: 'tok-init',
                            apiBaseUrl: '${baseHttpUrl}', appBaseUrl: '${baseHttpUrl}',
                            examMode: 'static', staticPagePath: '/static/lp-88/ujian.html',
                            wsUrl: 'ws://127.0.0.1:9999/ws'
                        };
                        window.Swal = { fire: async () => ({ isConfirmed: true }) };
                        window.SafeExamBrowser = { security: { configKey: '${'e'.repeat(64)}', updateKeys: (cb) => cb() } };
                        window.__mockSockets = [];
                        window.WebSocket = function(url) {
                            this.url = url;
                            this.readyState = 1;
                            this.close = () => {};
                            window.__mockSockets.push(this);
                        };
                        window.WebSocket.OPEN = 1;
                        window.WebSocket.prototype[Symbol.toStringTag] = 'WebSocket';
                        window.__bootPromise = fetch('${baseHttpUrl}/api/exam/init?test_id=88').then((r) => r.json());
                    </script>
                    <script src="${baseHttpUrl}/vendor/jquery/jquery-3.6.0.min.js"></script>
                    <script src="${baseHttpUrl}/assets/activity-polling.js"></script>
                    <script src="${baseHttpUrl}/assets/exam-app.js"></script>
                    <script defer src="${baseHttpUrl}/vendor/alpinejs/alpine.min.js"></script>
                </head><body><div id="loadingScreen"></div><div id="examContent" x-data="examApp()" style="display:none"></div><div id="imageLightbox"></div><img id="imageLightboxImg" alt=""></body></html>`);
            }

            res.writeHead(404);
            res.end('Not found');
        });
    });

    await new Promise((r) => server.listen(0, '127.0.0.1', r));
    baseHttpUrl = `http://127.0.0.1:${server.address().port}`;

    try {
        await waitForHttp(`http://127.0.0.1:${cdpPort}/json/version`);
        const cdpWs = `ws://127.0.0.1:${cdpPort}/`;

        await t.test('login.php iPadOS Desktop Safari banner reveals ONLY for Macintosh + maxTouchPoints > 1 outside SEB', async () => {
            const runCase = async (ua, maxTouchPoints, extraInit = '') => {
                const lp = new LightpandaSession(cdpWs);
                await lp.connect();
                try {
                    await lp.addInitScript(`
                        Object.defineProperty(navigator, 'userAgent', { get: () => ${JSON.stringify(ua)}, configurable: true });
                        Object.defineProperty(navigator, 'maxTouchPoints', { get: () => ${Number(maxTouchPoints)}, configurable: true });
                        ${extraInit}
                    `);
                    await lp.navigateAndWait(`${baseHttpUrl}/login-ipados-e2e`);
                    return await lp.evaluate(`(() => {
                        const el = document.getElementById('sebLaunchBanner');
                        return el ? { display: el.style.display, computed: getComputedStyle(el).display } : null;
                    })()`);
                } finally {
                    await lp.close();
                }
            };

            const ipad = await runCase('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Safari/605.1.15', 5);
            assert.equal(ipad.display, 'block');
            assert.notEqual(ipad.computed, 'none');

            const macDesktop = await runCase('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Safari/605.1.15', 0);
            assert.equal(macDesktop.display, 'none');

            const insideSeb = await runCase('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) SEB/3.7.1', 5, 'window.SafeExamBrowser = {};');
            assert.equal(insideSeb.display, 'none');
        });

        await t.test('admin/kiosk/live.php renders AlpineJS states, suspend link, and dispatches 4 two-way actions without lock/eject_lock', async () => {
            recorded.liveActions.length = 0;
            liveDatasetMode = 'normal';
            const lp = new LightpandaSession(cdpWs);
            await lp.connect();
            try {
                await lp.navigateAndWait(`${baseHttpUrl}/admin/kiosk/live-e2e`);
                const state = await waitUntil(lp, `(() => {
                    const txt = document.body.innerText || '';
                    if (!txt.includes('Ali Online') || !txt.includes('Budi Stale') || !txt.includes('Citra Banned')) return null;
                    const suspendLinks = Array.from(document.querySelectorAll('a[href*="/admin/suspend"]')).map(a => a.getAttribute('href'));
                    const btns = Array.from(document.querySelectorAll('button')).map(b => ({ text: b.textContent.trim(), disabled: b.disabled }));
                    const dropdowns = document.querySelectorAll('.dropdown-menu, [data-bs-toggle="dropdown"]').length;
                    return { txt, suspendLinks, btns, dropdowns, cdnScripts: Array.from(document.scripts).filter(s => /cdn\\.jsdelivr|unpkg/.test(s.src)).length };
                })()`);

                assert.equal(state.cdnScripts, 0);
                assert.equal(state.dropdowns, 0, 'Live EXAMBRO uses direct action buttons without dropdown submenu');
                assert.ok(state.suspendLinks.some((href) => href.includes('/admin/suspend')));
                assert.ok(!state.btns.some((b) => /Kunci Akun|eject_lock/i.test(b.text)));

                const btnMap = new Map(state.btns.map((b) => [b.text, b.disabled]));
                assert.equal(btnMap.get('Keluarkan'), false, 'Keluarkan button is directly rendered and enabled');
                assert.equal(btnMap.get('Lanjutkan Sesi'), false, 'Lanjutkan Sesi button is directly rendered and enabled');
                assert.equal(btnMap.get('Blokir Perangkat'), false, 'Blokir Perangkat button is directly rendered and enabled');
                assert.equal(btnMap.get('Buka Kunci Perangkat'), false, 'Buka Kunci Perangkat button is directly rendered and enabled');

                // Also verify device_ban_eject paused student (attempt_status=2 + device_ban_state=active) CAN resume on another device
                const canResumeDeviceBanned = await lp.evaluate(`(() => {
                    const data = window.Alpine.$data(document.querySelector('[x-data]'));
                    return data.canResumeKiosk({
                        user_id: 999,
                        attempt_status: 2,
                        pause_reason: 'device_ban_eject',
                        user_is_active: 1,
                        account_banned: false,
                        device_ban_state: 'active',
                    });
                })()`);
                assert.equal(canResumeDeviceBanned, true, 'Lanjutkan Sesi stays clickable when paused by device_ban_eject');

                // Click the real rendered DOM buttons directly (no dropdown)
                await lp.evaluate(`(async () => {
                    const clickByText = async (label) => {
                        const btn = Array.from(document.querySelectorAll('button')).find(b => b.textContent.trim() === label && !b.disabled);
                        if (!btn) throw new Error('Clickable button not found: ' + label);
                        btn.click();
                        await new Promise(r => setTimeout(r, 80));
                    };
                    await clickByText('Keluarkan');
                    await clickByText('Lanjutkan Sesi');
                    await clickByText('Blokir Perangkat');
                    await clickByText('Buka Kunci Perangkat');
                })()`);

                await waitUntil(lp, `(() => true)()`);
                assert.deepEqual(
                    recorded.liveActions.map((a) => a.action).sort(),
                    ['ban_device', 'eject', 'resume_kiosk', 'unlock_device']
                );

                // Verify redis_degraded visual state when Redis is down
                liveDatasetMode = 'degraded';
                await lp.evaluate(`window.Alpine.$data(document.querySelector('[x-data]')).loadData()`);
                const degTxt = await waitUntil(lp, `(() => {
                    const t = document.body.innerText || '';
                    return t.includes('Redis Terdegradasi') ? t : null;
                })()`);
                assert.match(degTxt, /Redis Terdegradasi/);
            } finally {
                await lp.close();
            }
        });

        await t.test('ui-bundle/exam.html sends kiosk-bundle headers + device_id, re-arms CommsBridge, and retries transient bundle 403 no_heartbeat on autosave', async () => {
            recorded.initRequests.length = 0;
            recorded.autosaves.length = 0;
            autosaveAttempts = 0;
            const lp = new LightpandaSession(cdpWs);
            await lp.connect();
            try {
                await lp.addInitScript(`
                    sessionStorage.setItem('cbt_kiosk_exam_finished', '1');
                    window.__commsCalls = [];
                    window.CommsBridge = {
                        getDeviceId: () => 'dev-lp-e2e-01',
                        startKiosk: (tid, tok) => window.__commsCalls.push(['startKiosk', tid, tok]),
                        setExamActive: (active) => window.__commsCalls.push(['setExamActive', active]),
                    };
                `);
                await lp.navigateAndWait(`${baseHttpUrl}/ui-bundle/exam.html?test_id=77`);
                const readyInfo = await waitUntil(lp, `(() => {
                    if (!window.__configReady || !window.__examData) return null;
                    return {
                        commsCalls: window.__commsCalls,
                        finishedFlag: sessionStorage.getItem('cbt_kiosk_exam_finished'),
                        wsToken: sessionStorage.getItem('cbt_kiosk_ws_token'),
                        endTimeMs: window.EXAM_CONFIG?.endTimeMs,
                        loadingHidden: document.getElementById('loading-screen')?.style?.display === 'none',
                    };
                })()`);

                assert.equal(readyInfo.loadingHidden, true);
                assert.equal(readyInfo.finishedFlag, null);
                assert.equal(readyInfo.wsToken, 'ws-lp-77');
                assert.ok(Number(readyInfo.endTimeMs) > Date.now());
                assert.equal(recorded.initRequests.length, 1);
                assert.equal(recorded.initRequests[0].xRequestedWith, 'kiosk-bundle');
                assert.equal(recorded.initRequests[0].deviceIdHeader, 'dev-lp-e2e-01');
                assert.equal(recorded.initRequests[0].deviceIdQuery, 'dev-lp-e2e-01');
                assert.deepEqual(readyInfo.commsCalls.slice(0, 2), [
                    ['startKiosk', '77', 'ws-lp-77'],
                    ['setExamActive', true],
                ]);
                assert.ok(readyInfo.commsCalls.some((c) => c[0] === 'startKiosk' && c[1] === '77' && c[2] === 'ws-lp-77'));
                assert.ok(readyInfo.commsCalls.some((c) => c[0] === 'setExamActive' && c[1] === true));

                // Wait for Alpine mount, then trigger autosave: 1st request returns 403 kiosk_reason='no_heartbeat',
                // bundle exam-app.js must retry instead of immediately logging out to login.html.
                await waitUntil(lp, `(() => {
                    const el = document.querySelector('#examContent[x-data]');
                    if (!el || !window.Alpine) return false;
                    const comp = window.Alpine.$data(el);
                    return Boolean(comp && Array.isArray(comp.questions) && comp.questions.length > 0);
                })()`);

                await lp.evaluate(`(() => {
                    const comp = window.Alpine.$data(document.querySelector('#examContent[x-data]'));
                    comp.questions[0].answer_text = '4';
                    comp.performNetworkRequest('autosave', { logId: 9001, retries: 2, retryAttempt: 0 });
                })()`);

                const startWait = Date.now();
                while (recorded.autosaves.length < 2 && Date.now() - startWait < 5000) {
                    await new Promise((r) => setTimeout(r, 80));
                }
                assert.ok(recorded.autosaves.length >= 2, `Expected >=2 autosave attempts after bundle 403 retry, got ${recorded.autosaves.length}`);
                const stillOnExam = await lp.evaluate(`window.location.href.includes('exam.html')`);
                assert.equal(stillOnExam, true);
            } finally {
                await lp.close();
            }
        });

        await t.test('exam-app.js SEB 403 self-heal (/api/seb/verify) and extend_time (end_time_ms) work in real Lightpanda DOM', async () => {
            recorded.sebVerifies.length = 0;
            const lp = new LightpandaSession(cdpWs);
            await lp.connect();
            try {
                await lp.navigateAndWait(`${baseHttpUrl}/exam-app-seb-e2e`);
                await waitUntil(lp, `(() => {
                    if (typeof window.trySebSelfHeal !== 'function' || !window.Alpine) return false;
                    const el = document.getElementById('examContent');
                    const c = el ? window.Alpine.$data(el) : null;
                    return Boolean(c && typeof c.applyExamData === 'function' && window.__mockSockets.length > 0 && typeof window.__mockSockets[0].onmessage === 'function');
                })()`);
                const res = await lp.evaluate(`(async () => {
                    const ok = await window.trySebSelfHeal({ reason: 'seb_unverified', csrf_token: 'tok-403' });
                    return { ok, updatedCsrf: window.EXAM_CONFIG.csrfToken };
                })()`);

                assert.equal(res.ok, true);
                assert.equal(res.updatedCsrf, 'csrf-seb-healed');
                assert.equal(recorded.sebVerifies.length, 1);
                assert.equal(recorded.sebVerifies[0].configHashHdr, 'e'.repeat(64));
                assert.match(recorded.sebVerifies[0].body, new RegExp('config_key_hash=' + 'e'.repeat(64)));

                const targetEndMs = Date.now() + 5400000;
                const extendResult = await lp.evaluate(`(() => {
                    const comp = window.Alpine.$data(document.getElementById('examContent'));
                    const sock = window.__mockSockets[window.__mockSockets.length - 1];
                    sock.onmessage({ data: JSON.stringify({ event: 'connected', data: { attempt_id: 7701 } }) });
                    sock.onmessage({ data: JSON.stringify({
                        event: 'extend_time',
                        data: { test_id: 88, duration_minutes: 150, end_time_ms: ${targetEndMs}, server_time_ms: ${Date.now()} }
                    }) });
                    return {
                        endTimeMs: comp.endTimeMs,
                        durationMinutes: comp.durationMinutes,
                        wsAuthenticated: comp.wsAuthenticated,
                    };
                })()`);
                assert.equal(extendResult.wsAuthenticated, true);
                assert.equal(extendResult.endTimeMs, targetEndMs);
                assert.equal(extendResult.durationMinutes, 150);
            } finally {
                await lp.close();
            }
        });

        await t.test('ui-bundle/exam.html recovers from Failed to fetch on custom headers and shows Retry button when fully offline', async () => {
            recorded.initRequests.length = 0;
            const lpFallback = new LightpandaSession(cdpWs);
            await lpFallback.connect();
            try {
                await lpFallback.addInitScript(`
                    window.CommsBridge = {
                        getDeviceId: () => 'dev-lp-fallback',
                        startKiosk: () => {},
                        setExamActive: () => {},
                    };
                    const origFetch = window.fetch.bind(window);
                    window.fetch = function(url, opts) {
                        if (String(url).includes('/api/exam/init') && opts && opts.headers && opts.headers['X-Kiosk-Device-Id']) {
                            return Promise.reject(new TypeError('Failed to fetch'));
                        }
                        return origFetch(url, opts);
                    };
                `);
                await lpFallback.navigateAndWait(`${baseHttpUrl}/ui-bundle/exam.html?test_id=77`);
                const recovered = await waitUntil(lpFallback, `(() => {
                    return window.__configReady === true && window.EXAM_CONFIG && window.EXAM_CONFIG.attemptId === 7701;
                })()`);
                assert.equal(recovered, true);
                assert.equal(recorded.initRequests.length, 1);
                assert.equal(recorded.initRequests[0].deviceIdQuery, 'dev-lp-fallback');
            } finally {
                await lpFallback.close();
            }

            const lpOffline = new LightpandaSession(cdpWs);
            await lpOffline.connect();
            try {
                await lpOffline.addInitScript(`
                    window.fetch = () => Promise.reject(new TypeError('Failed to fetch'));
                `);
                await lpOffline.navigateAndWait(`${baseHttpUrl}/ui-bundle/exam.html?test_id=77`);
                const errUi = await waitUntil(lpOffline, `(() => {
                    const ls = document.getElementById('loading-screen');
                    if (!ls) return null;
                    const txt = ls.innerText || '';
                    return txt.includes('Muat Ulang / Coba Lagi') ? txt : null;
                })()`);
                assert.match(errUi, /Gagal terhubung ke server ujian/i);
                assert.match(errUi, /Muat Ulang \/ Coba Lagi/);
                assert.match(errUi, /Kembali ke Daftar Ujian/);
            } finally {
                await lpOffline.close();
            }
        });

        await t.test('ui-bundle login & dashboard show pre-exam Exit button ONLY inside Android CommsBridge and request login-exit-token cleanly', async () => {
            // 1) Normal browser (no CommsBridge): button must stay hidden
            const lpPlain = new LightpandaSession(cdpWs);
            await lpPlain.connect();
            try {
                await lpPlain.navigateAndWait(`${baseHttpUrl}/ui-bundle/login.html`);
                const hiddenDisplay = await lpPlain.evaluate(`getComputedStyle(document.getElementById('kioskExitWrap')).display`);
                assert.equal(hiddenDisplay, 'none');
            } finally {
                await lpPlain.close();
            }

            // 2) Android Kiosk CommsBridge present (allow mode): revealed and triggers requestExit(token)
            recorded.loginExitTokenCalls.length = 0;
            loginExitMode = 'allow';
            const lpKiosk = new LightpandaSession(cdpWs);
            await lpKiosk.connect();
            try {
                await lpKiosk.addInitScript(`
                    window.__exitRequestedTokens = [];
                    window.confirm = () => true;
                    window.CommsBridge = {
                        getDeviceId: () => 'lp-android-dev-01',
                        requestExit: (tok) => { window.__exitRequestedTokens.push(tok); },
                    };
                `);
                await lpKiosk.navigateAndWait(`${baseHttpUrl}/ui-bundle/login.html`);
                const visibleDisplay = await lpKiosk.evaluate(`getComputedStyle(document.getElementById('kioskExitWrap')).display`);
                assert.equal(visibleDisplay, 'block');
                await lpKiosk.evaluate(`document.getElementById('btnKioskLoginExit').click()`);
                const tokCalled = await waitUntil(lpKiosk, `window.__exitRequestedTokens.length === 1 ? window.__exitRequestedTokens[0] : null`);
                assert.equal(tokCalled, 'abcdef0123456789abcdef0123456789');
                assert.equal(recorded.loginExitTokenCalls[0].xRequestedWith, 'kiosk-bundle');
                assert.equal(recorded.loginExitTokenCalls[0].deviceId, 'lp-android-dev-01');
            } finally {
                await lpKiosk.close();
            }

            // 3) Android Kiosk CommsBridge (deny mode): shows server error and never calls requestExit
            loginExitMode = 'deny';
            const lpDenied = new LightpandaSession(cdpWs);
            await lpDenied.connect();
            try {
                await lpDenied.addInitScript(`
                    window.__exitRequestedTokens = [];
                    window.confirm = () => true;
                    window.CommsBridge = {
                        getDeviceId: () => 'lp-android-dev-busy',
                        requestExit: (tok) => { window.__exitRequestedTokens.push(tok); },
                    };
                `);
                await lpDenied.navigateAndWait(`${baseHttpUrl}/ui-bundle/login.html`);
                await lpDenied.evaluate(`document.getElementById('btnKioskLoginExit').click()`);
                const errText = await waitUntil(lpDenied, `(() => {
                    const e = document.getElementById('kioskExitErr');
                    return (e && getComputedStyle(e).display !== 'none') ? e.textContent : null;
                })()`);
                assert.match(errText, /Masih ada ujian aktif/);
                const calls = await lpDenied.evaluate(`window.__exitRequestedTokens.length`);
                assert.equal(calls, 0);
            } finally {
                await lpDenied.close();
            }

            // 4) Android dashboard: pre-exam Exit card renders even with empty exams when has_pending_attempts=false
            dashPendingMode = false;
            const lpDashFree = new LightpandaSession(cdpWs);
            await lpDashFree.connect();
            try {
                await lpDashFree.addInitScript(`
                    window.CommsBridge = {
                        getDeviceId: () => 'lp-android-dev-02',
                        requestExit: () => {},
                    };
                `);
                await lpDashFree.navigateAndWait(`${baseHttpUrl}/ui-bundle/dashboard.html`);
                const cardText = await waitUntil(lpDashFree, `(() => {
                    const c = document.querySelector('.k-exit-card');
                    return c ? c.textContent : null;
                })()`);
                assert.match(cardText, /Keluar dari Aplikasi Kiosk/);
            } finally {
                await lpDashFree.close();
            }

            // 5) Android dashboard: Exit card hidden when has_pending_attempts=true
            dashPendingMode = true;
            const lpDashBusy = new LightpandaSession(cdpWs);
            await lpDashBusy.connect();
            try {
                await lpDashBusy.addInitScript(`
                    window.CommsBridge = {
                        getDeviceId: () => 'lp-android-dev-03',
                        requestExit: () => {},
                    };
                `);
                await lpDashBusy.navigateAndWait(`${baseHttpUrl}/ui-bundle/dashboard.html`);
                const renderedEmpty = await waitUntil(lpDashBusy, `(() => {
                    const emp = document.querySelector('.k-empty');
                    return emp ? { count: document.querySelectorAll('.k-exit-card').length } : null;
                })()`);
                assert.equal(renderedEmpty.count, 0);
            } finally {
                await lpDashBusy.close();
            }

            // 6) Android dashboard: stale finished-exam ws_token falls back to login-exit-token on exit_denied when has_pending_attempts=false,
            //    and login.html clears any leftover finished-exam sessionStorage keys.
            dashPendingMode = false;
            loginExitMode = 'allow';
            recorded.loginExitTokenCalls.length = 0;
            const lpStaleFallback = new LightpandaSession(cdpWs);
            await lpStaleFallback.connect();
            try {
                await lpStaleFallback.addInitScript(`
                    window.__exitRequestedTokens = [];
                    sessionStorage.setItem('cbt_kiosk_exam_finished', '1');
                    sessionStorage.setItem('cbt_kiosk_ws_token', 'dead0000dead0000dead0000dead0000');
                    window.CommsBridge = {
                        getDeviceId: () => 'lp-android-dev-stale',
                        requestExit: (tok) => {
                            window.__exitRequestedTokens.push(tok);
                            if (tok === 'dead0000dead0000dead0000dead0000') {
                                setTimeout(() => window.dispatchEvent(new Event('exit_denied')), 0);
                            }
                        },
                    };
                `);
                await lpStaleFallback.navigateAndWait(`${baseHttpUrl}/ui-bundle/dashboard.html`);
                const exitBtnReady = await waitUntil(lpStaleFallback, `(() => {
                    const b = document.querySelector('.k-exit-card button');
                    return b ? b.textContent : null;
                })()`);
                assert.equal(exitBtnReady, 'Keluar dari Ujian');
                await lpStaleFallback.evaluate(`document.querySelector('.k-exit-card button').click()`);
                const fallbackTok = await waitUntil(lpStaleFallback, `window.__exitRequestedTokens.length >= 2 ? window.__exitRequestedTokens[1] : null`);
                assert.equal(fallbackTok, 'abcdef0123456789abcdef0123456789');
                assert.equal(recorded.loginExitTokenCalls.length, 1);
                assert.equal(recorded.loginExitTokenCalls[0].deviceId, 'lp-android-dev-stale');
                const cleared = await lpStaleFallback.evaluate(`({
                    fin: sessionStorage.getItem('cbt_kiosk_exam_finished'),
                    tok: sessionStorage.getItem('cbt_kiosk_ws_token'),
                })`);
                assert.equal(cleared.fin, null);
                assert.equal(cleared.tok, null);

                // Navigating to login.html also clears leftover finished-exam state
                await lpStaleFallback.evaluate(`
                    sessionStorage.setItem('cbt_kiosk_exam_finished', '1');
                    sessionStorage.setItem('cbt_kiosk_ws_token', 'old1111old1111old1111old1111old1');
                `);
                await lpStaleFallback.navigateAndWait(`${baseHttpUrl}/ui-bundle/login.html`);
                const clearedOnLogin = await lpStaleFallback.evaluate(`({
                    fin: sessionStorage.getItem('cbt_kiosk_exam_finished'),
                    tok: sessionStorage.getItem('cbt_kiosk_ws_token'),
                })`);
                assert.equal(clearedOnLogin.fin, null);
                assert.equal(clearedOnLogin.tok, null);
            } finally {
                await lpStaleFallback.close();
            }
        });
    } finally {
        try { lpProc.kill('SIGTERM'); } catch {}
        try { server.close(); } catch {}
    }
});
