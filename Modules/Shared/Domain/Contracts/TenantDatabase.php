<?php

declare(strict_types=1);

namespace Modules\Shared\Domain\Contracts;

/**
 * Chooses which tenant's rows the database lets the app see. Application
 * code uses this; the PostgreSQL row level security details stay in
 * Infrastructure.
 */
interface TenantDatabase
{
    public function setTenantContext(string $tenantId): void;

    public function clearTenantContext(): void;

    /**
     * Run work that must see every tenant, on the system connection.
     *
     * @template T
     *
     * @param  \Closure(): T  $callback
     * @return T
     */
    public function executeBypassed(\Closure $callback): mixed;
}
