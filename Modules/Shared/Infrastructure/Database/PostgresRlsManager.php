<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Shared\Domain\Contracts\TenantDatabase;

/**
 * Sets the tenant that PostgreSQL row level security lets the app see.
 *
 * The app's normal database login never bypasses the tenant rules. Work that
 * must see every tenant (seeding, background jobs that start without a
 * tenant) runs on the separate system connection, whose login has the
 * BYPASSRLS attribute. Nothing the app's login can run in SQL turns the
 * rules off.
 */
class PostgresRlsManager implements TenantDatabase
{
    public const SYSTEM_CONNECTION = 'pgsql_system';

    private function isPgsql(): bool
    {
        try {
            return DB::getDriverName() === 'pgsql';
        } catch (\Exception $e) {
            return false;
        }
    }

    public function setTenantContext(string $tenantId): void
    {
        if (! Str::isUuid($tenantId)) {
            throw new \InvalidArgumentException('Tenant id must be a UUID.');
        }

        if (! $this->isPgsql()) {
            return;
        }
        // Bound parameter: the value never becomes part of the SQL text.
        DB::select("SELECT set_config('omnibill.current_tenant_id', ?, false)", [$tenantId]);
    }

    public function clearTenantContext(): void
    {
        if (! $this->isPgsql()) {
            return;
        }
        try {
            DB::statement('RESET omnibill.current_tenant_id');
        } catch (\Exception $e) {
        }
    }

    /**
     * Runs a callback on the system connection, which sees every tenant.
     *
     * While the callback runs, the system connection is the default one, so
     * Eloquent models and the DB facade use it. Models loaded inside the
     * callback keep that connection afterwards.
     *
     * @template T
     *
     * @param  \Closure(): T  $callback
     * @return T
     */
    public function executeBypassed(\Closure $callback): mixed
    {
        if (! $this->isPgsql()) {
            return $callback();
        }

        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection(self::SYSTEM_CONNECTION);
        try {
            return $callback();
        } finally {
            DB::setDefaultConnection($previous);
        }
    }
}
