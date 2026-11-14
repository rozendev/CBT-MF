<?php

namespace Tests\Hardening;

use App\Controllers\Admin\SettingController;
use App\Controllers\Admin\UserController;
use App\Controllers\Api\ExamApiController;
use App\Controllers\Api\SyncController;
use App\Libraries\DeviceBan;
use App\Libraries\ExamService;
use App\Libraries\Import\StudentImporter;
use App\Libraries\KioskEventQueue;
use App\Libraries\RedisClient;
use App\Libraries\RedisConnectionConfig;
use App\Libraries\SessionInvalidation;
use App\Libraries\WebSocketToken;
use App\Models\UserModel;
use Config\Services;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require_once __DIR__ . '/HardeningDbTestCase.php';

final class DatabaseAndRedisHardeningTest extends HardeningDbTestCase
{
    // -------------------------------------------------------------------------
    // D2: Concurrent attempt generation race recovery
    // -------------------------------------------------------------------------

    public function testGenerateAttemptRecoversCleanlyFromConcurrentRace(): void
    {
        if (!function_exists('pcntl_fork')) {
            $this->markTestSkipped('Ekstensi pcntl tidak aktif pada runtime PHP ini.');
        }

        // Rollback transaksi setup agar fixture terlihat nyata across forked processes,
        // lalu bersihkan seluruh baris komitmen secara eksplisit di blok finally.
        while ($this->db->transDepth > 0) {
            $this->db->transRollback();
        }

        $tag  = $this->uniqueTag('d2');
        $now  = date('Y-m-d H:i:s');
        $ext  = \Config\Database::connect('default', false);
        $ids  = [];
        $outs = [];

        try {
            $ext->table('users')->insert([
                'username'     => "guru_{$tag}",
                'email'        => "guru_{$tag}@example.test",
                'password'     => password_hash('SecretPass123!', PASSWORD_BCRYPT, ['cost' => 4]),
                'role'         => 'guru',
                'firstname'    => 'Guru',
                'lastname'     => $tag,
                'is_active'    => 1,
                'auth_version' => 1,
                'cred_version' => 1,
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);
            $ids['guru'] = (int) $ext->insertID();

            $ext->table('users')->insert([
                'username'     => "siswa_{$tag}",
                'email'        => "siswa_{$tag}@example.test",
                'password'     => password_hash('SecretPass123!', PASSWORD_BCRYPT, ['cost' => 4]),
                'role'         => 'siswa',
                'firstname'    => 'Siswa',
                'lastname'     => $tag,
                'is_active'    => 1,
                'auth_version' => 1,
                'cred_version' => 1,
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);
            $ids['siswa'] = (int) $ext->insertID();

            $ext->table('groups')->insert([
                'name'       => "grp_{$tag}",
                'is_active'  => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $ids['group'] = (int) $ext->insertID();
            $ext->table('user_groups')->insert([
                'user_id'    => $ids['siswa'],
                'group_id'   => $ids['group'],
                'created_at' => $now,
            ]);

            $ext->table('modules')->insert([
                'name'       => "mod_{$tag}",
                'is_enabled' => 1,
                'user_id'    => $ids['guru'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $ids['module'] = (int) $ext->insertID();

            $ext->table('subjects')->insert([
                'module_id'  => $ids['module'],
                'name'       => "subj_{$tag}",
                'is_enabled' => 1,
                'user_id'    => $ids['guru'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $ids['subject'] = (int) $ext->insertID();

            $ext->table('questions')->insert([
                'subject_id'  => $ids['subject'],
                'description' => "Soal D2 {$tag}",
                'type'        => 1,
                'answer_mode' => 'single',
                'difficulty'  => 1,
                'is_enabled'  => 1,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
            $ids['question'] = (int) $ext->insertID();

            $ext->table('answers')->insertBatch([
                ['question_id' => $ids['question'], 'description' => 'A', 'is_correct' => 1, 'is_enabled' => 1, 'position' => 1, 'weight' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['question_id' => $ids['question'], 'description' => 'B', 'is_correct' => 0, 'is_enabled' => 1, 'position' => 2, 'weight' => 0, 'created_at' => $now, 'updated_at' => $now],
            ]);

            $ext->table('tests')->insert([
                'name'             => "test_{$tag}",
                'begin_time'       => date('Y-m-d H:i:s', time() - 600),
                'end_time'         => date('Y-m-d H:i:s', time() + 600),
                'duration_minutes' => 30,
                'max_score'        => 100,
                'is_enabled'       => 1,
                'user_id'          => $ids['guru'],
                'exam_mode'        => 'dynamic',
                'created_at'       => $now,
                'updated_at'       => $now,
            ]);
            $ids['test'] = (int) $ext->insertID();

            $ext->table('test_subject_sets')->insert([
                'test_id'       => $ids['test'],
                'question_type' => 1,
                'difficulty'    => 1,
                'quantity'      => 1,
                'num_answers'   => 2,
                'created_at'    => $now,
            ]);
            $ids['set'] = (int) $ext->insertID();
            $ext->table('test_subjects')->insert([
                'test_subject_set_id' => $ids['set'],
                'subject_id'          => $ids['subject'],
            ]);
            $ext->table('test_groups')->insert([
                'test_id'  => $ids['test'],
                'group_id' => $ids['group'],
            ]);

            // Tutup koneksi parent sebelum fork agar child tidak berbagi FD socket.
            $ext->close();
            $this->db->close();
            if ($this->redis !== null) {
                $this->redis->close();
                $this->redis = null;
            }
            RedisClient::reset();

            $pids = [];
            for ($w = 0; $w < 2; $w++) {
                $outFile  = sys_get_temp_dir() . "/d2_race_{$tag}_{$w}.json";
                $outs[]   = $outFile;
                $pid      = pcntl_fork();
                $this->assertNotSame(-1, $pid, 'pcntl_fork gagal');
                if ($pid === 0) {
                    $code = 0;
                    try {
                        RedisClient::reset();
                        Services::resetSingle('cache');
                        $childDb = \Config\Database::connect('default', false);
                        $this->aliasTestsDatabaseConnection($childDb);

                        usleep(30000);
                        $service = new ExamService();
                        $attempt = $service->generateAttempt($ids['test'], $ids['siswa'], '127.0.0.1');
                        file_put_contents($outFile, json_encode([
                            'ok'         => $attempt !== null,
                            'attempt_id' => $attempt ? (int) $attempt->id : 0,
                        ]));
                    } catch (\Throwable $e) {
                        file_put_contents($outFile, json_encode([
                            'ok'    => false,
                            'error' => $e->getMessage(),
                        ]));
                        $code = 1;
                    }
                    exit($code);
                }
                $pids[] = $pid;
            }

            foreach ($pids as $pid) {
                pcntl_waitpid($pid, $status);
                $this->assertSame(0, pcntl_wifexited($status) ? pcntl_wexitstatus($status) : 1);
            }

            $results = array_map(fn ($f) => json_decode((string) file_get_contents($f), true), $outs);
            $this->assertTrue($results[0]['ok'] ?? false, 'Worker 0 gagal: ' . json_encode($results[0]));
            $this->assertTrue($results[1]['ok'] ?? false, 'Worker 1 gagal: ' . json_encode($results[1]));
            $this->assertGreaterThan(0, $results[0]['attempt_id']);
            $this->assertSame($results[0]['attempt_id'], $results[1]['attempt_id']);

            $verifyDb = \Config\Database::connect('default', false);
            $rows     = $verifyDb->table('test_attempts')
                ->where('test_id', $ids['test'])
                ->where('user_id', $ids['siswa'])
                ->get()
                ->getResult();
            $this->assertCount(1, $rows);
            $verifyDb->close();
        } finally {
            foreach ($outs as $f) {
                @unlink($f);
            }
            try {
                $cleanDb = \Config\Database::connect('default', false);
                if (!empty($ids['test'])) {
                    $attIds = array_column(
                        $cleanDb->table('test_attempts')->select('id')->where('test_id', $ids['test'])->get()->getResultArray(),
                        'id'
                    );
                    if ($attIds !== []) {
                        $logIds = array_column(
                            $cleanDb->table('test_logs')->select('id')->whereIn('test_attempt_id', $attIds)->get()->getResultArray(),
                            'id'
                        );
                        if ($logIds !== []) {
                            $cleanDb->table('test_log_answers')->whereIn('test_log_id', $logIds)->delete();
                            $cleanDb->table('test_logs')->whereIn('id', $logIds)->delete();
                        }
                        $cleanDb->table('test_attempts')->whereIn('id', $attIds)->delete();
                    }
                    $cleanDb->table('test_groups')->where('test_id', $ids['test'])->delete();
                    if (!empty($ids['set'])) {
                        $cleanDb->table('test_subjects')->where('test_subject_set_id', $ids['set'])->delete();
                        $cleanDb->table('test_subject_sets')->where('id', $ids['set'])->delete();
                    }
                    $cleanDb->table('tests')->where('id', $ids['test'])->delete();
                }
                if (!empty($ids['question'])) {
                    $cleanDb->table('answers')->where('question_id', $ids['question'])->delete();
                    $cleanDb->table('questions')->where('id', $ids['question'])->delete();
                }
                if (!empty($ids['subject'])) {
                    $cleanDb->table('subjects')->where('id', $ids['subject'])->delete();
                }
                if (!empty($ids['module'])) {
                    $cleanDb->table('modules')->where('id', $ids['module'])->delete();
                }
                if (!empty($ids['siswa'])) {
                    $cleanDb->table('user_groups')->where('user_id', $ids['siswa'])->delete();
                    $cleanDb->table('users')->where('id', $ids['siswa'])->delete();
                }
                if (!empty($ids['guru'])) {
                    $cleanDb->table('users')->where('id', $ids['guru'])->delete();
                }
                if (!empty($ids['group'])) {
                    $cleanDb->table('groups')->where('id', $ids['group'])->delete();
                }
                $cleanDb->close();
            } catch (\Throwable $e) {
                // Best-effort cleanup
            }
            $this->db    = \Config\Database::connect('default');
            $this->aliasTestsDatabaseConnection($this->db);
            $this->redis = $this->connectRawRedis();
        }
    }

    // -------------------------------------------------------------------------
    // D4: Validation rules, TINYINT cap, active email duplicate import check
    // -------------------------------------------------------------------------

    public function testUserModelCap255UserControllerValidation422AndImporterDuplicateEmail(): void
    {
        $userModel = new UserModel();
        $u1        = $this->createUser('siswa', [
            'username'       => 'dup_u1',
            'email'          => 'dup1@example.test',
            'login_attempts' => 255,
        ]);
        $u2 = $this->createUser('siswa', [
            'username' => 'dup_u2',
            'email'    => 'dup2@example.test',
        ]);

        // TINYINT UNSIGNED cap 255 tidak melempar overflow
        $userModel->incrementLoginAttempts($u1);
        $userModel->incrementLoginAttempts($u1);
        $this->assertSame(255, (int) $userModel->find($u1)->login_attempts);

        $admin = $this->createUser('admin');
        $this->actingAs($admin, 'admin');

        // UserController::store() email & username duplikat -> 422 JSON validation errors
        $dupStoreRes = $this->dispatchController(UserController::class, 'store', [], [
            'method'  => 'POST',
            'headers' => ['Accept' => 'application/json'],
            'post'    => [
                'username'  => 'dup_u1',
                'email'     => 'dup1@example.test',
                'password'  => 'ValidPass123!',
                'role'      => 'siswa',
                'firstname' => 'Dup',
                'is_active' => 1,
            ],
        ]);
        $this->assertSame(422, $dupStoreRes->getStatusCode());
        $dupJson = json_decode($dupStoreRes->getBody(), true);
        $this->assertSame('error', $dupJson['status'] ?? null);
        $this->assertArrayHasKey('username', $dupJson['errors'] ?? []);
        $this->assertArrayHasKey('email', $dupJson['errors'] ?? []);

        // UserController::update($u1) bentrok ke email $u2 -> 422 JSON
        $dupUpdateRes = $this->dispatchController(UserController::class, 'update', [$u1], [
            'method'  => 'POST',
            'headers' => ['Accept' => 'application/json'],
            'post'    => [
                'username'  => 'dup_u1',
                'email'     => 'dup2@example.test',
                'role'      => 'siswa',
                'firstname' => 'Updated',
                'is_active' => 1,
            ],
        ]);
        $this->assertSame(422, $dupUpdateRes->getStatusCode());
        $this->assertArrayHasKey('email', json_decode($dupUpdateRes->getBody(), true)['errors'] ?? []);

        // UserController::update($u1) mempertahankan email sendiri -> sukses
        $selfUpdateRes = $this->dispatchController(UserController::class, 'update', [$u1], [
            'method' => 'POST',
            'post'   => [
                'username'  => 'dup_u1',
                'email'     => 'dup1@example.test',
                'role'      => 'siswa',
                'firstname' => 'UpdatedSelf',
                'is_active' => 1,
            ],
        ]);
        $this->assertSame(302, $selfUpdateRes->getStatusCode());
        $this->assertSame('UpdatedSelf', $userModel->find($u1)->firstname);
        $this->assertNotSame(0, $u2);

        // StudentImporter: email sudah dimiliki user aktif -> dihitung duplicate tanpa error DB
        $xlsxPath = sys_get_temp_dir() . '/imp_dup_' . bin2hex(random_bytes(4)) . '.xlsx';
        try {
            $ss = new Spreadsheet();
            $s  = $ss->getActiveSheet();
            $s->fromArray([
                ['Username', 'Password', 'Firstname', 'Lastname', 'Email'],
                ['fresh_user_' . bin2hex(random_bytes(3)), 'Pass123!', 'Baru', 'Satu', 'dup1@example.test'],
            ]);
            (new Xlsx($ss))->save($xlsxPath);

            $importer = new StudentImporter(null, 0);
            $summary  = $importer->process([
                'id'       => 'job-email-dup',
                'source'   => $xlsxPath,
                'progress' => [],
                'options'  => ['group_id' => 0],
            ], static function (): void {});

            $this->assertSame('success', $summary['status']);
            $this->assertSame(1, $summary['duplicates']);
            $this->assertSame(0, $summary['success']);
        } finally {
            @unlink($xlsxPath);
        }
    }

    // -------------------------------------------------------------------------
    // R1 & R2: Redis DB separation, clearCache safety, persist answers, WS auth state
    // -------------------------------------------------------------------------

    public function testRedisDbSeparationClearCachePreservesSessionsAndAnswersAndWsAuthStateFailClosed(): void
    {
        $this->requireRedis();

        // R1: Config\Cache memakai DB 1 & prefix cbt_cache:
        $cacheConfig = new \Config\Cache();
        $this->assertSame(1, (int) ($cacheConfig->redis['database'] ?? -1));
        $this->assertSame('cbt_cache:', $cacheConfig->prefix);

        Services::cache()->save('r1_cache_item', 'hello_db1', 60);
        $this->redis->select(1);
        $this->assertSame(1, $this->redis->exists('cbt_cache:r1_cache_item'));
        $this->redis->select(0);
        $this->assertSame(0, $this->redis->exists('cbt_cache:r1_cache_item'));

        // SettingController::clearCache menghapus DB 1 tanpa mengganggu session & exam_answers di DB 0
        $this->redis->setex('user_login_token:777', 3600, 'tok-keep');
        $this->redis->hSet('exam_answers:888', '1', '{"selected_answers":[2]}');
        $admin = $this->createUser('admin');
        $this->actingAs($admin, 'admin');

        $clearRes = $this->dispatchController(SettingController::class, 'clearCache', [], [
            'method' => 'POST',
            'ajax'   => true,
        ]);
        $this->assertSame(200, $clearRes->getStatusCode());
        $this->assertSame('tok-keep', $this->redis->get('user_login_token:777'));
        $this->assertSame('{"selected_answers":[2]}', $this->redis->hGet('exam_answers:888', '1'));
        $this->redis->select(1);
        $this->assertSame(0, $this->redis->exists('cbt_cache:r1_cache_item'));
        $this->redis->select(0);

        // ExamApiController::autosave menjaga exam_answers tanpa TTL (-1)
        $guru  = $this->createUser('guru');
        $siswa = $this->createUser('siswa');
        $grp   = $this->createGroup();
        $this->addUserToGroup($siswa, $grp);
        $mod   = $this->createModule($guru);
        $subj  = $this->createSubject($guru, $mod);
        $qId   = $this->createQuestion($subj);
        $tId   = $this->createTest($guru, ['require_kiosk' => 0]);
        $this->assignGroupToTest($tId, $grp);
        $this->attachSubjectToTest($tId, $subj);
        $attId = $this->createAttempt($tId, $siswa);
        $logId = $this->createTestLog($attId, $qId);

        $this->actingAs($siswa, 'siswa');
        $saveRes = $this->dispatchController(ExamApiController::class, 'autosave', [], [
            'method' => 'POST',
            'post'   => [
                'log_id'           => $logId,
                'attempt_id'       => $attId,
                'question_id'      => $qId,
                'question_type'    => 1,
                'selected_answers' => [1],
            ],
        ]);
        $this->assertSame('success', json_decode($saveRes->getBody(), true)['status'] ?? null);
        $this->assertSame(-1, $this->redis->ttl("exam_answers:{$attId}"));

        // R2: STATE_TTL_SECONDS=14400, fail-closed isTokenAllowedByAuthState(null), WS revoke on cheat ban
        $this->assertSame(14400, SessionInvalidation::STATE_TTL_SECONDS);
        $this->assertFalse(WebSocketToken::isTokenAllowedByAuthState(['auth_version' => 1], null));

        $wsTok = WebSocketToken::issueStudentToken($siswa, $attId, $tId, 1, $this->redis, false);
        $stateRaw = $this->redis->get(SessionInvalidation::stateKey($siswa));
        $this->assertIsString($stateRaw);
        $stateTtl = $this->redis->ttl(SessionInvalidation::stateKey($siswa));
        $this->assertGreaterThan(14300, $stateTtl);
        $this->assertLessThanOrEqual(14400, $stateTtl);

        // Paksa cheat ban melalui ExamService::handleCheat() -> token WS harus segera dicabut
        $this->setSetting('anti_cheat_enabled', '1', 'boolean', 'security');
        $this->setSetting('max_cheat_strikes', '1', 'integer', 'security');
        $banRes = (new ExamService())->handleCheat($attId, $siswa, 'tab_switch');
        $this->assertSame('lock', $banRes['action'] ?? null);
        $this->assertFalse($this->redis->get(WebSocketToken::studentTokenKey($wsTok)));
    }

    // -------------------------------------------------------------------------
    // R3 & R4: Heartbeat/Maintenance HTTP endpoints, SCAN, DeviceBan, Drain & KeepAlive locks
    // -------------------------------------------------------------------------

    public function testKioskHeartbeatMaintenanceCheckScanDeviceBanDrainAndKeepAlive(): void
    {
        $this->requireRedis();

        // 1. SettingController::getSystemInfo() memakai SCAN tanpa KEYS *
        $admin = $this->createUser('admin');
        $this->redis->setex('ci_session:scan_probe_1', 60, '1');
        $this->actingAs($admin, 'admin');
        $sysRes  = $this->dispatchController(SettingController::class, 'getSystemInfo');
        $sysJson = json_decode($sysRes->getBody(), true);
        $this->assertSame(200, $sysRes->getStatusCode());
        $this->assertGreaterThanOrEqual(1, (int) ($sysJson['active_sessions'] ?? 0));

        // 2. DeviceBan::forget() menghapus cache ban maupun alasan ban
        $devId = 'dev-ban-forget-' . bin2hex(random_bytes(4));
        $banOk = DeviceBan::ban($devId, 'Test alasan', $admin);
        $this->assertTrue($banOk['ok']);
        $this->assertTrue(DeviceBan::isBanned($devId));
        $this->redis->setex('kiosk_device_ban_reason:' . $devId, 30, 'Test alasan');
        DeviceBan::forget($devId);
        $this->assertFalse($this->redis->get(DeviceBan::cacheKey($devId)));
        $this->assertFalse($this->redis->get('kiosk_device_ban_reason:' . $devId));
        $this->db->table('kiosk_banned_devices')->where('device_id', $devId)->delete();

        // 3. R4 KioskEventQueue::drainToDatabase() bertahan saat inserter gagal & atomis saat item baru masuk
        $evt1 = json_encode(['exam_session_id' => 10, 'student_id' => 20, 'event_type' => 'exit_attempt', 'created_at' => date('Y-m-d H:i:s')]);
        $evt2 = json_encode(['exam_session_id' => 11, 'student_id' => 20, 'event_type' => 'resume', 'created_at' => date('Y-m-d H:i:s')]);
        $this->redis->rPush(KioskEventQueue::QUEUE_KEY, $evt1);

        $drainedOnFail = KioskEventQueue::drainToDatabase($this->redis, 10, static function (): void {
            throw new \RuntimeException('Simulasi DB down');
        }, false);
        $this->assertSame(0, $drainedOnFail);
        $this->assertSame(1, $this->redis->lLen(KioskEventQueue::QUEUE_KEY));
        $this->assertFalse($this->redis->get('kiosk_events_drain_lock'));

        $redisRef   = $this->redis;
        $drainedOk  = KioskEventQueue::drainToDatabase($this->redis, 10, static function (array $rows) use ($redisRef, $evt2): void {
            // Item baru datang ke ekor antrean tepat saat insertBatch berjalan -> tidak boleh ikut terpotong lTrim
            $redisRef->rPush(KioskEventQueue::QUEUE_KEY, $evt2);
        }, false);
        $this->assertSame(1, $drainedOk);
        $this->assertSame(1, $this->redis->lLen(KioskEventQueue::QUEUE_KEY));
        $this->assertSame($evt2, $this->redis->lIndex(KioskEventQueue::QUEUE_KEY, 0));

        // 4. R4 SyncController::keepAlive() tidak menghapus sync_lock milik worker lain
        $this->redis->setex('sync_lock', 10, 'foreign_owner_token');
        $this->redis->delete('last_db_sync_time');
        $siswa = $this->createUser('siswa');
        $this->actingAs($siswa, 'siswa');
        $kaRes = $this->dispatchController(SyncController::class, 'keepAlive', [], ['method' => 'POST']);
        $this->assertSame('ok', json_decode($kaRes->getBody(), true)['status'] ?? null);
        $this->assertSame('foreign_owner_token', $this->redis->get('sync_lock'));

        // 5. R3 Real HTTP loopback execution untuk kiosk-heartbeat.php & maintenance-check.php
        while ($this->db->transDepth > 0) {
            $this->db->transRollback();
        }
        $tag  = $this->uniqueTag('hb');
        $now  = date('Y-m-d H:i:s');
        $ext  = \Config\Database::connect('default', false);
        $ids  = [];
        $proc = null;

        try {
            $ext->table('users')->insert([
                'username'     => "hb_{$tag}",
                'email'        => "hb_{$tag}@example.test",
                'password'     => password_hash('SecretPass123!', PASSWORD_BCRYPT, ['cost' => 4]),
                'role'         => 'siswa',
                'firstname'    => 'Hb',
                'lastname'     => $tag,
                'is_active'    => 1,
                'auth_version' => 1,
                'cred_version' => 1,
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);
            $ids['siswa'] = (int) $ext->insertID();
            $ext->table('tests')->insert([
                'name'             => "hb_test_{$tag}",
                'begin_time'       => date('Y-m-d H:i:s', time() - 600),
                'end_time'         => date('Y-m-d H:i:s', time() + 600),
                'duration_minutes' => 30,
                'max_score'        => 100,
                'is_enabled'       => 1,
                'user_id'          => $ids['siswa'],
                'exam_mode'        => 'dynamic',
                'created_at'       => $now,
                'updated_at'       => $now,
            ]);
            $ids['test'] = (int) $ext->insertID();
            $ext->table('test_attempts')->insert([
                'test_id'        => $ids['test'],
                'user_id'        => $ids['siswa'],
                'attempt_number' => 1,
                'status'         => 1,
                'started_at'     => $now,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
            $ids['attempt'] = (int) $ext->insertID();
            $ext->close();

            $wsTok = WebSocketToken::issueStudentToken($ids['siswa'], $ids['attempt'], $ids['test'], 1, $this->redis, false);

            // Cari port bebas untuk php -S
            $sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
            $this->assertNotFalse($sock);
            $addr = stream_socket_get_name($sock, false);
            fclose($sock);
            [, $port] = explode(':', $addr);

            $cfg    = RedisConnectionConfig::fromEnvironment();
            $dbCfg  = config('Database')->default;
            $docRoot = rtrim(FCPATH, '/\\');
            $cmd    = [
                PHP_BINARY,
                '-S',
                "127.0.0.1:{$port}",
                '-t',
                $docRoot,
            ];
            $env = array_merge($_ENV, [
                'REDIS_HOST'                 => $cfg->host,
                'REDIS_PORT'                 => (string) $cfg->port,
                'REDIS_PASSWORD'             => $cfg->password,
                'DB_HOST'                    => (string) ($dbCfg['hostname'] ?? '127.0.0.1'),
                'DB_PORT'                    => (string) ($dbCfg['port'] ?? '3306'),
                'DB_DATABASE'                => (string) ($dbCfg['database'] ?? 'cbt_mf'),
                'DB_USERNAME'                => (string) ($dbCfg['username'] ?? 'root'),
                'DB_PASSWORD'                => (string) ($dbCfg['password'] ?? ''),
                'RATE_LIMIT_TRUSTED_PROXIES' => '',
            ]);

            $proc = proc_open($cmd, [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ], $pipes, dirname($docRoot), $env);
            $this->assertIsResource($proc);
            foreach ($pipes as $p) {
                stream_set_blocking($p, false);
            }

            // Tunggu server siap menerima koneksi (maks ~2 detik)
            $ready = false;
            for ($i = 0; $i < 40; $i++) {
                $conn = @fsockopen('127.0.0.1', (int) $port, $e1, $e2, 0.2);
                if ($conn !== false) {
                    fclose($conn);
                    $ready = true;
                    break;
                }
                usleep(50000);
            }
            $this->assertTrue($ready, 'Loopback php -S tidak kunjung siap.');

            $baseUrl = "http://127.0.0.1:{$port}";

            // 5a. Token tidak valid -> 401
            [$badCode] = $this->httpPostJson("{$baseUrl}/kiosk-heartbeat.php", [
                'token'     => str_repeat('a', 32),
                'device_id' => 'dev-hb-test-001',
            ]);
            $this->assertSame(401, $badCode);

            // 5b. Token valid + spoofed X-Forwarded-For -> 200, kiosk_live TTL <= 180, context & ban cache tertulis
            [$hbCode, $hbBody] = $this->httpPostJson("{$baseUrl}/kiosk-heartbeat.php", [
                'token'       => $wsTok,
                'device_id'   => 'dev-hb-test-001',
                'battery'     => 85,
                'charging'    => true,
                'network'     => 'wifi',
                'app_version' => '1.0.0',
            ], ['X-Forwarded-For: 9.9.9.9']);
            $this->assertSame(200, $hbCode, "Heartbeat response: {$hbBody}");

            $liveKey = "kiosk_live:{$ids['test']}:{$ids['siswa']}";
            $liveTtl = $this->redis->ttl($liveKey);
            $this->assertGreaterThan(100, $liveTtl);
            $this->assertLessThanOrEqual(180, $liveTtl);
            $this->assertSame('dev-hb-test-001', $this->redis->hGet($liveKey, 'device_id'));

            // Header X-Forwarded-For spoofed tidak dipercaya: bucket rate limit memakai REMOTE_ADDR (127.0.0.1)
            $this->assertSame(1, (int) $this->redis->exists('kiosk_hb_rl:' . hash('sha256', '127.0.0.1|dev-hb-test-001')));
            $this->assertSame(0, (int) $this->redis->exists('kiosk_hb_rl:' . hash('sha256', '9.9.9.9|dev-hb-test-001')));

            // 5c. Rate limit 20/min per (IP, device_id) tetap memicu 429 meski X-Forwarded-For diganti-ganti
            $got429 = false;
            for ($i = 0; $i < 22; $i++) {
                [$c] = $this->httpPostJson("{$baseUrl}/kiosk-heartbeat.php", [
                    'token'     => $wsTok,
                    'device_id' => 'dev-hb-test-001',
                ], ['X-Forwarded-For: 8.8.8.' . ($i + 1)]);
                if ($c === 429) {
                    $got429 = true;
                    break;
                }
            }
            $this->assertTrue($got429, 'Heartbeat melebihi 20/menit harus memicu 429.');

            // 5d. maintenance-check.php mengembalikan 200 JSON & rate-limit 30/10s -> 429
            [$mCode, $mBody] = $this->httpGet("{$baseUrl}/maintenance-check.php");
            $this->assertSame(200, $mCode);
            $mJson = json_decode($mBody, true) ?? [];
            $this->assertArrayHasKey('down', $mJson);
            $this->assertArrayHasKey('mode', $mJson);
            $this->assertArrayHasKey('redis_ok', $mJson);
            $this->assertArrayHasKey('db_ok', $mJson);

            $m429 = false;
            for ($i = 0; $i < 35; $i++) {
                [$mc] = $this->httpGet("{$baseUrl}/maintenance-check.php");
                if ($mc === 429) {
                    $m429 = true;
                    break;
                }
            }
            $this->assertTrue($m429, 'maintenance-check.php melebihi 30/10s harus memicu 429.');
        } finally {
            if (is_resource($proc)) {
                proc_terminate($proc);
                proc_close($proc);
            }
            try {
                $cleanDb = \Config\Database::connect('default', false);
                if (!empty($ids['attempt'])) {
                    $cleanDb->table('test_attempts')->where('id', $ids['attempt'])->delete();
                }
                if (!empty($ids['test'])) {
                    $cleanDb->table('tests')->where('id', $ids['test'])->delete();
                }
                if (!empty($ids['siswa'])) {
                    $cleanDb->table('users')->where('id', $ids['siswa'])->delete();
                }
                $cleanDb->close();
            } catch (\Throwable $e) {
                // Best-effort cleanup
            }
        }
    }

    /**
     * @return array{int, string}
     */
    private function httpPostJson(string $url, array $payload, array $extraHeaders = []): array
    {
        $headers = array_merge(['Content-Type: application/json'], $extraHeaders);
        $ctx     = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => implode("\r\n", $headers) . "\r\n",
                'content'       => (string) json_encode($payload),
                'ignore_errors' => true,
                'timeout'       => 5,
            ],
        ]);
        $body = (string) @file_get_contents($url, false, $ctx);
        $code = $this->extractStatusCode($http_response_header ?? []);
        return [$code, $body];
    }

    /**
     * @return array{int, string}
     */
    private function httpGet(string $url): array
    {
        $ctx  = stream_context_create([
            'http' => [
                'method'        => 'GET',
                'ignore_errors' => true,
                'timeout'       => 5,
            ],
        ]);
        $body = (string) @file_get_contents($url, false, $ctx);
        $code = $this->extractStatusCode($http_response_header ?? []);
        return [$code, $body];
    }

    private function extractStatusCode(array $responseHeaders): int
    {
        if (isset($responseHeaders[0]) && preg_match('/\s(\d{3})\s/', $responseHeaders[0], $m)) {
            return (int) $m[1];
        }
        return 0;
    }

    private function requireRedis(): void
    {
        if ($this->redis === null) {
            $this->markTestSkipped('Redis tidak tersedia pada lingkungan pengujian ini.');
        }
    }
}
