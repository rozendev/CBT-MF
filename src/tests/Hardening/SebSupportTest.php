<?php

namespace Tests\Hardening;

use App\Controllers\Api\ExamApiController;
use App\Controllers\Api\SebController;
use App\Controllers\Auth\AuthController;
use App\Controllers\Proctor\LiveController;
use App\Controllers\Student\ExamController;
use App\Controllers\Student\StaticAssetController;
use App\Libraries\DeviceFlagService;
use App\Libraries\KioskPresence;
use App\Libraries\SebService;

require_once __DIR__ . '/HardeningDbTestCase.php';

final class SebSupportTest extends HardeningDbTestCase
{
    private const UA_IPHONE_SAFARI = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.3 Mobile/15E148 Safari/604.1';
    private const UA_IPHONE_SEB    = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Version/18.3 Safari/605.1.15 SEB/3.7.1';

    protected function setUp(): void
    {
        parent::setUp();
        DeviceFlagService::resetInMemoryCache();
    }

    public function testSebConfigVerifyAndExamGateEndToEnd(): void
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

        $this->setSetting('kiosk_exit_password', 'ExitPassSeb2026!');
        $this->setSetting('seb_enabled', '1', 'boolean');
        $this->setSetting('seb_enable_aac', '1', 'boolean');
        $this->setSetting('seb_allow_safari_fallback', '0', 'boolean');
        $this->setSetting('seb_quit_token', 'deadbeef1234567890abcdef');

        $cfgRes = $this->dispatchController(SebController::class, 'config', [], ['method' => 'GET']);
        $this->assertSame(200, $cfgRes->getStatusCode());
        $this->assertStringContainsString('application/seb', $cfgRes->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('<key>mobileEnableASAM</key>', $cfgRes->getBody());
        $this->assertStringContainsString(hash('sha256', 'ExitPassSeb2026!'), $cfgRes->getBody());

        $this->actingAs($siswa, 'siswa');
        $prepBlocked = $this->dispatchController(ExamController::class, 'prepare', [$tId], [
            'headers' => ['User-Agent' => self::UA_IPHONE_SAFARI],
        ]);
        $this->assertSame(302, $prepBlocked->getStatusCode());

        $ck  = SebService::getActiveConfigKey();
        $url = rtrim(SebService::baseUrl(), '/') . '/student/dashboard';
        $verifyRes = $this->dispatchController(SebController::class, 'verify', [], [
            'method'  => 'POST',
            'headers' => ['User-Agent' => self::UA_IPHONE_SEB],
            'post'    => ['url' => $url, 'config_key_hash' => hash('sha256', $url . $ck)],
        ]);
        $this->assertSame(200, $verifyRes->getStatusCode());

        $prepOk = $this->dispatchController(ExamController::class, 'prepare', [$tId], [
            'headers' => ['User-Agent' => self::UA_IPHONE_SEB],
        ]);
        $this->assertSame(200, $prepOk->getStatusCode());

        $attId = $this->createAttempt($tId, $siswa, [
            'started_at' => date('Y-m-d H:i:s', time() - 400),
            'created_at' => date('Y-m-d H:i:s', time() - 400),
        ]);
        $logId = $this->createTestLog($attId, $qId);

        $autosaveRes = $this->dispatchController(ExamApiController::class, 'autosave', [], [
            'method'  => 'POST',
            'headers' => ['User-Agent' => self::UA_IPHONE_SEB],
            'post'    => [
                'attempt_id'    => $attId,
                'log_id'        => $logId,
                'question_id'   => $qId,
                'question_type' => 1,
            ],
        ]);
        $this->assertSame(200, $autosaveRes->getStatusCode());

        $this->actingAs($guru, 'guru');
        $proctorRes = $this->dispatchController(LiveController::class, 'monitor', [$tId]);
        $this->assertSame(200, $proctorRes->getStatusCode());
        $this->assertStringContainsString('"device_class":"seb"', $proctorRes->getBody());
    }
}
