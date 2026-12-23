'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function loadWordImportScript({ submitImpl, swalImpl }) {
    const viewPath = path.join(__dirname, '../../app/Views/admin/questions/word_import.php');
    const php = fs.readFileSync(viewPath, 'utf8');
    const scripts = [...php.matchAll(/<script>([\s\S]*?)<\/script>/g)].map(m => m[1]);
    assert.ok(scripts.length > 0, 'Inline script must exist in word_import.php');

    const rawJs = scripts[scripts.length - 1]
        .replace(/'<\?=\s*base_url\(([^)]+)\)\s*\?>'/g, "'http://localhost/' + $1")
        .replace(/<\?=\s*\(int\)\s*session\('user_id'\)\s*\?>/g, '1')
        .replace(/<\?=[\s\S]*?\?>/g, '""');

    const listeners = {};
    const elements = {
        moduleSelect: { value: '1', addEventListener: () => {} },
        newModuleGroup: { style: {} },
        importForm: {
            action: '/admin/questions/word-import/process',
            addEventListener(ev, fn) { listeners[ev] = fn; },
        },
        btnSubmit: { disabled: false, textContent: 'Proses Import Soal' },
        wordImportProgress: { textContent: '' },
    };

    const inputs = {
        'input[name="new_module_name"]': { value: '' },
        'input[name="subject_name"]': { value: 'IPA Kelas 6' },
        'input[name="word_file"]': { files: [{ name: 'soal.docx' }] },
    };

    class FakeFormData {
        constructor() { this.map = new Map(); }
        set(k, v) { this.map.set(k, String(v)); }
        get(k) { return this.map.get(k); }
    }

    const swalCalls = [];
    const submitCalls = [];

    const sandbox = {
        document: {
            addEventListener(ev, fn) { if (ev === 'DOMContentLoaded') fn(); },
            getElementById(id) { return elements[id] || null; },
            querySelector(sel) { return inputs[sel] || null; },
        },
        window: { location: { href: '' } },
        FormData: FakeFormData,
        AdminImport: {
            pending: () => false,
            resume: async () => null,
            submit: async (url, fd, statusBase, key, update) => {
                submitCalls.push({ url, dry_run: fd.get('dry_run') });
                return submitImpl(fd, submitCalls.length);
            },
        },
        Swal: {
            fire: async (opts) => {
                swalCalls.push(opts);
                return swalImpl ? swalImpl(opts, swalCalls.length) : { isConfirmed: false };
            },
        },
        console,
    };

    vm.runInNewContext(rawJs, sandbox, { filename: 'word_import.inline.js' });
    return { listeners, swalCalls, submitCalls, elements };
}

test('word_import UI runs dry_run=1 first and commits with dry_run=0 only after user confirms', async () => {
    const { listeners, swalCalls, submitCalls } = loadWordImportScript({
        submitImpl: async (fd) => {
            if (fd.get('dry_run') === '1') {
                return {
                    status: 'preview',
                    subject: 'IPA Kelas 6',
                    summary: {
                        total: 2,
                        siap_masuk: 2,
                        duplikat: 0,
                        anomali: 1,
                        by_type: { pg: 1, pg_kompleks: 0, esai: 1, menjodohkan: 0, benar_salah: 0 },
                    },
                    preview_items: [
                        { no: 1, type: 1, type_label: 'PG', snippet: 'Bacalah teks...', option_count: 4, delimited: true },
                        { no: 2, type: 3, type_label: 'Esai', snippet: 'Jelaskan...', option_count: 0, delimited: false },
                    ],
                    anomalies: [
                        { code: 'W001', paragraph: 3, snippet: 'A. Bandung', message: 'Opsi terbungkus', help: 'Pindahkan \\' },
                    ],
                    duplicates: [],
                    warnings: [],
                };
            }
            return {
                status: 'success',
                subject: 'IPA Kelas 6',
                summary: { total: 2, masuk: 2, duplikat: 0, ditolak: 0 },
                duplicates: [],
                rejected: [],
                warnings: [],
            };
        },
        swalImpl: async (opts, callNo) => ({ isConfirmed: callNo === 1 }),
    });

    listeners.submit({ preventDefault() {} });
    await new Promise(r => setImmediate(r));
    await new Promise(r => setImmediate(r));

    assert.equal(submitCalls.length, 2);
    assert.equal(submitCalls[0].dry_run, '1');
    assert.equal(submitCalls[1].dry_run, '0');
    assert.match(swalCalls[0].title, /Konfirmasi Import \(2 Soal\)/);
    assert.match(swalCalls[0].html, /1 PG, 1 Esai/);
    assert.match(swalCalls[0].html, /W001/);
    assert.match(swalCalls[1].title, /Import Selesai/);
});

test('word_import UI cancels commit when user declines preview confirmation', async () => {
    const { listeners, submitCalls } = loadWordImportScript({
        submitImpl: async () => ({
            status: 'preview',
            subject: 'IPA Kelas 6',
            summary: { total: 5, siap_masuk: 5, duplikat: 0, anomali: 0, by_type: { pg: 5 } },
            preview_items: [],
            anomalies: [],
            duplicates: [],
            warnings: [],
        }),
        swalImpl: async () => ({ isConfirmed: false }),
    });

    listeners.submit({ preventDefault() {} });
    await new Promise(r => setImmediate(r));
    await new Promise(r => setImmediate(r));

    assert.equal(submitCalls.length, 1);
    assert.equal(submitCalls[0].dry_run, '1');
});

test('word_import UI renders rustc-style diagnostics and escapes HTML on validation_error', async () => {
    const { listeners, swalCalls, submitCalls } = loadWordImportScript({
        submitImpl: async () => ({
            status: 'validation_error',
            errors: ['error[E001]: Pembuka "/" tidak ditutup'],
            diagnostics: [{
                code: 'E001',
                severity: 'error',
                paragraph: 7,
                snippet: '<script>alert(1)</script>',
                message: 'Pembuka "/" belum ditutup "\\".',
                help: 'Tambahkan "\\" sebelum opsi A.',
            }],
            anomalies: [],
        }),
        swalImpl: async () => ({ isConfirmed: true }),
    });

    listeners.submit({ preventDefault() {} });
    await new Promise(r => setImmediate(r));

    assert.equal(submitCalls.length, 1);
    assert.equal(swalCalls.length, 1);
    assert.equal(swalCalls[0].icon, 'error');
    assert.match(swalCalls[0].html, /E001/);
    assert.match(swalCalls[0].html, /Paragraf #7/);
    assert.match(swalCalls[0].html, /&lt;script&gt;alert\(1\)&lt;\/script&gt;/);
    assert.doesNotMatch(swalCalls[0].html, /<script>alert\(1\)<\/script>/);
});

test('WordImportPrompts generates model-optimized English prompts with strict format and dynamic options', () => {
    const prompts = require('../../public/assets/word-import-prompts.js');
    const providers = ['claude', 'chatgpt', 'gemini', 'universal'];

    for (const provider of providers) {
        const text = prompts.generatePrompt(provider, { count: '25', level: 'smp', difficulty: 'hots' });
        assert.match(text, /25 questions/, `${provider} includes selected count`);
        assert.match(text, /Junior High School \(SMP\/MTs/, `${provider} includes selected level`);
        assert.match(text, /HOTS-focused/, `${provider} includes selected difficulty`);
        assert.match(text, /Indonesian/i, `${provider} includes language matching policy`);
        assert.match(text, /English/i, `${provider} includes English language policy`);
        assert.match(text, /Tipe: Menjodohkan/, `${provider} preserves parser keyword Menjodohkan`);
        assert.match(text, /Tipe: Benar\/Salah/, `${provider} preserves parser keyword Benar/Salah`);
        assert.match(text, /Tipe: Esai/, `${provider} preserves parser keyword Esai`);
        assert.match(text, /Jawaban:/, `${provider} preserves parser keyword Jawaban:`);
        assert.match(text, /\.docx/, `${provider} includes .docx delivery instruction`);
        assert.match(text, /before.*option/i, `${provider} warns to close \\ before option A`);
        assert.match(text, /NOT a (?:printed )?paper exam/i, `${provider} explicitly frames Digital CBT vs paper exam`);
        assert.match(text, /SHUFFLED/i, `${provider} tells AI questions are shuffled / standalone`);
        assert.match(text, /1\. \/\n/, `${provider} demonstrates mandatory uniform N. / ... \\ discipline`);
        assert.match(text, /List Bullet|bullet list styles|auto-numbering/i, `${provider} forbids Word auto-list/bullet styles`);
        assert.match(text, /Unicode/i, `${provider} instructs clean Unicode math for simple formulas`);
        assert.match(text, /OMML/i, `${provider} references native Word OMML equations for complex math`);
        assert.match(text, /LaTeX/i, `${provider} explicitly forbids raw LaTeX text`);
        assert.match(text, /merged cells/i, `${provider} enforces flat 2-column pair tables vs reference tables`);
    }

    // Model-specific structural signatures
    const claude = prompts.generatePrompt('claude', {});
    assert.match(claude, /<role>[\s\S]*<\/role>/);
    assert.match(claude, /<strict_cbt_format>[\s\S]*<\/strict_cbt_format>/);
    assert.match(claude, /<validation_checklist>[\s\S]*<\/validation_checklist>/);

    const chatgpt = prompts.generatePrompt('chatgpt', {});
    assert.match(chatgpt, /### Role/);
    assert.match(chatgpt, /python-docx/);

    const gemini = prompts.generatePrompt('gemini', {});
    assert.match(gemini, /\[Role\]/);
    assert.match(gemini, /\[Task Directive\][\s\S]*Based on the attached material above/);
});

test('WordImportPrompts Advance mode locks exact teacher-specified composition and custom notes across all providers', () => {
    const prompts = require('../../public/assets/word-import-prompts.js');
    const providers = ['claude', 'chatgpt', 'gemini', 'universal'];
    const comp = { pg: 10, pg_kompleks: 5, esai: 0, menjodohkan: 2, benar_salah: 0 };
    const summary = prompts.summarizeComposition(comp);

    assert.equal(summary.active, true);
    assert.equal(summary.total, 17);

    for (const provider of providers) {
        const text = prompts.generatePrompt(provider, {
            count: '50', // must be overridden by exact Advance total (17)
            composition: comp,
            custom_notes: 'Fokus Bab 3 Fotosintesis untuk kelas 5 SD',
        });
        assert.match(text, /EXACTLY 17 questions/, `${provider} locks exact total 17`);
        assert.match(text, /EXACTLY 10 Single Multiple Choice/, `${provider} specifies 10 PG`);
        assert.match(text, /EXACTLY 5 Complex Multiple Choice/, `${provider} specifies 5 PGK`);
        assert.match(text, /EXACTLY 2 Matching/, `${provider} specifies 2 Menjodohkan`);
        assert.match(text, /Do NOT generate any of these unrequested types:.*Essay.*True\/False/, `${provider} excludes unrequested types`);
        assert.match(text, /Fokus Bab 3 Fotosintesis untuk kelas 5 SD/, `${provider} injects teacher custom notes`);
    }
});

test('WordImportPrompts rejects illegal state when Advance composition exceeds selected target count', () => {
    const prompts = require('../../public/assets/word-import-prompts.js');
    const comp = { pg: 15, pg_kompleks: 10, esai: 0, menjodohkan: 0, benar_salah: 0 }; // total = 25

    const invalid = prompts.validateComposition(comp, '20');
    assert.equal(invalid.valid, false);
    assert.equal(invalid.state, 'exceeds_target_count');
    assert.equal(invalid.total, 25);
    assert.equal(invalid.max, 20);
    assert.equal(invalid.excess, 5);

    assert.throws(
        () => prompts.generatePrompt('claude', { count: '20', composition: comp }),
        (err) => err instanceof RangeError && err.code === 'ILLEGAL_COMPOSITION_EXCEEDS_COUNT'
    );

    // Equal to target count (25/25) or auto count is valid
    assert.equal(prompts.validateComposition(comp, '25').valid, true);
    assert.equal(prompts.validateComposition(comp, 'auto').valid, true);
    assert.doesNotThrow(() => prompts.generatePrompt('claude', { count: '25', composition: comp }));
    assert.doesNotThrow(() => prompts.generatePrompt('claude', { count: 'auto', composition: comp }));
});
