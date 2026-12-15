<?php

declare(strict_types=1);

namespace Modules\Subscription\Domain\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A subscription started.
 *
 * Carries ids only: other modules read the subscription through
 * SubscriptionDirectory, never through the model.
 */
class SubscriptionActivated
{
    use Dispatchable;

    public function __construct(
        public readonly string $subscriptionId,
        public readonly string $tenantId,
        public readonly string $customerId,
    ) {}
}
