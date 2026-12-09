<?php

namespace App\Services\Cache;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Explicit, selective Redis read cache for non-PII public catalog and tenant summary aggregates.
 * Never caches credentials, tokens, personal data, or authoritative seat decisions.
 */
final class EventFlowCache
{
    /** @var array<string, int> */
    private array $bypassUntil = [];

    public function resetLocalState(): void
    {
        $this->bypassUntil = [];
    }

    /**
     * @param  array<string, mixed>  $normalizedParams
     * @param  callable(): array<string, mixed>  $compute
     * @return array<string, mixed>
     */
    public function rememberPublicCatalog(array $normalizedParams, callable $compute): array
    {
        ksort($normalizedParams);
        $filterHash = hash('sha256', json_encode($normalizedParams, JSON_THROW_ON_ERROR));

        return $this->rememberWithScope(
            scopeKey: 'public_catalog',
            ttlSeconds: (int) config('eventflow.cache.public_catalog_ttl', 60),
            versionKey: $this->prefix().':public:events:version',
            buildKey: fn (string $version): string => $this->prefix().":public:events:v:{$version}:q:{$filterHash}",
            compute: $compute,
        );
    }

    /**
     * @param  callable(): ?array<string, mixed>  $compute
     * @return ?array<string, mixed>
     */
    public function rememberPublicEventBySlug(string $slug, callable $compute): ?array
    {
        $slugHash = hash('sha256', mb_strtolower(trim($slug)));
        $scopeKey = 'public_catalog';

        if ($this->isBypassed($scopeKey)) {
            return $compute();
        }

        try {
            $store = $this->store();
            $version = $this->getOrCreateVersion($store, $this->prefix().':public:events:version');
            $key = $this->prefix().":public:event:v:{$version}:s:{$slugHash}";

            $cached = $store->get($key);
            if (is_array($cached)) {
                return $cached;
            }

            $fresh = $compute();
            if ($fresh !== null) {
                $store->put($key, $fresh, (int) config('eventflow.cache.public_catalog_ttl', 60));
            }

            return $fresh;
        } catch (Throwable $e) {
            Log::warning('Public event cache read/write failed; falling back to PostgreSQL', [
                'exception' => $e::class,
            ]);

            return $compute();
        }
    }

    /**
     * @param  callable(): array<string, mixed>  $compute
     * @return array<string, mixed>
     */
    public function rememberOrganizationSummary(
        Organization $organization,
        User $user,
        Membership $membership,
        callable $compute,
    ): array {
        $permVersion = hash(
            'sha256',
            "{$membership->id}:{$membership->role}:{$membership->status}:{$membership->updated_at?->getTimestamp()}",
        );
        $userHash = hash_hmac('sha256', $user->id, $this->hmacKey());

        return $this->rememberWithScope(
            scopeKey: "org_summary:{$organization->id}",
            ttlSeconds: (int) config('eventflow.cache.org_summary_ttl', 45),
            versionKey: $this->prefix().":tenant:{$organization->id}:summary:version",
            buildKey: fn (string $version): string => $this->prefix()
                .":tenant:{$organization->id}:summary:u:{$userHash}:pver:{$permVersion}:sver:{$version}",
            compute: $compute,
        );
    }

    public function invalidatePublicCatalog(): void
    {
        $this->invalidateScope(
            scopeKey: 'public_catalog',
            versionKey: $this->prefix().':public:events:version',
            ttlSeconds: (int) config('eventflow.cache.public_catalog_ttl', 60),
        );
    }

    public function invalidateOrganizationSummary(string $organizationId): void
    {
        $this->invalidateScope(
            scopeKey: "org_summary:{$organizationId}",
            versionKey: $this->prefix().":tenant:{$organizationId}:summary:version",
            ttlSeconds: (int) config('eventflow.cache.org_summary_ttl', 45),
        );
    }

    /**
     * @param  callable(string): string  $buildKey
     * @param  callable(): array<string, mixed>  $compute
     * @return array<string, mixed>
     */
    private function rememberWithScope(
        string $scopeKey,
        int $ttlSeconds,
        string $versionKey,
        callable $buildKey,
        callable $compute,
    ): array {
        if ($this->isBypassed($scopeKey)) {
            $fresh = $compute();
            $this->tryRecoverInvalidation($scopeKey, $versionKey);

            return $fresh;
        }

        try {
            $store = $this->store();
            $version = $this->getOrCreateVersion($store, $versionKey);
            $key = $buildKey($version);

            $cached = $store->get($key);
            if (is_array($cached)) {
                return $cached;
            }

            $fresh = $compute();
            $store->put($key, $fresh, max($ttlSeconds, 1));

            return $fresh;
        } catch (Throwable $e) {
            Log::warning('Cache read/write failed; falling back to PostgreSQL', [
                'scope' => $scopeKey,
                'exception' => $e::class,
            ]);

            return $compute();
        }
    }

    private function invalidateScope(string $scopeKey, string $versionKey, int $ttlSeconds): void
    {
        try {
            $this->store()->put($versionKey, (string) Str::uuid(), 86400);
            unset($this->bypassUntil[$scopeKey]);
            $this->clearFallbackBypass($scopeKey);
        } catch (Throwable $e) {
            $window = max($ttlSeconds, 60);
            $this->bypassUntil[$scopeKey] = time() + $window;
            $this->markFallbackBypass($scopeKey, $window);

            Log::error('Cache invalidation failed; enabling bypass window', [
                'scope' => $scopeKey,
                'exception' => $e::class,
            ]);
        }
    }

    private function tryRecoverInvalidation(string $scopeKey, string $versionKey): void
    {
        try {
            $this->store()->put($versionKey, (string) Str::uuid(), 86400);
            unset($this->bypassUntil[$scopeKey]);
            $this->clearFallbackBypass($scopeKey);
        } catch (Throwable) {
            // Keep bypass active until window expires or Redis recovers.
        }
    }

    private function getOrCreateVersion(CacheRepository $store, string $versionKey): string
    {
        $version = $store->get($versionKey);
        if (is_string($version) && $version !== '') {
            return $version;
        }

        $version = (string) Str::uuid();
        $store->put($versionKey, $version, 86400);

        return $version;
    }

    private function isBypassed(string $scopeKey): bool
    {
        $until = $this->bypassUntil[$scopeKey] ?? null;
        if ($until !== null) {
            if (time() < $until) {
                return true;
            }
            unset($this->bypassUntil[$scopeKey]);
        }

        try {
            $fallbackStore = (string) config('eventflow.rate_limits.public_fallback_store', 'file');

            return (bool) Cache::store($fallbackStore)->get($this->bypassCacheKey($scopeKey), false);
        } catch (Throwable) {
            return false;
        }
    }

    private function markFallbackBypass(string $scopeKey, int $seconds): void
    {
        try {
            $fallbackStore = (string) config('eventflow.rate_limits.public_fallback_store', 'file');
            Cache::store($fallbackStore)->put($this->bypassCacheKey($scopeKey), true, $seconds);
        } catch (Throwable) {
            // In-process bypass map remains active.
        }
    }

    private function clearFallbackBypass(string $scopeKey): void
    {
        try {
            $fallbackStore = (string) config('eventflow.rate_limits.public_fallback_store', 'file');
            Cache::store($fallbackStore)->forget($this->bypassCacheKey($scopeKey));
        } catch (Throwable) {
            // Ignore cleanup failure on local fallback store.
        }
    }

    private function bypassCacheKey(string $scopeKey): string
    {
        return 'ef_bypass_'.hash('sha256', $scopeKey);
    }

    private function store(): CacheRepository
    {
        return Cache::store((string) config('eventflow.cache.store', 'redis'));
    }

    private function prefix(): string
    {
        $env = Str::slug((string) config('app.env', 'local'));
        $schema = (string) config('eventflow.cache.schema_version', 'v1');

        return "ef:{$env}:{$schema}";
    }

    private function hmacKey(): string
    {
        return (string) config('eventflow.rate_limits.hmac_key', config('app.key', 'eventflow'));
    }
}
