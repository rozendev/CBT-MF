'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function createQuestionFormHarness({ initialDescription, initialExplanation = '', swalConfirm = false }) {
    const viewPath = path.join(__dirname, '../../app/Views/admin/questions/form.php');
    const php = fs.readFileSync(viewPath, 'utf8');
    const scripts = [...php.matchAll(/<script>([\s\S]*?)<\/script>/g)].map(m => m[1]);
    assert.ok(scripts.length > 0, 'form.php must contain inline script');

    const rawJs = scripts[scripts.length - 1]
        .replace(/<\?=\s*json_encode\(array_map[\s\S]*?\?>/g, '["14px","16px"]')
        .replace(/<\?=\s*json_encode\(\$answers[\s\S]*?\?>/g, '[]')
        .replace(/<\?=[\s\S]*?\?>/g, '""');

    function makeNode(tag, id = '') {
        return {
            tagName: tag.toUpperCase(),
            id,
            className: '',
            value: '',
            innerHTML: '',
            textContent: '',
            style: {},
            dataset: {},
            children: [],
            previousElementSibling: null,
            parentNode: null,
            listeners: {},
            classList: {
                contains(cls) { return (this._owner.className || '').split(/\s+/).includes(cls); },
                replace(oldCls, newCls) {
                    const parts = (this._owner.className || '').split(/\s+/).filter(Boolean);
                    this._owner.className = parts.map(c => (c === oldCls ? newCls : c)).join(' ');
                },
            },
            addEventListener(ev, fn) { this.listeners[ev] = fn; },
            appendChild(child) {
                child.parentNode = this;
                this.children.push(child);
                return child;
            },
            insertBefore(newNode, refNode) {
                newNode.parentNode = this;
                const idx = this.children.indexOf(refNode);
                if (idx >= 0) this.children.splice(idx, 0, newNode);
                else this.children.push(newNode);
                return newNode;
            },
            remove() {
                if (!this.parentNode) return;
                this.parentNode.children = this.parentNode.children.filter(c => c !== this);
            },
            querySelector(sel) {
                if (sel === '.btn-toggle-raw-html') return this._btnRaw || null;
                if (sel === '.btn-unlock-quill') return this._btnUnlock || null;
                return null;
            },
        };
    }

    const descCardBody = makeNode('div', 'desc-card-body');
    const descToolbar = makeNode('div');
    descToolbar.className = 'ql-toolbar ql-snow';
    descToolbar.classList._owner = descToolbar;
    const editorDescription = makeNode('div', 'editor-description');
    editorDescription.innerHTML = initialDescription;
    editorDescription.previousElementSibling = descToolbar;
    const textareaDescription = makeNode('textarea', 'description');
    textareaDescription.value = initialDescription;
    descCardBody.appendChild(descToolbar);
    descCardBody.appendChild(editorDescription);
    descCardBody.appendChild(textareaDescription);

    const explCardBody = makeNode('div', 'expl-card-body');
    const explToolbar = makeNode('div');
    explToolbar.className = 'ql-toolbar ql-snow';
    explToolbar.classList._owner = explToolbar;
    const editorExplanation = makeNode('div', 'editor-explanation');
    editorExplanation.innerHTML = initialExplanation;
    editorExplanation.previousElementSibling = explToolbar;
    const textareaExplanation = makeNode('textarea', 'explanation');
    textareaExplanation.value = initialExplanation;
    explCardBody.appendChild(explToolbar);
    explCardBody.appendChild(editorExplanation);
    explCardBody.appendChild(textareaExplanation);

    const topicSelect = makeNode('select', 'topic_id');
    const subjectSelect = makeNode('select', 'subject_id');
    const questionType = makeNode('select', 'question_type');
    questionType.value = '1';
    const answerMode = makeNode('select', 'answer_mode');
    answerMode.value = 'exact';
    const answerModeWrap = makeNode('div', 'answer_mode_wrap');
    const answersContainer = makeNode('div', 'answers-container');
    const addBtn = makeNode('button');

    const byId = {
        topic_id: topicSelect,
        subject_id: subjectSelect,
        'editor-description': editorDescription,
        description: textareaDescription,
        'editor-explanation': editorExplanation,
        explanation: textareaExplanation,
        question_type: questionType,
        answer_mode: answerMode,
        answer_mode_wrap: answerModeWrap,
        'answers-container': answersContainer,
    };

    const formHandlers = {};
    const quillInstances = {};
    const swalCalls = [];

    class FakeQuill {
        static import() { return { whitelist: [] }; }
        static register() {}
        constructor(selector) {
            const el = byId[selector.replace(/^#/, '')];
            // Simulate Quill 1.x stripping <math> & <table> into flat <p> tags on init!
            const stripped = (el.innerHTML || '').replace(/<\/?(?:math|mfrac|mn|msup|mi|table|tr|td)\b[^>]*>/gi, '');
            this.root = {
                innerHTML: stripped ? `<p>${stripped}</p>` : '<p><br></p>',
                addEventListener() {},
            };
            this.clipboard = {
                dangerouslyPasteHTML: (html) => {
                    const flat = String(html || '').replace(/<\/?(?:math|mfrac|mn|msup|mi|table|tr|td)\b[^>]*>/gi, '');
                    this.root.innerHTML = `<p>${flat}</p>`;
                },
            };
            quillInstances[selector] = this;
        }
        getModule() { return { addHandler() {} }; }
    }

    let readyFn = null;
    function $(sel) {
        if (sel === sandbox.document) {
            return { ready(fn) { readyFn = fn; } };
        }
        if (sel === 'form') {
            return { on(ev, fn) { formHandlers[ev] = fn; } };
        }
        if (sel === '#answers-card .btn-outline-primary') {
            return { show() {}, hide() {} };
        }
        if (sel === '#answers-container .pg-answer' || sel === '#answers-container .answer-row' || sel === '.matching-hidden') {
            return { each() {}, remove() {} };
        }
        if (typeof sel === 'string' && sel.startsWith('#')) {
            const node = byId[sel.slice(1)] || makeNode('div');
            return {
                val(v) {
                    if (arguments.length === 0) return node.value;
                    node.value = String(v);
                },
                html(v) {
                    if (arguments.length === 0) return node.innerHTML;
                    node.innerHTML = String(v);
                },
                toggle() {},
            };
        }
        return { val: () => '', each() {}, remove() {} };
    }

    const sandbox = {
        $,
        Quill: FakeQuill,
        Swal: {
            fire: async (opts) => {
                swalCalls.push(opts);
                return { isConfirmed: swalConfirm };
            },
            mixin: () => ({ fire() {} }),
        },
        DOMParser: class {
            parseFromString(str) {
                return { body: { textContent: str, childNodes: [], firstElementChild: null } };
            }
        },
        document: {
            getElementById(id) { return byId[id] || null; },
            createElement(tag) {
                const n = makeNode(tag);
                n.classList._owner = n;
                Object.defineProperty(n, 'innerHTML', {
                    get() { return this._html || ''; },
                    set(v) {
                        this._html = String(v);
                        if (this._html.includes('btn-toggle-raw-html')) {
                            this._btnRaw = makeNode('button');
                            this._btnRaw.className = 'btn btn-sm btn-outline-secondary btn-toggle-raw-html';
                            this._btnRaw.classList._owner = this._btnRaw;
                        }
                        if (this._html.includes('btn-unlock-quill')) {
                            this._btnUnlock = makeNode('button');
                            this._btnUnlock.className = 'btn btn-sm btn-outline-warning btn-unlock-quill';
                            this._btnUnlock.classList._owner = this._btnUnlock;
                        }
                    },
                });
                return n;
            },
        },
        fetch: async () => ({ json: async () => [] }),
        console,
    };

    vm.runInNewContext(rawJs, sandbox, { filename: 'form.inline.js' });
    if (readyFn) readyFn();

    return {
        descCardBody,
        editorDescription,
        textareaDescription,
        textareaExplanation,
        formHandlers,
        quillInstances,
        swalCalls,
    };
}

test('form.php preserves <math> and <table colspan/rowspan> intact when saving without unlocking Quill', () => {
    const richHtml = '<p>Hitung <math xmlns="http://www.w3.org/1998/Math/MathML"><mfrac><mn>1</mn><mn>2</mn></mfrac></math></p><table border="1"><tr><td colspan="2" rowspan="2">Data</td></tr></table>';
    const h = createQuestionFormHarness({ initialDescription: richHtml });

    // Editor div was cleared prior to Quill mount and hidden behind guard preview
    assert.equal(h.editorDescription.style.display, 'none');

    let prevented = false;
    h.formHandlers.submit({ preventDefault() { prevented = true; } });
    assert.equal(prevented, false);
    assert.equal(h.textareaDescription.value, richHtml);
});

test('form.php normal plain-text question continues using Quill without lock banner', () => {
    const plainHtml = 'Siapakah penemu bola lampu pijar komersial?';
    const h = createQuestionFormHarness({ initialDescription: plainHtml });

    assert.notEqual(h.editorDescription.style.display, 'none');
    h.formHandlers.submit({ preventDefault() {} });
    assert.equal(h.textareaDescription.value, `<p>${plainHtml}</p>`);
});

test('form.php raw HTML toggle edits <math> safely and cancelled unlock keeps lock intact', async () => {
    const richHtml = '<p><math xmlns="http://www.w3.org/1998/Math/MathML"><msup><mi>x</mi><mn>2</mn></msup></math></p>';
    const h = createQuestionFormHarness({ initialDescription: richHtml, swalConfirm: false });

    const guardWrapper = h.descCardBody.children.find(c => (c.className || '').includes('rich-content-guard'));
    assert.ok(guardWrapper, 'Guard wrapper should be mounted');

    const notice = guardWrapper.children[0];
    const rawTextarea = guardWrapper.children[2];

    // Cancelling unlock keeps locked state intact
    await notice._btnUnlock.listeners.click.call(notice._btnUnlock);
    assert.equal(h.swalCalls.length, 1);

    // Toggle raw HTML mode and update formula text
    notice._btnRaw.listeners.click.call(notice._btnRaw);
    assert.equal(rawTextarea.style.display, '');
    const updatedHtml = '<p>Nilai <math xmlns="http://www.w3.org/1998/Math/MathML"><msup><mi>x</mi><mn>3</mn></msup></math></p>';
    rawTextarea.value = updatedHtml;

    h.formHandlers.submit({ preventDefault() {} });
    assert.equal(h.textareaDescription.value, updatedHtml);
});

test('form.php explicit confirmed unlock hands content over to Quill visual editor', async () => {
    const richHtml = '<p>Rumus <math xmlns="http://www.w3.org/1998/Math/MathML"><mn>42</mn></math></p>';
    const h = createQuestionFormHarness({ initialDescription: richHtml, swalConfirm: true });

    const guardWrapper = h.descCardBody.children.find(c => (c.className || '').includes('rich-content-guard'));
    const notice = guardWrapper.children[0];

    await notice._btnUnlock.listeners.click.call(notice._btnUnlock);
    assert.equal(h.editorDescription.style.display, '');
    h.formHandlers.submit({ preventDefault() {} });
    assert.match(h.textareaDescription.value, /Rumus 42/);
});
