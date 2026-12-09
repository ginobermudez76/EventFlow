<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\MembershipResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Auth\JwtService;
use App\Services\Tenancy\PostgresRlsContext;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function __construct(
        private readonly JwtService $jwtService,
        private readonly PostgresRlsContext $rlsContext,
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $email = mb_strtolower((string) $request->string('email'));

        $exists = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->exists();

        if ($exists) {
            throw new ConflictException(
                message: 'Ya existe una cuenta registrada con este correo electrónico.',
                slug: 'email-already-registered',
                title: 'Email already registered',
            );
        }

        $user = User::create([
            'first_name' => $request->string('first_name')->toString(),
            'last_name' => $request->string('last_name')->toString(),
            'email' => $email,
            'status' => 'active',
            'password' => $request->string('password')->toString(),
        ]);

        $tokens = $this->jwtService->issueTokenPair($user);

        return $this->withRefreshCookie(response()->json([
            'data' => [
                'user' => new UserResource($user),
                'token' => $tokens['token'],
                'memberships' => [],
                'global_role' => null,
            ],
        ], 201), $tokens['refresh_token']);
    }

    /**
     * @throws AuthenticationException
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $email = mb_strtolower((string) $request->string('email'));

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->first();

        if (! $user || ! Hash::check($request->string('password')->toString(), $user->password)) {
            throw new AuthenticationException('Credenciales inválidas.');
        }

        if (! $user->isActive()) {
            throw new AuthenticationException('Cuenta suspendida o inactiva.');
        }

        $tokens = $this->jwtService->issueTokenPair($user);
        $memberships = $this->rlsContext->run(
            $user->id,
            null,
            fn () => $user->activeMemberships()->with('organization')->get(),
        );

        return $this->withRefreshCookie(response()->json([
            'data' => [
                'user' => new UserResource($user),
                'token' => $tokens['token'],
                'memberships' => MembershipResource::collection($memberships),
                'global_role' => null,
            ],
        ]), $tokens['refresh_token']);
    }

    public function logout(Request $request): Response
    {
        $accessToken = $request->bearerToken();
        if (is_string($accessToken) && $accessToken !== '') {
            $this->jwtService->revokeTokenString($accessToken);
        }

        $jti = $request->attributes->get('jwt_jti');
        if (is_string($jti) && $jti !== '') {
            $this->jwtService->revoke($jti);
        }

        $refreshToken = $request->cookie((string) config('jwt.refresh_cookie_name'));
        if (is_string($refreshToken) && $refreshToken !== '') {
            $this->jwtService->revokeTokenString($refreshToken);
        }

        return $this->withRefreshCookie(response()->noContent(), '', -1);
    }

    /**
     * @throws AuthenticationException
     */
    public function refresh(Request $request): JsonResponse
    {
        $refreshToken = $request->cookie((string) config('jwt.refresh_cookie_name'));
        if (! is_string($refreshToken) || $refreshToken === '') {
            throw new AuthenticationException('La sesión de renovación no está disponible.');
        }

        $rotated = $this->jwtService->rotateRefreshToken(
            $refreshToken,
        );

        $memberships = $this->rlsContext->run(
            $rotated['user']->id,
            null,
            fn () => $rotated['user']->activeMemberships()->with('organization')->get(),
        );

        return $this->withRefreshCookie(response()->json([
            'data' => [
                'user' => new UserResource($rotated['user']),
                'token' => $rotated['token'],
                'memberships' => MembershipResource::collection($memberships),
                'global_role' => null,
            ],
        ]), $rotated['refresh_token']);
    }

    private function withRefreshCookie(JsonResponse|Response $response, string $token, ?int $minutes = null): JsonResponse|Response
    {
        $ttl = $minutes ?? (int) config('jwt.refresh_ttl_minutes', 20160);

        return $response->withCookie(cookie(
            (string) config('jwt.refresh_cookie_name'),
            $token,
            $ttl,
            '/api/v1/auth',
            config('jwt.refresh_cookie_domain'),
            (bool) config('jwt.refresh_cookie_secure'),
            true,
            false,
            (string) config('jwt.refresh_cookie_same_site'),
        ));
    }
}
