<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Jobs\Middleware;

use Illuminate\Support\Facades\Context;
use Modules\Shared\Domain\Context\CurrentTenant;
use Modules\Shared\Infrastructure\Database\PostgresRlsManager;

class BindTenantContext
{
    public function handle(mixed $job, callable $next): void
    {
        $hasBoundTenant = app()->bound(CurrentTenant::class);
        $previousTenant = $hasBoundTenant ? app(CurrentTenant::class) : null;
        $rlsManager = app(PostgresRlsManager::class);

        $tenantId = is_object($job) && property_exists($job, 'tenantId') ? $job->tenantId : null;

        if (is_string($tenantId)) {
            app()->instance(CurrentTenant::class, new CurrentTenant($tenantId));
            Context::add('tenant_id', $tenantId);
            $rlsManager->setTenantContext($tenantId);
        }

        try {
            $next($job);
        } finally {
            if ($previousTenant !== null) {
                app()->instance(CurrentTenant::class, $previousTenant);
                if ($previousTenant->hasTenant()) {
                    $tenantId = $previousTenant->id();
                    if ($tenantId !== null) {
                        $rlsManager->setTenantContext((string) $tenantId);
                    }
                } else {
                    $rlsManager->clearTenantContext();
                }
            } else {
                app()->forgetInstance(CurrentTenant::class);
                $rlsManager->clearTenantContext();
            }
        }
    }
}
