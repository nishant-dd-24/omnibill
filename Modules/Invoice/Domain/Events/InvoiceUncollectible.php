<?php

declare(strict_types=1);

namespace Modules\Invoice\Domain\Events;

/**
 * Every retry of an invoice's payment failed; it will not be collected.
 *
 * Carries ids only: other modules read the invoice through
 * InvoiceDirectory, never through the model.
 */
class InvoiceUncollectible
{
    public function __construct(
        public readonly string $invoiceId,
        public readonly string $tenantId,
        public readonly string $customerId,
        public readonly ?string $subscriptionId,
    ) {}
}
