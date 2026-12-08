<?php

declare(strict_types=1);

namespace Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Assigns a correlation ID to every HTTP request so a single user action can be
 * traced across Laravel, queued jobs, the Node.js gateway and the AI service.
 *
 * - Reuses a well-formed incoming `X-Request-Id` (set by an upstream gateway / BFF).
 * - Generates a fresh UUIDv7 otherwise (time-ordered, index-friendly).
 * - Stores it in Laravel Context, which automatically:
 *     1. appends it as metadata to every log entry, and
 *     2. propagates it into queued jobs dispatched during this request.
 * - Echoes it back in the response header for client-side debugging.
 */
final class AssignCorrelationId
{
    public const string HEADER = 'X-Request-Id';

    public const string CONTEXT_KEY = 'correlation_id';

    /**
     * Strict whitelist prevents log injection (newlines, JSON breaking, huge payloads).
     */
    private const string VALID_PATTERN = '/^[A-Za-z0-9._:-]{8,128}$/';

    // handle incoming request, add correlation id to context and response header
    public function handle(Request $request, Closure $next): Response
    {
        $correlationId = $this->resolveCorrelationId($request);

        Context::add(self::CONTEXT_KEY, $correlationId);

        $request->headers->set(self::HEADER, $correlationId);

        /** @var Response $response */
        $response = $next($request);

        $response->headers->set(self::HEADER, $correlationId);

        return $response;
    }

    // get correlation id from request header or generate new one if header is missing or malformed
    private function resolveCorrelationId(Request $request): string
    {
        $incoming = $request->headers->get(self::HEADER);

        if (is_string($incoming) && preg_match(self::VALID_PATTERN, $incoming) === 1) {
            return $incoming;
        }

        return (string) Str::uuid7();
    }
}
