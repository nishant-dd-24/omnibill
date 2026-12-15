<?php

declare(strict_types=1);

namespace Modules\Subscription\Application\Data;

use Illuminate\Support\Carbon;

/**
 * A subscription as other modules see it.
 */
final readonly class SubscriptionData
{
    /**
     * @param  list<SubscriptionItemData>  $items
     */
    public function __construct(
        public string $id,
        public string $tenantId,
        public string $customerId,
        public string $planId,
        public string $planName,
        public string $status,
        public ?Carbon $currentPeriodStart,
        public ?Carbon $currentPeriodEnd,
        public ?Carbon $canceledAt,
        public array $items,
    ) {}
}
