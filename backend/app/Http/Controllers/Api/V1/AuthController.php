<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RefreshRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\MembershipResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Auth\JwtService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function __construct(private readonly JwtService $jwtService) {}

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

        return response()->json([
            'data' => [
                'user' => new UserResource($user),
                'token' => $tokens['token'],
                'refresh_token' => $tokens['refresh_token'],
                'memberships' => [],
                'global_role' => null,
            ],
        ], 201);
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
        $memberships = $user->activeMemberships()->with('organization')->get();

        return response()->json([
            'data' => [
                'user' => new UserResource($user),
                'token' => $tokens['token'],
                'refresh_token' => $tokens['refresh_token'],
                'memberships' => MembershipResource::collection($memberships),
                'global_role' => null,
            ],
        ]);
    }

    public function logout(Request $request): Response
    {
        $jti = $request->attributes->get('jwt_jti');
        if (is_string($jti) && $jti !== '') {
            $this->jwtService->revoke($jti);
        }

        $refreshToken = $request->input('refresh_token');
        if (is_string($refreshToken) && $refreshToken !== '') {
            $this->jwtService->revokeTokenString($refreshToken);
        }

        return response()->noContent();
    }

    /**
     * @throws AuthenticationException
     */
    public function refresh(RefreshRequest $request): JsonResponse
    {
        $rotated = $this->jwtService->rotateRefreshToken(
            $request->string('refresh_token')->toString(),
        );

        $memberships = $rotated['user']->activeMemberships()->with('organization')->get();

        return response()->json([
            'data' => [
                'user' => new UserResource($rotated['user']),
                'token' => $rotated['token'],
                'refresh_token' => $rotated['refresh_token'],
                'memberships' => MembershipResource::collection($memberships),
                'global_role' => null,
            ],
        ]);
    }
}
