<?php

declare(strict_types=1);

namespace Modules\Tenant\Application\Services;

use Modules\Tenant\Domain\Models\Tenant;
use Modules\Tenant\Domain\Models\TenantPlanAssignment;

/**
 * What other modules may know about companies, without their models.
 */
class TenantDirectory
{
    /**
     * Ids of the companies whose status is Active, read in pages.
     *
     * @return iterable<string>
     */
    public function activeTenantIds(): iterable
    {
        foreach (Tenant::query()->where('status', 'Active')->orderBy('id')->lazyById(100, 'id') as $tenant) {
            yield (string) $tenant->id;
        }
    }

    /**
     * The plan the company is on, or null when it has none.
     */
    public function planIdFor(string $tenantId): ?string
    {
        $planId = TenantPlanAssignment::query()->where('tenant_id', $tenantId)->value('plan_id');

        return is_string($planId) && $planId !== '' ? $planId : null;
    }
}
