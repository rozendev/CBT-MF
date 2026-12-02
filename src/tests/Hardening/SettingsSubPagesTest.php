<?php

declare(strict_types=1);

namespace Tests\Hardening;

use App\Controllers\Admin\SettingController;
use App\Libraries\AppearanceHelper;
use App\Models\SettingModel;
use CodeIgniter\Cache\Handlers\DummyHandler;
use CodeIgniter\Database\Config as DatabaseConfig;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use Config\Services;
use PHPUnit\Framework\TestCase;

final class SettingsSubPagesTest extends TestCase
{
    private $db;
    private ?string $prevDefaultGroup = null;
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $dbConfig = config('Database');
        $this->prevDefaultGroup = $dbConfig->defaultGroup;
        $dbConfig->tests = [
            'DSN'      => '',
            'hostname' => '',
            'username' => '',
            'password' => '',
            'database' => ':memory:',
            'DBDriver' => 'SQLite3',
            'DBPrefix' => '',
            'pConnect' => false,
            'DBDebug'  => true,
            'charset'  => 'utf8',
            'DBCollat' => '',
            'swapPre'  => '',
            'encrypt'  => false,
            'compress' => false,
            'strictOn' => false,
            'failover' => [],
            'port'     => 3306,
            'foreignKeys' => true,
            'busyTimeout' => 1000,
            'dateFormat'  => [
                'date'     => 'Y-m-d',
                'datetime' => 'Y-m-d H:i:s',
                'time'     => 'H:i:s',
            ],
        ];
        $dbConfig->defaultGroup = 'tests';

        DatabaseConfig::reset();
        $this->db = DatabaseConfig::connect('tests', false);
        // Inject into shared default connection slot
        $ref = new \ReflectionClass(DatabaseConfig::class);
        $prop = $ref->getProperty('instances');
        $prop->setAccessible(true);
        $instances = $prop->getValue();
        $instances['tests'] = $this->db;
        $prop->setValue(null, $instances);

        $this->db->query('CREATE TABLE settings (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            key TEXT UNIQUE NOT NULL,
            value TEXT,
            type TEXT DEFAULT "string",
            "group" TEXT DEFAULT "general",
            description TEXT,
            created_at TEXT,
            updated_at TEXT
        )');

        $this->db->query('CREATE TABLE activity_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NULL,
            action TEXT NOT NULL,
            entity_type TEXT NULL,
            entity_id INTEGER NULL,
            description TEXT NULL,
            ip_address TEXT NULL,
            user_agent TEXT NULL,
            created_at TEXT NULL
        )');

        Services::injectMock('cache', new DummyHandler(config('Cache')));
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->tempFiles = [];

        if ($this->prevDefaultGroup !== null) {
            config('Database')->defaultGroup = $this->prevDefaultGroup;
        }
        DatabaseConfig::reset();
        Services::reset(true);

        parent::tearDown();
    }

    private function dispatchUpdate(?string $section, array $post): Response
    {
        $_POST = $post;
        $uri = new SiteURI(config('App'), $section !== null ? '/admin/settings/' . $section : '/admin/settings/update');
        $request = new IncomingRequest(config('App'), $uri, null, new UserAgent());
        $request->setMethod('post');
        $request->setGlobal('post', $post);
        $response = new Response(config('App'));

        $ctrl = new SettingController();
        $ctrl->initController($request, $response, Services::logger());
        $result = $ctrl->update($section);
        return $result instanceof Response ? $result : $response;
    }

    public function testSectionUpdateIsolatesBooleansIgnoresTimezoneAndLogsAudit(): void
    {
        $model = new SettingModel();
        $model->setValue('anti_cheat_enabled', '1', 'boolean', 'security');
        $model->setValue('default_random_questions', '1', 'boolean', 'exam');
        $model->setValue('timezone', 'Asia/Jakarta', 'string', 'general');
        $model->setValue('app_name', 'Old CBT', 'string', 'general');

        $res = $this->dispatchUpdate('website', [
            'settings' => [
                'app_name' => 'New CBT',
                'timezone' => 'Asia/Jayapura',
            ],
        ]);

        $this->assertStringContainsString('/admin/settings/website', (string) $res->getHeaderLine('Location'));
        $this->assertSame('New CBT', $model->getValue('app_name'));
        // Timezone must remain untouched (read-only)
        $this->assertSame('Asia/Jakarta', $model->getValue('timezone'));
        // Booleans in other sections must remain untouched
        $this->assertTrue((bool) $model->getValue('anti_cheat_enabled'));
        $this->assertTrue((bool) $model->getValue('default_random_questions'));

        $log = $this->db->table('activity_logs')->where('action', 'update_settings')->get()->getRowArray();
        $this->assertNotNull($log);
        $this->assertStringContainsString('(website)', (string) $log['description']);
    }

    public function testExamSectionPreservesFloatScoresAndUpdatesExamBooleansOnly(): void
    {
        $model = new SettingModel();
        $model->setValue('anti_cheat_enabled', '1', 'boolean', 'security');

        $this->dispatchUpdate('exam', [
            'settings' => [
                'default_duration'         => '120',
                'default_passing_grade'    => '72.5',
                'default_score_right'      => '1.5',
                'default_score_wrong'      => '-0.5',
                'default_score_unanswered' => '-0.25',
                'mcma_partial_score'       => '1',
                'default_random_questions' => '1',
                // default_random_answers omitted => should become false
            ],
        ]);

        $this->assertSame(120, $model->getValue('default_duration'));
        $this->assertSame(72.5, $model->getValue('default_passing_grade'));
        $this->assertSame(1.5, $model->getValue('default_score_right'));
        $this->assertSame(-0.5, $model->getValue('default_score_wrong'));
        $this->assertSame(-0.25, $model->getValue('default_score_unanswered'));
        $this->assertTrue($model->getValue('mcma_partial_score'));
        $this->assertTrue($model->getValue('default_random_questions'));
        $this->assertFalse($model->getValue('default_random_answers'));
        // Security toggle unaffected
        $this->assertTrue((bool) $model->getValue('anti_cheat_enabled'));
    }

    public function testRemoveAssetDeletesManagedFileAndClearsSetting(): void
    {
        $uploadsDir = rtrim(FCPATH, '/') . '/uploads';
        if (!is_dir($uploadsDir)) {
            @mkdir($uploadsDir, 0775, true);
        }
        $fname = 'test_logo_' . uniqid('', true) . '.png';
        $fullPath = $uploadsDir . '/' . $fname;
        file_put_contents($fullPath, 'fake-png');
        $this->tempFiles[] = $fullPath;

        $model = new SettingModel();
        $model->setValue('app_logo', 'uploads/' . $fname, 'string', 'logo');

        $this->dispatchUpdate('appearance', [
            'settings'      => ['font_family' => 'Inter'],
            'remove_assets' => ['app_logo' => '1'],
        ]);

        $this->assertFileDoesNotExist($fullPath);
        $this->assertSame('', $model->getValue('app_logo'));
    }

    public function testResetSettingsPreservesKioskGroupDeletesOldUploadsAndLogsAudit(): void
    {
        $uploadsDir = rtrim(FCPATH, '/') . '/uploads';
        if (!is_dir($uploadsDir)) {
            @mkdir($uploadsDir, 0775, true);
        }
        $fname = 'test_bg_' . uniqid('', true) . '.png';
        $fullPath = $uploadsDir . '/' . $fname;
        file_put_contents($fullPath, 'fake-bg');
        $this->tempFiles[] = $fullPath;

        $model = new SettingModel();
        $model->setValue('app_name', 'Custom School', 'string', 'general');
        $model->setValue('login_background', 'uploads/' . $fname, 'string', 'logo');
        $model->setValue('kiosk_exit_password', 'RahasiaKiosk!99', 'string', 'kiosk');
        $model->setValue('seb_enabled', '1', 'boolean', 'kiosk');
        $model->setValue('websocket_url', 'wss://custom.example/ws', 'string', 'system');

        $uri = new SiteURI(config('App'), '/admin/settings/reset');
        $request = new IncomingRequest(config('App'), $uri, null, new UserAgent());
        $request->setMethod('post');
        $response = new Response(config('App'));

        $ctrl = new SettingController();
        $ctrl->initController($request, $response, Services::logger());
        $res = $ctrl->resetSettings();

        $payload = json_decode((string) $res->getBody(), true);
        $this->assertSame('success', $payload['status'] ?? null);
        $this->assertSame('CBT-MF', $model->getValue('app_name'));
        $this->assertSame('', $model->getValue('websocket_url'));
        $this->assertFileDoesNotExist($fullPath);

        // Kiosk/SEB settings MUST be preserved untouched
        $this->assertSame('RahasiaKiosk!99', $model->getValue('kiosk_exit_password'));
        $this->assertTrue((bool) $model->getValue('seb_enabled'));

        $log = $this->db->table('activity_logs')->where('action', 'reset_settings')->get()->getRowArray();
        $this->assertNotNull($log);
    }

    public function testClearCacheReturnsHttp500WhenCacheDriverFails(): void
    {
        $failingCache = new class(config('Cache')) extends DummyHandler {
            public function clean(): bool
            {
                throw new \RuntimeException('Redis cache down');
            }
        };
        Services::injectMock('cache', $failingCache);

        $uri = new SiteURI(config('App'), '/admin/settings/clear-cache');
        $request = new IncomingRequest(config('App'), $uri, null, new UserAgent());
        $request->setMethod('post');
        $response = new Response(config('App'));

        $ctrl = new SettingController();
        $ctrl->initController($request, $response, Services::logger());
        $res = $ctrl->clearCache();

        $this->assertSame(500, $res->getStatusCode());
        $payload = json_decode((string) $res->getBody(), true);
        $this->assertSame('error', $payload['status'] ?? null);
        $this->assertStringContainsString('Redis cache down', (string) ($payload['message'] ?? ''));
    }

    public function testAppearanceUpdateSanitizesColorsFontAndBorderRadius(): void
    {
        $model = new SettingModel();

        $this->dispatchUpdate('appearance', [
            'settings' => [
                'primary_color'   => 'abc',
                'secondary_color' => 'javascript:alert(1)',
                'text_color'      => '#112233',
                'font_family'     => 'Comic Sans MS; background:red',
                'border_radius'   => '999',
            ],
        ]);

        // #abc diekspansi menjadi #aabbcc
        $this->assertSame('#aabbcc', $model->getValue('primary_color'));
        // Nilai ilegal jatuh ke default Ink & Moss
        $this->assertSame(AppearanceHelper::DEFAULT_SECONDARY, $model->getValue('secondary_color'));
        $this->assertSame('#112233', $model->getValue('text_color'));
        $this->assertSame(AppearanceHelper::DEFAULT_FONT, $model->getValue('font_family'));
        // Radius di-clamp ke maksimum 24
        $this->assertSame('24', $model->getValue('border_radius'));

        // Uji clamp batas bawah negatif
        $this->dispatchUpdate('appearance', [
            'settings' => [
                'border_radius' => '-10',
                'font_family'   => 'inter',
            ],
        ]);
        $this->assertSame('0', $model->getValue('border_radius'));
        $this->assertSame('Inter', $model->getValue('font_family'));
    }

    public function testAppearanceHelperPresetsMeetWcagAndGdOptimizesLargeImages(): void
    {
        // Seluruh preset bawaan wajib lolos kontras WCAG AA (>= 4.5:1)
        foreach (AppearanceHelper::presets() as $preset) {
            $textRatio = AppearanceHelper::contrastRatio($preset['text'], $preset['secondary']);
            $btnRatio  = AppearanceHelper::contrastRatio($preset['primary'], '#ffffff');
            $this->assertGreaterThanOrEqual(4.5, $textRatio, "Preset {$preset['id']} kontras teks/latar < 4.5");
            $this->assertGreaterThanOrEqual(4.5, $btnRatio, "Preset {$preset['id']} kontras tombol/putih < 4.5");
        }

        // hexToRgbString selalu aman meski input rusak
        $this->assertSame('14, 138, 107', AppearanceHelper::hexToRgbString('#0e8a6b'));
        $this->assertSame('14, 138, 107', AppearanceHelper::hexToRgbString('not-a-color', '#0e8a6b'));

        // Uji optimasi GD nyata: gambar JPEG 2400x1200 harus di-resize ke maks 1920x960
        if (! function_exists('imagecreatetruecolor') || ! function_exists('imagejpeg')) {
            $this->markTestSkipped('Ekstensi PHP GD JPEG tidak tersedia.');
        }

        $tmpJpg = sys_get_temp_dir() . '/cbt_test_bg_' . uniqid('', true) . '.jpg';
        $this->tempFiles[] = $tmpJpg;
        $img = imagecreatetruecolor(2400, 1200);
        $bg  = imagecolorallocate($img, 14, 138, 107);
        imagefilledrectangle($img, 0, 0, 2400, 1200, $bg);
        imagejpeg($img, $tmpJpg, 100);
        imagedestroy($img);

        $res = AppearanceHelper::optimizeUploadedImage($tmpJpg, 1920, 82);
        $this->assertTrue($res['optimized']);
        $this->assertSame(1920, $res['width']);
        $this->assertSame(960, $res['height']);

        $afterInfo = getimagesize($tmpJpg);
        $this->assertSame(1920, $afterInfo[0]);
        $this->assertSame(960, $afterInfo[1]);

        // Uji optimasi GD PNG transparan untuk logo (1024x1024 -> 512x512)
        if (function_exists('imagepng')) {
            $tmpPng = sys_get_temp_dir() . '/cbt_test_logo_' . uniqid('', true) . '.png';
            $this->tempFiles[] = $tmpPng;
            $logo = imagecreatetruecolor(1024, 1024);
            imagealphablending($logo, false);
            imagesavealpha($logo, true);
            $trans = imagecolorallocatealpha($logo, 0, 0, 0, 127);
            imagefilledrectangle($logo, 0, 0, 1024, 1024, $trans);
            imagepng($logo, $tmpPng);
            imagedestroy($logo);

            $logoRes = AppearanceHelper::optimizeUploadedImage($tmpPng, 512, 84);
            $this->assertTrue($logoRes['optimized']);
            $this->assertSame(512, $logoRes['width']);
            $this->assertSame(512, $logoRes['height']);
        }
    }
}
