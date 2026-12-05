<?php

namespace App\Filters;

use App\Libraries\StudentAccessRequestService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class KioskOriginCsrfFilter implements FilterInterface
{
    /**
     * Hanya request dengan Origin persis milik kiosk WebView yang bebas CSRF.
     * Semua request lain (web form, curl, origin asing) tetap wajib token CSRF,
     * kecuali POST auth/access-request pasca-ban/eject yang membawa
     * access_request_token valid (setelah session()->destroy() menghancurkan sesi CSRF).
     */
    private function isKioskOrigin(string $origin): bool
    {
        $kioskOrigin = CorsApiFilter::kioskOrigin();
        return $origin !== '' && $origin === $kioskOrigin;
    }

    private function hasValidAccessRequestToken(RequestInterface $request): bool
    {
        $rawPath = method_exists($request, 'getPath')
            ? $request->getPath()
            : $request->getUri()->getPath();
        $path = trim(ltrim((string) $rawPath, '/'), '/');
        if (str_starts_with($path, 'index.php/')) {
            $path = substr($path, strlen('index.php/'));
        }

        if ($path !== 'auth/access-request' || strtoupper($request->getMethod()) !== 'POST') {
            return false;
        }

        $token     = '';
        $attemptId = 0;

        if (method_exists($request, 'getPost')) {
            $rawToken = $request->getPost('access_request_token');
            if (is_string($rawToken)) {
                $token = trim($rawToken);
            }
            $rawAttempt = $request->getPost('attempt_id');
            if (is_numeric($rawAttempt)) {
                $attemptId = (int) $rawAttempt;
            }
        }

        if ($token === '' && \App\Libraries\Protobuf\ProtoHttp::hasProtobufContentType($request)) {
            try {
                $pb = \App\Libraries\Protobuf\ProtoHttp::decodeRequest($request, 'AccessRequestSubmitRequest');
                if (!empty($pb['access_request_token']) && is_string($pb['access_request_token'])) {
                    $token = trim($pb['access_request_token']);
                }
                if ($attemptId <= 0 && !empty($pb['attempt_id']) && is_numeric($pb['attempt_id'])) {
                    $attemptId = (int) $pb['attempt_id'];
                }
            } catch (\Throwable $e) {
            }
        }

        if ($token === '' && method_exists($request, 'getJSON') && str_contains($request->getHeaderLine('Content-Type'), 'application/json')) {
            try {
                $json = $request->getJSON(true);
                if (is_array($json)) {
                    if (!empty($json['access_request_token']) && is_string($json['access_request_token'])) {
                        $token = trim($json['access_request_token']);
                    }
                    if ($attemptId <= 0 && !empty($json['attempt_id']) && is_numeric($json['attempt_id'])) {
                        $attemptId = (int) $json['attempt_id'];
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        if ($token === '') {
            return false;
        }

        return StudentAccessRequestService::verifyAccessRequestToken($token, $attemptId > 0 ? $attemptId : null) !== null;
    }

    public function before(RequestInterface $request, $arguments = null)
    {
        if (strtoupper($request->getMethod()) === 'OPTIONS') {
            return null;
        }

        $origin = $request->getHeaderLine('Origin');

        if ($this->isKioskOrigin($origin)) {
            return null; // trusted kiosk origin: skip CSRF, CORS allowlist menjaga
        }

        if ($this->hasValidAccessRequestToken($request)) {
            return null; // pasca-ban/eject web request diotorisasi oleh access_request_token + CorsApiFilter + ApiRateLimitFilter
        }

        // Jalur web (Windows) tetap wajib CSRF — pola persis Filter\CSRF bawaan CI4,
        // dengan pemulihan raw body biner agar Security::removeTokenInRequest() tidak
        // mengonversi payload Protobuf menjadi urlencoded via parse_str/http_build_query.
        try {
            \App\Libraries\Protobuf\ProtoHttp::verifyCsrfPreservingBody($request);
        } catch (\CodeIgniter\Security\Exceptions\SecurityException $e) {
            if (\App\Libraries\Protobuf\ProtoHttp::wantsProtobuf($request)) {
                return \App\Libraries\Protobuf\ProtoHttp::error(
                    service('response'),
                    [
                        'status'  => 'error',
                        'message' => 'Token keamanan sesi habis (CSRF). Silakan muat ulang halaman.',
                    ],
                    403
                );
            }
            $wantsJson = (method_exists($request, 'isAJAX') && $request->isAJAX())
                || str_contains($request->getHeaderLine('Accept'), 'application/json');
            if ($wantsJson) {
                return service('response')->setStatusCode(403)->setJSON([
                    'status'  => 'error',
                    'message' => 'Token keamanan sesi habis (CSRF). Silakan muat ulang halaman.',
                ]);
            }
            $security = service('security');
            if ($security->shouldRedirect() && (!method_exists($request, 'isAJAX') || !$request->isAJAX())) {
                return redirect()->back()->with('error', $e->getMessage());
            }
            throw $e;
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}