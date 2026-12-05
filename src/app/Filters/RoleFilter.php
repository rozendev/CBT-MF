<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class RoleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session    = session();
        $wantsProto = \App\Libraries\Protobuf\ProtoHttp::wantsProtobuf($request);
        $wantsJson  = $request->isAJAX()
            || str_contains($request->getHeaderLine('Accept'), 'application/json');

        if (!$session->get('logged_in')) {
            if ($wantsProto) {
                return \App\Libraries\Protobuf\ProtoHttp::error(
                    service('response'),
                    [
                        'status'  => 'error',
                        'action'  => 'logout',
                        'message' => 'Silakan login terlebih dahulu.',
                    ],
                    401
                );
            }
            if ($wantsJson) {
                return service('response')
                    ->setStatusCode(401)
                    ->setJSON([
                        'status'  => 'error',
                        'action'  => 'logout',
                        'message' => 'Silakan login terlebih dahulu.',
                    ]);
            }

            return redirect()->to('/login')
                ->with('error', 'Silakan login terlebih dahulu.');
        }

        // If no role arguments specified, allow any authenticated user
        if (empty($arguments)) {
            return;
        }

        $userRole = $session->get('role');

        // Jalankan migrasi forward satu-kali pasca-restore begitu Admin masuk pasca-pemulihan
        if ($userRole === \App\Libraries\RolePolicy::ROLE_ADMIN && is_file(\App\Libraries\PostRestoreMigrator::flagPath())) {
            \App\Libraries\PostRestoreMigrator::runIfPending();
        }

        // Check if user's role is in the allowed list
        if (!in_array($userRole, $arguments, true)) {
            if ($wantsProto) {
                return \App\Libraries\Protobuf\ProtoHttp::error(
                    service('response'),
                    [
                        'status'  => 'error',
                        'message' => 'Anda tidak memiliki akses ke halaman ini.',
                    ],
                    403
                );
            }
            if ($wantsJson) {
                return service('response')
                    ->setStatusCode(403)
                    ->setJSON([
                        'status'  => 'error',
                        'message' => 'Anda tidak memiliki akses ke halaman ini.',
                    ]);
            }

            // Return 403 Forbidden
            return service('response')
                ->setStatusCode(403)
                ->setBody(view('errors/html/error_403', [
                    'message' => 'Anda tidak memiliki akses ke halaman ini.',
                ]));
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // No post-processing needed
    }
}
