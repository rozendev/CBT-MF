<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\TestModel;
use App\Models\SettingModel;

class StaticExamController extends BaseController
{
    protected TestModel $testModel;

    /** @var array{latest_mtime:int, app_hash:string, css_hash:string}|null */
    private static ?array $assetSignatureCache = null;

    public function __construct()
    {
        $this->testModel = new TestModel();
    }

    /**
     * Tanda tangan versi template & aset Sector-2 untuk mendeteksi ujian statis
     * lama yang di-generate sebelum pembaruan aplikasi terbaru.
     *
     * @return array{latest_mtime:int, app_hash:string, css_hash:string}
     */
    public static function currentAssetSignature(): array
    {
        if (self::$assetSignatureCache !== null) {
            return self::$assetSignatureCache;
        }

        $protoPath = FCPATH . 'assets/cbt-proto.js';
        $appPath   = FCPATH . 'assets/exam-app.js';
        $cssPath   = FCPATH . 'assets/exam-app.css';
        $watched   = [
            APPPATH . 'Views/admin/static/static_exam_template.php',
            $protoPath,
            $appPath,
            $cssPath,
            FCPATH . 'assets/css/outfit.css',
        ];

        $latestMtime = 0;
        foreach ($watched as $path) {
            if (is_file($path)) {
                $mt = (int) (@filemtime($path) ?: 0);
                if ($mt > $latestMtime) {
                    $latestMtime = $mt;
                }
            }
        }

        self::$assetSignatureCache = [
            'latest_mtime' => $latestMtime,
            'proto_hash'   => is_file($protoPath) ? substr((string) hash_file('sha256', $protoPath), 0, 12) : 'dev',
            'app_hash'     => is_file($appPath) ? substr((string) hash_file('sha256', $appPath), 0, 12) : 'dev',
            'css_hash'     => is_file($cssPath) ? substr((string) hash_file('sha256', $cssPath), 0, 12) : 'dev',
        ];

        return self::$assetSignatureCache;
    }

    /**
     * Apakah ujian Mode Statis ini masih memakai berkas HTML yang dibuat sebelum
     * pembaruan template/aset terbaru (sehingga perlu Update HTML / Regenerate).
     */
    public static function isStaticExamOutdated(object $test): bool
    {
        if (($test->exam_mode ?? 'normal') !== 'static') {
            return false;
        }

        $relPath = trim((string) ($test->static_page_path ?? ''));
        $genAt   = trim((string) ($test->static_generated_at ?? ''));
        if ($relPath === '' || $genAt === '') {
            return true;
        }

        $staticRoot = realpath(FCPATH . 'static');
        $fullPath   = realpath(FCPATH . ltrim($relPath, '/'));
        if ($staticRoot === false || $fullPath === false || !str_starts_with($fullPath, $staticRoot . DIRECTORY_SEPARATOR) || !is_file($fullPath)) {
            return true;
        }

        $sig   = self::currentAssetSignature();
        $genTs = strtotime($genAt);
        if ($genTs === false || ($sig['latest_mtime'] > 0 && $genTs < $sig['latest_mtime'])) {
            return true;
        }

        $html = @file_get_contents($fullPath);
        if (!is_string($html) || $html === '') {
            return true;
        }

        if ($sig['proto_hash'] !== 'dev' && !str_contains($html, 'cbt-proto.js?v=' . $sig['proto_hash'])) {
            return true;
        }
        if ($sig['app_hash'] !== 'dev' && !str_contains($html, 'exam-app.js?v=' . $sig['app_hash'])) {
            return true;
        }
        if ($sig['css_hash'] !== 'dev' && !str_contains($html, 'exam-app.css?v=' . $sig['css_hash'])) {
            return true;
        }
        if (!str_contains($html, 'outfit.css?v=2')) {
            return true;
        }

        return false;
    }

    /**
     * Generate static HTML page for a test
     * POST /admin/tests/static/generate/{testId}
     */
    public function generate($testId)
    {
        $test = $this->testModel->find($testId);
        if (!$test) {
            return redirect()->back()->with('error', 'Ujian tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/tests', 'Anda tidak memiliki akses ke ujian ini.');
        }

        // Load settings for anti-cheat config
        $settingModel = new SettingModel();
        $antiCheat = [
            'enabled' => (bool)$settingModel->getValue('anti_cheat_enabled', false),
            'auto_submit_on_cheat' => (bool)($test->auto_submit_on_cheat ?? false),
            'max_strikes' => (int)$settingModel->getValue('max_cheat_strikes', 2),
            'suspend_timer' => (int)$settingModel->getValue('suspend_timer_seconds', 30),
            'title' => $settingModel->getValue('anti_cheat_title', '⚠️ Peringatan Kecurangan!'),
            'message' => $settingModel->getValue('anti_cheat_message', 'Sistem mendeteksi Anda meninggalkan halaman ujian.'),
            'logo' => $settingModel->getValue('anti_cheat_logo', ''),
        ];

        // Determine the base URL for API calls
        $baseUrl = rtrim(base_url(), '/');

        // Keamanan (A2): Jangan sematkan soal/opsi jawaban ke file HTML statis publik.
        // Soal dan opsi dimuat per-attempt secara dinamis via POST /api/exam/init
        // setelah user terautentikasi dan lolos gerbang otorisasi ujian.
        $settingModel = new \App\Models\SettingModel();

        // Sector 2 assets (exam-app.js/css): versi = content hash, sehingga
        // cache immutable 1 tahun aman — URL berubah hanya saat isi berubah.
        $assetVersion = [];
        foreach (['proto' => 'assets/cbt-proto.js', 'app' => 'assets/exam-app.js', 'css' => 'assets/exam-app.css'] as $key => $relPath) {
            $absPath = FCPATH . $relPath;
            $assetVersion[$key] = file_exists($absPath) ? substr(hash_file('sha256', $absPath), 0, 12) : 'dev';
        }

        // Render shell template statis tanpa muatan soal/jawaban sensitif
        $html = view('admin/static/static_exam_template', [
            'test' => $test,
            'antiCheat' => $antiCheat,
            'apiBaseUrl' => $baseUrl,
            'questionsData' => [],
            'answersData' => [],
            'generatedAt' => time(),
            'wsUrl' => \App\Libraries\WebSocketUrl::resolve($settingModel),
            'assetVersion' => $assetVersion,
        ]);

        // Create output directory
        $dateDir = date('Y-m-d_H-i');
        $outputDir = FCPATH . "static/{$dateDir}/";
        if (!is_dir($outputDir)) {
            mkdir($outputDir, 0775, true);
        }

        // Generate slug from test name
        $slug = url_title($test->name, '-', true);
        $filename = "{$slug}.html";
        $filepath = $outputDir . $filename;

        // Write file
        if (file_put_contents($filepath, $html) === false) {
            return redirect()->back()->with('error', 'Gagal menulis file statis. Periksa izin folder.');
        }

        // Update test record
        $relativePath = "static/{$dateDir}/{$filename}";
        $this->testModel->update($testId, [
            'exam_mode' => 'static',
            'static_page_path' => $relativePath,
            'static_generated_at' => date('Y-m-d H:i:s'),
        ]);

        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                $redis->publish('exam_events', json_encode([
                    'event' => 'sync_mode',
                    'test_id' => (int) $test->id,
                    'exam_mode' => 'static',
                    'static_page_path' => $relativePath
                ]));
            }
        } catch (\Exception $e) {
            log_message('error', 'Redis error publishing sync_mode: ' . $e->getMessage());
        }

        if ($this->request->isAJAX()) {
            return $this->response->setJSON(['status' => 'success', 'message' => "Halaman statis berhasil di-generate: /{$relativePath}"]);
        }

        return redirect()->back()->with('success', "Halaman statis berhasil di-generate: /{$relativePath}");
    }

    /**
     * Delete static HTML page
     * POST /admin/tests/static/delete/{testId}
     */
    public function delete($testId)
    {
        $test = $this->testModel->find($testId);
        if (!$test) {
            return redirect()->back()->with('error', 'Ujian tidak ditemukan.');
        }
        if (!$this->canAccessOwnedResource($test->user_id)) {
            return $this->denyOwnershipRedirect('/admin/tests', 'Anda tidak memiliki akses ke ujian ini.');
        }

        if ($test->static_page_path) {
            // Canonicalize and verify directory boundary
            if (!is_dir(FCPATH . 'static')) {
                mkdir(FCPATH . 'static', 0755, true);
            }
            $allowedBase = realpath(FCPATH . 'static');
            $fullPath = FCPATH . $test->static_page_path;
            $safePath = realpath($fullPath);

            if ($safePath && $allowedBase && str_starts_with($safePath, $allowedBase)) {
                if (file_exists($safePath)) {
                    unlink($safePath);
                    
                    // Try to remove empty directory
                    $dir = dirname($safePath);
                    if (is_dir($dir) && count(scandir($dir)) <= 2) {
                        rmdir($dir);
                    }
                }
            } else {
                log_message('error', 'Suspicious static_page_path traversal attempt: ' . $test->static_page_path);
            }
        }

        $this->testModel->update($testId, [
            'exam_mode' => 'normal',
            'static_page_path' => null,
            'static_generated_at' => null,
        ]);

        try {
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                $redis->publish('exam_events', json_encode([
                    'event' => 'sync_mode',
                    'test_id' => (int) $test->id,
                    'exam_mode' => 'normal',
                    'static_page_path' => null
                ]));
            }
        } catch (\Exception $e) {
            log_message('error', 'Redis error publishing sync_mode: ' . $e->getMessage());
        }

        if ($this->request->isAJAX()) {
            return $this->response->setJSON(['status' => 'success', 'message' => 'Halaman statis berhasil dihapus. Mode dikembalikan ke Normal.']);
        }

        return redirect()->back()->with('success', 'Halaman statis berhasil dihapus. Mode dikembalikan ke Normal.');
    }

    /**
     * Extract base64 images from HTML, save to physical assets, and return updated HTML
     */
    private function extractBase64Images($html)
    {
        if (empty($html)) return $html;

        // Find all img tags with data:image src
        return preg_replace_callback('/<img\s+[^>]*src=["\'](data:image\/([^;]+);base64,([^"\']+)?)["\'][^>]*>/i', function($matches) {
            $fullMatch = $matches[0];
            $ext = strtolower($matches[2]); // e.g., png, jpeg
            $allowedImageExts = ['png', 'jpg', 'jpeg', 'gif', 'bmp', 'webp'];
            if (!in_array($ext, $allowedImageExts, true)) {
                return $fullMatch;
            }
            $base64Data = $matches[3];

            // Decode base64
            $imageData = base64_decode($base64Data);
            if ($imageData === false) return $fullMatch;

            // Generate deterministic filename based on content hash to avoid duplicates
            $hash = md5($imageData);
            $filename = "extracted_{$hash}.{$ext}";
            $uploadPath = FCPATH . 'uploads/questions/';
            $filePath = $uploadPath . $filename;

            // Create dir if not exists
            if (!is_dir($uploadPath)) {
                @mkdir($uploadPath, 0755, true);
            }

            // Save file if it doesn't already exist
            if (!file_exists($filePath)) {
                @file_put_contents($filePath, $imageData);
            }

            // Generate new URL (relative to root so it works across hostnames)
            $newUrl = '/uploads/questions/' . $filename;

            // Replace the base64 src with the new URL
            return str_replace($matches[1], $newUrl, $fullMatch);
        }, $html);
    }
}
