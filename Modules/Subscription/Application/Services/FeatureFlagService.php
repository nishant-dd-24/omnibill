<?php

declare(strict_types=1);

namespace Modules\Subscription\Application\Services;

use Modules\Tenant\Application\Services\TenantDirectory;

class FeatureFlagService
{
    public function __construct(
        private readonly CatalogService $catalogService,
        private readonly TenantDirectory $tenants,
    ) {}

    public function hasFeature(string $tenantId, string $featureKey): bool
    {
        $planId = $this->tenants->planIdFor($tenantId);
        if ($planId === null) {
            return false;
        }

        $plan = $this->catalogService->getPlanById($planId);
        if (! $plan) {
            return false;
        }

        $features = $plan->features ?? [];

        return isset($features[$featureKey]) && $features[$featureKey] !== false;
    }

    public function getFeatureValue(string $tenantId, string $featureKey): mixed
    {
        $planId = $this->tenants->planIdFor($tenantId);
        if ($planId === null) {
            return null;
        }

        $plan = $this->catalogService->getPlanById($planId);
        if (! $plan) {
            return null;
        }

        $features = $plan->features ?? [];

        return $features[$featureKey] ?? null;
    }
}
