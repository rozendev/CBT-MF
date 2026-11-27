'use strict';

// Run:
//   node --test src/tests/Import/rich-content-browser-e2e.test.cjs
//
// End-to-end headless browser suite via Lightpanda CDP (0 internet/CDN needed):
// 1. Loads real `public/vendor/quill/quill.js` against the rich-content guard in
//    `app/Views/admin/questions/form.php` to verify `<math>` and `<table colspan/rowspan>`
//    survive real Quill 1.x DOM initialization, raw HTML editing, and unlock confirmation.
// 2. Loads real `public/ui-bundle/exam.html` (Alpine.js + `exam-app.js`) to verify
//    converted MathML Core (`<mfrac>`, `<munderover>`, `<mmultiscripts>`) and merged
//    reference tables (`<td colspan="2" rowspan="2">`) render intact in `.question-text`
//    and `.answer-content`, with zero script execution on sanitized XSS payloads.
// 3. Loads real `public/assets/word-import-prompts.js` in browser context and checks all 4 tabs.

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

async function waitForPort(port, timeoutMs = 5000) {
    const start = Date.now();
    while (Date.now() - start < timeoutMs) {
        const ok = await new Promise((r) => {
            const sock = net.createConnection({ host: '127.0.0.1', port }, () => {
                sock.destroy();
                r(true);
            });
            sock.on('error', () => r(false));
        });
        if (ok) return;
        await new Promise((r) => setTimeout(r, 60));
    }
    throw new Error(`Timed out waiting for Lightpanda CDP on port ${port}`);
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
                    if (msg.error) rej(new Error(`${msg.error.message || 'CDP error'}`));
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
                rej(new Error(`Timed out waiting for ${method}`));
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

async function waitUntil(session, predicateExpr, timeoutMs = 5000) {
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

function buildQuestionFormTestHtml(baseUrl, initialDescHtml) {
    const formPhp = readFileSync(resolve(ROOT_SRC, 'app/Views/admin/questions/form.php'), 'utf8');
    const scripts = [...formPhp.matchAll(/<script>([\s\S]*?)<\/script>/g)].map((m) => m[1]);
    const inlineJs = scripts[scripts.length - 1]
        .replace(/<\?=\s*json_encode\(array_map[\s\S]*?\?>/g, '["14px","16px","18px"]')
        .replace(/<\?=\s*json_encode\(\$answers[\s\S]*?\?>/g, JSON.stringify([
            { id: 10, description: '<math xmlns="http://www.w3.org/1998/Math/MathML"><msup><mi>x</mi><mn>2</mn></msup></math>', is_correct: 1 },
            { id: 11, description: '<math xmlns="http://www.w3.org/1998/Math/MathML"><msub><mi>x</mi><mn>2</mn></msub></math>', is_correct: 0 },
        ]))
        .replace(/<\?=\s*base_url\('\/admin\/questions\/topics'\)\s*\?>/g, `${baseUrl}/admin/questions/topics`)
        .replace(/<\?=\s*base_url\('\/admin\/questions\/upload-image'\)\s*\?>/g, `${baseUrl}/admin/questions/upload-image`)
        .replace(/<\?=[\s\S]*?\?>/g, '');

    const escapedForTextarea = initialDescHtml
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');

    return `<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <link rel="stylesheet" href="${baseUrl}/vendor/quill/quill.snow.css">
</head>
<body>
  <form id="qForm" action="/save" method="POST">
    <div id="desc-card">
      <div id="editor-description">${initialDescHtml}</div>
      <textarea style="display:none" id="description" name="description">${escapedForTextarea}</textarea>
    </div>
    <div id="answers-card">
      <button type="button" class="btn-outline-primary">+</button>
      <div id="answers-container"></div>
    </div>
    <div id="expl-card">
      <div id="editor-explanation"></div>
      <textarea style="display:none" id="explanation" name="explanation"></textarea>
    </div>
    <select id="subject_id" name="subject_id"><option value="1" selected>Matematika</option></select>
    <select id="topic_id" name="topic_id"><option value="">Umum</option></select>
    <select id="question_type" name="type"><option value="1" selected>PG</option></select>
    <div id="answer_mode_wrap"><select id="answer_mode" name="answer_mode"><option value="exact">Exact</option></select></div>
    <button type="submit" id="btnSave">Simpan</button>
  </form>
  <script>
    window.__xssExecuted = false;
    window.__swalConfirmNext = false;
    window.__swalCount = 0;
    window.Swal = {
      fire: async function(opts) {
        window.__swalCount++;
        return { isConfirmed: !!window.__swalConfirmNext };
      },
      mixin: function() { return { fire: function() {} }; }
    };
    // Minimal jQuery shim operating directly on real browser DOM elements!
    window.$ = function(sel) {
      if (sel === document) {
        return {
          ready: function(fn) {
            if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
            else setTimeout(fn, 0);
          }
        };
      }
      const els = typeof sel === 'string'
        ? Array.from(document.querySelectorAll(sel))
        : (sel instanceof Element ? [sel] : []);
      return {
        val: function(v) {
          if (arguments.length === 0) return els[0] ? els[0].value : '';
          els.forEach(e => { e.value = v; });
          return this;
        },
        html: function(v) {
          if (arguments.length === 0) return els[0] ? els[0].innerHTML : '';
          els.forEach(e => { e.innerHTML = v; });
          return this;
        },
        toggle: function(show) {
          els.forEach(e => { e.style.display = show ? '' : 'none'; });
          return this;
        },
        show: function() { els.forEach(e => { e.style.display = ''; }); return this; },
        hide: function() { els.forEach(e => { e.style.display = 'none'; }); return this; },
        remove: function() { els.forEach(e => e.remove()); return this; },
        each: function(fn) { els.forEach((el, idx) => fn.call(el, idx, el)); return this; },
        find: function(sub) { return window.$(els[0] ? els[0].querySelector(sub) : null); },
        on: function(ev, fn) { els.forEach(e => e.addEventListener(ev, fn)); return this; }
      };
    };
  </script>
  <script src="${baseUrl}/vendor/quill/quill.js"></script>
  <script>${inlineJs}</script>
  <script>
    document.getElementById('qForm').addEventListener('submit', function(e) {
      e.preventDefault();
      window.__lastSubmittedDescription = document.getElementById('description').value;
    });
  </script>
</body>
</html>`;
}

test('Lightpanda headless browser E2E: real Quill 1.x rich-content guard, student exam MathML/table DOM, and prompt optimizer', { skip: !HAS_LIGHTPANDA && 'Lightpanda binary missing' }, async () => {
    const cdpPort = await getFreePort();
    const lpProc = spawn(LIGHTPANDA_BIN, ['serve', '--host', '127.0.0.1', '--port', String(cdpPort)], {
        stdio: 'ignore',
    });

    let baseHttpUrl = '';
    const richQuestionStem = '<div style="font-size: 16px;">Hitung integral dan tabel berikut:<br>'
        + '<math xmlns="http://www.w3.org/1998/Math/MathML" display="block">'
        + '<mrow><munderover><mo stretchy="true">∑</mo><mrow><mi>i</mi><mo>=</mo><mn>1</mn></mrow><mi>n</mi></munderover>'
        + '<mfrac><mrow><mn>2</mn><mi>x</mi><mo>+</mo><mn>1</mn></mrow><msqrt><mi>x</mi></msqrt></mfrac></mrow>'
        + '<mmultiscripts><mi>C</mi><mprescripts/><mn>6</mn><mn>14</mn></mmultiscripts>'
        + '<mo>&lt;</mo><mi mathvariant="normal">script</mi><mo>&gt;</mo><mtext>&lt;img src=x onerror="window.__xssExecuted=true"&gt;</mtext>'
        + '</math><br>'
        + '<div class="table-responsive my-3"><table class="table table-bordered table-sm" border="1">'
        + '<tr><td rowspan="2">Kelompok</td><td colspan="2">Hasil Ukur</td></tr>'
        + '<tr><td>Awal</td><td>Akhir</td></tr>'
        + '</table></div></div>';

    const server = http.createServer((req, res) => {
        const parsed = new URL(req.url, baseHttpUrl || 'http://127.0.0.1');
        const pathname = parsed.pathname;

        if (pathname.startsWith('/vendor/') || pathname.startsWith('/assets/') || pathname.startsWith('/ui-bundle/assets/')) {
            const asset = readPublicFile(pathname);
            if (asset) {
                res.writeHead(200, { 'Content-Type': asset.mime });
                return res.end(asset.content);
            }
        }

        if (pathname === '/test-form-rich') {
            res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
            return res.end(buildQuestionFormTestHtml(baseHttpUrl, richQuestionStem));
        }

        if (pathname === '/test-form-plain') {
            res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
            return res.end(buildQuestionFormTestHtml(baseHttpUrl, '<p>Ibu kota provinsi Lampung adalah...</p>'));
        }

        if (pathname === '/test-prompts') {
            res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
            return res.end(`<!doctype html><html><body><script src="${baseHttpUrl}/assets/word-import-prompts.js"></script></body></html>`);
        }

        if (pathname === '/ui-bundle/exam.html') {
            let html = readFileSync(resolve(ROOT_SRC, 'public/ui-bundle/exam.html'), 'utf8');
            const escapedOrigin = baseHttpUrl.replace(/\//g, '\\/');
            html = html.replace(/window\.KIOSK_BASE_URL\s*=\s*"[^"]*"/, `window.KIOSK_BASE_URL = ${JSON.stringify(baseHttpUrl)}`)
                .replace(/https:\\\/\\\/[^"']+/g, escapedOrigin)
                .replace(/wss:\\\/\\\/[^"']+/g, escapedOrigin.replace('http:', 'ws:') + '\\/ws')
                .replace(/https:\/\/ujian\.min1pringsewu\.sch\.id/g, baseHttpUrl);
            res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
            return res.end(html);
        }

        if (pathname === '/api/exam/init') {
            const nowMs = Date.now();
            res.writeHead(200, { 'Content-Type': 'application/json' });
            return res.end(JSON.stringify({
                status: 'success',
                attempt_id: 777,
                ws_token: '',
                ws_url: '',
                csrf_name: 'csrf_test',
                csrf_token: 'tok-123',
                user: { id: 9, firstname: 'Budi', lastname: 'Siswa' },
                anti_cheat: { enabled: false, max_strikes: 3, auto_submit_on_cheat: false },
                test: {
                    id: 999,
                    name: 'Ujian Matematika & Kimia',
                    duration_minutes: 60,
                    passing_score: 70,
                    max_score: 100,
                    show_menu: 1,
                    allow_noanswer: 1,
                    auto_logout_on_timeout: 0,
                    auto_submit_on_cheat: 0,
                    started_at_ms: nowMs - 60000,
                    begin_time_ms: nowMs - 60000,
                    end_time_ms: nowMs + 3540000,
                    server_now_ms: nowMs,
                    exam_mode: 'dynamic',
                    static_page_path: null,
                },
                questions: [
                    {
                        id: 5001,
                        log_id: 5001,
                        question_id: 301,
                        question_type: 1,
                        question_text: richQuestionStem,
                        description: richQuestionStem,
                        answer_text: null,
                        is_unsure: 0,
                        display_order: 1,
                    },
                ],
                answers: {
                    5001: [
                        {
                            id: 9001,
                            answer_id: 9001,
                            answer_text: '<div style="font-size: 16px;"><math xmlns="http://www.w3.org/1998/Math/MathML"><msup><mi>x</mi><mn>2</mn></msup></math></div>',
                            is_selected: 0,
                        },
                        {
                            id: 9002,
                            answer_id: 9002,
                            answer_text: '<div style="font-size: 16px;"><math xmlns="http://www.w3.org/1998/Math/MathML"><msub><mi>x</mi><mn>2</mn></msub></math></div>',
                            is_selected: 0,
                        },
                    ],
                },
            }));
        }

        if (pathname === '/admin/questions/topics') {
            res.writeHead(200, { 'Content-Type': 'application/json' });
            return res.end('[]');
        }

        res.writeHead(200, { 'Content-Type': 'application/json' });
        res.end('{"status":"ok"}');
    });

    await new Promise((r) => server.listen(0, '127.0.0.1', r));
    baseHttpUrl = `http://127.0.0.1:${server.address().port}`;
    await waitForPort(cdpPort);

    const session = new LightpandaSession(`ws://127.0.0.1:${cdpPort}`);
    try {
        await session.connect();

        // ── 1. Real Quill 1.x + form.php Rich-Content Guard ──────────────────
        // Wait until $(document).ready() has mounted the guard and bound form submit handler
        await session.navigateAndWait(`${baseHttpUrl}/test-form-rich`);
        await waitUntil(session, `Boolean(document.querySelector('.rich-content-guard'))`);

        const formInitialCheck = await session.evaluate(`(() => {
            document.getElementById('qForm').dispatchEvent(new Event('submit', { cancelable: true }));
            const submittedVal = document.getElementById('description').value;
            const preview = document.querySelector('.rich-guard-preview');
            return {
                quillLoaded: typeof window.Quill === 'function',
                editorHidden: document.getElementById('editor-description').style.display === 'none',
                hasPreviewMfrac: Boolean(preview && preview.querySelector('mfrac')),
                hasPreviewColspan: Boolean(preview && preview.querySelector('td[colspan="2"]')),
                hasPreviewRowspan: Boolean(preview && preview.querySelector('td[rowspan="2"]')),
                submittedExactMatch: submittedVal === ${JSON.stringify(richQuestionStem)},
                xssExecuted: window.__xssExecuted,
            };
        })()`);

        assert.equal(formInitialCheck.quillLoaded, true, 'Real Quill 1.x loaded in browser');
        assert.equal(formInitialCheck.editorHidden, true, 'Quill editor hidden while rich guard locked');
        assert.equal(formInitialCheck.hasPreviewMfrac, true, 'Preview renders <mfrac> DOM node');
        assert.equal(formInitialCheck.hasPreviewColspan, true, 'Preview renders <td colspan="2">');
        assert.equal(formInitialCheck.hasPreviewRowspan, true, 'Preview renders <td rowspan="2">');
        assert.equal(formInitialCheck.submittedExactMatch, true, 'Submitting locked form preserves <math> and <table> 100% intact');
        assert.equal(formInitialCheck.xssExecuted, false, 'Sanitized payload never executes JS in browser');

        // Edit raw HTML & verify unlock confirmation flow against real Quill
        const formUnlockCheck = await session.evaluate(`(async () => {
            // 1. Toggle Raw HTML editor and modify math expression while keeping <mfrac>
            const rawBtn = document.querySelector('.btn-toggle-raw-html');
            rawBtn.click();
            const rawArea = document.querySelector('.rich-content-guard textarea');
            rawArea.value = '<p>Rumus baru: <math xmlns="http://www.w3.org/1998/Math/MathML"><mfrac><mn>7</mn><mn>8</mn></mfrac></math></p>';
            rawArea.dispatchEvent(new Event('input'));
            document.getElementById('qForm').dispatchEvent(new Event('submit', { cancelable: true }));
            const rawSubmitted = document.getElementById('description').value;

            // Lock back
            rawBtn.click();

            // 2. Cancel unlock -> stays locked
            window.__swalConfirmNext = false;
            document.querySelector('.btn-unlock-quill').click();
            await new Promise(r => setTimeout(r, 30));
            const stillLocked = Boolean(document.querySelector('.rich-content-guard'));

            // 3. Confirm unlock -> hands over to real Quill (which flattens <mfrac>, proving why the guard is essential!)
            window.__swalConfirmNext = true;
            document.querySelector('.btn-unlock-quill').click();
            await new Promise(r => setTimeout(r, 50));
            document.getElementById('qForm').dispatchEvent(new Event('submit', { cancelable: true }));
            const unlockedSubmitted = document.getElementById('description').value;

            return {
                rawPreservedMfrac: rawSubmitted.includes('<mfrac><mn>7</mn><mn>8</mn></mfrac>'),
                stillLockedAfterCancel: stillLocked,
                guardRemovedAfterConfirm: !document.querySelector('.rich-content-guard'),
                editorVisibleAfterConfirm: document.getElementById('editor-description').style.display === '',
                quillFlattenedMathOnUnlock: !unlockedSubmitted.includes('<mfrac>'),
            };
        })()`);

        assert.equal(formUnlockCheck.rawPreservedMfrac, true, 'Raw HTML edit preserves updated <mfrac>');
        assert.equal(formUnlockCheck.stillLockedAfterCancel, true);
        assert.equal(formUnlockCheck.guardRemovedAfterConfirm, true);
        assert.equal(formUnlockCheck.editorVisibleAfterConfirm, true);
        assert.equal(formUnlockCheck.quillFlattenedMathOnUnlock, true, 'Real Quill strips <mfrac> once unlocked, proving the guard prevented silent data loss');

        // Plain question without <math>/<table> uses real Quill directly
        await session.navigateAndWait(`${baseHttpUrl}/test-form-plain`);
        await waitUntil(session, `Boolean(document.querySelector('.ql-editor'))`);
        await new Promise((r) => setTimeout(r, 40));
        const plainCheck = await session.evaluate(`(() => {
            document.getElementById('qForm').dispatchEvent(new Event('submit', { cancelable: true }));
            return {
                hasGuard: Boolean(document.querySelector('.rich-content-guard')),
                submittedHtml: document.getElementById('description').value,
            };
        })()`);
        assert.equal(plainCheck.hasGuard, false);
        assert.match(plainCheck.submittedHtml, /Ibu kota provinsi Lampung/);

        // ── 2. Real Student Exam Shell (`ui-bundle/exam.html` + Alpine `x-html`) ──
        await session.navigateAndWait(`${baseHttpUrl}/ui-bundle/exam.html?test_id=999`);
        await waitUntil(session, `(() => {
            const gateBtn = document.getElementById('gateSubmit');
            const prep = document.getElementById('prepareScreen');
            if (prep && prep.style.display !== 'none' && gateBtn) {
                gateBtn.click();
            }
            return Boolean(document.querySelector('.question-text mfrac'));
        })()`);

        const studentExamDom = await session.evaluate(`(() => {
            const qBox = document.querySelector('.question-text');
            const ansBoxes = Array.from(document.querySelectorAll('.answer-content'));
            return {
                hasMunderover: Boolean(qBox && qBox.querySelector('munderover')),
                hasMfrac: Boolean(qBox && qBox.querySelector('mfrac')),
                hasMmultiscripts: Boolean(qBox && qBox.querySelector('mmultiscripts')),
                hasColspan2: Boolean(qBox && qBox.querySelector('td[colspan="2"]')),
                hasRowspan2: Boolean(qBox && qBox.querySelector('td[rowspan="2"]')),
                optionHasMsup: ansBoxes.some(el => Boolean(el.querySelector('msup'))),
                optionHasMsub: ansBoxes.some(el => Boolean(el.querySelector('msub'))),
                noScriptTag: !qBox.querySelector('script') && !qBox.querySelector('img[onerror]'),
                xssFlag: Boolean(window.__xssExecuted),
            };
        })()`);

        assert.deepEqual(studentExamDom, {
            hasMunderover: true,
            hasMfrac: true,
            hasMmultiscripts: true,
            hasColspan2: true,
            hasRowspan2: true,
            optionHasMsup: true,
            optionHasMsub: true,
            noScriptTag: true,
            xssFlag: false,
        });

        // ── 3. Real Browser Execution of `word-import-prompts.js` ────────────
        await session.navigateAndWait(`${baseHttpUrl}/test-prompts`);
        const promptCheck = await session.evaluate(`(() => {
            const providers = ['claude', 'chatgpt', 'gemini', 'universal'];
            return providers.every(p => {
                const txt = window.WordImportPrompts.generatePrompt(p, { count: '30', level: 'sma', difficulty: 'hots' });
                return txt.includes('30 questions')
                    && /Unicode/i.test(txt)
                    && /OMML/i.test(txt)
                    && /LaTeX/i.test(txt)
                    && /merged cells/i.test(txt);
            });
        })()`);
        assert.equal(promptCheck, true);
    } finally {
        await session.close();
        server.close();
        lpProc.kill('SIGKILL');
    }
});
