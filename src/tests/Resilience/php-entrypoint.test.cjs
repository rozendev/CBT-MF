const { test } = require('node:test');
const assert = require('node:assert/strict');
const { mkdtempSync, readFileSync, writeFileSync, chmodSync, existsSync, rmSync } = require('node:fs');
const { tmpdir } = require('node:os');
const { join, resolve } = require('node:path');
const { spawnSync } = require('node:child_process');

function fixture(command, { readOnly = false, extraEnv = {}, cores = 2 } = {}) {
    const dir = mkdtempSync(join(tmpdir(), 'cbt-entrypoint-'));
    const config = join(dir, 'tuning.conf');
    const script = readFileSync(resolve(__dirname, '../../../docker/php-fpm/entrypoint.sh'), 'utf8')
        .replaceAll('/usr/local/etc/php-fpm.d/zzz-tuning.conf', config);
    writeFileSync(join(dir, 'entrypoint.sh'), script);
    writeFileSync(join(dir, 'docker-php-entrypoint'), '#!/bin/sh\nprintf "dispatch:%s\\n" "$*"\n', { mode: 0o755 });
    writeFileSync(join(dir, 'nproc'), `#!/bin/sh\necho ${cores}\n`, { mode: 0o755 });
    if (readOnly) { writeFileSync(config, 'original'); chmodSync(config, 0o444); }
    const result = spawnSync('sh', [join(dir, 'entrypoint.sh'), ...command], {
        encoding: 'utf8',
        env: {
            ...process.env,
            PATH: dir + ':' + process.env.PATH,
            PHP_FPM_MAX_CHILDREN: '',
            PHP_FPM_START_SERVERS: '',
            PHP_FPM_MIN_SPARE_SERVERS: '',
            PHP_FPM_MAX_SPARE_SERVERS: '',
            PHP_FPM_MAX_REQUESTS: '',
            PHP_FPM_REQUEST_TERMINATE_TIMEOUT: '',
            ...extraEnv,
        },
    });
    const content = existsSync(config) ? readFileSync(config, 'utf8') : null;
    rmSync(dir, { recursive: true, force: true });
    return { ...result, content };
}

test('CLI dispatch does not write FPM configuration', () => {
    const result = fixture(['php', 'spark', 'websocket:serve']);
    assert.equal(result.status, 0, result.stderr);
    assert.equal(result.content, null);
    assert.match(result.stdout, /dispatch:php spark websocket:serve/);
});

test('FPM dispatch applies automatic tuning with decoupled max_spare_servers', () => {
    const result = fixture(['php-fpm']);
    assert.equal(result.status, 0, result.stderr);
    assert.match(result.content, /pm\.max_children = 8/);
    assert.match(result.content, /pm\.start_servers = 2/);
    assert.match(result.content, /pm\.min_spare_servers = 2/);
    assert.match(result.content, /pm\.max_spare_servers = 4/);
    assert.match(result.content, /pm\.max_requests = 500/);
    assert.doesNotMatch(result.content, /request_terminate_timeout/);
    assert.match(result.stdout, /dispatch:php-fpm/);
});

test('FPM refuses an unwritable tuning target clearly', () => {
    const result = fixture(['php-fpm'], { readOnly: true });
    assert.notEqual(result.status, 0);
    assert.equal(result.content, 'original');
    assert.match(result.stderr, /not writable/i);
});

test('FPM derives balanced spare limits when MAX_CHILDREN is raised to 24', () => {
    const result = fixture(['php-fpm'], { cores: 4, extraEnv: { PHP_FPM_MAX_CHILDREN: '24' } });
    assert.equal(result.status, 0, result.stderr);
    assert.match(result.content, /pm\.max_children = 24/);
    assert.match(result.content, /pm\.start_servers = 6/);
    assert.match(result.content, /pm\.min_spare_servers = 4/);
    assert.match(result.content, /pm\.max_spare_servers = 12/);
    assert.match(result.content, /pm\.max_requests = 500/);
});

test('FPM honors explicit pool overrides and request_terminate_timeout', () => {
    const result = fixture(['php-fpm'], {
        cores: 4,
        extraEnv: {
            PHP_FPM_MAX_CHILDREN: '20',
            PHP_FPM_START_SERVERS: '5',
            PHP_FPM_MIN_SPARE_SERVERS: '4',
            PHP_FPM_MAX_SPARE_SERVERS: '10',
            PHP_FPM_MAX_REQUESTS: '750',
            PHP_FPM_REQUEST_TERMINATE_TIMEOUT: '60s',
        },
    });
    assert.equal(result.status, 0, result.stderr);
    assert.match(result.content, /pm\.max_children = 20/);
    assert.match(result.content, /pm\.start_servers = 5/);
    assert.match(result.content, /pm\.min_spare_servers = 4/);
    assert.match(result.content, /pm\.max_spare_servers = 10/);
    assert.match(result.content, /pm\.max_requests = 750/);
    assert.match(result.content, /request_terminate_timeout = 60s/);
});

test('FPM clamps start and spare settings within dynamic pool invariants', () => {
    const result = fixture(['php-fpm'], {
        extraEnv: {
            PHP_FPM_MAX_CHILDREN: '10',
            PHP_FPM_START_SERVERS: '12',
            PHP_FPM_MAX_SPARE_SERVERS: '8',
        },
    });
    assert.equal(result.status, 0, result.stderr);
    assert.match(result.content, /pm\.max_children = 10/);
    assert.match(result.content, /pm\.min_spare_servers = 2/);
    assert.match(result.content, /pm\.max_spare_servers = 8/);
    assert.match(result.content, /pm\.start_servers = 8/);
});

test('FPM rejects invalid numeric or duration tuning values', () => {
    const badChildren = fixture(['php-fpm'], { extraEnv: { PHP_FPM_MAX_CHILDREN: '24m' } });
    assert.notEqual(badChildren.status, 0);
    assert.match(badChildren.stderr, /PHP_FPM_MAX_CHILDREN/);

    const badTimeout = fixture(['php-fpm'], { extraEnv: { PHP_FPM_REQUEST_TERMINATE_TIMEOUT: '60ms' } });
    assert.notEqual(badTimeout.status, 0);
    assert.match(badTimeout.stderr, /PHP_FPM_REQUEST_TERMINATE_TIMEOUT/);
});
