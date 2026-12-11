<?php

declare(strict_types=1);

namespace Modules\Shared\Domain\Contracts;

use Modules\Shared\Domain\ValueObjects\TenantReference;

/**
 * Finds a company that has not been deleted, by id or by short name.
 */
interface FindTenant
{
    public function byId(string $id): ?TenantReference;

    public function bySlug(string $slug): ?TenantReference;
}
