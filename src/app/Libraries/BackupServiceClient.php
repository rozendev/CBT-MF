<?php

namespace App\Libraries;

/**
 * Authenticated HTTP client for the isolated Python Backup/Restore sidecar.
 *
 * PHP never runs shell commands (`exec`/`proc_open` remain disabled in php.ini).
 * Instead, PHP sends fixed-schema JSON requests signed with HMAC-SHA256 over the
 * internal Docker network (`http://backup:8090`).
 */
class BackupServiceClient
{
    private string $baseUrl;
    private string $backupRoot;

    public function __construct(?string $baseUrl = null, ?string $backupRoot = null)
    {
        $envUrl           = getenv('BACKUP_SERVICE_URL');
        $resolvedUrl      = $baseUrl ?? (is_string($envUrl) && trim($envUrl) !== '' ? trim($envUrl) : 'http://backup:8090');
        $this->baseUrl    = rtrim($resolvedUrl, '/');
        $this->backupRoot = rtrim($backupRoot ?? (WRITEPATH . 'backups'), '/\\');
    }

    public function backupRoot(): string
    {
        return $this->backupRoot;
    }

    /**
     * Build canonical string signed by both PHP client and Python sidecar.
     */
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
        $envSecret = getenv('BACKUP_SERVICE_SECRET');
        if (is_string($envSecret) && strlen(trim($envSecret)) >= 32) {
            return trim($envSecret);
        }

        $keyFile = $this->backupRoot . '/.ipc_secret';
        if (is_file($keyFile) && is_readable($keyFile)) {
            $raw = trim((string) @file_get_contents($keyFile));
            if (strlen($raw) >= 32) {
                return $raw;
            }
        }

        throw new \RuntimeException('Kunci IPC layanan backup belum tersedia. Pastikan container backup sedang berjalan.');
    }

    /**
     * @param array<string, mixed>|null $payload
     * @return array{http_code: int, body: array<string, mixed>}
     */
    private function request(string $method, string $path, ?array $payload = null, int $timeoutSeconds = 30): array
    {
        $secret    = $this->resolveSecret();
        $method    = strtoupper($method);
        $body      = $payload !== null ? (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
        $timestamp = time();
        $signature = self::signRequest($secret, $timestamp, $method, $path, $body);

        $ch = curl_init($this->baseUrl . $path);
        if ($ch === false) {
            throw new \RuntimeException('Gagal menginisialisasi koneksi internal ke layanan backup.');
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
            CURLOPT_CONNECTTIMEOUT => 5,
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
            throw new \RuntimeException('Layanan backup internal tidak terjangkau: ' . ($curlError ?: 'errno ' . $curlErrno));
        }

        $decoded = json_decode((string) $rawResponse, true);
        if (! is_array($decoded)) {
            throw new \RuntimeException('Respons layanan backup tidak valid (HTTP ' . $httpCode . ').');
        }

        return [
            'http_code' => $httpCode,
            'body'      => $decoded,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function health(): array
    {
        $res = $this->request('GET', '/v1/health', null, 10);
        if ($res['http_code'] !== 200) {
            throw new \RuntimeException((string) ($res['body']['message'] ?? 'Pemeriksaan layanan backup gagal.'));
        }

        return $res['body'];
    }

    /**
     * @return array<string, mixed>
     */
    public function export(string $passphrase): array
    {
        $res = $this->request('POST', '/v1/export', ['passphrase' => $passphrase], 600);
        if ($res['http_code'] !== 200) {
            throw new \RuntimeException((string) ($res['body']['message'] ?? 'Pembuatan cadangan gagal.'));
        }

        return $res['body'];
    }

    /**
     * @return array<string, mixed>
     */
    public function inspect(string $uploadId, string $passphrase): array
    {
        $res = $this->request('POST', '/v1/inspect', [
            'upload_id'  => $uploadId,
            'passphrase' => $passphrase,
        ], 120);

        if ($res['http_code'] !== 200) {
            throw new \RuntimeException((string) ($res['body']['message'] ?? 'Verifikasi berkas cadangan gagal.'));
        }

        return $res['body'];
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function startRestore(array $params): array
    {
        $res = $this->request('POST', '/v1/restore', $params, 30);
        if ($res['http_code'] !== 202 && $res['http_code'] !== 200) {
            throw new \RuntimeException((string) ($res['body']['message'] ?? 'Gagal memulai proses pemulihan.'));
        }

        return $res['body'];
    }

    public function deleteRollback(string $filename): void
    {
        if (! preg_match('/^pre_restore_\d{8}_\d{6}_[a-f0-9]{8}\.cbtbak$/', $filename)) {
            throw new \InvalidArgumentException('Nama berkas snapshot tidak valid.');
        }

        $res = $this->request('DELETE', '/v1/rollback/' . rawurlencode($filename), null, 15);
        if ($res['http_code'] !== 200) {
            throw new \RuntimeException((string) ($res['body']['message'] ?? 'Gagal menghapus snapshot.'));
        }
    }
}
