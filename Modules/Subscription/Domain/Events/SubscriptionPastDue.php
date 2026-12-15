<?php

declare(strict_types=1);

namespace Modules\Subscription\Domain\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A subscription has an unpaid invoice.
 *
 * Carries ids only: other modules read the subscription through
 * SubscriptionDirectory, never through the model.
 */
class SubscriptionPastDue
{
    use Dispatchable;

    public function __construct(
        public readonly string $subscriptionId,
        public readonly string $tenantId,
        public readonly string $customerId,
    ) {}
}
