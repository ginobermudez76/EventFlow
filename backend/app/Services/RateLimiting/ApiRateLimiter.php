<?php

namespace App\Services\RateLimiting;

use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Distributed Redis-backed rate limiter with HMAC-hashed keys (no plaintext PII/secrets)
 * and fail-closed 503 behavior on sensitive endpoints when Redis is unavailable.
 */
final class ApiRateLimiter
{
    /**
     * @return array{
     *     allowed: bool,
     *     unavailable: bool,
     *     limit: int,
     *     remaining: int,
     *     retry_after: int
     * }
     */
    public function check(Request $request, string $group): array
    {
        $groups = config('eventflow.rate_limits.groups', []);
        $cfg = $groups[$group] ?? [
            'max_attempts' => 60,
            'decay_seconds' => 60,
            'fail_closed' => true,
        ];

        $decay = max((int) ($cfg['decay_seconds'] ?? 60), 1);
        $failClosed = (bool) ($cfg['fail_closed'] ?? true);
        $buckets = $this->buildBuckets($request, $group, $cfg);

        try {
            $limiter = new RateLimiter(Cache::store((string) config('eventflow.rate_limits.store', 'redis_rate_limit')));

            return $this->consumeBuckets($limiter, $buckets, $decay, $group, $request->path());
        } catch (Throwable $e) {
            Log::error('Rate limiter store unavailable', [
                'group' => $group,
                'route' => $request->path(),
                'fail_closed' => $failClosed,
                'outcome' => $failClosed ? 'fail_closed_503' : 'fallback_local',
                'exception' => $e::class,
            ]);

            if ($failClosed) {
                return [
                    'allowed' => false,
                    'unavailable' => true,
                    'limit' => 0,
                    'remaining' => 0,
                    'retry_after' => 30,
                ];
            }

            $fallbackLimit = max((int) ($cfg['fallback_max_attempts'] ?? 15), 1);
            $fallbackBuckets = array_map(
                fn (array $bucket): array => ['key' => $bucket['key'], 'limit' => $fallbackLimit],
                $buckets,
            );

            try {
                $fallbackStore = (string) config('eventflow.rate_limits.public_fallback_store', 'file');
                $fallbackLimiter = new RateLimiter(Cache::store($fallbackStore));

                return $this->consumeBuckets($fallbackLimiter, $fallbackBuckets, $decay, $group, $request->path());
            } catch (Throwable) {
                return [
                    'allowed' => false,
                    'unavailable' => true,
                    'limit' => 0,
                    'remaining' => 0,
                    'retry_after' => 30,
                ];
            }
        }
    }

    /**
     * @param  array<int, array{key: string, limit: int}>  $buckets
     * @return array{allowed: bool, unavailable: bool, limit: int, remaining: int, retry_after: int}
     */
    private function consumeBuckets(RateLimiter $limiter, array $buckets, int $decay, string $group, string $path): array
    {
        $minRemaining = PHP_INT_MAX;
        $appliedLimit = 0;

        foreach ($buckets as $bucket) {
            if ($limiter->tooManyAttempts($bucket['key'], $bucket['limit'])) {
                $retryAfter = max($limiter->availableIn($bucket['key']), 1);

                Log::warning('Rate limit exceeded', [
                    'group' => $group,
                    'route' => $path,
                    'outcome' => 'rate_limited',
                ]);

                return [
                    'allowed' => false,
                    'unavailable' => false,
                    'limit' => $bucket['limit'],
                    'remaining' => 0,
                    'retry_after' => $retryAfter,
                ];
            }
        }

        foreach ($buckets as $bucket) {
            $limiter->hit($bucket['key'], $decay);
            $remaining = $limiter->remaining($bucket['key'], $bucket['limit']);
            if ($remaining < $minRemaining) {
                $minRemaining = $remaining;
                $appliedLimit = $bucket['limit'];
            }
        }

        return [
            'allowed' => true,
            'unavailable' => false,
            'limit' => $appliedLimit,
            'remaining' => max($minRemaining === PHP_INT_MAX ? 0 : $minRemaining, 0),
            'retry_after' => 0,
        ];
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @return array<int, array{key: string, limit: int}>
     */
    private function buildBuckets(Request $request, string $group, array $cfg): array
    {
        $env = Str::slug((string) config('app.env', 'local'));
        $ip = (string) ($request->ip() ?? '0.0.0.0');
        $ipHash = $this->hmac("ip:{$ip}");
        $max = max((int) ($cfg['max_attempts'] ?? 10), 1);

        if (in_array($group, ['login', 'register'], true)) {
            $ipMax = max((int) ($cfg['ip_max_attempts'] ?? 20), 1);
            $buckets = [
                ['key' => "rl:{$env}:{$group}:ip:{$ipHash}", 'limit' => $ipMax],
            ];

            $email = $request->input('email');
            if (is_string($email) && trim($email) !== '') {
                $normalizedEmail = mb_strtolower(trim($email));
                $idHash = $this->hmac("id:{$ip}|{$normalizedEmail}");
                $buckets[] = ['key' => "rl:{$env}:{$group}:id:{$idHash}", 'limit' => $max];
            }

            return $buckets;
        }

        $user = $request->user();
        $userId = is_object($user) && method_exists($user, 'getKey') ? $user->getKey() : null;

        if (in_array($group, ['attendance_checkin', 'waitlist_promote'], true) && is_string($userId)) {
            $orgParam = $request->route('organization');
            $orgId = is_object($orgParam) && method_exists($orgParam, 'getKey')
                ? (string) $orgParam->getKey()
                : (string) $orgParam;

            $userHash = $this->hmac("u:{$userId}");
            $orgHash = $this->hmac("t:{$orgId}");

            return [
                ['key' => "rl:{$env}:{$group}:u:{$userHash}:t:{$orgHash}", 'limit' => $max],
            ];
        }

        if (is_string($userId) && $userId !== '') {
            $userHash = $this->hmac("u:{$userId}");

            return [
                ['key' => "rl:{$env}:{$group}:u:{$userHash}", 'limit' => $max],
            ];
        }

        return [
            ['key' => "rl:{$env}:{$group}:ip:{$ipHash}", 'limit' => $max],
        ];
    }

    private function hmac(string $value): string
    {
        $key = (string) config('eventflow.rate_limits.hmac_key', config('app.key', 'eventflow'));

        return hash_hmac('sha256', $value, $key);
    }
}
