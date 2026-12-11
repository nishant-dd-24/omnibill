<?php

declare(strict_types=1);

namespace Modules\Webhook\Domain\Exceptions;

use RuntimeException;

/**
 * A provider reported a payment that OmniBill has no record of. The job
 * fails so the queue retries it, and the event stays unprocessed.
 */
class PaymentNotFoundForWebhook extends RuntimeException
{
    public static function forPaymentIntent(string $paymentIntentId, string $webhookEventId): self
    {
        return new self("No payment has Stripe payment intent {$paymentIntentId} (webhook event {$webhookEventId}).");
    }
}
