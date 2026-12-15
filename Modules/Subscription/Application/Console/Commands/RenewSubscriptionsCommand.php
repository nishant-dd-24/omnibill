<?php

declare(strict_types=1);

namespace Modules\Subscription\Application\Console\Commands;

use Illuminate\Console\Command;
use Modules\Subscription\Infrastructure\Jobs\ProcessTenantRenewalsJob;
use Modules\Tenant\Application\Services\TenantDirectory;

class RenewSubscriptionsCommand extends Command
{
    protected $signature = 'omnibill:renew-subscriptions';

    protected $description = 'Queues renewals for subscriptions whose billing period has ended';

    public function handle(TenantDirectory $tenants): int
    {
        foreach ($tenants->activeTenantIds() as $tenantId) {
            ProcessTenantRenewalsJob::dispatch($tenantId);
        }

        return Command::SUCCESS;
    }
}
