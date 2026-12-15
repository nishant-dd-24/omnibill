<?php

declare(strict_types=1);

namespace Modules\Subscription\Application\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Subscription\Domain\Events\SubscriptionCancelled;
use Modules\Subscription\Domain\Events\SubscriptionPastDue;
use Modules\Subscription\Domain\Models\Subscription;
use Modules\Subscription\Domain\Services\SubscriptionStateMachine;

/**
 * Moves a subscription when its billing goes wrong or comes right again:
 * past due while a payment has failed, active again once it is paid, and
 * ended when the money is given up on. Each step does nothing when the
 * subscription is not in the state it starts from.
 */
class SubscriptionPaymentStatus
{
    public function __construct(
        private readonly SubscriptionStateMachine $stateMachine,
    ) {}

    public function markPastDue(string $subscriptionId): void
    {
        $this->change($subscriptionId, function (Subscription $subscription): void {
            if ($subscription->status !== SubscriptionStateMachine::STATUS_ACTIVE) {
                return;
            }

            $this->stateMachine->markPastDue($subscription);
            $subscription->save();
            DB::afterCommit(fn () => Event::dispatch(new SubscriptionPastDue(...$subscription->eventIds())));
        });
    }

    public function reactivate(string $subscriptionId): void
    {
        $this->change($subscriptionId, function (Subscription $subscription): void {
            if ($subscription->status !== SubscriptionStateMachine::STATUS_PAST_DUE) {
                return;
            }

            $this->stateMachine->activate($subscription);
            $subscription->save();
        });
    }

    public function endForNonPayment(string $subscriptionId): void
    {
        $this->change($subscriptionId, function (Subscription $subscription): void {
            if ($subscription->status === SubscriptionStateMachine::STATUS_CANCELED) {
                return;
            }

            $this->stateMachine->cancel($subscription);
            $subscription->save();
            DB::afterCommit(fn () => Event::dispatch(new SubscriptionCancelled(...$subscription->eventIds())));
        });
    }

    /**
     * @param  \Closure(Subscription): void  $change
     */
    private function change(string $subscriptionId, \Closure $change): void
    {
        DB::transaction(function () use ($subscriptionId, $change) {
            $subscription = Subscription::whereKey($subscriptionId)->lockForUpdate()->first();

            if ($subscription instanceof Subscription) {
                $change($subscription);
            }
        });
    }
}
