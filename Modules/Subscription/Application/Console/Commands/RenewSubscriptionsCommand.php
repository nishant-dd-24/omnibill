<?php

declare(strict_types=1);

namespace Modules\Subscription\Application\Console\Commands;

use Illuminate\Console\Command;
use Modules\Shared\Domain\Scopes\TenantScope;
use Modules\Subscription\Infrastructure\Jobs\ProcessTenantRenewalsJob;
use Modules\Tenant\Domain\Models\Tenant;

class RenewSubscriptionsCommand extends Command
{
    protected $signature = 'omnibill:renew-subscriptions';

    protected $description = 'Queues renewals for subscriptions whose billing period has ended';

    public function handle(): int
    {
        Tenant::withoutGlobalScope(TenantScope::class)
            ->where('status', 'Active')
            ->chunkById(100, function ($tenants) {
                foreach ($tenants as $tenant) {
                    ProcessTenantRenewalsJob::dispatch((string) $tenant->id);
                }
            });

        return Command::SUCCESS;
    }
}
