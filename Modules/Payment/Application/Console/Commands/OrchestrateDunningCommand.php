<?php

declare(strict_types=1);

namespace Modules\Payment\Application\Console\Commands;

use Illuminate\Console\Command;
use Modules\Payment\Infrastructure\Jobs\ProcessTenantDunningJob;
use Modules\Tenant\Application\Services\TenantDirectory;

class OrchestrateDunningCommand extends Command
{
    protected $signature = 'omnibill:orchestrate-dunning';

    protected $description = 'Dispatches dunning jobs for all active tenants';

    public function handle(TenantDirectory $tenants): int
    {
        $this->info('Orchestrating dunning jobs...');

        foreach ($tenants->activeTenantIds() as $tenantId) {
            ProcessTenantDunningJob::dispatch($tenantId);
        }

        $this->info('Dunning orchestration complete.');

        return Command::SUCCESS;
    }
}
