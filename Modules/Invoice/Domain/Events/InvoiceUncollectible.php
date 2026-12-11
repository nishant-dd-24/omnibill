<?php

declare(strict_types=1);

namespace Modules\Invoice\Domain\Events;

use Modules\Invoice\Domain\Models\Invoice;

/**
 * Every retry of an invoice's payment failed; it will not be collected.
 */
class InvoiceUncollectible
{
    public function __construct(
        public readonly Invoice $invoice,
    ) {}
}
