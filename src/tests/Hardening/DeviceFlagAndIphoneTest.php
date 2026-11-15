<?php

namespace Tests\Hardening;

use App\Controllers\Api\ExamApiController;
use App\Controllers\Proctor\LiveController;
use App\Controllers\Student\ExamController;
use App\Controllers\Student\StaticAssetController;
use App\Libraries\DeviceFlagService;
use App\Libraries\KioskPresence;
use Config\Services;

require_once __DIR__ . '/HardeningDbTestCase.php';

final class DeviceFlagAndIphoneTest extends HardeningDbTestCase
{
    private const UA_IPHONE_SAFARI = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';
    private const UA_IPHONE_CRIOS  = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/125.0.6422.80 Mobile/15E148 Safari/604.1';
    private const UA_IPOD_SAFARI   = 'Mozilla/5.0 (iPod touch; CPU iPhone OS 15_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/15.0 Mobile/15E148 Safari/604.1';
    private const UA_ANDROID_CHROME = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Mobile Safari/537.36';
    private const UA_DESKTOP_CHROME = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Safari/537.36';
    private const UA_SPOOF_ANDROID_IPHONE = 'Mozilla/5.0 (Linux; Android 13; SM-A536B; iPhone) AppleWebKit/537.36 Chrome/120.0.0.0 Mobile Safari/537.36';
    private const UA_SPOOF_WINPHONE       = 'Mozilla/5.0 (Windows Phone 10.0; Android 6.0; Microsoft; Lumia 950; like iPhone OS) AppleWebKit/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        DeviceFlagService::resetInMemoryCache();
    }

    public function testIphoneDetectionAcceptsIosWebAndRejectsSpoofedOrKioskContexts(): void
    {
        $this->assertTrue(DeviceFlagService::isIphoneUserAgent(self::UA_IPHONE_SAFARI));
        $this->assertTrue(DeviceFlagService::isIphoneUserAgent(self::UA_IPHONE_CRIOS));
        $this->assertTrue(DeviceFlagService::isIphoneUserAgent(self::UA_IPOD_SAFARI));

        $this->assertFalse(DeviceFlagService::isIphoneUserAgent(''));
        $this->assertFalse(DeviceFlagService::isIphoneUserAgent(self::UA_ANDROID_CHROME));
        $this->assertFalse(DeviceFlagService::isIphoneUserAgent(self::UA_DESKTOP_CHROME));
        $this->assertFalse(DeviceFlagService::isIphoneUserAgent(self::UA_SPOOF_ANDROID_IPHONE));
        $this->assertFalse(DeviceFlagService::isIphoneUserAgent(self::UA_SPOOF_WINPHONE));

        // Kiosk APK konteks tidak boleh masuk jalur pengecualian iPhone meskipun UA membawa kata iPhone.
        $kioskHeaderReq = new class {
            public function getHeaderLine(string $name): string
            {
                return match (strtolower($name)) {
                    'x-requested-with' => 'kiosk-bundle',
                    'user-agent'       => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15',
                    default            => '',
                };
            }
            public function getServer(string $key) { return null; }
        };
        $this->assertTrue(DeviceFlagService::isKioskAppContext($kioskHeaderReq));
        $this->assertFalse(DeviceFlagService::isIphoneBrowser($kioskHeaderReq));
        $this->assertSame('kiosk', DeviceFlagService::resolveDeviceClass($kioskHeaderReq));

        $kioskOriginReq = new class {
            public function getHeaderLine(string $name): string
            {
                return match (strtolower($name)) {
                    'origin'     => 'https://appassets.androidplatform.net',
                    'user-agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15',
                    default      => '',
                };
            }
            public function getServer(string $key) { return null; }
        };
        $this->assertTrue(DeviceFlagService::isKioskAppContext($kioskOriginReq));
        $this->assertFalse(DeviceFlagService::isIphoneBrowser($kioskOriginReq));
        $this->assertSame('kiosk', DeviceFlagService::resolveDeviceClass($kioskOriginReq));
    }

    public function testRequireKioskBlocksNonIphoneBrowsersAndAllowsPlusFlagsIphoneAcrossEndpoints(): void
    {
        $guru  = $this->createUser('guru');
        $siswa = $this->createUser('siswa');
        $grp   = $this->createGroup();
        $this->addUserToGroup($siswa, $grp);

        $mod  = $this->createModule($guru);
        $subj = $this->createSubject($guru, $mod);
        $qId  = $this->createQuestion($subj);

        $staticRel = 'static/exam_test_iphone_' . bin2hex(random_bytes(3)) . '.html';
        $staticAbs = ROOTPATH . 'public/' . $staticRel;
        $staticDir = dirname($staticAbs);
        if (!is_dir($staticDir)) {
            @mkdir($staticDir, 0775, true);
        }
        file_put_contents($staticAbs, '<!doctype html><html><body>static shell</body></html>');

        try {
            $tId = $this->createTest($guru, [
                'require_kiosk'    => 1,
                'exam_mode'        => 'static',
                'static_page_path' => $staticRel,
            ]);
            $this->attachSubjectToTest($tId, $subj);
            $this->assignGroupToTest($tId, $grp);

            $this->actingAs($siswa, 'siswa');

            // 1. Browser Android, Desktop, dan UA kombinasi palsu harus tetap diblokir pada require_kiosk = 1.
            foreach ([self::UA_ANDROID_CHROME, self::UA_DESKTOP_CHROME, self::UA_SPOOF_ANDROID_IPHONE] as $blockedUa) {
                $prepBlocked = $this->dispatchController(ExamController::class, 'prepare', [$tId], [
                    'headers' => ['User-Agent' => $blockedUa],
                ]);
                $this->assertSame(302, $prepBlocked->getStatusCode());

                $staticBlocked = $this->dispatchController(StaticAssetController::class, 'serve', [basename($staticRel)], [
                    'headers' => ['User-Agent' => $blockedUa],
                ]);
                $this->assertSame(302, $staticBlocked->getStatusCode());

                $apiStartBlocked = $this->dispatchController(ExamApiController::class, 'start', [], [
                    'method'  => 'POST',
                    'post'    => ['test_id' => $tId],
                    'headers' => [
                        'User-Agent' => $blockedUa,
                        'Origin'     => 'https://browser-siswa.example.test',
                    ],
                ]);
                $this->assertSame(403, $apiStartBlocked->getStatusCode());
                $this->assertSame('kiosk_required', json_decode($apiStartBlocked->getBody(), true)['reason'] ?? null);
            }

            // 2. Browser iPhone asli diperbolehkan dan otomatis ditandai kiosk_bypass = true.
            $prepIphone = $this->dispatchController(ExamController::class, 'prepare', [$tId], [
                'headers' => ['User-Agent' => self::UA_IPHONE_SAFARI],
            ]);
            $this->assertSame(200, $prepIphone->getStatusCode());

            $staticIphone = $this->dispatchController(StaticAssetController::class, 'serve', [basename($staticRel)], [
                'headers' => ['User-Agent' => self::UA_IPHONE_SAFARI],
            ]);
            $this->assertSame(200, $staticIphone->getStatusCode());

            $apiStartIphone = $this->dispatchController(ExamApiController::class, 'start', [], [
                'method'  => 'POST',
                'post'    => ['test_id' => $tId],
                'headers' => [
                    'User-Agent' => self::UA_IPHONE_SAFARI,
                    'Origin'     => 'https://browser-siswa.example.test',
                ],
            ]);
            $startJson = json_decode($apiStartIphone->getBody(), true);
            $this->assertSame('success', $startJson['status'] ?? null);
            $attemptId = (int) ($startJson['attempt_id'] ?? 0);
            $this->assertGreaterThan(0, $attemptId);

            // Verifikasi flag di Redis & audit exam_kiosk_events
            if ($this->redis !== null) {
                $rawFlag = $this->redis->get(DeviceFlagService::redisKey($tId, $siswa));
                $this->assertIsString($rawFlag);
                $decoded = json_decode($rawFlag, true);
                $this->assertSame('iphone', $decoded['device_class'] ?? null);
                $this->assertTrue((bool) ($decoded['kiosk_bypass'] ?? false));
                $this->assertGreaterThan(0, $this->redis->ttl(DeviceFlagService::redisKey($tId, $siswa)));
            }

            $eventsBefore = $this->db->table('exam_kiosk_events')
                ->where('exam_session_id', $tId)
                ->where('student_id', $siswa)
                ->where('event_type', DeviceFlagService::EVENT_TYPE_AUDIT)
                ->get()
                ->getResultArray();
            $this->assertCount(1, $eventsBefore);
            $eventDetails = json_decode((string) $eventsBefore[0]['event_details'], true);
            $this->assertTrue((bool) ($eventDetails['kiosk_bypass'] ?? false));
            $this->assertSame('iphone', $eventDetails['device_class'] ?? null);

            // Simulasikan attempt sudah melampaui grace 120 detik & tanpa heartbeat kiosk
            $this->db->table('test_attempts')->where('id', $attemptId)->update([
                'started_at' => date('Y-m-d H:i:s', time() - 400),
                'created_at' => date('Y-m-d H:i:s', time() - 400),
            ]);
            // Ambil atau buat log soal
            $logRow = $this->db->table('test_logs')->where('test_attempt_id', $attemptId)->get()->getRow();
            $logId  = $logRow ? (int) $logRow->id : $this->createTestLog($attemptId, $qId);

            // Browser Android setelah grace tetap ditolak autosave (403)
            $autosaveBlocked = $this->dispatchController(ExamApiController::class, 'autosave', [], [
                'method'  => 'POST',
                'post'    => [
                    'attempt_id'    => $attemptId,
                    'log_id'        => $logId,
                    'question_id'   => $qId,
                    'question_type' => 1,
                    'answer_ids'    => [],
                ],
                'headers' => ['User-Agent' => self::UA_ANDROID_CHROME],
            ]);
            $this->assertSame(403, $autosaveBlocked->getStatusCode());

            // iPhone init + autosave setelah grace lolos dan tidak menduplikasi baris exam_kiosk_events
            $initIphone = $this->dispatchController(ExamApiController::class, 'init', [], [
                'method'  => 'POST',
                'post'    => ['test_id' => $tId],
                'headers' => ['User-Agent' => self::UA_IPHONE_SAFARI],
            ]);
            $this->assertSame(200, $initIphone->getStatusCode());
            $this->assertSame('success', json_decode($initIphone->getBody(), true)['status'] ?? null);

            $autosaveIphone = $this->dispatchController(ExamApiController::class, 'autosave', [], [
                'method'  => 'POST',
                'post'    => [
                    'attempt_id'    => $attemptId,
                    'log_id'        => $logId,
                    'question_id'   => $qId,
                    'question_type' => 1,
                    'answer_ids'    => [],
                ],
                'headers' => ['User-Agent' => self::UA_IPHONE_SAFARI],
            ]);
            $this->assertSame(200, $autosaveIphone->getStatusCode());
            $this->assertSame('success', json_decode($autosaveIphone->getBody(), true)['status'] ?? null);

            // Mode dinamis take() juga mengizinkan iPhone saat require_kiosk = 1
            $this->db->table('tests')->where('id', $tId)->update(['exam_mode' => 'dynamic', 'static_page_path' => null]);
            service('cache')->clean();

            $takeBlocked = $this->dispatchController(ExamController::class, 'take', [$tId], [
                'headers' => ['User-Agent' => self::UA_DESKTOP_CHROME],
            ]);
            $this->assertSame(302, $takeBlocked->getStatusCode());

            $takeIphone = $this->dispatchController(ExamController::class, 'take', [$tId], [
                'headers' => ['User-Agent' => self::UA_IPHONE_SAFARI],
            ]);
            $this->assertSame(200, $takeIphone->getStatusCode());

            // Tidak boleh membanjiri exam_kiosk_events untuk status perangkat yang sama persis
            $eventsAfter = $this->db->table('exam_kiosk_events')
                ->where('exam_session_id', $tId)
                ->where('student_id', $siswa)
                ->where('event_type', DeviceFlagService::EVENT_TYPE_AUDIT)
                ->countAllResults();
            $this->assertSame(1, $eventsAfter);
        } finally {
            @unlink($staticAbs);
        }
    }

    public function testDeviceStatusEndpointValidatesAuthOwnershipEnumDerivesDeviceServerSideAndPublishes(): void
    {
        // Pastikan route terdaftar di grup api berfilter auth
        $routesText = file_get_contents(APPPATH . 'Config/Routes.php');
        $this->assertIsString($routesText);
        $this->assertStringContainsString("post('exam/device-status', 'Api\\ExamApiController::deviceStatus')", $routesText);

        $guru   = $this->createUser('guru');
        $siswaA = $this->createUser('siswa');
        $siswaB = $this->createUser('siswa');
        $tId    = $this->createTest($guru, ['require_kiosk' => 1]);
        $attA   = $this->createAttempt($tId, $siswaA, ['status' => 1]);
        $attDone = $this->createAttempt($tId, $siswaB, ['status' => 3]);

        // 1. Unauthenticated -> 401
        $this->testSession->destroy();
        $unauthRes = $this->dispatchController(ExamApiController::class, 'deviceStatus', [], [
            'method' => 'POST',
            'post'   => ['attempt_id' => $attA, 'fullscreen_status' => 'active'],
        ]);
        $this->assertSame(401, $unauthRes->getStatusCode());

        // 2. Ownership check -> siswaB mencoba attempt siswaA -> 403
        $this->actingAs($siswaB, 'siswa');
        $wrongOwnerRes = $this->dispatchController(ExamApiController::class, 'deviceStatus', [], [
            'method'  => 'POST',
            'post'    => ['attempt_id' => $attA, 'fullscreen_status' => 'active'],
            'headers' => ['User-Agent' => self::UA_IPHONE_SAFARI],
        ]);
        $this->assertSame(403, $wrongOwnerRes->getStatusCode());

        // 3. Inactive attempt (COMPLETED = 3) -> 403 attempt_inactive
        $inactiveRes = $this->dispatchController(ExamApiController::class, 'deviceStatus', [], [
            'method'  => 'POST',
            'post'    => ['attempt_id' => $attDone, 'fullscreen_status' => 'active'],
            'headers' => ['User-Agent' => self::UA_IPHONE_SAFARI],
        ]);
        $this->assertSame(403, $inactiveRes->getStatusCode());
        $this->assertSame('attempt_inactive', json_decode($inactiveRes->getBody(), true)['reason'] ?? null);

        // 4. Invalid enum fullscreen_status -> 422
        $this->actingAs($siswaA, 'siswa');
        $invalidRes = $this->dispatchController(ExamApiController::class, 'deviceStatus', [], [
            'method'  => 'POST',
            'post'    => ['attempt_id' => $attA, 'fullscreen_status' => 'invalid_mode'],
            'headers' => ['User-Agent' => self::UA_IPHONE_SAFARI],
        ]);
        $this->assertSame(422, $invalidRes->getStatusCode());

        // 5. Valid payload pada iPhone + percobaan spoofing body device_class=kiosk -> server paksa device_class=iphone
        $pubsubFile = sys_get_temp_dir() . '/cbt_pubsub_' . bin2hex(random_bytes(4)) . '.json';
        $subscriberProc = null;
        if ($this->redis !== null) {
            $cfg = \App\Libraries\RedisConnectionConfig::fromEnvironment();
            $phpCode = sprintf(
                '$r = new Redis(); $r->connect(%s, %d, 2); if (%s !== "") $r->auth(%s); $r->setOption(Redis::OPT_READ_TIMEOUT, 3); file_put_contents(%s, "READY"); $r->subscribe(["exam_events"], function($r, $ch, $msg) { file_put_contents(%s, $msg); return false; });',
                var_export($cfg->host, true),
                $cfg->port,
                var_export($cfg->password, true),
                var_export($cfg->password, true),
                var_export($pubsubFile . '.ready', true),
                var_export($pubsubFile, true)
            );
            $subscriberProc = proc_open('php -r ' . escapeshellarg($phpCode), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $deadline = microtime(true) + 2.0;
            while (!is_file($pubsubFile . '.ready') && microtime(true) < $deadline) {
                usleep(20000);
            }
            usleep(50000);
        }

        try {
            $okRes = $this->dispatchController(ExamApiController::class, 'deviceStatus', [], [
                'method'  => 'POST',
                'post'    => [
                    'attempt_id'        => $attA,
                    'test_id'           => $tId,
                    'fullscreen_status' => 'unsupported',
                    'device_class'      => 'kiosk', // spoofed client claim
                ],
                'headers' => ['User-Agent' => self::UA_IPHONE_SAFARI],
            ]);
            $this->assertSame(200, $okRes->getStatusCode());
            $okJson = json_decode($okRes->getBody(), true);
            $this->assertSame('success', $okJson['status'] ?? null);
            $this->assertSame('iphone', $okJson['device_flag']['device_class'] ?? null);
            $this->assertTrue((bool) ($okJson['device_flag']['kiosk_bypass'] ?? false));
            $this->assertSame('unsupported', $okJson['device_flag']['fullscreen_status'] ?? null);

            if ($this->redis !== null) {
                $redisRaw = $this->redis->get(DeviceFlagService::redisKey($tId, $siswaA));
                $this->assertIsString($redisRaw);
                $redisFlag = json_decode($redisRaw, true);
                $this->assertSame('unsupported', $redisFlag['fullscreen_status'] ?? null);
                $this->assertTrue((bool) ($redisFlag['kiosk_bypass'] ?? false));
                $ttl = $this->redis->ttl(DeviceFlagService::redisKey($tId, $siswaA));
                $this->assertGreaterThan(80000, $ttl);
                $this->assertLessThanOrEqual(86400, $ttl);

                // Tunggu sebentar jika pesan pubsub masih ditulis oleh subscriber
                $deadline = microtime(true) + 1.5;
                while (!is_file($pubsubFile) && microtime(true) < $deadline) {
                    usleep(20000);
                }
                if (is_file($pubsubFile)) {
                    $pubMsg = json_decode((string) file_get_contents($pubsubFile), true);
                    $this->assertSame('proctor_alert', $pubMsg['event'] ?? null);
                    $this->assertSame($tId, $pubMsg['test_id'] ?? null);
                    $this->assertSame('device_flag', $pubMsg['data']['event'] ?? null);
                    $this->assertSame('iphone', $pubMsg['data']['device_class'] ?? null);
                    $this->assertTrue((bool) ($pubMsg['data']['kiosk_bypass'] ?? false));
                    $this->assertSame('unsupported', $pubMsg['data']['fullscreen_status'] ?? null);
                    $this->assertSame($siswaA, $pubMsg['data']['user_id'] ?? null);
                }
            }

            // Pastikan iPhone bypass berulang sesudahnya tidak menimpa fullscreen_status = 'unsupported'
            $recheck = KioskPresence::check(
                $this->db->table('tests')->where('id', $tId)->get()->getRow(),
                $this->db->table('test_attempts')->where('id', $attA)->get()->getRow(),
                $siswaA,
                Services::request()
            );
            $this->assertTrue($recheck['ok']);
            $this->assertTrue((bool) ($recheck['kiosk_bypass'] ?? false));

            if ($this->redis !== null) {
                $afterFlag = json_decode((string) $this->redis->get(DeviceFlagService::redisKey($tId, $siswaA)), true);
                $this->assertSame('unsupported', $afterFlag['fullscreen_status'] ?? null);
            }
        } finally {
            if (is_resource($subscriberProc)) {
                proc_terminate($subscriberProc);
                proc_close($subscriberProc);
            }
            @unlink($pubsubFile);
            @unlink($pubsubFile . '.ready');
        }
    }

    public function testProctorLiveControllerHydratesFromRedisWithDatabaseAndKioskHeartbeatFallbacks(): void
    {
        $guru   = $this->createUser('guru');
        $sRedis = $this->createUser('siswa', ['firstname' => 'Siti', 'lastname' => 'Redis']);
        $sDb    = $this->createUser('siswa', ['firstname' => 'Budi', 'lastname' => 'DbFallback']);
        $sKiosk = $this->createUser('siswa', ['firstname' => 'Rina', 'lastname' => 'Kiosk']);

        $tId = $this->createTest($guru, ['require_kiosk' => 1]);
        $this->createAttempt($tId, $sRedis);
        $this->createAttempt($tId, $sDb);
        $this->createAttempt($tId, $sKiosk);

        // sRedis: status langsung di Redis
        DeviceFlagService::recordDeviceStatus($tId, $sRedis, null, 'iphone', true, 'unsupported', 'test', $this->redis, $this->db);

        // sDb: hanya tersimpan di exam_kiosk_events (hapus kunci Redis agar fallback DB teruji)
        DeviceFlagService::recordDeviceStatus($tId, $sDb, null, 'desktop', false, 'denied', 'test', $this->redis, $this->db);
        if ($this->redis !== null) {
            $this->redis->del(DeviceFlagService::redisKey($tId, $sDb));
            // sKiosk: hanya heartbeat kiosk_live
            $this->redis->hMSet("kiosk_live:{$tId}:{$sKiosk}", ['ts' => (string) time(), 'device_id' => 'dev-kiosk-1234']);
            $this->redis->expire("kiosk_live:{$tId}:{$sKiosk}", 120);
        }

        $hydrated = DeviceFlagService::hydrateForTest($tId, [$sRedis, $sDb, $sKiosk], $this->redis, $this->db);
        $this->assertSame('iphone', $hydrated[$sRedis]['device_class'] ?? null);
        $this->assertTrue((bool) ($hydrated[$sRedis]['kiosk_bypass'] ?? false));
        $this->assertSame('unsupported', $hydrated[$sRedis]['fullscreen_status'] ?? null);

        $this->assertSame('desktop', $hydrated[$sDb]['device_class'] ?? null);
        $this->assertSame('denied', $hydrated[$sDb]['fullscreen_status'] ?? null);

        if ($this->redis !== null) {
            $this->assertSame('kiosk', $hydrated[$sKiosk]['device_class'] ?? null);
        }

        // Dispatch Proctor\LiveController::monitor() dan pastikan HTML mengandung data hydration + badge labels
        $this->actingAs($guru, 'guru');
        $res  = $this->dispatchController(LiveController::class, 'monitor', [$tId]);
        $body = $res->getBody();

        $this->assertSame(200, $res->getStatusCode());
        $this->assertStringContainsString('"device_class":"iphone"', $body);
        $this->assertStringContainsString('"fullscreen_status":"unsupported"', $body);
        $this->assertStringContainsString('"device_class":"desktop"', $body);
        $this->assertStringContainsString('"fullscreen_status":"denied"', $body);
        if ($this->redis !== null) {
            $this->assertStringContainsString('"device_class":"kiosk"', $body);
        }
        $this->assertStringContainsString('iPhone (Non-Kiosk)', $body);
        $this->assertStringContainsString('Tanpa Fullscreen', $body);
    }
}
