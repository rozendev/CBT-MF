<?php

namespace App\Controllers\Student;

use App\Controllers\BaseController;
use App\Libraries\DeviceFlagService;
use App\Libraries\ExamService;
use App\Libraries\KioskPresence;
use App\Libraries\SebService;
use App\Models\TestAttemptModel;
use App\Models\TestModel;

/**
 * Serves static exam shells only to authenticated and authorized users.
 * When running behind Nginx, delegates physical file delivery via X-Accel-Redirect
 * to the internal `/_internal_static/` location so unauthenticated direct fetches
 * on `/static/*` are always blocked.
 */
class StaticAssetController extends BaseController
{
    public function serve(string ...$segments)
    {
        $userId = (int) session('user_id');
        if (!$userId) {
            if ($this->request->isAJAX()) {
                return $this->response->setStatusCode(401)->setJSON(['status' => 'error', 'message' => 'Silakan login terlebih dahulu.']);
            }
            return redirect()->to('/login')->with('error', 'Silakan login terlebih dahulu.');
        }

        if ($segments === []) {
            return $this->response->setStatusCode(404)->setBody('Not Found');
        }

        foreach ($segments as $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..' || str_contains($seg, '\\') || str_contains($seg, "\0")) {
                return $this->response->setStatusCode(404)->setBody('Not Found');
            }
        }

        $relSuffix    = implode('/', $segments);
        $relativePath = 'static/' . $relSuffix;
        $staticBase   = realpath(FCPATH . 'static');
        if ($staticBase === false) {
            return $this->response->setStatusCode(404)->setBody('Not Found');
        }

        $resolvedFile = realpath($staticBase . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relSuffix));
        if (
            $resolvedFile === false
            || !str_starts_with($resolvedFile, $staticBase . DIRECTORY_SEPARATOR)
            || !is_file($resolvedFile)
        ) {
            return $this->response->setStatusCode(404)->setBody('Not Found');
        }

        $testModel = new TestModel();
        $test      = $testModel->where('static_page_path', $relativePath)->first();
        if (!$test) {
            return $this->response->setStatusCode(404)->setBody('Ujian statis tidak ditemukan atau telah dihapus.');
        }

        $role = (string) session('role');
        if ($role !== 'admin') {
            if ($role === 'guru' && (int) ($test->user_id ?? 0) !== $userId) {
                return $this->response->setStatusCode(403)->setBody('Anda tidak memiliki akses ke halaman ujian ini.');
            }

            if ($role !== 'guru') {
                $isKioskReq      = KioskPresence::isRequired($test);
                $isVerifiedSeb   = SebService::isVerifiedRequest($this->request, $userId);
                $isIphoneAllowed = !$isVerifiedSeb && DeviceFlagService::isIphoneBrowserAllowedForKiosk($this->request);

                if ($isKioskReq && !$isVerifiedSeb && !$isIphoneAllowed) {
                    $reason = SebService::denyAuditReason($this->request);
                    KioskPresence::audit((int) $test->id, $userId, $reason, 'static/' . $relSuffix);
                    $redirect = redirect()->to('/student/dashboard')->with('error', SebService::messageForBlockedRequest($this->request));
                    if (SebService::shouldOfferLaunch($this->request)) {
                        $redirect = $redirect->with('show_seb_launch', true);
                    }
                    return $redirect;
                }

                $attemptModel = new TestAttemptModel();
                $attempt      = $attemptModel->getActiveAttemptCached((int) $test->id, $userId);
                $auth         = (new ExamService())->authorizeTestAccess(
                    $test,
                    $userId,
                    $this->request->getIPAddress(),
                    $attempt,
                    $attempt !== null,
                    false
                );
                if (!$auth['ok']) {
                    return redirect()->to('/student/dashboard')->with('error', $auth['message']);
                }

                if ($isKioskReq && $isVerifiedSeb) {
                    DeviceFlagService::recordSebEntry(
                        (int) $test->id,
                        $userId,
                        'static/' . $relSuffix,
                        $attempt ? (int) $attempt->id : null,
                        $this->request
                    );
                } elseif ($isKioskReq && $isIphoneAllowed) {
                    DeviceFlagService::recordIphoneBypass(
                        (int) $test->id,
                        $userId,
                        'static/' . $relSuffix,
                        $attempt ? (int) $attempt->id : null,
                        $this->request
                    );
                } elseif ($isVerifiedSeb || DeviceFlagService::isIphoneBrowser($this->request)) {
                    DeviceFlagService::recordInitialDeviceHint(
                        (int) $test->id,
                        $userId,
                        'static/' . $relSuffix,
                        $attempt ? (int) $attempt->id : null,
                        false,
                        $this->request
                    );
                }
            }
        }

        $this->response
            ->setHeader('Content-Type', 'text/html; charset=UTF-8')
            ->setHeader('Cache-Control', 'private, no-store')
            ->setHeader('X-Frame-Options', 'SAMEORIGIN')
            ->setHeader('X-Content-Type-Options', 'nosniff');

        $serverSoftware = strtolower((string) ($this->request->getServer('SERVER_SOFTWARE') ?? ''));
        if (str_contains($serverSoftware, 'nginx')) {
            return $this->response
                ->setStatusCode(200)
                ->setHeader('X-Accel-Redirect', '/_internal_static/' . $relSuffix)
                ->setBody('');
        }

        $contents = file_get_contents($resolvedFile);
        if ($contents === false) {
            return $this->response->setStatusCode(404)->setBody('Not Found');
        }

        return $this->response->setStatusCode(200)->setBody($contents);
    }
}
