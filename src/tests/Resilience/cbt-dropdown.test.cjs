'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

const ROOT = resolve(__dirname, '../..');

function makeSelectPrototype() {
    const proto = {};
    const backing = new WeakMap();
    Object.defineProperty(proto, 'value', {
        configurable: true,
        get() { return backing.get(this) ?? ''; },
        set(v) { backing.set(this, String(v ?? '')); },
    });
    return proto;
}

function makeElement(tagName, opts = {}, customProto = null) {
    const attrs = new Map();
    const listeners = new Map();
    const classes = new Set();
    const el = Object.create(customProto || Object.prototype);
    Object.assign(el, {
        tagName: tagName.toUpperCase(),
        nodeType: 1,
        children: [],
        options: opts.options || [],
        multiple: !!opts.multiple,
        disabled: !!opts.disabled,
        dataset: {},
        style: {},
        parentNode: null,
        nextSibling: null,
        closestSelector: opts.closest || (() => null),
        classList: {
            add: (...c) => c.forEach((x) => classes.add(x)),
            remove: (...c) => c.forEach((x) => classes.delete(x)),
            toggle: (c, force) => {
                if (force === undefined) {
                    if (classes.has(c)) classes.delete(c);
                    else classes.add(c);
                } else if (force) classes.add(c);
                else classes.delete(c);
            },
            contains: (c) => classes.has(c),
        },
        getAttribute: (k) => (attrs.has(k) ? attrs.get(k) : null),
        setAttribute: (k, v) => attrs.set(k, String(v)),
        addEventListener: (ev, cb) => {
            if (!listeners.has(ev)) listeners.set(ev, []);
            listeners.get(ev).push(cb);
        },
        dispatchEvent: (ev) => {
            const cbs = listeners.get(ev.type) || [];
            cbs.forEach((cb) => cb.call(el, ev));
            return true;
        },
        closest: (sel) => el.closestSelector(sel),
        appendChild: (child) => {
            child.parentNode = el;
            el.children.push(child);
            return child;
        },
        insertBefore: (newNode, refNode) => {
            newNode.parentNode = el;
            el.children.push(newNode);
            if (refNode === null && el.children.length > 1) {
                el.children[el.children.length - 2].nextSibling = newNode;
            }
            return newNode;
        },
        getBoundingClientRect: () => ({ bottom: 100, top: 60 }),
        focus: () => {},
        contains: (target) => target === el || el.children.some((c) => c.contains && c.contains(target)),
        querySelector: (sel) => findBySelector(el, sel)[0] || null,
        querySelectorAll: (sel) => findBySelector(el, sel),
        textContent: opts.textContent || '',
    });
    Object.defineProperty(el, 'className', {
        configurable: true,
        set(v) {
            classes.clear();
            String(v || '').split(/\s+/).filter(Boolean).forEach((x) => classes.add(x));
        },
        get() { return Array.from(classes).join(' '); },
    });
    Object.defineProperty(el, 'innerHTML', {
        configurable: true,
        set(v) { if (v === '') el.children = []; },
        get() { return ''; },
    });
    if (customProto) {
        el.value = opts.value ?? '';
    } else {
        el.value = opts.value ?? '';
    }
    return el;
}

function findBySelector(root, sel) {
    const out = [];
    const cls = sel.startsWith('.') ? sel.slice(1) : null;
    const tag = !cls ? sel.toUpperCase() : null;
    function walk(node) {
        for (const ch of node.children || []) {
            if ((cls && ch.classList.contains(cls)) || (tag && ch.tagName === tag)) {
                out.push(ch);
            }
            walk(ch);
        }
    }
    walk(root);
    return out;
}

test('cbt-custom-select enhances non-Quill selects, filters search, and bridges native change events', () => {
    const code = readFileSync(resolve(ROOT, 'public/assets/cbt-custom-select.js'), 'utf8');
    const optEmpty = { value: '', textContent: '-- Pilih Jawaban --', hidden: false, disabled: false };
    const optA = { value: 'Alpha', textContent: 'Alpha', hidden: false, disabled: false };
    const optB = { value: 'Beta', textContent: 'Beta', hidden: false, disabled: false };

    const selectProto = makeSelectPrototype();
    const container = makeElement('div');
    const sel = makeElement('SELECT', { value: '', options: [optEmpty, optA, optB] }, selectProto);
    container.appendChild(sel);

    const quillSel = makeElement('SELECT', {
        value: 'small',
        options: [{ value: 'small', textContent: 'Small', hidden: false, disabled: false }],
        closest: (s) => (s.includes('.ql-toolbar') ? {} : null),
    }, selectProto);
    container.appendChild(quillSel);

    const changeFired = [];
    sel.addEventListener('change', () => changeFired.push(sel.value));

    const doc = {
        readyState: 'complete',
        body: container,
        addEventListener: () => {},
        createElement: (t) => makeElement(t),
        createElementNS: (_ns, t) => makeElement(t),
        querySelectorAll: (s) => findBySelector(container, s),
    };
    class FakeEvent {
        constructor(type, init = {}) {
            this.type = type;
            this.bubbles = !!init.bubbles;
        }
    }
    const ctx = {
        window: { innerHeight: 800 },
        document: doc,
        Event: FakeEvent,
        HTMLSelectElement: { prototype: selectProto },
        setTimeout,
        clearTimeout,
    };
    ctx.window.document = doc;
    ctx.window.Event = FakeEvent;
    ctx.window.HTMLSelectElement = ctx.HTMLSelectElement;

    vm.runInNewContext(code, ctx);

    assert.equal(sel.dataset.cbtCustomSelect, '1');
    assert.equal(sel.tabIndex, -1);
    assert.equal(quillSel.dataset.cbtCustomSelect, undefined);

    const wrap = container.children.find((c) => c.classList.contains('cbt-cs-wrap'));
    assert.ok(wrap);
    const trigger = wrap.querySelector('.cbt-cs-trigger');
    sel.nextSibling = wrap;

    // Direct mousedown/click on hidden <select> must be prevented and routed to custom trigger
    let selectPrevented = false;
    let selectStopped = false;
    sel.dispatchEvent({
        type: 'mousedown',
        preventDefault: () => { selectPrevented = true; },
        stopPropagation: () => { selectStopped = true; },
    });
    assert.equal(selectPrevented, true);
    assert.equal(selectStopped, true);

    trigger.dispatchEvent({ type: 'click', stopPropagation: () => {} });
    assert.ok(wrap.classList.contains('is-open'));

    const optionBtns = wrap.querySelectorAll('.cbt-cs-option');
    assert.equal(optionBtns.length, 3);
    optionBtns[2].dispatchEvent({ type: 'click', stopPropagation: () => {} });

    assert.equal(sel.value, 'Beta');
    assert.deepEqual(changeFired, ['Beta']);
    assert.equal(wrap.querySelector('.cbt-cs-label').textContent, 'Beta');

    // Programmatic update syncs custom label back cleanly
    sel.value = 'Alpha';
    assert.equal(wrap.querySelector('.cbt-cs-label').textContent, 'Alpha');
});

test('cbt-select2 enhances selects with Select2 while skipping Quill selects and avoiding event recursion', () => {
    const code = readFileSync(resolve(ROOT, 'public/assets/cbt-select2.js'), 'utf8');
    const selectProto = makeSelectPrototype();
    const container = makeElement('div');
    const sel = makeElement('SELECT', {
        value: '1',
        options: [
            { value: '1', textContent: 'Satu' },
            { value: '2', textContent: 'Dua' },
        ],
    }, selectProto);
    const quillSel = makeElement('SELECT', {
        value: '14px',
        options: [{ value: '14px', textContent: '14px' }],
        closest: (s) => (s.includes('.ql-toolbar') ? {} : null),
    }, selectProto);
    container.appendChild(sel);
    container.appendChild(quillSel);

    const s2Triggers = [];
    const s2Calls = [];
    const s2Configs = [];
    function fake$(target) {
        const jqListeners = target.__jqListeners || (target.__jqListeners = new Map());
        return {
            fn: fake$.fn,
            data: (k) => (k === 'select2' ? !!target.__s2Init : null),
            select2: (opts) => {
                if (typeof opts === 'string') {
                    s2Calls.push(opts);
                    return;
                }
                target.__s2Init = true;
                s2Configs.push(opts);
            },
            next: () => ({ addClass: () => {}, removeClass: () => {} }),
            on: (evNames, cb) => {
                evNames.split(/\s+/).forEach((n) => {
                    if (!jqListeners.has(n)) jqListeners.set(n, []);
                    jqListeners.get(n).push(cb);
                });
            },
            trigger: (name) => {
                s2Triggers.push(name);
            },
        };
    }
    fake$.fn = { select2: function () {} };

    const nativeChanges = [];
    sel.addEventListener('change', () => nativeChanges.push(sel.value));
    sel.id = 'targetTestSelect';

    const docListeners = new Map();
    const doc = {
        readyState: 'complete',
        body: container,
        getElementById: (id) => (id === 'targetTestSelect' ? sel : null),
        addEventListener: (ev, cb) => {
            if (!docListeners.has(ev)) docListeners.set(ev, []);
            docListeners.get(ev).push(cb);
        },
        querySelectorAll: (s) => findBySelector(container, s),
    };
    class FakeEvent {
        constructor(type, init = {}) {
            this.type = type;
            this.bubbles = !!init.bubbles;
        }
    }
    const ctx = {
        window: { jQuery: fake$, document: doc },
        document: doc,
        Event: FakeEvent,
        HTMLSelectElement: { prototype: selectProto },
        setTimeout,
        clearTimeout,
    };
    ctx.window.Event = FakeEvent;
    ctx.window.HTMLSelectElement = ctx.HTMLSelectElement;

    vm.runInNewContext(code, ctx);

    assert.equal(sel.dataset.cbtS2, '1');
    assert.equal(sel.tabIndex, -1);
    assert.equal(quillSel.dataset.cbtS2, undefined);
    assert.equal(s2Configs.length, 1);
    assert.equal(s2Configs[0].theme, 'bootstrap-5');
    assert.equal(s2Configs[0].minimumResultsForSearch, Infinity);

    // Clicking label[for] prevents native select activation and opens Select2 instead
    let labelPrevented = false;
    const labelTarget = {
        closest: (s) => (s === 'label[for]' ? { getAttribute: (k) => (k === 'for' ? 'targetTestSelect' : null) } : null),
    };
    (docListeners.get('click') || []).forEach((cb) => cb({
        target: labelTarget,
        preventDefault: () => { labelPrevented = true; },
    }));
    assert.equal(labelPrevented, true);
    assert.ok(s2Calls.includes('open'));

    // Direct mousedown/click on enhanced <select> is prevented from triggering native picker
    let nativeMousePrevented = false;
    sel.dispatchEvent({
        type: 'mousedown',
        preventDefault: () => { nativeMousePrevented = true; },
        stopPropagation: () => {},
    });
    assert.equal(nativeMousePrevented, true);

    // Programmatic update pushes change.select2 to Select2 without dispatching native loop
    sel.value = '2';
    assert.deepEqual(s2Triggers, ['change.select2']);

    // Select2 selection dispatches native change for Alpine/listeners
    const cb = sel.__jqListeners.get('select2:select.cbtS2')[0];
    cb();
    assert.deepEqual(nativeChanges, ['2']);
});

test('CSS hides native selects completely from pointer hit-testing and min-height overrides', () => {
    const s2Css = readFileSync(resolve(ROOT, 'public/assets/css/cbt-select2.css'), 'utf8');
    const kioskCss = readFileSync(resolve(ROOT, 'public/assets/kiosk-bundle.css'), 'utf8');

    for (const css of [s2Css, kioskCss]) {
        assert.match(css, /pointer-events:\s*none\s*!important/);
        assert.match(css, /min-height:\s*0\s*!important/);
        assert.match(css, /min-width:\s*0\s*!important/);
        assert.match(css, /opacity:\s*0\s*!important/);
        assert.match(css, /z-index:\s*-1\s*!important/);
    }
    assert.match(s2Css, /select\.select2-hidden-accessible/);
    assert.match(kioskCss, /select\.cbt-cs-hidden/);
});
