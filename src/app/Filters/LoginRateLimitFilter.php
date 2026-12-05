<?php

namespace App\Filters;

use App\Libraries\LoginThrottle;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class LoginRateLimitFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        // Rate limiting hanya berlaku untuk POST /login.
        if (strcasecmp($request->getMethod(), 'post') !== 0) {
            return;
        }

        $ip          = $request->getIPAddress();
        $rawUsername = method_exists($request, 'getPost') ? $request->getPost('username') : null;
        if (!is_string($rawUsername) || trim($rawUsername) === '') {
            $rawUsername = \App\Libraries\Protobuf\ProtoHttp::peekField($request, 'LoginRequest', 'username');
        }
        $username    = is_string($rawUsername) ? trim($rawUsername) : '';
        $wantsProto  = \App\Libraries\Protobuf\ProtoHttp::wantsProtobuf($request);
        $wantsJson   = str_contains($request->getHeaderLine('Accept'), 'application/json')
            || $request->getHeaderLine('X-Requested-With') === 'kiosk-bundle';

        try {
            $max   = LoginThrottle::maxAttempts();
            $count = LoginThrottle::hit($ip);

            $pairBlocked = false;
            if ($username !== '') {
                $pairMax   = LoginThrottle::pairMaxAttempts();
                $pairCount = LoginThrottle::hitPair($ip, $username);
                if ($pairCount !== null && $pairCount > $pairMax) {
                    $pairBlocked = true;
                }
            }

            // Redis tak tersedia (getInstance null) → hit() null → lolos (fail-open).
            if (($count !== null && $count > $max) || $pairBlocked) {
                $msg = 'Terlalu banyak percobaan login. Silakan coba lagi dalam 15 menit.';
                if ($wantsProto) {
                    return \App\Libraries\Protobuf\ProtoHttp::error(
                        service('response'),
                        ['status' => 'error', 'message' => $msg],
                        429
                    );
                }
                if ($wantsJson) {
                    return service('response')->setStatusCode(429)->setJSON([
                        'status'  => 'error',
                        'message' => $msg,
                    ]);
                }
                return redirect()->back()
                    ->withInput()
                    ->with('error', $msg);
            }
        } catch (\Throwable $e) {
            // Keputusan A — FAIL-OPEN: satu blip/beku Redis tak boleh melumpuhkan
            // login. Lockout per-akun (DB) tetap menahan brute force tanpa Redis,
            // dan Cloudflare menahan flood CPU di edge. Cukup catat peringatan.
            log_message('error', 'LoginRateLimitFilter fail-open (Redis error): ' . $e->getMessage());
            return;
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // Do nothing
    }
}
