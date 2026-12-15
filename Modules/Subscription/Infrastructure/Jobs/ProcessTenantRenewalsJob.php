<?php

declare(strict_types=1);

namespace Modules\Subscription\Infrastructure\Jobs;

use Illuminate\Support\Carbon;
use Modules\Shared\Infrastructure\Jobs\TenantAwareJob;
use Modules\Subscription\Domain\Models\Subscription;
use Modules\Subscription\Domain\Services\SubscriptionStateMachine;

/**
 * Finds one tenant's subscriptions whose period has ended and queues a
 * renewal for each.
 */
class ProcessTenantRenewalsJob extends TenantAwareJob
{
    public function handle(): void
    {
        Subscription::where('status', SubscriptionStateMachine::STATUS_ACTIVE)
            ->whereNotNull('current_period_end')
            ->where('current_period_end', '<=', Carbon::now())
            ->select('id')
            ->chunkById(100, function ($subscriptions) {
                foreach ($subscriptions as $subscription) {
                    EvaluateSubscriptionRenewalJob::dispatch($this->tenantId, (string) $subscription->id);
                }
            });
    }
}
