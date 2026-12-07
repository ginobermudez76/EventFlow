<?php

namespace App\Http\Middleware;

use App\Services\Auth\JwtService;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates private API requests using an Authorization: Bearer JWT.
 */
class JwtAuthenticate
{
    public function __construct(private readonly JwtService $jwtService) {}

    /**
     * @throws AuthenticationException
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (! is_string($token) || $token === '') {
            throw new AuthenticationException('Debes iniciar sesión para realizar esta operación.');
        }

        $result = $this->jwtService->authenticate($token);

        Auth::setUser($result['user']);
        $request->setUserResolver(fn () => $result['user']);
        $request->attributes->set('jwt_jti', $result['jti']);

        return $next($request);
    }
}
