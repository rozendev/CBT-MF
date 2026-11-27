<?php

namespace App\Filters;

use App\Libraries\MultiLoginPolicy;
use App\Libraries\RedisClient;
use App\Libraries\StudentIdleSession;
use App\Libraries\WebSocketToken;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class MultiLoginFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (strtoupper($request->getMethod()) === 'OPTIONS') {
            return;
        }

        $session    = session();
        $isLoggedIn = (bool) $session->get('logged_in');
        $isQueued   = (bool) $session->get('is_queued');

        if (!$isLoggedIn && !$isQueued) {
            return;
        }

        // Admin, Guru, dan Proctor bebas multi-login dan tidak dikenai batas idle 30 menit siswa
        $role = $session->get('role');
        if (\App\Libraries\RolePolicy::isExemptFromStudentSessionRules((string) $role)) {
            return;
        }

        // Maintenance mode: block siswa access (termasuk peserta yang sedang berada di /queue)
        try {
            $settingModel = new \App\Models\SettingModel();
            if ($settingModel->getValue('maintenance_mode', false)) {
                return redirect()->to('/maintenance');
            }
        } catch (\Exception $e) {
            // DB unreachable, don't block
        }

        // Peserta dalam antrean belum memegang slot sesi aktif sehingga timer idle 30 menit belum berjalan
        if (!$isLoggedIn) {
            return;
        }

        $multiLoginEnabled = MultiLoginPolicy::isEnabled();
        $userId            = (int) $session->get('user_id');
        $currentToken      = $session->get('login_token');
        $path              = ltrim($request->getPath(), '/');
        $now               = time();
        $rawLastActive     = $session->get('last_active_at');
        $sessionLastActive = is_numeric($rawLastActive) ? (int) $rawLastActive : null;
        $isPassive         = StudentIdleSession::isPassivePath($path);

        if (!is_string($currentToken) || $currentToken === '') {
            return $this->enforceLocalSessionIdle($request, $session, $sessionLastActive, $now, $isPassive);
        }

        $redis    = null;
        $decision = null;
        try {
            $redis = RedisClient::getInstance();
            if ($redis !== null) {
                $clientIdemKey = $request->getHeaderLine('X-Idempotency-Key');
                $decision      = StudentIdleSession::evaluateAndApply(
                    $redis,
                    $userId,
                    $currentToken,
                    $path,
                    $now,
                    $clientIdemKey !== '' ? $clientIdemKey : null,
                    $sessionLastActive
                );
            }
        } catch (\Throwable $e) {
            // Redis gagal: fallback non-destruktif ke timestamp sesi lokal
            log_message('error', 'MultiLoginFilter Redis error: ' . $e->getMessage());
            $decision = null;
        }

        if ($redis === null || !is_array($decision)) {
            return $this->enforceLocalSessionIdle($request, $session, $sessionLastActive, $now, $isPassive);
        }

        $status = $decision['status'] ?? '';
        $reason = (string) ($decision['reason'] ?? '');

        if ($status === StudentIdleSession::STATUS_SUPERSEDED) {
            if ($reason === 'banned') {
                $session->destroy();
                return StudentIdleSession::buildDenyResponse(
                    $request,
                    'Akun Anda telah ditangguhkan/diblokir oleh Admin. Hubungi pengawas ujian.',
                    'banned'
                );
            }

            if ($multiLoginEnabled) {
                $session->destroy();
                return StudentIdleSession::buildDenyResponse(
                    $request,
                    'Akun ini telah digunakan untuk login di perangkat atau browser lain. Sesi Anda diakhiri demi keamanan.',
                    'superseded'
                );
            }

            // Saat multi-login dimatikan admin, sesi lama tetap diizinkan berdampingan
            // namun tetap dikenai batas idle 30 menit miliknya sendiri tanpa mengganggu
            // kunci Redis milik login terbaru.
            return $this->enforceLocalSessionIdle($request, $session, $sessionLastActive, $now, $isPassive);
        }

        if ($status === StudentIdleSession::STATUS_EXPIRED_FIRST) {
            try {
                WebSocketToken::revokeAllForUser($userId, $redis, false);
                $redis->zRem('active_sessions', (string) $userId);
                $redis->publish('exam_events', (string) json_encode([
                    'event'       => 'session_expired',
                    'user_id'     => $userId,
                    'login_token' => $currentToken,
                    'reason'      => 'idle_timeout',
                ], JSON_UNESCAPED_UNICODE));
            } catch (\Throwable $cleanupEx) {
                log_message('warning', 'MultiLoginFilter cleanup error: ' . $cleanupEx->getMessage());
            }

            $session->destroy();
            return StudentIdleSession::buildDenyResponse(
                $request,
                'Sesi Anda telah berakhir karena tidak ada aktivitas selama 30 menit. Silakan login kembali.',
                'idle_timeout'
            );
        }

        if ($status === StudentIdleSession::STATUS_EXPIRED_CACHED) {
            $session->destroy();
            $message = $reason === 'revoked'
                ? 'Sesi Anda telah dihentikan. Silakan login kembali.'
                : 'Sesi Anda telah berakhir karena tidak ada aktivitas selama 30 menit. Silakan login kembali.';

            return StudentIdleSession::buildDenyResponse(
                $request,
                $message,
                $reason !== '' ? $reason : 'idle_timeout'
            );
        }

        if ($status === StudentIdleSession::STATUS_VALID_ACTIVE) {
            $session->set('last_active_at', (int) ($decision['last_active_at'] ?? $now));
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // No post-processing needed
    }

    private function enforceLocalSessionIdle(
        RequestInterface $request,
        object $session,
        ?int $sessionLastActive,
        int $now,
        bool $isPassive
    ): ?ResponseInterface {
        if ($sessionLastActive === null) {
            // Samakan perilaku awal dengan StudentIdleSession agar sesi tanpa timestamp
            // tidak kebal batas idle saat menerima request pasif berulang.
            $session->set('last_active_at', $now);
            return null;
        }

        if (($now - $sessionLastActive) >= StudentIdleSession::IDLE_TTL_SECONDS) {
            $userId       = (int) $session->get('user_id');
            $currentToken = $session->get('login_token');
            if ($userId > 0 && is_string($currentToken) && $currentToken !== '') {
                try {
                    $redis = RedisClient::getInstance();
                    if ($redis !== null) {
                        $redis->publish('exam_events', (string) json_encode([
                            'event'       => 'session_expired',
                            'user_id'     => $userId,
                            'login_token' => $currentToken,
                            'reason'      => 'idle_timeout',
                        ], JSON_UNESCAPED_UNICODE));
                    }
                } catch (\Throwable $e) {
                    log_message('warning', 'MultiLoginFilter local-idle WS notify error: ' . $e->getMessage());
                }
            }

            $session->destroy();
            return StudentIdleSession::buildDenyResponse(
                $request,
                'Sesi Anda telah berakhir karena tidak ada aktivitas selama 30 menit. Silakan login kembali.',
                'idle_timeout'
            );
        }

        if (!$isPassive) {
            $session->set('last_active_at', $now);
        }

        return null;
    }
}
