<?php

namespace Tests\Hardening;

use App\Controllers\Admin\KioskSettingsController;
use App\Controllers\Admin\SettingController;
use App\Controllers\Admin\StaticExamController;
use App\Controllers\Api\ExamApiController;
use App\Controllers\Api\IntruderReportController;
use App\Controllers\Api\KioskController;
use App\Controllers\Auth\AuthController;
use App\Controllers\Student\ExamController;
use App\Controllers\Student\StaticAssetController;
use App\Libraries\DeviceBan;
use App\Libraries\ExamService;
use App\Libraries\KioskOfflineCode;
use App\Libraries\LoginThrottle;
use App\Models\UserModel;

require_once __DIR__ . '/HardeningDbTestCase.php';

final class AuthHardeningTest extends HardeningDbTestCase
{
    // -------------------------------------------------------------------------
    // A1: Exam authorization (group, ip_range, schedule, active grace, preview)
    // -------------------------------------------------------------------------

    public function testMatchesIpRangeSupportsExactCidrWildcardRangeAndRejectsInvalid(): void
    {
        $this->assertTrue(ExamService::matchesIpRange('10.20.30.40', '*'));
        $this->assertTrue(ExamService::matchesIpRange('10.20.30.40', ''));
        $this->assertTrue(ExamService::matchesIpRange('192.168.1.50', '192.168.1.0/24'));
        $this->assertTrue(ExamService::matchesIpRange('10.0.5.12', '10.0.5.1-10.0.5.20'));
        $this->assertTrue(ExamService::matchesIpRange('172.16.9.8', '172.16.*.*'));
        $this->assertTrue(ExamService::matchesIpRange('10.1.1.2', '192.168.0.1, 10.1.1.2'));

        $this->assertFalse(ExamService::matchesIpRange('192.168.2.50', '192.168.1.0/24'));
        $this->assertFalse(ExamService::matchesIpRange('not-an-ip', '10.0.0.0/8'));
        $this->assertFalse(ExamService::matchesIpRange('', '10.0.0.1'));
    }

    public function testAuthorizeTestAccessEnforcesGroupIpWindowGraceAndAdminGuruPreview(): void
    {
        $guru   = $this->createUser('guru');
        $admin  = $this->createUser('admin');
        $siswa  = $this->createUser('siswa');
        $grpIn  = $this->createGroup('Kelas-A');
        $grpOut = $this->createGroup('Kelas-B');
        $this->addUserToGroup($siswa, $grpIn);

        $testId = $this->createTest($guru, [
            'ip_range'         => '10.10.1.0/24',
            'begin_time'       => date('Y-m-d H:i:s', time() - 600),
            'end_time'         => date('Y-m-d H:i:s', time() + 600),
            'duration_minutes' => 30,
        ]);
        $this->assignGroupToTest($testId, $grpOut);

        $test    = $this->db->table('tests')->where('id', $testId)->get()->getRow();
        $service = new ExamService();

        // Siswa tidak masuk group test -> ditolak
        $deniedGroup = $service->authorizeTestAccess($test, $siswa, '10.10.1.15');
        $this->assertFalse($deniedGroup['ok']);
        $this->assertSame('group_denied', $deniedGroup['reason']);

        // Admin & guru pemilik bypass cek test_groups (namun tetap tunduk ip_range/jadwal)
        $this->assertTrue($service->authorizeTestAccess($test, $admin, '10.10.1.15')['ok']);
        $this->assertTrue($service->authorizeTestAccess($test, $guru, '10.10.1.15')['ok']);

        // Masukkan siswa ke grup -> IP salah tetap ditolak
        $this->assignGroupToTest($testId, $grpIn);
        $deniedIp = $service->authorizeTestAccess($test, $siswa, '192.168.1.15');
        $this->assertFalse($deniedIp['ok']);
        $this->assertSame('ip_denied', $deniedIp['reason']);

        // Jadwal belum dimulai
        $futureTest             = clone $test;
        $futureTest->begin_time = date('Y-m-d H:i:s', time() + 600);
        $deniedEarly            = $service->authorizeTestAccess($futureTest, $siswa, '10.10.1.15');
        $this->assertFalse($deniedEarly['ok']);
        $this->assertSame('not_yet', $deniedEarly['reason']);

        // Ujian lewat end_time: attempt baru ditolak, active interaction dalam grace (+60s/+300s finish) diizinkan
        $endedTest           = clone $test;
        $endedTest->end_time = date('Y-m-d H:i:s', time() - 120);
        $this->assertSame('closed', $service->authorizeTestAccess($endedTest, $siswa, '10.10.1.15')['reason']);

        $attempt = (object) ['started_at' => date('Y-m-d H:i:s', time() - (30 * 60 + 20))];
        // +20 detik setelah habis durasi 30 menit -> masih dalam grace 60 detik save
        $this->assertTrue($service->authorizeTestAccess($endedTest, $siswa, '10.10.1.15', $attempt, true, false)['ok']);

        $expiredSaveAttempt = (object) ['started_at' => date('Y-m-d H:i:s', time() - (30 * 60 + 90))];
        $this->assertSame('closed', $service->authorizeTestAccess($endedTest, $siswa, '10.10.1.15', $expiredSaveAttempt, true, false)['reason']);
        // Namun finish mendapat grace 300 detik -> masih lolos
        $this->assertTrue($service->authorizeTestAccess($endedTest, $siswa, '10.10.1.15', $expiredSaveAttempt, true, true)['ok']);
    }

    public function testStudentPrepareStartAndApiEndpointsRejectNonGroupAndBadIp(): void
    {
        $guru  = $this->createUser('guru');
        $siswa = $this->createUser('siswa');
        $grp   = $this->createGroup('Grup-Lain');

        $testId = $this->createTest($guru, ['ip_range' => '10.99.0.0/24']);
        $this->assignGroupToTest($testId, $grp);

        $this->actingAs($siswa, 'siswa');

        $prepRes = $this->dispatchController(ExamController::class, 'prepare', [$testId], ['ip' => '10.99.0.5']);
        $this->assertSame(302, $prepRes->getStatusCode());
        $this->assertStringContainsString('kelompok peserta', (string) $this->testSession->getFlashdata('error'));

        $startRes = $this->dispatchController(ExamController::class, 'start', [$testId], ['method' => 'POST', 'ip' => '10.99.0.5']);
        $this->assertSame(302, $startRes->getStatusCode());

        $initRes = $this->dispatchController(ExamApiController::class, 'init', [], [
            'method' => 'POST',
            'post'   => ['test_id' => $testId],
            'ip'     => '10.99.0.5',
        ]);
        $this->assertSame(403, $initRes->getStatusCode());
        $initJson = json_decode($initRes->getBody(), true);
        $this->assertSame('group_denied', $initJson['reason']);

        // Beri akses grup, tetapi IP tidak cocok -> finish & start API menolak 403 ip_denied
        $siswaGrp = $this->createGroup('Grup-Siswa');
        $this->addUserToGroup($siswa, $siswaGrp);
        $this->assignGroupToTest($testId, $siswaGrp);
        $attemptId = $this->createAttempt($testId, $siswa);

        $finishRes = $this->dispatchController(ExamApiController::class, 'finish', [], [
            'method' => 'POST',
            'post'   => ['test_id' => $testId],
            'ip'     => '192.168.100.1',
        ]);
        $this->assertSame(403, $finishRes->getStatusCode());
        $this->assertSame('ip_denied', json_decode($finishRes->getBody(), true)['reason']);
        $this->assertNotSame(0, $attemptId);
    }

    // -------------------------------------------------------------------------
    // A2: Static exam zero question leak + StaticAssetController protection
    // -------------------------------------------------------------------------

    public function testStaticExamGenerateStripsQuestionsAndStaticAssetControllerEnforcesAuthAndNginxAccel(): void
    {
        $guru   = $this->createUser('guru');
        $otherG = $this->createUser('guru');
        $siswa  = $this->createUser('siswa');
        $grp    = $this->createGroup();
        $this->addUserToGroup($siswa, $grp);

        $mod  = $this->createModule($guru);
        $subj = $this->createSubject($guru, $mod);
        $qId  = $this->createQuestion($subj, null, ['description' => 'RAHASIA_SOAL_STATIS_XYZ']);
        $tId  = $this->createTest($guru, ['ip_range' => '10.50.0.0/24']);
        $this->attachSubjectToTest($tId, $subj, 1, 1, 1);
        $this->assignGroupToTest($tId, $grp);

        $createdFile = null;
        try {
            $this->actingAs($guru, 'guru');
            $genRes = $this->dispatchController(StaticExamController::class, 'generate', [$tId], [
                'method' => 'POST',
                'ajax'   => true,
            ]);
            $genJson = json_decode($genRes->getBody(), true);
            $this->assertSame('success', $genJson['status'] ?? null);

            $testRow = $this->db->table('tests')->where('id', $tId)->get()->getRow();
            $this->assertSame('static', $testRow->exam_mode);
            $this->assertNotEmpty($testRow->static_page_path);

            $createdFile = rtrim(FCPATH, '/\\') . '/' . ltrim($testRow->static_page_path, '/');
            $this->assertFileExists($createdFile);
            $html = (string) file_get_contents($createdFile);
            $this->assertStringNotContainsString('RAHASIA_SOAL_STATIS_XYZ', $html);
            $this->assertStringNotContainsString('Opsi Benar', $html);
            $this->assertStringContainsString('questionsData: [],', $html);
            $this->assertStringContainsString('answersData: {},', $html);

            $segments = explode('/', substr($testRow->static_page_path, strlen('static/')));

            // 1. Unauthenticated AJAX -> 401
            $this->testSession->destroy();
            $unauthRes = $this->dispatchController(StaticAssetController::class, 'serve', $segments, ['ajax' => true]);
            $this->assertSame(401, $unauthRes->getStatusCode());

            // 2. Guru lain -> 403
            $this->actingAs($otherG, 'guru');
            $otherRes = $this->dispatchController(StaticAssetController::class, 'serve', $segments);
            $this->assertSame(403, $otherRes->getStatusCode());

            // 3. Siswa IP tidak sesuai -> redirect /student/dashboard
            $this->actingAs($siswa, 'siswa');
            $ipRes = $this->dispatchController(StaticAssetController::class, 'serve', $segments, ['ip' => '192.168.1.99']);
            $this->assertSame(302, $ipRes->getStatusCode());

            // 4. Path traversal '..' -> 404
            $travRes = $this->dispatchController(StaticAssetController::class, 'serve', ['..', 'app', 'Config', 'App.php'], ['ip' => '10.50.0.9']);
            $this->assertSame(404, $travRes->getStatusCode());

            // 5. Siswa valid dengan SERVER_SOFTWARE nginx -> X-Accel-Redirect
            $okRes = $this->dispatchController(StaticAssetController::class, 'serve', $segments, [
                'ip'     => '10.50.0.9',
                'server' => ['SERVER_SOFTWARE' => 'nginx/1.26.0'],
            ]);
            $this->assertSame(200, $okRes->getStatusCode());
            $this->assertStringStartsWith('/_internal_static/', $okRes->getHeaderLine('X-Accel-Redirect'));

            // 6. Static ExamApiController::init menyertakan num_answers & is_unsure + text soal saat terautentikasi
            // Buat attempt melampaui grace startup 120 detik agar KioskPresence mengecek heartbeat secara penuh
        $attemptId = $this->createAttempt($tId, $siswa, [
            'started_at' => date('Y-m-d H:i:s', time() - 300),
            'created_at' => date('Y-m-d H:i:s', time() - 300),
        ]);
            $this->createTestLog($attemptId, $qId, [
                'question_text' => 'RAHASIA_SOAL_STATIS_XYZ',
                'num_answers'   => 2,
            ]);
            $initRes  = $this->dispatchController(ExamApiController::class, 'init', [], [
                'method' => 'POST',
                'post'   => ['test_id' => $tId],
                'ip'     => '10.50.0.9',
            ]);
            $initData = json_decode($initRes->getBody(), true);
            $this->assertSame('success', $initData['status'] ?? null);
            $this->assertSame(2, $initData['questions'][0]['num_answers'] ?? null);
            $this->assertArrayHasKey('is_unsure', $initData['questions'][0]);
            $this->assertSame('RAHASIA_SOAL_STATIS_XYZ', $initData['questions'][0]['question_text'] ?? null);
        } finally {
            if ($createdFile !== null && is_file($createdFile)) {
                @unlink($createdFile);
                $parentDir = dirname($createdFile);
                if (is_dir($parentDir)) {
                    @rmdir($parentDir);
                }
            }
        }
    }

    // -------------------------------------------------------------------------
    // A3: Kiosk gate fail-closed on autosave attempt_id=0 and start context
    // -------------------------------------------------------------------------

    public function testKioskAutosaveAttemptZeroBypassClosedAndStartContextEnforced(): void
    {
        $guru  = $this->createUser('guru');
        $siswa = $this->createUser('siswa');
        $grp   = $this->createGroup();
        $this->addUserToGroup($siswa, $grp);

        $mod  = $this->createModule($guru);
        $subj = $this->createSubject($guru, $mod);
        $qId  = $this->createQuestion($subj);
        $tId  = $this->createTest($guru, ['require_kiosk' => 1]);
        $this->attachSubjectToTest($tId, $subj);
        $this->assignGroupToTest($tId, $grp);

        // Buat attempt melampaui grace startup 120 detik agar KioskPresence mengecek heartbeat secara penuh
        $attemptId = $this->createAttempt($tId, $siswa, [
            'started_at' => date('Y-m-d H:i:s', time() - 300),
            'created_at' => date('Y-m-d H:i:s', time() - 300),
        ]);
        $logId     = $this->createTestLog($attemptId, $qId);

        $this->actingAs($siswa, 'siswa');

        // Bypass attempt_id=0 + log_id tanpa heartbeat kiosk harus tetap ditolak 403
        $autosaveRes = $this->dispatchController(ExamApiController::class, 'autosave', [], [
            'method' => 'POST',
            'post'   => [
                'log_id'     => $logId,
                'attempt_id' => 0,
                'question_id'=> $qId,
                'question_type' => 1,
            ],
        ]);
        $this->assertSame(403, $autosaveRes->getStatusCode());
        $this->assertSame('kiosk_required', json_decode($autosaveRes->getBody(), true)['reason'] ?? null);

        // Start dari browser non-kiosk pada test tanpa active attempt juga ditolak 403
        $tIdStart = $this->createTest($guru, ['require_kiosk' => 1]);
        $this->assignGroupToTest($tIdStart, $grp);
        $this->attachSubjectToTest($tIdStart, $subj);

        $browserStart = $this->dispatchController(ExamApiController::class, 'start', [], [
            'method'  => 'POST',
            'post'    => ['test_id' => $tIdStart],
            'headers' => ['Origin' => 'https://evil-browser.test'],
        ]);
        $this->assertSame(403, $browserStart->getStatusCode());
        $this->assertSame('kiosk_required', json_decode($browserStart->getBody(), true)['reason'] ?? null);

        // Dengan header kiosk-bundle + heartbeat kiosk_live segar -> berhasil membuat attempt
        if ($this->redis !== null) {
            $deviceId = 'dev-hardening-0001';
            $this->redis->hMSet("kiosk_live:{$tIdStart}:{$siswa}", ['ts' => (string) time(), 'device_id' => $deviceId]);
            $this->redis->expire("kiosk_live:{$tIdStart}:{$siswa}", 180);

            $kioskStart = $this->dispatchController(ExamApiController::class, 'start', [], [
                'method'  => 'POST',
                'post'    => ['test_id' => $tIdStart, 'device_id' => $deviceId],
                'headers' => ['X-Requested-With' => 'kiosk-bundle'],
            ]);
            $startJson = json_decode($kioskStart->getBody(), true);
            $this->assertSame('success', $startJson['status'] ?? null);
            $this->assertGreaterThan(0, (int) ($startJson['attempt_id'] ?? 0));
        }
    }

    // -------------------------------------------------------------------------
    // A4, A5, A6: Intruder IP trust, pair throttle isolation, uniform login msg & reset
    // -------------------------------------------------------------------------

    public function testIntruderReportIgnoresSpoofedForwardedHeaders(): void
    {
        // Empty INTRUDER_TOKEN must fail closed (503)
        putenv('INTRUDER_TOKEN=');
        unset($_ENV['INTRUDER_TOKEN'], $_SERVER['INTRUDER_TOKEN']);
        $closedRes = $this->dispatchController(IntruderReportController::class, 'report', [], [
            'method' => 'POST',
            'json'   => ['token' => 'any', 'screen' => '1920x1080'],
        ]);
        $this->assertSame(503, $closedRes->getStatusCode());

        putenv('INTRUDER_TOKEN=intruder-test-token-123');
        $_ENV['INTRUDER_TOKEN']    = 'intruder-test-token-123';
        $_SERVER['INTRUDER_TOKEN'] = 'intruder-test-token-123';
        try {
            $res = $this->dispatchController(IntruderReportController::class, 'report', [], [
                'method'  => 'POST',
                'ip'      => '198.51.100.77',
                'headers' => [
                    'X-Forwarded-For' => '1.2.3.4',
                    'X-Real-IP'       => '5.6.7.8',
                ],
                'json'    => [
                    'token'    => 'intruder-test-token-123',
                    'screen'   => '1920x1080',
                    'platform' => 'Android',
                ],
            ]);

            $this->assertSame(200, $res->getStatusCode());
            $saved = $this->db->table('intruder_reports')->orderBy('id', 'DESC')->get()->getRow();
            $this->assertNotNull($saved);
            $this->assertSame('198.51.100.77', $saved->ip_address);
        } finally {
            putenv('INTRUDER_TOKEN=');
            unset($_ENV['INTRUDER_TOKEN'], $_SERVER['INTRUDER_TOKEN']);
        }
    }

    public function testLoginHardeningUniformErrorsExpiredLockoutResetAndPairThrottle(): void
    {
        $this->requireRedis();

        $userModel = new UserModel();
        $uid       = $this->createUser('siswa', [
            'username'       => 'siswa_login_test',
            'password'       => password_hash('BenarSekali99!', PASSWORD_BCRYPT, ['cost' => 4]),
            'login_attempts' => 5,
            'locked_until'   => date('Y-m-d H:i:s', time() - 60), // baru saja kedaluwarsa
        ]);
        $lockedFutureUid = $this->createUser('siswa', [
            'username'     => 'siswa_terkunci',
            'locked_until' => date('Y-m-d H:i:s', time() + 600),
        ]);
        $bannedUid = $this->createUser('siswa', [
            'username'  => 'siswa_banned',
            'password'  => password_hash('BenarSekali99!', PASSWORD_BCRYPT, ['cost' => 4]),
            'is_active' => 0,
        ]);
        $this->setSetting('max_login_attempts', '5', 'integer', 'security');
        $this->setSetting('enable_multi_login', '1', 'boolean', 'security');

        // 1. Akun dengan lockout sudah kedaluwarsa -> gagal sekali me-reset counter ke 1 (bukan langsung lock ke 6)
        $badPwRes = $this->dispatchController(AuthController::class, 'attemptLogin', [], [
            'method'  => 'POST',
            'post'    => ['username' => 'siswa_login_test', 'password' => 'SalahTotal'],
            'headers' => ['Accept' => 'application/json'],
            'ip'      => '10.1.2.3',
        ]);
        $this->assertSame(401, $badPwRes->getStatusCode());
        $this->assertSame('Username atau password salah, atau akun Anda terblokir.', json_decode($badPwRes->getBody(), true)['message']);
        $fresh = $userModel->find($uid);
        $this->assertSame(1, (int) $fresh->login_attempts);
        $this->assertNull($fresh->locked_until);

        // 2. Pesan seragam untuk user tidak ada, akun terkunci, maupun akun nonaktif/terblokir
        $missingRes = $this->dispatchController(AuthController::class, 'attemptLogin', [], [
            'method'  => 'POST',
            'post'    => ['username' => 'tidak_ada_sama_sekali', 'password' => 'x'],
            'headers' => ['Accept' => 'application/json'],
        ]);
        $lockedRes = $this->dispatchController(AuthController::class, 'attemptLogin', [], [
            'method'  => 'POST',
            'post'    => ['username' => 'siswa_terkunci', 'password' => 'x'],
            'headers' => ['Accept' => 'application/json'],
        ]);
        $bannedRes = $this->dispatchController(AuthController::class, 'attemptLogin', [], [
            'method'  => 'POST',
            'post'    => ['username' => 'siswa_banned', 'password' => 'BenarSekali99!'],
            'headers' => ['Accept' => 'application/json'],
        ]);
        $this->assertSame('Username atau password salah, atau akun Anda terblokir.', json_decode($missingRes->getBody(), true)['message']);
        $this->assertSame('Username atau password salah, atau akun Anda terblokir.', json_decode($lockedRes->getBody(), true)['message']);
        $this->assertSame('Username atau password salah, atau akun Anda terblokir.', json_decode($bannedRes->getBody(), true)['message']);
        $this->assertNotSame(0, $lockedFutureUid);
        $this->assertNotSame(0, $bannedUid);

        // 3. Sukses login hanya menghapus counter pairKey, TIDAK mengosongkan counter IP bersama
        $ip          = '203.0.113.55';
        $attackerKey = LoginThrottle::key($ip);
        $pairKey     = LoginThrottle::pairKey($ip, 'siswa_login_test');
        $this->redis->setex($attackerKey, 900, '12');
        $this->redis->setex($pairKey, 900, '4');

        $okRes = $this->dispatchController(AuthController::class, 'attemptLogin', [], [
            'method'  => 'POST',
            'post'    => ['username' => 'siswa_login_test', 'password' => 'BenarSekali99!'],
            'headers' => ['Accept' => 'application/json'],
            'ip'      => $ip,
        ]);
        $okJson = json_decode($okRes->getBody(), true);
        $this->assertSame('success', $okJson['status'] ?? null);
        $this->assertSame('12', $this->redis->get($attackerKey));
        $this->assertFalse($this->redis->get($pairKey));
    }

    // -------------------------------------------------------------------------
    // A7: Kiosk fail-closed password, no 123456 fallback, 2-layer lockout, KIOSK_APP_SECRET
    // -------------------------------------------------------------------------

    public function testKioskConfigVerifyExitAndAdminSettingsRejectEmptyOrDefaultPassword(): void
    {
        $this->requireRedis();

        // 1. Default setting kosong: config() menonaktifkan offline_exit & verifyExit() fail-closed 403 (tanpa fallback '123456')
        $cfgRes = $this->dispatchController(KioskController::class, 'config');
        $cfgJson = json_decode($cfgRes->getBody(), true);
        $this->assertFalse($cfgJson['offline_exit']['enabled'] ?? true);

        $failEmpty = $this->dispatchController(KioskController::class, 'verifyExit', [], [
            'method' => 'POST',
            'json'   => ['password' => '123456', 'device_id' => 'dev-a7-001'],
            'ip'     => '10.20.0.10',
        ]);
        $this->assertSame(403, $failEmpty->getStatusCode());
        $this->assertStringContainsString('belum dikonfigurasi', json_decode($failEmpty->getBody(), true)['message']);

        // 2. KIOSK_APP_SECRET diset -> request tanpa/salah app_secret ditolak 403
        $this->setSetting('kiosk_exit_password', '998877');
        putenv('KIOSK_APP_SECRET=app-secret-rahasia');
        $_ENV['KIOSK_APP_SECRET']    = 'app-secret-rahasia';
        $_SERVER['KIOSK_APP_SECRET'] = 'app-secret-rahasia';
        try {
            $noSecret = $this->dispatchController(KioskController::class, 'verifyExit', [], [
                'method' => 'POST',
                'json'   => ['password' => '998877', 'device_id' => 'dev-a7-001'],
                'ip'     => '10.20.0.10',
            ]);
            $this->assertSame(403, $noSecret->getStatusCode());

            $okSecret = $this->dispatchController(KioskController::class, 'verifyExit', [], [
                'method' => 'POST',
                'json'   => [
                    'password'   => '998877',
                    'device_id'  => 'dev-a7-001',
                    'app_secret' => 'app-secret-rahasia',
                ],
                'ip'     => '10.20.0.10',
            ]);
            $this->assertSame(200, $okSecret->getStatusCode());
            $this->assertTrue(json_decode($okSecret->getBody(), true)['allowed'] ?? false);
        } finally {
            putenv('KIOSK_APP_SECRET=');
            unset($_ENV['KIOSK_APP_SECRET'], $_SERVER['KIOSK_APP_SECRET']);
        }

        // 3. Lockout dua lapis: 5 gagal per device memblokir device tersebut, sedangkan 15 gagal per IP memblokir device lain dari IP sama
        $sharedIp = '10.20.0.55';
        for ($d = 1; $d <= 3; $d++) {
            $devId = "dev-spray-{$d}";
            for ($attempt = 1; $attempt <= 5; $attempt++) {
                $r = $this->dispatchController(KioskController::class, 'verifyExit', [], [
                    'method' => 'POST',
                    'json'   => ['password' => '000000', 'device_id' => $devId],
                    'ip'     => $sharedIp,
                ]);
                $this->assertSame(403, $r->getStatusCode());
            }
        }
        // Percobaan ke-6 pada device yang sama meski berganti IP tetap tertahan per-device lockout 429
        $blockedDevRes = $this->dispatchController(KioskController::class, 'verifyExit', [], [
            'method' => 'POST',
            'json'   => ['password' => '998877', 'device_id' => 'dev-spray-1'],
            'ip'     => '10.20.0.99',
        ]);
        $this->assertSame(429, $blockedDevRes->getStatusCode());

        // Device baru dari IP yang sama langsung tertahan IP cap 429 meskipun membawa password benar
        $blockedIpRes = $this->dispatchController(KioskController::class, 'verifyExit', [], [
            'method' => 'POST',
            'json'   => ['password' => '998877', 'device_id' => 'dev-fresh-999'],
            'ip'     => $sharedIp,
        ]);
        $this->assertSame(429, $blockedIpRes->getStatusCode());

        // 4. Admin KioskSettingsController & SettingController menolak password keluar kosong / '123456'
        $admin = $this->createUser('admin');
        $this->actingAs($admin, 'admin');

        $kioskSaveBad = $this->dispatchController(KioskSettingsController::class, 'update', [], [
            'method' => 'POST',
            'post'   => ['settings' => ['kiosk_exit_password' => '123456']],
        ]);
        $this->assertSame(302, $kioskSaveBad->getStatusCode());
        $this->assertNotNull($this->testSession->getFlashdata('error'));

        $settingSaveEmpty = $this->dispatchController(SettingController::class, 'update', [], [
            'method' => 'POST',
            'post'   => ['settings' => ['kiosk_exit_password' => '   ']],
        ]);
        $this->assertSame(302, $settingSaveEmpty->getStatusCode());
        $this->assertNotNull($this->testSession->getFlashdata('error'));
        $this->assertNotNull(KioskOfflineCode::validateConfiguredPassword('123456'));
        $this->assertNull(KioskOfflineCode::validateConfiguredPassword('774411'));
    }

    private function requireRedis(): void
    {
        if ($this->redis === null) {
            $this->markTestSkipped('Redis tidak tersedia pada lingkungan pengujian ini.');
        }
    }
}
