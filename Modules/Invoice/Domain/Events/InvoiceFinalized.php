<?php

declare(strict_types=1);

namespace Modules\Invoice\Domain\Events;

/**
 * An invoice was finalized and its amount is now due.
 *
 * Carries ids only: other modules read the invoice through
 * InvoiceDirectory, never through the model.
 */
class InvoiceFinalized
{
    public function __construct(
        public readonly string $invoiceId,
        public readonly string $tenantId,
        public readonly string $customerId,
        public readonly ?string $subscriptionId,
    ) {}
}
