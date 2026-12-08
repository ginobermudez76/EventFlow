<?php

namespace App\Services\Auth;

use App\Models\JwtToken;
use App\Models\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Issues, validates, rotates, and revokes HS256 access and refresh JWTs backed by PostgreSQL.
 */
final class JwtService
{
    public const TYPE_ACCESS = 'access';

    public const TYPE_REFRESH = 'refresh';

    /**
     * @return array{token: string, refresh_token: string}
     */
    public function issueTokenPair(User $user, ?int $accessTtlMinutes = null, ?int $refreshTtlMinutes = null): array
    {
        return [
            'token' => $this->issueToken($user, self::TYPE_ACCESS, $accessTtlMinutes ?? (int) config('jwt.ttl_minutes', 60)),
            'refresh_token' => $this->issueToken($user, self::TYPE_REFRESH, $refreshTtlMinutes ?? (int) config('jwt.refresh_ttl_minutes', 20160)),
        ];
    }

    public function issueAccessToken(User $user, ?int $ttlMinutes = null): string
    {
        return $this->issueToken($user, self::TYPE_ACCESS, $ttlMinutes ?? (int) config('jwt.ttl_minutes', 60));
    }

    public function issueRefreshToken(User $user, ?int $ttlMinutes = null): string
    {
        return $this->issueToken($user, self::TYPE_REFRESH, $ttlMinutes ?? (int) config('jwt.refresh_ttl_minutes', 20160));
    }

    /**
     * Validates signature, issuer, audience, token type, expiration, revocation state, and active user.
     *
     * @return array{user: User, jti: string}
     *
     * @throws AuthenticationException
     */
    public function authenticate(string $token, string $expectedType = self::TYPE_ACCESS): array
    {
        try {
            $decoded = JWT::decode(
                $token,
                new Key($this->secret(), (string) config('jwt.algo', 'HS256')),
            );
        } catch (Throwable) {
            throw new AuthenticationException('Token inválido o expirado.');
        }

        if (($decoded->iss ?? null) !== config('jwt.issuer') || ($decoded->aud ?? null) !== config('jwt.audience')) {
            throw new AuthenticationException('Token inválido.');
        }

        if (($decoded->type ?? null) !== $expectedType) {
            throw new AuthenticationException('Tipo de token inválido para esta operación.');
        }

        $jti = $decoded->jti ?? null;
        $sub = $decoded->sub ?? null;

        if (! is_string($jti) || ! Str::isUuid($jti) || ! is_string($sub) || ! Str::isUuid($sub)) {
            throw new AuthenticationException('Token mal formado.');
        }

        $record = JwtToken::query()
            ->where('jti', $jti)
            ->where('user_id', $sub)
            ->where('token_type', $expectedType)
            ->first();

        if (! $record) {
            throw new AuthenticationException('La sesión no es válida.');
        }

        if ($record->revoked_at !== null) {
            if ($expectedType === self::TYPE_REFRESH) {
                // Refresh token reuse detection (ADR-003): revoke all active user tokens.
                $this->revokeAllForUser($sub);
            }

            throw new AuthenticationException('La sesión fue revocada.');
        }

        if ($record->expires_at->isPast()) {
            throw new AuthenticationException('La sesión expiró.');
        }

        $user = User::query()->find($sub);

        if (! $user || ! $user->isActive()) {
            throw new AuthenticationException('Cuenta no disponible.');
        }

        return [
            'user' => $user,
            'jti' => $jti,
        ];
    }

    public function revoke(string $jti): void
    {
        JwtToken::query()
            ->where('jti', $jti)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    public function revokeTokenString(string $token): void
    {
        try {
            $decoded = JWT::decode(
                $token,
                new Key($this->secret(), (string) config('jwt.algo', 'HS256')),
            );
        } catch (Throwable) {
            return;
        }

        $jti = $decoded->jti ?? null;
        if (is_string($jti) && Str::isUuid($jti)) {
            $this->revoke($jti);
        }
    }

    public function revokeAllForUser(string $userId): void
    {
        JwtToken::query()
            ->where('user_id', $userId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    /**
     * Rotates a valid refresh token into a fresh access + refresh token pair.
     *
     * @return array{user: User, token: string, refresh_token: string}
     *
     * @throws AuthenticationException
     */
    public function rotateRefreshToken(string $refreshToken): array
    {
        $result = $this->authenticate($refreshToken, self::TYPE_REFRESH);

        $rotation = DB::transaction(function () use ($result): array {
            $revoked = JwtToken::query()
                ->where('jti', $result['jti'])
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            if ($revoked !== 1) {
                return ['reused' => true];
            }

            $pair = $this->issueTokenPair($result['user']);

            return [
                'reused' => false,
                'user' => $result['user'],
                'token' => $pair['token'],
                'refresh_token' => $pair['refresh_token'],
            ];
        });

        if ($rotation['reused']) {
            $this->revokeAllForUser($result['user']->id);

            throw new AuthenticationException('La sesión fue revocada.');
        }

        return $rotation;
    }

    private function issueToken(User $user, string $type, int $ttlMinutes): string
    {
        $now = now();
        $expiresAt = $now->copy()->addMinutes($ttlMinutes);
        $jti = (string) Str::uuid();

        JwtToken::create([
            'user_id' => $user->id,
            'jti' => $jti,
            'token_type' => $type,
            'expires_at' => $expiresAt,
        ]);

        $payload = [
            'iss' => config('jwt.issuer'),
            'aud' => config('jwt.audience'),
            'sub' => $user->id,
            'jti' => $jti,
            'type' => $type,
            'iat' => $now->timestamp,
            'exp' => $expiresAt->timestamp,
        ];

        return JWT::encode($payload, $this->secret(), (string) config('jwt.algo', 'HS256'));
    }

    private function secret(): string
    {
        $secret = (string) config('jwt.secret');
        if (str_starts_with($secret, 'base64:')) {
            $decoded = base64_decode(substr($secret, 7), true);
            if ($decoded !== false) {
                return $decoded;
            }
        }

        return $secret;
    }
}
