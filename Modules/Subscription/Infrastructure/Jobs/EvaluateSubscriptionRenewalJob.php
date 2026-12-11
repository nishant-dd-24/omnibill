<?php

declare(strict_types=1);

namespace Modules\Subscription\Infrastructure\Jobs;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Shared\Infrastructure\Jobs\TenantAwareJob;
use Modules\Subscription\Domain\Events\SubscriptionCancelled;
use Modules\Subscription\Domain\Events\SubscriptionRenewed;
use Modules\Subscription\Domain\Models\Price;
use Modules\Subscription\Domain\Models\Subscription;
use Modules\Subscription\Domain\Services\BillingPeriod;
use Modules\Subscription\Domain\Services\SubscriptionStateMachine;

/**
 * Moves a subscription whose period has ended into its next period, or ends
 * it if it was set to cancel at the end of the period. Safe to run twice:
 * a subscription that is no longer due is left alone.
 */
class EvaluateSubscriptionRenewalJob extends TenantAwareJob
{
    public function __construct(
        string $tenantId,
        public readonly string $subscriptionId
    ) {
        parent::__construct($tenantId);
    }

    public function handle(SubscriptionStateMachine $stateMachine): void
    {
        DB::transaction(function () use ($stateMachine) {
            /** @var Subscription|null $subscription */
            $subscription = Subscription::whereKey($this->subscriptionId)->lockForUpdate()->first();

            if (! $subscription
                || $subscription->status !== SubscriptionStateMachine::STATUS_ACTIVE
                || $subscription->current_period_end === null
                || $subscription->current_period_end->isFuture()) {
                return;
            }

            if ($subscription->cancel_at_period_end) {
                $stateMachine->cancel($subscription);
                $subscription->save();

                DB::afterCommit(fn () => Event::dispatch(new SubscriptionCancelled(...$subscription->eventIds())));

                return;
            }

            /** @var Price|null $price */
            $price = $subscription->items()->with('price')->first()?->price;

            if (! $price) {
                return;
            }

            $start = Carbon::instance($subscription->current_period_end);
            $subscription->current_period_start = $start;
            $subscription->current_period_end = BillingPeriod::endFor($start, $price);
            $subscription->save();

            DB::afterCommit(fn () => Event::dispatch(new SubscriptionRenewed(...$subscription->eventIds())));
        });
    }
}
