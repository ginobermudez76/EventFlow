<?php

namespace Tests;

use App\Services\Cache\EventFlowCache;
use App\Services\Tenancy\PostgresRlsContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Redis;
use Throwable;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (app()->bound(EventFlowCache::class)) {
            app(EventFlowCache::class)->resetLocalState();
        }

        foreach (['cache', 'rate_limit'] as $connection) {
            try {
                Redis::connection($connection)->flushdb();
            } catch (Throwable) {
                // Unit tests or Redis-outage simulations may run without an active Redis socket.
            }
        }
    }

    /**
     * Run `migrate:fresh` using the privileged migration connection before
     * RefreshDatabase begins the runtime transaction under PostgreSQL RLS.
     */
    protected function setUpTraits()
    {
        $uses = array_flip(class_uses_recursive(static::class));

        if (isset($uses[RefreshDatabase::class]) && ! RefreshDatabaseState::$migrated) {
            $this->artisan('migrate:fresh', [
                '--database' => config('database.migrations_connection', 'pgsql_migrations'),
                '--drop-views' => false,
                '--seed' => false,
            ]);

            $this->app[Kernel::class]->setArtisan(null);

            RefreshDatabaseState::$migrated = true;
        }

        return parent::setUpTraits();
    }

    /**
     * Executes fixture setup or verification queries within a transaction-local RLS scope.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    protected function inTenantContext(?string $organizationId, callable $callback, ?string $userId = null): mixed
    {
        return app(PostgresRlsContext::class)->run($userId, $organizationId, $callback);
    }
}
