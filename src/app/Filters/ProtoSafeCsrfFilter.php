<?php

declare(strict_types=1);

namespace App\Filters;

use App\Libraries\Protobuf\ProtoHttp;
use CodeIgniter\Filters\CSRF;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\Security\Exceptions\SecurityException;

/**
 * Drop-in replacement for CodeIgniter's built-in CSRF filter that preserves
 * raw binary `application/x-protobuf` request bodies.
 *
 * CodeIgniter's Security::removeTokenInRequest() calls parse_str() +
 * http_build_query() on any non-JSON request body, which mangles binary
 * Protobuf bytes (e.g. "\x08\x05" -> "%08%05="). This filter restores the
 * exact raw body immediately after CSRF verification and returns Protobuf
 * ErrorResponse on 403 when the client expects Protobuf.
 */
class ProtoSafeCsrfFilter extends CSRF
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! $request instanceof IncomingRequest) {
            return null;
        }

        if (! ProtoHttp::hasProtobufContentType($request) && ! ProtoHttp::wantsProtobuf($request)) {
            return parent::before($request, $arguments);
        }

        try {
            ProtoHttp::verifyCsrfPreservingBody($request);
        } catch (SecurityException $e) {
            return ProtoHttp::error(
                service('response'),
                [
                    'status'  => 'error',
                    'message' => 'Token keamanan sesi habis (CSRF). Silakan muat ulang halaman.',
                ],
                403
            );
        }

        return null;
    }
}
