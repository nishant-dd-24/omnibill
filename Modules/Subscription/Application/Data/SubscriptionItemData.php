<?php

declare(strict_types=1);

namespace Modules\Subscription\Application\Data;

/**
 * One priced line of a subscription. The amount is in minor units.
 */
final readonly class SubscriptionItemData
{
    public function __construct(
        public string $priceId,
        public int $quantity,
        public int $unitAmount,
        public string $currency,
    ) {}
}
