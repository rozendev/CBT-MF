const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const vm = require('node:vm');
const test = require('node:test');
const assert = require('node:assert/strict');

const read = (rel) => readFileSync(resolve(__dirname, '../..', rel), 'utf8');

function extractToggleScript() {
    const raw = read('app/Views/layouts/_password_toggle.php');
    const start = raw.indexOf('<script>');
    const end = raw.lastIndexOf('</script>');
    assert.ok(start !== -1 && end > start, '_password_toggle.php must contain <script>');
    return raw.slice(start + 8, end);
}

function makeClassList(initialClasses = []) {
    const set = new Set(initialClasses);
    return {
        add: (...cls) => cls.forEach((c) => set.add(c)),
        remove: (...cls) => cls.forEach((c) => set.delete(c)),
        contains: (c) => set.has(c),
        toggle(c, force) {
            if (force === undefined) {
                if (set.has(c)) { set.delete(c); return false; }
                set.add(c); return true;
            }
            if (force) set.add(c); else set.delete(c);
            return !!force;
        },
    };
}

function makeToggleFixture({ targetId, eyeClass, slashClass, dataset = {} }) {
    const input = { id: targetId, type: 'password' };
    const eye = { classList: makeClassList([eyeClass]) };
    const slash = { classList: makeClassList([slashClass, 'd-none']) };
    const listeners = {};
    const attrs = {};
    const btn = {
        dataset: { target: targetId, ...dataset },
        querySelector(sel) {
            const parts = sel.split(',').map((s) => s.trim().replace(/^\./, ''));
            if (parts.includes(eyeClass)) return eye;
            if (parts.includes(slashClass)) return slash;
            return null;
        },
        setAttribute(k, v) { attrs[k] = String(v); },
        getAttribute(k) { return attrs[k] ?? null; },
        addEventListener(type, fn) { (listeners[type] ||= []).push(fn); },
        click() { for (const fn of listeners.click || []) fn(); },
    };
    return { input, eye, slash, btn };
}

test('views/auth/login.php defines .d-none, keeps text input padding-right, hides ::-ms-reveal, and has .toggle-password', () => {
    const raw = read('app/Views/auth/login.php');
    assert.match(raw, /\.d-none\s*\{\s*display:\s*none\s*!important;\s*\}/);
    assert.match(raw, /\.password-wrap input\[type="password"\],\s*\.password-wrap input\[type="text"\]\s*\{\s*padding-right:\s*\d+px;\s*\}/);
    assert.match(raw, /\.password-wrap input::-ms-reveal/);
    assert.match(raw, /<button[^>]*class="[^"]*\btoggle-password\b[^"]*"[^>]*data-target="password"/);
    assert.match(raw, /layouts\/_password_toggle\.php/);
});

test('views/admin/users/form.php and views/student/exam/prepare.php bind .toggle-password on their eye buttons', () => {
    const adminForm = read('app/Views/admin/users/form.php');
    assert.match(adminForm, /<input type="password"(?:[^>]|\?>)*id="password"/s);
    assert.match(adminForm, /<button[^>]*class="[^"]*\btoggle-password\b[^"]*"[^>]*data-target="password"/);
    assert.match(adminForm, /#password::-ms-reveal/);
    assert.match(adminForm, /layouts\/_password_toggle\.php/);

    const prepareView = read('app/Views/student/exam/prepare.php');
    assert.match(prepareView, /<input type="password"[^>]*id="exam_password"/);
    assert.match(prepareView, /<button[^>]*class="[^"]*\btoggle-password\b[^"]*"[^>]*data-target="exam_password"/);
    assert.match(prepareView, /#exam_password::-ms-reveal/);
    assert.match(prepareView, /layouts\/_password_toggle\.php/);
});

test('shared _password_toggle.php toggles type, eye/slash icons, aria attributes, and pageshow state across login, admin, and prepare', () => {
    const script = extractToggleScript();
    const loginFix = makeToggleFixture({ targetId: 'password', eyeClass: 'icon-eye', slashClass: 'icon-eye-slash' });
    const adminFix = makeToggleFixture({ targetId: 'password_admin', eyeClass: 'bi-eye', slashClass: 'bi-eye-slash' });
    const prepFix = makeToggleFixture({
        targetId: 'exam_password',
        eyeClass: 'bi-eye',
        slashClass: 'bi-eye-slash',
        dataset: { labelShow: 'Tampilkan password ujian', labelHide: 'Sembunyikan password ujian' },
    });

    const byId = {
        password: loginFix.input,
        password_admin: adminFix.input,
        exam_password: prepFix.input,
    };
    const windowHandlers = {};
    const ctx = {
        document: {
            readyState: 'complete',
            getElementById: (id) => byId[id] || null,
            querySelectorAll: (sel) => (sel === '.toggle-password' ? [loginFix.btn, adminFix.btn, prepFix.btn] : []),
            addEventListener() {},
        },
        window: {
            addEventListener: (ev, fn) => (windowHandlers[ev] ||= []).push(fn),
        },
    };
    vm.runInNewContext(script, ctx);

    for (const [name, fix, showLbl, hideLbl] of [
        ['login', loginFix, 'Tampilkan password', 'Sembunyikan password'],
        ['admin', adminFix, 'Tampilkan password', 'Sembunyikan password'],
        ['prepare', prepFix, 'Tampilkan password ujian', 'Sembunyikan password ujian'],
    ]) {
        assert.equal(fix.input.type, 'password', `${name} initial type`);
        assert.equal(fix.eye.classList.contains('d-none'), false, `${name} initial eye visible`);
        assert.equal(fix.slash.classList.contains('d-none'), true, `${name} initial slash hidden`);
        assert.equal(fix.btn.getAttribute('aria-pressed'), 'false');
        assert.equal(fix.btn.getAttribute('aria-label'), showLbl);

        fix.btn.click();
        assert.equal(fix.input.type, 'text', `${name} shown type`);
        assert.equal(fix.eye.classList.contains('d-none'), true, `${name} shown eye hidden`);
        assert.equal(fix.slash.classList.contains('d-none'), false, `${name} shown slash visible`);
        assert.equal(fix.btn.getAttribute('aria-pressed'), 'true');
        assert.equal(fix.btn.getAttribute('aria-label'), hideLbl);

        fix.btn.click();
        assert.equal(fix.input.type, 'password', `${name} hidden again`);
        assert.equal(fix.eye.classList.contains('d-none'), false);
        assert.equal(fix.slash.classList.contains('d-none'), true);
        assert.equal(fix.btn.getAttribute('aria-pressed'), 'false');
        assert.equal(fix.btn.getAttribute('aria-label'), showLbl);
    }

    // Simulasikan BFCache restore ketika browser mengembalikan type="text"
    loginFix.input.type = 'text';
    for (const fn of windowHandlers.pageshow || []) fn();
    assert.equal(loginFix.eye.classList.contains('d-none'), true);
    assert.equal(loginFix.slash.classList.contains('d-none'), false);
    assert.equal(loginFix.btn.getAttribute('aria-pressed'), 'true');
});

test('AuthController uniform login error includes terblokir without triggering false inline Request Unban auto-detection', () => {
    const auth = read('app/Controllers/Auth/AuthController.php');
    const matches = auth.match(/return \$fail\('Username atau password salah, atau akun Anda terblokir\.'\);/g) || [];
    assert.equal(matches.length, 2, 'Both uniform failure branches in attemptLogin must return the exact same message');

    const msg = 'Username atau password salah, atau akun Anda terblokir.'.toLowerCase();
    for (const kw of ['dinonaktifkan', 'ditangguhkan', 'diblokir', 'dikunci']) {
        assert.equal(msg.includes(kw), false, `Uniform error must not match inline auto-button keyword "${kw}"`);
    }
});
