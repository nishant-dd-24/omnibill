<?php

declare(strict_types=1);

namespace Modules\Invoice\Domain\Events;

/**
 * A payment for an invoice failed; the invoice is unpaid.
 *
 * Carries ids only: other modules read the invoice through
 * InvoiceDirectory, never through the model.
 */
class InvoicePaymentFailed
{
    public function __construct(
        public readonly string $invoiceId,
        public readonly string $tenantId,
        public readonly string $customerId,
        public readonly ?string $subscriptionId,
    ) {}
}
