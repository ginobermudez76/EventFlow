<?php

namespace App\Services\Auth;

use App\Models\JwtToken;
use App\Models\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Str;
use Throwable;

/**
 * Issues, validates, rotates, and revokes HS256 JWTs backed by PostgreSQL revocation records.
 */
final class JwtService
{
    public function issueAccessToken(User $user, ?int $ttlMinutes = null): string
    {
        $now = now();
        $ttl = $ttlMinutes ?? (int) config('jwt.ttl_minutes', 60);
        $expiresAt = $now->copy()->addMinutes($ttl);
        $jti = (string) Str::uuid();

        JwtToken::create([
            'user_id' => $user->id,
            'jti' => $jti,
            'token_type' => 'access',
            'expires_at' => $expiresAt,
        ]);

        $payload = [
            'iss' => config('jwt.issuer'),
            'aud' => config('jwt.audience'),
            'sub' => $user->id,
            'jti' => $jti,
            'iat' => $now->timestamp,
            'exp' => $expiresAt->timestamp,
        ];

        return JWT::encode($payload, $this->secret(), (string) config('jwt.algo', 'HS256'));
    }

    /**
     * Validates signature, issuer, audience, expiration, active revocation state, and active user.
     *
     * @return array{user: User, jti: string}
     *
     * @throws AuthenticationException
     */
    public function authenticate(string $token): array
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

        $jti = $decoded->jti ?? null;
        $sub = $decoded->sub ?? null;

        if (! is_string($jti) || ! Str::isUuid($jti) || ! is_string($sub) || ! Str::isUuid($sub)) {
            throw new AuthenticationException('Token mal formado.');
        }

        $record = JwtToken::query()
            ->where('jti', $jti)
            ->where('user_id', $sub)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();

        if (! $record) {
            throw new AuthenticationException('La sesión fue revocada o expiró.');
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

    public function rotate(User $user, string $currentJti): string
    {
        $this->revoke($currentJti);

        return $this->issueAccessToken($user);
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
