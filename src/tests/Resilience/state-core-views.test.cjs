const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const vm = require('node:vm');
const test = require('node:test');
const assert = require('node:assert/strict');

function extractLastScript(filePath) {
    const html = readFileSync(resolve(__dirname, filePath), 'utf8');
    const matches = [...html.matchAll(/<script>([\s\S]*?)<\/script>/g)];
    assert.ok(matches.length > 0, `Expected <script> block in ${filePath}`);
    return matches[matches.length - 1][1];
}

function makeFakeElement(id, initial = {}) {
    const listeners = {};
    const attrs = {};
    const el = {
        id,
        checked: false,
        disabled: false,
        inert: false,
        value: '',
        style: {},
        children: [],
        className: '',
        textContent: '',
        innerHTML: '',
        ...initial,
        addEventListener(type, fn) {
            listeners[type] = listeners[type] || [];
            listeners[type].push(fn);
        },
        dispatchEvent(type) {
            for (const fn of listeners[type] || []) {
                fn({ target: el, type });
            }
        },
        setCustomValidity(msg) {
            el.validationMessage = String(msg || '');
        },
        setAttribute(k, v) {
            attrs[k] = String(v);
        },
        getAttribute(k) {
            return attrs[k];
        },
        appendChild(child) {
            el.children.push(child);
            return child;
        },
        querySelectorAll() {
            return el._descendants || [];
        },
    };
    return el;
}

test('admin/tests/form.php keeps controls submittable when test is disabled or mutex toggled', () => {
    const script = extractLastScript('../../app/Views/admin/tests/form.php');

    const elAutoSubmit = makeFakeElement('autoSubmitToggle', { checked: true });
    const elRepeatable = makeFakeElement('isRepeatableToggle', { checked: false });
    const elIsEnabled = makeFakeElement('isEnabledToggle', { checked: false });
    const selectScore = makeFakeElement('show_score_after_exam', { value: '1' });
    const elOptionsGroup = makeFakeElement('executionOptionsGroup', {
        _descendants: [elAutoSubmit, elRepeatable, selectScore],
    });

    const byId = {
        autoSubmitToggle: elAutoSubmit,
        isRepeatableToggle: elRepeatable,
        isEnabledToggle: elIsEnabled,
        executionOptionsGroup: elOptionsGroup,
    };
    const docListeners = {};
    const document = {
        addEventListener(type, fn) {
            docListeners[type] = fn;
        },
        getElementById(id) {
            return byId[id] || makeFakeElement(id);
        },
    };

    vm.runInNewContext(script, { document });
    docListeners.DOMContentLoaded();

    assert.equal(elOptionsGroup.inert, true);
    assert.equal(elOptionsGroup.getAttribute('aria-disabled'), 'true');
    assert.equal(selectScore.disabled, false, 'dropdown must stay enabled for POST');
    assert.equal(elAutoSubmit.disabled, false, 'checkbox must stay enabled for POST');

    elIsEnabled.checked = true;
    elIsEnabled.dispatchEvent('change');
    assert.equal(elOptionsGroup.inert, false);
    assert.equal(elRepeatable.checked, false);

    elRepeatable.checked = true;
    elRepeatable.dispatchEvent('change');
    assert.equal(elAutoSubmit.checked, false, 'selecting repeatable clears mutual-exclusion peer');
    assert.equal(elAutoSubmit.disabled, false, 'peer remains POST-submittable');
});

test('bundle/results.php renders Menunggu stat only when pending > 0', async () => {
    const script = extractLastScript('../../app/Views/bundle/results.php');

    async function renderSummary(summaryPayload) {
        const box = makeFakeElement('summary');
        const actions = makeFakeElement('actions');
        const byId = {
            summary: box,
            actions,
            pageTitle: makeFakeElement('pageTitle'),
            pageSubtitle: makeFakeElement('pageSubtitle'),
        };
        const document = {
            getElementById(id) {
                return byId[id] || makeFakeElement(id);
            },
            createElement(tag) {
                return makeFakeElement(tag);
            },
        };
        const window = { KIOSK_BASE_URL: '' };
        const reviewData = {
            status: 'success',
            test: { id: 1, name: 'Ujian Esai' },
            show_score: true,
            allow_review: false,
            summary: summaryPayload,
        };
        const fetchPromise = Promise.resolve({
            json: async () => reviewData,
        });
        vm.runInNewContext(script, {
            window,
            document,
            location: { search: '?test_id=1' },
            URLSearchParams,
            fetch: () => fetchPromise,
            CbtProto: {
                get: async () => ({ data: reviewData }),
            },
        });
        await new Promise((r) => setTimeout(r, 10));
        return JSON.stringify(box);
    }

    const withPending = await renderSummary({ score: 75, max_score: 100, correct: 3, wrong: 0, unanswered: 0, pending: 2 });
    assert.match(withPending, /"textContent":"Menunggu"/);
    assert.match(withPending, /"textContent":"2"/);

    const withoutPending = await renderSummary({ score: 80, max_score: 100, correct: 4, wrong: 1, unanswered: 0, pending: 0 });
    assert.doesNotMatch(withoutPending, /"textContent":"Menunggu"/);
});
