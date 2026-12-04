<?php

namespace App\Libraries;

/**
 * Authenticated HTTP client for the isolated Python Android APK Builder sidecar.
 *
 * PHP never runs shell commands (`exec`/`proc_open` remain disabled in php.ini).
 * Instead, PHP sends fixed-schema JSON requests signed with HMAC-SHA256 over the
 * internal Docker network (`http://apk_builder:8091`).
 */
class ApkBuilderClient
{
    private string $baseUrl;
    private string $apkRoot;

    public function __construct(?string $baseUrl = null, ?string $apkRoot = null)
    {
        $envUrl        = getenv('APK_BUILDER_URL');
        $resolvedUrl   = $baseUrl ?? (is_string($envUrl) && trim($envUrl) !== '' ? trim($envUrl) : 'http://apk_builder:8091');
        $this->baseUrl = rtrim($resolvedUrl, '/');
        $this->apkRoot = rtrim($apkRoot ?? (WRITEPATH . 'apk'), '/\\');
    }

    public function apkRoot(): string
    {
        return $this->apkRoot;
    }

    public static function buildCanonicalString(int $timestamp, string $method, string $path, string $body): string
    {
        return $timestamp . "\n" . strtoupper($method) . "\n" . $path . "\n" . hash('sha256', $body);
    }

    public static function signRequest(string $secret, int $timestamp, string $method, string $path, string $body): string
    {
        return hash_hmac('sha256', self::buildCanonicalString($timestamp, $method, $path, $body), $secret);
    }

    private function resolveSecret(): string
    {
        $envSecret = getenv('APK_BUILDER_SECRET');
        if (is_string($envSecret) && strlen(trim($envSecret)) >= 32) {
            return trim($envSecret);
        }

        $keyFile = $this->apkRoot . '/.ipc_secret';
        if (is_file($keyFile) && is_readable($keyFile)) {
            $raw = trim((string) @file_get_contents($keyFile));
            if (strlen($raw) >= 32) {
                return $raw;
            }
        }

        throw new \RuntimeException('Layanan APK Builder belum aktif atau kunci IPC belum tersedia. Jalankan container apk_builder.');
    }

    /**
     * @param array<string, mixed>|null $payload
     * @return array{http_code: int, body: array<string, mixed>}
     */
    private function request(string $method, string $path, ?array $payload = null, int $timeoutSeconds = 15): array
    {
        $secret    = $this->resolveSecret();
        $method    = strtoupper($method);
        $body      = $payload !== null ? (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
        $timestamp = time();
        $signature = self::signRequest($secret, $timestamp, $method, $path, $body);

        $ch = curl_init($this->baseUrl . $path);
        if ($ch === false) {
            throw new \RuntimeException('Gagal menginisialisasi koneksi internal ke layanan APK Builder.');
        }

        $headers = [
            'Accept: application/json',
            'X-CBT-Timestamp: ' . $timestamp,
            'X-CBT-Signature: ' . $signature,
        ];
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
        }

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT        => $timeoutSeconds,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $rawResponse = curl_exec($ch);
        $curlErrno   = curl_errno($ch);
        $curlError   = curl_error($ch);
        $httpCode    = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($rawResponse === false || $curlErrno !== 0) {
            throw new \RuntimeException('Layanan APK Builder internal tidak terjangkau: ' . ($curlError ?: 'errno ' . $curlErrno));
        }

        $decoded = json_decode((string) $rawResponse, true);
        if (! is_array($decoded)) {
            throw new \RuntimeException('Respons layanan APK Builder tidak valid (HTTP ' . $httpCode . ').');
        }

        return [
            'http_code' => $httpCode,
            'body'      => $decoded,
        ];
    }

    /** @return array{http_code: int, body: array<string, mixed>} */
    public function status(): array
    {
        return $this->request('GET', '/v1/status', null, 8);
    }

    /** @return array{http_code: int, body: array<string, mixed>} */
    public function startBuild(string $appName, ?string $iconFile = null): array
    {
        $payload = ['app_name' => $appName];
        if ($iconFile !== null && $iconFile !== '') {
            $payload['icon_file'] = $iconFile;
        }

        return $this->request('POST', '/v1/build', $payload, 15);
    }

    /** @return array{http_code: int, body: array<string, mixed>} */
    public function getJob(string $jobId): array
    {
        if (! preg_match('/^[a-f0-9]{32}$/', $jobId)) {
            throw new \InvalidArgumentException('Format job_id tidak valid.');
        }

        return $this->request('GET', '/v1/jobs/' . $jobId, null, 8);
    }
}
