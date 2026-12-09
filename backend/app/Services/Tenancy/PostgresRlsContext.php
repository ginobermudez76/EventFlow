<?php

namespace App\Services\Tenancy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Applies transaction-local PostgreSQL RLS context (`app.user_id`, `app.tenant_id`)
 * using `set_config(..., true)` so pooled connections never leak tenant state.
 */
final class PostgresRlsContext
{
    private ?string $currentUserId = null;

    private ?string $currentTenantId = null;

    public function currentUserId(): ?string
    {
        return $this->currentUserId;
    }

    public function currentTenantId(): ?string
    {
        return $this->currentTenantId;
    }

    /**
     * Executes a callback inside a PostgreSQL transaction with local RLS settings,
     * restoring any outer transaction state on completion or exception.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function run(?string $userId, ?string $tenantId, callable $callback): mixed
    {
        $this->assertUuidOrNull($userId, 'user_id');
        $this->assertUuidOrNull($tenantId, 'tenant_id');

        $previousUserId = $this->currentUserId;
        $previousTenantId = $this->currentTenantId;

        try {
            return DB::transaction(function () use ($userId, $tenantId, $previousUserId, $previousTenantId, $callback): mixed {
                $this->applyLocal($userId, $tenantId);

                $result = $callback();

                $this->applyLocal($previousUserId, $previousTenantId);

                return $result;
            });
        } finally {
            $this->currentUserId = $previousUserId;
            $this->currentTenantId = $previousTenantId;
        }
    }

    /**
     * Updates `app.user_id` and `app.tenant_id` locally within the active transaction.
     */
    public function applyLocal(?string $userId, ?string $tenantId): void
    {
        $this->assertUuidOrNull($userId, 'user_id');
        $this->assertUuidOrNull($tenantId, 'tenant_id');

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::select(
                'SELECT set_config(?, ?, true), set_config(?, ?, true)',
                ['app.user_id', $userId ?? '', 'app.tenant_id', $tenantId ?? ''],
            );
        }

        $this->currentUserId = $userId;
        $this->currentTenantId = $tenantId;
    }

    private function assertUuidOrNull(?string $value, string $label): void
    {
        if ($value !== null && $value !== '' && ! Str::isUuid($value)) {
            throw new InvalidArgumentException("Invalid UUID for RLS {$label}.");
        }
    }
}
