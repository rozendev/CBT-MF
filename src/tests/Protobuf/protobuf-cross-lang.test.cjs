'use strict';

/**
 * Bidirectional PHP 8.3 <-> Node.js Protobuf v3 wire-format compatibility test.
 * Verifies that `ProtoSchema.php` and `src/public/assets/cbt-proto.js` produce
 * 100% mutually decodable Protobuf v3 binary payloads across hot-path schemas.
 */

const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const path = require('node:path');

const CbtProto = require(path.resolve(__dirname, '../../public/assets/cbt-proto.js'));
const PHP_BIN = process.env.PHP_BIN || '/usr/bin/php83';
const PROTO_DIR = path.resolve(__dirname, '../../app/Libraries/Protobuf');

function phpEncode(schema, obj) {
    const script = `
        require_once ${JSON.stringify(PROTO_DIR + '/ProtoWire.php')};
        require_once ${JSON.stringify(PROTO_DIR + '/ProtoSchema.php')};
        $data = json_decode(stream_get_contents(STDIN), true);
        echo base64_encode(\\App\\Libraries\\Protobuf\\ProtoSchema::encode($argv[1], $data));
    `;
    const out = execFileSync(PHP_BIN, ['-r', script, schema], {
        input: JSON.stringify(obj),
        encoding: 'utf8',
    });
    return Uint8Array.from(Buffer.from(out.trim(), 'base64'));
}

function phpDecode(schema, uint8) {
    const script = `
        require_once ${JSON.stringify(PROTO_DIR + '/ProtoWire.php')};
        require_once ${JSON.stringify(PROTO_DIR + '/ProtoSchema.php')};
        $bin = base64_decode(trim(stream_get_contents(STDIN)), true);
        echo json_encode(\\App\\Libraries\\Protobuf\\ProtoSchema::decode($argv[1], $bin));
    `;
    const out = execFileSync(PHP_BIN, ['-r', script, schema], {
        input: Buffer.from(uint8).toString('base64'),
        encoding: 'utf8',
    });
    return JSON.parse(out);
}

const cases = [
    {
        schema: 'ExamAutosaveRequest',
        payload: {
            attempt_id: 4201,
            question_id: 18,
            answer_id: 3,
            answer_text: 'Nilai x = 12,5 (✓)',
            is_flagged: true,
            client_seq: 11,
            client_ts: 1796515200456,
            device_id: 'dev-alpha_01',
        },
    },
    {
        schema: 'ExamStatusResponse',
        payload: {
            status: 'active',
            attempt_id: 4201,
            test_id: 7,
            duration_minutes: 90,
            end_time_ms: 1796520600000,
            server_time_ms: 1796515200123,
            exam_mode: 'static',
            cred_grace_until_ms: 1796515260123,
            extra_flag: true,
            strikes: { count: 1, max: 3, reasons: ['blur'] },
        },
    },
    {
        schema: 'KioskHeartbeatRequest',
        payload: {
            device_id: 'kiosk-dev-88',
            battery_level: 72,
            is_charging: false,
            network_type: 'wifi',
            app_version: '2.1.0',
            dnd_status: 'on',
            screen_pinned: true,
            token: '0123456789abcdef0123456789abcdef',
            overlay_guard: true,
        },
    },
    {
        schema: 'KioskHeartbeatResponse',
        payload: {
            ok: true,
            status: 'ok',
            server_time: 1796515200,
            next_interval_ms: 5000,
            phase: 'in_exam',
        },
    },
    {
        schema: 'WsFrame',
        payload: {
            type: 'cheat_alert',
            attempt_id: 4201,
            test_id: 7,
            user_id: 301,
            timestamp: 1796515200,
            strike_count: 2,
            max_strikes: 3,
            username: 'siswa01',
            full_name: 'Siti Aminah',
            server_time_ms: 1796515200999,
            pubsub_healthy: true,
            detail: { kind: 'split_screen', delta: -5, ratio: 0.45, empty: null },
        },
    },
    {
        schema: 'ProctorSnapshotResponse',
        payload: {
            status: 'ok',
            test_id: 7,
            server_time_ms: 1796515200123,
            ws_token: 'ff00aa11bb22cc33dd44ee5566778899',
            pubsub_healthy: true,
            students: [
                { user_id: 301, answered: 25, total: 40, online: true },
                { user_id: 302, answered: 0, total: 40, online: false },
            ],
        },
    },
];

let totalJsonBytes = 0;
let totalProtoBytes = 0;

for (const tc of cases) {
    // 1. PHP encode -> JS decode
    const fromPhp = phpEncode(tc.schema, tc.payload);
    const jsDecoded = CbtProto.decode(tc.schema, fromPhp);
    assert.deepEqual(jsDecoded, tc.payload, `PHP->JS mismatch for ${tc.schema}`);

    // 2. JS encode -> PHP decode
    const fromJs = CbtProto.encode(tc.schema, tc.payload);
    const phpDecoded = phpDecode(tc.schema, fromJs);
    assert.deepEqual(phpDecoded, tc.payload, `JS->PHP mismatch for ${tc.schema}`);

    // 3. JS encode -> JS decode
    const jsSelf = CbtProto.decode(tc.schema, fromJs);
    assert.deepEqual(jsSelf, tc.payload, `JS->JS mismatch for ${tc.schema}`);

    const jsonLen = Buffer.byteLength(JSON.stringify(tc.payload), 'utf8');
    totalJsonBytes += jsonLen;
    totalProtoBytes += fromPhp.byteLength;
}

assert.ok(totalProtoBytes < totalJsonBytes, `Expected Protobuf (${totalProtoBytes}B) < JSON (${totalJsonBytes}B)`);

const savedPct = (((totalJsonBytes - totalProtoBytes) / totalJsonBytes) * 100).toFixed(1);
console.log(
    `PASS: ${cases.length} bidirectional PHP<->JS Protobuf schemas verified ` +
    `(JSON=${totalJsonBytes}B vs Protobuf=${totalProtoBytes}B, -${savedPct}% raw wire size)`
);
