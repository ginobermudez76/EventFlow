<?php

namespace App\Providers;

use App\Services\Cache\EventFlowCache;
use App\Services\Tenancy\PostgresRlsContext;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class, fn (): TenantContext => new TenantContext);
        $this->app->scoped(PostgresRlsContext::class, fn (): PostgresRlsContext => new PostgresRlsContext);
        $this->app->singleton(EventFlowCache::class, fn (): EventFlowCache => new EventFlowCache);
    }

    public function boot(): void
    {
        //
    }
}
