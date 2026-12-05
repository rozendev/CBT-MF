<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();

        if (!$session->get('logged_in')) {
            if (\App\Libraries\Protobuf\ProtoHttp::wantsProtobuf($request) || strpos($request->getPath(), 'api/') === 0) {
                return \App\Libraries\Protobuf\ProtoHttp::error(
                    service('response'),
                    ['status' => 'error', 'message' => 'Silakan login terlebih dahulu.'],
                    401
                );
            }
            if ($request->isAJAX()) {
                return service('response')->setStatusCode(401)->setJSON(['status' => 'error', 'message' => 'Silakan login terlebih dahulu.']);
            }
            
            // Store intended URL for post-login redirect
            $session->set('redirect_url', current_url());

            return redirect()->to('/login')
                ->with('error', 'Silakan login terlebih dahulu.');
        }

        // Check if user account is still active
        if (!$session->get('is_active')) {
            $session->destroy();
            if (\App\Libraries\Protobuf\ProtoHttp::wantsProtobuf($request) || strpos($request->getPath(), 'api/') === 0) {
                return \App\Libraries\Protobuf\ProtoHttp::error(
                    service('response'),
                    ['status' => 'error', 'message' => 'Akun Anda telah dinonaktifkan.'],
                    403
                );
            }
            if ($request->isAJAX()) {
                return service('response')->setStatusCode(403)->setJSON(['status' => 'error', 'message' => 'Akun Anda telah dinonaktifkan.']);
            }
            return redirect()->to('/login')
                ->with('error', 'Akun Anda telah dinonaktifkan.');
        }

        // Pembaruan timestamp `active_sessions` ditangani secara ter-throttle (60 detik)
        // di SessionGuardFilter, dan cleanup kedaluwarsa dipusatkan di SyncController::keepAlive()
        // (serta pengecekan kapasitas login di AuthController & QueueController).
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // No post-processing needed
    }
}
