<?php

namespace App\Controllers;

use CodeIgniter\Controller;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * BaseController provides a convenient place for loading components
 * and performing functions that are needed by all your controllers.
 *
 * Extend this class in any new controllers:
 * ```
 *     class Home extends BaseController
 * ```
 *
 * For security, be sure to declare any new methods as protected or private.
 */
abstract class BaseController extends Controller
{
    /**
     * Be sure to declare properties for any property fetch you initialized.
     * The creation of dynamic property is deprecated in PHP 8.2.
     */

    protected $session;

    /**
     * @return void
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        // Load here all helpers you want to be available in your controllers that extend BaseController.
        // Caution: Do not put the this below the parent::initController() call below.
        // $this->helpers = ['form', 'url'];

        // Caution: Do not edit this line.
        parent::initController($request, $response, $logger);

        // Preload any models, libraries, etc, here.
        $this->session = service('session');
        
        $lang = $this->session->get('lang');
        if ($lang) {
            $request->setLocale($lang);
        }
    }

    /**
     * Apakah aktor saat ini memiliki role guru (terisolasi pada resource milik sendiri).
     */
    protected function isGuruRole(): bool
    {
        return session('role') === 'guru';
    }

    /**
     * ID user yang sedang login.
     */
    protected function actorUserId(): int
    {
        return (int) session('user_id');
    }

    /**
     * Memeriksa kepemilikan resource untuk role guru (role admin selalu diizinkan).
     * Mengembalikan false jika guru tidak memiliki kecocokan user_id (termasuk null/0).
     */
    protected function canAccessOwnedResource($ownerUserId): bool
    {
        if (!$this->isGuruRole()) {
            return true;
        }

        $actorId = $this->actorUserId();

        return $actorId > 0 && (int) $ownerUserId === $actorId;
    }

    /**
     * Respons HTTP 403 JSON untuk endpoint AJAX/API saat akses lintas pemilik ditolak.
     */
    protected function denyOwnershipJson(string $message = 'Anda tidak memiliki akses ke resource ini.')
    {
        return $this->response->setStatusCode(403)->setJSON([
            'status'  => 'error',
            'message' => $message,
        ]);
    }

    /**
     * Tolak akses lintas pemilik dengan 403 JSON (AJAX) atau redirect dengan flash error.
     */
    protected function denyOwnershipRedirect(string $redirectTo, string $message = 'Anda tidak memiliki akses ke resource ini.')
    {
        if ($this->request->isAJAX()) {
            return $this->denyOwnershipJson($message);
        }

        return redirect()->to($redirectTo)->with('error', $message);
    }
}
