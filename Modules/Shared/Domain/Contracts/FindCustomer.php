<?php

declare(strict_types=1);

namespace Modules\Shared\Domain\Contracts;

/**
 * Tells modules that must not depend on the Customer module whether a
 * customer belongs to a company.
 */
interface FindCustomer
{
    public function existsInTenant(string $customerId, string $tenantId): bool;
}
