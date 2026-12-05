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
        if (\App\Libraries\Protobuf\ProtoHttp::wantsProtobuf($this->request)) {
            return $this->protoError([
                'status'  => 'error',
                'message' => $message,
            ], 403);
        }

        return $this->response->setStatusCode(403)->setJSON([
            'status'  => 'error',
            'message' => $message,
        ]);
    }

    /**
     * Resolusi scope kepemilikan untuk 4 halaman daftar konten (Modul, Subjek, Bank Soal, Ujian).
     *
     * - Role `guru` selalu terkunci pada `actorUserId()` dan mengabaikan parameter `scope`/`owner_id`.
     * - Role `admin` memakai `scope=mine` sebagai default untuk mencegah information overload.
     * - Jika Admin memilih `owner_id` eksplisit (> 0), otomatis mengaktifkan `scope=all` untuk `owner_id` tersebut.
     *
     * @return array{
     *     is_guru: bool,
     *     scope: string,
     *     owner_filter: ?int,
     *     effective_owner_id: ?int
     * }
     */
    protected function resolveOwnerScope(): array
    {
        if ($this->isGuruRole()) {
            return [
                'is_guru'            => true,
                'scope'              => 'mine',
                'owner_filter'       => null,
                'effective_owner_id' => $this->actorUserId(),
            ];
        }

        $rawScope = strtolower(trim((string) ($this->request->getGet('scope') ?? '')));
        $rawOwner = $this->request->getGet('owner_id');
        $ownerId  = ($rawOwner !== null && $rawOwner !== '' && is_numeric($rawOwner))
            ? (int) $rawOwner
            : null;
        if ($ownerId !== null && $ownerId <= 0) {
            $ownerId = null;
        }

        if ($ownerId !== null) {
            return [
                'is_guru'            => false,
                'scope'              => 'all',
                'owner_filter'       => $ownerId,
                'effective_owner_id' => $ownerId,
            ];
        }

        $scope = ($rawScope === 'all') ? 'all' : 'mine';

        return [
            'is_guru'            => false,
            'scope'              => $scope,
            'owner_filter'       => null,
            'effective_owner_id' => $scope === 'mine' ? $this->actorUserId() : null,
        ];
    }

    /**
     * Apakah filter tab Arsip sedang aktif (`?archived=1`).
     */
    protected function isArchivedFilterActive(): bool
    {
        $raw = strtolower(trim((string) ($this->request->getGet('archived') ?? '')));

        return in_array($raw, ['1', 'true', 'archived'], true);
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

    /**
     * Decode incoming Protobuf (`application/x-protobuf`) request body into an array.
     *
     * @return array<string, mixed>
     */
    protected function protoInput(string $schema = 'GenericEnvelope'): array
    {
        return \App\Libraries\Protobuf\ProtoHttp::decodeRequest($this->request, $schema);
    }

    /**
     * Encode and return a binary Protobuf (`application/x-protobuf`) HTTP response.
     */
    protected function protoResponse(string $schema, array $payload, int $statusCode = 200): \CodeIgniter\HTTP\ResponseInterface
    {
        return \App\Libraries\Protobuf\ProtoHttp::response($this->response, $schema, $payload, $statusCode);
    }

    /**
     * Encode and return a binary Protobuf `ErrorResponse`.
     */
    protected function protoError(array $payload, int $statusCode = 400): \CodeIgniter\HTTP\ResponseInterface
    {
        return \App\Libraries\Protobuf\ProtoHttp::error($this->response, $payload, $statusCode);
    }
}
