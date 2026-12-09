<?php

use App\Exceptions\DomainException;
use App\Http\Middleware\ApiRateLimit;
use App\Http\Middleware\CorrelationIdMiddleware;
use App\Http\Middleware\JwtAuthenticate;
use App\Http\Middleware\ResolveTenantMembership;
use App\Http\Responses\ProblemDetailsResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [
            CorrelationIdMiddleware::class,
        ]);

        $middleware->alias([
            'jwt.auth' => JwtAuthenticate::class,
            'tenant' => ResolveTenantMembership::class,
            'api.limit' => ApiRateLimit::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            if ($e instanceof ValidationException) {
                return ProblemDetailsResponse::make(
                    request: $request,
                    status: 422,
                    type: 'https://api.eventflow.example/problems/validation-error',
                    title: 'Validation error',
                    detail: 'Los datos proporcionados no son válidos.',
                    errors: $e->errors(),
                );
            }

            if ($e instanceof AuthenticationException) {
                return ProblemDetailsResponse::make(
                    request: $request,
                    status: 401,
                    type: 'https://api.eventflow.example/problems/unauthenticated',
                    title: 'Unauthenticated',
                    detail: 'Debes iniciar sesión para realizar esta operación.',
                );
            }

            if ($e instanceof AuthorizationException) {
                return ProblemDetailsResponse::make(
                    request: $request,
                    status: 403,
                    type: 'https://api.eventflow.example/problems/forbidden',
                    title: 'Forbidden',
                    detail: $e->getMessage() !== '' ? $e->getMessage() : 'No tienes permisos para realizar esta operación.',
                );
            }

            if ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
                return ProblemDetailsResponse::make(
                    request: $request,
                    status: 404,
                    type: 'https://api.eventflow.example/problems/not-found',
                    title: 'Resource not found',
                    detail: 'El recurso solicitado no existe o no está disponible.',
                );
            }

            if ($e instanceof DomainException) {
                return ProblemDetailsResponse::make(
                    request: $request,
                    status: $e->statusCode(),
                    type: $e->problemType(),
                    title: $e->title(),
                    detail: $e->getMessage(),
                    errors: $e->errors() !== [] ? $e->errors() : null,
                );
            }

            if ($e instanceof TooManyRequestsHttpException) {
                $retryAfter = $e->getHeaders()['Retry-After'] ?? null;
                $headers = is_scalar($retryAfter) ? ['Retry-After' => (string) $retryAfter] : [];

                return ProblemDetailsResponse::make(
                    request: $request,
                    status: 429,
                    type: 'https://api.eventflow.example/problems/rate-limit-exceeded',
                    title: 'Too Many Requests',
                    detail: 'Has excedido el límite temporal de solicitudes. Intenta nuevamente más tarde.',
                    headers: $headers,
                );
            }

            if ($e instanceof HttpExceptionInterface) {
                $status = $e->getStatusCode();
                $detail = $status >= 500
                    ? 'Ocurrió un error interno inesperado.'
                    : ($e->getMessage() !== '' ? $e->getMessage() : 'Solicitud inválida.');

                return ProblemDetailsResponse::make(
                    request: $request,
                    status: $status,
                    type: "https://api.eventflow.example/problems/http-{$status}",
                    title: $status >= 500 ? 'Internal server error' : 'HTTP error',
                    detail: $detail,
                );
            }

            Log::error('Unhandled API exception', [
                'exception' => $e::class,
                'path' => $request->path(),
            ]);

            return ProblemDetailsResponse::make(
                request: $request,
                status: 500,
                type: 'https://api.eventflow.example/problems/internal-error',
                title: 'Internal server error',
                detail: 'Ocurrió un error interno inesperado.',
            );
        });
    })->create();
