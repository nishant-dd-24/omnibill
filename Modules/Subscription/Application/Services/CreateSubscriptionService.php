<?php

declare(strict_types=1);

namespace Modules\Subscription\Application\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Shared\Domain\Contracts\FindCustomer;
use Modules\Subscription\Domain\Events\SubscriptionActivated;
use Modules\Subscription\Domain\Models\Plan;
use Modules\Subscription\Domain\Models\Price;
use Modules\Subscription\Domain\Models\Subscription;
use Modules\Subscription\Domain\Models\SubscriptionItem;
use Modules\Subscription\Domain\Services\BillingPeriod;
use Modules\Subscription\Domain\Services\SubscriptionStateMachine;

class CreateSubscriptionService
{
    public function __construct(
        private readonly SubscriptionStateMachine $stateMachine,
        private readonly FindCustomer $customers,
    ) {}

    /**
     * @param  array<int, array{price_id: string, quantity?: int}>  $itemsData
     */
    public function execute(string $tenantId, string $customerId, Plan $plan, array $itemsData): Subscription
    {
        if (! $this->customers->existsInTenant($customerId, $tenantId)) {
            throw new ModelNotFoundException("No customer {$customerId} in this company.");
        }

        $validPriceIds = $plan->prices()->pluck('id')->toArray();
        foreach ($itemsData as $item) {
            if (! in_array($item['price_id'], $validPriceIds)) {
                throw new \DomainException("Price {$item['price_id']} does not belong to the selected plan.");
            }
        }

        /** @var Price $firstPrice */
        $firstPrice = $plan->prices()->whereKey($itemsData[0]['price_id'] ?? null)->firstOrFail();

        return DB::transaction(function () use ($tenantId, $customerId, $plan, $itemsData, $firstPrice) {
            // The first billing period starts now; its length comes from the
            // first item's price.
            $periodStart = Carbon::now();

            $subscription = Subscription::create([
                'tenant_id' => $tenantId,
                'customer_id' => $customerId,
                'plan_id' => $plan->id,
                'status' => SubscriptionStateMachine::STATUS_PENDING,
                'current_period_start' => $periodStart,
                'current_period_end' => BillingPeriod::endFor($periodStart, $firstPrice),
            ]);

            foreach ($itemsData as $itemData) {
                SubscriptionItem::create([
                    'subscription_id' => $subscription->id,
                    'price_id' => $itemData['price_id'],
                    'quantity' => $itemData['quantity'] ?? 1,
                ]);
            }

            $this->stateMachine->activate($subscription);
            $subscription->save();

            DB::afterCommit(fn () => Event::dispatch(new SubscriptionActivated(...$subscription->eventIds())));

            return $subscription;
        });
    }
}
