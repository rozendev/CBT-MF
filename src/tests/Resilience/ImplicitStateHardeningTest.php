<?php

declare(strict_types=1);

namespace Tests\Resilience;

use App\Controllers\Admin\KioskLiveController;
use App\Controllers\Proctor\LiveController;
use App\Filters\CorsApiFilter;
use App\Libraries\InlineImageExtractor;
use App\Libraries\KioskPresence;
use App\Libraries\PostRestoreMigrator;
use App\Libraries\StudentAccessRequestService;
use App\Libraries\WebSocketServerHandler;
use App\Libraries\WebSocketToken;
use App\Libraries\WordImport\RichContent\DocxTableSpanHelper;
use App\Libraries\WordImport\RichContent\RichContentState;
use CodeIgniter\Test\CIUnitTestCase;

final class ImplicitStateHardeningTest extends CIUnitTestCase
{
    public function testKioskThresholdsAreUnified(): void
    {
        $this->assertSame(30, KioskPresence::ONLINE_SECONDS);
        $this->assertSame(75, KioskPresence::STALE_SECONDS);
        $this->assertSame(120, KioskPresence::PRUNE_SECONDS);
        $this->assertSame(240, KioskPresence::LIVE_TTL_SECONDS);

        $this->assertSame(KioskPresence::ONLINE_SECONDS, LiveController::KIOSK_ONLINE_FRESH_SECONDS);
        $this->assertSame(KioskPresence::STALE_SECONDS, LiveController::KIOSK_STALE_FRESH_SECONDS);
        $this->assertSame(KioskPresence::ONLINE_SECONDS, KioskLiveController::ONLINE_SECONDS);
        $this->assertSame(KioskPresence::STALE_SECONDS, KioskLiveController::STALE_SECONDS);
        $this->assertGreaterThan(KioskPresence::PRUNE_SECONDS, KioskPresence::LIVE_TTL_SECONDS);
    }

    public function testIssueHeartbeatTokenBindsValidDeviceIdOnly(): void
    {
        $store = new class {
            /** @var array<string, string> */
            public array $kv = [];

            public function get(string $k): string|false
            {
                return $this->kv[$k] ?? false;
            }

            public function setex(string $k, int $ttl, string $v): bool
            {
                $this->kv[$k] = $v;
                return true;
            }

            public function expire(string $k, int $ttl): bool
            {
                return isset($this->kv[$k]);
            }

            public function del(string ...$keys): int
            {
                $n = 0;
                foreach ($keys as $k) {
                    if (isset($this->kv[$k])) {
                        unset($this->kv[$k]);
                        $n++;
                    }
                }
                return $n;
            }
        };

        $tok1 = WebSocketToken::issueHeartbeatToken(11, 22, 33, 2, $store, false, 'ltok-1', 'dev_abc-123');
        $raw1 = $store->get(WebSocketToken::heartbeatTokenKey($tok1));
        $dec1 = is_string($raw1) ? json_decode($raw1, true) : null;
        $this->assertIsArray($dec1);
        $this->assertSame('dev_abc-123', $dec1['device_id'] ?? null);
        $this->assertSame('ltok-1', $dec1['login_token'] ?? null);

        $tok2 = WebSocketToken::issueHeartbeatToken(11, 23, 33, 2, $store, false, 'ltok-1', 'invalid device!@#');
        $raw2 = $store->get(WebSocketToken::heartbeatTokenKey($tok2));
        $dec2 = is_string($raw2) ? json_decode($raw2, true) : null;
        $this->assertIsArray($dec2);
        $this->assertArrayNotHasKey('device_id', $dec2);
    }

    public function testClearDeviceUserMappingOnlyRemovesMatchingOwner(): void
    {
        $store = new class {
            /** @var array<string, string> */
            public array $kv = [
                'user_login_device:10'     => 'tab-01',
                'kiosk_device_user:tab-01' => '10',
                'kiosk_device_user:tab-02' => '99',
            ];

            public function get(string $k): string|false
            {
                return $this->kv[$k] ?? false;
            }

            public function del(string ...$keys): int
            {
                $n = 0;
                foreach ($keys as $k) {
                    if (isset($this->kv[$k])) {
                        unset($this->kv[$k]);
                        $n++;
                    }
                }
                return $n;
            }
        };

        // Must NOT delete tab-02 which belongs to user 99.
        KioskPresence::clearDeviceUserMapping(10, 'tab-02', $store);
        $this->assertSame('99', $store->get('kiosk_device_user:tab-02'));

        // MUST delete tab-01 resolved via user_login_device:10 when owned by 10.
        KioskPresence::clearDeviceUserMapping(10, null, $store);
        $this->assertFalse($store->get('kiosk_device_user:tab-01'));
    }

    public function testWebSocketHandlerClearAllWsPresenceSyncCleansTestKeys(): void
    {
        $redis = new class {
            /** @var list<string> */
            public array $deleted = [];

            public function del(string $k): int
            {
                $this->deleted[] = $k;
                return 1;
            }
        };

        $handler = new class extends WebSocketServerHandler {
            public function markTestActive(int $testId): void
            {
                $this->activeWsPresenceTestIds[$testId] = true;
            }
        };

        $handler->markTestActive(7);
        $handler->markTestActive(12);
        $count = $handler->clearAllWsPresenceSync($redis);

        $this->assertSame(2, $count);
        $this->assertSame(['ws_presence:7', 'ws_presence:12'], $redis->deleted);
        $this->assertSame(0, $handler->clearAllWsPresenceSync($redis));
    }

    public function testStudentAccessRequestExpiredConstantAndCorsKioskOrigin(): void
    {
        $this->assertSame('expired', StudentAccessRequestService::STATUS_EXPIRED);
        $this->assertSame('https://appassets.androidplatform.net', CorsApiFilter::kioskOrigin());
    }

    public function testInlineImageExtractorDeferWriteFlushesAndDiscardsCleanly(): void
    {
        $tmpDir = sys_get_temp_dir() . '/cbt_img_test_' . bin2hex(random_bytes(4));
        $png    = base64_encode("\x89PNG\r\n\x1a\n" . str_repeat('A', 32));
        $html   = '<p><img src="data:image/png;base64,' . $png . '"></p>';

        $extractor = new InlineImageExtractor($tmpDir . '/', '/uploads/questions/');
        $out       = $extractor->process($html, true);

        $this->assertSame(1, $extractor->extracted);
        $this->assertStringContainsString('/uploads/questions/q_', $out);
        $this->assertDirectoryDoesNotExist($tmpDir);

        $written = $extractor->flushStaged();
        $this->assertCount(1, $written);
        $this->assertFileExists($written[0]);

        InlineImageExtractor::discardPaths($written);
        $this->assertFileDoesNotExist($written[0]);
        @rmdir($tmpDir);
    }

    public function testDocxTableSpanHelperDetectsMergedCellsEvenWhenRichContentDisabled(): void
    {
        $state  = new RichContentState(false);
        $helper = new DocxTableSpanHelper($state);

        $res = $helper->renderHtmlTable([
            [
                ['html' => 'Header', 'grid_span' => 2, 'v_merge' => null],
            ],
            [
                ['html' => 'A', 'grid_span' => 1, 'v_merge' => null],
                ['html' => 'B', 'grid_span' => 1, 'v_merge' => null],
            ],
        ]);
        $this->assertTrue($res['has_merged_cells']);
    }

    public function testPostRestoreMigratorNoOpsWithoutFlagFile(): void
    {
        $flag = PostRestoreMigrator::flagPath();
        if (is_file($flag)) {
            @unlink($flag);
        }
        $this->assertFalse(PostRestoreMigrator::runIfPending());
    }
}
