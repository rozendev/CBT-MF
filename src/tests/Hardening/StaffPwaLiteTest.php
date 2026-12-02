<?php

declare(strict_types=1);

namespace Tests\Hardening;

use App\Controllers\PwaController;
use CodeIgniter\Database\Config as DatabaseConfig;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\URI;
use CodeIgniter\HTTP\UserAgent;
use Config\App as AppConfig;
use Config\Filters as FiltersConfig;
use Config\Services;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Verifikasi PWA-Lite khusus Staf (Admin & Pengawas):
 * - Manifest dinamis membaca SettingModel & ikon PNG 192/512 tersedia.
 * - Manifest publik dikecualikan dari sessionguard & multilogin.
 * - Service Worker sw-staff.js murni network-only (0% cache HTML/API/CSRF/siswa).
 * - Isolasi ketat: hanya dimuat di layout Admin & Proctor, 0% di halaman siswa/kiosk.
 */
final class StaffPwaLiteTest extends TestCase
{
    private function readRepoFile(string $relativePath): string
    {
        $fullPath = dirname(ROOTPATH) . '/' . ltrim($relativePath, '/');
        $this->assertFileExists($fullPath);
        return (string) file_get_contents($fullPath);
    }

    public function testStaffManifestReturnsValidDynamicManifestAndHeaders(): void
    {
        $sqliteConn = DatabaseConfig::connect([
            'DBDriver' => 'SQLite3',
            'database' => ':memory:',
            'DBDebug'  => true,
        ], false);
        $sqliteConn->query("CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, `key` TEXT UNIQUE, `value` TEXT, `type` TEXT DEFAULT 'string')");
        $sqliteConn->table('settings')->insertBatch([
            ['key' => 'app_name', 'value' => 'SMK Negeri 1 Uji', 'type' => 'string'],
            ['key' => 'app_description', 'value' => 'Sistem Ujian Sekolah', 'type' => 'string'],
            ['key' => 'primary_color', 'value' => '#126655', 'type' => 'string'],
        ]);

        $cache = Services::cache();
        foreach (['app_name', 'app_description', 'primary_color', 'app_logo'] as $k) {
            $cache->delete("setting_{$k}");
        }

        $dbRef         = new ReflectionClass(DatabaseConfig::class);
        $insProp       = $dbRef->getProperty('instances');
        $prevInstances = $insProp->getValue();
        $dbConfig      = config('Database');
        $prevGroup     = $dbConfig->defaultGroup;

        try {
            $insProp->setValue(null, ['default' => $sqliteConn, 'tests' => $sqliteConn]);
            $dbConfig->defaultGroup = 'default';

            $req = new IncomingRequest(new AppConfig(), new URI('http://localhost/manifest-staff.webmanifest'), null, new UserAgent());
            $req->setMethod('get');
            $res = Services::response(null, false);

            $controller = new PwaController();
            $controller->initController($req, $res, Services::logger());
            $out = $controller->staffManifest();

            $this->assertStringContainsString('application/manifest+json', strtolower($out->getHeaderLine('Content-Type')));
            $this->assertSame('nosniff', strtolower($out->getHeaderLine('X-Content-Type-Options')));

            $data = json_decode((string) $out->getBody(), true);
            $this->assertIsArray($data);
            $this->assertSame('SMK Negeri 1 Uji — Panel Staf', $data['name'] ?? null);
            $this->assertSame('#126655', $data['theme_color'] ?? null);
            $this->assertSame('standalone', $data['display'] ?? null);
            $this->assertSame('/', $data['scope'] ?? null);
            $this->assertNotEmpty($data['icons'] ?? []);

            $sizes = array_column($data['icons'], 'sizes');
            $this->assertContains('192x192', $sizes);
            $this->assertContains('512x512', $sizes);
        } finally {
            foreach (['app_name', 'app_description', 'primary_color', 'app_logo'] as $k) {
                $cache->delete("setting_{$k}");
            }
            $insProp->setValue(null, $prevInstances);
            $dbConfig->defaultGroup = $prevGroup;
            $sqliteConn->close();
        }

        $this->assertFileExists(FCPATH . 'assets/icons/pwa-staff-192.png');
        $this->assertFileExists(FCPATH . 'assets/icons/pwa-staff-512.png');
    }

    public function testManifestIsExemptFromSessionGuardAndMultiLoginFilters(): void
    {
        $filters = new FiltersConfig();
        $before  = $filters->globals['before'] ?? [];

        $this->assertContains('manifest-staff.webmanifest', $before['sessionguard']['except'] ?? []);
        $this->assertContains('manifest-staff.webmanifest', $before['multilogin']['except'] ?? []);
    }

    public function testServiceWorkerIsNetworkOnlyAndIsolatedFromStudentAndApi(): void
    {
        $swRaw = $this->readRepoFile('src/public/sw-staff.js');
        $sw    = (string) preg_replace('#/\*.*?\*/#s', '', $swRaw);

        // Tidak boleh ada cache.put / cache.addAll / caches.open
        $this->assertStringNotContainsString('caches.open', $sw);
        $this->assertStringNotContainsString('.put(', $sw);
        $this->assertStringNotContainsString('.addAll(', $sw);

        // Hanya mencegat mode navigate untuk rute staf
        $this->assertStringContainsString("req.mode !== 'navigate'", $sw);
        $this->assertStringContainsString('/admin', $sw);
        $this->assertStringContainsString('/proctor', $sw);
        $this->assertStringNotContainsString('/student', $sw);
        $this->assertStringNotContainsString('/api/', $sw);
    }

    public function testPwaStaffAssetsAreLoadedOnlyInStaffLayoutsAndNeverInStudentOrKiosk(): void
    {
        foreach ([
            'src/app/Views/layouts/admin.php',
            'src/app/Views/layouts/proctor.php',
        ] as $staffLayout) {
            $src = $this->readRepoFile($staffLayout);
            $this->assertStringContainsString('manifest-staff.webmanifest', $src);
            $this->assertStringContainsString('assets/cbt-pwa-staff.js', $src);
            $this->assertStringContainsString('data-pwa-install-btn', $src);
        }

        foreach ([
            'src/app/Views/layouts/student.php',
            'src/app/Views/student/exam/take.php',
            'src/app/Views/admin/static/static_exam_template.php',
            'src/app/Views/bundle/_head.php',
        ] as $studentView) {
            $src = $this->readRepoFile($studentView);
            $this->assertStringNotContainsString('manifest-staff.webmanifest', $src, "{$studentView} tidak boleh memuat manifest staf.");
            $this->assertStringNotContainsString('cbt-pwa-staff.js', $src, "{$studentView} tidak boleh memuat SW registrasi staf.");
            $this->assertStringNotContainsString('sw-staff.js', $src, "{$studentView} tidak boleh mendaftarkan sw-staff.js.");
        }
    }
}
