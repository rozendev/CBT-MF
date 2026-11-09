// Run with Node + Playwright installed. Optional PLAYWRIGHT_MODULE and CHROMIUM_PATH.
// Real generated bundle and JS; API/CommsBridge fixtures only, never a live school server.
const assert = require('node:assert/strict');
const { createServer } = require('node:http');
const { mkdtempSync, readFileSync, existsSync, mkdirSync } = require('node:fs');
const { join, resolve, extname } = require('node:path');
const { tmpdir } = require('node:os');
const { spawnSync } = require('node:child_process');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');

const output = mkdtempSync(join(tmpdir(), 'cbt-kiosk-bundle-'));
const publicDir = join(output, 'public');
const bundleDir = join(publicDir, 'ui-bundle');
const captures = join(output, 'screenshots');
mkdirSync(captures);
const requests = [], errors = [], missing = [];
let scenario = {}, browser, page, checks = 0, activeCheck = '';
const user = { firstname: 'Nadia', lastname: 'Putri', username: 'siswa-024' };
const exam = { id: 7, name: 'Asesmen Matematika', duration_minutes: 60, passing_score: 70,
    max_score: 100, show_menu: 1, allow_noanswer: 1, exam_mode: 'normal',
    description: '<p>Baca setiap soal dengan teliti. Pilih jawaban yang paling tepat.</p>',
    begin_time_ms: Date.now(), server_now_ms: Date.now() };
const questions = [
    { question_id: 1, log_id: 1001, question_type: 1, question_text: '<p>Hasil dari 12 × 8 adalah …</p>' },
    { question_id: 2, log_id: 1002, question_type: 2, question_text: '<p>Pilih dua bilangan genap.</p>' },
    { question_id: 3, log_id: 1003, question_type: 3, question_text: '<p lang="ar" dir="rtl">اُكْتُبْ إِجَابَتَكَ بِوُضُوحٍ</p><p>Jelaskan langkah penyelesaian Anda.</p>', answer_text: '' },
    { question_id: 4, log_id: 1004, question_type: 4, question_text: '<p>Pasangkan bangun dengan jumlah sisinya.</p>' },
    { question_id: 5, log_id: 1005, question_type: 5, question_text: '<p>Tentukan benar atau salah.</p>' },
];
const answer = (id, text) => ({ answer_id: id, answer_text: text, is_selected: 0 });
const answers = {
    1001: [answer(11, '80'), answer(12, '96'), answer(13, '108'), answer(14, '120')],
    1002: [answer(21, '2'), answer(22, '3'), answer(23, '4')],
    1004: [answer(41, 'Segitiga|::|3'), answer(42, 'Persegi|::|4')],
    1005: [answer(51, 'Dua adalah bilangan genap.|::|Benar')],
};
function initData() {
    if (scenario.initError) return { status: 'error', message: 'Ujian belum dibuka.' };
    if (scenario.ejected) return { status: 'error', reason: 'ejected', message: 'Hubungi pengawas ruang ujian.' };
    if (scenario.prepare && !scenario.started) return { status: 'need_prepare', test: exam, password_required: true };
    return { status: 'success', test: exam, user, questions, answers, attempt_id: 81,
        anti_cheat: { enabled: false }, csrf_name: 'csrf_test', csrf_token: 'fixture', ws_token: 'fixture-ws' };
}
function reviewData() {
    return { status: 'success', test: exam, show_score: !scenario.hiddenScore, allow_review: !scenario.hiddenScore,
        show_correct: true, summary: { score: 80, max_score: 100, correct: 4, wrong: 1, unanswered: 0 },
        questions: [
            { question_text: questions[0].question_text, user_answers: [answer(12, '96')], correct_answers: [answer(12, '96')] },
            { question_text: '<p lang="ar" dir="rtl">اِقْرَأْ وَأَجِبْ</p><table style="width:1200px"><tr><td>Konten soal lebar</td></tr></table>',
                user_answers: [answer(31, 'Penjelasan siswa')], correct_answers: [] },
            { question_text: 'Pasangan', matching: [{ left: 'Segitiga', user: '4', correct: '3', is_correct: false }] },
        ] };
}
const server = createServer(async (req, res) => {
    const pathname = new URL(req.url, 'http://localhost').pathname;
    let body = '';
    for await (const chunk of req) body += chunk;
    requests.push({ pathname, body, method: req.method });
    const json = data => { res.setHeader('Content-Type', 'application/json'); res.end(JSON.stringify(data)); };
    if (pathname === '/login') return json(scenario.loginFailure ? { status: 'error', message: 'Password tidak sesuai.' } : { status: 'success' });
    if (pathname === '/logout') return json({ status: 'success' });
    if (pathname === '/api/student/exams') return json({ status: 'success', user, exams: scenario.empty ? [] :
        ['open', 'resume', 'done', 'not_yet', 'locked', 'closed'].map((status, i) => ({ ...exam, id: 7 + i,
            name: i === 0 ? exam.name : ['','Bahasa Indonesia', 'Ilmu Pengetahuan Alam', 'Bahasa Arab', 'Pendidikan Pancasila', 'Sejarah Kebudayaan Islam'][i],
            availability: { status, message: status === 'not_yet' ? 'Menunggu jadwal dari pengawas.' : '' } })) });
    if (pathname === '/api/exam/init') return json(initData());
    if (pathname === '/api/exam/start') {
        if (new URLSearchParams(body).get('password') !== 'TOKEN') return json({ status: 'error', message: 'Token tidak sesuai.' });
        scenario.started = true;
        return json({ status: 'success' });
    }
    if (pathname === '/api/student/review') return json(reviewData());
    if (pathname === '/api/exam/status/81') return json({ status: 'success', duration_minutes: exam.duration_minutes,
        end_time_ms: exam.begin_time_ms + exam.duration_minutes * 60000, server_time_ms: Date.now(), exam_mode: 'normal' });
    if (pathname === '/api/exam/autosave' && scenario.saveFailure) return json({ status: 'error', message: 'Penyimpanan belum tersedia.' });
    if (pathname.startsWith('/api/exam/')) return json({ status: 'success', score: 80, exam_mode: 'normal' });
    let file = pathname === '/js/kiosk-integration.js'
        ? resolve(__dirname, '../../public/js/kiosk-integration.js')
        : resolve(bundleDir, '.' + (pathname === '/' ? '/login.html' : pathname));
    if ((!file.startsWith(bundleDir + '/') && pathname !== '/js/kiosk-integration.js') || !existsSync(file)) {
        if (pathname !== '/favicon.ico') missing.push(pathname);
        res.statusCode = 404; return res.end('Not found');
    }
    res.setHeader('Content-Type', ({ '.html': 'text/html; charset=utf-8', '.js': 'application/javascript', '.css': 'text/css', '.png': 'image/png' })[extname(file)] || 'application/octet-stream');
    res.end(readFileSync(file));
});
async function check(name, fn) { activeCheck = name; await fn(); checks++; console.log('PASS ' + name); }
async function fits() {
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Page overflows horizontally');
}
async function shot(name) { await page.screenshot({ path: join(captures, name + '.png'), fullPage: true }); }
async function waitForRequest(pathname) {
    const limit = Date.now() + 7000;
    while (!requests.some(r => r.pathname === pathname) && Date.now() < limit) await new Promise(r => setTimeout(r, 50));
    assert.ok(requests.some(r => r.pathname === pathname), 'Missing request ' + pathname);
}

(async () => {
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    const base = 'http://127.0.0.1:' + server.address().port;
    const build = spawnSync('php', [join(__dirname, 'build-bundle-fixture.php'), publicDir], {
        env: { ...process.env, BUNDLE_TEST_BASE_URL: base }, encoding: 'utf8' });
    assert.equal(build.status, 0, build.stdout + build.stderr);
    console.log('BUILD ' + build.stdout.trim());
    browser = await chromium.launch({ headless: true, executablePath: process.env.CHROMIUM_PATH || undefined,
        args: ['--no-sandbox'] });
    const context = await browser.newContext({ viewport: { width: 390, height: 844 }, reducedMotion: 'reduce' });
    await context.addInitScript(() => {
        window.addEventListener('unhandledrejection', event => {
            console.log('Fixture rejection: ' + JSON.stringify(event.reason));
        });
        window.__bridgeCalls = [];
        window.CommsBridge = {
            getDeviceId: () => 'fixture-device',
            startKiosk: (...args) => window.__bridgeCalls.push(['startKiosk', ...args]),
            setExamActive: (...args) => window.__bridgeCalls.push(['setExamActive', ...args]),
            requestExit: (...args) => window.__bridgeCalls.push(['requestExit', ...args]),
            showToast: () => {},
        };
    });
    page = await context.newPage();
    page.on('pageerror', error => errors.push(activeCheck + ': ' + (error.stack || error.message)));
    page.on('console', message => { if (message.text().startsWith('Fixture rejection:')) console.log(message.text()); });
    page.setDefaultTimeout(8000);
    await check('login validation, failure, and native device identity', async () => {
        await page.goto(base + '/login.html');
        await page.locator('#btn').click();
        assert.match(await page.locator('#err').textContent(), /wajib/i);
        assert.ok(!requests.some(r => r.pathname === '/login'));
        await page.locator('#username').fill('siswa-024');
        await page.locator('#password').fill('fixture-password');
        scenario.loginFailure = true;
        await page.locator('#btn').click();
        await page.locator('#err').filter({ hasText: 'Password tidak sesuai.' }).waitFor();
        assert.ok(!await page.locator('#btn').isDisabled());
        assert.match(requests.find(r => r.pathname === '/login').body, /device_id=fixture-device/);
        await fits(); await shot('login-mobile');
        scenario.loginFailure = false;
        await page.locator('#btn').click();
        await page.waitForURL('**/dashboard.html');
    });
    await check('dashboard identity, all availability states, and narrow layout', async () => {
        await page.locator('#whoName').filter({ hasText: 'Nadia Putri' }).waitFor();
        assert.equal(await page.locator('#list button:disabled').count(), 3);
        assert.equal(await page.locator('#list button:not(:disabled)').count(), 3);
        await fits(); await shot('dashboard-mobile');
        await page.setViewportSize({ width: 320, height: 640 }); await fits();
        await page.setViewportSize({ width: 1280, height: 900 }); await fits(); await shot('dashboard-wide');
        await page.setViewportSize({ width: 390, height: 844 });
    });
    await check('empty dashboard explains the absence of exams', async () => {
        scenario.empty = true; await page.reload();
        await page.locator('#list').filter({ hasText: /Belum ada ujian/ }).waitFor();
        scenario.empty = false;
    });
    await check('preparation token gate preserves validation and start contract', async () => {
        scenario = { prepare: true };
        await page.goto(base + '/exam.html?test_id=7');
        await page.locator('#prepareScreen').waitFor({ state: 'visible' });
        await fits(); await shot('prepare-mobile');
        await page.locator('#gatePassword').fill('SALAH');
        await page.locator('#gateSubmit').click();
        await page.locator('#gateError').filter({ hasText: 'Token tidak sesuai.' }).waitFor();
        await page.locator('#gatePassword').fill('TOKEN');
        await page.locator('#gateReveal').check();
        assert.equal(await page.locator('#gatePassword').getAttribute('type'), 'text');
        await page.locator('#gateSubmit').click();
        await page.locator('#examContent').waitFor({ state: 'visible' });
        await page.locator('.answer-option').first().waitFor();
        await page.locator('.exam-timer-chip').waitFor({ state: 'visible' });
        assert.match(await page.locator('.exam-timer-chip').textContent(), /\d{2}:\d{2}:\d{2}/);
        assert.ok(await page.evaluate(() => __bridgeCalls.some(c => c[0] === 'setExamActive' && c[1] === true)));
    });
    await check('answer selection autosaves and navigation/flag remain usable', async () => {
        await page.locator('.answer-option').filter({ hasText: '96' }).click();
        await waitForRequest('/api/exam/autosave');
        assert.match(requests.find(r => r.pathname === '/api/exam/autosave').body, /1001/);
        await page.locator('.btn-flag').click();
        assert.match(await page.locator('.btn-flag').getAttribute('class'), /active/);
        await fits(); await shot('exam-mobile');
        assert.ok(await page.locator('.exam-timer-chip').isVisible());
        await page.locator('.btn-nav.filled').click();
        await page.locator('.question-text').filter({ hasText: 'Pilih dua' }).waitFor();
        await page.locator('input[type=checkbox]').first().check();
        await page.locator('.btn-sidebar-toggle').click();
        await page.locator('#questionGridSheet').waitFor({ state: 'visible' });
        await page.locator('#questionGridSheet .q-grid-btn').nth(2).click();
        await page.locator('#questionGridSheet').waitFor({ state: 'hidden' });
        await page.locator('textarea').fill('Langkah penyelesaian yang disimpan.');
        await page.waitForFunction(() => localStorage.getItem('current_question_index_81') === '2');
        await fits();
    });
    await check('matching and true/false controls work on 320px screens', async () => {
        await page.setViewportSize({ width: 320, height: 700 });
        await page.locator('.btn-nav.filled').click();
        await page.locator('select').first().selectOption('3');
        await fits();
        await page.locator('.btn-nav.filled').click();
        await page.locator('input[value=Benar]').check();
        await fits();
    });
    await check('network loss displays guidance and reconnecting restores questions', async () => {
        await context.setOffline(true);
        const offline = page.locator('.offline-overlay').filter({ hasText: 'Koneksi terputus' });
        await offline.waitFor({ state: 'visible' });
        await fits(); await shot('network-offline');
        await context.setOffline(false);
        await offline.waitFor({ state: 'hidden' });
        await page.locator('.question-container').waitFor({ state: 'visible' });
    });
    await check('desktop question panel and finish confirmation are visible', async () => {
        await page.setViewportSize({ width: 1280, height: 900 });
        await page.locator('.desktop-drawer .q-grid-btn').first().click();
        await page.locator('.question-text').filter({ hasText: '12 × 8' }).waitFor();
        await fits(); await shot('exam-wide');
        await page.locator('.desktop-drawer button').filter({ hasText: /Akhiri|Kumpulkan/ }).click();
        await page.locator('#finishModal').waitFor({ state: 'visible' });
        await shot('finish-modal');
        await page.locator('#finishModal .btn-success').click();
        await page.waitForURL('**/results.html?test_id=7&finished=1');
        await waitForRequest('/api/exam/finish');
    });
    await check('results reveal score explicitly and native exit denial recovers', async () => {
        await page.locator('#actions button').filter({ hasText: /Lihat [Nn]ilai/ }).click();
        assert.match(await page.locator('#summary').textContent(), /80/);
        const exit = await page.locator('#actions button').filter({ hasText: /Keluar dari [Uu]jian/ }).elementHandle();
        await exit.click();
        assert.ok(await exit.isDisabled());
        await page.evaluate(() => window.dispatchEvent(new Event('exit_denied')));
        assert.ok(!await exit.isDisabled());
        await fits(); await shot('results-wide');
        await page.setViewportSize({ width: 390, height: 844 }); await fits(); await shot('results-mobile');
        await page.locator('#actions button').filter({ hasText: /Review|Tinjau/ }).click();
        await page.waitForURL('**/review.html?test_id=7');
    });
    await check('review keeps Arabic, matching answers, and wide teacher content inside page', async () => {
        await page.locator('#review').filter({ hasText: 'Seharusnya: 3' }).waitFor();
        assert.match(await page.locator('#review').textContent(), /اِقْرَأْ/);
        await fits(); await shot('review-mobile');
    });
    await check('hidden scores and unavailable review are respected', async () => {
        scenario.hiddenScore = true;
        await page.goto(base + '/results.html?test_id=7');
        await page.locator('#summary').filter({ hasText: /Nilai tidak ditampilkan/ }).waitFor();
        assert.equal(await page.locator('#actions button').filter({ hasText: /Review|Tinjau/ }).count(), 0);
        await page.goto(base + '/review.html?test_id=7');
        await page.locator('#review').filter({ hasText: /tidak tersedia/ }).waitFor();
    });
    await check('exam initialization errors have a working route back', async () => {
        scenario = { initError: true };
        await page.goto(base + '/exam.html?test_id=7');
        await page.locator('#loading-screen button').click();
        await page.waitForURL('**/dashboard.html');
    });
    await check('ejected state hides questions and preserves kiosk exit boundary', async () => {
        scenario = { ejected: true };
        await page.goto(base + '/exam.html?test_id=7');
        await page.locator('#ejectedOverlay').waitFor({ state: 'visible' });
        assert.ok(!await page.locator('#examContent').isVisible());
        assert.ok(!await page.evaluate(() => __bridgeCalls.some(c => c[0] === 'requestExit')));
        await fits();
    });
    await check('save failure remains visible and blocks successful completion', async () => {
        scenario = { saveFailure: true };
        await page.goto(base + '/exam.html?test_id=7');
        await page.locator('.answer-option').filter({ hasText: '108' }).click();
        await page.locator('.offline-overlay').filter({ hasText: 'Gagal Menyimpan Jawaban' }).waitFor({ state: 'visible' });
        const finishedBefore = requests.filter(r => r.pathname === '/api/exam/finish').length;
        await page.evaluate(() => Alpine.$data(document.getElementById('examContent')).submitFinish());
        assert.equal(requests.filter(r => r.pathname === '/api/exam/finish').length, finishedBefore);
        await fits(); await shot('save-failure');
    });
    assert.deepEqual(errors, [], 'Unexpected browser JavaScript errors');
    assert.deepEqual(missing, [], 'Missing bundle assets');
    console.log(`PASS ${checks} browser scenarios; screenshots: ${captures}`);
})().catch(async error => {
    console.error(error);
    if (page) await page.screenshot({ path: join(captures, 'failure.png'), fullPage: true }).catch(() => {});
    console.error('Artifacts:', output, '\nBrowser errors:', errors, '\nMissing assets:', missing);
    process.exitCode = 1;
}).finally(async () => {
    await browser?.close();
    server.close();
});
