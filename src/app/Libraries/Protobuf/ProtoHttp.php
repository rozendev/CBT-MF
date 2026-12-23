<?php

declare(strict_types=1);

namespace App\Libraries\Protobuf;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * CodeIgniter 4 HTTP helper for strict Protobuf-over-HTTP (`application/x-protobuf`).
 */
final class ProtoHttp
{
    public const CONTENT_TYPE = 'application/x-protobuf';

    /**
     * Check whether the client sent or requested Protobuf (`application/x-protobuf`).
     */
    public static function wantsProtobuf(RequestInterface $request): bool
    {
        $accept = strtolower($request->getHeaderLine('Accept'));
        if (str_contains($accept, self::CONTENT_TYPE)) {
            return true;
        }

        $ct = strtolower($request->getHeaderLine('Content-Type'));
        return str_contains($ct, self::CONTENT_TYPE);
    }

    /**
     * Check whether request Content-Type is `application/x-protobuf`.
     */
    public static function hasProtobufContentType(RequestInterface $request): bool
    {
        return str_contains(strtolower($request->getHeaderLine('Content-Type')), self::CONTENT_TYPE);
    }

    /**
     * Decode a Protobuf request body into an associative array.
     *
     * For GET requests (empty body), returns query parameters.
     * For POST/PUT/PATCH requests, requires `application/x-protobuf` (strict mode:
     * no JSON fallback on migrated endpoints) unless the body is empty.
     *
     * @return array<string, mixed>
     * @throws \InvalidArgumentException when Content-Type is not Protobuf or wire bytes are malformed
     */
    public static function decodeRequest(RequestInterface $request, string $schema = 'GenericEnvelope'): array
    {
        $method = strtoupper($request->getMethod());
        $query  = ($request instanceof IncomingRequest) ? (array) $request->getGet() : [];

        if ($method === 'GET' || $method === 'HEAD') {
            return $query;
        }

        $body = (string) $request->getBody();
        if ($body === '') {
            return $query;
        }

        if (!self::hasProtobufContentType($request)) {
            throw new \InvalidArgumentException('Content-Type application/x-protobuf diperlukan.');
        }

        $decoded = ProtoSchema::decode($schema, $body);
        if ($query !== []) {
            return array_merge($query, $decoded);
        }

        return $decoded;
    }

    /**
     * Encode an array using the given typed Protobuf schema and return a binary HTTP response.
     */
    public static function response(
        ResponseInterface $response,
        string $schema,
        array $payload,
        int $statusCode = 200
    ): ResponseInterface {
        $bytes = ProtoSchema::encode($schema, $payload);

        return $response
            ->setStatusCode($statusCode)
            ->setHeader('Content-Type', self::CONTENT_TYPE)
            ->setHeader('X-Proto-Schema', $schema)
            ->setBody($bytes);
    }

    /**
     * Return a Protobuf `ErrorResponse` with the specified HTTP status code.
     */
    public static function error(
        ResponseInterface $response,
        array $payload,
        int $statusCode = 400
    ): ResponseInterface {
        return self::response($response, 'ErrorResponse', $payload, $statusCode);
    }

    /**
     * Run CodeIgniter's CSRF verification without letting Security::removeTokenInRequest()
     * corrupt binary Protobuf bodies via parse_str() + http_build_query().
     *
     * @throws \CodeIgniter\Security\Exceptions\SecurityException
     */
    public static function verifyCsrfPreservingBody(RequestInterface $request): void
    {
        $isProto = self::hasProtobufContentType($request);
        $rawBody = $isProto ? $request->getBody() : null;

        try {
            service('security')->verify($request);
        } finally {
            if ($isProto && $rawBody !== null) {
                $request->setBody($rawBody);
            }
        }
    }

    /**
     * Extract a field value from a Protobuf request body without throwing (used by CSRF filter).
     */
    public static function peekField(RequestInterface $request, string $schema, string $field): ?string
    {
        if (!self::hasProtobufContentType($request)) {
            return null;
        }

        $body = (string) $request->getBody();
        if ($body === '') {
            return null;
        }

        try {
            $decoded = ProtoSchema::decode($schema, $body);
            $val     = $decoded[$field] ?? null;
            return is_string($val) ? $val : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
