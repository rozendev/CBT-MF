const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const vm = require('node:vm');
const test = require('node:test');
const assert = require('node:assert/strict');
const { CbtProto, protoResponse, decodeReq } = require('./_proto_helper.cjs');

const staticTemplatePath = resolve(__dirname, '../../app/Views/admin/static/static_exam_template.php');
const examAppPath = resolve(__dirname, '../../public/assets/exam-app.js');
const bundleExamPath = resolve(__dirname, '../../app/Views/bundle/exam.php');

test('static_exam_template.php embeds empty questionsData/answersData and loads questions from init data', () => {
    const template = readFileSync(staticTemplatePath, 'utf8');

    assert.match(template, /questionsData:\s*\[\],/);
    assert.match(template, /answersData:\s*\{\},/);
    assert.doesNotMatch(template, /json_encode\(\$questionsData/);
    assert.doesNotMatch(template, /json_encode\(\$answersData/);
    assert.match(template, /if\s*\(\s*data\.questions\s*&&\s*data\.questions\.length\s*\)/);
});

test('exam-app.js hydrates static questions and answers dynamically from authenticated /api/exam/init response', () => {
    const js = readFileSync(examAppPath, 'utf8');

    assert.match(js, /if\s*\(\s*Array\.isArray\(res\.questions\)\s*&&\s*res\.questions\.length\s*>\s*0\s*\)/);
    assert.match(js, /num_answers:\s*q\.num_answers/);
    assert.match(js, /is_unsure:\s*q\.is_unsure\s*\|\|\s*0/);
});

test('bundle/exam.php sends kiosk-bundle header and device_id to /api/exam/start', () => {
    const bundleSource = readFileSync(bundleExamPath, 'utf8');

    // Ekstrak helper readKioskDeviceId + startAttempt dari blok script bundle/exam.php dan jalankan di VM
    const startIdx = bundleSource.indexOf('var readKioskDeviceId = function');
    const endIdx = bundleSource.indexOf('var fact = function');
    assert.ok(startIdx !== -1 && endIdx > startIdx, 'Blok startAttempt tidak ditemukan pada bundle/exam.php');

    const snippet = bundleSource.slice(startIdx, endIdx);
    const captured = [];
    const context = {
        base: 'https://exam.example.test',
        testId: '42',
        encodeURIComponent,
        CbtProto,
        window: {
            CbtProto,
            CommsBridge: {
                getDeviceId: () => 'kiosk-dev-xyz-123',
            },
        },
        fetch: async (url, opts) => {
            captured.push({ url, opts });
            return protoResponse('ExamStartResponse', { status: 'success', attempt_id: 101 });
        },
    };

    vm.runInNewContext(snippet + '\nstartAttempt("tok-99");', context);
    assert.equal(captured.length, 1);
    assert.equal(captured[0].url, 'https://exam.example.test/api/exam/start');
    assert.equal(captured[0].opts.method, 'POST');
    assert.equal(captured[0].opts.headers['X-Requested-With'], 'kiosk-bundle');
    assert.equal(captured[0].opts.headers['Content-Type'], CbtProto.CONTENT_TYPE);
    const decoded = decodeReq('ExamStartRequest', captured[0].opts.body);
    assert.equal(Number(decoded.test_id), 42);
    assert.equal(decoded.password, 'tok-99');
    assert.equal(decoded.device_id, 'kiosk-dev-xyz-123');
});
