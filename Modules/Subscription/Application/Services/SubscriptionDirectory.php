<?php

declare(strict_types=1);

namespace Modules\Subscription\Application\Services;

use DateTimeInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Modules\Subscription\Application\Data\SubscriptionData;
use Modules\Subscription\Application\Data\SubscriptionItemData;
use Modules\Subscription\Domain\Models\Subscription;
use Modules\Subscription\Domain\Models\SubscriptionItem;

/**
 * What other modules may read about subscriptions, without the models.
 */
class SubscriptionDirectory
{
    /**
     * The subscription, within the given company when one is named.
     *
     * @throws ModelNotFoundException when there is no such subscription
     */
    public function get(string $subscriptionId, ?string $tenantId = null): SubscriptionData
    {
        $subscription = Subscription::query()
            ->with(['items.price', 'plan'])
            ->whereKey($subscriptionId)
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
            ->firstOrFail();

        return $this->data($subscription);
    }

    public function find(string $subscriptionId): ?SubscriptionData
    {
        $subscription = Subscription::query()->with(['items.price', 'plan'])->find($subscriptionId);

        return $subscription instanceof Subscription ? $this->data($subscription) : null;
    }

    private function data(Subscription $subscription): SubscriptionData
    {
        $items = [];
        /** @var SubscriptionItem $item */
        foreach ($subscription->items as $item) {
            $price = $item->price;
            if ($price === null) {
                continue;
            }
            $items[] = new SubscriptionItemData(
                priceId: (string) $price->id,
                quantity: (int) $item->quantity,
                unitAmount: (int) $price->amount,
                currency: (string) $price->currency,
            );
        }

        return new SubscriptionData(
            id: (string) $subscription->id,
            tenantId: (string) $subscription->tenant_id,
            customerId: (string) $subscription->customer_id,
            planId: (string) $subscription->plan_id,
            planName: (string) ($subscription->plan->name ?? 'Subscription'),
            status: (string) $subscription->status,
            currentPeriodStart: $this->date($subscription->current_period_start),
            currentPeriodEnd: $this->date($subscription->current_period_end),
            canceledAt: $this->date($subscription->canceled_at),
            items: $items,
        );
    }

    private function date(mixed $value): ?Carbon
    {
        return $value instanceof DateTimeInterface ? Carbon::instance($value) : null;
    }
}
