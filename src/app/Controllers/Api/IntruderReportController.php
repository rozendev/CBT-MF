<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\IntruderReportModel;

class IntruderReportController extends BaseController
{
    protected const MAX_PHOTO_BYTES = 1048576; // 1 MB

    protected const MAX_PHOTOS_PER_IP_PER_DAY = 50;

    protected const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    public function report()
    {
        try {
            try {
                $body = $this->protoInput('IntruderReportRequest');
            } catch (\InvalidArgumentException $e) {
                return $this->protoError(['status' => 'error', 'message' => $e->getMessage()], 415);
            }

            if ($body === []) {
                return $this->protoError(['status' => 'error', 'message' => 'Invalid payload'], 400);
            }

            $token = trim((string) env('INTRUDER_TOKEN', ''));
            if ($token === '') {
                log_message('warning', 'Laporan penyusup ditolak: INTRUDER_TOKEN belum diatur di .env.');

                return $this->protoError(['status' => 'error', 'message' => 'Service unavailable'], 503);
            }

            if (!hash_equals($token, (string) ($body['token'] ?? ''))) {
                return $this->protoError(['status' => 'error', 'message' => 'Forbidden'], 403);
            }

            $photoPath = $this->savePhoto($body['photo'] ?? '');
            if ($photoPath !== null && !$this->withinPhotoQuota()) {
                @unlink(FCPATH . 'uploads/intruder/' . $photoPath);
                return $this->protoError(['status' => 'error', 'message' => 'Melebihi batas laporan harian.'], 429);
            }

            $ip = $this->detectIp();

            (new IntruderReportModel())->record([
                'photo_path'   => $photoPath,
                'latitude'     => $this->validDecimal($body['latitude'] ?? null),
                'longitude'    => $this->validDecimal($body['longitude'] ?? null),
                'accuracy'     => $this->validDecimal($body['accuracy'] ?? null),
                'ip_address'   => $ip,
                'user_agent'   => mb_substr((string) ($body['ua'] ?? $this->request->getUserAgent()), 0, 2000),
                'requested_uri'=> mb_substr((string) ($body['uri'] ?? ''), 0, 500),
                'referer'      => mb_substr((string) ($body['referer'] ?? ''), 0, 500),
                'screen'       => $this->validScreen($body['screen'] ?? null),
                'platform'     => mb_substr((string) ($body['platform'] ?? ''), 0, 100),
            ]);

            return $this->protoResponse('IntruderReportResponse', ['status' => 'ok', 'ok' => true]);
        } catch (\Throwable $e) {
            log_message('error', 'IntruderReport ERROR: ' . $e->getMessage());
            return $this->protoError(['status' => 'error', 'message' => 'Internal error'], 500);
        }
    }

    private function savePhoto($dataUrl): ?string
    {
        if (!is_string($dataUrl) || !str_starts_with($dataUrl, 'data:image/')) {
            return null;
        }

        $comma = strpos($dataUrl, ',');
        if ($comma === false) {
            return null;
        }

        $meta = substr($dataUrl, 5, $comma - 5);
        $mime = strtok($meta, ';');

        if (!isset(self::ALLOWED_MIMES[$mime])) {
            return null;
        }

        $raw = base64_decode(substr($dataUrl, $comma + 1), true);
        if ($raw === false || $raw === '' || strlen($raw) > self::MAX_PHOTO_BYTES) {
            return null;
        }

        $info = @getimagesizefromstring($raw);
        if ($info === false) {
            return null;
        }

        $ext = self::ALLOWED_MIMES[$info['mime']] ?? self::ALLOWED_MIMES[$mime];
        $dir = FCPATH . 'uploads/intruder';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $name = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        file_put_contents($dir . DIRECTORY_SEPARATOR . $name, $raw, LOCK_EX);

        return $name;
    }

    private function detectIp(): string
    {
        return service('request')->getIPAddress();
    }

    private function validDecimal($value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * Resolusi layar hanya boleh berbentuk "LEBARxTINGGI" (lihat halaman
     * honeypot: window.screen.width + 'x' + window.screen.height). Apa pun
     * selain itu dibuang, bukan disimpan apa adanya — nilai ini berasal dari
     * request tanpa autentikasi dan ditampilkan di halaman admin.
     */
    private function validScreen($value): string
    {
        $value = (string) $value;

        return preg_match('/^\d{1,5}x\d{1,5}$/D', $value) === 1 ? $value : '';
    }

    private function withinPhotoQuota(): bool
    {
        try {
            $ip = $this->detectIp();
            $key = 'intruder_photos:' . md5($ip) . ':' . date('Ymd');
            $redis = \App\Libraries\RedisClient::getInstance();
            if ($redis) {
                $count = (int) $redis->incr($key);
                if ($count === 1) {
                    $redis->expire($key, 86400);
                }
                return $count <= self::MAX_PHOTOS_PER_IP_PER_DAY;
            }
        } catch (\Throwable $e) {
            log_message('error', 'IntruderReport quota check error: ' . $e->getMessage());
        }
        return true;
    }
}