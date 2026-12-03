<?php

namespace App\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Class CorrelationIdMiddleware
 *
 * Ensures every incoming API request carries a correlation identifier
 * (reusing sanitized X-Correlation-ID / X-Request-ID if supplied or minting a UUIDv4)
 * and echoes it back in the X-Correlation-ID response header.
 */
class CorrelationIdMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $incoming = $request->header('X-Correlation-ID') ?? $request->header('X-Request-ID');
        $correlationId = (is_string($incoming) && preg_match('/^[A-Za-z0-9\-_.]{8,100}$/', trim($incoming)))
            ? trim($incoming)
            : (string) Str::uuid();

        $request->attributes->set('correlation_id', $correlationId);

        $response = $next($request);
        $response->headers->set('X-Correlation-ID', $correlationId);

        return $response;
    }
}
