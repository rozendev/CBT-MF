<?php
/** Isolated bundle build: real builder/templates/assets, fixture settings, no database or live output. */
namespace CodeIgniter\CLI {
    class CLI {
        public static function write(string $message, ?string $color = null): void { fwrite(STDERR, $message . "\n"); }
    }
}
namespace App\Models {
    class SettingModel {
        public function getValue(string $key, mixed $fallback = null): mixed {
            return ['app_name' => 'Madrasah Nusantara', 'app_description' => 'Asesmen semester ganjil'][$key] ?? $fallback;
        }
    }
}
namespace App\Libraries {
    class WebSocketUrl { public static function resolve(): string { return ''; } }
}
namespace {
    $source = dirname(__DIR__, 2);
    $target = $argv[1] ?? '';
    if ($target === '' || file_exists($target)) {
        throw new \RuntimeException('Pass a new, isolated output directory. Existing directories are never overwritten.');
    }
    mkdir($target, 0755, true);
    define('FCPATH', realpath($target) . DIRECTORY_SEPARATOR);
    foreach (['assets', 'vendor', 'js'] as $directory) {
        symlink($source . '/public/' . $directory, FCPATH . $directory);
    }
    function base_url(): string { return getenv('BUNDLE_TEST_BASE_URL') ?: 'http://127.0.0.1:18947'; }
    function esc(mixed $value, string $context = 'html'): string {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
    function view(string $name, array $data = []): string {
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            include dirname(__DIR__, 2) . '/app/Views/' . $name . '.php';
            return ob_get_clean();
        } catch (\Throwable $error) {
            ob_end_clean();
            throw $error;
        }
    }
    require $source . '/app/Libraries/UiBundleBuilder.php';
    $result = (new \App\Libraries\UiBundleBuilder())->build();
    $zip = new \ZipArchive();
    if ($zip->open($result['path'] . '/ui-bundle.zip') !== true) throw new \RuntimeException('ZIP cannot be opened.');
    $manifest = json_decode($zip->getFromName('manifest.json'), true, 512, JSON_THROW_ON_ERROR);
    foreach ($manifest['files'] as $name => $hash) {
        $content = $zip->getFromName($name);
        if ($content === false || hash('sha256', $content) !== $hash) throw new \RuntimeException('Missing or invalid ZIP entry: ' . $name);
    }
    foreach (['login', 'dashboard', 'exam', 'results', 'review'] as $page) {
        $html = $zip->getFromName($page . '.html');
        if ($html === false) throw new \RuntimeException('Missing page: ' . $page);
        if (preg_match('/<(?:script|link)\b[^>]*(?:src|href)=["\'](?:https?:)?\/\//i', $html)) {
            throw new \RuntimeException('Bundle shell depends on remote script/style: ' . $page);
        }
        preg_match_all('/(?:src|href)=["\'](assets\/[^"\'?]+)(?:\?[^"\']*)?["\']/', $html, $references);
        foreach ($references[1] as $asset) {
            if (!isset($manifest['files'][$asset])) throw new \RuntimeException('Referenced asset absent from ZIP manifest: ' . $asset);
        }
    }
    if ($manifest['version'] !== hash('sha256', json_encode($manifest['files'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))) {
        throw new \RuntimeException('Bundle version does not match canonical manifest.');
    }
    $zip->close();
    echo json_encode($result + ['verified_files' => count($manifest['files'])], JSON_UNESCAPED_SLASHES) . "\n";
}
