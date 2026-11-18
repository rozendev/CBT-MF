<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\SebService;

class SebController extends BaseController
{
    /**
     * Unduh / luncurkan konfigurasi `.seb` global sekolah (publik agar aplikasi SEB
     * iOS/Desktop dapat mengambil berkas saat dibuka via skema `sebs://`).
     *
     * GET|HEAD /seb/config.seb
     */
    public function config()
    {
        return $this->renderConfigResponse(0, 'cbt-exam.seb');
    }

    /**
     * Automatic Client Configuration untuk Safe Exam Browser iPhone/iPad
     * ketika siswa hanya bisa mengetik URL/domain institusi tanpa path.
     *
     * GET|HEAD /safeexambrowser/SEBClientSettings.seb
     * GET|HEAD /.well-known/SEBClientSettings.seb
     */
    public function clientSettings()
    {
        return $this->renderConfigResponse(1, 'SEBClientSettings.seb');
    }

    private function renderConfigResponse(int $configPurpose, string $filename)
    {
        if (!SebService::isEnabled()) {
            return $this->response->setStatusCode(404)->setBody('Dukungan Safe Exam Browser belum diaktifkan.');
        }

        $config = SebService::buildConfigArray(null, null, null, null, $configPurpose);
        $xml    = SebService::toPlistXml($config);

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', 'application/seb; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Cache-Control', 'private, no-store, max-age=0')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody($xml);
    }

    /**
     * Verifikasi hash ConfigKey dari SEB JS API (`SafeExamBrowser.security.updateKeys`)
     * dan ikat status terverifikasi ke sesi + Redis.
     *
     * POST /api/seb/verify
     */
    public function verify()
    {
        $userId = (int) session('user_id');
        if ($userId <= 0) {
            return $this->response->setStatusCode(401)->setJSON([
                'status'  => 'error',
                'message' => 'Silakan login terlebih dahulu.',
            ]);
        }

        if (!SebService::isEnabled()) {
            return $this->response->setStatusCode(404)->setJSON([
                'status'  => 'error',
                'message' => 'Dukungan Safe Exam Browser belum diaktifkan.',
            ]);
        }

        $url  = (string) ($this->request->getPost('url') ?? $this->request->getPost('seb_url') ?? '');
        $hash = (string) ($this->request->getPost('config_key_hash') ?? $this->request->getPost('seb_ck_hash') ?? '');

        if ($url === '' || $hash === '') {
            $json = null;
            try {
                if (str_contains($this->request->getHeaderLine('Content-Type'), 'application/json')) {
                    $json = $this->request->getJSON(true);
                }
            } catch (\Throwable $e) {
                $json = null;
            }
            if (is_array($json)) {
                if ($url === '' && isset($json['url']) && is_string($json['url'])) {
                    $url = $json['url'];
                }
                if ($hash === '' && isset($json['config_key_hash']) && is_string($json['config_key_hash'])) {
                    $hash = $json['config_key_hash'];
                }
            }
        }

        if (!SebService::verifyPayloadOrHeader($this->request, null, $url, $hash)) {
            SebService::logVerificationFailure('api/seb/verify', $userId, $this->request, $url, $hash);
            $reason = SebService::denyAuditReason($this->request, null, $userId);
            if (
                $reason === 'seb_unverified'
                && SebService::isSebRequest($this->request)
                && $url !== ''
                && $hash !== ''
                && preg_match('/^[a-f0-9]{64}$/i', trim($hash)) === 1
                && SebService::isUrlAllowedForVerification($url, $this->request)
            ) {
                $reason = 'seb_config_mismatch';
            }

            return $this->response->setStatusCode(403)->setJSON([
                'status'             => 'error',
                'reason'             => $reason,
                'message'            => SebService::messageForBlockedRequest($this->request, null, $reason),
                'config_fingerprint' => SebService::getConfigKeyFingerprint(),
                'csrf_name'          => csrf_token(),
                'csrf_token'         => csrf_hash(),
            ]);
        }

        $loginToken  = session('login_token');
        $matchedKey  = SebService::resolveMatchingConfigKey($this->request, $url, $hash);
        SebService::markSessionVerified(
            $userId,
            is_string($loginToken) ? $loginToken : null,
            $this->request,
            null,
            null,
            $matchedKey
        );

        return $this->response->setJSON([
            'status'             => 'success',
            'verified'           => true,
            'config_fingerprint' => SebService::getConfigKeyFingerprint(),
            'csrf_name'          => csrf_token(),
            'csrf_token'         => csrf_hash(),
        ]);
    }

    /**
     * Halaman penutup `quitURL` setelah ujian selesai (diakses bertoken acak).
     *
     * GET /seb/quit/(:segment)
     */
    public function quit(string $token = '')
    {
        if (!SebService::isEnabled()) {
            return $this->response->setStatusCode(404)->setBody('Not Found');
        }

        $expected = SebService::getOrCreateQuitToken();
        if ($token === '' || !hash_equals($expected, strtolower(trim($token)))) {
            return $this->response->setStatusCode(404)->setBody('Not Found');
        }

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', 'text/html; charset=UTF-8')
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody('<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sesi SEB Selesai</title></head><body style="font-family:system-ui,-apple-system,sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;background:#f8fafc;color:#0f172a;text-align:center;padding:24px;"><div><h2 style="margin-bottom:8px;">Sesi Ujian Selesai</h2><p style="color:#475569;margin:0;">Anda dapat menutup Safe Exam Browser sekarang.</p></div></body></html>');
    }
}
