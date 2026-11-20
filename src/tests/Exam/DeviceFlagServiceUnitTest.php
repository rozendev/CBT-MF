<?php

namespace Tests\Exam;

use App\Libraries\DeviceFlagService;
use PHPUnit\Framework\TestCase;

final class DeviceFlagServiceUnitTest extends TestCase
{
    public function testIphoneUserAgentValidationAndSpoofRejection(): void
    {
        $this->assertTrue(DeviceFlagService::isIphoneUserAgent(
            'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1'
        ));
        $this->assertTrue(DeviceFlagService::isIphoneUserAgent(
            'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/125.0.0.0 Mobile/15E148 Safari/604.1'
        ));
        $this->assertTrue(DeviceFlagService::isIphoneUserAgent(
            'Mozilla/5.0 (iPod touch; CPU iPhone OS 15_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/15.0 Mobile/15E148 Safari/604.1'
        ));

        $this->assertFalse(DeviceFlagService::isIphoneUserAgent(''));
        $this->assertFalse(DeviceFlagService::isIphoneUserAgent(
            'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/125.0.0.0 Mobile Safari/537.36'
        ));
        $this->assertFalse(DeviceFlagService::isIphoneUserAgent(
            'Mozilla/5.0 (Linux; Android 13; iPhone) AppleWebKit/537.36 Chrome/120.0.0.0 Mobile Safari/537.36'
        ));
        $this->assertTrue(DeviceFlagService::isIphoneUserAgent(
            'Mozilla/5.0 (iPad; CPU OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1'
        ));
        $this->assertFalse(DeviceFlagService::isIphoneUserAgent(
            'Mozilla/5.0 (Linux; Android 13; iPad) AppleWebKit/537.36 Chrome/120.0.0.0 Mobile Safari/537.36'
        ));
        $this->assertFalse(DeviceFlagService::isIphoneUserAgent(
            'Mozilla/5.0 (Windows Phone 10.0; Android 6.0; like iPhone OS) AppleWebKit/537.36'
        ));
        $this->assertFalse(DeviceFlagService::isIphoneUserAgent(
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Safari/605.1.15'
        ));
    }

    public function testAccessModeVocabularyAndResolver(): void
    {
        $this->assertSame(
            ['kiosk_native', 'seb_verified', 'iphone_safari_fallback', 'web_standard'],
            DeviceFlagService::ACCESS_MODES
        );
        $this->assertSame('seb_verified', DeviceFlagService::resolveAccessMode('seb', false));
        $this->assertSame('iphone_safari_fallback', DeviceFlagService::resolveAccessMode('iphone', true));
        $this->assertSame('kiosk_native', DeviceFlagService::resolveAccessMode('kiosk', false));
        $this->assertSame('web_standard', DeviceFlagService::resolveAccessMode('desktop', false));
    }

    public function testNormalizeFullscreenStatusAllowsOnlySpecEnum(): void
    {
        $this->assertSame('active', DeviceFlagService::normalizeFullscreenStatus(' ACTIVE '));
        $this->assertSame('denied', DeviceFlagService::normalizeFullscreenStatus('denied'));
        $this->assertSame('unsupported', DeviceFlagService::normalizeFullscreenStatus('unsupported'));
        $this->assertSame('exited', DeviceFlagService::normalizeFullscreenStatus('exited'));

        $this->assertNull(DeviceFlagService::normalizeFullscreenStatus(''));
        $this->assertNull(DeviceFlagService::normalizeFullscreenStatus(null));
        $this->assertNull(DeviceFlagService::normalizeFullscreenStatus('bypassed'));
    }
}
