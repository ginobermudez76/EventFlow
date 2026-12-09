<?php

namespace App\Http\Middleware;

use App\Http\Responses\ProblemDetailsResponse;
use App\Services\RateLimiting\ApiRateLimiter;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces distributed Redis rate limits per endpoint group using RFC 9457 responses.
 */
class ApiRateLimit
{
    public function __construct(private readonly ApiRateLimiter $limiter) {}

    public function handle(Request $request, Closure $next, string $group = 'public_read'): Response
    {
        $result = $this->limiter->check($request, $group);

        if ($result['unavailable']) {
            return ProblemDetailsResponse::make(
                request: $request,
                status: 503,
                type: 'https://api.eventflow.example/problems/service-unavailable',
                title: 'Service Unavailable',
                detail: 'El servicio de protección de solicitudes no está disponible temporalmente. Intenta nuevamente en unos segundos.',
                headers: [
                    'Retry-After' => (string) $result['retry_after'],
                ],
            );
        }

        if (! $result['allowed']) {
            return ProblemDetailsResponse::make(
                request: $request,
                status: 429,
                type: 'https://api.eventflow.example/problems/rate-limit-exceeded',
                title: 'Too Many Requests',
                detail: 'Has excedido el límite temporal de solicitudes. Intenta nuevamente más tarde.',
                headers: [
                    'Retry-After' => (string) $result['retry_after'],
                    'X-RateLimit-Limit' => (string) $result['limit'],
                    'X-RateLimit-Remaining' => '0',
                ],
            );
        }

        $response = $next($request);

        if ($result['limit'] > 0) {
            $response->headers->set('X-RateLimit-Limit', (string) $result['limit']);
            $response->headers->set('X-RateLimit-Remaining', (string) $result['remaining']);
        }

        return $response;
    }
}
