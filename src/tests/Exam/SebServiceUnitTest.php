<?php

namespace Tests\Exam;

use App\Libraries\SebService;
use PHPUnit\Framework\TestCase;

final class SebServiceUnitTest extends TestCase
{
    public function testConfigKeyStripsOriginatorAndEmptyDictsAndSortsCaseInsensitive(): void
    {
        $base = [
            'startURL'          => 'https://cbt.example.test/login',
            'allowQuit'         => true,
            'URLFilterEnable'   => false,
            'emptyDict'         => ['nestedEmpty' => []],
            'originatorVersion' => 'SEB_iOS_3.7.1_1234',
        ];

        $withoutMeta = [
            'allowQuit'       => true,
            'startURL'        => 'https://cbt.example.test/login',
            'URLFilterEnable' => false,
        ];

        $this->assertSame(
            SebService::computeConfigKey($withoutMeta),
            SebService::computeConfigKey($base)
        );

        // Case-insensitive sort: allowQuit < startURL < URLFilterEnable
        $expectedJson = '{"allowQuit":true,"startURL":"https://cbt.example.test/login","URLFilterEnable":false}';
        $this->assertSame(hash('sha256', $expectedJson), SebService::computeConfigKey($base));
    }

    public function testPlistXmlRendersValidTypesAndEscapesSpecialChars(): void
    {
        $xml = SebService::toPlistXml([
            'startURL'         => 'https://cbt.example.test/login?a=1&b=2',
            'mobileEnableASAM' => true,
            'allowDictation'   => false,
            'browserViewMode'  => 0,
        ]);

        $this->assertStringContainsString('<plist version="1.0">', $xml);
        $this->assertStringContainsString('<key>mobileEnableASAM</key>', $xml);
        $this->assertStringContainsString('<true/>', $xml);
        $this->assertStringContainsString('<false/>', $xml);
        $this->assertStringContainsString('<integer>0</integer>', $xml);
        $this->assertStringContainsString('https://cbt.example.test/login?a=1&amp;b=2', $xml);
    }

    public function testSebUserAgentAndLaunchUrls(): void
    {
        $this->assertTrue(SebService::isSebUserAgent(
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Version/18.3 Safari/605.1.15 SEB/3.7.1'
        ));
        $this->assertFalse(SebService::isSebUserAgent(
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 Version/18.3 Mobile/15E148 Safari/604.1'
        ));
        $this->assertFalse(SebService::isSebUserAgent(
            'Dalvik/2.1.0 (Linux; U; Android 14) SEB/3.7.1'
        ));

        $this->assertSame('sebs://cbt.example.test/seb/config.seb', SebService::launchUrl('https://cbt.example.test/'));
        $this->assertSame('seb://192.168.1.10:8080/seb/config.seb', SebService::launchUrl('http://192.168.1.10:8080/'));
    }

    public function testVerifyUrlConfigKeyHashRejectsForeignHostAndFragments(): void
    {
        $ck  = hash('sha256', 'canonical-test');
        $url = 'http://localhost:8080/login?x=1';
        $okHash = hash('sha256', $url . $ck);

        $this->assertTrue(SebService::verifyUrlConfigKeyHash($url . '#section', $okHash, $ck));
        $this->assertFalse(SebService::verifyUrlConfigKeyHash('https://evil.example/login?x=1', hash('sha256', 'https://evil.example/login?x=1' . $ck), $ck));
        $this->assertFalse(SebService::verifyUrlConfigKeyHash($url, str_repeat('a', 64), $ck));
        $this->assertFalse(SebService::verifyUrlConfigKeyHash($url, 'not-a-hash', $ck));

        $allowedUrl = rtrim(SebService::baseUrl(), '/') . '/login';
        $this->assertTrue(SebService::isUrlAllowedForVerification($allowedUrl));
        $this->assertFalse(SebService::isUrlAllowedForVerification('https://evil.example/login'));
    }

    public function testClientStatesAndFingerprintHelpers(): void
    {
        $this->assertContains('seb_config_mismatch', SebService::CLIENT_STATES);
        $this->assertContains('seb_unverified', SebService::CLIENT_STATES);
        $this->assertContains('iphone_safari_fallback', SebService::CLIENT_STATES);

        $fp = SebService::getConfigKeyFingerprint(null);
        $this->assertMatchesRegularExpression('/^[A-F0-9]{8}-[A-F0-9]{8}$/', $fp);
    }
}
